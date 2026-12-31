<?php
namespace App\Repositories\Document\Wdt;

use App\Core\Helpers\BaseRepository;

/**
 * ShipmentLogModel class
 */
class WDTRepository extends BaseRepository
{
    protected string $table = 'document_wdt';

    protected $allowedColumns = [
        'doc_num', 
        'id_customer',
        'consignor_name',
        'consignor_address_1',
        'consignor_address_2',
        'consignor_nip', 
        'consignor_bank',
        'consignor_swift',
        'established_date', 
        'consignee_name', 
        'consignee_address_1',
        'consignee_address_2',
        'consignee_nip',
        'invoiced_date',
        'shipping_date',
        'total_weight',
        'palette_nums',
        'total_net',
        'total',
        'currency',
    ];

    public function getDataForFranchiseeInput($id_wdt)
    {
        $res_data = [];

        $sql = "SELECT 
                       1 as id_supplier, 
                       customer.franchisee_id as id_franchisee,
                       document_wdt.doc_num as invoice_num, 
                       document_wdt.established_date as invoice_date
                FROM document_wdt 
                    INNER JOIN customer 
                        ON document_wdt.id_customer = customer.id 
                WHERE document_wdt.id = :id_wdt";
        $res = $this->query($sql, ['id_wdt' => $id_wdt]);

        if(!$res) return false;

        $res_data['other_data'] = $res[0];

        $sql = "SELECT id_product, name as product_name, quantity, price_carton as single_price FROM document_wdt_product WHERE id_document_wdt = :id_wdt";
        $res = $this->query($sql, ['id_wdt' => $id_wdt]);

        if(!$res) return false;

        $res_data['product_data'] = $res;

        return $res_data;

    }

    /**
     * Numer WDT : rok i tydzień ISO daty wysyłki + numer klienta (« 202651123 »). Zajęty (druga wysyłka tygodnia, stary
     * dokument) → « 202651123/2 », « /3 »… Wołać w ShipmentRequestRepository::numbering, w transakcji tworzenia ; potem
     * reserveNumber.
     */
    public function nextNumber(int $customerId, string $shippingDate): string
    {
        $base = (new \DateTimeImmutable($shippingDate))->format('oW') . $customerId;
        $st = $this->db->prepare("SELECT doc_num FROM document_wdt WHERE id_customer = ? AND (doc_num = ? OR doc_num LIKE ?)
            UNION SELECT doc_num FROM n_wdt_number WHERE doc_num = ? OR doc_num LIKE ?");
        $st->execute([$customerId, $base, $base . '/%', $base, $base . '/%']);
        $taken = array_flip($st->fetchAll(\PDO::FETCH_COLUMN));
        if (!isset($taken[$base])) return $base;
        for ($n = 2; isset($taken[$base . '/' . $n]); $n++);
        return $base . '/' . $n;
    }

    /** Numer użyty raz na zawsze (klucz n_wdt_number) ; powtórka zatrzymuje całą transakcję. */
    public function reserveNumber(string $number, int $idWdt): void
    {
        $this->db->prepare('INSERT INTO n_wdt_number (doc_num, id_document_wdt) VALUES (?, ?)')->execute([$number, $idWdt]);
    }

    public function insertSelectForStandardShipping($data)
    {
        $sql = "INSERT INTO `document_wdt`(
                          `doc_num`,
                          `id_customer`, 
                          `consignor_name`,
                          `consignor_address_1`,
                          `consignor_address_2`,
                          `consignor_nip`,
                          `consignor_bank`, 
                          `consignor_swift`, 
                          `established_date`, 
                          `consignee_name`,
                          `consignee_address_1`, 
                          `consignee_address_2`, 
                          `consignee_nip`,
                          `invoiced_date`,
                          `shipping_date`,
                          `total_weight`,
                          `palette_nums`,
                          `total_net`) 
                     SELECT 
                            :doc_num,
                        	:id_customer,
                        	:consignor_name, 
                            :consignor_address_1, 
                            :consignor_address_2, 
                            :consignor_nip, 
                            :consignor_bank, 
                            :consignor_swift, 
                            :established_date, 
                            :consignee_name, 
                            :consignee_address_1, 
                            :consignee_address_2, 
                            :consignee_nip,
                            :invoiced_date,
                            :shipping_date,
                            SUM(dwp.weight_total),
                            :palette_nums,
                            :total_net
                            FROM document_wz_product dwp
                            WHERE dwp.id_document_wz = :id_document_wz";
        return $this->customInsert($sql, $data);
    }
}
