<?php
declare(strict_types=1);

namespace App\Repositories\Integration;

use PDO;

/**
 * Produkt zmieniony w ERP : ostatni wynik porównania z katalogiem sieci przestaje obowiązywać (« do sprawdzenia »).
 * Wywoływane w miejscach zapisu final_product, w tej samej transakcji (cofnięty zapis = wynik wraca). Tylko baza ERP,
 * bez sieci ; nigdy nie blokuje zapisu produktu : brak migracji 287 = nic do zrobienia.
 */
final class FranchiseCatalogState
{
    /** Pola produktu, które trafiają do katalogu sieci (ProductExportService). */
    public const FIELDS = ['name', 'id_category', 'active', 'soft_delete', 'weight', 'ppc', 'shelf_life', 'id_recipe', 'storage_info_label', 'prepare_info_label'];

    /** @param array<string, mixed> $changed zapisywane pola ; bez pola katalogu nic się nie dzieje */
    public static function markProduct(PDO $db, int $productId, array $changed): void
    {
        if (!array_intersect(self::FIELDS, array_keys($changed))) return;
        self::execute($db, 'UPDATE n_franchise_catalog_state SET check_status = NULL WHERE product_id = ?', $productId);
    }

    /** Cała kategoria : nazwa kategorii albo aktywność jej produktów. */
    public static function markCategory(PDO $db, int $categoryId): void
    {
        self::execute($db, 'UPDATE n_franchise_catalog_state SET check_status = NULL WHERE product_id IN (SELECT id FROM final_product WHERE id_category = ?)', $categoryId);
    }

    private static function execute(PDO $db, string $sql, int $id): void
    {
        try {
            $db->prepare($sql)->execute([$id]);
        } catch (\PDOException $e) {
            // Zakleszczenie : baza cofnęła już całą transakcję zapisu, nie wolno udawać, że produkt jest zapisany.
            if (($e->errorInfo[1] ?? null) === 1213) throw $e;
            if (($e->errorInfo[0] ?? null) !== '42S02') error_log('[franchise-catalog] ' . $e->getMessage());
        }
    }
}
