<?php
/**
 * Historique des passages « Wysyłka → sklep » (ShipmentSyncRuns, cron_runs) : envoi de la file et lecture des statuts.
 * Base SQLite en mémoire (celle de synchronization_history_test), file et boutiques remplacées : aucun réseau.
 *
 *   php tests/shipment_sync_runs_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/synchronization_history_fixture.php';

use App\Services\Client\Order\ShipmentOutboxDispatcher;
use App\Services\Client\Order\ShipmentStatusPullService;
use App\Services\Client\Order\ShipmentSyncRuns;
use App\Services\Cron\CronRunService;
use App\Services\Cron\SynchronizationStatusService;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

$db = new SynchronizationHistoryPdo();
$outbox = new class extends ShipmentOutboxDispatcher {
    public array|Throwable $next = [];
    public function __construct() {}
    public function dispatchDue(int $limit = 50): array { if ($this->next instanceof Throwable) throw $this->next; return $this->next + ['sent' => 0, 'postponed' => 0, 'failed' => 0, 'busy' => 0, 'errors' => 0]; }
};
$pull = new class extends ShipmentStatusPullService {
    public array|Throwable $progress = [], $run = [];
    public function __construct() {}
    public function pushPreparing(int $limit = self::PROGRESS_LIMIT): array { if ($this->progress instanceof Throwable) throw $this->progress; return $this->progress + ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'errors' => []]; }
    public function run(): array { if ($this->run instanceof Throwable) throw $this->run; return $this->run + ['checked' => 0, 'delivered' => 0, 'failed' => 0, 'errors' => []]; }
};
$runs = new CronRunService($db);
$sync = new ShipmentSyncRuns($runs, $outbox, $pull, new SynchronizationStatusService($db, $runs));
$last = fn(string $job) => $db->query("SELECT * FROM cron_runs WHERE job_name = '{$job}' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);

$check($sync->summary() === [], 'aucun passage : rien dans l\'archive');
$outbox->next = ['sent' => 3];
$check($sync->export() === ['sent' => 3, 'postponed' => 0, 'failed' => 0, 'busy' => 0, 'errors' => 0] && $last('shipments_export')['status'] === 'success', 'file envoyée : même rapport qu\'avant, passage noté');
$outbox->next = ['sent' => 1, 'postponed' => 2];
$sync->export();
$check($last('shipments_export')['status'] === 'partial_success' && json_decode($last('shipments_export')['result_json'], true)['retried'] === 2, 'lignes reportées : passage « partiel », pas « réussi »');
$outbox->next = new RuntimeException('adresse et clé privées');
$thrown = false;
try { $sync->export(); } catch (RuntimeException) { $thrown = true; }
$check($thrown && $last('shipments_export')['status'] === 'failed' && !str_contains(json_encode($last('shipments_export'), JSON_UNESCAPED_UNICODE), 'privées'), 'erreur : rendue au script, notée sans le message');

$pull->progress = ['sent' => 1];
$pull->run = ['checked' => 5, 'delivered' => 2];
$r = $sync->statuses();
$check($r['progress']['sent'] === 1 && $r['statuses']['checked'] === 5 && $last('delivery_status_import')['status'] === 'success', 'statuts : étapes puis réceptions');
$pull->progress = new RuntimeException('x');
$r = $sync->statuses();
$check($r['progress'] === ['error' => 'SHIPMENT_PROGRESS_UNAVAILABLE'] && $r['statuses']['checked'] === 5 && $last('delivery_status_import')['status'] === 'partial_success', 'étapes en erreur : réceptions lues quand même');
$pull->progress = [];
$pull->run = new RuntimeException('x');
$check($sync->statuses()['statuses'] === null && $last('delivery_status_import')['status'] === 'failed', 'lecture impossible : statuses = null (code 1 du script)');

$db->locks[$runs->syncLock('delivery_status_import', 'global')] = true;
$check($sync->statuses() === ['skipped' => 'already running'] && $last('delivery_status_import')['status'] === 'skipped', 'autre passage en cours : rien n\'est lancé');
$db->locks = [];

$pull->run = ['checked' => 5, 'delivered' => 2, 'failed' => 1];
$sync->statuses();
$s = $sync->summary();
$check(array_column($s, 'label') === ['Wysyłka do sklepów', 'Odczyt statusów'] && $s[0]['result'] === 'nieudany' && !$s[0]['ok'] && $s[0]['last_success'] !== null
    && $s[1]['result'] === 'częściowo udany' && $s[1]['counters'] === 'sprawdzone 5, przyjęte przez sklep 2, błędy 1', 'archive : dernier passage de chaque sens, en clair');

$bin = (string) file_get_contents(__DIR__ . '/../Bin/shipments_retry.php');
$check(strpos($bin, 'AutoSend::skip') < strpos($bin, '->statuses()') && strpos($bin, 'AutoSend::skip') < strpos($bin, '->export(50)')
    && str_contains((string) file_get_contents(__DIR__ . '/../Bin/mail_dispatch.php'), '!$auto ? $off : $container->get(App\Services\Client\Order\ShipmentSyncRuns::class)->export(50)'),
    'envoi automatique coupé : aucun passage');

echo $fail ? "shipment_sync_runs_test: {$fail} FAIL\n" : "shipment_sync_runs_test: OK\n";
exit($fail ? 1 : 0);
