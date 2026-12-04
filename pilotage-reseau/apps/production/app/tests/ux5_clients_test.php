<?php
/**
 * [454] Audit UX du 04.12.2026, lot 5, domaine Klienci i komunikacja (rapport lot_A) : pages en double fusionnées
 * (redirections), informations répétées retirées, défauts UX et accessibilité (libellés associés, boutons, mots d'état).
 * Contrôles statiques : routes, vues, contrôleurs ; aucune base.
 *
 *   php tests/ux5_clients_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageTabs;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$root = __DIR__ . '/..';
$src = fn(string $f) => (string) @file_get_contents($root . '/' . $f);
$dispatcher = \FastRoute\simpleDispatcher(require $root . '/App/Core/Routes/routes.php');
/** Gestionnaire de la route (ou null). */
$route = function (string $method, string $path) use ($dispatcher): ?array {
    $info = $dispatcher->dispatch($method, $path);
    return $info[0] === \FastRoute\Dispatcher::FOUND ? $info[1] : null;
};

// --- A-12 : « Zwroty do wysłania » est la seule page des zamienniki ; les deux anciens onglets redirigent.
$check(($route('GET', '/client-complaints/pending-products')['redirect'] ?? '') === '/client-complaints/to-ship'
    && ($route('GET', '/client-complaints/pending-shipment')['redirect'] ?? '') === '/client-complaints/to-ship', 'A-12 : pending-products et pending-shipment redirigés vers to-ship');
$tabs = array_column(PageTabs::GROUPS['complaints']['tabs'], 0);
$check(in_array('/client-complaints/to-ship', $tabs, true) && !in_array('/client-complaints/pending-products', $tabs, true) && !in_array('/client-complaints/pending-shipment', $tabs, true),
    'A-12 : plus d\'onglets en double dans « Reklamacje i zwroty »');
$check(!is_file($root . '/App/Views/client/complaint/pending_products.view.php') && !is_file($root . '/App/Views/client/complaint/pending_shipment.view.php'), 'A-12 : anciennes vues supprimées');
$toShip = $src('App/Views/client/complaint/to_ship.twig');
$check(str_contains($toShip, 'data-ship-date') && str_contains($toShip, "{shipping_date: input.value}") && str_contains($toShip, 'po terminie'),
    'A-12 / A-55 : date d\'expédition modifiable reprise, retard dit par un mot');
$check(str_contains($toShip, "p.ppc ? ' / ' ~ p.ppc") && str_contains($src('App/Repositories/Client/Complaint/ReturnsRepository.php'), 'fp.ppc'), 'A-12 : remplissage du carton repris (oczekujące / szt. w kartonie)');
$check(!str_contains($toShip, 'zw-complaints') && str_contains($toShip, 'href="{{ root }}/franchise-complaints"><span class="at-tile-label">'), 'A-13 : réclamations sans décision = un compteur et un lien');
$real = $src('App/Views/client/complaint/realisation.view.php');
$check(!str_contains($real, 'pending-products') && str_contains($real, '/client-complaints/to-ship') && !str_contains($real, 'col-2')
    && str_contains($src('App/Controllers/Web/Client/Complaint/ComplaintController.php'), "ROOT . '/client-complaints/to-ship'"), 'A-12 / A-49 : la planification revient à to-ship, grille souple');

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
