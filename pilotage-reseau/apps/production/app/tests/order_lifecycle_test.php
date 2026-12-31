<?php
/**
 * Vie d'une commande et de sa proforma, avec les vrais services et contrôleurs (conteneur de l'application) :
 *  1. numéros de proforma : jamais deux fois le même, même avec plusieurs créations en même temps ;
 *  2. PDF par identifiant public (celui de la file des boutiques), nom de fichier, copie en file pour la boutique ;
 *  3. proforma remplacée : l'ancienne annulée avec ses envois, la nouvelle en file ;
 *  4. archiver sans envoi, supprimer : proforma non payée annulée ; payée ou avec un paiement enregistré : refus, rien ne change ;
 *  5. « Przywróć do realizacji » : nouvelle proforma, journal ; refus avec WDT ou avis à la boutique ;
 *  6. modifier : seulement une commande ouverte sans WDT ; écrans de modification, suppression, historique, création ;
 *  7. commandes jamais envoyées hors de la demande, proformas à 0 et sans commande hors des rappels et de Płynność ;
 *  8. domówienie : nom des produits, gratuit à 0, identifiant manquant dit, copie de la proforma après accord de la boutique ;
 *  9. mail « zamówienie przyjęte » sans proforma après 48 h : vraie raison.
 * Rien ne sort : fausse boutique dans le test. Base : TFB_TEST_DSN, structures de TFB_TEST_SOURCE_DB (défaut erp) ;
 * base erp_order_lifecycle_test recréée puis supprimée.
 *
 *   php tests/order_lifecycle_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';

use App\Controllers\Web\Client\Order\OrderController;
use App\Controllers\Web\Document\ProformaController;
use App\Domain\Client\Order\CustomerOrderStatus as S;
use App\Exceptions\CustomException;
use App\Repositories\Document\Proforma\ProformaRepository;
use App\Services\Client\Order\OrderFulfilmentService;
use App\Services\Client\Order\OrderService;
use App\Services\Client\Order\OrderSupplementPusherService;
use App\Services\Client\Order\ShipmentStatusPullService;
use App\Services\Document\ProformaService;
use App\Services\Workshop\Migration\MigrationRunner;

defined('ROOT') || define('ROOT', '');
defined('CURRENCY_SYMBOL') || define('CURRENCY_SYMBOL', 'EUR');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING & ~E_NOTICE);
ini_set('error_log', '/dev/null'); ini_set('display_errors', '1');

$source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp';
$db = 'erp_order_lifecycle_test';
$dsn = (getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4';
$login = [getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: ''];

// Processus fils : une création de proforma parmi d'autres simultanées (numéro gardé jusqu'à la fin de la transaction).
if (($argv[1] ?? '') === '--number') {
    $p = new PDO($dsn . ';dbname=' . $db, ...array_merge($login, [[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]]));
    $p->exec("SET SESSION sql_mode = ''");
    $repo = new ProformaRepository($p);
    $p->beginTransaction();
    $n = $repo->nextNumber();
    usleep(60000);
    $p->prepare("INSERT INTO document_proforma (doc_num, id_customer, established_date, status, uuid) VALUES (?, 2, CURDATE(), 'issued', UUID())")->execute([$n]);
    $p->commit();
    exit(0);
}

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
try {
    $pdo = new PDO($dsn, $login[0], $login[1], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) { echo "order_lifecycle_test: SKIPPED (pas de base)\n"; exit(0); }

$pdo->exec("DROP DATABASE IF EXISTS {$db}"); $pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    foreach ($pdo->query("SELECT table_name AS t FROM information_schema.tables WHERE table_schema = " . $pdo->quote($source) . " AND table_type = 'BASE TABLE'")->fetchAll() as $t) {
        $pdo->exec("CREATE TABLE {$db}.`{$t['t']}` LIKE {$source}.`{$t['t']}`");
    }
    $pdo->exec("USE {$db}");
    $pdo->exec("SET SESSION sql_mode = ''");
    $pdo->exec("INSERT INTO document_proforma (id, doc_num, id_customer, uuid, status, established_date) VALUES (1, 'FP-00001/01/01/2026', 2, 'old-1', 'issued', '2026-01-01'), (2, 'FP-00002/01/01/2026', 2, 'old-2', 'cancelled', '2026-01-01'),
        (3, 'FP-00003/01/01/2026', 2, 'old-3', 'paid', '2026-01-01'), (4, 'FP-00004/01/01/2026', 2, 'old-4', 'issued', '2026-01-01')");
    $pdo->exec("INSERT INTO customer_order (id, id_customer, status, id_proforma, expected_shipping_date, create_order_date) VALUES (1, 2, 1, 1, CURDATE(), NOW()), (3, 2, 1, 3, CURDATE(), NOW()), (4, 2, 2, 4, CURDATE(), NOW())");
    $dead = $pdo->prepare("INSERT INTO outbox (type, payload_json, status, dedup_key, attempts, last_error, created_at) VALUES ('proforma.upload', ?, 'dead', ?, 6, ?, NOW() - INTERVAL ? DAY)");
    $program = 'Undefined property expectedShippingDate';
    foreach ([['old-1', $program, 2], ['old-2', $program, 2], ['old-1', 'HTTP 500', 2], ['old-1', $program, 90], ['old-3', $program, 2], ['old-4', $program, 2]] as $i => [$u, $err, $age]) $dead->execute([json_encode(['proforma_uuid' => $u]), "dead-$i", $err, $age]);
    foreach (['294_outbox_cancelled', '295_proforma_day_counter'] as $m) {
        for ($i = 0; $i < 2; $i++) foreach (MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . "/../migrations/tfb/{$m}.sql")) as $sql) $pdo->exec($sql);
    }
    $check($pdo->query('SELECT status FROM outbox ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) === ['pending', 'dead', 'dead', 'dead', 'dead', 'dead'], 'migration : only recent PDFs blocked by the corrected program error go back to the queue : not a cancelled or paid proforma, nor a closed order, nor an old row');
    $pdo->exec('DELETE FROM outbox'); $pdo->exec('DELETE FROM customer_order'); $pdo->exec('DELETE FROM document_proforma');
    $pdo->exec("INSERT INTO erp_company_data (id, proforma_company_name, proforma_company_nip, proforma_company_bank, proforma_company_swift) VALUES (1, 'Piekarnia Test', 'PL000', 'PL00', 'TESTPLPW')");
    $secret = str_repeat('ab', 32);
    $creds = json_encode(['secret' => $secret, 'webhooks_base_url' => 'https://shop.example.invalid/api']);
    $pdo->prepare("INSERT INTO customer (id, company, tax_number, active, franchise_network_id, franchisee_uid, franchisee_code, credentials) VALUES
        (1, 'Sklep Test', 'BE0000000000', 1, 1, 'shop-1', 'S1', ?), (2, 'Hurt Test', 'BE0000000001', 1, NULL, NULL, NULL, NULL), (3, 'Bez NIP', NULL, 1, NULL, NULL, NULL, NULL),
        (4, 'Sklep wyłączony', 'BE4', 0, 1, 'shop-4', 'S4', ?)")->execute([$creds, $creds]);
    $pdo->exec("INSERT INTO final_product (id, name, active, ppc, weight, cpp, cpl, lpp) VALUES (10, 'Croissant', 1, 8, 100, 40, 8, 5), (11, 'Chleb', 1, 4, 500, 40, 8, 5)");
    $pdo->exec("INSERT INTO customer_order_status_type (id, name) VALUES (1, 'Oczekujące'), (3, 'W transporcie'), (5, 'Zarchiwizowane')");
    $day = (new DateTimeImmutable('+3 days'))->format('Y-m-d');
    $order = function (int $id, int $customer, string $ref = '', array $o = []) use ($pdo, $day): void {
        $o += ['id' => $id, 'id_customer' => $customer, 'reference' => $ref, 'status' => 1, 'expected_shipping_date' => $day, 'create_order_date' => date('Y-m-d H:i:s'), 'order_description' => ''];
        $pdo->prepare('INSERT INTO customer_order (' . implode(',', array_keys($o)) . ') VALUES (' . implode(',', array_fill(0, count($o), '?')) . ')')->execute(array_values($o));
        $pdo->exec("INSERT INTO customer_order_product (id_order, id_product, quantity_carton, expected_quantity_carton, purchase_price) VALUES ({$id}, 10, 2, 2, 25)");
    };
    $col = fn(string $sql) => $pdo->query($sql)->fetchColumn();
    $status = fn(int $id) => (int) $col("SELECT status FROM customer_order WHERE id = {$id}");
    $pfOf = fn(int $id) => $pdo->query("SELECT p.* FROM document_proforma p JOIN customer_order o ON o.id_proforma = p.id WHERE o.id = {$id}")->fetch();
    $jobs = fn(string $uuid) => $pdo->query('SELECT status, payload_json FROM outbox WHERE dedup_key LIKE ' . $pdo->quote('%' . $uuid . '%'))->fetchAll();
    $refused = function (callable $f): ?Throwable { try { $f(); return null; } catch (Throwable $e) { return $e; } };

    $container = require __DIR__ . '/../App/Core/bootstrap.php';
    $container->set(PDO::class, $pdo);
    $_SESSION = [];
    $orders = $container->get(OrderService::class);
    $proformas = $container->get(ProformaService::class);
    $fulfilment = $container->get(OrderFulfilmentService::class);

    $pdo->exec('ALTER TABLE customer_order AUTO_INCREMENT = 900');

    // 1. Numéros.
    $procs = [];
    for ($i = 0; $i < 6; $i++) $procs[] = proc_open([PHP_BINARY, __FILE__, '--number'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $x);
    $codes = array_map('proc_close', $procs);
    $nums = $pdo->query('SELECT doc_num FROM document_proforma')->fetchAll(PDO::FETCH_COLUMN);
    $check($codes === [0, 0, 0, 0, 0, 0] && count($nums) === 6 && count(array_unique($nums)) === 6, 'six proformas created at the same time : six different numbers');
    $pdo->exec("INSERT INTO document_proforma (doc_num, id_customer, established_date, uuid) VALUES (" . $pdo->quote(preg_replace('/\d{5}/', '00041', $nums[0], 1)) . ", 2, CURDATE(), 'x')");
    $order(100, 2);
    $r = $refused(fn() => $proformas->insertFromOrder(100));
    $check($r === null && str_contains((string) $pfOf(100)['doc_num'], '00042'), 'a number given outside the counter is respected : the next one follows the highest of the day');

    // 2. PDF et copie boutique.
    $order(101, 1, 'ORD-101');
    $proformas->insertFromOrder(101);
    $pf = $pfOf(101);
    $doc = $refused(fn() => $GLOBALS['pdf'] = $proformas->generateDocumentPDFBytesByUuid($pf['uuid']));
    $check($doc === null && str_starts_with(ltrim($GLOBALS['pdf']['file_string']), '%PDF'), 'PDF by public id (shop queue) is produced' . ($doc ? ' : ' . $doc->getMessage() : ''));
    $check(str_ends_with($proformas->generateDocumentPDF((int) $pf['id'])['filename'], '.pdf') && !str_contains($proformas->generateDocumentPDF((int) $pf['id'])['filename'], '/'), 'file name ends with .pdf, without slashes');
    $j = $jobs($pf['uuid']); $p = json_decode($j[0]['payload_json'] ?? '{}', true);
    $check(count($j) === 1 && $j[0]['status'] === 'pending' && $p['order_key'] === 'ORD-101' && $p['callback_url'] === 'https://shop.example.invalid/api/webhooks/material-orders/confirmation', 'shop order : one copy queued with its confirmation address');
    $check($jobs($pfOf(100)['uuid']) === [], 'client without shop : nothing queued');
    $container->get(ProformaRepository::class)->markNotified($pf['uuid']);
    $check($pfOf(101)['status'] === 'issued' && (int) $pfOf(101)['is_sent_to_franchise'] === 1, 'shop notified : the proforma keeps its status « issued »');
    $e = $refused(fn() => $proformas->insertFromOrder(101));
    $check($e instanceof CustomException && $e->getCode() === 409, 'second click : refused, one proforma');

    // 3. Remplacement.
    $pdo->exec('UPDATE customer_order_product SET quantity_carton = 5 WHERE id_order = 101');
    $orders->regenerateUnpaidProforma(101);
    $new = $pfOf(101);
    $check($new['uuid'] !== $pf['uuid'] && $col("SELECT status FROM document_proforma WHERE id = {$pf['id']}") === 'cancelled' && $jobs($pf['uuid'])[0]['status'] === 'cancelled' && $jobs($new['uuid'])[0]['status'] === 'pending',
        'changed order : old proforma and its queued copy cancelled, new one queued for the shop');

    // 3b. Wpłata częściowa : przechodzi na nową proformę ; cofnięta nie blokuje archiwizacji.
    $order(99, 1, 'ORD-99'); $proformas->insertFromOrder(99); $old = $pfOf(99);
    $pdo->exec("INSERT INTO n_proforma_payment (id_proforma, paid_on, amount, recorded_at) VALUES ({$old['id']}, CURDATE(), 10, NOW())");
    $pdo->exec('UPDATE customer_order_product SET quantity_carton = 6 WHERE id_order = 99');
    $orders->regenerateUnpaidProforma(99);
    $new99 = $pfOf(99);
    $check($new99['uuid'] !== $old['uuid'] && $new99['status'] === 'issued' && $jobs($old['uuid'])[0]['status'] === 'cancelled' && (int) $col('SELECT id_proforma FROM n_proforma_payment') === (int) $new99['id'],
        'changed order with a partial payment : the payment follows the new proforma, the old copy is withdrawn');
    $check($refused(fn() => $fulfilment->archiveWithoutShipping(99, 'x'))?->getCode() === 409, 'partial payment : archive refused');
    $pdo->exec('UPDATE n_proforma_payment SET cancelled_at = NOW()');
    $check($refused(fn() => $fulfilment->archiveWithoutShipping(99, 'x')) === null && $status(99) === S::ARCHIVED, 'payment taken back (Cofnij wpłatę) : archive accepted');
    $pdo->exec('DELETE FROM n_proforma_payment');

    // 4. Archiver, supprimer.
    $pdo->exec("INSERT INTO communication_message (message_type, id_customer, id_proforma, status, variables_json) VALUES ('proforma_reminder_1', 1, {$new['id']}, 'queued', '{}')");
    $fulfilment->archiveWithoutShipping(101, 'test');
    $check($status(101) === S::ARCHIVED && $pfOf(101)['status'] === 'cancelled' && $jobs($new['uuid'])[0]['status'] === 'cancelled' && $col('SELECT status FROM communication_message') === 'cancelled',
        'archived without shipping : proforma, reminder and shop copy cancelled');
    $order(102, 2); $order(103, 2); $order(104, 2);
    foreach ([102, 103, 104] as $id) $proformas->insertFromOrder($id);
    $proformas->markPaid((int) $pfOf(102)['id']);
    $pdo->exec("INSERT INTO n_proforma_payment (id_proforma, paid_on, amount, recorded_at) VALUES ({$pfOf(103)['id']}, CURDATE(), 10, NOW())");
    foreach ([102, 103] as $id) {
        $a = $refused(fn() => $fulfilment->archiveWithoutShipping($id, 'x')); $d = $refused(fn() => $orders->delete($id));
        $check($a?->getCode() === 409 && $d?->getCode() === 409 && str_contains($a->getMessage(), '#' . $id) && $status($id) === 1 && $pfOf($id)['status'] !== 'cancelled', "payment on #{$id} : archive and delete refused with its number, nothing changed");
    }
    $lateDay = (new DateTimeImmutable('-3 days'))->format('Y-m-d');
    $pdo->exec("UPDATE customer_order SET expected_shipping_date = '{$lateDay}' WHERE id IN (102, 104)");
    $a = $refused(fn() => $fulfilment->closeLate([104, 102], 'archived', $day, null, 'x'));
    $check($a?->getCode() === 409 && $status(104) === 1 && $pfOf(104)['status'] === 'issued', 'bulk archive with one paid order : the whole lot refused');
    $check($fulfilment->closeLate([104], 'archived', $day, null, 'x') === [104] && $pfOf(104)['status'] === 'cancelled', 'bulk archive : proforma cancelled');
    $order(105, 2); $proformas->insertFromOrder(105); $p105 = (int) $pfOf(105)['id'];
    $orders->delete(105);
    $check(!$col('SELECT COUNT(*) FROM customer_order WHERE id = 105') && $col("SELECT status FROM document_proforma WHERE id = {$p105}") === 'cancelled' && $col("SELECT COUNT(*) FROM customer_order_changelog WHERE id_order = 105 AND action_type = 'delete'"),
        'deleted : proforma cancelled, history kept');
    $order(106, 2, '', ['id_wdt' => 5, 'status' => 3]); $order(107, 2, '', ['status' => 3]);
    $check($refused(fn() => $orders->delete(106))?->getCode() === 409 && $refused(fn() => $orders->delete(107))?->getCode() === 409 && $status(106) === 3 && $status(107) === 3, 'WDT or shipped : never deleted');
    $order(108, 2); $pdo->exec('INSERT INTO n_prod_order_demand (id_order, id_customer_order, id_final_product, quantity) VALUES (1, 108, 10, 2)');
    $check(str_contains((string) $refused(fn() => $orders->delete(108))?->getMessage(), 'planie produkcji') && $status(108) === 1, 'order of an approved production plan : clear refusal');

    // 5. Retour.
    $r = $fulfilment->restore(101, 'Przywrócone do realizacji');
    $check($status(101) === 1 && $r['id_proforma'] && $pfOf(101)['status'] === 'issued' && (int) $pfOf(101)['id'] === $r['id_proforma'] && $jobs($pfOf(101)['uuid'])[0]['status'] === 'pending',
        'restored : pending again with a new proforma, queued for the shop');
    $check(str_contains((string) $col("SELECT GROUP_CONCAT(changed_fields) FROM customer_order_changelog WHERE id_order = 101"), 'Przywrócone do realizacji'), 'restored : written in the history');
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, order_description, expected_shipping_date, create_order_date, invoice_num) SELECT 98, id_customer, NULL, 1, '', '2026-01-05', NOW(), '' FROM customer_order WHERE id = 107");
    $check($refused(fn() => $fulfilment->completeWithoutWdt(98, 'x')) instanceof DomainException && $status(98) === 1, 'not shipped yet : cannot be completed');
    $check($fulfilment->closeLate([98], 'shipped', date('Y-m-d'), null, 'Już wyjechało wcześniej') === [98] && $status(98) === 3, 'late order closed as already left : in transit, no WDT');
    $fulfilment->completeWithoutWdt(98, 'Dostarczone (potwierdzone w biurze)');
    $check($status(98) === 2 && str_contains((string) $col("SELECT GROUP_CONCAT(changed_fields) FROM customer_order_changelog WHERE id_order = 98"), 'potwierdzone w biurze'), 'delivered by hand : completed, written in the history');
    $check($refused(fn() => $fulfilment->completeWithoutWdt(98, 'x')) instanceof DomainException && $refused(fn() => $fulfilment->completeWithoutWdt(106, 'x')) instanceof DomainException && $status(106) === 3, 'twice, or with a WDT : refused');
    $pdo->exec('DELETE FROM customer_order WHERE id = 98');
    $check($fulfilment->restore(107, 'x') === ['id_proforma' => null] && $status(107) === 1, 'marked shipped by mistake (no WDT) : restored');
    $order(109, 1, 'ORD-109', ['status' => 3]);
    $pdo->exec("INSERT INTO webhook_outbox_shipments (id_order, shop_uid, url, event_id, payload_json) VALUES (109, 'shop-1', 'x', 'e', '{}')");
    $check($refused(fn() => $fulfilment->completeWithoutWdt(109, 'x')) instanceof DomainException && $status(109) === 3, 'shop already told : the shop confirms, not the office');
    $check($refused(fn() => $fulfilment->restore(106, 'x')) instanceof DomainException && $refused(fn() => $fulfilment->restore(109, 'x')) instanceof DomainException
        && $refused(fn() => $fulfilment->restore(101, 'x')) instanceof DomainException && $status(106) === 3 && $status(109) === 3, 'WDT, shop already told, already pending : refused');
    $order(110, 2, '', ['status' => 2]);
    $check($refused(fn() => $fulfilment->restore(110, 'x')) instanceof DomainException && $status(110) === 2, 'delivered : never reopened');
    $receivable = (new ReflectionClassConstant(ShipmentStatusPullService::class, 'RECEIVABLE'))->getValue();
    $allowed = S::allowedFrom(S::DELIVERED); sort($receivable); sort($allowed);
    $check($receivable === $allowed, 'shop reception uses the same table of allowed changes');

    // 6. Écrans.
    $web = new class(...array_map(fn($p) => $container->get($p->getType()->getName()), (new ReflectionClass(OrderController::class))->getConstructor()->getParameters())) extends OrderController {
        public array $seen = []; public array $body = [];
        public function view($name, $data = []) { $this->seen = ['name' => $name, 'errors' => $this->errors] + $data; }
        protected function redirect(string $path): never { throw new RuntimeException('REDIRECT ' . $path); }
        protected function getJson(Symfony\Component\HttpFoundation\Request $request): array { return $this->body; }
        public function open(string $method, int $id, string $verb = 'GET', array $post = []): string
        {
            $_SERVER['REQUEST_METHOD'] = $verb; $_POST = $post; $this->errors = []; $this->seen = [];
            try { $this->$method($id); return ''; } catch (RuntimeException $e) { return $e->getMessage(); }
        }
        public function html(): string
        {
            $data = $this->seen; $errors = $data['errors'];
            ob_start();
            (function () use ($data, $errors) { extract($data); require __DIR__ . '/../App/Views/' . $data['name'] . '.view.php'; })->call(new class { public function view($n) {} });
            return (string) ob_get_clean();
        }
    };
    $web->open('editOrder', 999);
    $check(array_key_exists('row', $web->seen) && $web->seen['row'] === null && str_contains($web->html(), 'Zamówienie nie istnieje'), 'edit of a missing order : page with the message');
    $order(97, 2, '', ['status' => 3]);
    $web->open('editOrder', 97); $check(str_contains($web->html(), '/client-orders/97/delivered') && str_contains($web->html(), '/client-orders/97/restore'), 'order left without a WDT : « Dostarczone » and « Przywróć » on its page');
    $stages = fn(int $id) => array_column($container->get(App\Services\Client\Order\OrderTimelineService::class)->forOrder($id), null, 'label');
    $t = $stages(97);
    $check($t['Wysłane']['state'] === 'done' && str_contains($t['Wysłane']['meta'], 'ręcznie') && $t['Wysłane']['action'] === null && $t['Dostarczone']['state'] !== 'done', 'marked as sent without documents : the timeline says so, no « Wyślij dzień »');
    $order(96, 2); $check($stages(96)['Wysłane']['state'] !== 'done' && $stages(96)['Wysłane']['action']['label'] === 'Wyślij dzień', 'open order : still to send');
    $r1 = $web->ajaxCompleteOrder(97); $r2 = $web->ajaxCompleteOrder(97);
    $check($stages(97)['Dostarczone']['state'] === 'done' && $stages(97)['Wysłane']['state'] === 'done', '« Dostarczone » by hand : both stages done');
    $check($r1->getStatusCode() === 200 && $status(97) === 2 && $r2->getStatusCode() >= 400 && str_contains((string) json_decode($r2->getContent(), true)['message'], 'nie jest w transporcie'), '« Dostarczone » : completed ; twice : clear refusal');
    $web->open('editOrder', 106);
    $check(!str_contains($web->html(), '/client-orders/106/delivered'), 'order with a WDT : the driver confirms, no button');
    $html = $web->html();
    $check(str_contains($html, 'Tylko do odczytu') && !str_contains($html, 'id="orderForm"') && !str_contains($html, '/client-orders/106/delete') && str_contains($html, '/client-orders/106/changelog'), 'order with WDT : read-only page with history, no form, no delete');
    $told = !str_contains($html, 'nie dostanie automatycznej informacji');
    $order(119, 1); $web->open('editOrder', 119); $manual = str_contains($web->html(), 'nie dostanie automatycznej informacji');
    $web->open('editOrder', 109); $check($told && $manual && !str_contains($web->html(), 'nie dostanie automatycznej'), 'order typed by hand for a shop client : the page says that the shop will not be told');
    $post = ['expected_shipping_date' => $day, 'order_description' => 'nowy opis', 'products' => [['id_product' => 10, 'quantity' => 9, 'price' => 25]]];
    $web->open('editOrder', 106, 'POST', $post);
    $check(http_response_code() === 409 || str_contains(implode(' ', $web->seen['errors']), 'nie zostały zapisane'), 'saving it : told that nothing was saved');
    $check((int) $col('SELECT quantity_carton FROM customer_order_product WHERE id_order = 106') === 2 && $refused(fn() => $orders->updateOrderWithProducts(106, $post))?->getCode() === 409, 'and the service refuses too');
    $web->open('editOrder', 107);
    $html = $web->html();
    $check(str_contains($html, 'id="orderForm"') && str_contains($html, 'Usuń zamówienie') && str_contains($html, 'Historia zmian') && preg_match('/name="form_token" value="[0-9a-f]{32}"/', $html) === 1, 'open order : form, discreet delete, history');
    $go = $web->open('editOrder', 107, 'POST', $post + ['form_token' => str_repeat('a', 32)]);
    $check($go === 'REDIRECT /client-orders' && (int) $col('SELECT quantity_carton FROM customer_order_product WHERE id_order = 107') === 9, 'open order : saved');
    // Dwie osoby z tym samym zamówieniem otwartym : druga nie nadpisuje pierwszej.
    $web->open('editOrder', 107); $v = $web->seen['order_version'];
    $edit = fn(string $token, int $qty, string $text) => ['form_token' => str_repeat($token, 32), 'order_version' => $v, 'expected_shipping_date' => $day, 'order_description' => $text, 'products' => [['id_product' => 10, 'quantity' => $qty, 'price' => 25]]];
    $qty = fn() => (int) $col('SELECT quantity_carton FROM customer_order_product WHERE id_order = 107');
    $check($web->open('editOrder', 107, 'POST', $edit('e', 12, 'nowy opis')) === 'REDIRECT /client-orders' && $qty() === 12, 'first person : saved');
    $check($web->open('editOrder', 107, 'POST', $edit('f', 3, 'dzwonić przed dostawą')) === '' && $qty() === 12 && str_contains(implode(' ', $web->seen['errors']), 'w międzyczasie'), 'second person : refused, the first change stays');
    $_POST = $edit('f', 3, 'dzwonić przed dostawą'); $html = $web->html();
    $check(str_contains($html, 'dzwonić przed dostawą') && str_contains($html, 'Otwórz aktualne zamówienie') && str_contains($html, 'name="order_version" value="' . $v . '"'), 'what was typed stays on the page, with a link to the current order');
    $check($web->open('editOrder', 107, 'POST', $edit('f', 3, 'dzwonić przed dostawą')) === '' && $qty() === 12, 'saving again : still refused');
    $check($web->open('editOrder', 107, 'POST', $edit('e', 9, 'nowy opis')) === 'REDIRECT /client-orders' && $qty() === 9, 'first person, back in the browser : her own save is not a conflict');
    $web->open('editOrder', 107, 'POST', ['expected_shipping_date' => $day, 'products' => [['id_product' => 10, 'quantity' => 0, 'price' => 25]]]);
    $check($web->seen['errors'] !== [] && str_contains($web->html(), 'nie zostało zapisane') , 'incomplete order : message, data kept on the page');
    $check(count($web->seen['old_products']) === 1 && $web->seen['old_products'][0]['product_name'] === 'Croissant', 'a line outside the price list is kept too');
    $web->open('deleteOrder', 106); $check(str_contains($web->html(), 'nie można usunąć') && !str_contains($web->html(), 'btn-danger'), 'delete page of a shipped order : reason, no button');
    $web->open('deleteOrder', 102, 'POST'); $check(str_contains((string) $web->seen['delete_block'], 'opłacona') && $status(102) === 1, 'delete of a paid order : reason shown');
    $check($web->open('deleteOrder', 107, 'POST') === 'REDIRECT /client-orders' && str_contains($_SESSION['order_notice'], '#107'), 'delete : done and said on the list');
    $web->open('showChangelog', 107); $check(str_contains($web->html(), 'nie ma już w systemie'), 'history of a deleted order stays readable');
    $web->open('showChangelog', 101); $check(str_contains($web->html(), 'Zarchiwizowane') && str_contains($web->html(), 'Przywrócone do realizacji'), 'history : status names and reason in Polish');
    $new = ['id_customer' => 2, 'expected_shipping_date' => $day, 'order_description' => 'X', 'products' => [['id_product' => 10, 'quantity' => 1, 'price' => 5]], 'form_token' => str_repeat('b', 32)];
    $before = (int) $col('SELECT COUNT(*) FROM customer_order');
    $first = $web->open('createOrderForClient', 2, 'POST', $new); $second = $web->open('createOrderForClient', 2, 'POST', $new);
    $check(str_starts_with($first, 'REDIRECT /client-orders/') && $first === $second && (int) $col('SELECT COUNT(*) FROM customer_order') === $before + 1, 'new order sent twice : created once');
    $again = $new; $again['products'][0]['quantity'] = 3;
    $web->open('createOrderForClient', 2, 'POST', $again);
    $check((int) $col('SELECT COUNT(*) FROM customer_order') === $before + 1 && str_contains(implode(' ', $web->seen['errors']), 'zapisał już zamówienie') && $web->seen['form_token'] !== $new['form_token'],
        'changed form after « back » : told that the order exists, a new one only on a second save');
    $edit = $post + ['form_token' => str_repeat('d', 32)]; $order(118, 2);
    $web->open('editOrder', 118, 'POST', $edit); $edit['products'][0]['quantity'] = 11; $web->open('editOrder', 118, 'POST', $edit);
    $check((int) $col('SELECT quantity_carton FROM customer_order_product WHERE id_order = 118') === 11, 'edit corrected after « back » : saved, never dropped in silence');
    $bad = $new; $bad['products'][0]['quantity'] = 99999999999; $bad['form_token'] = str_repeat('c', 32);
    $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES'");
    $bad = $web->open('createOrderForClient', 2, 'POST', $bad);
    $pdo->exec("SET SESSION sql_mode = ''");
    $check($bad === '' && str_contains(implode(' ', $web->seen['errors']), 'nie zostało zapisane') && !str_contains(implode(' ', $web->seen['errors']), 'SQLSTATE') && !empty($web->seen['old_products']), 'new order that cannot be saved : said, entered lines kept');
    $order(111, 2, '', ['status' => 5]);
    $j = json_decode($web->ajaxRestoreOrder(111)->getContent(), true); $r2 = $web->ajaxRestoreOrder(106);
    $check($j['ok'] && $status(111) === 1 && $r2->getStatusCode() === 409 && str_contains(json_decode($r2->getContent(), true)['message'], 'WDT'), 'restore action : clear answers');
    $web->body = ['status' => 5]; $r = $web->ajaxUpdateOrder(102);
    $check($r->getStatusCode() === 409 && str_contains(json_decode($r->getContent(), true)['message'], 'opłacona'), 'archive of a paid order from the list : the reason is shown');
    $web->body = ['99999']; $r = $web->ajaxGetPickingList(); $m = json_decode($r->getContent(), true)['message'];
    $check($r->getStatusCode() === 409 && str_contains($m, '#99999'), 'picking list of a deleted order : clear message');
    $pc = $container->get(ProformaController::class);
    $order(112, 2); $order(113, 3);
    $r = $pc->ajaxInsertProformaFromOrder(112); $j = json_decode($r->getContent(), true);
    $check($r->getStatusCode() === 200 && $j['id'] === (int) $pfOf(112)['id'] && str_contains($j['message'], $pfOf(112)['doc_num']), 'issue proforma : its id and number are returned');
    $r = $pc->ajaxInsertProformaFromOrder(113); $m = json_decode($r->getContent(), true)['message'];
    $check($r->getStatusCode() === 422 && str_contains($m, 'NIP') && !preg_match('/SQLSTATE|[A-Z]+_[A-Z]+/', $m), 'issue proforma without VAT number : what is missing, no technical text');

    // 7. Demande, rappels, Płynność.
    $order(114, 2, '', ['status' => 5]); $order(115, 2, '', ['status' => 5, 'id_wdt' => 9]);
    $pdo->exec("UPDATE customer_order_product SET quantity_carton = 1000 WHERE id_order = 114"); $pdo->exec("UPDATE customer_order_product SET quantity_carton = 300 WHERE id_order = 115");
    $counted = (float) array_sum(array_column($container->get(App\Repositories\Forecast\ForecastRepository::class)->cartonsByDay($day, $day), 'cartons'));
    $loads = (float) array_sum(array_column($container->get(App\Repositories\Logistics\LogisticsPlanRepository::class)->orderLines($day, $day), 'cartons'));
    $check($counted >= 300 && $counted < 1000 && $loads >= 300 && $loads < 1000, "archived without shipping is not demand ; archived with a WDT still is ({$counted}, {$loads})");
    $due = fn() => array_map('intval', array_column($container->get(ProformaRepository::class)->getUnpaidForReminder(), 'id'));
    $order(116, 2, '', ['is_freebie' => 1]); $proformas->insertFromOrder(116);
    $order(117, 2); $proformas->insertFromOrder(117); $p117 = (int) $pfOf(117)['id'];
    $check(in_array($p117, $due(), true) && !in_array((int) $pfOf(116)['id'], $due(), true), 'free order (0 EUR) : never reminded');
    $pdo->exec('UPDATE customer_order SET status = 5 WHERE id = 117');   // ancien cas : archivée avant cette règle, proforma restée « issued »
    $liq = array_map('intval', array_column($container->get(App\Repositories\Finances\LiquidityCheckRepository::class)->unpaidProformas(), 'id'));
    $check(!in_array($p117, $due(), true) && !in_array($p117, $liq, true) && $pfOf(117)['status'] === 'issued', 'older archived order : no reminder, not in Płynność, document unchanged');

    // 8. Domówienie, fausse boutique.
    $push = new class(...array_map(fn($p) => $container->get($p->getType()->getName()), (new ReflectionClass(OrderSupplementPusherService::class))->getConstructor()->getParameters())) extends OrderSupplementPusherService {
        public array $sent = [];
        protected function httpPostJson(string $url, string $rawJson, array $extraHeaders = []): array { $this->sent[] = json_decode($rawJson, true); return [200, '{}', null]; }
    };
    $order(120, 1, '', ['order_type' => 'SUPPLEMENT', 'is_freebie' => 1, 'supplement_push_status' => 'pending']); $proformas->insertFromOrder(120);
    $check($jobs($pfOf(120)['uuid']) === [], 'supplement not known by the shop yet : its proforma waits');
    $check($push->push(120) && $push->sent[0]['products'][0]['name'] === 'Croissant' && (float) $push->sent[0]['products'][0]['pack_price_net'] === 0.0, 'free supplement : product name and price 0');
    $check((float) $push->sent[0]['products'][0]['pack_size_in_base_unit'] === (float) $col('SELECT p.ppc FROM customer_order_product c JOIN final_product p ON p.id = c.id_product WHERE c.id_order = 120 LIMIT 1')
        && (float) $push->sent[0]['products'][0]['pack_size_in_base_unit'] > 1, 'pieces per carton, as the shop counts its order (cartons × pack size), never 1');
    $check(json_decode($jobs($pfOf(120)['uuid'])[0]['payload_json'] ?? '{}', true)['order_key'] === $push->sent[0]['order_key'], 'accepted supplement : its proforma is queued under the same key');
    $order(121, 1, '', ['order_type' => 'SUPPLEMENT']); $push->push(121);
    $check((float) $push->sent[1]['products'][0]['pack_price_net'] === 25.0, 'paid supplement : its price');
    $pdo->prepare("INSERT INTO customer (id, company, tax_number, credentials) VALUES (5, 'Bez identyfikatora', 'BE5', ?)")->execute([$creds]);
    $order(122, 5, '', ['order_type' => 'SUPPLEMENT', 'supplement_push_status' => 'pending']);
    $check(!$push->push(122) && $col('SELECT supplement_push_status FROM customer_order WHERE id = 122') === 'failed', 'shop identifier missing : marked failed, visible in Stan wysyłek');
    $check(array_column($container->get(App\Repositories\Client\ClientRepository::class)->disconnectedShops(), 'id') === [4], 'connected shop with an inactive client card is listed');

    // 9. Mail sans proforma.
    $events = $container->get(App\Services\Communication\MailEventSource::class);
    $order(130, 2, '', ['create_order_date' => date('Y-m-d H:i:s', time() - 49 * 3600)]); $order(131, 2);
    $late = $events->context('order_received', ['id' => 130]); $fresh = $events->context('order_received', ['id' => 131]); $gone = $events->context('order_received', ['id' => 104]);
    $check($late['late'] === 'proforma' && !$late['wait'] && $fresh['wait'] && $fresh['late'] === null, 'no proforma : waits 48 h, then the case is flagged');
    $check($gone['docs'] === [] && $gone['late'] === null, 'cancelled proforma is never attached');
    $pdo->exec("INSERT INTO n_doc_distribution SELECT * FROM {$source}.n_doc_distribution WHERE id_customer = 0");
    $pdo->exec("UPDATE n_doc_distribution SET mail_to = 'head' WHERE doc_key = 'proforma'");
    $pdo->exec("UPDATE customer SET email_head = 'klient@example.org' WHERE id = 2");
    $pdo->exec("INSERT INTO n_mail_rule (code, event, template_type, recipient_kind, enabled, start_ref_id) VALUES ('ORDER_CONFIRMATION', 'order_received', 'order_confirmation', 'distribution', 1, 129)");
    $result = $container->get(App\Services\Communication\MailAutomationService::class)->dispatch();
    $case = $pdo->query("SELECT status, reason FROM n_mail_dispatch WHERE ref_key = 'order:130'")->fetch();
    $check($case && $case['status'] === 'skipped' && str_contains((string) $case['reason'], 'Wystaw proformę') && $result['waiting'] === 1, 'the missing proforma is written with what to do ; the recent order still waits');
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS {$db}");
}
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
