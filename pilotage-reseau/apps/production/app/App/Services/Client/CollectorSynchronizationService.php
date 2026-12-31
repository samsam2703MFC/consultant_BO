<?php
declare(strict_types=1);

namespace App\Services\Client;

use App\Services\Client\Complaint\ComplaintCollectorService;
use App\Services\Client\Order\OrderCollectorService;
use App\Services\Cron\CronRunService;

/**
 * Les boutons « Pobierz zamówienia » et « Pobierz nowe » : le même passage que le cron (Bin/poller.php), écrit dans le même
 * historique (cron_runs) et sous le même verrou — un clic et le cron n'importent jamais en même temps. Rend, avec l'issue du
 * passage, le bilan en clair du collecteur ('report') pour l'écran.
 */
final class CollectorSynchronizationService
{
    public function __construct(
        private CronRunService $runs,
        private OrderCollectorService $orders,
        private ComplaintCollectorService $complaints,
    ) {}

    /** @return array{run_id:int, status:string, ok:bool, result:mixed, report:array} result['busy'] : un autre passage est en cours */
    public function orders(?int $userId = null): array
    {
        return $this->runs->track('orders_import', fn() => $this->orders->runCollector(), ['source' => 'manual', 'user_id' => $userId], true)
            + ['report' => $this->orders->lastReport()];
    }

    /** @return array{run_id:int, status:string, ok:bool, result:mixed, report:array} */
    public function complaints(?int $userId = null): array
    {
        return $this->runs->track('complaints_import', fn() => $this->complaints->runCollector(), ['source' => 'manual', 'user_id' => $userId], true)
            + ['report' => $this->complaints->lastReport()];
    }
}
