<?php
declare(strict_types=1);

namespace App\Services\Forecast;

use App\Services\Utils\TCPDFService;

/** Wydruk planu zapasu na okres : założenia, zapas na każdy poniedziałek, produkty × poniedziałki (A4 poziomo). */
final class PeriodStockPlanPdf
{
    /** Najwyżej tyle poniedziałków w jednej tabeli produktów (czytelność A4) ; dalsze w następnej tabeli. */
    private const WEEKS_PER_TABLE = 13;

    /** @param array $p wynik PeriodStockPlanService::page() @return array{filename:string, file_string:string} */
    public function render(array $p): array
    {
        $f = fn(int|float|null $v, int $d = 0): string => $v === null ? '—' : number_format((float) $v, $d, ',', ' ');
        $pl = fn(string $d): string => date('d.m.Y', strtotime($d));
        $T = $p['totals'];
        $title = 'Plan zapasu : ' . $pl($p['period']['from']) . ' – ' . $pl($p['period']['to']);
        $pdf = new TCPDFService('L', 'mm', 'a4', true, 'UTF-8', false);
        $pdf->brandPage($title, ['orientation' => 'L', 'ref' => date('d.m.Y')]);
        $status = ($p['approval'] ?? null) === null ? 'niezatwierdzony' : ($p['approval']['changed'] ? 'liczby inne niż zatwierdzone' : ($p['approval']['changed_hyp'] ? 'założenia inne niż zatwierdzone' : 'zatwierdzony ' . $pl(substr($p['approval']['approved_at'], 0, 10))));
        $pdf->brandHeader($title, [['Status', $status], [$p['period']['started'] ? 'Prognoza do końca okresu' : 'Prognoza okresu', $f($T['forecast']) . ' kartonów'], ['Zapas maks.', $f($T['peak_stock']) . ' kartonów']], 'Kartony w zamrażarce w każdy poniedziałek rano');
        $shops = count(array_filter($p['new_shops'], fn($s) => $s['share'] > 0)) + count($p['hyp']['future']) - count((array) $p['matched']);
        $pdf->brandNote('Rok bazowy ' . $pl($p['period']['base_from']) . ' – ' . $pl($p['period']['base_to']) . ' : ' . $f($T['n1']) . ' kartonów ; progresja ' . $f($p['growth']['applied'], 1) . ' % ; nowe sklepy : ' . $shops
            . ' ; zdolność ' . ($p['capacity']['hours'] === null ? 'bez limitu' : $f($p['capacity']['hours']) . ' h / tydzień') . ' ; bufor ' . $f($p['hyp']['buffer_days'], 1) . ' dni.');

        $states = ['ok' => 'ok', 'full' => 'pełna zdolność', 'freezer' => 'brak miejsca', 'capacity' => 'brak godzin', 'after' => 'po okresie'];
        $pdf->brandTable([
            ['label' => 'Tydz.', 'w' => 6], ['label' => 'Poniedziałek', 'w' => 11], ['label' => 'Wysyłki', 'w' => 10, 'align' => 'R'], ['label' => 'Do produkcji', 'w' => 11, 'align' => 'R'],
            ['label' => 'Godziny / zdolność', 'w' => 14, 'align' => 'R'], ['label' => 'W zamrażarce', 'w' => 12, 'align' => 'R'], ['label' => 'Palety', 'w' => 9, 'align' => 'R'],
            ['label' => 'Zamrażarka razem', 'w' => 13, 'align' => 'R'], ['label' => 'Stan', 'w' => 14],
        ], array_map(fn($w) => [
            (string) $w['iso_week'] . ($w['in_period'] ? ' *' : ''), $pl($w['week_start']), $w['after'] ? '' : $f($w['demand']), $w['after'] ? '' : $f($w['production']),
            $w['after'] ? '' : $f($w['hours']) . ' / ' . $f($w['capacity_hours']), $f($w['stock']), $f($w['pallets'], 1), $f($w['pallets_all'], 1) . ($T['places'] ? ' / ' . $f($T['places']) : ''), $states[$w['state']],
        ], $p['weeks']));
        $pdf->brandNote('* tydzień okresu. Palety razem : z innymi produktami, które leżą w zamrażarce dziś.');

        foreach (array_chunk($p['weeks'], self::WEEKS_PER_TABLE, true) as $chunk) {
            $pdf->brandSection('Na produkt : kartony w zamrażarce w poniedziałek');
            $columns = [['label' => 'Produkt', 'w' => 34], ['label' => 'Prognoza okresu', 'w' => 10, 'align' => 'R'], ['label' => 'Dziś', 'w' => 7, 'align' => 'R']];
            foreach ($chunk as $w) $columns[] = ['label' => date('d.m', strtotime($w['week_start'])), 'w' => 7, 'align' => 'R'];
            $rows = [];
            foreach ($p['products'] as $r) $rows[] = array_merge([$r['name'], $f($r['forecast']), $f($r['now'])], array_map(fn($i) => $r['stock'][$i] ? $f($r['stock'][$i]) : '—', array_keys($chunk)));
            $rows[] = ['_total' => array_merge(['Razem', $f($T['forecast']), $f($T['stock_now'])], array_map(fn($w) => $f($w['stock']), array_values($chunk)))];
            $pdf->brandTable($columns, $rows, ['font' => 7.5]);
        }
        if ($p['decisions']) {
            $pdf->brandSection('Co trzeba zdecydować');
            foreach ($p['decisions'] as $d) $pdf->brandText($d['title'] . ' : ' . $d['text'], ['size' => 8.5, 'after' => 1]);
        }
        return ['filename' => 'plan-zapasu_' . $p['period']['from'] . '_' . $p['period']['to'] . '.pdf', 'file_string' => $pdf->Output('', 'S')];
    }
}
