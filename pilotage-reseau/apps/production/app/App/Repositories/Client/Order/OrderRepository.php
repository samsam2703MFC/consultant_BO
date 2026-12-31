<?php

namespace App\Repositories\Client\Order;

use App\Domain\Client\Order\CustomerOrderStatus;
use App\Domain\Client\Order\OpenOrders;

use App\Core\Helpers\BaseRepository;

/**
 * Order model class
 */
class OrderRepository extends BaseRepository
{

    protected string $table = 'customer_order';

    protected $allowedColumns = [
        'id_customer',
        'reference',
        'invoice_num',
        'status',
        'order_description',
        'expected_shipping_date',
        'create_order_date',
        'update_status_date',
        'id_franchisee_collector',
        'standard_price_list',
        'id_proforma',
        'id_wdt',
        'is_freebie',
        'order_batch_key',
        'batch_index',
        'order_type',
        'parent_order_id',
        'supplement_push_status',
        'supplement_push_at',
        'supplement_order_key'
    ];

    /**
     * Garde d'écriture (ProductionApp) : une commande reçue par la boutique (statut 6, franchise_delivered_at, réception
     * commencée) ne change plus ; une commande déjà dans une livraison envoyée (shipment_key) ne change plus de WDT, de
     * client, de référence ni de statut. Lecture verrouillante, dans la transaction de l'appelant s'il en a une.
     */
    private function shipmentWritable(mixed $id, string $column, callable $write, bool $changesMembership): bool
    {
        if (!in_array($column, array_merge(['id'], $this->allowedColumns), true)) { throw new \RuntimeException('INVALID_ORDER_COLUMN'); }
        $own = !$this->db->inTransaction();
        if ($own) $this->db->beginTransaction();
        try {
            $q = $this->db->prepare('SELECT status,franchise_delivered_at,franchise_receipt_locked,shipment_key FROM customer_order WHERE `' . $column . '`=? FOR UPDATE');
            $q->execute([$id]);
            foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                if ((int) $row['status'] === CustomerOrderStatus::DELIVERED || !empty($row['franchise_delivered_at']) || !empty($row['franchise_receipt_locked'])) {
                    throw new \App\Exceptions\CustomException('ORDER_ALREADY_DELIVERED', 'errors', 409);
                }
                if ($changesMembership && $row['shipment_key']) {
                    // CustomException (et non DomainException comme l'ERP d'origine) : nos contrôleurs (handleAction)
                    // en affichent le message, une autre exception y deviendrait une erreur interne.
                    throw new \App\Exceptions\CustomException('Nie można zmienić składu wysłanej dostawy.', 'errors', 409);
                }
            }
            $result = $write();
            if ($own) $this->db->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($own && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function update(mixed $id, array $data, $id_column = 'id'): bool
    {
        return $this->shipmentWritable($id, $id_column, fn() => parent::update($id, $data, $id_column),
            (bool) array_intersect(['id_wdt', 'id_customer', 'reference', 'status'], array_keys($data)));
    }

    public function delete(int $id, $id_column = 'id'): bool
    {
        return $this->shipmentWritable($id, $id_column, fn() => parent::delete($id, $id_column), true);
    }

    /** Toutes les commandes d'un WDT (aussi exclues ou déjà envoyées), dans un ordre de verrouillage stable. */
    public function shipmentOrders(int $wdt, bool $lock): array
    {
        $q = $this->db->prepare('SELECT * FROM customer_order WHERE id_wdt=? ORDER BY id' . ($lock ? ' FOR UPDATE' : ''));
        $q->execute([$wdt]);
        return $q->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Le journal d'expédition (clé de la livraison) et le WDT du client : exactement un, sinon pas d'envoi. */
    public function shipmentDocument(int $wdt, int $customer, bool $lock): array
    {
        $q = $this->db->prepare('SELECT sl.id,sl.shipment_date,w.doc_num FROM shipment_log sl
            JOIN document_wdt w ON w.id=sl.id_wdt AND w.id_customer=sl.id_customer
            WHERE sl.id_wdt=? AND sl.id_customer=?' . ($lock ? ' FOR UPDATE' : ''));
        $q->execute([$wdt, $customer]);
        $rows = $q->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || (int) $rows[0]['id'] <= 0 || trim((string) $rows[0]['doc_num']) === '') {
            throw new \DomainException('Brak jednoznacznego wpisu wysyłki i dokumentu WDT dla tego klienta.');
        }
        return $rows[0];
    }

    /** Lignes de factures ordinaires : jamais déduites des commandes ; sans les colonnes, refus explicite. */
    private function requireInvoiceSource(): void
    {
        try {
            $this->db->query('SELECT id_document_invoice,id_product,product_name,quantity,ppc,single_price
                FROM document_invoice_product WHERE 1=0');
        } catch (\PDOException $e) {
            if (!in_array($e->getCode(), ['42S22', '42S02'], true) &&
                !str_contains($e->getMessage(), 'no such column') && !str_contains($e->getMessage(), 'no such table')) {
                throw $e;
            }
            throw new \DomainException('Brak danych pozycji zwykłych faktur. Sprawdź strukturę bazy lub przypisz WDT.', 0, $e);
        }
    }

    /** Factures du client avec lignes, pas encore livrées (livraison sans WDT, choisie par l'opérateur). */
    public function availableInvoices(int $customer): array
    {
        $this->requireInvoiceSource();
        $q = $this->db->prepare('SELECT i.id,i.doc_num,i.invoiced_date FROM document_invoice i
            WHERE i.id_customer=? AND NOT EXISTS (SELECT 1 FROM franchise_shipment f WHERE f.id_invoice=i.id)
            AND EXISTS (SELECT 1 FROM document_invoice_product p WHERE p.id_document_invoice=i.id)
            ORDER BY i.id DESC');
        $q->execute([$customer]);
        return $q->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function shipmentInvoice(int $id, int $customer, bool $lock): array
    {
        $this->requireInvoiceSource();
        $suffix = $lock ? ' FOR UPDATE' : '';
        $q = $this->db->prepare('SELECT i.id,i.doc_num,f.shipment_key FROM document_invoice i
            LEFT JOIN franchise_shipment f ON f.id_invoice=i.id
            WHERE i.id=? AND i.id_customer=?' . $suffix);
        $q->execute([$id, $customer]);
        $invoice = $q->fetch(\PDO::FETCH_ASSOC);
        if (!$invoice || trim((string) $invoice['doc_num']) === '') {
            throw new \DomainException('Wybierz fakturę tego klienta.');
        }
        $q = $this->db->prepare('SELECT id_product, product_name AS name, quantity, ppc, single_price AS price_carton
            FROM document_invoice_product WHERE id_document_invoice=? ORDER BY id_product, single_price, ppc, product_name, quantity' . $suffix);
        $q->execute([$id]);
        $invoice['rows'] = $q->fetchAll(\PDO::FETCH_ASSOC);
        return $invoice;
    }

    public function lockForShipment(int $id): array
    {
        $q = $this->db->prepare('SELECT * FROM customer_order WHERE id=? FOR UPDATE');
        $q->execute([$id]);
        return $q->fetch(\PDO::FETCH_ASSOC) ?: [];
    }

    /** Un ordre du plan de production validé compte sur cette commande (n_prod_order_demand) : elle ne se supprime pas. */
    public function inProductionPlan(int $id): bool
    {
        $q = $this->db->prepare('SELECT 1 FROM n_prod_order_demand WHERE id_customer_order=? LIMIT 1');
        $q->execute([$id]);
        return (bool) $q->fetchColumn();
    }

    /** Domówienia remises en file depuis Stan wysyłek (« Ponów ») : en attente depuis moins d'un jour. */
    /**
     * Domówienia à envoyer à la boutique : remises en file depuis Stan wysyłek (« Ponów »), ou refusées et créées depuis moins de
     * deux jours — l'attente double à chaque échec (15 minutes au départ), sauf si une personne a classé l'erreur.
     */
    public function requeuedSupplementIds(): array
    {
        $rows = $this->query("SELECT id FROM customer_order WHERE order_type = 'SUPPLEMENT' AND supplement_push_status = 'pending'
            AND supplement_push_at >= NOW() - INTERVAL 1 DAY
            UNION SELECT o.id FROM customer_order o WHERE o.order_type = 'SUPPLEMENT' AND o.supplement_push_status = 'failed' AND " . OpenOrders::sql('o') . "
            AND o.create_order_date >= NOW() - INTERVAL 48 HOUR
            AND o.supplement_push_at <= NOW() - INTERVAL GREATEST(15, TIMESTAMPDIFF(MINUTE, o.create_order_date, o.supplement_push_at)) MINUTE
            AND COALESCE((SELECT a.action FROM n_send_issue_action a WHERE a.source = 'supplement' AND a.id_item = o.id ORDER BY a.id DESC LIMIT 1), '') <> 'resolve'
            ORDER BY id LIMIT 20");
        return is_array($rows) ? array_map(fn($r) => (int) (is_array($r) ? $r['id'] : $r->id), $rows) : [];
    }

    public function getById($id)
    {
        $sql = "SELECT 
                    co.*,
                    cs.id as id_customer,
                    cs.name as customer_name,
                    cs.surname as customer_surname,
                    cs.company,
                    cs.fac_street,
                    cs.fac_street_num,
                    cs.fac_zip,
                    cs.fac_town,
                    cs.tax_number
                FROM customer_order co
                INNER JOIN customer cs
                    ON co.id_customer = cs.id
                WHERE co.id = :id_order";
        return ($this->query($sql, ['id_order' => $id]) ?: [])[0] ?? null;
    }

    public function getByIdFranchiseeCollector($data)
    {
        $sql = "SELECT 
                    co.*,
                    cs.company
                FROM $this->table co
                INNER JOIN customer cs
                    ON co.id_customer = cs.id
                WHERE co.id_franchisee_collector = :id_franchisee_collector";
        return $this->query($sql, $data)[0];
    }

    public function getLastInsertedIdOfOrderFromCollector()
    {
        $sql = "SELECT IFNULL(MAX(id_franchisee_collector),0) as lastInsertedOrder FROM customer_order WHERE id_franchisee_collector IS NOT NULL";
        return $this->query($sql);
    }


    public function getPending()
    {
        $sql = "SELECT
                co.id as id,
                co.id_customer,
                CONCAT(cust.name, ' ', cust.surname) as fullname,
                cust.company,
                co.status,
                co.order_description,
                DATE(co.create_order_date) as create_date,
                TIME(co.create_order_date) as create_order_time,
                co.id_franchisee_collector,
                DATE(expected_shipping_date) as expected_shipping_date,
                cost.name as type_name,
                co.id_proforma,
                doc.status as proforma_status,
                co.id_wdt,
                co.is_freebie,
                co.order_batch_key,
                co.batch_index,
                (SELECT COUNT(*) FROM customer_order co2
                    WHERE co2.order_batch_key IS NOT NULL
                    AND co2.order_batch_key = co.order_batch_key) as batch_total,
                COALESCE(co.order_type, 'STANDARD') as order_type,
                co.supplement_push_status,
                co.reference,
                co.shipment_stage,
                if(
                    cust.franchisee_uid is not null AND
                    cust.credentials is not null, 
                    1, 0) as integrated_customer,
                ROUND((SELECT
                           SUM((((cop.quantity_carton*fp.ppc) * fp.weight)/1000)) as totalWeightKg
                       FROM customer_order_product cop
                                INNER JOIN final_product fp
                                           ON cop.id_product = fp.id
                       WHERE cop.id_order = co.id),2) as totalSumKg,
                -- [312] Wartość zamówienia netto (kartony × cena klienta ; gratis = 0) i waluta klienta.
                IF(co.is_freebie = 1, 0, ROUND((SELECT SUM(cop.quantity_carton * cop.purchase_price) FROM customer_order_product cop WHERE cop.id_order = co.id), 2)) as order_value,
                COALESCE(NULLIF(cust.default_currency, ''), 'EUR') as currency
            
            FROM customer_order co
                     INNER JOIN customer cust
                                ON co.id_customer = cust.id
                    INNER JOIN customer_order_status_type cost
                        ON co.status = cost.id
                    LEFT JOIN document_proforma doc
                        ON co.id_proforma = doc.id
            WHERE " . OpenOrders::sql('co') . "
            ORDER BY expected_shipping_date;";
        return $this->query($sql);
    }


    public function getClientsWithOrders(): array
    {
        $sql = "SELECT DISTINCT cust.id, cust.company
                FROM customer_order co
                INNER JOIN customer cust ON co.id_customer = cust.id
                ORDER BY cust.company ASC";

        return $this->query($sql);
    }

    /** @param list<int> $orderIds */
    public function hasAllPendingIds(array $orderIds): bool
    {
        $orderIds = array_values(array_unique(array_filter($orderIds, static fn(int $id): bool => $id > 0)));
        if ($orderIds === []) {
            return false;
        }

        $placeholders = [];
        $params = [];
        foreach ($orderIds as $index => $id) {
            $placeholder = ':id_' . $index;
            $placeholders[] = $placeholder;
            $params['id_' . $index] = $id;
        }
        $params['pending_status'] = CustomerOrderStatus::PENDING;
        $rows = $this->query(
            'SELECT COUNT(*) AS count_pending FROM customer_order
             WHERE status = :pending_status AND id IN (' . implode(',', $placeholders) . ')',
            $params
        );
        return is_array($rows) && (int) ($rows[0]['count_pending'] ?? 0) === count($orderIds);
    }

    /** Dernière lecture d'un statut chez une boutique (franchise_checked_at), pour l'archive. */
    public function lastFranchiseCheck(): ?string
    {
        $rows = $this->query('SELECT MAX(franchise_checked_at) AS at FROM customer_order');
        return is_array($rows) && !empty($rows[0]['at']) ? (string) $rows[0]['at'] : null;
    }

    /** Zwraca zrealizowane i wysłane zamówienia wraz z kluczami dokumentów. */
    public function getArchived(array $filters = []): array
    {
        $where = [OpenOrders::closedSql('co')];
        $params = [];
        if (!empty($filters['client_id']) && ctype_digit((string) $filters['client_id'])) {
            $where[] = 'co.id_customer = :client_id';
            $params['client_id'] = (int) $filters['client_id'];
        }
        foreach (['date_from', 'date_to'] as $filter) {
            if (!empty($filters[$filter]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters[$filter])) {
                $where[] = 'DATE(co.expected_shipping_date) ' . ($filter === 'date_from' ? '>=' : '<=') . " :{$filter}";
                $params[$filter] = $filters[$filter];
            }
        }
        // Une livraison (lien depuis une réclamation de palette) : clé contrôlée par le contrôleur, liée ici.
        if (!empty($filters['shipment']) && preg_match('/^[1-9][0-9]{0,63}$/D', (string) $filters['shipment'])) {
            $where[] = 'co.shipment_key = :shipment';
            $params['shipment'] = (string) $filters['shipment'];
        }
        if (($filters['document'] ?? '') === 'proforma') $where[] = 'co.id_proforma IS NOT NULL';
        elseif (($filters['document'] ?? '') === 'wdt') $where[] = 'co.id_wdt IS NOT NULL';
        elseif (($filters['document'] ?? '') === 'invoice') $where[] = 'fs.id_invoice IS NOT NULL';
        elseif (($filters['document'] ?? '') === 'none') $where[] = 'co.id_proforma IS NULL AND co.id_wdt IS NULL AND fs.id_invoice IS NULL';

        $sorts = [
            'client' => 'cust.company',
            'description' => 'co.order_description',
            'order_date' => 'co.create_order_date',
            'shipping_date' => 'co.expected_shipping_date',
            'weight' => 'total_sum_kg',
            'status' => OpenOrders::effectiveStatusSql('co'),
        ];
        $sort = $sorts[$filters['sort'] ?? 'shipping_date'] ?? $sorts['shipping_date'];
        $direction = strtolower($filters['direction'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';

        // Livraison groupée (franchise_shipment) et dernier message de la file pour sa commande tête (ou la commande).
        $sql = "SELECT co.id, co.reference, co.status, co.order_description, co.id_customer,
                    co.franchise_delivered_at, co.shipment_revision, co.shipment_changed_at, co.franchise_status, co.franchise_status_at,
                    co.franchise_checked_at, co.shipment_key, co.franchise_receipt_locked, fs.id_lead_order, fs.id_invoice, inv.doc_num AS invoice_number, fs.delivery_json, cust.franchisee_uid,
                    (SELECT s.status FROM webhook_outbox_shipments s WHERE s.id_order = COALESCE(fs.id_lead_order, co.id) ORDER BY s.id DESC LIMIT 1) AS shipment_sync_status,
                    (SELECT s.last_error FROM webhook_outbox_shipments s WHERE s.id_order = COALESCE(fs.id_lead_order, co.id) ORDER BY s.id DESC LIMIT 1) AS shipment_sync_error,
                    (SELECT m.status FROM communication_message m WHERE m.id_wdt = co.id_wdt AND m.id_customer = co.id_customer
                        AND m.message_type = 'shipment_notice' ORDER BY m.id DESC LIMIT 1) AS shipment_mail_status,
                    DATE(co.create_order_date) AS create_date, TIME(co.create_order_date) AS create_order_time,
                    DATE(co.expected_shipping_date) AS expected_shipping_date, co.id_proforma, co.id_wdt,
                    cust.company, " . $this->statusLabelSql() . " AS status_name,
                    IF(cust.franchisee_uid IS NOT NULL AND cust.credentials IS NOT NULL, 1, 0) AS integrated_customer,
                    ROUND((SELECT SUM((cop.quantity_carton * fp.ppc * fp.weight) / 1000)
                           FROM customer_order_product cop INNER JOIN final_product fp ON cop.id_product = fp.id
                           WHERE cop.id_order = co.id), 2) AS total_sum_kg
                FROM customer_order co
                INNER JOIN customer cust ON co.id_customer = cust.id
                LEFT JOIN franchise_shipment fs ON fs.shipment_key = co.shipment_key
                LEFT JOIN document_invoice inv ON inv.id = fs.id_invoice
                WHERE " . implode(' AND ', $where) . "
                ORDER BY " . $sort . " " . $direction . ", co.id DESC";
        return $this->query($sql, $params);
    }
    public function insertOrderProductDataWithStandardPrice($data, $connObj)
    {
        $sql = "INSERT INTO customer_order_product (id_order, id_product, quantity_carton, expected_quantity_carton, purchase_price) 
                        SELECT :id_order, id, :new_quantity, :exp_quantity, standard_price
                        FROM final_product WHERE id = :id_product";
        return $this->queryForTransaction($sql, $connObj, $data);
    }

    public function insertOrderProductData($data, $connObj)
    {

        $sql = "INSERT INTO customer_order_product (id_order, id_product, quantity_carton, expected_quantity_carton, purchase_price) 
                        SELECT :id_order, fp.id, :new_quantity, :exp_quantity, IFNULL(fpcp.price, fp.standard_price)
                        FROM final_product_customer_price fpcp
                        RIGHT JOIN final_product fp
                            ON fpcp.id_final_product = fp.id
                        WHERE fp.id = :id_product AND fpcp.id_customer = :id_customer";
        return $this->queryForTransaction($sql, $connObj, $data);
    }


    private function getQueryToInsertProductFromManualOrder($data)
    {
        $queryWithParamArr = [];
        if ($data['standard_price_list'] == 1) {
            foreach ($data['product'] as $productItem) {
                $sql = "INSERT INTO customer_order_product (id_order, id_product, quantity_carton, expected_quantity_carton, purchase_price) 
                        SELECT :insertedId, id, :quantity, :exp_quantity, standard_price
                        FROM final_product WHERE id = :id_product";
                $productId = key($productItem);
                array_push($queryWithParamArr, [
                    "query" => $sql,
                    "data" => [
                        "insertedId" => $data['id_order'],
                        "quantity" => $productItem[$productId],
                        "exp_quantity" => $productItem[$productId],
                        "id_product" => $productId
                    ]]);
            }
        } else {
            foreach ($data['product'] as $productItem) {
                $sql = "INSERT INTO customer_order_product (id_order, id_product, quantity_carton, expected_quantity_carton, purchase_price) 
                        SELECT :insertedId, fp.id, :quantity, :exp_quantity, IFNULL(fpcp.price, fp.standard_price)
                        FROM final_product_customer_price fpcp
                        RIGHT JOIN final_product fp
                            ON fpcp.id_final_product = fp.id
                        WHERE fp.id = :id_product AND fpcp.id_customer = :id_customer";
                $productId = key($productItem);
                array_push($queryWithParamArr, [
                    "query" => $sql,
                    "data" => [
                        "insertedId" => $data['id_order'],
                        "quantity" => $productItem[$productId],
                        "exp_quantity" => $productItem[$productId],
                        "id_product" => $productId,
                        "id_customer" => $data['id_customer']
                    ]]);
            }
        }
        return $queryWithParamArr;
    }

    /**
     * Fakty do osi statusu zamówienia (strona edycji). Tylko podzapytania skalarne,
     * bez GROUP BY: zgodne z MariaDB i z MySQL 8 (ONLY_FULL_GROUP_BY). Identyfikator
     * zamówienia w JSON-ie listy kompletacyjnej: CAST(… AS CHAR) — MariaDB odrzuca AS JSON.
     */
    public function getStatusTimelineFacts(int $id): ?array
    {
        $sql = "SELECT co.id, co.status, (SELECT fs.id_invoice FROM franchise_shipment fs WHERE fs.shipment_key = co.shipment_key LIMIT 1) AS id_invoice, co.create_order_date, co.expected_shipping_date,
                       co.id_customer, co.id_proforma, co.id_wdt,
                       dp.doc_num   AS proforma_num,
                       dp.status    AS proforma_status,
                       dp.create_timestamp AS proforma_at,
                       dp.is_sent_to_client AS proforma_sent, dp.sent_to_client_at AS proforma_sent_at,
                       (SELECT MIN(plg.generated_at)
                          FROM picking_list_generation plg
                         WHERE CASE WHEN JSON_VALID(plg.selected_order_ids_json)
                                    THEN JSON_CONTAINS(plg.selected_order_ids_json, CAST(co.id AS CHAR))
                                    ELSE 0 END) AS in_production_at,
                       (SELECT MAX(pd.last_update_date)
                          FROM palets_delivery pd
                         WHERE pd.id_customer = co.id_customer
                           AND pd.delivery_date = co.expected_shipping_date
                           AND pd.status >= 2) AS prepared_at,
                       (SELECT COUNT(*)
                          FROM palets_delivery pd2
                         WHERE pd2.id_customer = co.id_customer
                           AND pd2.delivery_date = co.expected_shipping_date
                           AND pd2.status = 1) AS pallets_scanning,
                       (SELECT MIN(sl.shipment_date) FROM shipment_log sl WHERE sl.id_wdt = co.id_wdt) AS shipped_at,
                       (SELECT MIN(sl2.id) FROM shipment_log sl2 WHERE sl2.id_wdt = co.id_wdt) AS id_shipment,
                       w.doc_num       AS wdt_num,
                       w.invoiced_date AS wdt_at,
                       (SELECT IF(ks.environment = 'production', ks.status, 'test') FROM ksef_submission ks WHERE ks.id_document_wdt = co.id_wdt ORDER BY ks.id DESC LIMIT 1) AS ksef_status,
                       (SELECT ks2.ksef_number FROM ksef_submission ks2 WHERE ks2.id_document_wdt = co.id_wdt ORDER BY ks2.id DESC LIMIT 1) AS ksef_number,
                       -- P6 : livraison confirmée sur la tablette chauffeur, écart d'expédition de la WDT
                       (SELECT ds.status FROM n_delivery_stop ds WHERE ds.id_customer = co.id_customer
                           AND ds.ship_date = COALESCE((SELECT MIN(sl3.shipment_date) FROM shipment_log sl3 WHERE sl3.id_wdt = co.id_wdt), co.expected_shipping_date)
                         ORDER BY ds.id DESC LIMIT 1) AS delivery_status,
                       (SELECT ds2.id FROM n_delivery_stop ds2 WHERE ds2.id_customer = co.id_customer
                           AND ds2.ship_date = COALESCE((SELECT MIN(sl4.shipment_date) FROM shipment_log sl4 WHERE sl4.id_wdt = co.id_wdt), co.expected_shipping_date)
                         ORDER BY ds2.id DESC LIMIT 1) AS delivery_stop_id,
                       (SELECT MAX(sl5.id_diff) FROM shipment_log sl5 WHERE sl5.id_wdt = co.id_wdt AND sl5.id_diff > 0) AS id_difference,
                       (SELECT si.status FROM n_shipping_issue si JOIN shipment_log sl6 ON sl6.id_diff = si.id_difference WHERE sl6.id_wdt = co.id_wdt ORDER BY si.id DESC LIMIT 1) AS issue_status
                FROM customer_order co
                LEFT JOIN document_proforma dp ON dp.id = co.id_proforma
                LEFT JOIN document_wdt w ON w.id = co.id_wdt
                WHERE co.id = :id";
        $rows = $this->query($sql, ['id' => $id]);
        return !empty($rows[0]) ? $rows[0] : null;
    }

    public function getDatesOfSelectedOrders($data)
    {
        // Tylko liczby całkowite w SQL
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($data['order_id'] ?? [])), fn($id) => $id > 0)));
        $orderIdStr = $ids ? implode(',', $ids) : '0';

        $sql = "SELECT DISTINCT DATE(co.expected_shipping_date) as expected_shipping_date FROM customer_order co WHERE co.id IN ({$orderIdStr}) ORDER BY co.expected_shipping_date LIMIT 4";
        $res = $this->query($sql);

        if ($res && count($res) <= 4) {
            for ($i = count($res); $i < 4; $i++) {
                $new = ['expected_shipping_date' => '-'];
                array_push($res, $new);
            }
        } else {
            $res = [];
            for ($i = count($res); $i < 4; $i++) {
                $new = ['expected_shipping_date' => '-'];
                array_push($res, $new);
            }
        }

        return $res;
    }


    public function getAssignedProforma($idOrder)
    {
        $sql = "SELECT id_proforma FROM customer_order WHERE id = :id_order";
        $res = $this->query($sql, ['id_order' => $idOrder]);
        return !empty($res) ? $res[0]['id_proforma'] : null;
    }

    /**
     * Wyślij dzień : le WDT du jour pour les commandes du client encore « Oczekujące », ou marquées « wysłane » à la main sans
     * documents (« W transporcie » sans WDT) ; jamais pour une commande déjà sur un WDT, dans une livraison envoyée
     * (shipment_key, révision) ou reçue par la boutique (ProductionApp : un second départ le même jour laisse intactes les
     * commandes déjà parties). Contrairement à l'ERP d'origine, un jour sans commande à rattacher ne bloque pas les
     * documents (ShippingService le signale). Toujours true (même contrat qu'avant).
     * @param list<int> $except commandes décochées dans l'assistant : elles restent ouvertes, sans WDT
     */
    public function updateWdtIdByShippingDateAndCustomer($wdtId, $shippingDate, $customerId, array $except = [])
    {
        $except = array_filter(array_map('intval', $except), static fn(int $id): bool => $id > 0);
        $sql = 'UPDATE customer_order SET id_wdt = :wdt_id WHERE ' . self::WDT_ORDERS . ($except ? ' AND id NOT IN (' . implode(',', $except) . ')' : '');
        return $this->customUpdate($sql, ['wdt_id' => $wdtId] + self::wdtOrdersParams($shippingDate, $customerId));
    }

    /**
     * Zamówienia zaległe ($later : z późniejszą datą), których towar jedzie z tą wysyłką : dołączone do jej WDT (te same zabezpieczenia co WDT_ORDERS).
     * @return list<int> dołączone
     */
    public function attachLateToWdt(int $wdtId, array $ids, string $before, int $customerId, bool $later = false): array
    {
        $late = $this->lateOpenIds($ids, $before, $customerId, $later);
        if ($late === []) return [];
        $in = implode(',', $late);
        $this->customUpdate("UPDATE customer_order SET id_wdt = :wdt WHERE id IN ({$in}) AND status = :pending AND id_wdt IS NULL AND shipment_key IS NULL
            AND shipment_revision = 0 AND franchise_delivered_at IS NULL AND franchise_receipt_locked = 0", ['wdt' => $wdtId, 'pending' => CustomerOrderStatus::PENDING]);
        return array_values(array_intersect($late, $this->idsByWdt($wdtId)));
    }

    /** Zamówienia, które obejmie WDT tego dnia (parametry : wdtOrdersParams). */
    public const WDT_ORDERS = 'expected_shipping_date = :shipping_date AND id_customer = :id_customer
        AND (status = :pending OR (status = :transit AND id_wdt IS NULL))
        AND shipment_key IS NULL AND shipment_revision = 0 AND franchise_delivered_at IS NULL AND franchise_receipt_locked = 0';

    public static function wdtOrdersParams($shippingDate, $customerId): array
    {
        return ['shipping_date' => $shippingDate, 'id_customer' => $customerId, 'pending' => CustomerOrderStatus::PENDING, 'transit' => CustomerOrderStatus::IN_TRANSIT];
    }

    /** Commandes que le prochain WDT de ce jour prendrait (même règle) : choix dans l'assistant Wyślij dzień. */
    public function ordersForWdt(int $customerId, string $shippingDate): array
    {
        $rows = $this->query('SELECT id, reference, order_description, COALESCE(is_freebie, 0) AS is_freebie,
                (SELECT COALESCE(SUM(cop.quantity_carton), 0) FROM customer_order_product cop WHERE cop.id_order = customer_order.id) AS cartons
            FROM customer_order WHERE ' . self::WDT_ORDERS . ' ORDER BY id', self::wdtOrdersParams($shippingDate, $customerId));
        return is_array($rows) ? $rows : [];
    }

    /** Palety w przygotowaniu albo gotowe na ten dzień, dla których klient nie ma już żadnego zamówienia (przeniesione na inną datę). @return list<int> */
    public function palletsWithoutOrder(int $customerId, string $day): array
    {
        if ($this->ordersForWdt($customerId, $day)) return [];
        $rows = $this->query('SELECT id_palet FROM palets_delivery WHERE id_customer = :c AND delivery_date = :d AND status IN (1, 2) ORDER BY id_palet', ['c' => $customerId, 'd' => $day]);
        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id_palet'));
    }

    /** Commandes rattachées à ce WDT (id). */
    public function idsByWdt(int $wdtId): array
    {
        $rows = $this->query('SELECT id FROM customer_order WHERE id_wdt = :wdt ORDER BY id', ['wdt' => $wdtId]);
        return is_array($rows) ? array_map(fn($r) => (int) $r['id'], $rows) : [];
    }

    /** Nazwa statusu z CustomerOrderStatus (tabela customer_order_status_type ma stare nazwy : « Paletyzowane » dla 3). */
    private function statusLabelSql(): string
    {
        $cases = '';
        foreach (CustomerOrderStatus::labels() as $code => $label) $cases .= ' WHEN ' . (int) $code . ' THEN ' . $this->db->quote($label);
        return 'CASE ' . OpenOrders::effectiveStatusSql('co') . $cases . " ELSE CONCAT('Status ', co.status) END";
    }

    /** Wyślij dzień : zamówienia z tą WDT jeszcze « Oczekujące » (id). */
    public function pendingIdsByWdt(int $wdtId): array
    {
        $rows = $this->query('SELECT id FROM customer_order WHERE id_wdt = :wdt AND status = :pending ORDER BY id',
            ['wdt' => $wdtId, 'pending' => CustomerOrderStatus::PENDING]);
        return is_array($rows) ? array_map(fn($r) => (int) $r['id'], $rows) : [];
    }

    /** Dostawa potwierdzona przez kierowcę : zamówienia z WDT wysyłek klienta tego dnia, « Oczekujące » albo « W transporcie » (id). */
    public function deliverableIds(string $shipDate, int $customerId): array
    {
        $rows = $this->query('SELECT co.id FROM customer_order co
                WHERE co.status IN (:pending, :transit) AND co.id_wdt IN (SELECT sl.id_wdt FROM shipment_log sl WHERE sl.shipment_date = :d AND sl.id_customer = :c)
                ORDER BY co.id', ['pending' => CustomerOrderStatus::PENDING, 'transit' => CustomerOrderStatus::IN_TRANSIT, 'd' => $shipDate, 'c' => $customerId]);
        return is_array($rows) ? array_map(fn($r) => (int) $r['id'], $rows) : [];
    }

    /**
     * [442] Zamówienia zaległe klienta : otwarte (« Oczekujące », bez WDT) z datą wysyłki przed $before — do zamknięcia
     * przy wysyłce (Wyślij dzień) albo z Stan ogólny. Kartony z pozycji, gratis, referencja.
     */
    public function lateOpenOrders(int $customerId, string $before, bool $later = false): array
    {
        $rows = $this->query("SELECT co.id, co.id_customer, DATE(co.expected_shipping_date) AS shipping_date, COALESCE(co.is_freebie, 0) AS is_freebie, co.reference,
                    COALESCE(co.order_type, 'STANDARD') AS order_type, (SELECT COALESCE(SUM(cop.quantity_carton), 0) FROM customer_order_product cop WHERE cop.id_order = co.id) AS cartons
                FROM customer_order co
                WHERE co.id_customer = :c AND " . OpenOrders::sql('co') . " AND co.expected_shipping_date IS NOT NULL AND DATE(co.expected_shipping_date) " . ($later ? '>' : '<') . " :before
                ORDER BY co.expected_shipping_date, co.id", ['c' => $customerId, 'before' => $before]);
        return is_array($rows) ? $rows : [];
    }

    /** [442] Parmi $ids : celles encore ouvertes et en retard (date de départ avant $before), du client si donné. @return list<int> */
    public function lateOpenIds(array $ids, string $before, ?int $customerId = null, bool $later = false): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
        if ($ids === []) return [];
        $sql = 'SELECT co.id FROM customer_order co WHERE co.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') AND ' . OpenOrders::sql('co')
            . ' AND co.expected_shipping_date IS NOT NULL AND DATE(co.expected_shipping_date) ' . ($later ? '>' : '<') . ' ?' . ($customerId !== null ? ' AND co.id_customer = ?' : '') . ' ORDER BY co.id';
        $stmt = $this->db->prepare($sql);
        $stmt->execute(array_merge($ids, [$before], $customerId !== null ? [$customerId] : []));
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * [445] Commande déjà importée (client + order_key de la boutique) : lecture verrouillante, qui voit la dernière
     * version validée (une lecture simple dans la transaction pouvait ne pas voir l'import concurrent → doublon).
     */
    public function idByCustomerReference(int $customerId, string $reference): ?int
    {
        $st = $this->db->prepare('SELECT id FROM customer_order WHERE id_customer = ? AND reference = ? ORDER BY id LIMIT 1 FOR UPDATE');
        $st->execute([$customerId, $reference]);
        $id = $st->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    /** Zmienia status zamówień (update_status_date = teraz) ; tylko z podanych statusów wyjściowych. */
    public function setStatus(array $ids, int $status, array $fromStatuses): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        // Table des changements permis : un appelant ne peut que la restreindre.
        $from = array_values(array_intersect(array_unique(array_map('intval', $fromStatuses)), CustomerOrderStatus::allowedFrom($status)));
        if ($ids === [] || $from === []) return 0;
        $stmt = $this->db->prepare('UPDATE customer_order SET status = ?, update_status_date = NOW() WHERE id IN (' . implode(',', array_fill(0, count($ids), '?'))
            . ') AND status IN (' . implode(',', array_fill(0, count($from), '?')) . ')');
        $stmt->execute(array_merge([$status], $ids, $from));
        return $stmt->rowCount();
    }
}
