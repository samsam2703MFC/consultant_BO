<?php
declare(strict_types=1);

// Subprocess fixture: no application bootstrap, .env, PDO connection or real HTTP.
require __DIR__ . '/../../public/vendor/autoload.php';

use App\Services\Client\CollectorRunReport;
use App\Services\Client\Order\OrderCollectorService;
use App\Services\Client\Complaint\ComplaintCollectorService;
use App\Services\Cron\CronRunService;
use App\Services\Cron\CronSkippedException;

[$script, $mode, $scenario, $lockSuffix] = $argv;
if (!in_array($mode, ['monitored', 'legacy'], true) || !preg_match('/^\/integration-poller-[a-f0-9]+\.lock$/D', $lockSuffix)) {
    throw new RuntimeException('Invalid isolated test invocation.');
}
$_ENV['APP_ENV'] = 'isolated-test';
$testLog = tempnam(sys_get_temp_dir(), 'poller-log-');
ini_set('error_log', $testLog);
set_error_handler(static function (int $severity, string $message): never { throw new RuntimeException($message); });

$pdo = new class extends PDO {
    public array $writes = [];
    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new class($this, $query) extends PDOStatement {
            public function __construct(private object $owner, private string $sql) {}
            public function fetchColumn(int $column = 0): mixed
            { return str_contains($this->sql, 'DATABASE()') ? 'isolated_poller' : 1; }
            public function execute(?array $params = null): bool
            {
                $this->owner->writes[] = ['sql' => $this->sql, 'params' => $params];
                return true;
            }
        };
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false { return $this->prepare($query); } // history columns present
    public function lastInsertId(?string $name = null): string|false { return '1'; }
};
$runner = new CronRunService($pdo);
$container = new class($scenario) {
    public array $calls = [];
    public function __construct(private string $scenario) {}
    public function get(string $class): object
    {
        $kind = $class === OrderCollectorService::class ? 'order' : 'complaint';
        if (!in_array($class, [OrderCollectorService::class, ComplaintCollectorService::class], true)) {
            throw new RuntimeException('Unexpected service requested.');
        }
        $this->calls[] = $kind;
        if ($this->scenario === 'container_throw' && $kind === 'order') { throw new RuntimeException('private fixture credentials'); }
        return new class($kind, $this->scenario) {
            public function __construct(private string $kind, private string $scenario) {}
            public function runCollector(int $limit): array
            {
                if ($limit !== 50) { throw new LogicException('Poller batch changed unexpectedly.'); }
                if ($this->scenario === $this->kind . '_throw') { throw new RuntimeException('private fixture credentials'); }
                $report = new CollectorRunReport();
                $report->increment('clients_total');
                if (in_array($this->scenario, [$this->kind . '_false', 'both_false'], true)) {
                    $report->increment('clients_failed');
                    $report->error('pull', 'HTTP_ERROR', 503);
                } else {
                    $report->increment('clients_succeeded');
                }
                return $report->toArray();
            }
        };
    }
};
try {
    if ($mode === 'legacy') { define('POLLER_SCRIPT', 'poller'); } // what Bin/poller.php does before including this file
    $file = 'monitored_poller.php';
    $source = trim((string) file_get_contents(__DIR__ . '/../../Bin/' . $file));
    $source = str_replace('/orders_collector.lock', $lockSuffix, $source);
    $expression = substr($source, strpos($source, 'exit($runner->run(') + 5, -2);
    // eval has its own import scope; reproduce the alias from the actual CLI file.
    eval('use App\\Services\\Cron\\CronSkippedException; $exitCode = ' . $expression . ';');
    $probe = fopen(sys_get_temp_dir() . $lockSuffix, 'c');
    $lockAvailable = flock($probe, LOCK_EX | LOCK_NB);
    if ($lockAvailable) { flock($probe, LOCK_UN); }
    fclose($probe);
    echo json_encode(['exit' => $exitCode, 'calls' => $container->calls, 'writes' => $pdo->writes,
        'log' => file_get_contents($testLog), 'lock_available' => $lockAvailable], JSON_THROW_ON_ERROR);
} finally {
    restore_error_handler();
    unlink($testLog);
}
