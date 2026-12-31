<?php
declare(strict_types=1);

namespace App\Services\Client\Order;

use App\Core\AutoSend;
use App\Domain\Client\Order\CustomerOrderStatus;
use App\Domain\Client\Order\OpenOrders;
use PDO;

/**
 * Statuts échangés avec la boutique du franchisé, repris de ProductionApp (ShipmentStatusPullService, contrat de
 * docs/integrations/shipment-wdt-sync.md et shipment-pallets.md) :
 *  - run() : POST {webhooks_base_url}/webhooks/material-orders/status, {"order_keys": [...]} (50 au plus par appel et
 *    par boutique), pour les 100 livraisons ouvertes les plus récentes (et celles avec une palette manquante non
 *    résolue). Réponse {"ok": true, "orders": [{order_key, status, status_at, delivered_on, delivery}]} ; status ∈
 *    CustomerOrderStatus::FRANCHISE. La commande tête d'une livraison groupée met à jour toutes ses commandes ;
 *  - progress() : POST …/webhooks/material-orders/progress, {"order_key", "status": NEW|PREPARING|READY}, réponse
 *    {"ok": true, "order_key", "status"} identique ; pushPreparing() l'envoie pour « W przygotowaniu » (voir plus bas) ;
 *  - signature : X-Shop-Uid et X-Signature = HMAC-SHA256 du corps brut avec hex2bin(secret) de la boutique
 *    (customer.credentials : secret, webhooks_base_url ; même résolution que InTransitPusher). Pas d'X-Event-ID ici :
 *    ces appels ne passent pas par la file. Rien n'est journalisé de la réponse, de la clé ni de la signature.
 * Ce qui est écrit (customer_order, franchise_shipment) :
 *  - franchise_status / franchise_status_at / franchise_checked_at à chaque réponse valable ;
 *  - réception commencée (delivery.locked) ou terminée : franchise_receipt_locked = 1 (plus de version, d'édition) ;
 *  - DELIVERED : franchise_delivered_at (la première date reste) et statut 6 « Przyjęte przez sklep » pour les commandes
 *    encore « Oczekujące » (1) ou « W transporcie » (3) — journal de la commande. Adaptation à cet ERP : « Zrealizowane »
 *    (2, livraison confirmée par le chauffeur), « Zarchiwizowane » (5) et le statut historique 4 gardent leur statut
 *    (déjà fermés : jamais réécrits), mais reçoivent la date et le verrou de réception ;
 *  - livraison groupée : delivery_json (palettes reçues / total, notes) et missing_open (palette signalée manquante,
 *    relue jusqu'à sa résolution) dans franchise_shipment ;
 *  - jamais de recul : une réception plus ancienne que celle enregistrée, un verrou que la boutique lèverait, une
 *    commande déjà reçue relue sans palette manquante, une version ou une clé changée entre-temps : refusé, rien n'est écrit.
 */
class ShipmentStatusPullService
{
    /** Livraisons lues par passage (les plus récentes), comme l'ERP d'origine. */
    public const LATEST_LIMIT = 100;
    /** order_keys par appel (limite de la boutique). */
    public const BATCH = 50;
    /** Commandes passées « W przygotowaniu » chez la boutique par passage. */
    public const PROGRESS_LIMIT = 50;
    /** Listes de compléments (picking_list_generation) prises en compte pour « W przygotowaniu ». */
    public const PROGRESS_DAYS = 60;
    /** Statuts locaux passés à « Przyjęte przez sklep » quand la boutique confirme la réception. */
    public const RECEIVABLE = [CustomerOrderStatus::PENDING, CustomerOrderStatus::IN_TRANSIT];
    /** Codes rapportés par passage (jamais un message d'exception, une adresse ou une réponse). */
    public const ERROR_CODES = ['INVALID_SHOP_CREDENTIALS', 'SHIPMENT_STATUS_CONNECTION_FAILED', 'SHIPMENT_STATUS_REJECTED',
        'INVALID_ORDER_STATUS_RESPONSE', 'INVALID_ORDER_STATUS_DATE', 'INVALID_DELIVERY_STATUS', 'INVALID_DELIVERY_NOTE',
        'INVALID_MISSING_PALLET', 'INVALID_RECEIPT_COUNTS', 'SHIPMENT_STATUS_SCOPE_CHANGED', 'STALE_SHIPMENT_STATUS',
        'SHIPMENT_SHOP_MISMATCH', 'ORDER_STATUS_MISSING', 'INVALID_PROGRESS_RESPONSE', 'PROGRESS_SCOPE_CHANGED'];
    /** La boutique ne répond pas (ou clé invalide) : ses autres commandes attendent la passe suivante. */
    private const SHOP_DOWN = ['INVALID_SHOP_CREDENTIALS', 'SHIPMENT_STATUS_CONNECTION_FAILED'];

    public function __construct(private PDO $db)
    {
    }

    /** @return array{checked:int, delivered:int, failed:int, errors:array<string,int>} */
    public function run(): array
    {
        $final = "'" . implode("', '", CustomerOrderStatus::FRANCHISE_FINAL) . "'";
        // Jointure de franchise_shipment par la clé seule : franchise_shipment.shop_uid et customer.franchisee_uid
        // peuvent avoir des collations différentes ; la boutique est comparée ici en PHP.
        $rows = $this->db->query("SELECT o.id, o.id_customer, o.reference, o.shipment_key, o.shipment_revision,
                    c.franchisee_uid, c.credentials, f.shop_uid AS shipment_shop_uid
                FROM customer_order o
                JOIN customer c ON c.id = o.id_customer
                LEFT JOIN franchise_shipment f ON f.shipment_key = o.shipment_key
                WHERE o.reference <> '' AND c.franchisee_uid <> ''
                  AND (o.shipment_key IS NULL OR o.id = f.id_lead_order)
                  AND ((o.status <> " . CustomerOrderStatus::DELIVERED . " AND o.franchise_delivered_at IS NULL
                        AND (o.franchise_status IS NULL OR o.franchise_status NOT IN ($final))
                        AND (o.status = " . CustomerOrderStatus::IN_TRANSIT . " OR EXISTS (SELECT 1 FROM webhook_outbox_shipments s WHERE s.id_order = o.id)))
                       OR f.missing_open = 1)
                ORDER BY COALESCE(o.shipment_changed_at, o.expected_shipping_date) DESC, o.id DESC
                LIMIT " . self::LATEST_LIMIT)->fetchAll(PDO::FETCH_ASSOC);

        $report = ['checked' => 0, 'delivered' => 0, 'failed' => 0, 'errors' => []];
        $groups = [];
        foreach ($rows as $row) {
            if ($row['shipment_key'] !== null && (string) $row['shipment_shop_uid'] !== (string) $row['franchisee_uid']) {
                $this->fail($report, 'SHIPMENT_SHOP_MISMATCH');
                continue;
            }
            $groups[(int) $row['id_customer']][] = $row;
        }
        foreach ($groups as $customerRows) {
            foreach (array_chunk($customerRows, self::BATCH) as $batch) {
                $keys = array_values(array_unique(array_map('strval', array_column($batch, 'reference'))));
                try {
                    $byKey = $this->statuses($batch[0], $keys);
                } catch (\Throwable $e) {
                    $this->fail($report, $e->getMessage(), count($batch));
                    continue;
                }
                foreach ($batch as $order) {
                    $item = $byKey[(string) $order['reference']] ?? null;
                    if ($item === null) { $this->fail($report, 'ORDER_STATUS_MISSING'); continue; }
                    try {
                        $this->store($order, $item);
                        $report['checked']++;
                        if ($item['status'] === 'DELIVERED') { $report['delivered']++; }
                    } catch (\Throwable $e) {
                        $this->fail($report, $e->getMessage());
                    }
                }
            }
        }
        return $report;
    }

    /** Un appel « status » et la réponse validée, par order_key. @return array<string, array> */
    private function statuses(array $shop, array $keys): array
    {
        $reply = $this->request($shop, 'status', ['order_keys' => $keys]);
        if (($reply['ok'] ?? null) !== true || !is_array($reply['orders'] ?? null)) {
            throw new \RuntimeException('INVALID_ORDER_STATUS_RESPONSE');
        }
        $byKey = [];
        foreach ($reply['orders'] as $item) {
            if (!is_array($item) || !is_string($item['order_key'] ?? null) || isset($byKey[$item['order_key']])
                || !in_array($item['order_key'], $keys, true)
                || !is_string($item['status'] ?? null) || !isset(CustomerOrderStatus::FRANCHISE[$item['status']])) {
                throw new \RuntimeException('INVALID_ORDER_STATUS_RESPONSE');
            }
            if ($item['status'] === 'DELIVERED' && (!is_string($item['delivered_on'] ?? null) || strtotime($item['delivered_on']) === false)) {
                throw new \RuntimeException('INVALID_ORDER_STATUS_RESPONSE');
            }
            $byKey[$item['order_key']] = $item;
        }
        return $byKey;
    }

    /** Enregistre la réponse d'une commande (ou de la tête d'une livraison groupée) sous verrou ; rien en cas de refus. */
    private function store(array $order, array $item): void
    {
        $delivered = $item['status'] === 'DELIVERED';
        $at = $delivered ? $item['delivered_on'] : ($item['status_at'] ?? null);
        if ($at !== null && (!is_string($at) || strtotime($at) === false)) {
            throw new \RuntimeException('INVALID_ORDER_STATUS_DATE');
        }
        $at = $at === null ? null : date('Y-m-d H:i:s', strtotime($at));
        $shipment = $order['shipment_key'] !== null && (string) $order['shipment_key'] !== '' ? (string) $order['shipment_key'] : null;
        // Réception par palette : seulement pour une livraison groupée (une commande d'avant les livraisons n'en a pas).
        $delivery = $shipment !== null ? ($item['delivery'] ?? null) : null;
        if ($shipment !== null && ($delivery !== null || $delivered)) {
            $this->validateDelivery($shipment, $delivery, $delivered);
        }
        $uid = (string) $order['franchisee_uid'];

        $this->db->beginTransaction();
        try {
            // Verrou de la commande (tête) et de sa livraison ; la boutique du client est relue à part (sans verrou).
            $lock = $this->db->prepare('SELECT o.status, o.franchise_receipt_locked, o.franchise_delivered_at, o.shipment_key, o.shipment_revision,
                    f.delivery_json, f.missing_open
                FROM customer_order o
                LEFT JOIN franchise_shipment f ON f.shipment_key = o.shipment_key AND f.shop_uid = ?
                WHERE o.id = ? AND o.id_customer = ? AND o.reference = ? AND (o.shipment_key IS NULL OR f.id_lead_order = o.id)
                FOR UPDATE');
            $lock->execute([$uid, $order['id'], $order['id_customer'], $order['reference']]);
            $current = $lock->fetch(PDO::FETCH_ASSOC);
            $shop = $this->db->prepare('SELECT franchisee_uid FROM customer WHERE id = ?');
            $shop->execute([$order['id_customer']]);
            $closed = $current && ((int) $current['status'] === CustomerOrderStatus::DELIVERED || $current['franchise_delivered_at'] !== null);
            if (!$current || (string) $shop->fetchColumn() !== $uid
                || (string) ($current['shipment_key'] ?? '') !== (string) ($shipment ?? '')
                || (int) $current['shipment_revision'] !== (int) $order['shipment_revision']
                || ($closed && (!$delivered || !(int) $current['missing_open']))
                || ((int) $current['franchise_receipt_locked'] && !$delivered && empty($delivery['locked']))) {
                throw new \RuntimeException('SHIPMENT_STATUS_SCOPE_CHANGED');
            }
            if ($shipment !== null && $delivery !== null) {
                $before = json_decode((string) ($current['delivery_json'] ?? 'null'), true);
                if (is_array($before) && ((int) ($before['received'] ?? 0) > $delivery['received']
                    || strtotime((string) ($before['updated_at'] ?? '')) > strtotime($delivery['updated_at']))) {
                    throw new \RuntimeException('STALE_SHIPMENT_STATUS');
                }
                $missing = in_array('MISSING', array_column($delivery['notes'], 'kind'), true);
                $this->db->prepare('UPDATE franchise_shipment SET delivery_json = ?, missing_open = ? WHERE shipment_key = ?')
                    ->execute([json_encode($delivery, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), (int) $missing, $shipment]);
            }
            $scope = $shipment !== null ? 'shipment_key = ? AND id_customer = ?' : 'id = ?';
            $scopeParams = $shipment !== null ? [$shipment, $order['id_customer']] : [$order['id']];
            $receivable = implode(', ', self::RECEIVABLE);
            $moved = [];
            if ($delivered) {
                $q = $this->db->prepare("SELECT id FROM customer_order WHERE $scope AND status IN ($receivable) ORDER BY id FOR UPDATE");
                $q->execute($scopeParams);
                $moved = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
            }
            $sql = 'UPDATE customer_order SET franchise_status = ?, franchise_status_at = ?, franchise_checked_at = NOW()';
            $params = [$item['status'], $at];
            if ($delivered || ($shipment !== null && !empty($delivery['locked']))) {
                $sql .= ', franchise_receipt_locked = 1';
            }
            if ($delivered) {
                // Les CASE avant status = … : MySQL applique les SET de gauche à droite.
                $sql .= ", franchise_delivered_at = COALESCE(franchise_delivered_at, ?),
                    update_status_date = CASE WHEN status IN ($receivable) THEN NOW() ELSE update_status_date END,
                    status = CASE WHEN status IN ($receivable) THEN ? ELSE status END";
                array_push($params, $at, CustomerOrderStatus::DELIVERED);
            }
            $this->db->prepare($sql . ' WHERE ' . $scope)->execute(array_merge($params, $scopeParams));
            $this->log($moved, ['status' => CustomerOrderStatus::DELIVERED], 'Przyjęcie dostawy przez sklep (odczyt statusów z franczyzy)');
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) { $this->db->rollBack(); }
            throw $e;
        }
    }

    /** Réception par palette d'une livraison groupée (contrat de ProductionApp, mêmes contrôles). */
    private function validateDelivery(string $shipment, mixed $delivery, bool $delivered): void
    {
        if (!is_array($delivery) || ($delivery['shipment_key'] ?? null) !== $shipment
            || !in_array($delivery['status'] ?? null, $delivered ? ['RECEIVED', 'RECEIVED_WITH_ISSUES'] : ['IN_TRANSIT', 'PARTIALLY_RECEIVED'], true)
            || !is_string($delivery['wdt_number'] ?? null) || !is_string($delivery['updated_at'] ?? null)
            || strtotime($delivery['updated_at']) === false || !is_bool($delivery['locked'] ?? null)
            || !is_int($delivery['received'] ?? null) || !is_int($delivery['total'] ?? null)
            || $delivery['received'] < 0 || $delivery['received'] > $delivery['total']
            || (!$delivery['locked'] && ($delivery['received'] > 0 || $delivery['status'] !== 'IN_TRANSIT'))
            || !is_array($delivery['notes'] ?? null) || !array_is_list($delivery['notes'])) {
            throw new \RuntimeException('INVALID_DELIVERY_STATUS');
        }
        $missing = [];
        foreach ($delivery['notes'] as $note) {
            if (!is_array($note) || !is_string($note['kind'] ?? null)) {
                throw new \RuntimeException('INVALID_DELIVERY_NOTE');
            }
            if (in_array($note['kind'], ['MISSING', 'MISSING_RESOLVED'], true)) {
                if (!is_string($note['pallet_id'] ?? null) || !strlen($note['pallet_id']) || isset($missing[$note['pallet_id']])) {
                    throw new \RuntimeException('INVALID_MISSING_PALLET');
                }
                $missing[$note['pallet_id']] = true;
            }
            foreach ($note as $value) {
                if ($value !== null && !is_scalar($value)) { throw new \RuntimeException('INVALID_DELIVERY_NOTE'); }
            }
        }
        $processed = $delivery['received'] + count($missing);
        if ($delivery['total'] < 1 || $processed > $delivery['total']
            || $delivered !== ($processed === $delivery['total'])
            || $delivery['locked'] !== ($processed > 0)
            || ($delivery['status'] === 'IN_TRANSIT' && $processed)
            || ($delivery['status'] === 'RECEIVED' && $missing)) {
            throw new \RuntimeException('INVALID_RECEIPT_COUNTS');
        }
    }

    /** Étape d'une commande encore en attente chez la boutique (NEW, PREPARING, READY) ; exception si non confirmée. */
    public function progress(array $shop, string $key, string $stage): void
    {
        if (!isset(CustomerOrderStatus::STAGES[$stage])) { throw new \InvalidArgumentException('INVALID_PROGRESS_STAGE'); }
        $reply = $this->request($shop, 'progress', ['order_key' => $key, 'status' => $stage]);
        if (($reply['ok'] ?? false) !== true || ($reply['order_key'] ?? '') !== $key || ($reply['status'] ?? '') !== $stage) {
            throw new \RuntimeException('INVALID_PROGRESS_RESPONSE');
        }
    }

    /**
     * « W przygotowaniu » chez la boutique : dans l'ERP d'origine, l'étape est choisie à la main dans la liste des
     * commandes ; ici, le seul fait qui y correspond est la liste de compléments (picking_list_generation, celle de la
     * frise « W produkcji ») qui contient la commande. Une commande ouverte (OpenOrders::sql), d'un client intégré,
     * avec référence franchise, à l'étape NEW et jamais expédiée passe PREPARING — une seule fois, jamais en arrière,
     * et jamais par-dessus une étape choisie à la main (setStage : shipment_changed_at rempli, aussi pour NEW).
     * READY (« Gotowe do wysyłki ») n'est pas envoyé : les palettes sont par client et par jour, pas par commande.
     * Comme l'ERP d'origine : la commande reste verrouillée pendant l'appel (pas d'expédition entre les deux), l'étape
     * n'est notée qu'après la confirmation de la boutique. @return array{sent:int, failed:int, skipped:int, errors:array<string,int>}
     */
    public function pushPreparing(int $limit = self::PROGRESS_LIMIT): array
    {
        $limit = max(1, min($limit, 200));
        $open = OpenOrders::sql('o');
        $eligible = "$open AND o.shipment_stage = 'NEW' AND o.shipment_key IS NULL AND o.shipment_revision = 0
            AND o.franchise_receipt_locked = 0 AND o.franchise_delivered_at IS NULL
            AND o.shipment_changed_at IS NULL AND (o.franchise_status IS NULL OR o.franchise_status = 'NEW') AND o.reference <> ''";
        $ids = $this->db->query("SELECT o.id FROM customer_order o JOIN customer c ON c.id = o.id_customer
                WHERE $eligible AND c.franchisee_uid <> '' AND c.credentials IS NOT NULL
                  AND EXISTS (SELECT 1 FROM picking_list_generation g
                      WHERE g.generated_at >= DATE_SUB(NOW(), INTERVAL " . self::PROGRESS_DAYS . " DAY)
                        AND CASE WHEN JSON_VALID(g.selected_order_ids_json)
                                 THEN JSON_CONTAINS(g.selected_order_ids_json, CAST(o.id AS CHAR)) ELSE 0 END)
                ORDER BY o.expected_shipping_date, o.id
                LIMIT $limit")->fetchAll(PDO::FETCH_COLUMN);

        $report = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'errors' => []];
        $down = [];
        foreach (array_map('intval', $ids) as $id) {
            $shop = [];
            $this->db->beginTransaction();
            try {
                $q = $this->db->prepare("SELECT o.id, o.reference, o.id_customer FROM customer_order o WHERE o.id = ? AND $eligible FOR UPDATE");
                $q->execute([$id]);
                $order = $q->fetch(PDO::FETCH_ASSOC);
                if (!$order) { throw new \RuntimeException('PROGRESS_SCOPE_CHANGED'); }
                $c = $this->db->prepare('SELECT franchisee_uid, credentials FROM customer WHERE id = ?');
                $c->execute([$order['id_customer']]);
                $shop = $c->fetch(PDO::FETCH_ASSOC) ?: [];
                if (isset($down[(string) ($shop['franchisee_uid'] ?? '')])) {
                    $this->db->rollBack();
                    $report['skipped']++;
                    continue;
                }
                $this->progress($shop, (string) $order['reference'], 'PREPARING');
                $this->db->prepare("UPDATE customer_order SET shipment_stage = 'PREPARING', shipment_changed_at = NOW() WHERE id = ?")->execute([$id]);
                $this->log([$id], ['shipment_stage' => 'PREPARING'], 'Sklep powiadomiony : W przygotowaniu (lista kompletacyjna)');
                $this->db->commit();
                $report['sent']++;
            } catch (\Throwable $e) {
                if ($this->db->inTransaction()) { $this->db->rollBack(); }
                if (in_array($e->getMessage(), self::SHOP_DOWN, true)) { $down[(string) ($shop['franchisee_uid'] ?? '')] = true; }
                $this->fail($report, $e->getMessage());
            }
        }
        return $report;
    }

    /**
     * Étape choisie à la main dans la liste des commandes (repris de ProductionApp : ShipmentDispatchService::change).
     * Commande d'une boutique : la boutique confirme d'abord, rien n'est noté sinon (commande verrouillée pendant
     * l'appel). Autres commandes : repère interne. @return bool true = boutique informée
     */
    public function setStage(int $id, string $stage, ?int $userId = null): bool
    {
        if (!isset(CustomerOrderStatus::STAGES[$stage])) { throw new \DomainException('Wybierz prawidłowy etap zamówienia.'); }
        $final = "'" . implode("', '", CustomerOrderStatus::FRANCHISE_FINAL) . "'";
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare('SELECT o.id_customer, o.reference, o.shipment_stage FROM customer_order o WHERE o.id = ? AND ' . OpenOrders::sql('o') . "
                AND o.shipment_key IS NULL AND o.shipment_revision = 0 AND o.franchise_receipt_locked = 0 AND o.franchise_delivered_at IS NULL
                AND (o.franchise_status IS NULL OR o.franchise_status NOT IN ($final)) FOR UPDATE");
            $q->execute([$id]);
            $order = $q->fetch(PDO::FETCH_ASSOC);
            if (!$order) { throw new \DomainException('Zamówienie nie oczekuje już na wysyłkę. Odśwież listę.'); }
            if ($order['shipment_stage'] === $stage) { $this->db->commit(); return false; }
            $c = $this->db->prepare('SELECT franchisee_uid, credentials FROM customer WHERE id = ?');
            $c->execute([$order['id_customer']]);
            $shop = $c->fetch(PDO::FETCH_ASSOC) ?: [];
            $informs = !empty($shop['franchisee_uid']) && isset($shop['credentials']) && trim((string) $order['reference']) !== '';
            if ($informs) {
                if (!AutoSend::enabled($this->db)) {
                    throw new \DomainException('Automatyczna wysyłka jest wyłączona (Ustawienia › Parametry) : sklep nie dostałby nowego etapu. Nic nie zmieniono.');
                }
                try {
                    $this->progress($shop, (string) $order['reference'], $stage);
                } catch (\Throwable $e) {
                    throw new \DomainException('Sklep nie potwierdził zmiany etapu. Nic nie zmieniono ; spróbuj ponownie za chwilę.', 0, $e);
                }
            }
            $this->db->prepare('UPDATE customer_order SET shipment_stage = ?, shipment_changed_at = NOW() WHERE id = ?')->execute([$stage, $id]);
            $this->log([$id], ['shipment_stage' => $stage], 'Etap « ' . CustomerOrderStatus::STAGES[$stage] . ' » wybrany na liście zamówień' . ($informs ? ', potwierdzony przez sklep' : ''), $userId, 'web');
            $this->db->commit();
            return $informs;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) { $this->db->rollBack(); }
            throw $e;
        }
    }

    /** Journal de la commande, dans la transaction en cours. */
    private function log(array $ids, array $after, string $reason, ?int $userId = null, string $source = 'system'): void
    {
        $insert = $this->db->prepare("INSERT INTO customer_order_changelog (id_order, id_user, action_type, source, changed_fields) VALUES (?, ?, 'update', ?, ?)");
        foreach ($ids as $id) {
            $insert->execute([$id, $userId, $source, json_encode(['after' => $after, 'reason' => $reason], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        }
    }

    private function fail(array &$report, string $code, int $count = 1): void
    {
        $code = in_array($code, self::ERROR_CODES, true) ? $code : 'SHIPMENT_STATUS_FAILED';
        $report['failed'] += $count;
        $report['errors'][$code] = ($report['errors'][$code] ?? 0) + $count;
    }

    /** Appel signé à la boutique (chemin status ou progress) ; réponse JSON décodée. */
    protected function request(array $shop, string $path, array $data): array
    {
        $credentials = json_decode((string) ($shop['credentials'] ?? ''), true);
        $secret = is_array($credentials) ? ($credentials['secret'] ?? '') : '';
        $url = is_array($credentials) ? ($credentials['webhooks_base_url'] ?? '') : '';
        $uid = $shop['franchisee_uid'] ?? null;
        if (!in_array($path, ['status', 'progress'], true) || !is_string($uid) || $uid === '' || preg_match('/[\r\n]/', $uid)
            || !is_string($secret) || !preg_match('/^[a-f0-9]{64}$/iD', $secret)
            || !is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)
            || !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null) {
            throw new \RuntimeException('INVALID_SHOP_CREDENTIALS');
        }
        $raw = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        [$status, $body, $error] = $this->send(rtrim($url, '/') . '/webhooks/material-orders/' . $path, $raw, [
            'Content-Type: application/json',
            'X-Shop-Uid: ' . $uid,
            'X-Signature: ' . hash_hmac('sha256', $raw, hex2bin($secret)),
        ]);
        if ($error !== 0 || $status < 200 || $status >= 500 || ($status >= 300 && $status < 400)) {
            throw new \RuntimeException('SHIPMENT_STATUS_CONNECTION_FAILED');
        }
        if ($status >= 400) { throw new \RuntimeException('SHIPMENT_STATUS_REJECTED'); }
        try {
            $reply = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('INVALID_ORDER_STATUS_RESPONSE');
        }
        if (!is_array($reply)) { throw new \RuntimeException('INVALID_ORDER_STATUS_RESPONSE'); }
        return $reply;
    }

    /** Envoi HTTP (seul point réseau, remplacé dans les tests). @return array{0:int, 1:string, 2:int} code HTTP, corps, erreur cURL */
    protected function send(string $url, string $raw, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $raw,
        ]);
        $body = curl_exec($ch);
        $error = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$status, is_string($body) ? $body : '', $error];
    }
}
