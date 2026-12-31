<?php
declare(strict_types=1);

namespace App\Repositories\Forecast;

use App\Domain\Client\Order\CustomerOrderStatus;
use App\Repositories\Workshop\WorkshopRepository;

/**
 * Plan zapasu na okres : zatwierdzone plany (n_stock_plan, jeden na okres) i dane, których nie ma w ForecastRepository
 * (kartony tygodnia z częścią w okresie, pierwsza wysyłka klienta, sklep sieci, DLC i « nie mrozić » z karty produktu).
 */
final class StockPlanRepository extends WorkshopRepository
{
    protected string $table = 'n_stock_plan';

    /** Zatwierdzony plan okresu (z założeniami) albo null. */
    public function forPeriod(string $from, string $to): ?array
    {
        return $this->all("SELECT p.id, p.period_from, p.period_to, p.build_from, p.params, p.cartons, p.peak_stock, p.note, p.approved_at,
                    COALESCE(NULLIF(TRIM(u.displayed_name), ''), u.login) AS approved_by_name
                FROM n_stock_plan p LEFT JOIN user u ON u.id = p.approved_by WHERE p.period_from = ? AND p.period_to = ?", [$from, $to])[0] ?? null;
    }

    /** @return list<array> zatwierdzone plany okresów, które jeszcze trwają albo dopiero będą (bez zdjęcia liczb) */
    public function recent(string $today, int $limit = 8): array
    {
        return $this->all("SELECT p.id, p.period_from, p.period_to, p.build_from, p.cartons, p.peak_stock, p.approved_at,
                    COALESCE(NULLIF(TRIM(u.displayed_name), ''), u.login) AS approved_by_name
                FROM n_stock_plan p LEFT JOIN user u ON u.id = p.approved_by WHERE p.period_to >= ? ORDER BY p.approved_at DESC LIMIT " . max(1, min(50, $limit)), [$today]);
    }

    /** Zatwierdzenie : nowe albo ponowne (ten sam okres, nowe liczby). */
    public function save(array $row): int
    {
        $cols = ['period_from', 'period_to', 'build_from', 'params', 'cartons', 'peak_stock', 'payload', 'note', 'approved_at', 'approved_by'];
        $row = array_intersect_key($row, array_flip($cols));
        $names = array_keys($row);
        $sql = 'INSERT INTO n_stock_plan (' . implode(', ', $names) . ') VALUES (' . implode(', ', array_fill(0, count($names), '?')) . ')
                ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(fn($c) => "{$c} = VALUES({$c})", array_diff($names, ['period_from', 'period_to'])));
        $this->db->prepare($sql)->execute(array_values($row));
        return (int) ($this->all('SELECT id FROM n_stock_plan WHERE period_from = ? AND period_to = ?', [$row['period_from'], $row['period_to']])[0]['id'] ?? 0);
    }

    /**
     * Kartony zamówień na produkt, klienta i tydzień wysyłki — te same filtry co ForecastRepository::cartonsByClient —
     * z częścią, która wypada w dniach [$inFrom, $inTo] (okres rzadko zaczyna się w poniedziałek).
     * @return list<array{product_id:int, client_id:int, monday:string, cartons:float, in_period:float}>
     */
    public function cartonsInPeriod(string $from, string $to, string $inFrom, string $inTo): array
    {
        return array_map(fn($r) => ['product_id' => (int) $r['product_id'], 'client_id' => (int) $r['client_id'], 'monday' => (string) $r['monday'],
            'cartons' => (float) $r['cartons'], 'in_period' => (float) $r['in_period']], $this->all(
            'SELECT cop.id_product AS product_id, COALESCE(co.id_customer, 0) AS client_id,
                    DATE_SUB(DATE(co.expected_shipping_date), INTERVAL WEEKDAY(co.expected_shipping_date) DAY) AS monday, SUM(cop.quantity_carton) AS cartons,
                    SUM(CASE WHEN DATE(co.expected_shipping_date) BETWEEN ? AND ? THEN cop.quantity_carton ELSE 0 END) AS in_period
             FROM customer_order co JOIN customer_order_product cop ON cop.id_order = co.id
             WHERE co.expected_shipping_date >= ? AND co.expected_shipping_date < DATE_ADD(?, INTERVAL 1 DAY)
               AND ' . self::counted() . '
             GROUP BY cop.id_product, COALESCE(co.id_customer, 0), monday',
            [$inFrom, $inTo, $from, $to]
        ));
    }

    /**
     * Pierwsza wysyłka klienta (od niej wiadomo, że sklep jest nowy) i ostatnia przed $before (klient, który przestał zamawiać).
     * @return array<int, array{first:string, last:?string}>
     */
    public function clientShipments(string $before): array
    {
        $out = [];
        foreach ($this->all('SELECT co.id_customer AS id, MIN(DATE(co.expected_shipping_date)) AS d,
                    MAX(CASE WHEN co.expected_shipping_date < ? THEN DATE(co.expected_shipping_date) END) AS l
                FROM customer_order co JOIN customer_order_product cop ON cop.id_order = co.id
                WHERE co.id_customer IS NOT NULL AND ' . self::counted() . ' GROUP BY co.id_customer', [$before]) as $r) {
            $out[(int) $r['id']] = ['first' => (string) $r['d'], 'last' => $r['l'] !== null ? (string) $r['l'] : null];
        }
        return $out;
    }

    /** Pierwsza wysyłka produktu (data), bez klientów wyłączonych z prognozy. @return array<int, string> */
    public function productFirstShipments(array $withoutClients): array
    {
        $ids = implode(',', array_map('intval', $withoutClients));
        $out = [];
        foreach ($this->all('SELECT cop.id_product AS id, MIN(DATE(co.expected_shipping_date)) AS d
                FROM customer_order co JOIN customer_order_product cop ON cop.id_order = co.id
                WHERE ' . self::counted() . ($ids !== '' ? " AND COALESCE(co.id_customer, 0) NOT IN ({$ids})" : '') . ' GROUP BY cop.id_product') as $r) $out[(int) $r['id']] = (string) $r['d'];
        return $out;
    }

    /** Sklepy sieci (jak przy wysyłce : franchisee_uid albo sieć franczyzowa) — z nich liczony jest « średni sklep ». @return array<int, true> */
    public function networkClients(): array
    {
        $out = [];
        foreach ($this->all("SELECT id FROM customer WHERE NULLIF(franchisee_uid, '') IS NOT NULL OR COALESCE(franchise_network_id, 0) <> 0") as $r) $out[(int) $r['id']] = true;
        return $out;
    }

    /** Przydatność (dni od produkcji) i « nie mrozić » z karty produktu. @return array<int, array{shelf_life:?int, never_frozen:bool}> */
    public function storage(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return [];
        $out = [];
        foreach ($this->all("SELECT fp.id, fp.shelf_life, MAX(COALESCE(s.never_frozen, 0)) AS never_frozen
                FROM final_product fp
                LEFT JOIN n_prod_item i ON i.id_final_product = fp.id AND i.item_type = 'product'
                LEFT JOIN n_prod_product_settings s ON s.id_item = i.id
                WHERE fp.id IN (" . implode(',', $ids) . ') GROUP BY fp.id, fp.shelf_life') as $r) {
            $out[(int) $r['id']] = ['shelf_life' => (int) $r['shelf_life'] > 0 ? (int) $r['shelf_life'] : null, 'never_frozen' => (bool) $r['never_frozen']];
        }
        return $out;
    }

    private static function counted(): string
    {
        return 'co.status IN (' . implode(', ', CustomerOrderStatus::countedValues()) . ') AND COALESCE(co.is_freebie, 0) = 0 AND cop.quantity_carton > 0';
    }
}
