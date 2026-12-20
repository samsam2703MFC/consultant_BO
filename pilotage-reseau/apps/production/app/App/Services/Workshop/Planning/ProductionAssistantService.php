<?php
declare(strict_types=1);

namespace App\Services\Workshop\Planning;

use App\Repositories\Workshop\ParamRepository;
use App\Repositories\Workshop\PlanningRepository;
use App\Repositories\Workshop\ProductionAssistantRepository;
use App\Repositories\Workshop\WeekRepository;

/**
 * Asystent produkcji (Kierownik produkcji, tydzień bieżący) : produkt po produkcie — produkować czy nie, ile, stan i
 * dlaczego. Liczy to samo co plan tygodnia, bez planu (PlanningService::compute) :
 *  - na zamówienia (MTO) : zamówione kartony − stan wolny (najbliższe wyjazdy najpierw), w górę do pełnej partii ;
 *  - na magazyn (MTS) : dostępne = stan wolny + zlecenia MTS w toku − zamówienia z magazynu ; poniżej min. → uzupełnienie
 *    do min. (nigdy ponad maks., limit mroźni) ; karta MTS bez stanu maks. → « do sprawdzenia » ;
 *  - półprodukty : z receptur produktów do zrobienia (z ubytkiem).
 * « Przelicz teraz » = ponowne wczytanie strony : stan, zamówienia i zlecenia odczytane na nowo. Asystent niczego nie
 * zapisuje (PlanningService::compute zakłada tylko brakujące karty produktów, jak plan tygodnia).
 */
final class ProductionAssistantService
{
    public const DECISIONS = ['produce' => 'Produkować', 'check' => 'Do sprawdzenia', 'skip' => 'Nie produkować'];

    public function __construct(
        private PlanningService $plans,
        private PlanningRepository $planning,
        private WeekRepository $weeks,
        private ProductionAssistantRepository $repo,
        private ParamRepository $params,
    ) {
    }

    public function data(?string $date = null, ?int $now = null): array
    {
        $now ??= time();
        // Data z adresu (?date=) tylko poprawna RRRR-MM-DD ; inaczej dziś.
        $d = $date !== null ? \DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
        $day = $d !== false && $d->format('Y-m-d') === $date ? $date : date('Y-m-d', $now);
        $start = WeekStart::of($day, WeekStart::day($this->params));
        $end = date('Y-m-d', strtotime($start . ' +6 days'));

        $demand = $this->plans->compute($start, $end);
        $ordered = [];
        foreach ($this->planning->openOrderLines($start, $end) as $o) {
            $ordered[(int) $o['id_product']] = ($ordered[(int) $o['id_product']] ?? 0.0) + (float) $o['cartons'];
        }
        $out = self::build($demand, $this->planning->items(), $ordered, $this->planning->stockCartons(), $this->repo->groupNames());
        $plans = $this->weeks->plans($start, $end);
        return $out + [
            'from' => $start,
            'to' => $end,
            'computed_at' => date('Y-m-d H:i', $now),
            'plan' => $plans ? ['status' => (string) $plans[0]['status'], 'version' => (int) $plans[0]['version']] : null,
        ];
    }

    /**
     * Wiersze asystenta z wyniku PlanningService::compute (ilości w sztukach ; produkty pokazane w kartonach).
     * @param array<int, float> $ordered id produktu ERP => zamówione kartony w tygodniu
     * @param array<int, int> $stock id produktu ERP => kartony na stanie (wolne)
     * @param array<int, string> $groups id grupy => nazwa
     */
    public static function build(array $demand, array $items, array $ordered, array $stock, array $groups): array
    {
        $byId = [];
        foreach ($items as $it) $byId[(int) $it['id']] = $it;

        $lines = [];
        foreach ($demand['lines'] ?? [] as $l) {
            $id = (int) $l['item']['id'];
            $a = &$lines[$id];
            $a ??= ['proposed' => 0.0, 'mto' => 0.0, 'mts' => 0.0, 'semi' => 0.0, 'batch' => 0.0, 'from_stock' => 0.0,
                'late' => 0, 'due' => null, 'parents' => []];
            $a['proposed'] += (float) ($l['qty_proposed'] ?? 0);
            $a['mto'] += (float) ($l['qty_mto'] ?? 0);
            $a['mts'] += (float) ($l['qty_mts'] ?? 0);
            $a['semi'] += (float) ($l['qty_semi'] ?? 0);
            $a['batch'] += (float) ($l['qty_batch'] ?? 0);
            $a['from_stock'] += (float) ($l['from_stock'] ?? 0);
            $a['late'] += (int) ($l['late_orders'] ?? 0);
            if ((float) ($l['qty_mto'] ?? 0) > 0 && ($a['due'] === null || $l['due_date'] < $a['due'])) $a['due'] = $l['due_date'];
            foreach ($l['parents'] ?? [] as $p) $a['parents'][(int) $p['item_id']] = true;
            unset($a);
        }

        $noMax = [];
        $info = [];
        foreach ($demand['warnings'] ?? [] as $w) {
            if (($w['code'] ?? '') === 'MTS_WITHOUT_MAX' && isset($w['item_id'])) $noMax[(int) $w['item_id']] = true;
            elseif (in_array($w['code'] ?? '', ['UNPLANNED_PRODUCTS', 'FREEZER_CAPACITY_LIMITED'], true)) $info[] = self::warningText($w);
        }

        $rows = [];
        foreach ($byId as $id => $it) {
            $isProduct = ($it['item_type'] ?? '') === 'product';
            if ($isProduct && (int) ($it['erp_active'] ?? 0) !== 1 && !isset($lines[$id])) continue;
            if (!$isProduct && !isset($lines[$id])) continue;
            $rows[] = self::row($it, $lines[$id] ?? null, $demand['stock'][$id] ?? null, isset($noMax[$id]), $ordered, $stock, $groups, $byId);
        }
        $rank = ['produce' => 0, 'check' => 1, 'skip' => 2];
        usort($rows, fn($a, $b) => [$rank[$a['decision']], $a['is_semi'], $a['group'], $a['name']] <=> [$rank[$b['decision']], $b['is_semi'], $b['group'], $b['name']]);

        $count = fn(callable $f) => count(array_filter($rows, $f));
        $summary = [
            'produce' => $count(fn($r) => $r['decision'] === 'produce'),
            'produce_cartons' => round(array_sum(array_map(fn($r) => $r['decision'] === 'produce' && !$r['is_semi'] ? $r['to_make'] : 0.0, $rows)), 1),
            'produce_semi' => $count(fn($r) => $r['decision'] === 'produce' && $r['is_semi']),
            'skip' => $count(fn($r) => $r['decision'] === 'skip'),
            'below_min' => $count(fn($r) => $r['below_min']),
            'check' => $count(fn($r) => $r['decision'] === 'check'),
            'late' => $count(fn($r) => $r['late_orders'] > 0),
            'all' => count($rows),
        ];
        return ['rows' => $rows, 'summary' => $summary, 'notes' => $info];
    }

    private static function row(array $it, ?array $l, ?array $mts, bool $noMax, array $ordered, array $stock, array $groups, array $byId): array
    {
        $isSemi = ($it['item_type'] ?? '') !== 'product';
        $isMts = !$isSemi && ($it['mode'] ?? '') === 'MTS';
        $ppc = $isSemi ? 1 : max(1, (int) ($it['ppc'] ?? 1));
        $c = fn(float $pieces) => round($pieces / $ppc, 1);
        $productId = (int) ($it['id_final_product'] ?? 0);
        $free = $isSemi ? null : (float) ($stock[$productId] ?? 0);
        $orderedCartons = $isSemi ? 0.0 : (float) ($ordered[$productId] ?? 0);
        $proposed = $l['proposed'] ?? 0.0;
        $unit = $isSemi ? (string) ($it['base_unit'] ?: 'szt.') : 'kart.';

        $row = [
            'item_id' => (int) $it['id'],
            'name' => (string) ($it['name'] ?? ('#' . $it['id'])),
            'group' => isset($it['id_primary_group']) && $it['id_primary_group'] !== null ? ($groups[(int) $it['id_primary_group']] ?? '') : '',
            'mode' => $isSemi ? 'Półprodukt' : ($isMts ? 'MTS' : 'MTO'),
            'is_semi' => $isSemi ? 1 : 0,
            'unit' => $unit,
            'to_make' => $c($proposed),
            'for_orders' => $isSemi ? $c($l['semi'] ?? 0.0) : $c(($l['mto'] ?? 0.0) + ($l['batch'] ?? 0.0) * (($l['mts'] ?? 0.0) > 0 ? 0 : 1)),
            'for_stock' => $isMts ? $c(($l['mts'] ?? 0.0) + (($l['mts'] ?? 0.0) > 0 ? ($l['batch'] ?? 0.0) : 0.0)) : null,
            'free' => $free,
            'in_production' => $isMts && $mts !== null ? $c((float) $mts['in_production']) : null,
            'min' => $isMts && $it['stock_min'] !== null ? $c((float) $it['stock_min']) : null,
            'max' => $isMts && $it['stock_max'] !== null ? $c((float) $it['stock_max']) : null,
            'late_orders' => (int) ($l['late'] ?? 0),
            'due' => $l['due'] ?? null,
            'below_min' => false,
        ];

        if ($noMax) {
            $row['decision'] = 'check';
            $row['reason'] = 'Brak stanu maks. na karcie produktu : nie da się policzyć uzupełnienia magazynu.';
            return $row;
        }
        $row['decision'] = $proposed > 0.0005 ? 'produce' : 'skip';

        if ($isSemi) {
            $names = array_map(fn($pid) => (string) ($byId[$pid]['name'] ?? ('#' . $pid)), array_keys($l['parents'] ?? []));
            $row['reason'] = 'Z receptur : ' . ($names ? implode(', ', $names) : 'produkty do zrobienia') . ' (z ubytkiem).';
            return $row;
        }

        if ($isMts) {
            $available = $mts !== null ? $c((float) $mts['available']) : $free;
            $min = $mts !== null && $mts['min'] !== null ? $c((float) $mts['min']) : null;
            $target = $mts !== null ? $c(min((float) ($mts['min'] ?? $mts['max']), (float) $mts['max'])) : null;
            if ($row['decision'] === 'produce') {
                $row['below_min'] = true;
                $row['reason'] = 'Poniżej min. : dostępne ' . self::n($available) . ' < ' . ($min !== null ? 'min. ' . self::n($min) : 'cel ' . self::n($target))
                    . ' → uzupełnić o ' . self::n($row['to_make']) . ' kart.';
            } elseif ($mts !== null && (float) $mts['qty'] > 0) {
                $row['reason'] = 'Poniżej min. (dostępne ' . self::n($available) . '), ale brak miejsca w mroźni w tym tygodniu.';
            } else {
                $detail = $mts !== null && ((float) $mts['in_production'] > 0 || (float) $mts['orders_from_stock'] > 0)
                    ? 'stan ' . self::n($free) . ' + w toku ' . self::n($c((float) $mts['in_production'])) . ' − zamówienia z magazynu ' . self::n($c((float) $mts['orders_from_stock'])) . ' = ' . self::n($available)
                    : 'dostępne ' . self::n($available);
                $row['reason'] = ucfirst($detail) . ' ≥ ' . ($min !== null ? 'min. ' . self::n($min) : 'cel ' . self::n($target)) . ' : stan wystarcza.';
            }
            return $row;
        }

        // MTO
        if ($row['decision'] === 'produce') {
            $fromStock = $c($l['from_stock'] ?? 0.0);
            $reason = 'Zamówienia ' . self::n($orderedCartons) . ' kart.' . ($fromStock > 0 ? ' − stan ' . self::n($fromStock) . ' = ' . self::n($c($l['mto'] ?? 0.0)) : ', brak stanu');
            if (($l['batch'] ?? 0.0) > 0.0005) $reason .= ' + ' . self::n($c($l['batch'])) . ' do pełnej partii';
            if ($row['due'] !== null) $reason .= ' · pierwszy wyjazd ' . date('d.m', strtotime($row['due']));
            if ($row['late_orders'] > 0) $reason .= ' · zamówienia po terminie : ' . $row['late_orders'];
            $row['reason'] = $reason;
        } else {
            $row['reason'] = $orderedCartons > 0
                ? 'Zamówienia ' . self::n($orderedCartons) . ' kart. pokryte stanem ' . self::n((float) $free) . '.'
                : 'Brak zamówień w tym tygodniu.';
        }
        return $row;
    }

    private static function warningText(array $w): string
    {
        return match ($w['code']) {
            'UNPLANNED_PRODUCTS' => 'Zamówione produkty bez karty planowania : ' . (int) ($w['count'] ?? 0) . ' — nie ma ich w tym zestawieniu.',
            'FREEZER_CAPACITY_LIMITED' => 'Mroźnia ogranicza uzupełnienie magazynu : wolne miejsce ' . (int) ($w['free_cartons'] ?? 0) . ' kart.',
            default => (string) $w['code'],
        };
    }

    /** Liczba po polsku : bez zbędnego « ,0 ». */
    public static function n(?float $v): string
    {
        if ($v === null) return '—';
        return number_format($v, abs($v - round($v)) < 0.05 ? 0 : 1, ',', ' ');
    }
}
