<?php
declare(strict_types=1);

$assertions = 0;
function checkPollerCli(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) { throw new RuntimeException($message); }
}
function runPollerFixture(string $mode, string $scenario, string $lockSuffix): array
{
    $pipes = [];
    $process = proc_open([PHP_BINARY, __DIR__ . '/support/poller_cli_fixture.php', $mode, $scenario, $lockSuffix],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) { throw new RuntimeException('Cannot start isolated PHP fixture.'); }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    checkPollerCli(proc_close($process) === 0, 'Fixture execution failed: ' . $stderr);
    return json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
}

$lockSuffix = '/integration-poller-' . bin2hex(random_bytes(6)) . '.lock';
$lockPath = sys_get_temp_dir() . $lockSuffix;
try {
    foreach (['monitored', 'legacy'] as $mode) {
        foreach (['success', 'order_false', 'complaint_false', 'both_false', 'order_throw', 'complaint_throw', 'container_throw'] as $scenario) {
            $result = runPollerFixture($mode, $scenario, $lockSuffix);
            $expectedFailed = $scenario !== 'success';
            checkPollerCli($result['exit'] === ($expectedFailed ? 1 : 0), "$mode/$scenario exit code.");
            checkPollerCli($result['calls'] === ['order', 'complaint'], "$mode/$scenario must attempt both collectors in order.");
            checkPollerCli($result['lock_available'], "$mode/$scenario must release its lock before returning.");
            checkPollerCli(!str_contains(json_encode($result), 'private fixture credentials'), "$mode/$scenario must not expose exception details.");
            $updates = array_values(array_filter($result['writes'], static fn($w) => str_starts_with($w['sql'], 'UPDATE cron_runs') && !str_contains($w['sql'], 'result_json') && !str_contains($w['sql'], 'scope_key')));
            $notifications = array_values(array_filter($result['writes'], static fn($w) => str_starts_with($w['sql'], 'INSERT INTO cron_notification_outbox')));
            checkPollerCli(count($updates) === 1 && $updates[0]['params'][':status'] === ($expectedFailed ? 'failed' : 'success'), 'Persisted cron status must match result.');
            checkPollerCli($updates[0]['params'][':exit_code'] === $result['exit'], 'Persisted exit code must match CLI.');
            if ($mode === 'legacy') {
                checkPollerCli($notifications === [], 'Bin/poller.php queues no notification: nothing empties that queue on our server.');
                continue;
            }
            checkPollerCli(count($notifications) === 1, 'Exactly one notification is queued per monitored run.');
            $payload = json_decode($notifications[0]['params'][':payload_json'], true);
            checkPollerCli($payload['status'] === $updates[0]['params'][':status'] && $payload['run_id'] === 1 && $payload['environment'] === 'isolated-test', 'Notification links the same run/outcome/environment.');
            checkPollerCli(is_int($updates[0]['params'][':duration_ms']) && $updates[0]['params'][':duration_ms'] >= 0, 'Duration is recorded.');
            if ($scenario === 'success' || $scenario === 'both_false') {
                checkPollerCli(str_contains($result['log'], '[poller:order]') && str_contains($result['log'], '[poller:complaint]'), 'Both collector summaries are logged.');
                checkPollerCli(str_contains($result['log'], '"clients_total":1'), 'Log contains structured counters.');
            }
        }
        $held = fopen($lockPath, 'c');
        checkPollerCli(flock($held, LOCK_EX | LOCK_NB), 'Test must own isolated lock.');
        try {
            $result = runPollerFixture($mode, 'success', $lockSuffix);
            checkPollerCli($result['exit'] === 0 && $result['calls'] === [], 'Busy poller skips both imports: ' . $mode . ' ' . json_encode($result));
            $updates = array_values(array_filter($result['writes'], static fn($w) => str_starts_with($w['sql'], 'UPDATE cron_runs') && !str_contains($w['sql'], 'result_json') && !str_contains($w['sql'], 'scope_key')));
            checkPollerCli($updates[0]['params'][':status'] === 'skipped', 'Busy monitored run is SKIPPED, not successful.');
        } finally { flock($held, LOCK_UN); fclose($held); }
        // A previous error or skipped run must not leave a stale lock for the next run.
        checkPollerCli(runPollerFixture($mode, 'success', $lockSuffix)['exit'] === 0, 'Next run must recover after skip/error.');
    }
} finally { if (is_file($lockPath)) { unlink($lockPath); } }
$poller = (string) file_get_contents(__DIR__ . '/../Bin/poller.php');
$monitored = (string) file_get_contents(__DIR__ . '/../Bin/monitored_poller.php');
checkPollerCli(str_contains($poller, "const POLLER_SCRIPT = 'poller';") && str_contains($poller, "/monitored_poller.php'"), 'The scheduled script uses the same implementation.');
checkPollerCli(strpos($monitored, 'AutoSend::skip(') < strpos($monitored, 'CronRunService::class)'), 'system.auto_send = 0 stops the script before any write.');
echo "PASS: CLI outcomes, continuation, locks and monitoring notifications ($assertions assertions)\n";
