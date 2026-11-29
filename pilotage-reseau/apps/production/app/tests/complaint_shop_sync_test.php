<?php
/**
 * Decyzja reklamacji → sklep (29.11.2026) : l'envoi de la décision au panel des franchisés dit s'il est passé, garde la
 * réponse du panel (n_complaint_shop_sync) et peut repartir avec la quantité dans l'unité du panel.
 *
 * Le cas réel : CMP-3-02C3439662F45F26 (Soupe Potiron « 6 x 1 l », Gosselies, 23.11.2026) acceptée ici pour 6 pièces,
 * comptée 1 au panel ; l'ERP affichait « Reklamacja uznana », le panel restait « en vérification ».
 *
 *   php tests/complaint_shop_sync_test.php
 *
 * Sans base ni réseau : dépôts en mémoire, panel simulé (httpPostJson remplacé).
 */
declare(strict_types=1);

require_once __DIR__ . '/../App/Exceptions/CustomException.php';
require_once __DIR__ . '/../App/Core/Helpers/BaseRepository.php';
require_once __DIR__ . '/../App/Repositories/Client/ClientRepository.php';
require_once __DIR__ . '/../App/Repositories/Complaint/ComplaintRepository.php';
require_once __DIR__ . '/../App/Repositories/Complaint/ComplaintShopSyncRepository.php';
require_once __DIR__ . '/../App/Repositories/Client/Complaint/ComplaintAttachmentRepository.php';
require_once __DIR__ . '/../App/Services/Client/Complaint/ComplaintService.php';
require_once __DIR__ . '/../App/Services/Client/Complaint/ComplaintCollectorService.php';

use App\Repositories\Client\ClientRepository;
use App\Repositories\Complaint\ComplaintRepository;
use App\Repositories\Complaint\ComplaintShopSyncRepository;
use App\Services\Client\Complaint\ComplaintCollectorService;
use App\Services\Client\Complaint\ComplaintService;

$ok = 0; $ko = 0;
function check(bool $cond, string $name, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  {$name}\n"; }
    else { $ko++; echo "  KO  {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n"; }
}

final class MemComplaints extends ComplaintRepository
{
    public array $rows = [];
    public function __construct() {}
    public function first(array $where = [], array $whereNot = []): array
    {
        foreach ($this->rows as $r) {
            if (array_diff_assoc(array_map('strval', $where), array_map('strval', array_intersect_key($r, $where))) === [] && count(array_intersect_key($r, $where)) === count($where)) { return $r; }
        }
        return [];
    }
}
final class MemClients extends ClientRepository
{
    public array $rows = [];
    public function __construct() {}
    public function getFranchisee() { return array_values(array_filter($this->rows, fn($r) => !empty($r['franchise']))); }
    public function first(array $where = [], array $whereNot = []): array { return $this->rows[(int) ($where['id'] ?? 0)] ?? []; }
}
final class MemSync extends ComplaintShopSyncRepository
{
    public array $records = [];
    public function __construct() {}
    public function record(int $idComplaint, bool $sent, ?int $httpCode, string $message, ?string $status, ?float $qty): void
    {
        $this->records[] = compact('idComplaint', 'sent', 'httpCode', 'message', 'status', 'qty');
    }
}
/** Le panel simulé : rend la réponse préparée et garde ce qui lui a été envoyé. */
final class PanelStub extends ComplaintCollectorService
{
    public array $reply = [200, '{"ok":true}', null];
    public array $calls = [];
    /** Réponses par fin d'adresse (pull, ack…) ; sinon $reply. */
    public array $byUrl = [];
    protected function httpPostJson(string $url, string $rawJson, array $extraHeaders = []): array
    {
        $this->calls[] = ['url' => $url, 'body' => json_decode($rawJson, true), 'raw' => $rawJson, 'headers' => $extraHeaders];
        foreach ($this->byUrl as $end => $r) {
            if (str_ends_with($url, $end)) { return $r; }
        }
        return $this->reply;
    }
}

/** L'import de l'ERP simulé : une commande inconnue échoue comme insertFromCollector (ORDER_NOT_FOUND). */
final class ImportStub extends ComplaintService
{
    public function __construct(private MemComplaints $mem) {}
    public function insertFromCollector(array $data, array $attachments = [])
    {
        if (($data['order_key'] ?? '') === 'ORD-INCONNUE') { throw new App\Exceptions\CustomException('ORDER_NOT_FOUND', 'errors', 500); }
        if ($e = $this->mem->first(['complaint_key' => $data['complaint_key']])) { return $e['id']; }
        $id = max(array_keys($this->mem->rows)) + 1;
        $this->mem->rows[$id] = ['id' => $id, 'complaint_key' => $data['complaint_key'], 'complaint_uuid' => $data['complaint_uuid'], 'acceptance_status' => 'NEW'];
        return $id;
    }
}

$secret = str_repeat('ab', 32);
$complaints = new MemComplaints();
$complaints->rows = [
    61 => ['id' => 61, 'id_customer' => 3, 'complaint_key' => 'CMP-3-02C3439662F45F26', 'complaint_type' => 'PRODUCT', 'acceptance_status' => 'ACCEPTED',
        'compensation_method' => 'REPLACEMENT', 'product_quantity' => 6, 'accepted_quantity' => 6, 'production_response' => '', 'closed_on' => null],
    62 => ['id' => 62, 'id_customer' => 3, 'complaint_key' => 'CMP-3-NONPROD', 'complaint_type' => 'NON_PRODUCT', 'acceptance_status' => 'ACCEPTED',
        'compensation_method' => null, 'accepted_quantity' => null, 'production_response' => 'Merci, nous corrigeons.', 'closed_on' => null],
    63 => ['id' => 63, 'id_customer' => 9, 'complaint_key' => 'CMP-9-X', 'complaint_type' => 'PRODUCT', 'acceptance_status' => 'ACCEPTED',
        'compensation_method' => 'REFUND', 'accepted_quantity' => 2, 'production_response' => '', 'closed_on' => null],
    64 => ['id' => 64, 'id_customer' => 4, 'complaint_key' => 'CMP-4-Y', 'complaint_type' => 'PRODUCT', 'acceptance_status' => 'ACCEPTED',
        'compensation_method' => 'REFUND', 'accepted_quantity' => 2, 'production_response' => '', 'closed_on' => null],
];
$clients = new MemClients();
$clients->rows = [
    3 => ['id' => 3, 'company' => 'Max & Sandra SRL', 'franchise' => 1, 'franchisee_uid' => 'shop-3', 'credentials' => json_encode(['secret' => $secret, 'webhooks_base_url' => 'https://panel.example/api/v1'])],
    9 => ['id' => 9, 'franchisee_uid' => null, 'credentials' => null],              // client sans boutique
    4 => ['id' => 4, 'franchisee_uid' => 'shop-4', 'credentials' => json_encode(['secret' => 'court', 'webhooks_base_url' => 'https://panel.example/api/v1'])],
];
$sync = new MemSync();

$ref = new ReflectionClass(PanelStub::class);
$svc = $ref->newInstanceWithoutConstructor();
$parent = new ReflectionClass(ComplaintCollectorService::class);
foreach (['complaintRepository' => $complaints, 'clientRepository' => $clients, 'shopSync' => $sync] as $prop => $val) {
    $parent->getProperty($prop)->setValue($svc, $val);
}

echo "Le panel refuse : l'ERP le dit et le garde\n";
$svc->reply = [422, '{"message":"accepted_qty cannot exceed claimed quantity","errors":{"accepted_qty":["max 1"]}}', null];
$r = $svc->sendComplaintUpdate(61);
check($r['sent'] === false && $r['skipped'] === false, 'refus : pas envoyé', json_encode($r));
check($r['code'] === 422 && str_contains($r['message'], 'HTTP 422') && str_contains($r['message'], 'cannot exceed'), 'le message du panel est rendu', $r['message']);
check(str_contains($r['message'], 'max 1'), 'le détail des erreurs du panel aussi', $r['message']);
$last = end($sync->records);
check($last['idComplaint'] === 61 && $last['sent'] === false && $last['httpCode'] === 422 && $last['status'] === 'ACCEPTED' && $last['qty'] === 6.0, 'gardé sur la réclamation (n_complaint_shop_sync)', json_encode($last));
$call = end($svc->calls);
check($call['url'] === 'https://panel.example/api/v1/webhooks/material-suppliers/complaints/update', 'l’adresse du webhook du panel', $call['url']);
check($call['body']['accepted_qty'] === 6 && $call['body']['acceptance_status'] === 'ACCEPTED' && $call['body']['compensation_method'] === 'REPLACEMENT', 'la décision envoyée : 6 pièces de l’ERP', json_encode($call['body']));
check(in_array('X-Signature: ' . hash_hmac('sha256', $call['raw'], hex2bin($secret)), $call['headers'], true) && in_array('X-Shop-Uid: shop-3', $call['headers'], true), 'signée HMAC, boutique nommée');

echo "Le renvoi, dans l'unité du panel\n";
$svc->reply = [200, '{"status":"ok"}', null];
$r = $svc->sendComplaintUpdate(61, 1.0);
check($r['sent'] === true && $r['message'] === '', 'accepté par le panel', json_encode($r));
$call = end($svc->calls);
check($call['body']['accepted_qty'] === 1 && preg_match('/"accepted_qty":1[,}]/', $call['raw']) === 1, 'la quantité pour le panel : 1 (un carton), entière', json_encode($call['body']['accepted_qty']));
check($complaints->rows[61]['accepted_quantity'] === 6, 'la quantité de l’ERP ne change pas');
$last = end($sync->records);
check($last['sent'] === true && $last['httpCode'] === 200 && $last['qty'] === 1.0, 'le succès remplace l’échec', json_encode($last));

echo "Les autres cas\n";
$n = count($svc->calls); $m = count($sync->records);
$r = $svc->sendComplaintUpdate(63);
check($r['skipped'] === true && $r['sent'] === false && count($svc->calls) === $n && count($sync->records) === $m, 'client sans boutique : rien à envoyer, rien de gardé', json_encode($r));
$r = $svc->sendComplaintUpdate(64);
check($r['sent'] === false && !$r['skipped'] && str_contains($r['message'], 'secret') && count($svc->calls) === $n, 'clé de boutique invalide : échec dit, aucun appel', json_encode($r));
check(end($sync->records)['idComplaint'] === 64 && end($sync->records)['sent'] === false, 'et gardé');
$r = $svc->sendComplaintUpdate(62);
$call = end($svc->calls);
check($r['sent'] === true && !array_key_exists('accepted_qty', $call['body']) && !array_key_exists('compensation_method', $call['body']), 'réclamation sans produit : ni quantité ni compensation', json_encode($call['body']));
$svc->reply = [0, '', 'Could not resolve host: panel.example'];
$r = $svc->sendComplaintUpdate(61);
check($r['sent'] === false && $r['code'] === null && str_contains($r['message'], 'brak połączenia'), 'panel injoignable : dit comme tel', json_encode($r));
$svc->reply = [500, '<html><body><h1>Server Error</h1></body></html>', null];
$r = $svc->sendComplaintUpdate(61);
check($r['message'] === 'HTTP 500: Server Error', 'une page d’erreur HTML : son texte seulement', $r['message']);
check(ComplaintCollectorService::panelMessage('') === 'sklep nie podał powodu', 'un corps vide : « sklep nie podał powodu »');
check(ComplaintCollectorService::panelMessage('{"error":{"message":"Invalid signature"}}') === 'Invalid signature', 'error.message du panel');

echo "« Pobierz nowe » : le rapport\n";
$parent->getProperty('complaintService')->setValue($svc, new ImportStub($complaints));
$svc->calls = [];
$svc->byUrl = [
    '/complaints/pull' => [200, json_encode(['items' => [
        ['complaint_uuid' => 'u-60', 'payload' => ['complaint_key' => 'CMP-3-5C8897DBD356F500', 'complaint_type' => 'PRODUCT', 'order_key' => 'ORD-3-136B63C4AF6322C1', 'supplier_sku' => '1003985', 'product_quantity' => 6]],
        ['complaint_uuid' => 'u-61', 'payload' => ['complaint_key' => 'CMP-3-02C3439662F45F26', 'complaint_type' => 'PRODUCT', 'order_key' => 'ORD-3-136B63C4AF6322C1']],
        ['complaint_uuid' => 'u-49', 'payload' => ['complaint_key' => 'CMP-3-4E6379CA342BBDBF', 'complaint_type' => 'PRODUCT', 'order_key' => 'ORD-INCONNUE']],
        ['complaint_uuid' => 'u-x'],
    ]]), null],
    '/complaints/ack' => [500, 'oops', null],
];
$R = $svc->runManualCollector();
check($R['shops'] === 1 && $R['pulled'] === 4, 'un magasin interrogé, 4 réclamations rendues par le panel', json_encode($R));
check($R['new'] === ['CMP-3-5C8897DBD356F500'], 'la nouvelle entre dans l’ERP', json_encode($R['new']));
check($R['known'] === ['CMP-3-02C3439662F45F26'], 'celle déjà dans l’ERP est reconnue', json_encode($R['known']));
check(count($R['failed']) === 2 && $R['failed'][0] === ['key' => 'CMP-3-4E6379CA342BBDBF', 'reason' => 'ORDER_NOT_FOUND']
    && $R['failed'][1] === ['key' => 'u-x', 'reason' => 'INVALID_ROW'], 'les échecs, avec leur raison', json_encode($R['failed']));
$ack = array_values(array_filter($svc->calls, fn($c) => str_ends_with($c['url'], '/ack')))[0]['body'] ?? [];
check(($ack['complaint_uids'] ?? null) === ['u-60', 'u-61'], 'seules les importées sont acquittées au panel', json_encode($ack));
check(count($R['errors']) === 1 && str_contains($R['errors'][0], 'Max & Sandra SRL') && str_contains($R['errors'][0], 'ACK'), 'l’acquittement refusé est dit', json_encode($R['errors']));
$T = ComplaintCollectorService::reportText($R);
check(str_contains($T, 'Ze sklepów : 4') && str_contains($T, 'Nowe w ERP (1)') && str_contains($T, 'Już były w ERP (1)')
    && str_contains($T, 'CMP-3-4E6379CA342BBDBF — zamówienie sklepu nie istnieje w ERP (ORDER_NOT_FOUND)'), 'le texte du rapport', $T);
$svc->byUrl = ['/complaints/pull' => [200, '{"items":[]}', null]];
$R = $svc->runManualCollector();
check($R['pulled'] === 0 && str_contains(ComplaintCollectorService::reportText($R), 'Sklepy nie mają reklamacji do pobrania'), 'rien à prendre : dit comme tel', ComplaintCollectorService::reportText($R));
$svc->byUrl = ['/complaints/pull' => [401, '{"message":"Invalid signature"}', null]];
$R = $svc->runManualCollector();
check(count($R['errors']) === 1 && str_contains($R['errors'][0], 'HTTP 401: Invalid signature'), 'la récupération refusée par le panel est dite', json_encode($R['errors']));

echo "\n" . ($ko ? "{$ko} échec(s), {$ok} réussi(s)\n" : "tout passe ({$ok})\n");
exit($ko ? 1 : 0);
