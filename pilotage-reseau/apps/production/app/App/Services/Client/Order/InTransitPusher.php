<?php
namespace App\Services\Client\Order;

use App\Domain\Client\Order\CustomerOrderStatus;
use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\OrderRepository;
use App\Repositories\Client\Order\ShipmentOutboxRepository;
use App\Repositories\Document\Cmr\CMRRepository;
use App\Repositories\Document\Wdt\WDTProductRepository;
use App\Repositories\Shipping\Carrier\ProductCarrierRepository;
use App\Repositories\Shipping\Carrier\ProductCarrierVehicleRepository;
use App\Repositories\Shipping\Log\ShippingLogRepository;
use DomainException;

/**
 * Message « shipment.sent » à la boutique du franchisé, contrat versionné et groupé repris de ProductionApp :
 *  - une livraison = un WDT (clé = texte de shipment_log.id) ou une facture (clé « 9 » + 20 chiffres, document_type
 *    INVOICE) pour une ou plusieurs commandes du client (order_keys ; order_key = la première) ;
 *  - products = toutes les lignes du document, sans regroupement par produit, avec line_key et pallet_id ;
 *  - chaque mise en file est une version (revision) immuable : la file renvoie le JSON enregistré, seul un nouvel envoi
 *    explicite (« Wyślij ponownie dane z WDT ») relit le WDT et crée la version suivante, même clé et même composition ;
 *  - commandes envoyées avant les versions (sans shipment_key) : renvoi au format d'une commande, avec revision.
 * Adaptation à cet ERP : Wyślij dzień passe les commandes du WDT « W transporcie » dans la transaction des documents ;
 * la première expédition accepte donc aussi des membres « W transporcie », seulement sans clé, en révision 0, non reçus
 * et si aucun message n'existe pour ce WDT (hasShipment). L'étape de l'assistant vaut confirmation (dispatchWdt).
 * Rien ne part d'ici : tout est mis en file (ShipmentOutboxRepository::queueSnapshot, envoi par ShipmentOutboxDispatcher).
 */
class InTransitPusher
{
    public function __construct(
        private OrderRepository $orderRepository,
        private WDTProductRepository $WDTProductRepository,
        private ClientRepository $clientRepository,
        private ShippingLogRepository $shippingLogRepository,
        private CMRRepository $cmrRepository,
        private ProductCarrierRepository $carrierRepository,
        private ProductCarrierVehicleRepository $carrierVehicleRepository,
        private ShipmentOutboxRepository $outboxRepository
    )
    {
    }

    /** Transporteur du journal d'expédition / CMR ; sans ces documents : « Produkcja » (n'arrête pas l'envoi du WDT). */
    public function getCarrierPayload($idWdt, $shippingDate)
    {
        $default = ['name' => 'Produkcja', 'phone' => '', 'driver_phone' => '', 'regis_num' => ''];
        $shippingLog = $this->shippingLogRepository->first(['shipment_date' => $shippingDate, 'id_wdt' => $idWdt]);
        if (!$shippingLog) {
            return $default;
        }

        $cmr = $this->cmrRepository->first(['id' => $shippingLog['id_cmr']]);
        if (!$cmr) {
            return $default;
        }

        $carrier = $this->carrierRepository->first(['id' => $cmr['id_carrier']]);
        if (!$carrier) {
            return $default;
        }

        $vehicle = $this->carrierVehicleRepository->first(['id' => $cmr['id_carrier_vehicle']]);
        if (!$vehicle) {
            $regis_num = '';
            $driverPhone = '';
        } else {
            $regis_num = $vehicle['regis_num'] ?? '';
            $driverPhone = $vehicle['driver_phone'] ?? '';
        }

        return [
            'name' => $carrier['name'] ?? '',
            'phone' => $carrier['phone'] ?? '',
            'driver_phone' => $driverPhone,
            'regis_num' => $regis_num
        ];
    }

    /** Lignes du document → produits du message (ordre stable, une ligne par ligne du document). */
    private function products(array $items, bool $requirePallet): array
    {
        if (!$items) { throw new DomainException('Dokument nie zawiera pozycji do wysyłki.'); }
        if (count($items) > 2000) { throw new DomainException('Dokument przekracza limit 2000 pozycji wysyłki.'); }
        $products = [];
        foreach ($items as $index => $item) {
            $pallet = (string) ($item['id_palette'] ?? '');
            $palletId = preg_match('/^[1-9][0-9]{0,63}$/D', $pallet) ? $pallet : null;
            if ($requirePallet && !$palletId) {
                throw new DomainException('Uzupełnij numer palety dla każdej pozycji WDT. Sprawdź produkt ' . $item['name'] . '.');
            }
            if ((int) $item['id_product'] < 1 || trim((string) $item['name']) === '' || (int) $item['quantity'] < 1 || (int) $item['quantity'] > 99999999
                || (int) $item['ppc'] < 1 || !is_numeric($item['price_carton']) || $item['price_carton'] < 0) {
                throw new DomainException('Sprawdź dane produktów, ilości, ceny i wielkości opakowań na dokumencie.');
            }
            $products[] = ['line_key' => (string) $index, 'pallet_id' => $palletId, 'sku' => (string) $item['id_product'],
                'name' => $item['name'], 'quantity' => $item['quantity'], 'pack_size' => $item['ppc'], 'id_unit' => 5,
                'price_net' => $item['price_carton']];
        }
        return $products;
    }

    /** Livraison sur facture ordinaire (commande sans WDT, facture choisie), ou son renvoi. */
    private function invoice(array $order, bool $lock, bool $resend, mixed $invoiceId): array
    {
        if ($resend) {
            $invoiceId = (int) substr((string) $order['shipment_key'], 1);
        } elseif ((int) $order['status'] !== CustomerOrderStatus::PENDING || $order['shipment_key'] || $order['shipment_revision']) {
            throw new DomainException('Zamówienie nie oczekuje już na wysyłkę.');
        }
        if (!is_int($invoiceId) || $invoiceId <= 0) { throw new DomainException('Wybierz fakturę klienta.'); }
        $invoice = $this->orderRepository->shipmentInvoice($invoiceId, (int) $order['id_customer'], $lock);
        // Espace décimal réservé, hors des identifiants entiers de shipment_log.
        $key = '9' . str_pad((string) $invoiceId, 20, '0', STR_PAD_LEFT);
        if ($resend ? ($key !== $order['shipment_key'] || $invoice['shipment_key'] !== $key) : $invoice['shipment_key'] !== null) {
            throw new DomainException('Faktura jest już przypisana do dostawy.');
        }
        return ['shipment_key' => $key, 'wdt_number' => $invoice['doc_num'], 'id_invoice' => $invoiceId,
            'shipment_date' => $order['expected_shipping_date'], 'orders' => [$this->member($order)],
            'products' => $this->products($invoice['rows'], false)];
    }

    private function member(array $row): array
    {
        return ['id' => (int) $row['id'], 'reference' => $row['reference'], 'stage' => $row['shipment_stage'], 'status' => (int) $row['status'],
            'expected_date' => substr((string) $row['expected_shipping_date'], 0, 10)];
    }

    /** Composition (commandes) choisie à part des marchandises : tout le document part toujours. */
    private function group(array $order, bool $lock, bool $resend, mixed $invoiceId): array
    {
        $wdt = (int) $order['id_wdt'];
        $customer = (int) $order['id_customer'];
        if (trim((string) $order['reference']) === '') {
            throw new DomainException('Wymagany jest numer zamówienia z franczyzy.');
        }
        if (!$wdt) { return $this->invoice($order, $lock, $resend, $invoiceId); }
        if ($invoiceId !== null) { throw new DomainException('Zamówienie ma przypisany WDT.'); }
        $document = $this->orderRepository->shipmentDocument($wdt, $customer, $lock);
        $orders = $this->orderRepository->shipmentOrders($wdt, $lock);
        if ($resend && (int) $order['shipment_key'] !== (int) $document['id']) {
            throw new DomainException('Zmieniono dokument wysłanej dostawy.');
        }
        if (!$resend && $this->outboxRepository->hasShipment($wdt)) {
            throw new DomainException('Ten WDT został już wysłany. Ponowienie jest dostępne w archiwum dla pierwotnej dostawy.');
        }
        $members = [];
        foreach ($orders as $row) {
            if ((int) $row['id_customer'] !== $customer) { continue; }
            if ($resend) {
                if ((int) $row['shipment_key'] !== (int) $document['id']) { continue; }
                $this->assertOpen($row);
            } else {
                if ($row['shipment_key'] || $row['shipment_revision'] || $row['franchise_delivered_at'] || $row['franchise_receipt_locked']
                    || (int) $row['status'] === CustomerOrderStatus::DELIVERED) {
                    throw new DomainException('WDT jest już przypisany do wysłanej dostawy.');
                }
                // Cet ERP : « W transporcie » posé par Wyślij dzień, jamais envoyé (contrôlé ci-dessus et par hasShipment).
                // « Zrealizowane » (chauffeur, délai de clôture) avant le premier avis, p. ex. clé de la boutique absente : la boutique
                // doit encore l'apprendre ; le statut de la commande ne change pas (queueSnapshot).
                if (!in_array((int) $row['status'], [CustomerOrderStatus::PENDING, CustomerOrderStatus::IN_TRANSIT, CustomerOrderStatus::COMPLETED], true)
                    || trim((string) $row['reference']) === '') { continue; }
            }
            if ($row['franchise_receipt_locked'] || $row['franchise_delivered_at'] || (int) $row['status'] === CustomerOrderStatus::DELIVERED) {
                throw new \RuntimeException('ORDER_ALREADY_DELIVERED');
            }
            $members[] = $this->member($row);
        }
        if (!in_array((int) $order['id'], array_column($members, 'id'), true)) {
            throw new DomainException('Odśwież listę zamówień i ponownie wybierz dostawę.');
        }
        return ['shipment_key' => (string) $document['id'], 'wdt_number' => $document['doc_num'],
            'shipment_date' => $document['shipment_date'], 'orders' => $members, 'products' => $this->products($this->WDTProductRepository->getShipmentRows($wdt), true)];
    }

    private function confirmation(array $order, array $customer, array $group): string
    {
        return hash('sha256', json_encode([$order['id'], $order['id_customer'], $order['id_wdt'],
            $customer['franchisee_uid'], $group], JSON_THROW_ON_ERROR));
    }

    /** Aperçu en lecture seule de la première expédition (commandes proposées, lignes, palettes) et son jeton de confirmation. */
    public function preview(array $order, array $customer, array $input): array
    {
        if (!$order['id_wdt'] && !isset($input['invoice_id']) && trim((string) $order['reference']) !== '') {
            $invoices = $this->orderRepository->availableInvoices((int) $order['id_customer']);
            if (!$invoices) { throw new DomainException('Brak WDT i dostępnej faktury z pozycjami dla tego klienta.'); }
            return ['channel' => 'invoice_selection', 'invoices' => $invoices];
        }
        $group = $this->group($order, false, false, $input['invoice_id'] ?? null);
        return ['channel' => 'franchise', 'confirmation' => $this->confirmation($order, $customer, $group),
            'orders' => $group['orders'], 'wdt_number' => $group['wdt_number'], 'shipment_key' => $group['shipment_key'],
            'invoice_id' => $group['id_invoice'] ?? null, 'lines' => count($group['products']),
            'pallets' => count(array_unique(array_filter(array_column($group['products'], 'pallet_id'))))];
    }

    private function assertOpen(array $order): void
    {
        // « Zrealizowane » (chauffeur) avant la réception par la boutique : nouvel envoi seulement si elle a d'autres prix que le WDT.
        $open = (int) $order['status'] === CustomerOrderStatus::IN_TRANSIT || ((int) $order['status'] === CustomerOrderStatus::COMPLETED
            && !empty($order['shipment_key']) && !empty($order['id_wdt']) && $this->WDTProductRepository->orderWithOldShopPrices((int) $order['id_wdt']) !== null);
        if (!$open || $order['franchise_receipt_locked']
            || $order['franchise_delivered_at'] || in_array($order['franchise_status'], ['DELIVERED', 'CANCELLED', 'ARCHIVED'], true)) {
            throw new DomainException('Ponowienie jest możliwe tylko dla wysłanej dostawy przed pierwszym przyjęciem.');
        }
    }

    /**
     * Met en file une version. $input = null : nouvel envoi d'une livraison existante (ou d'une commande d'avant les
     * versions). Sinon première expédition confirmée : ['confirmation' => jeton de preview, 'order_ids' => commandes].
     */
    public function pushInTransit(int $idOrder, ?array $input = null): bool
    {
        return $this->outboxRepository->queueSnapshot($idOrder, function (array $order, array $client) use ($input): array {
            $credentials = json_decode($client['credentials'] ?? '', true);
            $secret = $credentials['secret'] ?? '';
            $url = $credentials['webhooks_base_url'] ?? '';
            if (empty($client['franchisee_uid']) || !is_string($secret) || !preg_match('/^[a-f0-9]{64}$/iD', $secret)
                || !is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
                throw new CustomException('MISSING_CLIENT_CREDENTIALS', 'errors', 422);
            }

            $resend = $input === null;
            if ($resend) { $this->assertOpen($order); }
            $wdt = (int) $order['id_wdt'];
            if ($resend && !$order['shipment_key']) {
                // Déjà expédiée avec l'ancien contrat (un message par commande).
                if (!$wdt || !$order['reference']) { throw new CustomException('MISSING_INVOICE', 'errors', 422); }
                foreach ($this->orderRepository->shipmentOrders($wdt, true) as $row) {
                    if ($row['shipment_key'] || ($row['reference'] && $row['reference'] !== $order['reference'])) {
                        throw new DomainException('Niejednoznaczny WDT historycznej wysyłki.');
                    }
                }
                $members = [$order];
                $payload = ['products' => $this->products($this->WDTProductRepository->getShipmentRows($wdt), false)];
                $shippingDate = $order['expected_shipping_date'];
            } else {
                $group = $this->group($order, true, $resend, $input['invoice_id'] ?? null);
                $members = $group['orders'];
                if (!$resend) {
                    if (!is_string($input['confirmation'] ?? null)
                        || !hash_equals($this->confirmation($order, $client, $group), $input['confirmation'])) {
                        throw new DomainException('Potwierdź aktualne dane wysyłki. Odśwież listę i spróbuj ponownie.');
                    }
                    $selected = $input['order_ids'] ?? null;
                    if (!$selected || !is_array($selected) || !array_is_list($selected)
                        || count(array_filter($selected, 'is_int')) !== count($selected)) {
                        throw new DomainException('Zaznacz co najmniej jedno zamówienie.');
                    }
                    $members = array_values(array_filter($members, static fn($row) => in_array($row['id'], $selected, true)));
                    if (count($members) !== count($selected)) {
                        throw new DomainException('Wybierz zamówienia z bieżącej listy dla tego klienta i dokumentu.');
                    }
                }
                $payload = ['shipment_key' => $group['shipment_key'], 'wdt_number' => $group['wdt_number'],
                    'order_keys' => array_values(array_unique(array_column($members, 'reference'))), 'products' => $group['products']];
                if (isset($group['id_invoice'])) { $payload['document_type'] = 'INVOICE'; }
                $shippingDate = $group['shipment_date'];
            }
            $expected = $members[0]['expected_date'] ?? $members[0]['expected_shipping_date'] ?? null;
            if (isset($payload['order_keys']) && (count($payload['order_keys']) > 100 || strlen((string) $payload['wdt_number']) > 150
                || max(array_map('strlen', $payload['order_keys'])) > 150)) {
                throw new DomainException('Sprawdź limit 100 zamówień i długość numerów dokumentów przed wysyłką.');
            }
            $payload += ['order_key' => $members[0]['reference'], 'sent_at' => (new \DateTimeImmutable())->format(\DateTime::ATOM),
                'expected_date' => $expected ? substr($expected, 0, 10) : null, 'carrier' => $wdt ? $this->getCarrierPayload($wdt, $shippingDate)
                    : ['name' => 'Produkcja', 'phone' => '', 'driver_phone' => '', 'regis_num' => '']];
            return ['shop_uid' => $client['franchisee_uid'], 'url' => rtrim($url, '/') . '/webhooks/material-orders/shipment/sent',
                'order_ids' => array_column($members, 'id'), 'id_invoice' => $group['id_invoice'] ?? null, 'payload' => $payload];
        });
    }

    /** Commande que la boutique du client attend : client intégré (identifiant et clé) et référence franchise. */
    public function shopOrder(array $order): bool
    {
        if (trim((string) ($order['reference'] ?? '')) === '' || empty($order['id_customer'])) return false;
        $client = $this->clientRepository->first(['id' => $order['id_customer']]);
        return $client && !empty($client['franchisee_uid']) && isset($client['credentials']);
    }

    /** Aperçu de l'expédition sur facture (commande sans WDT) : factures disponibles, puis lignes de la facture choisie. */
    public function previewInvoice(array $order, ?int $invoiceId): array
    {
        if (!$this->shopOrder($order)) { throw new CustomException('CLIENT_NOT_INTEGRATED', 'errors', 422); }
        if (!empty($order['id_wdt'])) { throw new DomainException('Zamówienie ma już WDT : powiadom sklep z archiwum zamówień.'); }
        $client = $this->clientRepository->first(['id' => $order['id_customer']]);
        return $this->preview($order, $client, $invoiceId === null ? [] : ['invoice_id' => $invoiceId]);
    }

    /** Une livraison existe déjà pour cette commande (clé) ou un message pour son WDT : seul un nouvel envoi est possible. */
    public function wasDispatched(array $order): bool
    {
        return !empty($order['shipment_key']) || (!empty($order['id_wdt']) && $this->outboxRepository->hasShipment((int) $order['id_wdt']));
    }

    /** La boutique a déjà un message (en file ou envoyé, avec WDT ou sur facture) pour cette commande. */
    public function orderAnnounced(array $order): bool
    {
        return !empty($order['shipment_key']) || (int) ($order['shipment_revision'] ?? 0) > 0 || $this->outboxRepository->hasMessage((int) $order['id']);
    }

    /**
     * Première expédition du WDT de cette commande (Wyślij dzień, « Powiadom sklep ») : toutes les commandes proposées par
     * l'aperçu (référence franchise, pas encore envoyées), limitées à $onlyIds si donné ; l'action de l'utilisateur vaut
     * confirmation. $idOrder doit être une commande de la livraison. Rien n'est envoyé ici (file).
     * @return list<array{id:int, reference:string, stage:string, status:int, expected_date:string}> commandes de la livraison
     */
    public function dispatchWdt(int $idOrder, ?array $onlyIds = null): array
    {
        $order = $this->orderRepository->first(['id' => $idOrder]);
        if (!$order || empty($order['id_customer'])) { throw new CustomException('MISSING_ORDER', 'errors', 404); }
        if (empty($order['id_wdt'])) { throw new CustomException('MISSING_INVOICE', 'errors', 404); }
        $client = $this->clientRepository->first(['id' => $order['id_customer']]);
        if (!$client) { throw new CustomException('MISSING_CLIENT', 'errors', 404); }
        if (empty($client['franchisee_uid'])) { throw new CustomException('CLIENT_NOT_INTEGRATED', 'errors', 404); }
        if (trim((string) $order['reference']) === '') { throw new CustomException('MISSING_ORDER_KEY', 'errors', 422); }
        $preview = $this->preview($order, $client, []);
        $members = $preview['orders'];
        if ($onlyIds !== null) {
            $only = array_map('intval', $onlyIds);
            $members = array_values(array_filter($members, static fn($m) => in_array($m['id'], $only, true)));
        }
        if (!in_array($idOrder, array_column($members, 'id'), true)) {
            throw new DomainException('Odśwież listę zamówień i ponownie wybierz dostawę.');
        }
        $this->pushInTransit($idOrder, ['confirmation' => $preview['confirmation'], 'order_ids' => array_column($members, 'id')]);
        return $members;
    }
}
