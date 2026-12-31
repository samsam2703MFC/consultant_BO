<?php
declare(strict_types=1);
/*
 * Ewidencja opakowań wysyłki (BDO) i raport PPWR : sumy, braki uzupełniane po wysyłce, raporty okresowe.
 * Base jetable erp_packaging_evidence_test, structure copiée depuis TFB_TEST_SOURCE_DB (défaut erp).
 *   php tests/shipment_packaging_evidence_test.php
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);

use App\Services\Shipping\ShipmentPackagingPdfService;
use App\Services\Shipping\ShipmentPackagingReportPdfService;
use App\Services\Shipping\ShipmentPackagingReportService;
use App\Services\Shipping\ShipmentPackagingService;
use App\Services\Shipping\ShipmentPpwrPdfService;
use App\Services\Shipping\ShipmentPpwrReportPdfService;
use App\Services\Shipping\ShipmentPpwrReportService;
use App\Services\Workshop\Migration\MigrationRunner;

function expectEvidence(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException('FAILED: ' . $message);
}

/** Tekst PDF (pdftotext) albo null, gdy narzędzia brak. */
function evidencePdfText(string $pdf): ?string
{
    if (!trim((string) shell_exec('command -v pdftotext'))) return null;
    $file = tempnam(sys_get_temp_dir(), 'bdo');
    file_put_contents($file, $pdf);
    $text = (string) shell_exec('pdftotext -layout ' . escapeshellarg($file) . ' -');
    unlink($file);
    return preg_replace('/\s+/u', ' ', $text);
}

$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException) {
    echo "shipment_packaging_evidence_test: SKIPPED (no database)\n";
    exit(0);
}
$testDb = 'erp_packaging_evidence_test';
$pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
$pdo->exec("CREATE DATABASE {$testDb} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
foreach (['shipment_log', 'complaint_shipping_log', 'shipment_packaging_record', 'shipment_packaging_item', 'document_wz', 'document_wz_product', 'final_product',
          'final_product_ppwr_sales_packaging', 'product_recipe', 'flattened_recipe_ingredient', 'raw_material', 'unit', 'raw_material_ppwr_profile', 'raw_material_ppwr_dimension',
          'customer', 'n_prod_param'] as $table) {
    $pdo->exec("CREATE TABLE {$testDb}.{$table} LIKE {$source}.{$table}");
}
$pdo->exec("USE {$testDb}");
// Migration 301 (deux passages) : numéro BDO réglable, date de complément des lignes.
for ($i = 0; $i < 2; $i++) {
    foreach (MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/301_bdo_packaging_evidence.sql')) as $statement) $pdo->exec($statement);
}

$ins = function (string $table, array $row) use ($pdo): int {
    $pdo->prepare("INSERT INTO {$table} (" . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
    return (int) $pdo->lastInsertId();
};
$one = fn(string $sql, array $p = []) => (function () use ($pdo, $sql, $p) { $q = $pdo->prepare($sql); $q->execute($p); return $q->fetch() ?: null; })();

try {
    // Dane : jedna wysyłka, dokument WZ i pozycje ewidencji wpisane wprost (kompletne tylko po jednej stronie).
    $pdo->exec("SET SESSION sql_mode = ''");
    $ins('document_wz', ['id' => 1, 'doc_num' => 'WZ/1/2026', 'consignor_name' => 'Zakład', 'consignee_name' => 'Klient testowy']);
    $ins('shipment_log', ['id' => 1, 'shipment_date' => '2026-11-10', 'id_customer' => 5, 'id_wz' => 1, 'id_wdt' => 1]);
    $ins('customer', ['id' => 5, 'company' => 'Klient testowy']);
    $ins('shipment_packaging_record', ['id' => 1, 'id_shipment_log' => 1, 'status' => 'REQUIRES_DATA', 'ppwr_evidence_basis' => 'SHIPMENT_SNAPSHOT']);
    $base = ['id_shipment_packaging_record' => 1, 'id_document_wz' => 1, 'id_product' => 7, 'product_name_snapshot' => 'Tarta', 'shipped_cartons' => 10, 'source_unit_snapshot' => 'szt',
        'units_per_carton_snapshot' => 1, 'packaging_usage_type_snapshot' => 'SINGLE_USE', 'ppwr_dominant_material_snapshot' => 'PAPER_CARDBOARD'];
    // 1 000 g po obu stronach ; 500 g tylko BDO ; 70 g tylko PPWR (brak kategorii BDO) ; ani jedno, ani drugie.
    $ins('shipment_packaging_item', $base + ['id_raw_material' => 31, 'material_name_snapshot' => 'Karton', 'bdo_material_category_snapshot' => 'PAPER_CARDBOARD', 'total_weight_g' => 1000, 'ppwr_total_weight_g' => 1000, 'calculation_status' => 'COMPLETE', 'ppwr_calculation_status' => 'COMPLETE']);
    $ins('shipment_packaging_item', $base + ['id_raw_material' => 32, 'material_name_snapshot' => 'Wkładka', 'bdo_material_category_snapshot' => 'PAPER_CARDBOARD', 'total_weight_g' => 500, 'ppwr_total_weight_g' => null, 'calculation_status' => 'COMPLETE', 'ppwr_calculation_status' => 'MISSING_WEIGHT']);
    $ins('shipment_packaging_item', $base + ['id_raw_material' => 33, 'material_name_snapshot' => 'Etykieta', 'total_weight_g' => null, 'ppwr_total_weight_g' => 70, 'calculation_status' => 'MISSING_CATEGORY', 'ppwr_calculation_status' => 'COMPLETE']);
    $ins('shipment_packaging_item', $base + ['id_raw_material' => 34, 'material_name_snapshot' => 'Taśma', 'total_weight_g' => null, 'ppwr_total_weight_g' => null, 'calculation_status' => 'MISSING_WEIGHT', 'ppwr_calculation_status' => 'MISSING_WEIGHT']);
    $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");

    $container = (new DI\ContainerBuilder())->addDefinitions([PDO::class => $pdo])->build();
    $service = $container->get(ShipmentPackagingService::class);

    // --- Suma wysyłki : BDO z mas BDO, PPWR z mas PPWR.
    $snapshot = $service->getSnapshotForShipment(1);
    expectEvidence(count($snapshot['summary']) === 1 && (float) $snapshot['summary'][0]['total_weight_g'] === 1500.0, 'BDO total = complete BDO items (1000 + 500), got ' . json_encode($snapshot['summary']));
    expectEvidence(count($snapshot['ppwr_summary']) === 1 && (float) $snapshot['ppwr_summary'][0]['total_weight_g'] === 1070.0, 'PPWR total = items with a PPWR mass (1000 + 70), got ' . json_encode($snapshot['ppwr_summary']));
    $text = evidencePdfText($container->get(ShipmentPackagingPdfService::class)->generateDocumentPDF(1)['file_string']);
    expectEvidence($text === null || (str_contains($text, '1,50 kg') && str_contains($text, 'pozycje bez kompletnych danych: 2')), 'BDO PDF: 1,50 kg and 2 incomplete items: ' . $text);
    $text = evidencePdfText($container->get(ShipmentPpwrPdfService::class)->generateDocumentPDF(1)['file_string']);
    expectEvidence($text === null || (str_contains($text, '1 070 g') && str_contains($text, 'pozycje bez masy opakowania: 2')), 'PPWR PDF: 1 070 g and 2 items without mass: ' . $text);

    // --- Raporty okresowe : etykiety po polsku, zera zamiast pustych pól, pozycje niewliczone, zakres raportu.
    $ins('complaint_shipping_log', ['shipment_date' => '2026-11-12', 'id_customer' => 5, 'id_wz' => 2, 'id_cmr' => 2, 'id_employee' => 1]);
    $bdo = $container->get(ShipmentPackagingReportService::class);
    $csv = $bdo->generateCsv($bdo->getReport('2026-11-01', '2026-11-30'));
    expectEvidence(str_contains($csv, '"Papier i tektura";Jednorazowe;1500,00;1,50') && !str_contains($csv, 'PAPER_CARDBOARD') && !str_contains($csv, 'SINGLE_USE'), 'BDO CSV with Polish labels: ' . $csv);
    expectEvidence(str_contains($csv, '"Pozycje bez masy albo kategorii (niewliczone)";2'), 'BDO CSV counts items without mass: ' . $csv);
    expectEvidence(str_contains($csv, 'Opakowania transportowe (palety') && str_contains($csv, 'Dostawy zastępcze (reklamacje) w tym okresie: 1.'), 'BDO CSV says what is not counted: ' . $csv);
    $empty = $bdo->getReport('2025-01-01', '2025-01-31');
    expectEvidence(str_contains($bdo->generateCsv($empty), '"Ewidencje kompletne";0') && $empty['coverage']['without_evidence_count'] !== null, 'empty period: zeros, no blank cells');
    expectEvidence(!str_contains($bdo->generateCsv($empty), 'Dostawy zastępcze (reklamacje)'), 'no replacement note without replacement shipment');
    $text = evidencePdfText($container->get(ShipmentPackagingReportPdfService::class)->generate($bdo->getReport('2026-11-01', '2026-11-30'))['file_string']);
    expectEvidence($text === null || (str_contains($text, 'Opakowania transportowe') && str_contains($text, 'Dostawy zastępcze (reklamacje) w tym okresie: 1.')), 'BDO period PDF: scope notes: ' . $text);
    $ppwr = $container->get(ShipmentPpwrReportService::class)->getReport('2026-11-01', '2026-11-30');
    expectEvidence((int) $ppwr['coverage']['missing_ppwr_weight_count'] === 2 && (int) $ppwr['coverage']['replacement_shipment_count'] === 1 && (float) $ppwr['summary'][0]['total_weight_g'] === 1070.0, 'PPWR period report: items without mass and replacements: ' . json_encode($ppwr));
    expectEvidence((int) $container->get(ShipmentPpwrReportService::class)->getReport('2025-01-01', '2025-01-31')['coverage']['missing_ppwr_snapshot_count'] === 0, 'PPWR empty period: zero');
    $text = evidencePdfText($container->get(ShipmentPpwrReportPdfService::class)->generate($ppwr)['file_string']);
    expectEvidence($text === null || (str_contains($text, 'Opakowania transportowe') && str_contains($text, 'Dostawy zastępcze (reklamacje) w tym okresie: 1.')), 'PPWR period PDF: scope notes: ' . $text);

    // --- Numer BDO : jedno ustawienie, domyślnie dotychczasowy numer, na zestawieniu opakowań i na fakturze WDT.
    expectEvidence($one("SELECT value, default_value, value_type FROM n_prod_param WHERE code = 'company.bdo_number'") === ['value' => '000507840', 'default_value' => '000507840', 'value_type' => 'string'], 'migration 301: BDO number parameter');
    $wdtText = function () use ($pdo): ?string {
        $pdf = new App\Services\Utils\TCPDFService('P', 'mm', 'A4', true, 'UTF-8', false);
        (new DI\ContainerBuilder())->addDefinitions([PDO::class => $pdo])->build()->get(App\Services\Document\WDTService::class)->renderDocument($pdf, ['lang' => 'pl', 'wdtProductData' => [], 'ksefSubmission' => [], 'wdtData' => [
            'doc_num' => 'WDT/1', 'invoiced_date' => '2026-11-10', 'established_date' => '2026-11-10', 'shipping_date' => '2026-11-10', 'palette_nums' => '1', 'currency' => 'EUR',
            'consignor_name' => 'Zakład', 'consignor_address_1' => '', 'consignor_address_2' => '', 'consignor_nip' => 'PL0000000000', 'consignor_bank' => '', 'consignor_swift' => '',
            'consignee_name' => 'Klient testowy', 'consignee_address_1' => '', 'consignee_address_2' => '', 'consignee_nip' => 'BE0000000000']]);
        return evidencePdfText($pdf->Output('', 'S'));
    };
    $packagingText = fn() => evidencePdfText((new DI\ContainerBuilder())->addDefinitions([PDO::class => $pdo])->build()->get(ShipmentPackagingPdfService::class)->generateDocumentPDF(1)['file_string']);
    foreach (['000507840', '000999111'] as $number) {
        $pdo->prepare("UPDATE n_prod_param SET value = ? WHERE code = 'company.bdo_number'")->execute([$number]);
        foreach ([$wdtText(), $packagingText()] as $i => $text) expectEvidence($text === null || str_contains($text, 'BDO: ' . $number), "BDO number {$number} on document {$i}: " . $text);
    }
    try { $container->get(App\Services\Workshop\Referentiel\ParamService::class)->update('company.bdo_number', ['value' => '12345'], new App\Core\Api\Workshop\ApiContext('t', new App\Core\Api\Workshop\Translator('pl'), 1)); $error = null; } catch (App\Core\Api\Workshop\ApiException $error) {}
    expectEvidence($error !== null && ($error->fieldErrors()[0]['code'] ?? '') === 'INVALID_BDO_NUMBER', 'BDO number refused unless 9 digits');
    $pdo->exec("UPDATE n_prod_param SET value = default_value WHERE code = 'company.bdo_number'");

    // --- (dalsze sprawdzenia)
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
}
echo "shipment_packaging_evidence_test: OK\n";
