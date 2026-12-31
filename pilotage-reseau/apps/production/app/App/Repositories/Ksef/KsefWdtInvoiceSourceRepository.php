<?php

namespace App\Repositories\Ksef;

use App\Core\Helpers\BaseRepository;

/** Dane WDT zapisane przy wystawieniu (document_wdt, document_wdt_product) i ich odczyt na nowo z karty klienta przed ponowną wysyłką. */
final class KsefWdtInvoiceSourceRepository extends BaseRepository
{
    protected string $table = 'document_wdt';

    public function getForShipment(int $shipmentId): array
    {
        $rows = $this->query(
            'SELECT sl.id AS shipment_id, wdt.*
             FROM shipment_log sl
             INNER JOIN document_wdt wdt ON wdt.id = sl.id_wdt
             WHERE sl.id = :shipment_id
             LIMIT 1',
            ['shipment_id' => $shipmentId]
        );
        return is_array($rows) && isset($rows[0]) ? $rows[0] : [];
    }

    /** @return list<array<string,mixed>> */
    public function getLines(int $wdtId): array
    {
        $rows = $this->query(
            'SELECT id, id_product, name, code, quantity, price_carton, total_net, total_tva, price_brut, tva_perc, ppc, price_per_piece
             FROM document_wdt_product
             WHERE id_document_wdt = :wdt_id
             ORDER BY id ASC',
            ['wdt_id' => $wdtId]
        );
        return is_array($rows) ? $rows : [];
    }

    /**
     * Nagłówek WDT według dzisiejszej karty klienta i danych firmy — te same pola co przy wystawieniu (ShippingService).
     * Puste pole karty nie kasuje danych dokumentu ; numer, daty i pozycje bez zmian. Zwraca tylko pola, które się różnią.
     * @param array<string,mixed> $invoice @return array<string,string>
     */
    public function headerChanges(array $invoice): array
    {
        $c = $this->query('SELECT company, fac_street, fac_street_num, fac_zip, fac_town, fac_country, tax_number FROM customer WHERE id = :id', ['id' => (int) $invoice['id_customer']]);
        $f = $this->query('SELECT wdt_company_name, wdt_company_address_1, wdt_company_address_2, wdt_company_nip, wdt_company_bank_1, wdt_company_swift FROM erp_company_data WHERE id = 1');
        $c = is_array($c) ? ($c[0] ?? []) : [];
        $f = is_array($f) ? ($f[0] ?? []) : [];
        $v = static fn(array $row, string $k): string => trim((string) ($row[$k] ?? ''));
        $header = [
            'consignor_name' => $v($f, 'wdt_company_name'), 'consignor_address_1' => $v($f, 'wdt_company_address_1'), 'consignor_address_2' => $v($f, 'wdt_company_address_2'),
            'consignor_nip' => $v($f, 'wdt_company_nip'), 'consignor_bank' => $v($f, 'wdt_company_bank_1'), 'consignor_swift' => $v($f, 'wdt_company_swift'),
            'consignee_name' => $v($c, 'company'), 'consignee_nip' => $v($c, 'tax_number'),
            'consignee_address_1' => $v($c, 'fac_street') === '' ? '' : $v($c, 'fac_street') . ', ' . $v($c, 'fac_street_num'),
            'consignee_address_2' => $v($c, 'fac_town') === '' ? '' : $v($c, 'fac_zip') . ' ' . $v($c, 'fac_town') . ', ' . $v($c, 'fac_country'),
        ];
        return array_filter($header, static fn(string $value, string $k): bool => $value !== '' && $value !== trim((string) ($invoice[$k] ?? '')), ARRAY_FILTER_USE_BOTH);
    }

    /** @param array<string,string> $changes wynik headerChanges */
    public function updateHeader(int $wdtId, array $changes): void
    {
        if (!$changes) return;
        $this->db->prepare('UPDATE document_wdt SET ' . implode(', ', array_map(static fn(string $c): string => "`{$c}` = ?", array_keys($changes))) . ' WHERE id = ?')
            ->execute([...array_values($changes), $wdtId]);
    }
}
