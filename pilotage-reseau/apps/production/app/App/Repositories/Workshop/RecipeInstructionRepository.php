<?php
declare(strict_types=1);

namespace App\Repositories\Workshop;

/**
 * [465] Instrukcje receptur : instruction d'une recette (brouillon + instantané publié), étapes, références qualité,
 * raisons, photos en base. Lit l'ERP (recette, produits finis, anciennes étapes texte, photos de la fiche produit) sans
 * jamais l'écrire.
 */
final class RecipeInstructionRepository extends WorkshopRepository
{
    protected string $table = 'n_recipe_instruction';
    protected array $writable = ['id_recipe', 'id_test_product', 'version', 'changed', 'published_json', 'approved_by', 'approved_at', 'updated_by', 'updated_by_employee', 'updated_at'];

    // --- ERP (lecture) --------------------------------------------------------------------------------------------------

    /** Recette : nom (celui du produit fini pour une recette de produit), type (1 kompozycja, 2 półprodukt, 3 produkt). */
    public function recipe(int $recipeId): ?array
    {
        return $this->all('SELECT pr.id, pr.name, pr.id_type, (SELECT fp.name FROM final_product fp WHERE fp.id_recipe = pr.id ORDER BY fp.id LIMIT 1) AS product_name
                           FROM product_recipe pr WHERE pr.id = ?', [$recipeId])[0] ?? null;
    }

    /** Produits finis dont la recette est celle-ci. */
    public function products(int $recipeId): array
    {
        return $this->all('SELECT id, name FROM final_product WHERE id_recipe = ? ORDER BY id', [$recipeId]);
    }

    public function recipeOfProduct(int $productId): ?int
    {
        $v = $this->all('SELECT id_recipe FROM final_product WHERE id = ?', [$productId])[0]['id_recipe'] ?? null;
        return $v !== null ? (int) $v : null;
    }

    /** Anciennes étapes texte : formulaire de la recette, sinon anciennes instructions (comme OutputRepository::recipeSteps). @return list<string> */
    public function textSteps(int $recipeId): array
    {
        $steps = array_column($this->all('SELECT step_description FROM product_recipe_preparation_step WHERE recipe_id = ? ORDER BY step_number, id', [$recipeId]), 'step_description');
        if ($steps) return $steps;
        return array_column($this->all('SELECT prepare_step_desc FROM product_recipe_prepare_instruction_connection WHERE id_recipe = ? ORDER BY prepare_step_num, id', [$recipeId]), 'prepare_step_desc');
    }

    /** Photos d'étape de la fiche produit (n_product_media, emplacements 1–4) des produits de la recette. */
    public function productMediaSteps(int $recipeId): array
    {
        return $this->all('SELECT m.id_final_product, m.slot, m.mime, m.image, m.caption FROM n_product_media m JOIN final_product fp ON fp.id = m.id_final_product
                           WHERE fp.id_recipe = ? AND m.slot BETWEEN 1 AND 4 ORDER BY m.id_final_product, m.slot', [$recipeId]);
    }

    // --- Instruction --------------------------------------------------------------------------------------------------

    public function byRecipe(int $recipeId): ?array
    {
        return $this->all("SELECT i.*, TRIM(COALESCE(NULLIF(u.displayed_name, ''), u.login)) AS approved_by_name,
                                  TRIM(COALESCE(NULLIF(w.displayed_name, ''), w.login)) AS updated_by_name, {$this->employeeName('i.updated_by_employee')} AS updated_by_employee_name
                           FROM n_recipe_instruction i LEFT JOIN user u ON u.id = i.approved_by LEFT JOIN user w ON w.id = i.updated_by
                           WHERE i.id_recipe = ?", [$recipeId])[0] ?? null;
    }

    /** Étapes avec l'origine de leur photo (tablette : prénom et initiale de la personne badgée). */
    public function steps(int $instructionId): array
    {
        return $this->all("SELECT s.*, p.source AS photo_source, p.created_at AS photo_at, {$this->employeeName('p.created_by_employee')} AS photo_by
                           FROM n_recipe_instruction_step s LEFT JOIN n_recipe_instruction_photo p ON p.id = s.id_photo
                           WHERE s.id_instruction = ? ORDER BY s.sort, s.id", [$instructionId]);
    }

    public function qualityRefs(int $instructionId): array
    {
        return $this->all("SELECT q.*, p.source AS photo_source, p.created_at AS photo_at, {$this->employeeName('p.created_by_employee')} AS photo_by
                           FROM n_recipe_quality_ref q LEFT JOIN n_recipe_instruction_photo p ON p.id = q.id_photo
                           WHERE q.id_instruction = ? ORDER BY q.kind, q.sort, q.id", [$instructionId]);
    }

    /** @return list<string> */
    public function reasonCodes(int $instructionId): array
    {
        return array_column($this->all('SELECT r.reason_code FROM n_recipe_instruction_reason r LEFT JOIN n_quality_reason q ON q.code = r.reason_code
                                        WHERE r.id_instruction = ? ORDER BY COALESCE(q.sort, 999), r.reason_code', [$instructionId]), 'reason_code');
    }

    /** Liste commune des raisons « Niedobry » (actives). */
    public function reasons(): array
    {
        return $this->all('SELECT code, label_pl, label_fr FROM n_quality_reason WHERE active = 1 ORDER BY sort, code');
    }

    /**
     * [465] Tablette : le poste de la personne badgée (n_prod_employee.id_position) porte-t-il ce droit (n_page_access) ?
     * Le contexte de la tablette ne lit pas n_page_access : la vérification se fait ici, par poste.
     */
    public function employeeHasRight(int $employeeId, string $pageKey): bool
    {
        return (bool) $this->all('SELECT 1 AS x FROM n_prod_employee e JOIN n_page_access a ON a.id_position = e.id_position AND a.page_key = ?
                                  WHERE e.id = ? LIMIT 1', [$pageKey, $employeeId]);
    }

    /** Raisons actives par code (libellés polonais et français). @return array<string, array{code:string, label_pl:string, label_fr:string}> */
    public function reasonsByCode(): array
    {
        return array_column($this->reasons(), null, 'code');
    }

    public function employeeLabel(?int $employeeId): ?string
    {
        if (!$employeeId) return null;
        return $this->all("SELECT {$this->employeeName('?')} AS n", [$employeeId])[0]['n'] ?? null;
    }

    /** Brouillon, étapes et références réécrits (une transaction dans le service). */
    public function replaceSteps(int $instructionId, array $steps): void
    {
        $this->db->prepare('DELETE FROM n_recipe_instruction_step WHERE id_instruction = ?')->execute([$instructionId]);
        foreach (array_values($steps) as $i => $s) $this->insertStep($instructionId, $i + 1, $s);
    }

    public function insertStep(int $instructionId, int $sort, array $s): int
    {
        // [465] B2 : température, humidité et phase (prep / finish, migration 277) — absentes = NULL / prep. Base sans la
        // migration 277 (tests du lot A) : colonnes d'origine seulement.
        if (!$this->hasStepExtras()) {
            $this->db->prepare('INSERT INTO n_recipe_instruction_step (id_instruction, sort, title, body, tag, minutes, control, value_min, value_max, value_unit, id_photo)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$instructionId, $sort, $s['title'], $s['body'], $s['tag'], $s['minutes'], $s['control'], $s['value_min'], $s['value_max'], $s['value_unit'], $s['photo_id']]);
            return (int) $this->db->lastInsertId();
        }
        $this->db->prepare('INSERT INTO n_recipe_instruction_step (id_instruction, sort, title, body, tag, minutes, temp_c, humidity_pct, phase, control, value_min, value_max, value_unit, id_photo)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$instructionId, $sort, $s['title'], $s['body'], $s['tag'], $s['minutes'], $s['temp_c'] ?? null, $s['humidity_pct'] ?? null, $s['phase'] ?? 'prep',
                $s['control'], $s['value_min'], $s['value_max'], $s['value_unit'], $s['photo_id']]);
        return (int) $this->db->lastInsertId();
    }

    public function nextStepSort(int $instructionId): int
    {
        return (int) ($this->all('SELECT COALESCE(MAX(sort), 0) + 1 AS n FROM n_recipe_instruction_step WHERE id_instruction = ?', [$instructionId])[0]['n'] ?? 1);
    }

    public function replaceQualityRefs(int $instructionId, array $refs): void
    {
        $this->db->prepare('DELETE FROM n_recipe_quality_ref WHERE id_instruction = ?')->execute([$instructionId]);
        $sort = ['good' => 0, 'bad' => 0];
        foreach ($refs as $r) $this->insertQualityRef($instructionId, ++$sort[$r['kind']], $r);
    }

    public function insertQualityRef(int $instructionId, int $sort, array $r): int
    {
        $this->db->prepare('INSERT INTO n_recipe_quality_ref (id_instruction, kind, id_photo, caption, reason_code, sort) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$instructionId, $r['kind'], $r['photo_id'], $r['caption'], $r['reason_code'], $sort]);
        return (int) $this->db->lastInsertId();
    }

    public function countQualityRefs(int $instructionId, string $kind): int
    {
        return (int) ($this->all('SELECT COUNT(*) AS n FROM n_recipe_quality_ref WHERE id_instruction = ? AND kind = ?', [$instructionId, $kind])[0]['n'] ?? 0);
    }

    public function replaceReasons(int $instructionId, array $codes): void
    {
        $this->db->prepare('DELETE FROM n_recipe_instruction_reason WHERE id_instruction = ?')->execute([$instructionId]);
        foreach (array_unique($codes) as $c) $this->addReason($instructionId, $c);
    }

    public function addReason(int $instructionId, string $code): void
    {
        $this->db->prepare('INSERT IGNORE INTO n_recipe_instruction_reason (id_instruction, reason_code) VALUES (?, ?)')->execute([$instructionId, $code]);
    }

    // --- [465] B2 : instruction d'un produit de test (Nowy produkt z tabletu, avant la recette ERP) -----------------------

    private ?bool $stepExtras = null;

    /** Colonnes temp_c / humidity_pct / phase présentes (migration 277). */
    public function hasStepExtras(): bool
    {
        return $this->stepExtras ??= (bool) $this->all("SELECT 1 AS x FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'n_recipe_instruction_step' AND COLUMN_NAME = 'phase'");
    }

    public function byTestProduct(int $testId): ?array
    {
        return $this->all('SELECT * FROM n_recipe_instruction WHERE id_test_product = ?', [$testId])[0] ?? null;
    }

    public function deleteStep(int $instructionId, int $stepId): bool
    {
        $st = $this->db->prepare('DELETE FROM n_recipe_instruction_step WHERE id = ? AND id_instruction = ?');
        $st->execute([$stepId, $instructionId]);
        return $st->rowCount() > 0;
    }

    public function deleteQualityRef(int $instructionId, int $refId): bool
    {
        $st = $this->db->prepare('DELETE FROM n_recipe_quality_ref WHERE id = ? AND id_instruction = ?');
        $st->execute([$refId, $instructionId]);
        return $st->rowCount() > 0;
    }

    /** Lancement : étapes, références et raisons du produit de test ajoutées à la fin de l'instruction de la recette. */
    public function moveContent(int $fromId, int $toId): void
    {
        $offset = $this->nextStepSort($toId) - 1;
        $this->db->prepare('UPDATE n_recipe_instruction_step SET id_instruction = ?, sort = sort + ? WHERE id_instruction = ?')->execute([$toId, $offset, $fromId]);
        foreach (['good', 'bad'] as $kind) {
            $n = $this->countQualityRefs($toId, $kind);
            $this->db->prepare('UPDATE n_recipe_quality_ref SET id_instruction = ?, sort = sort + ? WHERE id_instruction = ? AND kind = ?')->execute([$toId, $n, $fromId, $kind]);
        }
        $this->db->prepare('INSERT IGNORE INTO n_recipe_instruction_reason (id_instruction, reason_code) SELECT ?, reason_code FROM n_recipe_instruction_reason WHERE id_instruction = ?')->execute([$toId, $fromId]);
        $this->db->prepare('DELETE FROM n_recipe_instruction WHERE id = ?')->execute([$fromId]);
    }

    // --- Photos ---------------------------------------------------------------------------------------------------------

    public function insertPhoto(string $mime, string $bytes, string $source, ?int $userId, ?int $employeeId): int
    {
        $st = $this->db->prepare('INSERT INTO n_recipe_instruction_photo (mime, bytes, source, created_by_user, created_by_employee) VALUES (?, ?, ?, ?, ?)');
        $st->bindValue(1, $mime);
        $st->bindValue(2, $bytes, \PDO::PARAM_LOB);
        $st->bindValue(3, $source);
        $st->bindValue(4, $userId);
        $st->bindValue(5, $employeeId);
        $st->execute();
        return (int) $this->db->lastInsertId();
    }

    public function photo(int $id): ?array
    {
        return $this->all('SELECT mime, bytes FROM n_recipe_instruction_photo WHERE id = ?', [$id])[0] ?? null;
    }

    /** @return array<int, true> identifiants existants parmi ceux donnés */
    public function existingPhotos(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) return [];
        $out = [];
        foreach ($this->all('SELECT id FROM n_recipe_instruction_photo WHERE id IN (' . implode(',', $ids) . ')') as $r) $out[(int) $r['id']] = true;
        return $out;
    }

    /** Nom court d'une personne de la tablette : « Anna K. » (n_prod_employee → production_employee de l'ERP). */
    private function employeeName(string $idExpr): string
    {
        return "(SELECT TRIM(CONCAT(pe.name, ' ', LEFT(pe.surname, 1), IF(COALESCE(pe.surname, '') = '', '', '.'))) FROM n_prod_employee e
                 JOIN production_employee pe ON pe.id = e.id_production_employee WHERE e.id = {$idExpr})";
    }
}
