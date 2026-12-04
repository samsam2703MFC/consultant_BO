<?php
declare(strict_types=1);

namespace App\Services\Product\Test;

use App\Core\TransactionManager;
use App\Repositories\Workshop\DevProductRepository;
use App\Services\Workshop\Execution\DevProductService;

/**
 * [460] C-15 (maquette 2) : nowe produkty, które mają tylko dawny « Status » (test_product.id_status) bez etapu.
 * Jeden ekran (Nowe produkty › Statusy → etapy, prawo « products ») : proponowany etap według jawnej reguły (RULES),
 * przypadki wątpliwe « do decyzji » nie są zaznaczone ; zatwierdzenie zapisuje etap (n_dev_product.stage, jak « Zmień
 * etap ») i dopisuje do historii produktu dawny status (n_dev_stage_history). Status zostaje w test_product — nic nie
 * jest kasowane. Gdy nie zostało nic do zrobienia, ekran znika z menu (PageTabs) i baner z tablicy Etapy.
 */
final class StatusStageService
{
    /**
     * Reguła : nazwa statusu (małe litery, bez polskich znaków) → [etap, pewny?]. Pierwsze dopasowanie (początek słowa)
     * wygrywa. Pewne : te same, co dotychczasowe wyliczenie tablicy i listy (1 Propozycja → pomysł, 2 W produkcji →
     * wprowadzenie, 3 Zakończone → wprowadzony) i nazwy, które wprost nazywają etap. Wątpliwe (do decyzji, bez
     * zaznaczenia) : « w testach » (który test ?), wstrzymane, anulowane, odrzucone (zatrzymać czy wrócić ?), « gotowy ».
     * CONFIRM : etapy, które ostatni wpis dziennika może potwierdzić w wątpliwym przypadku (etap wpisu, ta sama reguła) —
     * « W testach » + wpis « Test 2 » → test 2 ; « Gotowy » + wpis « Receptura » → receptura. Zatrzymanie nigdy.
     */
    public const CONFIRM = [
        'w test' => ['test1', 'test2'],
        'gotow' => ['recipe', 'launch'],
    ];

    public const RULES = [
        ['propozycj', 'idea', true],
        ['pomysl', 'idea', true],
        ['test 1', 'test1', true],
        ['test1', 'test1', true],
        ['test 2', 'test2', true],
        ['test2', 'test2', true],
        ['w test', 'test1', false],
        ['receptur', 'recipe', true],
        ['do wprowadzenia', 'launch', true],
        ['w produkcji', 'launch', true],
        ['wprowadzon', 'launched', true],
        ['zakonczon', 'launched', true],
        ['gotow', 'recipe', false],
        ['wstrzyman', 'stopped', false],
        ['anulowan', 'stopped', false],
        ['odrzucon', 'stopped', false],
    ];

    public function __construct(
        private DevProductRepository $repo,
        private TransactionManager $tx,
    ) {
    }

    public static function normalize(?string $name): string
    {
        $n = mb_strtolower(trim((string) $name));
        $n = strtr($n, ['ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z']);
        return (string) preg_replace('/\s+/u', ' ', $n);
    }

    /**
     * Proponowany etap : stage = etap do zatwierdzenia (pewny) albo null (do decyzji) ; maybe = podpowiedź w wątpliwym
     * przypadku. Wiersz z zapisanym już etapem innym niż domyślny « idea » (migracja 085), który nie zgadza się z regułą,
     * jest wątpliwy. Wątpliwy status, który etap ostatniego wpisu dziennika rozstrzyga (CONFIRM), jest pewny. Nieznany
     * status : do decyzji, podpowiedź = etap pokazywany dziś.
     * @return array{stage: ?string, sure: bool, maybe: ?string}
     */
    public static function propose(?string $statusName, ?string $storedStage, ?string $shownStage = null, ?string $lastEntryStage = null): array
    {
        $rule = self::match($statusName);
        if ($rule === null) return ['stage' => null, 'sure' => false, 'maybe' => $shownStage];
        [$pattern, $stage, $sure] = $rule;
        if (!$sure && isset(self::CONFIRM[$pattern])) {
            $entry = self::match($lastEntryStage);
            if ($entry !== null && $entry[2] && in_array($entry[1], self::CONFIRM[$pattern], true)) [$stage, $sure] = [$entry[1], true];
        }
        if ($sure && $storedStage !== null && $storedStage !== 'idea' && $storedStage !== $stage) $sure = false;
        return $sure ? ['stage' => $stage, 'sure' => true, 'maybe' => null] : ['stage' => null, 'sure' => false, 'maybe' => $stage];
    }

    /** @return array{0: string, 1: string, 2: bool}|null pierwsza reguła pasująca do nazwy (początek słowa) */
    private static function match(?string $name): ?array
    {
        $n = self::normalize($name);
        if ($n === '') return null;
        foreach (self::RULES as $rule) {
            if (preg_match('/(^|[\s(\-\/])' . preg_quote($rule[0], '/') . '/u', $n)) return $rule;
        }
        return null;
    }

    /** @return list<array> historia etapu produktu (karta : dawny status → etap, kto, kiedy) */
    public function history(int $id): array
    {
        try {
            $rows = $this->repo->stageHistory($id);
        } catch (\PDOException $e) {
            // Migracja 273 jeszcze nie wykonana : karta działa dalej, bez historii etapu.
            error_log('[status-stages] ' . $e->getMessage());
            return [];
        }
        return array_map(fn($h) => $h + ['stage_label' => DevProductService::STAGES[$h['stage']][0] ?? $h['stage'],
            'previous_label' => DevProductService::STAGES[$h['previous_stage'] ?? ''][0] ?? null], $rows);
    }

    public function pendingCount(): int
    {
        return $this->repo->statusPendingCount();
    }

    /** @return list<array> wiersze ekranu z propozycją */
    public function pending(): array
    {
        return array_map(function (array $r) {
            $p = self::propose($r['status_name'], $r['stored_stage'], $r['shown_stage'], $r['last_entry_stage']);
            return $r + ['proposed' => $p['stage'], 'sure' => $p['sure'], 'maybe' => $p['maybe'],
                'maybe_label' => $p['maybe'] !== null ? DevProductService::STAGES[$p['maybe']][0] : null];
        }, $this->repo->statusPending());
    }

    /** @return list<array{code: string, label: string}> etapy do wyboru (jak « Zmień etap », plus « wprowadzony » = stan pokazywany dla dawnego statusu 3) */
    public static function choices(): array
    {
        return array_map(fn($c) => ['code' => $c, 'label' => DevProductService::STAGES[$c][0]], array_keys(DevProductService::STAGES));
    }

    /**
     * Zatwierdzenie zaznaczonych : etap zapisany, dawny status dopisany do historii produktu. Produkt, który ma już etap
     * (zatwierdzony w międzyczasie) albo bez wybranego etapu, jest pominięty. Jedna transakcja.
     * @param list<mixed> $ids zaznaczone produkty ; @param array<mixed, mixed> $stages produkt => etap
     * @return array{applied: int, skipped: int}
     */
    public function apply(array $ids, array $stages, ?int $userId): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn($v) => filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]), $ids))));
        if (!$ids) return ['applied' => 0, 'skipped' => 0];
        $rows = [];
        foreach ($this->repo->statusPending($ids) as $r) $rows[(int) $r['id']] = $r;
        $now = date('Y-m-d H:i:s');
        return $this->tx->execute(function () use ($ids, $stages, $rows, $userId, $now) {
            $applied = 0;
            $skipped = 0;
            foreach ($ids as $id) {
                $stage = is_scalar($stages[$id] ?? null) ? (string) $stages[$id] : '';
                $r = $rows[$id] ?? null;
                if ($r === null || !isset(DevProductService::STAGES[$stage])) { $skipped++; continue; }
                $this->repo->addStageHistory($id, $stage, $r['shown_stage'], $r['id_status'] !== null ? (int) $r['id_status'] : null, $r['status_name'], $userId);
                $this->repo->saveDev($id, ['stage' => $stage, 'stage_changed_at' => $now, 'updated_by' => $userId]);
                $applied++;
            }
            return ['applied' => $applied, 'skipped' => $skipped];
        });
    }
}
