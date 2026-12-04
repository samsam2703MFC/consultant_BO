<?php
/**
 * [451] Audit UX du 04.12.2026, lot 2 : plus aucune barre d'accent colorée (alertes, tuiles, notes, KPI, cartes d'état,
 * lignes, sélections, couleurs d'identification, tablettes). L'état passe par un fond, un mot ou un point.
 * Contrôle statique des feuilles chargées après atelier.css (ds.css) et des feuilles des tablettes.
 */
declare(strict_types=1);
$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$css = fn(string $f) => (string) file_get_contents(__DIR__ . '/../public/assets/css/' . $f);
$ds = $css('ds.css');
// Plus de border-left / border-top de couleur dans ds.css (seul 1 px var(--line) ou 0).
preg_match_all('/border-(?:left|top)(?:-color)?\s*:\s*([^;}]+)/', $ds, $m);
$colored = array_values(array_filter($m[1], fn($v) => !preg_match('/^(0|none|1px solid var\(--line\)|1px solid var\(--row-line\))\s*(!important)?$/', trim($v))));
$check($colored === [], 'ds.css : no coloured left / top border left' . ($colored ? ' — ' . implode(' | ', $colored) : ''));
$check(str_contains($ds, '.alert { border: 1px solid var(--line) !important;') && str_contains($ds, '.alert-warning, .alert-light-warning { background: var(--prize-soft);') && str_contains($ds, '.alert-danger, .alert-light-danger { background: var(--stop-soft);'),
    'alerts : 1 px border on four sides, state by the background');
$check(str_contains($ds, '.at-tile-warn .at-tile-label::after { content: "uwaga";') && str_contains($ds, '.at-tile-danger .at-tile-label::after { content: "pilne";'), 'tiles : the state is a word next to the label');
$check(str_contains($ds, '.at-tour::after, .lg-client::after, .lg-stop::after, .tfb-team::after'), 'identification colours : a dot instead of a stripe');
$check(str_contains($ds, '.card.border-danger') && str_contains($ds, '.border-start.border-3'), 'Bootstrap border-* cards neutralised');
foreach (['kiosk.css' => '.kiosk-op, .kiosk-plan-block, .kiosk-machine', 'hala.css' => '.h-gr { border-left: 1px solid', 'driver.css' => '.driver-stop, .driver-load-stops li { border-left: 1px solid', 'packing.css' => '.rc-order, .rc-line { box-shadow: none !important; }'] as $f => $needle) {
    $check(str_contains($css($f), '[451]') && str_contains($css($f), $needle), "{$f} : tablet stripes removed");
}
$views = ['App/Views/client/client/overview.view.php' => 'franchise-row  {', 'App/Views/product/price/general_price_list.view.php' => 'border-left: 3px solid #ffc107', 'App/Views/product/export.twig' => 'border-left: 4px solid #0d6efd',
    'App/Views/material/export.twig' => 'border-left: 4px solid #0d6efd', 'App/Views/client/space.twig' => 'border-top:2px solid #8D1D2C', 'App/Views/mail/index.twig' => 'inset 3px 0 0', 'App/Views/client/order/queue.twig' => 'inset 3px 0 0'];
foreach ($views as $f => $old) $check(!str_contains((string) file_get_contents(__DIR__ . '/../' . $f), $old), "{$f} : inline stripe removed");
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
