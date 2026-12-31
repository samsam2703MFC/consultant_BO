<?php
declare(strict_types=1);

/** Isolated SQLite storage; advisory locks model ownership, not MySQL concurrency. */
class SynchronizationHistoryPdo extends PDO
{
    public array $locks = [];
    public function __construct()
    {
        parent::__construct('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $this->sqliteCreateFunction('NOW', fn()=>date('Y-m-d H:i:s'));
        $this->sqliteCreateFunction('DATABASE', fn()=>'isolated_sync_test');
        $this->sqliteCreateFunction('IS_FREE_LOCK', fn($key)=>empty($this->locks[$key]) ? 1 : 0);
        $this->sqliteCreateFunction('GET_LOCK', function ($key,$timeout) { $this->locks[$key]=true; return 1; });
        $this->sqliteCreateFunction('RELEASE_LOCK', function ($key) { unset($this->locks[$key]); return 1; });
        $this->exec("CREATE TABLE cron_runs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,job_name TEXT NOT NULL,scope_key TEXT NOT NULL DEFAULT 'global',
            status TEXT NOT NULL CHECK(status IN ('running','success','partial_success','failed','skipped','interrupted')),
            started_at TEXT NOT NULL,finished_at TEXT,duration_ms INTEGER,exit_code INTEGER,error_message TEXT,
            context_json TEXT,result_json TEXT);
            CREATE TABLE cron_notification_outbox(id INTEGER PRIMARY KEY AUTOINCREMENT,cron_run_id INTEGER,
                payload_json TEXT,status TEXT,next_try_at TEXT);
            CREATE TABLE business_fixture(id INTEGER PRIMARY KEY)");
    }
}
