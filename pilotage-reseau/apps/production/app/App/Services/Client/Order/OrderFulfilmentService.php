<?php
declare(strict_types=1);

namespace App\Services\Client\Order;

use App\Domain\Client\Order\CustomerOrderStatus;
use App\Exceptions\CustomException;
use App\Repositories\Client\Order\OrderChangelogRepository;
use App\Repositories\Client\Order\OrderRepository;

/**
 * Boucle d'expédition (audit 2, P1) : une seule règle pour le statut des commandes après les documents.
 *  - Wyślij dzień (documents WZ / CMR / WDT du client) → commandes du jour « W transporcie » ;
 *  - avis à la boutique du franchisé par la file existante (webhook_outbox_shipments, Stan wysyłek › Ponów) : une
 *    livraison groupée et versionnée par WDT (InTransitPusher, contrat de ProductionApp) ;
 *  - livraison confirmée sur la tablette chauffeur → « Zrealizowane ».
 * Chaque changement est noté dans le journal de la commande (customer_order_changelog, source system).
 */
class OrderFulfilmentService
{
    private const NOT_PENDING = 'Zamówienie nie oczekuje już na wysyłkę. Odśwież listę.';

    public function __construct(
        private OrderRepository $orders,
        private OrderChangelogRepository $changelog,
        private InTransitPusher $inTransit,
    ) {
    }

    /** Commandes « Oczekujące » de cette WDT → « W transporcie » ; à appeler dans la transaction de création. @return list<int> */
    public function markShippedByWdt(int $wdtId, string $reason): array
    {
        $ids = $this->orders->pendingIdsByWdt($wdtId);
        $this->apply($ids, CustomerOrderStatus::IN_TRANSIT, [CustomerOrderStatus::PENDING], $reason);
        return $ids;
    }

    /**
     * [442] Commandes en retard restées ouvertes (date de départ passée, sans WDT) : fermées à la main — « shipped » =
     * parties (« W transporcie ») sans être rattachées à un WDT (le document de différences du jour n'en tient pas compte),
     * « archived » = ne partiront jamais. Seules les commandes encore ouvertes et en retard au moment de l'appel sont
     * changées (journal de la commande avec la raison). @return list<int> commandes fermées
     */
    public function closeLate(array $ids, string $action, string $before, ?int $customerId, string $reason): array
    {
        if (!in_array($action, ['shipped', 'archived'], true)) throw new CustomException('Nieznana akcja.', 'errors', 422);
        $late = $this->orders->lateOpenIds($ids, $before, $customerId);
        if ($late === []) return [];
        $this->apply($late, $action === 'shipped' ? CustomerOrderStatus::IN_TRANSIT : CustomerOrderStatus::ARCHIVED, [CustomerOrderStatus::PENDING], $reason);
        return $late;
    }

    /**
     * « Oznacz jako wysłane » / « Tak, wysłano » (liste des commandes). Une commande attendue par la boutique d'un
     * franchisé ne part jamais sans lui être annoncée : avec WDT, avis de toute la livraison ; sans document, refus (la
     * boutique resterait en attente sans fin). Les autres commandes changent seulement de statut.
     * @return array{mode:string, order_ids:list<int>} mode : local | first
     */
    public function shipFromList(int $orderId, string $reason): array
    {
        $order = $this->pendingOrder($orderId);
        if ($this->inTransit->shopOrder($order)) {
            if (empty($order['id_wdt'])) {
                throw new \DomainException('Sklep klienta czeka na tę dostawę : utwórz dokumenty w « Wyślij dzień » (WDT) albo użyj « Wyślij z fakturą ».');
            }
            return $this->notifyShop($orderId, $reason);
        }
        if (!$this->markShipped($orderId, $reason)) throw new \DomainException(self::NOT_PENDING);
        return ['mode' => 'local', 'order_ids' => [$orderId]];
    }

    /** « Archiwizuj » → « Nie » (liste) : la commande ne partira pas. */
    public function archiveWithoutShipping(int $orderId, string $reason): void
    {
        $this->pendingOrder($orderId);
        if ($this->apply([$orderId], CustomerOrderStatus::ARCHIVED, [CustomerOrderStatus::PENDING], $reason) === 0) throw new \DomainException(self::NOT_PENDING);
    }

    /** Expédition d'une commande de franchisé sur facture ordinaire, sans WDT ni palettes : factures, puis contenu. */
    public function previewInvoiceShipment(int $orderId, ?int $invoiceId): array
    {
        return $this->inTransit->previewInvoice($this->pendingOrder($orderId), $invoiceId);
    }

    /** Met en file la livraison confirmée (jeton de l'aperçu) ; la commande passe « W transporcie » dans la même transaction. */
    public function shipWithInvoice(int $orderId, int $invoiceId, string $confirmation): string
    {
        $preview = $this->previewInvoiceShipment($orderId, $invoiceId);
        $this->inTransit->pushInTransit($orderId, ['confirmation' => $confirmation, 'order_ids' => [$orderId], 'invoice_id' => $invoiceId]);
        $this->log([$orderId], CustomerOrderStatus::IN_TRANSIT, 'Wysyłka z fakturą ' . $preview['wdt_number'] . ' (bez WDT), sklep w kolejce powiadomień');
        return (string) $preview['wdt_number'];
    }

    private function pendingOrder(int $orderId): array
    {
        $order = $this->orders->first(['id' => $orderId]);
        if (!$order) throw new CustomException('MISSING_ORDER', 'errors', 404);
        if ((int) $order['status'] !== CustomerOrderStatus::PENDING) throw new \DomainException(self::NOT_PENDING);
        return $order;
    }

    /** Une commande « Oczekujące » → « W transporcie », sans avis (voir shipFromList). */
    public function markShipped(int $orderId, string $reason): bool
    {
        return $this->apply([$orderId], CustomerOrderStatus::IN_TRANSIT, [CustomerOrderStatus::PENDING], $reason) > 0;
    }

    /** Livraison confirmée par le chauffeur (date d'expédition + client) → « Zrealizowane ». @return list<int> */
    public function markDelivered(string $shipDate, int $customerId, string $reason): array
    {
        $ids = $this->orders->deliverableIds($shipDate, $customerId);
        $this->apply($ids, CustomerOrderStatus::COMPLETED, [CustomerOrderStatus::PENDING, CustomerOrderStatus::IN_TRANSIT], $reason);
        return $ids;
    }

    /**
     * Avis « wysłane » aux boutiques des clients intégrés, mis en file (rien n'est envoyé ici) : UNE livraison par WDT
     * et client (contrat groupé de ProductionApp), avec toutes les commandes du WDT qui ont une référence franchise et
     * n'ont pas encore été envoyées. Jamais bloquant : un client sans boutique est ignoré, une boutique sans identifiants
     * ou un WDT incomplet (palette manquante…) est signalé sans annuler l'expédition.
     * @param list<int> $orderIds commandes concernées (Wyślij dzień : les commandes du nouveau WDT)
     * @return list<array{id_order:int, status:string, code:?string, message?:string}>
     *         status : queued (dans la livraison) | not_integrated (client sans boutique, ou commande sans référence
     *         franchise : ses marchandises partent avec le WDT) | error
     */
    public function queueShopNotices(array $orderIds): array
    {
        $groups = [];
        foreach (array_values(array_unique(array_map('intval', $orderIds))) as $id) {
            $order = $this->orders->first(['id' => $id]);
            $key = $order ? ((int) ($order['id_wdt'] ?? 0)) . '|' . ((int) ($order['id_customer'] ?? 0)) : '0|0';
            $groups[$key][] = ['id' => $id, 'order' => $order];
        }
        $out = [];
        foreach ($groups as $rows) {
            $ids = array_column($rows, 'id');
            $withReference = array_values(array_filter($rows, static fn($r) => $r['order'] && trim((string) ($r['order']['reference'] ?? '')) !== ''));
            try {
                // Commande tête : la première avec référence (sans aucune : MISSING_ORDER_KEY, comme avant).
                $members = $this->inTransit->dispatchWdt($withReference ? $withReference[0]['id'] : $ids[0], $ids);
                $in = array_column($members, 'id');
                foreach ($ids as $id) {
                    $out[] = in_array($id, $in, true) ? ['id_order' => $id, 'status' => 'queued', 'code' => null]
                        : ['id_order' => $id, 'status' => 'not_integrated', 'code' => 'NOT_IN_SHIPMENT'];
                }
            } catch (CustomException $e) {
                $code = $e->getMessage();
                foreach ($ids as $id) $out[] = ['id_order' => $id, 'status' => $code === 'CLIENT_NOT_INTEGRATED' ? 'not_integrated' : 'error', 'code' => $code];
            } catch (\DomainException $e) {
                // Message de l'ERP d'origine (polonais, sans donnée sensible) : affiché dans l'assistant.
                foreach ($ids as $id) $out[] = ['id_order' => $id, 'status' => 'error', 'code' => 'SHIPMENT_REJECTED', 'message' => $e->getMessage()];
            } catch (\Throwable $e) {
                $code = in_array($e->getMessage(), ['ORDER_ALREADY_DELIVERED', 'SHIPMENT_SCOPE_CHANGED'], true) ? $e->getMessage() : 'SHOP_NOTICE_FAILED';
                if ($code === 'SHOP_NOTICE_FAILED') error_log('[shop-notice] ' . get_class($e) . ' ' . $e->getMessage());
                foreach ($ids as $id) $out[] = ['id_order' => $id, 'status' => 'error', 'code' => $code];
            }
        }
        return $out;
    }

    /**
     * « Powiadom sklep » / « Wyślij ponownie dane z WDT » (archive) : livraison déjà envoyée → nouvelle version (même clé,
     * même commandes, ou ancien format d'une commande) ; sinon première expédition de tout le WDT de la commande. Erreurs
     * remontées à l'appelant (action de l'utilisateur). Commandes passées « W transporcie » ici : journal de la commande.
     * @return array{mode:string, order_ids:list<int>} mode : resend | first
     */
    public function notifyShop(int $orderId, string $reason): array
    {
        $order = $this->orders->first(['id' => $orderId]);
        if (!$order) throw new CustomException('MISSING_ORDER', 'errors', 404);
        if (empty($order['id_wdt']) && empty($order['shipment_key'])) {
            // Sans WDT : la facture se choisit dans la liste des commandes (shipWithInvoice).
            throw new CustomException('MISSING_INVOICE', 'errors', 404);
        }
        if ($this->inTransit->wasDispatched($order)) {
            $this->inTransit->pushInTransit($orderId);
            return ['mode' => 'resend', 'order_ids' => [$orderId]];
        }
        $members = $this->inTransit->dispatchWdt($orderId);
        $pending = array_column(array_filter($members, static fn($m) => $m['status'] === CustomerOrderStatus::PENDING), 'id');
        $this->log($pending, CustomerOrderStatus::IN_TRANSIT, $reason);
        return ['mode' => 'first', 'order_ids' => array_column($members, 'id')];
    }

    private function apply(array $ids, int $status, array $from, string $reason): int
    {
        if ($ids === []) return 0;
        $changed = $this->orders->setStatus($ids, $status, $from);
        if ($changed === 0) return 0;
        $this->log($ids, $status, $reason);
        return $changed;
    }

    /** Journal de la commande (source system) : nouveau statut et raison. */
    private function log(array $ids, int $status, string $reason): void
    {
        $userId = function_exists('user') ? (user('id') ?: null) : null;
        foreach ($ids as $id) {
            $this->changelog->log([
                'id_order' => (int) $id,
                'id_user' => $userId,
                'action_type' => 'update',
                'source' => 'system',
                'changed_fields' => json_encode(['after' => ['status' => $status], 'reason' => $reason], JSON_UNESCAPED_UNICODE),
            ]);
        }
    }
}
