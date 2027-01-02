<?php
declare(strict_types=1);

namespace App\Services\Audit;

use App\Repositories\Company\ErpCompanyDataRepository;
use App\Services\Utils\DocumentLabels;
use App\Services\Utils\TCPDFService;

/**
 * PDF raportu rocznego palet dla klienta (do wysłania e-mailem) : po polsku i w języku klienta, w standardzie
 * wydruków ERP (TCPDFService). Jedna linia na paletę — data dostawy, kartony, faktura WDT, wartość netto, status —
 * a pod spodem osobna sekcja palet, które trafiły na kilka faktur.
 */
final class PalletReportPdfService
{
    public function __construct(private PalletReportService $reports, private ErpCompanyDataRepository $company) {}

    /** @return array{filename:string, file_string:string} */
    public function generate(int $idCustomer, int $year): array
    {
        $report = $this->reports->report($idCustomer, $year);
        $client = $report['client'];
        $lang = (string) ($client['lang'] ?? 'pl');
        $L = static fn(string $k) => DocumentLabels::get($k);
        $S = static fn(string $k) => DocumentLabels::sub($k, $lang);
        $P = static fn(string $k) => DocumentLabels::pair($k, $lang);
        $both = static fn(string $k) => DocumentLabels::get($k) . (DocumentLabels::sub($k, $lang) !== '' ? "\n" . DocumentLabels::sub($k, $lang) : '');
        $company = $this->company->first(['id' => 1]) ?: [];

        $pdf = new TCPDFService('P', 'mm', 'A4', true, 'UTF-8', false);
        $title = $L('doc_pallet_report') . ' ' . $report['year'];
        $pdf->brandPage($title, [
            'ref' => (string) ($client['company'] ?? '') . ' · ' . $report['year'],
            'lang' => $lang,
            'company' => DocumentLabels::companyLine($company, 'proforma_company'),
        ]);
        $pdf->brandHeader($title, [
            [$P('client'), (string) ($client['company'] ?? '')],
            [$P('year'), (string) $report['year']],
            [$P('report_date'), $this->day($report['generated_on'])],
        ], $S('doc_pallet_report') !== '' ? $S('doc_pallet_report') . ' ' . $report['year'] : '');

        $t = $report['totals'];
        $pdf->brandSummary([
            [$P('invoiced_pallets'), DocumentLabels::number($t['invoiced_count'])],
            [$P('not_invoiced_pallets'), DocumentLabels::number($t['not_invoiced_count'])],
            [$P('duplicate_pallets'), DocumentLabels::number($t['duplicate_count'])],
            [$P('cartons'), DocumentLabels::number($t['carton_count'])],
        ], $this->totals($t, $P('pallet_count'), $P('net')));

        $pdf->brandTable([
            ['label' => $L('pallet'), 'sub' => $S('pallet'), 'w' => 14, 'align' => 'R'],
            ['label' => $L('delivery_date'), 'sub' => $S('delivery_date'), 'w' => 20],
            ['label' => $L('cartons'), 'sub' => $S('cartons'), 'w' => 12, 'align' => 'R'],
            ['label' => $L('wdt_documents'), 'sub' => $S('wdt_documents'), 'w' => 32],
            ['label' => $L('invoice_date'), 'sub' => $S('invoice_date'), 'w' => 20],
            ['label' => $L('net'), 'sub' => $S('net'), 'w' => 20, 'align' => 'R'],
            ['label' => $L('status'), 'sub' => $S('status'), 'w' => 24],
        ], $this->rows($report['rows'], $lang), ['font' => 8.5]);

        if ($report['duplicates'] !== []) {
            $pdf->brandSection($both('duplicate_section'));
            $pdf->brandCallout($both('duplicate_note'));
            $pdf->brandTable([
                ['label' => $L('pallet'), 'sub' => $S('pallet'), 'w' => 14, 'align' => 'R'],
                ['label' => $L('wdt_documents'), 'sub' => $S('wdt_documents'), 'w' => 32],
                ['label' => $L('issue_date'), 'sub' => $S('issue_date'), 'w' => 22],
                ['label' => $L('invoice_date'), 'sub' => $S('invoice_date'), 'w' => 22],
                ['label' => $L('cartons'), 'sub' => $S('cartons'), 'w' => 14, 'align' => 'R'],
                ['label' => $L('net'), 'sub' => $S('net'), 'w' => 22, 'align' => 'R'],
            ], array_map(fn(array $d) => [
                (string) $d['id_palet'],
                $d['doc_num'],
                $this->day($d['established_date']),
                $this->day($d['invoiced_date']),
                DocumentLabels::number($d['invoiced_carton_quantity']),
                DocumentLabels::money($d['invoiced_value_net'], $d['currency']),
            ], $report['duplicates']), ['font' => 8.5]);
        }

        $pdf->brandNote($both('report_note'));

        return [
            'filename' => $this->filename($client, $report['year']),
            'file_string' => $pdf->Output('', 'S'),
        ];
    }

    /** @return list<list<string>> */
    private function rows(array $rows, string $lang): array
    {
        if ($rows === []) {
            $empty = DocumentLabels::get('no_pallets') . (DocumentLabels::sub('no_pallets', $lang) !== '' ? ' / ' . DocumentLabels::sub('no_pallets', $lang) : '');
            return [[$empty, '', '', '', '', '', '']];
        }
        $statuses = [
            'INVOICED' => 'status_invoiced',
            'NOT_INVOICED' => 'status_not_invoiced',
            'DUPLICATE_INVOICE' => 'status_duplicate',
        ];
        $out = [];
        foreach ($rows as $row) {
            $key = $statuses[$row['status']] ?? 'status';
            $status = DocumentLabels::get($key) . (DocumentLabels::sub($key, $lang) !== '' ? "\n" . DocumentLabels::sub($key, $lang) : '');
            $out[] = [
                (string) $row['id_palet'],
                $this->day($row['delivery_date']),
                DocumentLabels::number($row['carton_count']),
                $row['invoice_doc_nums'] !== '' ? $row['invoice_doc_nums'] : '—',
                $this->day($row['invoiced_date']),
                $row['invoice_count'] > 0 ? DocumentLabels::money($row['invoiced_value_net'], $row['currency']) : '—',
                $status,
            ];
        }
        return $out;
    }

    /**
     * Blok sum : liczba palet, potem jedna linia na walutę — krótka kwota mieści się w polu sumy
     * (jedna długa linia « 3 600,00 EUR + 600,00 PLN » nachodziła na etykietę).
     * @return list<array{0:string, 1:string}>
     */
    private function totals(array $t, string $palletLabel, string $netLabel): array
    {
        $lines = [[$palletLabel, DocumentLabels::number($t['pallet_count'])]];
        $byCurrency = $t['value_net'];
        if ($byCurrency === []) return [...$lines, [$netLabel, DocumentLabels::money(0, 'EUR')]];
        ksort($byCurrency);
        foreach ($byCurrency as $currency => $value) $lines[] = [$netLabel, DocumentLabels::money($value, (string) $currency)];
        return $lines;
    }

    private function day(?string $date): string
    {
        return $date ? date('d.m.Y', strtotime($date)) : '—';
    }

    /** Nazwa pliku bez znaków diakrytycznych : RAPORT_PALET_2026_SKLEP_WARSZAWA.pdf */
    private function filename(array $client, int $year): string
    {
        $name = (string) ($client['company'] ?? '');
        $name = (string) (iconv('UTF-8', 'ASCII//TRANSLIT', $name) ?: $name);
        $name = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '_', $name));
        $name = trim($name, '_');
        return 'RAPORT_PALET_' . $year . ($name !== '' ? '_' . substr($name, 0, 40) : '') . '.pdf';
    }
}
