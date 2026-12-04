<?php
declare(strict_types=1);
/*
 * [460] Maquette 1 (C-13) — un seul « Nowy półprodukt » : la fenêtre courte (nazwa, grupa, wydajność partii, przydatność,
 * receptura od razu / później) sur la liste Receptury › Półprodukty, dans l'assistant nouveau produit et dans la fiche
 * produit ; un seul point d'entrée serveur POST /ajax/semi-products/quick ; /semi-products/new redirige vers la liste.
 * Le point d'entrée fait tout ce que faisait l'ancien formulaire (surowce, kompozycje, czynności, instrukcja, kompetencje,
 * grupa, retour vers la recette du produit) et crée la fiche du semi-fini.
 *
 *   php tests/mq_polprodukt_test.php
 *
 * Partie base : MariaDB locale (TFB_TEST_DSN, défaut mysql:unix_socket=/run/mysqld/mysqld.sock, root sans mot de passe),
 * base erp_mq_polprodukt_test recréée puis supprimée ; tables n_ reprises de docs/db/n_schema.sql, tables ERP minimales.
 * Les services de recette ERP (aplatissement, coûts, versions) sont remplacés par un double qui enregistre l'appel.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\TransactionManager;
use App\Repositories\Workshop\ItemRepository;
use App\Repositories\Workshop\RecipeProducerRepository;
use App\Services\Recipe\RecipeExtrasService;
use App\Services\Recipe\SemiProductQuickService;
use App\Services\Recipe\SemiProductService;
use App\Services\Workshop\Product\CompositionProducerService;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$src = fn(string $f) => (string) file_get_contents(__DIR__ . '/../' . $f);

// --- Statique : une seule façon de créer -------------------------------------------------------------------------------
$routes = $src('App/Core/Routes/Recipe/SemiProductRoutes.php');
$check(str_contains($routes, "\$r->addRoute('GET', '/semi-products/new', ['redirect' => '/recipes?type=semi&new=1']);")
    && !str_contains($routes, "addRoute('POST', '/semi-products/new'") && substr_count($routes, "'method'     => 'ajaxQuick'") === 1
    && str_contains($routes, "addRoute('GET', '/ajax/semi-products/quick'"),
    'routes : /semi-products/new redirects to the list with the window open ; one creation endpoint (POST /ajax/semi-products/quick)');
$ctrl = $src('App/Controllers/Web/Recipe/SemiProductController.php');
$check(!str_contains($ctrl, 'function newSemiProduct') && !str_contains($ctrl, 'popup_done') && str_contains($ctrl, '$this->quick->create('),
    'controller : old creation page and popup removed ; creation delegated to SemiProductQuickService');
$check(!is_file(__DIR__ . '/../App/Views/recipe/semi_product/new.view.php') && !is_file(__DIR__ . '/../App/Views/recipe/semi_product/popup_done.view.php'),
    'old creation view and popup view removed');
$js = $src('public/assets/js/product/semi-quick.js');
$check(str_contains($js, "'/ajax/semi-products/quick'") && str_contains($js, 'Wydajność partii') && str_contains($js, 'Przydatność')
    && str_contains($js, 'Od razu dodaj składniki (otworzy kartę, zakładka Receptura)') && str_contains($js, "value=\"later\"")
    && str_contains($js, 'Utwórz półprodukt') && substr_count($js, 'btn btn-primary') === 1 && str_contains($js, 'aria-labelledby'),
    'window : name, group, batch yield, shelf life, recipe now / later, one primary action, labelled dialog');
$list = $src('App/Views/recipe/recipe/overview.view.php');
$check(str_contains($list, 'assets/js/product/semi-quick.js') && str_contains($list, 'data-semi-new') && str_contains($list, "q.get('new') === '1'")
    && str_contains($list, 'receptura do uzupełnienia') && str_contains($list, '/workshop/products#/item/<?= (int) $r[\'item_id\'] ?>/4'),
    'list Półprodukty : the button opens the window, ?new=1 opens it, empty recipe tagged, link to the semi card (Receptura)');
$wiz = $src('App/Views/product/product/wizard.twig');
$check(str_contains($wiz, 'assets/js/product/semi-quick.js') && str_contains($wiz, 'SemiQuick.open(') && !str_contains($wiz, 'pwSemiModal')
    && !str_contains($wiz, 'pwSemiMat'), 'product wizard : same window (old modal with its own ingredient list removed)');
$pjs = $src('public/assets/js/workshop/products.js');
$check(substr_count($pjs, 'data-semi-new="${fp}"') === 2 && str_contains($pjs, 'window.SemiQuick.open(') && str_contains($pjs, "location.hash = `#/item/\${sp.item_id}/4`")
    && str_contains($src('App/Views/workshop/products.twig'), 'assets/js/product/semi-quick.js') && str_contains($pjs, '/semi-products/${item.recipe_id}/edit'),
    'product card : both « new semi-product » links open the window ; « od razu » opens the semi card on Receptura, which links to its ingredients');
foreach (['pl', 'fr'] as $l) {
    $d = json_decode($src("public/resources/lang/ui/{$l}/workshop.json"), true);
    $check(is_array($d) && isset($d['bom.edit_semi'], $d['bom.semi_empty']), "workshop.json ({$l}) valid with the semi recipe labels");
}

$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader(__DIR__ . '/../App/Views'), ['autoescape' => 'html']);
$twig->addExtension(new App\Core\Twig\AppExtension([]));
$bad = [];
foreach (['product/product/wizard.twig', 'workshop/products.twig'] as $t) {
    try { $twig->compileSource($twig->getLoader()->getSourceContext($t)); } catch (Throwable $e) { $bad[] = $t . ' : ' . $e->getMessage(); }
}
$check($bad === [], 'touched Twig templates compile' . ($bad ? ' — ' . implode(' ; ', $bad) : ''));

// --- Pur : validation, nombres -----------------------------------------------------------------------------------------
$check(SemiProductQuickService::decimal('12,5') === 12.5 && SemiProductQuickService::decimal('') === null && SemiProductQuickService::decimal('abc') === false
    && SemiProductQuickService::decimal(3) === 3.0 && SemiProductQuickService::cardUrl(7) === '/workshop/products#/item/7/4', 'decimal comma accepted ; card URL = step Receptura');

// --- Base -------------------------------------------------------------------------------------------------------------
$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "database part SKIPPED ({$e->getMessage()})\n";
    echo $fail ? "\n{$fail} FAILED\n" : "\nALL OK\n";
    exit($fail ? 1 : 0);
}
$db = 'erp_mq_polprodukt_test';
$pdo->exec("DROP DATABASE IF EXISTS {$db}");
$pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$pdo->exec("USE {$db}");
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$schema = $src('docs/db/n_schema.sql');
foreach (['n_prod_group', 'n_prod_item', 'n_prod_product_settings', 'n_recipe_producer'] as $t) {
    preg_match('/CREATE TABLE `' . $t . '` \(.*?ENGINE=[^;]*;/s', $schema, $m);
    $pdo->exec($m[0]);
}
$pdo->exec('ALTER TABLE n_recipe_producer ADD COLUMN lead_days INT NULL');
$pdo->exec('ALTER TABLE n_prod_product_settings DROP CONSTRAINT ck_tfb_settings_step');
$pdo->exec('CREATE TABLE product_recipe (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255), id_type INT, is_subrecipe TINYINT, id_unit INT, yield_quantity DECIMAL(10,3))');
$pdo->exec('CREATE TABLE product_recipe_connection (id INT AUTO_INCREMENT PRIMARY KEY, parent_recipe_id INT, child_recipe_id INT NULL, child_ingredient_id INT NULL, quantity DECIMAL(12,4))');
$pdo->exec("CREATE TABLE unit (id INT PRIMARY KEY, name VARCHAR(20))");
$pdo->exec("INSERT INTO unit (id, name) VALUES (1, 'kg'), (5, 'szt')");
$pdo->exec("INSERT INTO n_prod_group (id, code, name_pl, name_fr, sort_order, active) VALUES (61, 'CUK', 'Cukiernia', 'Pâtisserie', 1, 1), (62, 'OLD', 'Stara', 'Ancienne', 2, 0)");
$pdo->exec("INSERT INTO product_recipe (id, name, id_type, is_subrecipe, id_unit, yield_quantity) VALUES (40, 'Krem bazowy', 1, 1, 5, 1)");

// Double du service ERP : insère la recette et ses composants (sans aplatissement ni coûts), garde la validation réelle.
$recipeService = (new ReflectionClass(\App\Services\Recipe\RecipeService::class))->newInstanceWithoutConstructor();
$semi = new class($pdo) extends SemiProductService {
    public array $inserted = [];
    public function __construct(private PDO $p) {}
    public function insert($data)
    {
        $this->inserted[] = $data;
        $this->p->prepare('INSERT INTO product_recipe (name, id_type, is_subrecipe, id_unit, yield_quantity) VALUES (?, 2, 1, 5, 1)')->execute([$data['name']]);
        $id = (int) $this->p->lastInsertId();
        foreach ($data['material_data'] ?? [] as $m) $this->p->prepare('INSERT INTO product_recipe_connection (parent_recipe_id, child_ingredient_id, quantity) VALUES (?, ?, ?)')->execute([$id, $m['id'], $m['quantity']]);
        foreach ($data['composition_data'] ?? [] as $c) $this->p->prepare('INSERT INTO product_recipe_connection (parent_recipe_id, child_recipe_id, quantity) VALUES (?, ?, ?)')->execute([$id, $c['id'], $c['quantity']]);
        return $id;
    }
};
(new ReflectionProperty(SemiProductService::class, 'recipeService'))->setValue($semi, $recipeService);
$materials = new class extends \App\Services\Material\MaterialService { public function __construct() {} public function getAll() { return [['id' => 1, 'name' => 'Mąka'], ['id' => 2, 'name' => 'Cukier']]; } };
$compositions = new class extends \App\Services\Recipe\CompositionService { public function __construct() {} public function getAll() { return [['id' => 40, 'name' => 'Krem bazowy']]; } };
$preparations = new class extends \App\Services\Recipe\PreparationService { public function __construct() {} public function getPreparationTypes() { return [['id' => 3, 'name' => 'Mieszanie']]; } };
$steps = new class extends \App\Repositories\Product\Recipe\PreparationStepRepository {
    public array $rows = [];
    public function __construct() {}
    public function getStepsByRecipeId(int $recipeId): array { return array_values(array_filter($this->rows, fn($r) => $r['recipe_id'] === $recipeId)); }
    public function deleteByRecipe(int $recipeId): void { $this->rows = array_values(array_filter($this->rows, fn($r) => $r['recipe_id'] !== $recipeId)); }
    public function insert(array $data): int|bool { $this->rows[] = $data; return count($this->rows); }
};
$competencies = new class extends \App\Services\Recipe\RecipeCompetencyService {
    public array $synced = [];
    public function __construct() {}
    public function getAll(): array { return [['id' => 5, 'name' => 'Laminowanie'], ['id' => 6, 'name' => 'Temperowanie']]; }
    public function getCompetencyIdsByRecipeId(int $recipeId): array { return $this->synced[$recipeId] ?? []; }
    public function syncRecipeCompetencies(int $recipeId, array $competencyIds): void { $this->synced[$recipeId] = $competencyIds; }
};
$tx = new TransactionManager($pdo);
$producers = new RecipeProducerRepository($pdo);
$items = new ItemRepository($pdo);
$producerService = new CompositionProducerService($producers, $items, $tx);
$extras = new RecipeExtrasService($steps, $competencies, $producers, $producerService, $tx);
$quick = new SemiProductQuickService($semi, $materials, $compositions, $preparations, $extras, $producers, $producerService, $items, $tx);
$count = fn(string $sql) => (int) $pdo->query($sql)->fetchColumn();

$opt = $quick->options();
$check(array_column($opt['groups'], 'name') === ['Cukiernia'] && $opt['shelf_life'] === [1, 3650], 'window options : active groups only, shelf life 1–3650 days');

// Tout ce que faisait l'ancien formulaire, depuis la fiche produit (?for_product=) : composants, czynności, instrukcja, kompetencje, grupa.
$r = $quick->create(['name' => '  Ciasto drożdżowe słodkie ', 'group_id' => '61', 'batch' => '12,5', 'shelf_life_days' => '2', 'recipe' => 'now', 'for_product' => 900,
    'materials' => [['id' => 1, 'quantity' => '0,5'], ['id' => 2, 'quantity' => 120]], 'compositions' => [['id' => 40, 'quantity' => 1]],
    'preparation' => [['id' => 3, 'duration_second' => 300]], 'steps_text' => "1. Wymieszać\n2. Odstawić", 'competency_ids' => [5, 99]], 7);
$d = $r['data'] ?? [];
$sid = (int) ($d['id'] ?? 0);
$ins = $semi->inserted[0] ?? [];
$check($r['ok'] && $r['status'] === 201 && $d['name'] === 'Ciasto drożdżowe słodkie' && $d['recipe'] === 'now' && $d['empty_recipe'] === false,
    'full creation : 201, trimmed name, recipe « now »');
$check(array_column($ins['material_data'] ?? [], 'quantity') === [0.5, 120.0] && array_column($ins['composition_data'] ?? [], 'id') === [40]
    && ($ins['preparation_type'][0] ?? []) === ['id_preparation' => 3, 'name' => 'Mieszanie', 'duration_second' => 300],
    'ingredients (materials with decimal comma, compositions) and preparation passed to the ERP recipe insert, as the old form did');
$check($count("SELECT COUNT(*) FROM product_recipe_connection WHERE parent_recipe_id = {$sid}") === 3, 'recipe components written');
$check(array_column($steps->rows, 'step_description') === ['Wymieszać', 'Odstawić'] && ($competencies->synced[$sid] ?? null) === [5],
    'instruction (one step per line) and known competencies saved (unknown id ignored), as the old form did');
$item = $pdo->query("SELECT i.id, i.item_type, i.base_unit, s.id_primary_group, s.batch_multiple, s.shelf_life_workshop_days FROM n_prod_item i JOIN n_prod_product_settings s ON s.id_item = i.id WHERE i.id_recipe = {$sid}")->fetch();
$check($item && $item['item_type'] === 'semi' && (int) $item['id_primary_group'] === 61 && (float) $item['batch_multiple'] === 12.5 && (float) $item['shelf_life_workshop_days'] === 2.0
    && $count("SELECT id_group FROM n_recipe_producer WHERE id_recipe = {$sid}") === 61,
    'semi card created in the producing group, batch yield and shelf life on the card, producing group on the recipe');
$check($d['item_id'] === (int) $item['id'] && $d['card_url'] === '/workshop/products#/item/' . $item['id'] . '/4' && $d['next'] === '/recipes/new?product=900&add_sfp=' . $sid,
    '« od razu » : semi card on Receptura ; from the product card the product recipe follows with the new semi-product (old ?for_product= path)');

// « Później » : sans composants ni grupe — półprodukt vide, fiche sans groupe.
$before = $count('SELECT COUNT(*) FROM product_recipe');
$r2 = $quick->create(['name' => 'Zakwas żytni', 'recipe' => 'later'], 7);
$d2 = $r2['data'] ?? [];
$check($r2['ok'] && $d2['empty_recipe'] === true && $d2['next'] === null && $d2['group_id'] === null && str_contains($r2['message'], 'Receptura do uzupełnienia')
    && $count('SELECT COUNT(*) FROM product_recipe') === $before + 1, '« później » : semi-product without ingredients, message says the recipe is to complete');
$check($count("SELECT COUNT(*) FROM n_prod_item i JOIN n_prod_product_settings s ON s.id_item = i.id WHERE i.id_recipe = {$d2['id']} AND s.id_primary_group IS NULL AND i.item_type = 'semi'") === 1,
    'every semi-product gets its card (one card per article), even without a group');

// Validation : rien n'est écrit.
$before = $count('SELECT COUNT(*) FROM product_recipe');
$bad = [
    'name' => [['name' => '  '], 'name'],
    'group' => [['name' => 'X', 'group_id' => 62], 'group_id'],
    'batch' => [['name' => 'X', 'batch' => '-1'], 'batch'],
    'batch text' => [['name' => 'X', 'batch' => 'dużo'], 'batch'],
    'shelf' => [['name' => 'X', 'shelf_life_days' => '0'], 'shelf_life_days'],
    'recipe choice' => [['name' => 'X', 'recipe' => 'maybe'], 'recipe'],
    'unknown material' => [['name' => 'X', 'materials' => [['id' => 77, 'quantity' => 1]]], 'materials'],
    'zero quantity' => [['name' => 'X', 'materials' => [['id' => 1, 'quantity' => 0]]], 'materials'],
    'duplicate material' => [['name' => 'X', 'materials' => [['id' => 1, 'quantity' => 1], ['id' => 1, 'quantity' => 2]]], 'materials'],
    'unknown composition' => [['name' => 'X', 'compositions' => [['id' => 41, 'quantity' => 1]]], 'compositions'],
    'unknown preparation' => [['name' => 'X', 'preparation' => [['id' => 9, 'duration_second' => 1]]], 'preparation'],
];
foreach ($bad as $label => [$in, $field]) {
    $res = $quick->create($in, 7);
    $check(!$res['ok'] && $res['status'] === 422 && isset($res['errors'][$field]), "422 on {$label} (field {$field})");
}
$check($count('SELECT COUNT(*) FROM product_recipe') === $before, 'invalid input writes nothing');

// Une erreur après l'insertion annule tout (une transaction).
$pdo->exec('RENAME TABLE n_prod_product_settings TO n_prod_product_settings_off');
$threw = false;
try { $quick->create(['name' => 'Błąd', 'recipe' => 'later'], 7); } catch (Throwable $e) { $threw = true; }
$pdo->exec('RENAME TABLE n_prod_product_settings_off TO n_prod_product_settings');
$check($threw && $count("SELECT COUNT(*) FROM product_recipe WHERE name = 'Błąd'") === 0 && $count("SELECT COUNT(*) FROM n_prod_item i LEFT JOIN product_recipe pr ON pr.id = i.id_recipe WHERE pr.id IS NULL") === 0,
    'failure after the recipe insert rolls everything back (no semi-product without card)');

// Validation ERP réelle : sans composants refusé par défaut, accepté pour « później ».
$check(!$semi->validate(['name' => 'A']) && $semi->validate(['name' => 'A'], false) && !$semi->validate(['name' => 'A', 'material_data' => [['id' => 1, 'quantity' => 0, 'name' => 'M']]], false),
    'SemiProductService::validate : ingredients optional only when asked ; bad quantities still refused');

$pdo->exec("DROP DATABASE {$db}");
echo $fail ? "\n{$fail} FAILED\n" : "\nALL OK\n";
exit($fail ? 1 : 0);
