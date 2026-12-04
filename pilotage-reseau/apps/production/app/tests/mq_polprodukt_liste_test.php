<?php
declare(strict_types=1);
/*
 * [463] Maquette 1 (C-13) — la liste Receptury › Półprodukty avec les colonnes de la maquette : półprodukt (karta
 * produktu · receptura vN), grupa, która robi, koszt / kg, używany w (n produktów), bouton « Karta ».
 * Demande du 04.12.2026 (« fais la liste Półprodukty avec les colonnes de la maquette »).
 *
 *   php tests/mq_polprodukt_liste_test.php
 *
 * Base : MariaDB locale (TFB_TEST_DSN, défaut mysql:unix_socket=/run/mysqld/mysqld.sock), base erp_mq_polprodukt_liste_test
 * recréée puis supprimée ; tables minimales.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Repositories\Product\Recipe\RecipeRepository;
use App\Services\Recipe\RecipeService;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$src = fn(string $f) => (string) file_get_contents(__DIR__ . '/../' . $f);

// --- Coût ramené à l'unité -------------------------------------------------------------------------------------------
$check(RecipeService::unitCost('105.25', '12.5', 'kg') === [8.42, 'kg'] && RecipeService::unitCost(24.2, 2000, 'g') === [12.1, 'kg'],
    'koszt / kg : partia w kg → koszt ÷ wydajność ; w g → × 1000');
$check(RecipeService::unitCost(6, 3, 'L') === [2.0, 'l'] && RecipeService::unitCost(6, 3000, 'ml') === [2.0, 'l'] && RecipeService::unitCost(5, 10, 'pcs') === [0.5, 'szt'],
    'litry i mililitry → za litr ; sztuki → za sztukę (waga sztuki nieznana : nie zgadujemy kg)');
$check(RecipeService::unitCost(5, 0, 'kg') === [null, null] && RecipeService::unitCost(null, 3, 'kg') === [null, null] && RecipeService::unitCost(5, 3, null) === [null, null],
    'bez wydajności, kosztu albo jednostki : brak kosztu (—), nie 0');

// --- Vue ----------------------------------------------------------------------------------------------------------------
$v = $src('App/Views/recipe/recipe/overview.view.php');
$check(str_contains($v, '<th style="width: 34%">Półprodukt</th>') && str_contains($v, 'Grupa, która robi') && str_contains($v, '<?= $e($costHead) ?></th>') && str_contains($v, 'Używany w')
    && str_contains($v, '>Karta</a>') && str_contains($v, 'data-at-table data-semi-list'), 'vue : colonnes de la maquette, bouton « Karta », recherche de la liste (data-at-table)');
$check(str_contains($v, "'karta produktu' : 'bez karty produktu'") && str_contains($v, "'receptura v' . (int) \$r['version_no']") && str_contains($v, 'nie przypisano') && str_contains($v, 'nieużywany'),
    'vue : sous-titre « karta produktu · receptura vN », groupe non attribué et półprodukt inutilisé dits en mots');
$check(str_contains($v, "\$r['unit_cost'] === null || empty(\$r['has_elements'])"), 'vue : półprodukt sans składniki → « — », pas « 0,00 zł »');
foreach (['Kalkulacja', 'Edytuj (skład, przygotowanie, grupa i kompetencje)', 'Instrukcja', 'Historia', 'Usuń…'] as $a) {
    $check(substr_count($v, $a) >= 2, 'aucune action perdue sur la liste Półprodukty : ' . $a);
}
$check(str_contains($src('App/Controllers/Web/Recipe/RecipeController.php'), "'semi' => \$this->recipeService->getSemiOverview("), 'contrôleur : la liste Półprodukty lit getSemiOverview');
$produkty = null;
if (preg_match('/\$produkty = (fn\(int \$n\) => .*?);\n/s', $v, $m)) $produkty = eval('return ' . $m[1] . ';');
$check($produkty && $produkty(1) === '1 produkt' && $produkty(3) === '3 produkty' && $produkty(6) === '6 produktów' && $produkty(12) === '12 produktów' && $produkty(22) === '22 produkty',
    'pluriel polonais : 1 produkt, 3 produkty, 6 / 12 produktów, 22 produkty');

// --- Base ---------------------------------------------------------------------------------------------------------------
$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "mq_polprodukt_liste_test: PARTIAL (bez bazy : {$e->getMessage()})\n";
    exit($fail ? 1 : 0);
}
$db = 'erp_mq_polprodukt_liste_test';
$pdo->exec("DROP DATABASE IF EXISTS {$db}");
$pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$pdo->exec("USE {$db}");
foreach ([
    'CREATE TABLE product_recipe (id INT PRIMARY KEY, name VARCHAR(80), id_type INT, id_unit INT NULL, yield_quantity DECIMAL(12,3) NULL, precalculated_material_cost DECIMAL(12,4) NULL)',
    'CREATE TABLE product_recipe_connection (id INT AUTO_INCREMENT PRIMARY KEY, parent_recipe_id INT, child_recipe_id INT NULL)',
    "CREATE TABLE n_prod_item (id INT PRIMARY KEY, item_type ENUM('product','semi'), id_recipe INT NULL)",
    'CREATE TABLE n_recipe_version (id INT AUTO_INCREMENT PRIMARY KEY, id_recipe INT, version_no INT)',
    'CREATE TABLE n_prod_group (id INT PRIMARY KEY, name_pl VARCHAR(80), active TINYINT DEFAULT 1)',
    'CREATE TABLE n_recipe_producer (id_recipe INT PRIMARY KEY, id_group INT)',
    'CREATE TABLE flattened_recipe_recipe (recipe_id INT, subrecipe_id INT)',
    'CREATE TABLE final_product (id INT PRIMARY KEY, name VARCHAR(80), id_recipe INT NULL, active TINYINT DEFAULT 1)',
] as $sql) $pdo->exec($sql);
// Półprodukty (typ 2) : 10 w kg, 11 w g (bez grupy, bez karty), 12 w sztukach bez składników, 13 bez wydajności ; kompozycja 20 (typ 1).
$pdo->exec("INSERT INTO product_recipe VALUES (10, 'Ciasto francuskie', 2, 1, 12.5, 105.25), (11, 'Krem patissière', 2, 3, 2000, 24.2),
    (12, 'Zakwas żytni', 2, 5, 10, 5), (13, 'Glazura', 2, 1, 0, 3), (20, 'Kompozycja X', 1, 1, 1, 1),
    (30, 'r A', 3, 5, 1, 1), (31, 'r B', 3, 5, 1, 1), (32, 'r C', 3, 5, 1, 1), (33, 'r D', 3, 5, 1, 1)");
$pdo->exec('INSERT INTO product_recipe_connection (parent_recipe_id, child_recipe_id) VALUES (10, NULL), (11, NULL), (13, NULL)');
$pdo->exec("INSERT INTO n_prod_item VALUES (100, 'semi', 10), (102, 'semi', 12)");
$pdo->exec('INSERT INTO n_recipe_version (id_recipe, version_no) VALUES (10, 1), (10, 2), (10, 3), (10, 4), (12, 1)');
$pdo->exec("INSERT INTO n_prod_group VALUES (1, 'Piekarnia', 1)");
$pdo->exec('INSERT INTO n_recipe_producer VALUES (10, 1), (12, 1)');
// A et B utilisent 10 ; C (inactif) aussi ; D utilise 11, et 10 au travers de 11 (recette aplatie). Ligne 10 → 10 ignorée.
$pdo->exec('INSERT INTO flattened_recipe_recipe VALUES (30, 10), (31, 10), (32, 10), (33, 11), (33, 10), (11, 10), (10, 10), (31, 10)');
$pdo->exec("INSERT INTO final_product VALUES (1, 'Croissant', 30, 1), (2, 'Pain au chocolat', 31, 1), (3, 'Chausson', 32, 0), (4, 'Éclair', 33, 1)");

$svc = (new ReflectionClass(RecipeService::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(RecipeService::class, 'recipeRepository'))->setValue($svc, new RecipeRepository($pdo));
$rows = array_column($svc->getSemiOverview(2), null, 'id');
$check(array_keys($rows) === [10, 13, 11, 12], 'seulement les półprodukty (typ 2), par nom ; la kompozycja n\'y est pas');
$a = $rows[10];
$check($a['group_name'] === 'Piekarnia' && (int) $a['item_id'] === 100 && $a['version_no'] === 4 && abs($a['unit_cost'] - 8.42) < 1e-9 && $a['unit_cost_per'] === 'kg',
    'Ciasto francuskie : Piekarnia, karta 100, receptura v4, 8,42 zł / kg');
$check($a['used_count'] === 3 && $a['used_names'] === 'Croissant, Éclair, Pain au chocolat',
    'używany w : 3 aktywne produkty gotowe (Éclair przez Krem ; Chausson nieaktywny pominięty ; bez podwójnych)');
$b = $rows[11];
$check($b['group_name'] === null && $b['item_id'] === null && $b['version_no'] === null && abs($b['unit_cost'] - 12.1) < 1e-9 && $b['used_count'] === 1,
    'Krem : bez grupy, bez karty, bez wersji, 12,10 zł / kg z partii w gramach, 1 produkt');
$c = $rows[12];
$check(!$c['has_elements'] && $c['unit_cost_per'] === 'szt' && abs($c['unit_cost'] - 0.5) < 1e-9 && $c['used_count'] === 0 && $c['version_no'] === 1,
    'Zakwas : receptura do uzupełnienia, 0,50 zł / szt, nieużywany');
$check($rows[13]['unit_cost'] === null, 'Glazura : wydajność 0 → brak kosztu');

$pdo->exec("DROP DATABASE {$db}");
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
