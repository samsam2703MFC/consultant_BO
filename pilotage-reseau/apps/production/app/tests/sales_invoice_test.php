<?php
declare(strict_types=1);
/*
 * Faktura sprzedaży « inna » (lot « argent ») :
 *  - numer = najwyższy numer roku + 1 pod blokadą : usunięty dokument nie cofa numeracji, cztery zapisy naraz = różne numery ;
 *  - podwójne kliknięcie : jedna faktura, druga taka sama tylko po potwierdzeniu ;
 *  - puste linie, zła ilość, pusta cena, cena 0 bez potwierdzenia : odmowa z komunikatem, nic w bazie ;
 *  - lista produktów faktury : cena klienta, a bez niej standardowa ; cennik sklepu ma pierwszeństwo ;
 *  - strona : ta sama lista w polu wyboru i w skrypcie, nazwy zabezpieczone, powód odmowy na ekranie.
 *
 *   php tests/sales_invoice_test.php
 *
 * Baza fx_argent_invoice_test tworzona i usuwana ; bez sieci.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';

use App\Controllers\Web\Document\InvoiceController;
use App\Exceptions\CustomException;
use App\Services\Client\PriceList\ExternalPriceListService;
use App\Services\Client\PriceList\PriceListService;
use App\Services\Document\InvoiceService;
use App\Models\Client\PriceList\PriceListItemModel;

$checks = 0;
function ok(bool $condition, string $message): void
{
    global $checks;
    $checks++;
    if (!$condition) throw new RuntimeException('FAILED: ' . $message);
}
$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp';
$testDb = 'fx_argent_invoice_test';
$connect = fn(string $db = '') => new PDO($dsn . ($db !== '' ? ';dbname=' . $db : '') . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$container = fn(PDO $pdo) => new DI\Container([PDO::class => $pdo]);
$invoice = fn(int $qty, array $more = []) => $more + ['id_client' => 1, 'invoice_product' => [5 => ['id' => 5, 'product_name' => 'Produkt A', 'quantity' => (string) $qty, 'single_price' => '12,50', 'tax_perc' => '0', 'ppc' => '6']]];

// Proces równoległy : trzy faktury z różnymi ilościami.
if (($argv[1] ?? '') === 'worker') {
    $service = $container($connect($testDb))->get(InvoiceService::class);
    for ($i = 1; $i <= 3; $i++) $service->insertNewInvoice($invoice((int) $argv[2] * 10 + $i));
    exit(0);
}
try {
    $pdo = $connect();
} catch (PDOException $e) {
    echo "sales_invoice_test: SKIPPED (no database: {$e->getMessage()})\n";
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
    $pdo->exec("INSERT INTO erp_company_data (id, proforma_company_name) VALUES (1, 'Zakład')");
    $pdo->exec("INSERT INTO customer (id, company, active, franchisee_uid, tax_number) VALUES (1, 'Klient A', 1, NULL, 'BE1'), (2, 'Klient B', 1, 'sklep', NULL)");
    $pdo->exec("INSERT INTO final_product (id, name, active, weight, ppc, standard_price) VALUES (5, 'Produkt A', 1, 100, 6, 20), (6, 'Produkt <b>B</b> \"x\"', 1, 100, 4, 30), (7, 'Nieaktywny', 0, 100, 4, 30)");
    $pdo->exec('INSERT INTO final_product_customer_price (id_customer, id_final_product, price, available) VALUES (1, 5, 12.5, 1), (2, 5, 15, 1)');
    $c = $container($pdo);
    $service = $c->get(InvoiceService::class);
    $year = date('Y');
    $count = fn() => (int) $pdo->query('SELECT COUNT(*) FROM document_invoice')->fetchColumn();
    $number = fn(int $id) => $pdo->query("SELECT doc_num FROM document_invoice WHERE id = {$id}")->fetchColumn();
    $refused = function (array $data, int $code, string $text, string $message) use ($service, $count) {
        $before = $count();
        try { $service->insertNewInvoice($data); } catch (CustomException $e) {
            ok($e->getCode() === $code && str_contains($e->getMessage(), $text), "{$message} : {$e->getCode()} {$e->getMessage()}");
            ok($count() === $before, "{$message} : nic w bazie");
            return;
        }
        ok(false, "{$message} (brak odmowy)");
    };

    // --- Numeracja -----------------------------------------------------------------------------------------
    $first = (int) $service->insertNewInvoice($invoice(1));
    $second = (int) $service->insertNewInvoice($invoice(2));
    ok($number($first) === "FAC-00001/{$year}" && $number($second) === "FAC-00002/{$year}", 'dwie pierwsze faktury roku : ' . $number($first) . ', ' . $number($second));
    $pdo->exec("DELETE FROM document_invoice_product WHERE id_document_invoice = {$first}");
    $pdo->exec("DELETE FROM document_invoice WHERE id = {$first}");
    ok($number((int) $service->insertNewInvoice($invoice(3))) === "FAC-00003/{$year}", 'po usunięciu dokumentu numer 2 nie wraca drugi raz');
    $pdo->exec("INSERT INTO document_invoice (doc_num, id_customer) VALUES ('FAC-00950/" . ($year - 1) . "', 1), ('INNY/{$year}', 1)");
    ok($number((int) $service->insertNewInvoice($invoice(4))) === "FAC-00004/{$year}", 'numery innego roku i inne dokumenty nie zmieniają numeracji');
    $procs = [];
    for ($i = 1; $i <= 4; $i++) $procs[] = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $i], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    foreach ($procs as $p) ok(proc_close($p) === 0, 'zapis równoległy bez błędu');
    $numbers = $pdo->query("SELECT doc_num FROM document_invoice WHERE doc_num LIKE 'FAC-%/{$year}' ORDER BY doc_num")->fetchAll(PDO::FETCH_COLUMN);
    ok(count($numbers) === 15 && count(array_unique($numbers)) === 15 && end($numbers) === "FAC-00016/{$year}", 'cztery procesy naraz : każdy numer jeden raz (' . implode(', ', $numbers) . ')');
    $other = $connect($testDb);
    $other->query("SELECT GET_LOCK('sales_invoice:{$testDb}', 0)")->fetchColumn();
    $refused($invoice(90), 409, 'Spróbuj ponownie', 'zapis zajęty przez inną osobę');
    $other->query("SELECT RELEASE_LOCK('sales_invoice:{$testDb}')")->fetchColumn();

    // --- Podwójne kliknięcie -------------------------------------------------------------------------------
    $service->insertNewInvoice($invoice(91));
    $refused($invoice(91), InvoiceService::DUPLICATE, 'Taka sama faktura', 'podwójne kliknięcie');
    ok((int) $service->insertNewInvoice($invoice(91, ['confirm_duplicate' => 1])) > 0, 'druga taka sama faktura po potwierdzeniu');
    $pdo->exec('UPDATE document_invoice SET create_timestamp = NOW() - INTERVAL 1 HOUR');
    ok((int) $service->insertNewInvoice($invoice(91)) > 0, 'taka sama faktura po godzinie : bez pytania');

    // --- Linie ---------------------------------------------------------------------------------------------
    $line = function (string $field, $value) use ($invoice) { $d = $invoice(92); $d['invoice_product'][5][$field] = $value; return $d; };
    $refused(['id_client' => 2] + $invoice(92), 422, 'NIP', 'klient bez NIP');
    $refused(['id_client' => 1], 422, 'co najmniej jeden produkt', 'faktura bez linii');
    $refused($line('quantity', ''), 422, 'liczbę kartonów', 'pusta ilość');
    $refused($line('quantity', '1.5'), 422, 'liczbę kartonów', 'pół kartonu');
    $refused($line('single_price', ''), 422, 'podaj cenę', 'pusta cena');
    $refused($line('single_price', '-3'), 422, 'podaj cenę', 'cena ujemna');
    $refused($line('single_price', '0'), InvoiceService::ZERO_PRICE, 'Cena 0', 'cena 0 bez potwierdzenia');
    $refused($line('id', '999'), 500, 'faktura nie powstała', 'produkt, którego nie ma') ;
    ok((int) $service->insertNewInvoice($line('single_price', '0') + ['confirm_zero' => 1]) > 0, 'cena 0 po potwierdzeniu');
    $saved = $pdo->query('SELECT quantity, single_price FROM document_invoice_product WHERE single_price > 0 ORDER BY id DESC LIMIT 1')->fetch();
    ok((int) $saved['quantity'] === 91 && (float) $saved['single_price'] === 12.5, 'cena z przecinkiem zapisana : 12,50');

    // --- Lista produktów i strona --------------------------------------------------------------------------
    $byId = function (array $list): array { $out = []; foreach ($list as $i) $out[(int) $i->getIdProduct()] = [(float) $i->getPriceNet(), $i->getPriceSource(), (bool) $i->getIsActive()]; return $out; };
    $list = $byId($c->get(PriceListService::class)->getPriceListByClient(1));
    ok($list == [5 => [12.5, 'client', true], 6 => [30.0, 'standard', true]], 'klient bez sklepu : cena klienta, a bez niej standardowa');
    $shop = new class extends ExternalPriceListService {
        public bool $down = false;
        public function __construct() {}
        public function getPriceListForClientByDate($clientId, $date = null) {
            if ($this->down) throw new CustomException('POLLING_PRICELIST_ERROR', 'errors', 404);
            $item = fn($id, $price, $active) => new PriceListItemModel(['id_product' => $id, 'sku' => $id, 'product_name' => 'Sklep ' . $id, 'price_net' => $price, 'vat_rate' => 6, 'package_size' => 1, 'package_unit' => 'pcs', 'is_active' => $active, 'valid_from' => null]);
            return [$item(5, 18.0, true), $item(6, 99.0, false)];
        }
    };
    $c2 = new DI\Container([PDO::class => $pdo, ExternalPriceListService::class => $shop]);
    ok($byId($c2->get(PriceListService::class)->getPriceListByClient(2)) == [5 => [18.0, 'shop', true], 6 => [30.0, 'standard', true]], 'klient ze sklepem : cena sklepu ; wyłączony w sklepie zostaje z ceną ERP');

    foreach (['ROOT' => '', 'CURRENCY_SYMBOL' => 'zł'] as $name => $value) if (!defined($name)) define($name, $value);
    $controller = $c2->get(InvoiceController::class);
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference) VALUES (40, 1, 'Z40')");
    $pdo->exec('INSERT INTO customer_order_product (id_order, id_product, quantity_carton, purchase_price) VALUES (40, 5, 2, 11), (40, 6, 3, 27.5)');
    // Widok bez układu strony : dane przekazane do widoku i sam formularz.
    $render = function (int $client) use ($c2): string {
        $page = new class($c2) {
            public array $data = [];
            public function __construct(public $c) {}
            public function view($name, $data = []) {}
            public function html(array $data): string { extract($data); ob_start(); require __DIR__ . '/../App/Views/document/invoice/new.view.php'; return (string) ob_get_clean(); }
        };
        $probe = new class(...array_map(fn($p) => $c2->get((string) $p->getType()), (new ReflectionMethod(InvoiceController::class, '__construct'))->getParameters())) extends InvoiceController {
            public array $seen = [];
            public function view($name, $data = []) { $this->seen = $data + ['errors' => $this->errors]; }
        };
        $probe->create($client);
        return $page->html($probe->seen);
    };
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $html = $render(1);
    preg_match('/const PRODUCT_MAP = (.*);/', $html, $m);
    $map = json_decode($m[1] ?? '', true);
    preg_match_all('/<option value="(\d+)">/', substr($html, strpos($html, 'name="product"')), $options);
    ok(is_array($map) && array_map('strval', array_keys($map)) === $options[1] && count($map) === 2, 'pole wyboru i skrypt mają tę samą listę');
    ok(!str_contains($html, '<b>B</b>') && str_contains($html, 'Produkt &lt;b&gt;B&lt;/b&gt;'), 'nazwa produktu zabezpieczona');
    $_GET = ['order' => '40'];
    $html = $render(1);
    ok(str_contains($html, 'value="12.5"') && str_contains($html, 'value="27.5"') && str_contains($html, '1 produkt(y) bez ceny uzgodnionej'), 'z zamówienia : cena klienta, a bez niej cena z zamówienia');
    $_GET = [];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = $line('single_price', '0');
    $html = $render(1);
    ok(str_contains($html, 'Cena 0 : Produkt A') && str_contains($html, 'name="confirm_zero"'), 'odmowa : powód i potwierdzenie na ekranie');
    $_POST = [];
    $shop->down = true;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $html = $render(2);
    ok(str_contains($html, 'Cennik sklepu jest teraz niedostępny') && str_contains($html, '"single_price":15'), 'sklep nie odpowiada : ceny z ERP i ostrzeżenie');
    echo "PASS: sales_invoice_test ({$checks} checks)\n";
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
}
