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

    /**
     * Une tentative. Avant l'acceptation par le serveur : une erreur reporte le message. Après : le message ne repart
     * plus jamais seul (repris de ProductionApp pour le WZ, étendu à tous les types : le client recevrait deux fois
     * la même proforma ou facture). @return array{status:string,message:string}
     */
    private function deliver(array $message): array
    {
        $started = date('Y-m-d H:i:s');
        $id = (int)$message['id'];
        $attempt = (int)$message['attempts'];
        $lost = ['status' => 'failed', 'message' => 'Próba wysyłki straciła ważność. Sprawdź historię wiadomości.'];
        // [462] Rappel de paiement d'une proforma payée entre-temps : il ne part pas (décision du 04.12.2026).
        // Ni celui d'une proforma annulée (commande archivée, supprimée ou proforma remplacée).
        $stop = $this->uselessReminder($message);
        if ($stop !== null) {
            $this->messages->markCancelled((int)$message['id'], $stop);
            return ['status' => 'cancelled', 'message' => $stop];
        }
        try {
            $account = $message['id_email_account'] ? $this->accounts->find((int)$message['id_email_account']) : [];
            if (($account === [] || empty($account['is_active'])) && $this->policy->requiresAccount()) throw new \RuntimeException('Konto nadawcze wiadomości nie jest aktywne.');
            $attachments = $this->attachments->forMessage((int)$message['id']);
            // E-mail z WZ (ProductionApp) : jamais sans son unique PDF intact (empreinte enregistrée à la mise en file).
            if (($message['message_type'] ?? '') === 'shipment_notice' && !self::validShipmentPdf($attachments)) {
                throw new \RuntimeException('Brak prawidłowego dokumentu WZ (PDF) w wiadomości.');
            }
            $footer = $this->footers->forMessage($message);
            if (!$this->messages->beginTransport($id, $attempt)) return $lost;
            $providerId = $this->transport->send(
                $account,
                $message['recipient_email'],
                $message['subject_text'],
                $message['body_text'],
                $message['message_id_header'],
                $attachments,
                $footer
            );
        } catch (\Throwable $e) {
            $final = $attempt >= count(self::RETRY_DELAYS);
            $delay = self::RETRY_DELAYS[min($attempt - 1, count(self::RETRY_DELAYS) - 1)];
            if (!$this->messages->scheduleRetry($message, $e->getMessage(), $delay, $final)) return $lost;
            $this->messages->recordAttempt($id, $attempt, 'failed', null, $e->getMessage(), $started);
            return ['status' => $final ? 'failed' : 'queued', 'message' => $final ? 'Wysyłka nie powiodła się po ostatniej próbie: ' . $e->getMessage() : 'Wysyłka nie powiodła się. Wiadomość pozostaje w kolejce i zostanie ponowiona przez cron.'];
        }

        try {
            $this->messages->markSent($id, $providerId, $attempt);
        } catch (\Throwable $e) {
            error_log('[mail] accepted by SMTP, confirmation not stored, message ' . $id . ' (' . get_class($e) . ')');
            // Base coupée aussi pour cette écriture : la marque de beginTransport suffit (resetStaleLocks → « failed »).
            $this->quietly($id, fn() => $this->messages->markUnconfirmed($id, $providerId, $attempt));
            return ['status' => 'failed', 'message' => CommunicationMessageRepository::ACCEPTED_UNCONFIRMED];
        }
        // Proforma naprawdę wysłana klientowi (nie tryb zapisu) : status « wysłana » na liście proform i w Dzisiaj.
        if (($message['message_type'] ?? '') === 'proforma' && !empty($message['id_proforma']) && !MailDeliveryPolicy::isLogOnly($providerId)) {
            $this->quietly($id, fn() => $this->proformas->markSentToClient((int)$message['id_proforma'], 'email'));
        }
        $this->quietly($id, fn() => $this->messages->recordAttempt($id, $attempt, 'sent', $providerId, null, $started));
        return ['status' => 'sent', 'message' => 'Wiadomość została wysłana.'];
    }

    /** Suites d'un envoi déjà accepté : une erreur est notée, elle ne change plus le résultat. */
    private function quietly(int $id, callable $write): void
    {
        try {
            $write();
        } catch (\Throwable $e) {
            error_log('[mail] after delivery, message ' . $id . ': ' . get_class($e));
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

    private function uselessReminder(array $message): ?string
    {
        if (empty($message['id_proforma']) || !CommunicationMessageRepository::isProformaReminder((string)($message['message_type'] ?? ''))) return null;
        $proforma = $this->proformas->first(['id' => (int)$message['id_proforma']]);
        return match ($proforma ? strtolower(trim((string)($proforma['status'] ?? ''))) : '') {
            'paid' => CommunicationMessageRepository::CANCEL_PAID,
            'cancelled' => CommunicationMessageRepository::CANCEL_VOID,
            default => null,
        };
    }
}
