<?php
declare(strict_types=1);
/*
 * Usuwanie, którego nie wolno zrobić po cichu : własne konto, ostatni administrator, sieć franczyzowa z klientami.
 *   php tests/delete_guards_test.php
 * ERP servi par php -S contre la base erp_delete_guards_test (recréée puis supprimée).
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/http_erp.php';

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
try {
    $erp = new HttpErp('erp_delete_guards_test');
} catch (Throwable $e) {
    echo "delete_guards_test: SKIPPED ({$e->getMessage()})\n";
    exit(0);
}
$post = fn(string $path, string $sid) => $erp->request('POST', $path, $sid, ['x' => 1], ['X-Form: 1']);
$exists = fn(int $id) => (int) $erp->db->query("SELECT COUNT(*) FROM user WHERE id = {$id}")->fetchColumn() === 1;
$admin = $erp->user(9001, null);
$erp->user(9002, 'ADMINISTRACJA');

$r = $erp->request('GET', '/users/9001/delete', $admin);
$check($r['status'] === 200 && str_contains($r['body'], 'własnego konta') && !str_contains($r['body'], 'Usuń konto na stałe'), 'own account : reason on the page, no button');
$check(!str_contains($erp->request('GET', '/users/9001/edit', $admin)['body'], '/users/9001/delete') && str_contains($erp->request('GET', '/users/9002/edit', $admin)['body'], '/users/9002/delete'), 'user card : « Usuń konto » only for the others');
$r = $post('/users/9001/delete', $admin);
$check($r['status'] === 409 && $r['location'] === null && $exists(9001), 'own account : refused by the server too (status ' . $r['status'] . ')');
$users = App\Services\User\UserService::class;
$c = new DI\ContainerBuilder(); $c->useAutowiring(true); $c->addDefinitions([PDO::class => $erp->db]);
$check(str_contains((string) $c->build()->get($users)->deleteRefusal(9001, 9002), 'jedyny administrator'), 'last administrator : refused for everybody');
$r = $post('/users/9002/delete', $admin);
$check($r['location'] !== null && !$exists(9002), 'another account : deleted');
$erp->user(9003, null);
$r = $post('/users/9003/delete', $admin);
$check($r['location'] !== null && !$exists(9003), 'second administrator : deleted, one is left');

$erp->db->exec("SET SESSION sql_mode = ''");
$erp->db->exec("INSERT INTO customer_franchise_network (id, name, code) VALUES (71, 'Sieć Test', 'siec-test'), (72, 'Pusta', 'pusta')");
$erp->db->exec("INSERT INTO customer (id, company, active, franchise_network_id) VALUES (701, 'Sklep Jeden', 1, 71), (702, 'Sklep Dwa', 1, 71)");
$r = $erp->request('GET', '/client-franchise-networks/71/delete', $admin);
$check($r['status'] === 200 && str_contains($r['body'], 'przypisanych klientów : 2') && str_contains($r['body'], 'Sklep Jeden') && !str_contains($r['body'], '<button class="btn btn-danger">Usuń'), 'network with shops : how many and which, no button');
$r = $post('/client-franchise-networks/71/delete', $admin);
$check($r['status'] === 409 && (int) $erp->db->query('SELECT COUNT(*) FROM customer WHERE franchise_network_id = 71')->fetchColumn() === 2, 'refused : shops keep their network (status ' . $r['status'] . ')');
$r = $post('/client-franchise-networks/72/delete', $admin);
$check($r['location'] !== null && (int) $erp->db->query('SELECT COUNT(*) FROM customer_franchise_network WHERE id = 72')->fetchColumn() === 0, 'empty network : deleted');
$erp->close();
echo $fail ? "delete_guards_test: {$fail} FAIL\n" : "delete_guards_test: OK\n";
exit($fail ? 1 : 0);
