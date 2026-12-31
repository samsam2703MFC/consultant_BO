<?php
namespace App\Repositories\Product\Recipe;

use App\Core\Helpers\BaseRepository;
use App\Exceptions\CustomException;

/**
 * User class
 */
class FlattenedRecipeIngredientRepository extends BaseRepository
{

    protected string $table = 'flattened_recipe_ingredient';

    protected $allowedColumns = [
        'recipe_id',
        'material_id',
        'quantity'
    ];

    protected $fetchAllowedColumns = [
        'recipe_id',
        'material_id',
        'quantity'
    ];

    public function getByMaterialId($materialId)
    {
        return $this->query("SELECT * FROM {$this->table} WHERE material_id = :material_id",
            ['material_id' => $materialId]
        );
    }

    public function deleteAll()
    {
        return $this->query("DELETE FROM {$this->table}");
    }

    public function getIngredientsCostSumByRecipeId($recipeId)
    {
        // [251] Receptura w wadze po obróbce : cena kg użytecznego = cena zakupu ÷ (1 − odpad) — MaterialLoss.
        $sql = "SELECT
                    SUM(fri.quantity * " . \App\Services\Material\MaterialLoss::priceSql('mat') . ") as raw_cost 
                FROM flattened_recipe_ingredient fri 
                INNER JOIN raw_material mat
                    ON fri.material_id = mat.id
                WHERE fri.recipe_id = :recipe_id";
        $res = $this->query($sql, ['recipe_id' => $recipeId]);

        // SUM() zawsze zwraca dokładnie 1 wiersz — gdy brak danych raw_cost = NULL, nie 0 wierszy
        if (empty($res) || $res[0]['raw_cost'] === null) {
            return 0.0;
        }

        return (float) $res[0]['raw_cost'];
    }

    /**
     * Skład i alergeny etykiety : każdy surowiec raz, z największej ilości, z wszystkimi swoimi alergenami w jednym nawiasie.
     * Wartości odżywcze zostają puste : ERP nie ma wartości gotowego wyrobu i nie drukuje wymyślonych.
     * @return array{allergens: string, ingredients: string, nutriscore: string}
     */
    public function getForLabel($recipeId, $langCode)
    {
        $rows = $this->query("SELECT fri.id AS id_ingredient, fri.material_id, fri.quantity, IFNULL(rma.alias, mat.name) AS mat_name, IFNULL(aa.alias, al.code) AS allergen
                FROM flattened_recipe_ingredient fri
                INNER JOIN raw_material mat ON fri.material_id = mat.id
                LEFT JOIN material_allergen_connection mac ON fri.material_id = mac.material_id
                LEFT JOIN allergen al ON mac.allergen_id = al.id
                LEFT JOIN raw_material_alias rma ON mat.id = rma.material_id AND rma.alias_type = 'product_label' AND rma.lang_code = :material_lang
                LEFT JOIN allergen_alias aa ON al.id = aa.allergen_id AND aa.alias_type = 'product_label' AND aa.lang_code = :allergen_lang
                WHERE fri.recipe_id = :recipe_id AND mat.is_part_of_package = 0
                ORDER BY fri.material_id, allergen",
            ['recipe_id' => $recipeId, 'material_lang' => $langCode, 'allergen_lang' => $langCode]) ?: [];

        $materials = [];
        $allergens = [];
        foreach ($rows as $row) {
            $id = (int) $row['material_id'];
            $materials[$id]['name'] ??= (string) $row['mat_name'];
            $materials[$id]['quantity'][(int) $row['id_ingredient']] = (float) $row['quantity'];
            $materials[$id]['allergens'] ??= [];
            if ((string) $row['allergen'] !== '') {
                $materials[$id]['allergens'][(string) $row['allergen']] = true;
                $allergens[(string) $row['allergen']] = true;
            }
        }
        usort($materials, static fn(array $a, array $b): int => array_sum($b['quantity']) <=> array_sum($a['quantity']));
        $allergens = array_map('strval', array_keys($allergens));
        sort($allergens, SORT_STRING | SORT_FLAG_CASE);

        return [
            'allergens' => implode(', ', $allergens),
            'ingredients' => implode(', ', array_map(static fn(array $m): string => $m['name']
                . ($m['allergens'] ? ' (' . implode(', ', array_keys($m['allergens'])) . ')' : ''), $materials)),
            'nutriscore' => '',
        ];
    }
}