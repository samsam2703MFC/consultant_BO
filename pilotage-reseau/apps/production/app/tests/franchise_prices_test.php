<?php
declare(strict_types=1);
/*
 * Cennik franczyzowy (migracja 292) na prawdziwym MariaDB, bez sieci (post() zastąpione) : zapis, korekta, anulowanie, wyrównanie i
 * ponowienie jednego wpisu, odczyt i porównanie cen sklepów, jedna droga cen na sklep (Asystent cen nie wysyła cennika klientowi
 * sieci), prawa, widok, dzwonek. Przejęte z testów ProductionApp (franchise_price_schedule_test, _view_test,
 * synchronization_integration_stages_test) i dopasowane. Baza jednorazowa erp_franchise_prices_test.
 *
 *   php tests/franchise_prices_test.php        (TFB_TEST_DSN / _USER / _PASS jak w innych testach)
 */
require __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';
defined('ROOT') || define('ROOT', '');
defined('CURRENCY_SYMBOL') || define('CURRENCY_SYMBOL', '€');

use App\Controllers\Web\Integration\FranchisePriceScheduleController;
use App\Core\Api\Workshop\WorkshopConfig;
use App\Core\Twig\AppExtension;
use App\Core\Web\PageAccess;
use App\Core\Web\PageTabs;
use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Communication\SmsLogRepository;
use App\Repositories\Finances\PriceWizardRepository;
use App\Repositories\Hr\HrRepository;
use App\Repositories\Integration\FranchisePriceChannel;
use App\Repositories\Notification\AppNotificationRepository;
use App\Repositories\Organization\PageAccessRepository;
use App\Repositories\Product\ProductExportRepository;
use App\Repositories\Settings\LanguageRepository;
use App\Repositories\Translation\AppSecretRepository;
use App\Services\Cron\CronRunService;
use App\Services\Finances\ClientProductPriceService;
use App\Services\Finances\PricelistPusher;
use App\Services\Finances\PricePublicationService;
use App\Services\Integration\FranchiseApplicationService;
use App\Services\Integration\FranchisePriceCheckService;
use App\Services\Integration\FranchisePriceScheduleService;
use App\Services\Mail\MailboxSecretCipher;
use App\Services\Notification\AppNotificationService;
use App\Services\Organization\PageAccessService;
use App\Services\Product\ProductExportService;
use App\Services\Workshop\Migration\MigrationRunner;

$db = 'erp_franchise_prices_test';
$connect = fn(string $name = ''): PDO => new PDO((getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ($name ? ";dbname={$name}" : '') . ';charset=utf8mb4',
    getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
try { $root = $connect(); } catch (PDOException $e) { echo "franchise_prices_test: SKIPPED ({$e->getMessage()})\n"; exit(0); }
[$fail, $done] = [0, 0];
$check = function (bool $ok, string $m) use (&$fail, &$done): void { $done++; if (!$ok) { $fail++; echo "FAIL {$m}\n"; } };
$thrown = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };

/** Sieć na niby : dwa sklepy, ceny ustawia test ; niczego nie wysyła. */
final class FakePriceNetwork extends FranchiseApplicationService
{
    public array $prices = [];
    public array $calls = [];
    public bool $offline = false;
    public ?string $error = null;

    protected function post(array $connection, string $endpoint, array $data): array
    {
        $this->calls[] = [$endpoint, $data];
        if ($this->offline) throw new RuntimeException('CONNECTION_OR_API_FAILED');
        if (str_ends_with($endpoint, '/snapshot')) return ['ok' => true, 'shops' => [['id' => 1, 'name' => 'Sklep A'], ['id' => 2, 'name' => 'Sklep B']], 'prices' => $this->prices];
        return ['ok' => true, 'results' => array_map(fn($e) => ['uid' => $e['uid'], 'revision' => $e['revision'], 'ok' => $this->error === null, 'error' => $this->error], $data['entries'])];
    }
}

$root->exec("DROP DATABASE IF EXISTS {$db}");
$root->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    $pdo = $connect($db);
    foreach (MigrationRunner::splitStatements('
        CREATE TABLE final_product (id INT PRIMARY KEY, name VARCHAR(255), active TINYINT DEFAULT 1);
        CREATE TABLE supported_language (id INT PRIMARY KEY AUTO_INCREMENT, code VARCHAR(10), name VARCHAR(50), is_active TINYINT DEFAULT 1);
        CREATE TABLE n_prod_param (code VARCHAR(64) PRIMARY KEY, value TEXT, default_value TEXT, value_type VARCHAR(10), unit VARCHAR(20) NULL, description_pl TEXT, description_fr TEXT, updated_by INT NULL);
        CREATE TABLE erp_cles (cle VARCHAR(100), portail VARCHAR(10), valeur TEXT);
        CREATE TABLE user (id INT PRIMARY KEY, login VARCHAR(50), email VARCHAR(100) NULL, displayed_name VARCHAR(100) NULL);
        CREATE TABLE n_prod_user_role (id_user INT, role_code VARCHAR(30), id_group INT NULL);
        CREATE TABLE n_user_position (id_user INT, id_position INT);
        CREATE TABLE n_page_access (id_position INT, page_key VARCHAR(40), updated_by INT NULL);
        CREATE TABLE customer_franchise_network (id INT PRIMARY KEY, name VARCHAR(255));
        CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(255), name VARCHAR(50) NULL, surname VARCHAR(50) NULL, active TINYINT DEFAULT 1, franchisee_uid VARCHAR(64) NULL, franchise_network_id INT NULL,
            credentials TEXT NULL, default_currency VARCHAR(3) NULL, pricelist_version BIGINT NULL, email_head VARCHAR(100) NULL, email_accountant VARCHAR(100) NULL, email_salesman VARCHAR(100) NULL, communication_lang VARCHAR(5) NULL);
        INSERT INTO final_product VALUES (42, \'Tarta <b>cytrynowa</b>\', 1), (43, \'Wyłączony\', 0), (44, \'Usunięty\', 1), (45, \'Eklerka\', 1);
        INSERT INTO user VALUES (1, \'admin\', NULL, \'Admin Test\'), (2, \'cennik\', NULL, NULL), (3, \'ceny\', NULL, NULL);
        INSERT INTO n_prod_user_role VALUES (1, \'prod_admin\', NULL);
        INSERT INTO n_user_position VALUES (2, 10), (3, 11);
        INSERT INTO n_page_access (id_position, page_key) VALUES (10, \'price_lists\'), (11, \'franchise_prices\');
        INSERT INTO customer_franchise_network VALUES (7, \'Sieć testowa\'), (8, \'Druga sieć\');
        INSERT INTO customer (id, company, franchisee_uid, franchise_network_id) VALUES (1, \'Sklep sieci\', \'uid-1\', 7), (2, \'Drugi sklep sieci\', \'uid-2\', 7), (3, \'Sklep bez sieci\', \'uid-3\', NULL), (4, \'Hurt\', NULL, NULL), (5, \'Inna sieć\', \'uid-5\', 8)') as $st) $pdo->exec($st);
    $file = fn(string $f): string => (string) file_get_contents(__DIR__ . '/../' . $f);
    $pdo->exec((string) preg_replace('/;.*$/s', '', strstr($file('migrations/029_cron_monitoring.sql'), 'CREATE TABLE')));
    $pdo->exec((string) preg_replace('/;.*$/s', '', strstr($file('migrations/tfb/117_mail_translation_footers.sql'), 'CREATE TABLE IF NOT EXISTS n_app_secret')));
    foreach (MigrationRunner::splitStatements($file('migrations/034_app_notifications.sql')) as $st) $pdo->exec($st);
    $pdo->exec('ALTER TABLE app_notification ADD COLUMN id_user INT NULL'); // jak migracja 150
    foreach (MigrationRunner::splitStatements($file('migrations/tfb/138_price_wizard.sql')) as $st) if (str_contains($st, 'CREATE TABLE IF NOT EXISTS n_price_publication')) $pdo->exec($st);

    $channel = new FranchisePriceChannel($pdo);
    $check($channel->customers() === [], 'przed migracją : ceny wysyła Asystent cen, jak dotąd');
    foreach (['284_synchronization_history', '287_franchise_connection', '288_final_product_soft_delete', '292_franchise_prices', '292_franchise_prices'] as $m)
        foreach (MigrationRunner::splitStatements($file("migrations/tfb/{$m}.sql")) as $st) $pdo->exec($st);
    $pdo->exec('UPDATE final_product SET soft_delete = 1 WHERE id = 44');

    $runs = new CronRunService($pdo);
    $net = new FakePriceNetwork($pdo, new ProductExportService(new ProductExportRepository($pdo), new LanguageRepository($pdo)), new AppSecretRepository($pdo),
        new MailboxSecretCipher(new WorkshopConfig(['PRODUCTION_JWT_SECRET' => str_repeat('k', 48)])), new SmsLogRepository($pdo), $runs);
    $prices = new FranchisePriceScheduleService($pdo, $net, $runs);
    $one = fn(string $sql) => $pdo->query($sql)->fetchColumn();

    // --- Powiązanie z siecią klientów : pole połączenia ---
    $form = ['name' => 'Sieć', 'base_url' => 'https://example.invalid/api', 'integration_uid' => str_repeat('a', 32), 'language' => 'pl', 'secret' => str_repeat('ab', 32)];
    $id = $net->save($form + ['is_active' => true], 1);
    $check($net->overview()[0]['network_id'] === null && $channel->customers() === [], 'nowe połączenie bez sieci : nic się nie zmienia');
    $check(array_column($net->networks(), 'shops', 'id') === [8 => 1, 7 => 2], 'sieci do wyboru z liczbą klientów');
    $check(str_contains($thrown(fn() => $prices->publish($id, ['action' => 'save', 'product_id' => 42, 'valid_from' => date('Y-m-d'), 'price_net' => '1'], 1)), 'powiąż') && !$net->calls,
        'bez powiązania cen nie da się zmienić : drugą drogą nadal idzie cennik');
    $check(str_contains($thrown(fn() => $net->save(['id' => $id, 'network_id' => 99, 'is_active' => true] + $form)), 'nie istnieje'), 'nieznana sieć');
    $net->save(['id' => $id, 'network_id' => '7', 'is_active' => true] + $form, 1);
    $check(array_keys($channel->customers()) === [1, 2] && $channel->customers()[1] === ['connection_id' => $id, 'network' => 'Sieć'], 'klienci powiązanej sieci');
    $net->save(['id' => $id, 'is_active' => true] + $form, 1);
    $check((int) $net->overview()[0]['network_id'] === 7, 'formularz bez pola sieci : powiązanie zostaje');
    $check(str_contains($thrown(fn() => $net->save(['network_id' => 7, 'integration_uid' => str_repeat('b', 32)] + $form)), 'ma już połączenie'), 'jedna sieć = jedno połączenie');
    $net->save(['id' => $id, 'network_id' => 7] + $form, 1);
    $check($channel->customers() === [] && str_contains($thrown(fn() => $prices->overview($id)), 'wyłączone'), 'połączenie nieaktywne : stara droga');
    $net->save(['id' => $id, 'network_id' => 7, 'is_active' => true] + $form, 1);

    // --- Jeden wpis : zapis, utrata potwierdzenia, ponowienie, korekta, anulowanie ---
    $today = date('Y-m-d');
    $future = date('Y-m-d', strtotime('+5 days'));
    $entry = fn(int $i): array => $pdo->query("SELECT * FROM n_franchise_price_schedule WHERE id = {$i}")->fetch();
    $sent = fn(): array => end($net->calls)[1];
    $input = ['action' => 'save', 'product_id' => 42, 'valid_from' => $future, 'price_net' => '48,00'];
    $net->offline = true;
    $r = $prices->publish($id, $input, 1);
    $e = $entry(1);
    $check($r['error'] === 'PRICE_CONNECTION_FAILED' && $e['price_net'] === '48.00' && $e['last_error'] === 'PRICE_CONNECTION_FAILED' && (int) $e['sent_revision'] === 0, 'brak odpowiedzi : wpis zapisany i do ponowienia');
    $first = $sent();
    $net->offline = false;
    $prices->checkPrices($id);
    $check(count($net->calls) === 2 && $net->calls[1] === ['/webhooks/material-suppliers/prices/snapshot', ['date' => $today]] && (int) $entry(1)['sent_revision'] === 0, 'odczyt nigdy nie dosyła czekającego wpisu');
    $r = $prices->publish($id, ['action' => 'retry', 'id' => 1, 'revision' => 1] + $input, 1);
    $check($r['synced'] === 1 && $sent() === $first && $first['unify'] === false && $first['entries'][0]['sku'] === '42', 'ponowienie wysyła dokładnie ten sam wpis');
    $check($prices->publish($id, ['id' => 1, 'revision' => 1] + $input, 1)['unchanged'] === 1 && count($net->calls) === 3, 'ta sama cena i dzień : bez wysyłki');
    $prices->publish($id, ['id' => 1, 'revision' => 1, 'price_net' => '49'] + $input, 1);
    $check((int) $entry(1)['revision'] === 2 && $sent()['entries'][0]['price_net'] === '49.00', 'korekta podnosi wersję');
    $check($thrown(fn() => $prices->publish($id, $input, 1)) === 'Na ten dzień jest już wpis. Popraw go w harmonogramie produktu.', 'drugi wpis na ten sam dzień');
    foreach ([['id' => 1, 'revision' => 1], ['id' => 1, 'revision' => 2, 'product_id' => 45], ['id' => 99, 'revision' => 1], ['action' => 'cancel'], ['action' => 'unify']] as $stale) {
        $check(str_contains($thrown(fn() => $prices->publish($id, $stale + $input, 1)), 'zmienił się'), 'nieaktualny formularz : ' . json_encode($stale));
    }
    $prices->publish($id, ['id' => 1, 'revision' => 2, 'action' => 'cancel', 'product_id' => 42], 1);
    $check((int) $entry(1)['cancelled'] === 1 && (int) $entry(1)['sent_revision'] === 3 && $sent()['entries'][0]['cancelled'] === true, 'anulowanie wysłane jako własna wersja');
    $check(str_contains($thrown(fn() => $prices->publish($id, ['id' => 1, 'revision' => 3] + $input, 1)), 'już anulowany'), 'anulowanego nie da się poprawić');
    $calls = count($net->calls);
    foreach (['cena ujemna' => ['price_net' => '-1'], 'trzy miejsca' => ['price_net' => '1,234'], 'za duża' => ['price_net' => '100000000'], 'brak' => ['price_net' => ''], 'tablica' => ['price_net' => ['1']],
        'wczoraj' => ['valid_from' => date('Y-m-d', strtotime('-1 day'))], 'zła data' => ['valid_from' => '2027-02-31'], 'wyłączony' => ['product_id' => 43], 'usunięty' => ['product_id' => 44], 'operacja' => ['action' => 'bulk']] as $name => $bad) {
        $check($thrown(fn() => $prices->publish($id, $bad + $input, 1)) !== '', "odrzucone : {$name}");
    }
    $check(count($net->calls) === $calls && (int) $one('SELECT COUNT(*) FROM n_franchise_price_schedule') === 1, 'błędne dane : nic nie zapisano ani nie wysłano');

    // --- Cena od dziś, porównanie ze sklepami, wyrównanie ---
    $now = ['valid_from' => $today] + $input;
    $prices->publish($id, $now, 1);
    $check(str_contains($thrown(fn() => $prices->publish($id, ['id' => 2, 'revision' => 1, 'action' => 'cancel'] + $now, 1)), 'już obowiązuje'), 'obowiązującej ceny nie da się anulować');
    $product = function (int $p = 42) use ($prices, $id): array { foreach ($prices->overview($id)['products'] as $x) if ($x['id'] === $p) return $x; return []; };
    $status = function () use ($prices, $id, $product): string { $prices->checkPrices($id); return $product()['status']; };
    $check($product()['status'] === 'unchecked', 'po zapisie stary odczyt niczego nie potwierdza');
    $a = ['shop_id' => 1, 'sku' => '42', 'valid_from' => $today, 'price_net' => '48.00'];
    $net->prices = [$a, ['shop_id' => 1, 'sku' => 'obcy', 'valid_from' => $today, 'price_net' => '3']];
    $check($status() === 'shops_differ' && array_column($prices->overview($id)['products'], 'id') === [45, 42], 'sklep bez ceny widoczny ; wyłączone i usunięte produkty pominięte');
    $net->prices[] = ['shop_id' => 2, 'price_net' => '47.00'] + $a;
    $check($status() === 'shops_differ', 'różne ceny');
    $net->offline = true;
    $prices->publish($id, ['id' => 2, 'revision' => 1, 'action' => 'unify'] + $now, 1);
    $unify = $sent();
    $net->offline = false;
    $prices->publish($id, ['id' => 2, 'revision' => 2, 'action' => 'retry'] + $now, 1);
    $check($unify['unify'] === true && $unify === $sent() && !isset($unify['entries'][0]['_unify']) && $unify['entries'][0]['revision'] === 2, 'ponowione wyrównanie to nadal wyrównanie');
    $net->prices[2]['price_net'] = '48.00';
    $check($status() === 'matched' && $product()['groups'][0]['rows'] === [['price' => '48.00', 'since' => $today, 'shops' => ['Sklep A', 'Sklep B']]], 'wszystkie sklepy zgodne');
    $check($product(45)['status'] === 'no_price', 'produkt bez ceny');
    $net->prices[1]['price_net'] = $net->prices[2]['price_net'] = '50.00';
    $net->prices[0]['price_net'] = '50.00';
    $check($status() === 'differs', 'zgodne między sobą, ale inne niż plan ERP');
    $net->prices[0]['price_net'] = $net->prices[2]['price_net'] = '48.00';
    $pdo->exec("INSERT INTO n_franchise_price_schedule (id, connection_id, schedule_uid, product_id, valid_from, price_net, revision, payload_json, last_error) VALUES (50, {$id}, REPEAT('c', 32), 42, '2020-01-01', 50, 1, '{}', 'PRICE_DATE_PASSED')");
    $check($status() === 'matched' && array_column($product()['entries'], 'expired', 'id') == [1 => false, 2 => false, 50 => true], 'wygasły odrzucony wpis nie psuje wyniku');
    $check(str_contains($thrown(fn() => $prices->publish($id, ['id' => 50, 'revision' => 1, 'action' => 'retry'] + $now, 1)), 'minął'), 'wygasłego nie da się ponowić');
    $net->offline = true;
    $check($status() === 'unchecked' && $prices->overview($id)['failed_at'] !== null, 'nieudany odczyt odbiera « zgodne »');
    $net->offline = false;
    $prices->checkPrices($id);
    $pdo->exec("UPDATE n_franchise_price_snapshot SET checked_at = '" . date('Y-m-d H:i:s', time() - 4000) . "'");
    $check($product()['status'] === 'unchecked', 'odczyt starszy niż 65 minut');
    $net->prices[] = ['shop_id' => 2, 'valid_from' => $future, 'price_net' => '49.00'] + $a;
    $check($status() === 'shops_differ', 'różne ceny przyszłe');
    $net->prices[] = $a;
    $check($status() === 'ambiguous' && $product(45)['status'] === 'no_price', 'powielony wpis dotyczy tylko tego produktu');
    array_splice($net->prices, 3);
    $good = $net->prices;
    $net->prices[] = ['shop_id' => 9] + $a;
    $check($prices->checkPrices($id)['failed'] === 1, 'cena nieznanego sklepu : cała odpowiedź odrzucona');
    $net->prices = $good;
    $net->error = 'PRICE_DATE_CONFLICT';
    $r = $prices->publish($id, ['product_id' => 45] + $input, 1);
    $check($r['error'] === 'PRICE_DATE_CONFLICT' && $product(45)['status'] === 'unchecked' && $product(45)['pending'], 'odmowa sieci zapisana przy wpisie');
    $net->error = null;

    // Produkt wyłączony po zaplanowaniu : widoczny, bo planowaną cenę trzeba móc anulować.
    $pdo->exec('UPDATE final_product SET active = 0 WHERE id = 45');
    $late = $product(45);
    $check($late['active'] === false && str_contains($thrown(fn() => $prices->publish($id, ['action' => 'retry', 'product_id' => 45, 'id' => $late['entries'][0]['id'], 'revision' => 1], 1)), 'wyłączony'), 'wyłączony produkt : bez nowej wysyłki ceny');
    $prices->publish($id, ['action' => 'cancel', 'product_id' => 45, 'id' => $late['entries'][0]['id'], 'revision' => 1], 1);
    $check($product(45) === [], 'po anulowaniu znika z listy');
    $pdo->exec('UPDATE final_product SET active = 1 WHERE id = 45');

    // --- Historia i zajęta sieć ---
    $check((int) $one("SELECT COUNT(*) FROM cron_runs WHERE job_name = 'price_sync' AND scope_key = 'connection:{$id}'") > 5 && $one("SELECT COUNT(*) FROM cron_runs WHERE job_name = 'price_reconciliation' AND status = 'success'") > 5, 'wysyłki i odczyty w historii');
    $check(!str_contains((string) $one('SELECT GROUP_CONCAT(COALESCE(context_json, \'\'), COALESCE(result_json, \'\')) FROM cron_runs'), str_repeat('ab', 32)), 'historia bez sekretu');
    $other = $connect($db);
    $hold = $other->prepare('SELECT GET_LOCK(?, 0)');
    $hold->execute([(new CronRunService($other))->syncLock('franchise_prices', "connection:{$id}")]);
    $calls = count($net->calls);
    $check($prices->checkPrices($id) === ['busy' => true] && $prices->publish($id, ['price_net' => '51', 'valid_from' => date('Y-m-d', strtotime('+9 days'))] + $input, 1) === ['busy' => true]
        && count($net->calls) === $calls && (int) $one("SELECT COUNT(*) FROM n_franchise_price_schedule WHERE price_net = 51") === 0, 'zajęta sieć : nic nie zapisano ani nie wysłano');
    $check($one("SELECT status FROM cron_runs WHERE job_name = 'price_reconciliation' ORDER BY id DESC LIMIT 1") === 'skipped', 'pominięty odczyt w historii');
    $other->query('SELECT RELEASE_ALL_LOCKS()');

    // --- Jedna droga cen na sklep : PricelistPusher i publikacje Asystenta cen ---
    $secret = json_encode(['secret' => str_repeat('cd', 32), 'webhooks_base_url' => 'https://example.invalid']);
    $pdo->prepare('UPDATE customer SET credentials = ? WHERE id = 1')->execute([$secret]);
    $items = new class extends ClientProductPriceService {
        public int $reads = 0;
        public function __construct() {}
        public function selectProductPriceArrByCustomer($idClient) { $this->reads++; return []; }
    };
    $pusher = new PricelistPusher($items, new ClientRepository($pdo), $channel);
    $check($thrown(fn() => $pusher->pushPriceList(1)) === PricelistPusher::NETWORK_PRICES && $items->reads === 0, 'klient sieci z kluczem : cennik nie jest nawet przygotowany');
    $check($thrown(fn() => $pusher->pushPriceList(3)) === 'MISSING_CLIENT_CREDENTIALS' && $thrown(fn() => $pusher->pushPriceList(5)) === 'MISSING_CLIENT_CREDENTIALS', 'inny sklep : jak dotąd');
    $repo = new PriceWizardRepository($pdo);
    $new = fn(array $clientPrices): int => $repo->createPublication(['effective_date' => $today, 'notify_email' => false, 'notice_days' => 7, 'products' => 1, 'client_prices' => 2, 'avg_pct' => 1, 'month_eur' => 0, 'created_by' => 1],
        array_map(fn($p) => ['id_product' => $p[1], 'id_customer' => $p[0], 'old' => 48, 'new' => $p[2], 'manual' => false], $clientPrices),
        array_map(fn($c) => ['id_customer' => $c, 'site' => true, 'email' => false], array_values(array_unique(array_filter(array_column($clientPrices, 0))))));
    // Kreator bez reszty zależności : poczta i PDF nie są tu potrzebne.
    $pub = (new ReflectionClass(PricePublicationService::class))->newInstanceWithoutConstructor();
    foreach (['repo' => $repo, 'pusher' => $pusher, 'channel' => $channel] as $k => $v) (new ReflectionProperty(PricePublicationService::class, $k))->setValue($pub, $v);
    $p1 = $new([[0, 42, 50], [1, 42, 50], [2, 42, 50], [3, 42, 47], [1, 45, 20], [2, 45, 21]]);
    $row = array_column($pub->publications(), null, 'id')[$p1];
    $check((int) $row['sites'] === 3 && (int) $row['sites_network'] === 2, 'lista : ile sklepów czeka na Cennik franczyzowy');
    $d = $pub->detail($p1);
    $check(array_filter(array_column($d['clients'], 'network', 'id_customer')) == [1 => 'Sieć', 2 => 'Sieć'], 'szczegóły : klienci sieci oznaczeni');
    $todo = array_column($d['network_prices'], null, 'id_product');
    $check(count($todo) === 2 && $todo[42]['price'] === '50.00' && $todo[45]['price'] === null && $todo[42]['connection_id'] === $id, 'ceny do ustawienia : podpowiedź tylko, gdy cała sieć ma tę samą');
    $calls = count($net->calls);
    $check($pub->pushSite($p1, 1, 0) === 'network' && $pub->pushSite($p1, 3, 0) === 'no_site' && count($net->calls) === $calls, 'dzień zmiany : nic nie idzie do sklepu sieci, ani starą, ani nową drogą');
    $check($one("SELECT site_status FROM n_price_publication_client WHERE id_publication = {$p1} AND id_customer = 1") === 'network' && count(array_filter($pub->detail($p1)['clients'], fn($c) => $c['network'])) === 2, 'stan « network » zapisany, ceny nadal do ustawienia');
    $pdo->exec("UPDATE n_price_publication SET status = 'applied' WHERE id = {$p1}");
    $check(array_column($repo->pendingSites(), 'id_customer') == [2], 'bez ponowień dla klienta sieci');
    $repo->updateClient($p1, 2, ['site_status' => 'sent']);
    $check(array_column($pub->detail($p1)['network_prices'], 'price', 'id_product') == [42 => '50.00', 45 => '20.00'], 'sklep, który dostał cennik starą drogą, nie jest już liczony');

    $repo->updateClient($p1, 1, ['site_status' => 'failed']);
    $check($pub->detail($p1)['network_prices'] === [], 'publikacja zakończona przed włączeniem połączenia nie podpowiada starych cen');

    // --- Prawa, kontroler, widok ---
    $check(PageAccess::keyFor('/price-lists/franchise') === 'franchise_prices' && PageAccess::keyFor('/ajax/price-lists/franchise/1/publish') === 'franchise_prices'
        && PageAccess::keyFor('/price-lists/general') === 'price_lists' && !str_contains(implode('', array_map(fn($f) => (string) file_get_contents($f), glob(__DIR__ . '/../migrations/tfb/*.sql'))), "'franchise_prices'"), 'osobne prawo, nikomu nie nadane');
    $check(in_array('/price-lists/franchise', array_column(PageTabs::forPath('/price-lists/general')['tabs'], 'url'), true), 'zakładka obok Cennika ogólnego');
    $access = new PageAccessService(new PageAccessRepository($pdo));
    $web = new class($prices, $net, $channel, $access) extends FranchisePriceScheduleController {
        public array $body = [];
        public array $data = [];
        protected function getJson(Symfony\Component\HttpFoundation\Request $request): array { return $this->body; }
        public function view($name, $data = []) { $this->data = $data; }
    };
    $token = bin2hex(random_bytes(32));
    $as = function (?int $user, array $body = []) use ($web, $token): void { $_SESSION = ['franchise_csrf' => $token] + ($user ? ['USER' => ['id' => $user]] : []); $web->body = $body; };
    $json = fn($r) => [$r->getStatusCode(), json_decode($r->getContent(), true)];
    $later = ['csrf' => $token, 'price_net' => '52', 'valid_from' => date('Y-m-d', strtotime('+20 days'))] + $input;
    $calls = count($net->calls);
    foreach ([[null, $later, 403], [2, $later, 403], [3, ['csrf' => 'zły'] + $later, 403], [3, ['price_net' => 'x'] + $later, 422]] as [$user, $body, $code]) {
        $as($user, $body);
        $check($json($web->publish((string) $id))[0] === $code && count($net->calls) === $calls, "zapis : HTTP {$code}, nic nie wysłano");
    }
    $as(2, ['csrf' => $token]);
    $check($json($web->check((string) $id))[0] === 403, 'odczyt : prawo do Cennika ogólnego nie wystarcza');
    $as(3, $later);
    [$code, $body] = $json($web->publish((string) $id));
    $check($code === 200 && $body['saved'] && !isset($body['ok']) && str_contains($body['message'], 'potwierdziła') && end($net->calls)[0] === '/webhooks/material-suppliers/prices/snapshot', 'zapis z prawem, potem od razu odczyt ' . json_encode($body));
    $net->offline = true;
    $as(3, ['price_net' => '53', 'valid_from' => date('Y-m-d', strtotime('+21 days'))] + $later);
    [$code, $body] = $json($web->publish((string) $id));
    $check($code === 200 && $body['ok'] === false && $body['saved'] && str_contains($body['message'], 'nie w sklepach'), 'brak potwierdzenia : powiedziane wprost');
    $check($json($web->check((string) $id))[0] === 422, 'nieudany odczyt');
    $net->offline = false;
    $as(3, ['csrf' => $token]);
    $check($json($web->check((string) $id))[0] === 200, 'odczyt');

    $_GET = ['connection_id' => (string) $id, 'product_id' => '42', 'price' => '50.00', 'date' => $future];
    $calls = count($net->calls);
    $as(1);
    @$web->index();
    $twig = new Twig\Environment(new Twig\Loader\FilesystemLoader(__DIR__ . '/../App/Views'), ['autoescape' => 'html', 'strict_variables' => false]);
    $twig->addExtension(new AppExtension([]));
    $render = function (array $data) use ($twig): string {
        $t = $twig->load('product/price/franchise_prices.twig');
        return $t->renderBlock('page_heading', $data + ['root' => '']) . $t->renderBlock('content', $data + ['root' => '']);
    };
    $html = $render($web->data);
    foreach (['Tarta &lt;b&gt;cytrynowa&lt;/b&gt;', 'Pobierz ceny ze sklepów', 'Ustaw cenę we wszystkich sklepach', 'Ponów wysyłkę wpisu', 'Zapisz korektę', 'Wyrównaj ceny sklepów', 'Anuluj cenę', '48,00 €',
        'Sieć nie potwierdziła zapisu', 'value="50,00"', "value=\"{$future}\"", 'Cena i dzień z Asystenta cen', 'Sklep bez sieci', 'Admin Test', '· ceny, '] as $label) $check(str_contains($html, $label), "widok : {$label}");
    $check(!str_contains($html, '<b>cytrynowa') && !str_contains($html, 'PRICE_CONNECTION_FAILED') && !preg_match('/value="(bulk|sync)"/', $html), 'widok : wszystko zabezpieczone, bez kodów i bez wysyłki zbiorczej');
    $check(count($net->calls) === $calls, 'otwarcie strony z propozycją niczego nie wysyła');
    $_GET = [];
    $net->save(['id' => $id, 'network_id' => '', 'is_active' => true] + $form, 1);
    @$web->index();
    $html = $render($web->data);
    $check(str_contains($html, 'nie jest powiązane') && !str_contains($html, 'data-publish'), 'bez powiązania : tylko odczyt');
    $net->save(['id' => $id, 'network_id' => 7] + $form, 1);
    @$web->index();
    $check(str_contains($render($web->data), 'Żadna sieć nie ma aktywnego połączenia'), 'bez aktywnej sieci : wyjaśnienie');
    $net->save(['id' => $id, 'network_id' => 7, 'is_active' => true] + $form, 1);

    // --- Kontrola godzinna : dzwonek tylko, gdy przybyło ---
    $hourly = new FranchisePriceCheckService($prices, $net, new AppNotificationService(new AppNotificationRepository($pdo)), new HrRepository($pdo));
    $bells = fn(): int => (int) $one("SELECT COUNT(*) FROM app_notification WHERE type = 'franchise_price_check'");
    $pdo->exec("DELETE FROM n_franchise_price_schedule WHERE id <> 2");
    $net->prices = [$a, ['shop_id' => 2] + $a];
    $check($hourly->runAll()[$id] === ['checked' => 1, 'different' => 0, 'failed' => 0] && $bells() === 0, 'wszystko zgodne : cisza');
    $net->prices[1]['price_net'] = '1.00';
    $calls = count($net->calls);
    $check($hourly->runAll()[$id]['different'] === 1 && $bells() === 1, 'nowa różnica : jeden dzwonek');
    $hourly->runAll();
    $check($bells() === 1 && array_unique(array_column(array_slice($net->calls, $calls), 0)) === ['/webhooks/material-suppliers/prices/snapshot'], 'bez powtórki ; kontrola tylko czyta');
    foreach (MigrationRunner::splitStatements($file('../deploy/franchise_cut.sql')) as $st) $pdo->exec($st);
    $calls = count($net->calls);
    $check($hourly->runAll() === [] && count($net->calls) === $calls, 'kopia bazy odcięta : żadnego zapytania');
    $check(str_contains($file('Bin/franchise_checks.php'), 'FranchisePriceCheckService') && str_contains($file('../deploy/server.sh'), 'Bin/franchise_checks.php'), 'kontrola cen w cronie');
} finally {
    $root->exec("DROP DATABASE IF EXISTS {$db}");
}
echo $fail ? "franchise_prices_test: {$fail} FAIL\n" : "franchise_prices_test: OK ({$done})\n";
exit($fail ? 1 : 0);
