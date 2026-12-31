<?php
declare(strict_types=1);

require __DIR__ . '/support/collector_transport_fixture.php';
use App\Services\Client\CollectorRetryBatch;
use App\Services\Client\CollectorRunReport;

function retryPull(array $items, array $summary = ['waiting' => 0, 'failed' => 0, 'leased' => 1]): array
{
    return [200, json_encode(['retry_protocol' => 2, 'retry_summary' => $summary, 'items' => $items]), null];
}
function retryItem(string $kind, string $key, int $id = 1): array
{
    return reportingItem($kind, $key) + ['id' => $id, 'retry_token' => str_repeat('a', 64)];
}
function retryAck(): array { return [200, '{"retry_protocol":2,"ok":true,"updated":1}', null]; }

set_error_handler(static function (int $severity, string $message): never { throw new RuntimeException($message); });
try {
    foreach (['order', 'complaint'] as $kind) {
        // New producer supports old API without changing legacy fail behavior.
        $responses = [reportingPull([reportingItem($kind, 'bad')])];
        if ($kind === 'order') { $responses[] = reportingAck(); }
        [$collector] = collectorFixture($kind, $responses);
        $report = $collector->runCollector();
        checkCollector(!$report['ok'] && count($collector->requests) === ($kind === 'order' ? 2 : 1), "$kind fallback keeps legacy failure behavior.");
        if ($kind === 'order') { checkCollector(!isset($collector->requests[1]['body']['retry_protocol']), 'Legacy ACK has no v2 receipts.'); }

        [$collector] = collectorFixture($kind, [retryPull([]),]);
        $report = $collector->runCollector();
        checkCollector($report['ok'] && $report['retry_leased'] === 1 && $report['error_count'] === 0 && count($collector->requests) === 1, "$kind existing backlog counters are not a new error.");

        [$collector] = collectorFixture($kind, [retryPull([retryItem($kind, 'bad', 1), retryItem($kind, 'good', 2)], ['waiting' => 4, 'failed' => 3, 'leased' => 2]), retryAck(), retryAck()]);
        $report = $collector->runCollector();
        checkCollector(!$report['ok'] && $report['imported'] === 1 && $report['ack_done'] === 1 && $report['ack_fail'] === 1, "$kind v2 confirms both success and failure receipts.");
        checkCollector($collector->lastReport()['retry_waiting'] === 4 && $collector->lastReport()['retry_failed'] === 3, "$kind retry state is told to the user of the button.");
        checkCollector($report['retry_waiting'] === 4 && $report['retry_failed'] === 3, "$kind exposes retry state without copying payloads.");
        $done = $collector->requests[1]['body']; $fail = $collector->requests[2]['body'];
        checkCollector($done['retry_protocol'] === 2 && $done['receipts'] === [['id' => 2, 'token' => str_repeat('a', 64)]], "$kind done refers to the correct leased attempt.");
        checkCollector($fail['action'] === 'fail' && $fail['receipts'] === [['id' => 1, 'token' => str_repeat('a', 64), 'error_code' => 'IMPORT_FAILED']], "$kind failure code is sanitized and refers to failed attempt.");
        checkCollector(!str_contains(json_encode($report), str_repeat('a', 64)) && !str_contains(json_encode($fail), 'secret-password'), "$kind reports do not expose tokens or exception text.");
        foreach ($collector->requests as $request) {
            checkCollector(in_array('X-Signature: ' . hash_hmac('sha256', $request['raw'], hex2bin(str_repeat('ab', 32))), $request['headers'], true), "$kind signs the extended receipt body.");
        }

        // A row can be rejected by ID/token even when its business key is missing.
        $malformed = ['id' => 7, 'retry_token' => str_repeat('b', 64), 'payload' => null];
        [$collector, $importer] = collectorFixture($kind, [retryPull([$malformed]), retryAck()]);
        $report = $collector->runCollector();
        checkCollector(!$report['ok'] && $report['invalid_items'] === 1 && $report['ack_fail'] === 1 && $importer->keys === [], "$kind poison row can be reported without a business key.");
        checkCollector($collector->requests[1]['body']['receipts'][0]['id'] === 7 && $collector->requests[1]['body']['receipts'][0]['error_code'] === 'INVALID_ITEM', "$kind poison row does not block the queue forever.");

        foreach ([['id' => 1], ['id' => '1', 'retry_token' => str_repeat('a', 64)], ['id' => 1, 'retry_token' => 'bad'],
            ['id' => 0, 'retry_token' => str_repeat('a', 64)]] as $metadata) {
            $item = array_replace(reportingItem($kind, 'good'), $metadata);
            [$collector, $importer] = collectorFixture($kind, [retryPull([$item])]);
            $report = $collector->runCollector();
            checkCollector(!$report['ok'] && $report['errors'][0]['code'] === 'INVALID_RETRY_RESPONSE' && $importer->keys === [] && count($collector->requests) === 1, "$kind missing/corrupt lease must not fall back or import.");
        }
        [$collector] = collectorFixture($kind, [retryPull([retryItem($kind, 'one'), retryItem($kind, 'two')])]);
        checkCollector($collector->runCollector()['errors'][0]['code'] === 'INVALID_RETRY_RESPONSE', "$kind duplicate receipt ID is rejected.");

        foreach ([[200, '{"ok":true,"updated":1}', null], [409, '{"status":"error"}', null], [503, '', null], [0, '', 'timeout']] as $ack) {
            [$collector] = collectorFixture($kind, [retryPull([retryItem($kind, 'good')]), $ack]);
            $report = $collector->runCollector();
            checkCollector(!$report['ok'] && $report['imported'] === 1 && $report['ack_done'] === 0, "$kind rollback/storage/transport failure is not a confirmed v2 ACK.");
        }
        // Dependency code reaches API, which owns the actual scheduling decision.
        [$collector] = collectorFixture($kind, [retryPull([retryItem($kind, 'known')]), retryAck()]);
        checkCollector(!$collector->runCollector()['ok'] && $collector->requests[1]['body']['receipts'][0]['error_code'] === 'ORDER_NOT_FOUND', "$kind keeps known dependency classification.");
    }
    // Codes known only here never reach the shop.
    [$collector] = collectorFixture('order', [retryPull([['payload' => ['expected_date' => '30.11.2026', 'products' => []]] + retryItem('order', 'dated')]), retryAck()]);
    $report = $collector->runCollector();
    checkCollector($report['errors'][0]['code'] === 'BAD_DATE' && $collector->requests[1]['body']['receipts'][0]['error_code'] === 'INVALID_ORDER_DATE', 'Local date code is translated for the shop.');
    foreach ([['retry_protocol' => '2'], ['retry_protocol' => 3], ['retry_protocol' => 2],
        ['retry_protocol' => 2, 'retry_summary' => ['waiting' => -1, 'failed' => 0, 'leased' => 0]],
        ['retry_protocol' => 2, 'retry_summary' => ['waiting' => '0', 'failed' => 0, 'leased' => 0]]] as $extra) {
        [$collector] = collectorFixture('order', [[200, json_encode($extra + ['items' => []]), null]]);
        checkCollector(!$collector->runCollector()['ok'], 'Invalid negotiated version or summary must fail closed.');
    }
} finally { restore_error_handler(); }
echo "PASS: negotiated retry receipts, legacy fallback, poison rows and stale ACK handling ($assertions assertions)\n";
