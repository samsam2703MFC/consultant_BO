<?php
declare(strict_types=1);

namespace App\Services\Workshop\Supply;

use App\Services\Finances\Fx\NbpRateService;

/**
 * Faktura zakupowa w walucie : kwoty dokumentu zostają w jego walucie, a ceny surowców, przyjęcia na stan i porównania są w zł.
 * Kurs = średni NBP (tabela A) z ostatniego dnia roboczego przed datą faktury — jedyne miejsce przeliczenia.
 * Kurs zapisany na fakturze (n_inv.fx_rate) ma pierwszeństwo ; bez kursu przeliczenie nie istnieje (null, nigdy 1 : 1).
 */
final class InvoiceFx
{
    public function __construct(private NbpRateService $nbp)
    {
    }

    public static function isForeign(array $inv): bool
    {
        return self::currency($inv) !== 'PLN';
    }

    public static function currency(array $inv): string
    {
        return strtoupper(trim((string) ($inv['currency'] ?? ''))) ?: 'PLN';
    }

    /**
     * Kurs faktury : PLN = 1 ; zapisany na fakturze ; inaczej z tabel NBP ($fetch : także zapytanie do NBP o brakujące dni).
     * @return array{mid: float, date: ?string, table_no: ?string}|null
     */
    public function rate(array $inv, bool $fetch = false): ?array
    {
        if (!self::isForeign($inv)) return ['mid' => 1.0, 'date' => null, 'table_no' => null];
        if ((float) ($inv['fx_rate'] ?? 0) > 0) return ['mid' => (float) $inv['fx_rate'], 'date' => $inv['fx_rate_date'] ?? null, 'table_no' => $inv['fx_table_no'] ?? null];
        return empty($inv['issue_date']) ? null : $this->nbp->rateBefore(self::currency($inv), (string) $inv['issue_date'], $fetch);
    }

    /** Kolumny n_inv z kursem dla waluty i daty (nowa faktura, zmiana daty albo waluty) ; PLN albo brak kursu = puste. */
    public function columns(array $inv, bool $fetch = true): array
    {
        $r = self::isForeign($inv) ? $this->rate(['fx_rate' => null] + $inv, $fetch) : null;
        return ['fx_rate' => $r['mid'] ?? null, 'fx_rate_date' => $r['date'] ?? null, 'fx_table_no' => $r['table_no'] ?? null];
    }

    /** Linie faktury z ceną i wartością w zł ; bez kursu : bez ceny (null), ilości bez zmian. */
    public function inPln(array $inv, array $lines): array
    {
        if (!self::isForeign($inv)) return $lines;
        $mid = $this->rate($inv)['mid'] ?? null;
        return array_map(static function (array $l) use ($mid) {
            foreach (['unit_price', 'net_value'] as $k) $l[$k] = $mid !== null && $l[$k] !== null ? (float) $l[$k] * $mid : null;
            return $l;
        }, $lines);
    }

    /** Do pokazania : waluta, kurs, dzień i numer tabeli (null dla PLN i przy braku kursu). */
    public function present(array $inv): ?array
    {
        $r = self::isForeign($inv) ? $this->rate($inv) : null;
        return $r === null ? null : ['rate' => $r['mid'], 'date' => $r['date'], 'table' => NbpRateService::tableLabel($r['table_no'])];
    }
}
