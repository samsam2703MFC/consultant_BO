<?php
namespace App\Services\Communication;

use App\Repositories\Communication\CommunicationMessageAttachmentRepository;
use App\Repositories\Communication\CommunicationMessageRepository;
use App\Repositories\Communication\EmailAccountRepository;
use App\Repositories\Document\Proforma\ProformaRepository;
use App\Services\Mail\MailFooterService;

final class CommunicationEmailDeliveryWorker
{
    private const RETRY_DELAYS = [60, 300, 900, 3600, 21600];

    public function __construct(
        private CommunicationMessageRepository $messages,
        private CommunicationMessageAttachmentRepository $attachments,
        private EmailAccountRepository $accounts,
        private SmtpTransport $transport,
        private MailDeliveryPolicy $policy,
        private ProformaRepository $proformas,
        private MailFooterService $footers
    ) {}

    /** Processes up to $limit queued messages and returns counters. */
    public function processDue(int $limit = 20): array
    {
        $this->messages->resetStaleLocks();
        $result = ['sent' => 0, 'failed' => 0, 'empty' => 0, 'cancelled' => 0];
        $worker = 'email-worker-' . getmypid();
        for ($i = 0; $i < $limit; $i++) {
            $message = $this->messages->claimNext($worker);
            if ($message === []) { $result['empty']++; break; }
            $delivery = $this->deliver($message);
            $result[in_array($delivery['status'], ['sent', 'cancelled'], true) ? $delivery['status'] : 'failed']++;
        }
        return $result;
    }

    /** Attempts delivery now for exactly one queued message, without waiting for cron. */
    public function processMessageNow(int $id): array
    {
        $this->messages->resetStaleLocks();
        $message = $this->messages->claimById($id, 'email-manual-' . getmypid());
        if ($message === []) {
            $current = $this->messages->find($id);
            if ($current === []) throw new \RuntimeException('Nie znaleziono wiadomości.');
            throw new \RuntimeException('Można wysłać natychmiast wyłącznie wiadomość ze statusem „W kolejce”. Aktualny status: ' . $current['status'] . '.');
        }
        return $this->deliver($message);
    }

    /** @return array{status:string,message:string} */
    private function deliver(array $message): array
    {
        $started = date('Y-m-d H:i:s');
        // [462] Rappel de paiement d'une proforma payée entre-temps : il ne part pas (décision du 04.12.2026).
        if ($this->paidReminder($message)) {
            $this->messages->markCancelled((int)$message['id'], CommunicationMessageRepository::CANCEL_PAID);
            return ['status' => 'cancelled', 'message' => CommunicationMessageRepository::CANCEL_PAID];
        }
        try {
            $account = $message['id_email_account'] ? $this->accounts->find((int)$message['id_email_account']) : [];
            if (($account === [] || empty($account['is_active'])) && $this->policy->requiresAccount()) throw new \RuntimeException('Konto nadawcze wiadomości nie jest aktywne.');
            $attachments = $this->attachments->forMessage((int)$message['id']);
            // E-mail z WZ (ProductionApp) : jamais sans son unique PDF intact (empreinte enregistrée à la mise en file).
            if (($message['message_type'] ?? '') === 'shipment_notice' && !self::validShipmentPdf($attachments)) {
                throw new \RuntimeException('Brak prawidłowego dokumentu WZ (PDF) w wiadomości.');
            }
            $providerId = $this->transport->send(
                $account,
                $message['recipient_email'],
                $message['subject_text'],
                $message['body_text'],
                $message['message_id_header'],
                $attachments,
                $this->footers->forMessage($message)
            );
            $this->messages->markSent((int)$message['id'], $providerId);
            // Proforma naprawdę wysłana klientowi (nie tryb zapisu) : status « wysłana » na liście proform i w Dzisiaj.
            if (($message['message_type'] ?? '') === 'proforma' && !empty($message['id_proforma']) && !MailDeliveryPolicy::isLogOnly($providerId)) {
                $this->proformas->markSentToClient((int)$message['id_proforma'], 'email');
            }
            $this->messages->recordAttempt((int)$message['id'], (int)$message['attempts'], 'sent', $providerId, null, $started);
            return ['status' => 'sent', 'message' => 'Wiadomość została wysłana.'];
        } catch (\Throwable $e) {
            $attempt = (int)$message['attempts'];
            $final = $attempt >= count(self::RETRY_DELAYS);
            $delay = self::RETRY_DELAYS[min($attempt - 1, count(self::RETRY_DELAYS) - 1)];
            $this->messages->scheduleRetry($message, $e->getMessage(), $delay, $final);
            $this->messages->recordAttempt((int)$message['id'], $attempt, 'failed', null, $e->getMessage(), $started);
            return ['status' => $final ? 'failed' : 'queued', 'message' => $final ? 'Wysyłka nie powiodła się po ostatniej próbie: ' . $e->getMessage() : 'Wysyłka nie powiodła się. Wiadomość pozostaje w kolejce i zostanie ponowiona przez cron.'];
        }
    }

    /** Une seule pièce jointe, PDF, dont le contenu correspond à l'empreinte enregistrée. */
    public static function validShipmentPdf(array $attachments): bool
    {
        if (count($attachments) !== 1) return false;
        $a = $attachments[0];
        $content = (string) ($a['content'] ?? '');
        return ($a['mime_type'] ?? '') === 'application/pdf' && str_starts_with($content, '%PDF')
            && hash_equals((string) ($a['content_sha256'] ?? ''), hash('sha256', $content));
    }

    private function paidReminder(array $message): bool
    {
        if (empty($message['id_proforma']) || !CommunicationMessageRepository::isProformaReminder((string)($message['message_type'] ?? ''))) return false;
        $proforma = $this->proformas->first(['id' => (int)$message['id_proforma']]);
        return $proforma && strtolower(trim((string)($proforma['status'] ?? ''))) === 'paid';
    }
}
