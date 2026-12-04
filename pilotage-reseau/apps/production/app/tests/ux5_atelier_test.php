<?php
/**
 * [455] Audit UX du 04.12.2026, lot 5 — domaine atelier, production, temps de travail, RH, primes et tablettes (rapport lot B,
 * lot F n° 9, 13, 14, 16) : fusions (feuille d'heures, factures fournisseurs, primes, clôture du mois), infos répétées, UX
 * et accessibilité. Contrôles statiques sur les fichiers, routes réelles, compilation des gabarits Twig touchés, et rendu
 * d'une carte de temps A4 (TCPDF) avec les ajouts de la tablette (heures de nuit, remarque, semaines, signature du mois).
 * Sans base de données.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageAccess;
use App\Core\Web\PageTabs;
use App\Services\Workshop\Time\TimeSheetPdf;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$app = dirname(__DIR__);
$src = fn(string $f) => (string) file_get_contents($app . '/' . $f);

// --- B-20 / lot F n° 13 : une seule feuille d'heures ---------------------------------------------------------------
$all = FastRoute\simpleDispatcher(require $app . '/App/Core/Routes/routes.php');
$handler = fn(string $path) => ($r = $all->dispatch('GET', $path))[0] === FastRoute\Dispatcher::FOUND ? $r[1] : null;
$check(($handler('/workshop/timesheet')['redirect'] ?? null) === '/time/sheet.pdf', '/workshop/timesheet → /time/sheet.pdf');
$check(($handler('/time/sheet.pdf')['method'] ?? null) === 'sheetPdf' && PageAccess::keyFor('/time/sheet.pdf') === 'time', '/time/sheet.pdf is a page under the « time » right');
$check(!is_file($app . '/App/Views/workshop/timesheet.twig') && !method_exists(App\Controllers\Web\Workshop\WorkshopUiController::class, 'timesheet'), 'HTML timesheet and its controller method removed');
$exec = $src('public/assets/js/workshop/execution.js');
$check(!str_contains($exec, "'hours']") && !str_contains($exec, 'async function hours') && str_contains($exec, "/time/month") && str_contains($exec, "location.hash === '#hours'"), 'Tablety: « hours » tab is a link to /time/month (#hours redirected)');
$check(!str_contains($exec, '/workshop/timesheet') && !str_contains($exec, "t('open_kiosk')"), 'Tablety: no link to the old sheet, no second « open tablet » button');

$sheet = [
    'days' => [
        ['date' => '2026-11-10', 'open' => false, 'night_hours' => 8.0, 'day_note' => null],
        ['date' => '2026-11-12', 'open' => false, 'night_hours' => 1.5, 'day_note' => 'Wizyta u lekarza'],
        ['date' => '2026-11-12', 'open' => true, 'night_hours' => 3.0, 'day_note' => ''],
    ],
    'weeks' => [['week' => 46, 'from' => '2026-11-09', 'to' => '2026-11-15', 'hours' => 18.5, 'night_hours' => 9.5]],
    'totals' => ['night_hours' => 9.5, 'signed' => 1, 'signed_in' => 2],
    'night_window' => '21:00–05:00',
    'month_signature' => ['id' => 7, 'signed_at' => '2026-11-30 17:02:00', 'sha256' => str_repeat('a', 64)],
];
$x = TimeSheetPdf::tabletExtras($sheet);
$check($x['night'] === ['2026-11-10' => 8.0, '2026-11-12' => 1.5] && $x['night_total'] === 9.5, 'PDF extras: night hours per day (open clocks excluded) and total');
$check($x['notes'] === ['2026-11-12' => ['Wizyta u lekarza']] && str_contains($x['weeks'][0], 'tydz. 46 (09.11–15.11) 18,50 h, w nocy 9,50 h'), 'PDF extras: day note and week subtotal');
$check($x['signed_in'] === 2 && $x['signed_out'] === 1 && $x['clocks'] === 3, 'PDF extras: tablet signatures counted');

// Rendu réel d'une page A4 (TCPDF) avec les ajouts et une signature PNG.
$png = (function (): string {
    $im = imagecreatetruecolor(60, 20);
    imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
    imageline($im, 2, 15, 58, 4, imagecolorallocate($im, 0, 0, 0));
    ob_start(); imagepng($im); return (string) ob_get_clean();
})();
$s = ['employee' => ['name' => 'Osoba Test', 'group' => 'Pieczywo'], 'month' => '2026-11', 'label' => 'listopad 2026',
    'rules' => ['company' => 'SL Food', 'day_plan' => 480, 'week_plan' => 2400, 'tolerance' => 15, 'recovery_months' => 3],
    'rows' => [
        ['dow' => 'wt', 'date' => '2026-11-10', 'in' => '21:00', 'out' => '07:00', 'worked' => 600, 'overtime' => 120, 'reason' => 'zamówienie', 'validated' => ['at' => '2026-11-11 09:00:00'], 'workday' => true],
        ['dow' => 'cz', 'date' => '2026-11-12', 'in' => '14:00', 'out' => '22:30', 'worked' => 510, 'overtime' => 0, 'reason' => '', 'validated' => null, 'workday' => true],
    ],
    'totals' => ['worked' => 1110, 'overtime' => 120, 'leave' => 0, 'l4' => 0, 'wn' => 0, 'wn_minutes' => 0, 'other' => 0, 'days' => 2],
    'bank' => ['bank' => 120, 'deadline' => null]];
$pdfObj = new App\Services\Utils\TCPDFService('P', 'mm', 'A4', true, 'UTF-8', false);
$page = Closure::bind(fn($pdf, $s, $tab) => $this->page($pdf, $s, $tab), (new ReflectionClass(TimeSheetPdf::class))->newInstanceWithoutConstructor(), TimeSheetPdf::class);
$tab = $x + ['month_signature_png' => $png];
try {
    $page($pdfObj, $s, $tab);
    $out = $pdfObj->Output('', 'S');
    $check(str_starts_with($out, '%PDF') && strlen($out) > 5000, 'A4 time card renders with night hours, notes, weeks and the month signature image');
} catch (Throwable $e) {
    $check(false, 'A4 time card renders: ' . $e->getMessage());
}
$pdfOld = new App\Services\Utils\TCPDFService('P', 'mm', 'A4', true, 'UTF-8', false);
$page($pdfOld, $s, null);
$check(str_starts_with($pdfOld->Output('', 'S'), '%PDF'), 'A4 time card still renders without tablet data');
$tcpdf = $src('App/Services/Utils/TCPDFService.php');
$check(str_contains($tcpdf, 'public function brandSignatures(array $labels, array $images = []): void'), 'brandSignatures: optional images, backward compatible');

// --- Lot F n° 16 : « Otwórz tablet biurowy » seulement dans Tablety -----------------------------------------------
$office = [];
foreach (PageTabs::GROUPS as $key => $g) foreach ($g['tabs'] as $tab) if ($tab[0] === '/tablet/office') $office[] = $key;
$check($office === ['tablets'], '« Otwórz tablet biurowy » only in the Tablety group');
$check(in_array(['/workshop/execution', 'Tablety i PIN', 'bi-tablet'], PageTabs::GROUPS['tablets']['tabs'], true), 'Tablety: entry renamed « Tablety i PIN »');

// --- B-19 / lot F n° 9 : factures fournisseurs ----------------------------------------------------------------------
$fin = $src('public/assets/js/workshop/finance.js');
$check(str_contains($fin, "el.dataset.supply === '1'") && str_contains($fin, '!IN_SUPPLY && w && v.ready.length') && str_contains($fin, 'w && !IN_SUPPLY ?'), 'Finanse: mapping, approval and price decisions only when the user cannot open Zaopatrzenie');
$check(str_contains($fin, 'data-classify'), 'Finanse: cost allocation (service / reject) kept');
$check(str_contains($src('App/Views/workshop/finance.twig'), 'data-supply=') && str_contains($src('App/Controllers/Web/Workshop/WorkshopUiController.php'), "canSee(\$userId, '/workshop/supply')"), 'Finanse: access to Zaopatrzenie computed by the controller (no right changed)');

// --- B-21 : primes, page de référence Premie zespołów -------------------------------------------------------------
$time = $src('public/assets/js/workshop/time.js');
$check(str_contains($time, 'const B = D.show_bonuses && !REF;') && str_contains($time, '/staff/team-bonus'), 'Czas pracy › Koszty i premie: link to Premie zespołów instead of the same figures');
$ov = $src('App/Views/employee/production/overview.twig');
$check(!str_contains($ov, 'Premia / osobę') && !str_contains($ov, 'e.bonus_pln') && !str_contains($ov, 'e.model_pln') && str_contains($ov, '/staff/team-bonus'), 'Pracownicy produkcji: no second « premia na osobę », link to Premie zespołów');
$check(str_contains($ov, 'data-field="bonus_pct"') && str_contains($ov, 'data-field="bonus_eligible"'), 'Pracownicy produkcji: pool % and bonus eligibility still editable');
$tb = $src('App/Views/staff/team_bonus.twig');
$check(str_contains($tb, 'g.team.rows') && str_contains($tb, 'Pracownicy produkcji'), 'Premie zespołów: [449] people of Pracownicy produkcji per group kept');

// --- B-23 / B-32 / B-43 : clôture du mois ---------------------------------------------------------------------------
$calc = $src('App/Views/production/cost_calculator/show.view.php');
$check(!str_contains($calc, 'lockMonth') && !str_contains($calc, 'unlockMonth') && !str_contains($calc, 'ZAMKNIĘTY') && str_contains($calc, '#mc-close'), 'Calculator: no own close / reopen, link to step 8');
$calcHead = substr($calc, strpos($calc, '<div class="page-heading">'), strpos($calc, '<section class="section">') - strpos($calc, '<div class="page-heading">'));
$check(substr_count($calcHead, 'btn btn-primary') === 1 && !str_contains($calcHead, 'btn-success') && str_contains($calcHead, 'Pobierz kartony z WDT'), 'Calculator header: one primary action, clear labels');
$check(!str_contains($calc, 'function toast(msg){ alert(msg); }'), 'Calculator: non-blocking messages');
$mc = $src('App/Views/production/month_close.twig');
$check(str_contains($mc, 'data-mc-action="unlock"') && str_contains($src('public/assets/js/pages/month-close.js'), '/unlock`'), 'Zamknięcie miesiąca: reopen in step 8');
$check(!str_contains($mc, 'z 8 kroków gotowe') && str_contains($mc, '(gotowe)'), 'Zamknięcie miesiąca: progress shown once, steps announced in words');

// --- B-42 / B-39 / lot F n° 14 : fiches salarié ---------------------------------------------------------------------
$del = $src('App/Views/employee/production/delete.view.php');
$check(!str_contains($del, '/Employee/production') && str_contains($del, 'Imię') && !str_contains($del, 'for="id_category"') && str_contains($del, 'confirm('), 'Delete employee: no dead link, labels fixed, consequence and confirmation');
$edit = $src('App/Views/employee/production/edit.view.php');
$check(str_contains($edit, '<button class="btn btn-primary">Zapisz</button>') && str_contains($edit, '/workshop/execution#people') && !str_contains($edit, '#hours'), 'Edit employee: « Zapisz », PIN in one place (Tablety i PIN)');
foreach (['App/Views/production/month_close.twig', 'App/Views/employee/production/new.view.php'] as $f) {
    $check(!preg_match('/Budżet(?:u|em)? personelu|z budżetu/u', preg_replace('/\/\*.*?\*\//s', '', $src($f))), "{$f}: no « Budżet personelu » page name");
}

// --- B-50 / B-51 / B-55 / B-54 / B-47 : tablettes -------------------------------------------------------------------
foreach (glob($app . '/App/Views/workshop/*.twig') as $f) {
    $t = (string) file_get_contents($f);
    $b = basename($f);
    if (str_contains($t, 'user-scalable=no') || str_contains($t, 'maximum-scale=1')) $check(false, "{$b}: zoom blocked");
    if (preg_match('/<(?:div|main) id="tfb(?!TaskMsgs)\w+"[^>]*aria-live/', $t)) $check(false, "{$b}: aria-live on the whole app");
    if (str_contains($t, 'Chargement')) $check(false, "{$b}: French loading text");
}
$check(true, 'tablets: zoom allowed, no app-wide aria-live, Polish loading text');
$kiosk = $src('public/assets/js/workshop/kiosk.js');
$check(str_contains($kiosk, 'aria-selected="${k === active}" aria-label="${esc(t(label))}"') && substr_count($kiosk, "data-lang aria-label=") === 2, 'Group tablet: tabs and language chip have an accessible name');
$check(str_contains($src('public/assets/css/packing.css'), 'label.rc-in:focus-within') && !str_contains($src('public/assets/css/packing.css'), 'min-height: 38px'), 'Packing: visible focus, 48 px targets');
$kcss = $src('public/assets/css/kiosk.css');
$check(str_contains($kcss, '--k-bg: #faf7f2') && !str_contains($kcss, 'backdrop-filter') && !preg_match('/font-weight: (500|600|650)\b/', $kcss), 'Kiosk CSS: DS tokens, no glass blur, weights 400/700');
$check(str_contains($src('App/Views/layouts/base.twig'), '<div id="snackbar" role="status" aria-live="polite"></div>'), 'Snackbar is a status live region');

// --- B-41 / B-53 / B-29 / B-30 / B-34 / B-49 / B-52 ---------------------------------------------------------------
$fu = $src('App/Views/production/_follow_up.twig');
$check(str_contains($fu, 'krytyczna') && !str_contains($fu, '{{ c.severity }}</span>') && !str_contains($fu, '🤖') && !str_contains($fu, '<tfoot>'), 'Follow-up: Polish NC severity, no emoji, no repeated totals');
foreach (['public/assets/js/workshop/gantt.js', 'public/assets/js/workshop/sheet.js', 'public/assets/js/workshop/workstations.js', 'public/resources/lang/ui/pl/gantt.json'] as $f) {
    $check(!preg_match('/[\x{1F69A}\x{1F4E6}\x{1F916}]/u', $src($f)), "{$f}: no truck / box / robot emoji");
}
$check(substr_count($src('App/Views/workshop/traceability.twig') . $src('App/Views/production/lot_control.twig'), 'Ekran tabletu') === 0 && substr_count($src('App/Views/workshop/_trace_tabs.twig'), 'Ekran tabletu') === 1, 'Traceability: one « Ekran tabletu » button in the shared tabs');
$check(!str_contains($src('App/Views/stock/movements.twig'), '.sl-table{') && str_contains($src('public/assets/css/atelier.css'), '.lc-table, .sl-table, .sp-table {'), 'One data-table style in atelier.css');
$check(!str_contains($src('public/assets/css/atelier.css'), 'color: #8a8379;') && !str_contains($src('App/Views/production/lot_control.twig'), '#a39a92'), 'Low-contrast greys replaced');

// --- Gabarits Twig touchés : compilation ----------------------------------------------------------------------------
if (!function_exists('day_label_pl')) { function day_label_pl($d) { return (string) $d; } }
$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader($app . '/App/Views'), ['autoescape' => 'html']);
$twig->addExtension(new Twig\Extension\DebugExtension());
$twig->addExtension(new App\Core\Twig\AppExtension([]));
$bad = [];
foreach (['workshop/execution.twig', 'workshop/finance.twig', 'workshop/kiosk.twig', 'workshop/packing.twig', 'workshop/driver.twig', 'workshop/office.twig',
    'workshop/quality.twig', 'workshop/gantt.twig', 'workshop/traceability.twig', 'workshop/_trace_tabs.twig', 'workshop/_lot_trace.twig', 'workshop/group_orders.twig',
    'employee/production/overview.twig', 'staff/team_bonus.twig', 'production/month_close.twig', 'production/_follow_up.twig', 'production/lot_control.twig',
    'stock/movements.twig', 'stock/movement_product.twig', 'hr/index.twig', 'layouts/base.twig', 'layouts/bare.twig'] as $t) {
    try { $twig->compileSource($twig->getLoader()->getSourceContext($t)); } catch (Throwable $e) { $bad[] = $t . ' : ' . $e->getMessage(); }
}
$check($bad === [], 'touched Twig templates compile' . ($bad ? ' — ' . implode(' ; ', $bad) : ''));

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
