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

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
