<?php

namespace App\Services\Shipping;

use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\OrderRepository;
use App\Repositories\Company\ErpCompanyDataRepository;
use App\Repositories\Document\Cmr\CMRPackagesRepository;
use App\Repositories\Document\Cmr\CMRRepository;
use App\Repositories\Document\Wdt\WDTProductRepository;
use App\Repositories\Document\Wdt\WDTRepository;
use App\Repositories\Document\Wz\WZProductRepository;
use App\Repositories\Document\Wz\WZRepository;
use App\Repositories\Shipping\Carrier\ProductCarrierRepository;
use App\Repositories\Shipping\Carrier\ProductCarrierVehicleRepository;
use App\Repositories\Shipping\Complaint\ComplaintShipmentLogRepository;
use App\Repositories\Shipping\Difference\OrderShippingDifferenceProductRepository;
use App\Repositories\Shipping\Difference\OrderShippingDifferenceRepository;
use App\Repositories\Shipping\Log\ShippingLogRepository;
use App\Repositories\Shipping\PaletDeliveryRepository;
use App\Repositories\Shipping\ShipmentRequestRepository;
use App\Repositories\Stock\Complaint\CartonStockComplaintRepository;
use App\Repositories\Workshop\LotHoldRepository;
use App\Services\Document\DifferenceSettlementService;
use App\Services\Client\Order\OrderFulfilmentService;

class ShippingService
{
    private const NO_VAT = 'Klient nie ma numeru VAT. Uzupełnij go w kartotece klienta, potem utwórz dokumenty.';

    /** Avis aux boutiques de la dernière expédition créée (insertNewShipping), pour la réponse de l'assistant. */
    private array $lastShopNotices = [];
    /** E-mail avec le WZ de la dernière expédition (client hors réseau), pour la réponse de l'assistant. */
    private ?array $lastShipmentMail = null;

    public function __construct(
        private ShippingLogRepository                    $shippingLogRepository,
        private TransactionManager                       $transactionManager,
        private ClientRepository                         $clientRepository,
        private ProductCarrierRepository                 $carrierRepository,
        private ProductCarrierVehicleRepository          $carrierVehicleRepository,
        private ErpCompanyDataRepository                 $erpCompanyDataRepository,
        private WZRepository                             $wzRepository,
        private WZProductRepository                      $wzProductRepository,
        private CMRRepository                            $cmrRepository,
        private CMRPackagesRepository                    $cmrPackagesRepository,
        private WDTRepository                            $wdtRepository,
        private WDTProductRepository                     $wdtProductRepository,
        private OrderShippingDifferenceRepository        $orderShippingDifferenceRepository,
        private OrderShippingDifferenceProductRepository $orderShippingDifferenceProductRepository,
        private PaletDeliveryRepository                  $paletDeliveryRepository,
        private OrderRepository                          $clientOrderRepository,
        private ShipmentPrices                           $prices,
        private ComplaintShipmentLogRepository           $complaintShipmentLogRepository,
        private CartonStockComplaintRepository           $cartonStockComplaintRepository,
        private DifferenceSettlementService              $differenceSettlementService,
        private ShipmentPackagingService                 $shipmentPackagingService,
        private OrderFulfilmentService                   $fulfilment,
        private \App\Repositories\Client\Complaint\ReturnsRepository $returns,
        private \App\Repositories\Document\CmrSignatureRepository $cmrSignatures,
        private \App\Services\Client\Order\ShipmentMailService $shipmentMail,
        private ShipmentRequestRepository                $requests,
        private LotHoldRepository                        $holds,
        private \App\Services\Document\DifferenceRebuildService $differences
    )
    {
    }

    /**
     * Documents d'un client pour un jour (WZ, CMR, WDT, différences) ; les commandes du jour passent « W transporcie »
     * dans la même transaction, puis l'avis aux boutiques intégrées est mis en file (Stan wysyłek › Sklepy franczyzy (wysyłki)) :
     * une livraison groupée par WDT (OrderFulfilmentService::queueShopNotices). Client hors réseau : e-mail avec le WZ
     * (ShipmentMailService), seulement si l'assistant l'a demandé (shipment_mail = true), lui aussi après la validation.
     * exclude_order_ids : commandes du jour qui ne partent pas ; sans ce champ, toutes partent (comme avant).
     * late_ship_ids : commandes en retard qui partent avec cette expédition (rattachées au WDT) ; late_order_ids : déjà
     * parties plus tôt, seulement fermées ; early_ship_ids : commandes prévues plus tard, dont la marchandise part déjà.
     * Aucune commande dans le WDT (commande déplacée ou archivée après la palettisation) : refus NO_ORDER, sauf
     * allow_no_order = true (confirmé à l'écran) ou second départ du jour.
     *
     * Palettes : seulement celles prêtes et pas encore parties (statut 2), la même liste pour tous les documents ; une palette
     * déjà sur un WDT n'est jamais facturée une seconde fois. Une seule
     * création à la fois par client et jour ; request_key (clé de l'écran) déjà utilisée → l'expédition existante.
     */
    public function insertNewShipping($data)
    {
        [$customerId, $date, $key] = self::request($data);
        return $this->requests->exclusive(ShipmentRequestRepository::SHIPMENT, $customerId, $date, function () use ($data, $customerId, $date, $key) {
            $this->lastShopNotices = [];
            $this->lastShipmentMail = null;
            $existing = $this->existing(ShipmentRequestRepository::SHIPMENT, $key, $customerId, $date);
            if ($existing !== null) {
                $shipment = $this->shippingLogRepository->first(['id' => $existing]);
                $customer = $this->clientRepository->first(['id' => $customerId]);
                // Coupure entre la validation et les avis : ils sont repris ici, jamais en double.
                $this->notify($existing, (int) ($shipment['id_wdt'] ?? 0), $data, true, !empty($customer['franchisee_uid']), !empty($customer['franchisee_uid']) || !empty($customer['franchise_network_id']));
                return $existing;
            }
            return $this->createShipping($data, $customerId, $date, $key);
        });
    }

    /** Client, jour et clé de la demande, vérifiés. @return array{0:int, 1:string, 2:string} */
    private static function request(mixed $data): array
    {
        $customerId = is_array($data) ? (int) ($data['id_customer'] ?? 0) : 0;
        $date = is_array($data) && is_string($data['shipping_date'] ?? null) ? $data['shipping_date'] : '';
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($customerId <= 0 || !$d || $d->format('Y-m-d') !== $date) throw new CustomException('Wybierz klienta i dzień wysyłki.', 'errors', 422);
        $key = $data['request_key'] ?? null;
        // Sans clé (ancien écran resté ouvert) : la ligne existe quand même ; les palettes déjà parties protègent d'un doublon.
        if ($key === null || $key === '') $key = 'auto-' . bin2hex(random_bytes(16));
        if (!is_string($key) || !preg_match('/^[A-Za-z0-9-]{16,64}$/D', $key)) throw new CustomException('Nieprawidłowy klucz żądania. Odśwież stronę i spróbuj ponownie.', 'errors', 422);
        return [$customerId, $date, $key];
    }

    /** Expédition déjà créée avec cette clé, ou null. */
    private function existing(string $kind, string $key, int $customerId, string $date): ?int
    {
        $r = $this->requests->byKey($key);
        if ($r === null) return null;
        if ($r['kind'] !== $kind || (int) $r['id_customer'] !== $customerId || $r['shipping_date'] !== $date) {
            throw new CustomException('Ten klucz żądania należy do innej wysyłki. Odśwież stronę i spróbuj ponownie.', 'errors', 409);
        }
        return (int) $r['id_shipment'];
    }

    /**
     * Que s'est-il passé (connexion perdue) ? state : created (id) | running | none ; others : autres expéditions du jour.
     * @return array{state:string, id:?int, others:list<array>}
     */
    public function requestState(string $kind, mixed $customerId, mixed $date, mixed $key): array
    {
        [$customerId, $date, $key] = self::request(['id_customer' => $customerId, 'shipping_date' => $date, 'request_key' => $key]);
        // L'ordre compte : une création qui finit entre les deux lectures est vue par la seconde.
        $running = $this->requests->running($kind, $customerId, $date);
        $id = $this->existing($kind, $key, $customerId, $date);
        $others = array_values(array_filter($this->requests->ofDay($kind, $customerId, $date), static fn($s) => $s['id'] !== $id));
        return ['state' => $id !== null ? 'created' : ($running ? 'running' : 'none'), 'id' => $id, 'others' => $others];
    }

    /** @return list<array{id:int, wdt:?string, created_at:?string}> expéditions déjà créées pour ce client ce jour-là */
    public function shipmentsOfDay(int $customerId, string $date): array
    {
        return $this->requests->ofDay(ShipmentRequestRepository::SHIPMENT, $customerId, $date);
    }

    /** @return list<int> palettes de ce jour encore en préparation (absentes des documents) */
    public function openPallets(int $customerId, string $date): array
    {
        return $this->paletDeliveryRepository->openPallets($customerId, $date);
    }

    /** Ile zamówień jest w WDT tej wysyłki (0 : WDT bez zamówienia). */
    public function ordersInShipment(int $shipmentId): int
    {
        $wdt = (int) ($this->shippingLogRepository->first(['id' => $shipmentId])['id_wdt'] ?? 0);
        return $wdt > 0 ? count($this->clientOrderRepository->idsByWdt($wdt)) : 0;
    }

    /**
     * Palettes remises « prêtes » par la tablette alors que leur facture existe déjà, sans nouveau carton : elles redeviennent
     * parties, hors de la nouvelle expédition (en cas de doute, elles restent « prêtes » : unsure). @return array<int, string> palette → numéro du WDT
     */
    private function setAsideInvoiced(int $customerId, string $date): array
    {
        $ids = $this->paletDeliveryRepository->readyIds($customerId, $date);
        if (!$ids) return [];
        return $this->transactionManager->execute(function () use ($customerId, $date, $ids) {
            $pallets = $this->paletDeliveryRepository->lockReady($customerId, $date, $ids);
            $done = array_filter($pallets ? $this->paletDeliveryRepository->alreadyInvoiced($pallets, $customerId) : [], static fn($i) => !$i['repack']);
            $sure = array_keys(array_filter($done, static fn($i) => !$i['unsure']));
            if ($sure && !$this->paletDeliveryRepository->markShipped($sure)) throw new CustomException('UPDATE_PALET_DELIVERY_FAILED', 'errors', 500);
            return array_map(static fn($i) => $i['wdt'], $done);
        });
    }

    /** @param array<int, string> $invoiced palette → WDT */
    private static function invoicedText(array $invoiced): string
    {
        return implode(', ', array_map(static fn($id, $wdt) => "paleta {$id} (WDT {$wdt})", array_keys($invoiced), $invoiced));
    }

    /** Palettes facturées dont une partie des cartons a été remplacée : peut-être des cartons sur aucune facture. */
    private function unsureText(array $pallets, int $customerId): string
    {
        $unsure = array_keys(array_filter($pallets ? $this->paletDeliveryRepository->alreadyInvoiced($pallets, $customerId) : [], static fn($i) => $i['unsure']));
        return $unsure ? ' Sprawdź paletę ' . implode(', ', $unsure) . ' : część kartonów wymieniono, więc mogą być na niej kartony, których nie ma na żadnej fakturze. Przełóż je na nową paletę.' : '';
    }

    /** Cartons facturés sur une palette puis mis sur une autre (retour renvoyé, ou erreur) : à dire, pas à refuser. */
    private function movedText(array $pallets): ?string
    {
        $moved = $pallets ? $this->paletDeliveryRepository->movedAfterInvoice($pallets) : [];
        return $moved ? 'Kartony już raz zafakturowane : ' . implode(' ; ', array_map(static fn($m) => "{$m['cartons']} kart. na palecie {$m['pallet']}, wcześniej paleta {$m['from']} (WDT {$m['wdt']})", $moved))
            . '. Nowa faktura policzy je drugi raz.' : null;
    }

    /** @param array<int, string> $invoiced */
    private static function nothingLeft(array $invoiced): string
    {
        return 'Palety tego klienta na ten dzień już wyjechały i są na fakturze : ' . self::invoicedText($invoiced) . '. Nie ma nic nowego do wysłania. Jeśli towar wrócił i ma jechać jeszcze raz, przełóż kartony na nową paletę.';
    }

    /** Palette déjà facturée qu'on ne peut pas laisser de côté sans rien dire, ou null. */
    private function repackText(array $pallets, int $customerId): ?string
    {
        $repack = array_filter($pallets ? $this->paletDeliveryRepository->alreadyInvoiced($pallets, $customerId) : [], static fn($i) => $i['repack']);
        return $repack ? 'Już na fakturze : ' . self::invoicedText(array_map(static fn($i) => $i['wdt'], $repack))
            . '. Druga wysyłka tej samej palety to druga faktura za ten sam towar. Kartony, których nie ma na tej fakturze, przełóż na nową paletę i spróbuj ponownie.' : null;
    }

    /** Aucun carton sur les palettes prêtes, ou null. */
    private function emptyText(array $pallets): ?string
    {
        return $this->paletDeliveryRepository->cartonsOn($pallets) === 0
            ? 'Na gotowych paletach nie ma żadnego kartonu (paleta ' . implode(', ', $pallets) . '). Zeskanuj kartony i spróbuj ponownie.' : null;
    }

    /** Palettes à expédier, verrouillées ; refus clair quand rien ne peut partir. $ids : readyIds, $invoiced : setAsideInvoiced. @return list<int> */
    private function readyPallets(int $customerId, string $date, array $ids, array $invoiced): array
    {
        $pallets = $this->paletDeliveryRepository->lockReady($customerId, $date, array_values(array_diff($ids, array_keys($invoiced))));
        if (!$pallets && $invoiced) throw new CustomException(self::nothingLeft($invoiced) . $this->unsureText(array_keys($invoiced), $customerId), 'errors', 409);
        if (!$pallets) {
            $done = $this->shipmentsOfDay($customerId, $date);
            throw new CustomException($done
                ? 'Palety tego klienta na ten dzień już wyjechały (wysyłka #' . $done[0]['id'] . ($done[0]['wdt'] ? ', WDT ' . $done[0]['wdt'] : '') . '). Nie ma nic nowego do wysłania.'
                : 'Klient nie ma gotowych palet na ten dzień. Zamknij paletę na tablecie pakowania i spróbuj ponownie.', 'errors', 409);
        }
        if ($empty = $this->emptyText($pallets)) throw new CustomException($empty, 'errors', 409);
        if ($repack = $this->repackText($pallets, $customerId)) throw new CustomException($repack, 'errors', 409);
        // Remise « prête » par la tablette depuis setAsideInvoiced (pendant la lecture du cennik) : jamais une seconde facture.
        if ($late = $this->paletDeliveryRepository->alreadyInvoiced($pallets, $customerId)) {
            throw new CustomException('W trakcie tworzenia tablet zmienił palety, które są już na fakturze : ' . self::invoicedText(array_map(static fn($i) => $i['wdt'], $late)) . '. Dokumenty nie powstały, spróbuj ponownie.', 'errors', 409);
        }
        if ($held = $this->heldText($pallets)) throw new CustomException($held, 'errors', 409);
        return $pallets;
    }

    /** Parties bloquées par la qualité sur ces palettes, ou null. */
    private function heldText(array $pallets): ?string
    {
        $held = $this->holds->heldOnPallets($pallets);
        return $held ? 'Na paletach są wstrzymane partie : ' . implode(' ; ', array_map(static fn($h) => $h['product'] . ', partia ' . ($h['lot_code'] ?: '—') . ', paleta ' . $h['id_palet'], $held))
            . '. Zdejmij te kartony albo poproś Jakość o zwolnienie partii.' : null;
    }

    /** Produits à 0 sur le WDT (hors commandes gratuites), ou null. */
    private function zeroPriceText(array $rows, array $orderIds): ?string
    {
        $zero = $this->wdtProductRepository->zeroPriced($rows, array_map('intval', $orderIds));
        return $zero ? 'Na WDT byłaby cena 0 : ' . implode(', ', $zero) . '. Wpisz cenę w cenniku klienta albo oznacz zamówienie jako darmowe.' : null;
    }

    /**
     * Contrôle avant l'envoi : ce qui empêchera la création (blocked) ou fera refuser la facture plus tard (warning).
     * Lecture seule. @return array{blocked?:string, warning?:string}
     */
    public function obstacles(int $customerId, string $date): array
    {
        $customer = $this->clientRepository->first(['id' => $customerId]);
        if ($customer && $customer['tax_number'] === null) return ['blocked' => self::NO_VAT];
        $pallets = $this->paletDeliveryRepository->readyIds($customerId, $date);
        if ($repack = $this->repackText($pallets, $customerId)) return ['blocked' => $repack];
        // Palety już zafakturowane, bez nowych kartonów : zostaną pominięte (setAsideInvoiced).
        $invoiced = array_map(static fn($i) => $i['wdt'], $pallets ? $this->paletDeliveryRepository->alreadyInvoiced($pallets, $customerId) : []);
        $unsure = $this->unsureText(array_keys($invoiced), $customerId);
        $pallets = array_values(array_diff($pallets, array_keys($invoiced)));
        if ($invoiced && !$pallets) return ['blocked' => self::nothingLeft($invoiced) . $unsure];
        if ($pallets && $empty = $this->emptyText($pallets)) return ['blocked' => $empty];
        if ($held = $this->heldText($pallets)) return ['blocked' => $held];
        if ($customer && empty($customer['franchisee_uid']) && $pallets) {
            // Zaległe zamówienie darmowe może jeszcze dołączyć do wysyłki : liczone tutaj, sprawdzane dokładnie przy tworzeniu.
            $orders = [...array_column($this->clientOrderRepository->ordersForWdt($customerId, $date), 'id'), ...array_column($this->clientOrderRepository->lateOpenOrders($customerId, $date), 'id'),
                ...array_column($this->clientOrderRepository->lateOpenOrders($customerId, $date, true), 'id')];
            if ($zero = $this->zeroPriceText($this->wdtProductRepository->selectForStandardShipping($customerId, $pallets), $orders)) return ['blocked' => $zero];
        }
        $warnings = array_filter([
            $invoiced ? 'Pominiemy palety, które są już na fakturze : ' . self::invoicedText($invoiced) . '. Ich towaru nie będzie na nowych dokumentach.' . $unsure : null,
            $this->movedText($pallets),
            $customer && trim((string) $customer['tax_number']) === '' ? 'Klient ma pusty numer VAT : KSeF odrzuci fakturę WDT. Uzupełnij go w kartotece klienta przed wysyłką.' : null]);
        return $warnings ? ['warning' => implode(' ', $warnings)] : [];
    }

    /** Données sans lesquelles un document serait vide : dites avant d'écrire quoi que ce soit. */
    private static function assertComplete(array $customer, array $company, array $carrier, array $vehicle): void
    {
        if (!$customer) throw new CustomException('Nie znaleziono klienta.', 'errors', 404);
        if ($customer['tax_number'] === null) throw new CustomException(self::NO_VAT, 'errors', 422);
        if (!$company) throw new CustomException('Brak danych firmy na dokumentach (Ustawienia). Uzupełnij je, potem utwórz dokumenty.', 'errors', 422);
        if (!$carrier || !$vehicle) throw new CustomException('Wybierz przewoźnika i pojazd z listy (wybrany już nie istnieje).', 'errors', 422);
    }

    private function createShipping(array $data, int $customerId, string $date, string $key)
    {
        $data['id_customer'] = $customerId;
        $shipped = [];
        $wdtId = 0;
        $integrated = false;
        $network = false;
        // Commandes du jour décochées dans l'assistant (repris de ProductionApp) : ni WDT, ni statut, ni avis à la boutique ;
        // absentes aussi du document de différences. Les marchandises des documents restent celles des palettes.
        $excluded = array_values(array_filter(array_map('intval', is_array($data['exclude_order_ids'] ?? null) ? $data['exclude_order_ids'] : [])));
        if ($excluded) {
            $orders = $this->clientOrderRepository;
            $day = array_map('intval', array_column($orders->ordersForWdt((int) $data['id_customer'], (string) $data['shipping_date']), 'id'));
            // Wszystkie zamówienia dnia mogą zostać, gdy jedzie zaległe albo późniejsze (np. palety zamówienia przeniesionego na inną datę).
            $attached = static fn(mixed $ids, bool $later) => is_array($ids) ? $orders->lateOpenIds($ids, $date, $customerId, $later) : [];
            if ($day && !array_diff($day, $excluded) && !$attached($data['late_ship_ids'] ?? null, false) && !$attached($data['early_ship_ids'] ?? null, true)) {
                throw new CustomException('Zostaw co najmniej jedno zamówienie tego dnia albo pomiń klienta.', 'errors', 422);
            }
        }
        $invoiced = $this->setAsideInvoiced($customerId, $date);
        $customer = $this->clientRepository->first(['id' => $customerId]);
        // Cennik de la boutique avant la transaction : jusqu'à 20 s d'attente sans aucun verrou sur les tables.
        $shopPrices = !empty($customer['franchisee_uid']) && $this->requests->hasReadyPallets($customerId, $date) ? $this->prices->fetch($customerId, $date) : null;
        $confirmed = is_array($data['confirm_stored_prices'] ?? null) ? array_map('intval', $data['confirm_stored_prices']) : [];
        $ids = [];
        // Pas de fonction fléchée ici : elle copierait $shipped, $wdtId… et aucun avis ne partirait.
        $create = function () use ($data, $excluded, $customerId, $date, $key, $shopPrices, $confirmed, $invoiced, &$ids, &$shipped, &$wdtId, &$integrated, &$network) {
            $pallets = $this->readyPallets($customerId, $date, $ids, $invoiced);

            $carrier_sec_data = [
                'id_carrier_sec' => null,
                'carrier_sec_name' => "",
                'carrier_sec_address_1' => "",
                'carrier_sec_address_2' => "",
                'carrier_sec_regis_num' => "",
                'id_carrier_sec_vehicle' => null
            ];

            if (isset($data['id_carrier_sec']) && $data['id_carrier_sec'] != "-1") {
                $carrier_sec_resp = $this->carrierRepository->first(['id' => $data['id_carrier_sec']]);
                $carrier_sec_vehicle_resp = $this->carrierVehicleRepository->first(['id' => $data['id_carrier_sec_vehicle']]);
                if (!$carrier_sec_resp || !$carrier_sec_vehicle_resp) throw new CustomException('Wybierz dodatkowego przewoźnika i jego pojazd z listy.', 'errors', 422);
                $carrier_sec_data = [
                    'id_carrier_sec' => $data['id_carrier_sec'],
                    'carrier_sec_name' => $carrier_sec_resp['name'],
                    'carrier_sec_address_1' => $carrier_sec_resp['street'] . ", " . $carrier_sec_resp['street_num'],
                    'carrier_sec_address_2' => $carrier_sec_resp['zip'] . ", " . $carrier_sec_resp['town'],
                    'carrier_sec_regis_num' => $carrier_sec_vehicle_resp['regis_num'],
                    'id_carrier_sec_vehicle' => $data['id_carrier_sec_vehicle']
                ];
            }

            $carrier_data = $this->carrierRepository->first(['id' => $data['id_carrier']]);
            $carrier_vehicle_data = $this->carrierVehicleRepository->first(['id' => $data['id_carrier_vehicle']]);

            $erp_company_data = $this->erpCompanyDataRepository->first(['id' => 1]);
            $customer_data = $this->clientRepository->first(['id' => $data['id_customer']]);
            self::assertComplete($customer_data, $erp_company_data, $carrier_data, $carrier_vehicle_data);

            // Pozycje WDT przed pierwszym zapisem : brak ceny sklepu zatrzymuje wszystko, zanim powstanie jakikolwiek dokument.
            $rows = $this->wdtProductRepository->selectForStandardShipping($customerId, $pallets);
            if (!empty($customer_data['franchisee_uid']) && $shopPrices === null) throw new CustomException('Palety zmieniły się w trakcie tworzenia. Nic nie powstało, spróbuj ponownie.', 'errors', 409);
            // Cena 0 z cennika ERP : żaden dokument nie powstaje. Sklep franczyzy ma własny cennik (ShipmentPrices).
            if ($shopPrices === null) {
                $sent = array_diff(array_map(static fn($o) => (int) $o['id'], $this->clientOrderRepository->ordersForWdt($customerId, $date)), $excluded);
                $late = is_array($data['late_ship_ids'] ?? null) ? $this->clientOrderRepository->lateOpenIds($data['late_ship_ids'], $date, $customerId) : [];
                $early = is_array($data['early_ship_ids'] ?? null) ? $this->clientOrderRepository->lateOpenIds($data['early_ship_ids'], $date, $customerId, true) : [];
                if ($zero = $this->zeroPriceText($rows, [...$sent, ...$late, ...$early])) throw new CustomException($zero . ' Dokumenty nie powstały.', 'errors', 409);
            }
            $priced = $shopPrices !== null ? $this->prices->apply($rows, $shopPrices, $confirmed) : ['rows' => $rows, 'source' => 'card', 'reason' => null, 'stored' => []];

            $resInsertSelectWz = $this->wzRepository->insertSelect([
                "id_customer" => $data['id_customer'],
                "consignor_name" => $erp_company_data['wz_company_name'],
                "consignor_address_1" => $erp_company_data['wz_company_address_1'],
                "consignor_address_2" => $erp_company_data['wz_company_address_2'],
                "consignee_name" => $customer_data['company'],
                "consignee_address_1" => ($customer_data['fac_street'] . ", " . $customer_data['fac_street_num']),
                "consignee_address_2" => $customer_data['fac_zip'] . " " . $customer_data['fac_town'] . ", " . $customer_data['fac_country'],
                "consignor_nip" => $erp_company_data['wz_company_nip'],
                "consignor_bank_1" => $erp_company_data['wz_company_bank_1'],
                "consignor_bank_2" => $erp_company_data['wz_company_bank_2'],
                "consignor_swift" => $erp_company_data['wz_company_swift'],
                "consignee_nip" => $customer_data['tax_number'],
                "established_date" => $data['shipping_date']
            ]);
            if (!$resInsertSelectWz) {
                throw new CustomException("INSERT_WZ_FAILED", 'errors', 500);
            }
            $wzInsertedId = $resInsertSelectWz;

            $resInsertWzProduct = $this->wzProductRepository->insertSelectForStandardShipping([
                "id_wz" => $wzInsertedId
            ], $pallets);
            if (!$resInsertWzProduct) {
                throw new CustomException("INSERT_WZ_PRODUCT_FAILED", 'errors', 500);
            }
            // P8 : les remplacements de réclamation emballés pour ce client partent avec ce WZ → « Wysłane ».
            $this->returns->markShippedWithWz((int) $data['id_customer'], (string) $data['shipping_date']);

            $resInsertCMR = $this->cmrRepository->insertSelect([
                "id_document_wz" => $wzInsertedId,
                "id_customer" => $data['id_customer'],
                "id_carrier" => $data['id_carrier'],
                "id_carrier_sec" => $carrier_sec_data['id_carrier_sec'],
                "consignor_name" => $erp_company_data['cmr_company_name'],
                "consignor_address_1" => $erp_company_data['cmr_company_address_1'],
                "consignor_address_2" => $erp_company_data['cmr_company_address_2'],
                "consignee_name" => $customer_data['company'],
                "consignee_address_1" => $customer_data['fac_street'] . ", " . $customer_data['fac_street_num'],
                "consignee_address_2" => $customer_data['fac_zip'] . " " . $customer_data['fac_town'] . ", " . $customer_data['fac_country'],
                "delivery_place" => $customer_data['fac_zip'] . " " . $customer_data['fac_town'] . ", " . $customer_data['fac_country'],
                "taking_over_place" => $erp_company_data['cmr_taking_over_place'],
                "carrier_name" => $carrier_data['name'],
                "carrier_address_1" => $carrier_data['street'] . ", " . $carrier_data['street_num'],
                "carrier_address_2" => $carrier_data['zip'] . ", " . $carrier_data['town'],
                "carrier_regis_num" => $carrier_vehicle_data['regis_num'],
                "id_carrier_vehicle" => $data['id_carrier_vehicle'],
                "carrier_sec_name" => $carrier_sec_data['carrier_sec_name'],
                "carrier_sec_address_1" => $carrier_sec_data['carrier_sec_address_1'],
                "carrier_sec_address_2" => $carrier_sec_data['carrier_sec_address_2'],
                "carrier_sec_regis_num" => $carrier_sec_data['carrier_sec_regis_num'],
                "id_carrier_sec_vehicle" => $carrier_sec_data['id_carrier_sec_vehicle'],
                "sender_instructions" => $erp_company_data['cmr_sender_instruction'],
                "carrier_reservation_observation" => $erp_company_data['cmr_carrier_reservation_observation'],
                "established_in" => $erp_company_data['cmr_established_in'],
                "established_date" => $data['shipping_date']
            ]);

            if (!$resInsertCMR) {
                throw new CustomException("INSERT_CMR_FAILED", 'errors', 500);
            }

            $cmrInsertedId = $resInsertCMR;

            $resInsertCMRPackages = $this->cmrPackagesRepository->insertSelectBasedOnWz([
                'id_document_cmr' => $cmrInsertedId,
                'id_document_wz' => $wzInsertedId
            ]);
            if (!$resInsertCMRPackages) {
                throw new CustomException("INSERT_CMR_PACKAGES_FAILED", 'errors', 500);
            }

            $wdtNumber = $this->wdtRepository->nextNumber($customerId, $date);
            $resInsertWDT = $this->wdtRepository->insertSelectForStandardShipping([
                "doc_num" => $wdtNumber,
                "id_customer" => $data['id_customer'],
                "consignor_name" => $erp_company_data['wdt_company_name'],
                "consignor_address_1" => $erp_company_data['wdt_company_address_1'],
                "consignor_address_2" => $erp_company_data['wdt_company_address_2'],
                "consignor_nip" => $erp_company_data['wdt_company_nip'],
                "consignor_bank" => $erp_company_data['wdt_company_bank_1'],
                "consignor_swift" => $erp_company_data['wdt_company_swift'],
                "established_date" => $data['shipping_date'],
                "consignee_name" => $customer_data['company'],
                "consignee_address_1" => ($customer_data['fac_street'] . ", " . $customer_data['fac_street_num']),
                "consignee_address_2" => $customer_data['fac_zip'] . " " . $customer_data['fac_town'] . ", " . $customer_data['fac_country'],
                "consignee_nip" => $customer_data['tax_number'],
                "invoiced_date" => $data['shipping_date'],
                "shipping_date" => $data['shipping_date'],
                "palette_nums" => implode(',', array_map(static fn(int $p) => ' ' . $p, $pallets)),
                "total_net" => number_format(array_sum(array_map(static fn($r) => (float) $r['total_net'], $priced['rows'])), 2, '.', ''),
                "id_document_wz" => $wzInsertedId
            ]);
            if (!$resInsertWDT) {
                throw new CustomException("INSERT_WDT_FAILED", 'errors', 500);
            }
            $wdtInsertedId = $resInsertWDT;
            $wdtId = (int) $wdtInsertedId;
            $this->wdtRepository->reserveNumber($wdtNumber, $wdtId);
            $integrated = !empty($customer_data['franchisee_uid']);
            $network = $integrated || !empty($customer_data['franchise_network_id']);

            foreach ($priced['rows'] as $product) {
                if (!$this->wdtProductRepository->insert(['id_document_wdt' => $wdtId] + $product)) {
                    throw new CustomException("INSERT_WDT_PRODUCT_FAILED", 'errors', 500);
                }
            }

            $resInsertDifference = $this->orderShippingDifferenceRepository->insert([
                'id_customer' => $data['id_customer'],
                'consignor_name' => $erp_company_data['cmr_company_name'],
                'consignor_address_1' => $erp_company_data['cmr_company_address_1'],
                'consignor_address_2' => $erp_company_data['cmr_company_address_2'],
                'consignor_nip' => $erp_company_data['wdt_company_nip'],
                'consignee_name' => $customer_data['company'],
                'consignee_address_1' => ($customer_data['fac_street'] . ", " . $customer_data['fac_street_num']),
                'consignee_address_2' => $customer_data['fac_zip'] . " " . $customer_data['fac_town'] . ", " . $customer_data['fac_country'],
                'consignee_nip' => $customer_data['tax_number'],
                'established_date' => $data['shipping_date']
            ]);
            if (!$resInsertDifference) {
                throw new CustomException("INSERT_ORDER_SHIPPING_DIFFERENCE_FAILED", 'errors', 500);
            }

            $diffInsertedId = $resInsertDifference;

            $resInsertShipmentLog = $this->shippingLogRepository->insert([
                'shipment_date' => $data['shipping_date'],
                'id_customer' => $data['id_customer'],
                'id_wz' => $wzInsertedId,
                'id_cmr' => $cmrInsertedId,
                'id_wdt' => $wdtInsertedId,
                'id_diff' => $diffInsertedId,
                'id_employee' => 1
            ]);
            if (!$resInsertShipmentLog) {
                throw new CustomException("INSERT_SHIPMENT_LOG_FAILED", 'errors', 500);
            }
            $shipmentLogId = $resInsertShipmentLog;
            // [311] Wystawca wysyłki (osoba zalogowana) : jej zapisany podpis trafia do pola 22 CMR.
            $issuer = function_exists('user') ? (int) (user('id') ?: 0) : 0;
            if ($issuer > 0) $this->cmrSignatures->setIssuer((int) $shipmentLogId, $issuer);

            $this->shipmentPackagingService->createSnapshot(
                (int)$shipmentLogId,
                (int)$wzInsertedId,
                1
            );
            $this->cmrPackagesRepository->completeWeights((int) $cmrInsertedId, (int) $shipmentLogId, count($pallets));

            if (!$this->paletDeliveryRepository->markShipped($pallets)) {
                throw new CustomException("UPDATE_PALET_DELIVERY_FAILED", 'errors', 500);
            }
            $this->requests->insert(['request_key' => $key, 'kind' => ShipmentRequestRepository::SHIPMENT, 'id_shipment' => (int) $shipmentLogId, 'id_customer' => $customerId,
                'shipping_date' => $date, 'pallet_ids' => json_encode($pallets), 'price_source' => $priced['source'], 'price_reason' => $priced['reason'],
                'stored_price_products' => $priced['stored'] ? json_encode($priced['stored']) : null, 'created_by' => $issuer ?: null]);

            $resUpdateOrder = $this->clientOrderRepository->updateWdtIdByShippingDateAndCustomer($wdtInsertedId, $data['shipping_date'], $data['id_customer'], $excluded);
            if (!$resUpdateOrder) {
                throw new CustomException("UPDATE_ORDER_FAILED", 'errors', 500);
            }
            // Commandes en retard dont la marchandise part aujourd'hui : dans ce WDT (différences, avis à la boutique, livraison).
            $lateShipped = is_array($data['late_ship_ids'] ?? null) ? $this->clientOrderRepository->attachLateToWdt((int) $wdtInsertedId, $data['late_ship_ids'], $date, $customerId) : [];
            if (is_array($data['early_ship_ids'] ?? null)) $this->clientOrderRepository->attachLateToWdt((int) $wdtInsertedId, $data['early_ship_ids'], $date, $customerId, true);
            // Ta wysyłka jest już w dzienniku : wcześniejsza tego dnia = drugi odjazd, zwykle bez własnych zamówień.
            if (empty($data['allow_no_order']) && !$this->clientOrderRepository->idsByWdt((int) $wdtInsertedId) && count($this->shipmentsOfDay($customerId, $date)) < 2) {
                throw new CustomException('Klient nie ma otwartego zamówienia na ten dzień (przeniesione na inną datę albo zarchiwizowane). Dokumenty nie powstały.', 'errors', 409, ['code' => 'NO_ORDER']);
            }

            $resInsertShippingDifferenceProduct = $this->differenceSettlementService->storeForWdt((int) $diffInsertedId, (int) $wdtInsertedId, true);
            if (!$resInsertShippingDifferenceProduct) {
                throw new CustomException("INSERT_SHIPPING_DIFFERENCE_PRODUCT_FAILED", 'errors', 500);
            }
            // Drugi odjazd tego dnia bez własnych zamówień : liczy się w dokumencie różnic pierwszego (jedno pismo do klienta, nie dwa sprzeczne).
            if ($this->orderShippingDifferenceProductRepository->leadDifferenceOfWdt((int) $wdtInsertedId) !== null) $this->differences->refresh((int) $diffInsertedId);

            $shipped = $this->fulfilment->markShippedByWdt((int) $wdtInsertedId, 'Wyślij dzień : dokumenty wysyłki ' . $data['shipping_date']);
            // [442] Commandes en retard déjà parties plus tôt (« już wyjechało ») : seulement fermées (« W transporcie »), sans
            // rattachement au WDT (ni ses produits ni le document de différences ne changent) ni avis à la boutique.
            if (!empty($data['late_order_ids']) && is_array($data['late_order_ids'])) {
                $data['late_order_ids'] = array_diff(array_map('intval', $data['late_order_ids']), $lateShipped);
                $this->fulfilment->closeLate($data['late_order_ids'], 'shipped', (string) $data['shipping_date'], (int) $data['id_customer'],
                    'Wyślij dzień ' . $data['shipping_date'] . ' : zaległe zamówienie zamknięte razem z wysyłką (WDT ' . (int) $wdtInsertedId . ')');
            }

            return $shipmentLogId;
        };
        $id = $this->requests->numbering(function () use ($create, $customerId, $date, &$ids) {
            $ids = $this->paletDeliveryRepository->readyIds($customerId, $date);
            return $this->transactionManager->execute($create);
        });
        $this->notify((int) $id, $wdtId, $data, (bool) $shipped, $integrated, $network);
        return $id;
    }

    /** Avis après la validation : boutique (file) ou e-mail avec le WZ ; ne lève jamais, et rejouable sans doublon. */
    private function notify(int $id, int $wdtId, array $data, bool $shipped, bool $integrated, bool $network): void
    {
        // Après la validation : un avis non mis en file ne doit jamais annuler les documents. Une seule livraison pour tout
        // le WDT (commandes du jour avec référence franchise, contrat groupé) ; l'étape de l'assistant vaut confirmation.
        if ($id && $wdtId > 0 && ($shipped || $integrated)) {
            try {
                $orderIds = $this->clientOrderRepository->idsByWdt($wdtId);
                // Déjà annoncée (demande rejouée) : la livraison garde sa clé, rien n'est remis en file.
                $announced = array_values(array_filter($orderIds, fn(int $o) => !empty($this->clientOrderRepository->first(['id' => $o])['shipment_key'])));
                $this->lastShopNotices = $announced ? array_map(static fn(int $o) => ['id_order' => $o, 'status' => 'queued', 'code' => null], $announced)
                    : ($orderIds ? $this->fulfilment->queueShopNotices($orderIds)
                    // Second départ du jour sans commande à rattacher : le sklep ne reçoit rien pour ce WDT.
                    : [['id_order' => 0, 'status' => 'error', 'code' => 'WDT_WITHOUT_ORDERS', 'message' => 'WDT bez zamówienia : sklep nie wie o tej wysyłce, napisz albo zadzwoń do niego (lista : Stan wysyłek)']]);
                foreach ($this->lastShopNotices as &$n) {
                    // Domówienie : l'avis ne connaît que « reference » ; sans clé, la boutique ne sait pas qu'il est parti.
                    if (!in_array($n['code'], ['NOT_IN_SHIPMENT', 'MISSING_ORDER_KEY'], true) || !$n['id_order']) continue;
                    if (empty($this->clientOrderRepository->first(['id' => $n['id_order']])['supplement_order_key'])) continue;
                    $n = ['id_order' => $n['id_order'], 'status' => 'error', 'code' => 'SUPPLEMENT_NOT_ANNOUNCED', 'message' => 'domówienie #' . $n['id_order'] . ' : sklep nie wie, że wyjechało — powiadom go sam'];
                }
                unset($n);
            } catch (\Throwable $e) {
                $this->lastShopNotices = [['id_order' => 0, 'status' => 'error', 'code' => 'SHOP_NOTICE_FAILED']];
            }
        }
        // E-mail avec le WZ (client hors réseau) : après la validation, jamais bloquant, une fois par WDT. Sans choix
        // explicite de l'assistant (shipment_mail = true), rien n'est préparé.
        if ($id && $wdtId > 0 && !$network) {
            try {
                $this->lastShipmentMail = $this->shipmentMail->forShipment((int) $id, ($data['shipment_mail'] ?? false) === true,
                    function_exists('operator_name') && operator_name() !== null ? 'Wyślij dzień : ' . operator_name() : 'Wyślij dzień');
            } catch (\Throwable $e) {
                error_log('[shipment-mail] ' . get_class($e));
                $this->lastShipmentMail = ['status' => 'error', 'reason' => 'Nie udało się przygotować e-maila z WZ.'];
            }
        }
    }

    /** @return list<array{id_order:int, status:string, code:?string}> */
    public function lastShopNotices(): array
    {
        return $this->lastShopNotices;
    }

    /** @return ?array{status:string, reason:?string} null : client du réseau (pas d'e-mail WZ) */
    public function lastShipmentMail(): ?array
    {
        return $this->lastShipmentMail;
    }

    /** WZ i CMR zwrotu : te same zasady co insertNewShipping (jedno tworzenie naraz, klucz żądania, tylko kartony jeszcze niewysłane). */
    public function insertNewComplaint($data)
    {
        [$customerId, $date, $key] = self::request($data);
        $kind = ShipmentRequestRepository::RETURN;
        return $this->requests->exclusive($kind, $customerId, $date, fn() => $this->existing($kind, $key, $customerId, $date)
            ?? $this->requests->numbering(fn() => $this->createComplaint($data, $customerId, $date, $key)));
    }

    private function createComplaint(array $data, int $customerId, string $date, string $key)
    {
        return $this->transactionManager->execute(function () use ($data, $customerId, $date, $key) {
            $cartons = $this->cartonStockComplaintRepository->lockReady($customerId, $date);
            if (!$cartons) throw new CustomException('Ten klient nie ma kartonów zwrotu czekających na wysyłkę tego dnia (dokumenty mogły już powstać). Odśwież stronę.', 'errors', 409);

            $carrier_sec_data = [
                'id_carrier_sec' => null,
                'carrier_sec_name' => "",
                'carrier_sec_address_1' => "",
                'carrier_sec_address_2' => "",
                'carrier_sec_regis_num' => "",
                'id_carrier_sec_vehicle' => null
            ];

            if (isset($data['id_carrier_sec']) && $data['id_carrier_sec'] != "-1") {
                $carrier_sec_resp = $this->carrierRepository->first(['id' => $data['id_carrier_sec']]);
                $carrier_sec_vehicle_resp = $this->carrierVehicleRepository->first(['id' => $data['id_carrier_sec_vehicle']]);
                if (!$carrier_sec_resp || !$carrier_sec_vehicle_resp) throw new CustomException('Wybierz dodatkowego przewoźnika i jego pojazd z listy.', 'errors', 422);
                $carrier_sec_data = [
                    'id_carrier_sec' => $data['id_carrier_sec'],
                    'carrier_sec_name' => $carrier_sec_resp['name'],
                    'carrier_sec_address_1' => $carrier_sec_resp['street'] . ", " . $carrier_sec_resp['street_num'],
                    'carrier_sec_address_2' => $carrier_sec_resp['zip'] . ", " . $carrier_sec_resp['town'],
                    'carrier_sec_regis_num' => $carrier_sec_vehicle_resp['regis_num'],
                    'id_carrier_sec_vehicle' => $data['id_carrier_sec_vehicle']
                ];
            }

            $carrier_data = $this->carrierRepository->first(['id' => $data['id_carrier']]);
            $carrier_vehicle_data = $this->carrierVehicleRepository->first(['id' => $data['id_carrier_vehicle']]);

            $erp_company_data = $this->erpCompanyDataRepository->first(['id' => 1]);
            $customer_data = $this->clientRepository->first(['id' => $data['id_customer']]);
            self::assertComplete($customer_data, $erp_company_data, $carrier_data, $carrier_vehicle_data);

            $resInsertSelectWz = $this->wzRepository->insertSelect([
                "id_customer" => $data['id_customer'],
                "consignor_name" => $erp_company_data['wz_company_name'],
                "consignor_address_1" => $erp_company_data['wz_company_address_1'],
                "consignor_address_2" => $erp_company_data['wz_company_address_2'],
                "consignee_name" => $customer_data['company'],
                "consignee_address_1" => ($customer_data['fac_street'] . ", " . $customer_data['fac_street_num']),
                "consignee_address_2" => $customer_data['fac_zip'] . " " . $customer_data['fac_town'] . ", " . $customer_data['fac_country'],
                "consignor_nip" => $erp_company_data['wz_company_nip'],
                "consignor_bank_1" => $erp_company_data['wz_company_bank_1'],
                "consignor_bank_2" => $erp_company_data['wz_company_bank_2'],
                "consignor_swift" => $erp_company_data['wz_company_swift'],
                "consignee_nip" => $customer_data['tax_number'],
                "established_date" => $data['shipping_date']
            ]);
            if (!$resInsertSelectWz) {
                throw new CustomException("INSERT_WZ_FAILED", 'errors', 500);
            }
            $wzInsertedId = $resInsertSelectWz;

            $resInsertWzProduct = $this->wzProductRepository->insertSelectForComplaintShipping([
                "id_wz" => $wzInsertedId
            ], $cartons);
            if (!$resInsertWzProduct) {
                throw new CustomException("INSERT_WZ_PRODUCT_FAILED", 'errors', 500);
            }

            $resInsertCMR = $this->cmrRepository->insertSelect([
                "id_document_wz" => $wzInsertedId,
                "id_customer" => $data['id_customer'],
                "id_carrier" => $data['id_carrier'],
                "id_carrier_sec" => $carrier_sec_data['id_carrier_sec'],
                "consignor_name" => $erp_company_data['cmr_company_name'],
                "consignor_address_1" => $erp_company_data['cmr_company_address_1'],
                "consignor_address_2" => $erp_company_data['cmr_company_address_2'],
                "consignee_name" => $customer_data['company'],
                "consignee_address_1" => $customer_data['fac_street'] . ", " . $customer_data['fac_street_num'],
                "consignee_address_2" => $customer_data['fac_zip'] . " " . $customer_data['fac_town'] . ", " . $customer_data['fac_country'],
                "delivery_place" => $customer_data['fac_zip'] . " " . $customer_data['fac_town'] . ", " . $customer_data['fac_country'],
                "taking_over_place" => $erp_company_data['cmr_taking_over_place'],
                "carrier_name" => $carrier_data['name'],
                "carrier_address_1" => $carrier_data['street'] . ", " . $carrier_data['street_num'],
                "carrier_address_2" => $carrier_data['zip'] . ", " . $carrier_data['town'],
                "carrier_regis_num" => $carrier_vehicle_data['regis_num'],
                "id_carrier_vehicle" => $data['id_carrier_vehicle'],
                "carrier_sec_name" => $carrier_sec_data['carrier_sec_name'],
                "carrier_sec_address_1" => $carrier_sec_data['carrier_sec_address_1'],
                "carrier_sec_address_2" => $carrier_sec_data['carrier_sec_address_2'],
                "carrier_sec_regis_num" => $carrier_sec_data['carrier_sec_regis_num'],
                "id_carrier_sec_vehicle" => $carrier_sec_data['id_carrier_sec_vehicle'],
                "sender_instructions" => $erp_company_data['cmr_sender_instruction'],
                "carrier_reservation_observation" => $erp_company_data['cmr_carrier_reservation_observation'],
                "established_in" => $erp_company_data['cmr_established_in'],
                "established_date" => $data['shipping_date']
            ]);

            if (!$resInsertCMR) {
                throw new CustomException("INSERT_CMR_FAILED", 'errors', 500);
            }

            $cmrInsertedId = $resInsertCMR;

            $resInsertCMRPackages = $this->cmrPackagesRepository->insertSelectBasedOnWz([
                'id_document_cmr' => $cmrInsertedId,
                'id_document_wz' => $wzInsertedId
            ]);
            if (!$resInsertCMRPackages) {
                throw new CustomException("INSERT_CMR_PACKAGES_FAILED", 'errors', 500);
            }


            $resInsertShipmentLog = $this->complaintShipmentLogRepository->insert([
                'shipment_date' => $data['shipping_date'],
                'id_customer' => $data['id_customer'],
                'id_wz' => $wzInsertedId,
                'id_cmr' => $cmrInsertedId,
                'id_employee' => 1
            ]);
            if (!$resInsertShipmentLog) {
                throw new CustomException("INSERT_SHIPMENT_LOG_FAILED", 'errors', 500);
            }
            $shipmentLogId = $resInsertShipmentLog;

            if (!$this->cartonStockComplaintRepository->markShipped($cartons)) {
                throw new CustomException("UPDATE_PALET_DELIVERY_FAILED", 'errors', 500);
            }
            $user = function_exists('user') ? (int) (user('id') ?: 0) : 0;
            $this->requests->insert(['request_key' => $key, 'kind' => ShipmentRequestRepository::RETURN, 'id_shipment' => (int) $shipmentLogId, 'id_customer' => $customerId,
                'shipping_date' => $date, 'created_by' => $user ?: null]);

            return $shipmentLogId;
        });
    }

}
