<?php
declare(strict_types=1);
require __DIR__.'/../public/vendor/autoload.php';
require __DIR__.'/support/synchronization_history_fixture.php';

use App\Services\Cron\CronRunService;
use App\Services\Cron\CronSkippedException;
use App\Services\Cron\SynchronizationStatusService;

$checks=0;
function historyCheck(bool $condition,string $message): void {
    global $checks; $checks++; if (!$condition) { throw new RuntimeException($message); }
}
$db=new SynchronizationHistoryPdo();$runs=new CronRunService($db);$statuses=new SynchronizationStatusService($db,$runs);
historyCheck($statuses->latest('orders_import')['latest']===null,'No history is distinct from a successful import.');
$success=$runs->track('orders_import',fn()=>['ok'=>true,'clients_total'=>1,'clients_succeeded'=>1,'received'=>0,'imported'=>0],
    ['source'=>'manual','user_id'=>17,'secret'=>'private-secret','url'=>'private-url']);
historyCheck($success['status']==='success','Empty queue with a configured shop succeeds.');
$state=$statuses->latest('orders_import');
historyCheck($state['last_success']['id']===$success['run_id'] && $state['latest']['source']==='manual','Manual success is persisted and readable.');
historyCheck($state['latest']['counters']['received']===0,'Zero counters remain meaningful.');
$row=$db->query('SELECT * FROM cron_runs')->fetch(PDO::FETCH_ASSOC);
historyCheck(!str_contains(json_encode($row),'private-') && json_decode($row['context_json'],true)['user_id']===17,'Context is allowlisted.');
$partial=$runs->track('orders_import',fn()=>['ok'=>false,'clients_total'=>2,'clients_succeeded'=>1,'clients_failed'=>1,
    'received'=>2,'imported'=>1,'import_failed'=>1,'error_count'=>1,'errors'=>[['password'=>'private-secret']]],['source'=>'cron']);
historyCheck($partial['status']==='partial_success' && !$partial['ok'],'Partial import does not become full success.');
$state=$statuses->latest('orders_import');
historyCheck($state['latest']['id']===$partial['run_id'] && $state['last_success']['id']===$success['run_id'],'Latest attempt and latest full success remain separate.');
historyCheck(!str_contains(json_encode($state),'private-secret'),'Detailed errors cannot leak into status responses.');
$failure=$runs->track('complaints_import',fn()=>['ok'=>false,'clients_total'=>1,'clients_failed'=>1,'error_count'=>1]);
historyCheck($failure['status']==='failed','Complaint failure is independent of order status.');
historyCheck($statuses->latest('orders_import')['latest']['id']===$partial['run_id'],'Complaint history cannot overwrite order history.');
$skip=$runs->track('orders_import',fn()=>['ok'=>true,'clients_total'=>0]);
historyCheck($skip['status']==='skipped' && $statuses->latest('orders_import')['latest']['reason']==='NO_CLIENTS','No clients is skipped, not a successful connection check.');
$called=false;$nested=null;
$runs->track('orders_import',function () use ($runs,&$called,&$nested) {
    $nested=$runs->track('orders_import',function () use (&$called) { $called=true; return ['ok'=>true]; });
    return ['ok'=>true,'clients_total'=>1];
});
historyCheck(!$called && $nested['status']==='skipped','Concurrent/manual reentry cannot execute the same operation.');
historyCheck($db->locks===[],'All operation locks are released.');
$db->exec("INSERT INTO cron_runs(job_name,scope_key,status,started_at) VALUES
 ('catalog_sync','connection:3','running','2000-01-01 00:00:00'),
 ('catalog_sync','connection:4','running','2000-01-01 00:00:00')");
$runs->track('catalog_sync',fn()=>['synced'=>1,'failed'=>0],['connection_id'=>3]);
historyCheck($db->query("SELECT status FROM cron_runs WHERE job_name='catalog_sync' AND scope_key='connection:3' ORDER BY id LIMIT 1")->fetchColumn()==='interrupted','Orphan run is closed after ownership is acquired.');
historyCheck($db->query("SELECT status FROM cron_runs WHERE job_name='catalog_sync' AND scope_key='connection:4'")->fetchColumn()==='running','Other connection history is untouched.');
$lock=$runs->syncLock('catalog_sync','connection:4');$db->locks[$lock]=true;
$active=$statuses->latest('catalog_sync','connection:4');
historyCheck($active['latest']['status']==='running','An old run with a live lock is not falsely interrupted.');
unset($db->locks[$lock]);
historyCheck($statuses->latest('catalog_sync','connection:4')['latest']['status']==='interrupted','An abandoned running entry can be shown as interrupted without rewriting it.');
$runs->track('price_sync',static function (): never { throw new RuntimeException('password=private-secret'); });
$price=$statuses->latest('price_sync');
historyCheck($price['latest']['status']==='failed' && $price['latest']['reason']==='SYNC_EXECUTION_FAILED','Exceptions are persisted as safe codes.');
historyCheck(!str_contains(json_encode($db->query('SELECT * FROM cron_runs')->fetchAll(PDO::FETCH_ASSOC)),'private-secret'),'Raw exceptions never enter history.');
try {$runs->track('price_reconciliation',static function (): never { throw new RuntimeException('private-rethrow'); },[],true);}
catch (RuntimeException $e) {historyCheck($e->getMessage()==='private-rethrow','Existing service exception behavior is preserved after logging.');}
historyCheck($statuses->latest('price_reconciliation')['latest']['status']==='failed','Rethrown failure still has a finished record.');
$runs->track('shipments_export',fn()=>['sent'=>1,'retried'=>1,'failed'=>0,'errors'=>0]);
historyCheck($statuses->latest('shipments_export')['latest']['status']==='partial_success','Pending retries cannot produce a full-success badge.');
$runs->track('complaint_decisions_export',fn()=>['sent'=>0,'retried'=>1,'failed'=>0]);
historyCheck($statuses->latest('complaint_decisions_export')['latest']['status']==='failed','A batch consisting only of failed attempts does not succeed.');
$runs->track('complaint_decisions_export',fn()=>['processed'=>1,'sent'=>0,'paused'=>1]);
historyCheck($statuses->latest('complaint_decisions_export')['latest']['status']==='skipped','Paused decisions are not reported as transport failures.');
$runs->track('orders_import',function () use ($db) {$db->beginTransaction();$db->exec('INSERT INTO business_fixture VALUES(1)');return ['ok'=>true,'clients_total'=>1];});
historyCheck((int)$db->query('SELECT COUNT(*) FROM business_fixture')->fetchColumn()===0 && !$db->inTransaction(),'An accidentally open callback transaction is rolled back before recording failure.');
historyCheck($statuses->latest('orders_import')['latest']['reason']==='SYNC_TRANSACTION_LEFT_OPEN','Open transaction is not recorded as success.');
$db->beginTransaction();$executed=false;
try {$runs->track('orders_import',function () use (&$executed) {$executed=true;});}
catch(RuntimeException $e) {historyCheck($e->getMessage()==='SYNC_HISTORY_TRANSACTION_ALREADY_ACTIVE','Caller transactions cannot swallow operational history.');}
$db->rollBack();historyCheck(!$executed,'No business callback executes inside a rejected caller transaction.');
$runs->track('catalog_sync',static function (): never {throw new CronSkippedException('NO_ACTIVE_CONNECTIONS');});
historyCheck($statuses->latest('catalog_sync')['latest']['reason']==='NO_ACTIVE_CONNECTIONS','Disabled configuration is represented explicitly.');
$db->exec('ALTER TABLE cron_runs RENAME TO cron_runs_old');
historyCheck(!$statuses->latest('orders_import')['available'],'Missing migration/storage is shown as unavailable, never as no runs or success.');
$executed=false;
$bare=$runs->track('orders_import',function () use (&$executed) {$executed=true;return ['ok'=>true,'clients_total'=>1];});
historyCheck($executed && $bare['run_id']===0 && $bare['status']==='success' && $db->locks===[],'Bez migracji 313 import działa, tylko bez historii.');
echo "PASS: synchronization history, separate outcomes, manual/cron, counters, locks, interruption and safe read model ($checks checks; SQLite lock ownership model)\n";
