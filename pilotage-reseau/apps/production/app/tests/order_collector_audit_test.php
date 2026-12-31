<?php
/**
 * [445] Audit de la récupération des commandes des boutiques (Bin/poller.php toutes les 5 min, bouton « Pobierz
 * zamówienia ») :
 *  - un seul passage à la fois sur le serveur (verrou MySQL nommé : cron et bouton ne se croisent plus) ;
 *  - import idempotent même si deux imports se croisent (fiche client verrouillée, lecture verrouillante de la commande) ;
 *  - dates de la boutique normalisées (ISO 8601 → heure de Varsovie) ou refusées avec une raison ;
 *  - bilan du bouton : chaque commande refusée et chaque boutique en erreur, avec la raison ; réponse non JSON signalée ;
 *  - plus d'exception imprimée dans les réponses (BaseRepository) ; route push retirée → 410 clair au lieu d'une erreur fatale.
 * Boutique simulée : serveur PHP intégré (php -S) sur 127.0.0.1, rien ne sort. Base : TFB_TEST_DSN (défaut socket local),
 * base erp_order_collector_test recréée puis supprimée.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/test_erp_database.php';

use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\OrderCollectIssueRepository;
use App\Repositories\Client\Order\OrderRepository;
use App\Repositories\Document\Proforma\ProformaOutboxRepository;
use App\Services\Client\Order\OrderCollectorService;
use App\Services\Client\Order\OrderService;
use App\Services\Document\ProformaService;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$err = function (callable $f): string { try { $f(); return 'none'; } catch (CustomException $e) { return $e->getCode() . ':' . $e->getMessage(); } };

// --- Dates de la boutique
$d = fn($v, bool $t) => OrderCollectorService::sqlDate($v, $t);
$check($d('2026-11-30', false) === '2026-11-30' && $d('2026-11-30 08:15:00', true) === '2026-11-30 08:15:00' && $d(null, true) === null && $d('', false) === null,
    'dates : « Y-m-d » and « Y-m-d H:i:s » kept, empty → null');
$check($d('2026-11-30T07:15:00Z', true) === '2026-11-30 08:15:00' && $d('2026-11-30T23:30:00+00:00', false) === '2026-12-01' && $d('2026-11-30T08:15:00+01:00', true) === '2026-11-30 08:15:00',
    'dates : ISO 8601 with time zone → Warsaw time (UTC 23:30 on 30.11 = 01.12 in Warsaw)');
$check(str_starts_with($err(fn() => $d('30.11.2026', false)), '422:BAD_DATE') && str_starts_with($err(fn() => $d('2026-02-30', false)), '422:BAD_DATE')
    && str_starts_with($err(fn() => $d(20261130, false)), '422:BAD_DATE'), 'dates : other format, impossible day, number → BAD_DATE (order refused with this reason)');
$check(OrderCollectorService::reasonText('INSERT_PROFORMA_ERROR: PROFORMA_PRODUCTS_INSERTION_FAILED') === 'proforma nie została utworzona (PROFORMA_PRODUCTS_INSERTION_FAILED)'
    && OrderCollectorService::reasonText('CLIENT_NOT_FOUND') === 'nieznany sklep (franchisee_uid) w ERP' && OrderCollectorService::reasonText('INSERT_FAILED: SQLSTATE[23000] x') === 'INSERT_FAILED: SQLSTATE[23000] x',
    'reasons : known codes in plain Polish with the detail, unknown text kept');

// --- Base
$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$root = new PDO($dsn, getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', $opt);
$db = 'erp_order_collector_test';
$root->exec("DROP DATABASE IF EXISTS {$db}"); $root->exec("CREATE DATABASE {$db}");
$conn = fn() => new PDO($dsn . ';dbname=' . $db, getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', $opt);
$pdo = $conn();
$pdo->exec('CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(120), active TINYINT DEFAULT 1, franchise_network_id INT NULL, franchisee_uid VARCHAR(64) NULL, credentials TEXT NULL) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE customer_order (id INT AUTO_INCREMENT PRIMARY KEY, id_customer INT, reference VARCHAR(128)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE n_send_issue_action (id INT PRIMARY KEY, source ENUM(\'email\') NOT NULL)');
foreach (App\Services\Workshop\Migration\MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/090_order_collect_issues.sql')) as $sql) $pdo->exec($sql);

// --- Verrou du collecteur : deux connexions (cron et bouton)
$a = new OrderCollectIssueRepository($conn());
$b = new OrderCollectIssueRepository($conn());
$check($a->tryCollectorLock() && !$b->tryCollectorLock(), 'lock : the second pass (other connection) is refused while the first runs');
$a->releaseCollectorLock();
$check($b->tryCollectorLock(), 'lock : free again once released');
$b->releaseCollectorLock();

// --- Import croisé : la fiche client verrouillée sérialise, la lecture verrouillante voit la commande de l'autre
$pdo->exec("INSERT INTO customer (id, company, franchise_network_id, franchisee_uid, credentials) VALUES (1, 'Sklep A', 1, 'SHOP-A', NULL)");
$c1 = $conn(); $c2 = $conn();
$c2->exec('SET SESSION innodb_lock_wait_timeout = 1');
$c2->beginTransaction();
$c2->query('SELECT COUNT(*) FROM customer_order')->fetchColumn(); // instantané de c2 pris AVANT l'import de c1
$c1->beginTransaction();
(new ClientRepository($c1))->lockForImport(1);
$c1->exec("INSERT INTO customer_order (id_customer, reference) VALUES (1, 'ORD-1')");
$waited = false;
try { (new ClientRepository($c2))->lockForImport(1); } catch (PDOException $e) { $waited = str_contains($e->getMessage(), 'Lock wait timeout'); }
$check($waited, 'cross import : the second import waits for the first (customer row locked)');
$c1->commit();
$c2->rollBack(); $c2->beginTransaction();
$c2->query('SELECT COUNT(*) FROM customer_order')->fetchColumn();
$c3 = $conn(); $c3->exec("INSERT INTO customer_order (id_customer, reference) VALUES (1, 'ORD-2')"); // validée après l'instantané de c2
$plain = (int) $c2->query("SELECT COUNT(*) FROM customer_order WHERE reference = 'ORD-2'")->fetchColumn();
(new ClientRepository($c2))->lockForImport(1);
$locked = (new OrderRepository($c2))->idByCustomerReference(1, 'ORD-2');
$c2->rollBack();
$check($plain === 0 && $locked !== null && (new OrderRepository($pdo))->idByCustomerReference(1, 'ORD-404') === null,
    'cross import : a plain read in the transaction misses the order validated meanwhile (old duplicate), the locking read finds it');

// --- Boutique simulée (pull / ack) : réponses selon le chemin, appels notés dans un fichier
$tmp = sys_get_temp_dir() . '/tfb_shop_' . getmypid();
@mkdir($tmp);
file_put_contents("$tmp/router.php", <<<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = file_get_contents('php://input');
file_put_contents(__DIR__ . '/calls.log', $path . ' ' . $body . "\n", FILE_APPEND);
header('Content-Type: application/json');
if (str_starts_with($path, '/html/')) { header('Content-Type: text/html'); echo '<html><body>Maintenance</body></html>'; return; }
if (str_ends_with($path, '/ack')) { echo '{"ok":true}'; return; }
echo json_encode(['items' => [
    ['order_key' => 'K-OK', 'payload' => ['order_key' => 'K-OK', 'expected_date' => '2026-12-01', 'order_date' => '2026-11-29T07:00:00Z', 'products' => [['sku' => 1, 'pack_quantity' => 2, 'pack_price_net' => 10]]]],
    ['order_key' => 'K-DATE', 'payload' => ['order_key' => 'K-DATE', 'expected_date' => '01.12.2026', 'products' => [['sku' => 1, 'pack_quantity' => 1, 'pack_price_net' => 10]]]],
    ['order_key' => 'K-ROW'],
    ['order_key' => 'K-PF', 'payload' => ['order_key' => 'K-PF', 'expected_date' => '2026-12-02', 'products' => [['sku' => 1, 'pack_quantity' => 1, 'pack_price_net' => 10]]]],
]]);
PHP);
$port = testErpPort();
$srv = null;
register_shutdown_function(function () use (&$srv) { if (is_resource($srv)) proc_terminate($srv); }); // même après une erreur fatale
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$tmp/router.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

$secret = str_repeat('ab', 32);
$pdo->exec("UPDATE customer SET credentials = '" . json_encode(['secret' => $secret, 'webhooks_base_url' => "http://127.0.0.1:$port"]) . "' WHERE id = 1");
$pdo->exec("INSERT INTO customer (id, company, franchise_network_id, franchisee_uid, credentials) VALUES
    (2, 'Sklep B (HTML)', 1, 'SHOP-B', '" . json_encode(['secret' => $secret, 'webhooks_base_url' => "http://127.0.0.1:$port/html"]) . "'),
    (3, 'Sklep C (bez klucza)', 1, 'SHOP-C', NULL),
    (4, 'Sklep D (wyłączony)', 1, 'SHOP-D', '" . json_encode(['secret' => $secret, 'webhooks_base_url' => 'http://127.0.0.1:9']) . "')");

$seen = [];
$orders = new class ($seen) extends OrderService {
    public function __construct(public array &$seen) {}
    public function insertOrderFromCollector($data)
    {
        $this->seen[] = $data;
        if ($data['order_key'] === 'K-PF') throw new CustomException('INSERT_PROFORMA_ERROR: PROFORMA_PRODUCTS_INSERTION_FAILED', 'errors', 500);
        return 1;
    }
};
$none = fn(string $c) => (new ReflectionClass($c))->newInstanceWithoutConstructor();
$issues = new OrderCollectIssueRepository($conn());
$svc = new OrderCollectorService(new ClientRepository($pdo), $orders, $none(ProformaService::class), $none(ProformaOutboxRepository::class), $issues);
$r = $svc->runManualCollector();
$calls = (string) @file_get_contents("$tmp/calls.log");
$check($r['shops'] === 4 && $r['answered'] === 1 && $r['imported'] === 1 && $r['failed'] === 3 && $r['not_configured'] === 1 && $r['unreachable'] === 2,
    'manual pass : 4 shops — 1 answered (1 imported, 3 refused), 1 without address or key, 2 in error (HTML answer, closed port)');
$check(($orders->seen[0]['order_date'] ?? null) === '2026-11-29 08:00:00' && ($orders->seen[0]['expected_date'] ?? null) === '2026-12-01',
    'import : order date of the shop (UTC) stored in Warsaw time, delivery date kept');
$f = implode("\n", $r['failures']);
$check(str_contains($f, 'Sklep A · K-DATE — zła data od sklepu (01.12.2026)') && str_contains($f, 'Sklep A · K-ROW — nieprawidłowe dane od sklepu')
    && str_contains($f, 'Sklep A · K-PF — proforma nie została utworzona (PROFORMA_PRODUCTS_INSERTION_FAILED)'), 'report : each refused order with its reason');
$e = implode("\n", $r['errors']);
$check(str_contains($e, 'Sklep B (HTML) : odpowiedź sklepu nieczytelna (nie JSON) : Maintenance') && str_contains($e, 'Sklep C (bez klucza) : Brak adresu webhooków sklepu')
    && str_contains($e, 'Sklep D (wyłączony) : sklep nie odpowiada'), 'report : each shop in error with the reason (non-JSON answer no longer « nothing to fetch »)');
$msg = OrderCollectorService::reportMessage($r);
$check(str_contains($msg, "\n• Sklep A · K-DATE") && str_contains($msg, 'Szczegóły : Stan wysyłek › Sklepy.'), 'message of the button : one line per problem');
$check(preg_match('#/webhooks/material-orders/ack \{"order_keys":\["K-OK"\],"action":"done"\}#', $calls) === 1
    && preg_match('#/webhooks/material-orders/ack \{"order_keys":\["K-DATE","K-ROW","K-PF"\],"action":"fail"#', $calls) === 1, 'acks : done for the imported order, fail with reasons for the others');
$open = $pdo->query("SELECT kind, order_key FROM n_order_collect_issue WHERE closed_at IS NULL ORDER BY kind, order_key")->fetchAll(PDO::FETCH_NUM);
$check(in_array(['import', 'K-DATE'], $open, true) && in_array(['import', 'K-PF'], $open, true) && in_array(['config', null], $open, true), 'Stan wysyłek : refused orders and shop errors recorded');

// Bouton pendant un passage automatique : refus clair ; cron pendant le bouton : passage sauté.
$a->tryCollectorLock();
$check($err(fn() => $svc->runManualCollector()) === '409:COLLECTOR_BUSY', 'button while another pass runs → 409 COLLECTOR_BUSY (no second import)');
$before = count($orders->seen);
$svc->runCollector();
$check(count($orders->seen) === $before, 'cron while another pass runs → skipped (next one in 5 minutes)');
$a->releaseCollectorLock();
proc_terminate($srv);
array_map('unlink', glob("$tmp/*")); @rmdir($tmp);

// --- Contrôles statiques
$base = (string) file_get_contents(__DIR__ . '/../App/Core/Helpers/BaseRepository.php');
$check(!preg_match('/^\s*echo \$e;/m', $base), 'BaseRepository : no exception printed in the response (JSON of ajax / API calls intact, no SQL or trace shown)');
$api = (string) file_get_contents(__DIR__ . '/../App/Controllers/Api/V1/ClientOrder/ClientOrderController.php');
$check(str_contains($api, "'ORDER_PUSH_RETIRED") && str_contains($api, ', 410)') && !str_contains($api, '->insertFromApiWithProforma('), 'POST /api/v1/client-orders : 410 with a clear reason instead of a fatal error (method no longer exists)');
$svcSrc = (string) file_get_contents(__DIR__ . '/../App/Services/Client/Order/OrderService.php');
$check(str_contains($svcSrc, '$this->clientRepository->lockForImport(') && str_contains($svcSrc, '$this->orderRepository->idByCustomerReference(') && str_contains($svcSrc, '"INSERT_PROFORMA_ERROR: " . $e->getMessage()'),
    'OrderService : customer lock + locking lookup before insert ; proforma error keeps its reason');

// [448] Bouton : un message d'erreur dans tous les cas (délai dépassé, session expirée, serveur, réseau, arrêt de PHP).
$view = (string) file_get_contents(__DIR__ . '/../App/Views/client/order/overview.view.php');
$ctl = (string) file_get_contents(__DIR__ . '/../App/Controllers/Web/Client/Order/OrderController.php');
$check(str_contains($view, 'Serwer nie odpowiedział na czas (HTTP') && str_contains($view, 'Sesja wygasła albo brak uprawnień') && str_contains($view, 'Brak połączenia z serwerem')
    && str_contains($ctl, 'register_shutdown_function(') && str_contains($ctl, '@set_time_limit(300)'), 'button : an error message for every failure (timeout, session, server, network, PHP stopped)');

$root->exec("DROP DATABASE {$db}");
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
