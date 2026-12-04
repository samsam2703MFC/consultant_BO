<?php
namespace App\Services\Staff;

use App\Exceptions\CustomException;
use App\Core\TransactionManager;
use App\Repositories\Dashboard\ProfitabilityRepository;
use App\Repositories\Staff\TeamBonusRepository;
use App\Repositories\Workshop\ParamRepository;
use App\Services\Dashboard\ProfitabilityService;
use DateTimeImmutable;

/**
 * Premie zespołów (progi) : sprzedaż grupy w miesiącu ÷ osoby grupy = sprzedaż na osobę — ta sama liczba co
 * kolumna « Sprzedaż na osobę » strony Rentowność (sprzedaż WDT działu grupy ÷ osoby opłacone w miesiącu,
 * ProfitabilityService::monthly), przeliczona na zł po kursie firmy. Od minimum (bonus.min_per_person_pln) próg
 * osiągnięty daje premię na osobę (n_bonus_tier). Bieżący miesiąc : stan na dziś i prognoza w obecnym tempie.
 *
 * Premia osoby = premia progu × dni obecności ÷ dni pracy grupy (odbicia na tabletach) przy bonus.presence_prorata ;
 * grupa bez odbić w miesiącu : cała premia progu. Zakładka « Premia » tabletu : tylko grupy z bonus_visible.
 * Ten sam miesiąc rok wcześniej (N-1) : kreska na wskaźniku tabletu i kolumna strony ERP ; bez osób opłaconych
 * w tamtym miesiącu sprzedaż N-1 dzielona przez osoby bieżącego miesiąca (people_estimated).
 */
final class TeamBonusService
{
    public function __construct(
        private ProfitabilityService $profitability,
        private ProfitabilityRepository $profit,
        private TeamBonusRepository $repo,
        private ParamRepository $params,
        private TransactionManager $tx,
    ) {
    }

    public const INFO_MAX = 500;
    /** [464] Seuils calculés arrondis au 1 000 zł (décision du 04.12.2026). */
    public const ROUND_TO = 1000;

    /**
     * [464] Sprzedaż na osobę, przy której koszt pracownika (średni koszt brutto) stanowi $pct % sprzedaży :
     * koszt × 100 ÷ %, zaokrąglone do 1 000 zł (8 000 zł i 17,5 % → 45 714 → 46 000 zł).
     */
    public static function thresholdFor(float $avgCost, float $pct): float
    {
        if ($avgCost <= 0 || $pct <= 0) throw new \InvalidArgumentException('Koszt i udział muszą być dodatnie.');
        return round($avgCost * 100 / $pct / self::ROUND_TO) * self::ROUND_TO;
    }

    /** @return array{avg_cost:?float, min_pct:?float, min:float, threshold:float, prorata:bool, show_people:bool, info_pl:string, info_fr:string, tiers:list<array{id:int, from:float, amount:float, pct:?float, pct_derived:bool}>} */
    public function settings(): array
    {
        $min = $this->params->get('bonus.min_per_person_pln', '30000');
        $min = is_numeric($min) && (float) $min > 0 ? (float) $min : 30000.0;
        $tiers = $this->repo->tiers();
        $first = self::nextTier(null, $min, $tiers);
        // [464] Koszt brutto pracownika (ustawienie wpisane) i udział minimum ; progi sprzed [464] bez % : udział wyliczony z progu.
        $num = fn(string $code) => is_numeric($v = $this->params->get($code, '')) && (float) $v > 0 ? (float) $v : null;
        $avgCost = $num('bonus.avg_gross_cost_pln');
        foreach ($tiers as &$t) {
            $t['pct_derived'] = $t['pct'] === null && $avgCost !== null && $t['from'] > 0;
            if ($t['pct_derived']) $t['pct'] = round($avgCost * 100 / $t['from'], 2);
        }
        unset($t);
        return [
            'avg_cost' => $avgCost,
            'min_pct' => $num('bonus.min_cost_pct'),
            'min' => $min,
            // Pierwsza sprzedaż na osobę, która daje premię : minimum albo pierwszy próg, jeśli wyżej.
            'threshold' => max($min, $first['from'] ?? $min),
            'prorata' => $this->params->get('bonus.presence_prorata', '1') === '1',
            'show_people' => $this->params->get('bonus.show_people', '1') === '1',
            // Informacja (i) w zakładce tabletu (np. coboty nie liczą się jako osoby) ; pusta = brak.
            'info_pl' => trim($this->params->get('bonus.info_pl', '')),
            'info_fr' => trim($this->params->get('bonus.info_fr', '')),
            'tiers' => $tiers,
        ];
    }

    /**
     * Próg osiągnięty przy danej sprzedaży na osobę : najwyższy próg ≤ sprzedaż, nie niższy niż minimum.
     * @param list<array{from:float, amount:float}> $tiers rosnąco
     * @return ?array{index:int, from:float, amount:float}
     */
    public static function tierFor(?float $perPerson, float $min, array $tiers): ?array
    {
        if ($perPerson === null || $perPerson < $min) return null;
        $hit = null;
        foreach (array_values($tiers) as $i => $t) {
            if ($t['from'] <= $perPerson + 1e-6) $hit = ['index' => $i, 'from' => $t['from'], 'amount' => $t['amount']];
        }
        return $hit;
    }

    /** Pierwszy próg powyżej danej sprzedaży na osobę (następny cel), od minimum. */
    public static function nextTier(?float $perPerson, float $min, array $tiers): ?array
    {
        foreach (array_values($tiers) as $i => $t) {
            if ($t['from'] >= $min && ($perPerson === null || $t['from'] > $perPerson + 1e-6)) return ['index' => $i, 'from' => $t['from'], 'amount' => $t['amount']];
        }
        return null;
    }

    /** Strona ERP : ustawienia, grupy z widocznością, bieżący miesiąc (stan i prognoza) i poprzedni (zamknięty). */
    public function overview(?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
        $settings = $this->settings();
        [$previous, $current, $rate, $lastYear] = $this->months($today);
        $fraction = (float) $this->profitability->period('month', $today)['elapsed'];
        $employees = $this->repo->sectionEmployees();
        $groups = [];
        $covered = [];
        foreach ($this->repo->groups() as $g) {
            $section = $g['id_section'] !== null ? (int) $g['id_section'] : null;
            // [449] Osoby grupy = Pracownicy produkcji działu grupy ; osoby miesiąca = aktywne z prawem do premii.
            $team = $section !== null ? array_values(array_filter($employees, fn($e) => $e['section'] === $section)) : [];
            if ($section !== null) $covered[$section] = true;
            $counted = count(array_filter($team, fn($e) => $e['active'] && $e['eligible']));
            $now = $this->figures($current, $section, $rate, $settings, $counted > 0 ? (float) $counted : null, $fraction);
            $groups[] = [
                'id' => (int) $g['id'], 'name' => $g['name_pl'], 'color' => $g['color'], 'visible' => (bool) $g['bonus_visible'],
                'section' => $section !== null, 'section_id' => $section,
                'current' => $now,
                'previous' => $this->figures($previous, $section, $rate, $settings),
                'last_year' => $this->lastYear($lastYear, $section, $rate, $settings, $now),
                'team' => $this->teamRows($team, (float) ($now['bonus_projection'] ?? 0.0), $settings, $today),
            ];
        }
        // [449] Pracownicy produkcji, których dział nie ma grupy premii : pokazani, żeby nikt nie zniknął.
        $orphans = array_values(array_map(fn($e) => ['name' => $e['name'], 'active' => $e['active']],
            array_filter($employees, fn($e) => !isset($covered[$e['section']]) && $e['active'])));
        return $settings + [
            'rate' => $rate,
            'groups' => $groups,
            'orphans' => $orphans,
            'current_label' => ProfitabilityService::monthLabel($current['ym']),
            'previous_label' => ProfitabilityService::monthLabel($previous['ym']),
            'last_year_label' => ProfitabilityService::monthLabel($lastYear['ym']),
            'elapsed' => $this->profitability->period('month', $today)['elapsed'],
        ];
    }

    /**
     * Zakładka « Premia » tabletu dla grupy : null, gdy zakładka grupy wyłączona.
     * $employeeId : osoba zalogowana na tablecie (jej wiersz « ja » ; bez bonus.show_people tylko ten wiersz).
     */
    public function forGroup(int $groupId, ?int $employeeId, ?DateTimeImmutable $today = null): ?array
    {
        $group = $this->repo->group($groupId);
        if ($group === null || !(int) $group['bonus_visible']) return null;
        $today ??= new DateTimeImmutable('today');
        $settings = $this->settings();
        [$previous, $current, $rate, $lastYear] = $this->months($today);
        $section = $group['id_section'] !== null ? (int) $group['id_section'] : null;
        // [449] Même équipe que la page ERP : Pracownicy produkcji du dział (actifs, éligibles) ; groupe sans dział :
        // les personnes rattachées au groupe sur la tablette, comme avant.
        $members = $section !== null ? array_values(array_filter($this->repo->sectionEmployees(), fn($e) => $e['section'] === $section && $e['active'] && $e['eligible'])) : [];
        $fraction = (float) $this->profitability->period('month', $today)['elapsed'];
        $now = $this->figures($current, $section, $rate, $settings, $members ? (float) count($members) : null, $fraction);
        $before = $this->figures($previous, $section, $rate, $settings);
        $remaining = self::workingDaysAfter($today);

        $next = self::nextStep($now, $settings, $remaining);
        $team = $members ? $this->membersBonus($members, $now['bonus_projection'] ?? 0.0, $settings, $today) : $this->persons($groupId, $now['bonus_projection'] ?? 0.0, $settings, $today);
        $presence = ['group_days' => $team['group_days']];
        $persons = [];
        foreach ($team['persons'] as $row) {
            $row['me'] = $row['id'] === $employeeId;
            if ($settings['show_people'] || $row['me']) $persons[] = $row;
        }

        return [
            'group' => ['id' => (int) $group['id'], 'name_pl' => $group['name_pl'], 'name_fr' => $group['name_fr'] ?: $group['name_pl']],
            'ym' => $current['ym'],
            'previous_ym' => $previous['ym'],
            'elapsed' => $this->profitability->period('month', $today)['elapsed'],
            'remaining_days' => $remaining,
            'min' => $settings['min'],
            'threshold' => $settings['threshold'],
            'tiers' => array_map(fn($t) => ['from' => $t['from'], 'amount' => $t['amount'], 'below_min' => $t['from'] < $settings['min'],
                'reached' => $now['per_person'] !== null && $t['from'] >= $settings['min'] && $now['per_person'] + 1e-6 >= $t['from'],
                'projected' => $now['projection'] !== null && $t['from'] >= $settings['min'] && $now['projection'] + 1e-6 >= $t['from']], $settings['tiers']),
            'current' => $now,
            'previous' => $before,
            'last_year_ym' => $lastYear['ym'],
            'last_year' => $this->lastYear($lastYear, $section, $rate, $settings, $now),
            'info_pl' => $settings['info_pl'],
            'info_fr' => $settings['info_fr'],
            'next' => $next,
            'prorata' => $settings['prorata'] && $presence['group_days'] > 0,
            'group_days' => $presence['group_days'],
            'show_people' => $settings['show_people'],
            'persons' => $persons,
            'rate' => $rate,
        ];
    }

    /**
     * Następny próg grupy (od prognozy) i ile sprzedaży grupy jeszcze do końca miesiąca, żeby go mieć (od stanu na dziś).
     * @return ?array{index:int, from:float, amount:float, missing_group:float, missing_per_person:float, per_day:?float}
     */
    public static function nextStep(array $now, array $settings, int $remainingDays): ?array
    {
        $next = $now['available'] ? self::nextTier($now['projection'], $settings['min'], $settings['tiers']) : null;
        if ($next === null) return null;
        $missing = max(0.0, $next['from'] * $now['people'] - $now['revenue_pln']);
        return $next + ['missing_group' => round($missing), 'missing_per_person' => round($missing / $now['people']),
            'per_day' => $remainingDays > 0 ? round($missing / $remainingDays) : null];
    }

    /**
     * Osoby grupy z dniami obecności w miesiącu i premią osoby : premia progu × dni obecności ÷ dni pracy grupy
     * (bonus.presence_prorata ; grupa bez odbić : cała premia).
     * @return array{persons:list<array{id:int, name:string, days:int, share:float, amount:float}>, group_days:int}
     */
    public function persons(int $groupId, float $amount, array $settings, DateTimeImmutable $today): array
    {
        $presence = $this->repo->presence($groupId, $today->modify('first day of this month')->format('Y-m-d'), $today->format('Y-m-d'));
        $persons = [];
        foreach ($presence['people'] as $p) {
            $share = $settings['prorata'] && $presence['group_days'] > 0 ? min(1.0, $p['days'] / $presence['group_days']) : 1.0;
            $persons[] = ['id' => $p['id'], 'name' => $p['name'], 'days' => $p['days'], 'share' => round($share, 3), 'amount' => round($amount * $share)];
        }
        return ['persons' => $persons, 'group_days' => $presence['group_days']];
    }

    /**
     * [449] Personnes d'un groupe pour la premie (tablette, session du kierownik) : Pracownicy produkcji du dział, actives
     * avec droit à la premie ; groupe sans dział (ou dział sans employé compté) : rattachement tablette, comme avant.
     * @return array{persons:list<array{id:?int, name:string, days:int, share:float, amount:float}>, group_days:int}
     */
    public function teamFor(int $groupId, ?int $section, float $amount, array $settings, DateTimeImmutable $today): array
    {
        $members = $section !== null ? array_values(array_filter($this->repo->sectionEmployees(), fn($e) => $e['section'] === $section && $e['active'] && $e['eligible'])) : [];
        return $members ? $this->membersBonus($members, $amount, $settings, $today) : $this->persons($groupId, $amount, $settings, $today);
    }

    /**
     * [449] Premia osób z Pracowników produkcji (tablet : id = profil tabletu, pour « ja »).
     * @return array{persons:list<array{id:?int, name:string, days:int, share:float, amount:float}>, group_days:int}
     */
    private function membersBonus(array $members, float $amount, array $settings, DateTimeImmutable $today): array
    {
        $p = $this->repo->presenceOf(array_column($members, 'prod_id'), $today->modify('first day of this month')->format('Y-m-d'), $today->format('Y-m-d'));
        $persons = [];
        foreach ($members as $m) {
            $days = $m['prod_id'] !== null ? ($p['days'][$m['prod_id']] ?? 0) : 0;
            $share = $settings['prorata'] && $p['group_days'] > 0 ? min(1.0, $days / $p['group_days']) : 1.0;
            $persons[] = ['id' => $m['prod_id'], 'name' => $m['name'], 'days' => $days, 'share' => round($share, 3), 'amount' => round($amount * $share)];
        }
        return ['persons' => $persons, 'group_days' => $p['group_days']];
    }

    /**
     * [449] Page ERP : toute l'équipe du dział (Pracownicy produkcji), avec la premie prévue des personnes comptées ;
     * inactives ou sans droit à la premie : listées avec la raison, sans montant.
     * @return array{rows:list<array{name:string, counted:bool, reason:?string, days:?int, share:?float, amount:?float, tablet:bool}>, group_days:int}
     */
    private function teamRows(array $team, float $amount, array $settings, DateTimeImmutable $today): array
    {
        $counted = array_values(array_filter($team, fn($e) => $e['active'] && $e['eligible']));
        $bonus = $this->membersBonus($counted, $amount, $settings, $today);
        $rows = [];
        foreach ($counted as $i => $e) {
            $b = $bonus['persons'][$i];
            $rows[] = ['name' => $e['name'], 'counted' => true, 'reason' => null, 'days' => $b['days'], 'share' => $b['share'], 'amount' => $b['amount'], 'tablet' => $e['prod_id'] !== null];
        }
        foreach ($team as $e) {
            if ($e['active'] && $e['eligible']) continue;
            $rows[] = ['name' => $e['name'], 'counted' => false, 'reason' => !$e['active'] ? 'nieaktywny' : 'bez prawa do premii', 'days' => null, 'share' => null, 'amount' => null, 'tablet' => $e['prod_id'] !== null];
        }
        return ['rows' => $rows, 'group_days' => $bonus['group_days']];
    }

    public function saveSettings(array $input, ?int $userId): void
    {
        $num = fn($v) => trim(str_replace([' ', "\u{00a0}", ','], ['', '', '.'], (string) $v));
        // [464] Formularz « udział kosztu » : minimum i progi wyliczone z kosztu brutto pracownika i procentów.
        $costParams = [];
        if (array_key_exists('avg_cost', $input)) {
            [$input, $costParams] = $this->fromCostShares($input, $num);
        }
        $min = $num($input['min'] ?? '');
        if (!is_numeric($min) || (float) $min <= 0 || (float) $min > 10000000) {
            throw new CustomException('Minimum : sprzedaż na osobę w zł (więcej niż 0).', 'errors', 422);
        }
        $min = round((float) $min, 2);
        $tiers = [];
        foreach ((array) ($input['tiers'] ?? []) as $i => $t) {
            $from = $num($t['from'] ?? '');
            $amount = $num($t['amount'] ?? '');
            if ($from === '' && $amount === '') continue;
            $n = count($tiers) + 1;
            if (!is_numeric($from) || (float) $from <= 0 || (float) $from > 10000000) throw new CustomException("Próg {$n} : sprzedaż na osobę w zł.", 'errors', 422);
            if (!is_numeric($amount) || (float) $amount < 0 || (float) $amount > 1000000) throw new CustomException("Próg {$n} : premia na osobę w zł (0 lub więcej).", 'errors', 422);
            if ((float) $from < $min) throw new CustomException("Próg {$n} (" . number_format((float) $from, 0, ',', ' ') . ' zł) jest poniżej minimum ' . number_format($min, 0, ',', ' ') . ' zł.', 'errors', 422);
            $tiers[] = ['from' => round((float) $from, 2), 'amount' => round((float) $amount, 2), 'pct' => isset($t['pct']) ? (float) $t['pct'] : null];
        }
        if (!$tiers) throw new CustomException('Dodaj co najmniej jeden próg premii.', 'errors', 422);
        usort($tiers, fn($a, $b) => $a['from'] <=> $b['from']);
        for ($i = 1; $i < count($tiers); $i++) {
            if (abs($tiers[$i]['from'] - $tiers[$i - 1]['from']) < 0.005) throw new CustomException('Dwa progi od tej samej sprzedaży na osobę'
                . ($costParams ? ' (' . number_format($tiers[$i]['from'], 0, ',', ' ') . ' zł po zaokrągleniu do ' . number_format(self::ROUND_TO, 0, ',', ' ') . ' zł) : zmień procent.' : '.'), 'errors', 422);
        }
        $flag = fn($k, $default) => array_key_exists($k, $input) ? (filter_var($input[$k], FILTER_VALIDATE_BOOLEAN) ? '1' : '0') : $default;
        $info = [];
        foreach (['info_pl', 'info_fr'] as $k) {
            if (!array_key_exists($k, $input)) continue;
            $text = trim(preg_replace('/\s+/u', ' ', (string) $input[$k]));
            if (mb_strlen($text) > self::INFO_MAX) throw new CustomException('Informacja (i) : najwyżej ' . self::INFO_MAX . ' znaków.', 'errors', 422);
            $info['bonus.' . $k] = $text;
        }
        $this->tx->execute(function () use ($min, $tiers, $userId, $input, $flag, $info, $costParams) {
            foreach ($costParams as $code => $value) $this->params->setValue($code, $value, $userId);
            $this->params->setValue('bonus.min_per_person_pln', (string) $min, $userId);
            $this->params->setValue('bonus.presence_prorata', $flag('prorata', $this->params->get('bonus.presence_prorata', '1')), $userId);
            $this->params->setValue('bonus.show_people', $flag('show_people', $this->params->get('bonus.show_people', '1')), $userId);
            foreach ($info as $code => $text) $this->params->setValue($code, $text, $userId);
            $this->repo->replaceTiers($tiers, $userId);
        });
    }

    /**
     * [464] Koszt brutto pracownika + udział minimum (%) + udział każdego progu (%) → minimum i progi w zł (koszt × 100 ÷ %,
     * zaokrąglone do 1 000 zł). Zwraca dane w postaci starego formularza (min, tiers[from, amount, pct]) i parametry do zapisu.
     * @return array{0: array, 1: array<string, string>}
     */
    private function fromCostShares(array $input, callable $num): array
    {
        $cost = $num($input['avg_cost'] ?? '');
        if (!is_numeric($cost) || (float) $cost <= 0 || (float) $cost > 1000000) {
            throw new CustomException('Średni koszt brutto pracownika produkcji : kwota w zł (więcej niż 0).', 'errors', 422);
        }
        $pct = function ($v, string $what) use ($num): float {
            $p = $num($v);
            if (!is_numeric($p) || (float) $p <= 0 || (float) $p > 100) throw new CustomException("{$what} : udział kosztu w % (więcej niż 0, najwyżej 100).", 'errors', 422);
            return round((float) $p, 2);
        };
        $cost = round((float) $cost, 2);
        $minPct = $pct($input['min_pct'] ?? '', 'Minimum');
        $input['min'] = (string) self::thresholdFor($cost, $minPct);
        $tiers = [];
        foreach ((array) ($input['tiers'] ?? []) as $t) {
            $p = trim((string) ($t['pct'] ?? ''));
            $amount = trim((string) ($t['amount'] ?? ''));
            if ($p === '' && $amount === '') continue;
            $n = count($tiers) + 1;
            $tp = $pct($p, "Próg {$n}");
            $pl = fn(float $v) => str_replace('.', ',', (string) $v);
            if ($tp > $minPct) throw new CustomException("Próg {$n} : udział {$pl($tp)} % jest wyższy niż minimum {$pl($minPct)} % (próg byłby poniżej minimum).", 'errors', 422);
            $tiers[] = ['from' => (string) self::thresholdFor($cost, $tp), 'amount' => $amount, 'pct' => $tp];
        }
        $input['tiers'] = $tiers;
        return [$input, ['bonus.avg_gross_cost_pln' => (string) $cost, 'bonus.min_cost_pct' => (string) $minPct]];
    }

    public function setVisible(int $groupId, mixed $visible): void
    {
        if ($this->repo->group($groupId) === null) throw new CustomException('Nie ma takiej aktywnej grupy.', 'errors', 404);
        $this->repo->setVisible($groupId, filter_var($visible, FILTER_VALIDATE_BOOLEAN));
    }

    /** Dni robocze (pon.–pt.) po dzisiejszym do końca miesiąca. */
    public static function workingDaysAfter(DateTimeImmutable $today): int
    {
        $n = 0;
        $last = (int) $today->format('t');
        for ($d = (int) $today->format('j') + 1; $d <= $last; $d++) {
            if ((int) $today->setDate((int) $today->format('Y'), (int) $today->format('n'), $d)->format('N') <= 5) $n++;
        }
        return $n;
    }

    /** @return array{0:array, 1:array, 2:float, 3:array} poprzedni miesiąc, bieżący, kurs EUR → zł, ten sam miesiąc rok wcześniej */
    private function months(DateTimeImmutable $today): array
    {
        $rate = $this->profit->eurRate();
        $rate = $rate > 0 ? $rate : 1.0;
        $monthly = $this->profitability->monthly($today, $rate, 13);
        return [$monthly[11], $monthly[12], $rate, $monthly[0]];
    }

    /** Ten sam miesiąc rok wcześniej : sprzedaż na osobę ; bez osób w tamtym miesiącu — osoby bieżącego miesiąca. */
    private function lastYear(array $month, ?int $section, float $rate, array $settings, array $now): array
    {
        $f = $this->figures($month, $section, $rate, $settings) + ['people_estimated' => false];
        if (!$f['available'] && $f['revenue_pln'] !== null && $f['revenue_pln'] > 0 && $now['people'] !== null && $now['people'] > 0) {
            $f['per_person'] = round($f['revenue_pln'] / $now['people']);
            $f['projection'] = $f['per_person'];
            $f['people'] = $now['people'];
            $f['available'] = true;
            $f['people_estimated'] = true;
        }
        return $f;
    }

    /** Sprzedaż grupy, osoby, sprzedaż na osobę (stan i prognoza) i premia progu w danym miesiącu serii. */
    private function figures(array $month, ?int $section, float $rate, array $settings, ?float $peopleNow = null, float $fraction = 1.0): array
    {
        $g = $section !== null ? ($month['groups'][$section] ?? null) : null;
        $people = $g !== null && $g['people'] !== null ? (float) $g['people'] : 0.0;
        // [449] Mois en cours : les personnes = Pracownicy produkcji du dział (actives, droit à la premie) ; prévision =
        // vente du mois au rythme actuel (vente ÷ part du mois écoulée) ÷ ces personnes. Mois clôturés : analyse des coûts.
        if ($month['current'] && $peopleNow !== null && $peopleNow > 0 && $g !== null) {
            $revenue = $g['revenue'] * $rate;
            $perPerson = $revenue / $peopleNow;
            $projection = $fraction > 0 ? $revenue / $fraction / $peopleNow : $perPerson;
            $tier = self::tierFor($perPerson, $settings['min'], $settings['tiers']);
            $tierProjection = self::tierFor($projection, $settings['min'], $settings['tiers']);
            return ['available' => true, 'people' => $peopleNow, 'people_source' => 'employees', 'revenue_pln' => round($revenue), 'per_person' => round($perPerson),
                'projection' => round($projection), 'tier' => $tier['index'] ?? null, 'tier_projection' => $tierProjection['index'] ?? null,
                'bonus' => $tier['amount'] ?? 0.0, 'bonus_projection' => $tierProjection['amount'] ?? 0.0];
        }
        if ($g === null || $people <= 0) {
            return ['available' => false, 'people' => $people > 0 ? round($people, 1) : null, 'revenue_pln' => $g !== null ? round($g['revenue'] * $rate) : null,
                'per_person' => null, 'projection' => null, 'tier' => null, 'tier_projection' => null, 'bonus' => null, 'bonus_projection' => null];
        }
        $revenue = $g['revenue'] * $rate;
        $perPerson = $revenue / $people;
        // Bieżący miesiąc : sprzedaż na osobę w obecnym tempie (jak Rentowność) ; zamknięty : sprzedaż ÷ osoby.
        $projection = $g['revenue_per_person'] !== null ? $g['revenue_per_person'] * $rate : $perPerson;
        if (!$month['current']) $projection = $perPerson;
        $tier = self::tierFor($perPerson, $settings['min'], $settings['tiers']);
        $tierProjection = self::tierFor($projection, $settings['min'], $settings['tiers']);
        return [
            'available' => true, 'people' => round($people, 1), 'revenue_pln' => round($revenue), 'per_person' => round($perPerson), 'projection' => round($projection),
            'tier' => $tier['index'] ?? null, 'tier_projection' => $tierProjection['index'] ?? null,
            'bonus' => $tier['amount'] ?? 0.0, 'bonus_projection' => $tierProjection['amount'] ?? 0.0,
        ];
    }
}
