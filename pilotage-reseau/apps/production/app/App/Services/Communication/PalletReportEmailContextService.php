<?php
declare(strict_types=1);

namespace App\Services\Communication;

use App\Repositories\Company\ErpCompanyDataRepository;
use App\Services\Audit\PalletReportService;
use App\Services\Utils\DocumentLabels;

/**
 * Kontekst wiadomości « Raport palet (rok) » : klient, rok, liczby palet i duplikatów — PDF raportu w załączniku.
 * Liczby pochodzą z tego samego raportu co PDF, więc treść e-maila i załącznik zawsze się zgadzają.
 */
final class PalletReportEmailContextService
{
    public function __construct(private PalletReportService $reports, private ErpCompanyDataRepository $company) {}

    /** @return array<string, mixed> */
    public function forCustomer(int $customerId, int $year): array
    {
        $report = $this->reports->report($customerId, $this->reports->year($year));
        $client = $report['client'];
        $totals = $report['totals'];
        $company = $this->company->first(['id' => 1]) ?: [];
        $recipient = (string) (($client['email_head'] ?? '') ?: ($client['email_accountant'] ?? '') ?: ($client['email_salesman'] ?? ''));
        $contact = trim((string) (($client['name'] ?? '') . ' ' . ($client['surname'] ?? ''))) ?: (string) ($client['company'] ?? '');

        return [
            'id_customer' => $customerId,
            'recipient_email' => $recipient,
            'language' => (string) ($client['lang'] ?? 'fr'),
            'document' => [
                'id' => $customerId,
                'number' => DocumentLabels::get('doc_pallet_report') . ' ' . $report['year'],
                'date' => $report['generated_on'],
                'label' => DocumentLabels::get('doc_pallet_report'),
            ],
            'year' => $report['year'],
            'variables' => [
                'client' => ['company' => (string) ($client['company'] ?? ''), 'contact_name' => $contact],
                'report' => [
                    'year' => (string) $report['year'],
                    'pallet_count' => (string) $totals['pallet_count'],
                    'invoiced_count' => (string) $totals['invoiced_count'],
                    'not_invoiced_count' => (string) $totals['not_invoiced_count'],
                    'duplicate_count' => (string) $totals['duplicate_count'],
                    'value_net' => $this->amounts($totals['value_net']),
                ],
                'company' => ['name' => (string) ($company['proforma_company_name'] ?? '')],
                'today' => ['date' => date('Y-m-d')],
            ],
        ];
    }

    private function amounts(array $byCurrency): string
    {
        if ($byCurrency === []) return DocumentLabels::money(0, 'EUR');
        ksort($byCurrency);
        return implode(' + ', array_map(
            static fn($currency, $value) => DocumentLabels::money($value, (string) $currency),
            array_keys($byCurrency),
            $byCurrency
        ));
    }
}
