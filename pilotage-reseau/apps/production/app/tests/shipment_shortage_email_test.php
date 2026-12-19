<?php
/**
 * Przeprosiny za braki w dostawie (Wyślij dzień) : lista braków w czterech językach, szablony z migracji 278 renderowane
 * bez nieznanych zmiennych, wiadomość bez PDF z konta Logistyka, trasa pod prawem « shipping ». Bez bazy danych, bez wysyłki.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageAccess;
use App\Services\Communication\EmailAccountService;
use App\Services\Communication\ShipmentShortageEmailContextService as S;
use App\Services\Communication\TemplateRenderer;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$root = dirname(__DIR__);

// Podgląd « Wyślij dzień » : brak, komplet, nadmiar, brak jednego kartonu.
$rows = [
    ['product_name' => 'Croissant beurre', 'quantity_ordered' => '10', 'quantity_scanned' => '7', 'quantity_diff' => '3'],
    ['product_name' => 'Cookie', 'quantity_ordered' => '5', 'quantity_scanned' => '5', 'quantity_diff' => '0'],
    ['product_name' => 'Financier', 'quantity_ordered' => '4', 'quantity_scanned' => '6', 'quantity_diff' => '-2'],
    ['product_name' => 'Quiche', 'quantity_ordered' => '2', 'quantity_scanned' => '1', 'quantity_diff' => '1'],
];
$missing = S::missing($rows);
$check(count($missing) === 2, 'seuls les produits en manque (pas le complet ni le surplus)');
$check($missing[0] === ['name' => 'Croissant beurre', 'ordered' => 10, 'loaded' => 7, 'missing' => 3], 'manque calculé : commandés − chargés');

$check(S::lines($missing, 'fr') === "• Croissant beurre : 3 cartons manquants (commandés 10, chargés 7)\n• Quiche : 1 carton manquant (commandés 2, chargés 1)", 'liste en français (singulier / pluriel)');
$check(S::lines($missing, 'nl') === "• Croissant beurre: 3 dozen ontbreken (besteld 10, geladen 7)\n• Quiche: 1 doos ontbreekt (besteld 2, geladen 1)", 'liste en néerlandais');
$check(S::lines($missing, 'pl') === "• Croissant beurre: brak 3 kartonów (zamówiono 10, załadowano 7)\n• Quiche: brak 1 kartonu (zamówiono 2, załadowano 1)", 'liste en polonais');
$check(S::lines($missing, 'en') === "• Croissant beurre: 3 cartons missing (ordered 10, loaded 7)\n• Quiche: 1 carton missing (ordered 2, loaded 1)", 'liste en anglais');
$check(S::missing([['product_name' => 'X', 'quantity_ordered' => 3, 'quantity_scanned' => 3]]) === [], 'livraison complète : aucun manque');

// Szablony z migracji : cztery języki, każdy z własną listą, bez nieznanych zmiennych.
$sql = (string) file_get_contents($root . '/migrations/tfb/278_shipment_shortage_templates.sql');
preg_match_all("/SELECT 'shipment_shortage', '([a-z]{2})', '((?:[^']|'')*)', '((?:[^']|'')*)',\n'((?:[^']|'')*)', 1, 'migration'/", $sql, $m, PREG_SET_ORDER);
$check(array_column($m, 1) === ['fr', 'nl', 'pl', 'en'], 'migration 278 : modèles fr, nl, pl, en');
$vars = ['client' => ['company' => 'Client SA', 'contact_name' => 'Jan'], 'shipping' => ['date' => '19.12.2026'], 'company' => ['name' => 'Producent'], 'today' => ['date' => '2026-12-19'],
    'shortage' => ['count' => '2', 'cartons' => '4'] + array_combine(array_map(fn($l) => 'lines_' . $l, S::LANGS), array_map(fn($l) => S::lines($missing, $l), S::LANGS))];
$r = new TemplateRenderer();
foreach ($m as [, $lang, , $subject, $body]) {
    $body = str_replace(["''", '\n'], ["'", "\n"], $body);
    try {
        $text = $r->render(str_replace("''", "'", $subject), $vars) . "\n" . $r->render($body, $vars);
        $check(str_contains($text, '19.12.2026') && str_contains($text, S::lines($missing, $lang)) && str_contains($text, 'Producent'), "modèle $lang : date, liste dans sa langue, signature");
    } catch (\Throwable $e) { $check(false, "modèle $lang : " . $e->getMessage()); }
}

// Wysyłka : konto Logistyka, bez PDF, typ na liście, trasa pod prawem « shipping ».
$check(EmailAccountService::purposeOf('shipment_shortage') === 'logistics', 'envoi depuis le compte Logistyka');
$svc = (string) file_get_contents($root . '/App/Services/Communication/CommunicationService.php');
$check(str_contains($svc, "'shipment_shortage' =>") && str_contains($svc, "SOURCES_WITHOUT_PDF = ['shortage']"), 'type de modèle déclaré, message sans pièce jointe');
$ctl = (string) file_get_contents($root . '/App/Controllers/Web/Communication/CommunicationController.php');
$check(str_contains($ctl, "'sales_goal', 'shipment_shortage'], true)"), 'type accepté à l\'enregistrement');
$routes = (string) file_get_contents($root . '/App/Core/Routes/Communication/CommunicationRoutes.php');
$check(str_contains($routes, "'/shipping/shortage-email/{id:\\\\d+}'") && str_contains($routes, "'/ajax/communication/compose/shortage/{id:\\\\d+}'"), 'routes formulaire et enregistrement');
$check(PageAccess::keyFor('/shipping/shortage-email/12') === 'shipping', 'formulaire sous le droit « shipping » (Wyślij dzień)');
$check(str_contains((string) file_get_contents($root . '/App/Views/shipping/wizard.twig'), "/shipping/shortage-email/'"), 'lien « E-mail z przeprosinami » dans Wyślij dzień');

echo $fail === 0 ? "shipment_shortage_email_test: OK\n" : "shipment_shortage_email_test: {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
