<?php
declare(strict_types=1);

namespace App\Services\Client\Order;

use App\Core\TransactionManager;
use App\Domain\Client\Order\CustomerOrderStatus;
use App\Exceptions\CustomException;
use App\Repositories\Client\Order\OrderChangelogRepository;
use App\Repositories\Client\Order\OrderRepository;
use App\Services\Document\ProformaService;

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
        private ProformaService $proformas,
        private TransactionManager $tx,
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
     * « archived » = ne partiront jamais (proforma non payée annulée). Seules les commandes encore ouvertes et en retard au
     * moment de l'appel sont changées (journal avec la raison). Une commande attendue par une boutique n'est jamais fermée
     * comme partie sans l'annoncer, une commande payée jamais archivée : refus avec les numéros, rien ne change.
     * @return list<int> commandes fermées
     */
    public function closeLate(array $ids, string $action, string $before, ?int $customerId, string $reason): array
    {
        if (!in_array($action, ['shipped', 'archived'], true)) throw new CustomException('Nieznana akcja.', 'errors', 422);
        return $this->tx->execute(function () use ($ids, $action, $before, $customerId, $reason): array {
            $late = $this->orders->lateOpenIds($ids, $before, $customerId);
            if ($late === []) return [];
            if ($action === 'archived') {
                $closed = [];
                foreach ($late as $id) {
                    try {
                        $this->archive($id, $reason);
                        $closed[] = $id;
                    } catch (\DomainException) {
                        // Fermée par quelqu'un d'autre entre-temps : comptée « pominięte » par l'appelant.
                    }
                }
                return $closed;
            }
            $shop = array_values(array_filter($late, fn(int $id) => $this->inTransit->shopOrder($this->orders->first(['id' => $id]))));
            if ($shop !== []) {
                throw new CustomException('Zamówienie #' . implode(', #', $shop) . ' : sklep klienta czeka na tę dostawę i musi dostać o niej informację. '
                    . 'Jeśli jedzie teraz, wybierz w « Wyślij dzień » « jedzie teraz — w tym WDT » ; jeśli już wyjechało, użyj « Wyślij z fakturą » na liście zamówień.', 'errors', 409);
            }
            $this->apply($late, CustomerOrderStatus::IN_TRANSIT, [CustomerOrderStatus::PENDING], $reason);
            return $late;
        });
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

    /** « Archiwizuj » → « Nie » (liste) : la commande ne partira pas ; sa proforma non payée est annulée. */
    public function archiveWithoutShipping(int $orderId, string $reason): void
    {
        $this->tx->execute(fn() => $this->archive($orderId, $reason));
    }

    /** Une commande « Oczekujące » sans WDT → « Zarchiwizowane ». Dans la transaction de l'appelant. */
    private function archive(int $orderId, string $reason): void
    {
        $order = $this->orders->lockForShipment($orderId);
        if (!$order) throw new CustomException('MISSING_ORDER', 'errors', 404);
        if ((int) $order['status'] !== CustomerOrderStatus::PENDING) throw new \DomainException(self::NOT_PENDING);
        if (!empty($order['id_wdt'])) throw new \DomainException('Zamówienie #' . $orderId . ' ma już WDT, więc zostało wysłane : nie można go zarchiwizować jako niewysłane.');
        $this->cancelProforma($order);
        $this->apply([$orderId], CustomerOrderStatus::ARCHIVED, [CustomerOrderStatus::PENDING], $reason);
    }

    /** Proforma non payée de la commande annulée (rappels et envoi à la boutique retirés) ; payée : refus avec le numéro de commande. */
    public function cancelProforma(array $order): bool
    {
        if (empty($order['id_proforma'])) return false;
        try {
            return $this->proformas->cancelUnpaid((int) $order['id_proforma'], 'Zamówienie #' . $order['id'] . ' nie zostanie wysłane.');
        } catch (CustomException $e) {
            throw $e->getCode() === 409 ? new CustomException('Zamówienie #' . $order['id'] . ' : ' . $e->getMessage(), 'errors', 409) : $e;
        }
    }

    /**
     * « Przywróć do realizacji » : une commande archivée sans envoi, ou marquée « W transporcie » par erreur, redevient
     * « Oczekujące ». Refusé dès qu'il existe un WDT, une livraison sur facture ou un avis à la boutique (elle attend déjà la
     * livraison). La proforma annulée à l'archivage est réémise avec un nouveau numéro.
     * @return array{id_proforma:?int} nouvelle proforma, ou null si rien n'a été réémis
     */
    public function restore(int $orderId, string $reason): array
    {
        return $this->tx->execute(function () use ($orderId, $reason): array {
            $order = $this->orders->lockForShipment($orderId);
            if (!$order) throw new CustomException('MISSING_ORDER', 'errors', 404);
            $why = $this->restoreBlock($order);
            if ($why !== null) throw new \DomainException($why);
            if ($this->apply([$orderId], CustomerOrderStatus::PENDING, CustomerOrderStatus::allowedFrom(CustomerOrderStatus::PENDING), $reason) === 0) {
                throw new \DomainException('Status zamówienia zmienił się w międzyczasie. Odśwież listę.');
            }
            $new = null;
            if (!empty($order['id_proforma'])) {
                $proforma = $this->proformas->getById($order['id_proforma']);
                if ($proforma && strtolower(trim((string) $proforma['status'])) === 'cancelled') $new = (int) $this->proformas->insertFromOrder($orderId);
            }
            return ['id_proforma' => $new];
        });
    }

    public function announced(array $order): bool
    {
        return $this->inTransit->orderAnnounced($order);
    }

    /** Pourquoi la commande ne peut pas revenir à « Oczekujące » (polonais), ou null. */
    public function restoreBlock(array $order): ?string
    {
        if ((int) $order['status'] === CustomerOrderStatus::PENDING && empty($order['id_wdt'])) return 'Zamówienie już oczekuje na wysyłkę.';
        if (!empty($order['id_wdt'])) return 'Zamówienie ma WDT, więc zostało wysłane : nie można go przywrócić.';
        if (!in_array((int) $order['status'], CustomerOrderStatus::allowedFrom(CustomerOrderStatus::PENDING), true)) return 'Zamówienie zostało już dostarczone : nie można go przywrócić.';
        if ($this->inTransit->orderAnnounced($order)) return 'Sklep klienta dostał już informację o tej dostawie : nie można przywrócić zamówienia.';
        return null;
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
     * « Dostarczone » (karta zamówienia, archiwum) : commande partie sans WDT (« już wyjechało wcześniej », « Oznacz jako
     * wysłane ») → « Zrealizowane ». La tablette du chauffeur ne ferme que les commandes d'un WDT : celle-ci attendrait sans fin.
     */
    public function completeWithoutWdt(int $orderId, string $reason): void
    {
        $this->tx->execute(function () use ($orderId, $reason): void {
            $order = $this->orders->lockForShipment($orderId);
            if (!$order) throw new CustomException('MISSING_ORDER', 'errors', 404);
            $why = $this->completeBlock($order);
            if ($why !== null) throw new \DomainException($why);
            $this->apply([$orderId], CustomerOrderStatus::COMPLETED, [CustomerOrderStatus::IN_TRANSIT], $reason);
        });
    }

    /** Pourquoi la livraison ne se confirme pas à la main ici (polonais), ou null. */
    public function completeBlock(array $order): ?string
    {
        if ((int) $order['status'] !== CustomerOrderStatus::IN_TRANSIT) return 'Zamówienie nie jest w transporcie. Odśwież stronę.';
        if (!empty($order['id_wdt'])) return 'Zamówienie ma WDT : dostawę potwierdza kierowca na tablecie.';
        if ($this->inTransit->orderAnnounced($order)) return 'Sklep klienta dostał informację o tej dostawie : przyjęcie potwierdza sklep.';
        return null;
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
