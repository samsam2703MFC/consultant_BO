<?php
/**
 * Gotowe do wysyłki — liste à imprimer (Stany i palety) : regroupement par jour puis client, composition, commande du jour,
 * camion prévu ; route sous le droit « stock_pallets » ; bouton Drukuj de la colonne ; rendu de la page d'impression.
 * Sans base : la logique est dans StockPalletService::readyGroups().
 *
 *   php tests/stock_ready_print_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageAccess;
use App\Services\Logistics\StockPalletService;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$root = dirname(__DIR__);

$card = fn(int $id, string $day, int $cust, string $name, int $cartons, array $orders) => ['id' => $id, 'code' => 'P-' . $id, 'status' => 2, 'state' => 'gotowa',
    'delivery_date' => $day . ' 00:00:00', 'id_customer' => $cust, 'customer' => $name, 'cartons' => $cartons, 'products' => 2, 'orders' => $orders];
$cards = [
    $card(12, '2026-12-29', 52, 'Zeta', 30, [81]),
    $card(10, '2026-12-28', 51, 'alfa', 20, [71, 72]),
    $card(11, '2026-12-28', 51, 'alfa', 15, [71]),
    $card(13, '2026-12-28', 53, 'Beta', 8, []),
];
$compositions = [
    10 => [['name' => 'Croissant 60 g', 'cartons' => 12, 'made_on' => '2026-12-22', 'expires' => '2027-03-01'], ['name' => 'Quiche', 'cartons' => 8, 'made_on' => '2026-12-21', 'expires' => '2000-01-01']],
    11 => [['name' => 'Bagietka', 'cartons' => 15, 'made_on' => '2026-12-23', 'expires' => '2027-02-01']],
];
$departures = [['ship_date' => '2026-12-28', 'id_customer' => 51, 'vehicle' => 'WGM TEST1'], ['ship_date' => '2026-12-29', 'id_customer' => 52, 'vehicle' => null]];
$g = StockPalletService::readyGroups($cards, $compositions, $departures);

$check($g['pallets'] === 4 && $g['cartons'] === 73, 'totaux : 4 palettes, 73 cartons');
$check(array_column($g['days'], 'date') === ['2026-12-28', '2026-12-29'], 'jours dans l’ordre');
$d = $g['days'][0];
$check($d['pallets'] === 3 && $d['cartons'] === 43 && array_column($d['customers'], 'name') === ['alfa', 'Beta'], '28.12 : 3 palettes, clients par nom (sans tenir compte des majuscules)');
$a = $d['customers'][0];
$check(array_column($a['pallets'], 'code') === ['P-10', 'P-11'] && $a['cartons'] === 35, 'alfa : palettes par numéro, 35 cartons');
$check($a['orders'] === [71, 72] && $a['vehicle'] === 'WGM TEST1', 'alfa : commandes #71, #72 une fois chacune, camion prévu');
$check($d['customers'][1]['orders'] === [] && $d['customers'][1]['vehicle'] === null, 'Beta : pas de commande ni de camion');
$check($a['pallets'][0]['lines'][0] === ['name' => 'Croissant 60 g', 'cartons' => 12, 'made_on' => '2026-12-22', 'expires' => '2027-03-01'], 'composition : produit, cartons, partie, date limite');
$check($a['pallets'][0]['lines'][1]['expires'] === null, 'date limite par défaut (2000-01-01) : vide');
$check($d['customers'][1]['pallets'][0]['lines'] === [], 'palette sans composition : liste vide');
$check($g['days'][1]['customers'][0]['vehicle'] === null, 'camion sans immatriculation : vide');
$check(StockPalletService::readyGroups([], [], []) === ['days' => [], 'pallets' => 0, 'cartons' => 0], 'aucune palette prête');

// Route, droit, bouton.
$routes = (string) file_get_contents($root . '/App/Core/Routes/Logistics/LogisticsRoutes.php');
$check(str_contains($routes, "addRoute('GET', '/logistics/stock/ready/print'") && str_contains($routes, "'method' => 'readyPrint'"), 'route GET /logistics/stock/ready/print');
$check(PageAccess::keyFor('/logistics/stock/ready/print') === 'stock_pallets', 'même droit que Stany i palety');
$page = (string) file_get_contents($root . '/App/Views/logistics/stock_pallets.twig');
$check(str_contains($page, '/logistics/stock/ready/print') && str_contains($page, 'bi-printer'), 'bouton Drukuj dans la colonne Gotowe do wysyłki');
$ctl = (string) file_get_contents($root . '/App/Controllers/Web/Logistics/StockPalletController.php');
$check(str_contains($ctl, "function readyPrint") && !preg_match('/readyPrint[\s\S]{0,600}(send|delete|update)\(/', $ctl), 'lecture seule : rien n’est modifié');

// Rendu de la page d'impression.
$twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader($root . '/App/Views'), ['autoescape' => 'html', 'strict_variables' => true]);
$twig->addFilter(new \Twig\TwigFilter('day_pl', static fn($d) => 'dzień ' . substr((string) $d, 0, 10)));
$html = $twig->render('logistics/stock_ready_print.twig', $g + ['all_days' => ['2026-12-28', '2026-12-29'], 'day' => null, 'client' => null, 'q' => '', 'printed_at' => '2026-12-26 10:00', 'root' => '/erp']);
$check(str_contains($html, 'Gotowe do wysyłki') && str_contains($html, 'window.print()') && substr_count($html, '<section class="day">') === 2, 'page : titre, bouton, une section par jour');
$check(str_contains($html, 'P-10') && str_contains($html, 'Croissant 60 g') && str_contains($html, 'zam. #71, #72') && str_contains($html, 'pojazd WGM TEST1'), 'page : palette, composition, commandes, camion');
$check(str_contains($html, 'brak zamówienia na ten dzień') && substr_count($html, '☐') === 4, 'page : client sans commande signalé, une case par palette');
$check(str_contains($html, 'href="/erp/logistics/stock/ready/print?date=2026-12-28"'), 'page : un lien par jour pour n’imprimer qu’un jour');
$empty = $twig->render('logistics/stock_ready_print.twig', ['days' => [], 'pallets' => 0, 'cartons' => 0, 'all_days' => [], 'day' => '2026-12-28', 'client' => 'Klient <b>', 'q' => 'Klient <b>', 'printed_at' => '2026-12-26 10:00', 'root' => '/erp']);
$check(str_contains($empty, 'Brak palet gotowych do wysyłki na 28.12.2026') && str_contains($empty, 'Klient &lt;b&gt;') && !str_contains($empty, 'Klient <b>'), 'page vide : message, nom échappé');

echo $fail ? "stock_ready_print_test: {$fail} FAILED\n" : "stock_ready_print_test: OK\n";
exit($fail ? 1 : 0);
