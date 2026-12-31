<?php
declare(strict_types=1);
/**
 * Stan wysyłek › Sklepy : réclamations et confirmations des boutiques (migration 286) dites avec leur nom et le bon lien.
 * Sans base : la connexion est simulée, seule la lecture de n_order_collect_issue rend des lignes.
 *
 *   php tests/send_status_shops_test.php
 */
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Repositories\Client\Order\OrderCollectIssueRepository;
use App\Repositories\Communication\SendStatusRepository;
use App\Services\Communication\SendStatusService;

final class ShopIssuesPdo extends PDO
{
    public function __construct(public array $rows) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new class(str_contains($query, 'FROM n_order_collect_issue') ? $this->rows : []) extends PDOStatement {
            public function __construct(private array $rows) {}
            public function execute(?array $params = null): bool { return true; }
            public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
            public function fetch(int $mode = PDO::FETCH_DEFAULT, int $o = PDO::FETCH_ORI_NEXT, int $n = 0): mixed { return $this->rows[0] ?? false; }
            public function fetchColumn(int $column = 0): mixed { return false; }
        };
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false { return $this->prepare($query); }
}
$row = static fn(int $id, string $kind, ?string $key, ?int $order = null) => ['id' => $id, 'kind' => $kind, 'status' => 'failed', 'attempts' => 1, 'error' => 'powód',
    'created_at' => '2026-11-05 10:00:00', 'last_at' => '2026-11-05 10:00:00', 'next_try_at' => null, 'id_customer' => 5, 'customer' => 'Sklep', 'order_key' => $key, 'id_order' => $order];
$pdo = new ShopIssuesPdo([$row(1, 'complaint_import', 'CMP-1'), $row(2, 'complaint_pull', null), $row(3, 'complaint_ack', 'done'), $row(4, 'ack', 'fail'),
    $row(5, 'import', 'ORD-1'), $row(6, 'unknown_product', 'ORD-2', 9)]);
$service = (new ReflectionClass(SendStatusService::class))->newInstanceWithoutConstructor();
foreach (['repo' => SendStatusRepository::class, 'rules' => null, 'params' => null] as $property => $class) {
    $p = new ReflectionProperty(SendStatusService::class, $property);
    $class ??= $p->getType()->getName();
    $p->setValue($service, new $class($pdo));
}
$items = array_column($service->overview('all', 'shops', 30, new DateTimeImmutable('2026-11-05 12:00:00'))['items'], null, 'id');
$expected = [1 => ['Reklamacja CMP-1', '/franchise-complaints'], 2 => ['', '/clients/5/edit'], 3 => ['', '/clients/5/edit'], 4 => ['', '/clients/5/edit'],
    5 => ['Zamówienie ORD-1', '/clients/5/edit'], 6 => ['Zamówienie ORD-2', '/client-orders/9/edit']];
foreach ($expected as $id => [$what, $url]) {
    if (($items[$id]['what'] ?? null) !== $what || $items[$id]['url'] !== $url) throw new RuntimeException("FAILED: ligne {$id} " . json_encode($items[$id] ?? null));
}
foreach (OrderCollectIssueRepository::KINDS as $kind) {
    if (!isset((new ReflectionClassConstant(SendStatusService::class, 'KINDS'))->getValue()[$kind])) throw new RuntimeException("FAILED: nature {$kind} sans nom à l'écran");
}
echo "send_status_shops_test: OK\n";
