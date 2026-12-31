<?php
/**
 * Décision d'une réclamation : ce que répond l'ERP quand quelque chose casse (C7 ; repris de ProductionApp,
 * complaint_queue_controller_test). Rien d'autre que nos textes et un numéro d'erreur ne sort ; « enregistré » reste dit
 * quand seule la boutique n'a pas été jointe.
 *
 *   php tests/complaint_decision_controller_test.php      (sans base ni réseau)
 */
declare(strict_types=1);
require __DIR__ . '/../public/vendor/autoload.php';
defined('ROOT') || define('ROOT', '');
if (!function_exists('user')) { function user($key) { return 1; } }

use App\Controllers\Web\Client\Complaint\ComplaintController;
use App\Exceptions\CustomException;
use App\Repositories\Complaint\ComplaintShopSyncRepository;
use App\Services\Client\Complaint\ComplaintCollectorService;
use App\Services\Client\Complaint\ComplaintService;
use Symfony\Component\HttpFoundation\Request;

$n = 0; $fail = 0;
$check = function (bool $ok, string $label) use (&$n, &$fail) { $n++; if (!$ok) $fail++; echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; };

$service = new class extends ComplaintService {
    public ?Throwable $throw = null; public int $calls = 0;
    public function __construct() {}
    public function update($id, $data) { $this->calls++; if ($this->throw) throw $this->throw; return true; }
    public function findComplaint(int $id): array { return ['id' => $id, 'acceptance_status' => 'ACCEPTED', 'accepted_quantity' => 5]; }
};
$collector = new class extends ComplaintCollectorService {
    public ?Throwable $throw = null;
    public function __construct() {}
    public function sendComplaintUpdate($id, ?float $shopQty = null): array { if ($this->throw) throw $this->throw; return ['sent' => true, 'skipped' => false, 'code' => 200, 'message' => '']; }
    public function sendExternalDecision(int $idCustomer, string $key, string $status, string $response, bool $product, ?string $compensation = null, ?float $qty = null, ?int $userId = null): array
    { if ($this->throw) throw $this->throw; return ['key' => $key, 'sent' => true, 'code' => 200, 'message' => '']; }
};
$sync = new class extends ComplaintShopSyncRepository {
    public array $records = [];
    public function __construct() {}
    public function record(int $idComplaint, bool $sent, ?int $httpCode, string $message, ?string $status, ?float $qty): void { $this->records[] = compact('idComplaint', 'sent', 'message', 'status'); }
};
// Réglage complaints.shop_queue à 0 : le vrai service de décision, sans file.
$delivery = new class extends App\Repositories\Complaint\ComplaintDeliveryRepository {
    public ?Throwable $throw = null; public bool $on = false;
    public function __construct() {}
    public function control(int $id, bool $lock = false): ?array { if ($this->throw) throw $this->throw; return null; }
    public function enabled(): bool { return $this->on; }
    public function lockComplaint(int $id): array { return ['id' => $id]; }
};
$decisions = new App\Services\Client\Complaint\ComplaintDecisionService($delivery, $service, $collector, $sync, (new ReflectionClass(App\Core\TransactionManager::class))->newInstanceWithoutConstructor());
$log = tempnam(sys_get_temp_dir(), 'decision-test-');
$ctl = new class($log) extends ComplaintController {
    public ?array $input = ['acceptance_status' => 'ACCEPTED'];
    public function __construct(private string $log) {}
    protected function getJson(Request $request): array { return $this->input; }
    protected function decisionDiagnosticLogPath(): string { return $this->log; }
};
foreach (['complaintService' => $service, 'complaintCollectorService' => $collector, 'shopSync' => $sync, 'decisions' => $decisions, 'delivery' => $delivery] as $p => $v) (new ReflectionProperty(ComplaintController::class, $p))->setValue($ctl, $v);
ini_set('error_log', $log . '.php'); // journal PHP à part, pour y chercher aussi un secret
$run = function (string $method = 'ajaxUpdateFranchiseComplaint') use ($ctl): array { $r = $ctl->$method(7); return [$r->getStatusCode(), json_decode($r->getContent(), true), $r->getContent()]; };

[$code, $b] = $run();
$check($code === 200 && $b['saved'] === true && $b['shop']['sent'] === true, 'saved and sent');

$service->throw = new CustomException('REPLACEMENT_CORRECTION_REQUIRES_REVIEW', 'errors', 409);
[$code, $b] = $run();
$check($code === 409 && $b['saved'] === false && str_contains($b['message'], 'Nie można jej cofnąć') && $b['description'] === $b['message'] && !isset($b['diagnostic_id']), 'refused correction : plain words, 409');
$service->throw = new CustomException('PALLET_ALREADY_FOUND', 'errors', 409);
$check(str_contains($run()[1]['message'], 'Sklep odnalazł paletę'), 'pallet already found : said');
$service->throw = new CustomException('INVALID_COMPLAINT_ACCEPTED_QUANTITY', 'errors', 400);
$check($run()[0] === 400, 'bad quantity : 400');
$check((string) file_get_contents($log) === '', 'an expected refusal is not logged as a failure');

$pdoFault = new PDOException('private SQL secret-password'); $pdoFault->errorInfo = ['42S22', 1054, 'private SQL secret-password'];
$service->throw = $pdoFault;
[$code, $b, $raw] = $run();
$line = (string) file_get_contents($log);
$check($code === 503 && $b['saved'] === false && preg_match('/^[a-f0-9]{16}$/D', $b['diagnostic_id']) === 1 && str_contains($b['message'], $b['diagnostic_id']), 'unexpected failure : 503 and an error number');
$check(str_contains($line, $b['diagnostic_id']) && str_contains($line, '"sqlstate":"42S22"') && str_contains($line, '"driver_code":1054') && str_contains($line, '"complaint_id":7'), 'same number in the log, with SQLSTATE and complaint');
$check(!str_contains($raw . $line . file_get_contents($log . '.php'), 'secret-password') && !str_contains($line, 'ACCEPTED'), 'no SQL text, no secret, no decision content anywhere');
$service->throw = new CustomException('UPDATE_FAILED', 'errors', 500);
[$code, $b] = $run();
$check($code === 503 && str_contains((string) file_get_contents($log), '"reason":"UPDATE_FAILED"'), 'internal code : in the log only');

// Enregistré, mais l'envoi casse chez nous : « saved » reste vrai et le renvoi est proposé.
$service->throw = null; $collector->throw = new RuntimeException('private secret-password');
[$code, $b, $raw] = $run();
$check($code === 200 && $b['saved'] === true && $b['shop']['sent'] === false && $b['shop']['skipped'] === false && str_contains($b['shop']['message'], 'numer błędu') && !str_contains($raw, 'secret-password'), 'saved, shop step broken : both said');
$check($sync->records[0]['idComplaint'] === 7 && $sync->records[0]['sent'] === false && $sync->records[0]['status'] === 'ACCEPTED', 'and kept on the complaint for « Wyślij ponownie »');
$ctl->input = [];
[$code, $b] = $run('ajaxResendFranchiseComplaint');
$check($code === 200 && $b['shop']['sent'] === false, 'resend : same protection');
$ctl->input = ['id_customer' => 3, 'keys' => ['CMP-3-AAAABBBBCCCCDDDD'], 'status' => 'REJECTED', 'response' => 'Test', 'type' => 'PRODUCT'];
[$code, $b, $raw] = $run('ajaxExternalDecision');
$check($code === 200 && $b['sent'] === 0 && str_contains($b['results'][0]['message'], 'numer błędu') && !str_contains($raw, 'secret-password'), 'decision by key : same protection');

$before = $service->calls;
$ctl->input = [];
$check($run()[0] === 400 && $service->calls === $before, 'empty body : 400, nothing saved');

// Journal impossible à écrire : la réponse part quand même.
$broken = new class('/dev/null/none') extends ComplaintController {
    public function __construct(private string $log) {}
    protected function getJson(Request $request): array { return json_decode('5', true); }
    protected function decisionDiagnosticLogPath(): string { return $this->log; }
};
foreach (['complaintService' => $service, 'complaintCollectorService' => $collector, 'shopSync' => $sync, 'decisions' => $decisions, 'delivery' => $delivery] as $p => $v) (new ReflectionProperty(ComplaintController::class, $p))->setValue($broken, $v);
$check($broken->ajaxUpdateFranchiseComplaint(7)->getStatusCode() === 400, 'body that is not an object : 400');
$service->throw = new RuntimeException('x');
$ok = new class('/dev/null/none') extends ComplaintController {
    public function __construct(private string $log) {}
    protected function getJson(Request $request): array { return ['acceptance_status' => 'ACCEPTED']; }
    protected function decisionDiagnosticLogPath(): string { return $this->log; }
};
foreach (['complaintService' => $service, 'complaintCollectorService' => $collector, 'shopSync' => $sync, 'decisions' => $decisions, 'delivery' => $delivery] as $p => $v) (new ReflectionProperty(ComplaintController::class, $p))->setValue($ok, $v);
$check($ok->ajaxUpdateFranchiseComplaint(7)->getStatusCode() === 503, 'log file unavailable : still answered');

// Réclamation dans la file durable (complaints.shop_queue) : l'envoi direct n'est jamais appelé.
$queue = new class extends App\Services\Client\Complaint\ComplaintDecisionService {
    public ?Throwable $throw = null;
    public array $resent = [];
    public function __construct() {}
    private function answer(): array { if ($this->throw) throw $this->throw; return ['sent' => false, 'skipped' => false, 'queued' => true, 'code' => null, 'message' => self::WAITING]; }
    public function save(int $id, array $input): ?array { return $this->answer(); }
    public function resend(int $id, ?float $shopQty): ?array { $this->resent[] = $shopQty; return $this->answer(); }
};
(new ReflectionProperty(ComplaintController::class, 'decisions'))->setValue($ctl, $queue);
$collector->throw = new RuntimeException('direct sending'); $service->throw = null;
$ctl->input = ['acceptance_status' => 'ACCEPTED'];
[$code, $b] = $run();
$check($code === 200 && $b['saved'] === true && $b['shop']['queued'] === true && $b['shop']['sent'] === false, 'queued decision : saved, said as waiting, no direct sending');
$ctl->input = ['shop_qty' => 1];
[$code, $b] = $run('ajaxResendFranchiseComplaint');
$check($code === 200 && $b['shop']['queued'] === true && $queue->resent === [1.0], 'resend of a queued complaint : goes through the queue, shop quantity kept');
$queue->throw = new CustomException('COMPLAINT_DELIVERY_PAUSED', 'errors', 409); $records = count($sync->records);
$ctl->input = ['acceptance_status' => 'ACCEPTED'];
[$code, $b] = $run();
$check($code === 409 && $b['saved'] === false && str_contains($b['message'], 'wstrzymana'), 'paused : decision refused in plain words');
[$code, $b] = $run('ajaxResendFranchiseComplaint');
$check($b['shop']['sent'] === false && str_contains($b['shop']['message'], 'wstrzymana') && count($sync->records) === $records, 'paused : resend refused, not written as a shop refusal');

// État relu par la liste : mêmes droits que la page.
$access = (new ReflectionClass(App\Services\Organization\PageAccessService::class))->newInstanceWithoutConstructor(); // final : son cache suffit
$right = fn(bool $admin) => (new ReflectionProperty($access, 'cache'))->setValue($access, [1 => ['admin' => $admin, 'ceo' => false, 'keys' => []]]);
$right(false);
(new ReflectionProperty(ComplaintController::class, 'access'))->setValue($ctl, $access);
$states = new class extends App\Repositories\Complaint\ComplaintDeliveryRepository { public array $asked = []; public function __construct() {} public function states(array $ids): array { $this->asked = $ids; return [7 => ['state' => 'pending', 'attempts' => 0]]; } };
(new ReflectionProperty(ComplaintController::class, 'delivery'))->setValue($ctl, $states);
$_GET['ids'] = implode(',', range(1, 300));
$check($ctl->ajaxDeliveryStates()->getStatusCode() === 403 && $states->asked === [], 'state of the queue : page right required');
$right(true); $r = $ctl->ajaxDeliveryStates();
$check(json_decode($r->getContent(), true)['states'][7]['state'] === 'pending' && count($states->asked) === 100 && str_contains((string) $r->headers->get('Cache-Control'), 'no-store'), 'state given by complaint, 100 at most, not cached');

@unlink($log); @unlink($log . '.php');
echo $fail ? "{$fail} FAIL\n" : "all ok ({$n})\n";
exit($fail ? 1 : 0);
