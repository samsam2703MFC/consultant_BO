<?php
/**
 * [459] Décisions du 04.12.2026 après l'audit UX :
 *  - Rentowność klienta fusionnée dans Analiza sprzedaży filtrée sur le client (même calcul) ; le droit nécessaire devient
 *    « sales » ; la fiche et la liste des clients n'ont plus qu'un lien « Sprzedaż i rentowność ».
 *  - Suppression d'un véhicule (/product-carrier-vehicles/{id}/delete) sous le droit « logistics » (aucun droit avant).
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageAccess;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$all = FastRoute\simpleDispatcher(require __DIR__ . '/../App/Core/Routes/routes.php');
$r = $all->dispatch('GET', '/clients/7/profitability');
$check($r[0] === FastRoute\Dispatcher::FOUND && ($r[1]['redirect'] ?? null) === '/finances/sales-analytics?customer_id={id}' && $r[2] === ['id' => '7'], '/clients/{id}/profitability → Analiza sprzedaży of this customer');
$check(PageAccess::keyFor('/finances/sales-analytics') === 'sales' && !is_file(__DIR__ . '/../App/Views/client/client/profitability.view.php'), 'one page (right « sales »), old view removed');
$src = fn(string $f) => (string) file_get_contents(__DIR__ . '/../App/Views/client/client/' . $f);
$check(!str_contains($src('edit.view.php'), '/profitability"') && !str_contains($src('overview.view.php'), '/profitability"')
    && str_contains($src('edit.view.php'), 'Sprzedaż i rentowność') && str_contains($src('overview.view.php'), 'Sprzedaż i rentowność'), 'customer card and list : one link « Sprzedaż i rentowność »');
$check(PageAccess::keyFor('/product-carrier-vehicles/3/delete') === 'logistics' && PageAccess::keyFor('/product-carrier-vehicles/3/edit') === 'logistics', 'vehicle delete page : right « logistics » (none before)');
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
