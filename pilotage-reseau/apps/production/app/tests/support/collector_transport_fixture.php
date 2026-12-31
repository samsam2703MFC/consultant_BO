<?php
declare(strict_types=1);
require __DIR__ . '/../../public/vendor/autoload.php';

use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\OrderCollectIssueRepository;
use App\Repositories\Complaint\ComplaintRepository;
use App\Services\Client\Order\OrderCollectorService;
use App\Services\Client\Order\OrderService;
use App\Services\Client\Complaint\ComplaintCollectorService;
use App\Services\Client\Complaint\ComplaintService;

$assertions = 0;
function checkCollector(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) { throw new RuntimeException($message); }
}

/** n_order_collect_issue without a database: every write is accepted and kept in $writes; locks are always free. */
final class CollectorIssuePdo extends PDO
{
    public array $writes = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false { return $this->statement($query); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false { return $this->statement($query); }
    private function statement(string $sql): PDOStatement
    {
        return new class($this, $sql) extends PDOStatement {
            public function __construct(private CollectorIssuePdo $owner, private string $sql) {}
            public function fetchColumn(int $column = 0): mixed { return 1; }
            public function execute(?array $params = null): bool
            {
                // record: [customer, shop, kind, key, order, dedup, message]; close: [shop, kinds..., key]
                $this->owner->writes[] = str_starts_with($this->sql, 'INSERT') ? ['open', $params[2], $params[3], $params[6]] : ['close', $params[1], $params[2] ?? null];
                return true;
            }
        };
    }
    public function opened(): array { return array_map(static fn($w) => [$w[1], $w[2]], array_values(array_filter($this->writes, static fn($w) => $w[0] === 'open'))); }
}

trait CollectorTransportFixture
{
    public array $responses = [];
    public array $requests = [];
    public function __construct() {}
    protected function httpPostJson(string $url, string $rawJson, array $extraHeaders = []): array
    {
        $this->requests[] = ['url' => $url, 'body' => json_decode($rawJson, true), 'raw' => $rawJson, 'headers' => $extraHeaders];
        if (!$this->responses) { throw new LogicException('Unexpected HTTP request.'); }
        $response = array_shift($this->responses);
        if ($response instanceof Throwable) { throw $response; }
        return $response;
    }
}
final class ReportingOrderCollector extends OrderCollectorService { use CollectorTransportFixture; }
final class ReportingComplaintCollector extends ComplaintCollectorService { use CollectorTransportFixture; }

function reportingClient(int $id = 1): array
{
    return ['id' => $id, 'franchisee_uid' => 'shop-' . $id, 'credentials' => json_encode([
        'secret' => str_repeat('ab', 32), 'webhooks_base_url' => 'https://example.invalid/api',
    ])];
}

function collectorFixture(string $kind, array $responses, mixed $clients = null): array
{
    $repository = new class($clients ?? [reportingClient()]) extends ClientRepository {
        public function __construct(public mixed $clients) {}
        public function getFranchisee() { return $this->clients; }
    };
    $importer = $kind === 'order' ? new class extends OrderService {
        public array $keys = [];
        public array $received = [];
        public function __construct() {}
        public function insertOrderFromCollector($data)
        {
            $this->received[] = $data;
            $this->keys[] = $data['order_key'];
            if ($data['order_key'] === 'bad') { throw new RuntimeException('private SQL payload secret-password'); }
            if ($data['order_key'] === 'known') { throw new \App\Exceptions\CustomException('ORDER_NOT_FOUND'); }
            if ($data['order_key'] === 'false') { return false; }
            return 42;
        }
    } : new class extends ComplaintService {
        public array $keys = [];
        public array $received = [];
        public function __construct() {}
        public function insertFromCollector(array $data, array $attachments = [])
        {
            $this->received[] = ['data' => $data, 'attachments' => $attachments];
            $this->keys[] = $data['complaint_key'];
            if ($data['complaint_key'] === 'bad') { throw new RuntimeException('private SQL payload secret-password'); }
            if ($data['complaint_key'] === 'known') { throw new \App\Exceptions\CustomException('ORDER_NOT_FOUND'); }
            if ($data['complaint_key'] === 'false') { return false; }
            return 42;
        }
    };
    $collector = $kind === 'order' ? new ReportingOrderCollector() : new ReportingComplaintCollector();
    $parent = new ReflectionClass($kind === 'order' ? OrderCollectorService::class : ComplaintCollectorService::class);
    $parent->getProperty('clientRepository')->setValue($collector, $repository);
    $parent->getProperty($kind === 'order' ? 'orderService' : 'complaintService')->setValue($collector, $importer);
    $issues = new CollectorIssuePdo();
    $parent->getProperty('issues')->setValue($collector, new OrderCollectIssueRepository($issues));
    if ($kind === 'complaint') {
        $parent->getProperty('complaintRepository')->setValue($collector, new class extends ComplaintRepository {
            public function __construct() {}
            public function first(array $where = [], array $whereNot = []): array { return []; }
        });
    }
    $collector->responses = $responses;
    return [$collector, $importer, $issues];
}

function reportingItem(string $kind, string $key): array
{
    return $kind === 'order'
        ? ['order_key' => $key, 'payload' => ['products' => []]]
        : ['complaint_uuid' => $key, 'payload' => ['complaint_key' => $key, 'complaint_type' => 'PRODUCT']];
}
function reportingPull(array $items): array { return [200, json_encode(['items' => $items]), null]; }
function reportingAck(): array { return [200, '{"ok":true,"updated":1}', null]; }
