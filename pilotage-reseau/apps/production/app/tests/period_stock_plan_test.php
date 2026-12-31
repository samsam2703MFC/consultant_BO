<?php
declare(strict_types=1);
/*
 * Plan zapasu na okres : liczenie zapasu od końca (PeriodStockPlanner, bez bazy) ; na bazie jednorazowej — baza rok temu
 * (− 52 tygodnie), progresja porównywalnych, nowy sklep (udział z jego zamówień), klient który odszedł i wyłączony, produkt
 * nowy / nieaktywny / « nie mrozić », zamówienie większe od prognozy, założenia ręczne, przyszły sklep, Wielkanoc, błędy
 * dat, zatwierdzenie i ponowne otwarcie, wydruk PDF, adresy i zakładka.
 *
 *   php tests/period_stock_plan_test.php
 *
 * Base : TFB_TEST_DSN (défaut mysql:unix_socket=/run/mysqld/mysqld.sock), TFB_TEST_USER (root), TFB_TEST_PASS (vide). La base
 * erp_stock_plan_test est recréée puis supprimée : tables n_* de docs/db/n_schema.sql, tables de l'ERP réduites aux colonnes lues.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageAccess;
use App\Core\Web\PageTabs;
use App\Exceptions\CustomException;
use App\Services\Forecast\PeriodStockPlanner as Planner;
use App\Services\Forecast\PeriodStockPlanPdf;
use App\Services\Forecast\PeriodStockPlanService;

$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail): void { if (!$ok) { $fail++; echo "FAIL {$msg}\n"; } };
$same = function (mixed $got, mixed $want, string $msg) use ($check): void { $check($got === $want, $msg . ' : jest ' . json_encode($got) . ', ma być ' . json_encode($want)); };
$refused = function (callable $fn, string $msg) use ($check): void {
    try { $fn(); $check(false, $msg . ' (brak wyjątku)'); } catch (CustomException $e) { $check((int) $e->getCode() === 422, $msg . ' (HTTP ' . $e->getCode() . ')'); }
};
/** Bilans każdego tygodnia i zdolność, dla dowolnego wyniku. */
$balance = function (array $cap, array $products, array $r, string $msg) use ($check): void {
    foreach ($cap as $i => $c) {
        $h = 0.0;
        foreach ($products as $id => $p) {
            $o = $r['products'][$id];
            $check($o['stock'][$i] + $o['production'][$i] === $p['demand'][$i] + ($o['stock'][$i + 1] ?? 0), "{$msg} : bilans {$id} / {$i}");
            $check($o['production'][$i] >= 0 && $o['stock'][$i] >= 0, "{$msg} : bez liczb ujemnych {$id} / {$i}");
            $h += $o['production'][$i] * $p['hours'];
        }
        if ($c !== null) $check($h <= $c + $r['weeks'][$i]['missing_hours'] + 1e-6, "{$msg} : godziny tygodnia {$i} w zdolności albo pokazany brak");
    }
};

// --- Bez bazy : zapas od końca -------------------------------------------------------------------------------------
$one = fn(array $d, float $h = 1.0, ?int $max = null, bool $f = true) => ['demand' => $d, 'hours' => $h, 'max_weeks' => $max, 'freezable' => $f];
$p = ['a' => $one([50, 50, 160, 180])];
$r = Planner::plan([100, 100, 100, 100], $p, 0);
$same($r['products']['a']['stock'], [40, 90, 140, 80], 'szczyt : nadwyżka tygodni 3 i 4 zrobiona wcześniej');
$same($r['products']['a']['production'], [100, 100, 100, 100], 'szczyt : produkcja nie przekracza zdolności');
$same(array_sum(array_column($r['weeks'], 'missing_hours')), 0.0, 'szczyt : bez braku godzin');
$balance([100, 100, 100, 100], $p, $r, 'szczyt');
$r = Planner::plan([null, null], ['a' => $one([10, 20])], 0.4);
$same($r['products']['a']['stock'], [4, 8], 'bez zdolności : tylko bufor 2 dni z 5');
$same($r['products']['a']['production'], [14, 12], 'bufor kolejnego tygodnia jest produkowany');
$same(Planner::plan([100, 100, 100], ['a' => $one([0, 0, 300], 1.0, 2)], 0)['products']['a']['stock'], [0, 100, 200], 'DLC 2 tygodnie : dwa tygodnie przed wysyłką');
$p = ['a' => $one([0, 0, 300], 1.0, 1)];
$r = Planner::plan([100, 100, 100], $p, 0);
$same($r['products']['a']['stock'], [0, 0, 200], 'DLC 1 tydzień : najwyżej tydzień wcześniej');
$same($r['weeks'][1]['missing_hours'], 100.0, 'DLC : reszta to brak godzin tygodnia');
$same(Planner::plan([50, 50], ['a' => $one([100, 100], 1.0, 0)], 0.4)['products']['a']['stock'], [0, 0], 'DLC krótsze niż tydzień : bez zapasu i bez bufora');
$balance([100, 100, 100], $p, $r, 'DLC');
$p = ['a' => $one([0, 100]), 'n' => $one([0, 100], 1.0, null, false)];
$r = Planner::plan([200, 100], $p, 0.4);
$same($r['products']['n']['stock'], [0, 0], '« nie mrozić » : nigdy zapasu ani bufora');
$same($r['products']['a']['stock'][1], 100, '« nie mrozić » : przesuwa się drugi produkt');
$balance([200, 100], $p, $r, 'nie mrozić');
// Przesuwamy tylko tyle, ile trzeba : 80 małych produktów, 1 godzina ponad zdolność = 1 karton tygodniowo, nie 80.
$p = [];
for ($j = 0; $j < 80; $j++) $p[$j] = $one([3, 3, 3, 3, 3]);
$r = Planner::plan([239, 239, 239, 239, 239], $p, 0);
$sum = array_fill(0, 5, 0);
foreach ($r['products'] as $o) foreach (array_slice($o['stock'], 0, 5) as $i => $q) $sum[$i] += $q;
$same($sum, [5, 4, 3, 2, 1], 'dużo małych produktów : zapas bez nadmiaru');
// Najpierw produkt, który może czekać : krótka DLC zostaje blisko wysyłki.
$p = ['k' => $one([0, 0, 100], 1.0, 1), 'd' => $one([0, 0, 200])];
$r = Planner::plan([100, 100, 100], $p, 0);
$same(array_sum(array_column($r['weeks'], 'missing_hours')), 0.0, 'krótka i długa DLC : wszystko mieści się w godzinach');
$balance([100, 100, 100], $p, $r, 'krótka i długa DLC');
mt_srand(7);
for ($k = 0; $k < 200; $k++) {
    $cap = $prod = [];
    for ($i = 0; $i < 10; $i++) $cap[] = mt_rand(0, 9) ? (float) mt_rand(20, 200) : null;
    for ($j = 0; $j < 6; $j++) { $d = []; for ($i = 0; $i < 10; $i++) $d[] = mt_rand(0, 60); $prod[$j] = $one($d, mt_rand(1, 30) / 10, mt_rand(0, 2) ? mt_rand(0, 6) : null, mt_rand(0, 4) > 0); }
    $balance($cap, $prod, Planner::plan($cap, $prod, mt_rand(0, 5) / 5), 'losowe ' . $k);
}

// --- Bez bazy : okresy, adres, zakładka ----------------------------------------------------------------------------
$pr = PeriodStockPlanService::presets('2026-08-19');
$same([$pr['december']['from'], $pr['december']['to']], ['2026-12-01', '2026-12-31'], 'grudzień tego roku');
$same([$pr['easter']['from'], $pr['easter']['to']], ['2027-03-15', '2027-03-29'], 'Wielkanoc 28.03.2027 : dwa tygodnie, do poniedziałku');
$same($pr['summer']['from'], '2026-07-01', 'lato : tegoroczne, dopóki trwa');
$same(PeriodStockPlanService::presets('2026-12-01')['december']['from'], '2026-12-01', 'grudzień już zaczęty : nadal ten');
$check(in_array('/production/stock-plan', array_column(PageTabs::GROUPS['production']['tabs'], 0), true), 'zakładka w Produkcji');
$check(PageAccess::keyFor('/production/stock-plan') === 'production', 'prawo « production » jak inne strony');

// --- Baza jednorazowa ----------------------------------------------------------------------------------------------
try {
    $pdo = new PDO((getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "period_stock_plan_test: PARTIAL (bez bazy : {$e->getMessage()}) — część bez bazy " . ($fail ? "{$fail} FAIL" : 'OK') . "\n";
    exit($fail ? 1 : 0);
}
$db = 'erp_stock_plan_test';
$pdo->exec("DROP DATABASE IF EXISTS {$db}");
$pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    $pdo->exec("USE {$db}");
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $schema = (string) file_get_contents(__DIR__ . '/../docs/db/n_schema.sql');
    foreach (['n_prod_item', 'n_prod_param', 'n_prod_product_settings', 'n_prod_employee', 'n_prod_group', 'n_prod_routing_step', 'n_prod_routing_alternative', 'n_prod_workstation'] as $t) {
        if (!preg_match('/CREATE TABLE `' . $t . '` \(.*?\n\)[^;]*;/s', $schema, $m)) throw new RuntimeException("brak {$t} w n_schema.sql");
        $pdo->exec(preg_replace('/,\n  CONSTRAINT [^\n]*FOREIGN KEY[^\n]*?(?=,?\n)/', '', $m[0]) ?: $m[0]);
    }
    foreach ([
        'user (id INT PRIMARY KEY, login VARCHAR(50), displayed_name VARCHAR(100))',
        'customer (id INT PRIMARY KEY, company VARCHAR(100), name VARCHAR(50), surname VARCHAR(50), franchisee_uid VARCHAR(64), franchise_network_id INT)',
        'customer_order (id INT AUTO_INCREMENT PRIMARY KEY, id_customer INT, expected_shipping_date DATETIME, status INT, is_freebie TINYINT, id_wdt INT NULL)',
        'customer_order_product (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, id_product INT, quantity_carton INT)',
        'final_product (id INT PRIMARY KEY, name VARCHAR(100), ppc INT, cpp INT, cpl INT, lpp INT, active TINYINT, id_section INT, pre_calculated_raw_price_per_carton DECIMAL(10,4), id_category INT, id_recipe INT, shelf_life INT)',
        'category_product (id INT PRIMARY KEY, name VARCHAR(50))', 'product_recipe (id INT PRIMARY KEY, name VARCHAR(50))',
        'carton_stock (id INT AUTO_INCREMENT PRIMARY KEY, id_product INT, status INT)',
    ] as $t) $pdo->exec('CREATE TABLE ' . $t);
    $migrate = function (string $file, string $only = '') use ($pdo): void {
        $sql = preg_replace('/^--.*$/m', '', (string) file_get_contents(glob(__DIR__ . '/../migrations/tfb/' . $file)[0]));
        foreach (array_filter(array_map('trim', preg_split('/;\s*\n/', $sql . "\n"))) as $st) if (str_starts_with($st, $only)) $pdo->exec($st);
    };
    $migrate('136_stock_periods.sql', 'CREATE TABLE');
    foreach ([1, 2] as $pass) $migrate('283_stock_plan.sql');
    $pdo->exec('CREATE TABLE n_forecast_client_excluded (client_id INT PRIMARY KEY, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, created_by INT)');
    $same((int) $pdo->query("SELECT COUNT(*) FROM n_prod_param WHERE code LIKE 'stock_plan.%'")->fetchColumn(), 4, 'migracja 283 : cztery parametry, dwa razy bez skutku');

    $pdo->exec("INSERT INTO user VALUES (9, 'kier', 'Kierownik Testowy')");
    $pdo->exec("INSERT INTO customer VALUES (1, 'Sklep Jeden', '', '', 'u1', NULL), (2, 'Sklep Dwa', '', '', '', 3), (3, 'Sklep Nowy', '', '', 'u3', NULL),
        (4, 'Klient Odszedł', '', '', NULL, NULL), (5, 'Klient Wyłączony', '', '', NULL, NULL), (6, 'Hurt', '', '', NULL, NULL)");
    $pdo->exec("INSERT INTO final_product (id, name, ppc, cpp, cpl, lpp, active, id_section, pre_calculated_raw_price_per_carton, id_category, id_recipe, shelf_life) VALUES
        (1, 'Croissant', 50, 40, 8, 5, 1, 1, 10, NULL, NULL, 120), (2, 'Świeży', 10, 20, 4, 5, 1, 1, 10, NULL, NULL, 5), (3, 'Nowość', 10, 1, 1, 1, 1, 1, 10, NULL, NULL, NULL),
        (4, 'Wycofany', 10, 20, 4, 5, 0, 1, 10, NULL, NULL, 90)");
    $pdo->exec("INSERT INTO n_prod_item (id, item_type, id_final_product) VALUES (11, 'product', 1), (12, 'product', 2)");
    $pdo->exec("INSERT INTO n_prod_product_settings (id_item, never_frozen, batch_multiple, batch_people, batch_minutes) VALUES (11, 0, 100, 1, 60), (12, 1, 100, 1, 60)");
    $pdo->exec('INSERT INTO n_forecast_client_excluded (client_id, created_by) VALUES (5, 9)');
    for ($i = 0; $i < 30; $i++) $pdo->exec('INSERT INTO carton_stock (id_product, status) VALUES (1, 1)');
    for ($i = 0; $i < 40; $i++) $pdo->exec('INSERT INTO carton_stock (id_product, status) VALUES (4, 2)');

    $ins = $pdo->prepare('INSERT INTO customer_order (id_customer, expected_shipping_date, status, is_freebie) VALUES (?, ?, 6, ?)');
    $line = $pdo->prepare('INSERT INTO customer_order_product (id_order, id_product, quantity_carton) VALUES (?, ?, ?)');
    $order = function (?int $c, string $d, int $p, int $q, int $free = 0) use ($pdo, $ins, $line): void {
        if ($q <= 0) return;
        $ins->execute([$c, $d . ' 08:00:00', $free]);
        $line->execute([(int) $pdo->lastInsertId(), $p, $q]);
    };
    // Wtorki od stycznia 2025 do 11.08.2026 ; dziś środa 19.08.2026.
    for ($d = new DateTimeImmutable('2025-01-07'); $d <= new DateTimeImmutable('2026-08-11'); $d = $d->modify('+7 days')) {
        $s = $d->format('Y-m-d');
        $dec = $s >= '2025-12-02' && $s <= '2025-12-30';
        $nov = $s >= '2025-11-04' && $s <= '2025-11-25';
        $now = $s >= '2026-06-16';
        foreach ([1, 2] as $c) $order($c, $s, 1, $now ? 12 : ($dec ? 40 : ($nov ? 20 : 10)));
        $order(6, $s, 1, $now ? 36 : ($dec ? 60 : 30));
        $order(6, $s, 2, $now ? 6 : 5);
        if ($s < '2026-03-01') $order(4, $s, 1, 10);
        $order(5, $s, 1, 500);
        if ($s >= '2026-06-02') $order(3, $s, 1, 6);
        if ($s >= '2026-07-07') $order(null, $s, 3, 4);
        if ($dec) $order(6, $s, 4, 5);
        $order(1, $s, 1, 99, 1);
    }
    $order(6, '2026-12-08', 1, 300);

    // Nowy kontener po zmianie parametru : ParamRepository pamięta odczytane wartości.
    $service = function () use ($pdo): PeriodStockPlanService {
        $b = new DI\ContainerBuilder();
        $b->addDefinitions([PDO::class => $pdo]);
        return $b->build()->get(PeriodStockPlanService::class);
    };
    $today = '2026-08-19';
    $param = fn(string $c, string $v) => $pdo->prepare("REPLACE INTO n_prod_param (code, value, default_value, value_type, description_pl, description_fr) VALUES (?, ?, ?, 'string', '', '')")->execute([$c, $v, $v]);
    $param('forecast.capacity_hours', '5000');
    $svc = $service();

    $P = $svc->page([], $today);
    $same([$P['period']['from'], $P['period']['build_from'], $P['period']['base_from'], $P['period']['base_to']], ['2026-12-01', '2026-11-02', '2025-12-02', '2026-01-01'], 'domyślnie grudzień, te same dni tygodnia rok temu');
    $same([$P['count'], count($P['weeks'])], [9, 10], '9 tygodni i poniedziałek po okresie');
    $same([$P['growth']['value'], $P['growth']['clients'], $P['growth']['weeks']], [20.0, 3, 8], 'progresja porównywalnych : + 20 %, bez nowego, bez wyłączonego i bez gratisów');
    $same(array_map(fn($s) => [$s['id'], $s['auto'], (float) $s['share']], $P['new_shops']), [[3, 50.0, 50.0]], 'nowy sklep : 6 kartonów wobec 12 średniego sklepu sieci');
    $same(array_column($P['lost'], 'name'), ['Klient Odszedł'], 'klient bez zamówień od 8 tygodni pominięty');
    $same([$P['stores']['count'], $P['stores']['network']], [2, true], 'średni sklep : tylko sieć');
    $by = array_column($P['products'], null, 'product_id');
    $W = $P['weeks'];
    $dem = array_column(array_slice($W, 0, 9), 'demand');
    // Croissant : listopad (20+20+30)×1,2 + 20×0,5×1,2 = 96 ; grudzień (40+40+60)×1,2 + 40×0,5×1,2 = 192 ; + świeży 6 ; + nowość 5 / 8.
    $same($dem, [107, 107, 107, 107, 206, 314, 206, 206, 206], 'wysyłki tygodni : N-1 × progresja + nowy sklep + nowość, zamówienie 300 zamiast 192');
    $same([$W[4]['n1'], $W[4]['growth'], $W[4]['new'], $W[4]['orders']], [145, 29, 32, 0], 'rozkład tygodnia 30.11');
    $same($W[5]['orders'], 108, 'zamówienia ponad prognozę');
    $same([$by[1]['n1'], $by[1]['forecast']], [700, 4 * 192 + 300], 'croissant : N-1 i prognoza okresu');
    $same([$by[2]['never_frozen'], array_sum($by[2]['stock'])], [true, 0], '« nie mrozić » : zero w zamrażarce');
    $same([$by[3]['is_new'], $by[3]['cpp'], $by[3]['max_weeks']], [true, null, null], 'nowość : bez kart./pal. (1×1) i bez DLC');
    $same($by[1]['max_weeks'], 8, 'DLC 120 dni × 50 % = 8 tygodni');
    $same(array_column($P['withdrawn'], 'cartons', 'name'), ['Wycofany' => 25], 'nieaktywny : pominięty i pokazany');
    $same($by[1]['stock'][4], 77, 'duża zdolność : zapas = bufor 2 dni (192 × 0,4)');
    $same($by[1]['now'], 30, 'stan dziś');
    $same($P['totals']['other_pallets'], 2.0, 'inne produkty w zamrażarce : 40 kartonów / 20');
    $same(count(array_filter($P['decisions'], fn($d) => $d['title'] === 'Zamrażarka')), 1, 'brak liczby miejsc : pokazane');
    $same(array_column($W, 'off')[1][0]['date'] ?? null, '2026-11-11', 'święto 11.11 odejmuje dzień');

    // Zdolność w szczycie : Croissant 50 szt. / partia 100 szt. 1 h = 0,5 h na karton.
    $C = $svc->page(['from' => '2026-12-01', 'to' => '2026-12-31', 'hyp' => ['capacity_hours' => '80']], $today);
    $cap = array_slice($C['weeks'], 0, 9);
    $check(max(array_column($cap, 'stock')) > 150 && $C['totals']['missing_hours'] === 0.0, 'mała zdolność : zapas rośnie przed szczytem, bez braku godzin');
    foreach ($cap as $i => $w) $check($w['hours'] <= $w['capacity_hours'] + 0.06, "godziny tygodnia {$i} ≤ zdolność ({$w['hours']} / {$w['capacity_hours']})");
    foreach ($cap as $i => $w) $same($w['stock'] + $w['production'] - $w['demand'], $C['weeks'][$i + 1]['stock'], "bilans tygodnia {$i}");
    $check($C['capacity']['manual'], 'zdolność wpisana ręcznie');
    $N = $svc->page(['from' => '2026-12-01', 'to' => '2026-12-31', 'hyp' => ['capacity_hours' => 20]], $today);
    $check($N['totals']['missing_hours'] > 0 && $N['decisions'][0]['level'] === 'bad' && in_array('capacity', array_column($N['weeks'], 'state'), true), 'za mało godzin : brak pokazany');

    // Założenia ręczne, przyszły sklep, produkt wyłączony, miejsca.
    $param('stock.freezer_pallet_places', '3');
    $svc = $service();
    $hyp = ['growth' => '10,0', 'shares' => ['3' => '100'], 'future' => [['name' => 'Sklep Przyszły', 'opening' => '2026-12-16', 'share' => '50']], 'excluded' => [2], 'buffer_days' => 0];
    $M = $svc->page(['from' => '2026-12-01', 'to' => '2026-12-31', 'hyp' => $hyp], $today);
    $m = array_column($M['products'], null, 'product_id');
    $same([$M['weeks'][4]['demand'] - 8, $M['weeks'][7]['demand'] - 8], [198, 220], '140×1,1 + 40×1,1 ; od otwarcia + 40×0,5×1,1');
    $same($M['weeks'][6]['demand'] - 8, (int) round(154 + 44 + 22 * 0.6), 'tydzień otwarcia (środa) : 3 dni z 5');
    $check(!isset($m[2]) && $M['excluded'][0]['id'] === 2, 'produkt wyłączony z planu');
    $same($M['weeks'][4]['state'], 'ok', 'bez bufora mieści się w 3 paletach');
    $same($svc->page(['from' => '2026-12-01', 'to' => '2026-12-31', 'hyp' => []], $today)['weeks'][5]['state'], 'freezer', 'bufor 120 kart. + 2 palety innych > 3 miejsca');

    // Wielkanoc : od Wielkanocy do Wielkanocy (5.04.2026 → 28.03.2027 = 357 dni).
    $E = $svc->page(['from' => '2027-03-15', 'to' => '2027-03-29'], $today);
    $same([$E['period']['base_from'], $E['period']['base_to'], $E['period']['easter']], ['2026-03-23', '2026-04-06', '2027-03-28'], 'Wielkanoc wyrównana do Wielkanocy');

    // Błędy dat i założeń.
    $refused(fn() => $svc->compute(['from' => '2026-12-31', 'to' => '2026-12-01'], $today), 'koniec przed początkiem');
    $refused(fn() => $svc->compute(['from' => '2026-06-01', 'to' => '2026-06-30'], $today), 'okres miniony');
    $refused(fn() => $svc->compute(['from' => '2027-12-01', 'to' => '2027-12-31'], $today), 'baza jeszcze w przyszłości');
    $refused(fn() => $svc->compute(['from' => '2026-12-01', 'to' => '2026-12-31', 'build_from' => '2026-12-14'], $today), 'budowanie po początku okresu');
    $refused(fn() => $svc->compute(['from' => '2026-13-01', 'to' => '2026-12-31'], $today), 'zła data');
    $refused(fn() => $svc->compute(['from' => '2026-12-01', 'to' => '2026-12-31', 'hyp' => ['growth' => 'abc']], $today), 'progresja nie liczba');
    $refused(fn() => $svc->compute(['from' => '2026-12-01', 'to' => '2026-12-31', 'hyp' => ['future' => [['name' => 'X', 'opening' => '']]]], $today), 'przyszły sklep bez daty');
    $Y = $svc->page(['from' => '2027-12-01', 'to' => '2027-12-31', 'hyp' => ['base_from' => '2025-12-02'], 'build_from' => '2027-11-01'], $today);
    $check($Y['period']['base_manual'] && $Y['period']['base_from'] === '2025-12-03' && $Y['totals']['n1'] === 580, 'rok bazowy ręczny : dwa lata wcześniej, wyrównany do dnia tygodnia (środa → środa, 4 wtorki)');

    // Zatwierdzenie : jedno na okres, założenia wracają przy otwarciu, zmiana liczb widoczna.
    $A = $svc->approve(['from' => '2026-12-01', 'to' => '2026-12-31', 'build_from' => '2026-10-26', 'hyp' => $hyp], 9, $today, strtotime('2026-08-19 10:00:00'));
    $svc->approve(['from' => '2026-12-01', 'to' => '2026-12-31', 'build_from' => '2026-10-26', 'hyp' => $hyp], 9, $today);
    $same((int) $pdo->query('SELECT COUNT(*) FROM n_stock_plan')->fetchColumn(), 1, 'jedno zatwierdzenie na okres');
    $same([$A['approval']['by'], $A['approval']['changed']], ['Kierownik Testowy', false], 'zatwierdzony przez, bez zmian');
    $O = $svc->page([], $today);
    $same([(float) $O['hyp']['growth'], $O['period']['build_from'], $O['hyp']['future'][0]['name'] ?? null, $O['totals']['forecast']], [10.0, '2026-10-26', 'Sklep Przyszły', $M['totals']['forecast']], 'ponowne otwarcie : założenia zatwierdzone');
    $check($svc->page(['from' => '2026-12-01', 'to' => '2026-12-31', 'hyp' => []], $today)['approval']['changed'], 'inne założenia : liczby inne niż zatwierdzone');
    $order(6, '2026-12-22', 1, 900);
    $check($svc->page([], $today)['approval']['changed'], 'nowe zamówienie : liczby inne niż zatwierdzone');

    $check(!$svc->page(['from' => '2026-12-01', 'to' => '2026-12-31', 'build_from' => '2026-10-26', 'hyp' => $hyp], $today)['approval']['changed_hyp'], 'te same założenia : bez ostrzeżenia');
    $check($svc->page(['from' => '2026-12-01', 'to' => '2026-12-31', 'build_from' => '2026-10-26', 'hyp' => ['capacity_hours' => 900] + $hyp], $today)['approval']['changed_hyp'], 'inna zdolność : założenia inne niż zatwierdzone');
    $K = $svc->page(['from' => '2026-12-01', 'to' => '2026-12-31', 'keep' => 1, 'hyp' => ['growth' => 77]], $today);
    $same((float) $K['hyp']['growth'], 10.0, 'zmiana dat na okres zatwierdzony : założenia zatwierdzone');
    $K = $svc->page(['from' => '2026-12-01', 'to' => '2026-12-30', 'keep' => 1, 'hyp' => ['growth' => 77]], $today);
    $same((float) $K['hyp']['growth'], 77.0, 'zmiana dat na inny okres : założenia zostają');
    // Okres trwa : tylko pozostałe tygodnie, ponowne liczenie działa, zatwierdzony plan nietykalny.
    $T = $svc->page(['from' => '2026-12-01', 'to' => '2026-12-31', 'build_from' => '2026-12-14', 'hyp' => []], '2026-12-14');
    $check($T['period']['started'] && $T['period']['build_from'] === '2026-12-14' && !$T['approval']['changed'], 'okres trwa : liczy od bieżącego tygodnia, bez fałszywej zmiany');
    $refused(fn() => $svc->approve(['from' => '2026-12-01', 'to' => '2026-12-31', 'hyp' => []], 9, '2026-12-14'), 'okres trwa : bez ponownego zatwierdzenia');
    $same($svc->page(['from' => '2026-12-01', 'to' => '2026-12-31', 'hyp' => []], '2026-12-16')['period']['build_from'], '2026-12-21', 'środa : plan od następnego poniedziałku');
    $same([count($svc->page([], '2026-12-16')['recent']), count($svc->page(['from' => '2027-02-01', 'to' => '2027-02-26'], '2027-01-04')['recent'])], [1, 0], 'zatwierdzone : tylko okresy, które się nie skończyły');
    // Karta bez kartonów na paletę : nie liczy się jako 1 karton = 1 paleta.
    $pdo->exec("INSERT INTO final_product (id, name, ppc, cpp, cpl, lpp, active, id_section, pre_calculated_raw_price_per_carton) VALUES (7, 'Bez palety', 10, 1, 1, 1, 1, 1, 10)");
    for ($i = 0; $i < 150; $i++) $pdo->exec('INSERT INTO carton_stock (id_product, status) VALUES (7, 1)');
    $same($svc->page(['from' => '2026-12-01', 'to' => '2026-12-31', 'hyp' => []], $today)['totals']['other_pallets'], 2.0, 'inne produkty : nieznana paleta pominięta');

    // --- Osobne historie zamówień : co tydzień we wtorek, od–do (włącznie). dziś środa 14.10.2026, plan na grudzień 2026.
    $param('forecast.capacity_hours', '50000');
    $scene = function (array $lines, array $input = [], string $now = '2026-10-14') use ($pdo, $order, $service): array {
        $pdo->exec('TRUNCATE customer_order_product'); $pdo->exec('TRUNCATE customer_order');
        foreach ($lines as [$c, $pid, $q, $from, $to]) for ($d = new DateTimeImmutable($from); $d->format('Y-m-d') <= $to; $d = $d->modify('+7 days')) $order($c, $d->format('Y-m-d'), $pid, $q);
        return $service()->page($input + ['from' => '2026-12-01', 'to' => '2026-12-31', 'hyp' => []], $now);
    };
    $week = fn(array $p): array => array_values(array_unique(array_column(array_slice($p['weeks'], 0, $p['count']), 'demand')));
    [$a, $z] = ['2025-01-07', '2026-10-13'];
    $S = $scene([[1, 1, 100, $a, '2026-06-02'], [1, 1, 60, '2026-06-09', $z], [1, 3, 40, '2026-06-09', $z]]);
    $same($week($S), [100], 'nowy produkt zabiera sprzedaż staremu : razem bez zmian');
    $S = $scene([[1, 1, 100, $a, $z], [1, 3, 50, '2026-06-09', $z]]);
    $same([$S['growth']['value'], $week($S)], [0.0, [150]], 'nowy produkt dochodzi : nie jest progresją i nie liczy się dwa razy');
    $S = $scene([[1, 1, 50, $a, $z], [1, 4, 50, $a, '2026-06-02']]);
    $same($week($S), [50], 'wycofany produkt : nie obniża progresji pozostałych');
    $S = $scene([[1, 1, 100, $a, $z], [1, 3, 80, '2025-10-21', $z]]);
    $same([$S['growth']['value'], $week($S)], [0.0, [180]], 'produkt wprowadzony tuż przed bazą : w bazie, nie w progresji');
    $S = $scene([[1, 1, 100, $a, $z], [1, 3, 80, '2026-01-13', $z]]);
    $same($week($S), [180], 'produkt wprowadzony pod koniec bazy : średnia tam, gdzie bazy jeszcze nie było');
    // Sklep wpisany ręcznie, który już zamawia : liczony raz.
    $f = fn(string $d) => ['hyp' => ['future' => [['name' => 'Sklep 2', 'opening' => $d, 'share' => '80']]]];
    $S = $scene([[1, 1, 100, $a, '2026-11-17'], [3, 1, 80, '2026-11-03', '2026-11-17']], $f('2026-11-02'), '2026-11-18');
    $same([$week($S), (array) $S['matched']], [[180], [0 => 'Sklep Nowy']], 'przyszły sklep już otwarty : raz, z ostrzeżeniem');
    $same($week($scene([[1, 1, 100, $a, '2026-11-17']], $f('2026-11-02'), '2026-11-18')), [180], 'otwarcie opóźnione : wpis ręczny nadal liczony');
    // Klienci bez zamówień : zamknięty, sezonowy pierwszy raz, otwarty w grudniu i zamknięty.
    $S = $scene([[1, 1, 100, $a, '2026-09-08'], [2, 1, 100, '2025-10-14', '2026-04-28']], [], '2026-09-09');
    $same([$week($S), array_column($S['lost'], 'id')], [[100], [2]], 'otwarty po oknie porównania i zamknięty : odszedł');
    $S = $scene([[1, 1, 100, $a, $z], [6, 1, 200, '2025-12-02', '2025-12-30']]);
    $same([$S['weeks'][4]['demand'], array_column($S['season'], 'id'), $S['new_shops']], [300, [6], []], 'pierwszy sezon rok temu : liczony, do potwierdzenia');
    $S = $scene([[1, 1, 100, $a, $z], [2, 1, 100, '2025-12-02', '2026-04-28']]);
    $same([$week($S), array_column($S['lost'], 'id')], [[100], [2]], 'otwarty w grudniu i zamknięty w kwietniu : odszedł');
    // Baza z tego samego roku : progresja już w niej jest.
    $S = $scene([[1, 1, 100, $a, '2025-12-30'], [1, 1, 150, '2026-01-06', '2026-11-24']], ['hyp' => ['base_from' => '2026-10-20'], 'build_from' => '2026-11-30'], '2026-11-25');
    $same([$S['period']['same_year'], $week($S)], [true, [150]], 'baza z tego samego roku : bez drugiej progresji');
    // Wielkanoc tylko w bazie (5.04.2026) albo tuż przed okresem (28.03.2027) : szczyt w tygodniu przed Wielkanocą, nie po niej.
    $e = [[1, 1, 100, $a, '2027-02-09'], [1, 1, 200, '2026-03-31', '2026-03-31'], [1, 1, 200, '2025-04-15', '2025-04-15']];
    $S = $scene($e, ['from' => '2027-04-01', 'to' => '2027-04-30'], '2027-02-10');
    $same(array_column(array_slice($S['weeks'], 0, $S['count']), 'demand', 'week_start')['2027-03-22'] ?? null, 300, 'Wielkanoc przed okresem : szczyt 22.03');
    $same(array_column($S['weeks'], 'demand', 'week_start')['2027-03-29'], 100, 'Wielkanoc przed okresem : 29.03 już zwykły tydzień');
    $S = $scene($e, ['from' => '2026-07-01', 'to' => '2026-08-31'], '2026-04-13');
    $same($S['growth']['value'], 0.0, 'Wielkanoc w ostatnich tygodniach : nie jest progresją');

    // Pusta baza zamówień : plan pusty, bez błędu ; nie da się zatwierdzić.
    $pdf = (new PeriodStockPlanPdf())->render($O);
    $check(str_starts_with($pdf['file_string'], '%PDF') && strlen($pdf['file_string']) > 5000, 'wydruk PDF');
    if ($out = getenv('STOCK_PLAN_OUT')) { file_put_contents($out . '/plan.pdf', $pdf['file_string']); file_put_contents($out . '/boot.json', json_encode($O, JSON_UNESCAPED_UNICODE)); }
    $pdo->exec('TRUNCATE customer_order_product');
    $V = $svc->page(['from' => '2026-12-01', 'to' => '2026-12-31', 'hyp' => []], $today);
    $same([$V['products'], $V['totals']['forecast'], $V['growth']['value']], [[], 0, null], 'bez historii : pusty plan');
    $refused(fn() => $svc->approve(['from' => '2026-12-01', 'to' => '2026-12-31'], 9, $today), 'pustego planu nie można zatwierdzić');
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS {$db}");
}
echo $fail ? "period_stock_plan_test: {$fail} FAIL\n" : "period_stock_plan_test: OK\n";
exit($fail ? 1 : 0);
