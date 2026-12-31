<?php

namespace App\Repositories\Shipping;

use App\Domain\Client\Order\OpenOrders;
use App\Core\Helpers\BaseRepository;
use App\Repositories\Client\Order\OrderRepository;
use Model;

/**
 * User class
 */
class PaletDeliveryRepository extends BaseRepository
{

    /** Paleta gotowa do dokumentów (1 = w przygotowaniu, 3 = wysłana). */
    public const READY = 2;
    public const SHIPPED = 3;

    protected string $table = 'palets_delivery';

    protected $allowedColumns = [

    ];

    public function getDistinctDateWithoutDocument()
    {
        $sql = "SELECT DISTINCT delivery_date FROM palets_delivery WHERE status = 2 ORDER BY delivery_date DESC";
        return $this->query($sql);
    }

    /**
     * Daty z paletami gotowymi do dokumentów (status 2) — to samo źródło co
     * getDistinctDateWithoutDocument(), z liczbą klientów i palet na dzień.
     */
    public function getReadyDatesSummary()
    {
        $sql = "SELECT delivery_date,
                       COUNT(DISTINCT id_customer) AS clients,
                       COUNT(*)                    AS pallets
                FROM palets_delivery
                WHERE status = 2
                GROUP BY delivery_date
                ORDER BY delivery_date DESC";
        return $this->query($sql);
    }

    public function getDistinctDateWithoutDocumentForComplaint()
    {
        $sql = "SELECT DISTINCT shipping_date 
                FROM carton_stock_complaint
                WHERE status = 1 
                ORDER BY shipping_date DESC";
        return $this->query($sql);
    }

    public function getCustomerByShippingDate($shippingDate)
    {
        $sql = "SELECT DISTINCT 
                    pd.id_customer,
                    cust.company
                FROM palets_delivery pd
                INNER JOIN customer cust
                    ON pd.id_customer = cust.id
                WHERE pd.delivery_date = :shipping_date AND pd.status = 2";
        return $this->query($sql, ['shipping_date' => $shippingDate]);
    }

    /** Palety klienta jeszcze w przygotowaniu tego dnia : nie wejdą do dokumentów. @return list<int> */
    public function openPallets(int $customerId, string $deliveryDate): array
    {
        $rows = $this->query('SELECT id_palet FROM palets_delivery WHERE id_customer = :customer AND delivery_date = :day AND status = 1 ORDER BY id_palet', ['customer' => $customerId, 'day' => $deliveryDate]);
        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id_palet'));
    }

    /**
     * Porównuje to, co obejmą dokumenty : produkty zamówień, które weźmie WDT tego dnia (bez wysłanych i anulowanych),
     * z kartonami na paletach gotowych i jeszcze niewysłanych.
     * Zwraca listę produktów z ilościami: zamówioną i zeskanowaną.
     */
    public function getPendingProductsPreview($shippingDate, $customerId)
    {
        $sql = "SELECT
                    fp.id                                        AS id_product,
                    fp.name                                      AS product_name,
                    COALESCE(ordered.quantity_ordered, 0)        AS quantity_ordered,
                    COALESCE(scanned.quantity_scanned, 0)        AS quantity_scanned,
                    (COALESCE(ordered.quantity_ordered, 0) - COALESCE(scanned.quantity_scanned, 0)) AS quantity_diff
                FROM final_product fp

                LEFT JOIN (
                    SELECT cop.id_product, SUM(cop.quantity_carton) AS quantity_ordered
                    FROM customer_order_product cop
                    WHERE cop.id_order IN (SELECT id FROM customer_order WHERE " . OrderRepository::WDT_ORDERS . ")
                    GROUP BY cop.id_product
                ) ordered ON fp.id = ordered.id_product

                LEFT JOIN (
                    SELECT cs.id_product, COUNT(cs.id_carton) AS quantity_scanned
                    FROM carton_stock cs
                    INNER JOIN carton_pallet_connection cpc ON cs.id_carton = cpc.id_carton
                    INNER JOIN palets_delivery pd           ON cpc.id_palet  = pd.id_palet
                    WHERE pd.id_customer     = :id_customer_scan
                      AND DATE(pd.delivery_date) = :shipping_date_scan
                      AND pd.status = " . self::READY . "
                    GROUP BY cs.id_product
                ) scanned ON fp.id = scanned.id_product

                WHERE ordered.id_product IS NOT NULL OR scanned.id_product IS NOT NULL
                ORDER BY fp.name";

        return $this->query($sql, [
            'id_customer_scan'    => $customerId,
            'shipping_date_scan'  => $shippingDate,
        ] + OrderRepository::wdtOrdersParams($shippingDate, $customerId));
    }

    /**
     * Zwraca inne aktywne daty zamówień klienta (status 1 lub 2, bez WDT),
     * różne od aktualnie wybranej daty wysyłki.
     * Pozwala ostrzec użytkownika, że klient ma zamówienia na inne dni.
     */
    public function getOtherActiveOrderDatesByCustomer($shippingDate, $customerId)
    {
        $sql = "SELECT 
                    DATE(co.expected_shipping_date) AS shipping_date,
                    COUNT(co.id)                    AS order_count
                FROM customer_order co
                WHERE co.id_customer = :id_customer
                  AND " . OpenOrders::sql('co') . "
                  AND DATE(co.expected_shipping_date) != :shipping_date
                GROUP BY DATE(co.expected_shipping_date)
                ORDER BY co.expected_shipping_date ASC";

        return $this->query($sql, [
            'id_customer'   => $customerId,
            'shipping_date' => $shippingDate,
        ]);
    }

    /**
     * Palety, które pojadą : gotowe i jeszcze niewysłane, zablokowane do końca transakcji. Ta sama lista służy WZ, CMR, WDT
     * i zmianie statusu. $lock = false : tylko odczyt (kontrola przed wysyłką). @return list<int>
     */
    public function lockReady(int $customerId, string $deliveryDate, bool $lock = true): array
    {
        $st = $this->db->prepare('SELECT id_palet FROM palets_delivery WHERE delivery_date = ? AND id_customer = ? AND status = ? ORDER BY id_palet' . ($lock ? ' FOR UPDATE' : ''));
        $st->execute([$deliveryDate, $customerId, self::READY]);
        return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Kartony na tych paletach. */
    public function cartonsOn(array $palletIds): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM carton_pallet_connection cpc JOIN carton_stock cs ON cs.id_carton = cpc.id_carton
            WHERE cpc.id_palet IN (' . self::idList($palletIds) . ') LOCK IN SHARE MODE')->fetchColumn();
    }

    /** Oznacza dokładnie te palety jako wysłane ; false, gdy któraś zmieniła się w międzyczasie. */
    public function markShipped(array $palletIds): bool
    {
        $st = $this->db->prepare('UPDATE palets_delivery SET status = ? WHERE id_palet IN (' . self::idList($palletIds) . ') AND status = ?');
        $st->execute([self::SHIPPED, self::READY]);
        return $st->rowCount() === count($palletIds);
    }

    /** Lista identyfikatorów do « IN (…) » ; pusta → 0 (nic). */
    public static function idList(array $ids): string
    {
        return implode(',', array_map('intval', $ids)) ?: '0';
    }

}