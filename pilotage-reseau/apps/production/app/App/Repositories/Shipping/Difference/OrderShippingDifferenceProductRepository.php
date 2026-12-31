<?php

namespace App\Repositories\Shipping\Difference;
use App\Core\Helpers\BaseRepository;

/**
 * ShipmentLogModel class
 */
class OrderShippingDifferenceProductRepository extends BaseRepository
{

    protected string $table = 'document_order_shipping_difference_products';

    protected $allowedColumns = [
        'id_document_order_shipping_difference',
        'id_product',
        'product_name',
        'quantity_ordered',
        'price_during_ordering',
        'ordered_total_amount',
        'invoiced_quantity',
        'price_during_invoicing',
        'invoiced_total_amount',
        'difference_reason'
    ];

    public function updateDiffReason($data)
    {
        $sql = "UPDATE document_order_shipping_difference_products SET difference_reason = :difference_reason WHERE id_document_order_shipping_difference = :id_doc AND id_product = :id_product";
        return $this->customUpdate($sql, $data);
    }

    public function getAllByDifferenceId($id)
    {
        $sql = "SELECT * FROM document_order_shipping_difference_products WHERE id_document_order_shipping_difference = :id ORDER BY product_name";
        return $this->query($sql, ['id' => $id]);
    }

    /** @return array<int, array<string, mixed>> */
    public function getPaidProformaProductsByWdt(int $wdtId): array
    {
        // EXISTS : une proforma compte une fois, même si plusieurs commandes du WDT s'y rattachent.
        $sql = "SELECT p.id_product, MAX(p.product_name) AS product_name,
                    SUM(p.quantity) AS quantity_ordered,
                    ROUND(SUM(p.total_price_net) / NULLIF(SUM(p.quantity), 0), 4) AS price_during_ordering,
                    ROUND(SUM(p.total_price_net), 2) AS ordered_total_amount
                FROM document_proforma d
                INNER JOIN document_proforma_product p ON p.id_proforma = d.id
                WHERE LOWER(COALESCE(d.status, '')) = 'paid'
                  AND EXISTS (SELECT 1 FROM customer_order o
                      WHERE o.id_proforma = d.id AND o.id_wdt = :id_wdt AND IFNULL(o.is_freebie, 0) = 0)
                GROUP BY p.id_product
                ORDER BY product_name";
        return $this->rows($sql, $wdtId);
    }

    /** Cartons gratuits (commandes « gratis » de ce WDT) par produit. @return array<int, int> */
    public function getFreeQuantitiesByWdt(int $wdtId): array
    {
        if (!$this->rows('SELECT id FROM customer_order WHERE id_wdt = :id_wdt AND IFNULL(is_freebie, 0) <> 0', $wdtId)) return [];
        $rows = $this->rows("SELECT cop.id_product, SUM(cop.quantity_carton) AS quantity FROM customer_order_product cop
            INNER JOIN customer_order co ON co.id = cop.id_order
            WHERE co.id_wdt = :id_wdt AND IFNULL(co.is_freebie, 0) <> 0 GROUP BY cop.id_product", $wdtId);
        return array_map('intval', array_column($rows, 'quantity', 'id_product'));
    }

    /** Proformas de ce WDT encore à payer. @return list<string> numéros */
    public function getUnpaidProformasByWdt(int $wdtId): array
    {
        return array_map('strval', array_column($this->rows("SELECT d.doc_num FROM document_proforma d
            WHERE LOWER(TRIM(COALESCE(d.status, 'issued'))) NOT IN ('paid', 'cancelled', 'archived')
              AND EXISTS (SELECT 1 FROM customer_order o WHERE o.id_proforma = d.id AND o.id_wdt = :id_wdt AND IFNULL(o.is_freebie, 0) = 0)
            ORDER BY d.id", $wdtId), 'doc_num'));
    }

    /** Une lecture ratée n'est jamais « aucune ligne » : le document réclamerait un faux montant. */
    private function rows(string $sql, int $wdtId): array
    {
        $rows = $this->query($sql, ['id_wdt' => $wdtId]);
        if (!is_array($rows)) throw new \RuntimeException('Nie udało się odczytać pozycji do dokumentu różnic.');
        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    public function getShippedProductsByWdt(int $wdtId): array
    {
        $sql = "SELECT id_product, MAX(name) AS product_name,
                    SUM(quantity) AS invoiced_quantity,
                    ROUND(SUM(total_net) / NULLIF(SUM(quantity), 0), 4) AS price_during_invoicing,
                    ROUND(SUM(total_net), 2) AS invoiced_total_amount
                FROM document_wdt_product
                WHERE id_document_wdt = :id_wdt
                GROUP BY id_product
                ORDER BY product_name";
        return $this->rows($sql, $wdtId);
    }

    /** @param list<array<string, mixed>> $rows */
    public function insertSettlementProducts(int $differenceId, array $rows): bool
    {
        foreach ($rows as $row) {
            $result = $this->insert([
                'id_document_order_shipping_difference' => $differenceId,
                'id_product' => $row['id_product'],
                'product_name' => $row['product_name'],
                'quantity_ordered' => $row['quantity_ordered'],
                'price_during_ordering' => $row['price_during_ordering'],
                'ordered_total_amount' => $row['ordered_total_amount'],
                'invoiced_quantity' => $row['invoiced_quantity'],
                'price_during_invoicing' => $row['price_during_invoicing'],
                'invoiced_total_amount' => $row['invoiced_total_amount'],
            ]);
            if (!$result) {
                return false;
            }
        }
        return true;
    }


    public function updateInvoicedPrice($data)
    {
        $sql = "UPDATE document_order_shipping_difference_products SET
            price_during_invoicing = :price_carton
        WHERE id_document_order_shipping_difference = :id_diff AND id_product = :id_product";
        return $this->customUpdate($sql, $data);
    }

    public function updateProduct($idDifference, $idProduct, $data)
    {
        $data['id_document_order_shipping_difference'] = $idDifference;
        $data['id_product'] = $idProduct;

        /**remove unwanted data */
        if(!empty($this->allowedColumns)){
            foreach ($data as $key => $value){
                if(!in_array($key, $this->allowedColumns))
                {
                    unset($data[$key]);
                }
            }
        }

        $keys = array_keys($data);
        $query = "UPDATE {$this->table} SET ";

        foreach ($keys as $key){
            $query .= $key . " = :" . $key . ", ";
        }

        $query = trim($query, ", ");
        $query .= " where id_document_order_shipping_difference = :id_document_order_shipping_difference AND id_product = :id_product";

        return $this->query($query, $data);
    }
}
