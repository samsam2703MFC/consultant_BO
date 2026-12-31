<?php
declare(strict_types=1);
namespace App\Services\Cron;

use PDO;

final class SynchronizationStatusService
{
    public function __construct(private PDO $db, private CronRunService $runs) {}

    /** Cet ERP prend-il les commandes des boutiques ? (shops.collector) @return array{on:bool, refuse:bool, text:string, note:string} */
    public function collector(): array
    {
        return \App\Core\ShopCollector::status($this->db);
    }

    /** Only operational counters and allowlisted diagnostics; credentials and context stay private. */
    public function latest(string $job, string $scope = 'global'): array
    {
        if (!in_array($job, CronRunService::SYNC_JOBS, true)) { throw new \InvalidArgumentException('UNKNOWN_SYNC_JOB'); }
        try {
            $latest = $this->read($job, $scope, false);
            $success = $this->read($job, $scope, true);
            if ($latest && $latest['status'] === 'running') {
                $q = $this->db->prepare('SELECT IS_FREE_LOCK(?)');
                $q->execute([$this->runs->syncLock($job, $scope)]);
                if ((int)$q->fetchColumn() === 1 && strtotime($latest['started_at']) < time()-60) {
                    // Display only: no timeout kills a running process or changes business data.
                    $latest['status'] = 'interrupted';
                    $latest['reason'] = 'PROCESS_INTERRUPTED';
                }
            }
            return ['available'=>true, 'latest'=>$latest, 'last_success'=>$success];
        } catch (\Throwable $e) {
            return ['available'=>false, 'latest'=>null, 'last_success'=>null];
        }
    }

    private function read(string $job, string $scope, bool $success): ?array
    {
        $q = $this->db->prepare('SELECT id,status,started_at,finished_at,duration_ms,error_message,result_json,context_json
            FROM cron_runs WHERE job_name=? AND scope_key=?' . ($success ? " AND status='success'" : '') .
            ' ORDER BY started_at DESC,id DESC LIMIT 1');
        $q->execute([$job,$scope]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) { return null; }
        $context = json_decode($row['context_json'] ?? '', true);
        $reason = in_array($row['error_message'], ['PROCESS_INTERRUPTED','ANOTHER_RUN_ACTIVE','POLLER_BUSY',
            'NO_CLIENTS','NO_ACTIVE_CONNECTIONS','OPERATION_SKIPPED','OPERATION_PAUSED','SYNC_EXECUTION_FAILED',
            'SYNC_ITEMS_FAILED','INVALID_SYNC_RESULT','SYNC_TRANSACTION_LEFT_OPEN'], true) ? $row['error_message'] : null;
        $result=json_decode($row['result_json'] ?? '',true);
        $diagnostics=\App\Services\Client\CollectorRunReport::safeErrors(is_array($result) ? ($result['diagnostics'] ?? []) : []);
        $ids=array_values(array_unique(array_column($diagnostics,'client_id')));
        $names=[];
        if ($ids) {
            try {
                $clients=$this->db->prepare('SELECT id,company FROM customer WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')');
                $clients->execute($ids);
                foreach ($clients->fetchAll(PDO::FETCH_ASSOC) as $client) { $names[(int)$client['id']]=mb_substr((string)$client['company'],0,150); }
            } catch (\Throwable $e) { /* Deleted/unavailable customers still have their stored numeric identifier. */ }
        }
        foreach ($diagnostics as &$entry) {
            if (isset($names[$entry['client_id'] ?? 0])) { $entry['client_name']=$names[$entry['client_id']]; }
        }
        unset($entry);
        return ['id'=>(int)$row['id'], 'status'=>$row['status'], 'started_at'=>$row['started_at'],
            'finished_at'=>$row['finished_at'], 'duration_ms'=>$row['duration_ms'] === null ? null : (int)$row['duration_ms'],
            'source'=>($context['source'] ?? '') === 'manual' ? 'manual' : 'cron', 'reason'=>$reason,
            'counters'=>$this->runs->syncCounters($result), 'diagnostics'=>$diagnostics];
    }
}
