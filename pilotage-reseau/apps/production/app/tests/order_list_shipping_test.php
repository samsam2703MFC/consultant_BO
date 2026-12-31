<?php
/**
 * Liste des commandes : « Oznacz jako wysłane », « Archiwizuj » et « Wyślij z fakturą », sur une base MariaDB locale
 * jetable (TFB_TEST_DSN, défaut socket local) avec la migration 280. Rien n'est envoyé (file seulement) ; sans base : SKIPPED.
 * Repris de ProductionApp : livraison sur facture ordinaire (tests/shipment_version_flow_test.php, commande sans WDT) et
 * confirmations de tests/shipment_confirmation_test.php ; le reste vérifie la règle de cet ERP (OrderFulfilmentService).
 * 1. PATCH : seulement les statuts 3 et 5, rien d'autre n'est écrit dans la commande.
 * 2. Client hors réseau, boutique sans clé, commande sans référence : statut seul, avec journal.
 * 3. Commande attendue par une boutique : refusée sans document ; avec WDT, tout le WDT est annoncé.
 * 4. Facture : liste, contenu, jeton de confirmation, une facture = une livraison, commande déjà partie.
 *
 *   php tests/order_list_shipping_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Controllers\Web\Client\Order\OrderController;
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
use App\Services\Client\Order\ShipmentStatusPullService;
use App\Services\Workshop\Migration\MigrationRunner;

function user(?string $key = null) { return $key === 'id' ? 4 : null; }   // session de l'application, absente ici

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$root = dirname(__DIR__);
$dsn = (getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4';
try {
    $pdo = new PDO($dsn, getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) { echo "order_list_shipping_test: SKIPPED (pas de base)\n"; exit(0); }

$db = 'erp_expedition_order_list_test';
$pdo->exec("DROP DATABASE IF EXISTS $db"); $pdo->exec("CREATE DATABASE $db"); $pdo->exec("USE $db");
try {
    $pdo->exec("CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(100), franchisee_uid VARCHAR(64) NULL, credentials TEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE customer_order (id INT AUTO_INCREMENT PRIMARY KEY, id_customer INT, reference VARCHAR(64) NULL, invoice_num VARCHAR(64) NULL, status INT NOT NULL DEFAULT 1,
        order_description VARCHAR(255) NULL, expected_shipping_date DATETIME NULL, create_order_date DATETIME NULL, update_status_date DATETIME NULL, id_proforma INT NULL, id_wdt INT NULL)
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_polish_ci");
    $pdo->exec("CREATE TABLE customer_order_status_type (id INT PRIMARY KEY, name VARCHAR(64)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE communication_message (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, message_type VARCHAR(64), id_customer INT NULL, id_wdt INT NULL, status VARCHAR(20)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_order_changelog (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, id_user INT NULL, action_type VARCHAR(20), source VARCHAR(20), changed_fields TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_order_product (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, id_product INT, quantity_carton INT) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE final_product (id INT PRIMARY KEY, ppc INT, weight INT) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_wdt (id INT PRIMARY KEY, id_customer INT, doc_num VARCHAR(50)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_wdt_product (id INT AUTO_INCREMENT PRIMARY KEY, id_document_wdt INT, id_palette INT NULL, id_product INT, name VARCHAR(100), quantity INT, ppc INT, price_carton DECIMAL(10,2)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_invoice (id INT PRIMARY KEY, id_customer INT, doc_num VARCHAR(50), invoiced_date DATE) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_invoice_product (id INT AUTO_INCREMENT PRIMARY KEY, id_document_invoice INT, id_product INT, product_name VARCHAR(100), quantity INT, single_price DECIMAL(10,2), ppc INT) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE shipment_log (id INT AUTO_INCREMENT PRIMARY KEY, id_wdt INT, id_customer INT, shipment_date DATE, id_cmr INT NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_cmr (id INT PRIMARY KEY, id_carrier INT, id_carrier_vehicle INT) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE carrier (id INT PRIMARY KEY, name VARCHAR(100), phone VARCHAR(30)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE carrier_vehicle (id INT PRIMARY KEY, regis_num VARCHAR(20), driver_phone VARCHAR(30)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE webhook_outbox_shipments (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, shop_uid VARCHAR(64), url VARCHAR(500), event_id CHAR(64) UNIQUE, payload_json MEDIUMTEXT,
        status VARCHAR(16), attempts INT NOT NULL DEFAULT 0, next_try DATETIME, last_error VARCHAR(500) NULL, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    foreach (MigrationRunner::splitStatements((string) file_get_contents($root . '/migrations/tfb/280_shipment_versions_grouped.sql')) as $sql) $pdo->exec($sql);

    $creds = json_encode(['secret' => str_repeat('ab', 32), 'webhooks_base_url' => 'https://shop.example.invalid/']);
    $pdo->prepare("INSERT INTO customer VALUES (7, 'Sklep bez klucza', 'shop-7', NULL), (8, 'Hurt bez sklepu', NULL, NULL), (9, 'Sklep Test', 'shop-9', ?), (10, 'Inny sklep', 'shop-10', ?)")->execute([$creds, $creds]);
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date, id_wdt) VALUES
        (1, 8, 'H-1', 1, '2026-12-28', NULL), (2, 7, 'ORD-2', 1, '2026-12-28', NULL), (3, 9, NULL, 1, '2026-12-28', NULL), (4, 9, 'ORD-4', 1, '2026-12-28', NULL),
        (5, 9, 'ORD-5', 1, '2026-12-28', NULL), (6, 9, 'ORD-6', 1, '2026-12-28', 30), (7, 9, 'ORD-7', 1, '2026-12-28', 30), (8, 8, 'H-8', 1, '2026-12-28', NULL), (9, 9, 'ORD-9', 1, '2026-12-28', NULL)");
    $pdo->exec("INSERT INTO document_wdt VALUES (30, 9, 'WDT/30/2026'); INSERT INTO shipment_log (id, id_wdt, id_customer, shipment_date) VALUES (700, 30, 9, '2026-12-28');
        INSERT INTO document_wdt_product (id_document_wdt, id_palette, id_product, name, quantity, ppc, price_carton) VALUES (30, 12, 42, 'Croissant', 2, 8, 12.50)");
    $pdo->exec("INSERT INTO document_invoice VALUES (21, 9, 'FAC-21', '2026-12-20'), (22, 9, 'FAC-22', '2026-12-27'), (23, 9, 'FAC-23 vide', '2026-12-28'), (24, 10, 'FAC-24', '2026-12-28')");
    $pdo->exec("INSERT INTO document_invoice_product (id_document_invoice, id_product, product_name, quantity, single_price, ppc) VALUES
        (21, 42, 'Croissant', 1, 12.50, 8), (22, 42, 'Croissant', 2, 12.50, 8), (22, 43, 'Bagietka', 3, 7.00, 4), (24, 42, 'Croissant', 2, 12.50, 8)");

    $orders = new OrderRepository($pdo);
    $pusher = new InTransitPusher($orders, new WDTProductRepository($pdo), new ClientRepository($pdo), new ShippingLogRepository($pdo), new CMRRepository($pdo),
        new ProductCarrierRepository($pdo), new ProductCarrierVehicleRepository($pdo), new ShipmentOutboxRepository($pdo));
    $fulfilment = new OrderFulfilmentService($orders, new OrderChangelogRepository($pdo), $pusher,
        (new ReflectionClass(App\Services\Document\ProformaService::class))->newInstanceWithoutConstructor(), new App\Core\TransactionManager($pdo));
    $statuses = new class($pdo) extends ShipmentStatusPullService {
        protected function send(string $url, string $raw, array $headers): array { throw new LogicException('aucun réseau dans ce test'); }
    };
    // Contrôleur réel, sans ses autres services ; le corps JSON de la requête est donné ici.
    $controller = new class($fulfilment, $statuses) extends OrderController {
        public array $body = [];
        public function __construct($fulfilment, $statuses)
        {
            (new ReflectionProperty(OrderController::class, 'fulfilment'))->setValue($this, $fulfilment);
            (new ReflectionProperty(OrderController::class, 'shipmentStatuses'))->setValue($this, $statuses);
        }
        protected function getJson(Symfony\Component\HttpFoundation\Request $request): array { return $this->body; }
    };
    $call = function (string $method, int $id, array $body = [], array $query = []) use ($controller): array {
        $controller->body = $body;
        $_GET = $query;
        $r = $controller->$method($id);
        return ['code' => $r->getStatusCode()] + json_decode($r->getContent(), true);
    };
    $col = fn(string $sql) => $pdo->query($sql)->fetchColumn();
    $status = fn(int $id) => (int) $col("SELECT status FROM customer_order WHERE id=$id");
    $queued = fn() => (int) $col('SELECT COUNT(*) FROM webhook_outbox_shipments');
    $log = fn(int $id) => (string) $col("SELECT COALESCE(GROUP_CONCAT(changed_fields), '') FROM customer_order_changelog WHERE id_order=$id");

    // 1. PATCH.
    $before = $pdo->query('SELECT * FROM customer_order ORDER BY id')->fetchAll();
    foreach ([['status' => 2], ['status' => 6], ['status' => 1], ['status' => '3'], ['status' => 99], ['id_order' => 1], ['status' => 3, 'id_wdt' => 5], ['status' => 3, 'id_customer' => 9]] as $body) {
        $r = $call('ajaxUpdateOrder', 1, $body);
        $check($r['code'] === 422 && $r['message'] === 'Wybierz prawidłowy status zamówienia.', 'refusé : ' . json_encode($body));
    }
    $check($call('ajaxUpdateOrder', 1)['code'] === 400 && $pdo->query('SELECT * FROM customer_order ORDER BY id')->fetchAll() === $before && $log(1) === '', 'rien n\'a été écrit');

    // 2. Statut seul.
    $r = $call('ajaxUpdateOrder', 1, ['id_order' => 1, 'status' => 3]);
    $check($r['code'] === 200 && $status(1) === 3 && $col('SELECT update_status_date IS NOT NULL FROM customer_order WHERE id=1') && str_contains($log(1), 'na liście zamówień'), 'client hors réseau : « W transporcie », date et journal');
    $r = $call('ajaxUpdateOrder', 1, ['status' => 5]);
    $check($r['code'] === 409 && $status(1) === 3 && str_contains($r['message'], 'Odśwież listę'), 'déjà partie : pas de changement depuis une liste ancienne');
    $check($call('ajaxUpdateOrder', 2, ['status' => 3])['code'] === 200 && $status(2) === 3, 'boutique sans clé (aucun échange possible) : statut seul, comme avant');
    $check($call('ajaxUpdateOrder', 3, ['status' => 3])['code'] === 200 && $status(3) === 3, 'commande d\'un franchisé sans numéro de boutique : statut seul');
    $check($call('ajaxUpdateOrder', 8, ['status' => 5])['code'] === 200 && $status(8) === 5 && $queued() === 0, 'archivée sans départ, rien en file');
    $check($call('ajaxUpdateOrder', 999, ['status' => 3])['message'] === 'Nie znaleziono zamówienia.', 'commande inconnue');

    // 3. Commande attendue par la boutique.
    $r = $call('ajaxUpdateOrder', 4, ['status' => 3]);
    $check($r['code'] === 409 && $status(4) === 1 && $queued() === 0 && str_contains($r['message'], 'Wyślij dzień') && str_contains($r['message'], 'Wyślij z fakturą'), 'sans document : refusée, avec les deux chemins possibles');
    $r = $call('ajaxUpdateOrder', 6, ['status' => 3]);
    $payload = json_decode((string) $col('SELECT payload_json FROM webhook_outbox_shipments'), true);
    $check($r['code'] === 200 && $r['order_ids'] === [6, 7] && $status(6) === 3 && $status(7) === 3 && $payload['order_keys'] === ['ORD-6', 'ORD-7'] && $payload['shipment_key'] === '700', 'avec WDT : tout le WDT annoncé en une livraison');
    $check(str_contains($r['message'], 'Stan wysyłek') && str_contains($log(7), 'liście zamówień'), 'message clair, journal des deux commandes');

    // 4. Facture ordinaire.
    $r = $call('ajaxInvoiceShipmentPreview', 1);
    $check($r['code'] === 409, 'commande déjà partie : pas de choix de facture');
    $r = $call('ajaxInvoiceShipmentPreview', 4);
    $check($r['code'] === 200 && $r['preview']['channel'] === 'invoice_selection' && array_column($r['preview']['invoices'], 'doc_num') === ['FAC-22', 'FAC-21'], 'factures du client avec des lignes, la plus récente d\'abord');
    $check($call('ajaxInvoiceShipmentPreview', 4, [], ['invoice_id' => '22x'])['code'] === 422 && $call('ajaxInvoiceShipmentPreview', 4, [], ['invoice_id' => '24'])['code'] === 409, 'identifiant invalide ou facture d\'un autre client : refusés');
    $p = $call('ajaxInvoiceShipmentPreview', 4, [], ['invoice_id' => '22'])['preview'];
    $check($p['wdt_number'] === 'FAC-22' && $p['lines'] === 2 && $p['pallets'] === 0 && $p['orders'][0]['reference'] === 'ORD-4' && $queued() === 1 && $status(4) === 1, 'aperçu : contenu de la facture, rien n\'est écrit');
    $check($call('ajaxShipWithInvoice', 4, ['invoice_id' => '22', 'confirmation' => $p['confirmation']])['code'] === 422
        && $call('ajaxShipWithInvoice', 4, ['invoice_id' => 22, 'confirmation' => str_repeat('0', 64)])['code'] === 409 && $status(4) === 1, 'sans confirmation du bon contenu : refusé');
    $pdo->exec("UPDATE document_invoice_product SET quantity = 5 WHERE id_document_invoice = 22 AND id_product = 43");
    $check($call('ajaxShipWithInvoice', 4, ['invoice_id' => 22, 'confirmation' => $p['confirmation']])['code'] === 409 && $queued() === 1, 'facture changée depuis l\'aperçu : nouvelle confirmation demandée');
    $p = $call('ajaxInvoiceShipmentPreview', 4, [], ['invoice_id' => '22'])['preview'];
    $r = $call('ajaxShipWithInvoice', 4, ['invoice_id' => 22, 'confirmation' => $p['confirmation']]);
    $payload = json_decode((string) $col('SELECT payload_json FROM webhook_outbox_shipments ORDER BY id DESC LIMIT 1'), true);
    $check($r['code'] === 200 && $status(4) === 3 && $payload['document_type'] === 'INVOICE' && $payload['wdt_number'] === 'FAC-22' && $payload['order_keys'] === ['ORD-4']
        && $payload['shipment_key'] === '9' . str_pad('22', 20, '0', STR_PAD_LEFT) && array_column($payload['products'], 'pallet_id') === [null, null] && $payload['revision'] === 1, 'livraison sur facture en file, commande « W transporcie »');
    $check((int) $col('SELECT id_invoice FROM franchise_shipment WHERE id_lead_order=4') === 22 && str_contains($log(4), 'FAC-22'), 'facture liée à la livraison, notée dans le journal');
    $check($call('ajaxShipWithInvoice', 4, ['invoice_id' => 22, 'confirmation' => $p['confirmation']])['code'] === 409 && $queued() === 2, 'second clic : refusé, aucun doublon');
    $check(array_column($call('ajaxInvoiceShipmentPreview', 5)['preview']['invoices'], 'doc_num') === ['FAC-21'] && $call('ajaxInvoiceShipmentPreview', 5, [], ['invoice_id' => '22'])['code'] === 409, 'une facture ne sert qu\'à une livraison');
    $pdo->exec('UPDATE customer_order SET id_wdt = 30 WHERE id = 9');
    $check(str_contains($call('ajaxInvoiceShipmentPreview', 9)['message'], 'ma już WDT'), 'commande avec WDT : pas de facture');
    $check($call('ajaxInvoiceShipmentPreview', 2)['code'] === 409 && $pusher->shopOrder(['id_customer' => 7, 'reference' => 'ORD-2']) === false, 'boutique sans clé : pas une commande de boutique');
    $fulfilment->notifyShop(4, 'x');
    $check((int) $col('SELECT shipment_revision FROM customer_order WHERE id=4') === 2, 'archive : nouvelle version de la livraison sur facture');

    // Archive : livraison sur facture (numéro, PDF, filtre), jamais « bez dokumentu ».
    $filters = ['client_id' => '', 'date_from' => '', 'date_to' => '', 'document' => 'invoice', 'sort' => 'shipping_date', 'direction' => 'desc'];
    $rows = $orders->getArchived($filters);
    $check(array_column($rows, 'id') === [4] && $rows[0]['invoice_number'] === 'FAC-22', 'archive : filtre « Ze zwykłą fakturą »');
    $without = array_map('intval', array_column($orders->getArchived(['document' => 'none'] + $filters), 'id'));
    sort($without);
    $check($without === [1, 2, 3, 8] && array_map('intval', array_column($orders->getArchived(['document' => 'wdt'] + $filters), 'id')) !== [4], 'archive : « Bez dokumentu » sans les livraisons sur facture');
    define('ROOT', '/erp');
    $page = new class { public function view(string $n): void {} public function render(array $vars): string { extract($vars); ob_start(); include dirname(__DIR__) . '/App/Views/client/order/archive.view.php'; return (string) ob_get_clean(); } };
    $html = $page->render(['groups' => [['wdt_id' => null, 'orders' => $rows, 'weight' => 0]], 'clients' => [], 'filters' => $filters]);
    $check(str_contains($html, 'Dostawa z fakturą FAC-22') && str_contains($html, '/erp/ajax/invoice-documents/22/document') && !str_contains($html, 'Zamówienie bez WDT') && str_contains($html, 'data-resend-wdt="4"'),
        'archive : numéro et PDF de la facture, renvoi possible');

    // 5. Étape à la main (le détail et les réponses de la boutique : shipment_status_pull_test).
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status) VALUES (20, 8, 'H-20', 1)");
    $check($call('ajaxSetStage', 20, ['stage' => 'READY'])['message'] === 'Etap zapisany.' && $col('SELECT shipment_stage FROM customer_order WHERE id=20') === 'READY', 'étape d\'un client hors réseau : enregistrée ici');
    $check($call('ajaxSetStage', 20, ['stage' => 'IN_TRANSIT'])['code'] === 409 && $call('ajaxSetStage', 20, ['stage' => ['READY']])['code'] === 409, 'étape inconnue : refusée');
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS $db");
}

// Liste : une commande de boutique ouvre le choix de la facture, jamais un simple changement de statut.
$view = (string) file_get_contents($root . '/App/Views/client/order/overview.view.php');
$check(str_contains($view, "button.dataset.shopOrder === '1') return shipWithInvoice(") && str_contains($view, 'onclick="shipWithInvoice(') && substr_count($view, 'onclick="updateStatus(') === 1, 'liste : chemin de la boutique séparé');

echo $fail ? "order_list_shipping_test: {$fail} FAIL\n" : "order_list_shipping_test: OK\n";
exit($fail ? 1 : 0);
