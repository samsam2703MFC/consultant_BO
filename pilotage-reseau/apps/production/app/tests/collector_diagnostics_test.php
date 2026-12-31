<?php
declare(strict_types=1);
require __DIR__.'/../public/vendor/autoload.php';
require __DIR__.'/support/synchronization_history_fixture.php';
require __DIR__.'/support/collector_transport_fixture.php';

use App\Repositories\Client\ClientRepository;
use App\Services\Client\CollectorRunReport;
use App\Services\Cron\CronRunService;
use App\Services\Cron\SynchronizationStatusService;

$db=new SynchronizationHistoryPdo();
$db->exec('CREATE TABLE customer(id INT PRIMARY KEY,company TEXT,active INT,franchise_network_id INT,credentials TEXT,franchisee_uid TEXT)');
$insert=$db->prepare('INSERT INTO customer VALUES(?,?,1,1,?,?)');
for ($id=1;$id<=5;$id++) {
    $client=reportingClient($id);
    $insert->execute([$id,'Sklep '.$id,$id===5 ? 'null' : $client['credentials'],$client['franchisee_uid']]);
}
$runs=new CronRunService($db);$status=new SynchronizationStatusService($db,$runs);
$repository=new ClientRepository($db);
foreach (['order','complaint'] as $kind) {
    [$collector]=collectorFixture($kind,[reportingPull([reportingItem($kind,'good')]),reportingAck(),reportingPull([]),reportingPull([]),reportingPull([])]);
    $class=$kind==='order' ? App\Services\Client\Order\OrderCollectorService::class : App\Services\Client\Complaint\ComplaintCollectorService::class;
    (new ReflectionProperty($class,'clientRepository'))->setValue($collector,$repository);
    $job=$kind==='order' ? 'orders_import' : 'complaints_import';
    $run=$runs->track($job,fn()=>$collector->runCollector(),['source'=>'manual']);
    checkCollector($run['status']==='partial_success' && $run['result']['imported']===1 && $run['result']['ack_done']===1 && $run['result']['clients_succeeded']===4,'A bad fifth shop cannot undo a successful import/ACK.');
    $latest=$status->latest($job)['latest'];
    checkCollector($latest['diagnostics']===[['phase'=>'configuration','code'=>'INVALID_CREDENTIALS_JSON','client_id'=>5,'client_name'=>'Sklep 5']],'History identifies the failed shop and configuration stage.');
    $repository->update(5,['active'=>0]);
    checkCollector(count($repository->getFranchisee())===4 && (int)$db->query('SELECT COUNT(*) FROM customer')->fetchColumn()===5,'Deactivation excludes a closed shop without deleting its history record.');
    [$collector]=collectorFixture($kind,[reportingPull([]),reportingPull([]),reportingPull([]),reportingPull([])]);
    (new ReflectionProperty($class,'clientRepository'))->setValue($collector,$repository);
    $run=$runs->track($job,fn()=>$collector->runCollector());
    checkCollector($run['status']==='success' && count($collector->requests)===4 && $run['result']['clients_total']===4,'Inactive shop is not contacted by either collector.');
    $repository->update(5,['active'=>1]);
}
$first=reportingItem('complaint','bad');$second=reportingItem('complaint','known');
// The complaint number (CMP-…) is what people know; the uuid is only used when the number is missing.
$third=['complaint_uuid'=>'ae7b17f8-9aba-4dff-be35-1f11041400da'];
[$collector]=collectorFixture('complaint',[reportingPull([$first,$second,$third])]);
$run=$runs->track('complaints_import',fn()=>$collector->runCollector());
$record=$db->query('SELECT result_json FROM cron_runs ORDER BY id DESC LIMIT 1')->fetchColumn();
$stored=json_decode($record,true)['diagnostics'];
checkCollector(array_column($stored,'item_key')===['bad','known',$third['complaint_uuid']],'Failed imports persist which complaint failed before an ERP number exists.');
checkCollector(array_column($status->latest('complaints_import')['latest']['diagnostics'],'item_key')===array_column($stored,'item_key'),'Complaint numbers survive safe read-model validation.');
checkCollector(!str_contains($record,'secret-password'),'Diagnostics do not persist raw import exceptions.');
foreach (['',str_repeat('a',97),"bad\nkey",'<img src=x>', ['bad'], 12] as $key) {
    $filtered=CollectorRunReport::safeErrors([['phase'=>'import','code'=>'IMPORT_FAILED','item_key'=>$key]]);
    checkCollector(count($filtered)===1 && !isset($filtered[0]['item_key']),'Invalid identifiers are omitted without losing the diagnostic.');
}
$evil=['phase'=>'pull','code'=>'HTTP_ERROR','http_code'=>401,'client_id'=>5,
    'message'=>'private-password','url'=>'https://private-url','client_name'=>'private-secret','payload'=>['secret'=>'private-secret']];
$invalid=['phase'=>'private-secret','code'=>'private-password','client_id'=>5];
$run=$runs->track('orders_import',fn()=>['ok'=>false,'error_count'=>8,'errors'=>array_merge([$evil,$invalid],array_fill(0,10,$evil))]);
$row=$db->query('SELECT result_json FROM cron_runs ORDER BY id DESC LIMIT 1')->fetchColumn();
checkCollector(!str_contains($row,'private-') && count(json_decode($row,true)['diagnostics'])<=5,'Persistence rejects unapproved fields/codes and limits details.');
$latest=$status->latest('orders_import')['latest'];
checkCollector($latest['diagnostics'][0]['http_code']===401 && $latest['diagnostics'][0]['client_name']==='Sklep 5','HTTP diagnostics are readable without exposing credentials.');
$db->exec('DELETE FROM customer WHERE id=5');
checkCollector($status->latest('orders_import')['latest']['diagnostics'][0]['client_id']===5,'Deleted shop retains numeric identity in diagnostics.');
$q=$db->prepare('UPDATE cron_runs SET result_json=? WHERE id=?');
$q->execute([json_encode(['error_count'=>1,'diagnostics'=>[$invalid]]),$run['run_id']]);
checkCollector($status->latest('orders_import')['latest']['diagnostics']===[],'Read model revalidates stored diagnostic codes.');
$q->execute([json_encode(['error_count'=>1]),$run['run_id']]);
checkCollector($status->latest('orders_import')['available'] && $status->latest('orders_import')['latest']['diagnostics']===[],'Old counter-only history remains readable.');
echo "PASS: collector diagnostics, five-shop partial import, inactive filtering, bounded safe history and legacy fallback ($assertions checks)\n";
