<?php
declare(strict_types=1);

namespace App\Domain\Client\Order;

/**
 * Jedna definicja zamówienia otwartego dla Dzisiaj, Stanów magazynowych, kart produktów, planowania, Rentowności,
 * logistyki, reklamacji i e-maili :
 *  - otwarte = nowe (status 1) i jeszcze bez WDT ; « Tak, wysłano » (status 3) i « Nie » (status 5) zamykają zamówienie ;
 *    Wyślij dzień przestawia zamówienia dnia na « W transporcie » (3), potwierdzenie kierowcy na « Zrealizowane » (2),
 *    przyjęcie dostawy przez sklep franczyzy na « Przyjęte przez sklep » (6) ;
 *  - lista zamówień (Oczekujące) = otwarte ; Archiwum zamówień = zamknięte (closedSql), bez historycznego statusu 4 ;
 *  - ilości (produkcja, magazyn, palety, wartość) bez zamówień GRATIS — nie są skanowane ani paletyzowane ;
 *  - dni wysyłki : wszystkie zamówienia otwarte (także gratisy, które jadą z dostawą).
 */
final class OpenOrders
{
    /** Warunek SQL zamówienia otwartego (alias tabeli customer_order). */
    public static function sql(string $alias = 'co'): string
    {
        return "{$alias}.status = " . CustomerOrderStatus::PENDING . " AND {$alias}.id_wdt IS NULL";
    }

    /** Zamówienia zamknięte (Archiwum zamówień) : zrealizowane, wysłane, zarchiwizowane i « Oczekujące » już z WDT. */
    public static function closedSql(string $alias = 'co'): string
    {
        return "({$alias}.status IN (" . implode(', ', CustomerOrderStatus::archivalValues()) . ") OR ({$alias}.status = "
            . CustomerOrderStatus::PENDING . " AND {$alias}.id_wdt IS NOT NULL))";
    }

    /**
     * Zamówienia liczone w historii popytu (prognoza, plan zapasu, plan logistyki) : wszystkie statusy oprócz historycznego 4 i
     * bez zarchiwizowanych bez wysłania (status 5 bez WDT) — tak samo jak OTIF ; 5 z WDT zostaje, bo towar wyjechał.
     */
    public static function countedSql(string $alias = 'co'): string
    {
        return "({$alias}.status IN (" . implode(', ', CustomerOrderStatus::countedValues()) . ") AND NOT ({$alias}.status = "
            . CustomerOrderStatus::ARCHIVED . " AND {$alias}.id_wdt IS NULL))";
    }

    /** Status pokazywany : « Oczekujące » z WDT (wysłane przed automatycznym statusem Wyślij dzień) = « W transporcie ». */
    public static function effectiveStatusSql(string $alias = 'co'): string
    {
        return "CASE WHEN {$alias}.status = " . CustomerOrderStatus::PENDING . " AND {$alias}.id_wdt IS NOT NULL THEN "
            . CustomerOrderStatus::IN_TRANSIT . " ELSE {$alias}.status END";
    }

    /**
     * [408] Zamówienia otwarte do zrobienia i wysłania (produkcja, stan, plan, załadunek) : RAZEM z gratisami — gratis
     * jest produkowany, kompletowany i wysyłany jak każde zamówienie (WDT zamyka go razem z innymi zamówieniami klienta
     * z tego dnia). Audyt z 23.11.2026 : gratis 1527 (Brownies) nie był widoczny w planie zespołu.
     */
    public static function demandSql(string $alias = 'co'): string
    {
        return self::sql($alias);
    }

    /**
     * Zamówienia otwarte w WARTOŚCIACH i statystykach handlowych (rentowność, płynność, średnie zamówienia) : bez
     * gratisów. Nigdy dla ilości do zrobienia albo wysłania — tam demandSql() (tests/freebie_demand_test.php).
     */
    public static function quantitySql(string $alias = 'co'): string
    {
        return self::sql($alias) . " AND COALESCE({$alias}.is_freebie, 0) = 0";
    }

    /**
     * Widok załadunku (logistyka) : zamówienia otwarte oraz już wysłane, bez zarchiwizowanych bez wysyłki i
     * historycznego statusu 4 — dzień po wysyłce zostaje widoczny w załadunku i tygodniu ciężarówek. [408] Gratisy
     * jadą na tej samej ciężarówce : liczą się (kartony, palety, waga).
     */
    public static function loadingSql(string $alias = 'co'): string
    {
        // Une commande fermée sans WDT (« Tak, wysłano ») dont la date d'envoi a été changée APRÈS sa fermeture ne revient pas
        // dans le chargement du nouveau jour : elle est dans l'archive (cas du 28.12.2026, 40 kartony ajoutés à un autre jour).
        return "(({$alias}.status = " . CustomerOrderStatus::PENDING . " OR {$alias}.status = " . CustomerOrderStatus::IN_TRANSIT
            . " OR {$alias}.status = " . CustomerOrderStatus::COMPLETED . " OR {$alias}.status = " . CustomerOrderStatus::DELIVERED . ")"
            . " AND NOT ({$alias}.id_wdt IS NULL AND {$alias}.status <> " . CustomerOrderStatus::PENDING
            . " AND {$alias}.update_status_date IS NOT NULL AND DATE({$alias}.expected_shipping_date) > DATE({$alias}.update_status_date)))";
    }

    /**
     * Jour de chargement d'une commande : avec une WDT, le jour de sa WDT (celui où elle est vraiment partie), pas la date
     * d'envoi changée ensuite dans le formulaire ; sans WDT, sa date d'envoi.
     */
    public static function loadingDateSql(string $alias = 'co'): string
    {
        return "COALESCE(CASE WHEN {$alias}.id_wdt IS NOT NULL THEN (SELECT DATE(w.shipping_date) FROM document_wdt w WHERE w.id = {$alias}.id_wdt) END,"
            . " DATE({$alias}.expected_shipping_date))";
    }

    /** Stan magazynu do porównania z zamówieniami : kartony wolne (1) i już na paletach (2). */
    public const STOCK_STATUSES = '1, 2';
}
