<?php
declare(strict_types=1);
/*
 * Dokumenty wysyłki : kod CN produktu na nowych dokumentach (WZ, WDT, proforma, CMR), ostrzeżenie w kontroli przed wysyłką,
 * masa brutto / netto i liczba palet na CMR. Base jetable erp_shipping_cn_test, structure copiée depuis TFB_TEST_SOURCE_DB (défaut erp).
 *   php tests/shipping_documents_cn_weight_test.php
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);

use App\Repositories\Client\Order\ShipmentNoticeRepository;
use App\Repositories\Document\Cmr\CMRPackagesRepository;
use App\Repositories\Document\Proforma\ProformaProductRepository;
use App\Repositories\Document\Wdt\WDTProductRepository;
use App\Repositories\Document\Wz\WZProductRepository;
use App\Services\Client\Order\ShipmentMailService;
use App\Services\Document\CMRService;
use App\Services\Shipping\ShipmentDispatchControlService;
use App\Services\Utils\TCPDFService;
use App\Services\Workshop\Migration\MigrationRunner;

function expectCn(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException('FAILED: ' . $message);
}

$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException) {
    echo "shipping_documents_cn_weight_test: SKIPPED (no database)\n";
    exit(0);
}
$testDb = 'erp_shipping_cn_test';
$pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
$pdo->exec("CREATE DATABASE {$testDb} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
foreach (['final_product', 'final_product_customer_price', 'palets_delivery', 'carton_pallet_connection', 'carton_stock', 'carton_stock_complaint', 'document_wz_product',
          'document_wdt_product', 'document_cmr_packages', 'document_proforma_product', 'customer_order', 'customer_order_product', 'customer', 'n_intrastat_code',
          'n_intrastat_review', 'shipment_packaging_record', 'shipment_packaging_item'] as $table) {
    $pdo->exec("CREATE TABLE {$testDb}.{$table} LIKE {$source}.{$table}");
}
$pdo->exec("USE {$testDb}");
for ($i = 0; $i < 2; $i++) {
    foreach (MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/300_intrastat_declaration_cmr_weight.sql')) as $statement) $pdo->exec($statement);
}
$pdo->exec("SET SESSION sql_mode = ''");
// Klient 5, dzień 2026-12-01 : dwie palety, produkt 1 z kodem CN, produkt 2 bez kodu ; paleta 3 innego klienta.
$pdo->exec("INSERT INTO final_product (id, name, weight, ppc, standard_price) VALUES (1, 'Chleb testowy', 500, 10, 20), (2, 'Tarta testowa', 200, 5, 30)");
$pdo->exec("INSERT INTO n_intrastat_code (item_kind, item_id, cn_code) VALUES ('product', 1, '19059080'), ('material', 2, '11010015'), ('product', 3, NULL)");
$pdo->exec("INSERT INTO palets_delivery (id_palet, client, delivery_date, status, id_customer) VALUES (1, '', '2026-12-01', 2, 5), (2, '', '2026-12-01', 2, 5), (3, '', '2026-12-01', 2, 6)");
$pdo->exec("INSERT INTO carton_stock (id_carton, id_product) VALUES (11, 1), (12, 1), (13, 2), (14, 1)");
$pdo->exec("INSERT INTO carton_pallet_connection (id_carton, id_palet) VALUES (11, 1), (12, 2), (13, 2), (14, 3)");
$pdo->exec("INSERT INTO carton_stock_complaint (id_carton, id_customer, shipping_date, status) VALUES (13, 5, '2026-12-01', 1), (14, 5, '2026-12-01', 1)");
$pdo->exec("INSERT INTO customer_order_product (id_order, id_product, quantity_carton, purchase_price) VALUES (7, 1, 2, 20), (7, 2, 1, 30)");

$codes = fn(string $table, string $where, string $column = 'code') => $pdo->query("SELECT DISTINCT id_product, {$column} FROM {$table} WHERE {$where} ORDER BY id_product")->fetchAll(PDO::FETCH_KEY_PAIR);
$expected = [1 => '19059080', 2 => '19059090'];

$wz = new WZProductRepository($pdo);
$wz->insertSelectForStandardShipping(['id_wz' => 1, 'id_customer' => 5, 'shipping_date' => '2026-12-01']);
expectCn($codes('document_wz_product', 'id_document_wz = 1') === $expected, 'WZ: own CN code, else the shared one: ' . json_encode($codes('document_wz_product', 'id_document_wz = 1')));
$wz->insertSelectForComplaintShipping(['id_wz' => 2, 'id_customer' => 5, 'shipping_date' => '2026-12-01']);
expectCn($codes('document_wz_product', 'id_document_wz = 2') === $expected, 'replacement WZ: same rule');
$day = ['id_document_wdt' => 1, 'shipping_date' => '2026-12-01', 'id_customer' => 5, 'id_customer_price' => 5];
$wdt = new WDTProductRepository($pdo);
expectCn(count($wdt->selectForStandardShipping($day)) === 3 && array_column($wdt->selectForStandardShipping($day), 'code', 'id_product') === $expected, 'WDT of a shop with its own prices: same rule');
$wdt->insertSelectForStandardShipping($day);
expectCn($codes('document_wdt_product', 'id_document_wdt = 1') === $expected, 'WDT: same rule');
(new ProformaProductRepository($pdo))->insertFromOrder(1, 7);
expectCn($codes('document_proforma_product', 'id_proforma = 1', 'code_stat') === $expected, 'proforma: same rule: ' . json_encode($codes('document_proforma_product', 'id_proforma = 1', 'code_stat')));
$cmr = new CMRPackagesRepository($pdo);
$cmr->insertSelectBasedOnWz(['id_document_cmr' => 1, 'id_document_wz' => 1]);
expectCn($cmr->getByIdCMR(1)[0]['stats_num'] === '19059080, 19059090', 'CMR: each code of the WZ once: ' . $cmr->getByIdCMR(1)[0]['stats_num']);

// Kontrola przed wysyłką : produkty bez kodu CN, tylko z palet tego klienta i dnia.
$mail = (new ReflectionClass(ShipmentMailService::class))->newInstanceWithoutConstructor();
$control = new ShipmentDispatchControlService(new ShipmentNoticeRepository($pdo), $mail);
$k = $control->forDay('2026-12-01', [5, 6]);
expectCn($k[5]['cn_missing'] === ['Tarta testowa'] && !array_key_exists('cn_missing', $k[6]), 'control: products without a CN code: ' . json_encode($k));
$pdo->exec("INSERT INTO n_intrastat_code (item_kind, item_id, cn_code) VALUES ('product', 2, '19059070')");
expectCn(!array_key_exists('cn_missing', $control->forDay('2026-12-01', [5])[5]), 'control: no warning once the code is entered');
$pdo->exec('RENAME TABLE n_intrastat_code TO x_code');
expectCn($control->forDay('2026-12-01', [5])[5]['cn_missing'] === null, 'control: an impossible check is told, never silent');
$pdo->exec('RENAME TABLE x_code TO n_intrastat_code');

// CMR : masa brutto tylko z kompletu danych opakowań ; inaczej masa netto pod swoją nazwą. Drugie wywołanie nic nie dodaje.
$pdo->exec("INSERT INTO shipment_packaging_record (id, id_shipment_log, status) VALUES (1, 1, 'GENERATED'), (2, 2, 'REQUIRES_DATA')");
$pdo->exec("INSERT INTO shipment_packaging_item (id_shipment_packaging_record, id_product, total_weight_g, calculation_status) VALUES
    (1, 1, 300, 'COMPLETE'), (1, 2, 145, 'COMPLETE'), (2, 1, 300, 'COMPLETE'), (2, 2, NULL, 'MISSING_WEIGHT')");
$cmr->insertSelectBasedOnWz(['id_document_cmr' => 2, 'id_document_wz' => 1]);
$cmr->completeWeights(1, 1, 5, '2026-12-01');
$cmr->completeWeights(1, 1, 5, '2026-12-01');
$cmr->completeWeights(2, 2, 5, '2026-12-01');
$weights = fn(int $id) => array_map(fn($k) => $cmr->getByIdCMR($id)[0][$k], ['net_weight', 'gross_weight', 'pallet_count']);
expectCn(array_map('floatval', $weights(1)) === [11.0, 11.45, 2.0], 'CMR: gross = net 11 kg + packaging 0.445 kg, 2 pallets: ' . json_encode($weights(1)));
expectCn($weights(2)[0] === null && (float) $weights(2)[1] === 11.0 && (int) $weights(2)[2] === 2, 'CMR: packaging weight incomplete, net weight kept: ' . json_encode($weights(2)));

$pdf = new class('P', 'mm', 'a4', true, 'UTF-8', false) extends TCPDFService {
    public array $cells = [];
    public function MultiCell($w, $h, $txt, $border = 0, $align = 'J', $fill = false, $ln = 1, $x = null, $y = null, $reseth = true, $stretch = 0, $ishtml = false, $autopadding = true, $maxh = 0, $valign = 'T', $fitcell = false)
    { $this->cells[] = strip_tags(str_replace('<br>', ' | ', (string) $txt)); return parent::MultiCell(...func_get_args()); }
};
$render = function (array $package) use ($pdf): string {
    $pdf->cells = [];
    (new ReflectionClass(CMRService::class))->newInstanceWithoutConstructor()->renderDocument($pdf, ['cmrData' => [], 'cmrPackageData' => [$package], 'wzData' => ['doc_num' => 'WZ/1']]);
    return implode("\n", $pdf->cells);
};
$text = $render($cmr->getByIdCMR(1)[0]);
expectCn(str_contains($text, 'Waga brutto w kg') && str_contains($text, '11.45 kg | netto / net: 11.00 kg | bez palet') && str_contains($text, 'palety / pallets: 2'), 'CMR PDF: gross and net weight, pallets: ' . $text);
$text = $render($cmr->getByIdCMR(2)[0]);
expectCn(str_contains($text, 'Waga netto w kg') && !str_contains($text, 'Waga brutto') && str_contains($text, '11.00 kg | towar bez opakowań i palet'), 'CMR PDF: the net weight is never called gross: ' . $text);
if (getenv('CMR_PDF_OUT')) file_put_contents((string) getenv('CMR_PDF_OUT'), $pdf->Output('cmr.pdf', 'S'));

$pdo->exec("DROP DATABASE {$testDb}");
echo "shipping_documents_cn_weight_test: OK\n";
