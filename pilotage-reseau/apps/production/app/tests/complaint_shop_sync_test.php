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
require_once __DIR__ . '/../App/Repositories/Complaint/ComplaintDeliveryRepository.php';
require_once __DIR__ . '/../App/Repositories/Client/Complaint/ComplaintAttachmentRepository.php';
require_once __DIR__ . '/../App/Services/Client/Complaint/ComplaintService.php';
require_once __DIR__ . '/../App/Services/Client/Complaint/ComplaintUpdateMessage.php';
require_once __DIR__ . '/../App/Repositories/Workshop/WorkshopRepository.php';
require_once __DIR__ . '/../App/Repositories/Client/Order/OrderCollectIssueRepository.php';
require_once __DIR__ . '/../App/Services/Client/CollectorRunReport.php';
require_once __DIR__ . '/../App/Services/Client/CollectorRetryBatch.php';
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
    /** Suite prévue par réclamation (attempts, decided_qty, next_try_at en minutes ou null). */
    public array $plans = [];
    public function plan(int $idComplaint, int $attempt, ?int $decidedQty, bool $retry): void
    {
        $this->plans[$idComplaint] = ['attempts' => $attempt, 'decided_qty' => $decidedQty, 'wait' => $retry ? (self::RETRY_MINUTES[$attempt - 1] ?? null) : null];
    }
    public function dueRetries(int $limit = 10): array
    {
        $out = [];
        foreach ($this->plans as $id => $p) {
            $last = array_values(array_filter($this->records, fn($r) => $r['idComplaint'] === $id));
            $last = end($last);
            if ($p['wait'] !== null) $out[] = ['id_complaint' => $id, 'sent_status' => $last['status'], 'sent_qty' => $last['qty'], 'decided_qty' => $p['decided_qty'], 'attempts' => $p['attempts']];
        }
        return $out;
    }
    public function stopRetry(int $idComplaint): void { $this->plans[$idComplaint]['wait'] = null; }
    public array $external = [];
    public function recordExternal(array $row): void { $this->external[] = $row; }
    public bool $strict = false;
    public function strictContract(): bool { return $this->strict; }
}
/** Le panel simulé : rend la réponse préparée et garde ce qui lui a été envoyé. */
/** Stan wysyłek (n_order_collect_issue) en mémoire ; $broken : table absente, l'import continue. */
final class MemIssuesPdo extends PDO
{
    public array $open = [];
    public array $closed = [];
    public bool $broken = false;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->broken) { throw new PDOException('n_order_collect_issue missing'); }
        return new class($this, $query) extends PDOStatement {
            public function __construct(private MemIssuesPdo $o, private string $sql) {}
            public function execute(?array $params = null): bool
            {
                if (str_starts_with($this->sql, 'INSERT')) { $this->o->open[] = [$params[2], $params[3], $params[6]]; }
                else { $this->o->closed[] = [$params[1], $params[2] ?? null]; }
                return true;
            }
        };
    }
}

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
$delivery = new class extends App\Repositories\Complaint\ComplaintDeliveryRepository { // aucune réclamation dans la file durable
    public function __construct() {}
    public function control(int $id, bool $lock = false): ?array { return null; }
};
foreach (['complaintRepository' => $complaints, 'clientRepository' => $clients, 'shopSync' => $sync, 'delivery' => $delivery,
    'issues' => new App\Repositories\Client\Order\OrderCollectIssueRepository($issuesPdo = new MemIssuesPdo())] as $prop => $val) {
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

echo "Panne passagère : la décision repart toute seule\n";
$sync->plans = [];
$svc->reply = [422, '{"message":"refusé"}', null];
$svc->sendComplaintUpdate(61, 1.0);
check($sync->plans[61]['wait'] === null, 'un refus de la boutique (422) : pas de nouvel essai automatique', json_encode($sync->plans[61]));
$svc->reply = [503, '', null];
$svc->sendComplaintUpdate(61, 1.0);
check($sync->plans[61] === ['attempts' => 1, 'decided_qty' => 6, 'wait' => 15], 'HTTP 503 : nouvel essai dans 15 minutes', json_encode($sync->plans[61]));
$r = $svc->retryFailed();
check($r === ['sent' => 0, 'failed' => 1, 'stopped' => 0] && $sync->plans[61]['wait'] === 60, 'toujours en panne : l’attente s’allonge', json_encode([$r, $sync->plans[61]]));
$svc->reply = [200, '{"status":"ok"}', null];
$r = $svc->retryFailed();
check($r['sent'] === 1 && end($svc->calls)['body']['accepted_qty'] === 1 && $sync->plans[61]['wait'] === null, 'la boutique répond : décision envoyée, avec la quantité du premier envoi', json_encode($r));
$n = count($svc->calls);
check($svc->retryFailed() === ['sent' => 0, 'failed' => 0, 'stopped' => 0] && count($svc->calls) === $n, 'puis plus rien');
$svc->reply = [503, '', null];
$svc->sendComplaintUpdate(61, 1.0);
$complaints->rows[61]['accepted_quantity'] = 4;
$n = count($svc->calls);
check($svc->retryFailed()['stopped'] === 1 && count($svc->calls) === $n && $sync->plans[61]['wait'] === null, 'la quantité acceptée a changé : rien ne part tout seul');
$complaints->rows[61]['accepted_quantity'] = 6;
$svc->sendComplaintUpdate(64, 2.0);
check($sync->plans[64]['wait'] === 15 && end($sync->records)['qty'] === 2.0, 'accès de la boutique incomplet : réessayé, la quantité saisie est gardée', json_encode($sync->plans[64]));
$svc->reply = [503, '', null];
for ($i = 0; $i < 20 && $svc->retryFailed()['failed']; $i++);
check($sync->plans[64]['wait'] === null && $sync->plans[64]['attempts'] === 7, 'arrêt après sept essais, la ligne reste en erreur', json_encode($sync->plans[64]));

echo "Le message contrôlé (ComplaintUpdateMessage), forme d'aujourd'hui par défaut\n";
$svc->reply = [200, '{"message":"zapisano"}', null];
$r = $svc->sendComplaintUpdate(61);
$b = end($svc->calls)['body'];
check($r['sent'] === true && $b['secret'] === $secret && !array_intersect(['update_contract', 'complaint_type', 'shop_uid'], array_keys($b)), 'par défaut : mêmes champs qu’avant, tout 2xx vaut succès', json_encode(array_keys($b)));
$complaints->rows[65] = ['id' => 65, 'compensation_method' => 'CREDIT', 'accepted_quantity' => '2.000'] + $complaints->rows[61];
$svc->sendComplaintUpdate(65);
$b = end($svc->calls)['body'];
check($b['compensation_method'] === 'CREDIT_NOTE' && $b['accepted_qty'] === 2, '« Kredyt na konto » : CREDIT_NOTE, le mot du panel', json_encode($b['compensation_method']));
$complaints->rows[66] = ['id' => 66, 'acceptance_status' => 'REJECTED', 'compensation_method' => '', 'closed_on' => '2026-11-24 10:00:00'] + $complaints->rows[61];
$svc->sendComplaintUpdate(66);
$b = end($svc->calls)['body'];
check($b['accepted_qty'] === 0 && $b['compensation_method'] === null && $b['closed_on'] === '2026-11-24 10:00:00', 'refus : 0 accepté, même si la réclamation portait 6', json_encode($b['accepted_qty']));
$complaints->rows[67] = ['id' => 67, 'acceptance_status' => 'IN_REVIEW', 'compensation_method' => null, 'accepted_quantity' => null] + $complaints->rows[61];
check($svc->sendComplaintUpdate(67)['sent'] === true && end($svc->calls)['body']['accepted_qty'] === 0, '« en vérification » sans quantité : 0, comme avant');
$complaints->rows[68] = ['id' => 68, 'accepted_quantity' => 9] + $complaints->rows[61];
$n = count($svc->calls);
$r = $svc->sendComplaintUpdate(68);
check($r['sent'] === false && !$r['skipped'] && str_contains($r['message'], 'większa niż zgłoszona') && count($svc->calls) === $n && end($sync->records)['idComplaint'] === 68, 'plus que signalé : pas envoyé, dit et gardé', json_encode($r));
$svc->reply = [422, '{"message":"bad body","received":{"secret":"' . $secret . '"}} ' . $secret, null];
check(!str_contains($svc->sendComplaintUpdate(61)['message'], $secret), 'la clé renvoyée par la boutique n’est jamais affichée');

echo "Réglage complaints.shop_strict à 1\n";
$sync->strict = true;
$svc->reply = [200, '{"message":"zapisano"}', null];
$r = $svc->sendComplaintUpdate(61);
$b = end($svc->calls)['body'];
check(!str_contains(end($svc->calls)['raw'], $secret) && $b['update_contract'] === 2 && $b['shop_uid'] === 'shop-3', 'clé de la boutique hors du corps, contrat 2', json_encode(array_keys($b)));
check(in_array('X-Signature: ' . hash_hmac('sha256', end($svc->calls)['raw'], hex2bin($secret)), end($svc->calls)['headers'], true), 'toujours signé');
check($r['sent'] === false && str_contains($r['message'], 'nie potwierdził'), 'un 200 sans confirmation n’est pas un succès', json_encode($r));
foreach (['{"ok":true,"updated":true}' => true, '{"ok":true,"updated":0}' => true, '{"ok":true}' => false, '{"ok":false,"updated":true}' => false, '<html>ok</html>' => false] as $reply => $want) {
    $svc->reply = [200, $reply, null];
    check($svc->sendComplaintUpdate(61)['sent'] === $want, 'réponse ' . $reply . ($want ? ' : confirmé' : ' : pas confirmé'));
}
$sync->strict = false;

// Contrôles du message (portés de complaint_update_contract_test).
$whole = ['update_contract' => 2, 'complaint_type' => 'PRODUCT', 'complaint_key' => 'CMP-1', 'franchisee_uid' => 'shop-3', 'acceptance_status' => 'ACCEPTED', 'production_response' => '', 'closed_on' => null, 'compensation_method' => null, 'accepted_qty' => 1];
$codeOf = function (array $p): string { try { App\Services\Client\Complaint\ComplaintUpdateMessage::fromPayload($p); return ''; } catch (DomainException $e) { return $e->getMessage(); } };
check($codeOf($whole) === '', 'message complet : accepté');
foreach (['complaint_type', 'complaint_key', 'franchisee_uid', 'acceptance_status', 'production_response', 'closed_on'] as $f) {
    check($codeOf(array_diff_key($whole, [$f => 1])) === 'INVALID_COMPLAINT_UPDATE', "sans {$f} : refusé");
}
foreach ([['closed_on' => '2026-02-30 10:00:00'], ['closed_on' => '0000-00-00 00:00:00'], ['complaint_key' => "CMP\n1"], ['acceptance_status' => 'DONE']] as $bad) {
    check($codeOf($bad + $whole) === 'INVALID_COMPLAINT_UPDATE', 'refusé : ' . json_encode($bad));
}
foreach ([['accepted_qty' => -1], ['accepted_qty' => 'abc'], ['accepted_qty' => null], ['acceptance_status' => 'REJECTED']] as $bad) {
    check($codeOf($bad + $whole) === 'INVALID_COMPLAINT_ACCEPTED_QUANTITY', 'quantité refusée : ' . json_encode($bad));
}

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
check(array_map(fn($c) => [$c[0], $c[1]], $issuesPdo->open) === [['complaint_import', 'CMP-3-4E6379CA342BBDBF'], ['complaint_import', 'u-x'], ['complaint_ack', 'done']]
    && str_contains($issuesPdo->open[0][2], 'zamówienie sklepu nie istnieje w ERP') && in_array(['complaint_import', 'CMP-3-5C8897DBD356F500'], $issuesPdo->closed, true),
    'les échecs sont notés dans Stan wysyłek, le cas d’une réclamation passée se ferme', json_encode($issuesPdo->open));
$issuesPdo->broken = true;
$R = $svc->runManualCollector();
check(count($R['known']) + count($R['new']) === 2 && count($R['failed']) === 2, 'sans la table, l’import continue', json_encode($R));
$issuesPdo->broken = false;
$why = fn(string $code) => ComplaintCollectorService::reportText(['shops' => 1, 'pulled' => 1, 'failed' => [['key' => 'CMP-1', 'reason' => $code]]]);
foreach (['COMPLAINT_SCOPE_MISMATCH' => 'innego sklepu, dostawy lub palety', 'INVALID_DELIVERY_CLAIM' => 'niepełne dane dostawy', 'INVALID_PALLET_WITHDRAWAL' => 'nieprawidłowe wycofanie',
    'PALLET_WITHDRAWAL_REQUIRES_REVIEW' => 'sprawdź ręcznie', 'DELIVERY_CLAIM_SCHEMA_NOT_READY' => 'brak migracji bazy'] as $code => $text) {
    check(str_contains($why($code), $text), "réclamation de livraison : {$code} dit en clair", $why($code));
}
$svc->byUrl = ['/complaints/pull' => [200, '<html>Maintenance</html>', null]];
$R = $svc->runManualCollector();
check(count($R['errors']) === 1 && str_contains($R['errors'][0], 'bez listy reklamacji'), 'une page qui n’est pas du JSON n’est pas « rien à prendre »', json_encode($R['errors']));
$svc->byUrl = ['/complaints/pull' => [200, '{"items":[]}', null]];
$R = $svc->runManualCollector();
check($R['pulled'] === 0 && str_contains(ComplaintCollectorService::reportText($R), 'Sklepy nie mają reklamacji do pobrania'), 'rien à prendre : dit comme tel', ComplaintCollectorService::reportText($R));
$svc->byUrl = ['/complaints/pull' => [401, '{"message":"Invalid signature"}', null]];
$R = $svc->runManualCollector();
check(count($R['errors']) === 1 && str_contains($R['errors'][0], 'HTTP 401: Invalid signature'), 'la récupération refusée par le panel est dite', json_encode($R['errors']));

echo "Décision par clé, pour une réclamation absente de l'ERP\n";
$svc->byUrl = []; $svc->reply = [200, '{"ok":true}', null]; $svc->calls = [];
$r = $svc->sendExternalDecision(3, 'cmp-3-02224af0661e0883', 'REJECTED', 'Doublon de la réclamation du 23/11, déjà acceptée et remplacée.', true, null, null, 7);
check($r['sent'] === true && $r['key'] === 'CMP-3-02224AF0661E0883', 'refus envoyé (clé remise en majuscules)', json_encode($r));
check(count($svc->calls) === 2 && $svc->calls[0]['body']['acceptance_status'] === 'IN_REVIEW' && $svc->calls[1]['body']['acceptance_status'] === 'REJECTED',
    'd’abord « en vérification », puis la décision', json_encode(array_column(array_column($svc->calls, 'body'), 'acceptance_status')));
$b = $svc->calls[1]['body'];
check($b['complaint_key'] === 'CMP-3-02224AF0661E0883' && $b['franchisee_uid'] === 'shop-3' && $b['compensation_method'] === null && $b['accepted_qty'] === 0
    && $b['closed_on'] !== null && str_starts_with($b['production_response'], 'Doublon'), 'refus produit : sans compensation, 0 accepté, clos', json_encode($b));
check(in_array('X-Signature: ' . hash_hmac('sha256', $svc->calls[1]['raw'], hex2bin($secret)), $svc->calls[1]['headers'], true), 'signé avec la clé de la boutique');
$x = end($sync->external);
check($x['key'] === 'CMP-3-02224AF0661E0883' && $x['status'] === 'REJECTED' && $x['sent'] === true && $x['id_user'] === 7 && $x['type'] === 'PRODUCT', 'gardé (n_complaint_external_decision)', json_encode($x));

$svc->calls = [];
$r = $svc->sendExternalDecision(3, 'CMP-3-89E67C5B4B9C56E1', 'ACCEPTED', 'Merci, c’est pris en compte avec nos chauffeurs.', false);
$b = $svc->calls[1]['body'] ?? [];
check($r['sent'] === true && $b['acceptance_status'] === 'ACCEPTED' && !array_key_exists('accepted_qty', $b) && !array_key_exists('compensation_method', $b) && $b['closed_on'] === null,
    'livraison acceptée : ni quantité ni compensation', json_encode($b));
check(end($sync->external)['type'] === 'NON_PRODUCT', 'gardée comme « inna »');

$svc->calls = [];
$r = $svc->sendExternalDecision(3, 'CMP-3-AAAABBBBCCCCDDDD', 'ACCEPTED', '', true, 'REFUND', 1.0);
$b = $svc->calls[1]['body'] ?? [];
check($r['sent'] === true && $b['compensation_method'] === 'REFUND' && $b['accepted_qty'] === 1, 'acceptation produit : compensation et quantité de la boutique', json_encode($b));
$r = $svc->sendExternalDecision(3, 'CMP-3-AAAABBBBCCCCDDDD', 'ACCEPTED', '', true);
check($r['sent'] === false && str_contains($r['message'], 'ilość'), 'acceptation produit sans quantité : refusée', json_encode($r));

$n = count($svc->calls);
$r = $svc->sendExternalDecision(3, 'CMP-3-02C3439662F45F26', 'REJECTED', 'x x x', true);
check($r['sent'] === false && str_contains($r['message'], 'jest w ERP') && count($svc->calls) === $n, 'une réclamation présente dans l’ERP : décidée dans la liste, pas ici');
$r = $svc->sendExternalDecision(3, 'ORD-3-123', 'REJECTED', 'x x x', true);
check($r['sent'] === false && str_contains($r['message'], 'klucz') && count($svc->calls) === $n, 'une clé qui n’est pas CMP-… : refusée');
$r = $svc->sendExternalDecision(9, 'CMP-9-AAAABBBBCCCCDDDD', 'REJECTED', 'x x x', true);
check($r['sent'] === false && str_contains($r['message'], 'Konfiguracja') && count($svc->calls) === $n, 'client sans boutique : refusée, rien envoyé', json_encode($r));

$svc->byUrl = ['/complaints/update' => [409, '{"message":"COMPLAINT_ALREADY_CLOSED"}', null]];
$r = $svc->sendExternalDecision(3, 'CMP-3-4E6379CA342BBDBF', 'REJECTED', 'Réclamation de test.', true);
check($r['sent'] === false && str_contains($r['message'], 'HTTP 409: COMPLAINT_ALREADY_CLOSED'), 'le refus du panel est rendu', $r['message']);
check(end($sync->external)['sent'] === false && end($sync->external)['code'] === 409, 'et gardé');

echo "\n" . ($ko ? "{$ko} échec(s), {$ok} réussi(s)\n" : "tout passe ({$ok})\n");
exit($ko ? 1 : 0);
