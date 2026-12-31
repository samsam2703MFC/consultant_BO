<?php
declare(strict_types=1);
/*
 * Largeur sur téléphone (390 px) : les pages principales ne défilent pas sur le côté ; seul un tableau ou la barre d'étapes défile.
 *   php tests/mobile_width_test.php
 * ERP servi par php -S contre la base erp_mobile_width_test (recréée puis supprimée), mesuré dans Chromium (playwright).
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/http_erp.php';

$node = 'NODE_PATH=' . escapeshellarg(getenv('NODE_PATH') ?: trim((string) shell_exec('npm root -g 2>/dev/null'))) . ' node ' . escapeshellarg(__DIR__ . '/support/mobile_width.cjs');
if (trim((string) shell_exec($node . ' --check 2>/dev/null')) !== 'ok') { echo "mobile_width_test: SKIPPED (no playwright)\n"; exit(0); }

$erp = new HttpErp('erp_mobile_width_test');
$sid = $erp->user(1, null);
// Un client et une palette au nom long : la page est mesurée avec une ligne, pas seulement vide.
$add = static function (string $table, array $v) use ($erp): void {
    foreach ($erp->db->query("SHOW COLUMNS FROM `{$table}`") as $c) {
        if (array_key_exists($c['Field'], $v) || $c['Null'] === 'YES' || $c['Default'] !== null || str_contains($c['Extra'], 'auto_increment')) continue;
        $v[$c['Field']] = preg_match('/int|decimal|double|float/', $c['Type']) ? 0 : (preg_match('/date|timestamp/', $c['Type']) ? date('Y-m-d H:i:s') : 'x');
    }
    $erp->db->prepare("INSERT INTO `{$table}` (`" . implode('`,`', array_keys($v)) . '`) VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')')->execute(array_values($v));
};
$add('customer', ['id' => 1, 'company' => 'Klient testowy z bardzo długą nazwą firmy SPRL', 'fac_street' => 'Rue', 'fac_zip' => '1000', 'fac_town' => 'Bruxelles', 'fac_country' => 'BE', 'active' => 1, 'default_currency' => 'EUR']);
$add('final_product', ['id' => 1, 'name' => 'Produkt testowy z długą nazwą', 'ppc' => 10, 'standard_price' => 20, 'active' => 1]);
$add('customer_order', ['id' => 1, 'id_customer' => 1, 'status' => 1, 'expected_shipping_date' => date('Y-m-d'), 'create_order_date' => date('Y-m-d H:i:s'), 'reference' => '']);
$add('customer_order_product', ['id_order' => 1, 'id_product' => 1, 'quantity_carton' => 3, 'expected_quantity_carton' => 3, 'purchase_price' => 20]);

$paths = ['/today', '/client-orders', '/client-orders/archive', '/client-orders/1/edit', '/proforma-documents', '/invoice-documents', '/shipping/wizard', '/shipments', '/shipments/differences', '/franchise-complaints',
    '/communication/messages', '/communication/outbox', '/price-lists/general', '/finances/price-wizard', '/finances/payments-day', '/finances/sales-analytics', '/clients', '/logistics', '/logistics/loading', '/logistics/deliveries',
    '/logistics/stock', '/workshop/stock', '/workshop/buy', '/workshop/receiving', '/production/forecast', '/test-products/new', '/settings/ai', '/time', '/my-leave', '/organization/access'];
exec($node . ' ' . escapeshellarg("http://127.0.0.1:{$erp->port}") . ' ' . escapeshellarg($sid) . ' ' . implode(' ', array_map('escapeshellarg', $paths)) . ' 2>&1', $out, $code);
$rows = json_decode((string) end($out), true);
if ($code !== 0 || !is_array($rows)) { echo "FAIL Chromium : " . implode("\n", $out) . "\n"; exit(1); }
$fail = 0;
foreach ($rows as $r) {
    $ok = $r['status'] === 200 && $r['over'] <= 2;
    if (!$ok) $fail++;
    echo ($ok ? 'ok   ' : 'FAIL ') . $r['path'] . ($ok ? '' : " : {$r['status']}, +{$r['over']} px " . implode(', ', $r['wide'])) . "\n";
}
if (count($rows) !== count($paths)) { echo "FAIL pages mesurées : " . count($rows) . ' / ' . count($paths) . "\n"; $fail++; }
echo $fail ? "{$fail} FAIL\n" : "mobile_width_test: OK\n";
exit($fail ? 1 : 0);
