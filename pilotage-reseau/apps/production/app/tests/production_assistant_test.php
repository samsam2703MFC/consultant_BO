<?php
/**
 * Asystent produkcji (ProductionAssistantService::build) : decyzja produkt po produkcie z wyniku PlanningService::compute,
 * ilości w kartonach, powód. Bez bazy danych. Plus kontrola trasy, prawa (prefiks /production) i zakładki.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageAccess;
use App\Services\Workshop\Planning\ProductionAssistantService as A;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

$item = fn(int $id, string $name, string $type, string $mode, ?int $fp, int $ppc, ?float $min = null, ?float $max = null, int $active = 1)
    => ['id' => $id, 'name' => $name, 'item_type' => $type, 'mode' => $mode, 'id_final_product' => $fp, 'ppc' => $ppc,
        'stock_min' => $min, 'stock_max' => $max, 'erp_active' => $active, 'id_primary_group' => 1, 'base_unit' => $type === 'product' ? 'szt' : 'kg'];
$items = [
    $item(1, 'Quiche', 'product', 'MTO', 101, 6),
    $item(2, 'Tarte citron', 'product', 'MTS', 102, 10, 900, 1500),
    $item(3, 'Cookie', 'product', 'MTS', 103, 10, 1500, 3000),
    $item(4, 'Financier', 'product', 'MTO', 104, 12),
    $item(5, 'Tiramisu', 'product', 'MTS', 105, 4, 240, null),
    $item(6, 'Ciasto', 'semi', 'MTO', null, 1),
    $item(7, 'Stary produkt', 'product', 'MTO', 107, 6, null, null, 0),
    $item(8, 'Brownie', 'product', 'MTS', 108, 10, 800, 1600),
];
$line = fn(array $it, float $prop, float $mto = 0, float $mts = 0, float $semi = 0, float $batch = 0, float $fromStock = 0, string $due = '2026-12-17', int $late = 0, array $parents = [])
    => ['item' => $it, 'qty_proposed' => $prop, 'qty_mto' => $mto, 'qty_mts' => $mts, 'qty_semi' => $semi, 'qty_batch' => $batch,
        'from_stock' => $fromStock, 'due_date' => $due, 'late_orders' => $late, 'parents' => $parents];
$demand = [
    'lines' => [
        // Quiche : 120 kart. zamówione (720 szt.), 40 kart. na stanie (240 szt.) → 480 szt. = 80 kart., 1 zamówienie po terminie.
        $line($items[0], 480, 480, 0, 0, 0, 240, '2026-12-17', 1),
        // Tarte : dostępne 300 szt. < min. 900 → uzupełnienie 600 szt. = 60 kart.
        $line($items[1], 600, 0, 600),
        // Ciasto : 42 kg dla Quiche.
        $line($items[5], 42, 0, 0, 40, 0, 0, '2026-12-16', 0, [['item_id' => 1, 'due_date' => '2026-12-17', 'qty' => 40]]),
    ],
    'warnings' => [['code' => 'MTS_WITHOUT_MAX', 'item_id' => 5], ['code' => 'UNPLANNED_PRODUCTS', 'count' => 2], ['code' => 'NO_ROUTING', 'item_id' => 1]],
    'stock' => [
        2 => ['free' => 300, 'made' => 0, 'in_production' => 0, 'orders_from_stock' => 0, 'available' => 300, 'min' => 900, 'max' => 1500, 'qty' => 600, 'reason' => 'below_min'],
        3 => ['free' => 2100, 'made' => 0, 'in_production' => 0, 'orders_from_stock' => 0, 'available' => 2100, 'min' => 1500, 'max' => 3000, 'qty' => 0, 'reason' => 'stock_sufficient'],
        8 => ['free' => 400, 'made' => 0, 'in_production' => 600, 'orders_from_stock' => 0, 'available' => 1000, 'min' => 800, 'max' => 1600, 'qty' => 0, 'reason' => 'stock_sufficient'],
    ],
];
$ordered = [101 => 120.0, 104 => 5.0];
$stock = [101 => 40, 102 => 30, 103 => 210, 104 => 12, 105 => 25, 108 => 40];
$r = A::build($demand, $items, $ordered, $stock, [1 => 'Słodkie']);
$rows = [];
foreach ($r['rows'] as $row) $rows[$row['name']] = $row;

$check(!isset($rows['Stary produkt']), 'produit inactif sans besoin : absent');
$check(count($r['rows']) === 7, 'sept lignes (6 produits actifs + 1 semi-fini) : ' . count($r['rows']));

$q = $rows['Quiche'];
$check($q['decision'] === 'produce' && $q['to_make'] == 80.0 && $q['for_orders'] == 80.0, 'Quiche : produire 80 kart. pour les commandes');
$check(str_contains($q['reason'], 'Zamówienia 120 kart. − stan 40 = 80') && str_contains($q['reason'], 'po terminie : 1') && str_contains($q['reason'], '17.12'), 'Quiche : raison (commandes − stock, départ, retard) : ' . $q['reason']);

$t = $rows['Tarte citron'];
$check($t['decision'] === 'produce' && $t['to_make'] == 60.0 && $t['for_stock'] == 60.0 && $t['below_min'], 'Tarte : sous le min., 60 kart. pour le stock');
$check($t['min'] == 90.0 && $t['max'] == 150.0 && $t['free'] == 30.0, 'Tarte : min / max / stock en cartons');
$check(str_contains($t['reason'], 'dostępne 30 < min. 90') && str_contains($t['reason'], 'o 60 kart.'), 'Tarte : raison : ' . $t['reason']);

$c = $rows['Cookie'];
$check($c['decision'] === 'skip' && str_contains($c['reason'], 'stan wystarcza') && str_contains($c['reason'], 'min. 150'), 'Cookie : stock suffisant : ' . $c['reason']);

$b = $rows['Brownie'];
$check($b['decision'] === 'skip' && $b['in_production'] == 60.0 && str_contains($b['reason'], 'w toku 60') && str_contains($b['reason'], '= 100'), 'Brownie : stock + en cours ≥ min : ' . $b['reason']);

$fn = $rows['Financier'];
$check($fn['decision'] === 'skip' && str_contains($fn['reason'], 'pokryte stanem 12'), 'Financier : commandes couvertes par le stock : ' . $fn['reason']);

$tm = $rows['Tiramisu'];
$check($tm['decision'] === 'check' && str_contains($tm['reason'], 'Brak stanu maks.'), 'Tiramisu : fiche MTS sans max → à vérifier');

$s = $rows['Ciasto'];
$check($s['decision'] === 'produce' && $s['is_semi'] === 1 && $s['unit'] === 'kg' && $s['to_make'] == 42.0 && str_contains($s['reason'], 'Quiche'), 'Ciasto : semi-fini 42 kg pour la Quiche');

$sum = $r['summary'];
$check($sum['produce'] === 3 && $sum['produce_cartons'] == 140.0 && $sum['produce_semi'] === 1, 'résumé : 3 à produire, 140 kart., 1 semi-fini');
$check($sum['skip'] === 3 && $sum['check'] === 1 && $sum['below_min'] === 1 && $sum['late'] === 1, 'résumé : 3 non, 1 à vérifier, 1 sous le min., 1 en retard');
$check(count($r['notes']) === 1 && str_contains($r['notes'][0], '2'), 'note : produits commandés sans fiche de planification');

$order = array_map(fn($x) => $x['decision'], $r['rows']);
$check($order === ['produce', 'produce', 'produce', 'check', 'skip', 'skip', 'skip'], 'ordre : produire, à vérifier, ne pas produire');
$check(A::n(80.0) === '80' && A::n(12.5) === '12,5' && A::n(null) === '—' && A::n(1200.0) === '1 200', 'format des nombres');

// Gel du surgélateur : sous le min. mais rien de proposé.
$freezer = A::build(['lines' => [], 'warnings' => [], 'stock' => [2 => ['free' => 300, 'in_production' => 0, 'orders_from_stock' => 0, 'available' => 300, 'min' => 900, 'max' => 1500, 'qty' => 600]]],
    [$items[1]], [], [102 => 30], []);
$check($freezer['rows'][0]['decision'] === 'skip' && str_contains($freezer['rows'][0]['reason'], 'mroźni'), 'surgélateur plein : ne pas produire, raison mroźnia');

// Trasa, prawo i zakładka.
$root = dirname(__DIR__);
$check(str_contains((string) file_get_contents($root . '/App/Core/Routes/Production/ProductionRoutes.php'), "'/production/assistant'"), 'route GET /production/assistant');
$prod = PageAccess::PAGES['production'][2];
$check(in_array('/production', $prod, true), 'droit « production » couvre /production (Kierownik produkcji)');
$check(str_contains((string) file_get_contents($root . '/App/Core/Web/PageTabs.php'), "'/production/assistant'"), 'onglet Produkcja › Asystent produkcji');
$check(is_file($root . '/App/Views/production/assistant.twig') && is_file($root . '/public/assets/js/production/assistant.js'), 'vue et script présents');

echo $fail === 0 ? "production_assistant_test: OK\n" : "production_assistant_test: {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
