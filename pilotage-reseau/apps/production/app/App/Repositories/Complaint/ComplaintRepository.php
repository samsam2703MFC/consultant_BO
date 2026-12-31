<?php

namespace App\Repositories\Complaint;

use App\Domain\Client\Order\OpenOrders;
use App\Core\Helpers\BaseRepository;

/**
 * ShipmentLogModel class
 */
class ComplaintRepository extends BaseRepository
{

    protected string $table = 'complaint';

    protected $allowedColumns = [
        'complaint_uuid',
        'complaint_key',
        'complaint_type',
        'complaint_reason',
        'requested_action',
        'compensation_method',
        'id_customer',
        'id_order',
        'invoice_num',
        'id_product',
        'client_comment',
        'product_quantity',
        'accepted_quantity',
        'single_purchase_price',
        'acceptance_status',
        'production_response',
        'closed_on',
        'accepted_at', // date réelle de l'acceptation (migration 285)
        'notified_at',
        'reported_at',
        // Réclamation de livraison par palette (migration 282).
        'delivery_shipment_key',
        'delivery_pallet_id',
        'delivery_withdrawn_at'
    ];

    /** Pallet : numéro de palette du WDT (comme InTransitPusher) ou « loose » (livraison sur facture, sans palette). */
    public const DELIVERY_PALLET_PATTERN = '/^(loose|[1-9][0-9]{0,63})$/D';

    /**
     * Verrou d'une réclamation pour une décision ou une palette retrouvée (repris de ProductionApp) : les écritures
     * concurrentes (décision, import répété après une réponse perdue) passent l'une après l'autre.
     */
    public function lockForDecision(int $id): array
    {
        if (!$this->db->inTransaction()) {
            throw new \LogicException('COMPLAINT_DECISION_TRANSACTION_REQUIRED');
        }
        $stmt = $this->db->prepare('SELECT * FROM complaint WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Livraison d'une réclamation de palette, lue dans nos données : franchise_shipment (280), boutique, client de la
     * commande tête, numéro du document (WDT ou facture). Les erreurs SQL remontent (l'import n'est pas confirmé).
     */
    public function deliveryShipment(string $shipmentKey): array
    {
        $stmt = $this->db->prepare('SELECT f.shipment_key, f.id_wdt, f.id_invoice, f.id_lead_order, f.shop_uid,
                lo.id_customer AS lead_customer, w.doc_num AS wdt_doc_num, i.doc_num AS invoice_doc_num
            FROM franchise_shipment f
            LEFT JOIN customer_order lo ON lo.id = f.id_lead_order
            LEFT JOIN document_wdt w ON w.id = f.id_wdt
            LEFT JOIN document_invoice i ON i.id = f.id_invoice
            WHERE f.shipment_key = ?');
        $stmt->execute([$shipmentKey]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
    }

    /** La palette figure-t-elle sur une ligne du WDT (document_wdt_product.id_palette) ? */
    public function palletOnWdt(int $wdtId, string $palletId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM document_wdt_product WHERE id_document_wdt = ? AND id_palette = ? LIMIT 1');
        $stmt->execute([$wdtId, $palletId]);
        return (bool) $stmt->fetchColumn();
    }

    /** Clé de livraison d'une commande (customer_order.shipment_key), pour rattacher la réclamation. */
    public function orderShipmentKey(int $orderId): ?string
    {
        $stmt = $this->db->prepare('SELECT shipment_key FROM customer_order WHERE id = ?');
        $stmt->execute([$orderId]);
        $key = $stmt->fetchColumn();
        return $key === false || $key === null ? null : (string) $key;
    }

    /**
     * Réclamations de livraison des livraisons données (archive : à côté des palettes), par clé de livraison.
     * @param list<string> $shipmentKeys
     * @return array<string, list<array>>
     */
    public function deliveryClaims(array $shipmentKeys): array
    {
        $keys = array_values(array_unique(array_filter(array_map('strval', $shipmentKeys), static fn($k) => preg_match('/^[1-9][0-9]{0,63}$/D', $k))));
        if (!$keys) return [];
        $in = implode(',', array_fill(0, count($keys), '?'));
        $stmt = $this->db->prepare("SELECT id, complaint_key, complaint_reason, COALESCE(acceptance_status, 'NEW') AS acceptance_status,
                delivery_shipment_key, delivery_pallet_id, delivery_withdrawn_at, reported_at
            FROM complaint WHERE delivery_shipment_key IN ($in) ORDER BY delivery_shipment_key, delivery_pallet_id, id");
        $stmt->execute($keys);
        $out = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $out[(string) $row['delivery_shipment_key']][] = $row;
        }
        return $out;
    }


//getPendingById
    public function getById($id)
    {
        $sql = "SELECT 
                cpp.id,
                cust.company,
                cpp.id_customer,
                cpp.id_final_product,
                fp.name as product_name,
                cpp.pending_product_qty,
                fp.ppc,
                GREATEST(1, ROUND(cpp.pending_product_qty/fp.ppc)) as expected_carton_qty
                FROM complaint_product_pending cpp
                INNER JOIN final_product fp
                    ON cpp.id_final_product = fp.id
                INNER JOIN customer cust
                    ON cpp.id_customer = cust.id
                WHERE cpp.id = :id
                ORDER BY cust.company, fp.name";
        $res = $this->query($sql, ['id' => $id]);
        if (!$res) return [];

        return $res[0];
    }

    public function validateInsert($data)
    {
        $this->errors = [];

        if ($data['single_purchase_price'] == 0) {
            $this->errors['single_purchase_price'] = "Ustal prawidłową cenę zakupu";
        }

        if ($data['product_quantity'] == 0) {
            $this->errors['product_quantity'] = "Wprowadź prawidłową ilość";
        }


        if (empty($this->errors)) {
            return true;
        }

        return false;
    }

    /** Najbliższy dzień wysyłki otwartego zamówienia każdego klienta (do odpowiedzi „Expédition le …”). */
    public function getNextShippingDates(): array
    {
        $rows = $this->query(
            "SELECT id_customer, MIN(expected_shipping_date) AS day
             FROM customer_order
             WHERE " . OpenOrders::sql('customer_order') . " AND expected_shipping_date >= CURDATE()
             GROUP BY id_customer"
        ) ?: [];
        return array_column($rows, 'day', 'id_customer');
    }

    /** [363] Une réclamation pour la fenêtre de détail : client, produit, facture WDT, pièces par carton. */
    public function detailRow(int $id): ?array
    {
        return $this->query(
            "SELECT c.id, c.complaint_type, c.complaint_reason, c.requested_action, c.compensation_method, c.invoice_num, c.id_product,
                    c.product_quantity, c.accepted_quantity, c.client_comment, c.single_purchase_price, COALESCE(c.acceptance_status, 'NEW') AS status,
                    c.reported_at, c.acceptance_timestamp, " . self::decidedAtSql('c') . " AS decided_at, c.production_response, cust.company AS customer, p.name AS product,
                    c.delivery_shipment_key, c.delivery_pallet_id, c.delivery_withdrawn_at,
                    wdt.id AS wdt_id, wdt.established_date AS invoice_date, " . self::ppcSql('c') . " AS ppc,
                    (SELECT CONCAT(DATE_FORMAT(s.seen_at, '%d.%m.%Y %H:%i'), ' · ', COALESCE(g.name_pl, ''), ' · ', COALESCE(TRIM(CONCAT(pe.name, ' ', pe.surname)), ''))
                       FROM n_complaint_seen s LEFT JOIN n_prod_group g ON g.id = s.id_group LEFT JOIN n_prod_employee e ON e.id = s.id_employee
                       LEFT JOIN production_employee pe ON pe.id = e.id_production_employee WHERE s.id_complaint = c.id ORDER BY s.seen_at LIMIT 1) AS seen_label
             FROM complaint c
             LEFT JOIN customer cust ON cust.id = c.id_customer
             LEFT JOIN final_product p ON p.id = c.id_product
             LEFT JOIN document_wdt wdt ON wdt.doc_num = c.invoice_num
             WHERE c.id = :id",
            ['id' => $id]
        )[0] ?? null;
    }

    /** [363] Ce qui a été envoyé : lignes de ce produit sur la facture WDT de la réclamation (cartons, pièces par carton, prix). */
    public function shippedLines(int $wdtId, int $productId): array
    {
        return $this->query(
            'SELECT quantity, ppc, price_carton, total_net FROM document_wdt_product WHERE id_document_wdt = :w AND id_product = :p ORDER BY id',
            ['w' => $wdtId, 'p' => $productId]
        ) ?: [];
    }

    /**
     * [362] Pièces par carton d'une réclamation (SQL) : celles de la ligne de facture WDT, sinon de la fiche produit, sinon 1.
     * $a : alias (ou nom) de la table complaint dans la requête.
     */
    public static function ppcSql(string $a): string
    {
        return "COALESCE(
                    NULLIF((SELECT dwp.ppc FROM document_wdt_product dwp JOIN document_wdt dw ON dw.id = dwp.id_document_wdt
                             WHERE dw.doc_num = {$a}.invoice_num AND dwp.id_product = {$a}.id_product ORDER BY dwp.id LIMIT 1), 0),
                    NULLIF((SELECT fpp.ppc FROM final_product fpp WHERE fpp.id = {$a}.id_product), 0), 1)";
    }

    /**
     * Date de la décision (SQL) : accepted_at pour une réclamation acceptée (migration 285), closed_on pour un refus, sinon
     * NULL. Acceptée avant la migration 285 : NULL, date inconnue — acceptance_timestamp est la date d'arrivée dans l'ERP.
     */
    public static function decidedAtSql(string $a): string
    {
        return "CASE {$a}.acceptance_status WHEN 'ACCEPTED' THEN {$a}.accepted_at WHEN 'REJECTED' THEN {$a}.closed_on END";
    }

    /**
     * [362] Valeur d'une réclamation (SQL) : la quantité est en pièces (szt.), single_purchase_price est le prix du CARTON
     * de la ligne WDT → cartons entamés (pièces ÷ pièces par carton, arrondi au carton supérieur) × prix du carton.
     * Ex. 7 pièces, 6 par carton, carton 12 € → 2 cartons → 24 €. $qty : colonne de quantité (product_quantity, accepted_quantity).
     */
    public static function valueSql(string $a, string $qty): string
    {
        return "CEIL(COALESCE({$a}.{$qty}, 0) / " . self::ppcSql($a) . " - 0.000001) * COALESCE({$a}.single_purchase_price, 0)";
    }

    /** [362] Même règle en PHP : cartons entamés × prix du carton. */
    public static function value(float $pieces, float $ppc, float $cartonPrice): float
    {
        return $pieces <= 0 ? 0.0 : round(ceil($pieces / max(1.0, $ppc) - 0.000001) * $cartonPrice, 2);
    }


    /**
     * [243] Wykres « Oś czasu » : każda reklamacja z dniem zgłoszenia, decyzją, grupą produkcji produktu (karta produktu,
     * grupa główna), ilością (szt.), ilością przyjętą, ceną kartonu z WDT i szt./kart. (wartość = kartony rozpoczęte × cena kartonu).
     */
    public function chartRows(): array
    {
        return $this->query(
            "SELECT c.id, DATE(COALESCE(c.reported_at, c.acceptance_timestamp)) AS day, COALESCE(c.acceptance_status, 'NEW') AS status,
                    c.complaint_type, c.complaint_reason, c.id_customer, cust.company AS customer, p.name AS product,
                    c.product_quantity, c.accepted_quantity, c.single_purchase_price, " . self::ppcSql('c') . " AS ppc,
                    TIMESTAMPDIFF(HOUR, c.reported_at, " . self::decidedAtSql('c') . ") / 24 AS decision_days,
                    (SELECT g.id FROM n_prod_item i
                       JOIN n_prod_product_settings s ON s.id_item = i.id
                       JOIN n_prod_group g ON g.id = s.id_primary_group
                      WHERE i.id_final_product = c.id_product ORDER BY g.sort_order, g.id LIMIT 1) AS group_id
             FROM complaint c
             LEFT JOIN customer cust ON cust.id = c.id_customer
             LEFT JOIN final_product p ON p.id = c.id_product
             WHERE COALESCE(c.reported_at, c.acceptance_timestamp) IS NOT NULL
             ORDER BY day, c.id"
        ) ?: [];
    }

    /** [243] Grupy produkcji (wiersze osi czasu), w kolejności menu. */
    public function chartGroups(): array
    {
        return $this->query('SELECT id, name_pl FROM n_prod_group WHERE active = 1 ORDER BY sort_order, name_pl') ?: [];
    }

    public function getAll()
    {
        $sql = "SELECT
                    c.id,
                    c.complaint_uuid,
                    c.complaint_key,
                    c.complaint_reason,
                    c.complaint_type,
                    c.requested_action,
                    c.compensation_method,
                    c.id_customer,
                    c.id_order,
                    c.invoice_num,
                    c.id_product,
                    c.product_quantity,
                    c.accepted_quantity,
                    c.client_comment,
                    c.single_purchase_price,
                    c.acceptance_status,
                    cust.company as customer_name,
                    p.name as product_name,
                    c.acceptance_timestamp,
                    c.reported_at,
                    c.production_response,
                    wdt.established_date as invoice_date,
                    wdt.id as wdt_id,
                    c.closed_on,
                    c.accepted_at,
                    c.delivery_shipment_key,
                    c.delivery_pallet_id,
                    c.delivery_withdrawn_at,
                    (SELECT CONCAT(DATE_FORMAT(s.seen_at, '%d.%m.%Y %H:%i'), ' · ', COALESCE(g.name_pl, ''), ' · ', COALESCE(TRIM(CONCAT(pe.name, ' ', pe.surname)), ''))
                       FROM n_complaint_seen s LEFT JOIN n_prod_group g ON g.id = s.id_group LEFT JOIN n_prod_employee e ON e.id = s.id_employee
                       LEFT JOIN production_employee pe ON pe.id = e.id_production_employee WHERE s.id_complaint = c.id ORDER BY s.seen_at LIMIT 1) AS seen_label
                FROM complaint c
                LEFT JOIN customer cust ON c.id_customer = cust.id
                LEFT JOIN final_product p ON c.id_product = p.id
                LEFT JOIN document_wdt wdt ON wdt.doc_num = c.invoice_num
                ORDER BY c.acceptance_timestamp DESC";
        return $this->query($sql);
    }

}
