<?php
declare(strict_types=1);

namespace App\Services\Audit;

use App\Repositories\Audit\PalletInvoicingAuditRepository;

/**
 * Kontrola fakturowania palet : czy paleta została zafakturowana, komu i czy nie ma duplikatów.
 * Dane pochodzą z widoków migracji 284 (n_v_pallet_invoicing, n_v_pallet_invoice_link) — ekran nic nie zapisuje.
 */
final class PalletInvoicingAuditService
{
    public const STATUSES = ['anomaly', 'all', 'NOT_INVOICED', 'INVOICED', 'DUPLICATE_INVOICE'];
    private const SORTS = ['date', 'pallet', 'value', 'status'];

    /** Etykiety kodów anomalii (kody zostają po angielsku : są w widoku i w CSV). */
    public const ANOMALY_LABELS = [
        'DUPLICATE_INVOICE' => 'Zafakturowana kilka razy',
        'DUPLICATE_PALLET_ROW' => 'Kilka wierszy dostawy',
        'UNKNOWN_PALLET' => 'Brak palety w dostawach',
        'CUSTOMER_MISMATCH' => 'Inny klient na fakturze',
        'MULTI_CUSTOMER' => 'Kilku klientów',
        'MULTI_DATE' => 'Kilka dat dostawy',
        'SHIPPED_NOT_INVOICED' => 'Wysłana, nie zafakturowana',
    ];

    public const STATUS_LABELS = [
        'NOT_INVOICED' => 'Nie zafakturowana',
        'INVOICED' => 'Zafakturowana',
        'DUPLICATE_INVOICE' => 'Duplikat',
    ];

    public function __construct(private PalletInvoicingAuditRepository $pallets)
    {
    }

    /**
     * Dane ekranu : wiersze bieżącego filtra, liczniki całego zakresu i stronicowanie.
     * @return array<string, mixed>
     */
    public function overview(array $query): array
    {
        $page = max(1, (int) ($query['page'] ?? 1));
        $perPage = min(100, max(10, (int) ($query['per_page'] ?? 25)));
        $filters = $this->filters($query);

        $total = $this->pallets->total($filters);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);

        return [
            'items' => array_map([$this, 'pallet'], $this->pallets->page($filters, $perPage, ($page - 1) * $perPage)),
            'counts' => $this->pallets->counts($filters),
            'filters' => $filters,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => $pages,
            'total' => $total,
            'anomaly_labels' => self::ANOMALY_LABELS,
            'status_labels' => self::STATUS_LABELS,
            'query' => $this->queryString($filters),
        ];
    }

    /** @return array{pallet: array<string, mixed>|null, invoices: list<array<string, mixed>>} */
    public function detail(int $idPalet): array
    {
        $pallet = $this->pallets->pallet($idPalet);

        return [
            'pallet' => $pallet === [] ? null : $this->pallet($pallet),
            'invoices' => array_map([$this, 'invoiceLink'], $this->pallets->invoiceLinks($idPalet)),
        ];
    }

    /**
     * CSV bieżącego filtra, bez stronicowania (limit bezpieczeństwa 5000 wierszy).
     * @return array{name:string, content:string}
     */
    public function csv(array $query): array
    {
        $rows = $this->pallets->page($this->filters($query), 5000, 0);

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['id_palety', 'klient_dostawy', 'data_dostawy_od', 'data_dostawy_do', 'statusy_palety',
            'kartony', 'liczba_faktur', 'numery_wdt', 'klient_faktury', 'data_faktury',
            'kartony_fakturowane', 'wartosc_netto', 'waluta', 'ksef', 'status', 'anomalie'], ';');

        foreach ($rows as $row) {
            $p = $this->pallet($row);
            fputcsv($handle, [
                $p['id_palet'], $p['pallet_customer_names'], $p['first_delivery_date'], $p['last_delivery_date'],
                $p['pallet_statuses'], $p['carton_count'], $p['invoice_count'], $p['invoice_doc_nums'],
                $p['invoiced_customer_names'], $p['last_invoiced_date'], $p['invoiced_carton_quantity'],
                number_format($p['invoiced_value_net'], 2, ',', ''), $p['currencies'], $p['ksef_statuses'],
                $p['invoice_status'], implode(' ', $p['anomalies']),
            ], ';');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        // BOM : Excel czyta wtedy polskie znaki poprawnie.
        return ['name' => 'KONTROLA_FAKTUROWANIA_PALET_' . date('Y-m-d') . '.csv', 'content' => "\xEF\xBB\xBF" . $csv];
    }

    /** @return array<string, mixed> */
    public function filters(array $query): array
    {
        $status = (string) ($query['status'] ?? 'anomaly');
        $anomaly = (string) ($query['anomaly'] ?? '');
        $sort = (string) ($query['sort'] ?? 'date');

        return [
            'status' => in_array($status, self::STATUSES, true) ? $status : 'anomaly',
            'anomaly' => in_array($anomaly, PalletInvoicingAuditRepository::ANOMALY_CODES, true) ? $anomaly : '',
            'search' => trim((string) ($query['search'] ?? '')),
            'date_from' => $this->date($query['date_from'] ?? ''),
            'date_to' => $this->date($query['date_to'] ?? ''),
            'id_customer' => max(0, (int) ($query['id_customer'] ?? 0)),
            'sort' => in_array($sort, self::SORTS, true) ? $sort : 'date',
            'direction' => strtolower((string) ($query['direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc',
        ];
    }

    /** Filtry jako fragment adresu (bez statusu : każdy link statusu dokłada swój). */
    private function queryString(array $filters): string
    {
        $parts = array_filter([
            'anomaly' => $filters['anomaly'],
            'search' => $filters['search'],
            'date_from' => $filters['date_from'],
            'date_to' => $filters['date_to'],
            'id_customer' => $filters['id_customer'] ?: '',
            'sort' => $filters['sort'] === 'date' ? '' : $filters['sort'],
            'direction' => $filters['direction'] === 'desc' ? '' : $filters['direction'],
        ], static fn($v) => (string) $v !== '');

        return $parts ? '&' . http_build_query($parts) : '';
    }

    private function date(mixed $value): string
    {
        $value = trim((string) $value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) return '';
        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : '';
    }

    /** @return array<string, mixed> */
    private function pallet(array $row): array
    {
        $anomalies = (string) ($row['anomalies'] ?? '');

        return [
            'id_palet' => (int) $row['id_palet'],
            'pallet_row_count' => (int) $row['pallet_row_count'],
            'pallet_customer_ids' => $row['pallet_customer_ids'],
            'pallet_customer_names' => $row['pallet_customer_names'],
            'first_delivery_date' => $row['first_delivery_date'],
            'last_delivery_date' => $row['last_delivery_date'],
            'delivery_date_count' => (int) $row['delivery_date_count'],
            'pallet_statuses' => $row['pallet_statuses'],
            'carton_count' => (int) $row['carton_count'],
            'invoice_count' => (int) $row['invoice_count'],
            'invoice_ids' => $row['invoice_ids'],
            'invoice_doc_nums' => $row['invoice_doc_nums'],
            'invoiced_customer_ids' => $row['invoiced_customer_ids'],
            'invoiced_customer_names' => $row['invoiced_customer_names'],
            'currencies' => $row['currencies'],
            'first_invoiced_date' => $row['first_invoiced_date'],
            'last_invoiced_date' => $row['last_invoiced_date'],
            'invoiced_carton_quantity' => (int) $row['invoiced_carton_quantity'],
            'invoiced_value_net' => (float) $row['invoiced_value_net'],
            'carton_quantity_diff' => $row['carton_quantity_diff'] === null ? null : (int) $row['carton_quantity_diff'],
            'ksef_statuses' => $row['ksef_statuses'],
            'is_invoiced' => (bool) $row['is_invoiced'],
            'invoice_status' => (string) $row['invoice_status'],
            'anomalies' => $anomalies === '' ? [] : explode(',', $anomalies),
            'has_anomaly' => (bool) $row['has_anomaly'],
        ];
    }

    /** @return array<string, mixed> */
    private function invoiceLink(array $row): array
    {
        return [
            'id_document_wdt' => (int) $row['id_document_wdt'],
            'doc_num' => $row['doc_num'],
            'invoiced_customer_id' => (int) $row['invoiced_customer_id'],
            'invoiced_customer_name' => $row['invoiced_customer_name'],
            'established_date' => $row['established_date'],
            'invoiced_date' => $row['invoiced_date'],
            'shipping_date' => $row['shipping_date'],
            'currency' => $row['currency'],
            'line_count' => (int) $row['line_count'],
            'invoiced_carton_quantity' => (int) $row['invoiced_carton_quantity'],
            'invoiced_value_net' => (float) $row['invoiced_value_net'],
            'ksef_status' => $row['ksef_status'],
            'ksef_number' => $row['ksef_number'],
            'customer_matches_pallet' => (bool) $row['customer_matches_pallet'],
        ];
    }
}
