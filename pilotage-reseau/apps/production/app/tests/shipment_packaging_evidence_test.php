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
foreach (['shipment_log', 'complaint_shipping_log', 'shipment_packaging_record', 'shipment_packaging_item', 'document_wz', 'document_wdt', 'document_wz_product', 'final_product',
          'final_product_ppwr_sales_packaging', 'product_recipe', 'flattened_recipe_ingredient', 'raw_material', 'unit', 'raw_material_ppwr_profile', 'raw_material_ppwr_dimension',
          'customer', 'n_prod_param', 'ksef_submission', 'communication_message'] as $table) {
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

    // --- Uzupełnianie braków po wysyłce (okno « Uzupełnij » i dane bieżące). Druga wysyłka, ewidencja z dnia wysyłki.
    $ins('unit', ['id' => 1, 'name' => 'szt']);
    $ins('unit', ['id' => 2, 'name' => 'g']);
    $pdo->exec("SET SESSION sql_mode = ''");
    $material = fn(int $id, string $name, array $row = []) => $ins('raw_material', $row + ['id' => $id, 'name' => $name, 'id_unit' => 1, 'is_part_of_package' => 1]);
    $material(41, 'Karton A', ['bdo_material_category' => 'PAPER_CARDBOARD', 'packaging_usage_type' => 'SINGLE_USE', 'packaging_unit_weight_g' => 100]);
    $material(42, 'Tacka B', ['bdo_material_category' => 'PLASTIC', 'packaging_usage_type' => 'SINGLE_USE']);
    $material(43, 'Folia C', ['id_unit' => 2]);
    $ins('raw_material_ppwr_profile', ['id' => 1, 'id_raw_material' => 41, 'identification_number' => 'K-A', 'dominant_material' => 'PAPER_CARDBOARD']);
    $ins('product_recipe', ['id' => 1, 'name' => 'Przepis 1', 'id_type' => 2]);
    $ins('product_recipe', ['id' => 2, 'name' => 'Przepis 2', 'id_type' => 2]);
    foreach ([[41, 1], [42, 6], [43, 2.5]] as [$m, $q]) $ins('flattened_recipe_ingredient', ['recipe_id' => 1, 'material_id' => $m, 'quantity' => $q]);
    $ins('final_product', ['id' => 7, 'name' => 'Tarta', 'id_recipe' => 1, 'ppc' => 6]);
    $ins('final_product', ['id' => 8, 'name' => 'Nowość', 'id_recipe' => null, 'ppc' => 4]);
    $ins('document_wz', ['id' => 2, 'doc_num' => 'WZ/2/2026', 'consignor_name' => 'Zakład', 'consignee_name' => 'Klient testowy']);
    $ins('document_wz_product', ['id_document_wz' => 2, 'id_product' => 7, 'name' => 'Tarta', 'quantity' => 10]);
    $ins('document_wz_product', ['id_document_wz' => 2, 'id_product' => 8, 'name' => 'Nowość', 'quantity' => 3]);
    $ins('document_wz_product', ['id_document_wz' => 2, 'id_product' => 8, 'name' => 'Nowość', 'quantity' => 2]);
    $ins('shipment_log', ['id' => 2, 'shipment_date' => '2026-12-01', 'id_customer' => 5, 'id_wz' => 2, 'id_wdt' => 2]);
    $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    $service->createSnapshot(2, 2);
    $items = fn(int $shipment = 2) => $pdo->query("SELECT i.* FROM shipment_packaging_item i JOIN shipment_packaging_record r ON r.id = i.id_shipment_packaging_record WHERE r.id_shipment_log = {$shipment} ORDER BY i.id")->fetchAll();
    $by = fn(string $name) => array_values(array_filter($items(), fn($i) => $i['material_name_snapshot'] === $name && (int) $i['id_product'] === 7))[0] ?? null;
    $record = fn(int $shipment = 2) => $one('SELECT * FROM shipment_packaging_record WHERE id_shipment_log = ?', [$shipment]);
    $karton = $by('Karton A');
    expectEvidence($karton['calculation_status'] === 'COMPLETE' && $karton['ppwr_calculation_status'] === 'COMPLETE' && (float) $karton['total_weight_g'] === 1000.0, 'shipment day: carton complete');
    $missing = array_column($service->getMissingItemsForShipment(2), null, 'id');
    expectEvidence(count($missing) === 4 && array_count_values(array_column($missing, 'issue')) === ['MISSING_RECIPE' => 2, 'MISSING_CATEGORY' => 1, 'MISSING_WEIGHT' => 1], '4 gaps on the shipment: ' . json_encode($missing));
    expectEvidence($missing[(int) $by('Folia C')['id']]['requires_unit_weight'] === false && $missing[(int) $by('Tacka B')['id']]['requires_unit_weight'] === true, 'unit weight asked only for pieces');

    // Okno : masa wpisana ręcznie, tylko dla tej wysyłki ; ta sama masa uzupełnia PPWR (profil nadal brakuje).
    $r = $service->updateMissingItemForShipment(2, (int) $by('Tacka B')['id'], ['bdo_material_category' => 'PLASTIC', 'packaging_usage_type' => 'SINGLE_USE', 'packaging_unit_weight_g' => '5', 'update_material' => false]);
    $tacka = $by('Tacka B');
    expectEvidence($r === ['record_status' => 'REQUIRES_DATA', 'material_updated' => false, 'remaining' => 3] && (float) $tacka['total_weight_g'] === 300.0 && $tacka['recalculated_at'] !== null, 'window: BDO mass 10 x 6 x 5 g: ' . json_encode([$r, $tacka]));
    expectEvidence((float) $tacka['ppwr_total_weight_g'] === 300.0 && $tacka['ppwr_calculation_status'] === 'MISSING_PROFILE', 'window: the same mass completes PPWR');
    expectEvidence($one('SELECT packaging_unit_weight_g AS w FROM raw_material WHERE id = 42')['w'] === null, 'window: material card untouched when not asked');
    try { $service->updateMissingItemForShipment(2, (int) $tacka['id'], ['bdo_material_category' => 'WOOD', 'packaging_usage_type' => 'REUSABLE', 'packaging_unit_weight_g' => '9']); $code = 0; } catch (App\Exceptions\CustomException $e) { $code = $e->getCode(); }
    expectEvidence($code === 409 && $by('Tacka B')['bdo_material_category_snapshot'] === 'PLASTIC', 'a complete line is never overwritten');

    // Dane bieżące : nic nowego → nic zmienionego, ewidencja nadal z dnia wysyłki.
    $r = $service->completeBdoFromCurrentData(2);
    expectEvidence($r === ['updated' => 0, 'remaining' => 3, 'record_status' => 'REQUIRES_DATA'] && $record()['evidence_basis'] === 'SHIPMENT_SNAPSHOT', 'nothing new: record unchanged: ' . json_encode($r));
    // Receptura dodana i folia uzupełniona po wysyłce ; masa kartonu zmieniona : pozycja kompletna zostaje przy starej.
    $pdo->exec('UPDATE final_product SET id_recipe = 2 WHERE id = 8');
    foreach ([[41, 1], [42, 4]] as [$m, $q]) $ins('flattened_recipe_ingredient', ['recipe_id' => 2, 'material_id' => $m, 'quantity' => $q]);
    $pdo->exec("UPDATE raw_material SET bdo_material_category = 'PLASTIC', packaging_usage_type = 'SINGLE_USE' WHERE id = 43");
    $pdo->exec('UPDATE raw_material SET packaging_unit_weight_g = 120 WHERE id = 41');
    $pdo->exec('UPDATE raw_material SET packaging_unit_weight_g = 7 WHERE id = 42');
    $pdo->exec('DELETE FROM flattened_recipe_ingredient WHERE recipe_id = 1 AND material_id = 43');    // folia już nie w recepturze : liczona nadal z tego, co wysłano
    $r = $service->completeBdoFromCurrentData(2);
    expectEvidence($r === ['updated' => 3, 'remaining' => 0, 'record_status' => 'GENERATED'], 'recipe added after shipping: ' . json_encode($r));
    expectEvidence((float) $by('Folia C')['total_weight_g'] === 25.0 && $by('Folia C')['recalculated_at'] !== null, 'film in grams: 10 x 2.5 g');
    $kept = $items();
    expectEvidence((float) $by('Karton A')['total_weight_g'] === 1000.0 && $by('Karton A')['recalculated_at'] === null, 'a complete line keeps the mass of the shipment day');
    $new = array_map(fn($i) => [$i['material_name_snapshot'], (int) $i['shipped_cartons'], (float) $i['total_weight_g']], array_values(array_filter($kept, fn($i) => (int) $i['id_product'] === 8)));
    sort($new);
    expectEvidence($new === [['Karton A', 2, 240.0], ['Karton A', 3, 360.0], ['Tacka B', 2, 56.0], ['Tacka B', 3, 84.0]], 'each WZ line of the new product gets its packaging once: ' . json_encode($new));
    expectEvidence($record()['status'] === 'GENERATED' && $record()['evidence_basis'] === 'CURRENT_DATA_RECONSTRUCTION', 'record complete and marked as completed from current data');
    $count = count($items());
    expectEvidence($service->completeBdoFromCurrentData(2)['updated'] === 0 && count($items()) === $count, 'second click: nothing added');
    $text = evidencePdfText($container->get(ShipmentPackagingPdfService::class)->generateDocumentPDF(2)['file_string']);
    expectEvidence($text === null || (str_contains($text, 'uzup. ' . date('d.m.Y')) && str_contains($text, 'całość albo część ewidencji')), 'PDF shows completed lines: ' . $text);

    // PPWR : braki uzupełniane także przy danych z dnia wysyłki ; pozycje kompletne bez zmian.
    $pdo->exec("UPDATE shipment_packaging_record SET ppwr_evidence_basis = 'SHIPMENT_SNAPSHOT', ppwr_generated_at = '2026-12-01 08:00:00' WHERE id_shipment_log = 2");
    $before = $by('Karton A');
    $r = $service->createCurrentPpwrEvidence(2);
    expectEvidence($r['updated'] === 0 && $r['remaining'] === 4 && $r['reconstructed'] === false && $record()['ppwr_evidence_basis'] === 'SHIPMENT_SNAPSHOT', 'PPWR without new profiles: nothing changed, gaps told: ' . json_encode($r));
    $ins('raw_material_ppwr_profile', ['id' => 2, 'id_raw_material' => 42, 'identification_number' => 'T-B', 'dominant_material' => 'PLASTIC']);
    $ins('raw_material_ppwr_profile', ['id' => 3, 'id_raw_material' => 43, 'dominant_material' => 'PLASTIC']);
    $r = $service->createCurrentPpwrEvidence(2);
    expectEvidence($r['updated'] === 3 && $r['remaining'] === 1 && $r['reconstructed'] === true && $record()['ppwr_evidence_basis'] === 'CURRENT_DATA_RECONSTRUCTION', 'PPWR gaps filled from the profiles: ' . json_encode($r));
    expectEvidence($by('Tacka B')['ppwr_dominant_material_snapshot'] === 'PLASTIC' && (float) $by('Tacka B')['ppwr_total_weight_g'] === 300.0 && $by('Folia C')['ppwr_calculation_status'] === 'MISSING_IDENTIFIER' && $by('Folia C')['ppwr_dominant_material_snapshot'] === 'PLASTIC', 'PPWR: profile added, mass of the shipment kept');
    expectEvidence(array_diff_assoc($before, $by('Karton A')) === [], 'PPWR: a complete line is untouched');
    $list = array_column($container->get(App\Repositories\Shipping\Log\ShippingLogRepository::class)->getAll() ?: [], null, 'id');
    expectEvidence((int) $list[2]['packaging_issue_count'] === 0 && (int) $list[2]['ppwr_issue_count'] === 1, 'shipment list: gaps counted per side: ' . json_encode($list[2]));

    // --- (dalsze sprawdzenia)
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
}
echo "shipment_packaging_evidence_test: OK\n";
