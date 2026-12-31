<?php
/**
 * File durable des décisions de réclamation (réglage complaints.shop_queue, migration 293 ; d'après complaint_decision_queue_test
 * et complaint_delivery_mysql_test de ProductionApp) : dormante par défaut, puis décision et envoi enregistrés ensemble, reprises,
 * ordre, pause, quantité dans l'unité de la boutique, jamais de retour à l'envoi direct.
 *
 *   php tests/complaint_decision_queue_test.php
 *
 * Vraies transactions sur une base jetable (fx_file_queue_test) ; boutique simulée, rien ne sort.
 */
declare(strict_types=1);
require __DIR__ . '/../public/vendor/autoload.php';

use App\Core\TransactionManager;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Complaint\ComplaintDeliveryRepository;
use App\Repositories\Complaint\ComplaintRepository;
use App\Repositories\Complaint\ComplaintShopSyncRepository;
use App\Repositories\Complaint\Product\ComplaintProductPendingRepository;
use App\Services\Client\Complaint\ComplaintCollectorService;
use App\Services\Client\Complaint\ComplaintDecisionService;
use App\Services\Client\Complaint\ComplaintService;
use App\Services\Workshop\Migration\MigrationRunner;

try {
    $connect = fn() => new PDO((getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root',
        getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo = $connect();
} catch (PDOException $e) {
    echo "complaint_decision_queue_test: SKIPPED (no database: {$e->getMessage()})\n";
    exit(0);
}
$db = 'fx_file_queue_test';
$pdo->exec("DROP DATABASE IF EXISTS {$db}");
$pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$pdo->exec("USE {$db}");
register_shutdown_function(fn() => $connect()->exec("DROP DATABASE IF EXISTS {$db}"));

$n = 0; $fail = 0;
$check = function (bool $ok, string $label) use (&$n, &$fail) { $n++; if (!$ok) $fail++; echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; };
$err = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };

$pdo->exec("CREATE TABLE complaint (id INT AUTO_INCREMENT PRIMARY KEY, complaint_key VARCHAR(36) NOT NULL, id_customer INT, id_product INT NULL,
    complaint_type ENUM('PRODUCT','NON_PRODUCT') NOT NULL DEFAULT 'PRODUCT', acceptance_status ENUM('NEW','IN_REVIEW','ACCEPTED','REJECTED') NULL,
    accepted_quantity INT NOT NULL DEFAULT 0, product_quantity DECIMAL(12,3) NULL, compensation_method ENUM('REFUND','REPLACEMENT','CREDIT') NULL, production_response TEXT NULL,
    closed_on DATETIME NULL, accepted_at DATETIME NULL, notified_at DATETIME NULL, delivery_withdrawn_at DATETIME NULL) ENGINE=InnoDB");
$pdo->exec('CREATE TABLE complaint_product_pending (id INT AUTO_INCREMENT PRIMARY KEY, id_customer INT, id_final_product INT, pending_product_qty INT, UNIQUE KEY (id_customer, id_final_product)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE customer (id INT PRIMARY KEY, franchisee_uid VARCHAR(64) NULL, credentials TEXT NULL) ENGINE=InnoDB');
$pdo->exec("CREATE TABLE outbox (id BIGINT AUTO_INCREMENT PRIMARY KEY, type VARCHAR(64) NOT NULL, payload_json LONGTEXT NOT NULL, status ENUM('pending','processing','done','failed','dead') NOT NULL DEFAULT 'pending',
    dedup_key VARCHAR(128) NULL UNIQUE, attempts INT NOT NULL DEFAULT 0, next_try_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, last_error TEXT NULL, locked_at DATETIME NULL, locked_by VARCHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE n_prod_param (code VARCHAR(64) PRIMARY KEY, value TEXT NOT NULL, default_value TEXT NOT NULL, value_type ENUM('int','decimal','string','bool','time','json') NOT NULL,
    unit VARCHAR(16) NULL, description_pl VARCHAR(255) NOT NULL, description_fr VARCHAR(255) NOT NULL)");
$run = function (string $file) use ($pdo) { foreach (MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/' . $file)) as $sql) $pdo->exec($sql); };
$pdo->exec('CREATE TABLE user (id INT PRIMARY KEY) ENGINE=InnoDB');
foreach (['259_complaint_shop_sync.sql', '089_send_issue_actions.sql', '304_background_jobs.sql'] as $file) $run($file);
$secret = str_repeat('ab', 32);
$credentials = json_encode(['secret' => $secret, 'webhooks_base_url' => 'https://shop.invalid/']);
$pdo->prepare('INSERT INTO customer VALUES (9, ?, ?), (10, NULL, NULL), (11, ?, ?)')->execute(['shop-9', $credentials, 'shop-11', $credentials]);
$pdo->exec("INSERT INTO complaint (id, complaint_key, id_customer, id_product, complaint_type, acceptance_status, product_quantity) VALUES
    (7, 'CMP-7', 9, 42, 'PRODUCT', 'NEW', 6), (8, 'CMP-8', 9, NULL, 'NON_PRODUCT', 'NEW', NULL), (9, 'CMP-9', 10, 43, 'PRODUCT', 'NEW', 5), (10, 'CMP-10', 9, 44, 'PRODUCT', 'NEW', 5),
    (11, 'CMP-11', 11, 45, 'PRODUCT', 'NEW', 5), (12, 'CMP-12', 9, 46, 'PRODUCT', 'NEW', 5)");

/** Boutique simulée : contrat 3 confirmé, sauf réponse préparée. */
final class QueueShop extends ComplaintCollectorService
{
    public array $calls = [];
    public ?array $reply = null;
    public ?Closure $during = null;
    protected function httpPostJson(string $url, string $rawJson, array $extraHeaders = []): array
    {
        $body = json_decode($rawJson, true);
        $this->calls[] = ['url' => $url, 'raw' => $rawJson, 'body' => $body, 'headers' => $extraHeaders];
        if ($this->during) { $f = $this->during; $this->during = null; $f(); }
        return $this->reply ?? [200, json_encode(['ok' => true, 'updated' => 1, 'superseded' => false] + array_intersect_key($body, ['update_contract' => 1, 'delivery_sequence' => 1, 'delivery_event' => 1])), null];
    }
}
$pendingRepo = new ComplaintProductPendingRepository($pdo);
$build = function (?ComplaintDeliveryRepository $delivery = null) use ($pdo, $pendingRepo): array {
    $delivery ??= new ComplaintDeliveryRepository($pdo);
    $tx = new TransactionManager($pdo); $sync = new ComplaintShopSyncRepository($pdo);
    $complaints = (new ReflectionClass(ComplaintService::class))->newInstanceWithoutConstructor();
    foreach (['transactionManager' => $tx, 'complaintRepository' => new ComplaintRepository($pdo), 'complaintProductPendingRepository' => $pendingRepo] as $p => $v) (new ReflectionProperty(ComplaintService::class, $p))->setValue($complaints, $v);
    $shop = (new ReflectionClass(QueueShop::class))->newInstanceWithoutConstructor();
    foreach (['complaintRepository' => new ComplaintRepository($pdo), 'clientRepository' => new ClientRepository($pdo), 'complaintService' => $complaints, 'shopSync' => $sync, 'delivery' => $delivery] as $p => $v) {
        (new ReflectionProperty(ComplaintCollectorService::class, $p))->setValue($shop, $v);
    }
    return [new ComplaintDecisionService($delivery, $complaints, $shop, $sync, $tx), $shop, $delivery];
};
$row = fn(int $id) => $pdo->query("SELECT * FROM complaint WHERE id = {$id}")->fetch();
$jobs = fn() => (int) $pdo->query('SELECT COUNT(*) FROM outbox')->fetchColumn();
$last = function () use ($pdo) { $j = $pdo->query('SELECT * FROM outbox ORDER BY id DESC LIMIT 1')->fetch(); return $j + ['payload' => json_decode($j['payload_json'], true)]; };
$sync = fn(int $id) => $pdo->query("SELECT * FROM n_complaint_shop_sync WHERE id_complaint = {$id}")->fetch() ?: [];
$close = fn(int $id, string $status = 'done') => $pdo->exec("UPDATE outbox SET status = '{$status}' WHERE id = {$id}");
$accept = ['acceptance_status' => 'ACCEPTED', 'accepted_quantity' => 6, 'compensation_method' => 'REPLACEMENT', 'production_response' => 'Uznano — réponse'];

// --- Avant la migration, puis réglage à 0 : comme aujourd'hui.
[$decisions, $shop, $delivery] = $build();
$check($decisions->save(10, ['acceptance_status' => 'IN_REVIEW']) === null && $jobs() === 0 && $delivery->states([10]) === [], 'table missing : direct sending, as before');
$run('293_complaint_decision_queue.sql'); $run('293_complaint_decision_queue.sql');
$check((int) $pdo->query("SELECT COUNT(*) FROM n_prod_param WHERE code = 'complaints.shop_queue' AND value = '0'")->fetchColumn() === 1
    && (int) $pdo->query('SELECT COUNT(*) FROM complaint_delivery_control')->fetchColumn() === 0, 'migration 293, two passes : off, no complaint queued');
$check($pdo->query("SELECT MAX(CHAR_LENGTH(description_pl)) FROM n_prod_param")->fetchColumn() < 255, 'description not cut');
[$decisions, $shop, $delivery] = $build();
$check($decisions->save(10, ['production_response' => 'ok']) === null && $decisions->resend(10, null) === null && $jobs() === 0, 'setting at 0 : decision saved, nothing queued');
$check($shop->sendComplaintUpdate(10)['sent'] === true && !isset($shop->calls[0]['body']['update_contract']), 'setting at 0 : direct message unchanged');

// --- Réglage à 1.
$pdo->exec("UPDATE n_prod_param SET value = '1' WHERE code = 'complaints.shop_queue'");
$shop->calls = [];
$r = $decisions->save(7, ['acceptance_status' => 'IN_REVIEW']);
$review = $last();
$check($r['queued'] === true && $r['sent'] === false && str_contains($r['message'], 'czeka') && $row(7)['acceptance_status'] === 'IN_REVIEW' && $shop->calls === [], 'decision saved and queued, shop not called, never said « sent »');
$check($review['payload']['update_contract'] === 3 && $review['payload']['delivery_sequence'] === (int) $review['id'] && $review['payload']['accepted_qty'] === 0
    && $review['dedup_key'] === 'complaint.v3|7|' . $review['payload']['delivery_event'], 'contract 3 message : order number and event');
$check($delivery->states([7, 8]) === [7 => ['attempts' => 0, 'state' => 'pending']], 'state : waiting');

$decisions->save(7, $accept); $final = $last();
$before = $jobs(); $decisions->save(7, $accept); $decisions->save(7, $accept);
$check($jobs() === $before && (int) $pdo->query('SELECT SUM(pending_product_qty) FROM complaint_product_pending')->fetchColumn() === 6, 'double click : one message, replacement added once');
$check($err(fn() => $shop->deliverQueued((int) $review['id'], $review['payload'])) === 'SUPERSEDED_COMPLAINT_UPDATE' && $shop->calls === [], 'older decision still in the queue : never sent after a newer one');
$close((int) $review['id']);

$shop->reply = [503, '{"message":"maintenance"}', null];
$check($err(fn() => $shop->deliverQueued((int) $final['id'], $final['payload'])) === 'callback_failed' && $row(7)['notified_at'] === null
    && $sync(7)['sent'] == 0 && str_contains($sync(7)['message'], 'maintenance'), 'shop down : retried, the reason is kept, not marked as delivered');
$check($delivery->states([7])[7]['state'] === 'pending', 'still waiting');
$shop->reply = [200, '{"ok":true}', null];
$check($err(fn() => $shop->deliverQueued((int) $final['id'], $final['payload'])) === 'callback_failed', 'a plain 200 (shop without contract 3) is not a confirmation');
$shop->reply = null;
$shop->deliverQueued((int) $final['id'], $final['payload']); $close((int) $final['id']);
$call = end($shop->calls);
$check($delivery->states([7])[7]['state'] === 'delivered' && $row(7)['notified_at'] !== null && $sync(7)['sent'] == 1 && (float) $sync(7)['sent_qty'] === 6.0, 'confirmed : delivered, kept on the complaint');
$check(!str_contains($call['raw'], $secret) && in_array('X-Signature: ' . hash_hmac('sha256', $call['raw'], hex2bin($secret)), $call['headers'], true)
    && in_array('Idempotency-Key: CMP-7|' . $final['id'], $call['headers'], true) && !isset($call['body']['erp_complaint_id'], $call['body']['callback_url']), 'signed body without key, same idempotency key at every try');
$check($call['url'] === 'https://shop.invalid/webhooks/material-suppliers/complaints/update', 'shop address');
$before = $jobs();
$check($decisions->save(7, $accept)['sent'] === true && $jobs() === $before, 'delivered decision repeated : not sent again');

// --- Quantité dans l'unité de la boutique.
$decisions->resend(7, 1.0); $carton = $last(); $before = $jobs();
$check($carton['payload']['accepted_qty'] === 1 && $carton['payload']['erp_accepted_qty'] === 6 && (int) $row(7)['accepted_quantity'] === 6, 'shop unit : 1 for the shop, 6 stay in the ERP');
$decisions->resend(7, 1.0);
$check($jobs() === $before, 'second click on « Wyślij ponownie » : no second message');
$shop->deliverQueued((int) $carton['id'], $carton['payload']); $close((int) $carton['id']);
$call = end($shop->calls);
$check($call['body']['accepted_qty'] === 1 && !str_contains($call['raw'], 'erp_accepted_qty') && $delivery->states([7])[7]['state'] === 'delivered' && (float) $sync(7)['sent_qty'] === 1.0, 'shop unit sent and confirmed, not taken for an older decision');
$decisions->resend(7, 6.0);
$check($jobs() === $before + 1 && $last()['payload']['accepted_qty'] === 6, 'other quantity : a new message');
$pdo->exec("UPDATE outbox SET next_try_at = NOW() + INTERVAL 2 HOUR WHERE status = 'pending'"); $decisions->resend(7, 6.0);
$check($jobs() === $before + 1 && strtotime($last()['next_try_at']) <= strtotime((string) $pdo->query('SELECT NOW()')->fetchColumn()), 'resend while waiting : next try now');

// --- Décision changée pendant l'envoi.
$job = $last();
$shop->during = fn() => $decisions->save(7, ['production_response' => 'Doprecyzowanie']);
$shop->deliverQueued((int) $job['id'], $job['payload']); $close((int) $job['id']);
$check($delivery->states([7])[7]['state'] === 'pending' && $row(7)['notified_at'] === null && $last()['id'] > $job['id'], 'decision changed while being sent : the new one still waits, nothing confirmed by mistake');
$close((int) $last()['id'], 'dead');
$check($delivery->states([7])[7]['state'] === 'failed', 'all tries used : shown as failed');
$before = $jobs(); $decisions->save(7, ['production_response' => 'Doprecyzowanie']);
$check($jobs() === $before + 1, 'decision repeated after a failure : sent again');

// --- Jamais de retour à l'envoi direct, même réglage remis à 0.
$pdo->exec("UPDATE n_prod_param SET value = '0' WHERE code = 'complaints.shop_queue'");
$check($err(fn() => $shop->sendComplaintUpdate(7)) === 'COMPLAINT_DELIVERY_PROTOCOL_REQUIRED', 'direct sending refused for a queued complaint');
$check(($decisions->save(7, ['production_response' => 'Koniec'])['queued'] ?? false) === true && $decisions->save(12, ['acceptance_status' => 'IN_REVIEW']) === null, 'setting back to 0 : queued complaints finish in the queue, new ones go directly');

// --- Pause.
$pdo->exec("UPDATE complaint_delivery_control SET mode = 'paused' WHERE complaint_id = 7");
$job = $last();
$check($err(fn() => $decisions->save(7, ['production_response' => 'X'])) === 'COMPLAINT_DELIVERY_PAUSED' && $row(7)['production_response'] === 'Koniec' && $delivery->states([7])[7]['state'] === 'paused', 'paused : decision refused, nothing changed');
$check($err(fn() => $decisions->resend(7, null)) === 'COMPLAINT_DELIVERY_PAUSED' && $err(fn() => $shop->deliverQueued((int) $job['id'], $job['payload'])) === 'complaint_delivery_paused', 'paused : nothing leaves');
$pdo->exec("UPDATE complaint_delivery_control SET mode = 'queued' WHERE complaint_id = 7");

// --- Ligne de contrôle perdue.
$pdo->exec('DELETE FROM complaint_delivery_control WHERE complaint_id = 7');
$check($err(fn() => $decisions->save(7, ['production_response' => 'X'])) === 'COMPLAINT_DELIVERY_CONTROL_UNAVAILABLE' && $row(7)['production_response'] === 'Koniec', 'control row lost : refused, no direct sending');

// --- Clients sans boutique ou mal réglés.
$pdo->exec("UPDATE n_prod_param SET value = '1' WHERE code = 'complaints.shop_queue'");
$before = $jobs();
$check($decisions->save(9, ['acceptance_status' => 'IN_REVIEW']) === null && $jobs() === $before && $shop->sendComplaintUpdate(9)['skipped'] === true, 'customer without shop : saved, nothing queued');
$decisions->save(11, ['acceptance_status' => 'IN_REVIEW']);
$old = $last();
$pdo->exec("UPDATE customer SET credentials = '{\"secret\":\"x\",\"webhooks_base_url\":\"https://shop.invalid\"}' WHERE id = 11");
$r = $decisions->save(11, ['acceptance_status' => 'REJECTED', 'production_response' => 'Nie']);
$check(empty($r['queued']) && $r['sent'] === false && str_contains($r['message'], 'brak klucza sklepu') && $row(11)['acceptance_status'] === 'REJECTED' && $sync(11)['sent'] == 0, 'broken shop settings : decision saved, reason said');
$check($err(fn() => $shop->deliverQueued((int) $old['id'], $old['payload'])) === 'SUPERSEDED_COMPLAINT_UPDATE' && $delivery->states([11])[11]['state'] === 'none', 'and the older decision no longer leaves');
$pdo->prepare('UPDATE customer SET credentials = ?, franchisee_uid = ? WHERE id = 11')->execute([$credentials, 'shop-11']);
$decisions->resend(11, null); $job = $last();
$pdo->exec("UPDATE customer SET franchisee_uid = 'shop-12' WHERE id = 11");
$calls = count($shop->calls);
$check($err(fn() => $shop->deliverQueued((int) $job['id'], $job['payload'])) === 'COMPLAINT_SHOP_CHANGED' && count($shop->calls) === $calls && str_contains($sync(11)['message'], 'identyfikator'), 'shop of the customer changed : not sent to the wrong one, said');

// --- Réclamation sans produit, palette retrouvée par la boutique.
$decisions->save(8, ['acceptance_status' => 'ACCEPTED', 'production_response' => 'Rozpatrzono']); $job = $last();
$check(!array_key_exists('accepted_qty', $job['payload']), 'complaint without product : no quantity');
$pdo->exec("UPDATE complaint SET acceptance_status = 'REJECTED', closed_on = NOW(), delivery_withdrawn_at = NOW() WHERE id = 8");
$check($err(fn() => $shop->deliverQueued((int) $job['id'], $job['payload'])) === 'SUPERSEDED_COMPLAINT_UPDATE', 'pallet found by the shop meanwhile : old answer not sent');

// --- Tout ou rien.
$broken = new class($pdo) extends ComplaintDeliveryRepository {
    public function enqueue(int $id, array $payload): int { parent::enqueue($id, $payload); throw new RuntimeException('after enqueue'); }
};
[$faulty] = $build($broken); $before = $jobs();
$check($err(fn() => $faulty->save(12, ['acceptance_status' => 'ACCEPTED', 'accepted_quantity' => 5, 'compensation_method' => 'REPLACEMENT'])) === 'after enqueue' && $jobs() === $before && $row(12)['acceptance_status'] === 'IN_REVIEW'
    && (int) $pdo->query('SELECT COUNT(*) FROM complaint_product_pending WHERE id_final_product = 46')->fetchColumn() === 0 && !$pdo->inTransaction(), 'failure while queueing : decision, replacement and message all undone');

// --- Anciens messages (sans numéro d'ordre).
$legacy = ['complaint_key' => 'CMP-10', 'compensation_method' => null, 'acceptance_status' => 'IN_REVIEW', 'production_response' => 'ok', 'closed_on' => null, 'franchisee_uid' => 'shop-9',
    'secret' => $secret, 'callback_url' => 'https://shop.invalid/webhooks/material-suppliers/complaints/update'];
$calls = count($shop->calls);
$check($err(fn() => $shop->deliverQueued(900, $legacy)) === 'LEGACY_COMPLAINT_UPDATE_REQUIRES_REPAIR' && count($shop->calls) === $calls, 'old message without quantity : never sent incomplete');
$check($err(fn() => $shop->deliverQueued(900, ['acceptance_status' => 'NEW'] + $legacy + ['accepted_qty' => 0])) === 'SUPERSEDED_COMPLAINT_UPDATE' && count($shop->calls) === $calls, 'old message, decision changed since : not sent');
$shop->reply = [200, '{}', null];
$shop->deliverQueued(900, $legacy + ['accepted_qty' => 0]);
$check(count($shop->calls) === $calls + 1 && $row(10)['notified_at'] !== null, 'old message still current : sent, a 2xx is enough as before');
$pdo->exec("INSERT INTO n_prod_param SELECT 'complaints.shop_strict', '1', '0', 'bool', NULL, '', ''");
$check($err(fn() => $shop->deliverQueued(900, $legacy + ['accepted_qty' => 0])) === 'callback_failed', 'complaints.shop_strict = 1 : explicit confirmation required');

// --- Stan wysyłek : une décision de la file y est une fois (file des boutiques) ; « Ponów » passe toujours par la file.
$pdo->exec('ALTER TABLE customer ADD company VARCHAR(80) NULL');
$list = new App\Repositories\Communication\SendStatusRepository($pdo);
$status = new App\Services\Communication\SendStatusService($list, new App\Repositories\Workshop\ParamRepository($pdo), new class([ComplaintDecisionService::class => $decisions, PDO::class => $pdo]) implements Psr\Container\ContainerInterface {
    public function __construct(private array $s) {}
    public function get(string $id): mixed { return $this->s[$id]; }
    public function has(string $id): bool { return isset($this->s[$id]); }
});
$ids = fn(): array => array_map(fn($r) => (int) $r['id'], $list->complaints('2000-01-01'));
$shop->reply = [503, '', null];
$decisions->save(12, ['acceptance_status' => 'REJECTED', 'production_response' => 'Nie teraz']); $job = $last();
$check($err(fn() => $shop->deliverQueued((int) $job['id'], $job['payload'])) === 'callback_failed' && (int) $sync(12)['sent'] === 0 && !in_array(12, $ids(), true), 'refused decision of the queue : on the queue line only, not twice');
$before = $jobs(); $calls = count($shop->calls);
$check($shop->retryFailed() === ['sent' => 0, 'failed' => 0, 'stopped' => 0] && count($shop->calls) === $calls, 'the direct retry leaves it to the queue');
$pdo->exec('UPDATE complaint_delivery_control SET latest_job_id = NULL WHERE complaint_id = 12');
$check(in_array(12, $ids(), true) && str_contains($status->retry('complaint', 12, null)['message'], 'przy następnym przebiegu') && $jobs() === $before + 1 && count($shop->calls) === $calls && !in_array(12, $ids(), true),
    '« Ponów » on a complaint already in the queue : queued again, never sent directly');
$pdo->exec("UPDATE complaint_delivery_control SET mode = 'paused', latest_job_id = NULL WHERE complaint_id = 12");
$check(str_contains($err(fn() => $status->retry('complaint', 12, null)), 'wstrzymana') && $jobs() === $before + 1, 'paused : refused with the reason');
$pdo->exec("UPDATE complaint_delivery_control SET mode = 'queued' WHERE complaint_id = 12");
$shop->reply = null;

// --- Envois automatiques coupés : dit à l'écran.
$pdo->exec("INSERT INTO n_prod_param SELECT 'system.auto_send', '0', '1', 'bool', NULL, '', ''");
$check(str_contains($decisions->save(12, ['acceptance_status' => 'REJECTED', 'production_response' => 'Nie'])['message'], 'automatyczne wysyłki są wyłączone'), 'automatic sending off : said when the decision is saved');

echo $fail ? "{$fail} FAIL\n" : "all ok ({$n})\n";
exit($fail ? 1 : 0);
