<?php
declare(strict_types=1);
/*
 * Nowy produkt : błędy pól i nieudany zapis widoczne na stronie (view() nadpisywało $data['errors']) ; adres /products.
 * Bez bazy.
 *
 *   php tests/product_save_feedback_test.php
 */
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Controllers\Web\Product\ProductController;
use App\Services\Employee\Section\ProductionSectionService;
use App\Services\Integration\FranchiseApplicationService;
use App\Services\Product\Category\ProductCategoryService;
use App\Services\Product\ProductService;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
if (!defined('ROOT')) define('ROOT', '');
ini_set('error_log', '/dev/null');

$products = new class extends ProductService {
    public mixed $result = false;
    public array $fieldErrors = [];
    public int $inserts = 0;
    public function __construct() {}
    public function validationErrors($data): array { return $this->fieldErrors; }
    public function insert($data) { $this->inserts++; if ($this->result instanceof Throwable) throw $this->result; return $this->result; }
};
$controller = new class extends ProductController {
    public array $shown = [];
    public function __construct() {}
    public function view($name, $data = []) { $this->shown[] = [$name, $this->errors]; }
};
$sections = new class extends ProductionSectionService { public function __construct() {} public function getAll() { return []; } };
$categories = new class extends ProductCategoryService { public function __construct() {} public function findAll() { return []; } };
$franchise = new class extends FranchiseApplicationService { public function __construct() {} public function autoPushTargets(): array { return []; } };
foreach (['productService' => $products, 'franchise' => $franchise, 'productionSectionService' => $sections, 'productCategoryService' => $categories] as $name => $service) {
    (new ReflectionProperty(ProductController::class, $name))->setValue($controller, $service);
}
$_POST = ['name' => 'Produkt', 'id_category' => '1'];

$_SERVER['REQUEST_METHOD'] = 'POST';
$products->fieldErrors = ['name' => 'Wprowadź nazwę'];
$controller->newProduct();
$check(end($controller->shown)[1] === ['name' => 'Wprowadź nazwę'] && $products->inserts === 0, 'błąd pola : widoczny, nic nie zapisane');

$products->fieldErrors = [];
$controller->newProduct();
$check(str_contains(end($controller->shown)[1]['save'] ?? '', 'Nie udało się zapisać produktu') && $products->inserts === 1, 'zapis odrzucony : komunikat zamiast pustej strony');

$products->result = new RuntimeException('SQLSTATE tajne szczegóły');
$controller->newProduct();
$check(isset(end($controller->shown)[1]['save']) && !str_contains(end($controller->shown)[1]['save'], 'SQLSTATE'), 'wyjątek : komunikat bez szczegółów technicznych');

$_SERVER['REQUEST_METHOD'] = 'GET';
$controller->errors = []; // jeden kontroler na żądanie
$controller->newProduct();
$check(end($controller->shown)[1] === [], 'otwarcie formularza : bez błędu');

// Sukces kończy się przekierowaniem (exit) : w osobnym procesie, bez wyświetlenia strony.
if (($argv[1] ?? '') === 'success') {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $products->result = 12;
    register_shutdown_function(function () use ($controller) { echo 'SHOWN=' . count($controller->shown); });
    $controller->newProduct();
    exit(1);
}
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' success', $out, $code);
$check($code === 0 && str_contains(end($out), 'SHOWN=4'), 'zapis udany : przekierowanie, bez ponownego formularza');

$dispatcher = \FastRoute\simpleDispatcher(require __DIR__ . '/../App/Core/Routes/routes.php');
$target = fn(string $path) => $dispatcher->dispatch('GET', $path)[1]['redirect'] ?? null;
$check($target('/products') !== null && $target('/products') === $target('/products/all'), '/products prowadzi do listy produktów ERP jak /products/all');

echo $fail ? "product_save_feedback_test: {$fail} FAIL\n" : "product_save_feedback_test: OK\n";
exit($fail ? 1 : 0);
