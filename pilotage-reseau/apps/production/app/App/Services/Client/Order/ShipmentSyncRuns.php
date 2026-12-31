<?php
declare(strict_types=1);

namespace App\Services\Client\Order;

use App\Services\Cron\CronRunService;
use App\Services\Cron\SynchronizationStatusService;

/**
 * Passages « Wysyłka → sklep » avec leur historique (cron_runs, comme les autres synchronisations ; repris de
 * ProductionApp) : envoi de la file (shipments_export) et lecture des statuts (delivery_status_import). Le travail
 * reste celui de ShipmentOutboxDispatcher et ShipmentStatusPullService ; ici, seulement les compteurs du passage.
 * L'interrupteur system.auto_send est vérifié par les scripts, avant.
 */
class ShipmentSyncRuns
{
    private const STATUS = ['success' => 'bez błędów', 'partial_success' => 'częściowo udany', 'failed' => 'nieudany',
        'skipped' => 'pominięty', 'running' => 'w toku', 'interrupted' => 'przerwany'];
    private const COUNTERS = ['checked' => 'sprawdzone', 'delivered' => 'przyjęte przez sklep', 'sent' => 'wysłane', 'retried' => 'do ponowienia', 'failed' => 'błędy'];

    public function __construct(private CronRunService $runs, private ShipmentOutboxDispatcher $outbox, private ShipmentStatusPullService $statuses,
        private SynchronizationStatusService $history)
    {
    }

    /** Une passe de la file. @return array rapport de dispatchDue(), ou ['skipped' => …] si une autre passe tourne */
    public function export(int $limit = 50): array
    {
        $report = null;
        $this->runs->track('shipments_export', function () use ($limit, &$report): array {
            $report = $this->outbox->dispatchDue($limit);
            return $report + ['retried' => $report['postponed']];   // lignes reportées : pas encore chez la boutique
        }, [], true);
        return $report ?? ['skipped' => 'already running'];
    }

    /**
     * « W przygotowaniu » (commandes encore en attente), puis réception des livraisons ; une erreur de l'une n'arrête
     * pas l'autre. @return array{progress:array, statuses:?array} statuses null = lecture impossible
     */
    public function statuses(): array
    {
        $out = null;
        $this->runs->track('delivery_status_import', function () use (&$out): array {
            try {
                $progress = $this->statuses->pushPreparing();
            } catch (\Throwable) {
                $progress = ['error' => 'SHIPMENT_PROGRESS_UNAVAILABLE'];
            }
            $out = ['progress' => $progress, 'statuses' => null];
            $out['statuses'] = $this->statuses->run();
            return ['checked' => $out['statuses']['checked'], 'delivered' => $out['statuses']['delivered'], 'sent' => $progress['sent'] ?? 0,
                'failed' => $out['statuses']['failed'] + ($progress['failed'] ?? 1)];
        });
        return $out ?? ['skipped' => 'already running'];
    }

    /**
     * Dernier passage de chaque sens, en clair pour l'archive ; vide sans historique (migration 284 absente, aucun passage).
     * @return list<array{label:string, at:string, result:string, counters:string, ok:bool, last_success:?string}>
     */
    public function summary(): array
    {
        $out = [];
        foreach (['shipments_export' => 'Wysyłka do sklepów', 'delivery_status_import' => 'Odczyt statusów'] as $job => $label) {
            $state = $this->history->latest($job);
            if (!$state['latest']) continue;
            $run = $state['latest'];
            $counters = [];
            foreach (self::COUNTERS as $key => $word) if (($run['counters'][$key] ?? 0) > 0) $counters[] = $word . ' ' . $run['counters'][$key];
            $out[] = ['label' => $label, 'at' => $run['started_at'], 'result' => self::STATUS[$run['status']] ?? 'nieznany', 'counters' => implode(', ', $counters),
                'ok' => in_array($run['status'], ['success', 'running', 'skipped'], true), 'last_success' => $state['last_success']['started_at'] ?? null];
        }
        return $out;
    }
}
