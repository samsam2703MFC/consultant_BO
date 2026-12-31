<?php
/**
 * File « Wysyłka → sklep » : bail et accusé (repris de ProductionApp, tests/shipment_confirmation_test.php et
 * worker_leases_mysql_test.php ; ce que tests/shipment_version_flow_test.php ne couvre pas). Deux connexions sur une base
 * MariaDB locale jetable (TFB_TEST_DSN, défaut socket local), aucun réseau (send() remplacé) ; sans base : SKIPPED.
 *
 *   php tests/shipment_lease_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\ShipmentOutboxRepository;
use App\Services\Client\Order\ShipmentOutboxDispatcher;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$refused = static function (callable $f): string { try { $f(); return ''; } catch (\Throwable $e) { return $e->getMessage(); } };
$dsn = (getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4';
$connect = fn() => new PDO($dsn, getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
try { $pdo = $connect(); } catch (PDOException $e) { echo "shipment_lease_test: SKIPPED (pas de base)\n"; exit(0); }

$db = 'erp_expedition_lease_test';
$pdo->exec("DROP DATABASE IF EXISTS $db"); $pdo->exec("CREATE DATABASE $db CHARACTER SET utf8mb4"); $pdo->exec("USE $db");
try {
    $pdo->exec('CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(100), franchisee_uid VARCHAR(64) NULL, credentials TEXT NULL) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE customer_order (id INT PRIMARY KEY, id_customer INT, reference VARCHAR(64), status INT, update_status_date DATETIME NULL, shipment_key VARCHAR(21) NULL,
        franchise_receipt_locked TINYINT NOT NULL DEFAULT 0, franchise_delivered_at DATETIME NULL) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE webhook_outbox_shipments (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, shop_uid VARCHAR(64), url VARCHAR(500), event_id CHAR(64) UNIQUE, payload_json MEDIUMTEXT,
        status VARCHAR(16), attempts INT NOT NULL DEFAULT 0, next_try DATETIME, last_error VARCHAR(500) NULL, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB');
    $secret = str_repeat('ab', 32);
    $pdo->prepare("INSERT INTO customer VALUES (9, 'Sklep Test', 'shop-a', ?)")->execute([json_encode(['secret' => $secret])]);
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status) VALUES (1, 9, 'ORD-1', 1)");

    $other = $connect(); $other->exec("USE $db");
    $outbox = new ShipmentOutboxRepository($pdo);
    $outbox2 = new ShipmentOutboxRepository($other);
    $raw = '{"order_key":"ORD-1","products":[{"sku":"42","quantity":1}],"note":"Zażółć"}';
    $queue = static function (string $tag, string $shop = 'shop-a', ?string $json = null) use ($pdo, $outbox, $raw): int {
        $outbox->enqueue(['id_order' => 1, 'shop_uid' => $shop, 'url' => 'https://shop.example.invalid/x', 'event_id' => hash('sha256', $tag), 'payload_json' => $json ?? $raw]);
        return (int) $pdo->lastInsertId();
    };
    $row = static fn(int $id): array => $pdo->query("SELECT * FROM webhook_outbox_shipments WHERE id=$id")->fetch();
    $order = static fn(): int => (int) $pdo->query('SELECT status FROM customer_order WHERE id=1')->fetchColumn();
    $old = static fn(int $id) => $pdo->exec("UPDATE webhook_outbox_shipments SET updated_at=DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE id=$id");

    // 1. Accusé : une commande en attente avance, jamais un recul.
    foreach ([1 => 3, 2 => 2, 3 => 3, 5 => 5, 6 => 6] as $before => $after) {
        $pdo->exec("UPDATE customer_order SET status=$before");
        $id = $queue("ack-$before");
        $outbox->claim($id);
        $outbox->markSent($id);
        $check($order() === $after && $row($id)['status'] === 'sent' && $refused(fn() => $outbox->claimed($id)) === 'SHIPMENT_OWNERSHIP_LOST', "accusé, statut $before : devient $after, ligne envoyée et rendue");
    }

    // 2. Message d'une autre boutique ou d'une autre commande : rien ne change.
    $pdo->exec('UPDATE customer_order SET status=1');
    foreach ([['wrong-shop', $raw], ['shop-a', '{"order_key":"ORD-X"}']] as $i => [$shop, $json]) {
        $id = $queue("scope-$i", $shop, $json);
        $outbox->claim($id);
        $check($refused(fn() => $outbox->markSent($id)) === 'SHIPMENT_ORDER_NOT_FOUND' && $order() === 1 && $row($id)['status'] === 'processing', 'accusé hors de la commande : refusé, commande inchangée');
        $outbox->failPermanently($id, 'SHIPMENT_WORKER_FAILED');
    }

    // 3. La file ne peut pas être écrite : la commande revient aussi, la ligne se reporte.
    $id = $queue('rollback');
    $outbox->claim($id);
    $pdo->exec("CREATE TRIGGER fail_sent BEFORE UPDATE ON webhook_outbox_shipments FOR EACH ROW BEGIN IF NEW.status = 'sent' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixture'; END IF; END");
    $check($refused(fn() => $outbox->markSent($id)) !== '' && $order() === 1 && $row($id)['status'] === 'processing' && !$pdo->inTransaction(), 'échec local après l\'accusé : statut et file inchangés (une transaction)');
    $outbox->postpone($id, 1, 'SHIPMENT_WORKER_FAILED', 60);
    $check($row($id)['status'] === 'pending' && $row($id)['last_error'] === 'SHIPMENT_WORKER_FAILED', 'la ligne est reportée');
    $pdo->exec('DROP TRIGGER fail_sent');
    $pdo->exec("DELETE FROM webhook_outbox_shipments WHERE status <> 'sent'");

    // 4. Boutique qui traite le message, accusé perdu : le même JSON repart, sans second effet.
    $dispatcher = new class($outbox, new ClientRepository($pdo)) extends ShipmentOutboxDispatcher {
        public array $sent = []; public array $effects = []; public bool $dropAck = true;
        protected function send(array $row, string $secret): array
        {
            $this->sent[] = $row['payload_json'];
            $dup = isset($this->effects[$row['event_id']]);
            $this->effects[$row['event_id']] = true;
            return $this->dropAck ? [0, '', 28] : [200, json_encode($dup ? ['ok' => true, 'dup' => true] : ['status' => 'acknowledged']), 0];
        }
    };
    $id = $queue('lost');
    $r = $dispatcher->dispatchDue();
    $check($r['postponed'] === 1 && $row($id)['last_error'] === 'SHIPMENT_TRANSPORT_FAILED' && $order() === 1, 'accusé perdu : ligne reportée, commande encore en attente');
    $pdo->exec("UPDATE webhook_outbox_shipments SET next_try=NOW() WHERE id=$id");
    $dispatcher->dropAck = false;
    $r = $dispatcher->dispatchDue();
    $check($r['sent'] === 1 && $dispatcher->sent === [$raw, $raw] && count($dispatcher->effects) === 1 && $order() === 3, 'reprise : JSON identique, doublon accusé, un seul effet');

    // 5. Bail : worker lent toujours vivant, puis arrêté.
    $id = $queue('slow');
    $outbox->claim($id); $old($id);
    $check(!$outbox2->claim($id), 'worker lent encore connecté : la ligne ne lui est pas prise, même après le délai');
    $outbox->abandon($id);
    $check($outbox2->claim($id) && (int) $outbox2->claimed($id)['attempts'] === 2, 'worker arrêté : ligne reprise, une tentative de plus');
    $check($refused(fn() => $outbox->markSent($id)) === 'SHIPMENT_OWNERSHIP_LOST' && $row($id)['status'] === 'processing', 'accusé tardif du premier worker : refusé');
    $check($refused(fn() => $outbox2->postpone($id, 1, 'SHIPMENT_HTTP_FAILED', 60)) === 'SHIPMENT_OWNERSHIP_LOST', 'report avec un ancien numéro de tentative : refusé');
    $outbox2->postpone($id, 2, 'SHIPMENT_HTTP_FAILED', 60);
    $check($row($id)['status'] === 'pending', 'le second worker garde la main');

    // 6. Dernière tentative interrompue : erreur visible, pas un envoi de plus. Diagnostic sans secret.
    $id = $queue('exhausted');
    $pdo->exec("UPDATE webhook_outbox_shipments SET status='processing', attempts=" . ShipmentOutboxRepository::MAX_ATTEMPTS . ", last_error='" . ShipmentOutboxRepository::LEASE_MARKER . "' WHERE id=$id"); $old($id);
    $check(!$outbox2->claim($id) && $row($id)['status'] === 'failed' && $row($id)['last_error'] === 'SHIPMENT_LEASE_EXHAUSTED', 'dernière tentative interrompue : échec visible');
    $id = $queue('inspected');
    $outbox->claim($id);
    $inspect = json_encode($outbox->inspect());
    $check(str_contains($inspect, '"active":true') && !str_contains($inspect, $secret) && !str_contains($inspect, 'example.invalid') && !str_contains($inspect, 'ORD-1'), 'diagnostic : ni clé, ni adresse, ni contenu');
    $outbox->abandon($id);
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS $db");
}
echo $fail ? "shipment_lease_test: $fail FAILED\n" : "shipment_lease_test: OK\n";
exit($fail ? 1 : 0);
