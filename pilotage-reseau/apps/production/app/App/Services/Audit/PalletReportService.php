<?php
declare(strict_types=1);

namespace App\Services\Audit;

use App\Exceptions\CustomException;
use App\Repositories\Audit\PalletInvoicingAuditRepository;
use App\Repositories\Client\ClientRepository;

/**
 * Raport roczny palet dla klienta : które palety dostaliśmy albo zafakturowaliśmy w danym roku, na której fakturze
 * WDT jest każda z nich i czy któraś nie trafiła na kilka faktur (duplikat). Dane pochodzą z widoków migracji 284 ;
 * raport jest tylko odczytem i niczego nie zmienia.
 *
 * Wartość netto to ilość kartonów × cena kartonu z pozycji WDT (document_wdt.total_net jest polem dawnym).
 */
final class PalletReportService
{
    public function __construct(
        private PalletInvoicingAuditRepository $pallets,
        private ClientRepository $clients,
    ) {}

    /** Rok raportu z adresu : cztery cyfry w rozsądnym zakresie, domyślnie rok bieżący. */
    public function year(mixed $raw): int
    {
        $year = (int) $raw;
        $now = (int) date('Y');
        return $year >= 2000 && $year <= $now + 1 ? $year : $now;
    }

    /** Lata, dla których klient ma palety (do listy wyboru) ; zawsze z rokiem bieżącym. @return list<int> */
    public function years(int $idCustomer): array
    {
        $years = $this->pallets->customerYears($idCustomer);
        $now = (int) date('Y');
        if (!in_array($now, $years, true)) array_unshift($years, $now);
        return $years;
    }

    /** Klienci do wyboru raportu (aktywni, alfabetycznie). @return list<array{id:int, company:string}> */
    public function customers(): array
    {
        $out = [];
        foreach ($this->clients->getActive() ?: [] as $client) {
            $out[] = ['id' => (int) $client['id'], 'company' => (string) ($client['company'] ?? '')];
        }
        return $out;
    }

    /** Ostatnie pięć lat do wyboru w formularzu raportu. @return list<int> */
    public function yearChoices(): array
    {
        $now = (int) date('Y');
        return range($now, $now - 4);
    }

    /** @return array<string, mixed> */
    public function report(int $idCustomer, int $year): array
    {
        $client = $this->clients->first(['id' => $idCustomer]);
        if (!$client) throw new CustomException('Nie znaleziono klienta.', 'errors', 404);
        $client['lang'] = $this->clients->communicationLang($idCustomer);

        $rows = [];
        $duplicateIds = [];
        $totals = [
            'pallet_count' => 0, 'invoiced_count' => 0, 'not_invoiced_count' => 0, 'duplicate_count' => 0,
            'carton_count' => 0, 'value_net' => [], 'duplicate_value' => [],
        ];

        foreach ($this->pallets->customerYear($idCustomer, $year) as $row) {
            $status = (string) $row['invoice_status'];
            $currency = $this->currency($row['currencies'] ?? null);
            $value = (float) $row['invoiced_value_net'];
            $rows[] = [
                'id_palet' => (int) $row['id_palet'],
                'delivery_date' => $row['last_delivery_date'] ?? null,
                'first_delivery_date' => $row['first_delivery_date'] ?? null,
                'carton_count' => (int) $row['carton_count'],
                'invoice_count' => (int) $row['invoice_count'],
                'invoice_doc_nums' => (string) ($row['invoice_doc_nums'] ?? ''),
                'invoiced_date' => $row['last_invoiced_date'] ?? null,
                'invoiced_carton_quantity' => (int) $row['invoiced_carton_quantity'],
                'invoiced_value_net' => $value,
                'currency' => $currency,
                'status' => $status,
            ];

            $totals['pallet_count']++;
            $totals['carton_count'] += (int) $row['carton_count'];
            if ($status === 'NOT_INVOICED') {
                $totals['not_invoiced_count']++;
            } else {
                $totals['invoiced_count']++;
                $totals['value_net'][$currency] = ($totals['value_net'][$currency] ?? 0) + $value;
            }
            if ($status === 'DUPLICATE_INVOICE') {
                $totals['duplicate_count']++;
                $totals['duplicate_value'][$currency] = ($totals['duplicate_value'][$currency] ?? 0) + $value;
                $duplicateIds[] = (int) $row['id_palet'];
            }
        }

        return [
            'client' => $client,
            'year' => $year,
            'generated_on' => date('Y-m-d'),
            'rows' => $rows,
            'duplicates' => $this->duplicates($duplicateIds),
            'totals' => $totals,
        ];
    }

    /**
     * Palety z duplikatem : jedna linia na fakturę WDT, żeby klient widział, które dokumenty się pokrywają.
     * @return list<array<string, mixed>>
     */
    private function duplicates(array $idPalets): array
    {
        $out = [];
        foreach ($this->pallets->invoiceLinksFor($idPalets) as $link) {
            $out[] = [
                'id_palet' => (int) $link['id_palet'],
                'doc_num' => (string) ($link['doc_num'] ?? ''),
                'established_date' => $link['established_date'] ?? null,
                'invoiced_date' => $link['invoiced_date'] ?? null,
                'invoiced_carton_quantity' => (int) $link['invoiced_carton_quantity'],
                'invoiced_value_net' => (float) $link['invoiced_value_net'],
                'currency' => $this->currency($link['currency'] ?? null),
            ];
        }
        return $out;
    }

    /** Pierwsza waluta z listy widoku (« EUR, PLN ») ; domyślnie euro. */
    private function currency(?string $raw): string
    {
        $first = trim(explode(',', (string) $raw)[0] ?? '');
        return $first !== '' ? $first : 'EUR';
    }
}
