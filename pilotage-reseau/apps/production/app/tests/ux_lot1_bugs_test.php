<?php
/**
 * [450] Audit UX du 04.12.2026, lot 1 (bugs vérifiés) : étape 9 de la fiche produit atteignable, liste des recettes en CSV
 * (plus de faux .pdf), liens morts retirés, /test-product-stages et /allergens/aliases sous un droit (pages et écritures
 * ajax), lang="pl", action principale des formulaires en btn-primary (btn-success / btn-warning rendus blancs par ds.css).
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageAccess;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$src = fn(string $f) => (string) file_get_contents(__DIR__ . '/../' . $f);

$js = $src('public/assets/js/workshop/products.js');
$check(str_contains($js, 'const STEPS = 9;') && str_contains($js, "path.match(/^\\/item\\/(\\d+)\\/([1-9])$/)"), 'product card : the router opens the 9 steps (links #/item/{id}/9 no longer fall back to the list)');
$r = $src('App/Views/recipe/recipe/overview.view.php');
$check(str_contains($r, "'receptury_produktow_gotowych.csv'") && !str_contains($r, 'kosztami wytworzenia (PDF)'), 'recipes : the cost list is a CSV, named and labelled as such');
$check(!str_contains($src('App/Views/product/test_product/overview.view.php'), 'synchronizeInFranchisee') && !str_contains($src('App/Views/employee/production/delete.view.php'), '/Employee/production'), 'dead links removed (Prześlij do franczyzy, Powrót to /Employee/production)');
$check(PageAccess::keyFor('/test-product-stages') === 'products' && PageAccess::keyFor('/test-product-stages/3/edit') === 'products' && PageAccess::keyFor('/allergens/aliases') === 'materials',
    'pages without a right before : /test-product-stages (products), /allergens/aliases (materials)');
$check(str_contains($src('App/Controllers/Web/Alias/AllergenController.php'), "canSee(\$userId, '/allergens/aliases')") && str_contains($src('App/Controllers/Web/Product/TestProductStageController.php'), "'/test-product-stages')) return \$this->json(['message' => 'Brak dostępu.'], 403)"),
    'ajax writes of these pages check the same right (App checks pages only)');
foreach (['App/Views/layouts/base.twig', 'App/Views/page_components/header.view.php', 'App/Views/auth/login.view.php'] as $f) $check(str_contains($src($f), '<html lang="pl">'), "{$f} : lang=\"pl\"");
$main = 0;
foreach (['user/new.view.php', 'user/edit.view.php', 'material/material/new.view.php', 'material/material/edit.view.php', 'recipe/_form.view.php', 'client/client/new.view.php', 'client/client/edit.view.php', 'client/order/new.view.php', 'product/product/new.view.php', 'logistics/vehicles.twig'] as $f) {
    $s = $src('App/Views/' . $f);
    if (preg_match('/btn btn-primary[^"]*"[^>]*>(\s*<i[^>]*><\/i>)?\s*(Zapisz|Utwórz|Dodaj pojazd|<\?= \$isNew)/u', $s) || preg_match('/type="submit" class="btn btn-primary/', $s)) $main++;
}
$check($main === 10, 'main action of the forms in btn-primary (create / save visible) : ' . $main . '/10');

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
