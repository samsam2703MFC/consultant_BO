<?php

namespace App\Repositories\Shipping\Difference;
use App\Core\Helpers\BaseRepository;
use App\Domain\Payments\ProformaBalance;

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

    /** Notatka sprawy zamkniętej automatycznie przy kwocie 0 (ShippingIssueService::sync). */
    public const NOTHING_LEFT = 'Zamknięte automatycznie : po przeliczeniu nic nie zostało do rozliczenia.';
    /** Notatka sprawy zamkniętej automatycznie, bo o resztę prosi nieopłacona proforma. */
    public const ON_PROFORMA = 'Zamknięte automatycznie : proforma tej dostawy nie jest jeszcze opłacona i to ona czeka na zapłatę. Sprawa wróci po jej opłaceniu, jeśli zostanie różnica.';

    /** Warunek SQL : notatka $column to jedna z notatek automatycznych (sprawy nie zamknął człowiek). */
    public static function autoNoteSql(string $column): string
    {
        return "COALESCE({$column}, '') IN ('" . self::NOTHING_LEFT . "', '" . self::ON_PROFORMA . "')";
    }

    /** Wpłaty poza kwotami z tabeli różnic (podzapytanie) ; $id = kolumna z numerem dokumentu różnic. */
    public static function receivedSql(string $id): string
    {
        return "COALESCE((SELECT st.received FROM n_shipping_difference_settlement st WHERE st.id_difference = {$id}), 0)";
    }

    /** Sprawa różnic rozliczona przez człowieka : jej dokument już się nie zmienia (zamknięta sama : zmienia się). */
    public static function settledCaseSql(string $id): string
    {
        return "EXISTS (SELECT 1 FROM n_shipping_issue si WHERE si.id_difference = {$id} AND si.status = 'done' AND NOT (si.decision IS NULL AND " . self::autoNoteSql('si.note') . "))";
    }

    /**
     * Wpłaty klienta, których tabela nie pokazuje : część nieopłaconej proformy albo nadpłata opłaconej. Proforma wspólna
     * dla kilku WDT liczy się raz, przy pierwszym.
     */
    public function getReceivedByWdt(int $wdtId): float
    {
        $sum = 0.0;
        foreach ($this->rows("SELECT d.id, LOWER(TRIM(COALESCE(d.status, 'issued'))) AS status,
                (SELECT COALESCE(SUM(p.total_price_net), 0) FROM document_proforma_product p WHERE p.id_proforma = d.id) AS total,
                " . ProformaBalance::paidSql('d.id') . " AS paid
            FROM document_proforma d
            WHERE (SELECT MIN(o.id_wdt) FROM customer_order o WHERE o.id_proforma = d.id AND o.id_wdt > 0 AND IFNULL(o.is_freebie, 0) = 0) = :id_wdt", $wdtId) as $r) {
            $sum += match ($r['status']) {
                'paid' => ProformaBalance::surplus((float) $r['total'], (float) $r['paid']),
                'cancelled', 'archived' => 0.0,
                default => ProformaBalance::of((float) $r['total'], (float) $r['paid'])['paid'],
            };
        }
        return round($sum, 2);
    }

    /**
     * Drugi odjazd tego samego dnia bez własnych zamówień : jego produkty należą do zamówień pierwszego WDT klienta z tego dnia
     * i liczą się w jego dokumencie różnic, chyba że ta sprawa jest już rozliczona.
     * @return ?int dokument różnic pierwszego odjazdu
     */
    public function leadDifferenceOfWdt(int $wdtId): ?int
    {
        if ($this->rows('SELECT id FROM customer_order WHERE id_wdt = :id_wdt LIMIT 1', $wdtId)) return null;
        $rows = $this->rows('SELECT l.id_diff FROM document_wdt w
            JOIN document_wdt f ON f.id_customer = w.id_customer AND f.shipping_date = w.shipping_date AND f.id < w.id
            JOIN shipment_log l ON l.id_wdt = f.id AND l.id_diff > 0
            WHERE w.id = :id_wdt AND EXISTS (SELECT 1 FROM customer_order o WHERE o.id_wdt = f.id)
              AND NOT ' . self::settledCaseSql('l.id_diff') . ' ORDER BY f.id LIMIT 1', $wdtId);
        return $rows ? (int) $rows[0]['id_diff'] : null;
    }

    /** WDT drugich odjazdów rozliczonych w dokumencie różnic tego WDT. @return array<int, string> id => numer */
    public function companionsOfWdt(int $wdtId): array
    {
        return array_column($this->rows('SELECT w.id, w.doc_num FROM shipment_log f
            JOIN n_shipping_difference_settlement s ON s.id_settled_in = f.id_diff
            JOIN shipment_log l ON l.id_diff = s.id_difference
            JOIN document_wdt w ON w.id = l.id_wdt WHERE f.id_wdt = :id_wdt ORDER BY w.id', $wdtId), 'doc_num', 'id');
    }

    /** @return array{received: float, settled_in: ?int, settled_wdt: ?string} */
    public function settlementOf(int $differenceId): array
    {
        $r = $this->rows('SELECT s.received, s.id_settled_in, (SELECT MAX(w.doc_num) FROM shipment_log l JOIN document_wdt w ON w.id = l.id_wdt WHERE l.id_diff = s.id_settled_in) AS wdt
            FROM n_shipping_difference_settlement s WHERE s.id_difference = :id_wdt', $differenceId)[0] ?? null;
        return ['received' => (float) ($r['received'] ?? 0), 'settled_in' => isset($r['id_settled_in']) ? (int) $r['id_settled_in'] : null, 'settled_wdt' => $r['wdt'] ?? null];
    }

    public function storeSettlement(int $differenceId, float $received, ?int $settledIn): void
    {
        $this->db->prepare('DELETE FROM n_shipping_difference_settlement WHERE id_difference = ?')->execute([$differenceId]);
        if ($received == 0.0 && $settledIn === null) return;
        $this->db->prepare('INSERT INTO n_shipping_difference_settlement (id_difference, received, id_settled_in) VALUES (?, ?, ?)')
            ->execute([$differenceId, number_format($received, 2, '.', ''), $settledIn]);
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
