<?php
declare(strict_types=1);

namespace App\Repositories\Client\Order;

use App\Core\Helpers\BaseRepository;
use App\Domain\Client\Order\CustomerOrderStatus;
use PDO;

/**
 * File « Wysyłka → sklep » (webhook_outbox_shipments), reprise de ProductionApp (livraisons versionnées et groupées) :
 *  - queueSnapshot : le message WDT (une version immuable) et l'état local des commandes du groupe sont validés ensemble,
 *    sans réseau ; franchise_shipment garde la livraison groupée (clé = shipment_log.id ou facture) ;
 *  - envoi par ShipmentOutboxDispatcher : chaque ligne est louée (claim) par un verrou MySQL de connexion (GET_LOCK) et
 *    un bail de 300 s marqué SHIPMENT_LEASE_V1 ; un worker arrêté en cours d'envoi rend la ligne à la passe suivante.
 *    Nom du verrou identique à l'ERP d'origine : les deux workers sur la même base (cohabitation) s'excluent ;
 *  - après réception par la boutique (franchise_receipt_locked, franchise_delivered_at, statut 6) : plus aucune version.
 * Les erreurs écrites dans la file sont des codes (jamais une réponse, une adresse ou un secret).
 */
class ShipmentOutboxRepository extends BaseRepository
{
    protected string $table = 'webhook_outbox_shipments';

    protected $allowedColumns = [
        'id_order',
        'shop_uid',
        'url',
        'event_id',
        'payload_json',
        'status',
        'attempts',
        'next_try',
        'last_error',
    ];

    protected $fetchAllowedColumns = [
        'id',
        'id_order',
        'shop_uid',
        'url',
        'event_id',
        'payload_json',
        'status',
        'attempts',
        'next_try',
        'last_error',
        'created_at',
        'updated_at'
    ];

    public const LEASE_SECONDS = 300;
    /** Dernier essai 24 h après le précédent (ShipmentOutboxDispatcher::BACKOFF) : environ 31 h en tout. */
    public const MAX_ATTEMPTS = 7;
    public const LEASE_MARKER = 'SHIPMENT_LEASE_V1';
    /** Codes d'erreur acceptés dans last_error ; tout autre devient SHIPMENT_WORKER_FAILED. */
    public const ERROR_CODES = ['SHIPMENT_HTTP_FAILED', 'SHIPMENT_TRANSPORT_FAILED', 'SHIPMENT_INVALID_CREDENTIALS', 'SHIPMENT_INVALID_PAYLOAD',
        'SHIPMENT_WORKER_FAILED', 'ORDER_ALREADY_DELIVERED', 'DELIVERY_LOCKED'];
    /** @var array<int, array{lock:string, attempt:?int}> lignes louées par cette connexion */
    private array $owned = [];

    /**
     * Met en file une version du message WDT et passe les commandes du groupe « W transporcie », dans une seule transaction
     * (aucun appel réseau ici). $build(commande verrouillée, client verrouillé) renvoie shop_uid, url, order_ids (membres,
     * le premier porte le message), id_invoice éventuel et payload (sans revision : ajoutée ici).
     */
    public function queueSnapshot(int $idOrder, callable $build): bool
    {
        if ($this->db->inTransaction()) { throw new \RuntimeException('SHIPMENT_TRANSACTION_ALREADY_ACTIVE'); }
        $this->db->beginTransaction();
        try {
            $order = $this->sql('SELECT * FROM customer_order WHERE id=? FOR UPDATE', [$idOrder])->fetch(PDO::FETCH_ASSOC);
            if (!$order) { throw new \RuntimeException('MISSING_ORDER'); }
            if ((int) $order['status'] === CustomerOrderStatus::DELIVERED || $order['franchise_delivered_at'] || $order['franchise_receipt_locked']) {
                throw new \RuntimeException('ORDER_ALREADY_DELIVERED');
            }
            $customer = $this->sql('SELECT * FROM customer WHERE id=? FOR UPDATE', [$order['id_customer']])->fetch(PDO::FETCH_ASSOC);
            if (!$customer) { throw new \DomainException('Nie znaleziono klienta.'); }
            $row = $build($order, $customer);
            $payload = $row['payload'];
            $lead = $row['order_ids'][0];
            $shipment = $payload['shipment_key'] ?? null;
            $revision = (int) $order['shipment_revision'] + 1;
            if ($shipment && !$order['shipment_key']) {
                $this->sql('INSERT INTO franchise_shipment (shipment_key,id_shipment_log,id_wdt,id_invoice,id_lead_order,shop_uid)
                    VALUES (?,?,?,?,?,?)', [$shipment, $order['id_wdt'] ? $shipment : null, $order['id_wdt'] ?: null,
                        $row['id_invoice'] ?? null, $lead, $row['shop_uid']]);
            } elseif ($shipment) {
                // Nouvelle version d'une livraison déjà envoyée : même clé, même composition, version suivante.
                // shop_uid lié en paramètre (pas de comparaison entre colonnes de collations peut-être différentes).
                $previous = $this->sql('SELECT s.payload_json FROM franchise_shipment f
                    JOIN webhook_outbox_shipments s ON s.id_order=f.id_lead_order AND s.shop_uid=?
                    WHERE f.shipment_key=? AND f.id_lead_order=? AND f.shop_uid=?
                    ORDER BY s.id DESC LIMIT 1 FOR UPDATE', [$row['shop_uid'], $shipment, $lead, $row['shop_uid']])->fetchColumn();
                $before = json_decode((string) $previous, true);
                if (!is_array($before) || ($before['shipment_key'] ?? null) !== $shipment || ($before['order_keys'] ?? null) !== $payload['order_keys']
                    || ($before['revision'] ?? null) !== $revision - 1 || ($before['wdt_number'] ?? null) !== $payload['wdt_number']) {
                    throw new \DomainException('Zmieniono skład lub identyfikator wysłanej dostawy.');
                }
            }
            $payload['revision'] = $revision;
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $key = $shipment ? 'delivery:' . $shipment : $payload['order_key'];
            $event = hash('sha256', $row['shop_uid'] . '|' . $key . '|' . $revision);
            $this->sql("INSERT INTO webhook_outbox_shipments (id_order,shop_uid,url,event_id,payload_json,status,attempts,next_try,created_at,updated_at)
                VALUES (?,?,?,?,?,'pending',0,NOW(),NOW(),NOW())", [$lead, $row['shop_uid'], $row['url'], $event, $json]);
            foreach ($row['order_ids'] as $member) {
                // Les CASE avant status=? : MySQL applique les SET de gauche à droite. « Zrealizowane » reste terminé.
                $changed = $this->sql("UPDATE customer_order
                    SET shipment_changed_at=CASE WHEN status=? THEN shipment_changed_at ELSE NOW() END,
                        update_status_date=CASE WHEN status IN (?, ?) THEN update_status_date ELSE NOW() END,
                        shipment_stage='IN_TRANSIT', status=CASE WHEN status=? THEN status ELSE ? END, shipment_revision=?, shipment_key=?
                    WHERE id=? AND shipment_revision=? AND franchise_receipt_locked=0 AND franchise_delivered_at IS NULL",
                    [CustomerOrderStatus::IN_TRANSIT, CustomerOrderStatus::IN_TRANSIT, CustomerOrderStatus::COMPLETED, CustomerOrderStatus::COMPLETED, CustomerOrderStatus::IN_TRANSIT, $revision, $shipment, $member, $revision - 1]);
                if ($changed->rowCount() !== 1) { throw new \RuntimeException('SHIPMENT_SCOPE_CHANGED'); }
            }
            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) { $this->db->rollBack(); }
            throw $e;
        }
    }

    /** Un message (même d'avant les versions) existe déjà pour une commande de ce WDT : jamais de nouvelle première expédition. */
    public function hasShipment(int $wdt): bool
    {
        return (bool) $this->sql('SELECT 1 FROM customer_order o JOIN webhook_outbox_shipments s ON s.id_order=o.id
            WHERE o.id_wdt=? LIMIT 1', [$wdt])->fetchColumn();
    }

    /** Un message existe déjà pour cette commande, quel que soit son document. */
    public function hasMessage(int $order): bool
    {
        return (bool) $this->sql('SELECT 1 FROM webhook_outbox_shipments WHERE id_order=? LIMIT 1', [$order])->fetchColumn();
    }

    public function receiptLocked(int $order): bool
    {
        return (bool) $this->sql('SELECT 1 FROM customer_order WHERE id=? AND
            (franchise_receipt_locked=1 OR franchise_delivered_at IS NOT NULL OR status=?)', [$order, CustomerOrderStatus::DELIVERED])->fetchColumn();
    }

    /** La boutique signale une réception commencée (409) avant la prochaine lecture des statuts : verrou local tout de suite. */
    public function recordRemoteLock(array $job, array $payload): void
    {
        $scope = isset($payload['shipment_key']) ? 'shipment_key=?' : 'id=? AND reference=?';
        $params = isset($payload['shipment_key']) ? [$payload['shipment_key']] : [$job['id_order'], $payload['order_key'] ?? ''];
        $params[] = $job['shop_uid'];
        $this->sql('UPDATE customer_order SET franchise_receipt_locked=1 WHERE ' . $scope . '
            AND id_customer IN (SELECT id FROM customer WHERE franchisee_uid=?)', $params);
    }

    /** Ancienne mise en file sans version (gardée pour compatibilité) : même event_id = pas de doublon. */
    public function enqueue(array $row): bool
    {
        $this->sql("INSERT IGNORE INTO webhook_outbox_shipments
            (id_order,shop_uid,url,event_id,payload_json,status,attempts,next_try,created_at,updated_at)
            VALUES (?,?,?,?,?,'pending',0,NOW(),NOW(),NOW())",
            [$row['id_order'], $row['shop_uid'], $row['url'], $row['event_id'], $row['payload_json']]);
        return true;
    }

    /** Lignes dues, et baux expirés d'un worker arrêté (marqués SHIPMENT_LEASE_V1, plus de 300 s). */
    public function fetchDue(int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));
        return $this->sql("SELECT * FROM webhook_outbox_shipments WHERE
            (status='pending' AND attempts<" . self::MAX_ATTEMPTS . " AND next_try<=NOW()) OR
            (status='processing' AND last_error='" . self::LEASE_MARKER . "' AND updated_at<=DATE_SUB(NOW(),INTERVAL " . self::LEASE_SECONDS . " SECOND))
            ORDER BY next_try,id LIMIT $limit")->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Loue une ligne : verrou de connexion, puis passage « processing » (tentative comptée ici). false = prise ailleurs. */
    public function claim(int $id): bool
    {
        if ($id <= 0 || isset($this->owned[$id])) { return false; }
        $lock = $this->lockName($id);
        if ((int) $this->sql('SELECT IS_FREE_LOCK(?)', [$lock])->fetchColumn() !== 1
            || (int) $this->sql('SELECT GET_LOCK(?,0)', [$lock])->fetchColumn() !== 1) { return false; }
        $this->owned[$id] = ['lock' => $lock, 'attempt' => null];
        try {
            $count = $this->sql("UPDATE webhook_outbox_shipments SET status='processing',attempts=attempts+1,last_error='" . self::LEASE_MARKER . "',updated_at=NOW()
                WHERE id=? AND attempts<" . self::MAX_ATTEMPTS . " AND ((status='pending' AND next_try<=NOW()) OR
                (status='processing' AND last_error='" . self::LEASE_MARKER . "' AND updated_at<=DATE_SUB(NOW(),INTERVAL " . self::LEASE_SECONDS . " SECOND)))", [$id])->rowCount();
            if ($count !== 1) {
                // Bail expiré après la dernière tentative : erreur visible (Stan wysyłek), jamais un envoi de plus.
                $this->sql("UPDATE webhook_outbox_shipments SET status='failed',last_error='SHIPMENT_LEASE_EXHAUSTED',updated_at=NOW()
                    WHERE id=? AND status='processing' AND last_error='" . self::LEASE_MARKER . "' AND attempts>=" . self::MAX_ATTEMPTS . "
                    AND updated_at<=DATE_SUB(NOW(),INTERVAL " . self::LEASE_SECONDS . " SECOND)", [$id]);
                $this->unlock($id);
                return false;
            }
            $this->owned[$id]['attempt'] = (int) $this->sql('SELECT attempts FROM webhook_outbox_shipments WHERE id=?', [$id])->fetchColumn();
            return true;
        } catch (\Throwable $e) {
            $this->unlock($id);
            throw $e;
        }
    }

    public function claimed(int $id): array
    {
        $this->owner($id);
        return $this->sql('SELECT * FROM webhook_outbox_shipments WHERE id=?', [$id])->fetch(PDO::FETCH_ASSOC) ?: throw new \RuntimeException('SHIPMENT_OWNERSHIP_LOST');
    }

    /**
     * Accusé de la boutique : ligne « sent » et, dans la même transaction, une commande tête encore « Oczekujące »
     * (anciens messages) passe « W transporcie ». Jamais un recul : « Zrealizowane » (livraison confirmée par le
     * chauffeur dans cet ERP), archivée ou reçue restent telles quelles.
     */
    public function markSent(int $id): void
    {
        $this->owner($id);
        if ($this->db->inTransaction() || !$this->db->beginTransaction()) {
            throw new \RuntimeException('SHIPMENT_CONFIRMATION_TRANSACTION_UNAVAILABLE');
        }
        try {
            $shipment = $this->claimed($id);
            $payload = json_decode($shipment['payload_json'], true, 512, JSON_THROW_ON_ERROR);
            $order = $this->sql('SELECT o.id, o.status FROM customer_order o
                JOIN customer c ON c.id=o.id_customer
                WHERE o.id=? AND o.reference=? AND c.franchisee_uid=? FOR UPDATE',
                [$shipment['id_order'], $payload['order_key'] ?? '', $shipment['shop_uid']])->fetch(PDO::FETCH_ASSOC);
            if (!$order) {
                throw new \RuntimeException('SHIPMENT_ORDER_NOT_FOUND');
            }
            if ((int) $order['status'] === CustomerOrderStatus::PENDING) {
                $this->sql('UPDATE customer_order SET status=?, update_status_date=NOW() WHERE id=?', [CustomerOrderStatus::IN_TRANSIT, $order['id']]);
            }
            $this->finish($id, 'sent', null, 0);
            if (!$this->db->commit()) { throw new \RuntimeException('SHIPMENT_CONFIRMATION_COMMIT_FAILED'); }
            $this->unlock($id);
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) { $this->db->rollBack(); }
            // La location reste à l'appelant : il peut encore reporter la ligne.
            throw $e;
        }
    }

    public function postpone(int $id, int $attempts, string $error, int $seconds): void
    {
        $this->owner($id);
        if ($attempts !== $this->owned[$id]['attempt']) { throw new \RuntimeException('SHIPMENT_OWNERSHIP_LOST'); }
        $this->finish($id, 'pending', $error, max(1, min($seconds, 86400)));
    }

    public function failPermanently(int $id, string $error): void
    {
        $this->finish($id, 'failed', $error, 0);
    }

    /** Ligne « processing » d'un ancien worker (sans bail), vérifiée à la main : rendue à la file (Bin/shipments_retry.php). */
    public function recoverReviewed(int $id): bool
    {
        $lock = $this->lockName($id);
        if ((int) $this->sql('SELECT IS_FREE_LOCK(?)', [$lock])->fetchColumn() !== 1
            || (int) $this->sql('SELECT GET_LOCK(?,0)', [$lock])->fetchColumn() !== 1) { return false; }
        try {
            return $this->sql("UPDATE webhook_outbox_shipments SET status='pending',next_try=NOW(),last_error='SHIPMENT_RECOVERY_REVIEWED',updated_at=NOW()
                WHERE id=? AND status='processing' AND attempts<" . self::MAX_ATTEMPTS . " AND updated_at<=DATE_SUB(NOW(),INTERVAL " . self::LEASE_SECONDS . " SECOND)", [$id])->rowCount() === 1;
        } finally {
            $this->sql('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /** État de la file (lecture seule) : nombre par statut, lignes « processing » et si un worker les tient encore. */
    public function inspect(): array
    {
        $summary = $this->sql('SELECT status,COUNT(*) AS count FROM webhook_outbox_shipments GROUP BY status')->fetchAll(PDO::FETCH_ASSOC);
        $rows = $this->sql("SELECT id,attempts,TIMESTAMPDIFF(SECOND,updated_at,NOW()) AS age_seconds,
            last_error='" . self::LEASE_MARKER . "' AS recoverable FROM webhook_outbox_shipments WHERE status='processing' ORDER BY updated_at,id LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) { $row['active'] = (int) $this->sql('SELECT IS_FREE_LOCK(?)', [$this->lockName((int) $row['id'])])->fetchColumn() !== 1; }
        unset($row);
        return ['summary' => $summary, 'processing' => $rows];
    }

    public function abandon(int $id): void
    {
        $this->unlock($id);
    }

    private function finish(int $id, string $status, ?string $error, int $seconds): void
    {
        $owner = $this->owner($id);
        $code = $error === null ? null : (in_array($error, self::ERROR_CODES, true) ? $error : 'SHIPMENT_WORKER_FAILED');
        try {
            if ($this->sql("UPDATE webhook_outbox_shipments SET status=?,last_error=?,next_try=TIMESTAMPADD(SECOND,?,NOW()),updated_at=NOW()
                WHERE id=? AND status='processing' AND last_error='" . self::LEASE_MARKER . "' AND attempts=? AND IS_USED_LOCK(?)=CONNECTION_ID()",
                [$status, $code, $seconds, $id, $owner['attempt'], $owner['lock']])->rowCount() !== 1) { throw new \RuntimeException('SHIPMENT_OWNERSHIP_LOST'); }
        } finally {
            if (!$this->db->inTransaction()) { $this->unlock($id); }
        }
    }

    private function owner(int $id): array
    {
        $owner = $this->owned[$id] ?? null;
        if (!$owner || (int) $this->sql('SELECT IS_USED_LOCK(?)=CONNECTION_ID()', [$owner['lock']])->fetchColumn() !== 1) { throw new \RuntimeException('SHIPMENT_OWNERSHIP_LOST'); }
        return $owner;
    }

    private function unlock(int $id): void
    {
        $owner = $this->owned[$id] ?? null;
        if (!$owner) { return; }
        try {
            if ((int) $this->sql('SELECT IS_USED_LOCK(?)=CONNECTION_ID()', [$owner['lock']])->fetchColumn() === 1) { $this->sql('SELECT RELEASE_LOCK(?)', [$owner['lock']]); }
        } finally {
            unset($this->owned[$id]);
        }
    }

    /** Nom du verrou : base + ligne (même formule que l'ERP d'origine, 64 caractères au plus). */
    private function lockName(int $id): string
    {
        return 'shp:' . substr(hash('sha256', (string) $this->sql('SELECT DATABASE()')->fetchColumn() . '|' . $id), 0, 60);
    }

    private function sql(string $query, array $params = []): \PDOStatement
    {
        $s = $this->db->prepare($query);
        if (!$s || !$s->execute($params)) { throw new \RuntimeException('SHIPMENT_OUTBOX_STORAGE_ERROR'); }
        return $s;
    }
}
