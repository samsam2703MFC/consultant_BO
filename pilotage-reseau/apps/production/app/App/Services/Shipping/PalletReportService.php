<?php
declare(strict_types=1);

namespace App\Services\Shipping;

use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Company\ErpCompanyDataRepository;
use App\Services\Utils\DocumentLabels;
use App\Services\Utils\TCPDFService;

/**
 * Raport roczny palet dla jednego klienta (Palety i faktury) : PDF po polsku i w jego języku oraz treść wiadomości.
 * Te same kontrole co na stronie (PalletInvoiceCheck) : WDT zastąpiona poza KSeF nie jest liczona drugi raz.
 * Klient widzi tylko własne faktury i nigdy uwag wewnętrznych. Paleta podwójna, przygotowana dla kogoś innego
 * albo zafakturowana na kogoś innego ma « Sprawdzamy » : raport niczego nie obiecuje, o korekcie decyduje księgowość.
 */
final class PalletReportService
{
    public function __construct(private PalletInvoiceService $pallets, private ClientRepository $clients, private ErpCompanyDataRepository $company)
    {
    }

    /** @return array{client:array, year:int, rows:list<array>, totals:array} */
    public function report(int $customer, int $year, ?string $today = null): array
    {
        $client = $this->clients->first(['id' => $customer]);
        if (!$client) throw new CustomException('Nie znaleziono klienta.', 'errors', 404);
        $client['lang'] = $this->clients->communicationLang($customer);
        $client['title'] = trim((string) ($client['company'] ?? '')) ?: trim(($client['name'] ?? '') . ' ' . ($client['surname'] ?? ''));
        if ($year < 2000 || $year > 2099) $year = (int) substr($today ?? date('Y-m-d'), 0, 4);

        $rows = [];
        $net = [];
        $count = ['all' => 0, 'invoiced' => 0, 'none' => 0, 'checking' => 0, 'other' => 0];
        foreach ($this->pallets->ofCustomer($customer, $year, $today) as $r) {
            $docs = array_values(array_filter($r['docs'], static fn(array $d) => $d['active'] && $d['customer_id'] === $customer));
            // Bez faktury tego klienta : tylko jego wysłana paleta z kartonami.
            if (!$docs && ($r['customer_id'] !== $customer || !$r['shipped'] || !$r['cartons'])) continue;
            // Palety usuniętej z ERP nie ma z datą : liczy się dzień pierwszej faktury tego klienta, więc jest tylko w jednym roku.
            $days = array_filter(array_column($docs, 'day'), static fn(string $d) => $d > '1');
            $date = $r['exists'] ? $r['date'] : ($days ? min($days) : '');
            if (!$r['exists'] && (int) substr($date, 0, 4) !== $year) continue;
            $other = $r['exists'] && $r['customer_id'] !== $customer || !$docs && array_filter($r['docs'], static fn(array $d) => $d['active']);
            $status = $other || in_array('double', $r['flags'], true) ? 'checking' : ($docs ? 'invoiced' : 'none');
            $count['all']++;
            $count['invoiced'] += $docs ? 1 : 0;
            if ($status !== 'invoiced') $count[$status]++;
            elseif ($r['flags']) $count['other']++;
            foreach ($docs as $d) $net[$d['currency']] = ($net[$d['currency']] ?? 0) + $d['net'];
            $rows[] = ['id' => $r['id'], 'date' => $date, 'cartons' => $r['cartons'], 'status' => $status, 'docs' => $docs];
        }
        usort($rows, static fn(array $a, array $b) => [(string) $a['date'], $a['id']] <=> [(string) $b['date'], $b['id']]);
        ksort($net);
        return ['client' => $client, 'year' => $year, 'rows' => $rows, 'totals' => $count + ['net' => $net ?: ['EUR' => 0.0]]];
    }

    /** @return array{filename:string, file_string:string} */
    public function pdf(int $customer, int $year, ?string $today = null): array
    {
        $report = $this->report($customer, $year, $today);
        ['client' => $client, 'totals' => $t, 'year' => $year] = $report;
        $lang = $client['lang'];
        $pair = static fn(string $k): string => DocumentLabels::pair($k, $lang);
        $lines = static fn(string $k): string => DocumentLabels::get($k) . (($s = DocumentLabels::sub($k, $lang)) !== '' ? "\n" . $s : '');
        $column = static fn(string $k, int $w, string $align = 'L'): array => ['label' => DocumentLabels::get($k), 'sub' => DocumentLabels::sub($k, $lang), 'w' => $w, 'align' => $align];
        $day = static fn(?string $d): string => $d ? date('d.m.Y', strtotime($d)) : '—';

        $pdf = new TCPDFService('P', 'mm', 'A4', true, 'UTF-8', false);
        $title = DocumentLabels::get('doc_pallet_report') . ' ' . $year;
        $sub = DocumentLabels::sub('doc_pallet_report', $lang);
        $pdf->brandPage($title, ['ref' => $client['title'] . ' · ' . $year, 'lang' => $lang,
            'company' => DocumentLabels::companyLine($this->company->first(['id' => 1]) ?: [], 'proforma_company')]);
        $pdf->brandHeader($title, [[$pair('client'), $client['title']], [$pair('year'), (string) $year], [$pair('report_date'), $day($today ?? date('Y-m-d'))]], $sub !== '' ? $sub . ' ' . $year : '');

        $count = [$pair('pallet_count'), (string) $t['all']];
        $net = [];
        foreach ($t['net'] as $currency => $value) $net[] = [$pair('net'), self::money($value, $currency)];
        // Wyróżniona jest ostatnia linia : przy kilku walutach liczba palet, bo ostatnia kwota wyglądałaby jak suma.
        $totals = count($net) > 1 ? [...$net, $count] : [$count, ...$net];
        $pdf->brandSummary([[$pair('invoiced_pallets'), (string) $t['invoiced']], [$pair('not_invoiced_pallets'), (string) $t['none']],
            ...($t['checking'] ? [[$pair('checked_pallets'), (string) $t['checking']]] : [])], $totals);

        $checking = array_filter($report['rows'], static fn(array $r) => $r['status'] === 'checking');
        if ($checking) {
            $pdf->brandSection(DocumentLabels::get('checked_pallets'), DocumentLabels::sub('checked_pallets', $lang));
            $pdf->brandCallout($lines('checked_note'));
            $cells = [];
            foreach ($checking as $r) {
                if (!$r['docs']) $cells[] = ['P-' . $r['id'], $day($r['date']), '—', '—', '—', (string) $r['cartons'], '—'];
                foreach ($r['docs'] as $i => $d) $cells[] = [$i ? '' : 'P-' . $r['id'], $i ? '' : $day($r['date']), $d['number'], $day($d['date']), $d['ksef_number'] ?: '—', (string) $d['cartons'], self::money($d['net'], $d['currency'])];
            }
            $pdf->brandTable([$column('pallet', 12), $column('delivery_date', 15), $column('wdt_documents', 15), $column('issue_date', 15), $column('ksef_number', 32),
                $column('cartons', 10, 'R'), $column('net', 16, 'R')], $cells, ['font' => 7.5]);
            $pdf->brandSection(DocumentLabels::get('pallet_count'), DocumentLabels::sub('pallet_count', $lang));
        }

        $cells = [];
        foreach ($report['rows'] as $r) {
            $each = static fn(callable $f): string => implode("\n", array_map($f, $r['docs'])) ?: '—';
            $cells[] = ['P-' . $r['id'], $day($r['date']), $each(static fn(array $d) => $d['number']), $each(static fn(array $d) => $day($d['date'])),
                $r['docs'] ? $each(static fn(array $d) => (string) $d['cartons']) : (string) $r['cartons'], $each(static fn(array $d) => self::money($d['net'], $d['currency'])),
                $pair(['invoiced' => 'status_invoiced', 'none' => 'status_not_invoiced', 'checking' => 'status_checking'][$r['status']])];
        }
        if ($cells) {
            $pdf->brandTable([$column('pallet', 12), $column('delivery_date', 16), $column('wdt_documents', 17), $column('issue_date', 16), $column('cartons', 10, 'R'), $column('net', 17, 'R'), $column('status', 30)],
                $cells, ['font' => 8]);
        } else {
            $pdf->brandCallout($lines('no_pallets'));
        }
        $pdf->brandNote($lines('report_note'));

        $ascii = strtr($client['title'], ['ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z', 'Ą' => 'A', 'Ć' => 'C', 'Ę' => 'E', 'Ł' => 'L', 'Ń' => 'N', 'Ó' => 'O',
            'Ś' => 'S', 'Ź' => 'Z', 'Ż' => 'Z', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'ç' => 'c', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'û' => 'u', 'ü' => 'u', 'É' => 'E', 'È' => 'E']);
        $name = trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $ascii), '_');
        return ['filename' => 'RAPORT_PALET_' . $year . '_' . (substr($name, 0, 40) ?: $customer) . '.pdf', 'file_string' => $pdf->Output('', 'S')];
    }

    /** Kontekst wiadomości : liczby z tego samego raportu co załącznik ; « warning » widzi tylko nadawca. */
    public function email(int $customer, int $year, ?string $today = null): array
    {
        ['client' => $client, 'totals' => $t, 'year' => $year] = $this->report($customer, $year, $today);
        $company = $this->company->first(['id' => 1]) ?: [];
        $open = array_filter(['sprawdzane' => $t['checking'], 'bez faktury' => $t['none'], 'z inną uwagą (niewidoczną dla klienta)' => $t['other']]);
        $open = implode(', ', array_map(static fn(string $k, int $n) => $k . ' : ' . $n, array_keys($open), $open));
        return [
            'id_customer' => $customer,
            'recipient_email' => (string) (($client['email_head'] ?? '') ?: ($client['email_accountant'] ?? '') ?: ($client['email_salesman'] ?? '')),
            'document' => ['id' => $customer, 'number' => 'Raport palet ' . $year, 'date' => (string) $year, 'label' => 'Raport palet'],
            'warning' => $open !== '' ? 'Nie wszystko w tym raporcie jest wyjaśnione. Palety ' . $open . '. Najlepiej najpierw wyjaśnij je w « Palety i faktury ».' : null,
            'variables' => [
                'client' => ['company' => $client['title'], 'contact_name' => trim(($client['name'] ?? '') . ' ' . ($client['surname'] ?? '')) ?: $client['title']],
                'report' => ['year' => (string) $year, 'pallet_count' => (string) $t['all'], 'invoiced_count' => (string) $t['invoiced'], 'not_invoiced_count' => (string) $t['none'],
                    'duplicate_count' => (string) $t['checking'], 'value_net' => implode(' + ', array_map(self::money(...), $t['net'], array_keys($t['net'])))],
                'company' => ['name' => (string) ($company['proforma_company_name'] ?? '')],
                'today' => ['date' => date('Y-m-d')],
            ],
        ];
    }

    private static function money(float $value, string $currency): string
    {
        return DocumentLabels::money($value, $currency === 'EUR' ? '€' : $currency);
    }
}
