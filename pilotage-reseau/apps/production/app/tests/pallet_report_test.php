<?php
/**
 * Raport roczny palet klienta (PDF do wysłania) : dane roku (palety klienta, faktura każdej palety, duplikaty),
 * PDF, kontekst wiadomości, szablony migracji 285 i 315 i zarejestrowanie tras.
 *
 *   php tests/pallet_report_test.php
 *   PALLET_REPORT_OUT=/tmp/raport.pdf php tests/pallet_report_test.php   (zapisuje PDF do podglądu)
 *
 * Base : TFB_TEST_DSN (défaut mysql:unix_socket=/run/mysqld/mysqld.sock), TFB_TEST_USER (root), TFB_TEST_PASS (vide).
 * La base erp_pallet_report_test est recréée (tables minimales + migrations 284, 285 et 315) puis supprimée.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Repositories\Audit\PalletInvoicingAuditRepository;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Company\ErpCompanyDataRepository;
use App\Services\Audit\PalletReportPdfService;
use App\Services\Audit\PalletReportService;
use App\Services\Communication\CommunicationService;
use App\Services\Communication\PalletReportEmailContextService;
use App\Services\Utils\DocumentLabels;
use App\Services\Workshop\Migration\MigrationRunner;

$failures = 0;
$check = function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) { $failures++; echo "FAILED: {$message}\n"; return; }
    echo "ok: {$message}\n";
};

$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$pdo = new PDO($dsn, getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('DROP DATABASE IF EXISTS erp_pallet_report_test');
$pdo->exec('CREATE DATABASE erp_pallet_report_test CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
$pdo->exec('USE erp_pallet_report_test');

foreach ([
    "CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(80), name VARCHAR(40) NULL, surname VARCHAR(40) NULL,
        communication_lang VARCHAR(5) NULL, email_head VARCHAR(120) NULL, email_accountant VARCHAR(120) NULL,
        email_salesman VARCHAR(120) NULL, active TINYINT NOT NULL DEFAULT 1)",
    'CREATE TABLE palets_delivery (id INT AUTO_INCREMENT PRIMARY KEY, id_palet INT NOT NULL, id_customer INT NOT NULL, delivery_date DATETIME NULL, status INT NOT NULL DEFAULT 1)',
    'CREATE TABLE carton_pallet_connection (id INT AUTO_INCREMENT PRIMARY KEY, id_palet INT NOT NULL, id_carton INT NOT NULL)',
    'CREATE TABLE document_wdt (id INT PRIMARY KEY, doc_num VARCHAR(40), id_customer INT, established_date DATE NULL, invoiced_date DATE NULL, shipping_date DATE NULL, currency VARCHAR(10) NULL)',
    'CREATE TABLE document_wdt_product (id INT AUTO_INCREMENT PRIMARY KEY, id_document_wdt INT NOT NULL, id_palette INT NULL, quantity DECIMAL(10,2) NOT NULL DEFAULT 0, price_carton DECIMAL(10,2) NOT NULL DEFAULT 0)',
    "CREATE TABLE ksef_submission (id INT AUTO_INCREMENT PRIMARY KEY, id_document_wdt INT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'ready', ksef_number VARCHAR(64) NULL, UNIQUE KEY uq_wdt (id_document_wdt))",
    'CREATE TABLE n_position (id INT PRIMARY KEY, code VARCHAR(40))',
    'CREATE TABLE n_page_access (id_position INT NOT NULL, page_key VARCHAR(40) NOT NULL, PRIMARY KEY (id_position, page_key))',
    "CREATE TABLE communication_template (id INT AUTO_INCREMENT PRIMARY KEY, template_type VARCHAR(40), language_code VARCHAR(5),
        name VARCHAR(120), subject_template TEXT, body_template TEXT, is_default TINYINT NOT NULL DEFAULT 0,
        is_active TINYINT NOT NULL DEFAULT 1, version INT NOT NULL DEFAULT 1, created_by VARCHAR(60) NULL)",
    "CREATE TABLE erp_company_data (id INT PRIMARY KEY, proforma_company_name VARCHAR(120), proforma_company_address_1 VARCHAR(120) NULL,
        proforma_company_address_2 VARCHAR(120) NULL, proforma_company_nip VARCHAR(40) NULL)",
] as $sql) $pdo->exec($sql);

$pdo->exec("INSERT INTO n_position (id, code) VALUES (1, 'ADMINISTRACJA'), (2, 'LOGISTYKA')");
$pdo->exec("INSERT INTO erp_company_data (id, proforma_company_name, proforma_company_address_1, proforma_company_nip)
    VALUES (1, 'SL Food sp. z o.o.', 'ul. Przykładowa 1, Warszawa', 'PL1234567890')");
$pdo->exec("INSERT INTO customer (id, company, name, surname, communication_lang, email_head, active) VALUES
    (1, 'Sklep Warszawa', 'Anna', 'Nowak', 'fr', 'anna@example.test', 1),
    (2, 'Sklep Kraków', 'Piotr', 'Wiśniewski', 'pl', 'piotr@example.test', 1),
    (3, 'Sklep Zamknięty', NULL, NULL, 'pl', NULL, 0)");

// Palety : 201 zafakturowana, 202 na dwóch WDT (duplikat), 203 bez faktury, 150 z roku 2025,
// 301 innego klienta, 302 dostarczona klientowi 2 ale zafakturowana klientowi 1.
$deliveries = [
    [201, 1, '2026-03-10 08:00:00', 3], [202, 1, '2026-04-02 08:00:00', 3], [203, 1, '2026-05-06 08:00:00', 3],
    [150, 1, '2025-11-02 08:00:00', 3], [301, 2, '2026-03-11 08:00:00', 3], [302, 2, '2026-06-01 08:00:00', 3],
];
foreach ($deliveries as [$pallet, $customer, $date, $status]) {
    $pdo->exec("INSERT INTO palets_delivery (id_palet, id_customer, delivery_date, status) VALUES ({$pallet}, {$customer}, '{$date}', {$status})");
    for ($i = 0; $i < 12; $i++) $pdo->exec("INSERT INTO carton_pallet_connection (id_palet, id_carton) VALUES ({$pallet}, " . ($pallet * 100 + $i) . ')');
}
$pdo->exec("INSERT INTO document_wdt (id, doc_num, id_customer, established_date, invoiced_date, shipping_date, currency) VALUES
    (11, 'WDT/2026/03/01', 1, '2026-03-10', '2026-03-10', '2026-03-10', 'EUR'),
    (12, 'WDT/2026/04/07', 1, '2026-04-02', '2026-04-02', '2026-04-02', 'EUR'),
    (13, 'WDT/2026/04/09', 1, '2026-04-03', '2026-04-03', '2026-04-03', 'EUR'),
    (14, 'WDT/2025/11/04', 1, '2025-11-02', '2025-11-02', '2025-11-02', 'EUR'),
    (15, 'WDT/2026/03/02', 2, '2026-03-11', '2026-03-11', '2026-03-11', 'EUR'),
    (16, 'WDT/2026/06/03', 1, '2026-06-01', '2026-06-01', '2026-06-01', 'PLN')");
$pdo->exec('INSERT INTO document_wdt_product (id_document_wdt, id_palette, quantity, price_carton) VALUES
    (11, 201, 12, 100), (12, 202, 12, 100), (13, 202, 12, 100), (14, 150, 12, 100), (15, 301, 12, 100), (16, 302, 12, 50)');
$pdo->exec("INSERT INTO ksef_submission (id_document_wdt, status, ksef_number) VALUES (11, 'accepted', 'KSEF-11')");

$apply = static function (string $file) use ($pdo): void {
    foreach (MigrationRunner::splitStatements(file_get_contents(__DIR__ . '/../migrations/tfb/' . $file)) as $sql) $pdo->exec($sql);
};
$apply('284_pallet_invoicing_views.sql');
$apply('285_pallet_report_email.sql');
$apply('285_pallet_report_email.sql'); // rejouable
$apply('315_pallet_report_email.sql');
$apply('315_pallet_report_email.sql'); // rejouable

$repository = new PalletInvoicingAuditRepository($pdo);
$clients = new ClientRepository($pdo);
$company = new ErpCompanyDataRepository($pdo);
$reports = new PalletReportService($repository, $clients);

// --- Rok raportu -----------------------------------------------------------------------------
$now = (int) date('Y');
$check($reports->year('2026') === 2026 && $reports->year('') === $now && $reports->year('1999') === $now && $reports->year($now + 5) === $now,
    'rok raportu : cztery cyfry w zakresie, inaczej rok bieżący');
$check($reports->years(1) === [$now, 2026, 2025] || $reports->years(1) === [2026, 2025],
    'lata klienta : lata z paletami, z rokiem bieżącym');
$check(array_column($reports->customers(), 'company') === ['Sklep Kraków', 'Sklep Warszawa'],
    'lista klientów : aktywni, alfabetycznie (bez zamkniętego)');

// --- Raport roku -----------------------------------------------------------------------------
$report = $reports->report(1, 2026);
$ids = array_column($report['rows'], 'id_palet');
$check($ids === [201, 202, 203, 302],
    'raport 2026 : palety klienta tego roku po dacie rosnąco — z paletą bez faktury (302 : zafakturowana klientowi, dostarczona gdzie indziej), bez 150 z 2025 i bez 301 innego klienta');
$check($report['totals']['pallet_count'] === 4 && $report['totals']['invoiced_count'] === 3
    && $report['totals']['not_invoiced_count'] === 1 && $report['totals']['duplicate_count'] === 1,
    'sumy : 4 palety, 3 zafakturowane, 1 bez faktury, 1 na kilku fakturach');
$check($report['totals']['value_net'] === ['EUR' => 3600.0, 'PLN' => 600.0],
    'wartość netto po walutach (paleta 302 fakturowana w PLN)');
$check($report['totals']['duplicate_value'] === ['EUR' => 2400.0], 'wartość palet zafakturowanych kilka razy');
$byPallet = array_column($report['rows'], null, 'id_palet');
$check($byPallet[201]['status'] === 'INVOICED' && $byPallet[201]['invoice_doc_nums'] === 'WDT/2026/03/01',
    'paleta 201 : zafakturowana, numer faktury w raporcie');
$check($byPallet[202]['status'] === 'DUPLICATE_INVOICE' && $byPallet[202]['invoice_count'] === 2,
    'paleta 202 : na dwóch fakturach');
$check($byPallet[203]['status'] === 'NOT_INVOICED' && $byPallet[203]['invoice_doc_nums'] === '',
    'paleta 203 : bez faktury');
$check($byPallet[302]['currency'] === 'PLN', 'waluta z faktury palety 302');
$check(count($report['duplicates']) === 2 && array_column($report['duplicates'], 'doc_num') === ['WDT/2026/04/07', 'WDT/2026/04/09'],
    'sekcja duplikatów : jedna linia na fakturę palety 202');
$check($reports->report(1, 2025)['totals']['pallet_count'] === 1, 'raport 2025 : tylko paleta tamtego roku');

// --- PDF -------------------------------------------------------------------------------------
$pdf = (new PalletReportPdfService($reports, $company))->generate(1, 2026);
$check(str_starts_with($pdf['file_string'], '%PDF'), 'raport : prawidłowy plik PDF');
$check($pdf['filename'] === 'RAPORT_PALET_2026_SKLEP_WARSZAWA.pdf', 'nazwa pliku bez znaków diakrytycznych : ' . $pdf['filename']);
$check(strlen($pdf['file_string']) > 5000, 'PDF z treścią (' . strlen($pdf['file_string']) . ' B)');
if (($out = (string) getenv('PALLET_REPORT_OUT')) !== '') file_put_contents($out, $pdf['file_string']);
$empty = (new PalletReportPdfService($reports, $company))->generate(2, 2019);
$check(str_starts_with($empty['file_string'], '%PDF'), 'rok bez palet : PDF z informacją, bez błędu');

// --- Szablony wiadomości i kontekst ------------------------------------------------------------
$templates = $pdo->query("SELECT language_code, subject_template FROM communication_template WHERE template_type = 'pallet_report' ORDER BY language_code")->fetchAll();
$check(array_column($templates, 'language_code') === ['en', 'fr', 'nl', 'pl'],
    'migracja 285 : cztery szablony, po jednym na język, mimo dwóch przebiegów');
$promise = '/note de crédit|creditnota|credit note|korekt/iu';
$bodies = $pdo->query("SELECT body_template, version FROM communication_template WHERE template_type = 'pallet_report'")->fetchAll();
$check(!array_filter($bodies, static fn(array $t) => preg_match($promise, $t['body_template'])) && array_unique(array_map('intval', array_column($bodies, 'version'))) === [2],
    'migracja 315 : żaden szablon nie obiecuje korekty, zmiana tylko raz');
$check(!preg_match($promise, implode(' ', array_merge(...array_map(static fn(string $l) => [DocumentLabels::get('duplicate_note', $l), DocumentLabels::get('duplicate_section', $l), DocumentLabels::get('status_duplicate', $l)], ['pl', 'fr', 'nl', 'en'])))),
    'PDF : paleta na kilku fakturach jest sprawdzana, bez obietnicy korekty');
$check(str_contains((string) $templates[1]['subject_template'], '{{ report.year }}'), 'temat szablonu z rokiem raportu');

$context = (new PalletReportEmailContextService($reports, $company))->forCustomer(1, 2026);
$check($context['recipient_email'] === 'anna@example.test' && $context['id_customer'] === 1, 'odbiorca z karty klienta');
$check($context['language'] === 'fr' && $context['variables']['client']['contact_name'] === 'Anna Nowak', 'język i osoba kontaktowa klienta');
$check($context['variables']['report']['duplicate_count'] === '1' && $context['variables']['report']['pallet_count'] === '4',
    'liczby w treści e-maila są liczbami raportu');
$check(str_contains($context['variables']['report']['value_net'], '3 600,00 EUR')
    && str_contains($context['variables']['report']['value_net'], '600,00 PLN'), 'kwoty w treści e-maila po walutach');

// --- Zarejestrowanie -----------------------------------------------------------------------------
$routes = file_get_contents(__DIR__ . '/../App/Core/Routes/Audit/PalletInvoicingAuditRoutes.php');
$check(str_contains($routes, "'/audits/pallet-invoicing/report.pdf'") && str_contains($routes, "'/audits/pallet-invoicing/report-email'"),
    'trasy raportu : PDF i przejście do wiadomości');
$communication = file_get_contents(__DIR__ . '/../App/Core/Routes/Communication/CommunicationRoutes.php');
$check(str_contains($communication, "'/communication/compose/pallet-report/")
    && str_contains($communication, "'/ajax/communication/compose/pallet-report/"),
    'trasy redakcji i zapisu wiadomości z raportem');
$check(array_key_exists('pallet_report', CommunicationService::TEMPLATE_TYPES), 'typ szablonu « pallet_report » w komunikacji');
$view = file_get_contents(__DIR__ . '/../App/Views/audit/pallet_invoicing.twig');
$check(str_contains($view, 'report_customers') && str_contains($view, 'report.pdf') && str_contains($view, 'report-email'),
    'ekran : wybór klienta i roku, przyciski PDF i wysyłki');

$pdo->exec('DROP DATABASE erp_pallet_report_test');
echo $failures === 0 ? "\nAll checks passed.\n" : "\n{$failures} check(s) failed.\n";
exit($failures === 0 ? 0 : 1);
