<?php
declare(strict_types=1);

require __DIR__ . '/support/collector_transport_fixture.php'; // CollectorIssuePdo

use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\OrderChangelogRepository;
use App\Repositories\Client\Order\OrderCollectIssueRepository;
use App\Repositories\Client\Order\OrderProductRepository;
use App\Repositories\Client\Order\OrderRepository;
use App\Repositories\Document\Proforma\ProformaOutboxRepository;
use App\Repositories\Product\FinalProductRepository;
use App\Services\Client\Order\OrderCollectorService;
use App\Services\Client\Order\OrderService;
use App\Services\Document\ProformaService;
use App\Services\Notification\AppNotificationService;

/** Real importer/collector/TransactionManager, isolated in-memory repositories and HTTP. */
final class AssortmentFixture
{
    public object $clients;
    public object $orders;
    public object $products;
    public object $lines;
    public object $proformas;
    public object $notifications;
    public object $pdo;
    public CollectorIssuePdo $issues;
    public OrderService $service;
    public OrderCollectorService $collector;

    public function __construct()
    {
        $this->clients = new class extends ClientRepository {
            public ?string $tax = 'BE0000000000';
            public function disconnectedShops(): array { return [['id' => 9, 'company' => 'Sklep zamknięty', 'active' => 0, 'franchise_network_id' => 1]]; }
            public function __construct() {}
            public function first(array $where = [], array $whereNot = []): array
            {
                return ($where['franchisee_uid'] ?? null) === 'shop-test' ? ['id' => 1, 'company' => 'Test', 'franchisee_uid' => 'shop-test', 'franchisee_code' => 'T1', 'tax_number' => $this->tax] : [];
            }
            public function lockForImport(int $id): void {}
            public function getFranchisee() { return [['id' => 1, 'franchisee_uid' => 'shop-test', 'credentials' => json_encode(['webhooks_base_url' => 'https://example.invalid/api', 'secret' => str_repeat('ab', 32)])]]; }
        };
        $this->orders = new class extends OrderRepository {
            public array $rows = [];
            public int $nextId = 1;
            public int $writes = 0;
            public bool $fail = false;
            public function __construct() {}
            public function idByCustomerReference(int $customerId, string $reference): ?int
            {
                foreach ($this->rows as $row) {
                    if ($row['id_customer'] === $customerId && $row['reference'] === $reference) { return $row['id']; }
                }
                return null;
            }
            public function insert(array $data): int|bool
            {
                $this->writes++;
                if ($this->fail) { return false; }
                $id = $this->nextId++;
                $this->rows[] = $data + ['id' => $id];
                return $id;
            }
        };
        $this->products = new class extends FinalProductRepository {
            public array $lookups = [];
            public function __construct() {}
            public function first(array $where = [], array $whereNot = []): array
            {
                $this->lookups[] = $where['id'];
                return in_array((string) $where['id'], ['10', '20'], true) ? ['id' => (int) $where['id']] : [];
            }
        };
        $this->lines = new class extends OrderProductRepository {
            public array $rows = [];
            public int $writes = 0;
            public int $failAt = 0;
            public function __construct() {}
            public function insert(array $data): int|bool
            {
                $this->writes++;
                if ($this->writes === $this->failAt) { return false; }
                $this->rows[] = $data;
                return true;
            }
        };
        $this->proformas = new class($this->lines) extends ProformaService {
            public array $documents = [];
            public string $failure = '';
            public function __construct(private object $lines) {}
            public function insertFromOrder($idOrder)
            {
                if ($this->failure === 'throw') { throw new CustomException('PROFORMA_INSERTION_FAILED'); }
                if ($this->failure === 'false') { return false; }
                $this->documents[] = ['id_order' => $idOrder, 'products' => array_values(array_filter($this->lines->rows, static fn($row) => $row['id_order'] === $idOrder))];
                return count($this->documents);
            }
            public function getById($id) { return ['uuid' => 'proforma-' . $id]; }
        };
        $this->notifications = new class extends AppNotificationService {
            public array $events = [];
            public bool $fail = false;
            public function __construct() {}
            public function publish(string $type, string $severity, string $title, string $body, ?string $linkUrl, array $payload, string $dedupKey): void
            {
                if ($this->fail) { throw new RuntimeException('Notification failure.'); }
                $this->events[] = $payload;
            }
        };
        $changelog = new class extends OrderChangelogRepository {
            public function __construct() {}
            public function log(array $data): int|bool { return 1; }
        };
        $this->pdo = new class([
            [$this->orders, ['rows', 'nextId']], [$this->lines, ['rows']],
            [$this->proformas, ['documents']], [$this->notifications, ['events']],
        ]) extends PDO {
            public array $events = [];
            private array $snapshots = [];
            public function __construct(private array $stores) {}
            public function beginTransaction(): bool
            {
                $this->events[] = 'begin'; $this->snapshots = [];
                foreach ($this->stores as [$store, $fields]) {
                    foreach ($fields as $field) { $this->snapshots[] = [$store, $field, $store->$field]; }
                }
                return true;
            }
            public function commit(): bool { $this->events[] = 'commit'; return true; }
            public function rollBack(): bool
            {
                $this->events[] = 'rollback';
                foreach ($this->snapshots as [$store, $field, $value]) { $store->$field = $value; }
                return true;
            }
        };
        $this->issues = new CollectorIssuePdo();
        $issues = new OrderCollectIssueRepository($this->issues);
        $reflection = new ReflectionClass(OrderService::class);
        $this->service = $reflection->newInstanceWithoutConstructor();
        foreach (['clientRepository' => $this->clients, 'orderRepository' => $this->orders,
            'productRepository' => $this->products, 'orderProductRepository' => $this->lines,
            'proformaService' => $this->proformas, 'orderChangelogRepository' => $changelog,
            'collectIssues' => $issues,
            'appNotificationService' => $this->notifications, 'transactionManager' => new TransactionManager($this->pdo)] as $name => $value) {
            $reflection->getProperty($name)->setValue($this->service, $value);
        }
        $none = static fn(string $class) => (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $this->collector = new class($this->clients, $this->service, $none(ProformaService::class), $none(ProformaOutboxRepository::class), $issues) extends OrderCollectorService {
            public array $responses = [];
            public array $requests = [];
            protected function httpPostJson(string $url, string $rawJson, array $extraHeaders = []): array
            {
                $this->requests[] = json_decode($rawJson, true);
                if (!$this->responses) { throw new LogicException('Unexpected HTTP request.'); }
                return array_shift($this->responses);
            }
        };
    }

    public function state(): array { return [$this->orders->rows, $this->lines->rows, $this->proformas->documents, $this->notifications->events]; }
}

function checkAssortment(bool $condition, string $message): void
{
    global $assertions; $assertions++;
    if (!$condition) { throw new RuntimeException($message); }
}
function assortmentInput(array $products): array
{
    return ['franchisee_uid' => 'shop-test', 'order_key' => 'order-test', 'order_date' => '2026-10-27 10:30:00',
        'expected_date' => '2026-10-28', 'products' => $products, 'callback_url' => '/confirmation', 'order_batch_key' => 'batch-test', 'batch_index' => 1];
}
function assortmentProduct(mixed $sku = 10, mixed $quantity = 2, mixed $price = '12.34'): array
{
    return ['sku' => $sku, 'pack_quantity' => $quantity, 'pack_price_net' => $price];
}
function expectAssortmentError(AssortmentFixture $fixture, mixed $input, string $code): void
{
    $before = $fixture->state();
    try { $fixture->service->insertOrderFromCollector($input); throw new LogicException('Expected import failure: ' . $code); }
    catch (CustomException $exception) { checkAssortment(explode(':', $exception->getMessage())[0] === $code, 'Expected ' . $code . ', got ' . $exception->getMessage()); }
    checkAssortment($fixture->state() === $before, 'Invalid import must not leave partial local data.');
}
function assortmentPull(array $items): array { return [200, json_encode(['items' => $items]), null]; }
function assortmentItem(array $input): array { return ['order_key' => $input['order_key'], 'payload' => $input]; }

set_error_handler(static function (int $severity, string $message): never { throw new RuntimeException($message); });
try {
    $mixed = [assortmentProduct(10), assortmentProduct(999, 'invalid', -20), assortmentProduct('foreign', [], null), assortmentProduct('20', 1, 0)];
    $fixture = new AssortmentFixture();
    $id = $fixture->service->insertOrderFromCollector(assortmentInput($mixed));
    checkAssortment($id === 1 && array_column($fixture->lines->rows, 'id_product') === [10, 20], 'Only recognized production products are imported.');
    checkAssortment(array_column($fixture->issues->opened(), 0) === ['unknown_product', 'unknown_product'], 'Each skipped line is visible in Stan wysylek.');
    checkAssortment($fixture->proformas->documents[0]['products'] === $fixture->lines->rows, 'Local proforma uses exactly the accepted assortment.');
    checkAssortment($fixture->lines->rows[0]['purchase_price'] === '12.34' && $fixture->lines->rows[1]['purchase_price'] === 0, 'Prices including zero remain intact.');
    checkAssortment(count($fixture->notifications->events) === 1 && $fixture->pdo->events === ['begin', 'commit'], 'Filtered order and local proforma commit normally.');
    $repeated = assortmentInput([assortmentProduct(10, -1)]); $repeated['expected_date'] = 'invalid';
    checkAssortment($fixture->service->insertOrderFromCollector($repeated) === 1 && count($fixture->proformas->documents) === 1, 'Repeat after ACK loss returns existing order without re-importing changed payload.');

    // Ours is stricter than the origin: an order without any line is refused instead of creating an empty order.
    expectAssortmentError(new AssortmentFixture(), assortmentInput([]), 'INSERT_ORDER_PRODUCT_ERROR');
    // An order whose products are all unknown is refused with its reason: nothing is created, the shop gets ACK fail.
    foreach ([[assortmentProduct(999, [], null)], [['sku' => null], [], ['sku' => ''], ['sku' => ['10']], assortmentProduct('10foreign', false, false)]] as $products) {
        $fixture = new AssortmentFixture();
        $fixture->collector->responses = [assortmentPull([assortmentItem(assortmentInput($products))]), [200, '{"ok":true,"updated":1}', null]];
        $report = $fixture->collector->runCollector();
        checkAssortment(!$report['ok'] && $report['import_failed'] === 1 && $report['ack_done'] === 0 && $report['errors'][0]['code'] === 'UNKNOWN_ORDER_PRODUCTS', 'An order without any known product is refused.');
        checkAssortment($fixture->state() === [[], [], [], []] && $fixture->collector->requests[1]['action'] === 'fail', 'No empty order and no empty proforma; the shop knows it was refused.');
        checkAssortment(str_contains($fixture->collector->lastReport()['failures'][0], 'żaden produkt zamówienia nie istnieje'), 'The report says why.');
    }
    // Same for a client card without VAT number and an order without delivery date: a clear code instead of an SQL error.
    $fixture = new AssortmentFixture(); $fixture->clients->tax = null;
    expectAssortmentError($fixture, assortmentInput([assortmentProduct()]), 'MISSING_CLIENT_TAX_NUMBER');
    $input = assortmentInput([assortmentProduct()]); $input['expected_date'] = null;
    expectAssortmentError(new AssortmentFixture(), $input, 'MISSING_DELIVERY_DATE');
    // A connected shop whose client card is inactive is named in the report, without turning the pass into a failure.
    $fixture = new AssortmentFixture(); $fixture->collector->responses = [assortmentPull([])];
    checkAssortment($fixture->collector->runCollector()['ok'] && str_contains(App\Services\Client\Order\OrderCollectorService::reportMessage($fixture->collector->lastReport()), 'Sklep zamknięty (karta klienta nieaktywna)'), 'Disconnected shop is named.');
    foreach ([null, 0, -1, 1.5, 'invalid', true, false, [], INF, NAN, 2147483648] as $quantity) {
        $fixture = new AssortmentFixture();
        expectAssortmentError($fixture, assortmentInput([assortmentProduct(10), assortmentProduct(20, $quantity)]), 'INVALID_ORDER_PRODUCT_QUANTITY');
        checkAssortment($fixture->orders->writes === 0 && $fixture->lines->writes === 0, 'Owned-product quantities are validated before writes.');
    }
    foreach ([null, -1, 'invalid', true, false, [], INF, NAN, 100000000] as $price) {
        $fixture = new AssortmentFixture();
        expectAssortmentError($fixture, assortmentInput([assortmentProduct(10), assortmentProduct(20, 1, $price)]), 'INVALID_ORDER_PRODUCT_PRICE');
        checkAssortment($fixture->orders->writes === 0, 'Owned-product prices are validated before creating an order.');
    }
    foreach ([1, 2.0, '2', '2.0', 2147483647] as $quantity) {
        $fixture = new AssortmentFixture();
        checkAssortment($fixture->service->insertOrderFromCollector(assortmentInput([assortmentProduct(10, $quantity, '0.00')])) === 1, 'Positive whole-carton numeric forms remain accepted.');
    }
    foreach ([[null, 'INSERT_ORDER_PRODUCT_ERROR'], ['invalid', 'INSERT_ORDER_PRODUCT_ERROR'], [[false], 'INVALID_ORDER_PRODUCTS']] as [$products, $code]) {
        $fixture = new AssortmentFixture(); $input = assortmentInput([]); $input['products'] = $products;
        expectAssortmentError($fixture, $input, $code);
    }
    foreach ([null, [], ['franchisee_uid' => 'shop-test', 'order_key' => ''], ['franchisee_uid' => 'shop-test', 'order_key' => str_repeat('a', 256)]] as $input) {
        expectAssortmentError(new AssortmentFixture(), $input, 'INVALID_ORDER_DATA');
    }
    $fixture = new AssortmentFixture(); $input = assortmentInput($mixed); $input['order_description'] = [];
    expectAssortmentError($fixture, $input, 'INVALID_ORDER_DATA');

    foreach (['order', 'second-product', 'proforma-throw', 'proforma-false', 'notification'] as $failure) {
        $fixture = new AssortmentFixture();
        if ($failure === 'order') { $fixture->orders->fail = true; }
        if ($failure === 'second-product') { $fixture->lines->failAt = 2; }
        if (str_starts_with($failure, 'proforma-')) { $fixture->proformas->failure = substr($failure, 9); }
        if ($failure === 'notification') { $fixture->notifications->fail = true; }
        $fixture->collector->responses = [assortmentPull([assortmentItem(assortmentInput($mixed))]), [200, '{"ok":true,"updated":1}', null]];
        $report = $fixture->collector->runCollector();
        checkAssortment(!$report['ok'] && $report['import_failed'] === 1 && $report['ack_done'] === 0 && $report['ack_fail'] === 1, 'Real local failure must never receive ACK done.');
        checkAssortment($fixture->state() === [[], [], [], []] && array_slice($fixture->pdo->events, -1) === ['rollback'], 'All local records must roll back on ' . $failure);
        checkAssortment($fixture->collector->requests[1]['action'] === 'fail', 'Failed import uses existing ACK fail policy.');
    }

    $fixture = new AssortmentFixture(); $valid = assortmentInput($mixed);
    $invalid = assortmentInput([assortmentProduct(10, -1)]); $invalid['order_key'] = 'bad-order';
    $fixture->collector->responses = [assortmentPull([assortmentItem($invalid), assortmentItem($valid)]), [200, '{"ok":true,"updated":1}', null], [200, '{"ok":true,"updated":1}', null]];
    $report = $fixture->collector->runCollector();
    checkAssortment(!$report['ok'] && $report['imported'] === 1 && $report['import_failed'] === 1, 'Malformed owned product does not block the next order.');
    checkAssortment($fixture->collector->requests[1]['order_keys'] === ['order-test'] && $fixture->collector->requests[2]['order_keys'] === ['bad-order'], 'ACK done/fail partition matches actual transaction outcomes.');

    $fixture = new AssortmentFixture();
    $fixture->collector->responses = [assortmentPull([assortmentItem($valid)]), [500, '{}', null]];
    checkAssortment(!$fixture->collector->runCollector()['ok'] && count($fixture->orders->rows) === 1, 'Lost ACK preserves committed local order.');
    $before = $fixture->state();
    $fixture->collector->responses = [assortmentPull([assortmentItem($valid)]), [200, '{"ok":true,"updated":0}', null]];
    checkAssortment($fixture->collector->runCollector()['ok'] && $fixture->state() === $before, 'Retry after lost ACK must not duplicate accepted assortment or proforma.');

    $fixture = new AssortmentFixture(); $missing = $valid; unset($missing['products']);
    $fixture->collector->responses = [assortmentPull([assortmentItem($missing)]), [200, '{"ok":true,"updated":1}', null]];
    $report = $fixture->collector->runCollector();
    checkAssortment(!$report['ok'] && $report['errors'][0]['code'] === 'INSERT_ORDER_PRODUCT_ERROR', 'Missing products field is not a valid empty assortment list.');
} finally { restore_error_handler(); }
echo "PASS: intentional assortment filtering, owned-product validation, atomic import and ACK ($assertions assertions)\n";
