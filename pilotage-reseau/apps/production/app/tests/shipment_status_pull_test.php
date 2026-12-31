<?php
/**
 * Statuts des boutiques (repris de ProductionApp : ShipmentStatusPullService, tests/shipment_version_flow_test.php
 * « status pull »), sur une base MariaDB locale jetable (TFB_TEST_DSN, défaut socket local) avec la migration 280.
 * Aucun réseau : send() est remplacé (réponses écrites ici) ; sans base : SKIPPED.
 * 1. Requête : POST …/webhooks/material-orders/status, order_keys des commandes tête et anciennes, X-Shop-Uid,
 *    X-Signature HMAC du corps ; client sans boutique et membres non tête jamais demandés.
 * 2. Statut ouvert (READY) : affiché sur toutes les commandes de la livraison, statut local inchangé.
 * 3. Réception par palette : verrou de réception à la première palette, delivery_json ; réponses fausses refusées
 *    (autre clé, autre commande, réception incomplète, réception plus ancienne).
 * 4. Réception terminée : statut 6 pour « W transporcie », « Zrealizowane » (chauffeur) gardé, date de réception,
 *    journal ; palette manquante relue jusqu'à sa résolution, puis plus de lecture.
 * 5. Ancien envoi (sans clé) → 6 ; « Zarchiwizowane » reste 5 ; réponse invalide, erreur HTTP, clé invalide : rien écrit.
 * 6. « W przygotowaniu » : liste de compléments → progress PREPARING une fois ; réponse non conforme ou boutique
 *    injoignable : étape inchangée ; commandes avec WDT, expédiées ou sans liste : jamais.
 * 7. Archive : statut de la boutique, palettes, notes, dernière lecture ; consommateurs du statut 6 (OTIF, prévisions).
 *
 *   php tests/shipment_status_pull_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Domain\Client\Order\CustomerOrderStatus;
use App\Repositories\Client\Order\OrderRepository;
use App\Repositories\Client\Order\ShipmentOutboxRepository;
use App\Services\Client\Order\ShipmentStatusPullService;
use App\Services\Workshop\Migration\MigrationRunner;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$root = dirname(__DIR__);

$dsn = (getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4';
try {
    $pdo = new PDO($dsn, getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) { echo "shipment_status_pull_test: SKIPPED (pas de base)\n"; exit(0); }

$db = 'erp_shipment_status_pull_test';
$pdo->exec("DROP DATABASE IF EXISTS $db"); $pdo->exec("CREATE DATABASE $db"); $pdo->exec("USE $db");
try {
    // Schéma minimal ; customer_order en utf8mb3_polish_ci et customer en utf8mb4 (collations mêlées d'une base ancienne).
    $pdo->exec("CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(100), name VARCHAR(50) NULL, surname VARCHAR(50) NULL, franchisee_uid VARCHAR(64) NULL, credentials TEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE customer_order (id INT AUTO_INCREMENT PRIMARY KEY, id_customer INT, reference VARCHAR(64) NULL, invoice_num VARCHAR(64) NULL, status INT NOT NULL DEFAULT 1,
        order_description VARCHAR(255) NULL, expected_shipping_date DATETIME NULL, create_order_date DATETIME NULL, update_status_date DATETIME NULL, id_proforma INT NULL, id_wdt INT NULL,
        is_freebie TINYINT NULL, order_type VARCHAR(20) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_polish_ci");
    $pdo->exec("CREATE TABLE customer_order_status_type (id INT PRIMARY KEY, name VARCHAR(64)) ENGINE=InnoDB");
    // Archive : statut de l'e-mail avec le WZ (shipment_notice), lu par OrderRepository::getArchived.
    $pdo->exec("CREATE TABLE communication_message (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, message_type VARCHAR(64), id_customer INT NULL, id_wdt INT NULL, status VARCHAR(20)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_order_changelog (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, id_user INT NULL, action_type VARCHAR(20), source VARCHAR(20), changed_fields TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_order_product (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, id_product INT, quantity_carton INT) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE final_product (id INT PRIMARY KEY, ppc INT, weight INT) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_invoice (id INT PRIMARY KEY, id_customer INT, doc_num VARCHAR(50)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE webhook_outbox_shipments (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, shop_uid VARCHAR(64), url VARCHAR(500), event_id CHAR(64) UNIQUE, payload_json MEDIUMTEXT,
        status VARCHAR(16), attempts INT NOT NULL DEFAULT 0, next_try DATETIME, last_error VARCHAR(500) NULL, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE picking_list_generation (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, selected_order_ids_json JSON NOT NULL, generated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    foreach (MigrationRunner::splitStatements((string) file_get_contents($root . '/migrations/tfb/280_shipment_versions_grouped.sql')) as $sql) $pdo->exec($sql);

    $secret = str_repeat('ab', 32);
    $creds = json_encode(['secret' => $secret, 'webhooks_base_url' => 'https://shop.example.invalid/']);
    $pdo->prepare("INSERT INTO customer (id, company, franchisee_uid, credentials) VALUES (9, 'Sklep Test', 'shop-9', ?), (8, 'Hurt bez sklepu', NULL, NULL),
        (7, 'Sklep zły klucz', 'shop-7', ?)")->execute([$creds, json_encode(['secret' => 'nie-hex', 'webhooks_base_url' => 'https://shop7.example.invalid/'])]);
    // Livraison groupée 77 (tête 1, membre 2 déjà confirmé par le chauffeur), ancien envoi 5, archivée 6, sans boutique 4,
    // omise par la boutique 10, clé invalide 11.
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date, id_wdt, shipment_key, shipment_revision, shipment_stage, shipment_changed_at) VALUES
        (1, 9, 'ORD-1', 3, '2026-12-20', 10, '77', 1, 'IN_TRANSIT', '2026-12-20 08:00:00'),
        (2, 9, 'ORD-2', 2, '2026-12-20', 10, '77', 1, 'IN_TRANSIT', '2026-12-20 08:00:00'),
        (5, 9, 'OLD-5', 3, '2026-12-01', 12, NULL, 1, 'NEW', NULL),
        (6, 9, 'ARC-6', 5, '2026-12-02', 13, NULL, 0, 'NEW', NULL),
        (4, 8, 'H-4', 3, '2026-12-20', 14, NULL, 0, 'NEW', NULL),
        (10, 9, 'ORD-10', 3, '2026-12-19', 15, NULL, 0, 'NEW', NULL),
        (11, 7, 'K-11', 3, '2026-12-19', 16, NULL, 0, 'NEW', NULL)");
    $pdo->exec("INSERT INTO franchise_shipment (shipment_key, id_shipment_log, id_wdt, id_lead_order, shop_uid) VALUES ('77', 77, 10, 1, 'shop-9')");
    $pdo->exec("INSERT INTO webhook_outbox_shipments (id_order, shop_uid, url, event_id, payload_json, status, created_at, updated_at) VALUES
        (1, 'shop-9', 'x', '" . str_repeat('1', 64) . "', '{}', 'sent', NOW(), NOW()), (5, 'shop-9', 'x', '" . str_repeat('5', 64) . "', '{}', 'sent', NOW(), NOW()),
        (6, 'shop-9', 'x', '" . str_repeat('6', 64) . "', '{}', 'sent', NOW(), NOW())");

    $pull = new class($pdo) extends ShipmentStatusPullService {
        public array $calls = [];
        /** @var callable(string $path, array $data): array{0:int,1:string,2:int} */
        public $reply;
        protected function send(string $url, string $raw, array $headers): array
        {
            $this->calls[] = ['url' => $url, 'raw' => $raw, 'headers' => $headers];
            return ($this->reply)(substr($url, strrpos($url, '/') + 1), json_decode($raw, true));
        }
    };
    $ok = static fn(array $orders): array => [200, json_encode(['ok' => true, 'orders' => $orders]), 0];
    $codes = static function (array $report): array { $e = $report['errors']; ksort($e); return $e; };
    $col = fn(string $sql) => $pdo->query($sql)->fetchColumn();
    $status = fn(int $id) => (int) $col("SELECT status FROM customer_order WHERE id=$id");
    $delivery = static fn(string $status, int $received, bool $locked, array $notes, string $at = '2026-12-21 10:00:00', string $key = '77') => ['shipment_key' => $key,
        'wdt_number' => 'WDT/10/2026', 'status' => $status, 'locked' => $locked, 'received' => $received, 'total' => 3, 'updated_at' => $at, 'notes' => $notes];
    $note = static fn(string $kind, string $pallet = '789') => ['kind' => $kind, 'pallet_id' => $pallet, 'name' => 'Croissant', 'sku' => '42', 'expected' => 4, 'actual' => 3,
        'damaged' => 0, 'note' => 'Brak kartonu', 'received_at' => '2026-12-21 09:00:00', 'employee' => 'Anna'];

    // 1. Requête et signature ; statut ouvert READY.
    $pull->reply = fn(string $path, array $data) => $ok([['order_key' => 'ORD-1', 'status' => 'READY', 'status_at' => '2026-12-20 07:00:00'],
        ['order_key' => 'OLD-5', 'status' => 'IN_TRANSIT', 'status_at' => '2026-12-01 09:00:00'], ['order_key' => 'ARC-6', 'status' => 'IN_TRANSIT', 'status_at' => null]]);
    $r = $pull->run();
    $call = $pull->calls[0];
    $body = json_decode($call['raw'], true);
    echo 'requête : ' . $call['raw'] . "\n";
    $check(count($pull->calls) === 1 && $call['url'] === 'https://shop.example.invalid/webhooks/material-orders/status', 'un appel par boutique, POST …/webhooks/material-orders/status');
    $check(array_keys($body) === ['order_keys'] && $body['order_keys'] === ['ORD-1', 'ORD-10', 'ARC-6', 'OLD-5'], 'order_keys : têtes et anciens envois, plus récents d\'abord ; ni membre ORD-2 ni client sans boutique');
    $check($call['headers'] === ['Content-Type: application/json', 'X-Shop-Uid: shop-9', 'X-Signature: ' . hash_hmac('sha256', $call['raw'], hex2bin($secret))],
        'en-têtes : X-Shop-Uid et X-Signature = HMAC-SHA256 du corps brut (clé hex2bin), sans X-Event-ID');
    $check($r['checked'] === 3 && $r['failed'] === 2 && $codes($r) === ['INVALID_SHOP_CREDENTIALS' => 1, 'ORDER_STATUS_MISSING' => 1], 'rapport : 3 lues, clé invalide (shop-7, aucun appel) et commande omise');
    $check($pdo->query("SELECT id, status, franchise_status, franchise_status_at FROM customer_order WHERE id IN (1,2) ORDER BY id")->fetchAll()
        === [['id' => 1, 'status' => 3, 'franchise_status' => 'READY', 'franchise_status_at' => '2026-12-20 07:00:00'], ['id' => 2, 'status' => 2, 'franchise_status' => 'READY', 'franchise_status_at' => '2026-12-20 07:00:00']]
        && (int) $col('SELECT COUNT(*) FROM customer_order WHERE id IN (1,2,5,6) AND franchise_checked_at IS NOT NULL') === 4, 'statut ouvert : affiché sur la livraison, statut local jamais rouvert');
    $check(!str_contains(json_encode($r), $secret) && $col('SELECT franchise_status FROM customer_order WHERE id=11') === null, 'rapport sans secret ; client à clé invalide intact');

    // 2. Réponses refusées : rien n'est écrit.
    $snapshot = fn() => json_encode($pdo->query('SELECT id, status, franchise_status, franchise_receipt_locked, franchise_delivered_at FROM customer_order ORDER BY id')->fetchAll())
        . $col('SELECT delivery_json FROM franchise_shipment');
    $before = $snapshot();
    foreach (['ok false' => [200, '{"ok":false,"orders":[]}', 0], 'statut inconnu' => $ok([['order_key' => 'ORD-1', 'status' => 'LOST']]),
        'commande étrangère' => $ok([['order_key' => 'OTHER', 'status' => 'READY']]), 'doublon' => $ok([['order_key' => 'ORD-1', 'status' => 'READY'], ['order_key' => 'ORD-1', 'status' => 'READY']]),
        'livré sans date' => $ok([['order_key' => 'ORD-1', 'status' => 'DELIVERED']]), 'HTTP 500' => [500, '', 0], 'réseau' => [0, '', 7], 'JSON cassé' => [200, '<html>', 0],
        'autre clé de livraison' => $ok([['order_key' => 'ORD-1', 'status' => 'IN_TRANSIT', 'delivery' => $delivery('PARTIALLY_RECEIVED', 1, true, [], '2026-12-21 10:00:00', '88')]]),
        'livré incomplet' => $ok([['order_key' => 'ORD-1', 'status' => 'DELIVERED', 'delivered_on' => '2026-12-21 10:00:00', 'delivery' => $delivery('RECEIVED_WITH_ISSUES', 2, true, [$note('DIFFERENCE')])]])] as $label => $reply) {
        $pull->reply = fn() => $reply;
        $r = $pull->run();
        $check($r['failed'] >= 1 && $snapshot() === $before, "réponse refusée ($label) : rien n'est écrit");
    }
    $check(!array_diff(array_keys($r['errors']), ShipmentStatusPullService::ERROR_CODES), 'erreurs : seulement des codes');

    // 3. Première palette : verrou de réception sur toute la livraison.
    $pull->reply = fn() => $ok([['order_key' => 'ORD-1', 'status' => 'IN_TRANSIT', 'status_at' => '2026-12-21 09:00:00', 'delivery' => $delivery('PARTIALLY_RECEIVED', 1, true, [$note('DIFFERENCE')])]]);
    $r = $pull->run();
    $outbox = new ShipmentOutboxRepository($pdo);
    $check($r['checked'] >= 1 && (int) $col('SELECT COUNT(*) FROM customer_order WHERE id IN (1,2) AND franchise_receipt_locked=1') === 2 && $status(1) === 3
        && $outbox->receiptLocked(1) && $outbox->receiptLocked(2), 'première palette : réception verrouillée (plus de version ni d\'édition), statut inchangé');
    $stored = json_decode((string) $col('SELECT delivery_json FROM franchise_shipment'), true);
    $check($stored['received'] === 1 && $stored['notes'][0]['kind'] === 'DIFFERENCE' && (int) $col('SELECT missing_open FROM franchise_shipment') === 0, 'delivery_json : palettes reçues et notes');
    $before = $snapshot();
    $pull->reply = fn() => $ok([['order_key' => 'ORD-1', 'status' => 'IN_TRANSIT', 'delivery' => $delivery('PARTIALLY_RECEIVED', 1, true, [], '2026-12-21 08:00:00')]]);
    $check($codes($pull->run()) === ['INVALID_SHOP_CREDENTIALS' => 1, 'ORDER_STATUS_MISSING' => 3, 'STALE_SHIPMENT_STATUS' => 1] && $snapshot() === $before, 'réception plus ancienne : refusée');
    $pull->reply = fn() => $ok([['order_key' => 'ORD-1', 'status' => 'IN_TRANSIT', 'delivery' => $delivery('IN_TRANSIT', 0, false, [], '2026-12-21 11:00:00')]]);
    $check(($pull->run()['errors']['SHIPMENT_STATUS_SCOPE_CHANGED'] ?? 0) === 1 && $snapshot() === $before, 'verrou de réception : jamais levé par une réponse');

    // 4. Réception terminée avec une palette manquante.
    $pull->reply = fn() => $ok([['order_key' => 'ORD-1', 'status' => 'DELIVERED', 'delivered_on' => '2026-12-21 12:00:00',
        'delivery' => $delivery('RECEIVED_WITH_ISSUES', 2, true, [$note('DIFFERENCE', '123'), $note('MISSING')], '2026-12-21 12:00:00')],
        ['order_key' => 'OLD-5', 'status' => 'DELIVERED', 'delivered_on' => '2026-12-02T10:30:00+01:00'], ['order_key' => 'ARC-6', 'status' => 'DELIVERED', 'delivered_on' => '2026-12-03 08:00:00']]);
    $r = $pull->run();
    $check($r['delivered'] === 3 && $status(1) === CustomerOrderStatus::DELIVERED && $status(2) === CustomerOrderStatus::COMPLETED && $status(5) === CustomerOrderStatus::DELIVERED
        && $status(6) === CustomerOrderStatus::ARCHIVED, 'réception : « W transporcie » → 6 ; « Zrealizowane » (chauffeur) et « Zarchiwizowane » gardés');
    $check($pdo->query("SELECT id, franchise_status, franchise_delivered_at, franchise_receipt_locked FROM customer_order WHERE id IN (1,2,6) ORDER BY id")->fetchAll() === [
        ['id' => 1, 'franchise_status' => 'DELIVERED', 'franchise_delivered_at' => '2026-12-21 12:00:00', 'franchise_receipt_locked' => 1],
        ['id' => 2, 'franchise_status' => 'DELIVERED', 'franchise_delivered_at' => '2026-12-21 12:00:00', 'franchise_receipt_locked' => 1],
        ['id' => 6, 'franchise_status' => 'DELIVERED', 'franchise_delivered_at' => '2026-12-03 08:00:00', 'franchise_receipt_locked' => 1]]
        && $col('SELECT franchise_delivered_at FROM customer_order WHERE id=5') === date('Y-m-d H:i:s', strtotime('2026-12-02T10:30:00+01:00')), 'date de réception et verrou sur chaque commande reçue');
    $log = $pdo->query("SELECT id_order, source, changed_fields FROM customer_order_changelog ORDER BY id")->fetchAll();
    $check(array_column($log, 'id_order') === [1, 5] && $log[0]['source'] === 'system' && json_decode($log[0]['changed_fields'], true)['after'] === ['status' => 6],
        'journal de la commande : seulement les commandes passées à 6');
    $check((int) $col('SELECT missing_open FROM franchise_shipment') === 1 && $col('SELECT update_status_date FROM customer_order WHERE id=2') === null, 'palette manquante ouverte ; commande gardée sans date de statut');
    $pull->calls = [];
    $pull->reply = fn() => $ok([['order_key' => 'ORD-1', 'status' => 'IN_TRANSIT', 'delivery' => $delivery('PARTIALLY_RECEIVED', 2, true, [$note('MISSING')], '2026-12-22 08:00:00')]]);
    $before = $snapshot();
    $r = $pull->run();
    $check(json_decode($pull->calls[0]['raw'], true)['order_keys'] === ['ORD-1', 'ORD-10'] && $snapshot() === $before && $status(1) === 6, 'commande reçue relue (palette manquante) : un recul est refusé');
    $pull->reply = fn() => $ok([['order_key' => 'ORD-1', 'status' => 'DELIVERED', 'delivered_on' => '2026-12-22 09:00:00',
        'delivery' => $delivery('RECEIVED_WITH_ISSUES', 2, true, [$note('DIFFERENCE', '123'), $note('MISSING_RESOLVED')], '2026-12-22 09:00:00')]]);
    $r = $pull->run();
    $check($r['checked'] === 1 && str_contains((string) $col('SELECT delivery_json FROM franchise_shipment'), 'MISSING_RESOLVED') && (int) $col('SELECT missing_open FROM franchise_shipment') === 0
        && $col('SELECT franchise_delivered_at FROM customer_order WHERE id=1') === '2026-12-21 12:00:00' && (int) $col('SELECT COUNT(*) FROM customer_order_changelog') === 2,
        'palette résolue : notes relues, première date gardée, pas de second journal');
    $pull->calls = [];
    $pull->reply = fn() => $ok([]);
    $pull->run();
    $check(json_decode($pull->calls[0]['raw'], true)['order_keys'] === ['ORD-10'], 'commandes reçues ou fermées : plus relues');

    // 5. « W przygotowaniu » (liste de compléments).
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date, id_wdt) VALUES
        (20, 9, 'P-20', 1, '2026-12-28', NULL), (21, 9, 'P-21', 1, '2026-12-28', NULL), (22, 9, 'P-22', 1, '2026-12-28', 30),
        (23, 8, 'H-23', 1, '2026-12-28', NULL), (24, 9, NULL, 1, '2026-12-28', NULL), (25, 9, 'P-25', 1, '2026-12-29', NULL)");
    $pdo->exec("INSERT INTO picking_list_generation (selected_order_ids_json) VALUES ('[20, 22, 23, 24]'), ('[25]'), ('[21]')");
    $pdo->exec("UPDATE picking_list_generation SET generated_at = DATE_SUB(NOW(), INTERVAL 90 DAY) WHERE JSON_CONTAINS(selected_order_ids_json, '21')");
    $pull->calls = [];
    $pull->reply = fn(string $path, array $data) => [200, json_encode(['ok' => true, 'order_key' => $data['order_key'], 'status' => $data['order_key'] === 'P-25' ? 'READY' : $data['status']]), 0];
    $r = $pull->pushPreparing();
    $check(array_column($pull->calls, 'url') === ['https://shop.example.invalid/webhooks/material-orders/progress', 'https://shop.example.invalid/webhooks/material-orders/progress']
        && array_map(fn($c) => json_decode($c['raw'], true), $pull->calls) === [['order_key' => 'P-20', 'status' => 'PREPARING'], ['order_key' => 'P-25', 'status' => 'PREPARING']]
        && $pull->calls[0]['headers'][2] === 'X-Signature: ' . hash_hmac('sha256', $pull->calls[0]['raw'], hex2bin($secret)), 'progress : {order_key, status PREPARING}, signé ; sans WDT, avec boutique, référence et liste récente');
    $stages = $pdo->query('SELECT id, shipment_stage FROM customer_order WHERE id BETWEEN 20 AND 25 ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    $check($r['sent'] === 1 && $r['errors'] === ['INVALID_PROGRESS_RESPONSE' => 1] && $stages === [20 => 'PREPARING', 21 => 'NEW', 22 => 'NEW', 23 => 'NEW', 24 => 'NEW', 25 => 'NEW']
        && $status(20) === 1 && $col('SELECT shipment_changed_at FROM customer_order WHERE id=20') !== null, 'étape notée après confirmation seulement, statut « Oczekujące » gardé');
    $pull->calls = [];
    $pull->reply = fn() => [0, '', 28];
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date) VALUES (26, 9, 'P-26', 1, '2026-12-30')");
    $pdo->exec("INSERT INTO picking_list_generation (selected_order_ids_json) VALUES ('[26]')");
    $r = $pull->pushPreparing();
    $check(count($pull->calls) === 1 && $r === ['sent' => 0, 'failed' => 1, 'skipped' => 1, 'errors' => ['SHIPMENT_STATUS_CONNECTION_FAILED' => 1]]
        && $col('SELECT shipment_stage FROM customer_order WHERE id=25') === 'NEW', 'boutique injoignable : une tentative, ses autres commandes attendent la passe suivante');
    $pull->calls = [];
    $pull->reply = fn(string $path, array $data) => [200, json_encode(['ok' => true, 'order_key' => $data['order_key'], 'status' => $data['status']]), 0];
    $pull->pushPreparing();
    $pull->calls = [];
    $pull->pushPreparing();
    $check($pull->calls === [] && $col('SELECT shipment_stage FROM customer_order WHERE id=26') === 'PREPARING', 'une seule fois : rien de plus à la passe suivante');
    $refused = '';
    try { $pull->progress(['franchisee_uid' => 'shop-9', 'credentials' => $creds], 'P-20', 'IN_TRANSIT'); } catch (\Throwable $e) { $refused = $e->getMessage(); }
    $check($refused === 'INVALID_PROGRESS_STAGE', 'progress : seulement NEW, PREPARING, READY');

    // 5b. Étape choisie à la main (repris de ProductionApp) : la boutique confirme avant que rien ne soit noté.
    $pdo->exec("CREATE TABLE IF NOT EXISTS n_prod_param (code VARCHAR(64) PRIMARY KEY, value VARCHAR(255)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date) VALUES (901, 9, 'ORD-901', 1, '2027-01-05'), (902, 8, 'H-902', 1, '2027-01-05'), (903, 9, 'ORD-903', 3, '2027-01-05')");
    $manual = new class($pdo) extends ShipmentStatusPullService {
        public array $calls = [];
        public ?array $reply = null;
        protected function send(string $url, string $raw, array $headers): array
        { $this->calls[] = [$url, $raw]; return $this->reply ?? [200, json_encode(['ok' => true] + json_decode($raw, true)), 0]; }
    };
    $stageOf = fn(int $id) => $pdo->query("SELECT shipment_stage FROM customer_order WHERE id = $id")->fetchColumn();
    $refusal = function (int $id, string $stage) use ($manual): string { try { $manual->setStage($id, $stage); return ''; } catch (DomainException $e) { return $e->getMessage(); } };
    $check($manual->setStage(901, 'READY', 5) === true && $stageOf(901) === 'READY' && count($manual->calls) === 1 && str_ends_with($manual->calls[0][0], '/webhooks/material-orders/progress')
        && json_decode($manual->calls[0][1], true) === ['order_key' => 'ORD-901', 'status' => 'READY'], 'étape à la main : confirmée par la boutique, puis notée');
    $entry = $pdo->query('SELECT id_user, source, changed_fields FROM customer_order_changelog WHERE id_order = 901')->fetch();
    $check((int) $entry['id_user'] === 5 && $entry['source'] === 'web' && str_contains($entry['changed_fields'], 'Gotowe do wysyłki'), 'journal : utilisateur et étape');
    $check($manual->setStage(901, 'READY') === false && count($manual->calls) === 1, 'même étape : aucun appel');
    $manual->reply = [503, '', 0];
    $check(str_contains($refusal(901, 'PREPARING'), 'nie potwierdził') && $stageOf(901) === 'READY', 'boutique muette : étape inchangée');
    $manual->reply = null;
    $manual->calls = [];
    $pdo->exec("REPLACE INTO n_prod_param VALUES ('system.auto_send', '0')");
    $check(str_contains($refusal(901, 'PREPARING'), 'wyłączona') && $manual->calls === [] && $stageOf(901) === 'READY', 'envoi automatique coupé : rien ne part, étape inchangée');
    $check($manual->setStage(902, 'PREPARING') === false && $manual->calls === [] && $stageOf(902) === 'PREPARING', 'client sans boutique : repère interne, sans envoi');
    $pdo->exec("DELETE FROM n_prod_param");
    $check($refusal(903, 'READY') !== '' && $refusal(901, 'IN_TRANSIT') !== '' && $manual->calls === [], 'commande déjà partie ou étape inconnue : refusées');
    $manual->setStage(901, 'NEW');
    $manual->calls = [];
    $pdo->exec("INSERT INTO picking_list_generation (selected_order_ids_json) VALUES ('[901]')");
    $manual->pushPreparing();
    $check($stageOf(901) === 'NEW' && !array_filter($manual->calls, fn($c) => str_contains($c[1], 'ORD-901')), 'retour à « Oczekujące » choisi à la main : la liste de compléments ne le change plus');
    $pdo->exec('DELETE FROM customer_order WHERE id IN (901, 902, 903)');

    // 6. Archive : statut de la boutique, palettes, notes ; dernière lecture.
    $orders = new OrderRepository($pdo);
    $arch = array_column($orders->getArchived(), null, 'id');
    $check($arch[1]['status_name'] === 'Przyjęte przez sklep' && $arch[2]['status_name'] === 'Zrealizowane' && json_decode($arch[2]['delivery_json'], true)['received'] === 2
        && $orders->lastFranchiseCheck() !== null, 'archive : statut 6 nommé, livraison du membre, dernière lecture');
    $groups = [];
    foreach ($orders->getArchived() as $o) {
        $k = !empty($o['shipment_key']) ? 'shipment-' . $o['shipment_key'] : (!empty($o['id_wdt']) ? 'wdt-' . $o['id_wdt'] : 'order-' . $o['id']);
        $groups[$k] ??= ['wdt_id' => $o['id_wdt'], 'orders' => [], 'weight' => 0];
        $groups[$k]['orders'][] = $o;
    }
    defined('ROOT') || define('ROOT', '/erp');
    $page = new class { public function view(string $n): void {} public function render(array $vars): string { extract($vars); ob_start(); include dirname(__DIR__) . '/App/Views/client/order/archive.view.php'; return (string) ob_get_clean(); } };
    $html = $page->render(['groups' => array_values($groups), 'clients' => [], 'shipmentLabels' => CustomerOrderStatus::FRANCHISE, 'shipmentLimit' => 100,
        'lastStatusCheck' => $orders->lastFranchiseCheck(), 'filters' => ['client_id' => '', 'date_from' => '', 'date_to' => '', 'document' => '', 'sort' => 'shipping_date', 'direction' => 'desc']]);
    $check(str_contains($html, 'Przyjęto z uwagami · palety 2 / 3 · 22.12.2026 09:00') && str_contains($html, 'Wyjaśniono brak palety') && str_contains($html, 'Brak kartonu'),
        'archive : réception par palette et notes de la boutique');
    $check(str_contains($html, 'Sklep : Przyjęte przez sklep · 21.12.2026 12:00 · odczyt') && str_contains($html, 'Sklep : brak potwierdzenia statusu') && str_contains($html, 'Ostatni odczyt : <strong>'),
        'archive : statut de la boutique, date, lecture ; commande jamais lue');
    $check(!str_contains($html, 'rounded-pill') && !str_contains($html, 'badge-pill'), 'archive : pas de pastilles rondes');

    // 7. Consommateurs du statut 6.
    $check(in_array(6, CustomerOrderStatus::countedValues(), true) && in_array(6, CustomerOrderStatus::archivalValues(), true)
        && CustomerOrderStatus::deliveredValues() === [2, 6] && !in_array(4, CustomerOrderStatus::countedValues(), true), 'statut 6 : compté, archivé et livré comme 2 ; 4 toujours exclu');
    $otif = \App\Services\Organization\Wizards\OtifWeekService::evaluate(['id' => 1, 'id_customer' => 9, 'shipping_date' => '2026-12-20', 'id_wdt' => null, 'raw_status' => 6,
        'shipment_logged_at' => null, 'shipment_date' => null, 'wdt_at' => null, 'reference' => 'ORD-1', 'company' => 'Sklep', 'order_type' => 'STANDARD', 'cartons' => 1, 'wdt_num' => null],
        ['today' => '2026-12-26', 'delivery_days' => 2, 'changes' => [], 'lines' => [], 'ordered' => [], 'shipped' => [], 'stops' => []]);
    $check($otif['shipped'] === true && $otif['status_label'] === 'Przyjęte przez sklep', 'OTIF : une commande reçue par la boutique est expédiée (pas « not_shipped »)');
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS $db");
}

echo $fail ? "shipment_status_pull_test: {$fail} FAILED\n" : "shipment_status_pull_test: OK\n";
exit($fail ? 1 : 0);
