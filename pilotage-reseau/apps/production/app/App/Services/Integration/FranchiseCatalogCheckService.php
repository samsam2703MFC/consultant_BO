<?php
declare(strict_types=1);

namespace App\Services\Integration;

use App\Repositories\Hr\HrRepository;
use App\Services\Cron\CronRunService;
use App\Services\Notification\AppNotificationService;

/**
 * Kontrola całego katalogu sieci (tylko odczyt), z historią przebiegów : ręcznie z ustawień albo co godzinę z crona
 * (Bin/franchise_checks.php). Cron daje znać administratorom w dzwonku, tylko gdy różnic lub braków przybyło.
 */
final class FranchiseCatalogCheckService
{
    public function __construct(private FranchiseApplicationService $catalog, private CronRunService $runs,
                                private AppNotificationService $bell, private HrRepository $people)
    {
    }

    /** @return array{checked?:int, different?:int, missing?:int, failed?:int, busy?:bool} */
    public function verify(int $connectionId, array $context): array
    {
        return $this->runs->track('catalog_check', fn() => $this->catalog->checkProducts($connectionId), ['connection_id' => $connectionId] + $context, true)['result'] ?? ['busy' => true];
    }

    /** Wszystkie aktywne sieci ; błąd jednej nie zatrzymuje drugiej. @return array<int, array> id połączenia => raport */
    public function runAll(): array
    {
        $reports = [];
        foreach ($this->catalog->activeConnections() as $c) {
            $before = $this->catalog->counts($c['id']);
            try {
                $reports[$c['id']] = $report = $this->verify($c['id'], ['source' => 'cron']);
            } catch (\Throwable $e) {
                error_log('[franchise-checks] ' . get_class($e) . ' connection=' . $c['id']);
                $reports[$c['id']] = ['failed' => 1, 'error' => 'FRANCHISE_CHECK_FAILED'];
                continue;
            }
            if (($report['different'] ?? 0) > $before['different'] || ($report['missing'] ?? 0) > $before['missing']) $this->notify($c, $report);
        }
        return $reports;
    }

    private function notify(array $connection, array $report): void
    {
        try {
            foreach ($this->people->admins() as $admin) {
                $this->bell->publishForUser($admin['id'], 'franchise_catalog_check', 'warning', 'Katalog sieci ' . $connection['name'] . ' różni się od ERP',
                    sprintf('Produkty z innymi danymi niż w ERP : %d, brakujące w katalogu sieci : %d.', $report['different'], $report['missing']),
                    '/workshop/products#/?erp=all&network=' . $connection['id'] . '&catalog=' . ($report['different'] ? 'different' : 'missing'), ['connection_id' => $connection['id'], 'different' => $report['different'], 'missing' => $report['missing']],
                    sprintf('franchise_catalog:%d:%d:%s:%d:%d', $connection['id'], $admin['id'], date('Ymd'), $report['different'], $report['missing']));
            }
        } catch (\Throwable $e) {
            error_log('[franchise-checks] bell ' . get_class($e)); // kontrola jest zapisana, brak dzwonka jej nie cofa
        }
    }
}
