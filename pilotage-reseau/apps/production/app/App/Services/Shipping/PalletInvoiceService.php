<?php
declare(strict_types=1);

namespace App\Services\Shipping;

use App\Repositories\Shipping\PalletInvoiceRepository;
use App\Services\Organization\Wizards\InvoicesKsefDayService;

/**
 * Palety i faktury (Logistyka › Wysyłki i dokumenty) : każda paleta okresu, jej faktura WDT, na kogo i czy nie policzono jej
 * dwa razy. Tylko odczyt. Faktury wpisane ręcznie (FAC) nie mają numerów palet, więc ta strona ich nie zna.
 */
final class PalletInvoiceService
{
    public const PER_PAGE = 100;
    /** Kafelki = filtry, w tej kolejności. */
    public const TILES = ['all' => 'Wszystkie palety', 'double' => 'Podwójnie', 'none' => 'Bez faktury', 'client' => 'Inny klient',
        'count' => 'Inna liczba kartonów', 'check' => 'Do sprawdzenia', 'ok' => 'Bez uwag'];
    private const MONTHS = [1 => 'Styczeń', 'Luty', 'Marzec', 'Kwiecień', 'Maj', 'Czerwiec', 'Lipiec', 'Sierpień', 'Wrzesień', 'Październik', 'Listopad', 'Grudzień'];
    private const STATES = [1 => 'w budowie', 2 => 'gotowa', 3 => 'wysłana'];

    public function __construct(private PalletInvoiceRepository $repo)
    {
    }

    /**
     * @param array{period?:string, customer?:mixed, show?:string, q?:string, page?:mixed} $query
     * @param bool $all wszystkie wiersze (wydruk, CSV), bez podziału na strony
     */
    public function overview(array $query, ?string $today = null, bool $all = false): array
    {
        $today ??= date('Y-m-d');
        $text = static fn(string $k): string => is_scalar($query[$k] ?? null) ? trim((string) $query[$k]) : '';
        $periods = $this->periods($today);
        $period = isset($periods[$text('period')]) ? $text('period') : substr($this->repo->lastShipped($today) ?? $today, 0, 7);
        $q = mb_substr($text('q'), 0, 80);
        $customer = (int) $text('customer');

        $from = strlen($period) === 4 ? $period . '-01-01' : $period . '-01';
        $to = strlen($period) === 4 ? $period . '-12-31' : date('Y-m-t', strtotime($from));
        $rows = $this->check($this->repo->idsBetween($from, $to), $today);
        $customers = $this->customers($rows);

        // Numer palety albo faktury : ze wszystkich miesięcy. Nazwa klienta : w wybranym okresie.
        $elsewhere = 0;
        if ($q !== '') {
            $named = array_filter($rows, static fn(array $r) => self::named($r, $q));
            $pallet = preg_match('/^(?:p\s*-?\s*)?(\d{1,9})$/iu', $q, $m) ? (int) $m[1] : null;
            $document = preg_match('/\d/', $q) ? (string) preg_replace('/^(?:wdt|p\s*-)\s*/iu', '', $q) : '';
            $found = $document === '' ? [] : $this->repo->idsByNumber($pallet, $document);
            $missing = array_diff($found, array_keys($rows));
            $elsewhere = count($missing);
            $rows = $named + array_intersect_key($rows, array_flip($found)) + $this->check($missing, $today, true);
        }
        if ($customer) {
            $rows = array_filter($rows, static fn(array $r) => $r['customer_id'] === $customer || in_array($customer, array_column($r['docs'], 'customer_id'), true));
        }

        $counts = array_fill_keys(array_keys(self::TILES), 0);
        foreach ($rows as $r) foreach (['all', ...($r['flags'] ?: ['ok'])] as $k) $counts[$k]++;
        $show = isset(self::TILES[$text('show')]) ? $text('show') : 'all';
        if ($show !== 'all') $rows = array_filter($rows, static fn(array $r) => in_array($show, $r['flags'] ?: ['ok'], true));

        // Najpierw to, co trzeba wyjaśnić, potem od najnowszej palety.
        uasort($rows, static fn(array $a, array $b) => [$a['rank'], $b['date'], $b['id']] <=> [$b['rank'], $a['date'], $a['id']]);
        $total = count($rows);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) $text('page')));
        if (!$all) $rows = array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        return ['rows' => array_values($rows), 'counts' => $counts, 'tiles' => self::TILES, 'show' => $show, 'q' => $q, 'period' => $period, 'periods' => $periods,
            'period_label' => $periods[$period] ?? $period, 'customer' => $customer, 'customers' => $customers, 'elsewhere' => $elsewhere,
            'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** @return array{name:string, content:string} średnik i BOM : Excel otwiera plik od razu z polskimi znakami */
    public function csv(array $query, ?string $today = null): array
    {
        $d = $this->overview($query, $today, true);
        $h = fopen('php://temp', 'r+');
        $put = static fn(array $cells) => fputcsv($h, array_map(static fn($c) => is_string($c) && preg_match('/^[=+\-@\t\r]/', $c) ? "'" . $c : $c, $cells), ';', '"', '');
        $put(['Paleta', 'Dzień wysyłki', 'Stan', 'Klient palety', 'Faktura WDT', 'Zafakturowana na', 'Kartony na palecie', 'Kartony na fakturze', 'KSeF', 'Wynik', 'Co zrobić']);
        foreach ($d['rows'] as $r) {
            $docs = array_filter($r['docs'], static fn(array $x) => $x['active']);
            $put([$r['code'], $r['date'], $r['state'], $r['customer'], implode(' + ', array_column($docs, 'number')), implode(' + ', array_column($docs, 'customer')), $r['cartons'],
                implode(' + ', array_column($docs, 'cartons')), implode(' + ', array_column($docs, 'ksef')), implode(', ', array_column($r['labels'], 'text')), implode(' ', $r['notes'])]);
        }
        rewind($h);
        $content = "\xEF\xBB\xBF" . stream_get_contents($h);
        fclose($h);
        return ['name' => 'palety_i_faktury_' . $d['period'] . ($d['show'] !== 'all' ? '_' . $d['show'] : '') . '.csv', 'content' => $content];
    }

    /**
     * Palety z wynikiem. Zwykłe przyszłe palety bez faktury nie są pokazywane, chyba że ktoś szuka ich numeru ($any).
     * @return array<int, array>
     */
    private function check(array $ids, string $today, bool $any = false): array
    {
        // Partiami : cały rok palet mieści się w pamięci serwera.
        $out = [];
        foreach (array_chunk($ids, 500) as $part) $out += $this->checkPart($part, $today, $any);
        return $out;
    }

    private function checkPart(array $ids, string $today, bool $any): array
    {
        $pallets = $this->repo->pallets($ids);
        $docs = self::documents($this->repo->lines($ids));
        $content = $moved = $names = [];
        foreach ($this->repo->cartons($ids) as $c) {
            [$id, $on, $p, $n] = [(int) $c['id_palet'], (int) $c['now_on'], (int) $c['id_product'], (int) $c['cartons']];
            $names[$p] = (string) ($c['product'] ?? '') ?: 'Produkt #' . $p;
            if ($on === $id) $content[$id][$p] = $n;
            else $moved[$id][$p][$on] = $n;
        }
        $others = [];
        foreach ($moved as $byProduct) foreach ($byProduct as $on) $others += $on;
        $others = array_keys($others);
        $otherDocs = $docs + self::documents($this->repo->lines(array_diff($others, $ids)));
        $billedOn = [];
        foreach ($others as $o) {
            foreach (PalletInvoiceCheck::active($otherDocs[$o] ?? []) as $d) foreach ($d['items'] as $p => $n) $billedOn[$o][$p] = ($billedOn[$o][$p] ?? 0) + $n;
        }
        $out = [];
        foreach ($ids as $id) {
            $pallet = $pallets[$id] ?? null;
            $mine = $docs[$id] ?? [];
            if (!$pallet && !$mine) continue;
            $status = $pallet ? (int) $pallet['status'] : null;
            $date = $pallet ? (string) $pallet['delivery_date'] : (string) ($mine[0]['date'] ?? '');
            $v = PalletInvoiceCheck::verdict($pallet ? ['status' => $status, 'date' => $date, 'customer_id' => (int) $pallet['id_customer']] : null,
                $mine, $content[$id] ?? [], $moved[$id] ?? [], $billedOn, $today);
            if (!$any && !$v['active'] && !$v['flags'] && $status !== PalletInvoiceCheck::SHIPPED) continue;
            $out[$id] = $this->present($id, $pallet, $mine, $content[$id] ?? [], $names, $v);
        }
        return $out;
    }

    /** Wiersze repozytorium → paleta → dokumenty z ich pozycjami. @return array<int, list<array>> */
    private static function documents(array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $d = &$out[(int) $l['id_palet']][(int) $l['id_wdt']];
            $d ??= ['id' => (int) $l['id_wdt'], 'number' => (string) $l['doc_num'], 'customer_id' => (int) $l['id_customer'], 'customer' => (string) $l['customer'],
                'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $l['established_date']) ? $l['established_date'] : null, 'created_at' => $l['created_at'], 'superseded_by' => $l['superseded_by'] !== null ? (int) $l['superseded_by'] : null,
                'in_ksef' => PalletInvoiceCheck::inKsef($l['ksef_status'], $l['ksef_environment']), 'new_in_ksef' => PalletInvoiceCheck::inKsef($l['new_ksef_status'], $l['new_ksef_environment']),
                'ksef' => $l['ksef_status'] === null ? 'nie wysłana' : (InvoicesKsefDayService::KSEF_LABELS[$l['ksef_status']] ?? $l['ksef_status']) . ($l['ksef_environment'] === 'test' ? ' (test)' : ''),
                'ksef_bad' => in_array($l['ksef_status'], ['rejected', 'failed'], true), 'items' => [], 'products' => [], 'cartons' => 0];
            $d['items'][(int) $l['id_product']] = (int) $l['cartons'];
            $d['products'][] = ['id' => (int) $l['id_product'], 'name' => (string) $l['product'], 'cartons' => (int) $l['cartons']];
            $d['cartons'] += (int) $l['cartons'];
            unset($d);
        }
        return array_map('array_values', $out);
    }

    private function present(int $id, ?array $pallet, array $docs, array $content, array $names, array $v): array
    {
        $labels = [];
        foreach ($v['flags'] as $f) $labels[] = ['text' => $this->label($f, $v, $docs), 'tone' => in_array($f, ['count', 'check'], true) ? 'warn' : 'danger'];
        $split = count($v['active']) > 1;
        if (!$labels) $labels[] = $v['active'] ? ['text' => $split ? 'Na kilku fakturach, bez powtórzeń' : 'Zafakturowana raz', 'tone' => 'ok']
            : ['text' => $content ? 'Jeszcze niewysłana' : 'Pusta paleta', 'tone' => 'muted'];
        foreach ($docs as &$d) {
            $d['active'] = in_array($d['id'], $v['active'], true);
            $d['other_customer'] = $pallet && $d['customer_id'] !== (int) $pallet['id_customer'];
            unset($d['items']);
        }
        unset($d);
        $rank = array_search($v['flags'][0] ?? 'ok', [...PalletInvoiceCheck::FLAGS, 'ok'], true);
        return ['id' => $id, 'code' => 'P-' . $id, 'date' => $pallet ? $pallet['delivery_date'] : ($docs[0]['date'] ?? null), 'exists' => $pallet !== null,
            'state' => $pallet ? (self::STATES[(int) $pallet['status']] ?? 'nieznany') : 'nie ma jej w ERP', 'customer_id' => $pallet ? (int) $pallet['id_customer'] : 0,
            'customer' => $pallet ? ((string) $pallet['customer'] ?: 'Klient #' . (int) $pallet['id_customer']) : '', 'cartons' => array_sum($content),
            'products' => array_map(static fn(int $p, int $n) => ['id' => $p, 'name' => $names[$p], 'cartons' => $n], array_keys($content), $content),
            'docs' => $docs, 'flags' => $v['flags'], 'rank' => $rank, 'labels' => $labels, 'diff' => $v['diff'], 'notes' => $this->notes($v, $docs, $pallet)];
    }

    private function label(string $flag, array $v, array $docs): string
    {
        return match ($flag) {
            'double' => $v['extra_cartons'] > 0 ? 'Zafakturowana podwójnie' : 'Te same kartony na dwóch paletach',
            'none' => 'Bez faktury',
            'client' => 'Faktura na innego klienta',
            'count' => array_sum($v['diff']) === 0 ? 'Inne produkty na fakturze' : 'Inna liczba kartonów',
            default => ['deleted' => 'Palety nie ma już w ERP', 'not_shipped' => 'Na fakturze, a nie oznaczona jako wysłana', 'overdue' => 'Dzień minął, brak dokumentów'][$v['reason']],
        };
    }

    /** Co się stało i co zrobić, prostymi zdaniami. @return list<string> */
    private function notes(array $v, array $docs, ?array $pallet): array
    {
        $n = static fn(int $k): string => $k . ' ' . ($k === 1 ? 'karton' : (in_array($k % 10, [2, 3, 4], true) && !in_array($k % 100, [12, 13, 14], true) ? 'kartony' : 'kartonów'));
        $active = array_filter($docs, static fn(array $d) => in_array($d['id'], $v['active'], true));
        $ksef = count(array_filter($active, static fn(array $d) => $d['in_ksef']));
        $out = [];
        if ($v['extra_cartons'] > 0) {
            $out[] = 'Policzono dwa razy : ' . $n($v['extra_cartons']) . '.';
            $out[] = $ksef > 1 ? 'Te faktury są już w KSeF, więc żadnej nie można usunąć : potrzebna jest faktura korygująca w programie księgowym.'
                : 'Ustal z księgowością, która faktura zostaje, a drugiej nie wysyłaj do KSeF.';
        }
        foreach ($v['shared'] as $other => $k) $out[] = 'Z tej faktury są teraz na palecie P-' . $other . ', która ma swoją fakturę : ' . $n($k) . '. Jeśli towar nie wrócił i nie sprzedano go ponownie, policzono go dwa razy.';
        if (in_array('none', $v['flags'], true)) $out[] = 'Paleta jest oznaczona jako wysłana, ale żadna ważna faktura WDT jej nie ma. Sprawdź wysyłkę tego dnia.';
        if (in_array('client', $v['flags'], true)) $out[] = 'Paleta była przygotowana dla innego klienta niż ten na fakturze. Sprawdź, do kogo pojechała.';
        if (in_array('count', $v['flags'], true)) {
            $less = -array_sum(array_filter($v['diff'], static fn(int $x) => $x < 0));
            $more = array_sum(array_filter($v['diff'], static fn(int $x) => $x > 0));
            $out[] = 'Porównanie z paletą : ' . implode(', ', array_filter([$less ? 'na fakturze brakuje ' . $n($less) : null, $more ? 'na fakturze jest za dużo o ' . $n($more) : null])) . '.';
        }
        if ($v['reason'] === 'deleted') $out[] = 'Paletę usunięto z ERP albo zmieniono jej numer, a faktura została.';
        if ($v['reason'] === 'not_shipped') $out[] = 'Uwaga : następna wysyłka tego klienta na ten dzień może policzyć ją drugi raz.';
        if ($v['reason'] === 'overdue') $out[] = 'Jeśli paleta pojechała, nie ma ani WZ, ani faktury. Jeśli stoi w hali, zmień jej datę w « Stany i palety ».';
        foreach ($docs as $d) {
            if ($d['superseded_by'] !== null && !in_array($d['id'], $v['active'], true)) $out[] = 'WDT ' . $d['number'] . ' jest zastąpiona nową i nie liczy się.' . ($d['in_ksef'] ? ' Uwaga : to ona jest w KSeF, a nowa nie.' : '');
        }
        return $out;
    }

    private static function named(array $r, string $q): bool
    {
        foreach ([$r['customer'], ...array_column($r['docs'], 'customer')] as $name) if (mb_stripos((string) $name, $q) !== false) return true;
        return false;
    }

    /** @return array<int, string> klienci palet i faktur okresu, alfabetycznie */
    private function customers(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            if ($r['customer_id']) $out[$r['customer_id']] = $r['customer'];
            foreach ($r['docs'] as $d) $out[$d['customer_id']] ??= $d['customer'];
        }
        uasort($out, 'strcoll');
        return $out;
    }

    /** @return array<string, string> miesiące z paletami i całe lata (stare podwójne faktury) */
    private function periods(string $today): array
    {
        $out = [];
        $months = array_unique([...$this->repo->months(), substr($today, 0, 7)]);
        rsort($months);
        foreach ($months as $m) $out[$m] = self::MONTHS[(int) substr($m, 5)] . ' ' . substr($m, 0, 4);
        foreach (array_unique(array_map(static fn(string $m) => substr($m, 0, 4), $months)) as $y) $out[(string) $y] = 'Cały rok ' . $y;
        return $out;
    }
}
