<?php
/**
 * [456] Audit UX, lot 5 — domaine Produkt (recettes, nouveaux produits, fiche produit, matières et achats) : pages fusionnées
 * (redirections, onglets), une seule édition par donnée, infos répétées retirées, accessibilité. Contrôles statiques et
 * appels purs (sans base « erp »).
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Controllers\Web\Recipe\RecipeController;
use App\Core\Web\{PageAccess, PageTabs, Rail};

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$src = fn(string $f) => (string) file_get_contents(__DIR__ . '/../' . $f);
$active = function (string $path, array $query = []): ?string {
    $g = PageTabs::forPath($path, $query);
    if ($g === null) return null;
    foreach ($g['tabs'] as $t) if ($t['active']) return $g['key'] . ' ' . $t['url'];
    return $g['key'] . ' -';
};

// --- n° 4 : une liste Receptury filtrée par type -----------------------------------------------------------------------
$check(array_column(PageTabs::GROUPS['recipes']['tabs'], 0) === ['/recipes', '/recipes?type=semi', '/recipes?type=composition', '/recipes/month'],
    'Receptury : tabs /recipes, ?type=semi, ?type=composition, month');
$check($active('/recipes') === 'recipes /recipes' && $active('/recipes', ['type' => 'semi']) === 'recipes /recipes?type=semi'
    && $active('/recipes', ['type' => 'composition']) === 'recipes /recipes?type=composition' && $active('/recipes/month') === 'recipes /recipes/month',
    'the tab follows ?type= on /recipes');
$check($active('/semi-products/4/edit') === 'recipes /recipes?type=semi' && $active('/compositions/9/calculation') === 'recipes /recipes?type=composition'
    && $active('/recipes/7/calculation') === 'recipes /recipes' && $active('/semi-products/new') === 'recipes /recipes?type=semi',
    'forms and calculations kept under /semi-products and /compositions highlight their type tab');
$check($active('/workshop/products') === 'products /workshop/products' && $active('/purchasing') === 'materials /purchasing' && $active('/logistics') === 'shipping_day /logistics',
    'other groups : matching unchanged');
$check(Rail::itemFor('/recipes?type=semi') === 'recipes' && PageAccess::keyFor('/recipes?type=semi') === 'products', 'rail entry and right of the typed list unchanged');
$check(RecipeController::listType('semi') === 'semi' && RecipeController::listType('composition') === 'composition' && RecipeController::listType('x') === 'product'
    && RecipeController::listType(['semi']) === 'product' && RecipeController::listType(null) === 'product', 'RecipeController::overview reads ?type= (unknown = finished products)');
$check(str_contains($src('App/Core/Routes/Recipe/SemiProductRoutes.php'), "\$r->addRoute('GET', '/semi-products', ['redirect' => '/recipes?type=semi']);")
    && str_contains($src('App/Core/Routes/Recipe/CompositionRoutes.php'), "\$r->addRoute('GET', '/compositions', ['redirect' => '/recipes?type=composition']);")
    && str_contains($src('App/Core/Routes/Recipe/SemiProductRoutes.php'), "'/semi-products/{id:\\d+}/calculation'"),
    '/semi-products and /compositions redirect to the list ; new / edit / calculation routes per type kept');
$check(!is_file(__DIR__ . '/../App/Views/recipe/semi_product/overview.view.php') && !is_file(__DIR__ . '/../App/Views/recipe/composition/overview.view.php')
    && !is_file(__DIR__ . '/../App/Views/recipe/_tabs.view.php'), 'old list views and the local tab bar removed (one copy)');
$ov = $src('App/Views/recipe/recipe/overview.view.php');
$check(substr_count($ov, 'btn btn-primary') === 1 && str_contains($ov, '<thead>' . "\n" . '                    <tr>') && str_contains($ov, 'visually-hidden">Akcje')
    && str_contains($ov, 'Brak receptur tego typu') && !str_contains($ov, 'competencyModal') && str_contains($ov, "downloadCSV('/ajax/recipes/final-recipes/costs/csv', {}, "),
    'recipe list : one primary action outside the title, <thead><tr>, hidden « Akcje », empty state, no competency window, CSV call fixed');
$form = $src('App/Views/recipe/_form.view.php');
$check(str_contains($form, "'list' => '/recipes?type=semi'") && str_contains($form, 'kompetencje dodaje administrator') && str_contains($form, 'data-form-back')
    && str_contains($form, 'Robi grupa <span class="fw-normal text-muted small">(zapis od razu)</span>') && str_contains($form, '<?php if ($isNew || empty($recipe_id)): ?>'),
    'recipe form : list by type, competency empty state says who adds them, auto-saved column marked, back warns, instruction edited on one page');

// --- n° 7 : « Robi grupa » en lecture seule sur la kalkulacja ------------------------------------------------------------
$calc = $src('App/Views/recipe/calculation.twig');
$check(!str_contains($calc, 'data-producer') && substr_count($calc, 'zmień w recepturze') === 2 && str_contains($calc, 'data-group-id') && !str_contains($calc, 'Rentowności'),
    'calculation : producing group read-only with « zmień w recepturze » (header and components) ; lead time still saved with the current group');
$check(str_contains($calc, 'role="tab"') && str_contains($calc, 'aria-selected') && str_contains($calc, 'rc-caret-btn') && str_contains($calc, 'aria-expanded'),
    'calculation : real ARIA tabs, tree rows open with a button (keyboard)');

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
