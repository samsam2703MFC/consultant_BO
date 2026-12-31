<?php
declare(strict_types=1);

require __DIR__ . '/../public/vendor/autoload.php';
use App\Services\Client\CollectorRunReport;

$assertions = 0;
function checkRunReport(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) { throw new RuntimeException($message); }
}
set_error_handler(static function (int $severity, string $message): never { throw new RuntimeException($message); });
try {
    $fresh = (new CollectorRunReport())->toArray();
    checkRunReport($fresh['ok'] && $fresh['error_count'] === 0 && $fresh['errors'] === [], 'Fresh report must succeed.');
    foreach (['clients_total', 'clients_succeeded', 'clients_failed', 'received', 'imported', 'import_failed', 'invalid_items', 'ack_done', 'ack_fail'] as $counter) {
        checkRunReport($fresh[$counter] === 0, "$counter starts at zero.");
    }
    foreach ([199, 300, 301, 400, 401, 403, 404, 429, 500, 503] as $status) {
        $report = new CollectorRunReport();
        checkRunReport($report->readItems($status, '{"items":[]}', null) === null, "HTTP $status must fail.");
        checkRunReport($report->toArray()['errors'][0]['code'] === 'HTTP_ERROR', 'HTTP error classification.');
    }
    foreach ([200, 201, 202, 299] as $status) {
        $report = new CollectorRunReport();
        checkRunReport($report->readItems($status, '{"items":[]}', null) === [] && $report->ok(), 'Any valid 2xx pull is accepted.');
    }
    foreach (['', '{', '<html/>', "{\"items\":\"\xFF\"}"] as $body) {
        $report = new CollectorRunReport();
        checkRunReport($report->readItems(200, $body, null) === null && $report->toArray()['errors'][0]['code'] === 'INVALID_JSON', 'Malformed JSON must be classified.');
    }
    foreach (['null', 'true', '1', '"text"', '[]', '{}', '{"items":null}', '{"items":true}', '{"items":1}', '{"items":{}}'] as $body) {
        $report = new CollectorRunReport();
        checkRunReport($report->readItems(200, $body, null) === null && $report->toArray()['errors'][0]['code'] === 'INVALID_RESPONSE', 'Wrong pull shape must be classified.');
    }
    $report = new CollectorRunReport();
    $report->readItems(200, '{"items":[]}', 'private transport details');
    checkRunReport($report->toArray()['errors'][0]['code'] === 'TRANSPORT_ERROR', 'Transport error overrides HTTP success.');
    checkRunReport(!str_contains(json_encode($report->toArray()), 'private'), 'Transport text is never copied.');
    $report = new CollectorRunReport();
    $items = $report->readItems(200, '{"items":[{"payload":{"description":"Zażółć gęślą"}},null],"count":2}', null);
    checkRunReport(count($items) === 2 && $items[0]['payload']['description'] === 'Zażółć gęślą', 'Unicode and nested data survive decoding.');
    checkRunReport($report->toArray()['received'] === 2, 'All received rows are counted before item validation.');

    foreach (['done', 'fail'] as $action) {
        foreach (['null', '[]', '{}', '{"ok":false,"updated":1}', '{"ok":1,"updated":1}', '{"ok":"true","updated":1}',
            '{"ok":true}', '{"ok":true,"updated":null}', '{"ok":true,"updated":true}', '{"ok":true,"updated":"1"}',
            '{"ok":true,"updated":1.5}', '{"ok":true,"updated":-1}'] as $body) {
            $report = new CollectorRunReport();
            $report->acknowledge(200, $body, null, $action, 3);
            $data = $report->toArray();
            checkRunReport(!$data['ok'] && $data['ack_' . $action] === 0 && $data['errors'][0]['phase'] === 'ack_' . $action, 'Invalid ACK cannot increase confirmed keys.');
        }
        foreach ([[500, '{}', null, 'HTTP_ERROR'], [200, '{', null, 'INVALID_JSON'], [200, '{}', 'private transport details', 'TRANSPORT_ERROR']] as [$status, $body, $transport, $code]) {
            $report = new CollectorRunReport();
            $report->acknowledge($status, $body, $transport, $action, 3);
            checkRunReport($report->toArray()['errors'][0]['code'] === $code, 'ACK error classification must be stable.');
        }
        foreach ([0, 1, 3] as $updated) {
            $report = new CollectorRunReport();
            $report->acknowledge(200, json_encode(['ok' => true, 'updated' => $updated]), null, $action, 3);
            checkRunReport($report->ok() && $report->toArray()['ack_' . $action] === 3, 'ACK counts submitted keys, including idempotent updated=0.');
        }
    }

    foreach (['ORDER_123:abc-def.0', str_repeat('a', 96), '', str_repeat('a', 97), "bad\nkey", 'bad key', 'https://user:password@host', 'zażółć'] as $key) {
        $report = new CollectorRunReport();
        $report->error('import', 'IMPORT_FAILED', 0, 0, $key);
        $error = $report->toArray()['errors'][0];
        checkRunReport(isset($error['item_key']) === in_array($key, ['ORDER_123:abc-def.0', str_repeat('a', 96)], true), 'Only bounded ASCII identifiers are exposed.');
        checkRunReport($error['item_index'] === 0 && $error['http_code'] === 0, 'Zero-valued index/status is retained.');
    }
    $aggregate = new CollectorRunReport();
    for ($client = 1; $client <= 3; $client++) {
        $report = new CollectorRunReport();
        $report->increment('received', 10);
        $report->increment('imported', 3);
        for ($index = 0; $index < 7; $index++) { $report->error('import', 'IMPORT_FAILED', null, $index, 'item-' . $index); }
        $aggregate->merge($report, $client);
    }
    $snapshot = $aggregate->toArray();
    checkRunReport($snapshot['received'] === 30 && $snapshot['imported'] === 9 && $snapshot['error_count'] === 21, 'Aggregation retains every counter/error.');
    checkRunReport(count($snapshot['errors']) === 5 && $snapshot['errors'][0]['client_id'] === 1, 'Aggregation bounds diagnostic examples and records the client.');
    $snapshot['errors'][0]['code'] = 'MODIFIED';
    checkRunReport($aggregate->toArray()['errors'][0]['code'] === 'IMPORT_FAILED', 'Returned arrays cannot modify stored report.');
    foreach (['INVALID_ORDER_DATA', 'INVALID_ORDER_DATE', 'INVALID_ORDER_PRODUCTS', 'INVALID_ORDER_PRODUCT_QUANTITY', 'INVALID_ORDER_PRODUCT_PRICE',
        'CLIENT_NOT_FOUND', 'ORDER_NOT_FOUND', 'ORDER_NOT_LINKED_WITH_WDT', 'WDT_NOT_FOUND', 'WDT_PRODUCTS_NOT_FOUND',
        'PRODUCT_NOT_FOUND_IN_WDT', 'INVALID_COMPLAINT_TYPE', 'INVALID_COMPLAINT_ATTACHMENT', 'COMPLAINT_ATTACHMENT_MISMATCH',
        'INSERT_COMPLAINT_ATTACHMENT_ERROR', 'INSERT_COMPLAINT_ERROR', 'INSERT_ORDER_ERROR', 'INSERT_ORDER_PRODUCT_ERROR', 'INSERT_PROFORMA_ERROR'] as $code) {
        checkRunReport(CollectorRunReport::exceptionCode(new RuntimeException($code)) === $code, 'Recognized business error must remain useful.');
    }
    foreach (['SQLSTATE user/password', 'https://user:password@host', 'UNKNOWN_ERROR', ''] as $message) {
        checkRunReport(CollectorRunReport::exceptionCode(new RuntimeException($message)) === 'IMPORT_FAILED', 'Unrecognized exception details must be hidden.');
    }
    // Our importers: detail after the code, local codes shown here but never sent to the shop.
    foreach ([['BAD_DATE: 30.11.2026', 'BAD_DATE', 'INVALID_ORDER_DATE'], ['INSERT_PROFORMA_ERROR: SQLSTATE x', 'INSERT_PROFORMA_ERROR', 'INSERT_PROFORMA_ERROR'],
        ['INVALID_ORDER_PRODUCT_PRICE: SKU 12', 'INVALID_ORDER_PRODUCT_PRICE', 'INVALID_ORDER_PRODUCT_PRICE'],
        ['DELIVERY_PALLET_UNKNOWN', 'DELIVERY_PALLET_UNKNOWN', 'IMPORT_FAILED'], ['private text', 'IMPORT_FAILED', 'IMPORT_FAILED']] as [$message, $shown, $sent]) {
        checkRunReport(CollectorRunReport::exceptionCode(new RuntimeException($message)) === $shown, "Shown code of $message.");
        checkRunReport(CollectorRunReport::receiptCode(new RuntimeException($message)) === $sent, "Receipt code of $message.");
        checkRunReport(CollectorRunReport::safeErrors([['phase' => 'import', 'code' => $shown]])[0]['code'] === $shown, 'Local codes are readable in the history.');
    }
    // An API without the retry protocol: any 2xx confirms, as before, except an explicit refusal or a page that is not JSON.
    foreach (['' => true, '{}' => true, '{"ok":true}' => true, '{"status":"ok"}' => true, '{"ok":false}' => false, '<html/>' => false] as $body => $expected) {
        $report = new CollectorRunReport();
        checkRunReport($report->acknowledge(200, (string) $body, null, 'done', 2, false) === $expected && $report->toArray()['ack_done'] === ($expected ? 2 : 0), "Legacy ACK « $body ».");
    }
    checkRunReport((new CollectorRunReport())->acknowledge(500, '{"ok":true}', null, 'done', 2, false) === false, 'Legacy ACK still needs a 2xx.');
} finally { restore_error_handler(); }
echo "PASS: report validation, aggregation and bounded diagnostics ($assertions assertions)\n";
