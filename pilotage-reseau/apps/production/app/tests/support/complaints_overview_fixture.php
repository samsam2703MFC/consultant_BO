<?php
/** Strona « Reklamacje » z danymi testowymi, bez bazy ani serwera : HTML na wyjściu (tests/complaints_filters_ui_test.cjs). */
declare(strict_types=1);
require __DIR__ . '/../../public/vendor/autoload.php';
define('ROOT', '');
function user($key) { return $key === 'id' ? 1 : 'Test'; }
$c = static fn(int $id, ?string $status, ?string $received, ?string $reported, ?string $accepted, ?string $closed): array => [
    'id' => $id, 'complaint_key' => 'CMP-TEST-' . $id, 'customer_name' => 'Sklep testowy <b>' . $id . '</b>', 'product_name' => 'Produkt testowy', 'id_product' => 1, 'complaint_type' => 'PRODUCT',
    'complaint_reason' => 'other', 'requested_action' => 'REPLACEMENT', 'compensation_method' => 'REPLACEMENT', 'product_quantity' => 2, 'accepted_quantity' => 2, 'single_purchase_price' => 10,
    'client_comment' => 'Dane testowe', 'production_response' => 'Odpowiedź', 'acceptance_status' => $status, 'acceptance_timestamp' => $received, 'reported_at' => $reported, 'accepted_at' => $accepted,
    'closed_on' => $closed, 'attachments' => [],
];
$rows = ($argv[1] ?? '') === 'empty' ? [] : [
    $c(106, 'NEW', '2026-11-10 09:00:00', '2026-11-03 08:00:00', null, null),
    $c(105, 'ACCEPTED', '2026-11-09 09:00:00', '2026-11-01 23:59:59', '2026-11-20 16:45:00', null),
    $c(104, 'ACCEPTED', '2026-11-08 09:00:00', '2026-11-05 00:00:00', null, null),              // przyjęta przed migracją 285
    $c(103, 'REJECTED', '2026-11-07 09:00:00', null, null, '2026-11-15 10:00:00'),
    $c(102, 'ACCEPTED', null, '2026-11-04 09:00:00', '2026-11-12 00:00:00', null),
    $c(101, 'IN_REVIEW', '0000-00-00 00:00:00', '2026-11-02 09:00:00', null, null),
];
$view = new class {
    public function view(string $name, array $data = []): void {}
    public function render(array $data): void { extract($data); require __DIR__ . '/../../App/Views/client/complaint/overview.view.php'; }
};
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new RuntimeException("{$msg} ({$file}:{$line})"); });
ob_start();
$view->render(['complaints' => $rows, 'chart' => null, 'shipment_filter' => null]);
$html = ob_get_clean();
echo $html;
