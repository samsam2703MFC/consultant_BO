<?php
declare(strict_types=1);

namespace App\Repositories\Workshop;

/**
 * [465] B2 « Nowy produkt » sur la tablette du kierownik : brouillon du produit de test (n_dev_draft), ingrédients du
 * brouillon de recette (n_dev_draft_line), plaques des magasins (n_store_tray). Lit l'ERP (test_product, catégories,
 * surowce, półprodukty, droit « recipe_instructions » du poste) ; le produit de test lui-même passe par DevProductRepository.
 */
final class NewProductRepository extends WorkshopRepository
{
    protected string $table = 'n_dev_draft';

    /** Colonnes du brouillon modifiables depuis la tablette. */
    public const DRAFT_COLUMNS = ['status', 'step', 'name_fr', 'yield_pcs', 'weight_g', 'weight_raw_g', 'bake_state', 'id_main_photo', 'id_cut_photo', 'qc_target_g',
        'qc_tolerance_g', 'id_tray', 'piece_w_mm', 'piece_d_mm', 'gap_mm', 'per_tray', 'ppb', 'bpc', 'pack_type', 'updated_by_employee', 'sent_at', 'sent_by_employee'];

    private ?bool $ready = null;

    /** Migration 277 jouée (tables du brouillon et des plaques) : sinon le reste de l'ERP ignore « Nowy produkt ». */
    public function ready(): bool
    {
        return $this->ready ??= (int) ($this->all("SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME IN ('n_dev_draft', 'n_dev_draft_line', 'n_store_tray')")[0]['n'] ?? 0) === 3;
    }

    /** Droit « recipe_instructions » donné au poste de la personne badgée (le kiosk ne lit pas n_page_access ailleurs). */
    public function employeeHasRight(int $employeeId, string $key): bool
    {
        return (bool) $this->all('SELECT 1 AS x FROM n_prod_employee e JOIN n_page_access a ON a.id_position = e.id_position AND a.page_key = ? WHERE e.id = ?', [$key, $employeeId]);
    }

    public function employeeName(int $employeeId): ?string
    {
        $n = $this->all("SELECT TRIM(CONCAT(COALESCE(pe.name, ''), ' ', COALESCE(pe.surname, ''))) AS n FROM n_prod_employee e
            JOIN production_employee pe ON pe.id = e.id_production_employee WHERE e.id = ?", [$employeeId])[0]['n'] ?? null;
        return $n !== null && $n !== '' ? $n : null;
    }

    // --- Brouillon -------------------------------------------------------------------------------------------------------

    private const DRAFT = "SELECT d.*, tp.name, tp.id_category, tp.id_section, cp.name AS category_name, COALESCE(dp.stage, 'idea') AS stage, dp.id_final_product,
            t.name AS tray_name, t.width_mm AS tray_w, t.depth_mm AS tray_d,
            TRIM(CONCAT(COALESCE(ce.name, ''), ' ', COALESCE(ce.surname, ''))) AS created_by_name,
            TRIM(CONCAT(COALESCE(se.name, ''), ' ', COALESCE(se.surname, ''))) AS sent_by_name
        FROM n_dev_draft d
        JOIN test_product tp ON tp.id = d.id_test_product
        LEFT JOIN category_product cp ON cp.id = tp.id_category
        LEFT JOIN n_dev_product dp ON dp.id_test_product = d.id_test_product
        LEFT JOIN n_store_tray t ON t.id = d.id_tray
        LEFT JOIN n_prod_employee cn ON cn.id = d.created_by_employee LEFT JOIN production_employee ce ON ce.id = cn.id_production_employee
        LEFT JOIN n_prod_employee sn ON sn.id = d.sent_by_employee LEFT JOIN production_employee se ON se.id = sn.id_production_employee";

    public function draft(int $testId): ?array
    {
        if (!$this->ready()) return null;
        return $this->all(self::DRAFT . ' WHERE d.id_test_product = ?', [$testId])[0] ?? null;
    }

    /** Produits en cours sur la tablette (pas encore lancés ni arrêtés), les plus récents d'abord. */
    public function drafts(int $limit = 40): array
    {
        return $this->all(self::DRAFT . " WHERE COALESCE(dp.stage, 'idea') NOT IN ('launched', 'stopped') ORDER BY d.status = 'sent', d.updated_at DESC, d.id_test_product DESC LIMIT " . max(1, $limit));
    }

    public function createDraft(int $testId, int $employeeId): void
    {
        $this->db->prepare('INSERT INTO n_dev_draft (id_test_product, created_by_employee, updated_by_employee) VALUES (?, ?, ?)')->execute([$testId, $employeeId, $employeeId]);
    }

    /** Colonnes données seulement (liste blanche DRAFT_COLUMNS). */
    public function saveDraft(int $testId, array $data): void
    {
        $data = array_intersect_key($data, array_flip(self::DRAFT_COLUMNS));
        if (!$data) return;
        $this->db->prepare('UPDATE n_dev_draft SET ' . implode(', ', array_map(fn($c) => "{$c} = ?", array_keys($data))) . ' WHERE id_test_product = ?')
            ->execute([...array_values($data), $testId]);
    }

    public function setTestProduct(int $testId, string $name, ?int $categoryId): void
    {
        $this->db->prepare('UPDATE test_product SET name = ?, id_category = ? WHERE id = ?')->execute([$name, $categoryId, $testId]);
    }

    // --- Ingrédients du brouillon de recette -------------------------------------------------------------------------------

    /** Lignes avec nom et unité : surowiec (raw_material) ou półprodukt (product_recipe). */
    public function lines(int $testId): array
    {
        return $this->all("SELECT l.id, l.id_raw_material, l.id_recipe, l.quantity, l.sort,
                CASE WHEN l.id_raw_material IS NOT NULL THEN 'material' ELSE 'semi' END AS kind,
                COALESCE(rm.name, NULLIF(TRIM(pr.name), ''), CONCAT('#', COALESCE(l.id_raw_material, l.id_recipe))) AS name, rm.name_fr,
                COALESCE(mu.name, ru.name, '') AS unit
            FROM n_dev_draft_line l
            LEFT JOIN raw_material rm ON rm.id = l.id_raw_material LEFT JOIN unit mu ON mu.id = rm.id_unit
            LEFT JOIN product_recipe pr ON pr.id = l.id_recipe LEFT JOIN unit ru ON ru.id = pr.id_unit
            WHERE l.id_test_product = ? ORDER BY l.sort, l.id", [$testId]);
    }

    /** @param list<array{kind:string, id:int, quantity:float}> $lines */
    public function replaceLines(int $testId, array $lines): void
    {
        $this->db->prepare('DELETE FROM n_dev_draft_line WHERE id_test_product = ?')->execute([$testId]);
        $st = $this->db->prepare('INSERT INTO n_dev_draft_line (id_test_product, id_raw_material, id_recipe, quantity, sort) VALUES (?, ?, ?, ?, ?)');
        foreach (array_values($lines) as $i => $l) {
            $st->execute([$testId, $l['kind'] === 'material' ? $l['id'] : null, $l['kind'] === 'semi' ? $l['id'] : null, $l['quantity'], $i + 1]);
        }
    }

    /** @return array<int, true> identifiants existants (surowce ou półprodukty) parmi ceux donnés */
    public function existing(string $kind, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return [];
        $sql = $kind === 'material' ? 'SELECT id FROM raw_material WHERE id IN (%s)' : 'SELECT id FROM product_recipe WHERE id_type = 2 AND id IN (%s)';
        $out = [];
        foreach ($this->all(sprintf($sql, implode(',', $ids))) as $r) $out[(int) $r['id']] = true;
        return $out;
    }

    /** Recherche : surowce (nom PL / FR) et półprodukty (recettes de type 2), les noms les plus courts d'abord. */
    public function searchItems(string $q, int $limit): array
    {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $limit = max(1, min(50, $limit));
        $materials = $this->all("SELECT 'material' AS kind, rm.id, rm.name, rm.name_fr, COALESCE(u.name, '') AS unit FROM raw_material rm LEFT JOIN unit u ON u.id = rm.id_unit
            WHERE rm.name LIKE ? OR rm.name_fr LIKE ? ORDER BY CHAR_LENGTH(rm.name), rm.name, rm.id LIMIT {$limit}", [$like, $like]);
        $semis = $this->all("SELECT 'semi' AS kind, pr.id, pr.name, NULL AS name_fr, COALESCE(u.name, '') AS unit FROM product_recipe pr LEFT JOIN unit u ON u.id = pr.id_unit
            WHERE pr.id_type = 2 AND pr.name LIKE ? ORDER BY CHAR_LENGTH(pr.name), pr.name, pr.id LIMIT {$limit}", [$like]);
        $all = array_merge($semis, $materials);
        usort($all, fn($a, $b) => [mb_strlen((string) $a['name']), (string) $a['name']] <=> [mb_strlen((string) $b['name']), (string) $b['name']]);
        return array_slice($all, 0, $limit);
    }

    /** @return list<array{id:int, name:string}> catégories de produits */
    public function categories(): array
    {
        return $this->all('SELECT id, name FROM category_product ORDER BY name, id');
    }

    public function categoryExists(int $id): bool
    {
        return (bool) $this->all('SELECT 1 AS x FROM category_product WHERE id = ?', [$id]);
    }

    // --- Plaques des magasins -----------------------------------------------------------------------------------------------

    public function trays(bool $activeOnly = true): array
    {
        if (!$this->ready()) return [];
        return $this->all('SELECT id, name, width_mm, depth_mm, active, sort FROM n_store_tray' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY active DESC, sort, id');
    }

    public function tray(int $id): ?array
    {
        return $this->all('SELECT id, name, width_mm, depth_mm, active FROM n_store_tray WHERE id = ?', [$id])[0] ?? null;
    }

    /** Bureau : plaques modifiées / ajoutées ; une plaque absente de la liste est désactivée (jamais supprimée : brouillons). */
    public function saveTrays(array $rows, ?int $userId): void
    {
        $keep = [];
        $upd = $this->db->prepare('UPDATE n_store_tray SET name = ?, width_mm = ?, depth_mm = ?, active = ?, sort = ?, updated_by = ? WHERE id = ?');
        $ins = $this->db->prepare('INSERT INTO n_store_tray (name, width_mm, depth_mm, active, sort, updated_by) VALUES (?, ?, ?, ?, ?, ?)');
        foreach (array_values($rows) as $i => $r) {
            if ($r['id'] !== null) {
                $upd->execute([$r['name'], $r['width_mm'], $r['depth_mm'], $r['active'] ? 1 : 0, $i + 1, $userId, $r['id']]);
                $keep[] = (int) $r['id'];
            } else {
                $ins->execute([$r['name'], $r['width_mm'], $r['depth_mm'], $r['active'] ? 1 : 0, $i + 1, $userId]);
                $keep[] = (int) $this->db->lastInsertId();
            }
        }
        $this->db->prepare('UPDATE n_store_tray SET active = 0, updated_by = ?' . ($keep ? ' WHERE id NOT IN (' . implode(',', $keep) . ')' : ''))->execute([$userId]);
    }
}
