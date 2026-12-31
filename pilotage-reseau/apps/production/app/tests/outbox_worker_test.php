<?php
/**
 * [446] File « boutiques des franchisés » (Bin/worker_outbox.php, cron toutes les 5 min) : le vrai script lancé contre une
 * base de test et une boutique simulée (php -S sur 127.0.0.1, rien ne sort ; aucun appel S3 : sans clés, les proformas
 * attendent).
 *  - clés S3 : .env (AWS_*) d'abord, sinon erp_cles (portail pil puis commun), sinon rien ;
 *  - sans clés S3 : les réponses aux réclamations partent, les proformas restent en file sans tentative perdue ;
 *  - un travail resté « processing » (passage coupé) repart ; system.auto_send = 0 : rien ne part.
 * Base : TFB_TEST_DSN / USER / PASS comme les autres tests, base erp_outbox_test (ou TFB_TEST_OUTBOX_DB) recréée puis supprimée.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Services\Document\ProformaStorageConfig;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

$root = new PDO(getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db = getenv('TFB_TEST_OUTBOX_DB') ?: 'erp_outbox_test';
$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$host = preg_match('/unix_socket=([^;]+)/', $dsn, $m) ? 'localhost;unix_socket=' . $m[1] : (preg_match('/host=([^;]+)/', $dsn, $m) ? $m[1] : '127.0.0.1');
$root->exec("DROP DATABASE IF EXISTS {$db}"); $root->exec("CREATE DATABASE {$db}"); $root->exec("USE {$db}");
$root->exec("CREATE TABLE outbox (id INT AUTO_INCREMENT PRIMARY KEY, type VARCHAR(64), payload_json LONGTEXT, status VARCHAR(16) DEFAULT 'pending', dedup_key VARCHAR(255) NULL UNIQUE,
    attempts INT DEFAULT 0, last_error TEXT NULL, locked_at DATETIME NULL, locked_by VARCHAR(64) NULL, next_try_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$root->exec('CREATE TABLE n_prod_param (code VARCHAR(80) PRIMARY KEY, value TEXT)');
$root->exec('CREATE TABLE complaint (id INT AUTO_INCREMENT PRIMARY KEY, complaint_key VARCHAR(64), notified_at DATETIME NULL)');
$root->exec('CREATE TABLE erp_cles (portail VARCHAR(16), cle VARCHAR(64), valeur TEXT)');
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
file_put_contents("$tmp/router.php", "<?php file_put_contents(__DIR__ . '/calls.log', parse_url(\$_SERVER['REQUEST_URI'], PHP_URL_PATH) . ' ' . (\$_SERVER['HTTP_X_SIGNATURE'] ?? '') . ' ' . file_get_contents('php://input') . \"\\n\", FILE_APPEND); http_response_code(str_starts_with(\$_SERVER['REQUEST_URI'], '/down') ? 503 : 200); echo '{}';");
$port = 19000 + getmypid() % 1000;
$srv = null;
// La boutique simulée s'arrête aussi quand le test s'interrompt : sinon elle garde le verrou du test suivant.
register_shutdown_function(static function () use (&$srv): void { if (is_resource($srv)) proc_terminate($srv, 9); });
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$tmp/router.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

$secret = str_repeat('cd', 32);
$job = fn(string $type, array $p, string $dedup, string $status = 'pending', string $locked = 'NULL') => $root->prepare("INSERT INTO outbox (type, payload_json, dedup_key, status, locked_at) VALUES (?, ?, ?, ?, {$locked})")
    ->execute([$type, json_encode($p), $dedup, $status]);
$complaint = fn(string $key) => ['franchisee_uid' => 'SHOP-A', 'complaint_key' => $key, 'compensation_method' => 'credit', 'acceptance_status' => 'accepted', 'production_response' => 'ok',
    'closed_on' => '2026-11-29', 'secret' => $secret, 'callback_url' => "http://127.0.0.1:$port/webhooks/complaints/update", 'proforma_uuid' => ''];
$job('proforma.upload', ['proforma_uuid' => 'u-1', 'franchisee_code' => 'A', 'franchisee_uid' => 'SHOP-A', 'order_key' => 'K-1', 's3_key' => 'proformas/x.pdf', 'secret' => $secret, 'callback_url' => "http://127.0.0.1:$port/c"], 'K-1|u-1');
$job('complaint.update', $complaint('C-1'), 'C-1');
$job('complaint.update', $complaint('C-2'), 'C-2', 'processing', 'NOW() - INTERVAL 1 HOUR');

$run = function () use ($db, $host): string {
    $env = ['DB_HOST' => $host, 'DB_NAME' => $db, 'DB_USER' => getenv('TFB_TEST_USER') ?: 'root', 'DB_PASS' => getenv('TFB_TEST_PASS') ?: '', 'PATH' => getenv('PATH')];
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
$sig = hash_hmac('sha256', (string) json_encode(['shop_uid' => 'SHOP-A', 'complaint_key' => 'C-1', 'compensation_method' => 'credit', 'acceptance_status' => 'accepted',
    'production_response' => 'ok', 'closed_on' => '2026-11-29', 'franchisee_uid' => 'SHOP-A'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), hex2bin($secret));
$check(substr_count($calls, '/webhooks/complaints/update') === 2 && str_contains($calls, $sig), 'shop called once per reply, signed body (HMAC of the shop key)');
$check((int) $root->query("SELECT COUNT(*) FROM complaint WHERE notified_at IS NOT NULL")->fetchColumn() === 2, 'complaints marked notified');

// Boutique en panne : les essais couvrent deux jours, pas quatre heures.
$job('complaint.update', ['callback_url' => "http://127.0.0.1:$port/down/webhooks/complaints/update"] + $complaint('C-1'), 'C-down');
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

// Deux passages simultanés : le second sort tout de suite.
$lock = new PDO($dsn . ';dbname=' . $db, getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '');
$lock->query("SELECT GET_LOCK('erp_outbox_worker', 0)");
$job('complaint.update', $complaint('C-1'), 'C-1b');
$run();
$check($root->query("SELECT status FROM outbox WHERE dedup_key = 'C-1b'")->fetchColumn() === 'pending', 'second pass while one runs : exits without touching the queue');
$lock = null;

proc_terminate($srv);
array_map('unlink', glob("$tmp/*")); @rmdir($tmp);
$src = (string) file_get_contents((getenv('ERP_DEPLOY_DIR') ?: __DIR__ . '/../../deploy') . '/server.sh');
$check(str_contains($src, '*/5 * * * * ${CRON_RUN} Bin/worker_outbox.php >> /var/log/production-erp-mail.log 2>&1') && strpos($src, 'Bin/worker_outbox.php >>') > strpos($src, 'poller_line="*/5'),
    'server cron : the worker runs every 5 minutes with the order collection (shops.collector decides at each pass)');

$root->exec("DROP DATABASE {$db}");
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
