<?php
declare(strict_types=1);
// Prix d'un client modifiés dans l'ERP : la file d'envoi des tarifs est retirée, les modifications et exports restent. Sans base.
//   php tests/retired_pricelist_test.php
require __DIR__.'/../public/vendor/autoload.php';

use App\Repositories\Product\Price\FinalProductCustomerPriceRepository;
use App\Repositories\Client\ClientRepository;
use App\Services\Finances\ClientProductPriceService;
use App\Core\TransactionManager;

$checks=0;
function retiredPriceCheck(bool $ok,string $message): void { global $checks; $checks++; if (!$ok) { throw new RuntimeException($message); } }
$prices=new class extends FinalProductCustomerPriceRepository {
    public array $rows=[];
    public bool $fail=false;
    public function __construct() {}
    public function first(array $where=[],array $whereNot=[]): array { return $this->rows[$where['id_customer'].'|'.$where['id_final_product']]??[]; }
    public function insert(array $data): int|bool {
        if ($this->fail) { throw new RuntimeException('storage failed'); }
        $this->rows[$data['id_customer'].'|'.$data['id_final_product']]=$data; return 9;
    }
    public function updatePrice($idClient,$idProduct,$price) { $this->rows["$idClient|$idProduct"]['price']=$price; return true; }
    public function updateAvailable($idClient,$idProduct,$available) { $this->rows["$idClient|$idProduct"]['available']=$available; return true; }
    public function standardPrice(int $productId): ?float { return 21.4; }
    public function selectProductPriceArrByCustomer($idClient) { return [
        ['id'=>5,'name'=>'Produkt','price'=>'12.50','pieces_per_carton'=>6,'is_available'=>1],
        ['id'=>6,'name'=>'Ukryty','price'=>'99','pieces_per_carton'=>1,'is_available'=>0],
        ['id'=>7,'name'=>'Bez ceny','price'=>'0','pieces_per_carton'=>1,'is_available'=>1],
    ]; }
};
$clients=new class extends ClientRepository {
    public function __construct() {}
    public function first(array $where=[],array $whereNot=[]): array {
        return ['id'=>$where['id'],'company'=>'Test','franchisee_uid'=>'shop','default_currency'=>'EUR',
            'franchise_network_id'=>null];
    }
};
// Isolated PDO adapter verifies transaction orchestration without a database driver.
$db=new class extends PDO {
    public int $commits=0;
    public int $rollbacks=0;
    private bool $active=false;
    public function __construct() {}
    public function beginTransaction(): bool { $this->active=true; return true; }
    public function commit(): bool { $this->active=false; $this->commits++; return true; }
    public function rollBack(): bool { $this->active=false; $this->rollbacks++; return true; }
    public function inTransaction(): bool { return $this->active; }
};
$container=new DI\Container([FinalProductCustomerPriceRepository::class=>$prices,
    ClientRepository::class=>$clients,TransactionManager::class=>new TransactionManager($db)]);
$service=$container->get(ClientProductPriceService::class);
$input=['id_customer'=>11,'id_final_product'=>5,'price'=>'12.50'];
retiredPriceCheck($service->updateForClient(11,5,$input)===9,'Creating a local price must still work without a sync repository');
retiredPriceCheck($prices->rows['11|5']['available']===0,'New price keeps availability default');
$input['price']='15.25'; $service->updateForClient(11,5,$input);
retiredPriceCheck($prices->rows['11|5']['price']==='15.25','Existing price must still update');
$service->updateAvailable(11,5,['available'=>1]);
retiredPriceCheck($prices->rows['11|5']['available']===1,'Existing availability must still update');
$service->updateAvailable(11,8,['available'=>1]);
retiredPriceCheck($prices->rows['11|8']['price']==='21.40' && $prices->rows['11|8']['available']===1,'New availability stores the standard price, never 0');
retiredPriceCheck(!$db->inTransaction() && $db->commits===4,'Successful edits commit their transactions');
$prices->fail=true;
try { $service->updateForClient(11,9,['id_customer'=>11,'id_final_product'=>9,'price'=>1]); throw new LogicException('Failure was swallowed'); }
catch (RuntimeException $e) { retiredPriceCheck($e->getMessage()==='storage failed' && !$db->inTransaction() && $db->rollbacks===1,'Storage failure propagates and transaction rolls back'); }
$json=$service->getByClientAndProductJSON(11);
retiredPriceCheck($json['client']['franchisee_uid']==='shop' && $json['meta']['currency']==='EUR','JSON preserves client and currency');
retiredPriceCheck(count($json['products'])===1 && $json['products'][0]['net_price']===12.5 && $json['products'][0]['sku']===5,'JSON keeps prices and filters unavailable/zero-priced products');
$csv=$service->getByClientAndProductCSV(11);
retiredPriceCheck(str_contains($csv['file_string'],'12.50') && !str_contains($csv['file_string'],'Ukryty') && !str_contains($csv['file_string'],'Bez ceny'),'CSV keeps prices and filtering');
$pipes=[];
$process=proc_open([PHP_BINARY,'-n',__DIR__.'/../Bin/pricelist_sync.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
retiredPriceCheck(proc_close($process)===0 && $err==='' && str_contains($out,'PRICELIST_SYNC_RETIRED'),'Old cron entry exits cleanly without PDO/cURL/autoload');
// Notre kreator cen publie toujours vers les boutiques : le client d'envoi doit rester.
retiredPriceCheck(class_exists(App\Services\Finances\PricelistPusher::class) && !class_exists('App\Services\Finances\PricelistSyncService'),'Price wizard keeps its pusher, queue worker is gone');
echo "PASS: retired price sync CLI, local price/availability edits, DI and CSV/JSON exports ($checks assertions)\n";
