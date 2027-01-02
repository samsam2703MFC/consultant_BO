<?php
/**
 * Wysyłka → sklep : livraisons versionnées et groupées par WDT (repris de ProductionApp, tests/shipment_version_flow_test.php
 * et worker_leases_mysql_test.php), sur une base MariaDB locale jetable (TFB_TEST_DSN, défaut socket local) avec la
 * migration 280. Aucun réseau : l'envoi HTTP est remplacé (send() stub) ; sans base : SKIPPED.
 * 1. Wyślij dzień : WDT rattaché aux commandes en attente, commandes « W transporcie », UNE livraison (order_keys, toutes
 *    les lignes avec palette), franchise_shipment, event_id ; un second passage est refusé ; un second départ ne reprend rien.
 * 2. File : bail par verrou de connexion (deux connexions), accusé → « sent » sans recul du statut.
 * 3. Archive « Wyślij ponownie dane z WDT » : version 2, même clé et même composition, lignes relues, version 1 intacte ;
 *    échec de la file → rien ne change.
 * 4. Réception chez la boutique (409 DELIVERY_LOCKED) : verrou local ; plus de version, d'édition, de suppression, de WDT.
 * 5. Ancien envoi (sans clé) : renvoi au format d'une commande ; refusé si le WDT porte une autre référence.
 * 6. « Powiadom sklep » (WDT d'avant le statut automatique) : tout le WDT, journal ; palette manquante → refus, rien en file.
 * 7. Archive : livraison, dernier état de la file ; recoverReviewed / inspect.
 *
 *   php tests/shipment_version_flow_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\OrderChangelogRepository;
use App\Repositories\Client\Order\OrderRepository;
use App\Repositories\Client\Order\ShipmentOutboxRepository;
use App\Repositories\Document\Cmr\CMRRepository;
use App\Repositories\Document\Wdt\WDTProductRepository;
use App\Repositories\Shipping\Carrier\ProductCarrierRepository;
use App\Repositories\Shipping\Carrier\ProductCarrierVehicleRepository;
use App\Repositories\Shipping\Log\ShippingLogRepository;
use App\Services\Client\Order\InTransitPusher;
use App\Services\Client\Order\OrderFulfilmentService;
use App\Services\Client\Order\ShipmentOutboxDispatcher;
use App\Services\Workshop\Migration\MigrationRunner;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$root = dirname(__DIR__);
$refused = static function (callable $f): string { try { $f(); return ''; } catch (\Throwable $e) { return $e->getMessage(); } };

$dsn = (getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4';
$connect = fn() => new PDO($dsn, getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
try { $pdo = $connect(); } catch (PDOException $e) { echo "shipment_version_flow_test: SKIPPED (pas de base)\n"; exit(0); }

$db = 'erp_shipment_flow_test';
$pdo->exec("DROP DATABASE IF EXISTS $db"); $pdo->exec("CREATE DATABASE $db"); $pdo->exec("USE $db");
try {
    // Schéma minimal (colonnes lues par ces classes) ; customer_order en utf8mb3_polish_ci comme une base ancienne.
    $pdo->exec("CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(100), franchisee_uid VARCHAR(64) NULL, credentials TEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE customer_order (id INT AUTO_INCREMENT PRIMARY KEY, id_customer INT, reference VARCHAR(64) NULL, invoice_num VARCHAR(64) NULL, status INT NOT NULL DEFAULT 1,
        order_description VARCHAR(255) NULL, expected_shipping_date DATETIME NULL, create_order_date DATETIME NULL, update_status_date DATETIME NULL, id_proforma INT NULL, id_wdt INT NULL, is_freebie TINYINT NULL)
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_polish_ci");
    $pdo->exec("CREATE TABLE customer_order_status_type (id INT PRIMARY KEY, name VARCHAR(64)) ENGINE=InnoDB");
    // Archive : statut de l'e-mail avec le WZ (shipment_notice), lu par OrderRepository::getArchived.
    $pdo->exec("CREATE TABLE communication_message (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, message_type VARCHAR(64), id_customer INT NULL, id_wdt INT NULL, status VARCHAR(20)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_order_changelog (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, id_user INT NULL, action_type VARCHAR(20), source VARCHAR(20), changed_fields TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_order_product (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, id_product INT, quantity_carton INT) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE final_product (id INT PRIMARY KEY, ppc INT, weight INT) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_wdt (id INT PRIMARY KEY, id_customer INT, doc_num VARCHAR(50)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_wdt_product (id INT AUTO_INCREMENT PRIMARY KEY, id_document_wdt INT, id_palette INT NULL, id_product INT, name VARCHAR(100), quantity INT, ppc INT, price_carton DECIMAL(10,2)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE shipment_log (id INT AUTO_INCREMENT PRIMARY KEY, id_wdt INT, id_customer INT, shipment_date DATE, id_cmr INT NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_cmr (id INT PRIMARY KEY, id_carrier INT, id_carrier_vehicle INT) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE carrier (id INT PRIMARY KEY, name VARCHAR(100), phone VARCHAR(30)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE carrier_vehicle (id INT PRIMARY KEY, regis_num VARCHAR(20), driver_phone VARCHAR(30)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_invoice (id INT PRIMARY KEY, id_customer INT, doc_num VARCHAR(50)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE webhook_outbox_shipments (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, shop_uid VARCHAR(64), url VARCHAR(500), event_id CHAR(64) UNIQUE, payload_json MEDIUMTEXT,
        status VARCHAR(16), attempts INT NOT NULL DEFAULT 0, next_try DATETIME, last_error VARCHAR(500) NULL, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    foreach (MigrationRunner::splitStatements((string) file_get_contents($root . '/migrations/tfb/280_shipment_versions_grouped.sql')) as $sql) $pdo->exec($sql);
    $check((string) $pdo->query("SELECT name FROM customer_order_status_type WHERE id=6")->fetchColumn() === 'Przyjęte przez sklep', 'migration 280 appliquée (statut 6, colonnes, franchise_shipment)');

    $secret = str_repeat('ab', 32);
    $creds = json_encode(['secret' => $secret, 'webhooks_base_url' => 'https://shop.example.invalid/']);
    $pdo->prepare("INSERT INTO customer VALUES (9, 'Sklep Test', 'shop-9', ?), (8, 'Hurt bez sklepu', NULL, NULL)")->execute([$creds]);
    $pdo->exec("INSERT INTO carrier VALUES (1, 'Trans Test', '+48 000'); INSERT INTO carrier_vehicle VALUES (1, 'WGM TEST1', '+48 111'); INSERT INTO document_cmr VALUES (1, 1, 1)");
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date) VALUES
        (1, 9, 'ORD-1', 1, '2026-12-28 00:00:00'), (2, 9, 'ORD-2', 1, '2026-12-28 00:00:00'), (3, 9, NULL, 1, '2026-12-28 00:00:00'), (4, 8, 'H-4', 1, '2026-12-28 00:00:00')");

    $orders = new OrderRepository($pdo); $wdt = new WDTProductRepository($pdo); $outbox = new ShipmentOutboxRepository($pdo); $clients = new ClientRepository($pdo);
    $pusher = new InTransitPusher($orders, $wdt, $clients, new ShippingLogRepository($pdo), new CMRRepository($pdo), new ProductCarrierRepository($pdo), new ProductCarrierVehicleRepository($pdo), $outbox);
    $fulfilment = new OrderFulfilmentService($orders, new OrderChangelogRepository($pdo), $pusher,
        (new ReflectionClass(App\Services\Document\ProformaService::class))->newInstanceWithoutConstructor(), new App\Core\TransactionManager($pdo));
    $replies = [];
    $dispatcher = new class($outbox, $clients, $replies) extends ShipmentOutboxDispatcher {
        public array $sent = [];
        public function __construct($o, $c, public array $replies) { parent::__construct($o, $c); }
        protected function send(array $row, string $secret): array { $this->sent[] = $row; return array_shift($this->replies) ?? [200, '{"status":"acknowledged"}', 0]; }
    };
    $status = fn(int $id) => (int) $pdo->query("SELECT status FROM customer_order WHERE id=$id")->fetchColumn();
    $col = fn(string $sql) => $pdo->query($sql)->fetchColumn();

    // 1. Wyślij dzień (transaction des documents simulée : WDT, journal d'expédition, statut).
    $pdo->exec("INSERT INTO document_wdt VALUES (10, 9, 'WDT/10/2026')");
    $pdo->exec("INSERT INTO shipment_log (id, id_wdt, id_customer, shipment_date, id_cmr) VALUES (500, 10, 9, '2026-12-28', 1)");
    $pdo->exec("INSERT INTO document_wdt_product (id_document_wdt, id_palette, id_product, name, quantity, ppc, price_carton) VALUES
        (10, 123, 42, 'Croissant', 2, 8, 12.50), (10, 456, 42, 'Croissant', 1, 8, 0), (10, 123, 43, 'Bagietka', 3, 4, 7.00)");
    $orders->updateWdtIdByShippingDateAndCustomer(10, '2026-12-28', 9);
    $shipped = $fulfilment->markShippedByWdt(10, 'Wyślij dzień');
    $check($shipped === [1, 2, 3] && $status(1) === 3 && $status(4) === 1, 'Wyślij dzień : commandes du client « W transporcie », autre client intact');
    $notices = $fulfilment->queueShopNotices($orders->idsByWdt(10));
    $check($notices === [['id_order' => 1, 'status' => 'queued', 'code' => null], ['id_order' => 2, 'status' => 'queued', 'code' => null],
        ['id_order' => 3, 'status' => 'not_integrated', 'code' => 'NOT_IN_SHIPMENT']], 'une livraison : ORD-1 et ORD-2 en file, commande sans référence hors livraison');
    $check((int) $col('SELECT COUNT(*) FROM webhook_outbox_shipments') === 1 && (int) $col('SELECT id_order FROM webhook_outbox_shipments') === 1, 'un seul message, porté par la commande tête');
    $row = $pdo->query('SELECT * FROM webhook_outbox_shipments WHERE id=1')->fetch();
    $first = json_decode($row['payload_json'], true);
    echo 'payload : ' . $row['payload_json'] . "\n";
    $check($first['shipment_key'] === '500' && $first['wdt_number'] === 'WDT/10/2026' && $first['order_keys'] === ['ORD-1', 'ORD-2'] && $first['order_key'] === 'ORD-1' && $first['revision'] === 1,
        'payload : clé = journal d\'expédition, numéro WDT, order_keys, révision 1');
    $check(count($first['products']) === 3 && array_column($first['products'], 'pallet_id') === ['123', '123', '456'] && array_column($first['products'], 'line_key') === ['0', '1', '2']
        && array_column($first['products'], 'sku') === ['42', '43', '42'] && $first['products'][0]['id_unit'] === 5, 'toutes les lignes du WDT, sans regroupement, palette et line_key');
    $check($first['expected_date'] === '2026-12-28' && $first['carrier'] === ['name' => 'Trans Test', 'phone' => '+48 000', 'driver_phone' => '+48 111', 'regis_num' => 'WGM TEST1'], 'date prévue et transporteur du CMR');
    $check($row['event_id'] === hash('sha256', 'shop-9|delivery:500|1') && $row['url'] === 'https://shop.example.invalid/webhooks/material-orders/shipment/sent' && $row['status'] === 'pending', 'event_id, adresse de la boutique, en attente');
    $check($pdo->query("SELECT id, shipment_key, shipment_revision, shipment_stage FROM customer_order WHERE id IN (1,2,3) ORDER BY id")->fetchAll()
        === [['id' => 1, 'shipment_key' => '500', 'shipment_revision' => 1, 'shipment_stage' => 'IN_TRANSIT'], ['id' => 2, 'shipment_key' => '500', 'shipment_revision' => 1, 'shipment_stage' => 'IN_TRANSIT'],
            ['id' => 3, 'shipment_key' => null, 'shipment_revision' => 0, 'shipment_stage' => 'NEW']], 'commandes de la livraison : clé et révision');
    $check($pdo->query('SELECT shipment_key, id_shipment_log, id_wdt, id_invoice, id_lead_order, shop_uid FROM franchise_shipment')->fetchAll()
        === [['shipment_key' => '500', 'id_shipment_log' => 500, 'id_wdt' => 10, 'id_invoice' => null, 'id_lead_order' => 1, 'shop_uid' => 'shop-9']], 'franchise_shipment : livraison du WDT');
    $again = $fulfilment->queueShopNotices([1, 2]);
    $check($again[0]['status'] === 'error' && $again[0]['code'] === 'SHIPMENT_REJECTED' && (int) $col('SELECT COUNT(*) FROM webhook_outbox_shipments') === 1, 'second passage : refusé, aucun doublon');
    $orders->updateWdtIdByShippingDateAndCustomer(11, '2026-12-28', 9);
    $check($orders->idsByWdt(11) === [] && $orders->idsByWdt(10) === [1, 2, 3], 'second départ le même jour : aucune commande déjà partie rattachée (WDT_WITHOUT_ORDERS)');
    $check($fulfilment->queueShopNotices([4])[0] === ['id_order' => 4, 'status' => 'error', 'code' => 'MISSING_INVOICE'], 'commande sans WDT : MISSING_INVOICE (comme avant)');

    // 2. File : bail (deux connexions), accusé.
    $other = $connect(); $other->exec("USE $db");
    $outbox2 = new ShipmentOutboxRepository($other);
    $check($outbox->claim(1) && !$outbox2->claim(1), 'ligne louée : un second worker ne la prend pas');
    $check($outbox2->fetchDue() === [] && $outbox2->inspect()['processing'][0]['active'] === true, 'bail actif : pas due ailleurs, inspect le montre');
    $outbox->abandon(1);
    $pdo->exec("UPDATE webhook_outbox_shipments SET status='pending', attempts=0 WHERE id=1");
    $r = $dispatcher->dispatchDue();
    $check($r === ['sent' => 1, 'postponed' => 0, 'failed' => 0, 'busy' => 0, 'errors' => 0] && $col('SELECT status FROM webhook_outbox_shipments WHERE id=1') === 'sent'
        && $col('SELECT last_error FROM webhook_outbox_shipments WHERE id=1') === null && $status(1) === 3, 'accusé : « sent », statut inchangé');
    $check($dispatcher->sent[0]['payload_json'] === $row['payload_json'], 'JSON enregistré envoyé tel quel');
    $pdo->exec('UPDATE customer_order SET status=2 WHERE id=3');
    $pdo->exec("INSERT INTO webhook_outbox_shipments (id_order, shop_uid, url, event_id, payload_json, status, attempts, next_try, last_error, created_at, updated_at)
        VALUES (3, 'shop-9', 'x', '" . str_repeat('c', 64) . "', '{\"order_key\":\"\"}', 'processing', 1, NOW(), '" . ShipmentOutboxRepository::LEASE_MARKER . "', NOW(), NOW())");
    $pdo->exec('UPDATE customer_order SET status=3 WHERE id=3');

    // 3. Archive : nouvelle version.
    $pdo->exec("UPDATE document_wdt_product SET quantity=5, id_palette=789 WHERE name='Bagietka'");
    $res = $fulfilment->notifyShop(2, 'Wyślij ponownie dane z WDT');
    $v2row = $pdo->query('SELECT * FROM webhook_outbox_shipments WHERE id_order=1 ORDER BY id DESC LIMIT 1')->fetch();
    $v2 = json_decode($v2row['payload_json'], true);
    $check($res['mode'] === 'resend' && $v2['revision'] === 2 && $v2['shipment_key'] === '500' && $v2['order_keys'] === ['ORD-1', 'ORD-2'] && $v2row['event_id'] === hash('sha256', 'shop-9|delivery:500|2'),
        'renvoi depuis ORD-2 : version 2 de toute la livraison, même clé, même composition');
    $bag = array_values(array_filter($v2['products'], fn($p) => $p['name'] === 'Bagietka'))[0];
    $check($bag['quantity'] === 5 && $bag['pallet_id'] === '789', 'lignes relues dans le WDT (quantité, palette)');
    $check($col('SELECT payload_json FROM webhook_outbox_shipments WHERE id=1') === $row['payload_json'], 'version 1 intacte');
    $check((int) $col('SELECT COUNT(*) FROM customer_order WHERE id IN (1,2) AND shipment_revision=2') === 2, 'révision 2 sur les deux commandes');
    $pdo->exec("CREATE TRIGGER fail_queue BEFORE INSERT ON webhook_outbox_shipments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixture'");
    $check($refused(fn() => $pusher->pushInTransit(1)) !== '' && (int) $col('SELECT MAX(shipment_revision) FROM customer_order') === 2 && (int) $col('SELECT COUNT(*) FROM webhook_outbox_shipments') === 3,
        'échec de la file : révision et file inchangées (une transaction)');
    $pdo->exec('DROP TRIGGER fail_queue');
    $check($refused(fn() => $fulfilment->notifyShop(3, 'x')) === 'MISSING_INVOICE', 'commande du WDT hors livraison, sans référence : pas de renvoi');
    $check($refused(fn() => $orders->update(1, ['id_wdt' => 11])) === 'Nie można zmienić składu wysłanej dostawy.' && $orders->update(1, ['order_description' => 'uwaga']) === true,
        'livraison envoyée : WDT figé, description modifiable');

    // 4. Réception commencée chez la boutique (409) : verrou local.
    $dispatcher->replies = [[409, '{"status":"error","description":"DELIVERY_LOCKED"}', 0]];
    $r = $dispatcher->dispatchDue();
    $check($r['failed'] === 1 && $col("SELECT last_error FROM webhook_outbox_shipments WHERE id_order=1 ORDER BY id DESC LIMIT 1") === 'DELIVERY_LOCKED'
        && (int) $col('SELECT COUNT(*) FROM customer_order WHERE shipment_key=\'500\' AND franchise_receipt_locked=1') === 2, '409 DELIVERY_LOCKED : erreur définitive, réception verrouillée sur la livraison');
    $check($refused(fn() => $pusher->pushInTransit(2)) === 'ORDER_ALREADY_DELIVERED', 'plus de nouvelle version');
    $check($refused(fn() => $orders->update(2, ['order_description' => 'x'])) === 'ORDER_ALREADY_DELIVERED' && $refused(fn() => $orders->delete(2)) === 'ORDER_ALREADY_DELIVERED', 'commande ni modifiable ni supprimable');
    $check($refused(fn() => $wdt->updatePrice(10, 42, '1.00', null, fn() => null, fn() => null)) === 'ORDER_ALREADY_DELIVERED' && $wdt->isReceivedByShop(10), 'lignes du WDT figées');

    // 5. Ancien envoi (sans clé, sans version).
    $pdo->exec("INSERT INTO document_wdt VALUES (20, 9, 'WDT/20/2026'); INSERT INTO shipment_log (id, id_wdt, id_customer, shipment_date) VALUES (600, 20, 9, '2026-12-20')");
    $pdo->exec("INSERT INTO document_wdt_product (id_document_wdt, id_palette, id_product, name, quantity, ppc, price_carton) VALUES (20, NULL, 42, 'Croissant', 1, 8, 12.50)");
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date, id_wdt) VALUES (5, 9, 'ORD-5', 3, '2026-12-20', 20)");
    $pdo->exec("INSERT INTO webhook_outbox_shipments (id_order, shop_uid, url, event_id, payload_json, status, attempts, next_try, created_at, updated_at)
        VALUES (5, 'shop-9', 'x', '" . str_repeat('d', 64) . "', '{\"order_key\":\"ORD-5\"}', 'sent', 1, NOW(), NOW(), NOW())");
    $res = $fulfilment->notifyShop(5, 'Wyślij ponownie dane z WDT');
    $legacy = $pdo->query('SELECT * FROM webhook_outbox_shipments WHERE id_order=5 ORDER BY id DESC LIMIT 1')->fetch();
    $lp = json_decode($legacy['payload_json'], true);
    $check($res['mode'] === 'resend' && !isset($lp['shipment_key']) && $lp['order_key'] === 'ORD-5' && $lp['revision'] === 1 && $lp['products'][0]['pallet_id'] === null
        && $legacy['event_id'] === hash('sha256', 'shop-9|ORD-5|1') && $lp['carrier']['name'] === 'Produkcja', 'ancien envoi : format d\'une commande, révision 1, transporteur par défaut');
    $check($col('SELECT shipment_key FROM customer_order WHERE id=5') === null && (int) $col('SELECT shipment_revision FROM customer_order WHERE id=5') === 1, 'ancien envoi : sans clé, révision 1');
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date, id_wdt) VALUES (6, 9, 'ORD-6', 3, '2026-12-20', 20)");
    $check($refused(fn() => $fulfilment->notifyShop(5, 'x')) === 'Niejednoznaczny WDT historycznej wysyłki.', 'ancien WDT à deux références : refusé');

    // 6. « Powiadom sklep » : WDT d'avant le statut automatique (commande « Oczekujące » avec WDT).
    $pdo->exec("INSERT INTO document_wdt VALUES (30, 9, 'WDT/30/2026'); INSERT INTO shipment_log (id, id_wdt, id_customer, shipment_date) VALUES (700, 30, 9, '2026-12-18')");
    $pdo->exec("INSERT INTO document_wdt_product (id_document_wdt, id_palette, id_product, name, quantity, ppc, price_carton) VALUES (30, 5, 42, 'Croissant', 1, 8, 12.50)");
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date, id_wdt) VALUES (7, 9, 'ORD-7', 1, '2026-12-18', 30), (8, 9, 'ORD-8', 1, '2026-12-18', 30)");
    $res = $fulfilment->notifyShop(8, 'Oznacz jako wysłane i powiadom');
    $p7 = json_decode((string) $col('SELECT payload_json FROM webhook_outbox_shipments WHERE id_order=7'), true);
    $check($res === ['mode' => 'first', 'order_ids' => [7, 8]] && $status(7) === 3 && $status(8) === 3 && $p7['order_keys'] === ['ORD-7', 'ORD-8'] && $p7['shipment_key'] === '700',
        'Powiadom sklep : tout le WDT en une livraison, commandes « W transporcie »');
    $check((int) $col("SELECT COUNT(*) FROM customer_order_changelog WHERE id_order IN (7,8) AND changed_fields LIKE '%Oznacz jako%'") === 2, 'journal des commandes passées « W transporcie »');
    $pdo->exec("INSERT INTO document_wdt VALUES (40, 9, 'WDT/40/2026'); INSERT INTO shipment_log (id, id_wdt, id_customer, shipment_date) VALUES (800, 40, 9, '2026-12-29')");
    $pdo->exec("INSERT INTO document_wdt_product (id_document_wdt, id_palette, id_product, name, quantity, ppc, price_carton) VALUES (40, NULL, 42, 'Croissant', 1, 8, 12.50)");
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date, id_wdt) VALUES (9, 9, 'ORD-9', 3, '2026-12-29', 40)");
    $n = $fulfilment->queueShopNotices([9]);
    $check($n[0]['code'] === 'SHIPMENT_REJECTED' && str_starts_with($n[0]['message'], 'Uzupełnij numer palety') && (int) $col('SELECT COUNT(*) FROM webhook_outbox_shipments WHERE id_order=9') === 0
        && $col('SELECT shipment_key FROM customer_order WHERE id=9') === null, 'ligne WDT sans palette : avis refusé avec le message, rien en file');
    $pdo->exec('UPDATE document_wdt_product SET id_palette=9 WHERE id_document_wdt=40');
    $check($fulfilment->notifyShop(9, 'x')['mode'] === 'first' && $col('SELECT shipment_key FROM customer_order WHERE id=9') === '800', 'palette ajoutée : « Wyślij dane z WDT » envoie le WDT');

    // 6a. « Zrealizowane » (chauffeur) avant tout avis à la boutique : envoi encore possible, statut gardé.
    $pdo->exec("INSERT INTO document_wdt VALUES (45, 9, 'WDT/45/2026'); INSERT INTO shipment_log (id, id_wdt, id_customer, shipment_date) VALUES (850, 45, 9, '2026-12-30')");
    $pdo->exec("INSERT INTO document_wdt_product (id_document_wdt, id_palette, id_product, name, quantity, ppc, price_carton) VALUES (45, 9, 42, 'Croissant', 1, 8, 12.50)");
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date, id_wdt, update_status_date) VALUES (10, 9, 'ORD-10', 2, '2026-12-30', 45, '2026-12-30 08:00:00'), (11, 9, 'ORD-11', 2, '2026-12-30', 45, '2026-12-30 08:00:00')");
    $page = new class { public function view(string $n): void {} public function render(array $vars): string { extract($vars); ob_start(); include dirname(__DIR__) . '/App/Views/client/order/archive.view.php'; return (string) ob_get_clean(); } };
    defined('ROOT') || define('ROOT', '/erp');
    $archive = fn() => $page->render(['groups' => [['wdt_id' => 45, 'weight' => 0, 'orders' => array_values(array_filter($orders->getArchived(), fn($o) => in_array((int) $o['id'], [10, 11], true)))]], 'clients' => [],
        'filters' => ['client_id' => '', 'date_from' => '', 'date_to' => '', 'document' => '', 'sort' => 'shipping_date', 'direction' => 'desc']]);
    $check(str_contains($archive(), 'data-resend-wdt="10"'), 'archive : « Wyślij dane z WDT » pour une commande terminée dont la boutique ne sait rien');
    $check($fulfilment->notifyShop(10, 'x')['mode'] === 'first' && $status(10) === 2 && $status(11) === 2 && $col('SELECT update_status_date FROM customer_order WHERE id=10') === '2026-12-30 08:00:00'
        && json_decode((string) $col('SELECT payload_json FROM webhook_outbox_shipments WHERE id_order=10'), true)['order_keys'] === ['ORD-10', 'ORD-11'], 'commande terminée : la boutique reçoit la livraison, le statut et sa date restent');
    $check(!str_contains($archive(), 'data-resend-wdt="10"') && $refused(fn() => $fulfilment->notifyShop(10, 'x')) !== null, 'un seul envoi : plus de bouton, plus de second message');

    // 6a bis. Prix corrigé sur le WDT après l'avis : la boutique a l'ancien prix jusqu'au nouvel envoi.
    $check($wdt->orderWithOldShopPrices(40) === null, 'WDT inchangé : la boutique a les bons prix');
    $pdo->exec('UPDATE document_wdt_product SET price_carton=13.10 WHERE id_document_wdt=40');
    $check($wdt->orderWithOldShopPrices(40) === 9, 'prix corrigé : la page du WDT propose le nouvel envoi');
    $check($fulfilment->notifyShop(9, 'x')['mode'] === 'resend' && $wdt->orderWithOldShopPrices(40) === null
        && json_decode((string) $col('SELECT payload_json FROM webhook_outbox_shipments WHERE id_order=9 ORDER BY id DESC LIMIT 1'), true)['products'][0]['price_net'] === '13.10', 'nouvelle version en file : nouveau prix');
    // Livraison confirmée par le chauffeur avant la réception par la boutique : la correction part encore, le statut reste.
    $pdo->exec('UPDATE document_wdt_product SET price_carton=14.20 WHERE id_document_wdt=45');
    $check($wdt->orderWithOldShopPrices(45) === 10 && $fulfilment->notifyShop(10, 'x')['mode'] === 'resend' && $status(10) === 2 && $status(11) === 2 && $wdt->orderWithOldShopPrices(45) === null
        && json_decode((string) $col('SELECT payload_json FROM webhook_outbox_shipments WHERE id_order=10 ORDER BY id DESC LIMIT 1'), true)['revision'] === 2, 'commande terminée, prix corrigé : version 2 en file, statut gardé');
    $check($refused(fn() => $fulfilment->notifyShop(10, 'x')) !== null, 'rien de changé depuis : pas de version inutile');
    // Message d'avant les livraisons groupées : une ligne par produit, sommée sur les palettes.
    $pdo->exec("INSERT INTO document_wdt VALUES (46, 9, 'WDT/46/2026')");
    $pdo->exec("INSERT INTO document_wdt_product (id_document_wdt, id_palette, id_product, name, quantity, ppc, price_carton) VALUES (46, 1, 42, 'Croissant', 2, 8, 12.50), (46, 2, 42, 'Croissant', 3, 8, 12.50)");
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date, id_wdt) VALUES (12, 9, 'ORD-12', 3, '2026-12-20', 46)");
    $pdo->exec("INSERT INTO webhook_outbox_shipments (id_order, shop_uid, url, event_id, payload_json, status, attempts, next_try, created_at, updated_at)
        VALUES (12, 'shop-9', 'x', '" . str_repeat('e', 64) . "', '{\"order_key\":\"ORD-12\",\"products\":[{\"sku\":42,\"quantity\":5,\"price_net\":12.5}]}', 'sent', 1, NOW(), NOW(), NOW())");
    $check($wdt->orderWithOldShopPrices(46) === null, 'ancien message, prix inchangé sur deux palettes : pas de fausse alerte');
    $pdo->exec('UPDATE document_wdt_product SET price_carton=13 WHERE id_document_wdt=46');
    $check($wdt->orderWithOldShopPrices(46) === 12, 'ancien message, prix corrigé : signalé');
    $pdo->exec('UPDATE customer_order SET status=2 WHERE id=12');
    $check($wdt->orderWithOldShopPrices(46) === null, 'ancien message, commande terminée : plus de nouvel envoi possible, pas de bouton');
    $pdo->exec('DELETE FROM customer_order WHERE id=12'); $pdo->exec('DELETE FROM webhook_outbox_shipments WHERE id_order=12');
    $check($wdt->orderWithOldShopPrices(99) === null, 'boutique jamais prévenue : rien à signaler');

    // 6b. Commande du jour décochée dans l'assistant : ni WDT, ni statut, ni avis ; elle part avec le WDT suivant.
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date) VALUES
        (61, 9, 'ORD-61', 1, '2027-01-04 00:00:00'), (62, 9, 'ORD-62', 1, '2027-01-04 00:00:00'), (63, 8, 'H-63', 1, '2027-01-04 00:00:00'), (64, 9, 'ORD-64', 5, '2027-01-04 00:00:00')");
    foreach ([[60, 1000], [61, 1001]] as [$w, $sl]) {
        $pdo->exec("INSERT INTO document_wdt VALUES ($w, 9, 'WDT/$w/2027'); INSERT INTO shipment_log (id, id_wdt, id_customer, shipment_date) VALUES ($sl, $w, 9, '2027-01-04');
            INSERT INTO document_wdt_product (id_document_wdt, id_palette, id_product, name, quantity, ppc, price_carton) VALUES ($w, 7, 42, 'Croissant', 1, 8, 12.50)");
    }
    $check(array_map('intval', array_column($orders->ordersForWdt(9, '2027-01-04'), 'id')) === [61, 62], 'assistant : commandes du client que prendra le WDT du jour');
    $orders->updateWdtIdByShippingDateAndCustomer(60, '2027-01-04', 9, [62, 0]);
    $check($fulfilment->markShippedByWdt(60, 'x') === [61] && $col('SELECT id_wdt FROM customer_order WHERE id=62') === null && $status(62) === 1, 'commande décochée : reste ouverte, sans WDT');
    $fulfilment->queueShopNotices($orders->idsByWdt(60));
    $check(json_decode((string) $col('SELECT payload_json FROM webhook_outbox_shipments WHERE id_order=61'), true)['order_keys'] === ['ORD-61'] && (int) $col('SELECT COUNT(*) FROM webhook_outbox_shipments WHERE id_order=62') === 0,
        'boutique : seulement les commandes parties');
    $check(array_map('intval', array_column($orders->ordersForWdt(9, '2027-01-04'), 'id')) === [62], 'commandes déjà parties hors du choix suivant');
    $orders->updateWdtIdByShippingDateAndCustomer(61, '2027-01-04', 9);
    $fulfilment->markShippedByWdt(61, 'x');
    $check($fulfilment->queueShopNotices([62])[0]['status'] === 'queued' && $status(62) === 3 && $col('SELECT shipment_key FROM customer_order WHERE id=62') === '1001', 'WDT suivant : la commande laissée part, annoncée à la boutique');
    $service = (string) file_get_contents($root . '/App/Services/Shipping/ShippingService.php');
    $check(strpos($service, 'if ($day && !array_diff($day, $excluded) &&') < strpos($service, '$invoiced = $this->setAsideInvoiced(') && strpos($service, '$invoiced = $this->setAsideInvoiced(') < strpos($service, '$this->transactionManager->execute($create)') && str_contains($service, "\$data['id_customer'], \$excluded)"),
        'Wyślij dzień : choix appliqué au WDT, refus avant tout document si plus aucune commande');

    // 7. Archive et outils de la file.
    $arch = array_column($orders->getArchived(), null, 'id');
    $check($arch[1]['shipment_sync_status'] === 'failed' && $arch[1]['shipment_sync_error'] === 'DELIVERY_LOCKED' && $arch[2]['shipment_sync_status'] === 'failed' && (int) $arch[2]['id_lead_order'] === 1,
        'archive : dernier état de la livraison, aussi pour une commande non tête');
    $check($arch[8]['shipment_sync_status'] === 'pending' && (int) $arch[8]['integrated_customer'] === 1 && $arch[3]['shipment_sync_status'] === 'processing', 'archive : en attente, client intégré');
    // Rendu de l'archive (regroupement du contrôleur : livraison, sinon WDT, sinon commande).
    $groups = [];
    foreach ($orders->getArchived() as $o) {
        $k = !empty($o['shipment_key']) ? 'shipment-' . $o['shipment_key'] : (!empty($o['id_wdt']) ? 'wdt-' . $o['id_wdt'] : 'order-' . $o['id']);
        $groups[$k] ??= ['wdt_id' => $o['id_wdt'], 'orders' => [], 'weight' => 0];
        $groups[$k]['orders'][] = $o;
    }
    defined('ROOT') || define('ROOT', '/erp');
    $page = new class { public function view(string $n): void {} public function render(array $vars): string { extract($vars); ob_start(); include dirname(__DIR__) . '/App/Views/client/order/archive.view.php'; return (string) ob_get_clean(); } };
    $html = $page->render(['groups' => array_values($groups), 'clients' => [], 'filters' => ['client_id' => '', 'date_from' => '', 'date_to' => '', 'document' => '', 'sort' => 'shipping_date', 'direction' => 'desc']]);
    $check(str_contains($html, 'data-resend-wdt="8"') || str_contains($html, 'data-resend-wdt="7"'), 'archive : « Wyślij ponownie całą dostawę » pour la livraison ouverte (WDT 30)');
    $check(!str_contains($html, 'data-resend-wdt="1"') && !str_contains($html, 'data-resend-wdt="2"') && str_contains($html, 'Sklep rozpoczął przyjęcie'), 'archive : livraison verrouillée par la boutique, sans bouton');
    $check(str_contains($html, 'Wysyłka danych : błąd — ponów po sprawdzeniu (DELIVERY_LOCKED) · wersja 2') && str_contains($html, 'Wysyłka danych : oczekuje · wersja 1'), 'archive : état de la file et version à côté de la commande');
    $check(!str_contains($html, 'data-resend-wdt="3"') && (bool) preg_match('/data-resend-wdt="5"><i class="bi bi-arrow-repeat me-1"><\/i>Wyślij ponownie dane z WDT/', $html),
        'archive : bouton par commande pour un ancien envoi (ORD-5), aucun sans référence franchise');
    $stale = (int) $col("SELECT id FROM webhook_outbox_shipments WHERE id_order=3");
    $pdo->exec("UPDATE webhook_outbox_shipments SET last_error=NULL, updated_at=DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE id=$stale");
    $check($outbox->fetchDue() !== [] && !in_array($stale, array_map('intval', array_column($outbox->fetchDue(), 'id')), true), 'ancienne ligne « processing » sans bail : jamais reprise seule');
    $check($outbox2->recoverReviewed($stale) && $col("SELECT status FROM webhook_outbox_shipments WHERE id=$stale") === 'pending', 'recoverReviewed : rendue à la file après vérification');
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS $db");
}

echo $fail ? "shipment_version_flow_test: {$fail} FAILED\n" : "shipment_version_flow_test: OK\n";
exit($fail ? 1 : 0);
