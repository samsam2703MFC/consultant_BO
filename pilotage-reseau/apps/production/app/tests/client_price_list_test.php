<?php
declare(strict_types=1);
/*
 * Cennik klienta (lot « argent ») :
 *  - bez ceny klienta : cena standardowa z oznaczeniem, wszędzie ta sama (ekran, zamówienie) ;
 *  - włączenie produktu nie zapisuje ceny 0 ; cena 0 i włączenie z ceną 0 tylko po potwierdzeniu ;
 *  - odpowiedź serwera mówi prawdę : odmowa = kod 4xx i powód (wcześniej zawsze « Zapisano ») ;
 *  - « Podnieś wszystkie ceny » : podgląd, zapis tego podglądu, historia, drugi zapis tego samego formularza odrzucony ;
 *  - cennik do sklepu : tylko włączone produkty z ceną, nigdy pusty, nigdy bez waluty ;
 *  - klient ze sklepem : ekran, który zmienia cenę w sklepie ; zamówienie z ceną 0 tylko darmowe albo potwierdzone.
 *
 *   php tests/client_price_list_test.php
 *
 * Baza fx_argent_prices_test tworzona i usuwana ; sklep zastępuje serwer PHP na 127.0.0.1.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';

use App\Controllers\Web\Product\Price\PriceListController;
use App\Exceptions\CustomException;
use App\Repositories\Product\Price\FinalProductCustomerPriceRepository;
use App\Services\Client\Order\OrderService;
use App\Services\Finances\ClientPriceRaiseService;
use App\Services\Finances\ClientProductPriceService;
use App\Services\Finances\PricelistPusher;
use App\Services\Finances\ShopPriceRoute;

$checks = 0;
function ok(bool $condition, string $message): void
{
    global $checks;
    $checks++;
    if (!$condition) throw new RuntimeException('FAILED: ' . $message);
}
function refused(callable $fn, int $code, string $text, string $message): void
{
    try { $fn(); } catch (CustomException $e) {
        ok($e->getCode() === $code && str_contains($e->getMessage(), $text), "{$message} : {$e->getCode()} {$e->getMessage()}");
        return;
    }
    ok(false, "{$message} (brak odmowy)");
}
$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp';
$testDb = 'fx_argent_prices_test';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "client_price_list_test: SKIPPED (no database: {$e->getMessage()})\n";
    exit(0);
}
$pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
$pdo->exec("CREATE DATABASE {$testDb} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$server = null;
$dir = sys_get_temp_dir() . '/fx_argent_shop_' . getmypid();
try {
    foreach ($pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$source}' AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $pdo->exec("CREATE TABLE {$testDb}.`{$table}` LIKE {$source}.`{$table}`");
    }
    $pdo->exec("USE {$testDb}");
    $pdo->exec("SET SESSION sql_mode = ''");
    $pdo->exec("INSERT INTO customer (id, company, active, franchisee_uid, default_currency) VALUES (1, 'Klient A', 1, NULL, 'EUR'), (2, 'Klient ze sklepem', 1, 'sklep', 'EUR')");
    $pdo->exec("INSERT INTO final_product (id, name, active, weight, ppc, standard_price) VALUES (5, 'A', 1, 100, 6, 20), (6, 'B', 1, 100, 4, 30), (7, 'C', 1, 100, 4, 0), (8, 'D', 1, 100, 4, 40), (9, 'Wycofany', 0, 100, 4, 50)");
    $pdo->exec('INSERT INTO final_product_customer_price (id_customer, id_final_product, price, available) VALUES (1, 5, 12.5, 1), (1, 8, 0, 0)');
    // Poczta zablokowana : żaden test nie wysyła e-maila.
    $smtp = new class implements App\Services\Communication\SmtpTransport {
        public function send(array $account, string $to, string $subject, string $body, string $messageId, array $attachments = [], ?string $footer = null): string { throw new LogicException('SMTP'); }
    };
    $c = new DI\Container([PDO::class => $pdo, App\Services\Communication\SmtpTransport::class => $smtp]);
    $service = $c->get(ClientProductPriceService::class);
    $row = fn(int $client, int $product) => $pdo->query("SELECT price, available FROM final_product_customer_price WHERE id_customer = {$client} AND id_final_product = {$product}")->fetch();

    // --- Jedna reguła ceny ---------------------------------------------------------------------------------
    $list = array_column($service->selectProductPriceArrByCustomer(1), null, 'id');
    ok((float) $list[5]['price'] === 12.5 && $list[5]['price_source'] === 'client' && (int) $list[5]['is_available'] === 1, 'cena klienta');
    ok((float) $list[6]['price'] === 30.0 && $list[6]['price_source'] === 'standard' && (int) $list[6]['is_available'] === 0, 'bez ceny klienta : standardowa (było 0)');
    ok((float) $list[8]['price'] === 0.0 && $list[8]['price_source'] === 'client' && !isset($list[9]), 'cena 0 wpisana u klienta widoczna jako 0');
    $order = [];
    foreach ($service->getActiveByClient(1) as $i) $order[(int) $i->getIdProduct()] = [(float) $i->getPriceNet(), $i->getPriceSource(), $i->getIsActive()];
    ok($order[5] === [12.5, 'client', 1] && $order[6] === [30.0, 'standard', 0], 'zamówienie : ta sama cena i prawdziwa dostępność');

    // --- Przełącznik i cena 0 ------------------------------------------------------------------------------
    ok($service->updateAvailable(1, 6, ['available' => 1]) === ['price' => 30.0] && (float) $row(1, 6)['price'] === 30.0 && (int) $row(1, 6)['available'] === 1, 'włączenie zapisuje cenę standardową, nie 0');
    refused(fn() => $service->updateAvailable(1, 7, ['available' => 1]), ClientProductPriceService::ZERO_PRICE, 'ceny standardowej', 'włączenie produktu bez żadnej ceny');
    ok($row(1, 7) === false, 'odmowa : nic w bazie');
    refused(fn() => $service->updateAvailable(1, 8, ['available' => 1]), ClientProductPriceService::ZERO_PRICE, 'wynosi 0', 'włączenie produktu z ceną 0');
    $service->updateAvailable(1, 8, ['available' => 1, 'confirm_zero' => 1]);
    ok((int) $row(1, 8)['available'] === 1, 'włączenie z ceną 0 po potwierdzeniu');
    foreach (['', 'abc', '-1', null] as $bad) refused(fn() => $service->updateForClient(1, 5, ['price' => $bad]), 422, 'Podaj cenę', 'zła cena ' . var_export($bad, true));
    refused(fn() => $service->updateForClient(1, 5, ['price' => '0']), ClientProductPriceService::ZERO_PRICE, 'Cena 0', 'cena 0 bez potwierdzenia');
    ok((float) $row(1, 5)['price'] === 12.5, 'cena bez zmian po odmowie');
    $service->updateForClient(1, 5, ['price' => '13,20', 'id_customer' => 2, 'id_final_product' => 6]);
    ok((float) $row(1, 5)['price'] === 13.2 && $row(2, 6) === false, 'zapis dla klienta i produktu z adresu strony');
    $service->updateForClient(1, 5, ['price' => '13.20']);

    // --- Odpowiedź serwera ---------------------------------------------------------------------------------
    foreach (['ROOT' => '', 'CURRENCY_SYMBOL' => 'zł'] as $name => $value) if (!defined($name)) define($name, $value);
    $controller = new class(...array_map(fn($p) => $c->get((string) $p->getType()), (new ReflectionMethod(PriceListController::class, '__construct'))->getParameters())) extends PriceListController {
        public array $body = [];
        public array $seen = [];
        public function getJson(\Symfony\Component\HttpFoundation\Request $request): array { return $this->body; }
        public function view($name, $data = []) { $this->seen = $data + ['errors' => $this->errors]; }
    };
    $controller->body = ['price' => ''];
    $r = $controller->ajaxUpdateProductPriceForClient('1', '5');
    ok($r->getStatusCode() === 422 && str_contains((string) json_decode($r->getContent(), true)['message'], 'Podaj cenę'), 'pusta cena : 422 z powodem (było 200)');
    $controller->body = ['available' => 1];
    ok($controller->ajaxChangeAvailabilityStatusForClient('1', '7')->getStatusCode() === 428, 'przełącznik bez ceny : 428');
    $controller->body = ['available' => 0];
    ok($controller->ajaxChangeAvailabilityStatusForClient('1', '6')->getStatusCode() === 200, 'wyłączenie : 200');
    ok($controller->ajaxGetPriceListByClientId('2')->getStatusCode() >= 400, 'PDF bez produktów : błąd, nie pusty plik');
    ok($controller->ajaxGetPriceListByClientCSV('77')->getStatusCode() === 404 && $controller->ajaxGetPriceListByClientJSON('77')->getStatusCode() === 404, 'plik nieznanego klienta : 404');
    ok($controller->ajaxGetProductPriceByClientId('1', '777')->getStatusCode() === 404, 'cena nieznanego produktu : 404');

    // --- Podnieś wszystkie ceny ----------------------------------------------------------------------------
    $raise = $c->get(ClientPriceRaiseService::class);
    foreach (['', '0', '-5', 'x', '105'] as $bad) refused(fn() => $raise->preview(1, $bad), 422, 'odwyżk', "procent « {$bad} »");
    $preview = $raise->preview(1, '10');
    ok(array_map(fn($r) => [$r['id'], $r['old'], $r['new'], $r['available']], $preview['rows']) === [[5, 13.2, 14.52, true], [6, 30.0, 33.0, false]] && $preview['zero'] === 1 && $preview['last'] === null, 'podgląd : ' . json_encode($preview));
    ok((float) $row(1, 5)['price'] === 13.2, 'podgląd niczego nie zapisuje');
    refused(fn() => $raise->apply(1, '10', '', 3), 409, 'Sprawdź nowy podgląd', 'zapis bez podglądu');
    ok($raise->apply(1, '10', $preview['token'], 3)['applied'] === 2 && (float) $row(1, 5)['price'] === 14.52 && (float) $row(1, 6)['price'] === 33.0, 'zapis podglądu');
    refused(fn() => $raise->apply(1, '10', $preview['token'], 3), 409, 'już zapisana', 'podwójne kliknięcie : bez drugiej podwyżki');
    ok((float) $row(1, 5)['price'] === 14.52, 'cena podniesiona jeden raz');
    $history = $pdo->query("SELECT id_final_product, old_price, new_price, changed_by FROM n_product_price_change WHERE source = 'client_raise' ORDER BY id_final_product")->fetchAll();
    ok(count($history) === 2 && (float) $history[0]['old_price'] === 13.2 && (float) $history[0]['new_price'] === 14.52 && (int) $history[0]['changed_by'] === 3, 'historia cen');
    ok($raise->preview(1, '1')['last'] !== null, 'następny podgląd pokazuje ostatnią podwyżkę');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['percentage' => ''];
    $controller->raiseAllForClientsPricePanel('1');
    ok(count($controller->seen['errors']) === 1 && !isset($controller->seen['preview']), 'pusty procent : komunikat (był błąd strony)');
    $controller->errors = [];
    $_POST = ['percentage' => '10', 'step' => 'save', 'token' => $preview['token']];
    $controller->raiseAllForClientsPricePanel('1');
    ok(str_contains($controller->seen['errors'][0] ?? '', 'już zapisana') && isset($controller->seen['preview']) && (float) $row(1, 5)['price'] === 14.52, 'odświeżona strona : powód i nowy podgląd');

    // --- Klient ze sklepem ---------------------------------------------------------------------------------
    $route = $c->get(ShopPriceRoute::class);
    ok($route->forClient(1) === null, 'klient bez sklepu : bez ostrzeżenia');
    ok($route->forClient(2) === ['screen' => 'Asystent cen', 'path' => '/finances/price-wizard', 'network' => null], 'sklep poza siecią : Asystent cen');
    $pdo->exec("INSERT INTO n_franchise_connection (id, name, network_id, is_active) VALUES (1, 'Sieć', 4, 1)");
    $pdo->exec('UPDATE customer SET franchise_network_id = 4 WHERE id = 2');
    ok(($route->forClient(2)['path'] ?? '') === '/price-lists/franchise', 'sklep sieci : Cennik franczyzowy');
    $pdo->exec('DELETE FROM n_franchise_connection');

    // --- Ekrany --------------------------------------------------------------------------------------------
    $render = function (string $view, array $data): string {
        $page = new class { public function view($name, $data = []) {} public function html(string $view, array $data): string { extract($data); ob_start(); require __DIR__ . "/../App/Views/product/price/{$view}.view.php"; return (string) ob_get_clean(); } };
        return $page->html($view, $data);
    };
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_POST = [];
    $controller->errors = [];
    $controller->clientPriceList('2');
    $html = $render('client_price_list', $controller->seen);
    ok(str_contains($html, 'Cena nie trafia do sklepu') && str_contains($html, 'href="/finances/price-wizard"') && str_contains($html, 'standardowa, brak ceny klienta'), 'cennik klienta ze sklepem : ostrzeżenie, link, oznaczenie ceny standardowej');
    $pdo->exec('UPDATE final_product_customer_price SET price = 9.5, available = 1 WHERE id_customer = 1 AND id_final_product = 6');
    $controller->clientPriceList('1');
    $html = $render('client_price_list', $controller->seen);
    ok(!str_contains($html, 'Cena nie trafia') && preg_match('/poniżej 10 €\s*: u tego klienta 1\./u', $html) === 1, 'klient bez sklepu : bez ostrzeżenia ; produkty pominięte w PDF policzone');
    $_POST = ['percentage' => '5'];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $controller->raiseAllForClientsPricePanel('1');
    $html = $render('groupRaising', $controller->seen);
    ok(str_contains($html, 'Zapisz nowe ceny (2)') && str_contains($html, '15,25 €') && str_contains($html, 'name="token"'), 'podgląd podwyżki na ekranie');
    $_POST = [];

    // --- Zamówienie z ceną 0 -------------------------------------------------------------------------------
    $orders = $c->get(OrderService::class);
    $post = ['expected_shipping_date' => '2027-01-05', 'products' => [['id_product' => 7, 'quantity' => 2, 'price' => '0'], ['id_product' => 5, 'quantity' => 1, 'price' => '12.5']]];
    ok(OrderService::zeroPriceProducts($post) === [7] && !$orders->validate($post), 'cena 0 bez potwierdzenia : zamówienie nie przechodzi');
    ok($orders->validate($post + ['confirm_zero' => '1']) && $orders->validate($post + ['is_freebie' => '1']), 'potwierdzone albo darmowe : przechodzi');

    // --- WDT z ceną 0 --------------------------------------------------------------------------------------
    $day = '2027-01-05';
    $pdo->exec("INSERT INTO erp_company_data (id, wz_company_name) VALUES (1, 'Zakład')");
    $pdo->exec("UPDATE customer SET tax_number = 'BE1' WHERE id = 1");
    $pdo->exec("INSERT INTO carrier (id, name) VALUES (1, 'Przewoźnik')");
    $pdo->exec("INSERT INTO carrier_vehicle (id, id_carrier, regis_num) VALUES (1, 1, 'X1')");
    $pdo->exec("INSERT INTO palets_delivery (id_palet, id_customer, delivery_date, status) VALUES (900, 1, '{$day}', 2)");
    $pdo->exec('INSERT INTO carton_pallet_connection (id_palet, id_carton) VALUES (900, 71), (900, 72)');
    $pdo->exec('INSERT INTO carton_stock (id_carton, id_product) VALUES (71, 7), (72, 5)');
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date) VALUES (50, 1, 'Z50', 1, '{$day}')");
    $pdo->exec('INSERT INTO customer_order_product (id_order, id_product, quantity_carton, purchase_price) VALUES (50, 7, 1, 0), (50, 5, 1, 14)');
    $shipping = $c->get(App\Services\Shipping\ShippingService::class);
    refused(fn() => $shipping->insertNewShipping(['id_customer' => 1, 'shipping_date' => $day, 'id_carrier' => 1, 'id_carrier_vehicle' => 1]), 409, 'cena 0 : C.', 'WDT z ceną 0');
    ok((int) $pdo->query('SELECT (SELECT COUNT(*) FROM document_wz) + (SELECT COUNT(*) FROM document_wdt)')->fetchColumn() === 0, 'WDT z ceną 0 : żaden dokument nie powstał');
    ok(str_contains($shipping->obstacles(1, $day)['blocked'] ?? '', 'cena 0 : C.'), 'WDT z ceną 0 : powiedziane już przed tworzeniem');
    $wdt = $c->get(App\Repositories\Document\Wdt\WDTProductRepository::class);
    ok($wdt->zeroPriced($wdt->selectForStandardShipping(1, [900]), [50]) === ['C'], 'tylko produkt bez ceny');
    $pdo->exec('UPDATE customer_order SET is_freebie = 1 WHERE id = 50');
    $rows = $wdt->selectForStandardShipping(1, [900]);
    ok($wdt->zeroPriced($rows, [50]) === [] && $wdt->zeroPriced($rows, []) === ['C'] && $shipping->obstacles(1, $day) === [], 'zamówienie darmowe tej wysyłki : przechodzi');

    // --- Wysyłka cennika do sklepu (serwer lokalny) --------------------------------------------------------
    mkdir($dir);
    file_put_contents("{$dir}/index.php", '<?php file_put_contents(__DIR__ . "/last.json", file_get_contents("php://input")); header("Content-Type: application/json"); echo "{\"last_version\": 4}";');
    $port = 20000 + getmypid() % 20000;
    $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", "{$dir}/index.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
    $credentials = $pdo->quote(json_encode(['secret' => str_repeat('ab', 32), 'webhooks_base_url' => "http://127.0.0.1:{$port}"]));
    $pdo->exec("UPDATE customer SET credentials = {$credentials} WHERE id = 2");
    $pusher = $c->get(PricelistPusher::class);
    refused(fn() => $pusher->pushPriceList(2), 422, 'żadnego włączonego produktu', 'pusty cennik nie idzie do sklepu');
    $pdo->exec('INSERT INTO final_product_customer_price (id_customer, id_final_product, price, available) VALUES (2, 5, 18, 1), (2, 6, 25, 0), (2, 7, 0, 1)');
    ok($pusher->pushPriceList(2) === true, 'cennik wysłany');
    $sent = json_decode((string) file_get_contents("{$dir}/last.json"), true);
    ok(count($sent['items']) === 1 && (int) $sent['items'][0]['sku'] === 5 && (float) $sent['items'][0]['price_net'] === 18.0 && $sent['currency'] === 'EUR', 'tylko włączony produkt z ceną : ' . json_encode($sent));
    ok(str_contains($pusher->omitted(), 'Bez ceny (nie wysłano) : C.') && str_contains($pusher->omitted(), 'Wyłączone u klienta (nie wysłano) : 2.'), 'pominięte produkty nazwane : ' . $pusher->omitted());
    unlink("{$dir}/last.json");
    $pdo->exec("UPDATE customer SET default_currency = '' WHERE id = 2");
    refused(fn() => $pusher->pushPriceList(2), 422, 'brak waluty', 'bez waluty nic nie wychodzi');
    ok(!is_file("{$dir}/last.json"), 'sklep nie dostał żądania');
    echo "PASS: client_price_list_test ({$checks} checks)\n";
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    foreach (glob("{$dir}/*") ?: [] as $f) unlink($f);
    if (is_dir($dir)) rmdir($dir);
    $pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
}
