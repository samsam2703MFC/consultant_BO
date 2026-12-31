<?php
namespace App\Repositories\Document\Proforma;

use App\Core\Helpers\BaseRepository;
use App\Domain\Payments\ProformaBalance;

/**
 * User class
 */
class ProformaRepository extends BaseRepository
{

    protected string $table = 'document_proforma';
    protected $allowedColumns = [
        'doc_num',
        'id_customer',
        'consignor_name',
        'consignor_address_1',
        'consignor_address_2',
        'consignor_nip',
        'consignee_name',
        'consignee_address_1',
        'consignee_address_2',
        'consignee_nip',
        'consignor_bank',
        'consignor_swift',
        'established_date',
        'status',
        'uuid',
        'is_sent_to_client',
        'sent_to_client_at',
        'send_method',
        'is_sent_to_franchise',
        'received_by_franchise_at',
        's3_bucket',
        's3_key',
        'checksum_sha256',
        'size_bytes',
        'uploaded_at',
        'notified_at'
    ];
    protected $fetchAllowedColumns = [
        'id',
        'doc_num',
        'id_customer',
        'consignor_name',
        'consignor_address_1',
        'consignor_address_2',
        'consignor_nip',
        'consignee_name',
        'consignee_address_1',
        'consignee_address_2',
        'consignee_nip',
        'consignor_bank',
        'consignor_swift',
        'established_date',
        'create_timestamp',
        'status',
        'uuid',
        'is_sent_to_client',
        'sent_to_client_at',
        'send_method',
        'is_sent_to_franchise',
        'received_by_franchise_at',
        's3_bucket',
        's3_key',
        'checksum_sha256',
        'size_bytes',
        'uploaded_at',
        'notified_at'
    ];

    public $errors = [];

    /** Proforma wysłana klientowi (pierwsza wysyłka zostaje zapisana). */
    public function markSentToClient(int $id, string $method): void
    {
        $this->query("UPDATE document_proforma SET is_sent_to_client = 1, sent_to_client_at = COALESCE(sent_to_client_at, NOW()), send_method = :m WHERE id = :id", ['m' => $method, 'id' => $id]);
    }

    /**
     * Proforma bez dostawy : jej zamówienie zarchiwizowano bez wysłania (status 5 bez WDT), a żadne inne jej nie używa, albo
     * zamówienie usunięto (dziennik). Nie ma za co płacić : poza przypomnieniami i Płynnością. Alias dp = document_proforma.
     */
    public const CANCELLED_ORDER_SQL = "((EXISTS (SELECT 1 FROM customer_order oc WHERE oc.id_proforma = dp.id AND oc.status = 5 AND oc.id_wdt IS NULL)
            AND NOT EXISTS (SELECT 1 FROM customer_order oo WHERE oo.id_proforma = dp.id AND NOT (oo.status = 5 AND oo.id_wdt IS NULL)))
        OR dp.id IN (SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(l.changed_fields, '$.snapshot.id_proforma')) AS UNSIGNED)
            FROM customer_order_changelog l WHERE l.action_type = 'delete' AND l.changed_fields IS NOT NULL))";

    /**
     * Nieopłacone proformy do przypomnienia : bez gratisów (suma 0) i bez zamówień, które nie zostały wysłane.
     * total_price_net = kwota dokumentu, paid_amount = zapisane wpłaty (Płatności dnia), balance = reszta do zapłaty
     * (ProformaBalance), payment_termin = termin klienta (null = parametr).
     */
    public function getUnpaidForReminder(): array
    {
        $rows = $this->query(
            "SELECT dp.id, dp.doc_num, dp.established_date, dp.id_customer, c.company, c.payment_termin,
                    COALESCE(SUM(dpp.total_price_net), 0) AS total_price_net, " . ProformaBalance::paidSql('dp.id') . " AS paid_amount
             FROM document_proforma dp
             INNER JOIN customer c ON c.id = dp.id_customer
             LEFT JOIN document_proforma_product dpp ON dpp.id_proforma = dp.id
             WHERE LOWER(COALESCE(dp.status, 'issued')) NOT IN ('paid', 'cancelled', 'archived') AND NOT " . self::CANCELLED_ORDER_SQL . "
             GROUP BY dp.id, dp.doc_num, dp.established_date, dp.id_customer, c.company, c.payment_termin
             HAVING total_price_net > 0
             ORDER BY dp.established_date DESC, dp.id DESC"
        ) ?: [];
        foreach ($rows as &$row) {
            $b = ProformaBalance::of((float) $row['total_price_net'], (float) $row['paid_amount']);
            $row['paid_amount'] = $b['paid'];
            $row['balance'] = $b['balance'];
        }
        unset($row);
        return $rows;
    }


    public function getFromApi($data)
    {
        $options = array(
            'http'=>array(
                'method'=>"GET",
                'header'=>["auth: cHJvZHVjdGlvbjoxMjM=",
                    "User-Type: Production"]
            )
        );
        $context=stream_context_create($options);

        //$api_url = "https://franchiseatelier.com/FAPI/public/Proforma/getProformaPDFString/{$data['id_proforma']}";
        $api_url = APIPREFIXE."Proforma/getProformaPDFString/{$data['id_proforma']}";

        return file_get_contents($api_url,false, $context);
    }

//    public function getProformaNum()
//    {
//        $options = array(
//            'http'=>array(
//                'method'=>"GET",
//                'header'=>["auth: cHJvZHVjdGlvbjoxMjM=",
//                    "User-Type: Production"]
//            )
//        );
//        $context=stream_context_create($options);
//
//        //$api_url = "https://franchiseatelier.com/FAPI/public/Proforma/getProformaPDFString/{$data['id_proforma']}";
//        $api_url = APIPREFIXE."Proforma/getNextProformaNum";
//
//        $json_data = file_get_contents($api_url,false,$context);
//        return json_decode(json_encode(json_decode($json_data)), true);
//    }

    /**
     * Następny numer proformy z dnia (FP-00012/31/12/2026). Wiersz dnia w n_proforma_day_counter jest zablokowany do końca
     * transakcji : dwie proformy wystawiane jednocześnie nie dostaną tego samego numeru. Wywołać w transakcji zapisu.
     * CAST : MySQL 8 porównuje w GREATEST liczbę z parametrem jak tekst (9 > 10).
     */
    public function nextNumber(?string $day = null): string
    {
        $day ??= date('Y-m-d');
        $suffix = date('/d/m/Y', strtotime($day));
        $st = $this->db->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING(doc_num, 4, LENGTH(doc_num) - 14) AS UNSIGNED)), 0)
            FROM document_proforma WHERE doc_num LIKE ?");
        $st->execute(['FP-%' . $suffix]);
        $last = (int) $st->fetchColumn();
        $this->db->prepare('INSERT INTO n_proforma_day_counter (day, last_num) VALUES (?, ? + 1)
            ON DUPLICATE KEY UPDATE last_num = GREATEST(last_num, CAST(? AS UNSIGNED)) + 1')->execute([$day, $last, $last]);
        $st = $this->db->prepare('SELECT last_num FROM n_proforma_day_counter WHERE day = ? FOR UPDATE');
        $st->execute([$day]);
        return 'FP-' . str_pad((string) (int) $st->fetchColumn(), 5, '0', STR_PAD_LEFT) . $suffix;
    }

    /** Proforma do odczytu z blokadą (wpłata i anulowanie nie mijają się) ; [] gdy nie istnieje. */
    public function lockById(int $id): array
    {
        $st = $this->db->prepare('SELECT * FROM document_proforma WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        return $st->fetch(\PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Wpłata zapisana w Płatnościach dnia (cofnięte się nie liczą) albo zatwierdzone potwierdzenie wpłaty, które nie ma wpłaty
     * w Płatnościach dnia.
     */
    public function hasRecordedPayment(int $id): bool
    {
        $st = $this->db->prepare("SELECT EXISTS (SELECT 1 FROM n_proforma_payment WHERE id_proforma = ? AND cancelled_at IS NULL)
            OR (NOT EXISTS (SELECT 1 FROM n_proforma_payment WHERE id_proforma = ?)
                AND EXISTS (SELECT 1 FROM n_payment_proof_proforma l JOIN n_payment_proof pr ON pr.id = l.id_proof WHERE l.id_proforma = ? AND pr.status <> 'rejected'))");
        $st->execute([$id, $id, $id]);
        return (bool) $st->fetchColumn();
    }

    public function getSavedProformaData($data)
    {
        $res_arr = [];

        $sql = "SELECT * FROM document_proforma WHERE id = :id_saved_proforma";
        $res = $this->query($sql, $data);

        $res_arr['proforma_data'] = (count($res) > 0) ? $res[0] : $res;

        $sql = "SELECT * FROM document_proforma_product WHERE id_proforma = :id_saved_proforma";
        $res_arr['proforma_product_data'] = $this->query($sql, $data);

        return $res_arr;
    }

    public function deleteProforma($data)
    {
        $sql = "DELETE FROM document_proforma WHERE id = :id_saved_proforma";
        $this->query($sql, $data);

        $sql = "DELETE FROM document_proforma_product WHERE id_proforma = :id_saved_proforma";
        $this->query($sql, $data);

        $customerOrderModel = new CustomerOrderModel();
        $customerOrderModel->update($data['id_order'], ["id_proforma" => null]);
    }

    public function genProformaPDF($data)
    {

    }

    public function getGenerated()
    {
        $sql = "SELECT 
            doc.id AS id_proforma,
            doc.doc_num,
            co.id as id_order,
            cust.company,
            doc.id_customer,
            co.expected_shipping_date,
            co.id_franchisee_collector,
            doc.status AS proforma_status
            FROM document_proforma doc
            INNER JOIN customer cust
                ON doc.id_customer = cust.id
            LEFT JOIN customer_order co
                ON co.id_proforma = doc.id
            ORDER BY doc.create_timestamp DESC";
        return $this->query($sql);
    }

    /** Sklep potwierdził odbiór : data i znacznik wysyłki. Status (opłacona, anulowana…) się nie zmienia. */
    public function markNotified(string $uuid): bool
    {
        return $this->update($uuid, ['notified_at' => date('Y-m-d H:i:s'), 'is_sent_to_franchise' => 1], 'uuid');
    }

    /** Planowana data wysyłki zamówienia proformy (data dostawy na wydruku) ; null, gdy brak zamówienia. */
    public function expectedShippingDate(int $id): ?string
    {
        $rows = $this->query("SELECT DATE(expected_shipping_date) AS d FROM customer_order WHERE id_proforma = :id AND expected_shipping_date IS NOT NULL LIMIT 1", ['id' => $id]);
        return !empty($rows[0]['d']) ? (string) $rows[0]['d'] : null;
    }
}
