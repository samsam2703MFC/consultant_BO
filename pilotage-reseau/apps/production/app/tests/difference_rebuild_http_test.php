<?php
/**
 * « Przelicz różnice » par HTTP (repris de ProductionApp, tests/difference_rebuild_http_test.php) : contrôleur et route,
 * sur la base SQLite de rebuild_shipping_difference_test.php. Ici la protection contre un autre site est le corps JSON
 * exigé (415), et la session est contrôlée avant le contrôleur (PageAccess) : pas de jeton CSRF propre à cette action.
 *
 *   php tests/difference_rebuild_http_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';
require __DIR__ . '/rebuild_shipping_difference_test.php';

$controller = new App\Controllers\Web\Shipping\DifferenceRebuildController($service);
$_SERVER['REQUEST_METHOD'] = 'POST';
$before = $db->query('SELECT * FROM document_order_shipping_difference_products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
check($controller->apply(1)->getStatusCode() === 415, 'formulaire (autre site) : refusé');
check($db->query('SELECT * FROM document_order_shipping_difference_products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $before, 'refus : rien de modifié');

$_SERVER['CONTENT_TYPE'] = 'application/json';
$response = $controller->apply(1);
$missing = json_decode((string) $response->getContent(), true);
check($response->getStatusCode() === 422 && $missing['ok'] === false && str_contains($missing['message'], 'nie ma pozycji'), 'proforma payée sans lignes : message utile');
$db->exec("INSERT INTO document_proforma_product VALUES (100,1,'Paid missing',2,80)");
$response = $controller->apply(1);
$payload = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
check($response->getStatusCode() === 200 && $payload['ok'] === true && $payload['data']['difference_id'] === 1, 'recalcul du document lié à l\'expédition');
check(!isset($payload['data']['orders'], $payload['data']['proformas']), 'réponse sans les enregistrements sources');
check($controller->apply(999)->getStatusCode() === 422, 'expédition inconnue : 422');
$db->exec('DROP TABLE document_wdt_product');
$response = $controller->apply(1);
check($response->getStatusCode() === 500 && !str_contains((string) $response->getContent(), 'document_wdt_product'), 'panne de base : 500, sans détail SQL');

$dispatcher = FastRoute\simpleDispatcher(require __DIR__ . '/../App/Core/Routes/Shipping/ShippingRoutes.php');
check($dispatcher->dispatch('POST', '/ajax/shipments/17/difference/rebuild')[0] === FastRoute\Dispatcher::FOUND, 'route POST');
check($dispatcher->dispatch('GET', '/ajax/shipments/17/difference/rebuild')[0] === FastRoute\Dispatcher::METHOD_NOT_ALLOWED, 'GET ne modifie jamais');
echo "difference_rebuild_http_test: OK\n";
