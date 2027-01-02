<?php
declare(strict_types=1);

namespace App\Repositories\Audit;

use App\Repositories\Workshop\WorkshopRepository;

/**
 * Kontrola fakturowania palet : czyta widoki migracji 284
 *  - n_v_pallet_invoicing       jeden wiersz na paletę,
 *  - n_v_pallet_invoice_link    jeden wiersz na parę (paleta, WDT).
 * Widoki są tylko do odczytu — dlatego brak kolumn zapisywalnych.
 */
final class PalletInvoicingAuditRepository extends WorkshopRepository
{
    protected string $table = 'n_v_pallet_invoicing';
    protected array $writable = [];

    public const ANOMALY_CODES = [
        'DUPLICATE_INVOICE',
        'DUPLICATE_PALLET_ROW',
        'UNKNOWN_PALLET',
        'CUSTOMER_MISMATCH',
        'MULTI_CUSTOMER',
        'MULTI_DATE',
        'SHIPPED_NOT_INVOICED',
    ];

    public const STATUSES = ['NOT_INVOICED', 'INVOICED', 'DUPLICATE_INVOICE'];

    private const SORT_COLUMNS = [
        'date' => 'COALESCE(v.last_delivery_date, v.last_invoiced_date)',
        'pallet' => 'v.id_palet',
        'value' => 'v.invoiced_value_net',
        'status' => 'v.invoice_status',
    ];

    /** @return list<array<string, mixed>> */
    public function page(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->conditions($filters);
        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        $sort = self::SORT_COLUMNS[$filters['sort'] ?? 'date'] ?? self::SORT_COLUMNS['date'];
        $direction = strtolower((string) ($filters['direction'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        return $this->all("SELECT v.* FROM n_v_pallet_invoicing v WHERE 1=1 {$where}
            ORDER BY {$sort} {$direction}, v.id_palet DESC
            LIMIT {$limit} OFFSET {$offset}", $params);
    }

    public function total(array $filters): int
    {
        [$where, $params] = $this->conditions($filters);
        $rows = $this->all("SELECT COUNT(*) AS cnt FROM n_v_pallet_invoicing v WHERE 1=1 {$where}", $params);
        return (int) ($rows[0]['cnt'] ?? 0);
    }

    /**
     * Liczniki kafelków : status i anomalia są pomijane, żeby kafelki pokazywały cały zakres
     * (wyszukiwanie, daty i klient nadal obowiązują).
     * @return array<string, int>
     */
    public function counts(array $filters): array
    {
        $scope = $filters;
        // « all » i pusty kod, a nie unset : conditions() bez klucza wraca do domyślnego « anomaly ».
        $scope['status'] = 'all';
        $scope['anomaly'] = '';
        [$where, $params] = $this->conditions($scope);

        $row = ($this->all("SELECT
                COUNT(*) AS all_count,
                SUM(v.has_anomaly = 1) AS anomaly_count,
                SUM(v.invoice_status = 'DUPLICATE_INVOICE') AS duplicate_count,
                SUM(v.invoice_status = 'NOT_INVOICED') AS not_invoiced_count,
                SUM(FIND_IN_SET('CUSTOMER_MISMATCH', v.anomalies) > 0) AS customer_mismatch_count,
                SUM(FIND_IN_SET('SHIPPED_NOT_INVOICED', v.anomalies) > 0) AS shipped_not_invoiced_count,
                SUM(CASE WHEN v.invoice_status = 'DUPLICATE_INVOICE' THEN v.invoiced_value_net ELSE 0 END) AS duplicate_value
            FROM n_v_pallet_invoicing v WHERE 1=1 {$where}", $params) ?: [[]])[0];

        return [
            'all' => (int) ($row['all_count'] ?? 0),
            'anomaly' => (int) ($row['anomaly_count'] ?? 0),
            'duplicate_invoice' => (int) ($row['duplicate_count'] ?? 0),
            'not_invoiced' => (int) ($row['not_invoiced_count'] ?? 0),
            'customer_mismatch' => (int) ($row['customer_mismatch_count'] ?? 0),
            'shipped_not_invoiced' => (int) ($row['shipped_not_invoiced_count'] ?? 0),
            'duplicate_value' => (float) ($row['duplicate_value'] ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    public function pallet(int $idPalet): array
    {
        $rows = $this->all('SELECT v.* FROM n_v_pallet_invoicing v WHERE v.id_palet = :id_palet', ['id_palet' => $idPalet]);
        return $rows[0] ?? [];
    }

    /** Faktury WDT powiązane z paletą, jedna linia na dokument. @return list<array<string, mixed>> */
    public function invoiceLinks(int $idPalet): array
    {
        return $this->all('SELECT l.* FROM n_v_pallet_invoice_link l WHERE l.id_palet = :id_palet
            ORDER BY l.established_date, l.id_document_wdt', ['id_palet' => $idPalet]);
    }

    /**
     * Raport roczny klienta : palety dostarczone albo zafakturowane temu klientowi w danym roku.
     * Rok liczy się od daty dostawy, a gdy palety nie ma w dostawach — od daty faktury.
     * @return list<array<string, mixed>>
     */
    public function customerYear(int $idCustomer, int $year): array
    {
        return $this->all("SELECT v.* FROM n_v_pallet_invoicing v
            WHERE YEAR(COALESCE(v.last_delivery_date, v.last_invoiced_date)) = :year
              AND (FIND_IN_SET(:customer_id_pallet, REPLACE(v.pallet_customer_ids, ' ', '')) > 0
                OR FIND_IN_SET(:customer_id_invoiced, REPLACE(v.invoiced_customer_ids, ' ', '')) > 0)
            ORDER BY COALESCE(v.last_delivery_date, v.last_invoiced_date), v.id_palet", [
            'year' => $year,
            'customer_id_pallet' => $idCustomer,
            'customer_id_invoiced' => $idCustomer,
        ]);
    }

    /** Faktury WDT kilku palet naraz (sekcja duplikatów raportu). @return list<array<string, mixed>> */
    public function invoiceLinksFor(array $idPalets): array
    {
        $ids = array_values(array_unique(array_map('intval', $idPalets)));
        if ($ids === []) return [];
        $in = implode(', ', $ids); // same liczby całkowite
        return $this->all("SELECT l.* FROM n_v_pallet_invoice_link l WHERE l.id_palet IN ({$in})
            ORDER BY l.id_palet, l.established_date, l.id_document_wdt");
    }

    /** Lata, w których klient ma palety — lista wyboru raportu. @return list<int> */
    public function customerYears(int $idCustomer): array
    {
        $rows = $this->all("SELECT DISTINCT YEAR(COALESCE(v.last_delivery_date, v.last_invoiced_date)) AS y
            FROM n_v_pallet_invoicing v
            WHERE (FIND_IN_SET(:customer_id_pallet, REPLACE(v.pallet_customer_ids, ' ', '')) > 0
                OR FIND_IN_SET(:customer_id_invoiced, REPLACE(v.invoiced_customer_ids, ' ', '')) > 0)
              AND COALESCE(v.last_delivery_date, v.last_invoiced_date) IS NOT NULL
            ORDER BY y DESC", ['customer_id_pallet' => $idCustomer, 'customer_id_invoiced' => $idCustomer]);
        return array_map(static fn(array $r) => (int) $r['y'], $rows);
    }

    /** @return array{0:string, 1:array<string, mixed>} */
    private function conditions(array $filters): array
    {
        $where = '';
        $params = [];

        $status = (string) ($filters['status'] ?? 'anomaly');
        if ($status === 'anomaly') {
            $where .= ' AND v.has_anomaly = 1';
        } elseif (in_array($status, self::STATUSES, true)) {
            $where .= ' AND v.invoice_status = :status';
            $params['status'] = $status;
        }

        $anomaly = (string) ($filters['anomaly'] ?? '');
        if (in_array($anomaly, self::ANOMALY_CODES, true)) {
            $where .= ' AND FIND_IN_SET(:anomaly, v.anomalies) > 0';
            $params['anomaly'] = $anomaly;
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $where .= ' AND (CAST(v.id_palet AS CHAR) = :search_exact
                OR v.invoice_doc_nums LIKE :search_docs
                OR v.pallet_customer_names LIKE :search_pallet_customer
                OR v.invoiced_customer_names LIKE :search_invoiced_customer)';
            $params['search_exact'] = $search;
            $params['search_docs'] = '%' . $search . '%';
            $params['search_pallet_customer'] = '%' . $search . '%';
            $params['search_invoiced_customer'] = '%' . $search . '%';
        }

        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if ($dateFrom !== '') {
            $where .= ' AND COALESCE(v.last_delivery_date, v.last_invoiced_date) >= :date_from';
            $params['date_from'] = $dateFrom;
        }

        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateTo !== '') {
            $where .= ' AND COALESCE(v.first_delivery_date, v.first_invoiced_date) <= :date_to';
            $params['date_to'] = $dateTo;
        }

        $customerId = (int) ($filters['id_customer'] ?? 0);
        if ($customerId > 0) {
            $where .= " AND (FIND_IN_SET(:customer_id_pallet, REPLACE(v.pallet_customer_ids, ' ', '')) > 0
                OR FIND_IN_SET(:customer_id_invoiced, REPLACE(v.invoiced_customer_ids, ' ', '')) > 0)";
            $params['customer_id_pallet'] = $customerId;
            $params['customer_id_invoiced'] = $customerId;
        }

        return [$where, $params];
    }
}
