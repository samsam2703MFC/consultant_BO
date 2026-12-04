<?php

namespace App\Services\Recipe;

use App\Core\Helpers\UnitMapper;
use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Repositories\Product\Recipe\ProductRecipeConnectionRepository;
use App\Repositories\Product\Recipe\ProductRecipePreparationConnection;
use App\Repositories\Product\Recipe\RecipeRepository;
use App\Services\Product\ProductService;

class RecipeService
{
    /** Komunikaty ostatniej walidacji (pokazywane nad formularzem receptury). */
    private array $errors = [];

    public function __construct(
        private RecipeRepository                   $recipeRepository,
        private ProductRecipeConnectionRepository  $productRecipeConnectionRepository,
        private ProductRecipePreparationConnection $productRecipePreparationConnection,
        private TransactionManager                 $transactionManager,
        private ProductService                     $productService,
        private FlattenedRecipeService $flattenedRecipeService,
        private RecipeCostRecalculationService $recipeCostRecalculationService,
        private PredefinedRecipeLabelService $predefinedRecipeLabelService,
        private RecipeVersionService $recipeVersionService
    )
    {
    }


    public function getRecipeCalculation($idRecipe)
    {
        return $this->recipeRepository->getRecipeCalculation($idRecipe);
    }


    public function getRecipeBasicData($idRecipe)
    {
        return $this->recipeRepository->getRecipeBasicData($idRecipe);
    }

    public function getRecipeMaterials($idRecipe)
    {
        return $this->recipeRepository->getRecipeMaterials($idRecipe);
    }

    public function getRecipeCompositions($idRecipe)
    {
        return $this->recipeRepository->getRecipeCompositions($idRecipe);
    }

    public function getRecipePreparationType($idRecipe)
    {
        return $this->recipeRepository->getRecipePreparationType($idRecipe);
    }

    public function getRecipeSummary($id_recipe)
    {
        $total_ingredient_cost = 0;

        if (is_null($id_recipe)) {
            return ['total_ingredient_cost' => $total_ingredient_cost,
                'yield_quantity' => 0,
                'recipe_unit' => 0,
                'ppc' => 0];
        }


        $calculation_arr = $this->getRecipeCalculation($id_recipe);

        if (!empty($calculation_arr)) {
            foreach ($calculation_arr['elements'] as $item) {
//                echo $item['name'] . " => " . $item['calculated_req_price'] . "<br>";
                $total_ingredient_cost += $item['price_for_required_quantity'];
            }
        } else {
            $calculation_arr['yield_quantity'] = 0;
            $calculation_arr['unit_name'] = 0;
            $calculation_arr['ppc'] = 0;
        }

        return ['total_ingredient_cost' => $total_ingredient_cost,
            'yield_quantity' => $calculation_arr['yield_quantity'],
            'recipe_unit' => $calculation_arr['unit_name'],
            'ppc' => $calculation_arr['ppc']];
    }

    public function delete($id)
    {
        return $this->transactionManager->execute(function () use ($id) {

            $recipe = $this->recipeRepository->first(['id' => $id]);
            if($recipe && count($recipe) > 0 && $recipe['id_type'] == 3) {
                $product = $this->productService->getDataByRecipeId($id);
                if (empty($product)) {
                    throw new CustomException("PRODUCT_NOT_FOUND_FOR_RECIPE", 'errors', 404);
                }
                $resUpdateProduct = $this->productService->update($product['id'], ['id_recipe' => null]);
                if (!$resUpdateProduct) {
                    throw new CustomException("UPDATE_PRODUCT_ERROR", 'errors', 500);
                }
            }

            $resDelete = $this->recipeRepository->delete($id);
            if (!$resDelete) {
                throw new CustomException("DELETE_RECIPE_ERROR", 'errors', 500);
            }

            $resDelete = $this->productRecipePreparationConnection->delete($id, 'id_recipe');
            if (!$resDelete) {
                throw new CustomException("DELETE_RECIPE_PREPARATION_CONNECTION_ERROR", 'errors', 500);
            }

            $resDelete = $this->productRecipeConnectionRepository->delete($id, 'parent_recipe_id');
            if (!$resDelete) {
                throw new CustomException("DELETE_RECIPE_CONNECTION_ERROR", 'errors', 500);
            }

            return true;
        });
    }


    public function getAll()
    {
        return $this->recipeRepository->findAll();
    }

    public function getFinalRecipes()
    {
        $res = $this->recipeRepository->getFinalRecipes();
        if(!empty($res)){
            foreach ($res as &$recipe){
                $recipe['unit_name'] = UnitMapper::codeFromId($recipe['id_unit']);
            }
        }

        return $res;
    }
    public function getByType($typeId)
    {
        $res = $this->recipeRepository->getByType($typeId);
        if(!empty($res)){
            foreach ($res as &$recipe){
                $recipe['unit_name'] = UnitMapper::codeFromId($recipe['id_unit']);
            }
        }

        return $res;
    }

    /**
     * [463] Lista Półprodukty (maquette C-13). Koszt surowców partii przeliczony na kg (kg, g) albo na litr (L, ml) ;
     * półprodukt liczony w sztukach : koszt za sztukę (waga sztuki nie jest nigdzie zapisana, nie zgadujemy jej).
     */
    public function getSemiOverview(int $typeId): array
    {
        return array_map(function (array $r): array {
            $r['unit_name'] = UnitMapper::codeFromId($r['id_unit'] !== null ? (int) $r['id_unit'] : null);
            [$r['unit_cost'], $r['unit_cost_per']] = self::unitCost($r['precalculated_material_cost'], $r['yield_quantity'], $r['unit_name']);
            $r['used_count'] = (int) ($r['used_count'] ?? 0);
            $r['version_no'] = $r['version_no'] !== null ? (int) $r['version_no'] : null;
            return $r;
        }, $this->recipeRepository->semiOverview($typeId) ?: []);
    }

    /** @return array{0: ?float, 1: ?string} koszt i jednostka (« kg », « l », « szt ») ; null : brak wydajności albo kosztu. */
    public static function unitCost(mixed $cost, mixed $yield, ?string $unit): array
    {
        $y = (float) $yield;
        if ($cost === null || $cost === '' || $y <= 0) return [null, null];
        $per = (float) $cost / $y;
        return match (strtolower((string) $unit)) {
            'kg' => [$per, 'kg'],
            'g' => [$per * 1000, 'kg'],
            'l' => [$per, 'l'],
            'ml' => [$per * 1000, 'l'],
            'pcs' => [$per, 'szt'],
            default => [null, null],
        };
    }

    public function getAllWithPrice()
    {
        $recipes = $this->recipeRepository->getAllConnectedWithProduct();
        if (!empty($recipes)) {
            foreach ($recipes as &$recipe) {
                $summary = $this->getRecipeSummary($recipe['id']);

                $recipe['raw_price'] = $summary['total_ingredient_cost'];
                $recipe['yield_quantity'] = $summary['yield_quantity'];
                $recipe['unit_name'] = $summary['recipe_unit'];
            }
        }

        return $recipes;
    }

    /**
     * Koszt surowców szkicu receptury (jeszcze niezapisanej), na 1 szt. produktu.
     * Te same zasady co strona kalkulacji (getRecipeCalculation, wydajność 1):
     * surowiec = ilość × cena kg użytecznego (price_per_unit ÷ (1 − odpad)), półprodukt = koszt jego własnej receptury
     * dla potrzebnej ilości (buildRecipeStructure + addTotalCalculatedPrice).
     * Tylko odczyt.
     *
     * @param array<int,int|float> $materials    id surowca => ilość (jednostka bazowa)
     * @param array<int,int|float> $semiProducts id półproduktu => ilość (jednostka półproduktu)
     * @return array{lines: list<array>, total: float, missing: list<string>}
     */
    public function getDraftCost(array $materials, array $semiProducts): array
    {
        $lines = [];
        $missing = [];

        $found = [];
        foreach ($this->recipeRepository->getMaterialsForDraft(array_keys($materials)) as $row) {
            $found[(int) $row['id']] = $row;
        }
        foreach ($materials as $id => $qty) {
            if (!isset($found[$id])) { $missing[] = 'material:' . $id; continue; }
            $ppu = \App\Services\Material\MaterialLoss::usablePrice($found[$id]['price_per_unit'], $found[$id]['waste_perc'] ?? 0);
            $lines[] = [
                'type'     => 'material',
                'id'       => (int) $id,
                'name'     => $found[$id]['name'],
                'quantity' => $qty,
                'unit'     => $found[$id]['unit_name'],
                'price'    => round((float) $qty * $ppu, 2),
            ];
        }

        $found = [];
        foreach ($this->recipeRepository->getSemiProductsForDraft(array_keys($semiProducts)) as $row) {
            $found[(int) $row['id']] = $row;
        }
        foreach ($semiProducts as $id => $qty) {
            if (!isset($found[$id])) { $missing[] = 'semi_product:' . $id; continue; }
            $yield = (float) $found[$id]['yield_quantity'];
            $node = [[
                'type'     => 'sub-recipe',
                'elements' => $this->recipeRepository->buildRecipeStructure($id, $yield > 0 ? $yield : 1.0, (float) $qty, [(int) $id => true]),
            ]];
            $this->recipeRepository->addTotalCalculatedPrice($node);
            $lines[] = [
                'type'     => 'semi_product',
                'id'       => (int) $id,
                'name'     => $found[$id]['name'],
                'quantity' => $qty,
                'unit'     => $found[$id]['unit_name'],
                'price'    => (float) ($node[0]['price_for_required_quantity'] ?? 0),
            ];
        }

        return [
            'lines'   => $lines,
            'total'   => round(array_sum(array_column($lines, 'price')), 2),
            'missing' => $missing,
        ];
    }

    public function validate($data)
    {
        $errors = [];

        if (empty($data['final_product'])) {
            $errors['empty_name'] = "Wybierz produkt";
        }

        if (empty($data['material_data']) && empty($data['sfp_data'])) {
            $errors['empty_ingredients'] = "Brak danych dotyczących składników";
        }
        $errors += $this->ingredientErrors($data, ['material_data', 'sfp_data']);

        $this->errors = $errors;
        if (empty($errors)) {
            return true;
        }

        return false;
    }

    public function errors(): array
    {
        return array_values($this->errors);
    }

    /**
     * Składnik bez ilości : kolumna quantity jest liczbą całkowitą NOT NULL, więc pusty wiersz kończył się błędem zapisu.
     * Wspólne dla receptury produktu (sfp_data) i półproduktu (composition_data).
     */
    public function ingredientErrors(array $data, array $keys): array
    {
        $errors = [];
        foreach ($keys as $key) {
            foreach ((array) ($data[$key] ?? []) as $item) {
                $quantity = trim((string) ($item['quantity'] ?? ''));
                if (!is_numeric($quantity) || (float) $quantity <= 0) {
                    $errors['quantity_' . $key . '_' . (int) ($item['id'] ?? 0)] = 'Podaj ilość większą od zera : ' . ($item['name'] ?? '#' . (int) ($item['id'] ?? 0));
                }
            }
        }
        return $errors;
    }

    public function insert($data)
    {
        $idRecipe = $this->transactionManager->execute(function () use ($data) {
            $resInsert = $this->recipeRepository->insert([
                'name' => null,
                'description' => '',
                'id_type' => 3,
                'is_subrecipe' => 1,
                'id_unit' => 5,
                'yield_quantity' => 1,
                'precalculated_material_cost' => 0
            ]);
            if (!$resInsert) {
                throw new CustomException("INSERT_RECIPE_ERROR", 'errors', 500);
            }

            $idRecipe = $resInsert;

            if (isset($data['material_data'])) {
                $resInsertMaterialForRecipe = $this->productRecipeConnectionRepository->insertMaterialForRecipe($idRecipe, $data['material_data']);
                if (!$resInsertMaterialForRecipe) {
                    throw new CustomException("INSERT_MATERIAL_FOR_RECIPE_CONNECTION_ERROR", 'errors', 500);
                }
            }

            if (isset($data['sfp_data'])) {
                $resInsertSemiProductRecipe = $this->productRecipeConnectionRepository->insertSemiProductForRecipe($idRecipe, $data['sfp_data']);
                if (!$resInsertSemiProductRecipe) {
                    throw new CustomException("INSERT_RECIPE_PREPARATION_CONNECTION_ERROR", 'errors', 500);
                }
            }

            if (isset($data['preparation_type'])) {
                $resInsertPreparationForRecipe = $this->productRecipePreparationConnection->insertForRecipe($idRecipe, $data['preparation_type']);
                if (!$resInsertPreparationForRecipe) {
                    throw new CustomException("INSERT_RECIPE_PREPARATION_CONNECTION_ERROR", 'errors', 500);
                }
            }

            $resUpdate = $this->productService->update($data['final_product'], ['id_recipe' => $idRecipe]);
            if (!$resUpdate) {
                throw new CustomException("UPDATE_PRODUCT_ERROR", 'errors', 500);
            }


            return $idRecipe;
        });

        if($idRecipe){

            $resFlat = $this->flattenedRecipeService->flatForSingle($idRecipe, false);
            if (!$resFlat) {
                throw new CustomException("FLATTEN_RECIPE_ERROR", 'errors', 500);
            }

            $resPredefinedLabel = $this->predefinedRecipeLabelService->buildForRecipe($idRecipe, "fr");
            if(!$resPredefinedLabel){
                throw new CustomException("BUILD_PREDEFINED_LABEL_ERROR", 'errors', 500);
            }

            $resRecalc = $this->recipeCostRecalculationService->recalculateForRecipe($idRecipe, false);
            if (!$resRecalc) {
                throw new CustomException("RECALCULATE_RECIPE_COST_ERROR", 'errors', 500);
            }
        }

        return $idRecipe;
    }

    public function update($id, $data)
    {
        // wersja receptury sprzed zmiany (składniki są zastępowane w transakcji)
        $this->recipeVersionService->changing((int) $id);
        $resp = $this->transactionManager->execute(function () use ($id, $data) {

            $resDelete = $this->productRecipeConnectionRepository->delete($id, 'parent_recipe_id');
            if (!$resDelete) {
                throw new CustomException("DELETE_RECIPE_CONNECTION_ERROR", 'errors', 500);
            }

            if (isset($data['material_data'])) {
                $resInsertMaterialForRecipe = $this->productRecipeConnectionRepository->insertMaterialForRecipe($id, $data['material_data']);
                if (!$resInsertMaterialForRecipe) {
                    throw new CustomException("INSERT_MATERIAL_FOR_RECIPE_CONNECTION_ERROR", 'errors', 500);
                }
            }

            if (isset($data['sfp_data'])) {
                $resInsertSemiProductRecipe = $this->productRecipeConnectionRepository->insertSemiProductForRecipe($id, $data['sfp_data']);
                if (!$resInsertSemiProductRecipe) {
                    throw new CustomException("INSERT_RECIPE_PREPARATION_CONNECTION_ERROR", 'errors', 500);
                }
            }


            $resDeletePreparation = $this->productRecipePreparationConnection->delete($id, 'id_recipe');
            if (!$resDeletePreparation) {
                throw new CustomException("DELETE_RECIPE_PREPARATION_CONNECTION_ERROR", 'errors', 500);
            }

            if (isset($data['preparation_type'])) {
                $resInsertPreparationForRecipe = $this->productRecipePreparationConnection->insertForRecipe($id, $data['preparation_type']);
                if (!$resInsertPreparationForRecipe) {
                    throw new CustomException("INSERT_RECIPE_PREPARATION_CONNECTION_ERROR", 'errors', 500);
                }
            }

            return true;
        });

        if($resp){
            $resFlat = $this->flattenedRecipeService->flatForSingle($id, false);
            if (!$resFlat) {
                throw new CustomException("FLATTEN_RECIPE_ERROR", 'errors', 500);
            }

            $resPredefinedLabel = $this->predefinedRecipeLabelService->buildForRecipe($id, "fr");
            if(!$resPredefinedLabel){
                throw new CustomException("BUILD_PREDEFINED_LABEL_ERROR", 'errors', 500);
            }

            $resRecalc = $this->recipeCostRecalculationService->recalculateForRecipe($id, false);
            if (!$resRecalc) {
                throw new CustomException("RECALCULATE_RECIPE_COST_ERROR", 'errors', 500);
            }
        }

        return $resp;
    }

    public function validateEdit($data)
    {
        $errors = [];

        if (empty($data['material_data']) && empty($data['sfp_data'])) {
            $errors['empty_ingredients'] = "Brak danych dotyczących składników";
        }

        if (empty($data['id_recipe'])) {
            $errors['empty_id'] = "Brak id receptury";
        }
        $errors += $this->ingredientErrors($data, ['material_data', 'sfp_data']);

        $this->errors = $errors;
        if (empty($errors)) {
            return true;
        }

        return false;
    }

    public function getRecipeSFP($idRecipe)
    {
        return $this->recipeRepository->getRecipeSFP($idRecipe);
    }
}