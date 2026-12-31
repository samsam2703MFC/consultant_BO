#!/usr/bin/env php
<?php
declare(strict_types=1);
// Dołączany też przez Bin/poller.php (POLLER_SCRIPT), które uruchamia cron serwera.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Services\Cron\CronRunService;
use App\Services\Cron\CronSkippedException;
use Dotenv\Dotenv;

$root = dirname(__DIR__);
if (file_exists($root . '/.env')) {
    Dotenv::createImmutable($root)->safeLoad();
}

$container = require __DIR__ . '/../App/Core/bootstrap.php';
// [295] Interrupteur des envois automatiques (Ustawienia › Parametry, system.auto_send) : à 0, ce script ne fait rien.
if (App\Core\AutoSend::skip(defined('POLLER_SCRIPT') ? POLLER_SCRIPT : 'monitored_poller')) exit(0);
// Ten ERP obsługuje sklepy ? (Ustawienia › Parametry, shops.collector) : sklep oddaje zamówienie tylko raz, jednemu ERP.
if (App\Core\ShopCollector::skip(defined('POLLER_SCRIPT') ? POLLER_SCRIPT : 'monitored_poller')) exit(0);
$runner = $container->get(CronRunService::class);

// Każdy import ma własny wpis w historii (orders_import, complaints_import) ; kod wyjścia 1, gdy choć jeden się nie udał.
exit($runner->run('poller', static function () use ($container, $runner): void {
    $lock = fopen(sys_get_temp_dir() . '/orders_collector.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        foreach (['orders_import', 'complaints_import'] as $job) {
            $runner->track($job, static function (): never { throw new CronSkippedException('POLLER_BUSY'); });
        }
        if ($lock) fclose($lock);
        throw new CronSkippedException('Another poller instance is already running.');
    }

    try {
        $errors = [];
        foreach ([
            'order' => ['orders_import', \App\Services\Client\Order\OrderCollectorService::class],
            'complaint' => ['complaints_import', \App\Services\Client\Complaint\ComplaintCollectorService::class],
        ] as $name => [$job, $collector]) {
            try {
                $run = $runner->track($job, static fn() => $container->get($collector)->runCollector(50));
                // Tylko liczniki i kody (CollectorRunReport) : bez treści, adresów i komunikatów wyjątków.
                $summary = json_encode($run['result'] ?? ['ok' => false], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                error_log(date('Y-m-d H:i:s') . ' [poller:' . $name . '] ' . $summary);
                if (!$run['ok']) $errors[] = $name . ': ' . $summary;
            } catch (Throwable) {
                $errors[] = $name . ': COLLECTOR_EXCEPTION';
            }
        }
        try {
            $runner->purge();
        } catch (Throwable $exception) {
            error_log(date('Y-m-d H:i:s') . ' [poller:purge] ' . $exception->getMessage());
        }

        if ($errors !== []) {
            throw new RuntimeException(implode(' | ', $errors));
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}, [], !defined('POLLER_SCRIPT')));
