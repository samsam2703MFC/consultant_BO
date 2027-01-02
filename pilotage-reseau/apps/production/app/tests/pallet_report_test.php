<?php
/**
 * Raport roczny palet dla klienta (/shipments/pallets/report/{klient}) : te same kontrole co « Palety i faktury ». WDT zastąpiona
 * poza KSeF nie liczy się drugi raz, podwójna i cudza paleta mają « Sprawdzamy », klient widzi tylko własne faktury ; PDF w jego
 * języku, treść wiadomości, migracja 315 (nowa baza i baza z dostarczoną obietnicą korekty), trasy i prawa.
 *
 * Baza erp_pallet_report_test : struktura z TFB_TEST_SOURCE_DB (erp), dane wymyślone, usuwana na końcu.
 * PALLET_REPORT_OUT=/katalog : zapisuje PDF do podglądu.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';

use App\Core\Web\AjaxAccess;
use App\Core\Web\PageAccess;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Company\ErpCompanyDataRepository;
use App\Repositories\Shipping\PalletInvoiceRepository;
use App\Services\Communication\CommunicationService;
use App\Services\Communication\TemplateRenderer;
use App\Services\Shipping\PalletInvoiceService;
use App\Services\Shipping\PalletReportService;
use App\Services\Workshop\Migration\MigrationRunner;

$db = 'erp_pallet_report_test';
$source = preg_replace('/\W/', '', getenv('TFB_TEST_SOURCE_DB') ?: 'erp');
$pdo = new PDO(getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE'");
$pdo->exec("DROP DATABASE IF EXISTS {$db}"); $pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"); $pdo->exec("USE {$db}");
foreach (['customer', 'palets_delivery', 'carton_pallet_connection', 'carton_stock', 'final_product', 'document_wdt', 'document_wdt_product', 'ksef_submission', 'n_wdt_superseded', 'shipment_log',
    'communication_template', 'erp_company_data'] as $t) $pdo->exec("CREATE TABLE {$t} LIKE {$source}.{$t}");
$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$insert = function (string $table, array $row) use ($pdo) {
    static $cols = [];
    $cols[$table] ??= $pdo->query("SHOW COLUMNS FROM {$table}")->fetchAll();
    foreach ($cols[$table] as $c) {
        if (array_key_exists($c['Field'], $row) || $c['Null'] === 'YES' || $c['Default'] !== null || str_contains($c['Extra'], 'auto_increment')) continue;
        $row[$c['Field']] = preg_match('/int|decimal|double|float/', $c['Type']) ? 0 : (preg_match('/^(date|timestamp)/', $c['Type']) ? '2026-01-01' : (preg_match("/^enum\\('([^']*)/", $c['Type'], $m) ? $m[1] : ''));
    }
    $pdo->prepare("INSERT INTO {$table} (`" . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
};
$insert('customer', ['id' => 1, 'company' => 'Sklep Przykład Liège', 'name' => 'Anna', 'surname' => 'Przykład', 'communication_lang' => 'fr', 'email_head' => 'sklep@example.test']);
$insert('customer', ['id' => 2, 'company' => 'Inny Przykład Gent', 'communication_lang' => 'nl']);
$insert('customer', ['id' => 3, 'company' => 'Łódź Przykład', 'communication_lang' => 'pl']);
$insert('erp_company_data', ['id' => 1, 'proforma_company_name' => 'Firma Przykład']);
$insert('final_product', ['id' => 1, 'name' => 'Croissant Przykład']);
$carton = 0;
$pallet = function (int $id, string $date, int $cartons, int $customer = 1, int $status = 3) use ($insert, &$carton) {
    $insert('palets_delivery', ['id_palet' => $id, 'delivery_date' => $date, 'status' => $status, 'id_customer' => $customer]);
    for ($i = 0; $i < $cartons; $i++) { $insert('carton_stock', ['id_carton' => ++$carton, 'id_product' => 1]); $insert('carton_pallet_connection', ['id_palet' => $id, 'id_carton' => $carton]); }
};
$wdt = function (int $id, string $date, array $pallets, int $customer = 1, ?string $ksef = null, string $currency = 'eur', ?string $number = null) use ($insert) {
    $insert('document_wdt', ['id' => $id, 'doc_num' => $number ?? '2026' . $id, 'id_customer' => $customer, 'consignee_name' => '', 'established_date' => $date, 'shipping_date' => $date, 'currency' => $currency]);
    foreach ($pallets as $p => $n) $insert('document_wdt_product', ['id_document_wdt' => $id, 'id_palette' => $p, 'id_product' => 1, 'name' => 'Croissant Przykład', 'quantity' => $n, 'price_carton' => 10.5]);
    if ($ksef) $insert('ksef_submission', ['id_document_wdt' => $id, 'id_shipment_log' => $id, 'status' => 'accepted', 'environment' => 'production', 'ksef_number' => $ksef]);
};
$pallet(501, '2026-03-02', 4);                       // raz
$pallet(502, '2026-03-02', 4);                       // WDT zastąpiona poza KSeF i nowa : jedna faktura
$pallet(503, '2026-09-15', 4);                       // dwie faktury w KSeF, ten sam numer
$pallet(504, '2026-10-01', 4);                       // bez faktury
$pallet(505, '2026-10-02', 4, 1, 2);                 // jeszcze nie wyjechała
$pallet(506, '2026-10-03', 4, 2);                    // przygotowana dla klienta 2, na fakturze klienta 1
$pallet(507, '2026-10-04', 4, 1);                    // przygotowana dla klienta 1, na fakturze klienta 2
$pallet(508, '2025-12-30', 4);                       // inny rok
$pallet(509, '2026-11-01', 6);                       // na fakturze 4 z 6, w złotych
$pallet(510, '2026-11-02', 0);                       // pusta
$wdt(1, '2026-03-02', [501 => 4, 502 => 4], 1, 'KSEF-PIERWSZA');
$wdt(2, '2026-03-02', [502 => 4]); $wdt(3, '2026-03-03', [502 => 4]);
$pdo->exec('DELETE FROM document_wdt_product WHERE id_document_wdt = 1 AND id_palette = 502');
$insert('n_wdt_superseded', ['id_document_wdt' => 2, 'superseded_by' => 3, 'reason' => 'test']);
$wdt(4, '2026-09-15', [503 => 4], 1, 'KSEF-CZWARTA', 'eur', '20263859'); $wdt(5, '2026-09-15', [503 => 4], 1, 'KSEF-PIATA', 'eur', '20263859');
$wdt(6, '2026-10-03', [506 => 4], 1, 'KSEF-SZOSTA'); $wdt(7, '2026-10-04', [507 => 4], 2, 'KSEF-CUDZA');
$wdt(8, '2025-12-30', [508 => 4]); $wdt(9, '2026-11-01', [509 => 4], 1, 'KSEF-DZIEWIATA', 'pln');

$today = '2027-01-02';
$service = new PalletReportService(new PalletInvoiceService(new PalletInvoiceRepository($pdo)), new ClientRepository($pdo), new ErpCompanyDataRepository($pdo));
$r = $service->report(1, 2026, $today);
$rows = array_column($r['rows'], null, 'id');
$check(array_keys($rows) === [501, 502, 503, 504, 506, 507, 509], 'palety klienta z roku, po dacie, bez niewysłanej, pustej i innego roku : ' . implode(',', array_keys($rows)));
$check(array_column($r['rows'], 'status', 'id') === [501 => 'invoiced', 502 => 'invoiced', 503 => 'checking', 504 => 'none', 506 => 'checking', 507 => 'checking', 509 => 'invoiced'], 'wynik każdej palety ; na fakturze innego klienta : sprawdzamy, nie « bez faktury »');
$check(array_column($rows[502]['docs'], 'id') === [3] && $rows[502]['docs'][0]['net'] === 42.0, 'P-502 : WDT zastąpiona poza KSeF nie liczy się drugi raz');
$check(array_column($rows[503]['docs'], 'ksef_number') === ['KSEF-CZWARTA', 'KSEF-PIATA'], 'P-503 : obie faktury z numerem KSeF');
$check($rows[507]['docs'] === [], 'P-507 : faktury innego klienta nie ma w raporcie');
$check($r['totals'] === ['all' => 7, 'invoiced' => 5, 'none' => 1, 'checking' => 3, 'other' => 1, 'net' => ['EUR' => 210.0, 'PLN' => 42.0]], 'sumy : ' . json_encode($r['totals']));
$check($service->report(1, 0, $today)['year'] === 2027 && array_column($service->report(1, 2025, $today)['rows'], 'id') === [508], 'rok : bieżący, gdy brak ; 2025');
$check(array_column($service->report(2, 2026, $today)['rows'], 'status', 'id') === [506 => 'checking', 507 => 'checking'], 'klient 2 : obie palety sprawdzamy');
try { $service->report(99, 2026, $today); $code = 0; } catch (\Throwable $e) { $code = $e->getCode(); }
$check($code === 404, 'nieznany klient : 404');

// Paleta usunięta z ERP : dzień pierwszej liczonej faktury tego klienta, tylko w jednym roku.
$dated = function (int $id, ?string $shipped, int $pallet, int $customer, ?string $ksef = null) use ($wdt, $pdo) {
    $wdt($id, '2025-12-31', [$pallet => 4], $customer, $ksef);
    $pdo->prepare('UPDATE document_wdt SET shipping_date = ? WHERE id = ?')->execute([$shipped, $id]);
};
$dated(20, '2025-12-30', 600, 2, 'KSEF-20'); $dated(21, '2026-02-05', 600, 3, 'KSEF-21');
$dated(22, '2025-11-29', 602, 3); $dated(23, '2026-02-07', 602, 3);
$insert('n_wdt_superseded', ['id_document_wdt' => 22, 'superseded_by' => 23, 'reason' => 'test']);
$dated(26, null, 603, 3, 'KSEF-26'); $pdo->exec('UPDATE document_wdt SET established_date = NULL WHERE id = 26'); $dated(27, '2026-03-01', 603, 3, 'KSEF-27');
$dated(24, '2025-12-29', 601, 3, 'KSEF-24'); $dated(25, '2026-02-06', 601, 3, 'KSEF-25');
$fresh = new PalletReportService(new PalletInvoiceService(new PalletInvoiceRepository($pdo)), new ClientRepository($pdo), new ErpCompanyDataRepository($pdo));
$check(array_column($fresh->report(3, 2026, $today)['rows'], 'date', 'id') === [600 => '2026-02-05', 602 => '2026-02-07', 603 => '2026-03-01'], 'usunięte palety 2026 : dzień własnej, liczonej faktury, także gdy druga nie ma daty');
$check(array_column($fresh->report(3, 2025, $today)['rows'], 'date', 'id') === [601 => '2025-12-29'], 'usunięte palety 2025 : bez zastąpionej WDT, żadna nie jest w dwóch latach');
$pdo->exec('DELETE FROM document_wdt_product WHERE id_palette IN (600, 601, 602, 603)'); $pdo->exec('DELETE FROM ksef_submission WHERE id_document_wdt >= 20'); $pdo->exec('DELETE FROM n_wdt_superseded WHERE id_document_wdt = 22'); $pdo->exec('DELETE FROM document_wdt WHERE id >= 20');

// --- PDF
foreach ([1 => 'RAPORT_PALET_2026_Sklep_Przyklad_Liege.pdf', 2 => 'RAPORT_PALET_2026_Inny_Przyklad_Gent.pdf', 3 => 'RAPORT_PALET_2026_Lodz_Przyklad.pdf'] as $id => $name) {
    $pdf = $service->pdf($id, 2026, $today);
    $check($pdf['filename'] === $name && str_starts_with($pdf['file_string'], '%PDF'), "PDF klienta {$id} : {$pdf['filename']}");
    if ($out = getenv('PALLET_REPORT_OUT')) file_put_contents($out . '/' . $name, $pdf['file_string']);
    $tmp = tempnam(sys_get_temp_dir(), 'pr'); file_put_contents($tmp, $pdf['file_string']);
    $text = trim((string) shell_exec('command -v pdftotext')) !== '' ? (string) shell_exec('pdftotext -layout ' . escapeshellarg($tmp) . ' -') : null;
    unlink($tmp);
    if ($text === null) { echo "pominięte : brak pdftotext\n"; continue; }
    $check(!preg_match('/korekt|note de crédit|creditnota|credit note|\(ERP/iu', $text), "PDF klienta {$id} : bez obietnicy korekty i bez uwag wewnętrznych");
    if ($id === 1) $check(str_contains($text, 'KSEF-PIATA') && str_contains($text, 'En vérification') && str_contains($text, 'Sans facture') && !str_contains($text, 'KSEF-CUDZA') && !str_contains($text, 'Gent') && str_contains($text, '210,00 €') && str_contains($text, '42,00 PLN'), 'PDF po francusku : numery KSeF, statusy, kwoty, nic o innym kliencie');
    if ($id === 2) $check(str_contains($text, 'Wordt nagekeken') && !str_contains($text, 'KSEF-SZOSTA'), 'PDF po niderlandzku');
    if ($id === 3) $check(str_contains($text, 'Brak palet w tym roku.'), 'rok bez palet : zdanie zamiast pustej tabeli');
}

// --- Migracja 315 : nowa baza, drugi przebieg, baza z dostarczonymi szablonami
$migrate = function () use ($pdo) { foreach (MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/315_pallet_report_email.sql')) as $sql) $pdo->exec($sql); };
$templates = fn(): array => $pdo->query("SELECT language_code, body_template, subject_template, version FROM communication_template WHERE template_type = 'pallet_report' ORDER BY id")->fetchAll(PDO::FETCH_UNIQUE);
$migrate(); $first = $templates(); $migrate();
$check(count($first) === 4 && $templates() === $first, 'migracja 315 : cztery szablony, drugi przebieg nic nie zmienia');
$email = $service->email(1, 2026, $today);
$renderer = new TemplateRenderer();
foreach ($first as $lang => $t) {
    $body = $renderer->render($t['body_template'], $email['variables']);
    $check(!str_contains($body, '{{') && str_contains($body, '210,00 € + 42,00 PLN') && str_contains($renderer->render($t['subject_template'], $email['variables']), '2026') && !preg_match('/korekt|crédit|creditnota|credit/iu', $body), "wiadomość {$lang} : liczby raportu, bez obietnicy");
}
$pdo->exec('DELETE FROM communication_template');
$old = ['fr' => ['Palettes facturées plusieurs fois :', 'Si une palette apparaît sur plusieurs factures, nous émettrons une note de crédit — répondez simplement à ce message.'],
    'nl' => ['Meermaals gefactureerde pallets:', 'Staat een pallet op meerdere facturen, dan maken wij een creditnota op — antwoord gerust op dit bericht.'],
    'pl' => ['Palety na kilku fakturach :', 'Jeśli paleta znalazła się na kilku fakturach, wystawimy korektę — wystarczy odpowiedzieć na tę wiadomość.'],
    'en' => ['Pallets invoiced more than once:', 'If a pallet appears on several invoices, we will issue a credit note — simply reply to this message.']];
foreach ($old as $lang => [$a, $b]) $insert('communication_template', ['template_type' => 'pallet_report', 'language_code' => $lang, 'name' => 'x', 'subject_template' => 's', 'body_template' => "Zmienione przez biuro\n{$a} {{ report.duplicate_count }}\n\n{$b}\n\nKoniec", 'is_default' => 1]);
$migrate(); $after = $templates(); $migrate();
$check(count($after) === 4 && $templates() === $after && !array_filter($after, fn($t) => preg_match('/korekt|crédit|creditnota|credit|plusieurs fois|kilku|Meermaals|more than once/iu', $t['body_template']) || !str_starts_with($t['body_template'], 'Zmienione przez biuro') || !str_ends_with($t['body_template'], 'Koniec') || (int) $t['version'] !== 2),
    'migracja 315 na dostarczonej bazie : tylko obietnica zmieniona, reszta szablonu zostaje');

// --- Wiadomość, trasy, prawa
$check($email['recipient_email'] === 'sklep@example.test' && $email['variables']['client']['contact_name'] === 'Anna Przykład' && str_contains((string) $email['warning'], 'sprawdzane : 3, bez faktury : 1, z inną uwagą (niewidoczną dla klienta) : 1'), 'odbiorca i ostrzeżenie dla nadawcy : ' . $email['warning']);
$check($service->email(3, 2026, $today)['warning'] === null, 'bez uwag : bez ostrzeżenia');
$check(isset(CommunicationService::TEMPLATE_TYPES['pallet_report']), 'rodzaj szablonu znany komunikacji');
$dispatcher = FastRoute\simpleDispatcher(function ($r) { foreach (['Shipping/ShippingRoutes', 'Communication/CommunicationRoutes'] as $f) (require __DIR__ . "/../App/Core/Routes/{$f}.php")($r); });
foreach (['GET /shipments/pallets/report/1' => 'report', 'GET /shipments/pallets/report-email/1' => 'composePalletReport', 'POST /ajax/communication/compose/pallet-report/1' => 'savePalletReportMessage'] as $u => $method) {
    [$verb, $path] = explode(' ', $u);
    $hit = $dispatcher->dispatch($verb, $path);
    $check($hit[0] === FastRoute\Dispatcher::FOUND && $hit[1]['method'] === $method && method_exists($hit[1]['controller'], $method), "trasa {$u}");
}

$check(PageAccess::keyFor('/shipments/pallets/report/1') === 'shipping' && PageAccess::keyFor('/shipments/pallets/report-email/1') === 'shipping'
    && AjaxAccess::pages('POST', '/ajax/communication/compose/pallet-report/1') === ['/communication', '/shipments/pallets'], 'prawo « Wysyłka », także do zapisania wiadomości');

$pdo->exec("DROP DATABASE {$db}");
echo $fail ? "FAILED: {$fail}\n" : "ALL OK\n";
exit($fail ? 1 : 0);
