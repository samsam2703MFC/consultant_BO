<?php
/**
 * Droits des postes sur les appels /ajax (paramètre access.ajax_check, migration 305) : ERP réel servi par « php -S » sur une base jetable.
 *  - chaque route /ajax est déclarée (AjaxAccess ou catalogue des pages), chaque page citée existe dans le catalogue ;
 *  - log (départ) : rien ne change pour personne, l'appel sans droit est noté une fois par personne et adresse ;
 *  - block : 403 avec le droit qui manque ; le droit à une seule des pages suffit ; administrateur jamais refusé ; off : rien n'est noté.
 *   TFB_TEST_SOURCE_DB=<base ERP> php tests/ajax_access_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/http_erp.php';

use App\Core\Web\AjaxAccess;
use App\Core\Web\PageAccess;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

// --- Toutes les routes
$generator = new class extends FastRoute\DataGenerator\GroupCountBased {
    public array $routes = [];
    public function addRoute($httpMethod, $routeData, $handler): void
    {
        $this->routes[] = [$httpMethod, implode('', array_map(fn($p) => is_string($p) ? $p : '7', $routeData))];
    }
};
(require __DIR__ . '/../App/Core/Routes/routes.php')(new FastRoute\RouteCollector(new FastRoute\RouteParser\Std(), $generator));
$ajax = array_filter($generator->routes, fn($r) => str_starts_with($r[1], '/ajax/'));
$missing = array_filter($ajax, fn($r) => AjaxAccess::pages($r[0], $r[1]) === null);
$check(count($ajax) > 600 && !$missing, count($ajax) . ' /ajax routes, each tied to its pages' . ($missing ? ' ; missing : ' . implode(', ', array_map(fn($r) => implode(' ', $r), $missing)) : ''));
$unknown = [];
foreach (AjaxAccess::RULES as $rule => $pages) foreach ($pages as $page) if (PageAccess::keyFor($page) === null) $unknown[] = $rule . ' → ' . $page;
$check(!$unknown, 'every page named in the rules is in the rights catalogue ' . implode(', ', $unknown));
$unused = array_filter(array_keys(AjaxAccess::RULES), fn($rule) => $rule !== '/ajax/shipping' && !array_filter($ajax, fn($r) => AjaxAccess::rule($r[0], $r[1]) === $rule));
$check(!$unused, 'no rule without a route ' . implode(', ', $unused));
$check(AjaxAccess::pages('POST', '/ajax/hr/deadlines/finish') === ['/ajax/hr/deadlines'] && AjaxAccess::pages('GET', '/ajax/hr/people') === ['/hr'], 'addresses written in the catalogue keep their own right');

// --- Requêtes réelles
$erp = new HttpErp('erp_ajax_access_test');
$admin = $erp->user(9001, null);
$nobody = $erp->user(9002, '');
$cook = $erp->user(9003, 'KIEROWNIK_PRODUKCJI');
$erp->db->exec("DELETE FROM n_page_access WHERE id_position = 0");
$erp->db->exec("DELETE g FROM n_page_access g JOIN n_position p ON p.id = g.id_position WHERE p.code = 'KIEROWNIK_PRODUKCJI' AND g.page_key IN ('shipping', 'orders')");
$mode = fn(string $v) => $erp->db->prepare("UPDATE n_prod_param SET value = ? WHERE code = 'access.ajax_check'")->execute([$v]);
$rows = fn() => $erp->db->query('SELECT id_user, method, address, needed_right, blocked, hits FROM n_access_refusal ORDER BY id')->fetchAll();
$calls = [
    ['POST', '/ajax/client-orders/5/status', '{}'],
    ['POST', '/ajax/shipping/launch', '{}'],
    ['POST', '/ajax/client-orders/5/stage', ['stage' => 'nope']],
    ['PATCH', '/ajax/client-orders/5', ['status' => 'x']],
    ['GET', '/ajax/shipments/clients', null],
    ['GET', '/ajax/search?q=zz', null],
    ['GET', '/ajax/semi-products/quick', null],
];
$run = function (string $sid) use ($erp, $calls): array {
    $out = [];
    foreach ($calls as [$m, $p, $b]) $out[] = (function ($r) { return [$r['status'], $r['body']]; })($erp->request($m, $p, $sid, is_string($b) ? [] : $b));
    return $out;
};

$check($erp->db->query("SELECT value FROM n_prod_param WHERE code = 'access.ajax_check'")->fetchColumn() === 'log', 'default : log');
$mode('off');
$before = $run($nobody);
$check($rows() === [], 'off : nothing recorded');
$mode('log');
$log = $run($nobody);
$check($log === $before && !in_array(403, array_column($log, 0), true), 'log : same answers as without the check : ' . implode(' ', array_column($log, 0)));
$r = $rows();
$check(array_column($r, 'address') === ['/ajax/client-orders', '/ajax/shipping', '/ajax/client-orders/{id}/stage', '/ajax/client-orders/{id}', '/ajax/shipments/clients', '/ajax/semi-products/quick']
    && (int) $r[2]['id_user'] === 9002 && $r[2]['needed_right'] === 'Zamówienia klientów' && $r[4]['needed_right'] === 'Wysyłka' && !array_filter(array_column($r, 'blocked')),
    'log : who, which address (no number), which right : ' . json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$run($nobody);
$check(count($rows()) === count($r) && (int) $rows()[0]['hits'] === 2, 'one line per person and address, counted');

$mode('block');
$b = $run($nobody);
$check(array_column($b, 0) === [403, 403, 403, 403, 403, 200, 403], 'block : refused without the pages, common addresses still open : ' . implode(' ', array_column($b, 0)));
$message = json_decode($b[2][1], true)['message'] ?? '';
$check(str_contains($message, '« Zamówienia klientów »') && str_contains($message, 'administrator'), 'refusal says which right is missing : ' . $message);
$c = $run($cook);
$check($c[2][0] === 403 && $c[4][0] === 403 && $c[6][0] === 200, 'right to one page only : its addresses pass, the others are refused : ' . implode(' ', array_column($c, 0)));
$a = $run($admin);
$check(!in_array(403, array_column($a, 0), true), 'administrator never refused : ' . implode(' ', array_column($a, 0)));
$erp->db->exec("INSERT INTO n_page_access (id_position, page_key) VALUES (0, 'price_lists')");
$check($erp->request('GET', '/ajax/clients/5/price-list', $nobody)['status'] !== 403, 'address of several pages : the right to one of them is enough');
$check($erp->request('PATCH', '/ajax/clients/5/products/3/price', $nobody, ['price' => 1])['status'] === 403, 'reading it does not allow changing the client price');

// --- Page de l'administrateur
$page = $erp->request('GET', '/organization/access', $admin);
$check($page['status'] === 200 && str_contains($page['body'], '/ajax/client-orders/{id}/stage') && str_contains($page['body'], 'Teraz są odrzucane') && str_contains($page['body'], 'Zamówienia klientów'), 'summary on Uprawnienia i menu');
$check($erp->request('GET', '/organization/access', $nobody)['status'] === 403, 'summary : administrator only');

// --- Table absente (migration pas encore passée) : le travail continue
$erp->db->exec('DROP TABLE n_access_refusal');
$check($erp->request('GET', '/ajax/shipments/clients', $nobody)['status'] === 403, 'log table missing, block : still refused');
$mode('log');
$check($erp->request('GET', '/ajax/shipments/clients', $nobody)['status'] !== 403 && $erp->request('GET', '/organization/access', $admin)['status'] === 200, 'log table missing, log : calls and page still work');

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
