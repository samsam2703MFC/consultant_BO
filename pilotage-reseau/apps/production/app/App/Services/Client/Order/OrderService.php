<?php

namespace App\Services\Client\Order;

use App\Domain\Client\Order\CustomerOrderStatus;


use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\CollectorRepository;
use App\Repositories\Client\Order\OrderProductRepository;
use App\Repositories\Client\Order\OrderRepository;
use App\Repositories\Company\ErpCompanyDataRepository;
use App\Repositories\Document\Proforma\ProformaProductRepository;
use App\Repositories\Document\Proforma\ProformaRepository;
use App\Repositories\Product\FinalProductRepository;
use App\Repositories\Product\Price\FinalProductCustomerPriceRepository;
use App\Repositories\Client\Order\OrderChangelogRepository;
use App\Services\Document\ProformaService;
use App\Services\Document\ProformaContentComparator;
use App\Services\Document\ProformaSnapshotPolicy;
use App\Services\Integration\PickingListAuditService;
use App\Services\Notification\AppNotificationService;
use App\Services\Utils\TCPDFService;
use DateTimeImmutable;
use DateTimeZone;

class OrderService
{
    public const STALE_EDIT = 'Zamówienie zmienił w międzyczasie ktoś inny. Otwórz je ponownie i wprowadź swoje zmiany jeszcze raz.';

    private OrderRepository $orderRepository;
    private OrderProductRepository $orderProductRepository;
    private TransactionManager $transactionManager;
    private ProformaProductRepository $proformaProductRepository;
    private CollectorRepository $collectorRepository;
    private ClientRepository $clientRepository;
    private FinalProductRepository $productRepository;
    private ProformaRepository $proformaRepository;
    private ProformaService $proformaService;
    private OrderChangelogRepository $orderChangelogRepository;

    public function __construct(
        OrderRepository           $orderRepository,
        OrderProductRepository    $orderProductRepository,
        TransactionManager        $transactionManager,
        ProformaProductRepository $proformaProductRepository,
        CollectorRepository       $collectorRepository,
        ProformaRepository        $proformaRepository,
        ClientRepository          $clientRepository,
        FinalProductRepository    $finalProductRepository,
        ProformaService           $proformaService,
        private OrderFulfilmentService $fulfilment,
        private FinalProductCustomerPriceRepository $finalProductCustomerPriceRepository,
        OrderChangelogRepository $orderChangelogRepository,
        private PickingListAuditService $pickingListAuditService,
        private AppNotificationService $appNotificationService,
        private \App\Repositories\Client\Order\OrderCollectIssueRepository $collectIssues,
        private \App\Services\Document\ProformaPaidService $proformaPaid,
    )
    {
        $this->orderRepository = $orderRepository;
        $this->orderProductRepository = $orderProductRepository;
        $this->transactionManager = $transactionManager;
        $this->proformaProductRepository = $proformaProductRepository;
        $this->collectorRepository = $collectorRepository;
        $this->proformaRepository = $proformaRepository;
        $this->clientRepository = $clientRepository;
        $this->productRepository = $finalProductRepository;
        $this->proformaService = $proformaService;
        $this->orderChangelogRepository = $orderChangelogRepository;
    }

    public function getPending()
    {
        return array_map(function (array $order): array {
            $context = $this->getProformaContext($order);
            $order['proforma_status'] = $context['status'];
            $order['proforma_stale'] = $context['is_stale'];
            $order['proforma_quantity_difference'] = $context['has_quantity_difference'];
            return $order;
        }, $this->orderRepository->getPending());
    }

    public function getArchived(array $filters = []): array
    {
        return $this->orderRepository->getArchived($filters);
    }

    public function getClientsWithOrders(): array
    {
        return $this->orderRepository->getClientsWithOrders();
    }

    /** Dernière lecture réussie d'un statut chez une boutique (Bin/shipments_retry.php --statuses), ou null. */
    public function lastFranchiseCheck(): ?string
    {
        return $this->orderRepository->lastFranchiseCheck();
    }
    public function validateOrderFromApi($data)
    {
        $existedByReference = $this->orderRepository->first(['reference' => $data['order_key']]);
        if (isset($existedByReference) && !empty($existedByReference)) {
            throw new CustomException("ORDER_ALREADY_EXISTS", 'errors', 500);
        }

        $client = $this->clientRepository->first(['franchisee_code' => $data['franchisee_code']]);
        if (!isset($client) || empty($client)) {
            throw new CustomException("CLIENT_NOT_FOUND", 'errors', 500);
        }

        if (!isset($data['products']) || empty($data['products'])) {
            throw new CustomException("INSERT_ORDER_PRODUCT_ERROR", 'errors', 500);
        }
    }

//    public function insertFromApiWithProforma($data)
    public function insertOrderFromCollector($data)
    {
        if (!is_array($data) || !is_string($data['franchisee_uid'] ?? null) || trim($data['franchisee_uid']) === ''
            || !is_string($data['order_key'] ?? null) || trim($data['order_key']) === '' || strlen($data['order_key']) > 255
            || (isset($data['order_description']) && !is_string($data['order_description']))) {
            throw new CustomException('INVALID_ORDER_DATA', 'errors', 422);
        }
        return $this->transactionManager->execute(function () use ($data) {
            $client = $this->clientRepository->first(['franchisee_uid' => $data['franchisee_uid']]);
            if (!isset($client) || empty($client)) {
                throw new CustomException("CLIENT_NOT_FOUND", 'errors', 500);
            }

            // [445] Idempotent même si deux passages se croisent : la fiche client est verrouillée, puis la commande est
            // cherchée par une lecture verrouillante (dernière version validée) — plus de commande importée deux fois.
            $this->clientRepository->lockForImport((int) $client['id']);
            $existedId = $this->orderRepository->idByCustomerReference((int) $client['id'], (string) $data['order_key']);
            if ($existedId !== null) {
                return $existedId;
            }
            if (empty($data['products']) || !is_array($data['products'])) {
                throw new CustomException("INSERT_ORDER_PRODUCT_ERROR: zamówienie bez pozycji", 'errors', 422);
            }

            [$lines, $unknown] = $this->collectorLines($data['products']);

            // Rien de reconnu : une commande vide serait confirmée à la boutique et personne ne la préparerait.
            if ($lines === []) {
                throw new CustomException('UNKNOWN_ORDER_PRODUCTS: ' . self::skuList($unknown), 'errors', 422);
            }
            if (($client['tax_number'] ?? null) === null) {
                throw new CustomException('MISSING_CLIENT_TAX_NUMBER', 'errors', 422);
            }
            if (empty($data['expected_date'])) {
                throw new CustomException('MISSING_DELIVERY_DATE', 'errors', 422);
            }

            $idOrder = $this->orderRepository->insert([
                'id_customer' => $client['id'],
                'reference' => $data['order_key'],
                'order_batch_key' => $data['order_batch_key'] ?? null,
                'batch_index' => $data['batch_index'] ?? null,
                'invoice_num' => '',
                'status' => CustomerOrderStatus::PENDING,
                'order_description' => $data['order_description'] ?? "",
                'expected_shipping_date' => $data['expected_date'],
                'create_order_date' => $data['order_date'],
                'standard_price_list' => 0
            ]);
            if (!$idOrder) throw new CustomException("INSERT_ORDER_ERROR", 'errors', 500);

            $this->orderChangelogRepository->log([
                'id_order'    => $idOrder,
                'id_user'     => null,
                'action_type' => 'create',
                'source'      => 'api',
            ]);

            // Produit inconnu : la ligne reste hors commande (comme avant) mais le cas va dans Stan wysyłek.
            foreach ($unknown as $orderProduct) {
                $sku = is_scalar($orderProduct['sku'] ?? null) ? (string) $orderProduct['sku'] : '';
                $name = is_string($orderProduct['name'] ?? null) ? ' (' . $orderProduct['name'] . ')' : '';
                $this->collectIssues->record('unknown_product', (string) $data['franchisee_uid'], (int) $client['id'], (string) $data['order_key'],
                    'Zamówienie ' . $data['order_key'] . ' : produkt SKU ' . ($sku !== '' ? $sku : '?') . $name
                    . ' nie istnieje w ERP — pozycja pominięta (' . (int) (self::collectorNumber($orderProduct['pack_quantity'] ?? null) ?? 0) . ' kart.). Dodaj ją ręcznie do zamówienia.',
                    (int) $idOrder, $sku);
            }
            foreach ($lines as $line) {
                if (!$this->orderProductRepository->insert(['id_order' => $idOrder] + $line)) {
                    throw new CustomException("INSERT_ORDER_PRODUCT_ERROR", 'errors', 500);
                }
            }

            try{
                $idProforma = $this->proformaService->insertFromOrder($idOrder);
            } catch (CustomException $e) {
                // [445] La raison réelle est gardée (avant : « INSERT_PROFORMA_ERROR » seul, impossible à diagnostiquer).
                throw new CustomException("INSERT_PROFORMA_ERROR: " . $e->getMessage(), 'errors', 500);
            }
            if (!$idProforma) {
                throw new CustomException('INSERT_PROFORMA_ERROR', 'errors', 500);
            }

            $this->appNotificationService->publish(
                'new_order',
                'info',
                'Wpłynęło nowe zamówienie',
                'Zamówienie od ' . ($client['company'] ?? ('klienta #' . $client['id'])) . '. Proforma została wygenerowana.',
                '/client-orders',
                ['id_order' => (int) $idOrder, 'id_proforma' => (int) $idProforma, 'order_key' => $data['order_key']],
                'new_order:' . $data['franchisee_uid'] . ':' . $data['order_key']
            );


            return $idOrder;
        });
    }

    /**
     * Lignes d'une commande de boutique, contrôlées avant toute écriture : [lignes à insérer, lignes au produit inconnu].
     * Le SKU est le numéro du produit ici : « 12abc » n'est pas le produit 12. Une quantité (cartons entiers) ou un prix
     * illisible sur un de nos produits refuse la commande entière, avec le SKU en cause ; un produit inconnu ne la bloque pas.
     */
    private function collectorLines(array $products): array
    {
        $lines = [];
        $unknown = [];
        foreach ($products as $p) {
            if (!is_array($p)) {
                throw new CustomException('INVALID_ORDER_PRODUCTS', 'errors', 422);
            }
            $sku = is_int($p['sku'] ?? null) || is_string($p['sku'] ?? null) ? trim((string) $p['sku']) : '';
            $product = preg_match('/^[0-9]+$/D', $sku) ? $this->productRepository->first(['id' => $sku]) : [];
            if (!$product) {
                $unknown[] = $p;
                continue;
            }
            $quantity = self::collectorNumber($p['pack_quantity'] ?? null);
            if ($quantity === null || $quantity <= 0 || $quantity > 2147483647 || floor($quantity) !== $quantity) {
                throw new CustomException('INVALID_ORDER_PRODUCT_QUANTITY: SKU ' . $sku, 'errors', 422);
            }
            $price = self::collectorNumber($p['pack_price_net'] ?? null);
            if ($price === null || $price < 0 || $price > 99999999.99) {
                throw new CustomException('INVALID_ORDER_PRODUCT_PRICE: SKU ' . $sku, 'errors', 422);
            }
            $lines[] = [
                'id_product' => $product['id'],
                'quantity_carton' => $p['pack_quantity'],
                'expected_quantity_carton' => $p['pack_quantity'],
                'reason_of_missing' => "",
                'purchase_price' => $p['pack_price_net'],
            ];
        }
        return [$lines, $unknown];
    }

    /** « SKU 12, 15 (+3) » : produits inconnus d'une commande refusée. */
    private static function skuList(array $products): string
    {
        $skus = array_values(array_unique(array_map(static fn($p) => is_scalar($p['sku'] ?? null) && trim((string) $p['sku']) !== '' ? mb_substr(trim((string) $p['sku']), 0, 20) : '?', $products)));
        return 'SKU ' . implode(', ', array_slice($skus, 0, 5)) . (count($skus) > 5 ? ' (+' . (count($skus) - 5) . ')' : '');
    }

    private static function collectorNumber(mixed $value): ?float
    {
        if ((!is_int($value) && !is_float($value) && !is_string($value)) || !is_numeric($value)) return null;
        $number = (float) $value;
        return is_finite($number) ? $number : null;
    }

    /** Proforma wystawiona od razu dla zamówienia wpisanego ręcznie (kreator « Nowe zamówienie ») ; zwraca jej id. */
    public function issueProforma(int $idOrder): int
    {
        return (int) $this->proformaService->insertFromOrder($idOrder);
    }

    public function insertNewOrder($data)
    {
        return $this->transactionManager->execute(function () use ($data) {

            $data['standard_price_list'] = isset($data['standard_price_list']) ? 1 : 0;

            $orderType = (isset($data['order_type']) && $data['order_type'] === 'SUPPLEMENT')
                ? 'SUPPLEMENT'
                : 'STANDARD';

            $resInsertOrder = $this->orderRepository->insert([
                'id_customer' => $data['id_customer'],
                'reference' => '',
                'invoice_num' => '',
                'status' => CustomerOrderStatus::PENDING,
                'order_description' => $data['order_description'],
                'expected_shipping_date' => $data['expected_shipping_date'],
                'create_order_date' => date('Y-m-d H:i:s'),
                'standard_price_list' => $data['standard_price_list'],
                'order_type' => $orderType,
                'is_freebie' => !empty($data['is_freebie']) ? 1 : 0,
                'parent_order_id' => $data['parent_order_id'] ?? null,
                'supplement_push_status' => $orderType === 'SUPPLEMENT' ? 'pending' : null,
            ]);
            if (!$resInsertOrder) {
                throw new CustomException("INSERT_ORDER_ERROR", 'errors', 500);
            }

            $idOrder = $resInsertOrder;

            $this->orderChangelogRepository->log([
                'id_order'    => $idOrder,
                'id_user'     => user('id') ?: null,
                'action_type' => 'create',
                'source'      => 'web',
            ]);

            if (!isset($data['products']) || empty($data['products'])) {
                throw new CustomException("INSERT_ORDER_PRODUCT_ERROR", 'errors', 500);
            }

            if ($data['standard_price_list'] == 1) {
                $res = $this->orderProductRepository->insertForOrderWithStandardPrice($idOrder, $data['products']);
                if (!$res) {
                    throw new CustomException("INSERT_ORDER_PRODUCT_ERROR", 'errors', 500);
                }
            } else {
                foreach ($data['products'] as $product) {
                    $res = $this->orderProductRepository->insert([
                        'id_order' => $idOrder,
                        'id_product' => $product['id_product'],
                        'quantity_carton' => $product['quantity'],
                        'expected_quantity_carton' => $product['quantity'],
                        'purchase_price' => $product['price'],
                    ]);
                    if (!$res) {
                        throw new CustomException("INSERT_ORDER_PRODUCT_ERROR", 'errors', 500);
                    }
                }
                //$res = $this->orderProductRepository->insertForOrderWithClientPrice($idOrder, $data['id_customer'], $data['products']);

            }

            return $idOrder;
        });
    }

    public function getById($id)
    {
        return $this->orderRepository->getById($id);
    }

    public function getProducts($idOrder)
    {
        return $this->orderProductRepository->getById($idOrder);
    }

    /** Produkty z ceną 0 w zamówieniu, które nie jest darmowe : zapis tylko po potwierdzeniu (confirm_zero). @return list<int> */
    public static function zeroPriceProducts(array $data): array
    {
        if (!empty($data['is_freebie']) || !empty($data['standard_price_list'])) return [];
        $ids = [];
        foreach (is_array($data['products'] ?? null) ? $data['products'] : [] as $p) {
            if (is_array($p) && round((float) str_replace(',', '.', (string) ($p['price'] ?? 0)), 2) <= 0) $ids[] = (int) ($p['id_product'] ?? 0);
        }
        return $ids;
    }

    public function validate($data)
    {
        $errors = [];

        if (empty($data['expected_shipping_date'])) {
            $errors['empty_shipping_date'] = "Wybierz datę wysyłki";
        }

        if (empty($data['products'])) {
            $errors['empty_data'] = "Wprowadź przynajmniej jeden produkt";
        }
        // To samo co przeglądarka : całe kartony, więcej niż zero.
        foreach (is_array($data['products'] ?? null) ? $data['products'] : [] as $p) {
            if (!is_array($p) || (int) ($p['id_product'] ?? 0) <= 0 || !is_numeric($p['quantity'] ?? null) || (float) $p['quantity'] <= 0 || floor((float) $p['quantity']) != (float) $p['quantity']) {
                $errors['quantity'] = "Podaj liczbę kartonów każdego produktu";
            }
        }
        if (self::zeroPriceProducts(is_array($data) ? $data : []) && empty($data['confirm_zero'])) {
            $errors['zero_price'] = "Potwierdź cenę 0";
        }

        if (empty($errors)) {
            return true;
        }

        return false;
    }

    /** Dlaczego zamówienia nie można już zmienić (po polsku), albo null. Ta sama reguła na stronie i przy zapisie. */
    public static function editBlock(?array $order): ?string
    {
        if (!$order) return 'Zamówienie nie istnieje.';
        if ((int) $order['status'] === CustomerOrderStatus::DELIVERED || !empty($order['franchise_delivered_at']) || !empty($order['franchise_receipt_locked'])) {
            return 'Sklep przyjął już tę dostawę, więc nie można zmienić zamówienia.';
        }
        if (!empty($order['id_wdt'])) return 'Zamówienie ma już WDT : wysłanego towaru nie zmienia się w zamówieniu. Różnice rozlicza dokument różnic albo reklamacja.';
        return match ((int) $order['status']) {
            CustomerOrderStatus::PENDING => null,
            CustomerOrderStatus::ARCHIVED => 'Zamówienie jest zarchiwizowane jako niewysłane. Aby je zmienić, najpierw przywróć je do realizacji.',
            CustomerOrderStatus::IN_TRANSIT => 'Zamówienie jest oznaczone jako wysłane, więc nie można go zmienić.',
            default => 'Zamówienie jest już zamknięte, więc nie można go zmienić.',
        };
    }

    /** Dlaczego zamówienia nie można usunąć, albo null. Wpłatę sprawdza dopiero usunięcie (z blokadą proformy). */
    public function deleteBlock(?array $order): ?string
    {
        if (!$order) return 'Zamówienie nie istnieje.';
        if (!empty($order['id_wdt'])) return 'Zamówienie ma WDT : wysłanego zamówienia nie można usunąć.';
        if (!in_array((int) $order['status'], [CustomerOrderStatus::PENDING, CustomerOrderStatus::ARCHIVED], true)) return 'Zamówienie zostało wysłane : nie można go usunąć.';
        if ($this->fulfilment->announced($order)) return 'Sklep klienta dostał już informację o tej dostawie : nie można usunąć zamówienia.';
        if ($this->orderRepository->inProductionPlan((int) $order['id'])) return 'Zamówienie jest już w zatwierdzonym planie produkcji : zarchiwizuj je na liście zamówień zamiast usuwać.';
        return null;
    }

    /** Odcisk tego, co zmienia formularz zamówienia (data, opis, pozycje) : inny przy zapisie = ktoś zmienił zamówienie w międzyczasie. */
    public static function editVersion(array $order, array $products): string
    {
        $lines = array_map(static fn($p) => (int) $p['id_product'] . '|' . (int) $p['quantity_carton'] . '|' . number_format((float) $p['purchase_price'], 4, '.', ''), array_values($products));
        sort($lines);
        return md5(json_encode([substr((string) ($order['expected_shipping_date'] ?? ''), 0, 10), (string) ($order['order_description'] ?? ''), (int) ($order['standard_price_list'] ?? 0), (int) ($order['is_freebie'] ?? 0), $lines]));
    }

    /** Zamówienie przeniesione na inną datę, a palety zostały na starej : zdanie dla użytkownika, albo null. */
    public function palletsLeftBehind(array $before, string $newDate): ?string
    {
        $old = substr((string) ($before['expected_shipping_date'] ?? ''), 0, 10);
        if ($old === '' || $old === substr($newDate, 0, 10)) return null;
        $pallets = $this->orderRepository->palletsWithoutOrder((int) $before['id_customer'], $old);
        return $pallets ? 'Data wysyłki zmieniona, ale palety tego klienta (#' . implode(', #', $pallets) . ') są nadal na ' . date('d.m.Y', strtotime($old))
            . ' : zmień im datę w « Stan ogólny » albo zaznacz to zamówienie w « Wyślij dzień ».' : null;
    }

    /** Wersja zapisana teraz w bazie (patrz editVersion). */
    public function currentEditVersion(int $id): string
    {
        return self::editVersion($this->orderRepository->first(['id' => $id]), $this->orderProductRepository->getById($id) ?: []);
    }

    public function updateOrderWithProducts($id, $data)
    {
        return $this->transactionManager->execute(function () use ($id, $data) {
            $orderBefore = $this->orderRepository->lockForShipment((int) $id);
            $blocked = self::editBlock($orderBefore);
            if ($blocked !== null) {
                throw new CustomException($blocked, 'errors', $orderBefore ? 409 : 404);
            }
            $productsBefore = $this->orderProductRepository->getById($id);
            if (is_string($data['order_version'] ?? null) && $data['order_version'] !== '' && $data['order_version'] !== self::editVersion($orderBefore, $productsBefore ?: [])) {
                throw new CustomException(self::STALE_EDIT, 'errors', 409);
            }

            if (!isset($data['order_description'])) $data['order_description'] = "";
            if (!isset($data['standard_price_list'])) $data['standard_price_list'] = 0;
            if (!isset($data['is_freebie'])) $data['is_freebie'] = 0;

            $proformaContext = $this->getProformaContext($orderBefore, $productsBefore);
            $productsToSave = $data['products'] ?? [];
            $supplementProducts = [];

            if ($proformaContext['is_paid'] && ($data['paid_change_mode'] ?? 'current') === 'supplement') {
                [$productsToSave, $supplementProducts] = $this->splitProductsForSupplement($productsBefore, $productsToSave);
                if (empty($supplementProducts)) {
                    throw new CustomException("SUPPLEMENT_REQUIRES_POSITIVE_CHANGE", 'errors', 422);
                }
            }

            $resUpdate = $this->orderRepository->update($id, [
                'expected_shipping_date' => $data['expected_shipping_date'],
                'order_description' => $data['order_description'],
                'standard_price_list' => $data['standard_price_list'],
                'is_freebie' => $data['is_freebie']
            ]);
            if (!$resUpdate) {
                throw new CustomException("UPDATE_ORDER_ERROR", 'errors', 500);
            }

            $resDeleteProducts = $this->orderProductRepository->delete($id, 'id_order');
            if (!$resDeleteProducts) {
                throw new CustomException("DELETE_ORDER_PRODUCT_ERROR", 'errors', 500);
            }

            if ($data['standard_price_list'] == 1) {
                $res = $this->orderProductRepository->insertForOrderWithStandardPrice($id, $productsToSave);
                if (!$res) {
                    throw new CustomException("INSERT_ORDER_PRODUCT_ERROR", 'errors', 500);
                }
            } else {
                foreach ($productsToSave as $product) {
                    $res = $this->orderProductRepository->insert([
                        'id_order' => $id,
                        'id_product' => $product['id_product'],
                        'quantity_carton' => $product['quantity'],
                        'expected_quantity_carton' => $product['quantity'],
                        'purchase_price' => $product['price']
                    ]);
                    if (!$res) {
                        throw new CustomException("INSERT_ORDER_PRODUCT_ERROR", 'errors', 500);
                    }
                }
//                $res = $this->orderProductRepository->insertForOrderWithClientPrice($id, $data['id_customer'], $data['products']);
            }

            $this->orderChangelogRepository->log([
                'id_order'      => $id,
                'id_user'       => user('id') ?: null,
                'action_type'   => 'update',
                'source'        => 'web',
                'changed_fields' => json_encode([
                    'before' => [
                        'expected_shipping_date' => $orderBefore['expected_shipping_date'] ?? null,
                        'order_description'      => $orderBefore['order_description'] ?? null,
                        'standard_price_list'    => $orderBefore['standard_price_list'] ?? null,
                        'is_freebie'             => $orderBefore['is_freebie'] ?? null,
                        'products'               => array_map(fn($p) => [
                            'id_product'      => $p['id_product'],
                            'quantity_carton' => $p['quantity_carton'],
                            'purchase_price'  => $p['purchase_price'],
                        ], $productsBefore ?: []),
                    ],
                    'after' => [
                        'expected_shipping_date' => $data['expected_shipping_date'],
                        'order_description'      => $data['order_description'],
                        'standard_price_list'    => $data['standard_price_list'],
                        'is_freebie'             => $data['is_freebie'],
                        'products'               => array_map(fn($p) => [
                            'id_product'      => $p['id_product'],
                            'quantity_carton' => $p['quantity'],
                            'purchase_price'  => $p['price'],
                        ], $productsToSave),
                    ],
                ], JSON_UNESCAPED_UNICODE),
            ]);


            // Proforma is always a document snapshot. Editing an order must never overwrite it.
            if (empty($supplementProducts)) {
                return ['updated' => true, 'supplement_id' => null];
            }

            $supplementId = $this->insertNewOrder([
                'id_customer' => $orderBefore['id_customer'],
                'order_description' => 'Domówienie do zamówienia #' . $id,
                'expected_shipping_date' => $data['expected_shipping_date'],
                'standard_price_list' => 0,
                'order_type' => 'SUPPLEMENT',
                'parent_order_id' => $id,
                'products' => $supplementProducts,
            ]);
            $this->proformaService->insertFromOrder($supplementId);

            return ['updated' => true, 'supplement_id' => $supplementId];
        });
    }

    public function getProformaContext(array $order, ?array $orderProducts = null): array
    {
        $context = ['has_proforma' => false, 'status' => null, 'is_paid' => false, 'is_stale' => false, 'has_quantity_difference' => false];
        if (empty($order['id_proforma'])) {
            return $context;
        }

        $proforma = $this->proformaRepository->first(['id' => $order['id_proforma']]);
        if (!$proforma) {
            return $context;
        }

        $status = strtolower(trim((string) ($proforma['status'] ?? 'issued')));
        $context['has_proforma'] = true;
        $context['status'] = $status;
        $context['is_paid'] = ProformaSnapshotPolicy::isPaid($proforma);
        if ($status === 'cancelled') {
            return $context;
        }

        $orderProducts ??= $this->orderProductRepository->getById($order['id']);
        $snapshot = $this->proformaProductRepository->getByIdProforma($proforma['id']);
        $context['has_quantity_difference'] = ProformaContentComparator::quantitiesDiffer($orderProducts, $snapshot);
        $context['is_stale'] = ProformaContentComparator::differs(
            $orderProducts,
            $snapshot,
            !empty($order['is_freebie'])
        );
        if ($context['is_paid']) {
            // A paid document is not "outdated"; its intentional difference is settled after shipping.
            $context['is_stale'] = false;
        }
        return $context;
    }

    /**
     * [340] Proforma nieopłacona idzie za zamówieniem : gdy po zapisie zamówienia jej pozycje (produkty, ilości,
     * ceny) się różnią, stara jest anulowana i powstaje nowa ze wszystkimi pozycjami. Opłacona zostaje bez zmian
     * (różnice rozlicza dokument różnic). Zwraca numer nowej proformy albo null, gdy nic nie trzeba było robić.
     */
    /** @return array{id:int, number:string, notice:string}|null nowa proforma (id do wysyłki, numer, zdanie o wpłatach) albo null */
    public function refreshUnpaidProformaIfStale(int $idOrder): ?array
    {
        $order = $this->orderRepository->getById($idOrder);
        if (!$order || empty($order['id_proforma'])) return null;
        $context = $this->getProformaContext($order);
        if (!$context['has_proforma'] || $context['is_paid'] || !$context['is_stale']) return null;
        $newId = $this->regenerateUnpaidProforma($idOrder);
        return ['id' => $newId, 'number' => (string) ($this->proformaRepository->first(['id' => $newId])['doc_num'] ?? $newId), 'notice' => $this->proformaPaid->replacedText((int) $order['id_proforma'], $newId)];
    }

    public function regenerateUnpaidProforma(int $idOrder): int
    {
        return $this->transactionManager->execute(function () use ($idOrder): int {
            $order = $this->orderRepository->lockForShipment($idOrder);
            if (!$order || empty($order['id_proforma'])) {
                throw new CustomException("PROFORMA_NOT_FOUND", 'errors', 404);
            }
            $context = $this->getProformaContext($order);
            if ($context['is_paid']) {
                throw new CustomException("PAID_PROFORMA_CANNOT_BE_REGENERATED", 'errors', 409);
            }
            if (!$context['is_stale']) {
                throw new CustomException("PROFORMA_NOT_STALE", 'errors', 422);
            }
            // Stara proforma nie trafi już do sklepu ani do przypomnień ; nowa idzie do sklepu (insertFromOrder). Wpłaty częściowe
            // starej liczą się przy nowej ; gdy ją pokrywają, nowa jest od razu opłacona.
            $oldProformaId = (int) $order['id_proforma'];
            $this->proformaService->cancelUnpaid($oldProformaId, 'Proforma zastąpiona nową po zmianie zamówienia.', true);
            $newProformaId = (int) $this->proformaService->insertFromOrder($idOrder);
            $this->proformaPaid->movePayments($oldProformaId, $newProformaId);
            return $newProformaId;
        });
    }

    private function splitProductsForSupplement(array $before, array $requested): array
    {
        $beforeByProduct = [];
        foreach ($before as $product) {
            $beforeByProduct[(int) $product['id_product']] = $product;
        }
        $main = [];
        $supplement = [];
        foreach ($requested as $product) {
            $productId = (int) ($product['id_product'] ?? 0);
            $requestedQuantity = (float) ($product['quantity'] ?? 0);
            if (!$productId || $requestedQuantity <= 0) continue;
            $existing = $beforeByProduct[$productId] ?? null;
            if (!$existing) {
                $supplement[] = $product;
                continue;
            }
            $currentQuantity = (float) $existing['quantity_carton'];
            if ($requestedQuantity > $currentQuantity) {
                $extra = $product;
                $extra['quantity'] = $requestedQuantity - $currentQuantity;
                $supplement[] = $extra;
                $product['quantity'] = $currentQuantity;
            }
            $main[] = $product;
            unset($beforeByProduct[$productId]);
        }
        foreach ($beforeByProduct as $remaining) {
            // A missing row means deletion (a reduction to zero), so it stays deleted from main order.
        }
        return [$main, $supplement];
    }

    public function delete($id)
    {
        return $this->transactionManager->execute(function () use ($id) {
            $orderSnapshot = $this->orderRepository->lockForShipment((int) $id);
            $blocked = $this->deleteBlock($orderSnapshot);
            if ($blocked !== null) {
                throw new CustomException($blocked, 'errors', $orderSnapshot ? 409 : 404);
            }
            $this->fulfilment->cancelProforma($orderSnapshot);
            $productsSnapshot = $this->orderProductRepository->getById($id);

            $resDelete = $this->orderRepository->delete($id);
            if (!$resDelete) {
                throw new CustomException("DELETE_ORDER_ERROR", 'errors', 500);
            }

            $resDeleteProducts = $this->orderProductRepository->delete($id, 'id_order');
            if (!$resDeleteProducts) {
                throw new CustomException("DELETE_ORDER_PRODUCT_ERROR", 'errors', 500);
            }

            $this->orderChangelogRepository->log([
                'id_order'       => $id,
                'id_user'        => user('id') ?: null,
                'action_type'    => 'delete',
                'source'         => 'web',
                'changed_fields' => json_encode([
                    'snapshot' => array_merge($orderSnapshot ?? [], ['products' => $productsSnapshot ?? []])
                ], JSON_UNESCAPED_UNICODE),
            ]);

            return true;

        });

    }

    public function getLastInsertedIdOfOrderFromCollector()
    {
        return $this->orderRepository->getLastInsertedIdOfOrderFromCollector();
    }

    public function checkOrderQuantityForPickingList($orderIds)
    {
        $errors = [];

        if (empty($orderIds) || !isset($orderIds)) {
            $errors['empty_order_list'] = "Wybierz przynajmniej jedno zamówienie";
        }

        if (empty($errors)) {
            return true;
        }

        return false;
    }

    /** @param list<int> $orderIds */
    public function areAllPendingOrderIds(array $orderIds): bool
    {
        return $this->orderRepository->hasAllPendingIds($orderIds);
    }

    public function insertNewOrderFromCollector($data)
    {
        return $this->transactionManager->execute(function () use ($data) {

            foreach ($data['collector']['data'] as $collectorData) {
                if (!isset($collectorData['id_customer']) || $collectorData['id_customer'] == "" || $collectorData['id_customer'] == null) continue;

                $resInsert = $this->orderRepository->insert([
                    'id_customer' => $collectorData['id_customer'],
                    'invoice_num' => $collectorData['invoice_num'],
                    'status' => CustomerOrderStatus::PENDING,
                    'expected_shipping_date' => $collectorData['delivery_date'],
                    'create_order_date' => $collectorData['timestamp'],
                    'id_franchisee_collector' => $collectorData['id']
                ]);
                if (!$resInsert) {
                    throw new CustomException("INSERT_ORDER_FROM_COLLECTOR_ERROR", 'errors', 500);
                }
            }

            foreach ($data['products']['data'] as $collectorData) {
                $resInsertProducts = $this->orderProductRepository->insertFromCollector($collectorData);
                if (!$resInsertProducts) {
                    throw new CustomException("INSERT_ORDER_PRODUCT_FROM_COLLECTOR_ERROR", 'errors', 500);
                }

            }

            foreach ($data['products']['data'] as $collectorData) {
                $resInsertCollector = $this->collectorRepository->insertFromOrder($collectorData);
                if (!$resInsertCollector) {
                    throw new CustomException("INSERT_COLLECTOR_FROM_ORDER_ERROR", 'errors', 500);
                }
            }

            return true;
        });
    }

    /** @param list<int|string> $orderIds @param array<string, mixed>|null $auditContext */
    public function getPickingList($orderIds, ?array $auditContext = null)
    {
        $orderDataArr = $this->getSelectedOrdersData($orderIds);
        $pdf = new TCPDFService('P', PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

        $printedAt = (new DateTimeImmutable('now', new DateTimeZone('Europe/Warsaw')))
            ->format('d-m-Y H:i:s');

        // Jedno zamówienie = jeden dokument (własna numeracja stron) ; kategorie jako wiersze grup, kolumna do odhaczenia
        foreach ($orderDataArr as $item) {
            $pdf->brandPage('Zamówienie — lista kompletacyjna', ['ref' => (string) $item['customer_data']]);
            $pdf->brandHeader('Zamówienie', [
                ['Data wysyłki', (string) $item['shipping_date']],
                ['Data wydruku', $printedAt],
            ], (string) $item['customer_data']);

            if (!empty($item['order_data']['is_freebie'])) {
                $pdf->brandCallout('*** GRATIS — tego zamówienia NIE należy skanować ***');
            }

            $rows = [];
            $lastCategory = null;
            foreach ($item['product_data'] as $row) {
                if ($row['sum'] <= 0) continue;
                if ($row['category_name'] !== $lastCategory) {
                    $rows[] = ['_group' => $row['category_name']];
                    $lastCategory = $row['category_name'];
                }
                $rows[] = [$row['product_name'], $row['sum'], ''];
            }
            $pdf->brandTable([
                ['label' => 'Produkt', 'w' => 76],
                ['label' => 'Ilość (karton)', 'w' => 16, 'align' => 'R'],
                ['label' => '✓', 'w' => 8, 'align' => 'C'],
            ], $rows, ['font' => 9, 'head_font' => 8, 'min_h' => 6.5]);
        }

        $base = $pdf->Output('ORDER_LIST_.pdf', 'S');
        $filename = "PICKING_LIST_" . date("d_m_Y");

        if ($auditContext !== null) {
            $this->pickingListAuditService->record($orderDataArr, $filename . '.pdf', $base, $auditContext);
        }

        return [
            'filename' => $filename . '.pdf',
            'file_string' => $base
        ];
    }

    public function getOrderDataById($idOrder)
    {
        $order_customer_data = $this->getById($idOrder);
        if (!$order_customer_data) throw new \DomainException('Zamówienie #' . (int) $idOrder . ' już nie istnieje. Odśwież listę zamówień.');
        $order_product_data = $this->orderProductRepository->getOrderDataForPDF($idOrder);
        $shipping_date = date_create($order_customer_data['expected_shipping_date']);


        return [
            "customer_data" => $order_customer_data['customer_name'] . " " . $order_customer_data['customer_surname'] . ", " . $order_customer_data['company'],
            "shipping_date" => date_format($shipping_date, "d-m-Y"),
            "product_data" => $order_product_data,
            "order_data" => $order_customer_data
        ];
    }

    /**
     * API representation of a picking list.  It intentionally starts from
     * getSelectedOrdersData(), the same data that powers the PDF, but keeps
     * every selected order as a separate item instead of aggregating products
     * across orders.
     *
     * @param list<int> $orderIds
     * @return list<array<string, mixed>>
     */
    public function getPickingListPreview(array $orderIds): array
    {
        $orders = [];

        foreach ($this->getSelectedOrdersData($orderIds) as $item) {
            $products = [];
            foreach ($item['product_data'] as $product) {
                // The PDF omits non-positive quantities, so the API view does too.
                if ((float) $product['sum'] <= 0) {
                    continue;
                }

                $products[] = [
                    'category_name' => (string) $product['category_name'],
                    'product_name' => (string) $product['product_name'],
                    'quantity_carton' => (float) $product['sum'],
                ];
            }

            $orders[] = [
                'order_id' => (int) $item['order_data']['id'],
                'customer' => (string) $item['customer_data'],
                'shipping_date' => (string) $item['shipping_date'],
                'is_freebie' => !empty($item['order_data']['is_freebie']),
                'products' => $products,
            ];
        }

        return $orders;
    }

    public function getSelectedOrdersData($data)
    {
        $res_arr = [];

        foreach ($data as $idOrder) {
            array_push($res_arr, $this->getOrderDataById($idOrder));
        }

        return $res_arr;
    }

    public function getChangelog(int $id): array
    {
        return $this->orderChangelogRepository->getByOrderId($id);
    }

    /**
     * Aktualizuje pola zwiazane z cyklem push'a domowienia (SUPPLEMENT)
     * i zapisuje wpis do changelogu z source='system'.
     *
     * Wywolywane wylacznie przez OrderSupplementPusherService — zamiast
     * bezposrednich wywolan OrderRepository::update, ktore omijalyby audyt.
     *
     * @param int    $idOrder       ID zamowienia (customer_order.id)
     * @param array  $data          Subset pol: supplement_push_status,
     *                              supplement_push_at, supplement_order_key
     * @param string $reason        Opcjonalny opis kontekstu (np. tresc bledu)
     * @return bool
     */
    public function markSupplementPushStatus(int $idOrder, array $data, string $reason = ''): bool
    {
        $allowed = ['supplement_push_status', 'supplement_push_at', 'supplement_order_key'];
        $filtered = array_intersect_key($data, array_flip($allowed));
        if (empty($filtered)) {
            return false;
        }

        $result = $this->orderRepository->update($idOrder, $filtered);
        if (!$result) {
            return false;
        }

        $payload = ['after' => $filtered];
        if ($reason !== '') {
            $payload['reason'] = $reason;
        }

        $this->orderChangelogRepository->log([
            'id_order'       => $idOrder,
            'id_user'        => function_exists('user') ? (user('id') ?: null) : null,
            'action_type'    => 'update',
            'source'         => 'system',
            'changed_fields' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);

        return true;
    }

    /**
     * « Oznacz jako wysłane i powiadom » / « Wyślij ponownie dane z WDT » (archive) : tout le WDT de la commande part en une
     * livraison (commandes « W transporcie », même règle que Wyślij dzień), ou une nouvelle version d'une livraison déjà
     * envoyée ; mis en file (webhook_outbox_shipments), il part au prochain passage de la file, sans attendre ici.
     * Commande sans WDT : MISSING_INVOICE, comme avant. @return array{mode:string, order_ids:list<int>}
     */
    public function notifyIntegrated($id)
    {
        return $this->fulfilment->notifyShop((int) $id, 'Oznacz jako wysłane i powiadom');
    }
}
