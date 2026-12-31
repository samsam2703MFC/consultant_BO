<?php
/**
 * Réclamations de livraison par palette (repris de ProductionApp : ComplaintService::insertFromCollector,
 * tests/pallet_claim_import_test.php), sur une base MariaDB locale jetable (TFB_TEST_DSN, défaut socket local) avec les
 * migrations 280 et 282. Aucun réseau : ComplaintCollectorService::httpPostJson est remplacé (réponses écrites ici) ;
 * aucune notification réelle (service remplacé) ; sans base : SKIPPED.
 * 1. Migration 282 sur une ancienne forme (motif ENUM NOT NULL, compensation NOT NULL) : rejouable, valeurs gardées.
 * 2. Pull de la boutique : corps et signature inchangés ; réclamations valables importées et confirmées (ACK done) ;
 *    refus avec codes listés, jamais confirmés (la boutique les renvoie) ; journal sans secret ni commentaire.
 * 3. Contrôles dans nos données : livraison inconnue, d'une autre boutique, autre document, palette absente du WDT,
 *    « loose » sur un WDT, palette sur une facture, commande d'une autre livraison.
 * 4. Rejeu idempotent (aucun doublon), même clé depuis une autre boutique refusée, clé unique uq_delivery_claim.
 * 5. Palette retrouvée : fermée sans suppression, rejouable, décision ensuite refusée ; avant la réclamation d'origine ;
 *    après une décision → à voir à la main ; motif différent refusé.
 * 6. Affichage : motifs traduits, liste des réclamations (livraison, palette, lien vers l'archive), archive (lien vers
 *    la réclamation à côté des palettes), sans pastilles rondes.
 *
 *   php tests/delivery_claim_import_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Helpers\ComplaintReasonTranslator;
use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Complaint\ComplaintAttachmentRepository;
use App\Repositories\Client\Order\OrderRepository;
use App\Repositories\Complaint\ComplaintRepository;
use App\Services\Client\Complaint\ComplaintCollectorService;
use App\Services\Client\Complaint\ComplaintService;
use App\Services\Notification\AppNotificationService;
use App\Services\Workshop\Migration\MigrationRunner;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$root = dirname(__DIR__);

$dsn = (getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4';
try {
    $pdo = new PDO($dsn, getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) { echo "delivery_claim_import_test: SKIPPED (pas de base)\n"; exit(0); }

$db = 'erp_delivery_claim_import_test';
$pdo->exec("DROP DATABASE IF EXISTS $db"); $pdo->exec("CREATE DATABASE $db"); $pdo->exec("USE $db");
$log = tempnam(sys_get_temp_dir(), 'claim_log_');
$previousLog = ini_set('error_log', $log);
try {
    // Schéma minimal ; complaint dans la forme d'une ancienne base (motifs produit seulement, compensation obligatoire).
    $pdo->exec("CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(100), franchisee_uid VARCHAR(64) NULL, credentials TEXT NULL,
        active TINYINT NOT NULL DEFAULT 1, franchise_network_id INT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE customer_order (id INT AUTO_INCREMENT PRIMARY KEY, id_customer INT, reference VARCHAR(64) NULL, status INT NOT NULL DEFAULT 1,
        order_description VARCHAR(255) NULL, expected_shipping_date DATETIME NULL, create_order_date DATETIME NULL, id_proforma INT NULL, id_wdt INT NULL)
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_polish_ci");
    $pdo->exec("CREATE TABLE customer_order_status_type (id INT PRIMARY KEY, name VARCHAR(64)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_wdt (id INT PRIMARY KEY, doc_num VARCHAR(40), id_customer INT, established_date DATE NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_wdt_product (id INT AUTO_INCREMENT PRIMARY KEY, id_document_wdt INT, id_palette INT NULL, id_product INT, ppc INT NULL,
        quantity INT NULL, price_carton DECIMAL(10,2) NULL, total_net DECIMAL(10,2) NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_invoice (id INT PRIMARY KEY, doc_num VARCHAR(40), id_customer INT) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE final_product (id INT PRIMARY KEY, name VARCHAR(80), ppc INT NULL, weight INT NULL) ENGINE=InnoDB");
    // Archive (OrderRepository::getArchived) : lignes, file des envois, e-mail avec le WZ.
    $pdo->exec("CREATE TABLE customer_order_product (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, id_product INT, quantity_carton INT) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE webhook_outbox_shipments (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, shop_uid VARCHAR(64), url VARCHAR(500), event_id CHAR(64) UNIQUE, payload_json MEDIUMTEXT,
        status VARCHAR(16), attempts INT NOT NULL DEFAULT 0, next_try DATETIME, last_error VARCHAR(500) NULL, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE communication_message (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, message_type VARCHAR(64), id_customer INT NULL, id_wdt INT NULL, status VARCHAR(20)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE complaint (id INT AUTO_INCREMENT PRIMARY KEY, complaint_uuid CHAR(36) NULL, complaint_key VARCHAR(64) NULL,
        complaint_type ENUM('PRODUCT','NON_PRODUCT') NOT NULL DEFAULT 'PRODUCT',
        complaint_reason ENUM('size_or_weight_issue','broken_packaging','product_quality','delivery_issue','other') NOT NULL,
        requested_action ENUM('REFUND','REPLACEMENT','CREDIT') NOT NULL, compensation_method VARCHAR(32) NULL, id_customer INT NULL, id_order INT NULL,
        invoice_num VARCHAR(255) NULL, id_product INT NULL, client_comment TEXT NULL, product_quantity DECIMAL(12,3) NULL, accepted_quantity DECIMAL(12,3) NULL,
        single_purchase_price DECIMAL(12,3) NULL, acceptance_status VARCHAR(16) NULL, acceptance_timestamp DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
        production_response TEXT NULL, closed_on DATETIME NULL, notified_at DATETIME NULL, reported_at DATETIME NULL, accepted_at DATETIME NULL, UNIQUE KEY uq_complaint_uuid (complaint_uuid))
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE complaint_attachment (id INT AUTO_INCREMENT PRIMARY KEY, complaint_id INT, client_attachment_id INT, object_key VARCHAR(255)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE n_complaint_seen (id INT AUTO_INCREMENT PRIMARY KEY, id_complaint INT, id_group INT, id_employee INT, seen_at DATETIME) ENGINE=InnoDB");
    foreach (['n_prod_group (id INT PRIMARY KEY, name_pl VARCHAR(80))', 'n_prod_employee (id INT PRIMARY KEY, id_production_employee INT)',
        'production_employee (id INT PRIMARY KEY, name VARCHAR(60), surname VARCHAR(60))'] as $t) $pdo->exec("CREATE TABLE $t");
    $pdo->exec("INSERT INTO complaint (complaint_key, complaint_type, complaint_reason, requested_action, id_customer, acceptance_status)
        VALUES ('OLD-1', 'PRODUCT', 'product_quality', 'CREDIT', 9, 'ACCEPTED')");
    foreach (MigrationRunner::splitStatements((string) file_get_contents($root . '/migrations/tfb/280_shipment_versions_grouped.sql')) as $sql) $pdo->exec($sql);

    // 1. Migration 282, deux fois.
    for ($k = 0; $k < 2; $k++) foreach (MigrationRunner::splitStatements((string) file_get_contents($root . '/migrations/tfb/282_delivery_complaints.sql')) as $sql) $pdo->exec($sql);
    $cols = array_column($pdo->query("SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint'")->fetchAll(), null, 'COLUMN_NAME');
    $check($cols['complaint_reason']['COLUMN_TYPE'] === 'varchar(64)' && $cols['complaint_reason']['IS_NULLABLE'] === 'NO'
        && $cols['requested_action']['COLUMN_TYPE'] === "enum('REFUND','REPLACEMENT','CREDIT')" && $cols['requested_action']['IS_NULLABLE'] === 'YES',
        'migration 282 : motif en VARCHAR(64) (NOT NULL gardé), compensation NULL avec son ENUM');
    $check(isset($cols['delivery_shipment_key'], $cols['delivery_pallet_id'], $cols['delivery_withdrawn_at'])
        && (int) $pdo->query("SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint' AND INDEX_NAME = 'uq_delivery_claim' AND NON_UNIQUE = 0")->fetchColumn() === 1
        && $pdo->query("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint' AND COLUMN_NAME = 'delivery_shipment_key'")->fetchColumn()
           === $pdo->query("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'franchise_shipment' AND COLUMN_NAME = 'shipment_key'")->fetchColumn(),
        'migration 282 : trois colonnes, clé unique, collation de franchise_shipment.shipment_key (rejouée sans erreur)');
    $check($pdo->query("SELECT CONCAT(complaint_reason, '/', requested_action) FROM complaint WHERE complaint_key = 'OLD-1'")->fetchColumn() === 'product_quality/CREDIT',
        'migration 282 : réclamation existante intacte');

    // Données : boutique 9 (shop-9) avec la livraison WDT 77 (palettes 17 et 18, commandes ORD-1 tête et ORD-2) et une
    // livraison sur facture ; boutique 2 (shop-2) avec la livraison 88 ; commande ORD-5 hors livraison.
    $secret = str_repeat('cd', 32);
    $secret2 = str_repeat('ef', 32);
    $pdo->prepare("INSERT INTO customer (id, company, franchisee_uid, credentials, franchise_network_id) VALUES (9, 'Sklep Test', 'shop-9', ?, 1), (2, 'Sklep Drugi', 'shop-2', ?, 1)")
        ->execute([json_encode(['secret' => $secret, 'webhooks_base_url' => 'https://shop9.example.invalid/']), json_encode(['secret' => $secret2, 'webhooks_base_url' => 'https://shop2.example.invalid'])]);
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, id_wdt, shipment_key, shipment_revision) VALUES
        (1, 9, 'ORD-1', 6, 10, '77', 1), (2, 9, 'ORD-2', 6, 10, '77', 1), (5, 9, 'ORD-5', 3, 12, NULL, 0), (6, 9, 'ORD-6', 3, NULL, '900000000000000000055', 1),
        (8, 2, 'ORD-8', 3, 20, '88', 1)");
    $pdo->exec("INSERT INTO document_wdt (id, doc_num, id_customer) VALUES (10, 'WDT/10/2026', 9), (20, 'WDT/20/2026', 2)");
    $pdo->exec("INSERT INTO document_wdt_product (id_document_wdt, id_palette, id_product) VALUES (10, 17, 1), (10, 17, 2), (10, 18, 1), (20, 31, 1)");
    $pdo->exec("INSERT INTO document_invoice (id, doc_num, id_customer) VALUES (55, 'FV/55/2026', 9)");
    $pdo->exec("INSERT INTO franchise_shipment (shipment_key, id_shipment_log, id_wdt, id_invoice, id_lead_order, shop_uid) VALUES
        ('77', 77, 10, NULL, 1, 'shop-9'), ('88', 88, 20, NULL, 8, 'shop-2'), ('900000000000000000055', NULL, NULL, 55, 6, 'shop-9')");

    $notices = new class extends AppNotificationService {
        public array $sent = [];
        public function __construct() {}
        public function publish(string $type, string $severity, string $title, string $body, ?string $linkUrl, array $payload, string $dedupKey): void
        { $this->sent[] = $payload['complaint_key'] ?? null; }
    };
    $complaints = new ComplaintRepository($pdo);
    $reflection = new ReflectionClass(ComplaintService::class);
    $service = $reflection->newInstanceWithoutConstructor();
    foreach (['complaintRepository' => $complaints, 'transactionManager' => new TransactionManager($pdo), 'clientRepository' => new ClientRepository($pdo),
        'orderRepository' => new OrderRepository($pdo), 'complaintAttachmentRepository' => new ComplaintAttachmentRepository($pdo),
        'appNotificationService' => $notices] as $field => $object) {
        $reflection->getProperty($field)->setValue($service, $object);
    }
    $collector = new class(new ClientRepository($pdo), $service, $complaints, new ComplaintAttachmentRepository($pdo), new \App\Repositories\Complaint\ComplaintShopSyncRepository($pdo),
        new \App\Repositories\Client\Order\OrderCollectIssueRepository($pdo), new \App\Repositories\Complaint\ComplaintDeliveryRepository($pdo)) extends ComplaintCollectorService {
        public array $calls = [];
        /** @var array<string, list<array>> réponses du pull par boutique */
        public array $items = [];
        protected function httpPostJson(string $url, string $rawJson, array $extraHeaders = []): array
        {
            $this->calls[] = ['url' => $url, 'raw' => $rawJson, 'headers' => $extraHeaders];
            $shop = substr((string) $extraHeaders[0], strlen('X-Shop-Uid: '));
            return str_ends_with($url, '/complaints/pull') ? [200, json_encode(['items' => $this->items[$shop] ?? []]), null] : [200, '{"ok":true}', null];
        }
    };
    $item = static fn(string $uuid, string $key, string $reason, ?array $delivery, array $extra = []) => ['complaint_uuid' => $uuid,
        'payload' => $extra + ['complaint_key' => $key, 'complaint_type' => 'NON_PRODUCT', 'reason_code' => $reason, 'description' => 'Opis sklepu nr ' . $uuid,
            'reported_at' => '2026-12-22 10:00:00', 'delivery' => $delivery]];
    $dl = static fn(string $pallet, string $key = '77', string $doc = 'WDT/10/2026') => ['shipment_key' => $key, 'pallet_id' => $pallet, 'wdt_number' => $doc];
    $acks = function () use ($collector): array {
        $out = [];
        foreach ($collector->calls as $c) if (str_ends_with($c['url'], '/complaints/ack')) $out = array_merge($out, json_decode($c['raw'], true)['complaint_uids']);
        return $out;
    };
    $row = fn(string $key) => $pdo->query('SELECT * FROM complaint WHERE complaint_key = ' . $pdo->quote($key))->fetch() ?: [];
    $count = fn(string $where = '1') => (int) $pdo->query("SELECT COUNT(*) FROM complaint WHERE $where")->fetchColumn();
    $code = static function (callable $fn): string {
        try { $fn(); return 'OK'; } catch (CustomException $e) { return $e->getCode() . ':' . $e->getMessage(); }
    };

    // 2 et 3. Un pull : deux réclamations valables (palette manquante 17 ; différence palette 18 depuis la commande ORD-2),
    // une sur facture, et les refus.
    $collector->items['shop-9'] = [
        $item('u-1', 'CLM-1', 'MISSING_PALLET', $dl('17')),
        $item('u-2', 'CLM-2', 'DELIVERY_DIFFERENCE', $dl('18'), ['order_key' => 'ORD-2']),
        $item('u-3', 'CLM-3', 'DELIVERY_DIFFERENCE', $dl('loose', '900000000000000000055', 'FV/55/2026')),
        $item('x-1', 'BAD-1', 'MISSING_PALLET', $dl('17', '99')),                                   // livraison inconnue
        $item('x-2', 'BAD-2', 'MISSING_PALLET', $dl('31', '88', 'WDT/20/2026')),                    // livraison d'une autre boutique
        $item('x-3', 'BAD-3', 'MISSING_PALLET', $dl('17', '77', 'WDT/99/2026')),                    // autre document
        $item('x-4', 'BAD-4', 'MISSING_PALLET', $dl('19')),                                         // palette absente du WDT
        $item('x-5', 'BAD-5', 'MISSING_PALLET', $dl('loose')),                                      // « loose » sur un WDT
        $item('x-6', 'BAD-6', 'DELIVERY_DIFFERENCE', $dl('3', '900000000000000000055', 'FV/55/2026')), // palette sur une facture
        $item('x-7', 'BAD-7', 'MISSING_PALLET', $dl('17'), ['order_key' => 'ORD-5']),               // commande hors livraison
        $item('x-8', 'BAD-8', 'MISSING_PALLET', $dl('17'), ['complaint_type' => 'PRODUCT']),        // réclamation produit
        $item('x-9', 'BAD-9', 'MISSING_PALLET', $dl('017')),                                        // forme de palette
        $item('x-10', 'BAD-10', 'MISSING PALLET; DROP', $dl('17')),                                 // motif hors forme
    ];
    $collector->collectFromClient('shop-9', 'https://shop9.example.invalid/', $secret);
    $pull = $collector->calls[0];
    $check($pull['url'] === 'https://shop9.example.invalid/webhooks/material-suppliers/complaints/pull' && $pull['raw'] === '{"shop_uid":"shop-9","retry_protocol":2,"batch":50}'
        && $pull['headers'] === ['X-Shop-Uid: shop-9', 'X-Signature: ' . hash_hmac('sha256', $pull['raw'], hex2bin($secret))],
        'pull : POST …/complaints/pull, corps (protocole de reprise annoncé) et signature HMAC');
    $check($acks() === ['u-1', 'u-2', 'u-3'], 'ACK done : seulement les trois réclamations importées (les refus restent chez la boutique)');
    $r1 = $row('CLM-1'); $r2 = $row('CLM-2'); $r3 = $row('CLM-3');
    $check($r1['complaint_type'] === 'NON_PRODUCT' && $r1['complaint_reason'] === 'MISSING_PALLET' && $r1['requested_action'] === null && $r1['invoice_num'] === 'WDT/10/2026'
        && $r1['delivery_shipment_key'] === '77' && $r1['delivery_pallet_id'] === '17' && (int) $r1['id_order'] === 1 && (int) $r1['id_customer'] === 9
        && $r1['acceptance_status'] === 'NEW' && $r1['delivery_withdrawn_at'] === null, 'palette manquante : livraison, palette, WDT, commande tête, sans compensation');
    $check((int) $r2['id_order'] === 2 && $r2['delivery_pallet_id'] === '18' && $r3['delivery_pallet_id'] === 'loose' && $r3['invoice_num'] === 'FV/55/2026' && (int) $r3['id_order'] === 6,
        'différence : commande de order_key gardée (même livraison) ; livraison sur facture « loose »');
    $logText = (string) file_get_contents($log);
    $expected = ['BAD-1' => 'DELIVERY_SHIPMENT_UNKNOWN', 'BAD-2' => 'DELIVERY_SHOP_MISMATCH', 'BAD-3' => 'DELIVERY_DOCUMENT_MISMATCH', 'BAD-4' => 'DELIVERY_PALLET_UNKNOWN',
        'BAD-5' => 'DELIVERY_PALLET_UNKNOWN', 'BAD-6' => 'DELIVERY_PALLET_UNKNOWN', 'BAD-7' => 'DELIVERY_ORDER_MISMATCH', 'BAD-8' => 'INVALID_DELIVERY_CLAIM',
        'BAD-9' => 'INVALID_DELIVERY_CLAIM', 'BAD-10' => 'INVALID_DELIVERY_CLAIM'];
    $logged = true;
    foreach ($expected as $key => $err) $logged = $logged && str_contains($logText, 'x-' . substr($key, 4) . ': ' . $err);
    $check($count("complaint_key LIKE 'BAD-%'") === 0 && $logged, 'refus : rien écrit, un code par cas dans le journal (' . implode(', ', array_unique($expected)) . ')');
    $check(!str_contains($logText, $secret) && !str_contains($logText, 'Opis sklepu') && !str_contains($logText, 'X-Signature'), 'journal : ni secret, ni signature, ni commentaire de la boutique');
    $check($notices->sent === ['CLM-1', 'CLM-2', 'CLM-3'], 'une notification par nouvelle réclamation');

    // 4. Rejeu, autre boutique, clé unique.
    $collector->calls = [];
    $collector->collectFromClient('shop-9', 'https://shop9.example.invalid/', $secret);
    $check($count("complaint_key LIKE 'CLM-%'") === 3 && $acks() === ['u-1', 'u-2', 'u-3'] && count($notices->sent) === 3, 'rejeu du même pull : aucun doublon, confirmé de nouveau, pas de notification');
    $check($code(fn() => $service->insertFromCollector(['franchisee_uid' => 'shop-2', 'complaint_key' => 'CLM-1', 'complaint_uuid' => 'u-other', 'complaint_type' => 'NON_PRODUCT',
        'reason_code' => 'MISSING_PALLET', 'delivery' => $dl('17')])) === '409:COMPLAINT_SCOPE_MISMATCH', 'même clé depuis une autre boutique : COMPLAINT_SCOPE_MISMATCH');
    $check($code(fn() => $service->insertFromCollector(['franchisee_uid' => 'shop-9', 'complaint_key' => 'CLM-1', 'complaint_uuid' => 'u-1', 'complaint_type' => 'NON_PRODUCT',
        'reason_code' => 'MISSING_PALLET', 'delivery' => $dl('18')])) === '409:COMPLAINT_SCOPE_MISMATCH', 'même réclamation sur une autre palette : COMPLAINT_SCOPE_MISMATCH');
    $dup = 'OK';
    try { $pdo->exec("INSERT INTO complaint (complaint_key, complaint_reason, id_customer, delivery_shipment_key, delivery_pallet_id) VALUES ('CLM-1', 'MISSING_PALLET', 9, '77', '17')"); }
    catch (PDOException $e) { $dup = $e->getCode(); }
    $check($dup === '23000', 'uq_delivery_claim : deuxième ligne de la même palette et clé refusée par la base');

    // 5. Palette retrouvée.
    $foundOf = static fn(array $base, string $uuid) => ['event' => 'PALLET_FOUND', 'complaint_uuid' => $uuid] + $base;
    $base1 = ['franchisee_uid' => 'shop-9', 'complaint_key' => 'CLM-1', 'complaint_type' => 'NON_PRODUCT', 'reason_code' => 'MISSING_PALLET', 'description' => 'x', 'delivery' => $dl('17')];
    $check($code(fn() => $service->insertFromCollector($foundOf(['franchisee_uid' => 'shop-2'] + $base1, 'f-0'))) === '409:COMPLAINT_SCOPE_MISMATCH',
        'palette retrouvée annoncée par une autre boutique : refusée');
    $collector->items['shop-9'] = [$item('f-1', 'CLM-1', 'MISSING_PALLET', $dl('17'), ['event' => 'PALLET_FOUND'])];
    $collector->calls = [];
    $collector->collectFromClient('shop-9', 'https://shop9.example.invalid/', $secret);
    $collector->collectFromClient('shop-9', 'https://shop9.example.invalid/', $secret);
    $r1 = $row('CLM-1');
    $check($acks() === ['f-1', 'f-1'] && $r1['acceptance_status'] === 'REJECTED' && $r1['delivery_withdrawn_at'] !== null && $r1['closed_on'] !== null
        && str_starts_with((string) $r1['client_comment'], "Wycofano zgłoszenie – sklep odnalazł paletę.\nOpis sklepu nr u-1") && (int) $r1['id'] === (int) $r1['id'],
        'palette retrouvée (deux fois) : fermée, date de retrait, commentaire d\'origine gardé, confirmée');
    $check($count("complaint_key = 'CLM-1'") === 1 && $code(fn() => $service->update((int) $r1['id'], ['acceptance_status' => 'ACCEPTED', 'production_response' => 'ok']))
        === '409:PALLET_ALREADY_FOUND' && $row('CLM-1')['acceptance_status'] === 'REJECTED', 'historique gardé ; décision ensuite refusée (PALLET_ALREADY_FOUND)');
    $check($code(fn() => $service->insertFromCollector(['franchisee_uid' => 'shop-9', 'complaint_key' => 'CLM-1', 'complaint_uuid' => 'u-1', 'complaint_type' => 'NON_PRODUCT',
        'reason_code' => 'MISSING_PALLET', 'delivery' => $dl('17')])) === 'OK' && $row('CLM-1')['acceptance_status'] === 'REJECTED', 'réclamation d\'origine en retard : jamais rouverte');
    $check($code(fn() => $service->insertFromCollector($foundOf(['complaint_key' => 'CLM-2', 'reason_code' => 'DELIVERY_DIFFERENCE', 'delivery' => $dl('18')] + $base1, 'f-2')))
        === '422:INVALID_PALLET_WITHDRAWAL' && $row('CLM-2')['delivery_withdrawn_at'] === null, 'retrait d\'une différence (pas une palette manquante) : INVALID_PALLET_WITHDRAWAL');

    // Retrait avant la réclamation d'origine : fermée dès sa création, sans notification ; l'origine ne la rouvre pas.
    $sentBefore = count($notices->sent);
    $id4 = $service->insertFromCollector($foundOf(['complaint_key' => 'CLM-4', 'delivery' => $dl('18')] + $base1, 'f-4'));
    $id4b = $service->insertFromCollector(['complaint_key' => 'CLM-4', 'complaint_uuid' => 'u-4', 'delivery' => $dl('18')] + $base1);
    $r4 = $row('CLM-4');
    $check((int) $id4 === (int) $id4b && $r4['acceptance_status'] === 'REJECTED' && $r4['delivery_withdrawn_at'] !== null && count($notices->sent) === $sentBefore,
        'retrait avant l\'origine : une ligne fermée, pas de notification, l\'origine ne la rouvre pas');
    $check($code(fn() => $service->insertFromCollector($foundOf(['complaint_key' => 'CLM-5', 'delivery' => $dl('19')] + $base1, 'f-5'))) === '422:DELIVERY_PALLET_UNKNOWN',
        'retrait d\'une réclamation inconnue : contrôlé dans nos données comme une réclamation');

    // Retrait après une décision : à voir à la main, rien n'est changé.
    $service->insertFromCollector(['complaint_key' => 'CLM-6', 'complaint_uuid' => 'u-6', 'delivery' => $dl('17')] + $base1);
    $service->update((int) $row('CLM-6')['id'], ['acceptance_status' => 'ACCEPTED', 'production_response' => 'Uznano']);
    $check($code(fn() => $service->insertFromCollector($foundOf(['complaint_key' => 'CLM-6', 'delivery' => $dl('17')] + $base1, 'f-6'))) === '409:PALLET_WITHDRAWAL_REQUIRES_REVIEW'
        && $row('CLM-6')['acceptance_status'] === 'ACCEPTED' && $row('CLM-6')['delivery_withdrawn_at'] === null, 'retrait après décision : PALLET_WITHDRAWAL_REQUIRES_REVIEW, décision gardée');

    // Réclamation ordinaire : chemin inchangé (sans livraison).
    $service->insertFromCollector(['franchisee_uid' => 'shop-9', 'complaint_key' => 'NP-1', 'complaint_uuid' => 'n-1', 'complaint_type' => 'NON_PRODUCT', 'reason_code' => 'delivery_delay']);
    $np = $row('NP-1');
    $check($np['delivery_shipment_key'] === null && $np['invoice_num'] === null && $np['requested_action'] === null, 'réclamation sans livraison : comme avant, colonnes de livraison vides');

    // 6. Affichage.
    $check(ComplaintReasonTranslator::translate('MISSING_PALLET') === 'Brak palety' && ComplaintReasonTranslator::translate('DELIVERY_DIFFERENCE') === 'Rozbieżność przy przyjęciu dostawy',
        'motifs traduits (codes gardés en base)');

    // Archive : réclamations à côté des palettes de la livraison, lien vers la réclamation ; filtre d'une livraison.
    defined('ROOT') || define('ROOT', '/erp');
    $claims = $complaints->deliveryClaims(['77', '88', 'x', '900000000000000000055']);
    $check(array_map('strval', array_keys($claims)) === ['77', '900000000000000000055'] && array_column($claims['77'], 'complaint_key') === ['CLM-1', 'CLM-6', 'CLM-2', 'CLM-4'],
        'réclamations par livraison (clés invalides ignorées), par palette');
    $orders = new OrderRepository($pdo);
    $pdo->exec("UPDATE franchise_shipment SET delivery_json = '" . json_encode(['shipment_key' => '77', 'wdt_number' => 'WDT/10/2026', 'status' => 'RECEIVED_WITH_ISSUES',
        'locked' => true, 'received' => 1, 'total' => 2, 'updated_at' => '2026-12-22 09:00:00', 'notes' => [['kind' => 'MISSING', 'pallet_id' => '17', 'complaint_key' => 'CLM-1', 'note' => 'Brak']]]) . "' WHERE shipment_key = '77'");
    $only = $orders->getArchived(['shipment' => '77']);
    $check(array_column($only, 'id') !== [] && array_unique(array_column($only, 'shipment_key')) === ['77'] && count($orders->getArchived(['shipment' => '77 OR 1=1'])) === count($orders->getArchived()),
        'archive ?shipment= : seulement la livraison ; valeur hors forme ignorée');
    $groups = [];
    foreach ($only as $o) { $groups['shipment-77'] ??= ['wdt_id' => $o['id_wdt'], 'orders' => [], 'weight' => 0]; $groups['shipment-77']['orders'][] = $o; }
    $render = static function (string $view, array $vars): string {
        $page = new class { public function view(string $n): void {} public function render(string $file, array $vars): string { extract($vars); ob_start(); include $file; return (string) ob_get_clean(); } };
        return $page->render($view, $vars);
    };
    $html = $render($root . '/App/Views/client/order/archive.view.php', ['groups' => array_values($groups), 'clients' => [], 'deliveryClaims' => $claims, 'shipmentLimit' => 100,
        'lastStatusCheck' => null, 'filters' => ['client_id' => '', 'date_from' => '', 'date_to' => '', 'document' => '', 'shipment' => '77', 'sort' => 'shipping_date', 'direction' => 'desc']]);
    $id1 = (int) $row('CLM-1')['id'];
    $check(str_contains($html, 'id="shipment-77"') && str_contains($html, 'Reklamacje dostawy (4)') && str_contains($html, 'Paleta 17 · Brak palety · wycofana przez sklep')
        && str_contains($html, 'Paleta 18 · Rozbieżność przy przyjęciu dostawy · Nowa') && str_contains($html, 'href="/erp/franchise-complaints?shipment=77#complaint-' . $id1 . '">CLM-1</a>')
        && str_contains($html, 'Dostawa : 77'), 'archive : réclamations à côté des palettes, note de la boutique liée à la réclamation, filtre affiché');
    $check(!str_contains($html, 'rounded-pill') && !str_contains($html, 'badge-pill') && !str_contains($html, 'rounded-circle'), 'archive : pas de pastilles rondes');

    // Liste des réclamations : livraison, palette, retrait, lien vers l'archive.
    $_GET = [];
    $list = $service->getComplaints();
    $html = $render($root . '/App/Views/client/complaint/overview.view.php', ['complaints' => $list, 'next_shipping' => [], 'chart' => null, 'root' => '/erp',
        'shipment_filter' => ['key' => '77', 'document' => 'WDT/10/2026']]);
    $check(str_contains($html, 'id="complaint-' . $id1 . '"') && str_contains($html, 'Reklamacja dostawy') && str_contains($html, 'paleta 17') && str_contains($html, 'bez palet (faktura)')
        && str_contains($html, 'wycofana przez sklep ·') && str_contains($html, 'href="/erp/client-orders/archive?shipment=77#shipment-77"') && str_contains($html, 'Dostawa : WDT/10/2026')
        && str_contains($html, 'Brak palety') && str_contains($html, 'Rozbieżność przy przyjęciu dostawy'), 'liste : type, livraison, palette, retrait, lien vers l\'archive, filtre');
    $check(!str_contains($html, 'rounded-pill') && !str_contains($html, 'badge-pill') && !str_contains($html, 'rounded-circle'), 'liste : pas de pastilles rondes');
    $d = $service->detail($id1);
    $check($d['delivery'] === ['shipment_key' => '77', 'pallet_id' => '17', 'withdrawn_at' => $row('CLM-1')['delivery_withdrawn_at']] && $service->detail((int) $row('NP-1')['id'])['delivery'] === null
        && ComplaintService::withoutAmounts($d)['delivery'] === $d['delivery'], 'fenêtre de détail : livraison et palette (aussi sans montants)');
    $ctl = (string) file_get_contents($root . '/App/Controllers/Web/Client/Complaint/ComplaintController.php');
    $check(str_contains($ctl, "\$_GET['shipment']") && str_contains((string) file_get_contents($root . '/public/assets/js/client/complaints-chart.js'), 'palety w archiwum'),
        'contrôleur : filtre ?shipment= ; graphique : lien vers l\'archive');
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS $db");
    ini_set('error_log', (string) $previousLog);
    @unlink($log);
}

echo $fail ? "delivery_claim_import_test: {$fail} FAILED\n" : "delivery_claim_import_test: OK\n";
exit($fail ? 1 : 0);
