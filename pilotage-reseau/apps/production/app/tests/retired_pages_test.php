<?php
/**
 * Pages retirées (docs/pages-retirees.md) : l'ancienne adresse d'une page mène à une page qui existe, l'ancienne adresse
 * d'écriture ne répond plus, et ni le fichier ni son nom ne restent dans le code. Table de routes réelle, sans base.
 */
declare(strict_types=1);
$root = dirname(__DIR__);
require_once $root . '/public/vendor/autoload.php';

use FastRoute\Dispatcher;

// Ancienne page (GET) => adresse ouverte à la place.
$redirects = [
    '/test-product-stages' => '/test-products/pipeline',
    '/test-product-stages/new' => '/test-products/pipeline',
    '/test-product-stages/3/edit' => '/test-products/pipeline',
    '/test-product-stages/3/delete' => '/test-products/pipeline',
    '/recipes/7/preparation-steps' => '/recipe-instructions/7',
    '/compositions/7/preparation-steps' => '/recipe-instructions/7',
    '/material-suppliers/7/delete' => '/material-suppliers/7/edit',
    '/product-categories/4/products/new' => '/products/new',
    '/price-lists/clients' => '/clients',
];
// Adresses d'écriture ou de données sans écran : plus aucune réponse.
$gone = [
    'POST /test-product-stages/new', 'POST /test-product-stages/3/edit', 'POST /test-product-stages/3/delete', 'PATCH /ajax/test-product-stages/prio',
    'POST /ajax/recipes/7/preparation-steps', 'PUT /ajax/recipes/7/preparation-steps/2', 'DELETE /ajax/recipes/7/preparation-steps/2',
    'POST /ajax/recipes/7/preparation-steps/2/move', 'POST /ajax/recipes/7/preparation-steps/reorder',
    'POST /material-suppliers/7/delete',
    'POST /product-categories/4/products/new',
];
// Fichiers et dossiers supprimés.
$files = [
    'App/Controllers/Web/Product/TestProductStageController.php', 'App/Services/Product/Test/TestProductStageService.php',
    'App/Repositories/Product/Test/TestProductStageRepository.php', 'App/Views/product/test_product_stage',
    'App/Controllers/Web/Recipe/PreparationStepController.php', 'App/Services/Recipe/PreparationStepService.php', 'App/Views/recipe/recipe/preparation-steps.view.php',
    'App/Views/supplier/material/delete.view.php',
    'App/Views/product/price/client_overview.view.php',
];
// Noms qui ne doivent plus être cités dans App, Bin et public/assets (expressions régulières).
$names = [
    'TestProductStage(Controller|Service|Repository)', 'product/test_product_stage',
    'PreparationStep(Controller|Service)', 'recipe/recipe/preparation-steps',
    'supplier/material/delete',
    'product/price/client_overview',
];

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { if (!$ok) { echo "FAIL {$label}\n"; $fail++; } };
$routes = FastRoute\simpleDispatcher(require $root . '/App/Core/Routes/routes.php');

foreach ($redirects as $old => $new) {
    [$state, $handler, $vars] = $routes->dispatch('GET', $old) + [null, null, []];
    $target = $state === Dispatcher::FOUND ? (string) ($handler['redirect'] ?? '') : '';
    foreach ($vars ?? [] as $k => $v) $target = str_replace('{' . $k . '}', (string) $v, $target);
    $check($target === $new, "GET {$old} : redirection « {$target} » au lieu de « {$new} »");
    $page = $routes->dispatch('GET', (string) strtok($new, '?#'));
    $check($page[0] === Dispatcher::FOUND && isset($page[1]['controller']), "GET {$old} : la page « {$new} » n'existe pas");
}
foreach ($gone as $line) {
    [$method, $path] = explode(' ', $line);
    $check($routes->dispatch($method, $path)[0] !== Dispatcher::FOUND, "{$line} répond encore");
}
foreach ($files as $f) $check(!file_exists($root . '/' . $f), "{$f} existe encore");

$pattern = '#' . implode('|', $names) . '#';
foreach (['App', 'Bin', 'public/assets', 'public/index.php', 'public/api.php'] as $dir) {
    $it = is_dir("{$root}/{$dir}") ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS)) : [new SplFileInfo("{$root}/{$dir}")];
    foreach ($it as $file) {
        if (!in_array($file->getExtension(), ['php', 'twig', 'js', 'css'], true) || str_contains($file->getPathname(), '/vendors/')) continue;
        if (preg_match($pattern, (string) file_get_contents($file->getPathname()), $m)) $check(false, substr($file->getPathname(), strlen($root) + 1) . " cite encore « {$m[0]} »");
    }
}

echo $fail ? "\n{$fail} FAIL\n" : 'all ok (' . count($redirects) . ' redirections, ' . count($gone) . ' adresses fermées, ' . count($files) . " fichiers)\n";
exit($fail ? 1 : 0);
