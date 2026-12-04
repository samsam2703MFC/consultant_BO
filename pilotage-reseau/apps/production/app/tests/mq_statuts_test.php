<?php
declare(strict_types=1);
/*
 * [460] Maquette 2 (C-15) — anciens « Status » des nouveaux produits → étapes : écran unique (Nowe produkty › Statusy →
 * etapy, droit « products »), règle statut → étape explicite (cas douteux « do decyzji » non cochés), dernier wpis du
 * dziennik, « Zatwierdź etapy (n) ». L'enregistrement écrit l'étape, garde l'ancien statut dans l'historique du produit
 * (migration 273) sans rien effacer ; l'onglet et le bandeau d'Etapy disparaissent quand tout est traité.
 *
 *   php tests/mq_statuts_test.php
 *
 * Partie base : MariaDB locale (TFB_TEST_DSN, défaut mysql:unix_socket=/run/mysqld/mysqld.sock, root sans mot de passe),
 * base erp_mq_statuts_test recréée puis supprimée ; n_dev_product depuis docs/db/n_schema.sql, tables ERP minimales.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\TransactionManager;
use App\Core\Web\{PageAccess, PageTabs};
use App\Repositories\Workshop\DevProductRepository;
use App\Services\Product\Test\StatusStageService as S;
use App\Services\Workshop\Execution\DevProductService;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$src = fn(string $f) => (string) file_get_contents(__DIR__ . '/../' . $f);

// --- Règle statut → étape -----------------------------------------------------------------------------------------------
$p = fn(?string $name, ?string $stored = null, ?string $shown = null) => S::propose($name, $stored, $shown);
$check($p('Propozycja') === ['stage' => 'idea', 'sure' => true, 'maybe' => null]
    && $p('W produkcji') === ['stage' => 'launch', 'sure' => true, 'maybe' => null]
    && $p('Zakończone') === ['stage' => 'launched', 'sure' => true, 'maybe' => null],
    'ERP statuses 1–3 : same stage as the board and the list computed until now (idea, launch, launched), sure');
$check($p('Pomysł')['stage'] === 'idea' && $p('Test 1')['stage'] === 'test1' && $p('test 2 — degustacja')['stage'] === 'test2' && $p('Receptura gotowa')['stage'] === 'recipe'
    && $p('Do wprowadzenia')['stage'] === 'launch' && $p('Wprowadzony')['stage'] === 'launched' && $p('  ZAKOŃCZONE ')['stage'] === 'launched',
    'names naming a stage map to it (case, spaces and Polish letters ignored)');
$check($p('W testach') === ['stage' => null, 'sure' => false, 'maybe' => 'test1'] && $p('Wstrzymany') === ['stage' => null, 'sure' => false, 'maybe' => 'stopped']
    && $p('Gotowy') === ['stage' => null, 'sure' => false, 'maybe' => 'recipe'] && $p('Anulowane')['sure'] === false && $p('Odrzucony')['maybe'] === 'stopped',
    'doubtful statuses (which test ? stop or go back ? « gotowy ») : « do decyzji », with a hint only');
$check($p('Coś innego', null, 'idea') === ['stage' => null, 'sure' => false, 'maybe' => 'idea'] && $p(null) === ['stage' => null, 'sure' => false, 'maybe' => null],
    'unknown status : « do decyzji », hint = stage shown today');
$check($p('Propozycja', 'launch')['sure'] === false && $p('Propozycja', 'launch')['maybe'] === 'idea' && $p('W produkcji', 'idea')['stage'] === 'launch' && $p('W produkcji', 'launch')['sure'] === true,
    'stored stage (migration 085) contradicting the status : doubtful ; default « idea » does not count');
$check(array_diff(array_column(S::RULES, 1), array_keys(DevProductService::STAGES)) === [] && array_column(S::choices(), 'code') === array_keys(DevProductService::STAGES),
    'every rule targets a real stage ; choices = the stages of the board');
$check(S::propose('W testach', null, 'idea', 'Test 2') === ['stage' => 'test2', 'sure' => true, 'maybe' => null]
    && S::propose('Gotowy', null, 'idea', 'Receptura') === ['stage' => 'recipe', 'sure' => true, 'maybe' => null]
    && S::propose('W testach', null, 'idea', 'Wprowadzony')['sure'] === false && S::propose('Wstrzymany', null, 'idea', 'Test 2')['maybe'] === 'stopped'
    && S::propose('W testach', 'test1', 'test1', 'Test 2')['sure'] === false && S::propose('W testach', null, 'idea', 'Inne')['maybe'] === 'test1',
    'doubtful status settled by the stage of the last journal entry (only the listed stages ; never a stop ; stored stage still checked)');
$check(!str_contains(S::normalize(' W  TESTACH '), '  ') && S::normalize('Zakończone') === 'zakonczone', 'normalisation');

// --- Écran, menu, bandeau, fiche : statique -----------------------------------------------------------------------------
$routes = $src('App/Core/Routes/Product/TestProductRoutes.php');
$check(str_contains($routes, "addRoute('GET', '/test-products/statuses', ['controller' => \$d, 'method' => 'statuses'])")
    && str_contains($routes, "addRoute('POST', '/test-products/statuses', ['controller' => \$d, 'method' => 'saveStatuses'])")
    && PageAccess::keyFor('/test-products/statuses') === 'products', 'routes GET / POST /test-products/statuses under the « products » right (no new right)');
$view = $src('App/Views/product/test_product/statuses.twig');
$check(str_contains($view, 'Zatwierdź etapy <span>(<span data-count>') && str_contains($view, '— zostaw do decyzji —') && str_contains($view, 'do decyzji</span>')
    && str_contains($view, "{{ r.sure ? 'checked' }}") && str_contains($view, 'Ostatni wpis dziennika') && str_contains($view, 'stary status zostaje w historii produktu')
    && substr_count($view, 'btn btn-primary') === 1 && str_contains($view, 'aria-label="Zaznacz wszystkie'),
    'screen : proposed stage, doubtful rows unchecked with « do decyzji », last journal entry, one primary « Zatwierdź etapy (n) »');
$tab = array_values(array_filter(PageTabs::GROUPS['new_products']['tabs'], fn($t) => $t[0] === '/test-products/statuses'))[0] ?? null;
$check($tab !== null && ($tab[4] ?? '') === 'pending' && str_contains($src('App/Core/App.php'), "PageTabs::\$pending['/test-products/statuses'] = fn() =>"),
    'Nowe produkty tab « Statusy → etapy » is temporary, shown while products are pending');
PageTabs::$pending = [];
$html = PageTabs::html('', '/test-products/pipeline');
$check(!str_contains($html, '/test-products/statuses') && !in_array('/test-products/statuses', array_column(PageTabs::visibleGroups()['new_products']['tabs'], 0), true),
    'no pending products (or no check registered) : tab hidden in the bar and in the search');
$rp = new ReflectionProperty(PageTabs::class, 'pendingMemo');
$rp->setValue(null, []);
PageTabs::$pending['/test-products/statuses'] = fn() => true;
$check(str_contains(PageTabs::html('', '/test-products/pipeline'), '/test-products/statuses') && in_array('/test-products/statuses', array_column(PageTabs::visibleGroups()['new_products']['tabs'], 0), true),
    'pending products : tab shown in the bar and in the search');
$rp->setValue(null, []);
PageTabs::$pending['/test-products/statuses'] = fn() => throw new RuntimeException('db down');
$check(!str_contains(PageTabs::html('', '/test-products/pipeline'), '/test-products/statuses') && str_contains(PageTabs::html('', '/test-products/statuses'), 'aria-current="page"'),
    'error while counting : tab hidden ; on its own page the tab stays (active)');
$rp->setValue(null, []);
PageTabs::$pending = [];
$g = PageTabs::forPath('/test-products/statuses', []);
$check($g['key'] === 'new_products' && array_values(array_filter($g['tabs'], fn($t) => $t['active']))[0]['url'] === '/test-products/statuses', 'the screen belongs to the Nowe produkty group');
$pipe = $src('App/Views/product/test_product/pipeline.twig');
$check(str_contains($pipe, '{% if status_pending ?? 0 %}') && str_contains($pipe, '/test-products/statuses') && str_contains($src('App/Controllers/Web/Product/DevProductController.php'), "'status_pending' => \$this->statusStages->pendingCount()"),
    'banner on Etapy while products are pending');
$card = $src('App/Views/product/test_product/tablet.twig');
$check(str_contains($card, 'id="historia-etapu"') && str_contains($card, 'h.legacy_status_name'), 'product card : stage history with the old status');
$mig = $src('migrations/tfb/273_dev_stage_history.sql');
$check(str_contains($mig, 'CREATE TABLE IF NOT EXISTS n_dev_stage_history') && !preg_match('/^\s*(DROP|DELETE|TRUNCATE|UPDATE|ALTER)\b/im', $mig), 'migration 273 : replayable, erases nothing');

$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader(__DIR__ . '/../App/Views'), ['autoescape' => 'html']);
$twig->addExtension(new App\Core\Twig\AppExtension([]));
$bad = [];
foreach (['product/test_product/statuses.twig', 'product/test_product/pipeline.twig', 'product/test_product/tablet.twig'] as $t) {
    try { $twig->compileSource($twig->getLoader()->getSourceContext($t)); } catch (Throwable $e) { $bad[] = $t . ' : ' . $e->getMessage(); }
}
$check($bad === [], 'touched Twig templates compile' . ($bad ? ' — ' . implode(' ; ', $bad) : ''));

// --- Base -------------------------------------------------------------------------------------------------------------
$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "database part SKIPPED ({$e->getMessage()})\n";
    echo $fail ? "\n{$fail} FAILED\n" : "\nALL OK\n";
    exit($fail ? 1 : 0);
}
$db = 'erp_mq_statuts_test';
$pdo->exec("DROP DATABASE IF EXISTS {$db}");
$pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$pdo->exec("USE {$db}");
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('CREATE TABLE test_product (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255), id_status INT NULL, id_type INT NOT NULL DEFAULT 1, id_section INT NULL, id_recipe INT NULL, create_timestamp DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE test_product_status (id INT PRIMARY KEY, name VARCHAR(100))');
$pdo->exec('CREATE TABLE test_product_type (id INT PRIMARY KEY, name VARCHAR(100))');
$pdo->exec('CREATE TABLE test_product_stage (id INT PRIMARY KEY, name VARCHAR(100))');
$pdo->exec('CREATE TABLE test_product_changelog (id INT AUTO_INCREMENT PRIMARY KEY, id_test_product INT, id_stage INT, description TEXT, deadline DATE NULL, create_timestamp DATETIME)');
$pdo->exec('CREATE TABLE user (id INT PRIMARY KEY, displayed_name VARCHAR(100))');
preg_match('/CREATE TABLE `n_dev_product` \(.*?ENGINE=[^;]*;/s', $src('docs/db/n_schema.sql'), $m);
$pdo->exec($m[0]);
foreach ([1, 2] as $run) $pdo->exec($mig);  // rejouable
$pdo->exec("INSERT INTO user VALUES (7, 'Anna K.')");
$pdo->exec("INSERT INTO test_product_status VALUES (1, 'Propozycja'), (2, 'W produkcji'), (3, 'Zakończone'), (4, 'Wstrzymany')");
$pdo->exec("INSERT INTO test_product_type VALUES (1, 'Produkt'), (2, 'Opakowanie')");
$pdo->exec("INSERT INTO test_product_stage VALUES (1, 'Test 2'), (2, 'Zakup próbek')");
$pdo->exec("INSERT INTO test_product (id, name, id_status, id_type) VALUES (1, 'Tarte citron', 2, 1), (2, 'Pain aux figues', 1, 1), (3, 'Cookie praliné', 3, 1),
    (4, 'Brioche chocolat', 4, 2), (5, 'Już z etapem', 1, 1), (6, 'Bez statusu', NULL, 1)");
$pdo->exec("INSERT INTO test_product_changelog (id_test_product, id_stage, description, create_timestamp) VALUES
    (1, 2, 'zakup próbek', '2026-10-03 10:00:00'), (1, 1, 'degustacja OK', '2026-11-12 09:00:00'), (4, NULL, 'brak dostawcy czekolady', '2026-09-02 08:00:00')");
// Pain : wiersz z zapisu notatek (etap domyślny, nigdy nie ustawiony) ; Już z etapem : etap ustawiony.
$pdo->exec("INSERT INTO n_dev_product (id_test_product, notes) VALUES (2, 'mąka figowa')");
$pdo->exec("INSERT INTO n_dev_product (id_test_product, stage, stage_changed_at) VALUES (5, 'test2', '2026-11-01 10:00:00')");

$repo = new DevProductRepository($pdo);
$svc = new S($repo, new TransactionManager($pdo));
$count = fn(string $sql) => (int) $pdo->query($sql)->fetchColumn();

$check($svc->pendingCount() === 4, 'pending : products with an old status and no stage decision (no dev row, or a row whose stage was never set) ; not the ones with a stage, not those without status');
$rows = [];
foreach ($svc->pending() as $r) $rows[(int) $r['id']] = $r;
$check(array_keys($rows) === [4, 3, 2, 1], 'rows sorted by name');
$check($rows[1]['proposed'] === 'launch' && $rows[1]['sure'] && $rows[2]['proposed'] === 'idea' && $rows[2]['sure'] && $rows[3]['proposed'] === 'launched' && $rows[3]['sure']
    && $rows[4]['proposed'] === null && !$rows[4]['sure'] && $rows[4]['maybe_label'] === 'Wstrzymany',
    'proposals : W produkcji → Wprowadzenie, Propozycja → Pomysł, Zakończone → Wprowadzony (checked) ; Wstrzymany → do decyzji');
$check($rows[1]['last_entry_text'] === 'degustacja OK' && $rows[1]['last_entry_stage'] === 'Test 2' && str_starts_with((string) $rows[1]['last_entry_at'], '2026-11-12')
    && $rows[4]['last_entry_stage'] === null && $rows[4]['last_entry_text'] === 'brak dostawcy czekolady' && $rows[3]['last_entry_at'] === null && $rows[4]['type_name'] === 'Opakowanie',
    'last journal entry (date, journal stage, text) ; none → empty');

$html = $twig->load('product/test_product/statuses.twig')->renderBlock('content', ['root' => '', 'rows' => array_values($rows), 'choices' => S::choices(), 'flash' => null]);
$check(substr_count($html, 'name="ids[]"') === 4 && substr_count($html, 'data-row checked') === 3 && str_contains($html, '4 produkty mają tylko stary « Status » bez etapu')
    && str_contains($html, 'value="launch" selected') && str_contains($html, 'może : Wstrzymany') && str_contains($html, '12.11 · Test 2 — degustacja OK'),
    'rendered screen : 4 rows, 3 checked, doubtful one unchecked with its hint, plural, last entry');

$r = $svc->apply(['1', 2, 3, 4, 5, 999, 'x'], [1 => 'launch', 2 => 'idea', 3 => 'launched', 4 => '', 5 => 'test1'], 7);
$check($r === ['applied' => 3, 'skipped' => 3], 'apply : 3 stages written ; no stage chosen, already decided and unknown products skipped');
$dev = $pdo->query('SELECT id_test_product, stage, stage_changed_at, updated_by, notes FROM n_dev_product ORDER BY id_test_product')->fetchAll(PDO::FETCH_UNIQUE);
$check($dev[1]['stage'] === 'launch' && $dev[1]['stage_changed_at'] !== null && (int) $dev[1]['updated_by'] === 7 && $dev[2]['stage'] === 'idea' && $dev[2]['notes'] === 'mąka figowa'
    && $dev[3]['stage'] === 'launched' && $dev[5]['stage'] === 'test2' && !isset($dev[4]),
    'stage written like « Zmień etap » (stage, date, who) ; notes kept ; product already staged untouched');
$check($pdo->query('SELECT GROUP_CONCAT(id_status ORDER BY id) FROM test_product')->fetchColumn() === '2,1,3,4,1' && $count('SELECT COUNT(*) FROM test_product_changelog') === 3,
    'old status and journal kept (nothing erased)');
$h = $pdo->query('SELECT id_test_product, stage, previous_stage, legacy_status_id, legacy_status_name, source, id_user FROM n_dev_stage_history ORDER BY id_test_product')->fetchAll();
$check(count($h) === 3 && $h[0] === ['id_test_product' => 1, 'stage' => 'launch', 'previous_stage' => 'launch', 'legacy_status_id' => 2, 'legacy_status_name' => 'W produkcji', 'source' => 'status', 'id_user' => 7],
    'product history : old status (id and name), stage shown before, who');
$hist = $svc->history(1);
$check(count($hist) === 1 && $hist[0]['stage_label'] === 'Wprowadzenie' && $hist[0]['user_name'] === 'Anna K.' && $hist[0]['legacy_status_name'] === 'W produkcji', 'card history labels');
$check($svc->pendingCount() === 1, 'one product left (the doubtful one)');
$again = $svc->apply([1], [1 => 'test1'], 7);
$check($again === ['applied' => 0, 'skipped' => 1] && $pdo->query('SELECT stage FROM n_dev_product WHERE id_test_product = 1')->fetchColumn() === 'launch',
    'a second submit does not overwrite a stage already decided');
$svc->apply([4], [4 => 'stopped'], 7);
$check($svc->pendingCount() === 0 && $svc->pending() === [], 'all processed : nothing pending (tab and banner disappear)');
$rp->setValue(null, []);
PageTabs::$pending['/test-products/statuses'] = fn() => $svc->pendingCount() > 0;
$check(!str_contains(PageTabs::html('', '/test-products/pipeline'), '/test-products/statuses'), 'tab gone from the Nowe produkty bar');
$html = $twig->load('product/test_product/statuses.twig')->renderBlock('content', ['root' => '', 'rows' => [], 'choices' => S::choices(), 'flash' => ['ok' => true, 'message' => 'Zatwierdzono etapy : 1.']]);
$check(str_contains($html, 'Wszystkie nowe produkty mają etap') && !str_contains($html, 'Zatwierdź etapy') && str_contains($html, 'Zatwierdzono etapy : 1.'), 'screen when done : message and way back');
// Bandeau d'Etapy : le fragment du gabarit, rendu seul (le gabarit complet dépend de la mise en page).
preg_match('/\{# \[460\] C-15.*?\n    \{% endif %\}/s', $pipe, $bm);
$banner = $twig->createTemplate($bm[0] ?? '');
$pipeHtml = fn(int $n) => $banner->render(['root' => '', 'status_pending' => $n]);
$check(str_contains($pipeHtml(14), '14 produktów ma tylko stary « Status »') && str_contains($pipeHtml(3), '3 produkty mają') && !str_contains($pipeHtml(0), '/test-products/statuses'),
    'Etapy banner while pending, gone after');

$pdo->exec("DROP DATABASE {$db}");
echo $fail ? "\n{$fail} FAILED\n" : "\nALL OK\n";
exit($fail ? 1 : 0);
