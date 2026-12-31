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
    '/hr/recipe-competencies' => '/production-employees',
    '/settings/franchise-price-schedule' => '/price-lists/franchise',
    '/products' => '/workshop/products#/?erp=all',
];
// Adresses d'écriture ou de données sans écran : plus aucune réponse.
$gone = [
    'POST /test-product-stages/new', 'POST /test-product-stages/3/edit', 'POST /test-product-stages/3/delete', 'PATCH /ajax/test-product-stages/prio',
    'POST /ajax/recipes/7/preparation-steps', 'PUT /ajax/recipes/7/preparation-steps/2', 'DELETE /ajax/recipes/7/preparation-steps/2',
    'POST /ajax/recipes/7/preparation-steps/2/move', 'POST /ajax/recipes/7/preparation-steps/reorder',
    'POST /material-suppliers/7/delete',
    'POST /product-categories/4/products/new',
    'GET /ajax/clients/7/franchise-product-snapshot/latest-successful', 'GET /ajax/clients/7/franchise-product-snapshot/latest-attempt',
    'POST /ajax/communication/automations/dispatches/7/retry',
    'GET /ajax/communication/differences/7/compose', 'POST /ajax/communication/payment-reminders/draft',
    'POST /communication/templates/7', 'POST /settings/api-devices/new',
    'GET /ajax/translate/status', 'GET /ajax/settings/ai', 'POST /ajax/test-products/quick',
    'GET /ajax/forecast',
    'POST /ajax/materials/7/recalculate-related-recipe-costs',
    'GET /ajax/recipe-competencies', 'GET /ajax/recipes/7/competencies', 'POST /ajax/recipes/7/competencies/sync',
];
// Fichiers et dossiers supprimés.
$files = [
    'App/Controllers/Web/Product/TestProductStageController.php', 'App/Services/Product/Test/TestProductStageService.php',
    'App/Repositories/Product/Test/TestProductStageRepository.php', 'App/Views/product/test_product_stage',
    'App/Controllers/Web/Recipe/PreparationStepController.php', 'App/Services/Recipe/PreparationStepService.php', 'App/Views/recipe/recipe/preparation-steps.view.php',
    'App/Views/supplier/material/delete.view.php',
    'App/Views/product/price/client_overview.view.php',
    'App/Exceptions/DatabaseException.php', 'App/Models/Client/PriceList/FranchiseProductSnapshotItemModel.php', 'App/Models/Client/PriceList/FranchiseProductSnapshotModel.php',
    'App/Services/Utils/ErpCompanyOtherSettingsService.php', 'App/Repositories/Company/ErpCompanyOtherSettingsRepository.php', 'App/Services/Production/ProductionService.php',
    'App/Services/Production/Cost/CostMediaTypeService.php', 'App/Services/Logistics/Sms/LogOnlySmsTransport.php', 'App/Services/Product/Test/TestProductChangelogService.php',
    'App/Repositories/Material/MaterialAliasRepository.php', 'App/Repositories/Client/Complaint/ComplaintReasonRepository.php', 'App/Repositories/Client/Complaint/FranchiseeFeedbackRepository.php',
    'App/Repositories/Complaint/ComplaintCompensationMethodRepository.php', 'App/Repositories/Analysis/MargeRepository.php', 'App/Repositories/Document/DocumentRepository.php',
    'App/Repositories/Document/Product/ProductCardRepository.php', 'App/Repositories/Product/Recipe/RecipeInstructionRepository.php', 'App/Repositories/Product/Price/FinalProductFranchiseeRepository.php',
    'App/Controllers/_404.php', 'App/Views/pdf/requirement_list.template.php',
    'public/assets/tcpdf', 'public/assets/PHPMailer', 'public/assets/jspdf',
    'App/models',
    'public/assets/vendors/apexcharts', 'public/assets/vendors/chartjs', 'public/assets/vendors/ckeditor',
    'public/assets/vendors/dayjs', 'public/assets/vendors/dragula', 'public/assets/vendors/fontawesome',
    'public/assets/vendors/iconly', 'public/assets/vendors/jquery', 'public/assets/vendors/jquery-datatables',
    'public/assets/vendors/quill', 'public/assets/vendors/rater-js', 'public/assets/vendors/summernote',
    'public/assets/vendors/svg-loaders', 'public/assets/vendors/tinymce', 'public/assets/vendors/toastify',
    'public/assets/js/bootstrap.min.js', 'public/assets/js/bootstrap.min.js.map', 'public/assets/js/vendors.js',
    'public/assets/js/extensions', 'public/assets/js/components/sidebar.js', 'public/assets/js/pages/ui-apexchart.js',
    'public/assets/js/pages/ui-chartjs.js', 'public/assets/js/pages/dashboard.js', 'public/assets/js/pages/form-element-select.js',
    'public/assets/js/pages/horizontal-layout.js', 'public/assets/js/pages/form-editor.js', 'public/assets/css/app.rtl.css',
    'public/assets/css/bootstrap.rtl.css', 'public/assets/css/pages/dripicons.rtl.css', 'public/assets/css/pages/auth.rtl.css',
    'public/assets/scss', 'public/assets/images/samples', 'public/assets/images/faces',
    'public/assets/js/tree_graph', 'public/assets/css/tree_graph',
    'App/Controllers/Web/Recipe/RecipeCompetencyController.php',
    'Bin/cost_analysis_section_smoke.php',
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
// Nom exact dans le dossier : App/models n'est pas App/Models, même sur un disque qui ignore la casse.
foreach ($files as $f) $check(!is_dir(dirname("{$root}/{$f}")) || !in_array(basename($f), scandir(dirname("{$root}/{$f}")), true), "{$f} existe encore");

// Nom sous lequel le code citerait un fichier supprimé : classe complète, nom de vue ou adresse du fichier public.
$names = array_map(fn(string $f) => preg_quote(match (true) {
    str_starts_with($f, 'App/Views/') => substr(preg_replace('/\.(view\.php|twig)$/', '', $f), 10),
    str_starts_with($f, 'App/') => str_replace('/', '\\', preg_replace('/\.php$/', '', $f)),
    default => preg_replace('#^public/#', '', $f),
}, '#') . '(?![\w-])', $files);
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
