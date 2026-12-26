<?php
declare(strict_types=1);
namespace App\Services\Document;

use PDO;
use App\Repositories\Shipping\Difference\OrderShippingDifferenceProductRepository;

/** Preserve the application's calculation, but never convert a failed SELECT to []. */
final class RebuildDifferenceProducts extends OrderShippingDifferenceProductRepository
{
    public array $calculated = [];

    public function query($sql, $data = [])
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($data);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPaidProformaProductsByWdt(int $wdtId): array
    {
        // EXISTS counts each proforma once, even if several orders reference it.
        return $this->query("SELECT p.id_product, MAX(p.product_name) AS product_name,
                SUM(p.quantity) AS quantity_ordered,
                ROUND(SUM(p.total_price_net) / NULLIF(SUM(p.quantity), 0), 4) AS price_during_ordering,
                ROUND(SUM(p.total_price_net), 2) AS ordered_total_amount
            FROM document_proforma d
            JOIN document_proforma_product p ON p.id_proforma = d.id
            WHERE LOWER(COALESCE(d.status, '')) = 'paid'
              AND EXISTS (SELECT 1 FROM customer_order o
                  WHERE o.id_proforma = d.id AND o.id_wdt = :wdt
                    AND IFNULL(o.is_freebie, 0) = 0)
            GROUP BY p.id_product ORDER BY product_name", ['wdt' => $wdtId]);
    }

    public function insertSettlementProducts(int $differenceId, array $rows): bool
    {
        $this->calculated = $rows;
        return true;
    }
}
