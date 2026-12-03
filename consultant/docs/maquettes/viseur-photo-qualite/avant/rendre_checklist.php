<?php
/** Rend la vraie vue checklist de l'app Cuisine (lecture seule, aucune API appelée) avec une checklist de contrôle qualité. */
$root = getenv('KITCHEN') ?: '/home/user/TFB-Kitchen';
require $root.'/vendor/autoload.php';
$_SERVER['SERVER_NAME']='localhost';$_SERVER['REQUEST_METHOD']='GET';$_GET['url']='checklists';
foreach(['JWT_SECRET','JWT_ISSUER','JWT_ACCESS_TOKEN_EXPIRY','JWT_REFRESH_TOKEN_EXPIRY','DEFAULT_COUNTRY','CURRENCY','CURRENCY_SYMBOL','APP_NAME','APP_DESC'] as $key)$_ENV[$key]='';
require $root.'/config/app.php';require $root.'/src/core/Support/functions.php';
use App\Kitchen\core\Support\{GlobalRegistry,DeviceMode,ShopClock};
GlobalRegistry::set('user',['shop_id'=>3,'device_id'=>7]);DeviceMode::rules()->applyConfig(null);ShopClock::remember(3,'2026-12-03');
$container=require $root.'/src/core/Container/Container.php';$controller=$container->get(\App\Kitchen\app\Http\Controllers\Controller::class);
$t=fn($id,$n,$st,$h)=>['task_id'=>$id,'name'=>$n,'status'=>$st,'is_mandatory'=>1,'requires_photo'=>1,'execution_time'=>$h,'completed_at'=>$st==='DONE'?'2026-12-03 07:02:00':null,'completed_by'=>$st==='DONE'?'Obchette S.':null,'note'=>''];
$tasks=[$t(1206,'Photo du comptoir - Pains & Boulangerie','DONE','07:00:00'),$t(1207,'Photo du comptoir - Viennoiseries','PENDING','07:00:00'),$t(1209,'Photo du comptoir - Tartes','PENDING','07:00:00'),$t(1210,'Photo du comptoir - Traiteur','PENDING','07:00:00')];
GlobalRegistry::set('lang_code','fr');
$nom='1.1.02 · Photos des comptoirs';
$data=['selected_date'=>'2026-12-03','selected_checklist_id'=>43,'checklists'=>[['id'=>43,'name'=>$nom,'tasks_done'=>1,'tasks_total'=>4,'execution_time'=>'07:00:00']],'progress'=>['checklist'=>['id'=>43,'name'=>$nom],'tasks'=>$tasks,'summary'=>['total'=>4,'done'=>1,'not_done'=>3]],'today'=>'2026-12-03','employees'=>[['id'=>7,'name'=>'Obchette S.','initials'=>'OS','on_schedule'=>true]],'roster_mode'=>'scheduled','missing_api'=>null,'auto_focus'=>false,'focused_name'=>$nom,'shift'=>['name'=>'Obchette S.','initials'=>'OS','remaining'=>3600],'employee_mode'=>true,'employee_no_tasks'=>false,'shift_entry_required'=>false];
ob_start();$controller->view('checklist/index',$data);echo ob_get_clean();
