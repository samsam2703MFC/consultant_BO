<?php
// Dzień wysyłki › détail d'une palette : de quelles commandes viennent les kartony de chaque produit (28.12.2026).
// Cas réel : 64 kartony de baguette commandés (2 palettes de 32), mais une deuxième commande du même jour ajoute 32 kartony
// → 3 palettes ; le détail doit montrer les deux commandes. Données fictives, sans base.
declare(strict_types=1);
$root = dirname(__DIR__);
require_once $root . '/public/vendor/autoload.php';

$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $msg . "\n"; if (!$ok) $fail++; };

use App\Services\Logistics\PalletCalculator;

// 1. Le calcul : 64 + 32 kartony fusionnés, 32 par palette → 3 palettes pleines, chacune garde product_id.
$calc = PalletCalculator::compute([['product_id' => 7, 'cartons' => 96, 'cpp' => 32, 'ppc' => 8, 'weight_g' => 900, 'product' => 'Bagietka test',
    'carton_type_id' => null, 'carton_type' => null, 'category' => null]]);
$check($calc['pallets'] === 3 && $calc['full_pallets'] === 3, '96 kartony à 32 par palette : 3 palettes pleines');
$items = array_merge(...array_map(fn($p) => $p['items'], $calc['carton_types'][0]['pallets']));
$check(count(array_filter($items, fn($i) => ($i['product_id'] ?? null) === 7)) === 3, 'chaque palette pleine porte product_id');

// 2. Le service et la requête : référence et gratis lus, kartony comptés par produit et par commande.
$service = (string) file_get_contents($root . '/App/Services/Logistics/LogisticsService.php');
$repo = (string) file_get_contents($root . '/App/Repositories/Logistics/LogisticsRepository.php');
$check(str_contains($repo, 'co.reference AS order_reference') && str_contains($repo, 'IFNULL(co.is_freebie, 0) AS order_freebie'), 'dayLines : référence et gratis de la commande');
$check(str_contains($service, "['product_orders'][\$pid][\$oid]") && str_contains($service, "'product_orders' => array_map("), 'day() : kartony par produit et par commande, transmis à la vue');

// 3. Le rendu : deux commandes, lien vers chacune, total, gratis signalé ; une seule ligne par produit sur la palette.
$twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader($root . '/App/Views'), ['autoescape' => 'html']);
$twig->addFilter(new \Twig\TwigFilter('plural_pl', static fn($n, $a, $b) => $n . ' ' . ($n == 1 ? $a : $b)));
$pallets = array_map(fn($p) => $p + ['load' => null], $calc['carton_types'][0]['pallets']);
$c = ['id' => 5, 'name' => 'Klient testowy', 'pallets' => 3, 'weight_kg' => 300, 'missing_cpp' => 0, 'tour_id' => null, 'tour_member' => false,
    'vehicle_id' => null, 'vehicle_source' => null, 'stop' => null, 'tour_vehicles' => [],
    'carton_types' => [['name' => 'Karton', 'pallets' => $pallets]],
    'product_orders' => [7 => [['id' => 101, 'reference' => 'REF-A', 'freebie' => false, 'cartons' => 64.0, 'closed' => ''], ['id' => 102, 'reference' => '', 'freebie' => true, 'cartons' => 32.0, 'closed' => 'z WDT · archiwum']]]];
$html = $twig->render('logistics/_customer_card.twig', ['c' => $c, 'root' => '/erp', 'date' => '2027-01-01', 'delivery' => [], 'tour_options' => [], 'vehicles' => [], 'all_vehicles' => []]);
$check(substr_count($html, 'class="lt-pd-orders"') === 3, 'bloc « z zamówień » dans le détail de chaque palette');
$check(str_contains($html, 'href="/erp/client-orders/101/edit" target="_blank" rel="noopener"') && str_contains($html, 'href="/erp/client-orders/102/edit" target="_blank" rel="noopener"'), 'lien vers chaque commande, dans un nouvel onglet');
$check(str_contains($html, '>#101</a>') && str_contains($html, 'class="lt-pd-ref" title="REF-A">REF-A<') && str_contains($html, '(gratis)')
    && str_contains($html, 'z 2 zamówień') && preg_match('~<tr class="lt-pd-osum"><td colspan="2">Razem</td><td class="n">96</td></tr>~', $html) === 1, 'numéro, référence, gratis, total');
$check(substr_count($html, '<caption><b>Bagietka test</b> — ') === 3 && substr_count($html, 'lt-pd-otable') === 3, 'un tableau par produit et par palette');
$check(preg_match('~>#101</a>.*?<td>Oczekujące</td>\s*<td class="n">64</td>~s', $html) === 1, 'une ligne par commande : numéro, statut, kartony');
$tbl = strpos($html, '</table>'); $ord = strpos($html, 'lt-pd-orders'); $btn = strpos($html, 'lt-pd-btns');
$check($tbl !== false && $tbl < $ord && $ord < $btn, 'sous le tableau de la palette, dans la même colonne que lui');

$check(substr_count($html, 'lt-pd-closed') === 3 && str_contains($html, '<span class="lt-pd-closed">z WDT · archiwum</span>'), 'commande déjà wysłana signalée, commande ouverte non');
$check(\App\Services\Logistics\LogisticsService::closedLabel(1, false) === ''
    && \App\Services\Logistics\LogisticsService::closedLabel(1, true) === 'z WDT · archiwum'
    && \App\Services\Logistics\LogisticsService::closedLabel(3, false) === 'W transporcie · archiwum'
    && \App\Services\Logistics\LogisticsService::closedLabel(6, true) === 'Przyjęte przez sklep · archiwum', 'statut de la commande fermée');
$check(str_contains((string) file_get_contents($root . '/App/Repositories/Logistics/LogisticsRepository.php'), 'co.id_wdt AS order_wdt'), 'le chargement lit la WDT de la commande');

echo $fail ? "\n$fail FAIL\n" : "\nlogistics_pallet_orders_test: OK\n";
exit($fail ? 1 : 0);
