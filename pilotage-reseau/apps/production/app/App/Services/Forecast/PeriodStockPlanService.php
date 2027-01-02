<?php
declare(strict_types=1);

namespace App\Services\Forecast;

use App\Core\TransactionManager;
use App\Domain\Logistics\Holidays;
use App\Exceptions\CustomException;
use App\Repositories\Forecast\ForecastRepository;
use App\Repositories\Forecast\StockPlanRepository;
use App\Repositories\Stock\StockPeriodRepository;
use App\Repositories\Workshop\ParamRepository;
use App\Services\Logistics\LogisticsPlanService;

/**
 * Produkcja › Plan zapasu na okres : dla okresu (np. grudzień) — ile kartonów musi być w zamrażarce w każdy poniedziałek.
 *
 * Prognoza tygodnia, na produkt :
 *  - baza : kartony zamówień z tego samego okresu rok temu (te same dni tygodnia : − 52 tygodnie ; gdy w planie jest Wielkanoc : od
 *    Wielkanocy do Wielkanocy), klienci wyłączeni z Prognozy 13 tygodni pominięci, klienci którzy przestali zamawiać pominięci ;
 *  - × progresja klientów i produktów porównywalnych (obecnych w ostatnich 8 pełnych tygodniach i w tych samych tygodniach rok
 *    temu) : nowy i wycofany produkt liczony jest osobno, w progresji byłby policzony drugi raz ;
 *  - + nowe sklepy : pierwsza wysyłka po początku bazy (udział = ich ostatnie tygodnie ÷ średni sklep) i sklepy, które dopiero się
 *    otworzą (wpisane ręcznie : data, udział). Ich niepełna baza jest zastąpiona « średni sklep × udział » ;
 *  - zamówienia już złożone, gdy są większe ; produkt wprowadzony później niż początek bazy : średnia ostatnich tygodni × kształt sieci.
 * Zapas liczy PeriodStockPlanner od końca okresu (zdolność w godzinach, bufor, DLC). Zatwierdzenie : zdjęcie w n_stock_plan.
 */
final class PeriodStockPlanService
{
    private const RECENT_WEEKS = 8;
    /** Tygodnie po okresie brane pod uwagę (np. galette w styczniu po grudniu), gdy ich baza rok temu już minęła. */
    private const TAIL_WEEKS = 4;
    private const MAX_WEEKS = 40;
    private const COVERAGE = 0.3;
    private const MIN_SHARE_WEEKS = 2;

    public function __construct(
        private ForecastRepository $orders,
        private StockPlanRepository $plans,
        private StockPeriodRepository $stock,
        private ForecastService $forecast,
        private ParamRepository $params,
        private TransactionManager $tx,
    ) {
    }

    // --- Strona ---------------------------------------------------------------------------------------------------

    /**
     * @param array $input from, to, build_from (Y-m-d) ; hyp : założenia (base_from, growth, buffer_days, capacity_hours, shares, future, excluded).
     *        Bez hyp : założenia zatwierdzonego planu tego okresu, inaczej domyślne.
     */
    public function page(array $input = [], ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $presets = self::presets($today);
        if (empty($input['from']) || empty($input['to'])) $input = ['from' => $presets['december']['from'], 'to' => $presets['december']['to']] + $input;
        $saved = self::isDate($input['from']) && self::isDate($input['to']) ? $this->plans->forPeriod((string) $input['from'], (string) $input['to']) : null;
        // Zmiana dat na stronie niesie założenia (keep) ; plan zatwierdzony dla nowego okresu ma pierwszeństwo.
        if (!empty($input['keep']) && $saved) unset($input['hyp'], $input['build_from']);
        $savedHyp = $saved ? (json_decode((string) $saved['params'], true) ?: []) : [];
        if (!isset($input['hyp'])) {
            $input['hyp'] = $savedHyp;
            if ($saved && empty($input['build_from'])) $input['build_from'] = $saved['build_from'];
        }
        $plan = $this->compute($input, $today);
        return $plan + [
            'presets' => $presets,
            'approval' => $saved ? ['approved_at' => $saved['approved_at'], 'by' => $saved['approved_by_name'], 'note' => $saved['note'], 'cartons' => (int) $saved['cartons'],
                'peak_stock' => (int) $saved['peak_stock'],
                // Okres już trwa : liczby dotyczą tylko pozostałych tygodni, nie ma czego porównywać.
                'changed' => !$plan['period']['started'] && ((int) $saved['cartons'] !== $plan['totals']['forecast'] || (int) $saved['peak_stock'] !== $plan['totals']['peak_stock']),
                'changed_hyp' => $savedHyp != json_decode((string) json_encode($plan['hyp']), true) || max($saved['build_from'], $plan['period']['earliest']) !== $plan['period']['build_from']] : null,
            'recent' => array_map(fn($r) => ['from' => $r['period_from'], 'to' => $r['period_to'], 'cartons' => (int) $r['cartons'], 'peak_stock' => (int) $r['peak_stock'],
                'approved_at' => $r['approved_at'], 'by' => $r['approved_by_name']], $this->plans->recent($today)),
        ];
    }

    /** Zatwierdzenie : liczby liczone na nowo na serwerze z tych samych założeń, zdjęcie w n_stock_plan (jedno na okres). */
    public function approve(array $input, ?int $userId, ?string $today = null, ?int $now = null): array
    {
        $now ??= time();
        $today ??= date('Y-m-d', $now);
        $note = trim((string) ($input['note'] ?? ''));
        if (mb_strlen($note) > 255) throw new CustomException('Uwaga : najwyżej 255 znaków.', 'errors', 422);
        if (!is_array($input['hyp'] ?? null)) $input['hyp'] = [];
        $p = $this->compute($input, $today);
        if ($p['period']['started']) throw new CustomException('Okres już trwa — zatwierdzony plan zostaje bez zmian.', 'errors', 422);
        if ($p['totals']['forecast'] <= 0) throw new CustomException('Plan jest pusty — brak kartonów w tym okresie rok temu i brak zamówień.', 'errors', 422);
        $payload = [
            'weeks' => array_map(fn($w) => array_intersect_key($w, array_flip(['week_start', 'iso_week', 'in_period', 'demand', 'production', 'hours', 'capacity_hours', 'stock', 'pallets'])), $p['weeks']),
            'products' => array_map(fn($r) => ['id' => $r['product_id'], 'name' => $r['name'], 'forecast' => $r['forecast'], 'stock' => $r['stock'], 'production' => $r['production']], $p['products']),
            'totals' => $p['totals'], 'growth' => $p['growth'],
        ];
        $this->tx->execute(fn() => $this->plans->save([
            'period_from' => $p['period']['from'], 'period_to' => $p['period']['to'], 'build_from' => $p['period']['build_from'],
            'params' => json_encode($p['hyp'], JSON_UNESCAPED_UNICODE), 'cartons' => $p['totals']['forecast'], 'peak_stock' => $p['totals']['peak_stock'],
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'note' => $note !== '' ? $note : null,
            'approved_at' => date('Y-m-d H:i:s', $now), 'approved_by' => $userId,
        ]));
        return $this->page(['from' => $p['period']['from'], 'to' => $p['period']['to']], $today);
    }

    /** Najbliższe okresy, które się jeszcze nie skończyły (trwający też : baza sprzed roku jest już pełna). @return array<string, array{label:string, from:string, to:string}> */
    public static function presets(string $today): array
    {
        $y = (int) substr($today, 0, 4);
        $next = function (callable $range) use ($today, $y): array {
            foreach ([$y, $y + 1] as $year) { $r = $range($year); if ($r[1] >= $today) return $r; }
            return $range($y + 1);
        };
        $easter = $next(fn(int $year) => [self::add(Holidays::easter($year), -13), self::add(Holidays::easter($year), 1)]);
        $dec = $next(fn(int $year) => ["{$year}-12-01", "{$year}-12-31"]);
        $summer = $next(fn(int $year) => ["{$year}-07-01", "{$year}-08-31"]);
        return [
            'december' => ['label' => 'Grudzień', 'from' => $dec[0], 'to' => $dec[1]],
            'easter' => ['label' => 'Wielkanoc', 'from' => $easter[0], 'to' => $easter[1]],
            'summer' => ['label' => 'Lato', 'from' => $summer[0], 'to' => $summer[1]],
        ];
    }

    // --- Obliczenie -----------------------------------------------------------------------------------------------

    public function compute(array $input, string $today): array
    {
        $period = $this->period($input, $today);
        $hyp = $this->hypotheses(is_array($input['hyp'] ?? null) ? $input['hyp'] : [], $period);
        $shift = $period['shift'];
        $weeks = $period['weeks'];
        $n = $period['count'];
        $index = array_flip($weeks);
        $lastDay = self::add($weeks[count($weeks) - 1], 6);
        $baseFrom = self::add($weeks[0], -$shift);

        $off = array_map(fn() => true, $this->orders->excludedClients());
        $keep = fn(array $rows): array => array_values(array_filter($rows, fn($r) => !isset($off[$r['client_id']])));
        $base = $keep($this->plans->cartonsInPeriod($baseFrom, self::add($lastDay, -$shift), self::add($period['from'], -$shift), self::add($period['to'], -$shift)));
        $placed = $keep($this->plans->cartonsInPeriod($weeks[0], $lastDay, $period['from'], $period['to']));
        $monday = LogisticsPlanService::monday($today);
        $recentFrom = self::add($monday, -7 * self::RECENT_WEEKS);
        $recent = $keep($this->orders->cartonsByClient($recentFrom, self::add($monday, -1)));
        $before = $keep($this->orders->cartonsByClient(self::add($recentFrom, -364), self::add($monday, -365)));
        $ships = $this->plans->clientShipments($monday);
        $debut = $this->plans->productFirstShipments(array_keys($off));
        $network = $this->plans->networkClients();

        $clients = $this->clients($base, $recent, $before, $ships, $network, $baseFrom, self::add($lastDay, -$shift), $recentFrom, $monday);
        $info = $this->orders->products(array_merge(array_column($base, 'product_id'), array_column($placed, 'product_id'), array_column($recent, 'product_id'), array_column($before, 'product_id')));
        $ordered = array_flip(array_column($placed, 'product_id'));
        $live = fn(int $pid): bool => !in_array($pid, $hyp['excluded'], true) && (isset($ordered[$pid]) || (int) ($info[$pid]['active'] ?? 0) === 1);
        $growth = $this->growth($clients['comparable'], $recent, $before, fn(int $pid): bool => $live($pid) && ($debut[$pid] ?? '9999') <= self::add($recentFrom, -358));
        // Baza z tego samego roku : dzisiejszy poziom już w niej jest.
        if ($period['same_year']) $growth['value'] = 0.0;
        $g = 1 + ($hyp['growth'] ?? $growth['value'] ?? 0.0) / 100;
        $fresh = $this->freshProducts($base, $recent, $before, $debut, $baseFrom, $weeks, $shift);

        // Baza na produkt i tydzień (+ część w okresie) : klienci, którzy zostają ; osobno średni sklep.
        $zero = array_fill(0, count($weeks), 0.0);
        $n1 = $avg = [];
        $n1In = $avgIn = [];
        $stores = $clients['stores'];
        $total = 0.0;
        $counted = [];
        foreach ($base as $r) {
            $i = $index[self::add($r['monday'], $shift)] ?? null;
            $pid = $r['product_id'];
            $total += $r['in_period'];
            // Tydzień sprzed premiery produktu (albo sam tydzień premiery) : zastąpiony średnią ostatnich tygodni.
            if ($i === null || isset($clients['lost'][$r['client_id']]) || ($fresh[$pid][$i] ?? null) !== null) continue;
            if ($r['in_period'] > 0 && $r['client_id'] > 0 && !isset($clients['new'][$r['client_id']])) $counted[$r['client_id']] = true;
            if (!isset($clients['new'][$r['client_id']])) {
                $n1[$pid] ??= $zero; $n1In[$pid] ??= $zero;
                $n1[$pid][$i] += $r['cartons']; $n1In[$pid][$i] += $r['in_period'];
            }
            if (isset($stores[$r['client_id']])) {
                $avg[$pid] ??= $zero; $avgIn[$pid] ??= $zero;
                $avg[$pid][$i] += $r['cartons'] / count($stores); $avgIn[$pid][$i] += $r['in_period'] / count($stores);
            }
        }
        $orders = $ordersIn = [];
        foreach ($placed as $r) {
            $i = $index[$r['monday']] ?? null;
            if ($i === null) continue;
            $orders[$r['product_id']] ??= $zero; $ordersIn[$r['product_id']] ??= $zero;
            $orders[$r['product_id']][$i] += $r['cartons']; $ordersIn[$r['product_id']][$i] += $r['in_period'];
        }

        // Nowe sklepy : otwarte (udział z ich zamówień, można poprawić) i przyszłe (od dnia otwarcia). Wpisany ręcznie sklep,
        // który już zamawia, liczy się raz : jako nowy sklep.
        $newShops = $this->newShops($clients, $recent, $ships, $hyp, $network, $monday, $today);
        $open = array_fill(0, count($weeks), array_sum(array_map(fn($s) => $s['share'] / 100, $newShops)));
        $matched = [];
        foreach ($newShops as $shop) if ($shop['future'] !== null) $matched[$shop['future']] = $shop['name'];
        foreach ($hyp['future'] as $k => $f) if (!isset($matched[$k])) foreach ($weeks as $i => $w) $open[$i] += $f['share'] / 100 * self::openPart($w, $f['opening']);

        $ids = array_values(array_unique(array_merge(array_keys($n1), array_keys($avg), array_keys($orders), array_keys($fresh))));
        $storage = $this->plans->storage($ids);
        $hours = $this->forecast->hoursPerCarton();
        $now = $this->stock->stockCartons();
        $sold = $this->soldRecently($recent, $before);

        $rows = $plan = $withdrawn = $excluded = [];
        foreach ($ids as $pid) {
            $p = $info[$pid] ?? null;
            $name = (string) ($p['name'] ?? 'Produkt #' . $pid);
            $hasOrders = array_sum($orders[$pid] ?? []) > 0;
            if (!$hasOrders && (int) ($p['active'] ?? 0) !== 1) {
                if (array_sum($n1In[$pid] ?? []) > 0) $withdrawn[] = ['id' => $pid, 'name' => $name, 'cartons' => (int) round(array_sum($n1In[$pid]))];
                continue;
            }
            if (in_array($pid, $hyp['excluded'], true)) { $excluded[] = ['id' => $pid, 'name' => $name]; continue; }
            $demand = $inPeriod = $parts = [];
            foreach ($weeks as $i => $w) {
                [$b, $bIn, $a, $aIn] = [$n1[$pid][$i] ?? 0.0, $n1In[$pid][$i] ?? 0.0, $avg[$pid][$i] ?? 0.0, $avgIn[$pid][$i] ?? 0.0];
                $part = $period['parts'][$i];
                $extra = $fresh[$pid][$i] ?? 0.0;
                $forecast = $b * $g + $a * $open[$i] * $g + $extra;
                $o = $orders[$pid][$i] ?? 0.0;
                $demand[$i] = (int) round(max($forecast, $o));
                $inPeriod[$i] = max($bIn * $g + $aIn * $open[$i] * $g + $extra * $part, $ordersIn[$pid][$i] ?? 0.0);
                $parts[$i] = ['n1' => $b, 'growth' => $b * ($g - 1), 'new' => $a * $open[$i] * $g + $extra, 'orders' => max(0.0, $o - $forecast)];
            }
            if (array_sum($demand) <= 0) continue;
            $shelf = $storage[$pid]['shelf_life'] ?? null;
            $frozen = !($storage[$pid]['never_frozen'] ?? false);
            $cpp = self::cartonsPerPallet($p);
            $rows[$pid] = ['product_id' => $pid, 'name' => $name, 'category' => $p['category'] ?? null, 'cpp' => $cpp,
                'n1' => (int) round(array_sum($n1In[$pid] ?? [])), 'forecast' => (int) round(array_sum($inPeriod)), 'now' => (int) ($now[$pid] ?? 0),
                'shelf_life' => $shelf, 'max_weeks' => $shelf !== null ? (int) floor($shelf * $period['shelf_pct'] / 100 / 7) : null, 'never_frozen' => !$frozen,
                'hours_known' => isset($hours[$pid]), 'is_new' => isset($fresh[$pid]), 'not_sold' => $sold['before'][$pid] ?? false ? !isset($sold['now'][$pid]) : false,
                'parts' => $parts];
            $plan[$pid] = ['demand' => $demand, 'hours' => $hours[$pid] ?? null, 'max_weeks' => $rows[$pid]['max_weeks'], 'freezable' => $frozen];
        }

        // Godziny : produkt bez czasu partii i marszruty — średnia pozostałych (ważona kartonami).
        $hk = $ck = 0.0;
        foreach ($plan as $p) if ($p['hours'] !== null) { $c = array_sum($p['demand']); $hk += $c * $p['hours']; $ck += $c; }
        $average = $ck > 0 ? $hk / $ck : 0.0;
        foreach ($plan as &$p) $p['hours'] ??= $average;
        unset($p);

        $capacity = $this->capacity($hyp['capacity_hours'], $weeks, $average > 0);
        $result = PeriodStockPlanner::plan($capacity['weeks'], $plan, $hyp['buffer_days'] / 5);
        $summary = ['n1_total' => (int) round($total), 'n1_clients' => count($counted), 'matched' => $matched, 'now' => $now];
        return $this->present($summary, $period, $hyp, $weeks, $n, $rows, $plan, $result, $capacity, $growth, $g, $newShops, $clients, $withdrawn, $excluded, $average, $today);
    }

    /** Okres i tygodnie : od poniedziałku budowania zapasu do ostatniego tygodnia okresu + tygodnie po okresie. */
    private function period(array $input, string $today): array
    {
        [$from, $to] = [(string) ($input['from'] ?? ''), (string) ($input['to'] ?? '')];
        if (!self::isDate($from) || !self::isDate($to)) throw new CustomException('Podaj daty okresu (od, do).', 'errors', 422);
        if ($to < $from) throw new CustomException('Koniec okresu jest przed początkiem.', 'errors', 422);
        if ($to < $today) throw new CustomException('Ten okres już minął — wybierz przyszły.', 'errors', 422);
        $first = LogisticsPlanService::monday($from);
        $last = LogisticsPlanService::monday($to);
        $current = LogisticsPlanService::monday($today);
        $build = (string) ($input['build_from'] ?? '');
        if ($build !== '' && !self::isDate($build)) throw new CustomException('Data początku budowania zapasu jest nieprawidłowa.', 'errors', 422);
        $build = $build !== '' ? LogisticsPlanService::monday($build) : self::add($first, -7 * (int) $this->param('stock_plan.build_weeks', '4', 0, 26));
        // Bieżący tydzień jest już w toku (część wysłana, dni minęły) : plan zaczyna się od następnego poniedziałku.
        $earliest = $current !== $today && self::add($current, 7) <= $last ? self::add($current, 7) : $current;
        if ($build > max($first, $earliest)) throw new CustomException('Zapas trzeba zacząć budować najpóźniej w pierwszym tygodniu okresu.', 'errors', 422);
        $build = max($build, $earliest);

        // Rok temu : ten sam układ dni tygodnia (− 52 tygodnie). Wielkanoc w planie albo w jego bazie : tyle samo dni przed i po
        // Wielkanocy, inaczej szczyt trafia w zły tydzień — chyba że okres obejmuje Boże Narodzenie, a Wielkanocy nie.
        $shift = 364;
        $easter = null;
        $end = self::add($last, 6);
        $christmas = false;
        for ($y = (int) substr($from, 0, 4); $y <= (int) substr($to, 0, 4); $y++) if ("{$y}-12-25" >= $from && "{$y}-12-25" <= $to) $christmas = true;
        for ($y = (int) substr($build, 0, 4); $y <= (int) substr($end, 0, 4); $y++) {
            [$e, $old] = [Holidays::easter($y), Holidays::easter($y - 1)];
            $inside = $e >= $from && $e <= $to;
            $near = ($e >= $build && $e <= $end) || ($old >= self::add($build, -364) && $old <= self::add($end, -364));
            if ($inside || ($near && !$christmas && $easter === null)) { $shift = self::days($old, $e); $easter = $e; }
            if ($inside) break;
        }
        $baseFrom = $input['hyp']['base_from'] ?? null;
        $manual = false;
        if (is_string($baseFrom) && $baseFrom !== '') {
            if (!self::isDate($baseFrom)) throw new CustomException('Rok bazowy : nieprawidłowa data.', 'errors', 422);
            $own = self::days(LogisticsPlanService::monday($baseFrom), $first);
            if ($own < 28 || $own > 1100) throw new CustomException('Okres bazowy musi być wcześniejszy niż plan (od 4 tygodni do 3 lat).', 'errors', 422);
            $manual = $own !== $shift;
            $shift = $own;
            if ($manual) $easter = null;
        }
        if (self::add($last, -$shift) > $today) throw new CustomException('Okres bazowy (' . self::pl(self::add($from, -$shift)) . ' – ' . self::pl(self::add($to, -$shift))
            . ') jeszcze nie minął — nie ma z czym porównać. Wybierz bliższy okres albo wcześniejszy rok bazowy.', 'errors', 422);

        $weeks = [];
        for ($w = $build; $w <= $last; $w = self::add($w, 7)) $weeks[] = $w;
        $n = count($weeks);
        if ($n > self::MAX_WEEKS) throw new CustomException('Plan obejmuje najwyżej ' . self::MAX_WEEKS . ' tygodni — skróć okres albo zacznij budować zapas później.', 'errors', 422);
        for ($k = 1; $k <= self::TAIL_WEEKS; $k++) {
            $w = self::add($last, 7 * $k);
            if (self::add($w, 6 - $shift) >= $today) break;
            $weeks[] = $w;
        }
        $parts = [];
        foreach ($weeks as $w) {
            $in = 0;
            for ($d = 0; $d < 5; $d++) { $day = self::add($w, $d); if ($day >= $from && $day <= $to) $in++; }
            $parts[] = $in / 5;
        }
        return ['from' => $from, 'to' => $to, 'build_from' => $build, 'first' => $first, 'last' => $last, 'weeks' => $weeks, 'count' => $n, 'shift' => $shift, 'parts' => $parts,
            'base_from' => self::add($from, -$shift), 'base_to' => self::add($to, -$shift), 'base_manual' => $manual, 'easter' => $easter,
            'base_open' => self::add($last, 6 - $shift) >= $today, 'base_years' => (int) round($shift / 364), 'same_year' => $manual && $shift < 330,
            'earliest' => $earliest, 'started' => $weeks[0] > $first, 'tail' => count($weeks) - $n, 'shelf_pct' => $this->param('stock_plan.shelf_pct', '50', 1, 100)];
    }

    /** Założenia z formularza, sprawdzone ; null = wartość liczona automatycznie. */
    private function hypotheses(array $h, array $period): array
    {
        $number = function (mixed $v, string $label, float $min, float $max): ?float {
            if ($v === null || $v === '') return null;
            $x = str_replace([' ', "\u{00a0}", ','], ['', '', '.'], (string) (is_scalar($v) ? $v : ''));
            if (!is_numeric($x) || (float) $x < $min || (float) $x > $max) throw new CustomException("{$label} : liczba od {$min} do {$max}.", 'errors', 422);
            return (float) $x;
        };
        $shares = [];
        foreach (is_array($h['shares'] ?? null) ? $h['shares'] : [] as $id => $v) {
            $x = $number($v, 'Udział sklepu', 0, 1000);
            if ((int) $id > 0 && $x !== null) $shares[(int) $id] = $x;
        }
        $future = [];
        foreach (array_slice(is_array($h['future'] ?? null) ? array_values($h['future']) : [], 0, 50) as $f) {
            if (!is_array($f)) continue;
            $name = trim((string) ($f['name'] ?? ''));
            $opening = (string) ($f['opening'] ?? '');
            if (!self::isDate($opening)) throw new CustomException('Przyszły sklep' . ($name !== '' ? " « {$name} »" : '') . ' : podaj datę otwarcia.', 'errors', 422);
            $future[] = ['name' => mb_substr($name !== '' ? $name : 'Nowy sklep', 0, 80), 'opening' => $opening,
                'share' => $number($f['share'] ?? null, 'Udział sklepu', 0, 1000) ?? $this->param('stock_plan.new_shop_share', '80', 0, 1000)];
        }
        return [
            'base_from' => $period['base_manual'] ? $period['base_from'] : null,
            'growth' => $number($h['growth'] ?? null, 'Progresja (%)', -90, 400),
            'buffer_days' => $number($h['buffer_days'] ?? null, 'Bufor (dni)', 0, 5) ?? $this->param('stock_plan.buffer_days', '2', 0, 5),
            'capacity_hours' => $number($h['capacity_hours'] ?? null, 'Zdolność (h / tydzień)', 1, 100000),
            'shares' => $shares, 'future' => $future,
            'excluded' => array_values(array_unique(array_filter(array_map('intval', is_array($h['excluded'] ?? null) ? $h['excluded'] : [])))),
        ];
    }

    /**
     * Klienci : nowi (pierwsza wysyłka po początku bazy), porównywalni (obecni w ostatnich tygodniach i rok temu), odeszli
     * (przestali zamawiać), sezonowi po raz pierwszy (zamawiali tylko w okresie bazowym — zostają, do potwierdzenia),
     * sklepy (z nich « średni sklep » ; sieć, a bez sieci wszyscy).
     */
    private function clients(array $base, array $recent, array $before, array $ships, array $network, string $baseFrom, string $baseEnd, string $recentFrom, string $monday): array
    {
        $sum = function (array $rows): array { $out = []; foreach ($rows as $r) $out[$r['client_id']] = ($out[$r['client_id']] ?? 0.0) + $r['cartons']; return $out; };
        [$b, $now, $last] = [$sum($base), $sum($recent), $sum($before)];
        $new = $comparable = $lost = $season = $stores = [];
        $known = self::add($recentFrom, -358);
        foreach (array_keys($b + $now) as $id) {
            if ($id <= 0 || !isset($ships[$id])) continue;
            $start = $ships[$id]['first'];
            $end = $ships[$id]['last'] ?? '';
            if (($now[$id] ?? 0) <= 0) {
                // Bez zamówień od 8 tygodni : rok temu w tych tygodniach zamawiał, albo zaczął później i zamawiał jeszcze po okresie bazowym.
                if (($last[$id] ?? 0) > 0 || ($start > $known && $end > $baseEnd)) $lost[$id] = $b[$id];
                elseif ($start > $baseFrom) $season[$id] = $b[$id];
                continue;
            }
            if ($start > $baseFrom) { $new[$id] = true; continue; }
            if (($last[$id] ?? 0) > 0 && $start <= $known) $comparable[$id] = true;
            if (($b[$id] ?? 0) > 0) $stores[$id] = true;
        }
        $own = array_intersect_key($stores, $network);
        return ['new' => $new, 'comparable' => $comparable, 'lost' => $lost, 'season' => $season, 'stores' => $own ?: $stores, 'network' => (bool) $own,
            'names' => $this->orders->clientNames(array_keys($new + $lost + $season))];
    }

    /**
     * Progresja klientów i produktów porównywalnych (%) : ostatnie pełne tygodnie ÷ te same tygodnie rok temu, w granicach
     * forecast.trend_min / max. Tydzień Wielkanocy i poprzedni (jednego albo drugiego roku) pominięte : przesuwają się w kalendarzu.
     * @param callable(int):bool $product produkt porównywalny (sprzedawany już rok temu, dziś w planie)
     */
    private function growth(array $comparable, array $recent, array $before, callable $product): array
    {
        $skip = [];
        foreach (array_merge(array_column($recent, 'monday'), array_column($before, 'monday')) as $m) {
            $e = LogisticsPlanService::monday(Holidays::easter((int) substr($m, 0, 4)));
            foreach ([$e, self::add($e, -7)] as $x) { $skip[$x] = true; $skip[self::add($x, 364)] = true; }
        }
        $now = $last = [];
        foreach ($recent as $r) if (isset($comparable[$r['client_id']]) && !isset($skip[$r['monday']]) && $product($r['product_id'])) $now[$r['monday']] = ($now[$r['monday']] ?? 0.0) + $r['cartons'];
        foreach ($before as $r) {
            $m = self::add($r['monday'], 364);
            if (isset($comparable[$r['client_id']]) && !isset($skip[$m]) && $product($r['product_id'])) $last[$m] = ($last[$m] ?? 0.0) + $r['cartons'];
        }
        $mean = $last ? array_sum($last) / count($last) : 0.0;
        $used = array_filter($last, fn($v) => $v >= self::COVERAGE * $mean && $v > 0);
        $a = array_sum(array_intersect_key($now, $used));
        $b = array_sum($used);
        $out = ['value' => null, 'raw' => null, 'clients' => count($comparable), 'weeks' => count($used), 'now' => (int) round($a), 'last' => (int) round($b), 'bounded' => false];
        if ($b <= 0) return $out;
        $raw = $a / $b;
        $value = max($this->param('forecast.trend_min', '0.5', 0.1, 1), min($this->param('forecast.trend_max', '2', 1, 5), $raw));
        return ['value' => round(($value - 1) * 100, 1), 'raw' => round(($raw - 1) * 100, 1), 'bounded' => abs($raw - $value) > 1e-9] + $out;
    }

    /**
     * Nowe sklepy już otwarte : udział = ich kartony ÷ kartony średniego sklepu w tych samych pełnych tygodniach. Sklep wpisany
     * ręcznie jako przyszły, którego otwarcie minęło, jest łączony z nowym sklepem sieci o najbliższej pierwszej wysyłce
     * (14 dni przed, 28 po) : « future » = numer wpisu.
     */
    private function newShops(array $clients, array $recent, array $ships, array $hyp, array $network, string $monday, string $today): array
    {
        $byWeek = $store = [];
        foreach ($recent as $r) {
            if (isset($clients['new'][$r['client_id']])) $byWeek[$r['client_id']][$r['monday']] = ($byWeek[$r['client_id']][$r['monday']] ?? 0.0) + $r['cartons'];
            if (isset($clients['stores'][$r['client_id']])) $store[$r['monday']] = ($store[$r['monday']] ?? 0.0) + $r['cartons'] / count($clients['stores']);
        }
        $pairs = $future = $used = [];
        foreach ($hyp['future'] as $k => $f) {
            if ($f['opening'] > $today) continue;
            foreach (array_keys(array_intersect_key($clients['new'], $network)) as $id) {
                $d = self::days($f['opening'], $ships[$id]['first']);
                if ($d >= -14 && $d <= 28) $pairs[] = [abs($d), $k, $id];
            }
        }
        sort($pairs);
        foreach ($pairs as [, $k, $id]) if (!isset($future[$id]) && !isset($used[$k])) { $future[$id] = $k; $used[$k] = true; }
        $default = $this->param('stock_plan.new_shop_share', '80', 0, 1000);
        $out = [];
        foreach (array_keys($clients['new']) as $id) {
            // Pierwszy tydzień jest niepełny : liczymy od następnego poniedziałku.
            $from = self::add(LogisticsPlanService::monday($ships[$id]['first']), 7);
            $weeks = array_filter($store, fn($m) => $m >= $from && $m < $monday, ARRAY_FILTER_USE_KEY);
            $auto = count($weeks) >= self::MIN_SHARE_WEEKS && array_sum($weeks) > 0 ? round(array_sum(array_intersect_key($byWeek[$id] ?? [], $weeks)) / array_sum($weeks) * 100, 0) : null;
            $typed = isset($future[$id]) ? $hyp['future'][$future[$id]]['share'] : null;
            $out[] = ['id' => $id, 'name' => $clients['names'][$id] ?? 'Klient #' . $id, 'first' => $ships[$id]['first'], 'auto' => $auto, 'weeks' => count($weeks),
                'share' => $hyp['shares'][$id] ?? $auto ?? $typed ?? $default, 'manual' => isset($hyp['shares'][$id]), 'future' => $future[$id] ?? null];
        }
        usort($out, fn($a, $b) => [$b['first'], $a['name']] <=> [$a['first'], $b['name']]);
        return $out;
    }

    /**
     * Produkty sprzedawane teraz, a wprowadzone później niż początek bazy : w tygodniach, których baza jest sprzed premiery,
     * średnia ostatnich tygodni × kształt sieci (kartony tygodnia bazy ÷ poziom rok temu w ostatnich tygodniach, w granicach 0,5–2).
     * null = tydzień z prawdziwą bazą. @return array<int, list<?float>>
     */
    private function freshProducts(array $base, array $recent, array $before, array $debut, string $baseFrom, array $weeks, int $shift): array
    {
        $known = array_fill_keys(array_merge(array_column($base, 'product_id'), array_column($before, 'product_id')), true);
        $sum = [];
        foreach ($recent as $r) {
            $pid = $r['product_id'];
            if (!isset($known[$pid]) || ($debut[$pid] ?? '') >= $baseFrom) $sum[$pid][$r['monday']] = ($sum[$pid][$r['monday']] ?? 0.0) + $r['cartons'];
        }
        if (!$sum) return [];
        $level = $lastTotal = [];
        foreach ($base as $r) if (!isset($sum[$r['product_id']])) { $m = self::add($r['monday'], $shift); $level[$m] = ($level[$m] ?? 0.0) + $r['cartons']; }
        foreach ($before as $r) $lastTotal[$r['monday']] = ($lastTotal[$r['monday']] ?? 0.0) + $r['cartons'];
        $ref = $lastTotal ? array_sum($lastTotal) / count($lastTotal) : 0.0;
        $end = self::add(max(array_column($recent, 'monday')), 7);
        $out = [];
        foreach ($sum as $pid => $byWeek) {
            // Od pierwszego tygodnia sprzedaży, żeby produkt wprowadzony niedawno nie był zaniżony.
            $avg = array_sum($byWeek) / max(1, min(self::RECENT_WEEKS, (int) (self::days(min(array_keys($byWeek)), $end) / 7)));
            $launch = ($debut[$pid] ?? '') >= $baseFrom ? $debut[$pid] : '9999-12-31';
            foreach ($weeks as $w) {
                $out[$pid][] = self::add($w, -$shift) <= $launch ? $avg * ($ref > 0 && isset($level[$w]) ? max(0.5, min(2.0, $level[$w] / $ref)) : 1.0) : null;
            }
        }
        return $out;
    }

    /** @return array{now:array<int, bool>, before:array<int, bool>} produkty wysyłane w ostatnich tygodniach / w tych samych rok temu */
    private function soldRecently(array $recent, array $before): array
    {
        return ['now' => array_fill_keys(array_column($recent, 'product_id'), true), 'before' => array_fill_keys(array_column($before, 'product_id'), true)];
    }

    /** Zdolność tygodni w godzinach : założenie albo Prognoza 13 tygodni, × dni pracy (bez świąt kraju wyjazdu). */
    private function capacity(?float $own, array $weeks, bool $hoursKnown): array
    {
        $auto = $this->forecast->capacity();
        $hours = $own ?? (float) $auto['hours'];
        $country = $this->params->get('logistics.plan_departure_country', 'PL');
        $holidays = Holidays::between($weeks[0], self::add($weeks[count($weeks) - 1], 6), [$country]);
        $out = $off = [];
        foreach ($weeks as $w) {
            $days = [];
            for ($d = 0; $d < 5; $d++) { $day = self::add($w, $d); if (isset($holidays[$day][$country])) $days[] = ['date' => $day, 'name' => $holidays[$day][$country]]; }
            $off[] = $days;
            $out[] = $hours > 0 && $hoursKnown ? $hours * (5 - count($days)) / 5 : null;
        }
        return ['weeks' => $out, 'off' => $off, 'hours' => $hours > 0 ? $hours : null, 'auto' => $auto, 'manual' => $own !== null];
    }

    /** Wynik strony : tygodnie, produkty × poniedziałki, sumy, zamrażarka, co trzeba zdecydować. */
    private function present(array $summary, array $period, array $hyp, array $weeks, int $n, array $rows, array $plan, array $result, array $capacity, array $growth, float $g, array $newShops,
        array $clients, array $withdrawn, array $excluded, float $average, string $today): array
    {
        $places = max(0, (int) $this->params->get('stock.freezer_pallet_places', '0'));
        // Inne produkty w zamrażarce : bez znanych kartonów na paletę nie da się ich policzyć.
        $rest = array_diff_key($summary['now'], $rows);
        $other = 0.0;
        foreach ($this->orders->products(array_keys($rest)) as $id => $p) if ($cpp = self::cartonsPerPallet($p)) $other += $rest[$id] / $cpp;
        $other = round($other, 1);
        // Poniedziałek po okresie : zapas na tygodnie po okresie (gdy ich baza jest znana).
        $points = min($n + 1, count($weeks));
        $w = [];
        for ($i = 0; $i < $points; $i++) {
            $row = ['week_start' => $weeks[$i], 'iso_week' => (int) date('W', strtotime($weeks[$i])), 'in_period' => $weeks[$i] >= $period['first'] && $weeks[$i] <= $period['last'],
                'after' => $i >= $n, 'off' => $capacity['off'][$i], 'n1' => 0.0, 'growth' => 0.0, 'new' => 0.0, 'orders' => 0.0, 'demand' => 0, 'production' => 0, 'stock' => 0,
                'buffer' => 0, 'pallets' => 0.0, 'hours' => round($result['weeks'][$i]['hours'], 1), 'capacity_hours' => $capacity['weeks'][$i] !== null ? round($capacity['weeks'][$i], 1) : null,
                'missing_hours' => round($result['weeks'][$i]['missing_hours'], 1)];
            foreach ($rows as $pid => $r) {
                foreach (['n1', 'growth', 'new', 'orders'] as $k) $row[$k] += $r['parts'][$i][$k];
                $row['demand'] += $plan[$pid]['demand'][$i];
                foreach (['stock', 'buffer', 'production'] as $k) $row[$k] += $result['products'][$pid][$k][$i];
                if ($r['cpp']) $row['pallets'] += $result['products'][$pid]['stock'][$i] / $r['cpp'];
            }
            foreach (['n1', 'growth', 'new', 'orders'] as $k) $row[$k] = (int) round($row[$k]);
            $row['pallets'] = round($row['pallets'], 1);
            $row['pallets_all'] = round($row['pallets'] + $other, 1);
            // Zdolność w kartonach przy miksie tego tygodnia.
            $mix = $row['production'] > 0 ? $result['weeks'][$i]['hours'] / $row['production'] : $average;
            $row['capacity_cartons'] = $row['capacity_hours'] !== null && $mix > 0 ? (int) round($row['capacity_hours'] / $mix) : null;
            $row['load_pct'] = $row['capacity_hours'] ? (int) round($row['hours'] / $row['capacity_hours'] * 100) : null;
            $row['state'] = $row['after'] ? 'after' : ($row['missing_hours'] > 0.05 ? 'capacity' : ($places > 0 && $row['pallets_all'] > $places ? 'freezer' : (($row['load_pct'] ?? 0) >= 97 ? 'full' : 'ok')));
            $w[] = $row;
        }
        $missingNow = $stockNow = $surplus = 0;
        $products = [];
        foreach ($rows as $pid => $r) {
            unset($r['parts']);
            $stock = array_slice($result['products'][$pid]['stock'], 0, $points);
            $products[] = $r + ['stock' => $stock, 'production' => array_slice($result['products'][$pid]['production'], 0, $n), 'peak' => max($stock),
                'start_missing' => max(0, $stock[0] - $r['now']), 'start_surplus' => max(0, $r['now'] - $stock[0])];
            $surplus += max(0, $r['now'] - $stock[0]);
            $missingNow += max(0, $stock[0] - $r['now']);
            $stockNow += $r['now'];
        }
        usort($products, fn($a, $b) => [$b['forecast'], $b['peak'], $a['name']] <=> [$a['forecast'], $a['peak'], $b['name']]);
        $own = array_slice($w, 0, $n);
        $peakStock = array_keys(array_column($w, 'stock'), max(array_column($w, 'stock')))[0];
        $peakWeek = array_keys(array_column($own, 'demand'), max(array_column($own, 'demand')))[0];
        $peakPallets = array_keys(array_column($w, 'pallets_all'), max(array_column($w, 'pallets_all')))[0];
        $totals = [
            'n1' => array_sum(array_column($products, 'n1')), 'n1_total' => $summary['n1_total'], 'start_surplus' => $surplus, 'forecast' => array_sum(array_column($products, 'forecast')), 'peak_week' => $peakWeek, 'peak_stock' => $w[$peakStock]['stock'],
            'peak_stock_week' => $peakStock, 'peak_pallets' => $w[$peakPallets]['pallets_all'], 'peak_pallets_week' => $peakPallets, 'places' => $places, 'other_pallets' => $other,
            'stock_now' => $stockNow, 'start_missing' => $missingNow, 'missing_hours' => round(array_sum(array_column($own, 'missing_hours')), 1),
            'no_hours' => count(array_filter($products, fn($p) => !$p['hours_known'])), 'no_cpp' => count(array_filter($products, fn($p) => $p['cpp'] === null)),
            'no_shelf' => count(array_filter($products, fn($p) => $p['shelf_life'] === null)), 'products' => count($products),
        ];
        $list = fn(array $ids): array => array_map(fn($id) => ['id' => $id, 'name' => $clients['names'][$id] ?? 'Klient #' . $id, 'cartons' => (int) round($ids[$id])], array_keys($ids));
        $out = [
            'period' => array_intersect_key($period, array_flip(['from', 'to', 'build_from', 'base_from', 'base_to', 'base_manual', 'base_open', 'base_years', 'same_year', 'earliest', 'started', 'easter', 'tail', 'shelf_pct'])),
            'hyp' => $hyp, 'growth' => $growth + ['applied' => round(($g - 1) * 100, 1), 'manual' => $hyp['growth'] !== null],
            'capacity' => ['hours' => $capacity['hours'], 'manual' => $capacity['manual'], 'auto' => $capacity['auto']],
            'new_shops' => $newShops, 'stores' => ['count' => count($clients['stores']), 'network' => $clients['network'], 'base_clients' => $summary['n1_clients']],
            'matched' => (object) $summary['matched'], 'lost' => $list($clients['lost']), 'season' => $list($clients['season']),
            'withdrawn' => $withdrawn, 'excluded' => $excluded, 'weeks' => $w, 'count' => $n, 'products' => $products, 'totals' => $totals, 'today' => $today,
            'default_share' => $this->param('stock_plan.new_shop_share', '80', 0, 1000),
        ];
        $out['decisions'] = $this->decisions($out);
        return $out;
    }

    /** « Co trzeba zdecydować » : tylko to, co wynika z liczb. @return list<array{level:string, title:string, text:string}> */
    private function decisions(array $p): array
    {
        $f = fn(float|int $v, int $d = 0): string => number_format((float) $v, $d, ',', ' ');
        $label = fn(array $w): string => 'tydz. ' . $w['iso_week'] . ' (' . substr(self::pl($w['week_start']), 0, 5) . ')';
        $T = $p['totals'];
        $W = $p['weeks'];
        $own = array_slice($W, 0, $p['count']);
        $out = [];
        $short = array_filter($own, fn($w) => $w['missing_hours'] > 0.05);
        if ($short) $out[] = ['level' => 'bad', 'title' => 'Brakuje godzin', 'text' => implode(', ', array_map(fn($w) => $label($w) . ' : ' . $f($w['missing_hours']) . ' h', $short))
            . '. Zacznij budować zapas wcześniej albo dodaj godziny (soboty, więcej osób).'];
        $first = $W[0];
        if ($first['stock'] > $first['buffer'] && $T['start_missing'] > 0) $out[] = ['level' => 'warn', 'title' => 'Zapas potrzebny już na start', 'text' => 'na ' . self::pl($first['week_start']) . ' brakuje '
            . $f($T['start_missing']) . ' kartonów wobec tego, co leży dziś. ' . ($first['week_start'] > $p['period']['earliest'] ? 'Zacznij budować zapas wcześniej, żeby plan pokazał, kiedy je wyprodukować.'
                : 'Wcześniej już się nie da — potrzebne są dodatkowe godziny do tego dnia.')];
        $peak = $own[$T['peak_week']];
        if ($peak['capacity_cartons'] !== null && $peak['demand'] > $peak['capacity_cartons'] && $T['peak_stock'] > 0) $out[] = ['level' => 'info', 'title' => 'Szczyt : ' . $label($peak),
            'text' => 'wysyłki ' . $f($peak['demand']) . ' kartonów wobec zdolności ' . $f($peak['capacity_cartons']) . '. Różnica musi być wyprodukowana wcześniej : zapas rośnie do '
                . $f($T['peak_stock']) . ' kartonów, ' . $label($W[$T['peak_stock_week']]) . '.'];
        if ($T['places'] > 0) {
            $w = $W[$T['peak_pallets_week']];
            if ($T['peak_pallets'] > $T['places']) $out[] = ['level' => 'bad', 'title' => 'Zamrażarka', 'text' => $label($w) . ' : ' . $f($T['peak_pallets'], 1) . ' palet na ' . $f($T['places'])
                . ' miejsc — brakuje ' . $f(ceil($T['peak_pallets'] - $T['places'])) . '. Wynajmij miejsca albo zwiększ zdolność w szczycie, żeby produkować później.'];
        } else $out[] = ['level' => 'warn', 'title' => 'Zamrażarka', 'text' => 'Liczba miejsc paletowych nie jest podana (Moce produkcyjne albo Ustawienia) — plan nie sprawdza, czy zapas się zmieści.'];
        if ($p['capacity']['hours'] === null) $out[] = ['level' => 'warn', 'title' => 'Zdolność produkcji', 'text' => 'Brak aktywnych pracowników i godzin w ustawieniach : plan liczy bez limitu. Wpisz godziny na tydzień.'];
        if ($p['growth']['value'] === null && !$p['growth']['manual']) $out[] = ['level' => 'warn', 'title' => 'Progresja', 'text' => 'Brak porównywalnych tygodni rok temu — liczona 0 %. Wpisz progresję ręcznie.'];
        if ($p['growth']['bounded'] && !$p['growth']['manual']) $out[] = ['level' => 'warn', 'title' => 'Progresja', 'text' => 'Wynik ' . $f($p['growth']['raw'], 1) . ' % jest poza granicami ustawień — użyto '
            . $f($p['growth']['applied'], 1) . ' %. Sprawdź.'];
        if ($p['period']['base_open']) $out[] = ['level' => 'warn', 'title' => 'Rok bazowy', 'text' => 'Ostatni tydzień okresu bazowego jeszcze trwa — liczby wzrosną po jego zakończeniu.'];
        if ($p['period']['tail'] === 0) $out[] = ['level' => 'info', 'title' => 'Po okresie', 'text' => 'Tygodnie po ' . self::pl($p['period']['to'])
            . ' nie mają jeszcze porównania rok temu : plan kończy okres bez zapasu. Policz ponownie za kilka tygodni, żeby uwzględnić to, co wychodzi zaraz po okresie.'];
        if ($p['period']['base_years'] > 1 && !$p['growth']['manual']) $out[] = ['level' => 'warn', 'title' => 'Rok bazowy', 'text' => 'Baza jest sprzed więcej niż roku, a progresja dotyczy jednego roku — wpisz progresję ręcznie.'];
        if ($p['period']['same_year']) $out[] = ['level' => 'info', 'title' => 'Rok bazowy', 'text' => 'Baza jest z tego samego roku — progresja już w niej jest'
            . ($p['growth']['manual'] ? '. Wpisana ręcznie jest liczona dodatkowo.' : ', liczona 0 %.')];
        foreach ($p['season'] as $c) $out[] = ['level' => 'info', 'title' => $c['name'], 'text' => 'zamawiał tylko w okresie bazowym (' . $f($c['cartons']) . ' kart.) — liczony, potwierdź, że wróci.'];
        foreach ($p['hyp']['future'] as $k => $s) if (isset($p['matched']->$k)) $out[] = ['level' => 'warn', 'title' => $s['name'], 'text' => 'otwarcie ' . self::pl($s['opening'])
            . " minęło, a « {$p['matched']->$k} » już zamawia : wpis ręczny nie jest liczony. Usuń go, albo przesuń datę, jeśli to inny sklep."];
        elseif ($s['opening'] <= $p['period']['to']) $out[] = ['level' => 'info', 'title' => $s['name'], 'text' => 'otwarcie ' . self::pl($s['opening']) . ', udział '
            . $f($s['share']) . ' % średniego sklepu — do potwierdzenia.'];
        $not = array_filter($p['products'], fn($r) => $r['not_sold'] && $r['forecast'] > 0);
        if ($not) $out[] = ['level' => 'warn', 'title' => 'Produkty bez sprzedaży od ' . self::RECENT_WEEKS . ' tygodni', 'text' => implode(', ', array_slice(array_column($not, 'name'), 0, 6))
            . (count($not) > 6 ? ' i ' . (count($not) - 6) . ' innych' : '') . ' — wyłącz z planu te, które nie wrócą.'];
        return $out;
    }

    /** Kartony na paletę ; null = nieznane (1 karton, 1 × 1 : karta produktu nieuzupełniona). */
    private static function cartonsPerPallet(?array $p): ?float
    {
        $cpp = (float) ($p['cpp'] ?? 0);
        return $cpp <= 0 || ($cpp == 1.0 && (float) $p['cpl'] <= 1 && (float) $p['lpp'] <= 1) ? null : $cpp;
    }

    // --- Pomocnicze -----------------------------------------------------------------------------------------------

    /** Część tygodnia (pn–pt), w której sklep jest już otwarty. */
    private static function openPart(string $monday, string $opening): float
    {
        return max(0, min(5, 5 - self::days($monday, $opening))) / 5;
    }

    private function param(string $code, string $default, float $min, float $max): float
    {
        return max($min, min($max, (float) str_replace(',', '.', $this->params->get($code, $default))));
    }

    private static function isDate(mixed $v): bool
    {
        if (!is_string($v) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) return false;
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private static function add(string $date, int $days): string
    {
        return (new \DateTimeImmutable($date))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    /** Dni od $a do $b (ujemne, gdy $b jest wcześniej). */
    private static function days(string $a, string $b): int
    {
        return (int) (new \DateTimeImmutable($a))->diff(new \DateTimeImmutable($b))->format('%r%a');
    }

    private static function pl(string $date): string
    {
        return date('d.m.Y', strtotime($date));
    }
}
