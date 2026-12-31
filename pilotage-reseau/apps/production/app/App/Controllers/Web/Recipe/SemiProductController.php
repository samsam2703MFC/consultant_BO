<?php
namespace App\Controllers\Web\Recipe;

use App\Services\Recipe\RecipeCalculationViewService;
use App\Repositories\Workshop\RecipeProducerRepository;
use App\Core\Web\BaseController;
use App\Exceptions\CustomException;
use App\Services\Material\MaterialService;
use App\Services\Recipe\CompositionService;
use App\Services\Recipe\PreparationService;
use App\Services\Recipe\RecipeCompetencyService;
use App\Services\Recipe\RecipeCostRecalculationService;
use App\Services\Recipe\RecipeService;
use App\Services\Recipe\SemiProductService;
use App\Services\Utils\UnitService;

class SemiProductController extends BaseController
{
    private CompositionService $compositionService;
    private MaterialService $materialService;
    private UnitService $unitService;
    private PreparationService $preparationService;
    private RecipeService $recipeService;
    private SemiProductService $semiProductService;

    public function __construct(
        CompositionService $compositionService,
        MaterialService    $materialService,
        UnitService        $unitService,
        PreparationService $preparationService,
        RecipeService      $recipeService,
        SemiProductService $semiProductService,
        private RecipeCostRecalculationService $recipeCostRecalculationService,
        private RecipeCompetencyService $recipeCompetencyService,
        private RecipeCalculationViewService $calculationView,
        private RecipeProducerRepository $producers,
        private \App\Services\Recipe\RecipeExtrasService $extras,
        private \App\Services\Recipe\SemiProductQuickService $quick
    )
    {
        $this->compositionService = $compositionService;
        $this->unitService = $unitService;
        $this->materialService = $materialService;
        $this->preparationService = $preparationService;
        $this->recipeService = $recipeService;
        $this->semiProductService = $semiProductService;
    }

    /**
     * [460] C-13 : GET /ajax/semi-products/quick — dane okna « Nowy półprodukt » (grupy, zakres przydatności) ;
     * POST — jedyne wejście tworzenia półproduktu (lista, asystent produktu, karta produktu), SemiProductQuickService.
     */
    public function ajaxQuickOptions()
    {
        return $this->json(['data' => $this->quick->options()]);
    }

    public function ajaxQuick()
    {
        $in = $this->getJson(\Symfony\Component\HttpFoundation\Request::createFromGlobals()) ?: [];
        try {
            $r = $this->quick->create(is_array($in) ? $in : [], user('id') ? (int) user('id') : null);
        } catch (\Throwable $e) {
            error_log('[semi-quick] ' . $e->getMessage());
            return $this->json(['message' => 'Nie udało się zapisać półproduktu.'], 500);
        }
        if (!$r['ok']) return $this->json(['message' => $r['message'], 'errors' => $r['errors']], $r['status']);
        return $this->json(['message' => $r['message'], 'data' => $r['data']], 201);
    }

    public function editSemiProduct($id)
    {
        $data['units'] = $this->unitService->getSmallUnit();
        $data['materials'] = $this->materialService->getAll();
        $data['preparation_types'] = $this->preparationService->getPreparationTypes();
        $data['compositions'] = $this->compositionService->getAll();
        $data['subrecipes'] = $this->semiProductService->getAll();

        $data['row'] = $this->recipeService->getRecipeBasicData($id);
        $data['old_data']['material_data'] = $this->recipeService->getRecipeMaterials($id);
        $data['old_data']['composition_data'] = $this->recipeService->getRecipeCompositions($id);
        $data['old_data']['preparation_type'] = $this->recipeService->getRecipePreparationType($id);
        $data['producer_groups'] = $this->producers->groups();
        $data['producer'] = $this->producers->forRecipes([(int) $id])[(int) $id] ?? null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $_POST['id_recipe'] = $id;
            $data['old_data'] = $_POST;

            if ($this->semiProductService->validateEdit($_POST)) {
                $dataToUpdate = $_POST;

                $success = $this->handleAction(function () use ($id, $dataToUpdate) {
                    $this->semiProductService->update($id, $dataToUpdate);
                    return true;
                }, default: false);

                if (!empty($success['ok'])) {
                    $this->saveExtras((int) $id, false);
                    header('Location: ' . ROOT . '/semi-products/' . $id . '/calculation');
                    exit;
                }
            }
        }

        $data += $this->extras->formData((int) $id, 'semi', $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : null);
        $this->view("recipe/semi_product/edit", $data);
    }

    public function deleteSemiProduct($id)
    {
        $data['row'] = $this->recipeService->getRecipeBasicData($id);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $success = $this->handleAction(function () use ($id) {
                $this->semiProductService->delete($id);
                return true;
            }, default: false);

            if (!empty($success['ok'])) {
                header('Location: ' . ROOT . '/recipes?type=semi');
                exit;
            }
        }

        $this->view("recipe/semi_product/delete", $data);
    }

    public function calculation($id)
    {
        try {
            $data = $this->calculationView->build((int) $id, 'semi');
        } catch (CustomException $e) {
            http_response_code(404);
            echo 'Nie znaleziono receptury.';
            return;
        }
        if (($_SESSION['recipe_saved']['id'] ?? null) === (int) $id) {
            $data['saved'] = $_SESSION['recipe_saved'];
            unset($_SESSION['recipe_saved']);
        }
        $this->view('recipe/calculation', $data);
    }

    /** Zakładki Przygotowanie i Grupa i kompetencje (instrukcja, kompetencje, grupa) po zapisie składu ; wynik na kalkulacji. */
    private function saveExtras(int $recipeId, bool $isNew): void
    {
        $_SESSION['recipe_saved'] = ['id' => $recipeId, 'new' => $isNew, 'problems' => $this->extras->save($recipeId, $_POST, $isNew, user('id') ? (int) user('id') : null)];
    }
}
