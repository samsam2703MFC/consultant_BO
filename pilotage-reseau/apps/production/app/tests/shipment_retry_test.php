<?php
/**
 * File « Wysyłka → sklep » : lecture de la réponse de la boutique (repris de ProductionApp, tests/shipment_retry_test.php),
 * adapté à ShipmentOutboxDispatcher. Aucun réseau : file et envoi remplacés (send() stub).
 * 1. Seul un accusé applicatif marque « sent » (pas un simple 2xx) ; le JSON enregistré part tel quel.
 * 2. 409 ORDER_ALREADY_DELIVERED / DELIVERY_LOCKED : erreur définitive et verrou local de la réception.
 * 3. Transport en erreur, 7e tentative, adresse / en-tête / JSON invalides, réception déjà verrouillée ici.
 * 4. Clé de boutique absente : reportée (cet ERP), jamais envoyée ; ligne louée ailleurs : laissée à son worker.
 *
 *   php tests/shipment_retry_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\ShipmentOutboxRepository;
use App\Services\Client\Order\ShipmentOutboxDispatcher as D;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

function shipmentFixture(array $reply, ?array $changes = null, mixed $secret = null): array
{
    $row = array_replace(['id' => 1, 'id_order' => 10, 'shop_uid' => 'shop', 'event_id' => str_repeat('a', 64), 'url' => 'https://example.invalid/webhooks/material-orders/shipment/sent',
        'payload_json' => '{"order_key":"ORD-1","products":[{"sku":"42"}],"note":"Zażółć"}', 'attempts' => 0], $changes ?? []);
    $repo = new class($row) extends ShipmentOutboxRepository {
        public array $outcomes = []; public bool $allow = true; public bool $locked = false; public array $remote = [];
        public function __construct(public array $row) {}
        public function fetchDue(int $limit = 50): array { return [$this->row]; }
        public function claim(int $id): bool { if ($this->allow) { $this->row['attempts']++; } return $this->allow; }
        public function claimed(int $id): array { return $this->row; }
        public function receiptLocked(int $order): bool { return $this->locked; }
        public function recordRemoteLock(array $job, array $payload): void { $this->remote[] = [$job['id_order'], $payload['order_key'] ?? null]; }
        public function markSent(int $id): void { $this->outcomes[] = ['sent', $id]; }
        public function postpone(int $id, int $attempts, string $error, int $seconds): void { $this->outcomes[] = ['pending', $id, $attempts, $error, $seconds]; }
        public function failPermanently(int $id, string $error): void { $this->outcomes[] = ['failed', $id, $error]; }
        public function abandon(int $id): void {}
    };
    $clients = new class($secret ?? str_repeat('ab', 32)) extends ClientRepository {
        public function __construct(private mixed $secret) {}
        public function first(array $where = [], array $whereNot = []): array { return ['credentials' => json_encode(['secret' => $this->secret])]; }
    };
    $service = new class($repo, $clients, $reply) extends D {
        public array $sent = [];
        public function __construct($repo, $clients, private array $reply) { parent::__construct($repo, $clients); }
        protected function send(array $row, string $secret): array { $this->sent[] = $row['payload_json']; return $this->reply; }
    };
    return [$service, $repo, $row];
}

// 1. Accusé applicatif.
foreach ([[200, '{"status":"acknowledged"}', true], [200, '{"ok":true,"dup":true}', true], [200, '{"ok":true,"dup":false}', false],
    [200, '<html>login</html>', false], [204, '', false], [409, '{"ok":true,"dup":true}', false], [503, '{"status":"acknowledged"}', false]] as [$code, $body, $expected]) {
    $check(D::acknowledged($code, $body) === $expected, "accusé $code $body : " . ($expected ? 'accepté' : 'refusé'));
    [$service, $repo, $row] = shipmentFixture([$code, $body, 0]);
    $report = $service->dispatchDue();
    $check(($report['sent'] === 1) === $expected, "  $code : « sent » seulement sur accusé");
    $check($service->sent === [$row['payload_json']], '  JSON enregistré envoyé octet pour octet');
    if (!$expected) $check($repo->outcomes[0] === ['pending', 1, 1, 'SHIPMENT_HTTP_FAILED', 60], '  première réponse non confirmée : reportée de 60 s');
}

// 2. Réception commencée ou terminée chez la boutique.
foreach (['ORDER_ALREADY_DELIVERED', 'DELIVERY_LOCKED'] as $reason) {
    [$service, $repo] = shipmentFixture([409, '{"status":"error","description":"' . $reason . '"}', 0]);
    $report = $service->dispatchDue();
    $check($report['failed'] === 1 && $report['postponed'] === 0 && $repo->outcomes[0] === ['failed', 1, $reason] && $repo->remote === [[10, 'ORD-1']], "409 $reason : définitif, réception verrouillée ici");
}
[$service, $repo] = shipmentFixture([409, '{"status":"error","description":"OTHER"}', 0]);
$check($service->dispatchDue()['postponed'] === 1 && $repo->remote === [], '409 sans raison connue : reporté, pas de verrou');

// 3. Transport, dernière tentative, métadonnées invalides, réception déjà verrouillée.
[$service, $repo] = shipmentFixture([0, 'private transport URL and password', 28]);
$report = $service->dispatchDue();
$check($report['postponed'] === 1 && $repo->outcomes[0][3] === 'SHIPMENT_TRANSPORT_FAILED', 'erreur de transport : code seul, sans la réponse');
[$service, $repo] = shipmentFixture([503, '', 0], ['attempts' => 6]);
$check($service->dispatchDue()['failed'] === 1 && $repo->outcomes[0] === ['failed', 1, 'SHIPMENT_HTTP_FAILED'], '7e tentative (24 h après la 6e) : « failed » (Stan wysyłek)');
[$service, $repo] = shipmentFixture([503, '', 0], ['attempts' => 3]);
$service->dispatchDue();
$check($repo->outcomes[0] === ['pending', 1, 4, 'SHIPMENT_HTTP_FAILED', 3600], '4e tentative : report de 1 h (BACKOFF de cet ERP)');
foreach ([['url' => 'https://user:secret@example.invalid'], ['url' => 'ftp://example.invalid/x'], ['shop_uid' => "shop\r\nX: bad"], ['event_id' => 'bad'], ['payload_json' => '{']] as $changes) {
    [$service, $repo] = shipmentFixture([200, '{"status":"acknowledged"}', 0], $changes);
    $report = $service->dispatchDue();
    $check($report['failed'] === 1 && $service->sent === [] && $repo->outcomes[0][2] === 'SHIPMENT_INVALID_PAYLOAD', 'métadonnée ou JSON invalide : jamais envoyé (' . array_key_first($changes) . ')');
}
[$service, $repo] = shipmentFixture([200, '{"status":"acknowledged"}', 0]);
$repo->locked = true;
$check($service->dispatchDue()['failed'] === 1 && $service->sent === [] && $repo->outcomes[0][2] === 'ORDER_ALREADY_DELIVERED', 'réception déjà verrouillée ici : rien ne part');

// 4. Clé absente, ligne louée ailleurs.
[$service, $repo] = shipmentFixture([200, '{"status":"acknowledged"}', 0], null, 'bad');
$report = $service->dispatchDue();
$check($report['postponed'] === 1 && $repo->outcomes[0] === ['pending', 1, 1, 'SHIPMENT_INVALID_CREDENTIALS', 60] && $service->sent === [], 'clé invalide : reportée (copie de test), jamais envoyée');
[$service, $repo] = shipmentFixture([200, '{"status":"acknowledged"}', 0]);
$repo->allow = false;
$report = $service->dispatchDue();
$check($report['busy'] === 1 && $service->sent === [] && $repo->outcomes === [], 'ligne louée par un autre worker : laissée');
$check(array_keys($report) === ['sent', 'postponed', 'failed', 'busy', 'errors'], 'résultat : sent, postponed, failed, busy, errors');

echo $fail ? "shipment_retry_test: {$fail} FAILED\n" : "shipment_retry_test: OK\n";
exit($fail ? 1 : 0);
