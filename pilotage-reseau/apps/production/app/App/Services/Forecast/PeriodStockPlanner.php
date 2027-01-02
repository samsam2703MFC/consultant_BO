<?php
declare(strict_types=1);

namespace App\Services\Forecast;

/**
 * Plan zapasu na okres — samo liczenie zapasu (bez bazy, bez dat) : ile kartonów każdego produktu musi leżeć w zamrażarce
 * na początku każdego tygodnia, żeby wysyłki wyszły przy ograniczonej zdolności produkcji.
 *
 * Liczymy od końca. W tygodniu i produkt ma wysłać demand(i) i zostawić zapas(i+1). Najpóźniej jak się da : zapas(i) = bufor(i),
 * produkcja(i) = demand(i) + zapas(i+1) − bufor(i). Gdy godziny tej produkcji przekraczają zdolność tygodnia, nadwyżka przechodzi
 * do tygodni wcześniejszych : zapas(i) rośnie — najpierw produkty z najdłuższym zapasem DLC (krótkie muszą zostać blisko
 * wysyłki), w tej samej grupie proporcjonalnie do tego, co można przesunąć ; nigdy produkt « nie mrozić ». Czego nie da się
 * przesunąć, zostaje jako brak godzin tygodnia. Przesuwamy tylko tyle kartonów, ile trzeba (nadmiar < 1 karton).
 */
final class PeriodStockPlanner
{
    private const EPS = 1e-6;

    /**
     * @param list<?float> $capacity zdolność tygodni (h) ; null = nieznana, bez ograniczenia
     * @param array<int|string, array{demand:list<int>, hours:float, max_weeks:?int, freezable:bool}> $products
     *        hours : godziny na karton ; max_weeks : najwcześniej ile tygodni przed wysyłką (null = bez limitu, 0 = tylko w tygodniu wysyłki, bez zapasu i bufora)
     * @param float $bufferShare bufor jako część wysyłek tygodnia (2 dni z 5 = 0,4)
     * @return array{products:array<int|string, array{stock:list<int>, buffer:list<int>, production:list<int>}>, weeks:list<array{hours:float, missing_hours:float}>}
     */
    public static function plan(array $capacity, array $products, float $bufferShare): array
    {
        $n = count($capacity);
        $bufferShare = max(0.0, min(1.0, $bufferShare));
        $out = [];
        $next = [];
        foreach ($products as $id => $p) {
            $buffer = [];
            foreach ($p['demand'] as $d) $buffer[] = $p['freezable'] && $p['max_weeks'] !== 0 ? (int) ceil($d * $bufferShare - self::EPS) : 0;
            $out[$id] = ['stock' => array_fill(0, $n, 0), 'buffer' => $buffer, 'production' => array_fill(0, $n, 0)];
            $next[$id] = 0;
        }
        $weeks = array_fill(0, $n, ['hours' => 0.0, 'missing_hours' => 0.0]);
        for ($i = $n - 1; $i >= 0; $i--) {
            $room = [];
            $hours = 0.0;
            foreach ($products as $id => $p) {
                $make = max(0, $p['demand'][$i] + $next[$id] - $out[$id]['buffer'][$i]);
                $hours += $make * $p['hours'];
                $room[$id] = $p['freezable'] ? min($make, max(0, self::ceiling($p, $i) - $out[$id]['buffer'][$i])) : 0;
            }
            $shift = $capacity[$i] === null ? [] : self::shift($hours - $capacity[$i], $room, $products, $i);
            $left = 0.0;
            foreach ($products as $id => $p) {
                // Zapas nie może być większy niż to, co tydzień jeszcze wyśle i zostawi.
                $stock = min($out[$id]['buffer'][$i] + ($shift[$id] ?? 0), $p['demand'][$i] + $next[$id]);
                $out[$id]['stock'][$i] = $stock;
                $out[$id]['production'][$i] = $p['demand'][$i] + $next[$id] - $stock;
                $left += $out[$id]['production'][$i] * $p['hours'];
                $next[$id] = $stock;
            }
            $weeks[$i] = ['hours' => $left, 'missing_hours' => $capacity[$i] === null ? 0.0 : max(0.0, $left - $capacity[$i])];
            if ($weeks[$i]['missing_hours'] < self::EPS) $weeks[$i]['missing_hours'] = 0.0;
        }
        return ['products' => $out, 'weeks' => $weeks];
    }

    /**
     * Kartony przesunięte na wcześniej, żeby zdjąć $over godzin z tygodnia $i.
     * @param array<int|string, int> $room ile kartonów produktu można przesunąć @return array<int|string, int>
     */
    private static function shift(float $over, array $room, array $products, int $i): array
    {
        $out = $groups = [];
        foreach ($room as $id => $r) if ($r > 0 && $products[$id]['hours'] > 0) $groups[min($products[$id]['max_weeks'] ?? $i + 1, $i + 1)][] = $id;
        krsort($groups);
        foreach ($groups as $ids) {
            if ($over <= self::EPS) break;
            $movable = 0.0;
            foreach ($ids as $id) $movable += $room[$id] * $products[$id]['hours'];
            $ratio = min(1.0, $over / $movable);
            $rest = [];
            foreach ($ids as $id) {
                $out[$id] = min($room[$id], (int) floor($room[$id] * $ratio + self::EPS));
                $over -= $out[$id] * $products[$id]['hours'];
                if ($out[$id] < $room[$id]) $rest[$id] = $room[$id] * $ratio - $out[$id];
            }
            arsort($rest);
            foreach (array_keys($rest) as $id) {
                if ($over <= self::EPS) break;
                $out[$id]++;
                $over -= $products[$id]['hours'];
            }
        }
        return $out;
    }

    /** Największy zapas na początku tygodnia i : wysyłki tygodni, do których karton jeszcze zdąży przed limitem DLC. */
    private static function ceiling(array $p, int $i): int
    {
        return (int) array_sum(array_slice($p['demand'], $i, $p['max_weeks'] ?? null));
    }
}
