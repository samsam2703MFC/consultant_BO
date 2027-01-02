<?php
// Dzień wysyłki : vraies palettes de la hala (client et jour choisis à l'ouverture sur la tablette) face à la projection.
// Données fictives. 1. association (RealPalletMatcher), 2. requête sur une MariaDB jetable, 3. rendu de la carte client.
declare(strict_types=1);
$root = dirname(__DIR__);
require_once $root . '/public/vendor/autoload.php';

use App\Services\Logistics\PalletCalculator;
use App\Services\Logistics\RealPalletMatcher;

$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $msg . "\n"; if (!$ok) $fail++; };

// Projection : 70 kartony de baguette (2 pleines de 32 + 6 en mélange), 20 croissants (mélange).
$lines = [
    ['product_id' => 7, 'cartons' => 70, 'cpp' => 32, 'ppc' => 8, 'weight_g' => 900, 'product' => 'Bagietka test', 'carton_type_id' => null, 'carton_type' => null, 'category' => null],
    ['product_id' => 8, 'cartons' => 20, 'cpp' => 40, 'ppc' => 10, 'weight_g' => 60, 'product' => 'Croissant test', 'carton_type_id' => null, 'carton_type' => null, 'category' => null],
];
$calc = PalletCalculator::compute($lines);
$projected = [];
foreach ($calc['carton_types'] as $ct) foreach ($ct['pallets'] as $p) $projected[] = $p;
$kinds = array_map(fn($p) => $p['kind'], $projected);
$check(count($projected) === 3 && $kinds[0] === 'full' && $kinds[1] === 'full' && $kinds[2] !== 'full', 'projection : 2 pleines de baguette + 1 mélangée');

$row = fn(int $pal, ?int $cust, int $status, ?int $pid, ?string $name, int $n, ?string $last = '2027-01-01 14:52:00')
    => ['id_palet' => $pal, 'id_customer' => $cust, 'customer' => 'Klient testowy', 'status' => $status, 'last_update_date' => $last,
        'id_product' => $pid, 'product' => $name, 'ppc' => $pid === 7 ? 8 : 10, 'weight_g' => $pid === 7 ? 900 : 60, 'cartons' => $n];
$rows = [
    $row(4815, 5, 1, 7, 'Bagietka test', 18),                     // en construction, baguette seule
    $row(4812, 5, 2, 7, 'Bagietka test', 32),                     // prête, baguette seule
    $row(4816, 5, 2, 7, 'Bagietka test', 6), $row(4816, 5, 2, 8, 'Croissant test', 20), // prête, mélangée
    $row(4820, 5, 2, 9, 'Brioche test', 10),                      // prête, produit non commandé → en trop
    $row(4830, 9, 2, 7, 'Bagietka test', 32),                     // autre client
];
$real = RealPalletMatcher::group($rows, 25.0);
$check(array_keys($real) === [5, 9] && count($real[5]) === 4, 'palettes groupées par client');
$p4816 = current(array_filter($real[5], fn($p) => $p['id'] === 4816));
$check($p4816['cartons'] === 26 && abs($p4816['kg'] - (25 + 6 * 8 * 0.9 + 20 * 10 * 0.06)) < 0.11 && $p4816['code'] === 'P-4816', 'contenu, poids (tare + produits) et code');

$m = RealPalletMatcher::match($projected, $real[5], [7 => 70.0, 8 => 20.0]);
$check(($m['match'][0]['id'] ?? null) === 4812, 'la palette prête de baguette va à la 1re pleine projetée');
$check(($m['match'][1]['id'] ?? null) === 4815 && $m['match'][1]['fill'] === ['cartons' => 18, 'of' => 32], 'celle en construction va à la 2e, 18 / 32');
$check(($m['match'][2]['id'] ?? null) === 4816, 'la palette mélangée va à la mélangée projetée');
$extra = array_values(array_filter($m['pallets'], fn($p) => $p['target'] === null));
$check($m['extra'] === 1 && $extra[0]['id'] === 4820 && $extra[0]['unordered'] === ['Brioche test'], 'palette de brioche : en trop, produit non commandé');
$check($m['count'] === 4 && $m['ready'] === 3 && $m['building'] === 1, 'compteurs : 4 palettes, 3 prêtes, 1 en construction');

$prods = RealPalletMatcher::products([7 => ['name' => 'Bagietka test', 'cartons' => 70.0], 8 => ['name' => 'Croissant test', 'cartons' => 20.0]], $real[5]);
$by = array_column($prods, null, 'product_id');
$check($by[7]['on_pallets'] === 56 && $by[7]['left'] == 14.0 && $by[8]['left'] == 0.0 && $by[9]['over'] == 10.0 && $by[9]['ordered'] == 0.0, 'par produit : 56 / 70 baguettes (reste 14), croissants faits, brioche en trop');
$check($prods[0]['product_id'] === 7, 'les produits qui restent à palettiser d\'abord');

// Palette ouverte encore vide : elle attend la première palette projetée libre.
$empty = RealPalletMatcher::group([$row(4900, 5, 1, null, null, 0)], 25.0);
$me = RealPalletMatcher::match($projected, $empty[5], [7 => 70.0]);
$check(($me['match'][0]['id'] ?? null) === 4900 && $me['extra'] === 0, 'palette ouverte vide : sur la 1re palette projetée');

// 2. La requête : un carton déplacé d'une palette à l'autre ne compte que sur sa dernière palette.
$dsn = (getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4';
try {
    $pdo = new PDO($dsn, getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (\Throwable $e) { $pdo = null; echo "skip la requête (pas de MariaDB locale)\n"; }
if ($pdo) {
    $db = 'tfb_real_pallets_' . getmypid();
    $pdo->exec("CREATE DATABASE `$db`"); $pdo->exec("USE `$db`");
    try {
        foreach ([
            'CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(80), name VARCHAR(40) NULL, surname VARCHAR(40) NULL)',
            'CREATE TABLE final_product (id INT PRIMARY KEY, name VARCHAR(80), ppc INT, weight DECIMAL(10,2))',
            'CREATE TABLE palets_delivery (id_palet INT PRIMARY KEY, id_customer INT, delivery_date DATE, status INT, last_update_date DATETIME NULL)',
            'CREATE TABLE carton_pallet_connection (id_key INT AUTO_INCREMENT PRIMARY KEY, id_carton INT, id_palet INT)',
            'CREATE TABLE carton_stock (id_carton INT PRIMARY KEY, id_product INT, status INT)',
            "INSERT INTO customer VALUES (5, 'Klient testowy', NULL, NULL)",
            "INSERT INTO final_product VALUES (7, 'Bagietka test', 8, 900)",
            "INSERT INTO palets_delivery VALUES (1, 5, '2027-01-01', 2, NULL), (2, 5, '2027-01-01', 1, NULL), (3, 5, '2027-01-02', 2, NULL)",
            'INSERT INTO carton_stock VALUES (11, 7, 2), (12, 7, 2), (13, 7, 2)',
            // Carton 13 posé sur la palette 1 puis déplacé sur la 2.
            'INSERT INTO carton_pallet_connection (id_carton, id_palet) VALUES (11, 1), (12, 1), (13, 1), (13, 2)',
        ] as $sql) $pdo->exec($sql);
        $repo = (new ReflectionClass(\App\Repositories\Logistics\LogisticsRepository::class))->newInstanceWithoutConstructor();
        foreach (['db', 'pdo', 'connection'] as $prop) if (property_exists($repo, $prop)) { $rp = new ReflectionProperty($repo, $prop); $rp->setAccessible(true); $rp->setValue($repo, $pdo); }
        $got = RealPalletMatcher::group($repo->realPallets('2027-01-01'), 25.0)[5] ?? [];
        $byId = array_column($got, null, 'id');
        $check(count($got) === 2 && $byId[1]['cartons'] === 2 && $byId[2]['cartons'] === 1, 'requête : palettes du jour seulement, carton déplacé compté une fois');
    } catch (\Throwable $e) {
        $check(false, 'requête : ' . get_class($e) . ' ' . $e->getMessage());
    } finally {
        $pdo->exec("DROP DATABASE `$db`");
    }
}

// 3. Le rendu : statut sous chaque palette projetée, palette en trop, tableaux.
$twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader($root . '/App/Views'), ['autoescape' => 'html']);
$twig->addFilter(new \Twig\TwigFilter('plural_pl', static fn($n, $a, $b) => $n . ' ' . ($n == 1 ? $a : $b)));
$cts = array_map(fn($ct) => ['pallets' => array_map(fn($p) => $p + ['load' => null], $ct['pallets'])] + $ct, $calc['carton_types']);
$c = ['id' => 5, 'name' => 'Klient testowy', 'pallets' => 3, 'weight_kg' => 600, 'missing_cpp' => 0, 'tour_id' => null, 'tour_member' => false,
    'vehicle_id' => null, 'vehicle_source' => null, 'stop' => null, 'tour_vehicles' => [], 'carton_types' => $cts, 'product_orders' => [],
    'real' => $m + ['products' => $prods, 'cartons' => 76]];
$html = $twig->render('logistics/_customer_card.twig', ['c' => $c, 'root' => '/erp', 'date' => '2027-01-01', 'delivery' => [], 'tour_options' => [], 'vehicles' => [], 'all_vehicles' => []]);
$check(str_contains($html, 'Rzeczywiste z hali : <b>4 / 3</b>') && str_contains($html, '3 gotowe · 1 w budowie') && str_contains($html, '1 ponad projekcję'), 'en-tête : 4 / 3, prêtes, en construction, en trop');
$check(str_contains($html, '<span class="lt-rp lt-rp-2" title="gotowa">P-4812</span>') && str_contains($html, 'P-4815<br>18/32'), 'sous les palettes projetées : P-4812 prête, P-4815 18/32');
$check(substr_count($html, 'lt-pal-extra') === 1 && str_contains($html, 'href="/erp/logistics/stock?pallet=4820"'), 'palette en trop dessinée à part, lien vers la palette');
$check(str_contains($html, 'Palety z hali (01.01)') && str_contains($html, 'bez zamówienia na ten dzień : Brioche test') && str_contains($html, 'ostatni skan 14:52'), 'tableau des palettes de la hala');
$check(preg_match('~<td>Bagietka test</td><td class="n">70</td><td class="n">56</td>\s*<td class="n lt-left">14~', $html) === 1 && str_contains($html, '+10 za dużo'), 'tableau par produit : reste à palettiser, en trop');
$none = $twig->render('logistics/_customer_card.twig', ['c' => ['real' => RealPalletMatcher::match($projected, [], [7 => 70.0]) + ['products' => RealPalletMatcher::products([7 => ['name' => 'Bagietka test', 'cartons' => 70.0]], []), 'cartons' => 0]] + $c,
    'root' => '/erp', 'date' => '2027-01-01', 'delivery' => [], 'tour_options' => [], 'vehicles' => [], 'all_vehicles' => []]);
$check(substr_count($none, 'lt-rp lt-rp-0">brak') === 3 && str_contains($none, 'Hala nie otworzyła jeszcze żadnej palety'), 'aucune palette : « brak » sous chaque palette, message');

echo $fail ? "\n$fail FAIL\n" : "\nlogistics_real_pallets_test: OK\n";
exit($fail ? 1 : 0);
