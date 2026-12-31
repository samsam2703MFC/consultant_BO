<?php


namespace App\Repositories\Product\Category;
use App\Core\Helpers\BaseRepository;
use App\Repositories\Integration\FranchiseCatalogState;

/**
 * Categort model class
 */
class CategoryProductRepository extends BaseRepository
{


    protected string $table = 'category_product';

    protected $allowedColumns = [
        'id',
        'name',
        'target_margin_percentage'
    ];

    /** Wszystkie kategorie produktów z liczbą produktów aktywnych i nieaktywnych (także kategorie bez produktów). */
    public function allWithCounts(): array
    {
        $sql = "SELECT cp.id, cp.name, cp.target_margin_percentage,
                       COALESCE(SUM(fp.active = 1), 0) AS qty_active,
                       COALESCE(SUM(fp.active = 0), 0) AS qty_inactive
                FROM $this->table cp
                LEFT JOIN final_product fp ON fp.id_category = cp.id
                GROUP BY cp.id, cp.name, cp.target_margin_percentage
                ORDER BY cp.name";
        return $this->query($sql) ?: [];
    }

    /** [339] Wszystkie produkty kategorii aktywne / nieaktywne naraz ; zwraca liczbę zmienionych produktów. */
    public function setProductsActive(int $categoryId, bool $active): int
    {
        $stmt = $this->db->prepare('UPDATE final_product SET active = ? WHERE id_category = ? AND active <> ?');
        $stmt->execute([$active ? 1 : 0, $categoryId, $active ? 1 : 0]);
        $changed = $stmt->rowCount();
        if ($changed) FranchiseCatalogState::markCategory($this->db, $categoryId);
        return $changed;
    }

    public function updateCategory($id, array $data)
    {
        $result = $this->update($id, $data);
        if ($result && array_key_exists('name', $data)) FranchiseCatalogState::markCategory($this->db, (int) $id);
        return $result;
    }

    public function createCategory(array $data)
    {
        return $this->insert($data);
    }

}