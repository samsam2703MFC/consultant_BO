<?php
declare(strict_types=1);
/*
 * Aplikacja franczyzy i katalog sieci (migracje 287, 288) na prawdziwym MariaDB, bez sieci (post() zastąpione) : sekret, przełączniki,
 * wysyłka i porównanie produktu, « do sprawdzenia » po zapisie w ERP, prawa, kontrola godzinna, cięcie w kopii bazy.
 * Przejęte z testów ProductionApp i dopasowane do naszych tabel. Baza jednorazowa erp_franchise_catalog_test.
 *
 *   php tests/franchise_catalog_test.php        (TFB_TEST_DSN / _USER / _PASS jak w innych testach)
 */
require __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';

use App\Controllers\Web\Integration\FranchiseApplicationController;
use App\Controllers\Web\Product\ProductSynchronizationController;
use App\Core\Api\Workshop\WorkshopConfig;
use App\Core\Web\PageAccess;
use App\Exceptions\CustomException;
use App\Repositories\Communication\SmsLogRepository;
use App\Repositories\Hr\HrRepository;
use App\Repositories\Notification\AppNotificationRepository;
use App\Repositories\Organization\PageAccessRepository;
use App\Repositories\Product\Category\CategoryProductRepository;
use App\Repositories\Product\FinalProductRepository;
use App\Repositories\Product\ProductExportRepository;
use App\Repositories\Settings\LanguageRepository;
use App\Repositories\Translation\AppSecretRepository;
use App\Repositories\Workshop\ItemRepository;
use App\Services\Cron\CronRunService;
use App\Services\Integration\FranchiseApplicationService;
use App\Services\Integration\FranchiseCatalogCheckService;
use App\Services\Mail\MailboxSecretCipher;
use App\Services\Notification\AppNotificationService;
use App\Services\Organization\PageAccessService;
use App\Services\Product\ProductExportService;
use App\Services\Workshop\Migration\MigrationRunner;

$db = 'erp_franchise_catalog_test';
$connect = fn(string $name = ''): PDO => new PDO((getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ($name ? ";dbname={$name}" : '') . ';charset=utf8mb4',
    getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
try { $root = $connect(); } catch (PDOException $e) { echo "franchise_catalog_test: SKIPPED ({$e->getMessage()})\n"; exit(0); }
[$fail, $done] = [0, 0];
$check = function (bool $ok, string $m) use (&$fail, &$done): void { $done++; if (!$ok) { $fail++; echo "FAIL {$m}\n"; } };
$thrown = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };

/** Sieć na niby : jeden katalog na adres ; niczego nie wysyła. */
final class FakeFranchise extends FranchiseApplicationService
{
    public array $calls = [];
    public array $remote = [];
    public ?string $reject = null;
    public bool $offline = false;
    public ?Closure $duringRead = null;

    protected function post(array $connection, string $endpoint, array $data): array
    {
        $this->calls[] = [$endpoint, $data];
        if ($this->offline) throw new RuntimeException('CONNECTION_OR_API_FAILED');
        if (str_ends_with($endpoint, 'ping')) return ['ok' => true, 'supplier_id' => 9];
        if (str_ends_with($endpoint, 'sync')) {
            $p = $data['products'][0];
            if ($this->reject) return ['ok' => true, 'results' => [['sku' => $p['sku'], 'ok' => false, 'error' => $this->reject]]];
            $this->remote[$p['sku']] = ['package_unit' => 'pcs'] + $p;
            return ['ok' => true, 'results' => [['sku' => $p['sku'], 'ok' => true]]];
        }
        if ($this->duringRead) ($this->duringRead)();
        return ['ok' => true, 'results' => array_map(fn($sku) => ['sku' => $sku, 'ok' => true, 'product' => $this->remote[$sku] ?? null], $data['skus'] ?? [])];
    }
}

$root->exec("DROP DATABASE IF EXISTS {$db}");
$root->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    $pdo = $connect($db);
    foreach (MigrationRunner::splitStatements('
        CREATE TABLE final_product (id INT PRIMARY KEY, name VARCHAR(255), id_category INT, id_recipe INT NULL, id_section INT NULL, label_type INT DEFAULT 0, weight INT, ppc INT, ppb INT NULL, bpc INT NULL,
            active TINYINT DEFAULT 1, shelf_life INT, stock_minimum INT NULL, storage_info_label TEXT NULL, prepare_info_label TEXT NULL);
        CREATE TABLE category_product (id INT PRIMARY KEY, name VARCHAR(255), target_margin_percentage DECIMAL(6,2) NULL);
        CREATE TABLE supported_language (id INT PRIMARY KEY AUTO_INCREMENT, code VARCHAR(10), name VARCHAR(50), is_active TINYINT DEFAULT 1);
        CREATE TABLE n_prod_param (code VARCHAR(64) PRIMARY KEY, value TEXT, default_value TEXT, value_type VARCHAR(10), unit VARCHAR(20) NULL, description_pl TEXT, description_fr TEXT, updated_by INT NULL);
        CREATE TABLE erp_cles (cle VARCHAR(100), portail VARCHAR(10), valeur TEXT);
        CREATE TABLE user (id INT PRIMARY KEY, login VARCHAR(50), email VARCHAR(100) NULL);
        CREATE TABLE n_prod_user_role (id_user INT, role_code VARCHAR(30), id_group INT NULL);
        CREATE TABLE n_user_position (id_user INT, id_position INT);
        CREATE TABLE n_page_access (id_position INT, page_key VARCHAR(40), updated_by INT NULL);
        INSERT INTO supported_language (code, name) VALUES (\'pl\', \'Polski\'), (\'en\', \'English\');
        INSERT INTO category_product VALUES (1, \'Ciasta\', 0), (2, \'Chleby\', 0);
        INSERT INTO final_product (id, name, id_category, weight, ppc, shelf_life) VALUES (1, \'Tarta\', 1, 100, 12, 20), (2, \'Eklerka\', 1, 80, 24, 10), (3, \'Bagietka\', 2, 250, 30, 5);
        INSERT INTO user VALUES (1, \'admin\', NULL), (2, \'logistyka\', NULL), (3, \'produkt\', NULL);
        INSERT INTO n_prod_user_role VALUES (1, \'prod_admin\', NULL);
        INSERT INTO n_user_position VALUES (2, 10), (3, 11);
        INSERT INTO n_page_access (id_position, page_key) VALUES (11, \'franchise_catalog\'), (10, \'product_cards\')') as $st) $pdo->exec($st);
    $file = fn(string $f): string => (string) file_get_contents(__DIR__ . '/../' . $f);
    $pdo->exec((string) preg_replace('/;.*$/s', '', strstr($file('migrations/029_cron_monitoring.sql'), 'CREATE TABLE')));
    $pdo->exec((string) preg_replace('/;.*$/s', '', strstr($file('migrations/tfb/117_mail_translation_footers.sql'), 'CREATE TABLE IF NOT EXISTS n_app_secret')));
    foreach (MigrationRunner::splitStatements($file('migrations/034_app_notifications.sql')) as $st) $pdo->exec($st);
    $pdo->exec('ALTER TABLE app_notification ADD COLUMN id_user INT NULL'); // jak migracja 150

    $sync = fn(PDO $p, string $class = FakeFranchise::class) => new $class($p, new ProductExportService(new ProductExportRepository($p), new LanguageRepository($p)),
        new AppSecretRepository($p), new MailboxSecretCipher(new WorkshopConfig(['PRODUCTION_JWT_SECRET' => str_repeat('k', 48)])), new SmsLogRepository($p), new CronRunService($p));

    // --- Przed migracją : ekrany i zapis produktu bez zmian ---
    $early = $sync($pdo);
    $check($early->activeConnections() === [] && $early->autoPushTargets() === [] && $early->pushSaved(1, 1) === [] && !$early->calls, 'przed migracją : nic nie widać, nic nie wychodzi');
    $check((new FinalProductRepository($pdo))->update(1, ['name' => 'Tarta']) === true, 'przed migracją : zapis produktu działa');

    $migrate = function () use ($pdo, $file): void {
        foreach (['313_synchronization_history', '287_franchise_connection', '288_final_product_soft_delete', '292_franchise_prices'] as $m)
            foreach (MigrationRunner::splitStatements($file("migrations/tfb/{$m}.sql")) as $st) $pdo->exec($st);
    };
    $migrate();
    $pdo->exec('UPDATE final_product SET soft_delete = 1 WHERE id = 3');
    $migrate();
    $check((int) $pdo->query('SELECT soft_delete FROM final_product WHERE id = 3')->fetchColumn() === 1, 'migracja 288 dwa razy : wartości zachowane');
    $pdo->exec('UPDATE final_product SET soft_delete = 0');
    $check($pdo->query("SELECT value FROM n_prod_param WHERE code = 'franchise.auto_push'")->fetchColumn() === '0', 'wysyłka po zapisie domyślnie wyłączona');

    // --- Połączenie i sekret ---
    $s = $sync($pdo);
    $secret = str_repeat('ab', 32);
    $form = ['name' => 'Sieć testowa', 'base_url' => 'https://example.invalid/api/v1/', 'integration_uid' => str_repeat('a', 32), 'language' => 'pl', 'secret' => ''];
    $check(str_contains($thrown(fn() => $s->save($form + ['is_active' => true])), 'Wpisz sekret'), 'bez sekretu nie da się włączyć');
    foreach ([['base_url' => 'http://example.invalid'], ['base_url' => 'https://u:p@example.invalid'], ['base_url' => 'https://example.invalid/?a=1'], ['base_url' => ['x']], ['integration_uid' => 'x'], ['secret' => 'abc'], ['name' => ''], ['language' => 'polski']] as $bad) {
        $check($thrown(fn() => $s->save(array_replace($form, $bad))) !== '', 'odrzucone : ' . json_encode($bad));
    }
    $check((int) $pdo->query('SELECT COUNT(*) FROM n_franchise_connection')->fetchColumn() === 0, 'błędne dane niczego nie zapisały');
    $id = $s->save($form, 1);
    $row = $s->overview()[0];
    $check((int) $row['is_active'] === 0 && $row['secret_source'] === null && $row['base_url'] === 'https://example.invalid/api/v1', 'nowe połączenie nieaktywne, bez sekretu');
    $check($thrown(fn() => $s->check($id)) === 'CONNECTION_SECRET_MISSING' && $thrown(fn() => $s->request($id, '/x', [])) === 'CONNECTION_DISABLED' && !$s->calls, 'bez sekretu albo nieaktywne : żadnego zapytania');
    $edit = fn(array $more = []) => $s->save($more + ['id' => $id, 'is_active' => true] + $form, 1);
    $edit(['secret' => $secret, 'is_active' => false]);
    $check($s->check($id) && (int) $s->overview()[0]['last_check_ok'] === 1, 'test połączenia przed włączeniem');
    $edit();
    $check($s->overview()[0]['secret_source'] === 'settings' && !str_contains(json_encode($s->overview()), $secret), 'sekret nigdy w odpowiedzi');
    $check(!str_contains((string) $pdo->query("SELECT secret FROM n_app_secret WHERE code = 'franchise_app_{$id}'")->fetchColumn(), $secret), 'sekret w bazie zaszyfrowany');
    $check(str_contains($thrown(fn() => $s->save($form)), 'ma już inne połączenie'), 'jeden identyfikator = jedno połączenie');
    $pdo->exec("INSERT INTO erp_cles VALUES ('franchise_app_{$id}', 'pil', '" . str_repeat('cd', 32) . "')");
    $check($s->overview()[0]['secret_source'] === 'erp_cles' && str_contains($thrown(fn() => $edit(['secret' => $secret])), 'tabeli kluczy ERP'), 'klucz z erp_cles ma pierwszeństwo');
    $pdo->exec('DELETE FROM erp_cles');
    $s->offline = true;
    $check($thrown(fn() => $s->check($id)) !== '' && (int) $s->overview()[0]['last_check_ok'] === 0, 'nieudany test zapisany');
    $s->offline = false;

    // --- Porównanie i wysyłka jednego produktu ---
    $s->calls = [];
    $check($s->checkProducts($id) === ['checked' => 3, 'different' => 0, 'missing' => 3, 'failed' => 0] && count($s->calls) === 1 && $s->calls[0][1]['skus'] === ['1', '2', '3'], 'kontrola : jeden odczyt, niczego nie wysyła');
    $r = $s->sendVerified($id, 1, ['user_id' => 1]);
    $state = $s->productStates($id, 1)[1];
    $check($r['synced'] === 1 && $r['comparison']['status'] === 'matched' && $state['check_status'] === 'matched' && $state['synced_at'] !== null, 'wysyłka potwierdzona odczytem ' . json_encode($r));
    $check((string) $s->remote['1']['sku'] === '1' && $s->remote['1']['category_name'] === 'Ciasta' && !isset($s->remote['2']), 'wysłany tylko ten produkt');
    $check(!method_exists($s, 'run'), 'całego katalogu nie da się wysłać naraz');
    $s->remote['1']['name'] = 'Inna nazwa';
    $cmp = $s->checkProducts($id, 1)['comparison'];
    $check($cmp['status'] === 'different' && $cmp['erp']['name'] === 'Tarta' && $cmp['supplier']['name'] === 'Inna nazwa', 'różnica widoczna w obu wersjach');
    $s->reject = 'MAPPED_PRODUCT_PACKAGE_CHANGE_REQUIRES_REVIEW';
    $s->sendVerified($id, 2);
    $check(count($s->errors()) === 1 && str_contains($s->errors()[0]['message'], 'kartonie') && $s->productStates($id)[2]['synced_at'] === null, 'odmowa sieci : zrozumiały powód');
    $s->reject = null;
    $s->sendVerified($id, 2);
    $check($s->errors() === [], 'udana wysyłka kasuje błąd');
    $check(str_contains(FranchiseApplicationService::errorText('NEW_CODE'), 'NEW_CODE') && FranchiseApplicationService::errorText(null) === null, 'nieznany kod pokazany z opisem');
    $check($thrown(fn() => $s->runProduct($id, 99)) === 'PRODUCT_NOT_FOUND', 'nieistniejący produkt');
    $check($pdo->query("SELECT GROUP_CONCAT(DISTINCT scope_key) FROM cron_runs WHERE job_name = 'catalog_sync'")->fetchColumn() === "connection:{$id}", 'wysyłki w historii, według sieci');
    $pdo->exec('UPDATE final_product SET soft_delete = 1 WHERE id = 3');
    $s->sendVerified($id, 3);
    $check($s->remote['3']['active'] === false, 'produkt usunięty (nadal active = 1) idzie jako nieaktywny');
    $pdo->exec('UPDATE final_product SET soft_delete = 0 WHERE id = 3');

    // Zajęta sieć : drugie połączenie z bazą trzyma blokadę zapisu.
    $s->sendVerified($id, 1);
    $other = $connect($db);
    $hold = $other->prepare('SELECT GET_LOCK(?, 0)');
    $hold->execute([(new CronRunService($other))->syncLock('franchise_catalog', "connection:{$id}")]);
    $check(!empty($s->checkProducts($id, 1)['busy']) && str_contains($thrown($edit), 'Trwa wysyłka'), 'zajęta sieć : ani odczytu, ani zmiany ustawień');
    $other->query('SELECT RELEASE_ALL_LOCKS()');

    // --- « Do sprawdzenia » po zapisie w ERP ---
    $status = fn(int $p) => $s->productStates($id, $p)[$p]['check_status'];
    $fresh = function () use ($s, $id): void { foreach ([1, 2, 3] as $p) $s->sendVerified($id, $p); };
    $fresh();
    $products = new FinalProductRepository($pdo);
    $products->update(1, ['stock_minimum' => 5]);
    $check($status(1) === 'matched', 'pole spoza katalogu : wynik bez zmian');
    $products->update(1, ['name' => 'Tarta cytrynowa']);
    $check($status(1) === null && $status(2) === 'matched', 'zmiana nazwy : tylko ten produkt do sprawdzenia');
    $fresh();
    $items = new ItemRepository($pdo);
    $items->updateErpProduct(1, ['shelf_life' => 21]);
    $items->updateErpLogistics(2, ['weight' => 81]);
    $check($status(1) === null && $status(2) === null && $status(3) === 'matched', 'karta produktu i logistyka');
    $fresh();
    $categories = new CategoryProductRepository($pdo);
    $categories->setProductsActive(1, false);
    $check($status(1) === null && $status(2) === null && $status(3) === 'matched', 'wyłączona kategoria');
    $categories->setProductsActive(1, true);
    $fresh();
    $categories->updateCategory(2, ['name' => 'Pieczywo']);
    $check($status(3) === null && $status(1) === 'matched', 'nazwa kategorii');
    $fresh();
    // Zmiana w ERP w trakcie odczytu z sieci : porównanie widzi już nową wartość.
    $s->duringRead = function () use ($products, $s): void { $s->duringRead = null; $products->update(1, ['name' => 'Zmiana w trakcie']); };
    $s->checkProducts($id, 1);
    $check($status(1) === 'different', 'zmiana w trakcie odczytu nie daje fałszywego « zgodny »');

    // --- Wysyłka po zapisie : dwa przełączniki ---
    $param = function (string $code, string $v) use ($pdo): void { $pdo->prepare("REPLACE INTO n_prod_param (code, value, default_value, value_type) VALUES (?, ?, '0', 'bool')")->execute([$code, $v]); };
    $s->calls = [];
    $param('system.auto_send', '1');
    $check($s->pushSaved(1, 1) === [] && !$s->calls, 'auto_push = 0 : nic nie wychodzi');
    $s->setAutoPush(true, 1);
    $param('system.auto_send', '0');
    $check($s->pushSaved(1, 1) === [] && !$s->calls, 'wysyłki automatyczne wyłączone : nic nie wychodzi');
    $param('system.auto_send', '1');
    $check($s->pushSaved(1, 1) === [['name' => 'Sieć testowa', 'ok' => true]] && $status(1) === 'matched', 'oba włączone : produkt wysłany i potwierdzony');
    $s->offline = true;
    $check($s->pushSaved(1, 1) === [['name' => 'Sieć testowa', 'ok' => false]] && $s->errors() !== [], 'sieć nie odpowiada : ostrzeżenie, bez wyjątku');
    $s->offline = false;

    // --- Prawa i odpowiedzi kontrolerów ---
    $check(PageAccess::keyFor('/settings/franchise-applications') === 'franchise_app' && PageAccess::adminOnly('franchise_app'), 'ustawienia : tylko administrator');
    $check(PageAccess::keyFor('/ajax/products/catalog-states') === 'franchise_catalog' && !PageAccess::adminOnly('franchise_catalog') && PageAccess::keyFor('/ajax/products/1') === null, 'katalog : osobne prawo, reszta bez zmian');
    $access = fn() => new PageAccessService(new PageAccessRepository($pdo));
    $web = new class($s, $access()) extends ProductSynchronizationController {
        public array $body = [];
        protected function getJson(Symfony\Component\HttpFoundation\Request $request): array { return $this->body; }
    };
    $token = bin2hex(random_bytes(32));
    $as = function (?int $user, array $body = []) use ($web, $token): void { $_SESSION = ['franchise_csrf' => $token] + ($user ? ['USER' => ['id' => $user]] : []); $web->body = $body; };
    $json = fn($r) => [$r->getStatusCode(), json_decode($r->getContent(), true)];
    $s->calls = [];
    $ok = ['csrf' => $token, 'connection_id' => $id];
    foreach ([[null, $ok, 401], [2, $ok, 403], [3, ['csrf' => 'zły'] + $ok, 403], [3, ['connection_id' => $id], 403], [3, ['csrf' => $token], 400]] as [$user, $body, $code]) {
        $as($user, $body);
        $check($json($web->synchronize('1'))[0] === $code && !$s->calls, "wysyłka : HTTP {$code} bez zapytania do sieci");
    }
    $as(3, $ok);
    [$code, $body] = $json($web->synchronize('1'));
    $check($code === 200 && $body['ok'] === true && $body['comparison']['status'] === 'matched' && !str_contains(json_encode($body), $secret), 'wysyłka z prawem ' . json_encode($body));
    $s->offline = true;
    [$code, $body] = $json($web->compare('1'));
    $check($code === 200 && $body['ok'] === false && $body['state']['check_status'] === 'error', 'brak odpowiedzi sieci : błąd pokazany');
    $s->offline = false;
    [$code, $body] = $json($web->compare('99'));
    $check($code === 503 && str_contains($body['message'], 'nie istnieje'), 'produkt nieistniejący : ' . $code);
    $as(2, $ok);
    [$code, $body] = $json($web->publishSaved('1'));
    $check($code === 200 && $body['ok'] === true && str_contains($body['message'], 'Sieć testowa'), 'po zapisie : wystarczy prawo do kart produktów');
    $s->setAutoPush(false, 1);
    $s->calls = [];
    $check($json($web->publishSaved('1'))[1] === ['ok' => true, 'skipped' => true] && !$s->calls, 'po zapisie, przełącznik wyłączony : pominięte');
    $_GET = ['connection_id' => (string) $id];
    $check($json($web->states())[0] === 403, 'stany : prawo wymagane');
    $as(3);
    $check(isset($json($web->states())[1]['states']['1']), 'stany według numeru produktu');

    $notes = new AppNotificationService(new AppNotificationRepository($pdo));
    $checks = new FranchiseCatalogCheckService($s, new CronRunService($pdo), $notes, new HrRepository($pdo));
    $settings = new class($s, $checks, new LanguageRepository($pdo), $access()) extends FranchiseApplicationController {
        public array $body = [];
        protected function getJson(Symfony\Component\HttpFoundation\Request $request): array { return $this->body; }
    };
    $as(3);
    $settings->body = ['csrf' => $token];
    $check($json($settings->check($id))[0] === 403, 'ustawienia : odmowa dla konta z prawem katalogu');
    $as(1);
    $check($json($settings->check($id))[0] === 200 && $json($settings->verify($id))[0] === 200, 'administrator : test i kontrola');
    $settings->body = ['csrf' => $token, 'base_url' => 'http://example.invalid'] + ['id' => $id] + $form;
    [$code, $body] = $json($settings->save());
    $check($code === 422 && str_contains($body['message'], 'https'), 'błąd pola po polsku');
    $settings->body = ['id' => $id] + $form;
    $check($json($settings->save())[0] === 403, 'ustawienia : żeton wymagany');

    // --- Kontrola godzinna : dzwonek tylko, gdy przybyło różnic ---
    $bells = fn(): int => (int) $pdo->query("SELECT COUNT(*) FROM app_notification WHERE type = 'franchise_catalog_check'")->fetchColumn();
    $fresh();
    $checks->runAll();
    $check($bells() === 0, 'wszystko zgodne : cisza');
    $s->remote['2']['name'] = 'Zmienione w sieci';
    $report = $checks->runAll();
    $check($report[$id]['different'] === 1 && $bells() === 1, 'nowa różnica : jeden dzwonek');
    $checks->runAll();
    $check($bells() === 1, 'ta sama różnica : bez powtórki');
    $check($s->productStates($id)[2]['synced_at'] !== null && $s->remote['2']['name'] === 'Zmienione w sieci', 'kontrola niczego nie poprawia w sieci');

    // --- Inny cel = stan od nowa ; kopia bazy = odcięta ---
    $edit(['language' => 'en']);
    $check($s->productStates($id) === [] && $s->overview()[0]['last_checked_at'] === null, 'zmiana języka kasuje stan');
    $s->setAutoPush(true, 1);
    $pdo->exec("INSERT INTO erp_cles VALUES ('franchise_app_{$id}', 'commun', '{$secret}'), ('inny_klucz', 'commun', 'x')");
    $pdo->exec("INSERT INTO n_app_secret (code, secret) VALUES ('inny_sekret', 'x')");
    foreach (MigrationRunner::splitStatements($file('../deploy/franchise_cut.sql')) as $st) $pdo->exec($st);
    $cut = $sync($connect($db));
    $check($cut->activeConnections() === [] && $cut->overview()[0]['secret_source'] === null && !$cut->autoPush(), 'kopia : nieaktywne, bez sekretu, bez wysyłki po zapisie');
    $check((int) $pdo->query('SELECT (SELECT COUNT(*) FROM erp_cles) + (SELECT COUNT(*) FROM n_app_secret)')->fetchColumn() === 2, 'kopia : inne klucze nietknięte');
    $check($checks->runAll() === [], 'bez aktywnej sieci : kontrola nic nie robi');
    // --- Ekran produktów : bez aktywnej sieci moduł nie jest wczytywany ; każdy tekst w obu językach ---
    $js = $file('public/assets/js/workshop/franchise-catalog.js');
    preg_match_all("/(?<!api\.)\\bt\\('([a-z_.]+)'[,)]/", $js, $used);
    preg_match("/const FIELDS = \\[(.*?)\\];/", $js, $fields);
    preg_match('/const BADGE = \{(.*?)\};/', $js, $badges);
    preg_match_all("/'(\\w+)'/", $fields[1], $f);
    preg_match_all('/(\w+):/', $badges[1], $b);
    $keys = [...$used[1], ...array_map(fn($k) => "f.{$k}", $f[1]), ...array_map(fn($k) => "status.{$k}", $b[1]), 'reading', 'sending', 'add', 'update', 'yes', 'no'];
    foreach (['pl', 'fr'] as $lang) {
        $labels = json_decode($file("public/resources/lang/ui/{$lang}/workshop.json"), true);
        $check(($missing = array_filter($keys, fn($k) => !isset($labels["fc.{$k}"]))) === [], "teksty {$lang} : brakuje " . implode(', ', $missing));
    }
    $check(count($keys) > 30 && array_diff($f[1], array_keys($cmp['erp'])) === [] && array_diff(array_keys($cmp['erp']), $f[1]) === [], 'okno pokazuje dokładnie porównywane pola');
    $twig = $file('App/Views/workshop/products.twig');
    $check(str_contains($twig, '{% if catalog ?? null %}<script') && str_contains($twig, '{% if catalog ?? null %} data-catalog='), 'lista produktów bez aktywnej sieci : bez modułu');

    foreach (['../deploy/server.sh', '../dev/start.sh'] as $f) $check(str_contains($file($f), 'deploy/franchise_cut.sql'), "{$f} : odcięcie kopii");
} finally {
    $root->exec("DROP DATABASE IF EXISTS {$db}");
}
echo $fail ? "franchise_catalog_test: {$fail} FAIL\n" : "franchise_catalog_test: OK ({$done})\n";
exit($fail ? 1 : 0);
