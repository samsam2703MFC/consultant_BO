<?php
declare(strict_types=1);

namespace App\Services\Client\Complaint;

use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Repositories\Complaint\ComplaintDeliveryRepository;
use App\Repositories\Complaint\ComplaintShopSyncRepository;

/**
 * Décision d'une réclamation et son envoi à la boutique (idée reprise de ProductionApp). Réglage complaints.shop_queue à 0 : la
 * décision est enregistrée ici et l'appelant l'envoie tout de suite, comme avant (retour null). À 1, ou pour une réclamation déjà
 * dans la file : la décision et son envoi sont enregistrés ensemble, Bin/worker_outbox.php l'envoie et recommence si la
 * boutique ne répond pas. Une décision plus récente remplace celle qui attend.
 */
class ComplaintDecisionService
{
    public const WAITING = 'Decyzja czeka na wysłanie do sklepu — wyśle się sama w ciągu kilku minut.';
    public const WAITING_SWITCHED_OFF = 'Decyzja czeka na wysłanie do sklepu : automatyczne wysyłki są wyłączone (Ustawienia › Parametry, system.auto_send).';

    public function __construct(
        private ComplaintDeliveryRepository $delivery,
        private ComplaintService $complaints,
        private ComplaintCollectorService $shop,
        private ComplaintShopSyncRepository $shopSync,
        private TransactionManager $transactions,
    ) {}

    /** Enregistre la décision. null : à envoyer directement par l'appelant ; sinon ce que l'écran doit dire de la boutique. */
    public function save(int $id, array $input): ?array
    {
        if (!$this->queued($id)) {
            $this->write($id, $input);
            return null;
        }
        return $this->transactions->execute(function () use ($id, $input): ?array {
            $control = $this->open($id);
            $this->write($id, $input);
            return $this->enqueue($id, $control, null, false);
        });
    }

    /** Renvoi demandé à la main, avec la quantité dans l'unité de la boutique si elle compte autrement. null : envoi direct. */
    public function resend(int $id, ?float $shopQty): ?array
    {
        if (!$this->queued($id)) { return null; }
        return $this->transactions->execute(fn(): ?array => $this->enqueue($id, $this->open($id), $shopQty, true));
    }

    /** Texte d'une décision en attente. */
    public function waitingText(): string
    {
        return $this->delivery->sendingOpen() ? self::WAITING : self::WAITING_SWITCHED_OFF;
    }

    private function queued(int $id): bool
    {
        return $this->delivery->control($id) !== null || $this->delivery->enabled();
    }

    private function write(int $id, array $input): void
    {
        if (!$this->complaints->update($id, $input)) {
            throw new CustomException('UPDATE_COMPLAINT_ERROR', 'errors', 500);
        }
    }

    /** Réclamation puis ligne de contrôle verrouillées ; envoi suspendu : ni décision, ni renvoi. */
    private function open(int $id): ?array
    {
        if (!$this->delivery->lockComplaint($id)) {
            throw new CustomException('COMPLAINT_NOT_FOUND', 'errors', 404);
        }
        $control = $this->delivery->control($id, true);
        if ($control && $control['mode'] !== 'queued') {
            throw new CustomException('COMPLAINT_DELIVERY_PAUSED', 'errors', 409);
        }
        return $control;
    }

    private function enqueue(int $id, ?array $control, ?float $shopQty, bool $resend): ?array
    {
        $complaint = $this->delivery->lockComplaint($id);
        $client = $this->delivery->client((int) $complaint['id_customer']);
        $config = ($client['credentials'] ?? '') === '' || !$client ? 'brak połączenia ze sklepem' : $this->shop->shopConfigError($client);
        if ($config === null) {
            try {
                $message = ComplaintUpdateMessage::forShop($complaint, (string) $client['franchisee_uid'], $shopQty);
                $decision = ComplaintUpdateMessage::forShop($complaint, (string) $client['franchisee_uid']);
            } catch (\DomainException $e) {
                $problem = ComplaintCollectorService::invalidMessage($e);
            }
        } else {
            $problem = 'Konfiguracja klienta: ' . $config . '.';
        }
        if (isset($problem)) {
            // Rien à mettre en file. Jamais entrée dans la file : l'envoi direct dit pourquoi, comme avant.
            if (!$control) { return null; }
            $this->delivery->pointTo($id, null);
            $this->shopSync->record($id, false, null, $problem, $complaint['acceptance_status'] ?? null, null);
            return ['sent' => false, 'skipped' => false, 'code' => null, 'message' => $problem];
        }

        $job = $control ? $this->delivery->latestJob($control) : [];
        if ($job && $this->alreadyOnTheWay($job, $control, $decision, $message, $resend)) {
            if ($resend) { $this->delivery->hurry((int) $job['id']); }
            return (string) $control['delivered_job_id'] === (string) $job['id']
                ? ['sent' => true, 'skipped' => false, 'code' => null, 'message' => ''] : $this->waiting();
        }

        $credentials = json_decode((string) $client['credentials'], true);
        $payload = ['update_contract' => 3] + $message + [
            'erp_complaint_id' => $id,
            'delivery_event' => bin2hex(random_bytes(32)),
            'secret' => $credentials['secret'],
            'callback_url' => ComplaintCollectorService::decisionUrl($credentials),
        ];
        // Quantité dans l'unité de la boutique : celle de l'ERP reste à côté (jamais envoyée) pour reconnaître la décision.
        if (isset($message['accepted_qty']) && $message['accepted_qty'] !== $decision['accepted_qty']) {
            $payload['erp_accepted_qty'] = $decision['accepted_qty'];
        }
        $this->delivery->enqueue($id, $payload);
        return $this->waiting();
    }

    /** La même décision attend déjà (double clic, réponse perdue), ou la boutique l'a déjà : pas de second envoi. */
    private function alreadyOnTheWay(array $job, array $control, array $decision, array $message, bool $resend): bool
    {
        $waiting = in_array($job['status'], ['pending', 'processing'], true);
        $delivered = (string) $control['delivered_job_id'] === (string) $job['id'];
        // Un renvoi demandé après confirmation part vraiment ; une décision répétée, non.
        if (!$waiting && !($delivered && !$resend)) { return false; }
        try {
            return ComplaintUpdateMessage::snapshot($job['payload']) === $decision
                && (!$resend || ($job['payload']['accepted_qty'] ?? null) == ($message['accepted_qty'] ?? null));
        } catch (\DomainException) {
            return false;
        }
    }

    private function waiting(): array
    {
        return ['sent' => false, 'skipped' => false, 'queued' => true, 'code' => null, 'message' => $this->waitingText()];
    }
}
