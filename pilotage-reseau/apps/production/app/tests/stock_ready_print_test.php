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

$check($g['by'] === 'day' && $g['pallets'] === 4 && $g['cartons'] === 73, 'par jour : 4 palettes, 73 cartons');
$check(array_column($g['sections'], 'date') === ['2026-12-28', '2026-12-29'], 'jours dans l’ordre');
$d = $g['sections'][0];
$check($d['pallets'] === 3 && $d['cartons'] === 43 && array_column($d['groups'], 'name') === ['alfa', 'Beta'], '28.12 : 3 palettes, clients par nom (sans tenir compte des majuscules)');
$a = $d['groups'][0];
$check(array_column($a['pallets'], 'code') === ['P-10', 'P-11'] && $a['cartons'] === 35, 'alfa : palettes par numéro, 35 cartons');
$check($a['orders'] === [71, 72] && $a['vehicle'] === 'WGM TEST1', 'alfa : commandes #71, #72 une fois chacune, camion prévu');
$check($d['groups'][1]['orders'] === [] && $d['groups'][1]['vehicle'] === null, 'Beta : pas de commande ni de camion');
$check($a['pallets'][0]['lines'][0] === ['name' => 'Croissant 60 g', 'cartons' => 12, 'made_on' => '2026-12-22', 'expires' => '2027-03-01'], 'composition : produit, cartons, partie, date limite');
$check($a['pallets'][0]['lines'][1]['expires'] === null, 'date limite par défaut (2000-01-01) : vide');
$check($d['groups'][1]['pallets'][0]['lines'] === [], 'palette sans composition : liste vide');
$check($g['sections'][1]['groups'][0]['vehicle'] === null, 'camion sans immatriculation : vide');
$check(StockPalletService::readyGroups([], [], []) === ['by' => 'day', 'sections' => [], 'pallets' => 0, 'cartons' => 0], 'aucune palette prête');
// Par client : sections par nom, jours dans l'ordre à l'intérieur.
$cards[] = $card(14, '2026-12-27', 51, 'alfa', 5, []);
$k = StockPalletService::readyGroups($cards, $compositions, $departures, 'client');
$check($k['by'] === 'client' && array_column($k['sections'], 'name') === ['alfa', 'Beta', 'Zeta'] && $k['pallets'] === 5, 'par client : clients par nom');
$check(array_column($k['sections'][0]['groups'], 'date') === ['2026-12-27', '2026-12-28'] && $k['sections'][0]['pallets'] === 3 && $k['sections'][0]['cartons'] === 40, 'alfa : ses jours dans l’ordre, 3 palettes, 40 cartons');
$check($k['sections'][0]['groups'][1]['vehicle'] === 'WGM TEST1' && $k['sections'][0]['groups'][1]['orders'] === [71, 72], 'alfa 28.12 : camion et commandes du jour');
$check(StockPalletService::readyGroups($cards, $compositions, $departures, 'inconnu')['by'] === 'day', 'regroupement inconnu : par jour');
array_pop($cards);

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
$html = $twig->render('logistics/stock_ready_print.twig', $g + ['all_days' => ['2026-12-28', '2026-12-29'], 'day' => null, 'client' => null, 'q' => '', 'printed_at' => '2026-12-26 10:00', 'root' => '/erp', 'all' => false, 'building' => 0]);
$check(str_contains($html, 'Gotowe do wysyłki') && str_contains($html, 'window.print()') && substr_count($html, '<section class="day">') === 2, 'page : titre, bouton, une section par jour');
$check(str_contains($html, 'P-10') && str_contains($html, 'Croissant 60 g') && str_contains($html, 'zam. #71, #72') && str_contains($html, 'pojazd WGM TEST1'), 'page : palette, composition, commandes, camion');
$check(str_contains($html, 'brak zamówienia na ten dzień') && substr_count($html, '☐') === 4, 'page : client sans commande signalé, une case par palette');
$check(str_contains($html, 'href="/erp/logistics/stock/ready/print?by=day&date=2026-12-28"'), 'page : un lien par jour pour n’imprimer qu’un jour');
$check(str_contains($html, 'href="/erp/logistics/stock/ready/print?by=client"') && str_contains($html, '<h2>Wysyłka dzień 2026-12-28'), 'page par jour : lien vers l’ordre par client, titres de jour');
$byClient = $twig->render('logistics/stock_ready_print.twig', $k + ['all_days' => [], 'day' => null, 'client' => null, 'q' => '', 'printed_at' => '2026-12-26 10:00', 'root' => '/erp', 'all' => false, 'building' => 0]);
$check(str_contains($byClient, '<h2>alfa <small>· 3 palet') && str_contains($byClient, '<strong>Wysyłka dzień 2026-12-27</strong>') && substr_count($byClient, '<section class="day">') === 3, 'page par client : une section par client, ses jours dedans');
$empty = $twig->render('logistics/stock_ready_print.twig', ['by' => 'day', 'sections' => [], 'pallets' => 0, 'cartons' => 0, 'all_days' => [], 'day' => '2026-12-28', 'client' => 'Klient <b>', 'q' => 'Klient <b>', 'printed_at' => '2026-12-26 10:00', 'root' => '/erp', 'all' => false, 'building' => 0]);
$check(str_contains($empty, 'Brak palet gotowych do wysyłki na 28.12.2026') && str_contains($empty, 'Klient &lt;b&gt;') && !str_contains($empty, 'Klient <b>'), 'page vide : message, nom échappé');

// Toutes les palettes (all=1) : palettes en préparation comprises, marquées « w budowie ».
$cards[1]['status'] = 1;
$all = StockPalletService::readyGroups($cards, $compositions, $departures);
$allHtml = $twig->render('logistics/stock_ready_print.twig', $all + ['all_days' => [], 'day' => null, 'client' => null, 'q' => '', 'printed_at' => '2026-12-26 10:00', 'root' => '/erp', 'all' => true, 'building' => 1]);
$check(str_contains($allHtml, '<h1>Wszystkie palety ze składem') && str_contains($allHtml, '4 palet (w tym 1 w budowie)') && substr_count($allHtml, '<span class="tag">w budowie</span>') === 1, 'toutes les palettes : titre, nombre en préparation, palette marquée');
$check(str_contains($allHtml, 'print?by=client&amp;all=1') && str_contains($allHtml, 'class="on">wszystkie (też w budowie)'), 'toutes les palettes : choix gardé dans les liens');
$check(str_contains($page, 'stock/ready/print?by=day&all=1') && str_contains($page, 'Drukuj wszystkie palety'), 'bouton « Drukuj wszystkie palety » en haut de Stany i palety');
$svc = (string) file_get_contents($root . '/App/Services/Logistics/StockPalletService.php');
$check(str_contains($svc, "\$all || (int) \$p['status'] === 2") && str_contains((string) file_get_contents($root . '/App/Controllers/Web/Logistics/StockPalletController.php'), "(\$_GET['all'] ?? '') === '1'"), 'all=1 : statuts 1 et 2 ; sinon seulement prêtes');

echo $fail ? "stock_ready_print_test: {$fail} FAILED\n" : "stock_ready_print_test: OK\n";
exit($fail ? 1 : 0);
