<?php
declare(strict_types=1);
// Przelicz różnice (port de ProductionApp 3795081) : base SQLite en mémoire, sans Composer ni identifiants.
require __DIR__ . '/../App/Core/Helpers/BaseRepository.php';
require __DIR__ . '/../App/Domain/Payments/ProformaBalance.php';
require __DIR__ . '/../App/Repositories/Shipping/Difference/OrderShippingDifferenceProductRepository.php';
require __DIR__ . '/../App/Services/Document/DifferenceSettlementService.php';
require __DIR__ . '/../App/Services/Document/RebuildDifferenceProducts.php';
require __DIR__ . '/../App/Services/Document/DifferenceRebuildService.php';


function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$service = new App\Services\Document\DifferenceRebuildService($db);
$db->exec("CREATE TABLE document_order_shipping_difference (id INTEGER PRIMARY KEY, id_customer INTEGER);
    CREATE TABLE shipment_log (id INTEGER PRIMARY KEY, id_diff INTEGER, id_wdt INTEGER, id_customer INTEGER);
    CREATE TABLE document_wdt (id INTEGER PRIMARY KEY, id_customer INTEGER);
    CREATE TABLE customer_order (id INTEGER PRIMARY KEY, id_wdt INTEGER, id_proforma INTEGER, id_customer INTEGER, is_freebie INTEGER);
    CREATE TABLE document_proforma (id INTEGER PRIMARY KEY, status TEXT, id_customer INTEGER);
    CREATE TABLE document_proforma_product (id_proforma INTEGER, id_product INTEGER, product_name TEXT, quantity NUMERIC, total_price_net NUMERIC);
    CREATE TABLE document_wdt_product (id_document_wdt INTEGER, id_product INTEGER, name TEXT, quantity NUMERIC, total_net NUMERIC);
    CREATE TABLE customer_order_product (id_order INTEGER, id_product INTEGER, quantity_carton NUMERIC);
    CREATE TABLE document_order_shipping_difference_products (
        id INTEGER PRIMARY KEY AUTOINCREMENT, id_document_order_shipping_difference INTEGER,
        id_product INTEGER, product_name TEXT, quantity_ordered NUMERIC, price_during_ordering NUMERIC,
        ordered_total_amount NUMERIC, invoiced_quantity NUMERIC, price_during_invoicing NUMERIC,
        invoiced_total_amount NUMERIC, difference_reason TEXT);
    ALTER TABLE document_wdt ADD COLUMN doc_num TEXT; ALTER TABLE document_wdt ADD COLUMN shipping_date TEXT;
    CREATE TABLE n_proforma_payment (id_proforma INTEGER, amount NUMERIC, cancelled_at TEXT);
    CREATE TABLE n_shipping_issue (id_difference INTEGER, status TEXT, decision TEXT, note TEXT);
    CREATE TABLE n_shipping_difference_settlement (id_difference INTEGER PRIMARY KEY, received NUMERIC, id_settled_in INTEGER);
    INSERT INTO document_order_shipping_difference VALUES (1, 7);
    INSERT INTO shipment_log VALUES (1, 1, 10, 7);
    INSERT INTO document_wdt (id, id_customer) VALUES (10, 7);
    INSERT INTO customer_order VALUES (1,10,100,7,0),(2,10,101,7,0),(3,10,102,7,0),
        (4,10,103,7,0),(5,10,104,7,1),(6,10,100,7,0),(7,99,105,7,0);
    INSERT INTO document_proforma VALUES (100,'paid',7),(101,'PAID',7),(102,'issued',7),
        (103,'cancelled',7),(104,'paid',7),(105,'paid',7);
    INSERT INTO document_proforma_product VALUES
        (100,1,'Paid missing',2,80),(100,2,'Partial',4,100),(100,4,'Equal',2,40),
        (101,2,'Partial',1,30),(102,5,'Unpaid',1,500),(103,6,'Cancelled',1,600),
        (104,7,'Freebie',1,700),(105,8,'Other WDT',1,800);
    INSERT INTO document_wdt_product VALUES (10,2,'Partial',3,75),(10,3,'Only shipped',1,50),
        (10,4,'Equal',2,40),(99,9,'Other shipment',1,900);
    INSERT INTO document_order_shipping_difference_products
        (id,id_document_order_shipping_difference,id_product,product_name,difference_reason)
        VALUES (20,1,2,'Old partial','Manual explanation'),(21,1,99,'Obsolete','Old explanation'),
        (22,2,99,'Unrelated','Do not touch');");

$db->beginTransaction();
$plan = $service->plan(1);
$rows = array_column($plan['after'], null, 'id_product');
check(count($rows) === 4, 'Must include full union, including equal quantities.');
check((string)$rows[1]['quantity_ordered'] === '2' && (string)$rows[1]['invoiced_quantity'] === '0', 'Paid but not shipped.');
check((string)$rows[2]['quantity_ordered'] === '5', 'Supplement included and shared proforma counted only once.');
check((string)$rows[2]['ordered_total_amount'] === '130', 'Exact paid total retained.');
check((string)$rows[2]['price_during_ordering'] === '26', 'Weighted price.');
check((string)$rows[3]['quantity_ordered'] === '0', 'Shipped-only product included.');
check(!isset($rows[5], $rows[6], $rows[7], $rows[8], $rows[9]), 'Unpaid/cancelled/freebie/other WDT excluded.');
check($rows[2]['difference_reason'] === 'Manual explanation', 'Manual reason retained in preview.');
check((int)$db->query('SELECT COUNT(*) FROM document_order_shipping_difference_products')->fetchColumn() === 3, 'Preview must not write.');
$service->applyPlan($plan);
$db->commit();
$stored = $db->query('SELECT * FROM document_order_shipping_difference_products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
check(count($stored) === 5, 'Obsolete row removed, unrelated document retained.');
check($stored[0]['id'] === 20 && $stored[0]['difference_reason'] === 'Manual explanation', 'Existing ID and reason retained.');
check($stored[1]['id'] === 22, 'Other document unchanged.');
$db->beginTransaction();
$service->applyPlan($service->plan(1));
$db->commit();
check($stored === $db->query('SELECT * FROM document_order_shipping_difference_products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC), 'Second run must be idempotent.');

$rebuilt = $service->rebuildForShipment(1);
check($rebuilt['difference_id'] === 1 && !$db->inTransaction(), 'Button action must rebuild and commit.');
check($stored === $db->query('SELECT * FROM document_order_shipping_difference_products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC), 'Button rebuild must be idempotent.');

// The motivating incident: a payment marked after the original shipment.
$db->exec("UPDATE document_proforma SET status='paid' WHERE id=102");
$db->beginTransaction();
$latePayment = array_column($service->plan(1)['after'], null, 'id_product');
check(isset($latePayment[5]) && (string)$latePayment[5]['ordered_total_amount'] === '500', 'Late payment must add the previously omitted product.');
$db->rollBack();
$db->exec("UPDATE document_proforma SET status='issued' WHERE id=102");

// A write failure halfway through must permit full rollback.
$db->exec("UPDATE document_order_shipping_difference_products SET product_name='Before failure' WHERE id=20;
    CREATE TRIGGER reject_difference_update BEFORE UPDATE ON document_order_shipping_difference_products
    WHEN NEW.id_product=3 BEGIN SELECT RAISE(ABORT, 'injected failure'); END;");
$beforeFailure = $db->query('SELECT * FROM document_order_shipping_difference_products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$db->beginTransaction();
try {
    $service->applyPlan($service->plan(1));
    throw new LogicException('Expected injected failure.');
} catch (PDOException $e) {
    $db->rollBack();
}
check($beforeFailure === $db->query('SELECT * FROM document_order_shipping_difference_products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC), 'Rollback restores all rows.');
$db->exec('DROP TRIGGER reject_difference_update; DELETE FROM document_proforma_product WHERE id_proforma=100');
$db->beginTransaction();
try {
    $service->plan(1);
    throw new LogicException('Missing paid snapshot must block rebuilding.');
} catch (RuntimeException $e) {
    check(str_contains($e->getMessage(), 'nie ma pozycji'), 'Expected missing snapshot validation.');
    $db->rollBack();
}
// Branchement dans notre ERP : route, entrée de menu de Wysyłki, contrôleur sans formulaire.
$root = dirname(__DIR__);
$routes = (string) file_get_contents($root . '/App/Core/Routes/Shipping/ShippingRoutes.php');
check(str_contains($routes, "'/ajax/shipments/{id:\\d+}/difference/rebuild'") && str_contains($routes, 'DifferenceRebuildController::class'), 'route POST de recalcul');
$view = (string) file_get_contents($root . '/App/Views/document/shipping/overview.view.php');
check(str_contains($view, 'rebuildShippingDifference(<?= (int)$row[\'id\'] ?>, this)') && str_contains($view, "/difference/rebuild'"), 'entrée « Przelicz różnice » dans le menu');
check(str_contains((string) file_get_contents($root . '/App/Controllers/Web/Shipping/DifferenceRebuildController.php'), "'application/json'"), 'contrôleur : corps JSON exigé');
echo "rebuild_shipping_difference_test: OK (SQLite fixtures; MySQL locking not exercised)\n";
