<?php
declare(strict_types=1);
/*
 * Historia synchronizacji na prawdziwym MariaDB : migracja 284 (dwa razy, i po migracji oryginału), blokada między dwoma
 * połączeniami, przebieg przerwany, odczyt stanu. Baza jednorazowa erp_sync_history_test.
 *
 *   php tests/synchronization_history_mysql_test.php        (TFB_TEST_DSN / _USER / _PASS jak w innych testach)
 */
require __DIR__ . '/../public/vendor/autoload.php';

use App\Services\Cron\CronRunService;
use App\Services\Cron\SynchronizationStatusService;

$db = 'erp_sync_history_test';
$connect = fn(string $name = ''): PDO => new PDO((getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ($name ? ";dbname={$name}" : '') . ';charset=utf8mb4',
    getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
try { $root = $connect(); } catch (PDOException $e) { echo "synchronization_history_mysql_test: SKIPPED ({$e->getMessage()})\n"; exit(0); }
$fail = 0;
$check = function (bool $ok, string $m) use (&$fail): void { if (!$ok) { $fail++; echo "FAIL {$m}\n"; } };
$root->exec("DROP DATABASE IF EXISTS {$db}");
$root->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    [$a, $b] = [$connect($db), $connect($db)];
    $a->exec((string) preg_replace('/;.*$/s', '', strstr((string) file_get_contents(__DIR__ . '/../migrations/029_cron_monitoring.sql'), 'CREATE TABLE')));
    $a->exec("INSERT INTO cron_runs (job_name, status, started_at) VALUES ('stary', 'success', NOW())");
    $sql = preg_replace('/^--.*$/m', '', (string) file_get_contents(__DIR__ . '/../migrations/tfb/284_synchronization_history.sql'));
    for ($i = 0; $i < 2; $i++) foreach (array_filter(array_map('trim', explode(';', $sql))) as $st) $a->exec($st);
    $check($a->query("SELECT CONCAT(status, scope_key) FROM cron_runs WHERE job_name = 'stary'")->fetchColumn() === 'successglobal', 'migracja 284 : stary wpis zachowany');
    [$one, $two] = [new CronRunService($a), new CronRunService($b)];
    $called = false; $nested = null;
    $first = $one->track('catalog_sync', function () use ($two, &$called, &$nested): array {
        $nested = $two->track('catalog_sync', function () use (&$called): array { $called = true; return ['synced' => 1]; }, ['connection_id' => 5]);
        return ['synced' => 1, 'failed' => 0];
    }, ['connection_id' => 5]);
    $check(!$called && $nested['status'] === 'skipped' && $first['status'] === 'success', 'drugie połączenie nie wykona tej samej operacji');
    $check($two->track('catalog_sync', fn() => ['synced' => 1, 'failed' => 1], ['connection_id' => 5])['status'] === 'partial_success', 'częściowy wynik zapisany');
    $a->exec("INSERT INTO cron_runs (job_name, scope_key, status, started_at) VALUES ('catalog_sync', 'connection:5', 'running', NOW())");
    $orphan = (int) $a->lastInsertId();
    $one->track('catalog_sync', fn() => ['synced' => 0, 'failed' => 0], ['connection_id' => 5]);
    $check($a->query("SELECT status FROM cron_runs WHERE id = {$orphan}")->fetchColumn() === 'interrupted', 'porzucony przebieg zamknięty');
    $v = (new SynchronizationStatusService($a, $one))->latest('catalog_sync', 'connection:5');
    $check($v['available'] && $v['latest']['status'] === 'success' && $v['last_success'] !== null, 'odczyt stanu');
    $q = $a->prepare('SELECT IS_FREE_LOCK(?)'); $q->execute([$one->syncLock('catalog_sync', 'connection:5')]);
    $check((int) $q->fetchColumn() === 1, 'blokada zwolniona');
    // Purge : seulement les passages suivis, anciens et sans notification en attente.
    $a->exec("INSERT INTO cron_runs (job_name, status, started_at) VALUES ('orders_import', 'success', NOW() - INTERVAL 100 DAY), ('poller', 'failed', NOW() - INTERVAL 100 DAY),
        ('poller', 'success', NOW() - INTERVAL 100 DAY), ('orders_import', 'success', NOW() - INTERVAL 10 DAY), ('inne', 'success', NOW() - INTERVAL 100 DAY)");
    preg_match('/CREATE TABLE[^;]*cron_notification_outbox[^;]*;/s', (string) file_get_contents(__DIR__ . '/../migrations/029_cron_monitoring.sql'), $m);
    $a->exec($m[0]);
    $a->exec("INSERT INTO cron_notification_outbox (cron_run_id, payload_json, status, next_try_at) SELECT id, '{}', 'pending', NOW() FROM cron_runs WHERE job_name = 'poller' AND status = 'failed'");
    $one->purge();
    $check($a->query("SELECT GROUP_CONCAT(CONCAT(job_name, ':', status) ORDER BY id) FROM cron_runs WHERE started_at < NOW() - INTERVAL 1 DAY")->fetchColumn()
        === 'poller:failed,orders_import:success,inne:success', 'purge : 90 dni, tylko śledzone zadania, bez wpisów z powiadomieniem');
    $check($one->run('legacy', fn() => null, [], false) === 0, 'run() bez zmian');
} finally { $root->exec("DROP DATABASE IF EXISTS {$db}"); }
echo $fail ? "synchronization_history_mysql_test: {$fail} FAIL\n" : "synchronization_history_mysql_test: OK\n";
exit($fail ? 1 : 0);
