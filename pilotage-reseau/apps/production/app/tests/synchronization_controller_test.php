<?php
declare(strict_types=1);
require __DIR__.'/../public/vendor/autoload.php';
require_once __DIR__.'/../App/Core/functions.php';
require __DIR__.'/support/synchronization_history_fixture.php';
use App\Controllers\Web\Client\Order\OrderController;
use App\Controllers\Web\Client\Complaint\ComplaintController;
use App\Services\Cron\CronRunService;
use App\Services\Cron\SynchronizationStatusService;
use App\Services\Client\CollectorSynchronizationService;
use App\Services\Client\Order\OrderCollectorService;
use App\Services\Client\Complaint\ComplaintCollectorService;
use App\Core\Web\PageAccess;
use App\Repositories\Organization\PageAccessRepository;
use App\Services\Organization\PageAccessService;
$checks=0;
function syncControllerCheck(bool $ok,string $message): void {global $checks;$checks++;if(!$ok)throw new RuntimeException($message);}
$db=new SynchronizationHistoryPdo();$runs=new CronRunService($db);$view=new SynchronizationStatusService($db,$runs);
$orders=new class extends OrderCollectorService {
    public int $calls=0;public array $report=['ok'=>true,'clients_total'=>1,'received'=>0,'clients_succeeded'=>1];
    public function __construct() {}
    public function runCollector(int $limit=50): array {$this->calls++;return $this->report;}
    public function lastReport(): array {return ['shops'=>1,'not_configured'=>0,'unreachable'=>0,'answered'=>1,'imported'=>$this->report['imported'] ?? 0,'failed'=>0,'failures'=>[],'errors'=>[]];}
};
$complaints=new class extends ComplaintCollectorService {
    public int $calls=0;
    public function __construct() {}
    public function runCollector(int $limit=50): array {$this->calls++;return ['ok'=>false,'clients_total'=>1,'error_count'=>1];}
    public function lastReport(): array {return ['shops'=>1,'pulled'=>0,'new'=>[],'known'=>[],'failed'=>[],'errors'=>['Sklep : brak odpowiedzi']];}
};
// Account 17 sees the orders list only, 18 the complaints list only (rights set by the administrator on « Uprawnienia stanowisk »).
$access=new PageAccessService((new ReflectionClass(PageAccessRepository::class))->newInstanceWithoutConstructor());
(new ReflectionProperty(PageAccessService::class,'cache'))->setValue($access,[
    17=>['admin'=>false,'ceo'=>false,'keys'=>[PageAccess::keyFor('/client-orders')=>true]],
    18=>['admin'=>false,'ceo'=>false,'keys'=>[PageAccess::keyFor('/franchise-complaints')=>true]]]);
$sync=new CollectorSynchronizationService($runs,$orders,$complaints);
$controllers=[];
foreach([OrderController::class,ComplaintController::class] as $class){
    $controller=(new ReflectionClass($class))->newInstanceWithoutConstructor();
    foreach(['synchronization'=>$sync,'syncStatus'=>$view,'access'=>$access] as $property=>$value){(new ReflectionProperty($class,$property))->setValue($controller,$value);}
    $controllers[]=$controller;
}
[$order,$complaint]=$controllers;
$as=static function(?int $id): void {$_SESSION=$id===null ? [] : ['USER'=>['id'=>$id]];};
$as(null);
foreach($controllers as $controller){syncControllerCheck($controller->ajaxSynchronizationStatus()->getStatusCode()===403,'Nobody reads the history without a session (App also answers 401 to every /ajax call).');}
$as(17);
$response=$order->ajaxGetOrdersFromFranchise();$body=json_decode($response->getContent(),true);
syncControllerCheck($response->getStatusCode()===200 && $orders->calls===1 && $body['report']['shops']===1 && str_contains($body['message'],'Sklepy : 1'),'The button keeps its own report of the pass.');
$response=$complaint->ajaxGetComplaintsFromFranchise();$body=json_decode($response->getContent(),true);
syncControllerCheck($complaints->calls===1 && str_contains($body['message'],'Sklep : brak odpowiedzi'),'The complaint button tells the shop in error.');
$response=$order->ajaxSynchronizationStatus();$body=json_decode($response->getContent(),true);
syncControllerCheck($body['latest']['status']==='success' && $body['latest']['source']==='manual' && str_contains((string)$response->headers->get('Cache-Control'),'no-store'),'Order status is not overwritten by the complaint failure.');
syncControllerCheck($complaint->ajaxSynchronizationStatus()->getStatusCode()===403,'An account without the complaints page does not read its history.');
$as(18);
syncControllerCheck($order->ajaxSynchronizationStatus()->getStatusCode()===403,'An account without the orders page does not read its history.');
$body=json_decode($complaint->ajaxSynchronizationStatus()->getContent(),true);
syncControllerCheck($body['latest']['status']==='failed' && $body['last_success']===null,'Complaint failure cannot appear successful.');
$as(17);
$orders->report=['ok'=>false,'clients_total'=>1,'received'=>2,'imported'=>1,'import_failed'=>1,'error_count'=>1];
$order->ajaxGetOrdersFromFranchise();
$body=json_decode($order->ajaxSynchronizationStatus()->getContent(),true);
syncControllerCheck($body['last_success']['status']==='success' && $body['latest']['status']==='partial_success','Both attempt and last full success reach the UI.');
$q=$db->query("SELECT context_json FROM cron_runs WHERE job_name='orders_import' LIMIT 1");
syncControllerCheck(json_decode($q->fetchColumn(),true)['user_id']===17,'Manual actor is attributed without exposing user data in status.');
// The automatic pass is running: the button says so and imports nothing.
foreach([['orders_import',$order,'ajaxGetOrdersFromFranchise',$orders],['complaints_import',$complaint,'ajaxGetComplaintsFromFranchise',$complaints]] as [$job,$controller,$method,$collector]){
    $db->locks[$runs->syncLock($job,'global')]=true;$calls=$collector->calls;
    $response=$controller->$method();
    syncControllerCheck($response->getStatusCode()===409 && json_decode($response->getContent(),true)['busy']===true && $collector->calls===$calls,"$job: a click during the automatic pass does not import twice.");
    $db->locks=[];
}
require_once __DIR__.'/../public/vendor/nikic/fast-route/src/functions.php';
foreach([['OrderRoutes.php','/ajax/client-orders/synchronization-status'],['ComplaintRoutes.php','/ajax/franchise-complaints/synchronization-status']] as [$file,$path]){
    $dispatcher=FastRoute\simpleDispatcher(require __DIR__.'/../App/Core/Routes/Client/'.$file);
    syncControllerCheck($dispatcher->dispatch('GET',$path)[0]===FastRoute\Dispatcher::FOUND,'Read-only status route registered.');
}
$db->exec('ALTER TABLE cron_runs RENAME TO cron_runs_old');
$calls=$orders->calls;$response=$order->ajaxGetOrdersFromFranchise();
syncControllerCheck($response->getStatusCode()===200 && $orders->calls===$calls+1,'A missing migration does not stop orders from coming in.');
syncControllerCheck(json_decode($order->ajaxSynchronizationStatus()->getContent(),true)['available']===false,'Without the history the page says it cannot be read.');
echo "PASS: synchronization controller auth, manual actions, separate status, partial results and routing ($checks checks)\n";
