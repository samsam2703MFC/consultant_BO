<?php

namespace App\Controllers\Web\Product;

use App\Core\Web\BaseController;
use App\Repositories\Client\ClientRepository;
use App\Services\Document\WDTService;
use App\Services\Employee\ProductionEmployeeService;
use App\Services\Employee\Section\ProductionSectionService;
use App\Services\Finances\ClientProductPriceService;
use App\Services\Integration\FranchiseApplicationService;
use App\Services\Organization\PageAccessService;
use App\Services\Product\Category\ProductCategoryService;
use App\Services\Product\ProductService;
use App\Services\Recipe\RecipeService;
use Symfony\Component\HttpFoundation\Request;


/**
 * product class
 */
class ProductController extends BaseController
{

    public function __construct(
        private ProductCategoryService   $productCategoryService,
        private ProductionSectionService $productionSectionService,
        private ProductService $productService,
        private RecipeService $recipeService,
        private ProductionEmployeeService $productionEmployeeService,
        private WDTService $wdtService,
        private ClientProductPriceService $clientProductPriceService,
        private PageAccessService $access,
        private FranchiseApplicationService $franchise
    )
    {
    }



    public function newProduct($idCategory = null)
    {
        $data['production_sections'] = $this->productionSectionService->getAll();
        $data['category_product'] = $this->productCategoryService->findAll();
        $data['catalog_targets'] = array_column($this->franchise->autoPushTargets(), 'name');
        if(!is_null($idCategory)){
            $_POST['id_category'] = $idCategory;
        }

        if ($_SERVER['REQUEST_METHOD'] == "POST") {
            // Przez $this->errors : view() nadpisuje $data['errors'], więc komunikaty nigdy nie docierały na stronę.
            $this->errors = $this->productService->validationErrors($_POST);
            if (!$this->errors) {
                $this->handleAction(function () {
                    $id = $this->productService->insert($_POST);
                    if (!$id) return false;
                    // Dalej w Karcie produktu (tryb, grupa, etapy i czasy) — jedyne miejsce edycji produktu ; created = nowy :
                    // karta wyśle go do katalogu sieci, gdy wysyłka po zapisie jest włączona
                    header('Location: ' . ROOT . ($id && $id !== true ? '/workshop/products#/product/' . (int) $id . '?created=1' : '/workshop/products#/?category=' . (int) $_POST['id_category']));
                    exit;
                }, default: false);
                // Tu tylko po błędzie (sukces kończy się przekierowaniem) ; szczegóły błędu są w logu, nie na stronie.
                $this->errors['save'] = 'Nie udało się zapisać produktu. Sprawdź, czy nie ma go już na liście produktów, i spróbuj ponownie.';
            }
        }

        $this->view("product/product/new", $data);
    }

    /**
     * Jedna karta produktu : edycja zawsze w Karcie produktu (produkt, logistyka, receptura, tryb, grupa,
     * etapy i czasy, zatwierdzenie — z historią i zmianą grupy) ; dawny formularz klasyczny usunięty.
     */
    public function editProduct($id)
    {
        header('Location: ' . ROOT . ($this->productService->first($id) ? '/workshop/products#/product/' . (int) $id : '/workshop/products'));
        exit;
    }

    public function ajaxUpdateProduct($id)
    {
        $request = Request::createFromGlobals();
        $data    = $this->getJson($request);

        if (empty($data)) {
            return $this->json(['message' => 'Brak danych wejściowych'], 400);
        }

        // [339] Aktywny / nieaktywny w ERP : administrator i produkcja (Kierownik produkcji, rola modułu).
        if (array_key_exists('active', $data) && !$this->access->canToggleProducts(user('id') ? (int) user('id') : null)) {
            return $this->json(['message' => 'Włączać i wyłączać produkty może administrator albo produkcja.'], 403);
        }

        $result = $this->productService->update($id, $data);

        return $this->handleAjaxResponse($result, 'Produkt zaktualizowany', 'Nie udało się zaktualizować produktu');
    }

    public function deleteProduct($id)
    {
        $data['row'] = $this->productService->first($id);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $result = $this->handleAction(function () use ($id) {
                $this->productService->delete($id);
                return true;
            }, default: false);

            // handleAction zwraca zawsze tablicę : sukces tylko przy ok (wcześniej błąd też przekierowywał).
            if (!empty($result['ok'])) {
                header('Location: ' . ROOT . '/workshop/products#/?erp=all&category=' . (int) ($data['row']['id_category'] ?? 0));
                exit;
            }
            $this->errors[] = $result['error'] ?? 'Nie udało się usunąć produktu.';
        }

        $this->view("product/product/delete", $data);
    }

}
