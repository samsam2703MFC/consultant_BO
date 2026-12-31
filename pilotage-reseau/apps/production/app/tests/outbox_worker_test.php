<?php
/**
 * [446] File « boutiques des franchisés » (Bin/worker_outbox.php, cron toutes les 5 min) : le vrai script lancé contre une
 * base de test et une boutique simulée (php -S sur 127.0.0.1, rien ne sort ; aucun appel S3 : sans clés, les proformas
 * attendent).
 *  - clés S3 : .env (AWS_*) d'abord, sinon erp_cles (portail pil puis commun), sinon rien ;
 *  - sans clés S3 : les réponses aux réclamations partent, les proformas restent en file sans tentative perdue ;
 *  - un travail resté « processing » (passage coupé) repart ; system.auto_send = 0 : rien ne part.
 *  - proforma annulée : retirée de la file sans être envoyée ; boutique avertie : la proforma garde son statut.
 * Base : utilisateur tfbtest / tfbtest sur 127.0.0.1 (TFB_TEST_TCP_HOST, _USER, _PASS ; « localhost » = socket), base
 * erp_outbox_test (TFB_TEST_OUTBOX_DB) recréée puis supprimée.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Services\Document\ProformaStorageConfig;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

$root = new PDO(getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db = getenv('TFB_TEST_OUTBOX_DB') ?: 'erp_outbox_test';
$env = fn(string $k, string $default) => getenv($k) === false ? $default : (string) getenv($k);
[$tcpHost, $tcpUser, $tcpPass] = [$env('TFB_TEST_TCP_HOST', '127.0.0.1'), $env('TFB_TEST_TCP_USER', 'tfbtest'), $env('TFB_TEST_TCP_PASS', 'tfbtest')];
$root->exec("DROP DATABASE IF EXISTS {$db}"); $root->exec("CREATE DATABASE {$db}"); $root->exec("USE {$db}");
$root->exec("CREATE TABLE outbox (id INT AUTO_INCREMENT PRIMARY KEY, type VARCHAR(64), payload_json LONGTEXT, status VARCHAR(16) DEFAULT 'pending', dedup_key VARCHAR(255) NULL UNIQUE,
    attempts INT DEFAULT 0, last_error TEXT NULL, locked_at DATETIME NULL, locked_by VARCHAR(64) NULL, next_try_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$root->exec('CREATE TABLE n_prod_param (code VARCHAR(80) PRIMARY KEY, value TEXT)');
$root->exec('CREATE TABLE complaint (id INT AUTO_INCREMENT PRIMARY KEY, complaint_key VARCHAR(64), notified_at DATETIME NULL)');
$root->exec('CREATE TABLE erp_cles (portail VARCHAR(16), cle VARCHAR(64), valeur TEXT)');
$root->exec("CREATE TABLE document_proforma (id INT AUTO_INCREMENT PRIMARY KEY, uuid VARCHAR(40), status VARCHAR(25), notified_at DATETIME NULL, is_sent_to_franchise TINYINT DEFAULT 0)");
$root->exec("INSERT INTO document_proforma (uuid, status) VALUES ('u-1', 'issued'), ('u-2', 'cancelled'), ('u-3', 'issued')");
$root->exec("INSERT INTO complaint (complaint_key) VALUES ('C-1'), ('C-2')");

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
file_put_contents("$tmp/router.php", "<?php file_put_contents(__DIR__ . '/calls.log', parse_url(\$_SERVER['REQUEST_URI'], PHP_URL_PATH) . ' ' . (\$_SERVER['HTTP_X_SIGNATURE'] ?? '') . ' ' . file_get_contents('php://input') . \"\\n\", FILE_APPEND); http_response_code(200); echo '{}';");
$port = 19000 + getmypid() % 1000;
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$tmp/router.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(static function () use ($srv) { if (is_resource($srv)) proc_terminate($srv); });   // jamais de serveur oublié si le test s'arrête
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

$secret = str_repeat('cd', 32);
$job = fn(string $type, array $p, string $dedup, string $status = 'pending', string $locked = 'NULL') => $root->prepare("INSERT INTO outbox (type, payload_json, dedup_key, status, locked_at) VALUES (?, ?, ?, ?, {$locked})")
    ->execute([$type, json_encode($p), $dedup, $status]);
$complaint = fn(string $key) => ['franchisee_uid' => 'SHOP-A', 'complaint_key' => $key, 'compensation_method' => 'credit', 'acceptance_status' => 'accepted', 'production_response' => 'ok',
    'closed_on' => '2026-11-29', 'secret' => $secret, 'callback_url' => "http://127.0.0.1:$port/webhooks/complaints/update", 'proforma_uuid' => ''];
$job('proforma.upload', ['proforma_uuid' => 'u-1', 'franchisee_code' => 'A', 'franchisee_uid' => 'SHOP-A', 'order_key' => 'K-1', 's3_key' => 'proformas/x.pdf', 'secret' => $secret, 'callback_url' => "http://127.0.0.1:$port/c"], 'K-1|u-1');
$job('complaint.update', $complaint('C-1'), 'C-1');
$job('complaint.update', $complaint('C-2'), 'C-2', 'processing', 'NOW() - INTERVAL 1 HOUR');

$run = function () use ($db, $tcpHost, $tcpUser, $tcpPass): string {
    $env = ['DB_HOST' => $tcpHost, 'DB_NAME' => $db, 'DB_USER' => $tcpUser, 'DB_PASS' => $tcpPass, 'PATH' => getenv('PATH')];
    $p = proc_open([PHP_BINARY, __DIR__ . '/../Bin/worker_outbox.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, __DIR__ . '/..', $env);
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

// Interrupteur ouvert, sans clés S3.
$root->exec("UPDATE n_prod_param SET value = '1'");
$out = $run();
$calls = (string) @file_get_contents("$tmp/calls.log");
$check($rows() === [['K-1|u-1', 'pending', 0], ['C-1', 'done', 0], ['C-2', 'done', 0]], 'without S3 keys : complaint replies sent (also the one left « processing » by a cut pass), proforma waits with no attempt used');
$check(str_contains($out, 'S3 not configured') && str_contains($out, '1 proforma upload(s) waiting') && !str_contains($out, $secret), 'cron log : why the proformas wait ; no key in the log');
$sig = hash_hmac('sha256', (string) json_encode(['shop_uid' => 'SHOP-A', 'complaint_key' => 'C-1', 'compensation_method' => 'credit', 'acceptance_status' => 'accepted',
    'production_response' => 'ok', 'closed_on' => '2026-11-29', 'franchisee_uid' => 'SHOP-A'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), hex2bin($secret));
$check(substr_count($calls, '/webhooks/complaints/update') === 2 && str_contains($calls, $sig), 'shop called once per reply, signed body (HMAC of the shop key)');
$check((int) $root->query("SELECT COUNT(*) FROM complaint WHERE notified_at IS NOT NULL")->fetchColumn() === 2, 'complaints marked notified');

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
$lock = new PDO('mysql:host=' . $tcpHost . ';dbname=' . $db, $tcpUser, $tcpPass);
$lock->query("SELECT GET_LOCK('erp_outbox_worker', 0)");
$job('complaint.update', $complaint('C-1'), 'C-1b');
$run();
$check($root->query("SELECT status FROM outbox WHERE dedup_key = 'C-1b'")->fetchColumn() === 'pending', 'second pass while one runs : exits without touching the queue');
$lock = null;

proc_terminate($srv);
array_map('unlink', glob("$tmp/*")); @rmdir($tmp);
$src = (string) file_get_contents(__DIR__ . '/../../deploy/server.sh');
$check(str_contains($src, '*/5 * * * * ${CRON_RUN} Bin/worker_outbox.php >> /var/log/production-erp-mail.log 2>&1') && strpos($src, 'Bin/worker_outbox.php >>') > strpos($src, 'poller_line="*/5'),
    'server cron : the worker runs every 5 minutes with the order collection (shops reconnected, not in cohabitation)');

$root->exec("DROP DATABASE {$db}");
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
