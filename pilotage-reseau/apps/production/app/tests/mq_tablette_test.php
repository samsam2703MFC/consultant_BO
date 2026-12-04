<?php
/**
 * [461] Maquettes 3 et 4 (tablettes, audit UX B-45 et B-26) :
 *   - B-45 : tablette de groupe /tablet/production — 5 onglets au plus en bas (Mój dzień · Produkcja · Jakość · Receptury ·
 *     Więcej), libellés entiers, sous-onglets Produkcja (produkcja dnia, magazyn grupy, zamówienia grup) et Jakość
 *     (kontrola, reklamacje), feuille Więcej (czas pracy, maszyny, nowe produkty, premia) ; chaque écran garde sa clé ;
 *   - B-26 : réception des livraisons uniquement sur la tablette Przyjęcia ; carte « Dostawy » de la tablette de groupe en
 *     lecture seule (przyjęta HH:MM / oczekiwana …) ; Przyjęcia couvre ce que faisait l'assistant (commandes sans date ou
 *     en avance, waga de la non-conformité).
 * Contrôles statiques, OpenAPI, puis base jetable (erp_mq461_test : tables minimales) pour la liste de Przyjęcia et
 * l'heure de réception lue par la tablette de groupe.
 *
 *   php tests/mq_tablette_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Api\Workshop\OpenApiSpec;
use App\Repositories\Purchasing\ReceivingWizardRepository;
use App\Repositories\Workshop\SupplyRepository;
use App\Services\Purchasing\ReceivingWizardService;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$app = dirname(__DIR__);
$src = fn(string $f) => (string) file_get_contents($app . '/' . $f);
$json = fn(string $f) => json_decode($src($f), true);

// --- B-45 : barre du bas ----------------------------------------------------------------------------------------------
$k = $src('public/assets/js/workshop/kiosk.js');
preg_match('/const NAV = \[(.*?)\];\n/s', $k, $m);
preg_match_all("/\['(\w+)', '[\w-]+', '(\w+)', \[([^\]]*)\]\]/", $m[1] ?? '', $nav, PREG_SET_ORDER);
$check(array_column($nav, 1) === ['day', 'production', 'quality', 'recipes', 'more'], 'bottom bar: Mój dzień · Produkcja · Jakość · Receptury · Więcej (5 at most)');
$groups = [];
foreach ($nav as $n) $groups[$n[1]] = array_map(fn($x) => trim($x, " '"), explode(',', $n[3]));
$check($groups['production'] === ['production', 'stock', 'orders'] && $groups['quality'] === ['quality', 'complaints'] && $groups['more'] === ['clock', 'machines', 'dev', 'bonus'],
    'Produkcja = production + stock + group orders ; Jakość = quality + complaints ; Więcej = clock, machines, new products, bonus');
preg_match('/const SCREENS = \{(.*?)\};/s', $k, $sm);
preg_match_all('/(\w+): \[/', $sm[1] ?? '', $screens);
$all = array_merge(...array_values($groups));
sort($all);
$keys = $screens[1];
sort($keys);
$check($keys === $all && count($all) === 11, 'all 11 former tabs keep a place (none disappears)');
preg_match('/function openTab\(k, message\) \{(.*?)\n    \}/s', $k, $ot);
$missing = array_filter($all, fn($x) => !in_array($x, ['clock', 'production', 'quality'], true) && !str_contains($ot[1] ?? '', "k === '$x'"));
$check(!$missing && str_contains($ot[1] ?? '', "k === 'production'") && str_contains($ot[1] ?? '', "k === 'quality'"), 'openTab still opens every screen key (deep links, reminders, widgets)');
$check(str_contains($k, "const screenShown = (k) =>") && str_contains($k, "(k !== 'machines' || (session && session.machines > 0))") && str_contains($k, "(k !== 'day' || (session && session.hala))")
    && str_contains($k, "filter(n => n[3].length)"), 'a screen with nothing for the group / person is hidden, and an empty bottom tab too');
$check(!str_contains($k, "label + '_short'") && !str_contains($k, "'home_week_short'") && !str_contains($k, 'kiosk-tab-short') && !str_contains($k, 'is-many'), 'no abbreviated label, no two-row bar');
$check(str_contains($k, 'aria-haspopup="true"') && str_contains($k, "aria-controls=\"kiosk-more\"") && str_contains($k, "if (e.key === 'Escape') closeMore(true)"), 'Więcej: sheet announced, closed by Escape');
$check(str_contains($k, "tabs(session.tab || 'clock', true)") && str_contains($k, "bar.dataset.sub !== '1'"), 'detail screens: bottom bar only, no sub-tabs');
$check(str_contains($k, "['production', 'package', 'nav_production'], ['quality', 'shield-check', 'nav_quality'], ['recipes', 'book-open', 'tab_recipes']")
    && !str_contains($k, "['stock', 'warehouse', 'tab_stock'], ['quality'"), 'home bar: Produkcja · Jakość · Receptury (· Premia) · Cały tydzień');
$css = $src('public/assets/css/kiosk.css');
$check(!str_contains($css, 'kiosk-tab-short') && !str_contains($css, 'is-many') && !preg_match('/\.kiosk-tab-label \{[^}]*display: none/', $css)
    && !str_contains($css, '.kiosk-lang-long, .kiosk-tab-label'), 'CSS: labels never hidden or abbreviated');
$px = fn(string $sel) => preg_match('/' . preg_quote($sel, '/') . ' \{[^}]*min-height: (\d+)px/', $css, $mm) ? (int) $mm[1] : 0;
$check($px('.kiosk-tab') >= 44 && $px('.kiosk-subtab') >= 44 && $px('.kiosk-more-item') >= 64, 'touch targets: tab ≥ 44 px, sub-tab ≥ 44 px, Więcej items 64 px');
preg_match_all('/^\.kiosk-(?:subtabs?|more|dv)[^{]*\{[^}]*\}/m', $css, $mine);
$check(count($mine[0]) >= 10 && !preg_grep('/border-left|backdrop-filter/', $mine[0]), 'new sub-tabs, Więcej sheet and delivery cards: no coloured bar, no glass blur');

// --- B-26 : tablette de groupe en lecture seule -----------------------------------------------------------------------
$check(!str_contains($k, 'renderReceive') && !str_contains($k, 'drawReceive') && !str_contains($k, '/kiosk/deliveries/') && !str_contains($k, 'data-receive-order'),
    'group tablet: the 5-step « Przyjęcie dostawy » assistant is gone');
$check(str_contains($k, "t('dv_where')") && str_contains($k, "'dv_received', {time: at(o)}") && str_contains($k, "t('dv_expected', {when: when(o)})"),
    'group tablet: read-only « przyjęta HH:MM » / « oczekiwana … » and the Przyjęcia sentence');
$check(!str_contains($css, 'kiosk-rx-') && str_contains($css, '.kiosk-dv {'), 'CSS: assistant styles removed, read-only delivery cards');

// --- Libellés --------------------------------------------------------------------------------------------------------
foreach (['pl', 'fr'] as $l) {
    $j = $json("public/resources/lang/ui/$l/kiosk.json");
    $need = ['nav_production', 'nav_quality', 'nav_more', 'sub_production', 'sub_stock', 'sub_orders', 'sub_quality', 'sub_complaints', 'tab_day', 'tab_recipes', 'tab_clock', 'tab_machines', 'tab_dev', 'tab_bonus',
        'dv_received', 'dv_partial', 'dv_partial_late', 'dv_late', 'dv_expected', 'dv_undated', 'dv_where'];
    $check(!array_diff($need, array_keys($j)) && !array_filter(array_keys($j), fn($x) => str_starts_with($x, 'rx_') || preg_match('/^tab_\w+_short$|^home_week_short$/', $x)),
        "kiosk.json $l: new labels, no assistant or abbreviated labels");
    $p = $json("public/resources/lang/ui/$l/packing.json");
    $check(!array_diff(['rc_ahead', 'rc_undated', 'rc_sev', 'rc_sev_minor', 'rc_sev_major', 'rc_sev_critical'], array_keys($p)), "packing.json $l: ahead / undated / severity");
}
$check($json('public/resources/lang/ui/pl/kiosk.json')['dv_where'] === 'Przyjęcie robi stanowisko przyjęć (tablet Przyjęcia).' && $json('public/resources/lang/ui/pl/kiosk.json')['nav_more'] === 'Więcej',
    'Polish wording from the mockups');
$check(array_keys($json('public/resources/lang/ui/pl/kiosk.json')) === array_keys($json('public/resources/lang/ui/fr/kiosk.json')), 'kiosk.json: same keys in PL and FR');

// --- B-26 : Przyjęcia couvre l'assistant ------------------------------------------------------------------------------
$pk = $src('public/assets/js/workshop/packing.js');
$check(str_contains($pk, "t('rc_ahead', {date: dm(o.delivery_date)})") && str_contains($pk, "t('rc_undated')") && str_contains($pk, "(planned === 'late' ? 'is-late' : '')"),
    'Przyjęcia: early and undated orders listed, only late ones flagged');
$check(str_contains($pk, 'data-sev="${k}"') && str_contains($pk, '...(d.severity ? {severity: d.severity} : {})'), 'Przyjęcia: NC severity chosen on the tablet (minor / major / critical)');
$check(str_contains($pk, 'data-photo') && str_contains($pk, 'data-f="temp"') && str_contains($pk, 'data-label') && str_contains($pk, 'data-rmissing'), 'Przyjęcia keeps photos, temperature, label reading, « not arrived »');
$check(ReceivingWizardService::severityFor('return', ['package']) === 'major' && ReceivingWizardService::severityFor('accepted', ['temp']) === 'major'
    && ReceivingWizardService::severityFor('accepted', ['qty', 'doc']) === 'minor' && ReceivingWizardService::SEVERITIES === ['minor', 'major', 'critical'], 'default severity unchanged (return / quality / temperature / date → major)');
$svc = $src('App/Services/Purchasing/ReceivingWizardService.php');
$check(str_contains($svc, "'severity' => \$p['severity'],") && str_contains($svc, "!in_array(\$severity, self::SEVERITIES, true)"), 'save(): chosen severity validated, default otherwise');
$check(str_contains($src('App/Controllers/Api/Workshop/ReceivingController.php'), 'overview($day, true)') && str_contains($svc, 'return [\'day\' => $day, \'orders\' => $orders')
    && preg_match('/public function summary\(string \$day\): array\s*\{\s*\$ov = \$this->overview\(\$day\);/', $svc), 'only the tablet asks for early orders ; the office summary (/workshop/receiving) is unchanged');
$spec = OpenApiSpec::build('https://erp.test');
$enc = json_encode($spec, JSON_UNESCAPED_UNICODE);
$check(str_contains($enc, '"planned":{"type":"string","enum":["day","late","ahead","undated"]}') && str_contains($enc, '"severity":{"type":"string","enum":["minor","major","critical"]'),
    'OpenAPI: planned and severity documented');
$check(str_contains($src('App/Core/Routes/Api/WorkshopApiRoutes.php'), "'/kiosk/deliveries/{id:\\d+}/receive'"), 'API kept (no route removed): /kiosk/deliveries/{id}/receive');

// --- Base jetable : liste de Przyjęcia et heure de réception ------------------------------------------------------------
$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "mq_tablette_test: PARTIAL (bez bazy : {$e->getMessage()})\n";
    exit($fail ? 1 : 0);
}
$db = 'erp_mq461_test';
$pdo->exec("DROP DATABASE IF EXISTS {$db}");
$pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$pdo->exec("USE {$db}");
foreach ([
    'CREATE TABLE supplier (id INT PRIMARY KEY, name VARCHAR(100), email VARCHAR(100) NULL, order_lang VARCHAR(5) NULL)',
    'CREATE TABLE n_po (id INT PRIMARY KEY, code VARCHAR(20), status VARCHAR(20), delivery_date DATE NULL, week_start DATE NULL, id_supplier INT)',
    'CREATE TABLE unit (id INT PRIMARY KEY, name VARCHAR(20))',
    'CREATE TABLE raw_material (id INT PRIMARY KEY, name VARCHAR(100), name_fr VARCHAR(100) NULL, id_unit INT NULL)',
    'CREATE TABLE n_po_line (id INT PRIMARY KEY, id_po INT, id_raw_material INT, quantity DECIMAL(14,3))',
    'CREATE TABLE n_po_receipt (id INT AUTO_INCREMENT PRIMARY KEY, id_po_line INT, received_on DATE, quantity DECIMAL(14,3), created_at DATETIME)',
    'CREATE TABLE n_receiving_check (id INT AUTO_INCREMENT PRIMARY KEY, id_po INT, day DATE, lines_ok INT, lines_nc INT, arrived TINYINT, nc_ids TEXT NULL, checked_at DATETIME, id_employee INT NULL, checked_by INT NULL)',
    'CREATE TABLE n_prod_employee (id INT PRIMARY KEY, id_production_employee INT)',
    'CREATE TABLE production_employee (id INT PRIMARY KEY, name VARCHAR(50), surname VARCHAR(50))',
    'CREATE TABLE user (id INT PRIMARY KEY, displayed_name VARCHAR(50) NULL, login VARCHAR(50))',
] as $sql) $pdo->exec($sql);
$day = '2026-12-04';
$pdo->exec("INSERT INTO supplier VALUES (1, 'Laiterie du Val', NULL, 'fr'), (2, 'Moulins Bourgeois', NULL, 'fr')");
$pdo->exec("INSERT INTO unit VALUES (1, 'kg')");
$pdo->exec("INSERT INTO raw_material VALUES (1, 'Masło 82 %', 'Beurre 82 %', 1), (2, 'Mąka T65', 'Farine T65', 1)");
$pdo->exec("INSERT INTO n_po VALUES
    (10, 'PO-10', 'sent', '2026-12-04', '2026-11-30', 1),
    (11, 'PO-11', 'partial', '2026-11-30', '2026-11-30', 1),
    (12, 'PO-12', 'sent', '2026-12-07', '2026-12-07', 2),
    (13, 'PO-13', 'sent', '2026-12-20', '2026-12-14', 2),
    (14, 'PO-14', 'sent', NULL, '2026-11-30', 2),
    (15, 'PO-15', 'draft', NULL, '2026-11-30', 2),
    (16, 'PO-16', 'received', '2026-12-04', '2026-11-30', 2),
    (17, 'PO-17', 'cancelled', '2026-12-05', '2026-11-30', 2)");
$pdo->exec("INSERT INTO n_po_line VALUES (100, 10, 1, 40), (110, 11, 1, 20), (120, 12, 2, 500), (130, 13, 2, 100), (140, 14, 2, 50), (150, 15, 2, 50), (160, 16, 2, 500), (161, 16, 1, 10), (170, 17, 1, 5)");
$pdo->exec("INSERT INTO n_po_receipt (id_po_line, received_on, quantity, created_at) VALUES (110, '2026-12-01', 5, '2026-12-01 09:12:00'),
    (160, '2026-12-04', 300, '2026-12-04 07:20:00'), (160, '2026-12-04', 200, '2026-12-04 07:40:00'), (161, '2026-12-04', 10, '2026-12-04 07:35:00')");

$repo = new ReceivingWizardRepository($pdo);
$ids = fn(array $rows) => array_map(fn($r) => (int) $r['id'], $rows);
$check($ids($repo->orders($day)) === [10, 16, 11], 'Przyjęcia (office / task): due today and late ones only — as before');
$check($ids($repo->orders($day, true)) === [10, 16, 11, 12, 14], 'Przyjęcia tablet: + expected within 7 days and undated open orders (not drafts, cancelled, or > 7 days)');
$svc = (new ReflectionClass(ReceivingWizardService::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(ReceivingWizardService::class, 'repo'))->setValue($svc, $repo);
$ov = $svc->overview($day, true);
$planned = array_column(array_map(fn($o) => [$o['id'], $o['planned']], $ov['orders']), 1, 0);
$check($planned === [10 => 'day', 16 => 'day', 11 => 'late', 12 => 'ahead', 14 => 'undated'] && $ov['stats']['overdue'] === 1 && $ov['stats']['due'] === 2,
    'overview: planned day / late / ahead / undated ; only late ones count as overdue');
$check($svc->overview($day)['stats'] === $ov['stats'], 'day counters unchanged by the early orders');

$supply = new SupplyRepository($pdo);
$rows = $supply->deliveries('2026-11-30', '2026-12-06');
$last = [];
foreach ($rows as $r) $last[(int) $r['id']] = max($last[(int) $r['id']] ?? '', (string) $r['last_at']);
$check(($last[16] ?? null) === '2026-12-04 07:40:00' && ($last[11] ?? null) === '2026-12-01 09:12:00' && ($last[10] ?? null) === '', 'team deliveries: last receipt time per order (przyjęta HH:MM)');
$ts = (new ReflectionClass(App\Services\Workshop\Planning\TeamSheetService::class))->getMethod('deliveries');
$check(str_contains($src('App/Services/Workshop/Planning/TeamSheetService.php'), "'received_at' => null, 'lines' => []") && $ts->isPrivate(), 'team sheet: received_at passed to the group tablet');

$pdo->exec("DROP DATABASE {$db}");
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
