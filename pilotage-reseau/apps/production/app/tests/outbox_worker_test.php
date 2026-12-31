<?php
/**
 * [446] File « boutiques des franchisés » (Bin/worker_outbox.php, cron toutes les 5 min) : le vrai script lancé contre une
 * base de test et une boutique simulée (php -S sur 127.0.0.1, rien ne sort ; aucun appel S3 : sans clés, les proformas
 * attendent).
 *  - clés S3 : .env (AWS_*) d'abord, sinon erp_cles (portail pil puis commun), sinon rien ;
 *  - sans clés S3 : les réponses aux réclamations partent, les proformas restent en file sans tentative perdue ;
 *  - un travail resté « processing » (passage coupé) repart, sauf s'il est tenu par un autre programme ; en cours au moment de
 *    la panne, il compte une tentative et finit en erreur au lieu de boucler ; system.auto_send = 0 : rien ne part ;
 *  - une vieille décision ne part plus après une plus récente, un message incomplet passe en erreur tout de suite, pause et
 *    « --inspect » (lecture seule) ;
 *  - proforma annulée : retirée de la file sans être envoyée ; boutique avertie : la proforma garde son statut.
 * Base : TFB_TEST_DSN (le script lancé lit la même base de test, jamais celle du .env) ; erp_outbox_test (TFB_TEST_OUTBOX_DB) recréée
 * puis supprimée.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/test_erp_database.php';

use App\Services\Document\ProformaStorageConfig;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

$root = new PDO(getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db = getenv('TFB_TEST_OUTBOX_DB') ?: 'erp_outbox_test';
$root->exec("DROP DATABASE IF EXISTS {$db}"); $root->exec("CREATE DATABASE {$db}"); $root->exec("USE {$db}");
$root->exec("CREATE TABLE outbox (id INT AUTO_INCREMENT PRIMARY KEY, type VARCHAR(64), payload_json LONGTEXT, status VARCHAR(16) DEFAULT 'pending', dedup_key VARCHAR(255) NULL UNIQUE,
    attempts INT DEFAULT 0, last_error TEXT NULL, locked_at DATETIME NULL, locked_by VARCHAR(64) NULL, next_try_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$root->exec('CREATE TABLE n_prod_param (code VARCHAR(80) PRIMARY KEY, value TEXT)');
$root->exec("CREATE TABLE complaint (id INT AUTO_INCREMENT PRIMARY KEY, id_customer INT DEFAULT 1, complaint_key VARCHAR(64), complaint_type VARCHAR(16) DEFAULT 'PRODUCT', acceptance_status VARCHAR(16) DEFAULT 'ACCEPTED',
    accepted_quantity INT DEFAULT 3, product_quantity DECIMAL(12,3) DEFAULT 5, compensation_method VARCHAR(16) DEFAULT 'CREDIT', production_response TEXT NULL, closed_on DATETIME NULL, notified_at DATETIME NULL)");
$root->exec("CREATE TABLE customer (id INT PRIMARY KEY, franchisee_uid VARCHAR(64), credentials TEXT NULL)");
$root->exec("INSERT INTO customer VALUES (1, 'SHOP-A', NULL)");
$root->exec("CREATE TABLE n_complaint_shop_sync (id_complaint INT NOT NULL PRIMARY KEY, sent TINYINT(1), http_code INT NULL, message VARCHAR(500) NULL, sent_status VARCHAR(16) NULL, sent_qty DECIMAL(10,3) NULL, attempted_at DATETIME,
    attempts SMALLINT NOT NULL DEFAULT 0, next_try_at DATETIME NULL, decided_qty INT NULL)");
$root->exec("CREATE TABLE complaint_delivery_control (complaint_id INT NOT NULL PRIMARY KEY, mode VARCHAR(16) NOT NULL DEFAULT 'paused', latest_job_id BIGINT NULL, delivered_job_id BIGINT NULL, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$root->exec('CREATE TABLE erp_cles (portail VARCHAR(16), cle VARCHAR(64), valeur TEXT)');
$root->exec("CREATE TABLE document_proforma (id INT AUTO_INCREMENT PRIMARY KEY, uuid VARCHAR(40), status VARCHAR(25), notified_at DATETIME NULL, is_sent_to_franchise TINYINT DEFAULT 0)");
$root->exec("INSERT INTO document_proforma (uuid, status) VALUES ('u-1', 'issued'), ('u-2', 'cancelled'), ('u-3', 'issued')");
$root->exec("INSERT INTO complaint (complaint_key, production_response) VALUES ('C-1', 'ok'), ('C-2', 'ok'), ('C-3', 'ok'), ('C-4', 'ok')");

// --- Clés S3
$check(ProformaStorageConfig::resolve($root, ['AWS_REGION' => 'eu-north-1', 'AWS_ACCESS_KEY_ID' => '', 'AWS_S3_BUCKET' => '']) === null, 'S3 : empty .env (server copy) and no erp_cles keys → not configured');
$root->exec("INSERT INTO erp_cles VALUES ('commun', 'aws_access_key_id', 'AKCOMMUN'), ('commun', 'aws_secret_access_key', 's-commun'), ('commun', 'aws_s3_bucket', 'bucket-commun'),
    ('pil', 'aws_access_key_id', 'AKPIL'), ('pil', 'aws_secret_access_key', 's-pil'), ('pil', 'aws_s3_bucket', 'bucket-pil')");
$c = ProformaStorageConfig::resolve($root, ['AWS_REGION' => 'eu-north-1', 'AWS_ACCESS_KEY_ID' => '']);
$check($c !== null && $c['source'] === 'erp_cles' && $c['key'] === 'AKPIL' && $c['bucket'] === 'bucket-pil' && $c['region'] === 'eu-north-1', 'S3 : erp_cles, portal « pil » before « commun », region from .env by default');
$e = ProformaStorageConfig::resolve($root, ['AWS_ACCESS_KEY_ID' => 'AKENV', 'AWS_SECRET_ACCESS_KEY' => 's', 'AWS_S3_BUCKET' => 'b-env', 'AWS_REGION' => '']);
$check($e['source'] === 'env' && $e['key'] === 'AKENV' && $e['region'] === 'eu-north-1', 'S3 : complete .env first');
$root->exec('DELETE FROM erp_cles');

// --- Boutique simulée
$tmp = sys_get_temp_dir() . '/tfb_outbox_' . getmypid();
@mkdir($tmp);
file_put_contents("$tmp/router.php", "<?php file_put_contents(__DIR__ . '/calls.log', parse_url(\$_SERVER['REQUEST_URI'], PHP_URL_PATH) . ' ' . (\$_SERVER['HTTP_X_SIGNATURE'] ?? '') . ' ' . file_get_contents('php://input') . \"\\n\", FILE_APPEND); \$c = is_file(__DIR__ . '/status') ? (int) file_get_contents(__DIR__ . '/status') : 200; http_response_code(\$c); echo \$c === 200 ? '{}' : json_encode(['message' => 'odmowa ' . (json_decode(file_get_contents('php://input'), true)['complaint_key'] ?? '')]);");
$port = testErpPort();
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$tmp/router.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(static function () use ($srv): void { if (is_resource($srv)) proc_terminate($srv); }); // même quand le test s'arrête en route
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

$secret = str_repeat('cd', 32);
$job = fn(string $type, array $p, string $dedup, string $status = 'pending', string $locked = 'NULL') => $root->prepare("INSERT INTO outbox (type, payload_json, dedup_key, status, locked_at) VALUES (?, ?, ?, ?, {$locked})")
    ->execute([$type, json_encode($p), $dedup, $status]);
$complaint = fn(string $key) => ['franchisee_uid' => 'SHOP-A', 'complaint_key' => $key, 'compensation_method' => 'CREDIT', 'acceptance_status' => 'ACCEPTED', 'production_response' => 'ok',
    'accepted_qty' => 3, 'closed_on' => null, 'secret' => $secret, 'callback_url' => "http://127.0.0.1:$port/webhooks/complaints/update"];
$job('proforma.upload', ['proforma_uuid' => 'u-1', 'franchisee_code' => 'A', 'franchisee_uid' => 'SHOP-A', 'order_key' => 'K-1', 's3_key' => 'proformas/x.pdf', 'secret' => $secret, 'callback_url' => "http://127.0.0.1:$port/c"], 'K-1|u-1');
$job('complaint.update', $complaint('C-1'), 'C-1');
$job('complaint.update', $complaint('C-2'), 'C-2', 'processing', 'NOW() - INTERVAL 1 HOUR');

$run = function (string ...$args) use ($db): string {
    // Clés S3 vides : celles d'un .env de serveur ne sont jamais reprises par le script lancé ici.
    $env = testErpEnv($db) + ['AWS_ACCESS_KEY_ID' => '', 'AWS_SECRET_ACCESS_KEY' => '', 'AWS_S3_BUCKET' => ''];
    $p = proc_open([...testErpPhp(), __DIR__ . '/../Bin/worker_outbox.php', ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, __DIR__ . '/..', $env);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($p);
    return $out;
};
$rows = fn() => $root->query('SELECT dedup_key, status, attempts FROM outbox ORDER BY id')->fetchAll(PDO::FETCH_NUM);

// Interrupteur coupé : rien ne part.
$root->exec("INSERT INTO n_prod_param VALUES ('system.auto_send', '0')");
$out = $run();
$check(str_contains($out, '"skipped"') && $rows() === [['K-1|u-1', 'pending', 0], ['C-1', 'pending', 0], ['C-2', 'processing', 0]] && !is_file("$tmp/calls.log"),
    'system.auto_send = 0 : nothing sent, queue untouched');

// Envois ouverts, mais les boutiques sont à l'autre ERP.
$root->exec("UPDATE n_prod_param SET value = '1'");
$root->exec("INSERT INTO n_prod_param VALUES ('shops.collector', 'nie')");
$out = $run();
$check(str_contains($out, 'shops.collector = nie') && $rows()[1] === ['C-1', 'pending', 0], 'shops.collector = nie : nothing sent, queue untouched');
$root->exec("DELETE FROM n_prod_param WHERE code = 'shops.collector'");

// Interrupteur ouvert, sans clés S3.
$out = $run();
$calls = (string) @file_get_contents("$tmp/calls.log");
$check($rows() === [['K-1|u-1', 'pending', 0], ['C-1', 'done', 0], ['C-2', 'done', 0]], 'without S3 keys : complaint replies sent (also the one left « processing » by a cut pass), proforma waits with no attempt used');
$check(str_contains($out, 'S3 not configured') && str_contains($out, '1 proforma upload(s) waiting') && !str_contains($out, $secret), 'cron log : why the proformas wait ; no key in the log');
$sig = hash_hmac('sha256', (string) json_encode(['update_contract' => 2, 'complaint_type' => 'PRODUCT', 'shop_uid' => 'SHOP-A', 'complaint_key' => 'C-1', 'acceptance_status' => 'ACCEPTED',
    'production_response' => 'ok', 'closed_on' => null, 'franchisee_uid' => 'SHOP-A', 'compensation_method' => 'CREDIT_NOTE', 'accepted_qty' => 3], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), hex2bin($secret));
$check(substr_count($calls, '/webhooks/complaints/update') === 2 && str_contains($calls, $sig), 'shop called once per reply, signed body (HMAC of the shop key)');
$check((int) $root->query("SELECT COUNT(*) FROM complaint WHERE notified_at IS NOT NULL")->fetchColumn() === 2, 'complaints marked notified');

// Boutique en panne : les essais couvrent deux jours, pas quatre heures.
file_put_contents("$tmp/status", '503');
$job('complaint.update', $complaint('C-1'), 'C-down');
$down = fn() => $root->query("SELECT status, attempts, TIMESTAMPDIFF(SECOND, NOW(), next_try_at) AS wait FROM outbox WHERE dedup_key = 'C-down'")->fetch();
$total = 0;
for ($i = 1; $i <= 7; $i++) {
    $run();
    $d = $down();
    $total += (int) $d['wait'];
    if ($d['status'] !== 'pending' || (int) $d['attempts'] !== $i) break;
    $root->exec("UPDATE outbox SET next_try_at = NOW() WHERE dedup_key = 'C-down'");
}
$check($i === 8 && $total > 40 * 3600 && $total < 60 * 3600, 'shop down : seven waits, about two days in all (' . round($total / 3600, 1) . ' h) ' . json_encode($d));
$run();
$check($down()['status'] === 'dead', 'then stopped : listed as an error in Stan wysyłek');
$root->exec("DELETE FROM outbox WHERE dedup_key = 'C-down'");
unlink("$tmp/status");

// Proformas : annulée → retirée ; confirmée par la boutique → marquée, statut inchangé.
@unlink("$tmp/calls.log");
$notify = fn(string $uuid) => ['proforma_uuid' => $uuid, 'franchisee_code' => 'A', 'franchisee_uid' => 'SHOP-A', 'order_key' => 'K-' . $uuid, 's3_key' => 'x.pdf', 's3_bucket' => 'b', 'checksum_sha256' => 'c',
    'size_bytes' => 1, 'secret' => $secret, 'callback_url' => "http://127.0.0.1:$port/confirmation"];
$job('proforma.notify', $notify('u-2'), 'n-2');
$job('proforma.notify', $notify('u-3'), 'n-3');
$run();
$calls = (string) @file_get_contents("$tmp/calls.log");
$check($root->query("SELECT status FROM outbox WHERE dedup_key = 'n-2'")->fetchColumn() === 'cancelled' && !str_contains($calls, 'K-u-2'), 'cancelled proforma : taken out of the queue, the shop hears nothing');
$p = $root->query("SELECT status, notified_at, is_sent_to_franchise FROM document_proforma WHERE uuid = 'u-3'")->fetch();
$check($root->query("SELECT status FROM outbox WHERE dedup_key = 'n-3'")->fetchColumn() === 'done' && substr_count($calls, 'K-u-3') > 0 && $p['status'] === 'issued' && $p['notified_at'] && (int) $p['is_sent_to_franchise'] === 1,
    'proforma confirmed by the shop : marked notified, still « issued » (payable)');

// Deux passages simultanés : le second sort tout de suite.
$lock = testErpServer();
$lock->query("SELECT GET_LOCK('erp_outbox_worker', 0)");
$job('complaint.update', $complaint('C-1'), 'C-1b');
$run();
$check($root->query("SELECT status FROM outbox WHERE dedup_key = 'C-1b'")->fetchColumn() === 'pending', 'second pass while one runs : exits without touching the queue');
$lock = null;
$root->exec("DELETE FROM outbox WHERE type = 'complaint.update'");
$calls = fn(): int => substr_count((string) @file_get_contents("$tmp/calls.log"), "\n");
$one = fn(string $dedup): array => $root->query("SELECT status, attempts, last_error, TIMESTAMPDIFF(SECOND, NOW(), next_try_at) AS wait, id FROM outbox WHERE dedup_key = '{$dedup}'")->fetch();

// Décision remplacée depuis, message incomplet d'un ancien ERP, client inconnu.
$before = $calls();
$job('complaint.update', ['acceptance_status' => 'IN_REVIEW'] + $complaint('C-1'), 'old');
$job('complaint.update', array_diff_key($complaint('C-2'), ['accepted_qty' => 1]), 'incomplete');
$job('complaint.update', ['secret' => 'x'] + $complaint('C-2'), 'badkey');
$out = $run();
$check($one('old')['status'] === 'done' && $one('old')['last_error'] === 'SUPERSEDED_COMPLAINT_UPDATE' && $calls() === $before, 'an older decision left in the queue is filed, never sent after a newer one');
$check($one('incomplete')['status'] === 'dead' && $one('incomplete')['last_error'] === 'LEGACY_COMPLAINT_UPDATE_REQUIRES_REPAIR' && $one('badkey')['status'] === 'dead' && (int) $one('badkey')['attempts'] === 1, 'a message that can never pass : error at once, not eight tries');

// Boutique en panne : reprise plus tard, raison sur la réclamation, rien de la boutique au journal.
file_put_contents("$tmp/status", '503');
$job('complaint.update', $complaint('C-1'), 'down');
$out = $run();
$check($one('down')['status'] === 'pending' && (int) $one('down')['attempts'] === 1 && $one('down')['last_error'] === 'callback_failed' && $one('down')['wait'] >= 0, 'shop down : one try counted, next one later');
$check(str_contains((string) $root->query('SELECT message FROM n_complaint_shop_sync WHERE id_complaint = 1')->fetchColumn(), 'odmowa C-1') && !str_contains($out, 'odmowa') && !str_contains($out, '127.0.0.1'), 'reason kept on the complaint, no shop answer nor address in the log');
$root->exec("UPDATE outbox SET attempts = 7, next_try_at = NOW() WHERE dedup_key = 'down'");
$run();
$check($one('down')['status'] === 'dead' && (int) $one('down')['attempts'] === 8, 'eighth try : visible error, no more');
unlink("$tmp/status");

// Panne du serveur pendant un travail.
$before = $calls();
$job('complaint.update', $complaint('C-3'), 'crash', 'processing', 'NOW() - INTERVAL 1 HOUR');
$root->exec("UPDATE outbox SET locked_by = 'outbox-worker-1-aa#run', attempts = 1 WHERE dedup_key = 'crash'");
$run();
$check($one('crash')['status'] === 'pending' && (int) $one('crash')['attempts'] === 2 && $one('crash')['wait'] > 200 && $calls() === $before, 'job running when the server stopped : one try counted, taken again after the others');
$root->exec("UPDATE outbox SET status = 'processing', locked_by = 'outbox-worker-1-aa#run', locked_at = NOW() - INTERVAL 1 HOUR, attempts = 7 WHERE dedup_key = 'crash'");
$run();
$check($one('crash')['status'] === 'dead' && $one('crash')['last_error'] === 'OUTBOX_LEASE_EXPIRED' && $calls() === $before, 'a job that stops the server every time ends as a visible error, no endless loop');

// Travail encore tenu par un autre programme (ERP d'origine sur la même base) : pas de second envoi.
$job('complaint.update', $complaint('C-3'), 'held', 'processing', 'NOW() - INTERVAL 1 HOUR');
$root->exec("UPDATE outbox SET locked_by = 'other' WHERE dedup_key = 'held'");
$other = testErpServer();
$other->query("SELECT GET_LOCK('obx:" . substr(hash('sha256', $db . '|' . $one('held')['id']), 0, 60) . "', 0)")->fetchAll();
$run();
$check($one('held')['status'] === 'processing' && $calls() === $before, 'job still held by another program : left alone, not sent twice');
$inspect = json_decode($run('--inspect'), true);
$check(count($inspect['processing']) === 1 && $inspect['processing'][0]['active'] === true && $one('held')['status'] === 'processing', '--inspect : shows it as active, changes nothing');
$other = null;
$run();
$check($one('held')['status'] === 'done' && $calls() === $before + 1, 'released : sent once');

// Propriétaire perdu en route : il ne ferme ni ne rouvre le travail d'un autre.
$lease = new App\Services\Utils\OutboxJobLease($root);
$job('complaint.update', $complaint('C-3'), 'lost', 'processing', 'NOW()');
$root->exec("UPDATE outbox SET locked_by = 'someone-else' WHERE dedup_key = 'lost'");
$ran = false;
$check($lease->run((int) $one('lost')['id'], 'me', function () use (&$ran) { $ran = true; }) === false && !$ran, 'job taken over by another pass : not processed');
$root->exec("DELETE FROM outbox WHERE dedup_key = 'lost'");

// Décision de la file durable (contrat 3) : pause sans tentative perdue ; sans confirmation du numéro d'envoi, pas « livrée ».
$job('complaint.update', ['update_contract' => 3, 'complaint_type' => 'PRODUCT', 'delivery_event' => str_repeat('a', 64)] + $complaint('C-4'), 'v3');
$id = (int) $one('v3')['id'];
$root->exec("UPDATE outbox SET payload_json = JSON_SET(payload_json, '$.delivery_sequence', {$id}) WHERE id = {$id}");
$root->exec("INSERT INTO complaint_delivery_control (complaint_id, mode, latest_job_id) VALUES (4, 'paused', {$id})");
$before = $calls();
$run();
$check($one('v3')['status'] === 'pending' && (int) $one('v3')['attempts'] === 0 && $calls() === $before, 'paused complaint : waits, no try lost, shop not called');
$root->exec("UPDATE complaint_delivery_control SET mode = 'queued'"); $root->exec("UPDATE outbox SET next_try_at = NOW() WHERE id = {$id}");
$run();
$check($one('v3')['status'] === 'pending' && $calls() === $before + 1 && $root->query('SELECT delivered_job_id FROM complaint_delivery_control')->fetchColumn() === null, 'shop answering 200 without confirming the delivery number : not taken as delivered');
$check(str_contains($run('--unknown'), 'Nieznany argument'), 'unknown argument refused');

proc_terminate($srv);
array_map('unlink', glob("$tmp/*")); @rmdir($tmp);
$src = (string) file_get_contents((getenv('ERP_DEPLOY_DIR') ?: __DIR__ . '/../../deploy') . '/server.sh');
$check(str_contains($src, '*/5 * * * * ${CRON_RUN} Bin/worker_outbox.php >> /var/log/production-erp-mail.log 2>&1') && strpos($src, 'Bin/worker_outbox.php >>') > strpos($src, 'poller_line="*/5'),
    'server cron : the worker runs every 5 minutes with the order collection (shops.collector decides at each pass)');

$root->exec("DROP DATABASE {$db}");
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
