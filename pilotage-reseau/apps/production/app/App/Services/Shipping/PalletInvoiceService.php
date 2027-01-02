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

    /** @var ?array<int, int> zastąpiona WDT → nowa */
    private ?array $replacedBy = null;
    /** @var array<int, array{id:int, number:string, date:?string}> WDT → faktura, której numer KSeF nosi */
    private array $borrowed = [];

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
        if ($customer && !isset($customers[$customer])) {
            $name = $this->repo->customerName($customer);
            if ($name === null) $customer = 0;
            else $customers = self::sorted($customers + [$customer => $name]);
        }

        // Numer palety albo faktury : ze wszystkich miesięcy. Nazwa klienta : w wybranym okresie.
        $elsewhere = 0;
        $exact = null;
        if ($q !== '') {
            $named = array_filter($rows, static fn(array $r) => self::named($r, $q));
            $exact = preg_match('/^(p\s*-?\s*)?(\d{1,9})$/iu', $q, $m) ? (int) $m[2] : null;
            // « P-4121 » : tylko paleta ; « 4121 » : paleta, potem faktury z tą końcówką.
            $document = !preg_match('/\d/', $q) || ($m[1] ?? '') !== '' ? '' : (string) preg_replace('/^wdt\s*/iu', '', $q);
            $found = $exact === null && $document === '' ? [] : $this->repo->idsByNumber($exact, $document);
            $rows = $named + array_intersect_key($rows, array_flip($found)) + $this->check(array_diff($found, array_keys($rows)), $today, true);
            $elsewhere = count(array_filter($rows, static fn(array $r) => $r['date'] < $from || $r['date'] > $to));
        }
        $hits = count($rows);
        $known = $exact !== null && isset($rows[$exact]);
        if ($customer) {
            $rows = array_filter($rows, static fn(array $r) => $r['customer_id'] === $customer || in_array($customer, array_column($r['docs'], 'customer_id'), true));
        }

        $counts = array_fill_keys(array_keys(self::TILES), 0);
        foreach ($rows as $r) foreach (['all', ...($r['flags'] ?: ['ok'])] as $k) $counts[$k]++;
        $show = isset(self::TILES[$text('show')]) ? $text('show') : 'all';
        if ($show !== 'all') $rows = array_filter($rows, static fn(array $r) => in_array($show, $r['flags'] ?: ['ok'], true));

        $exactHidden = $known && !isset($rows[$exact]);

        // Szukana paleta, potem to, co trzeba wyjaśnić, potem od najnowszej palety.
        uasort($rows, static fn(array $a, array $b) => [$a['id'] !== $exact, $a['rank'], $b['date'], $b['id']] <=> [$b['id'] !== $exact, $b['rank'], $a['date'], $a['id']]);
        $total = count($rows);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) $text('page')));
        if (!$all) $rows = array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        return ['rows' => array_values($rows), 'counts' => $counts, 'tiles' => self::TILES, 'show' => $show, 'q' => $q, 'period' => $period, 'periods' => $periods,
            'period_label' => $periods[$period] ?? $period, 'customer' => $customer, 'customers' => $customers, 'elsewhere' => $elsewhere,
            'exact' => $exact, 'exact_hidden' => $exactHidden, 'hidden' => $q === '' || $total ? 0 : $hits, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** Palety jednego klienta z całego roku, z tym samym wynikiem co na liście (raport roczny). @return array<int, array> */
    public function ofCustomer(int $customer, int $year, ?string $today = null): array
    {
        return $this->check($this->repo->idsOfCustomer($customer, $year . '-01-01', $year . '-12-31'), $today ?? date('Y-m-d'));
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
            $put([$r['code'], $r['date'], $r['state'], $r['customer'], implode(' + ', array_map(static fn(array $x) => substr($x['title'], 4), $docs)), implode(' + ', array_column($docs, 'customer')), $r['cartons'],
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
        $docs = $this->documents($this->repo->lines($ids));
        $content = $names = [];
        foreach ($this->repo->cartons($ids) as $c) {
            $names[(int) $c['id_product']] = (string) ($c['product'] ?? '') ?: 'Produkt #' . (int) $c['id_product'];
            $content[(int) $c['id_palet']][(int) $c['id_product']] = (int) $c['cartons'];
        }
        $again = $this->repo->rescanned($ids);
        // Te same kartony na fakturze innej palety : jej kartony spoza tej palety mają na tej fakturze pierwszeństwo.
        $others = array_values(array_unique(array_column($again, 'other')));
        $missing = array_diff($others, $ids);
        $otherDocs = $docs + $this->documents($this->repo->lines($missing));
        $otherContent = $content;
        foreach ($this->repo->cartons($missing) as $c) $otherContent[(int) $c['id_palet']][(int) $c['id_product']] = (int) $c['cartons'];
        $billed = [];
        foreach ($others as $o) {
            foreach (PalletInvoiceCheck::active($otherDocs[$o] ?? []) as $d) foreach ($d['items'] as $p => $n) $billed[$o][$p] = ($billed[$o][$p] ?? 0) + $n;
        }
        $elsewhere = [];
        foreach ($again as $c) {
            [$o, $p] = [(int) $c['other'], (int) $c['id_product']];
            $own = ($otherContent[$o][$p] ?? 0) - (int) $c['there'];
            $elsewhere[(int) $c['id_palet']][$p][$o] = max(0, min((int) $c['cartons'], ($billed[$o][$p] ?? 0) - $own));
        }
        $out = [];
        foreach ($ids as $id) {
            $pallet = $pallets[$id] ?? null;
            $mine = $docs[$id] ?? [];
            if (!$pallet && !$mine) continue;
            $status = $pallet ? (int) $pallet['status'] : null;
            $date = $pallet ? (string) $pallet['delivery_date'] : (string) ($mine[0]['date'] ?? '');
            $v = PalletInvoiceCheck::verdict($pallet ? ['status' => $status, 'date' => $date, 'customer_id' => (int) $pallet['id_customer']] : null,
                $mine, $content[$id] ?? [], $elsewhere[$id] ?? [], $today);
            if (!$any && !$v['active'] && !$v['flags'] && $status !== PalletInvoiceCheck::SHIPPED) continue;
            $out[$id] = $this->present($id, $pallet, $mine, $content[$id] ?? [], $names, $v);
        }
        return $out;
    }

    /** Wiersze repozytorium → paleta → dokumenty z ich pozycjami. @return array<int, list<array>> */
    private function documents(array $lines): array
    {
        $this->loadKsef();
        $out = [];
        foreach ($lines as $l) {
            $d = &$out[(int) $l['id_palet']][(int) $l['id_wdt']];
            $wdt = (int) $l['id_wdt'];
            $borrowed = $this->borrowed[$wdt] ?? null;
            $d ??= ['id' => (int) $l['id_wdt'], 'number' => (string) $l['doc_num'], 'customer_id' => (int) $l['id_customer'], 'customer' => (string) $l['customer'],
                'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $l['established_date']) ? $l['established_date'] : null, 'day' => (string) $l['day'], 'created_at' => $l['created_at'], 'newer' => $this->newer($wdt),
                'in_ksef' => $borrowed === null && PalletInvoiceCheck::inKsef($l['ksef_status'], $l['ksef_environment']), 'borrowed' => $borrowed !== null, 'holder' => $borrowed,
                'accepted' => $borrowed === null && $l['ksef_status'] === 'accepted' && $l['ksef_environment'] === 'production', 'uncertain' => $l['ksef_status'] === 'uncertain' && $l['ksef_environment'] === 'production',
                'ksef' => $borrowed !== null ? 'nie ma jej w KSeF' : ($l['ksef_status'] === null ? 'nie wysłana' : (InvoicesKsefDayService::KSEF_LABELS[$l['ksef_status']] ?? $l['ksef_status']) . ($l['ksef_environment'] === 'test' ? ' (test)' : '')),
                'ksef_bad' => $borrowed !== null || in_array($l['ksef_status'], ['rejected', 'failed', 'uncertain'], true), 'items' => [], 'products' => [], 'cartons' => 0,
                'net' => 0.0, 'currency' => strtoupper(trim((string) $l['currency'])) ?: 'EUR', 'ksef_number' => $borrowed === null && $l['ksef_status'] === 'accepted' && $l['ksef_environment'] === 'production' ? (string) $l['ksef_number'] : ''];
            $d['items'][(int) $l['id_product']] = (int) $l['cartons'];
            $d['products'][] = ['id' => (int) $l['id_product'], 'name' => (string) $l['product'], 'cartons' => (int) $l['cartons']];
            $d['cartons'] += (int) $l['cartons'];
            $d['net'] += (float) $l['net'];
            unset($d);
        }
        return array_map(static function (array $docs): array {
            // Dwie WDT mogły dostać ten sam numer tego samego dnia : wtedy także numer wiersza w ERP.
            $numbers = array_count_values(array_column($docs, 'number'));
            foreach ($docs as &$d) {
                $twin = $numbers[$d['number']] > 1 || ($d['holder']['number'] ?? null) === $d['number'];
                $d['title'] = 'WDT ' . $d['number'] . ($twin ? ' (ERP ' . $d['id'] . ')' : '');
                $d['name'] = self::wdtName($d['number'], $d['date'], $twin ? $d['id'] : null);
                if ($d['holder']) $d['holder'] = self::wdtName($d['holder']['number'], $d['holder']['date'], $twin ? $d['holder']['id'] : null);
            }
            return array_values($docs);
        }, $out);
    }

    /** Zastąpienia i pożyczone numery KSeF : kilka wierszy, czytane raz. */
    private function loadKsef(): void
    {
        if ($this->replacedBy !== null) return;
        foreach ($this->repo->borrowedKsefNumbers() as $b) $this->borrowed[(int) $b['id']] = ['id' => (int) $b['holder_id'], 'number' => (string) $b['holder'], 'date' => $b['holder_date']];
        $this->replacedBy = $this->repo->replacements();
    }

    /** Wszystkie nowsze WDT, także gdy nową znowu zastąpiono. @return list<int> */
    private function newer(int $wdt): array
    {
        $out = [];
        for ($id = $wdt; isset($this->replacedBy[$id]); ) {
            $id = $this->replacedBy[$id];
            if ($id === $wdt || in_array($id, $out, true)) break;
            $out[] = $id;
        }
        return $out;
    }

    private static function wdtName(string $number, ?string $date, ?int $id): string
    {
        $date = $date && ($t = strtotime($date)) ? ' z ' . date('d.m.Y', $t) : '';
        return 'WDT ' . $number . $date . ($id ? ' (ERP ' . $id . ')' : '');
    }

    private function present(int $id, ?array $pallet, array $docs, array $content, array $names, array $v): array
    {
        $labels = [];
        foreach ($v['flags'] as $f) foreach ($this->labels($f, $v) as $text) $labels[] = ['text' => $text, 'tone' => in_array($f, ['count', 'check'], true) ? 'warn' : 'danger'];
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
        return ['id' => $id, 'code' => 'P-' . $id, 'date' => $pallet ? $pallet['delivery_date'] : ($docs[0]['date'] ?? null), 'exists' => $pallet !== null, 'shipped' => $pallet && (int) $pallet['status'] === PalletInvoiceCheck::SHIPPED,
            'state' => $pallet ? (self::STATES[(int) $pallet['status']] ?? 'nieznany') : 'nie ma jej w ERP', 'customer_id' => $pallet ? (int) $pallet['id_customer'] : 0,
            'customer' => $pallet ? ((string) $pallet['customer'] ?: 'Klient #' . (int) $pallet['id_customer']) : '', 'cartons' => array_sum($content),
            'products' => array_map(static fn(int $p, int $n) => ['id' => $p, 'name' => $names[$p], 'cartons' => $n], array_keys($content), $content),
            'docs' => $docs, 'flags' => $v['flags'], 'rank' => $rank, 'labels' => $labels, 'diff' => $v['diff'], 'notes' => $this->notes($v, $docs)];
    }

    /** @return list<string> */
    private function labels(string $flag, array $v): array
    {
        return match ($flag) {
            'double' => [$v['extra_cartons'] > 0 ? 'Zafakturowana podwójnie' : 'Te same kartony na dwóch paletach'],
            'none' => ['Bez faktury'],
            'client' => ['Faktura na innego klienta'],
            'count' => [array_sum($v['diff']) === 0 ? 'Inne produkty na fakturze' : 'Inna liczba kartonów'],
            default => array_map(static fn(string $r) => ['deleted' => 'Palety nie ma już w ERP', 'not_shipped' => 'Na fakturze, a nie oznaczona jako wysłana', 'overdue' => 'Dzień minął, brak dokumentów',
                'again' => 'Ta sama paleta na dwóch fakturach', 'old_in_ksef' => 'W KSeF jest stara faktura', 'old_maybe_ksef' => 'Stara faktura może być w KSeF', 'borrowed' => 'Faktury nie ma w KSeF'][$r], $v['reasons']),
        };
    }

    /** Co się stało i co zrobić, prostymi zdaniami. @return list<string> */
    private function notes(array $v, array $docs): array
    {
        $n = static fn(int $k): string => $k . ' ' . ($k === 1 ? 'karton' : (in_array($k % 10, [2, 3, 4], true) && !in_array($k % 100, [12, 13, 14], true) ? 'kartony' : 'kartonów'));
        $names = static fn(array $list): string => implode(', ', array_column($list, 'name'));
        $pick = static fn(callable $f): array => array_filter($docs, $f);
        $accepted = $pick(static fn(array $d) => $d['accepted']);
        $uncertain = $pick(static fn(array $d) => $d['uncertain']);
        $waiting = $pick(static fn(array $d) => $d['in_ksef'] && !$d['accepted'] && !$d['uncertain']);
        $hold = $pick(static fn(array $d) => !$d['in_ksef'] && !$d['newer']);
        $dropped = array_filter($hold, static fn(array $d) => !in_array($d['id'], $v['active'], true));
        $out = [];
        if ($v['extra_cartons'] > 0) $out[] = 'Policzono dwa razy : ' . $n($v['extra_cartons']) . '.';
        if ($uncertain) $out[] = 'Nie wiadomo, czy KSeF przyjął : ' . $names($uncertain) . '. Najpierw sprawdź to w KSeF.';
        if ($v['extra_cartons'] > 0) {
            if ($waiting) $out[] = 'Czeka na odpowiedź KSeF : ' . $names($waiting) . '.';
            if ($accepted) $out[] = 'Już w KSeF : ' . $names($accepted) . '.';
            if (!$accepted && !$uncertain && !$waiting) $out[] = 'Ustal z księgowością, która faktura zostaje. Pozostałych nie wysyłaj do KSeF.';
            elseif ($hold) $out[] = 'Nie wysyłaj do KSeF : ' . $names($hold) . '.';
            if ($v['extra_ksef'] > 0) $out[] = $waiting || $uncertain ? 'Jeśli KSeF przyjmie więcej niż jedną, potrzebna będzie faktura korygująca w programie księgowym.'
                : 'Faktur, które są już w KSeF, nie można usunąć : potrzebna jest faktura korygująca w programie księgowym.';
            elseif ($accepted) $out[] = 'Jeśli błędna jest ta, która już tam jest, potrzebna jest faktura korygująca.';
        }
        foreach ($v['shared'] as $other => $k) $out[] = 'Te same kartony są też na fakturze palety P-' . $other . ' : ' . $n($k) . '. Jeśli towar nie wrócił i nie sprzedano go ponownie, policzono go dwa razy.';
        if (in_array('none', $v['flags'], true)) $out[] = 'Paleta jest oznaczona jako wysłana, ale żadna ważna faktura WDT jej nie ma. Sprawdź wysyłkę tego dnia.';
        if (in_array('client', $v['flags'], true)) $out[] = 'Paleta była przygotowana dla innego klienta niż ten na fakturze. Sprawdź, do kogo pojechała.';
        if (in_array('count', $v['flags'], true)) {
            $less = -array_sum(array_filter($v['diff'], static fn(int $x) => $x < 0));
            $more = array_sum(array_filter($v['diff'], static fn(int $x) => $x > 0));
            $out[] = 'Porównanie faktury z paletą : ' . implode(' ; ', array_filter([$less ? 'za mało o ' . $n($less) : null, $more ? 'za dużo o ' . $n($more) : null])) . '.';
        }
        foreach ($v['reasons'] as $r) $out[] = match ($r) {
            'deleted' => 'Paletę usunięto z ERP albo zmieniono jej numer, a faktura została.',
            'not_shipped' => 'Uwaga : następna wysyłka tego klienta na ten dzień może policzyć ją drugi raz.',
            'overdue' => 'Jeśli paleta pojechała, nie ma ani WZ, ani faktury. Jeśli stoi w hali, zmień jej datę w « Stany i palety ».',
            'again' => 'Ten sam produkt z tej palety jest na więcej niż jednej fakturze. Być może po pierwszej fakturze dołożono kartony : sprawdź, czy tych samych nie policzono dwa razy.',
            'old_in_ksef' => 'W KSeF jest stara faktura, a tej, która ją zastąpiła, tam nie ma : ' . $names($dropped) . '. Zgłoś to księgowości.',
            'old_maybe_ksef' => 'Stara faktura może być w KSeF, a tej, która ją zastąpiła, tam nie ma : ' . $names($dropped) . '. Nie wysyłaj jej, zanim to się nie wyjaśni.',
            'borrowed' => '',
        };
        foreach ($docs as $d) {
            if ($d['borrowed']) $out[] = $d['name'] . ' : nie ma jej w KSeF, nosi numer KSeF innej faktury (' . $d['holder'] . '). Zgłoś to księgowości.';
            if ($d['newer'] && !in_array($d['id'], $v['active'], true)) $out[] = $d['name'] . ' : zastąpiona nową, nie liczy się.';
        }
        return array_values(array_filter($out));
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
        return self::sorted($out);
    }

    /** Kolejność polska : Ł po L, Ś po S, małe litery razem z wielkimi. */
    private static function sorted(array $names): array
    {
        $key = static fn(string $s): string => strtr(mb_strtolower($s), ['ą' => 'a~', 'ć' => 'c~', 'ę' => 'e~', 'ł' => 'l~', 'ń' => 'n~', 'ó' => 'o~', 'ś' => 's~', 'ź' => 'z~', 'ż' => 'z~~', 'é' => 'e', 'è' => 'e', 'ê' => 'e']);
        uasort($names, static fn($a, $b) => strcmp($key((string) $a), $key((string) $b)));
        return $names;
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
