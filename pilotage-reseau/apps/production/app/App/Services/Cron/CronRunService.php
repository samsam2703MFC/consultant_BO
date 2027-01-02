<?php
declare(strict_types=1);

namespace App\Services\Cron;

use PDO;
use Throwable;

/**
 * Stores cron and synchronization outcomes; legacy CLI wrappers can queue notifications.
 */
final class CronRunService
{
    public const SYNC_JOBS = [
        'orders_import', 'complaints_import', 'complaint_decisions_export',
        'catalog_sync', 'catalog_check', 'price_sync', 'price_reconciliation',
        'shipments_export', 'delivery_status_import',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Tracks one business operation. The callback may open its own transactions.
     * Only counters are persisted: never payloads, credentials or exception messages.
     * Columns: migrations/tfb/313. When they are missing the operation still runs, without history (run_id 0):
     * a missing migration must not stop orders from coming in.
     *
     * @return array{run_id:int,status:string,ok:bool,result:mixed}
     */
    public function track(string $jobName, callable $task, array $context = [], bool $rethrow = false): array
    {
        if (!in_array($jobName, self::SYNC_JOBS, true)) {
            throw new \InvalidArgumentException('UNKNOWN_SYNC_JOB');
        }
        if ($this->pdo->inTransaction()) {
            throw new \RuntimeException('SYNC_HISTORY_TRANSACTION_ALREADY_ACTIVE');
        }
        if (!$this->historyReady()) { return $this->untracked($jobName, $task, $rethrow); }
        $context = $this->syncContext($context);
        $scope = isset($context['connection_id']) ? 'connection:' . $context['connection_id'] : 'global';
        $lock = $this->syncLock($jobName, $scope);
        $started = microtime(true);
        $owned = false;
        $runId = 0;
        $result = null;
        $exception = null;
        $reason = null;
        try {
            $owned = (int)$this->scalar('SELECT IS_FREE_LOCK(?)', [$lock]) === 1
                && (int)$this->scalar('SELECT GET_LOCK(?,0)', [$lock]) === 1;
            if ($owned) {
                // Owning this DB-wide lock proves that no previous tracked run in
                // this scope still owns the operation; age alone is not sufficient.
                $q = $this->pdo->prepare("UPDATE cron_runs SET status='interrupted', finished_at=NOW(),
                    error_message='PROCESS_INTERRUPTED', exit_code=1
                    WHERE job_name=? AND scope_key=? AND status='running'");
                $q->execute([$jobName, $scope]);
            }
            $q = $this->pdo->prepare("INSERT INTO cron_runs (job_name,scope_key,status,started_at,context_json)
                VALUES (?,?,'running',NOW(),?)");
            $q->execute([$jobName, $scope, $this->encodeJson($context)]);
            $runId = (int)$this->pdo->lastInsertId();
            if (!$owned) {
                $status = 'skipped';
                $reason = 'ANOTHER_RUN_ACTIVE';
                $result = ['busy' => true];
            } else {
                try {
                    $result = $task();
                    [$status, $reason] = $this->syncOutcome($jobName, $result);
                } catch (CronSkippedException $e) {
                    $status = 'skipped';
                    $reason = in_array($e->getMessage(), ['POLLER_BUSY','NO_ACTIVE_CONNECTIONS'], true)
                        ? $e->getMessage() : 'OPERATION_SKIPPED';
                } catch (Throwable $e) {
                    $status = 'failed';
                    $reason = 'SYNC_EXECUTION_FAILED';
                    $exception = $e;
                }
            }
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
                $status = 'failed';
                $reason = 'SYNC_TRANSACTION_LEFT_OPEN';
                $exception ??= new \RuntimeException($reason);
            }
            $ok = in_array($status, ['success', 'skipped'], true);
            $q = $this->pdo->prepare('UPDATE cron_runs SET status=?,finished_at=NOW(),duration_ms=?,exit_code=?,
                error_message=?,result_json=? WHERE id=?');
            $stored=$this->syncCounters($result);
            $diagnostics=\App\Services\Client\CollectorRunReport::safeErrors(is_array($result) ? ($result['errors'] ?? []) : []);
            if ($diagnostics) { $stored['diagnostics']=$diagnostics; }
            $q->execute([$status, (int)round((microtime(true)-$started)*1000), $ok ? 0 : 1,
                $reason, $this->encodeJson($stored), $runId]);
        } finally {
            if ($owned) { $this->scalar('SELECT RELEASE_LOCK(?)', [$lock]); }
        }
        if ($exception !== null && $rethrow) { throw $exception; }
        return ['run_id'=>$runId, 'status'=>$status, 'ok'=>$ok, 'result'=>$result];
    }

    /** Bounds the history (three rows every five minutes). A row that still has its notification is kept. */
    public function purge(int $days = 90): void
    {
        $jobs = [...self::SYNC_JOBS, 'poller'];
        $q = $this->pdo->prepare('DELETE FROM cron_runs WHERE job_name IN (' . implode(',', array_fill(0, count($jobs), '?')) . ')
            AND started_at < ? AND NOT EXISTS (SELECT 1 FROM cron_notification_outbox n WHERE n.cron_run_id = cron_runs.id) LIMIT 2000');
        $q->execute([...$jobs, date('Y-m-d H:i:s', strtotime('-' . max(1, $days) . ' days'))]);
    }

    private function historyReady(): bool
    {
        try {
            $this->pdo->query('SELECT scope_key, result_json FROM cron_runs WHERE 1 = 0');
            return true;
        } catch (\PDOException) {
            error_log('cron_runs: brak migracji 313, synchronizacja bez historii');
            return false;
        }
    }

    private function untracked(string $jobName, callable $task, bool $rethrow): array
    {
        $result = null;
        try {
            $result = $task();
            [$status] = $this->syncOutcome($jobName, $result);
        } catch (CronSkippedException) {
            $status = 'skipped';
        } catch (Throwable $e) {
            if ($rethrow) { throw $e; }
            $status = 'failed';
        }
        return ['run_id'=>0, 'status'=>$status, 'ok'=>in_array($status, ['success','skipped'], true), 'result'=>$result];
    }

    public function syncLock(string $jobName, string $scope): string
    {
        $database = (string)$this->scalar('SELECT DATABASE()', []);
        return 'sync:' . substr(hash('sha256', $database . '|' . $jobName . '|' . $scope), 0, 58);
    }

    private function scalar(string $sql, array $params): mixed
    {
        $q = $this->pdo->prepare($sql);
        $q->execute($params);
        return $q->fetchColumn();
    }

    private function syncContext(array $context): array
    {
        $safe = ['source'=>($context['source'] ?? '') === 'manual' ? 'manual' : 'cron',
            'host'=>gethostname() ?: 'unknown', 'sapi'=>PHP_SAPI, 'pid'=>getmypid()];
        foreach (['user_id', 'connection_id', 'product_id'] as $key) {
            if (isset($context[$key]) && filter_var($context[$key], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])) {
                $safe[$key] = (int)$context[$key];
            }
        }
        return $safe;
    }

    public function syncCounters(mixed $report): array
    {
        if (!is_array($report)) { return []; }
        $safe = [];
        foreach (['clients_total','clients_succeeded','clients_failed','received','imported','import_failed',
            'invalid_items','ack_done','ack_fail','retry_waiting','retry_failed','retry_leased','error_count',
            'synced','checked','different','missing','added_shops','failed','unchanged','sent','retried','busy','errors','delivered','processed','paused'] as $key) {
            if (isset($report[$key]) && is_int($report[$key]) && $report[$key] >= 0) { $safe[$key] = $report[$key]; }
        }
        foreach (['ok','full'] as $key) {
            if (isset($report[$key]) && is_bool($report[$key])) { $safe[$key] = $report[$key]; }
        }
        return $safe;
    }

    private function syncOutcome(string $job, mixed $result): array
    {
        if (!is_array($result)) { return ['failed', 'INVALID_SYNC_RESULT']; }
        if (($result['busy'] ?? null) === true) { return ['skipped', 'ANOTHER_RUN_ACTIVE']; }
        if (in_array($job, ['orders_import','complaints_import'], true)
            && ($result['ok'] ?? false) === true && ($result['clients_total'] ?? -1) === 0) {
            return ['skipped', 'NO_CLIENTS'];
        }
        $counts = $this->syncCounters($result);
        $failed = ($result['ok'] ?? true) === false;
        foreach (['clients_failed','import_failed','invalid_items','ack_fail','retry_waiting','retry_failed',
            'error_count','failed','retried','errors'] as $key) { $failed = $failed || ($counts[$key] ?? 0) > 0; }
        $progress = 0;
        foreach (['clients_succeeded','imported','ack_done','synced','checked','sent','delivered'] as $key) {
            $progress += (int)($counts[$key] ?? 0);
        }
        if ($failed) { return [$progress > 0 ? 'partial_success' : 'failed', 'SYNC_ITEMS_FAILED']; }
        if (($counts['paused'] ?? 0) > 0) {
            return [$progress > 0 ? 'partial_success' : 'skipped', 'OPERATION_PAUSED'];
        }
        if (($counts['busy'] ?? 0) > 0) {
            return [$progress > 0 ? 'partial_success' : 'skipped', 'ANOTHER_RUN_ACTIVE'];
        }
        return ['success', null];
    }

    /**
     * @param callable():void $task
     * @param array<string, scalar|null> $context
     */
    public function run(string $jobName, callable $task, array $context = [], bool $queueNotification = true): int
    {
        $startedAt = microtime(true);
        $context += [
            'host' => gethostname() ?: 'unknown',
            'sapi' => PHP_SAPI,
            'pid' => getmypid(),
        ];

        $insert = $this->pdo->prepare(
            'INSERT INTO cron_runs (job_name, status, started_at, context_json) VALUES (:job_name, \'running\', NOW(), :context_json)'
        );
        $insert->execute([
            ':job_name' => $jobName,
            ':context_json' => $this->encodeJson($context),
        ]);
        $runId = (int) $this->pdo->lastInsertId();

        $status = 'success';
        $exitCode = 0;
        $errorMessage = null;

        try {
            $task();
        } catch (CronSkippedException $exception) {
            $status = 'skipped';
            $errorMessage = $exception->getMessage();
        } catch (Throwable $exception) {
            $status = 'failed';
            $exitCode = 1;
            $errorMessage = $this->formatError($exception);
        }

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $update = $this->pdo->prepare(
            'UPDATE cron_runs
             SET status = :status, finished_at = NOW(), duration_ms = :duration_ms,
                 exit_code = :exit_code, error_message = :error_message
             WHERE id = :id'
        );
        $update->execute([
            ':status' => $status,
            ':duration_ms' => $durationMs,
            ':exit_code' => $exitCode,
            ':error_message' => $errorMessage,
            ':id' => $runId,
        ]);

        if ($queueNotification) {
            $this->queueNotification($runId, $jobName, $status, $durationMs, $errorMessage, $context);
        }

        return $exitCode;
    }

    /** @param array<string, scalar|null> $context */
    private function queueNotification(
        int $runId,
        string $jobName,
        string $status,
        int $durationMs,
        ?string $errorMessage,
        array $context
    ): void {
        $payload = [
            'run_id' => $runId,
            'job_name' => $jobName,
            'status' => $status,
            'duration_ms' => $durationMs,
            'error_message' => $errorMessage,
            'host' => $context['host'] ?? null,
            'environment' => $_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'unknown',
        ];

        $statement = $this->pdo->prepare(
            'INSERT INTO cron_notification_outbox (cron_run_id, payload_json, status, next_try_at)
             VALUES (:cron_run_id, :payload_json, \'pending\', NOW())'
        );
        $statement->execute([
            ':cron_run_id' => $runId,
            ':payload_json' => $this->encodeJson($payload),
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function encodeJson(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function formatError(Throwable $exception): string
    {
        return mb_substr(sprintf('%s: %s', get_class($exception), $exception->getMessage()), 0, 4000);
    }
}
