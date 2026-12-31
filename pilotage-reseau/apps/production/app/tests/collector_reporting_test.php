<?php
declare(strict_types=1);

require __DIR__ . '/../public/vendor/autoload.php';

use App\Repositories\Client\ClientRepository;
use App\Services\Client\CollectorRunReport;
use App\Services\Client\Order\OrderCollectorService;
use App\Services\Client\Order\OrderService;
use App\Services\Client\Complaint\ComplaintCollectorService;
use App\Services\Client\Complaint\ComplaintService;
use App\Services\Cron\CronRunService;

require __DIR__ . '/support/collector_transport_fixture.php';

set_error_handler(static function (int $severity, string $message): never { throw new RuntimeException($message); });
foreach (['order', 'complaint'] as $kind) {
    [$collector] = collectorFixture($kind, [], []);
    checkCollector($collector->runCollector()['ok'] && $collector->requests === [], "$kind no clients is a valid no-op.");
    if ($kind === 'order') {
        try { $collector->runManualCollector(); throw new LogicException('Expected missing franchise error.'); }
        catch (\App\Exceptions\CustomException $exception) { checkCollector($exception->getMessage() === 'MISSING_FRANCHISE', 'Order manual empty-client behavior is preserved.'); }
    } else {
        checkCollector(str_contains($collector->runManualCollector()['errors'][0], 'brak klientów franczyzy'), 'Complaint manual empty-client behavior is preserved.');
    }
    [$collector] = collectorFixture($kind, [], false);
    $report = $collector->runCollector();
    checkCollector(!$report['ok'] && $report['errors'][0]['code'] === 'CLIENTS_UNAVAILABLE' && $collector->requests === [], "$kind unavailable repository must not mean empty queue.");

    foreach ([-1 => 1, 0 => 1, 1 => 1, 50 => 50, 200 => 200, 201 => 200] as $limit => $expected) {
        [$collector] = collectorFixture($kind, [reportingPull([])]);
        $collector->runCollector($limit);
        checkCollector($collector->requests[0]['body'] === ['shop_uid' => 'shop-1', 'retry_protocol' => 2, 'batch' => $expected], "$kind batch must be clamped to 1..200.");
    }
    $configurations = [
        ['credentials' => 'null', 'error' => 'INVALID_CREDENTIALS_JSON'],
        ['credentials' => 'true', 'error' => 'INVALID_CREDENTIALS_JSON'],
        ['credentials' => '{}', 'error' => 'INVALID_WEBHOOK_URL'],
        ['credentials' => json_encode(['webhooks_base_url' => ['invalid']]), 'error' => 'INVALID_WEBHOOK_URL'],
        ['credentials' => json_encode(['webhooks_base_url' => 'invalid-url']), 'error' => 'INVALID_WEBHOOK_URL'],
        ['credentials' => json_encode(['webhooks_base_url' => 'https://example.invalid']), 'error' => 'INVALID_SECRET'],
        ['credentials' => json_encode(['webhooks_base_url' => 'https://example.invalid', 'secret' => str_repeat('g', 64)]), 'error' => 'INVALID_SECRET'],
        ['credentials' => json_encode(['webhooks_base_url' => 'https://example.invalid', 'secret' => ['private']]), 'error' => 'INVALID_SECRET'],
        ['franchisee_uid' => '', 'error' => 'MISSING_SHOP_UID'],
    ];
    foreach ($configurations as $config) {
        $error = $config['error']; unset($config['error']);
        [$collector] = collectorFixture($kind, [reportingPull([])], [array_replace(reportingClient(), $config), reportingClient(2)]);
        $report = $collector->runCollector();
        checkCollector(!$report['ok'] && $report['errors'][0]['code'] === $error && $report['clients_succeeded'] === 1, "$kind invalid configuration must be classified and not block next shop.");
        checkCollector(count($collector->requests) === 1 && !str_contains(json_encode($report), str_repeat('ab', 32)), "$kind configuration report must exclude credentials.");
    }
    [$collector] = collectorFixture($kind, [new RuntimeException('secret-transport-details'), reportingPull([])], [reportingClient(), reportingClient(2)]);
    $report = $collector->runCollector();
    checkCollector(!$report['ok'] && $report['clients_succeeded'] === 1 && $report['errors'][0]['code'] === 'COLLECT_EXCEPTION', "$kind unexpected transport exception must not block next client.");
    checkCollector(!str_contains(json_encode($report), 'secret-transport-details'), "$kind unexpected exception must be sanitized.");

    $item = reportingItem($kind, 'legacy');
    $payload = $item['payload']; unset($item['payload']);
    $item['payload_json'] = json_encode($payload);
    [$collector, $importer] = collectorFixture($kind, [reportingPull([$item]), reportingAck()]);
    checkCollector($collector->runCollector()['ok'] && $importer->keys === ['legacy'], "$kind legacy payload_json must still import.");
    $item = reportingItem($kind, 'nested');
    $field = $kind === 'order' ? 'order_key' : 'complaint_uuid';
    unset($item[$field]); $item['payload'][$field] = 'nested';
    [$collector, $importer] = collectorFixture($kind, [reportingPull([$item]), reportingAck()]);
    checkCollector($collector->runCollector()['ok'] && $importer->keys === ['nested'], "$kind identifier inside payload must still import.");

    $responses = [reportingPull([reportingItem($kind, 'known')])];
    if ($kind === 'order') { $responses[] = reportingAck(); }
    [$collector] = collectorFixture($kind, $responses);
    $report = $collector->runCollector();
    checkCollector(!$report['ok'] && $report['errors'][0]['code'] === 'ORDER_NOT_FOUND', "$kind known business error must remain actionable.");
    $item = [$field => 'broken', 'payload_json' => '{'];
    $responses = [reportingPull([$item])];
    if ($kind === 'order') { $responses[] = reportingAck(); }
    [$collector] = collectorFixture($kind, $responses);
    $report = $collector->runCollector();
    checkCollector(!$report['ok'] && $report['invalid_items'] === 1 && $report['imported'] === 0, "$kind malformed payload_json must not import.");

    [$collector] = collectorFixture($kind, [reportingPull([reportingItem($kind, 'same'), reportingItem($kind, 'same')]), reportingAck()]);
    $report = $collector->runCollector();
    $keyField = $kind === 'order' ? 'order_keys' : 'complaint_uids';
    checkCollector($report['ok'] && $report['received'] === 2 && $report['ack_done'] === 1 && $collector->requests[1]['body'][$keyField] === ['same'], "$kind ACK must deduplicate keys.");

    [$collector] = collectorFixture($kind, [reportingPull([reportingItem($kind, 'good')]), new RuntimeException('secret-ack-details'), reportingPull([])], [reportingClient(), reportingClient(2)]);
    $report = $collector->runCollector();
    checkCollector(!$report['ok'] && $report['imported'] === 1 && $report['ack_done'] === 0 && $report['clients_succeeded'] === 1, "$kind ACK exception must preserve import count and continue shops.");

    [$collector, $importer] = collectorFixture($kind, [reportingPull([])]);
    $report = $collector->runCollector();
    checkCollector($report['ok'] && $report['clients_succeeded'] === 1 && $report['received'] === 0, "$kind empty queue must succeed.");
    checkCollector(count($collector->requests) === 1 && $importer->keys === [], "$kind empty queue must not ACK or import.");

    foreach ([[401, 'secret-response', null], [500, 'secret-response', null], [0, '', 'timeout secret-password'],
        [200, '<html>secret-password</html>', null], [200, '{}', null], [200, '[]', null],
        [200, '{"items":{}}', null], [200, '{"items":null}', null], [200, '{"items":"secret-password"}', null]] as $response) {
        [$collector, $importer] = collectorFixture($kind, [$response]);
        $report = $collector->runCollector();
        checkCollector(!$report['ok'] && $report['clients_failed'] === 1 && $report['error_count'] === 1, "$kind bad pull must fail.");
        checkCollector(count($collector->requests) === 1 && $importer->keys === [], "$kind bad pull must not import/ACK.");
        checkCollector(!str_contains(json_encode($report), 'secret-password'), "$kind response/transport secrets must not enter report.");
    }

    $responses = [reportingPull([reportingItem($kind, 'bad'), reportingItem($kind, 'good')]), reportingAck()];
    if ($kind === 'order') { $responses[] = reportingAck(); }
    [$collector, $importer, $issues] = collectorFixture($kind, $responses);
    $report = $collector->runCollector();
    $import = $kind === 'order' ? 'import' : 'complaint_import';
    checkCollector($issues->opened() === [[$import, 'bad']] && in_array(['close', $import, 'good'], $issues->writes, true), "$kind refused record is opened in Stan wysylek, imported one closed.");
    checkCollector(!$report['ok'] && $report['received'] === 2 && $report['imported'] === 1 && $report['import_failed'] === 1, "$kind partial import must report failure and preserve progress.");
    checkCollector($report['ack_done'] === 1 && $report['errors'][0]['client_id'] === 1 && $report['errors'][0]['item_key'] === 'bad', "$kind report must identify client and failed item.");
    checkCollector(!str_contains(json_encode($report), 'secret-password'), "$kind raw exception must not enter report.");
    $keyField = $kind === 'order' ? 'order_keys' : 'complaint_uids';
    checkCollector($collector->requests[1]['body'][$keyField] === ['good'] && $collector->requests[1]['body']['action'] === 'done', "$kind ACK done must contain only successful records.");
    if ($kind === 'order') {
        checkCollector($collector->requests[2]['body']['order_keys'] === ['bad'] && $collector->requests[2]['body']['action'] === 'fail', 'Order fail ACK policy must remain.');
        checkCollector(!str_contains(json_encode($collector->requests[2]['body']), 'secret-password'), 'Order failure reason must be sanitized.');
    } else {
        checkCollector(count($collector->requests) === 2, 'Complaint failures must remain unacknowledged.');
    }
    foreach ($collector->requests as $request) {
        checkCollector(in_array('X-Signature: ' . hash_hmac('sha256', $request['raw'], hex2bin(str_repeat('ab', 32))), $request['headers'], true), "$kind request HMAC must remain valid.");
    }

    // Without the retry protocol the exact ACK reply is unknown: only a clear failure counts (strict replies: collector_retry_protocol_test).
    foreach ([[500, '', null], [0, '', 'timeout'], [200, '<html/>', null], [200, '{"ok":false,"updated":1}', null]] as $ack) {
        [$collector, , $issues] = collectorFixture($kind, [reportingPull([reportingItem($kind, 'good')]), $ack]);
        $report = $collector->runCollector();
        checkCollector(!$report['ok'] && $report['imported'] === 1 && $report['ack_done'] === 0, "$kind failed ACK must remain distinct from successful local import.");
        checkCollector($issues->opened() === [[$kind === 'order' ? 'ack' : 'complaint_ack', 'done']], "$kind failed ACK is recorded in Stan wysylek.");
        checkCollector(count($collector->lastReport()['errors']) === 1, "$kind failed ACK is told to the user of the button.");
    }
    [$collector] = collectorFixture($kind, [reportingPull([reportingItem($kind, 'good')]), [200, '{"ok":true,"updated":0}', null]]);
    checkCollector($collector->runCollector()['ok'], "$kind idempotent ACK updated=0 must succeed.");
    [$collector] = collectorFixture($kind, [reportingPull([reportingItem($kind, 'good')]), [200, '{}', null]]);
    checkCollector($collector->runCollector()['ok'], "$kind old ACK reply without details still succeeds.");

    $malformed = [null, 3, ['payload' => 'bad'], ['payload_json' => []], reportingItem($kind, 'good')];
    [$collector, $importer] = collectorFixture($kind, [reportingPull($malformed), reportingAck()]);
    $report = $collector->runCollector();
    checkCollector(!$report['ok'] && $report['invalid_items'] === 4 && $report['imported'] === 1 && $importer->keys === ['good'], "$kind malformed rows must not block later valid rows.");

    [$collector] = collectorFixture($kind, [[500, '', null], reportingPull([reportingItem($kind, 'good')]), reportingAck()], [reportingClient(1), reportingClient(2)]);
    $report = $collector->runCollector();
    checkCollector(!$report['ok'] && $report['clients_failed'] === 1 && $report['clients_succeeded'] === 1 && $report['imported'] === 1, "$kind must continue with next client.");
    $collector->responses = [reportingPull([]), reportingPull([])];
    checkCollector($collector->runCollector()['ok'], "$kind next run must reset errors.");

    $badClient = reportingClient(); $badClient['credentials'] = '{';
    [$collector] = collectorFixture($kind, [reportingPull([])], [$badClient, reportingClient(2)]);
    $report = $collector->runCollector();
    checkCollector(!$report['ok'] && $report['clients_succeeded'] === 1 && count($collector->requests) === 1, "$kind invalid configuration must be visible without blocking next client.");

    [$collector] = collectorFixture($kind, [[500, '', null]]);
    checkCollector(count($collector->runManualCollector()['errors']) === 1, "$kind button reports the shop in error.");
    $collector->responses = [reportingPull([])];
    checkCollector($collector->runManualCollector()['errors'] === [], "$kind button starts from a clean report.");

    $responses = [reportingPull([reportingItem($kind, 'false')])];
    if ($kind === 'order') { $responses[] = reportingAck(); }
    [$collector] = collectorFixture($kind, $responses);
    $report = $collector->runCollector();
    checkCollector(!$report['ok'] && $report['import_failed'] === 1 && $report['ack_done'] === 0, "$kind importer false must not be ACKed done.");

    [$collector] = collectorFixture($kind, array_fill(0, 12, [500, '', null]), array_map('reportingClient', range(1, 12)));
    $report = $collector->runCollector();
    checkCollector($report['error_count'] === 12 && count($report['errors']) === 5 && $report['clients_failed'] === 12, "$kind errors must be bounded without losing counts.");
}

$attachments = [['id' => 17, 'object_key' => 'complaints/test/photo.jpg']];
$item = reportingItem('complaint', 'non-product');
$item['payload'] += ['order_key' => null, 'description' => 'Uszkodzony dokument', 'attachments' => $attachments];
$item['payload']['complaint_type'] = 'NON_PRODUCT';
[$collector, $importer] = collectorFixture('complaint', [reportingPull([$item]), reportingAck()]);
checkCollector($collector->runCollector()['ok'], 'NON_PRODUCT collector contract remains accepted.');
checkCollector($importer->received[0]['data']['complaint_type'] === 'NON_PRODUCT' && $importer->received[0]['attachments'] === $attachments, 'Complaint type and attachment metadata must reach importer.');
$item['payload']['complaint_type'] = 'UNSUPPORTED';
[$collector, $importer] = collectorFixture('complaint', [reportingPull([$item])]);
$report = $collector->runCollector();
checkCollector(!$report['ok'] && $report['errors'][0]['code'] === 'INVALID_COMPLAINT_TYPE' && $importer->keys === [] && count($collector->requests) === 1, 'Unsupported complaint type must remain unacknowledged.');

// Exercise the real monitored-poller callback and CronRunService with an in-memory PDO recorder.
final class CollectorCronPdo extends PDO
{
    public array $writes = [];
    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new class($this, $query) extends PDOStatement {
            public function __construct(private CollectorCronPdo $recorder, private string $sql) {}
            public function fetchColumn(int $column = 0): mixed
            { return str_contains($this->sql, 'DATABASE()') ? 'isolated_poller' : 1; }
            public function execute(?array $params = null): bool
            {
                $this->recorder->writes[] = ['sql' => $this->sql, 'params' => $params];
                return true;
            }
        };
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false { return $this->prepare($query); } // history columns present
    public function lastInsertId(?string $name = null): string|false { return '1'; }
}
$source = trim((string) file_get_contents(__DIR__ . '/../Bin/monitored_poller.php'));
$source = substr($source, strpos($source, 'exit($runner->run(') + 5, -2);
$testLock = '/collector-reporting-' . getmypid() . '.lock';
$source = str_replace('/orders_collector.lock', $testLock, $source);
$testLog = tempnam(sys_get_temp_dir(), 'collector-report-log-');
$previousLog = ini_get('error_log');
ini_set('error_log', $testLog);
try {
    foreach (['partial', 'exception', 'success'] as $scenario) {
        $pdo = new CollectorCronPdo();
        $runner = new CronRunService($pdo);
        $container = new class($scenario) {
            public array $called = [];
            public function __construct(private string $scenario) {}
            public function get(string $class): object
            {
                $this->called[] = $class;
                return new class($this->scenario, $class) {
                    public function __construct(private string $scenario, private string $class) {}
                    public function runCollector(int $limit): array
                    {
                        if ($this->scenario === 'exception' && $this->class === OrderCollectorService::class) {
                            throw new RuntimeException('secret-password');
                        }
                        $report = new CollectorRunReport();
                        if ($this->scenario === 'partial' && $this->class === OrderCollectorService::class) { $report->error('pull', 'HTTP_ERROR', 500); }
                        return $report->toArray();
                    }
                };
            }
        };
        eval('$exitCode = ' . $source . ';');
        $expectedFailure = $scenario !== 'success';
        checkCollector($exitCode === ($expectedFailure ? 1 : 0), 'Monitored poller exit code must match result.');
        checkCollector(count($container->called) === 2, 'Monitored poller must attempt complaints even when orders fail.');
        $updates = array_values(array_filter($pdo->writes, static fn(array $write): bool => str_starts_with($write['sql'], 'UPDATE cron_runs') && !str_contains($write['sql'], 'result_json') && !str_contains($write['sql'], 'scope_key')));
        checkCollector($updates[0]['params'][':status'] === ($expectedFailure ? 'failed' : 'success'), 'Cron status must persist the real outcome.');
        checkCollector(!str_contains(json_encode($pdo->writes), 'secret-password'), 'Raw exceptions must not enter monitoring or Discord queue.');
    }
} finally {
    ini_set('error_log', $previousLog);
    @unlink($testLog);
    @unlink(sys_get_temp_dir() . $testLock);
    restore_error_handler();
}
echo "PASS: collector reporting, response validation, ACK policies and monitored cron ($assertions assertions)\n";
