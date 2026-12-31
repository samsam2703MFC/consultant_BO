<?php
declare(strict_types=1);

namespace App\Services\Integration;

use App\Repositories\Hr\HrRepository;
use App\Services\Notification\AppNotificationService;

/**
 * Kontrola godzinna cen w sklepach (tylko odczyt, Bin/franchise_checks.php) : wszystkie aktywne sieci. Administratorzy
 * dostają dzwonek tylko, gdy produktów do poprawienia przybyło.
 */
final class FranchisePriceCheckService
{
    public function __construct(private FranchisePriceScheduleService $prices, private FranchiseApplicationService $connections,
                                private AppNotificationService $bell, private HrRepository $people)
    {
    }

    /** Błąd jednej sieci nie zatrzymuje drugiej. @return array<int, array> id połączenia => raport */
    public function runAll(): array
    {
        $reports = [];
        foreach ($this->connections->activeConnections() as $c) {
            try {
                $before = $this->prices->problems($c['id']);
                $reports[$c['id']] = $report = $this->prices->checkPrices($c['id']);
                if (($report['different'] ?? 0) > $before) $this->notify($c, $report['different']);
            } catch (\Throwable $e) {
                error_log('[franchise-checks] prices ' . get_class($e) . ' connection=' . $c['id']);
                $reports[$c['id']] = ['failed' => 1, 'error' => 'FRANCHISE_CHECK_FAILED'];
            }
        }
        return $reports;
    }

    private function notify(array $connection, int $different): void
    {
        try {
            foreach ($this->people->admins() as $admin) {
                $this->bell->publishForUser($admin['id'], 'franchise_price_check', 'warning', 'Ceny w sklepach sieci ' . $connection['name'] . ' do sprawdzenia',
                    'Produkty z inną ceną niż w planie ERP albo z różnymi cenami w sklepach : ' . $different . '.',
                    '/price-lists/franchise?connection_id=' . $connection['id'] . '&status=problems', ['connection_id' => $connection['id'], 'different' => $different],
                    sprintf('franchise_prices:%d:%d:%s:%d', $connection['id'], $admin['id'], date('Ymd'), $different));
            }
        } catch (\Throwable $e) {
            error_log('[franchise-checks] bell ' . get_class($e)); // kontrola jest zapisana, brak dzwonka jej nie cofa
        }
    }
}
