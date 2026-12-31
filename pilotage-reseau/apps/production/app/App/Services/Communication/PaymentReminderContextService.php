<?php
namespace App\Services\Communication;

use App\Exceptions\CustomException;
use App\Repositories\Shipping\Difference\OrderShippingDifferenceProductRepository;
use App\Repositories\Shipping\Difference\OrderShippingDifferenceRepository;
use App\Repositories\Shipping\Log\ShippingLogRepository;
use App\Repositories\Document\Wdt\WDTRepository;
use App\Repositories\Client\ClientRepository;

class PaymentReminderContextService
{
    public function __construct(
        private OrderShippingDifferenceRepository $differenceRepository,
        private OrderShippingDifferenceProductRepository $productRepository,
        private ShippingLogRepository $shippingLogRepository,
        private WDTRepository $wdtRepository,
        private ClientRepository $clientRepository
    ) {}

    public function selectableDifferences(): array
    {
        return array_map(function (array $row): array {
            $amount = (float)($row['difference_amount'] ?? 0);
            $currency = $row['currency'] ?: 'EUR';
            $row['difference_amount_abs'] = number_format(abs($amount), 2, '.', '');
            $row['difference_direction'] = $amount >= 0 ? 'dopłata' : 'zwrot';
            $row['label'] = sprintf(
                '%s | %s | %s | %s %s (%s)',
                $row['invoice_number'] ?: 'brak numeru faktury',
                $row['client_name'] ?: 'brak klienta',
                $row['difference_date'] ?: 'brak daty',
                $row['difference_amount_abs'],
                $currency,
                $row['difference_direction']
            );

            return $row;
        }, $this->differenceRepository->getForPaymentReminderList());
    }

    public function forDifference(int $differenceId): array
    {
        $difference = $this->differenceRepository->first(['id' => $differenceId]);
        $log = $this->shippingLogRepository->first(['id_diff' => $differenceId]);
        if (!$difference || !$log) throw new CustomException('Nie znaleziono dokumentu różnic.', 'errors', 404);
        $wdt = $this->wdtRepository->first(['id' => $log['id_wdt']]);
        $client = $this->clientRepository->first(['id' => $difference['id_customer']]);
        if (!$wdt || !$client) throw new CustomException('Nie znaleziono danych klienta lub faktury WDT.', 'errors', 404);

        // Ta sama kwota co w PDF i w kolejce różnic : sumy pozycji minus wpłaty spoza tabeli (część proformy, nadpłata).
        $lines = $this->productRepository->getAllByDifferenceId($differenceId);
        $cents = \App\Services\Document\OrderShippingDifferenceService::differenceSummary($lines)['difference_cents'];
        // Wysłany towar w chwili listu : gdy się zmieni (drugi odjazd, cena), kwota z listu jest nieaktualna (ShippingIssueRepository::outdatedLetters).
        $shipped = array_sum(array_map(fn($l) => (float) ($l['invoiced_total_amount'] ?? $l['invoiced_quantity'] * $l['price_during_invoicing']), $lines));
        $amount = round($cents / 100 - $this->productRepository->settlementOf($differenceId)['received'], 2);
        return [
            'id_customer' => (int)$difference['id_customer'], 'id_difference' => $differenceId, 'id_wdt' => (int)$log['id_wdt'],
            'difference_amount' => $amount,
            'recipient_email' => (string)($client['email_accountant'] ?: $client['email_head'] ?: $client['email_salesman']),
            'document' => [
                'id' => $differenceId,
                'number' => (string) $differenceId,
                'date' => (string) ($difference['established_date'] ?? ''),
                'label' => 'Dokument różnic',
            ],
            'variables' => [
                'client' => ['company' => $client['company'], 'contact_name' => trim(($client['name'] ?? '') . ' ' . ($client['surname'] ?? ''))],
                'document' => ['number' => (string)$differenceId, 'date' => (string)($difference['established_date'] ?? '')],
                'invoice' => ['number' => $wdt['doc_num'], 'date' => (string)($wdt['invoiced_date'] ?? $wdt['established_date'] ?? '')],
                'difference' => ['amount' => number_format(abs($amount), 2, '.', ''), 'currency' => $wdt['currency'] ?? 'EUR', 'type' => $amount >= 0 ? 'dopłata' : 'zwrot', 'shipped' => number_format($shipped, 2, '.', '')],
                'company' => ['name' => 'ATELIER WRO01 SP. Z O.O.'], 'today' => ['date' => date('Y-m-d')]
            ]
        ];
    }
}
