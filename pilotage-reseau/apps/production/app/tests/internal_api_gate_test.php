<?php
/**
 * [447] Contrôle de l'API interne (/api/internal/…, application Windows de production) : Device ID + clé de « Urządzenia
 * API ». Journal d'abord (décision du 29.11.2026) : sans clé valable, l'appel est noté (n_api_unauth_call) et accepté tant
 * que api.internal_auth_enforce = 0 ; à 1, refusé (401 / 403). Vrai répertoire des appareils, vraie migration 261, et un
 * appel HTTP réel à public/api.php (php -S) pour le refus.
 * Base : TFB_TEST_DSN (socket local) + utilisateur TCP tfbtest pour api.php ; base erp_api_gate_test recréée puis supprimée.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Repositories\Integration\InternalApiDeviceRepository;
use App\Services\Api\InternalApiGate;
use App\Services\Api\InternalDeviceAuthenticator;
use App\Services\Workshop\Migration\MigrationRunner;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

$pdo = new PDO(getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db = 'erp_api_gate_test';
$pdo->exec("DROP DATABASE IF EXISTS {$db}"); $pdo->exec("CREATE DATABASE {$db}"); $pdo->exec("USE {$db}");
try { $pdo->exec("GRANT ALL ON {$db}.* TO 'tfbtest'@'127.0.0.1'"); } catch (PDOException) {}
$pdo->exec('CREATE TABLE n_prod_param (code VARCHAR(80) PRIMARY KEY, value TEXT, default_value TEXT, value_type VARCHAR(16), unit VARCHAR(16) NULL, description_pl TEXT, description_fr TEXT)');
foreach (['../migrations/031_internal_production_api.sql', '../migrations/tfb/261_internal_api_auth.sql', '../migrations/tfb/261_internal_api_auth.sql'] as $f) {
    foreach (MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/' . $f)) as $sql) $pdo->exec($sql);
}
$check($pdo->query("SELECT value FROM n_prod_param WHERE code = 'api.internal_auth_enforce'")->fetchColumn() === '0', 'migration 261 (twice) : enforcement off by default (journal first)');

$key = 'k-' . bin2hex(random_bytes(8));
$pdo->prepare("INSERT INTO internal_api_device (name, device_id, api_key_hash, is_active) VALUES ('WPF 1', ?, ?, 1), ('WPF 2', ?, ?, 0)")
    ->execute(['11111111-1111-1111-1111-111111111111', password_hash($key, PASSWORD_DEFAULT), '22222222-2222-2222-2222-222222222222', password_hash($key, PASSWORD_DEFAULT)]);
$gate = new InternalApiGate(new InternalDeviceAuthenticator(new InternalApiDeviceRepository($pdo)), $pdo);
$srv = fn(?string $id = null, ?string $k = null) => array_filter(['REMOTE_ADDR' => '192.168.1.20', 'HTTP_X_DEVICE_ID' => $id, 'HTTP_X_API_KEY' => $k], fn($v) => $v !== null);
$log = fn() => $pdo->query('SELECT path, ip, reason, refused, calls FROM n_api_unauth_call ORDER BY id')->fetchAll(PDO::FETCH_NUM);

// Journal
$check($gate->check('/api/internal/v1/client-orders?x=1', $srv()) === null && $gate->check('/api/internal/v1/client-orders', $srv()) === null
    && $log() === [['/api/internal/v1/client-orders', '192.168.1.20', 'MISSING_DEVICE_CREDENTIALS', 0, 2]], 'journal : call without key accepted and recorded (path, IP, reason, count ; no query string)');
$check($gate->check('/api/internal/v1/picking-lists', $srv('11111111-1111-1111-1111-111111111111', $key)) === null && count($log()) === 1
    && $pdo->query("SELECT last_used_at IS NOT NULL FROM internal_api_device WHERE name = 'WPF 1'")->fetchColumn() == 1, 'valid Device ID + key : accepted, not recorded, « last used » updated');
$gate->check('/api/internal/v1/picking-lists', $srv('11111111-1111-1111-1111-111111111111', 'zły'));
$gate->check('/api/internal/v1/picking-lists', $srv('22222222-2222-2222-2222-222222222222', $key));
$check(array_column($log(), 2) === ['MISSING_DEVICE_CREDENTIALS', 'INVALID_DEVICE_CREDENTIALS', 'DEVICE_DISABLED'] && !str_contains(json_encode($log()), $key), 'journal : wrong key and disabled device recorded ; the key is never written');
$check(count($gate->recent(7)) === 3 && $gate->enforced() === false, 'Urządzenia API : the 7 last days listed, mode « journal »');

// Exigé
$pdo->exec("UPDATE n_prod_param SET value = '1' WHERE code = 'api.internal_auth_enforce'");
$check($gate->check('/api/internal/v1/client-orders', $srv()) === ['status' => 401, 'description' => 'MISSING_DEVICE_CREDENTIALS']
    && $gate->check('/api/internal/v1/client-orders', $srv('22222222-2222-2222-2222-222222222222', $key)) === ['status' => 403, 'description' => 'DEVICE_DISABLED']
    && $gate->check('/api/internal/v1/client-orders', $srv('11111111-1111-1111-1111-111111111111', $key)) === null, 'enforced : no key → 401, disabled device → 403, valid key → accepted');
$check(in_array(['/api/internal/v1/client-orders', '192.168.1.20', 'MISSING_DEVICE_CREDENTIALS', 1, 1], $log(), true), 'enforced : refusals recorded apart (« odrzucone »)');

// Appel HTTP réel : public/api.php refuse avant tout contrôleur.
$port = 20000 + getmypid() % 1000;
$env = ['DB_HOST' => '127.0.0.1', 'DB_NAME' => $db, 'DB_USER' => getenv('TFB_TEST_TCP_USER') ?: 'tfbtest', 'DB_PASS' => getenv('TFB_TEST_TCP_PASS') ?: 'tfbtest', 'PATH' => getenv('PATH')];
// api.php lit .env (présent sur le serveur) : fichier temporaire de test s'il n'y en a pas, jamais un .env existant remplacé.
$dotEnv = __DIR__ . '/../.env';
$tempEnv = !is_file($dotEnv);
if ($tempEnv) file_put_contents($dotEnv, "# test temporaire (tests/internal_api_gate_test.php)\nAPP_ENV=test\n");
$web = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', __DIR__ . '/../public', __DIR__ . '/../public/api.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, __DIR__ . '/../public', $env);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
$ctx = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]]);
$body = @file_get_contents("http://127.0.0.1:$port/api/internal/v1/client-orders", false, $ctx);
$status = isset($http_response_header[0]) ? (int) explode(' ', $http_response_header[0])[1] : 0;
proc_terminate($web);
if ($tempEnv) @unlink($dotEnv);
$check($status === 401 && json_decode((string) $body, true) === ['status' => 'error', 'description' => 'MISSING_DEVICE_CREDENTIALS'], 'HTTP : GET /api/internal/v1/client-orders without key, enforced → 401 JSON (no order data)');

$pdo->exec("DROP DATABASE {$db}");
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
