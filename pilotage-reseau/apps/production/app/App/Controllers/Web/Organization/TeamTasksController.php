<?php
namespace App\Controllers\Web\Organization;

use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Exceptions\CustomException;
use App\Services\Organization\ControlService;
use App\Services\Organization\PositionReportService;
use App\Services\Organization\PositionTaskService;
use App\Services\Organization\TeamTasksService;
use Symfony\Component\HttpFoundation\Request;

/**
 * Zadania zespołu [232] (makiety 7 i 8) : tablica Kierownika produkcji — zadania wszystkich grup i osób, zrobione /
 * niezrobione, filtry, « Przypomnij » (osoba : dzwonek + e-mail ; grupa : komunikat na tablecie potwierdzany PIN-em).
 *
 * [457] Audit UX (D-16) : jeden ekran zamiast czterech. Dawne strony « Kontrola » (/control), « Kto co zrobił »
 * (/organization/execution) i « Raport stanowisk » (/organization/position-report) są widokami tej strony (?tab=) i
 * przekierowaniami. Uprawnienia bez zmian : strona — prawo « execution » (jak dawniej obie strony) ; widok « Dziś »
 * (dawna Kontrola) i « Raport stanowisk » — tylko administrator i profil CEO (te same sprawdzenia w usługach co dawniej).
 */
class TeamTasksController extends BaseController
{
    use JsonErrors;

    private const QUERY = ['view', 'offset', 'group', 'person', 'state', 'freq', 'category', 'q'];

    /** Widoki ekranu : klucz ?tab= => etykieta. */
    public const TABS = ['dzis' => 'Dziś — wszyscy i decyzje', 'zadania' => 'Zadania', 'stanowiska' => 'Stanowiska × dni', 'raport' => 'Raport stanowisk'];

    public function __construct(private TeamTasksService $team, private ControlService $control,
        private PositionTaskService $tasks, private PositionReportService $report)
    {
    }

    /** Widoki dostępne użytkownikowi (kolejność = kolejność zakładek). @return list<string> */
    public function tabsFor(?int $userId): array
    {
        $tabs = [];
        if ($this->control->allowed($userId)) $tabs[] = 'dzis';
        $tabs[] = 'zadania';
        $tabs[] = 'stanowiska';
        // Raport stanowisk : administrator i profil CEO (PositionReportService::report, jak dawniej) — ten sam warunek co Kontrola.
        if ($this->control->allowed($userId)) $tabs[] = 'raport';
        return $tabs;
    }

    public function index()
    {
        $userId = $this->userId();
        $tabs = $this->tabsFor($userId);
        $tab = (string) ($_GET['tab'] ?? '');
        if (!in_array($tab, $tabs, true)) $tab = $tabs[0];
        $data = ['tab' => $tab, 'tabs' => array_map(fn($k) => ['key' => $k, 'label' => self::TABS[$k]], $tabs)];
        try {
            $data += match ($tab) {
                'dzis' => ['c' => $this->control->overview($userId)],
                'stanowiska' => ['exec' => $this->tasks->execution((string) ($_GET['view'] ?? 'week'), $userId)],
                'raport' => ['r' => $this->report->report($userId)],
                default => ['data' => $this->team->board($this->query(), $userId)],
            };
            $this->view('organization/team_tasks', $data);
        } catch (CustomException $e) {
            if ((int) $e->getCode() !== 403) throw $e;
            http_response_code(403);
            $this->view('errors/not_found', ['message' => $e->getMessage(), 'back' => ['url' => '/today', 'label' => 'Dzisiaj']]);
        }
    }

    public function data()
    {
        try {
            return $this->json(['data' => $this->team->board($this->query(), $this->userId())]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function remind()
    {
        try {
            $r = $this->team->remind($this->getJson(Request::createFromGlobals()), $this->userId());
            $parts = [];
            if ($r['users']) $parts[] = $r['users'] . ' ' . ($r['users'] === 1 ? 'osoba' : 'osoby') . ' (dzwonek' . ($r['emails'] ? ' + e-mail' : '') . ')';
            if ($r['tablets']) $parts[] = $r['tablets'] . ' ' . ($r['tablets'] === 1 ? 'tablet' : 'tablety') . ' (komunikat)';
            return $this->json(['message' => 'Przypomnienie wysłane : ' . implode(', ', $parts) . '.' . ($r['skipped'] ? ' Pominięte : ' . implode(' ; ', $r['skipped']) . '.' : ''), 'data' => $r]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    private function query(): array
    {
        $q = [];
        foreach (self::QUERY as $k) if (isset($_GET[$k]) && is_string($_GET[$k])) $q[$k] = mb_substr($_GET[$k], 0, 80);
        return $q;
    }

    private function userId(): ?int
    {
        $id = user('id');
        return $id ? (int) $id : null;
    }
}
