<?php
declare(strict_types=1);

namespace App\Repositories\Shipping\Difference;

use App\Domain\Payments\ProformaBalance;
use App\Repositories\Workshop\WorkshopRepository;

/**
 * File des écarts d'expédition (n_shipping_issue) : différences proforma payée ↔ WDT
 * (document_order_shipping_difference) et problèmes signalés par le chauffeur (n_delivery_stop, statut « problem »).
 */
final class ShippingIssueRepository extends WorkshopRepository
{
    protected string $table = 'n_shipping_issue';
    protected array $writable = ['source', 'id_difference', 'id_delivery_stop', 'id_customer', 'opened_on', 'due_on', 'id_owner', 'status',
        'decision', 'note', 'id_order', 'id_nc', 'decided_by', 'decided_at', 'closed_by', 'closed_at'];

    /**
     * Montant d'un document de différences (WDT − proforma payée − autres sommes reçues, devise du WDT) : positif = le client
     * doit payer. Autres sommes : partie d'une proforma pas encore payée, trop-perçu (n_shipping_difference_settlement).
     * $id : colonne du document quand les lignes (p) sont en LEFT JOIN ; sans ligne (compté dans un autre document) = 0.
     */
    private static function amountSql(?string $id = null): string
    {
        $sum = 'SUM(COALESCE(p.invoiced_total_amount, p.invoiced_quantity * p.price_during_invoicing)
            - COALESCE(p.ordered_total_amount, p.quantity_ordered * p.price_during_ordering))';
        return '(' . ($id === null ? $sum : "COALESCE({$sum}, 0)") . '
            - MAX(' . OrderShippingDifferenceProductRepository::receivedSql($id ?? 'p.id_document_order_shipping_difference') . '))';
    }

    /**
     * Ce que les proformas pas encore payées de ce WDT demandent encore (même solde que ProformaBalance::of). Tant qu'il couvre
     * l'écart (amount + solde >= 0), la proforma porte seule la somme : un cas la demanderait deux fois, ou rendrait de
     * l'argent à un client qui doit encore plus.
     */
    private static function unpaidSql(string $id): string
    {
        $total = '(SELECT COALESCE(SUM(pp.total_price_net), 0) FROM document_proforma_product pp WHERE pp.id_proforma = dp.id)';
        $paid = ProformaBalance::paidSql('dp.id');
        return "COALESCE((SELECT SUM(ROUND({$total} - IF({$total} - {$paid} <= " . ProformaBalance::TOLERANCE . ", 0, {$paid}), 2)) FROM document_proforma dp
            WHERE LOWER(TRIM(COALESCE(dp.status, 'issued'))) NOT IN ('paid', 'cancelled', 'archived')
              AND EXISTS (SELECT 1 FROM customer_order uo JOIN shipment_log ul ON ul.id_wdt = uo.id_wdt
                  WHERE ul.id_diff = {$id} AND uo.id_proforma = dp.id AND IFNULL(uo.is_freebie, 0) = 0)), 0)";
    }

    /** Condition HAVING : l'écart est porté par une proforma pas encore payée. */
    private const ON_PROFORMA = '(unpaid > 0 AND amount + unpaid >= 0)';

    /**
     * Documents de différences depuis $since, pas encore dans la file, avec une proforma payée (au moins une ligne
     * commandée) et un montant d'au moins $minAmount en valeur absolue. Aussi : trop-perçu d'une proforma payée en partie, et
     * second départ du jour sans commande, quand l'écart du premier est déjà réglé.
     */
    public function newDifferences(string $since, float $minAmount): array
    {
        return $this->all("SELECT d.id, d.id_customer, d.established_date, " . self::amountSql() . " AS amount, " . self::unpaidSql('d.id') . " AS unpaid
            FROM document_order_shipping_difference d
            JOIN document_order_shipping_difference_products p ON p.id_document_order_shipping_difference = d.id
            WHERE d.established_date >= ? AND NOT EXISTS (SELECT 1 FROM n_shipping_issue i WHERE i.id_difference = d.id)
            GROUP BY d.id, d.id_customer, d.established_date
            HAVING (SUM(p.quantity_ordered > 0) > 0 OR amount < 0 OR EXISTS (SELECT 1 FROM shipment_log l JOIN document_wdt w ON w.id = l.id_wdt
                    JOIN document_wdt f ON f.id_customer = w.id_customer AND f.shipping_date = w.shipping_date AND f.id < w.id
                    JOIN customer_order fo ON fo.id_wdt = f.id
                    WHERE l.id_diff = d.id AND NOT EXISTS (SELECT 1 FROM customer_order o WHERE o.id_wdt = w.id)))
                AND ABS(amount) >= ? AND NOT " . self::ON_PROFORMA . "
            ORDER BY d.established_date, d.id", [$since, $minAmount]);
    }

    /**
     * Documents dont la dernière lettre au client annonce un montant qui n'est plus le bon, parce que la marchandise comptée a
     * changé depuis (second départ du jour, prix corrigé). Un paiement reçu après la lettre ne la rend pas fausse. $since :
     * aussi les documents sans cas en cours, depuis ce jour.
     * @return array<int, array{id_customer: ?int, established_date: string, issue: ?int, status: ?string, auto: bool, letter: float, amount: float, currency: string}>
     */
    public function outdatedLetters(?string $since = null): array
    {
        $rows = $this->all("SELECT d.id, d.id_customer, d.established_date, m.variables_json, i.id AS issue, i.status, i.decision IS NULL AND " . OrderShippingDifferenceProductRepository::autoNoteSql('i.note') . " AS auto,
                COALESCE((SELECT SUM(COALESCE(p.invoiced_total_amount, p.invoiced_quantity * p.price_during_invoicing)) FROM document_order_shipping_difference_products p WHERE p.id_document_order_shipping_difference = d.id), 0) AS shipped,
                COALESCE((SELECT " . self::amountSql() . " FROM document_order_shipping_difference_products p WHERE p.id_document_order_shipping_difference = d.id), 0) AS amount
            FROM communication_message m JOIN document_order_shipping_difference d ON d.id = m.id_difference
            LEFT JOIN n_shipping_issue i ON i.id_difference = d.id
            WHERE m.id_difference IS NOT NULL AND m.status IN ('queued', 'processing', 'sent')
              AND NOT EXISTS (SELECT 1 FROM communication_message n WHERE n.id_difference = m.id_difference AND n.id > m.id AND n.status IN ('queued', 'processing', 'sent'))
              AND (i.status IN ('open', 'decided')" . ($since !== null ? ' OR d.established_date >= ?' : '') . ')', $since !== null ? [$since] : []);
        $out = [];
        foreach ($rows as $r) {
            $said = json_decode((string) $r['variables_json'], true)['difference'] ?? [];
            if (!isset($said['shipped'], $said['amount'], $said['type'])) continue; // list sprzed tej funkcji
            $letter = ($said['type'] === 'zwrot' ? -1 : 1) * (float) $said['amount'];
            if (abs((float) $r['shipped'] - (float) $said['shipped']) < 0.005 || abs((float) $r['amount'] - $letter) < 0.005) continue;
            $out[(int) $r['id']] = ['id_customer' => $r['id_customer'] !== null ? (int) $r['id_customer'] : null, 'established_date' => (string) $r['established_date'],
                'issue' => $r['issue'] !== null ? (int) $r['issue'] : null, 'status' => $r['status'], 'auto' => (bool) $r['auto'],
                'letter' => round($letter, 2), 'amount' => round((float) $r['amount'], 2), 'currency' => strtoupper((string) ($said['currency'] ?? 'EUR'))];
        }
        return $out;
    }

    /** Problèmes de livraison (tablette chauffeur) depuis $since, pas encore dans la file. */
    public function newDeliveryProblems(string $since): array
    {
        return $this->all("SELECT s.id, s.id_customer, s.ship_date FROM n_delivery_stop s
            WHERE (s.status = 'problem' OR EXISTS (SELECT 1 FROM n_delivery_incident di WHERE di.id_stop = s.id)) AND s.ship_date >= ? AND NOT EXISTS (SELECT 1 FROM n_shipping_issue i WHERE i.id_delivery_stop = s.id)
            ORDER BY s.ship_date, s.id", [$since]);
    }

    /** Premier utilisateur ERP au poste $code (responsable par défaut), sinon null. */
    public function ownerFor(string $code): ?int
    {
        $rows = $this->all("SELECT up.id_user FROM n_user_position up JOIN n_position p ON p.id = up.id_position WHERE p.code = ? ORDER BY up.id_user LIMIT 1", [$code]);
        return $rows ? (int) $rows[0]['id_user'] : null;
    }

    /** Écarts de la file avec client, document, montant, responsable et dernier message envoyé au client. */
    public function list(?string $status, ?int $ownerId, int $limit = 300, ?int $id = null): array
    {
        $where = [];
        $params = [];
        if ($id !== null) { $where[] = 'i.id = ?'; $params[] = $id; }
        if ($status !== null) { $where[] = 'i.status = ?'; $params[] = $status; }
        if ($ownerId !== null) { $where[] = 'i.id_owner = ?'; $params[] = $ownerId; }
        $sql = "SELECT i.*, c.company AS customer, c.communication_lang,
                COALESCE(NULLIF(u.displayed_name, ''), u.login) AS owner_name,
                diff.amount, diff.lines_changed, wdt.wdt_id, wdt.wdt_number, wdt.currency,
                s.reason, s.note AS stop_note, s.ship_date, s.receiver_name, s.driver_name, s.pallets_delivered, s.pallets_returned, nc.number AS nc_number,
                (SELECT MAX(COALESCE(m.sent_at, m.created_at)) FROM communication_message m WHERE i.id_difference IS NOT NULL AND m.id_difference = i.id_difference) AS last_message_at,
                (SELECT m.message_type FROM communication_message m WHERE i.id_difference IS NOT NULL AND m.id_difference = i.id_difference ORDER BY m.id DESC LIMIT 1) AS last_message_type
            FROM n_shipping_issue i
            LEFT JOIN customer c ON c.id = i.id_customer
            LEFT JOIN user u ON u.id = i.id_owner
            LEFT JOIN n_delivery_stop s ON s.id = i.id_delivery_stop
            LEFT JOIN n_nc nc ON nc.id = i.id_nc
            LEFT JOIN (
                SELECT p.id_document_order_shipping_difference AS id, " . self::amountSql() . " AS amount,
                    SUM(p.quantity_ordered <> p.invoiced_quantity OR p.price_during_ordering <> p.price_during_invoicing) AS lines_changed
                FROM document_order_shipping_difference_products p
                WHERE p.id_document_order_shipping_difference IN (SELECT id_difference FROM n_shipping_issue WHERE id_difference IS NOT NULL)
                GROUP BY p.id_document_order_shipping_difference
            ) diff ON diff.id = i.id_difference
            -- WDT à part : une différence peut avoir plusieurs lignes d'expédition (le montant ne doit pas être multiplié)
            LEFT JOIN (
                SELECT l.id_diff, MAX(w.id) AS wdt_id, MAX(w.doc_num) AS wdt_number, MAX(w.currency) AS currency
                FROM shipment_log l JOIN document_wdt w ON w.id = l.id_wdt
                WHERE l.id_diff IN (SELECT id_difference FROM n_shipping_issue WHERE id_difference IS NOT NULL)
                GROUP BY l.id_diff
            ) wdt ON wdt.id_diff = i.id_difference"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . "
            ORDER BY FIELD(i.status, 'open', 'decided', 'done'), i.due_on, i.id LIMIT " . max(1, $limit);
        return $this->all($sql, $params);
    }

    public function one(int $id): ?array
    {
        $rows = $this->all("SELECT i.*, (SELECT " . self::amountSql() . " FROM document_order_shipping_difference_products p
                WHERE p.id_document_order_shipping_difference = i.id_difference) AS amount
            FROM n_shipping_issue i WHERE i.id = ?", [$id]);
        return $rows[0] ?? null;
    }

    /** Lignes d'un document de différences qui diffèrent (quantité ou prix), avec la raison saisie. */
    public function differenceLines(int $differenceId): array
    {
        return $this->all("SELECT p.id_product, p.product_name, p.quantity_ordered, p.invoiced_quantity, p.price_during_ordering, p.price_during_invoicing,
                COALESCE(p.invoiced_total_amount, p.invoiced_quantity * p.price_during_invoicing)
                    - COALESCE(p.ordered_total_amount, p.quantity_ordered * p.price_during_ordering) AS amount, p.difference_reason
            FROM document_order_shipping_difference_products p
            WHERE p.id_document_order_shipping_difference = ? AND (p.quantity_ordered <> p.invoiced_quantity OR p.price_during_ordering <> p.price_during_invoicing)
            ORDER BY p.product_name", [$differenceId]);
    }

    /** Sommes reçues hors du tableau (partie d'une proforma, trop-perçu). */
    public function received(int $differenceId): float
    {
        return (float) $this->all('SELECT ' . OrderShippingDifferenceProductRepository::receivedSql('d.id') . ' AS received FROM document_order_shipping_difference d WHERE d.id = ?', [$differenceId])[0]['received'];
    }

    /**
     * Domówienie d'un écart (P7) : lignes manquantes d'un document de différences (commandé − facturé, prix payé),
     * commande d'origine (même WDT).
     */
    public function missingLines(int $differenceId): array
    {
        return $this->all("SELECT p.id_product, COALESCE(fp.name, p.product_name) AS product_name, p.quantity_ordered - p.invoiced_quantity AS quantity, p.price_during_ordering AS price
            FROM document_order_shipping_difference_products p LEFT JOIN final_product fp ON fp.id = p.id_product
            WHERE p.id_document_order_shipping_difference = ? AND p.quantity_ordered > p.invoiced_quantity ORDER BY product_name", [$differenceId]);
    }

    public function orderOfDifference(int $differenceId): ?int
    {
        $rows = $this->all("SELECT co.id FROM shipment_log l JOIN customer_order co ON co.id_wdt = l.id_wdt WHERE l.id_diff = ? ORDER BY co.id LIMIT 1", [$differenceId]);
        return $rows ? (int) $rows[0]['id'] : null;
    }

    /** Ponowna dostawa (P7) : produits des commandes du client expédiées le jour de l'arrêt du chauffeur. */
    public function deliveryLines(int $stopId): array
    {
        return $this->all("SELECT cop.id_product, fp.name AS product_name, SUM(cop.quantity_carton) AS quantity, MAX(cop.purchase_price) AS price, MIN(co.id) AS id_order
            FROM n_delivery_stop s JOIN customer_order co ON co.id_customer = s.id_customer AND co.expected_shipping_date = s.ship_date
            JOIN customer_order_product cop ON cop.id_order = co.id LEFT JOIN final_product fp ON fp.id = cop.id_product
            WHERE s.id = ? GROUP BY cop.id_product, fp.name ORDER BY fp.name", [$stopId]);
    }

    /** Écarts dont la domówienie liée est expédiée (WDT émise) : à clore. @return list<array{id:int, wdt:string}> */
    public function shippedSupplements(): array
    {
        return $this->all("SELECT i.id, w.doc_num AS wdt FROM n_shipping_issue i JOIN customer_order co ON co.id = i.id_order JOIN document_wdt w ON w.id = co.id_wdt
            WHERE i.status = 'decided' AND i.id_order IS NOT NULL");
    }

    /**
     * Montant recalculé après un paiement : cas ouverts à fermer (plus rien à régler, ou la proforma pas encore payée porte la
     * somme : on_proforma = 1), et cas fermés ainsi qui ont de nouveau un montant.
     * LEFT JOIN : un document compté dans celui du premier départ n'a plus de ligne, son cas se ferme aussi.
     */
    public function amountChanges(float $minAmount): array
    {
        $covered = self::ON_PROFORMA;
        return $this->all("SELECT x.*, {$covered} AS on_proforma FROM (SELECT i.id, i.status, i.id_difference, " . self::amountSql('i.id_difference') . " AS amount, " . self::unpaidSql('i.id_difference') . " AS unpaid FROM n_shipping_issue i
                LEFT JOIN document_order_shipping_difference_products p ON p.id_document_order_shipping_difference = i.id_difference
                WHERE i.source = 'difference' AND i.decision IS NULL AND (i.status = 'open' OR (i.status = 'done' AND " . OrderShippingDifferenceProductRepository::autoNoteSql('i.note') . "))
                GROUP BY i.id, i.status, i.id_difference) x
            WHERE (x.status = 'open' AND (ABS(amount) < 0.005 OR {$covered})) OR (x.status = 'done' AND ABS(amount) >= ? AND NOT {$covered})", [$minAmount]);
    }

    /** Compteurs de la file : à décider, en cours, en retard ; montants ouverts à rembourser / à encaisser. */
    public function counters(string $today): array
    {
        $rows = $this->all("SELECT i.status, COUNT(*) AS n, SUM(i.status = 'open' AND i.due_on < ?) AS late,
                SUM(CASE WHEN x.amount < 0 THEN -x.amount ELSE 0 END) AS to_refund, SUM(CASE WHEN x.amount > 0 THEN x.amount ELSE 0 END) AS to_collect
            FROM n_shipping_issue i
            LEFT JOIN (SELECT p.id_document_order_shipping_difference AS id, " . self::amountSql() . " AS amount
                FROM document_order_shipping_difference_products p
                WHERE p.id_document_order_shipping_difference IN (SELECT id_difference FROM n_shipping_issue WHERE id_difference IS NOT NULL AND status <> 'done')
                GROUP BY p.id_document_order_shipping_difference) x ON x.id = i.id_difference
            GROUP BY i.status", [$today]);
        $out = ['open' => 0, 'decided' => 0, 'done' => 0, 'late' => 0, 'to_refund' => 0.0, 'to_collect' => 0.0];
        foreach ($rows as $r) {
            $out[$r['status']] = (int) $r['n'];
            $out['late'] += (int) $r['late'];
            if ($r['status'] !== 'done') {
                $out['to_refund'] += (float) $r['to_refund'];
                $out['to_collect'] += (float) $r['to_collect'];
            }
        }
        return $out;
    }

    /** Utilisateurs ERP pouvant être responsables (avec leur poste). */
    public function users(): array
    {
        return $this->all("SELECT u.id, COALESCE(NULLIF(u.displayed_name, ''), u.login) AS name, p.name_pl AS position
            FROM user u LEFT JOIN n_user_position up ON up.id_user = u.id LEFT JOIN n_position p ON p.id = up.id_position
            ORDER BY name");
    }

    public function userExists(int $id): bool
    {
        return (bool) $this->all("SELECT 1 FROM user WHERE id = ?", [$id]);
    }
}
