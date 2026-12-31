<?php
declare(strict_types=1);
/*
 * Raporty sprzedaży liczą tylko WDT (WdtSalesRepository) : każdy z nich mówi to na ekranie, w pliku CSV i w PDF klienta.
 * Zwykła faktura (FAC) nie zmienia sumy raportu — gdyby kiedyś zaczęła się liczyć, to zdanie trzeba usunąć razem z tym testem.
 *
 *   php tests/wdt_only_reports_test.php      (baza fx_argent_reports_test tworzona i usuwana ; bez bazy : tylko ekrany)
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';

use App\Repositories\Analysis\WdtSalesRepository;
use App\Services\Client\ClientSalesSummaryService;

$checks = 0;
function ok(bool $condition, string $message): void
{
    global $checks;
    $checks++;
    if (!$condition) throw new RuntimeException('FAILED: ' . $message);
}
$views = __DIR__ . '/../App/Views';
$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader($views));
foreach (glob(__DIR__ . '/../App/Core/{,*/}AppExtension.php', GLOB_BRACE) as $f) {
    preg_match('/namespace ([^;]+);/', (string) file_get_contents($f), $m);
    $twig->addExtension(new ($m[1] . '\\AppExtension')([]));
}
ok(str_contains($twig->render('finances/_wdt_only.twig'), 'Tylko WDT : zwykłe faktury (FAC) nie są wliczone.'), 'zdanie');
foreach (['finances/sales-analytics/overview', 'finances/client_volume', 'dashboard/profitability', 'dashboard/results', 'dashboard/groups', 'dashboard/monthly_report', 'client/space'] as $name) {
    $source = $twig->getLoader()->getSourceContext("{$name}.twig");
    $twig->parse($twig->tokenize($source));
    ok(substr_count($source->getCode(), "include 'finances/_wdt_only.twig'") === 1, "{$name} : raport mówi, że liczy tylko WDT");
}

$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp';
$testDb = 'fx_argent_reports_test';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "PASS: wdt_only_reports_test ({$checks} checks, bez bazy)\n";
    exit(0);
}
$pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
$pdo->exec("CREATE DATABASE {$testDb} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    foreach ($pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$source}' AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $pdo->exec("CREATE TABLE {$testDb}.`{$table}` LIKE {$source}.`{$table}`");
    }
    $pdo->exec("USE {$testDb}");
    $pdo->exec("SET SESSION sql_mode = ''");
    $pdo->exec("INSERT INTO customer (id, company, active) VALUES (1, 'Klient A', 1)");
    $pdo->exec("INSERT INTO final_product (id, name, active) VALUES (5, 'A', 1)");
    $pdo->exec("INSERT INTO document_wdt (id, id_customer, established_date, currency) VALUES (1, 1, '2026-11-05', 'EUR')");
    $pdo->exec("INSERT INTO document_wdt_product (id_document_wdt, id_product, name, quantity, price_carton) VALUES (1, 5, 'A', 4, 10)");
    $pdo->exec("INSERT INTO document_invoice (id, doc_num, id_customer, invoiced_date) VALUES (1, 'FAC-00001/2026', 1, '2026-11-06')");
    $pdo->exec("INSERT INTO document_invoice_product (id_document_invoice, id_product, product_name, quantity, single_price) VALUES (1, 5, 'A', 7, 10)");
    $sum = (new WdtSalesRepository($pdo))->sales('2026-11-01', '2026-11-30')[0];
    ok((float) $sum['value_eur'] === 40.0 && (float) $sum['cartons'] === 4.0, 'suma bez zwykłej faktury : ' . json_encode($sum));
    $csv = (new DI\Container([PDO::class => $pdo]))->get(ClientSalesSummaryService::class)->buildCsv(1, '2026-11-01', '2026-11-30');
    ok(str_contains(json_encode($csv, JSON_UNESCAPED_UNICODE), 'bez zwykłych faktur FAC'), 'CSV klienta mówi to samo');
    echo "PASS: wdt_only_reports_test ({$checks} checks)\n";
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
}
