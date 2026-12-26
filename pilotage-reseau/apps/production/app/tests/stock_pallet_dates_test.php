<?php
/**
 * Stany i palety › Daty palet : liste des palettes (client, jour d'expédition modifiable, composition au clic).
 * 1. Règle du nouveau jour (d'aujourd'hui à +90 j, format AAAA-MM-JJ).
 * 2. Route, droit, onglet, seules les palettes prêtes changent, journal n_pallet_date_change.
 * 3. Rendu de l'onglet (liste, cases, champs date, composition à droite).
 * 4. Avec une base (TFB_TEST_DSN, défaut socket MariaDB local) : changement réel — prête changée et journalisée,
 *    en préparation, partie et déjà au jour ignorées. Base erp_pallet_dates_test recréée puis supprimée ; sans base : SKIPPED.
 *
 *   php tests/stock_pallet_dates_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageAccess;
use App\Repositories\Logistics\StockPalletRepository;
use App\Services\Logistics\StockPalletService as S;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$root = dirname(__DIR__);
$src = fn(string $f) => (string) file_get_contents($root . '/' . $f);

// 1. Nouveau jour.
$today = new DateTimeImmutable('2026-12-26 15:30');
$check(S::dateError('2026-12-26', $today) === null && S::dateError('2027-03-26', $today) === null, 'aujourd’hui et +90 jours acceptés');
$check(S::dateError('2026-12-25', $today) === 'Data wysyłki nie może być w przeszłości.', 'hier refusé');
$check(S::dateError('2027-03-27', $today) === 'Najwyżej 90 dni naprzód.', '+91 jours refusé');
foreach (['', '26.12.2026', '2026-02-30', '2026-13-01', '2026-12-26 10:00', "2026-12-26'"] as $bad) {
    $check(S::dateError($bad, $today) === 'Podaj datę (RRRR-MM-DD).', 'format refusé : « ' . $bad . ' »');
}

// 1b. Tri de la liste : par jour puis client, par client puis jour, sens inversé sur la première clé.
$c = fn(int $id, string $day, string $cust) => ['id' => $id, 'delivery_date' => $day, 'customer' => $cust];
$list = [$c(1, '2026-12-29', 'beta'), $c(2, '2026-12-28', 'Zeta'), $c(3, '2026-12-28', 'Alfa'), $c(4, '2026-12-29', 'Alfa'), $c(5, '2026-12-28', 'alfa')];
$check(array_column(S::sortReady($list, 'date'), 'id') === [3, 5, 2, 4, 1], 'tri par jour, puis client, puis numéro');
$check(array_column(S::sortReady($list, 'client'), 'id') === [3, 5, 4, 1, 2], 'tri par client (sans majuscules), puis jour');
$check(array_column(S::sortReady($list, 'date', true), 'id') === [4, 1, 3, 5, 2], 'jour décroissant, clients toujours A→Z');
$check(array_column(S::sortReady($list, 'client', true), 'id') === [2, 1, 3, 5, 4], 'client Z→A, jours toujours croissants');

// 2. Route, droit, onglet, règles d'écriture.
$routes = $src('App/Core/Routes/Logistics/LogisticsRoutes.php');
$check(str_contains($routes, "addRoute('POST', '/ajax/logistics/stock/pallets/date'") && str_contains($routes, "'method' => 'changeDate'"), 'route POST /ajax/logistics/stock/pallets/date');
$check(PageAccess::keyFor('/ajax/logistics/stock/pallets/date') === 'stock_pallets', 'même droit que Stany i palety');
$ctl = $src('App/Controllers/Web/Logistics/StockPalletController.php');
$check(str_contains($ctl, "'general', 'dates']") && str_contains($ctl, 'function changeDate'), 'onglet dates accepté, action changeDate');
$repo = $src('App/Repositories/Logistics/StockPalletRepository.php');
$check(str_contains($repo, 'AND status = 2 FOR UPDATE') && str_contains($repo, "SET delivery_date = ?, last_update_date = NOW() WHERE id_palet = ? AND status = 2")
    && str_contains($repo, 'INSERT INTO n_pallet_date_change'), 'seules les palettes prêtes changent, verrou, journal');
$check(is_file($root . '/migrations/tfb/279_pallet_date_change.sql') && str_contains($src('migrations/tfb/279_pallet_date_change.sql'), 'CREATE TABLE IF NOT EXISTS n_pallet_date_change'), 'migration du journal');
$view = $src('App/Views/logistics/stock_pallets.twig');
$check(str_contains($view, "'Daty palet'") && str_contains($view, "include 'logistics/_stock_pallet_detail.twig'") && substr_count($view, "include 'logistics/_stock_pallet_detail.twig'") === 2, 'onglet Daty palet, composition partagée');

// 3. Rendu de l'onglet.
$twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader($root . '/App/Views'), ['autoescape' => 'html']);
$twig->registerUndefinedFunctionCallback(static fn(string $n) => new \Twig\TwigFunction($n, static fn() => ''));
$twig->registerUndefinedFilterCallback(static fn(string $n) => new \Twig\TwigFilter($n, static fn($v) => $v));
$p = fn(int $id, int $status, string $day, string $cust, array $orders) => ['id' => $id, 'code' => 'P-' . $id, 'status' => $status, 'state' => $status === 2 ? 'gotowa' : 'w budowie',
    'delivery_date' => $day, 'id_customer' => 1, 'customer' => $cust, 'cartons' => 12, 'products' => 2, 'orders' => $orders, 'first_at' => null, 'last_at' => null];
$detail = $p(20, 2, '2026-12-28', 'Klient <A>', [71]) + ['lines' => [['id_product' => 9, 'name' => 'Croissant 60 g', 'cartons' => 12, 'made_on' => '2026-12-22', 'expires' => '2027-03-01']],
    'layers' => [['name' => 'Croissant 60 g', 'cartons' => 12, 'pct' => 100.0]], 'vehicle' => 'WGM TEST1', 'steps' => [['label' => 'zaczęta', 'at' => null]]];
$data = ['tab' => 'dates', 'sort' => 'date', 'dir' => 'asc', 'today' => '2026-12-26', 'max_date' => '2027-03-26', 'q' => '', 'root' => '/erp', 'ready' => [$p(20, 2, '2026-12-28', 'Klient <A>', [71]), $p(21, 2, '2026-12-24', 'Klient B', [])],
    'building' => [$p(22, 1, '2026-12-26', 'Klient C', [])], 'ready_cartons' => 24, 'building_cartons' => 12, 'pallet' => $detail, 'trace' => null,
    'groups' => [], 'in_store' => 0, 'products' => 0, 'expiring' => [], 'expiry_days' => 30, 'shipped' => ['total' => 0, 'days' => [], 'since' => '2026-11-26', 'customers' => 0, 'more' => 0]];
$html = $twig->render('logistics/stock_pallets.twig', $data);
$check(str_contains($html, 'id="spDates"') && substr_count($html, '" data-sp-date aria-label') === 2 && substr_count($html, 'data-sp-pick value=') === 2, 'liste : un champ date et une case par palette prête');
$check(str_contains($html, 'value="2026-12-28" data-old="2026-12-28" min="2026-12-26" max="2027-03-26"'), 'champ date : valeur, bornes aujourd’hui → +90 j');
$check(str_contains($html, 'dzień minął') && str_contains($html, '>brak zamówienia</span>'), 'palette au jour passé et sans commande signalées');
$check(str_contains($html, 'W budowie — na tablecie pakowania') && !str_contains($html, 'aria-label="Zaznacz P-22"'), 'palette en préparation listée sans case ni champ');
$check(str_contains($html, 'Skład palety P-20') && str_contains($html, 'Croissant 60 g') && str_contains($html, 'sp-drow is-sel'), 'composition de la palette choisie à droite, ligne marquée');
$check(str_contains($html, 'Klient &lt;A&gt;') && !str_contains($html, 'Klient <A>'), 'nom du client échappé');
$check(substr_count($html, 'Skład palety P-20') === 1, 'composition affichée une seule fois sur cet onglet');
$check(str_contains($html, 'href="/erp/logistics/stock?tab=dates&sort=date&dir=desc"') && str_contains($html, 'href="/erp/logistics/stock?tab=dates&sort=client&dir=asc"'), 'en-têtes triables : jour (inverse au clic), client');
$check(str_contains($html, 'stock/ready/print?by=day') && str_contains($html, 'pallet=20&amp;sort=date&amp;dir=asc'), 'impression dans le même ordre, tri gardé au clic sur une palette');
$byC = $twig->render('logistics/stock_pallets.twig', ['sort' => 'client', 'dir' => 'desc'] + $data);
$check(str_contains($byC, 'class="sp-seg is-on" href="/erp/logistics/stock?tab=dates&sort=client&dir=asc"') && str_contains($byC, 'stock/ready/print?by=client') && str_contains($byC, 'bi-sort-up'), 'tri par client actif : bouton marqué, impression par client');
$ctlSrc = $src('App/Controllers/Web/Logistics/StockPalletController.php');
$check(str_contains($ctlSrc, 'StockPalletService::sortReady($data[\'ready\'], $sort, $dir === \'desc\')') && str_contains($ctlSrc, 'readyForPrint($client, $day, $by, '), 'contrôleur : tri de l’onglet, ordre de l’impression');
$flow = $twig->render('logistics/stock_pallets.twig', ['tab' => 'flow'] + $data);
$check(!str_contains($flow, 'id="spDates"') && str_contains($flow, 'Skład palety P-20'), 'onglet Magazyn i palety : composition en bas, comme avant');

// 4. Écriture réelle (base locale de test, jamais de données réelles).
try {
    $pdo = new PDO((getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    $pdo = null;
    echo "skip écriture réelle : SKIPPED (pas de base)\n";
}
if ($pdo) {
    $pdo->exec('DROP DATABASE IF EXISTS erp_pallet_dates_test'); $pdo->exec('CREATE DATABASE erp_pallet_dates_test'); $pdo->exec('USE erp_pallet_dates_test');
    try {
        $pdo->exec('CREATE TABLE palets_delivery (id_palet INT PRIMARY KEY, client VARCHAR(50) NULL, delivery_date DATE, status INT, id_customer INT, last_update_date DATETIME NULL)');
        $pdo->exec($src('migrations/tfb/279_pallet_date_change.sql'));
        $pdo->exec("INSERT INTO palets_delivery VALUES (1, '', '2026-12-28', 2, 51, '2026-12-20 10:00:00'), (2, '', '2026-12-28', 1, 51, '2026-12-20 10:00:00'),
            (3, '', '2026-12-20', 3, 52, '2026-12-20 10:00:00'), (4, '', '2026-12-30', 2, 53, '2026-12-20 10:00:00'), (5, '', '2026-12-24', 2, 52, '2026-12-20 10:00:00')");
        $svc = new S(new StockPalletRepository($pdo));
        $r = $svc->changeDates([1, 2, 3, 4, 5, 1, 0, -4], '2026-12-30', '  Klient zamknięty  ', 7, $today);
        $check($r === ['changed' => 2, 'skipped' => 3, 'date' => '2026-12-30'], 'P-1 et P-5 changées ; en préparation, partie et déjà au jour ignorées');
        $dates = $pdo->query('SELECT id_palet, delivery_date FROM palets_delivery ORDER BY id_palet')->fetchAll(PDO::FETCH_KEY_PAIR);
        $check($dates === [1 => '2026-12-30', 2 => '2026-12-28', 3 => '2026-12-20', 4 => '2026-12-30', 5 => '2026-12-30'], 'jours en base');
        $check((int) $pdo->query("SELECT COUNT(*) FROM palets_delivery WHERE id_palet IN (1, 5) AND last_update_date > '2026-12-21'")->fetchColumn() === 2
            && (int) $pdo->query("SELECT COUNT(*) FROM palets_delivery WHERE id_palet IN (2, 3, 4) AND last_update_date = '2026-12-20 10:00:00'")->fetchColumn() === 3, 'last_update_date bouge seulement sur les palettes changées');
        $log = $pdo->query('SELECT id_palet, id_customer, old_date, new_date, reason, created_by FROM n_pallet_date_change ORDER BY id_palet')->fetchAll();
        $check($log === [['id_palet' => 1, 'id_customer' => 51, 'old_date' => '2026-12-28', 'new_date' => '2026-12-30', 'reason' => 'Klient zamknięty', 'created_by' => 7],
            ['id_palet' => 5, 'id_customer' => 52, 'old_date' => '2026-12-24', 'new_date' => '2026-12-30', 'reason' => 'Klient zamknięty', 'created_by' => 7]], 'journal : une ligne par palette changée, motif nettoyé');
        $refused = static function (callable $f): string { try { $f(); return ''; } catch (\App\Exceptions\CustomException $e) { return $e->getMessage(); } };
        $check($refused(fn() => $svc->changeDates([], '2026-12-30', null, 7, $today)) === 'Wybierz palety.', 'sans palette : refusé');
        $check($refused(fn() => $svc->changeDates([1], '2026-12-01', null, 7, $today)) === 'Data wysyłki nie może być w przeszłości.', 'jour passé : refusé, rien n’est écrit')
            ;
        $check((int) $pdo->query('SELECT COUNT(*) FROM n_pallet_date_change')->fetchColumn() === 2, 'aucune ligne de plus après un refus');
    } finally {
        $pdo->exec('DROP DATABASE IF EXISTS erp_pallet_dates_test');
    }
}

echo $fail ? "stock_pallet_dates_test: {$fail} FAILED\n" : "stock_pallet_dates_test: OK\n";
exit($fail ? 1 : 0);
