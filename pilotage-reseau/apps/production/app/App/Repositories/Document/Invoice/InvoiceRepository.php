<?php

namespace App\Repositories\Document\Invoice;

use App\Core\Helpers\BaseRepository;
use App\Exceptions\CustomException;
use PDO;


/**
 * Categort model class
 */
class InvoiceRepository extends BaseRepository
{

    protected string $table = 'document_invoice';

    protected $allowedColumns = [
        'id',
        'doc_num',
        'id_customer',
        'consignor_name',
        'consignor_address_1',
        'consignor_address_2',
        'consignor_nip',
        'consignor_bank',
        'consignor_swift',
        'consignee_name',
        'consignee_address_1',
        'consignee_address_2',
        'consignee_nip',
        'invoiced_date',
        'create_timestamp'
    ];

    /**
     * Następny numer faktury roku : najwyższy numer + 1, nigdy liczba dokumentów (po usunięciu dokumentu dawała numer
     * już użyty). Wołać tylko pod withNumberLock.
     */
    public function getInvoiceNumer(int $year): string
    {
        $stmt = $this->db->prepare("SELECT MAX(CAST(SUBSTRING(doc_num, 5, CHAR_LENGTH(doc_num) - 9) AS UNSIGNED))
                FROM document_invoice WHERE doc_num LIKE CONCAT('FAC-%/', ?)");
        $stmt->execute([(string) $year]);
        return sprintf('FAC-%05d/%d', (int) $stmt->fetchColumn() + 1, $year);
    }

    /** Numeracja i zapis faktury : jedna naraz. Blokada przed transakcją i do końca zapisu. */
    public function withNumberLock(callable $operation)
    {
        $name = 'sales_invoice:' . $this->db->query('SELECT DATABASE()')->fetchColumn();
        $lock = $this->db->prepare('SELECT GET_LOCK(?, 10)');
        $lock->execute([$name]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new CustomException('Inna faktura jest właśnie zapisywana. Spróbuj ponownie za chwilę.', 'errors', 409);
        }
        try {
            return $operation();
        } finally {
            $this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([$name]);
        }
    }

    /**
     * Faktura tego klienta z tymi samymi liniami zapisana w ostatnich minutach (podwójne kliknięcie, odświeżona strona).
     * @param array<int, array{quantity: int, single_price: string, tax_perc: int}> $lines produkt => linia
     */
    public function recentTwin(int $clientId, array $lines, int $minutes = 10): ?string
    {
        $stmt = $this->db->prepare('SELECT id, doc_num FROM document_invoice WHERE id_customer = ? AND create_timestamp >= NOW() - INTERVAL ? MINUTE ORDER BY id DESC');
        $stmt->execute([$clientId, $minutes]);
        $own = $this->db->prepare('SELECT id_product, quantity, single_price, tva_perc FROM document_invoice_product WHERE id_document_invoice = ?');
        $key = fn($id, $q, $p, $v) => (int) $id . '|' . (int) $q . '|' . number_format((float) $p, 2, '.', '') . '|' . (int) $v;
        $wanted = [];
        foreach ($lines as $id => $l) $wanted[] = $key($id, $l['quantity'], $l['single_price'], $l['tax_perc']);
        sort($wanted);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $doc) {
            $own->execute([$doc['id']]);
            $have = array_map(fn($l) => $key($l['id_product'], $l['quantity'], $l['single_price'], $l['tva_perc']), $own->fetchAll(PDO::FETCH_ASSOC));
            sort($have);
            if ($have === $wanted) return $doc['doc_num'];
        }
        return null;
    }

    public function getExisted()
    {
        $sql = "SELECT 
                       di.id,
                       di.doc_num,
                       cust.company, 
                       di.create_timestamp 
                FROM document_invoice di
                INNER JOIN customer cust on di.id_customer = cust.id 
                ORDER BY di.create_timestamp DESC";
        return $this->query($sql);
    }


}