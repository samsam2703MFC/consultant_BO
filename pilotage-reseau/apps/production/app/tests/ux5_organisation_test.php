<?php
/**
 * [457] Audit UX du 04.12.2026, lot 5, domaine D (organisation, réglages, tableaux de bord, audits, utilisateurs, gabarit
 * commun) : contrôles statiques, sans base. Pages fusionnées = redirections (requête conservée par App), droits inchangés,
 * gabarits Twig compilables.
 *
 *   php tests/ux5_organisation_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';

use App\Core\Web\PageAccess;
use App\Core\Web\PageTabs;
use App\Core\Web\Rail;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$all = FastRoute\simpleDispatcher(require __DIR__ . '/../App/Core/Routes/routes.php');
$handler = fn(string $path, string $method = 'GET') => ($r = $all->dispatch($method, $path))[0] === FastRoute\Dispatcher::FOUND ? $r[1] : null;
$src = fn(string $f) => (string) file_get_contents(__DIR__ . '/../' . $f);

$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader(__DIR__ . '/../App/Views'), ['autoescape' => 'html', 'debug' => true]);
$twig->addExtension(new Twig\Extension\DebugExtension());
$twig->addExtension(new App\Core\Twig\AppExtension([]));
$compiles = function (string $t) use ($twig): bool {
    try { $twig->load($t); return true; } catch (Throwable $e) { echo "     {$t} : {$e->getMessage()}\n"; return false; }
};

// --- D-16 : Kontrola, Kto co zrobił, Zadania zespołu, Raport stanowisk → un écran « Zadania zespołu » (?tab=).
foreach (['/control' => 'dzis', '/organization/execution' => 'stanowiska', '/organization/position-report' => 'raport'] as $old => $tab) {
    $check(($handler($old)['redirect'] ?? null) === '/organization/team-tasks?tab=' . $tab, "D-16 {$old} → Zadania zespołu ?tab={$tab}");
}
$check(($handler('/organization/team-tasks')['method'] ?? null) === 'index' && ($handler('/ajax/organization/execution')['method'] ?? null) === 'executionData'
    && ($handler('/ajax/organization/execution/remind/5', 'POST')['method'] ?? null) === 'remindTask' && ($handler('/ajax/organization/team-tasks/remind', 'POST')['method'] ?? null) === 'remind',
    'D-16 page and its calls (data, Przypomnij) kept');
// Droits inchangés : la page = droit « execution » ; Dziś et Raport = administrateur et CEO (catalogue inchangé).
$check(PageAccess::keyFor('/organization/team-tasks') === 'execution' && PageAccess::keyFor('/organization/execution') === 'execution'
    && PageAccess::keyFor('/control') === 'control' && PageAccess::adminOnly('control') && PageAccess::keyFor('/organization/position-report') === 'position_report'
    && PageAccess::adminOnly('position_report') && PageAccess::ceoSees('control') && PageAccess::ceoSees('position_report'), 'D-16 rights catalogue unchanged');
$ctl = $src('App/Controllers/Web/Organization/TeamTasksController.php');
$check(substr_count($ctl, '$this->control->allowed($userId)') === 2 && str_contains($ctl, "'dzis' => ['c' => \$this->control->overview(\$userId)]")
    && str_contains($ctl, "'raport' => ['r' => \$this->report->report(\$userId)]"), 'D-16 Dziś and Raport only for admin / CEO (services check again)');
$check(!isset(Rail::ITEMS['control']) && Rail::itemFor('/control') === 'team_tasks' && Rail::itemFor('/organization/position-report') === 'team_tasks'
    && !isset(PageTabs::GROUPS['team_tasks']), 'D-16 one rail entry, no tab group');
$check(!is_file(__DIR__ . '/../App/Controllers/Web/Organization/ControlController.php') && !is_file(__DIR__ . '/../App/Views/organization/execution.twig'), 'D-16 old pages removed');
$view = $src('App/Views/organization/team_tasks.twig');
$check(str_contains($view, '<h1>Zadania zespołu</h1>') && str_contains($view, "organization/_tt_control.twig") && str_contains($view, "organization/_tt_report.twig")
    && str_contains($view, 'id="execApp"') && str_contains($view, 'id="ttApp"'), 'D-16 one screen, four views');
$check(str_contains($src('public/assets/js/organization/execution.js'), "'?tab=stanowiska&view='") && str_contains($src('public/assets/js/organization/team-tasks.js'), "'?tab=zadania'"),
    'D-16 period switch keeps the view in the address');
$check(str_contains($src('App/Views/organization/_tt_control.twig'), 'Odblokuj') && str_contains($src('App/Views/organization/_tt_control.twig'), 'data-remind')
    && !str_contains($src('App/Views/organization/_tt_control.twig'), 'kw-btn pri'), 'D-16 Odblokuj / Przypomnij kept, no extra primary button');
foreach (['organization/team_tasks.twig', 'organization/_tt_control.twig', 'organization/_tt_report.twig'] as $t) $check($compiles($t), "{$t} compiles");

// --- D-15 : Aktywność w ERP et Licznik stron → un écran (deux vues), droits et journaux inchangés.
$act = $src('App/Controllers/Web/Organization/ActivityController.php');
$pu = $src('App/Controllers/Web/Settings/PageUsageController.php');
$check(str_contains($act, "canSee(\$this->userId(), '/settings/page-usage')") && str_contains($act, "'tab' => 'strony'"), 'D-15 « Strony i profile » view inside Aktywność, only for who saw the counter');
$check(str_contains($pu, "canSee(\$userId, '/organization/activity')") && str_contains($pu, "/organization/activity?tab=strony"), 'D-15 /settings/page-usage → Aktywność for who sees it, same view otherwise');
$check(PageAccess::keyFor('/settings/page-usage') === 'settings' && PageAccess::keyFor('/organization/activity') === 'activity' && PageAccess::adminOnly('activity'), 'D-15 rights unchanged');
$check(!isset(PageTabs::GROUPS['activity']) && Rail::itemFor('/settings/page-usage') === 'activity', 'D-15 no tab group, old address highlighted');
$check(str_contains($src('App/Core/App.php'), 'PageViewRepository::class)->hit(') && str_contains($src('App/Services/Organization/ActivityService.php'), 'addView('), 'D-15 both logs kept (no data removed)');
foreach (['organization/activity.twig', 'settings/_page_usage.twig', 'settings/page_usage.twig'] as $t) $check($compiles($t), "{$t} compiles");

// --- D-17, D-32, D-33 : une fiche utilisateur (onglets Konto / Stanowisko i zadania), une liste, textes justes.
$card = $src('App/Views/user/_card.view.php');
$check(str_contains($card, "'/users/' . \$cid . '/edit'") && str_contains($card, "'/organization/users/' . \$cid") && str_contains($card, 'PageAccess::visible($href)')
    && str_contains($src('App/Views/user/edit.view.php'), "\$this->view('user/_card'") && str_contains($src('App/Views/organization/user.twig'), 'Stanowisko i zadania</a>'),
    'D-17 one card, two tabs, each shown only to who sees its page');
$check(PageAccess::keyFor('/users/5/edit') === 'settings' && PageAccess::keyFor('/organization/users/5') === 'positions', 'D-17 rights unchanged');
$check(!str_contains($src('App/Views/organization/positions.twig'), 'Użytkownicy ERP') && !str_contains($src('App/Views/organization/positions.twig'), 'data-assign')
    && str_contains($src('App/Views/user/overview.view.php'), 'Stanowisko'), 'D-17 one list (with the position), position set in one place (card)');
foreach (['edit', 'delete', 'overview', 'new'] as $v) {
    $t = $src("App/Views/user/{$v}.view.php");
    $check(!str_contains($t, 'Produkt nie istnieje') && !str_contains($t, '>Dashboard<') && !str_contains($t, '<option value="2">T</option>'), "D-33 user/{$v} : no wrong text, no English breadcrumb, no « T » permission");
}
$check(str_contains($src('App/Views/user/overview.view.php'), 'Brak użytkowników') && !str_contains($src('App/Views/user/overview.view.php'), 'btn-warning'), 'D-32/D-33 list : empty state, no edit / delete buttons per row');
$check(!str_contains($src('App/Services/User/UserService.php'), "errors['phone']") && !preg_match('/id="phone"[^>]*required/', $src('App/Views/user/edit.view.php')), 'D-33 phone optional');
$check(str_contains($src('App/Views/user/edit.view.php'), 'name="permission" value="<?= htmlspecialchars('), 'D-33 permission value kept (hidden), no meaningless field');
$check(!str_contains($src('App/Views/organization/_board.twig'), 'window.prompt(\'Dlaczego') || str_contains($src('App/Views/organization/_board.twig'), 'Swal.fire'), 'D-41 skip reason in an ERP dialog');
foreach (['organization/positions.twig', 'organization/user.twig', 'organization/_board.twig'] as $t) $check($compiles($t), "{$t} compiles");

// --- Lot F n° 15, D-18, D-54 : hub Ustawienia = seulement les réglages sans entrée de rail ; une entrée « Parametry ».
$cards = (new ReflectionClass(App\Controllers\Web\Settings\SettingsHubController::class))->getConstant('CARDS');
$hubLinks = array_merge(...array_map(fn($c) => array_column($c[2], 0), array_values($cards)));
$inRail = array_filter($hubLinks, fn($l) => Rail::itemFor(strtok(strtok($l, '?'), '#')) !== 'settings');
$check($inRail === [], 'F-15 hub : no link that already has its own rail entry (' . implode(', ', $inRail) . ')');
$check(count(array_filter($hubLinks, fn($l) => str_starts_with($l, '/other-settings'))) === 1 && !in_array('/settings/languages', $hubLinks, true), 'D-18 one « Parametry » entry, no Języki twice');
foreach (['/communication/document-templates', '/communication/distribution', '/workshop/workstations', '/workshop/data-sheet'] as $l) $check(in_array($l, $hubLinks, true), "F-15 {$l} kept (no other entry)");
$other = $src('App/Views/settings/settings.view.php');
$check(substr_count($other, 'data-params-form') === 3 && str_contains($src('public/assets/js/pages/all-params.js'), "form[data-params-form] [name]"), 'D-18 a parameter is editable once on the page');
$check(!str_contains($other, 'btn-primary') && !str_contains($other, 'dostępnie') && !str_contains($other, '/settings/languages') && substr_count($other, 'Potwierdzenie') >= 3, 'D-31/D-34 Parametry : no bordeaux buttons, admin tools confirmed, no typo, no Języki link');
// D-19, D-20, D-50
$check(($handler('/devices/logs')['redirect'] ?? null) === '/devices' && !is_file(__DIR__ . '/../App/Views/integration/api_device/logs.view.php')
    && !str_contains($src('App/Views/integration/api_device/overview.view.php'), 'Device ID</th>'), 'D-19/D-50 empty logs page removed, labels in Polish');
$check(substr_count($src('App/Views/settings/ksef_purchase_invoices.view.php'), 'btn btn-primary') === 1, 'D-20 KSeF : one primary action (search)');
$check($compiles('settings/hub.twig'), 'settings/hub.twig compiles');

// --- Gabarit commun : D-29 (h1, titre avant les onglets), D-30, D-36 à D-40, D-43, D-53.
$base = $src('App/Views/layouts/base.twig');
$check(strpos($base, '{{ page_heading_html|page_h1 }}') < strpos($base, '{{ page_tabs_html(page_day) }}'), 'D-29 page title before the tabs');
$check(App\Core\Twig\AppExtension::pageH1('<div class="page-title"><h3 class="x">Tytuł</h3><h3>b</h3></div>') === '<div class="page-title"><h1 class="x">Tytuł</h1><h3>b</h3></div>'
    && App\Core\Twig\AppExtension::pageH1View('<div class="card"><h3>a</h3></div>') === '<div class="card"><h3>a</h3></div>'
    && str_contains(App\Core\Twig\AppExtension::pageH1View('<div class="page-heading"><div class="page-title"><div class="row"><div><h3>U</h3>'), '<h1>U</h1>'), 'D-29 first title h3 → h1 (Twig and .view.php)');
$layout = $src('public/assets/js/at-layout.js');
foreach (['App/Views/layouts/base.twig', 'App/Views/page_components/header.view.php', 'App/Views/layouts/bare.twig'] as $f) {
    $t = $src($f);
    $check(str_contains($t, 'assets/js/at-layout.js') && !str_contains($t, 'DISABLE ENTER') && !str_contains($t, '#4cd038'), "D-30/D-38/D-40 {$f} : shared script, no global Enter block, no off-system colours");
}
$check(!str_contains($src('App/Views/page_components/footer.view.php'), '#ff6666') && str_contains($src('App/Views/page_components/footer.view.php'), 'role="status"') && str_contains($base, 'role="status"'), 'D-40 snackbar announced');
$check(str_contains($layout, "(form.getAttribute('method') || '').toLowerCase() === 'post'") && str_contains($layout, '[data-no-enter]') && str_contains($layout, "role', resp ? 'status' : 'alert'"), 'D-38/D-40 Enter rule and accessible message');
$check(substr_count($base, '</div>') - substr_count($base, '<div') === 0, 'D-30 base.twig : balanced div');
$nav = $src('App/Views/page_components/navbar.twig');
$check(str_contains($nav, 'aria-label="Pokaż menu"') && !str_contains($nav, 'Toggle navigation') && !str_contains($nav, 'Mój profil') && !str_contains($src('App/Views/page_components/sidebar.twig'), 'data-feather')
    && str_contains($src('App/Views/page_components/sidebar.twig'), 'aria-label="Zamknij menu"'), 'D-39 named controls, no dead link, no empty Feather button');
$check(!str_contains($nav, 'data-profit') && !str_contains($nav, "'/client-orders'") && str_contains($nav, '/test-products/new'), 'D-26 top bar : only action shortcuts');
$login = $src('App/Views/auth/login.view.php');
$check(!str_contains($login, "old_value('password')") && substr_count($login, 'autocomplete="current-password"') === 1 && str_contains($login, 'for="loginField"')
    && !str_contains($login, 'Connexion') && !str_contains($login, 'Serveur de test') && !str_contains($login, 'auth-subtitle'), 'D-36/D-37 login : one form, labels, autocomplete, password never refilled, Polish');
$check(str_contains($src('../deploy/server.sh'), '>Wejdź<'), 'D-36 deploy check knows the Polish button');
$check(!str_contains($src('App/Views/404.view.php'), 'View file not found'), 'D-36 404 in Polish');
$check(str_contains($src('App/Views/organization/task_required.twig'), 'layouts/bare.twig') && !str_contains($src('App/Views/organization/task_required.twig'), 'alert('), 'D-53 blocked ERP : page without menu ; D-41 no alert()');
$check(!str_contains($src('App/Views/page_components/_sop_button.twig'), 'box-shadow') && !str_contains($src('App/Views/page_components/_sop_button.twig'), 'font-weight:700'), 'D-43 SOP button secondary');
foreach (['layouts/base.twig', 'layouts/bare.twig', 'page_components/navbar.twig', 'page_components/sidebar.twig', 'page_components/_sop_button.twig', 'organization/task_required.twig'] as $t) $check($compiles($t), "{$t} compiles");

// --- Tableaux de bord : D-22 à D-28, D-42, D-47, D-49, lot F n° 18.
$today = $src('App/Views/dashboard/dashboard.twig');
$check(!str_contains($today, 'at-today-profit-table') && str_contains($today, 'poniżej celu') && str_contains($today, '/dashboard#grupy'), 'D-22 /today : one summary line instead of the group table');
$check(!str_contains($today, 'Najbliższa wysyłka') && str_contains($today, '{% if hide_todo %}') && str_contains($today, 'data-skip=')
    && str_contains($src('public/assets/js/notifications.js'), 'banner.dataset.skip'), 'D-23 /today : complaints and next shipment once, urgent strip without « Do zrobienia » items');
$check(!str_contains($today, 'at-count is-todo') && !str_contains($today, 'at-asst-btn') && str_contains($today, 'tag-warn'), 'D-24/D-42 /today : no counters in the header, assistant button neutral with a word');
$check(!str_contains($src('App/Views/dashboard/_period.twig'), '<table') && str_contains($src('App/Views/dashboard/results.twig'), '<summary>Jak liczone</summary>'), 'D-25 period list, explanations folded');
$check(!str_contains($src('App/Views/dashboard/profitability.twig'), 'at-dash-more') && !str_contains($src('App/Views/dashboard/groups.twig'), 'Wynik i produkcja grup (miesiące)'), 'D-26 no links doubling the tabs');
$tabs = array_column(PageTabs::GROUPS['profitability']['tabs'], 1, 0);
$check($tabs['/dashboard'] === 'Rentowność' && $tabs['/dashboard/results'] === 'Wynik i produkcja grup' && $tabs['/dashboard/groups'] === 'Rentowność grup : tydzień'
    && str_contains($src('App/Views/dashboard/groups.twig'), '<h1>Rentowność grup : tydzień</h1>') && str_contains($src('App/Views/dashboard/results.twig'), 'Wynik i produkcja grup</h3>'), 'D-27 tab label = page title');
foreach (['results', 'monthly_report', 'groups'] as $v) $check(!str_contains($src("App/Views/dashboard/{$v}.twig"), 'Marża brutto') && !str_contains($src("App/Views/dashboard/{$v}.twig"), 'Marża wyniku'), "D-28 {$v} : one word per margin");
$check(str_contains($src('App/Views/dashboard/groups.twig'), 'Marża działu</th>'), 'D-28/F-18 groups : « Marża działu » (same rule as Wynik i produkcja grup)');
$check(!str_contains($src('App/Views/dashboard/monthly_report.twig'), 'onchange=') && substr_count($src('App/Views/dashboard/monthly_report.twig'), 'btn btn-primary') === 1 && !str_contains($src('App/Views/dashboard/monthly_report.twig'), 'Rapport mensuel'), 'D-47 monthly : no auto-submit select, one primary action');
$check(str_contains($src('App/Views/dashboard/profitability.twig'), 'powyżej celu') && str_contains($src('App/Views/dashboard/profitability.twig'), '> w normie'), 'D-49 state said by a word');
foreach (['dashboard/dashboard.twig', 'dashboard/profitability.twig', 'dashboard/results.twig', 'dashboard/groups.twig', 'dashboard/monthly_report.twig', 'dashboard/_period.twig'] as $t) $check($compiles($t), "{$t} compiles");

// --- D-27, D-31, D-36, D-46 : un nom par page, une action principale, textes polonais, styles du DS (organisation).
$check(!str_contains($src('App/Views/organization/structure.twig'), '> Stanowiska i zadania</a>') && str_contains($src('App/Views/organization/positions.twig'), '> Zadania stanowiska</a>')
    && !str_contains($src('App/Views/dashboard/dashboard.twig'), 'Protokoły zadań'), 'D-27 one name per page (Funkcje i zadania, Zadania stanowiska, Protokoły zebrań)');
$sheet = $src('App/Views/organization/position_sheet.twig');
$check(substr_count($sheet, 'btn btn-primary') === 1 && !str_contains($sheet, 'Organisation') && !str_contains($sheet, 'Contenu de la fiche'), 'D-31/D-36 position sheet : one primary action, Polish titles');
$check(!preg_match('/box-shadow:0 /', $src('App/Views/organization/structure.twig')) && !str_contains($src('App/Views/organization/structure.twig'), '#2e7d4f'), 'D-46 structure : no shadow, DS green');
$check($compiles('organization/structure.twig') && $compiles('organization/position_sheet.twig'), 'organization/structure.twig, position_sheet.twig compile');

$check(str_contains($src('App/Views/organization/positions.twig'), '?tab=kategorie') && str_contains($src('App/Controllers/Web/Organization/PositionController.php'), "'app_tab'"), 'D-45 Funkcje i zadania : tabs Stanowiska / Kategorie zadań');

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
