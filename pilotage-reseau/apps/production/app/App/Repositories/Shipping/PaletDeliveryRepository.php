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
    /** Karton przełożony albo zeskanowany dwa razy liczy się raz : na ostatniej palecie (alias cpc = carton_pallet_connection). */
    public const LAST_PALLET = 'cpc.id_key = (SELECT MAX(x.id_key) FROM carton_pallet_connection x WHERE x.id_carton = cpc.id_carton)';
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
                      AND " . self::LAST_PALLET . "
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

    /** Palety gotowe i jeszcze niewysłane (tylko odczyt). @return list<int> */
    public function readyIds(int $customerId, string $deliveryDate): array
    {
        $st = $this->db->prepare('SELECT id_palet FROM palets_delivery WHERE delivery_date = ? AND id_customer = ? AND status = ? ORDER BY id_palet');
        $st->execute([$deliveryDate, $customerId, self::READY]);
        return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Palety, które pojadą : te z $ids (readyIds), które nadal są gotowe, zablokowane do końca transakcji. Ta sama lista służy
     * WZ, CMR, WDT i zmianie statusu. readyIds przed transakcją, a to jako jej pierwsze zapytanie : blokada tylko po kluczu
     * głównym (wysyłki różnych klientów nie zakleszczają się), a dalsze odczyty widzą dane sprzed chwili. Miejsce kartonów też
     * stoi do końca : karton przełożony na tablecie między WZ a WDT byłby na jednym dokumencie, a na drugim nie. @return list<int>
     */
    public function lockReady(int $customerId, string $deliveryDate, array $ids): array
    {
        if (!$ids) return [];
        $st = $this->db->prepare('SELECT id_palet FROM palets_delivery FORCE INDEX (PRIMARY) WHERE id_palet IN (' . self::idList($ids) . ') AND delivery_date = ? AND id_customer = ? AND status = ? ORDER BY id_palet FOR UPDATE');
        $st->execute([$deliveryDate, $customerId, self::READY]);
        $locked = array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
        if ($locked) $this->db->query('SELECT x.id_key FROM carton_pallet_connection c JOIN carton_pallet_connection x ON x.id_carton = c.id_carton
            WHERE c.id_palet IN (' . self::idList($locked) . ') LOCK IN SHARE MODE')->fetchAll();
        return $locked;
    }

    /** Kartony na tych paletach. */
    public function cartonsOn(array $palletIds): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM carton_pallet_connection cpc JOIN carton_stock cs ON cs.id_carton = cpc.id_carton
            WHERE cpc.id_palet IN (' . self::idList($palletIds) . ') AND ' . self::LAST_PALLET . ' LOCK IN SHARE MODE')->fetchColumn();
    }

    /**
     * Te z palet, które są już na fakturze WDT (np. tablet otworzył i zamknął paletę po wysyłce). repack : nie wolno jej pominąć,
     * bo przybyło kartonów albo fakturę dostał inny klient (pusta paleta nikomu nie przeszkadza).
     * unsure : liczby się zgadzają tylko dlatego, że część kartonów przełożono, a doszły inne. @return array<int, array{wdt:string, repack:bool, unsure:bool}> paleta → ostatnia faktura
     */
    public function alreadyInvoiced(array $palletIds, int $customerId): array
    {
        $out = [];
        foreach ($this->invoicedContent($palletIds) as $id => $p) {
            $more = array_filter($p['now'], static fn($n, $product) => $n > ($p['sold'][$product] ?? 0), ARRAY_FILTER_USE_BOTH);
            $swapped = array_filter($p['now'], static fn($n, $product) => $n + ($p['gone'][$product] ?? 0) > ($p['sold'][$product] ?? 0), ARRAY_FILTER_USE_BOTH);
            $out[$id] = ['wdt' => $p['wdt'], 'repack' => $p['now'] !== [] && ($p['customer'] !== $customerId || $more !== []), 'unsure' => $swapped !== []];
        }
        return $out;
    }

    /**
     * Kartony, które stoją na tych paletach, a zostały zafakturowane na poprzedniej (brakuje ich tam wobec faktury).
     * @return list<array{pallet:int, from:int, wdt:string, cartons:int}>
     */
    public function movedAfterInvoice(array $palletIds): array
    {
        $moved = $this->db->query('SELECT cpc.id_palet, o.id_palet AS source, cs.id_product, COUNT(DISTINCT cpc.id_carton) AS n
            FROM carton_pallet_connection cpc
            JOIN carton_pallet_connection o ON o.id_carton = cpc.id_carton AND o.id_key < cpc.id_key AND o.id_palet <> cpc.id_palet
            JOIN carton_stock cs ON cs.id_carton = cpc.id_carton
            WHERE cpc.id_palet IN (' . self::idList($palletIds) . ') AND ' . self::LAST_PALLET . '
            GROUP BY cpc.id_palet, o.id_palet, cs.id_product ORDER BY cpc.id_palet, o.id_palet')->fetchAll(\PDO::FETCH_ASSOC);
        $sources = $moved ? $this->invoicedContent(array_unique(array_column($moved, 'source'))) : [];
        $out = [];
        foreach ($moved as $m) {
            $p = $sources[(int) $m['source']] ?? null;
            $missing = $p ? min((int) $m['n'], ($p['sold'][(int) $m['id_product']] ?? 0) - ($p['now'][(int) $m['id_product']] ?? 0)) : 0;
            if ($missing <= 0) continue;
            $key = $m['id_palet'] . '-' . $m['source'];
            $out[$key] = ['pallet' => (int) $m['id_palet'], 'from' => (int) $m['source'], 'wdt' => $p['wdt'], 'cartons' => $missing + ($out[$key]['cartons'] ?? 0)];
        }
        return array_values($out);
    }

    /** Palety z fakturą : ostatni WDT i jego klient, kartony na fakturze (sold), na palecie teraz (now) i przełożone z niej (gone), produkt → liczba. */
    private function invoicedContent(array $palletIds): array
    {
        $ids = self::idList($palletIds);
        $out = [];
        foreach ($this->db->query("SELECT p.id_palette, p.id_product, w.doc_num, w.id_customer, SUM(p.quantity) AS n FROM document_wdt_product p JOIN document_wdt w ON w.id = p.id_document_wdt
            WHERE p.id_palette IN ({$ids}) AND p.id_palette > 0 GROUP BY p.id_palette, w.id, w.doc_num, w.id_customer, p.id_product ORDER BY w.id")->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $id = (int) $r['id_palette'];
            $product = (int) $r['id_product'];
            $sold = $out[$id]['sold'] ?? [];
            $sold[$product] = max($sold[$product] ?? 0, (int) $r['n']);
            $out[$id] = ['wdt' => (string) $r['doc_num'], 'customer' => (int) $r['id_customer'], 'sold' => $sold, 'now' => [], 'gone' => []];
        }
        if (!$out) return [];
        foreach ($this->db->query('SELECT cpc.id_palet, cs.id_product, COUNT(*) AS n FROM carton_pallet_connection cpc JOIN carton_stock cs ON cs.id_carton = cpc.id_carton
            WHERE cpc.id_palet IN (' . self::idList(array_keys($out)) . ') AND ' . self::LAST_PALLET . ' GROUP BY cpc.id_palet, cs.id_product')->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id_palet']]['now'][(int) $r['id_product']] = (int) $r['n'];
        }
        foreach ($this->db->query('SELECT o.id_palet, cs.id_product, COUNT(DISTINCT o.id_carton) AS n FROM carton_pallet_connection o
            JOIN carton_pallet_connection cpc ON cpc.id_carton = o.id_carton AND cpc.id_palet <> o.id_palet JOIN carton_stock cs ON cs.id_carton = o.id_carton
            WHERE o.id_palet IN (' . self::idList(array_keys($out)) . ') AND ' . self::LAST_PALLET . ' GROUP BY o.id_palet, cs.id_product')->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id_palet']]['gone'][(int) $r['id_product']] = (int) $r['n'];
        }
        return $out;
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