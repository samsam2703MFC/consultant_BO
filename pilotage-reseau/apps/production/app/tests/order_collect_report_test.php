<?php
declare(strict_types=1);
/*
 * [261] « Pobierz zamówienia » : le bouton rend le bilan réel du passage (boutiques sans adresse ou clé, boutiques
 * qui ne répondent pas, commandes importées) au lieu d'un succès général. Aucun appel réseau : boutiques sans
 * configuration seulement.
 *
 *   php tests/order_collect_report_test.php
 */
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\OrderCollectIssueRepository;
use App\Services\Client\Order\OrderCollectorService;

function expectOc(bool $c, string $m): void { if (!$c) throw new RuntimeException('FAILED: ' . $m); }

$noInit = fn(string $class) => (new ReflectionClass($class))->newInstanceWithoutConstructor();
$clients = new class extends ClientRepository {
    public array $rows = [];
    public function __construct() {}
    public function getFranchisee() { return $this->rows; }
};
// Journal des cas (Stan wysyłek) : vraie table, base de test jetable.
$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$testDb = 'erp_order_collect_report_test';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "order_collect_report_test: SKIPPED (no database: {$e->getMessage()})\n";
    exit(0);
}
$pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
$pdo->exec("CREATE DATABASE {$testDb} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$pdo->exec("USE {$testDb}");
register_shutdown_function(fn() => $pdo->exec("DROP DATABASE IF EXISTS {$testDb}"));
// Les vraies migrations (090 puis 286, rejouée : sans effet la seconde fois), sans base source.
$pdo->exec('CREATE TABLE customer (id INT PRIMARY KEY)');
$pdo->exec('INSERT INTO customer VALUES (1),(2),(3),(4),(9)');
$pdo->exec("CREATE TABLE n_send_issue_action (id INT PRIMARY KEY, source ENUM('email') NOT NULL)");
$migrate = function (string $file) use ($pdo): void {
    foreach (App\Services\Workshop\Migration\MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/' . $file)) as $sql) $pdo->exec($sql);
};
$kinds = fn() => (string) $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_order_collect_issue' AND COLUMN_NAME = 'kind'")->fetchColumn();
$migrate('286_collect_issue_complaints.sql'); // sans la table : rien, pas d'erreur
$migrate('090_order_collect_issues.sql');
$pdo->exec("INSERT INTO n_order_collect_issue (kind, dedup_key, message) VALUES ('import', SHA2('old', 256), 'ancien cas')");
$migrate('286_collect_issue_complaints.sql');
$after = $kinds();
$migrate('286_collect_issue_complaints.sql');
expectOc(str_ends_with($after, "'ack','complaint_pull','complaint_import','complaint_ack')") && $kinds() === $after, 'migration 286 : natures ajoutées, rejouable');
expectOc($pdo->query("SELECT kind FROM n_order_collect_issue WHERE message = 'ancien cas'")->fetchColumn() === 'import', 'migration 286 : les cas existants gardent leur nature');
$pdo->exec('DELETE FROM n_order_collect_issue');
$issues = new OrderCollectIssueRepository($pdo);
$recorded = fn() => (int) $pdo->query("SELECT COUNT(*) FROM n_order_collect_issue WHERE kind = 'config' AND closed_at IS NULL")->fetchColumn();
$svc = $noInit(OrderCollectorService::class);
foreach (['clientRepository' => $clients, 'issues' => $issues] as $prop => $value) {
    $p = new ReflectionProperty(OrderCollectorService::class, $prop);
    $p->setValue($svc, $value);
}

// 1) Quatre boutiques sans adresse de webhooks (cas du serveur de test) : rien n'est récupéré, et c'est dit.
$clients->rows = array_map(fn($i) => ['id' => $i, 'credentials' => '{}', 'franchisee_uid' => 'shop-' . $i], [1, 2, 3, 4]);
$r = $svc->runManualCollector();
$counts = array_intersect_key($r, array_flip(['shops', 'not_configured', 'unreachable', 'answered', 'imported', 'failed']));
expectOc($counts === ['shops' => 4, 'not_configured' => 4, 'unreachable' => 0, 'answered' => 0, 'imported' => 0, 'failed' => 0], 'bilan : 4 boutiques non configurées');
// [445] Le bilan dit aussi pourquoi, boutique par boutique.
expectOc($r['failures'] === [] && count($r['errors']) === 4 && str_contains($r['errors'][0], 'Brak adresu webhooków sklepu'), 'bilan : la raison de chaque boutique');
expectOc($recorded() === 4, 'chaque boutique notée dans Stan wysyłek (cas « config » ouverts)');
$msg = OrderCollectorService::reportMessage($r);
expectOc(str_contains($msg, 'Sklepy : 4') && str_contains($msg, 'Bez adresu lub klucza sklepu w karcie klienta : 4') && !str_contains($msg, 'Odpowiedziały'), 'message : rien pris, raison donnée');

// 2) Une clé mal formée compte aussi comme « non configurée » ; le bilan repart de zéro à chaque passage.
$clients->rows = [['id' => 9, 'credentials' => json_encode(['webhooks_base_url' => 'https://shop.example.invalid', 'secret' => 'zz']), 'franchisee_uid' => 'shop-9']];
$r = $svc->runManualCollector();
expectOc($r['shops'] === 1 && $r['not_configured'] === 1 && $r['answered'] === 0, 'clé invalide = non configurée, compteur remis à zéro');

// 3) Message d'un passage réussi.
$ok = OrderCollectorService::reportMessage(['shops' => 4, 'not_configured' => 0, 'unreachable' => 1, 'answered' => 3, 'imported' => 5, 'failed' => 1]);
expectOc(str_contains($ok, 'Odpowiedziały : 3, nowe zamówienia : 5, odrzucone : 1') && str_contains($ok, 'Nie odpowiadają : 1'), 'message : boutiques, commandes, refus');

// 4) Réclamation refusée : notée, une seule fois par réclamation, fermée quand elle passe (migration 286).
$issues->record('complaint_import', 'shop-1', 1, 'CMP-1', 'Reklamacja CMP-1 nie została zaimportowana.');
$issues->record('complaint_import', 'shop-1', 1, 'CMP-1', 'Reklamacja CMP-1 nie została zaimportowana.');
$issues->record('ack', 'shop-1', 1, 'done', 'Sklep nie potwierdził.');
$cases = fn() => $pdo->query("SELECT kind, occurrences FROM n_order_collect_issue WHERE kind <> 'config' AND closed_at IS NULL ORDER BY id")->fetchAll(PDO::FETCH_NUM);
expectOc($cases() == [['complaint_import', 2], ['ack', 1]], 'réclamation refusée deux fois = un cas, deux essais : ' . json_encode($cases()));
$issues->close(['complaint_import'], 'shop-1', 'CMP-1');
expectOc($cases() == [['ack', 1]], 'réclamation passée = cas fermé, l\'autre reste');

echo "order_collect_report_test: OK\n";
