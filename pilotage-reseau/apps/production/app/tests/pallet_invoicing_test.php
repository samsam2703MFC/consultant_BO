<?php
/**
 * Kontrola fakturowania palet : widoki migracji 284 (paleta zafakturowana ? komu ? duplikat ?), dépôt (filtres,
 * compteurs, tri, pagination), service (normalisation des filtres, présentation, détail, CSV) et enregistrement de
 * l'écran (route, onglet, droit, entrée de recherche).
 *
 *   php tests/pallet_invoicing_test.php
 *
 * Base : TFB_TEST_DSN (défaut mysql:unix_socket=/run/mysqld/mysqld.sock), TFB_TEST_USER (root), TFB_TEST_PASS (vide).
 * La base erp_pallet_invoicing_test est recréée (tables minimales + migration 284) puis supprimée. Aucune écriture
 * ailleurs : l'écran ne fait que lire.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageAccess;
use App\Core\Web\PageTabs;
use App\Repositories\Audit\PalletInvoicingAuditRepository;
use App\Services\Audit\PalletInvoicingAuditService;
use App\Services\Workshop\Migration\MigrationRunner;

$failures = 0;
$check = function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) { $failures++; echo "FAILED: {$message}\n"; return; }
    echo "ok: {$message}\n";
};

$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$pdo = new PDO($dsn, getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('DROP DATABASE IF EXISTS erp_pallet_invoicing_test');
$pdo->exec('CREATE DATABASE erp_pallet_invoicing_test CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
$pdo->exec('USE erp_pallet_invoicing_test');

foreach ([
    'CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(80))',
    'CREATE TABLE palets_delivery (id INT AUTO_INCREMENT PRIMARY KEY, id_palet INT NOT NULL, id_customer INT NOT NULL, delivery_date DATETIME NULL, status INT NOT NULL DEFAULT 1)',
    'CREATE TABLE carton_pallet_connection (id INT AUTO_INCREMENT PRIMARY KEY, id_palet INT NOT NULL, id_carton INT NOT NULL)',
    "CREATE TABLE document_wdt (id INT PRIMARY KEY, doc_num VARCHAR(40), id_customer INT, established_date DATE NULL, invoiced_date DATE NULL, shipping_date DATE NULL, currency VARCHAR(10) NULL)",
    'CREATE TABLE document_wdt_product (id INT AUTO_INCREMENT PRIMARY KEY, id_document_wdt INT NOT NULL, id_palette INT NULL, id_product INT NULL, quantity DECIMAL(10,2) NOT NULL DEFAULT 0, price_carton DECIMAL(10,2) NOT NULL DEFAULT 0)',
    "CREATE TABLE ksef_submission (id INT AUTO_INCREMENT PRIMARY KEY, id_document_wdt INT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'ready', ksef_number VARCHAR(64) NULL, UNIQUE KEY uq_wdt (id_document_wdt))",
    'CREATE TABLE n_position (id INT PRIMARY KEY, code VARCHAR(40), name_pl VARCHAR(80))',
    'CREATE TABLE n_page_access (id_position INT NOT NULL, page_key VARCHAR(40) NOT NULL, PRIMARY KEY (id_position, page_key))',
] as $sql) $pdo->exec($sql);
$pdo->exec("INSERT INTO n_position (id, code, name_pl) VALUES (1, 'ADMINISTRACJA', 'Administracja i fakturowanie'), (2, 'LOGISTYKA', 'Logistyka'), (3, 'JAKOSC', 'Jakość')");

// Migration rejouable : deux passages de suite doivent passer.
for ($pass = 0; $pass < 2; $pass++) {
    foreach (MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/284_pallet_invoicing_views.sql')) as $sql) $pdo->exec($sql);
}
$check(true, 'migracja 284 : widoki zakładane dwa razy bez błędu (rejouable)');
$granted = $pdo->query("SELECT p.code FROM n_page_access a JOIN n_position p ON p.id = a.id_position WHERE a.page_key = 'pallet_invoicing' ORDER BY p.code")->fetchAll(PDO::FETCH_COLUMN);
$check($granted === ['ADMINISTRACJA', 'LOGISTYKA'], 'migracja 284 : prawo nadane Finansom (Administracja) i Logistyce, raz mimo dwóch przebiegów');

// --- Dane : jeden przypadek na kod anomalii -------------------------------------------------
$pdo->exec("INSERT INTO customer (id, company) VALUES (1, 'Sklep Warszawa'), (2, 'Sklep Krakow')");
$pdo->exec("INSERT INTO palets_delivery (id_palet, id_customer, delivery_date, status) VALUES
    (101, 1, '2026-11-02 08:00:00', 3),   -- czysta : jedna faktura, ten sam klient
    (102, 1, '2026-11-03 08:00:00', 2),   -- gotowa bez dokumentu : brak faktury, bez anomalii
    (103, 1, '2026-11-04 08:00:00', 3),   -- duplikat : dwa WDT
    (104, 1, '2026-11-05 08:00:00', 3),   -- zafakturowana klientowi 2
    (105, 1, '2026-11-06 08:00:00', 3),   -- dwa wiersze, dwaj klienci, dwie daty
    (105, 2, '2026-11-07 08:00:00', 3),
    (106, 2, '2026-11-08 08:00:00', 3)"); // wysłana, bez faktury
$pdo->exec('INSERT INTO carton_pallet_connection (id_palet, id_carton) VALUES (101, 1), (101, 2), (103, 3), (104, 4)');
$pdo->exec("INSERT INTO document_wdt (id, doc_num, id_customer, established_date, invoiced_date, shipping_date, currency) VALUES
    (11, 'WDT/2026/11/01', 1, '2026-11-02', '2026-11-02', '2026-11-02', 'EUR'),
    (12, 'WDT/2026/11/02', 1, '2026-11-04', '2026-11-04', '2026-11-04', 'EUR'),
    (13, 'WDT/2026/11/03', 1, '2026-11-09', '2026-11-09', '2026-11-09', 'EUR'),
    (14, 'WDT/2026/11/04', 2, '2026-11-05', '2026-11-05', '2026-11-05', 'EUR'),
    (15, 'WDT/2026/11/05', 2, '2026-11-10', '2026-11-10', '2026-11-10', 'EUR')");
$pdo->exec('INSERT INTO document_wdt_product (id_document_wdt, id_palette, id_product, quantity, price_carton) VALUES
    (11, 101, 1, 2, 50),
    (12, 103, 1, 1, 100),
    (13, 103, 1, 1, 100),   -- ta sama paleta na drugim WDT
    (14, 104, 1, 1, 100),   -- klient 2, a dostawa do klienta 1
    (15, 999, 1, 1, 100)'); // paleta nieznana w dostawach
$pdo->exec("INSERT INTO ksef_submission (id_document_wdt, status, ksef_number) VALUES (11, 'accepted', '123-456')");

$repository = new PalletInvoicingAuditRepository($pdo);
$service = new PalletInvoicingAuditService($repository);

// --- Widok : kody anomalii ------------------------------------------------------------------
$byPallet = [];
foreach ($pdo->query('SELECT * FROM n_v_pallet_invoicing') as $row) $byPallet[(int) $row['id_palet']] = $row;

$codes = static fn(int $id): array => $byPallet[$id]['anomalies'] === null ? [] : explode(',', (string) $byPallet[$id]['anomalies']);

$check(array_keys($byPallet) == [101, 102, 103, 104, 105, 106, 999] || count($byPallet) === 7, 'widok obejmuje palety z dostaw i z faktur (w tym 999)');
$check($codes(101) === [] && (int) $byPallet[101]['has_anomaly'] === 0 && $byPallet[101]['invoice_status'] === 'INVOICED', 'paleta 101 : zafakturowana raz, bez anomalii');
$check((float) $byPallet[101]['invoiced_value_net'] === 100.0, 'wartość netto = ilość × cena kartonu (2 × 50)');
$check($byPallet[101]['ksef_statuses'] === 'accepted', 'status KSeF dołączony do palety');
$check($codes(102) === [] && $byPallet[102]['invoice_status'] === 'NOT_INVOICED', 'paleta 102 : gotowa bez dokumentu — brak faktury nie jest anomalią');
$check(in_array('DUPLICATE_INVOICE', $codes(103), true) && (int) $byPallet[103]['invoice_count'] === 2, 'paleta 103 : DUPLICATE_INVOICE (dwa WDT)');
$check($byPallet[103]['invoice_doc_nums'] === 'WDT/2026/11/02, WDT/2026/11/03', 'paleta 103 : oba numery WDT w wierszu');
$check(in_array('CUSTOMER_MISMATCH', $codes(104), true), 'paleta 104 : CUSTOMER_MISMATCH (faktura na innego klienta)');
$check(in_array('DUPLICATE_PALLET_ROW', $codes(105), true) && in_array('MULTI_CUSTOMER', $codes(105), true)
    && in_array('MULTI_DATE', $codes(105), true), 'paleta 105 : DUPLICATE_PALLET_ROW + MULTI_CUSTOMER + MULTI_DATE');
$check(in_array('SHIPPED_NOT_INVOICED', $codes(106), true), 'paleta 106 : SHIPPED_NOT_INVOICED (status 3, brak WDT)');
$check(in_array('UNKNOWN_PALLET', $codes(999), true) && !in_array('CUSTOMER_MISMATCH', $codes(999), true),
    'paleta 999 : UNKNOWN_PALLET bez CUSTOMER_MISMATCH (brak wiersza dostawy)');
$check((int) $byPallet[101]['carton_quantity_diff'] === 0 && $byPallet[103]['carton_quantity_diff'] === null
    && (int) $byPallet[999]['carton_quantity_diff'] === -1, 'różnica kartonów : liczona przy jednej fakturze, pusta przy duplikacie');
$check((int) $pdo->query('SELECT COUNT(*) FROM n_v_pallet_invoicing_anomaly')->fetchColumn() === 5, 'widok anomalii : 5 palet do sprawdzenia');
$check((int) $pdo->query('SELECT COUNT(*) FROM n_v_pallet_invoice_link WHERE id_palet = 103')->fetchColumn() === 2, 'widok szczegółu : dwie faktury palety 103');

// --- Service : ekran ------------------------------------------------------------------------
$overview = $service->overview([]);
$ids = array_column($overview['items'], 'id_palet');
sort($ids);
$check($ids === [103, 104, 105, 106, 999], 'domyślny filtr « do sprawdzenia » : 103, 104, 105, 106, 999');
$check($overview['counts']['all'] === 7 && $overview['counts']['anomaly'] === 5 && $overview['counts']['duplicate_invoice'] === 1
    && $overview['counts']['not_invoiced'] === 3 && $overview['counts']['shipped_not_invoiced'] === 2,
    'liczniki kafelków liczone na całym zakresie, nie na przefiltrowanej liście');
$check($overview['counts']['duplicate_value'] === 200.0, 'kafelek wartości duplikatów : 2 × 100');
$check($service->overview(['status' => 'all'])['counts']['anomaly'] === 5, 'liczniki nie zmieniają się przy zmianie statusu');
$check(count($service->overview(['status' => 'all'])['items']) === 7, 'status « all » : wszystkie palety');
$check(array_column($service->overview(['status' => 'DUPLICATE_INVOICE'])['items'], 'id_palet') === [103], 'filtr statusu : tylko duplikat');
$check(array_column($service->overview(['anomaly' => 'SHIPPED_NOT_INVOICED'])['items'], 'id_palet') === [106, 105],
    'filtr anomalii : 106 i 105 (obie wysłane bez faktury)');
$check(array_column($service->overview(['status' => 'all', 'search' => 'WDT/2026/11/03'])['items'], 'id_palet') === [103], 'szukanie po numerze WDT');
$check(array_column($service->overview(['status' => 'all', 'search' => '104'])['items'], 'id_palet') === [104], 'szukanie po numerze palety (dokładne)');
$check(array_column($service->overview(['status' => 'all', 'search' => 'Krakow'])['items'], 'id_palet') === [999, 106, 105, 104],
    'szukanie po nazwie klienta : dostawa albo faktura');
$check(array_column($service->overview(['status' => 'all', 'date_from' => '2026-11-08'])['items'], 'id_palet') === [999, 106], 'zakres dat : data dostawy albo data faktury');
$check(array_column($service->overview(['status' => 'all', 'id_customer' => 2])['items'], 'id_palet') === [999, 106, 105, 104], 'filtr klienta : dostawa albo faktura');
$check(array_column($service->overview(['status' => 'all', 'sort' => 'pallet', 'direction' => 'asc'])['items'], 'id_palet') === [101, 102, 103, 104, 105, 106, 999], 'sortowanie po numerze palety rosnąco');

$paged = $service->overview(['status' => 'all', 'per_page' => 10, 'page' => 3]);
$check($paged['per_page'] === 10 && $paged['pages'] === 1 && $paged['page'] === 1, 'stronicowanie : per_page min. 10, strona poza zakresem wraca na ostatnią');
$check($service->overview(['per_page' => 500])['per_page'] === 100, 'per_page ograniczone do 100');

$filters = $service->filters(['status' => 'nieznany', 'anomaly' => 'XXX', 'date_from' => '2026-13-99', 'sort' => 'xyz', 'direction' => 'ASC']);
$check($filters['status'] === 'anomaly' && $filters['anomaly'] === '' && $filters['date_from'] === ''
    && $filters['sort'] === 'date' && $filters['direction'] === 'asc', 'nieznane wartości filtrów wracają do domyślnych, zła data odrzucona');
$check($service->filters(['date_from' => '2026-02-29'])['date_from'] === '', 'data nieistniejąca (29.02.2026) odrzucona');
$check($service->filters(['date_from' => '2026-11-02'])['date_from'] === '2026-11-02', 'poprawna data zachowana');

$row = $service->overview(['status' => 'DUPLICATE_INVOICE'])['items'][0];
$check($row['anomalies'] === ['DUPLICATE_INVOICE'] && $row['invoice_count'] === 2 && $row['invoiced_value_net'] === 200.0,
    'prezentacja wiersza : anomalie jako lista, typy liczbowe');

$detail = $service->detail(103);
$check($detail['pallet']['id_palet'] === 103 && count($detail['invoices']) === 2
    && $detail['invoices'][0]['doc_num'] === 'WDT/2026/11/02' && $detail['invoices'][0]['customer_matches_pallet'] === true,
    'szczegół palety 103 : dwie faktury, klient zgodny');
$check($service->detail(7777)['pallet'] === null, 'szczegół nieznanej palety : brak danych (kontroler odpowie 404)');
$check($service->detail(999)['invoices'][0]['customer_matches_pallet'] === false, 'szczegół palety 999 : klient niezgodny');

$csv = $service->csv(['status' => 'all']);
$check(str_starts_with($csv['content'], "\xEF\xBB\xBF"), 'CSV : BOM dla Excela');
$check(str_contains($csv['content'], 'id_palety;klient_dostawy'), 'CSV : separator średnik i nagłówek');
$check(substr_count(trim($csv['content']), "\n") === 7, 'CSV : nagłówek i 7 wierszy');
$check(str_contains($csv['content'], 'DUPLICATE_INVOICE'), 'CSV : kody anomalii');
$check(str_contains($csv['name'], 'KONTROLA_FAKTUROWANIA_PALET_'), 'CSV : nazwa pliku');

// --- Enregistrement de l'écran ---------------------------------------------------------------
$routes = (string) file_get_contents(__DIR__ . '/../App/Core/Routes/Audit/PalletInvoicingAuditRoutes.php');
$check(str_contains($routes, "'/audits/pallet-invoicing'") && str_contains($routes, "'/audits/pallet-invoicing/csv'")
    && str_contains($routes, '/ajax/audits/pallet-invoicing/{idPalet:\d+}'), 'routes : strona, CSV i szczegół');
$check(PageAccess::keyFor('/audits/pallet-invoicing') === 'pallet_invoicing'
    && PageAccess::keyFor('/ajax/audits/pallet-invoicing/12') === 'pallet_invoicing',
    'prawo « pallet_invoicing » wygrywa z prefiksem « /audits » pozycji BDO');
$check(in_array('/audits/pallet-invoicing', array_column(PageTabs::GROUPS['invoicing']['tabs'], 0), true),
    'zakładka w grupie « Faktury i płatności »');
$check(str_contains((string) file_get_contents(__DIR__ . '/../App/Views/page_components/sidebar.twig'), '/audits/pallet-invoicing'),
    'wpis w wyszukiwarce menu');
$view = (string) file_get_contents(__DIR__ . '/../App/Views/audit/pallet_invoicing.twig');
$check(str_contains($view, 'extends "layouts/base.twig"') && str_contains($view, 'at-tiles') && str_contains($view, 'at-pill')
    && str_contains($view, 'page_components/ajax_helpers.twig'), 'widok : powłoka Twig i komponenty standardu (at-tiles, at-pill, ajax_helpers)');

$pdo->exec('DROP DATABASE erp_pallet_invoicing_test');

echo $failures === 0 ? "\nAll checks passed.\n" : "\n{$failures} check(s) failed.\n";
exit($failures === 0 ? 0 : 1);
