<?php

namespace App\Controllers\Web\Product;

use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Services\Employee\Section\ProductionSectionService;
use App\Services\Product\Category\ProductCategoryService;
use App\Services\Product\ProductService;
use App\Services\Product\Test\TestProductService;
use App\Services\Product\Test\TestProductStatusService;
use App\Services\Product\Test\TestProductTypeService;
use Symfony\Component\HttpFoundation\Request;

class TestProductController extends BaseController
{
    use JsonErrors;

    private TestProductService $testProductService;
    private ProductCategoryService $productCategoryService;
    private ProductionSectionService $productionSectionService;
    private ProductService $productService;
    private TestProductStatusService $testProductStatusService;
    private TestProductTypeService $testProductTypeService;

    public function __construct(
        ProductCategoryService   $productCategoryService,
        ProductionSectionService $productionSectionService,
        ProductService           $productService,
        TestProductService       $testProductService,
        TestProductStatusService $testProductStatusService,
        TestProductTypeService   $testProductTypeService

    )
    {
        $this->productCategoryService = $productCategoryService;
        $this->productionSectionService = $productionSectionService;
        $this->productService = $productService;
        $this->testProductService = $testProductService;
        $this->testProductStatusService = $testProductStatusService;
        $this->testProductTypeService = $testProductTypeService;
    }

    /**
     * [456] Dane produktu testowego (typ, nazwa, kategoria, dział, etykieta) : formularz w karcie nowego produktu
     * (/test-products/{id}/tablet, sekcja « Dane ») ; stara strona edycji przekierowuje na kartę. Status nie jest już
     * edytowany (jeden stan = etap rozwoju) — wartość w bazie zostaje bez zmian.
     */
    public function editProduct($id)
    {
        $card = ROOT . '/test-products/' . (int) $id . '/tablet';
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->testProductService->getById($id)) {
            header('Location: ' . $card);
            exit;
        }
        $fields = array_intersect_key($_POST, array_flip(self::DATA_FIELDS));
        if ($this->testProductService->validate($fields)) {
            $ok = $this->handleAction(fn() => $this->testProductService->update($id, $fields), default: false);
            $_SESSION['test_product_data'] = !empty($ok['ok']) ? ['ok' => true, 'message' => 'Zapisano dane produktu.'] : ['ok' => false, 'message' => 'Nie udało się zapisać danych produktu.'];
        } else {
            $_SESSION['test_product_data'] = ['ok' => false, 'message' => 'Wprowadź nazwę produktu.'];
        }
        header('Location: ' . $card . '#dane');
        exit;
    }

    /** Pola sekcji « Dane » karty (bez statusu). */
    public const DATA_FIELDS = ['id_type', 'name', 'id_category', 'id_section', 'label_type'];

    public function deleteProduct($id)
    {
        $data['row'] = $this->testProductService->getById($id);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {

            $success = $this->handleAction(function () use ($id) {
                return $this->testProductService->delete($id);
            }, default: false);

            if (!empty($success['ok'])) {
                header('Location: ' . ROOT . '/test-products');
                exit;
            }

        }

        $this->view("product/test_product/delete", $data);
    }

    public function overview()
    {
        $data['rows'] = $this->testProductService->findAll();

        $this->view("product/test_product/overview", $data);
    }
}