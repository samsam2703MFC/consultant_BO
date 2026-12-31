<?php
declare(strict_types=1);

namespace App\Services\Workshop\Time;

use App\Services\Utils\TCPDFService;
use App\Services\Workshop\Execution\TimesheetService;

/**
 * [262] Karta czasu pracy A4 (maquette 5) : logo SL Food seul (document de l'employeur, pas du réseau L'Atelier),
 * une page par personne et par mois — jours, entrées / sorties, heures, heures supplémentaires et motif, absence,
 * validation du kierownik ; totaux, absences, banque d'heures sup. ; signatures salarié / kierownik produkcji.
 * [455] Seule carte A4 (l'ancienne feuille HTML /workshop/timesheet y redirige) : elle reprend donc ce que cette feuille
 * montrait en plus — heures de nuit par jour et au total (fenêtre Ustawienia › Parametry), nombre de signatures au doigt
 * sur la tablette (entrée / sortie) et la signature du mois de la personne, imprimée dans sa case.
 */
final class TimeSheetPdf
{
    public function __construct(private TimeService $time, private ?TimesheetService $tablet = null)
    {
    }

    /** @param list<int> $employeeIds @param bool $forMail karta wysyłana e-mailem : bez powodu choroby i bez uwag @return array{filename:string, content:string} */
    public function render(array $employeeIds, string $month, bool $forMail = false): array
    {
        $pdf = new TCPDFService('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetTitle('Karta czasu pracy ' . $month);
        $last = null;
        foreach ($employeeIds as $id) {
            $s = $this->time->sheet($id, $month, null, $forMail);
            $this->page($pdf, $s, $this->tabletSheet($id, $month), $forMail);
            $last = $s;
        }
        $name = count($employeeIds) === 1 && $last
            ? 'KARTA_CZASU_PRACY_' . $month . '_' . preg_replace('/[^A-Za-z0-9]+/', '_', self::ascii($last['employee']['name'])) . '.pdf'
            : 'KARTY_CZASU_PRACY_' . $month . '.pdf';
        return ['filename' => $name, 'content' => $pdf->Output('', 'S')];
    }

    /** Pointages de la tablette (heures de nuit, signatures) ; null si indisponibles — la carte reste imprimable. */
    private function tabletSheet(int $id, string $month): ?array
    {
        if ($this->tablet === null) return null;
        try {
            $t = $this->tablet->month($id, $month);
        } catch (\Throwable $e) {
            error_log('[time-sheet-pdf] ' . $e->getMessage());
            return null;
        }
        $x = self::tabletExtras($t);
        $x['month_signature_png'] = null;
        if ($t['month_signature']) {
            try { $x['month_signature_png'] = $this->tablet->signatureImage((int) $t['month_signature']['id']); } catch (\Throwable $e) { error_log('[time-sheet-pdf] ' . $e->getMessage()); }
        }
        return $x;
    }

    /**
     * Ce que la feuille de la tablette (TimesheetService::month) ajoute à la carte : heures de nuit par jour (pointages
     * fermés), remarque de la personne écrite à la sortie, sous-totaux par semaine, signatures.
     */
    public static function tabletExtras(array $t): array
    {
        $night = [];
        $notes = [];
        foreach ($t['days'] as $d) {
            if (!$d['open']) $night[$d['date']] = round(($night[$d['date']] ?? 0.0) + (float) $d['night_hours'], 2);
            if ((string) ($d['day_note'] ?? '') !== '') $notes[$d['date']][] = (string) $d['day_note'];
        }
        $weeks = array_map(fn($w) => sprintf('tydz. %d (%s–%s) %s h, w nocy %s h', $w['week'], date('d.m', strtotime($w['from'])), date('d.m', strtotime($w['to'])),
            number_format((float) $w['hours'], 2, ',', ''), number_format((float) $w['night_hours'], 2, ',', '')), $t['weeks'] ?? []);
        return ['night' => $night, 'night_total' => (float) $t['totals']['night_hours'], 'window' => $t['night_window'], 'notes' => $notes, 'weeks' => $weeks,
            'signed_in' => (int) $t['totals']['signed_in'], 'signed_out' => (int) $t['totals']['signed'], 'clocks' => count($t['days']),
            'month_signature' => $t['month_signature']];
    }

    private static function hours(float $h): string
    {
        return $h > 0 ? number_format($h, 2, ',', '') : '';
    }

    private function page(TCPDFService $pdf, array $s, ?array $tab = null, bool $forMail = false): void
    {
        $r = $s['rules'];
        $hm = fn(int $m) => $m > 0 ? TimeService::hm($m) : '';
        $title = 'Karta czasu pracy';
        $pdf->brandPage($title, ['ref' => $s['employee']['name'] . ' · ' . $s['month'], 'company' => $r['company'] . ' · karta czasu pracy', 'producer_only' => true]);
        $pdf->brandHeader($title, [
            ['Pracownik', $s['employee']['name']],
            ['Grupa', $s['employee']['group'] ?: '—'],
            ['Miesiąc', $s['label']],
            ['Plan', rtrim(rtrim(number_format($r['day_plan'] / 60, 1, ',', ''), '0'), ',') . ' h / dzień · ' . intdiv($r['week_plan'], 60) . ' h / tydz.'],
        ], $s['label']);

        $rows = [];
        foreach ($s['rows'] as $d) {
            $weekend = !$d['workday'] && $d['worked'] === 0;
            $rows[] = [
                $d['dow'], date('d.m.Y', strtotime($d['date'])),
                $d['in'], $d['out'],
                $d['worked'] > 0 ? TimeService::hm($d['worked']) : ($weekend ? '—' : ''),
                $hm($d['overtime']),
                self::hours($tab['night'][$d['date']] ?? 0.0),
                implode(' · ', array_filter([$d['reason'], ...array_map(fn($n) => 'uwaga : ' . $n, $forMail ? [] : ($tab['notes'][$d['date']] ?? []))], fn($v) => $v !== '' && $v !== null)),
                $d['validated'] ? 'kier. ' . date('d.m', strtotime($d['validated']['at'])) : ($weekend ? '' : ($d['date'] <= date('Y-m-d') ? 'niezatw.' : '')),
            ];
        }
        $t = $s['totals'];
        $rows[] = ['_total' => ['Razem', '', '', '', TimeService::hm($t['worked']), $hm($t['overtime']), self::hours($tab['night_total'] ?? 0.0),
            sprintf($forMail ? 'urlop %d d · inne nieobecności %d d · wolne za nadgodziny %d d%s' : 'urlop %d d · L4 %d d · wolne za nadgodziny %d d%s', $t['leave'],
                $forMail ? $t['l4'] + $t['other'] : $t['l4'], $t['wn'], $t['wn'] ? ' (' . TimeService::hm($t['wn_minutes']) . ')' : ''), '']];
        $pdf->brandTable([
            // [265] Jour et date dans deux colonnes alignées (le jour à gauche, la date complète à côté).
            ['label' => 'Dzień', 'w' => 0.7],
            ['label' => 'Data', 'w' => 0.95, 'align' => 'C'],
            ['label' => 'Wejście', 'w' => 0.8, 'align' => 'C'],
            ['label' => 'Wyjście', 'w' => 0.8, 'align' => 'C'],
            ['label' => 'Godziny', 'w' => 0.85, 'align' => 'R'],
            ['label' => 'Nadgodziny', 'w' => 1.0, 'align' => 'R'],
            ['label' => 'W nocy (h)', 'w' => 0.75, 'align' => 'R'],
            ['label' => 'Powód / nieobecność', 'w' => 2.6],
            ['label' => 'Zatwierdził', 'w' => 1.05],
        ], $rows, ['font' => 7.5, 'head_font' => 7, 'min_h' => 5]);

        $b = $s['bank'];
        $note = sprintf('Bank nadgodzin na %s : %s', date('d.m.Y', strtotime(min(date('Y-m-t', strtotime($s['month'] . '-01')), date('Y-m-d')))), TimeService::hm((int) $b['bank']));
        if ($b['deadline']) $note .= sprintf(' (najstarsze do odbioru do %s)', date('d.m.Y', strtotime($b['deadline'])));
        $note .= sprintf('. Nadgodziny : ponad %s dziennie (tolerancja %d min) i ponad %d h w tygodniu ; odbiór jako dzień wolny w ciągu %d mies., z podpisem pracownika.',
            TimeService::hm($r['day_plan']), $r['tolerance'], intdiv($r['week_plan'], 60), $r['recovery_months']);
        $note .= ' Odbicia z tabletu biurowego ; korekty kierownika z powodem w dzienniku.';
        if ($tab !== null) {
            $note .= sprintf(' Godziny w nocy : %s (bez odbić bez wyjścia).', $tab['window']);
            if ($tab['weeks']) $note .= ' Tygodnie (pon.–niedz.) : ' . implode(' ; ', $tab['weeks']) . '.';
            if ($tab['clocks'] > 0) $note .= sprintf(' Podpisy palcem na tablecie : przy wejściu %d, przy wyjściu %d z %d odbić (skrót SHA-256 zapisany).',
                $tab['signed_in'], $tab['signed_out'], $tab['clocks']);
        }
        $pdf->brandNote($note);
        $images = [];
        if (($tab['month_signature_png'] ?? null) !== null) {
            $images[0] = ['png' => $tab['month_signature_png'], 'caption' => 'podpisano na tablecie ' . date('d.m.Y H:i', strtotime((string) $tab['month_signature']['signed_at']))];
        }
        $pdf->brandSignatures(['Podpis pracownika', 'Podpis kierownika produkcji'], $images);
    }

    private static function ascii(string $s): string
    {
        return strtr($s, ['ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
            'Ą' => 'A', 'Ć' => 'C', 'Ę' => 'E', 'Ł' => 'L', 'Ń' => 'N', 'Ó' => 'O', 'Ś' => 'S', 'Ź' => 'Z', 'Ż' => 'Z']);
    }
}
