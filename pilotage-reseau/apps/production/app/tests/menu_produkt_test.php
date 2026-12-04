<?php
/**
 * [452] Menu « Produkt » (audit UX du 04.12.2026, maquette validée) : une section pour tout le domaine produit — Produkty,
 * Receptury, Nowe produkty, Dokumentacja i SOP, Skład i etykiety, Opakowania, BDO i PPWR ; droits inchangés ; un poste à
 * menu propre garde ce qu'il voyait (migration 262 rejouée deux fois). Base : TFB_TEST_DSN (socket local).
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\{PageAccess, PageTabs, Rail};
use App\Services\Workshop\Migration\MigrationRunner;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

$produkt = array_keys(array_filter(Rail::ITEMS, fn($i) => $i[2] === 'Produkt'));
$check($produkt === ['products', 'recipes', 'new_products', 'sop', 'composition', 'packaging', 'bdo_ppwr'], 'section Produkt : 7 entries in the mock-up order');
$where = ['/recipes' => 'recipes', '/semi-products' => 'recipes', '/compositions/3/edit' => 'recipes', '/recipes/month' => 'recipes', '/test-products/pipeline' => 'new_products',
    '/test-products/7/tablet' => 'new_products', '/products/launches-review' => 'new_products', '/sop' => 'sop', '/materials/nutritional-values' => 'composition',
    '/settings/languages' => 'composition', '/allergens/aliases' => 'composition', '/products/cartons/mixed' => 'packaging', '/ppwr/month' => 'bdo_ppwr', '/audit-folder' => 'bdo_ppwr',
    '/audits/packaging-reports' => 'bdo_ppwr', '/workshop/products' => 'products', '/materials/all' => 'materials'];
$bad = [];
foreach ($where as $path => $item) if (Rail::itemFor($path) !== $item || (PageTabs::forPath($path)['key'] ?? null) !== $item) $bad[] = $path;
$check($bad === [], 'each page highlights its new entry and shows its tabs' . ($bad ? ' — ' . implode(', ', $bad) : ''));
$check(PageAccess::keyFor('/recipes') === 'products' && PageAccess::keyFor('/materials/nutritional-values') === 'materials' && PageAccess::keyFor('/ppwr/register') === 'ppwr' && PageAccess::keyFor('/sop') === 'sop',
    'rights unchanged (they follow the address, not the menu)');
$tabs = fn(string $g) => array_column(PageTabs::GROUPS[$g]['tabs'], 1);
$check($tabs('recipes') === ['Produkty gotowe', 'Półprodukty', 'Kompozycje', 'Przegląd miesiąca'] && !in_array('/materials/nutritional-values', array_column(PageTabs::GROUPS['materials']['tabs'], 0), true),
    'Receptury : 4 tabs ; nutritional values no longer under Zakupy');
// [456] Les listes des semi-finis et compositions sont fusionnées dans recipe/overview (les vues supprimées sont ignorées).
$views = array_filter(['App/Views/recipe/recipe/overview.view.php', 'App/Views/recipe/semi_product/overview.view.php', 'App/Views/recipe/composition/overview.view.php', 'App/Views/recipe/calculation.twig', 'App/Views/recipe/history.twig'], fn($f) => is_file(__DIR__ . '/../' . $f));
$check(array_filter($views, fn($f) => str_contains((string) file_get_contents(__DIR__ . '/../' . $f), 'Typ receptury')) === [], 'recipes : the duplicate local tab bar is gone (5 views)');

// Migration 262 : menus propres des postes.
$pdo = new PDO(getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS erp_menu_produkt_test'); $pdo->exec('CREATE DATABASE erp_menu_produkt_test'); $pdo->exec('USE erp_menu_produkt_test');
$pdo->exec('CREATE TABLE n_position_menu (id_position INT NOT NULL, item VARCHAR(32) NOT NULL, open_path VARCHAR(120) NULL, updated_by INT NULL, PRIMARY KEY (id_position, item))');
// Poste 1 : produits ouverts sur les recettes + emballages ouverts sur PPWR ; poste 2 : matières ouvertes sur les valeurs nutritionnelles ; poste 3 : rien du produit.
$pdo->exec("INSERT INTO n_position_menu (id_position, item, open_path) VALUES (1, 'today', NULL), (1, 'products', '/recipes'), (1, 'packaging', '/ppwr/register'),
    (2, 'materials', '/materials/nutritional-values'), (3, 'today', NULL), (3, 'orders', NULL)");
$sql = (string) file_get_contents(__DIR__ . '/../migrations/tfb/262_menu_produkt.sql');
foreach ([1, 2] as $run) foreach (MigrationRunner::splitStatements($sql) as $st) $pdo->exec($st);
$menu = [];
foreach ($pdo->query('SELECT id_position, item, open_path FROM n_position_menu ORDER BY id_position, item')->fetchAll(PDO::FETCH_NUM) as [$p, $i, $o]) $menu[(int) $p][$i] = $o;
$check($menu[1] === ['bdo_ppwr' => '/ppwr/register', 'composition' => null, 'new_products' => null, 'packaging' => null, 'products' => null, 'recipes' => '/recipes', 'today' => null],
    'position with Produkty and Opakowania : gets Receptury (opened on /recipes, as before), Nowe produkty, Skład i etykiety, BDO i PPWR (opened on PPWR)');
$check($menu[2] === ['composition' => '/materials/nutritional-values', 'materials' => null], 'position with Surowce opened on nutritional values : that page now opens from Skład i etykiety');
$check($menu[3] === ['orders' => null, 'today' => null], 'position without product pages : unchanged');
$pdo->exec('DROP DATABASE erp_menu_produkt_test');

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
