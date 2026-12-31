<?php
declare(strict_types=1);
/*
 * Tâches planifiées : la liste surveillée = les lignes de deploy/server.sh ; Bin/cron.php note chaque passage, date les lignes
 * du journal, garde le code de sortie et ne lance jamais deux fois la même tâche en même temps ; « Dzisiaj » alerte les
 * administrateurs (tâches arrêtées, tâche en erreur, boîte qui ne répond pas, livraison en échec) ; réglage « ten ERP obsługuje
 * sklepy » (shops.collector) lu par les tâches des boutiques et montré sur Zamówienia et Stan wysyłek.
 *
 *   php tests/cron_jobs_test.php      (ERP_DEPLOY_DIR : dossier deploy/ à lire, défaut ../deploy)
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/http_erp.php';

use App\Core\ShopCollector;
use App\Repositories\Cron\JobStateRepository;
use App\Services\Cron\CronHealthService;
use App\Services\Cron\CronSchedule;

$fail = 0;
$check = function (string $label, bool $ok, mixed $got = null) use (&$fail): void {
    if (!$ok) $fail++;
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . ($ok ? '' : '  → ' . mb_substr(is_string($got) ? $got : json_encode($got, JSON_UNESCAPED_UNICODE), 0, 700)) . "\n";
};

// --- 1. Liste surveillée = cron du serveur
$lines = [];
foreach (file((getenv('ERP_DEPLOY_DIR') ?: __DIR__ . '/../../deploy') . '/server.sh') as $l) {
    if (preg_match('#^(?:\s*poller_line=")?((?:\S+ ){5})\$\{CRON_RUN\} Bin/(\w+)\.php( --\w+)? >> /var/log/production-erp-mail\.log#', $l, $m)) $lines[$m[2] . ($m[3] ?? '')] = trim($m[1]);
}
$expected = array_map(static fn($j) => $j[1], CronSchedule::JOBS);
ksort($lines); ksort($expected);
$check('CronSchedule dit les mêmes tâches et heures que server.sh', $lines === $expected, [array_diff_assoc($lines, $expected), array_diff_assoc($expected, $lines)]);
$check('fréquences lisibles', [CronSchedule::every('poller'), CronSchedule::every('hr_clock_reminder'), CronSchedule::every('franchise_checks'), CronSchedule::every('hr_followups')]
    === ['co 5 minut', 'co minutę', 'co godzinę', 'codziennie o 7:10']);

$erp = new HttpErp('erp_cron_jobs_test');
$db = $erp->db;
$states = new JobStateRepository($db);
$health = new CronHealthService($states, $db);

// --- 2. Bin/cron.php
$run = static function (string $args, array $env = []) use ($erp): array {
    $dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
    $host = preg_match('/unix_socket=([^;]+)/', $dsn, $m) ? 'localhost;unix_socket=' . $m[1] : (preg_match('/host=([^;]+)/', $dsn, $m) ? $m[1] : '127.0.0.1');
    $env += ['PATH' => (string) getenv('PATH'), 'DB_HOST' => $host, 'DB_NAME' => 'erp_cron_jobs_test', 'DB_USER' => getenv('TFB_TEST_USER') ?: 'root', 'DB_PASS' => getenv('TFB_TEST_PASS') ?: '',
        'MAIL_DELIVERY_MODE' => 'log_only', 'COHABITATION' => '0', 'TMPDIR' => $erp->tmp];
    $p = proc_open(PHP_BINARY . ' ' . escapeshellarg(dirname(__DIR__) . '/Bin/cron.php') . ' ' . $args, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $env);
    $out = stream_get_contents($pipes[1]);
    return ['out' => $out, 'exit' => proc_close($p)];
};
$db->exec("UPDATE n_prod_param SET value = '1' WHERE code = 'system.auto_send'");
$db->exec("UPDATE n_prod_param SET value = 'nie' WHERE code = 'shops.collector'");
foreach (['poller', 'worker_outbox', 'shipments_retry --statuses', 'franchise_checks'] as $job) {
    [$name, $opt] = explode(' ', $job . ' ');
    $r = $run("Bin/{$name}.php {$opt}");
    $check("shops.collector = nie : {$job} ne fait rien, code 0, ligne datée", $r['exit'] === 0 && (bool) preg_match('/^\[\d{4}-\d\d-\d\d \d\d:\d\d:\d\d ' . preg_quote($job) . '\] .*shops\.collector = nie/m', $r['out']), $r);
}
$s = $states->states();
$check('passage réussi noté', isset($s['poller'], $s['shipments_retry --statuses']) && (int) $s['poller']['last_exit'] === 0 && $s['poller']['last_success'] !== null && (int) $s['poller']['failures'] === 0, $s['poller'] ?? null);
$check('rien collecté : aucun passage de récupération dans cron_runs', (int) $db->query('SELECT COUNT(*) FROM cron_runs')->fetchColumn() === 0);
$r = $run('Bin/shipments_retry.php --bogus');
$s = $states->states()['shipments_retry --bogus'] ?? [];
$check('erreur : code de sortie rendu, dernière ligne gardée', $r['exit'] === 1 && ($s['last_error'] ?? '') === 'INVALID_WORKER_ARGUMENT' && (int) $s['failures'] === 1 && $s['last_success'] === null, [$r, $s]);
$run('Bin/shipments_retry.php --bogus');
$check('erreurs de suite comptées', (int) $states->states()['shipments_retry --bogus']['failures'] === 2);
$lock = fopen($erp->tmp . '/erp_cron_poller.lock', 'c');
flock($lock, LOCK_EX);
$before = $states->states()['poller']['last_start'];
$db->exec("UPDATE n_job_state SET last_start = '2026-01-01 00:00:00' WHERE code = 'poller'");
$r = $run('Bin/poller.php');
$check('passage précédent en cours : le suivant est sauté et ne compte pas comme un passage', $r['exit'] === 0 && str_contains($r['out'], 'poprzedni przebieg jeszcze trwa') && $states->states()['poller']['last_start'] === '2026-01-01 00:00:00', $r);
flock($lock, LOCK_UN);
$r = $run('Bin/poller.php', ['DB_NAME' => 'erp_cron_absent']);
$check('base injoignable : le script est lancé quand même et son échec est rendu', $r['exit'] !== 0 && str_contains($r['out'], 'stan zadania nie zapisany'), $r);
foreach (['', 'Bin/cron.php', '../../etc/passwd', 'Bin/absent.php'] as $bad) $check("argument refusé : « {$bad} »", $run(escapeshellarg($bad))['exit'] === 2);

// --- 3. Alertes
$db->exec('DELETE FROM n_job_state');
$db->exec("INSERT INTO n_job_state (code, last_start) VALUES ('_since', NOW())");
$none = $erp->tmp . '/absent.txt';
$check('juste après l\'installation : pas d\'alerte', $health->alerts($none) === [], $health->alerts($none));
$db->exec("UPDATE n_job_state SET last_start = NOW() - INTERVAL 5 HOUR");
$a = $health->alerts($none);
$check('plus rien ne passe : une seule alerte, avec la durée', count($a) === 1 && str_contains($a[0]['title'], 'Zadania w tle nie działają od 5 h'), $a);
foreach (array_keys(CronSchedule::JOBS) as $code) $states->finished($code, 0);
$check('tout passe : aucune alerte', $health->alerts($none) === []);
$db->exec("UPDATE n_job_state SET last_end = NOW() - INTERVAL 45 MINUTE, last_success = NOW() - INTERVAL 45 MINUTE WHERE code IN ('mail_dispatch', 'poller')");
$a = $health->alerts($none);
$check('une tâche arrêtée est nommée ; celles des boutiques ne comptent pas quand cet ERP ne s\'en occupe pas', count($a) === 1 && str_starts_with($a[0]['title'], 'E-maile automatyczne'), $a);
$db->exec("UPDATE n_prod_param SET value = 'tak' WHERE code = 'shops.collector'");
$check('shops.collector = tak : la récupération arrêtée est signalée aussi', count($health->alerts($none)) === 2);
foreach (['mail_dispatch', 'poller'] as $code) $states->finished($code, 0);
$db->exec("UPDATE n_job_state SET last_success = NOW() - INTERVAL 3 HOUR, last_exit = 1, failures = 30, last_error = 'SQLSTATE x token=abc?token=secret1' WHERE code = 'task_cron'");
$a = $health->alerts($none);
$check('tâche qui finit toujours en erreur : signalée avec le motif, sans secret', count($a) === 1 && str_contains($a[0]['title'], 'każda próba kończy się błędem') && !str_contains($a[0]['text'], 'secret1'), $a);
$states->finished('task_cron', 0);
$db->exec("INSERT INTO communication_email_account (id, name, from_name, from_email, reply_to_email, smtp_host, smtp_port, smtp_username, smtp_secret, imap_host, imap_port, imap_username, imap_secret, is_active)
    VALUES (71, 'Test', 'Test', 'faktury@x.test', 'faktury@x.test', '127.0.0.1', 465, 'faktury@x.test', 'x', '127.0.0.1', 1, 'faktury@x.test', 'x', 1)");
$worker = (new DI\ContainerBuilder())->useAutowiring(true)->addDefinitions([PDO::class => $db])->build()->get(App\Services\Communication\CommunicationImapSyncWorker::class);
$one = $worker->syncActive();
$check('boîte injoignable : motif gardé sur le compte', str_contains($worker->errors()[71] ?? '', 'Brak połączenia z serwerem IMAP') && isset($one['accounts']['faktury@x.test']['error']), $worker->errors());
$check('un seul échec : pas encore d\'alerte', $health->alerts($none) === []);
$worker->syncActive(); $worker->syncActive();
$a = $health->alerts($none);
$check('trois échecs de suite : alerte avec l\'adresse', count($a) === 1 && str_contains($a[0]['title'], 'Skrzynka faktury@x.test nie odpowiada'), $a);
$states->finished('mailbox:71', 0);
file_put_contents($erp->tmp . '/echec.txt', "1790000000\nabcd1234\nMigration 999 en échec\n");
$a = $health->alerts($erp->tmp . '/echec.txt');
$check('dernière livraison en échec : signalée avec son motif', count($a) === 1 && str_contains($a[0]['title'], 'aktualizacja ERP nie weszła') && str_contains($a[0]['text'], 'Migration 999'), $a);

// --- 4. Écrans et réglage
$admin = $erp->user(9001, null);
$worker1 = $erp->user(9002, 'ADMINISTRACJA');
$db->exec("UPDATE n_job_state SET last_end = NOW() - INTERVAL 45 MINUTE WHERE code = 'mail_dispatch'");
$today = $erp->request('GET', '/today', $admin);
$check('« Dzisiaj » : alerte pour l\'administrateur', $today['status'] === 200 && str_contains($today['body'], 'data-system-alert'), $today['status'] . ' ' . $erp->log());
$other = $erp->request('GET', '/today', $worker1);
$check('« Dzisiaj » : rien pour les autres', $other['status'] === 200 && !str_contains($other['body'], 'data-system-alert'), $other['status']);
$out = $erp->request('GET', '/communication/outbox', $admin);
$check('Stan wysyłek : réglage et tâches affichés', str_contains($out['body'], 'Ten ERP pobiera zamówienia ze sklepów co 5 minut') && str_contains($out['body'], 'data-job="mail_dispatch"') && str_contains($out['body'], 'nie działa'), $out['status'] . ' ' . $erp->log());
foreach (['/client-orders', '/franchise-complaints'] as $page) {
    $r = $erp->request('GET', $page, $admin);
    $check("{$page} : le réglage est écrit", $r['status'] === 200 && str_contains($r['body'], 'data-collector="on"'), $r['status'] . ' ' . $erp->log());
}
$db->exec("UPDATE n_prod_param SET value = 'nie' WHERE code = 'shops.collector'");
$check('nie : avertissement sur Zamówienia', str_contains($erp->request('GET', '/client-orders', $admin)['body'], 'Ten ERP nie pobiera zamówień ze sklepów.'));
$routes = (string) file_get_contents(__DIR__ . '/../App/Core/Routes/Client/OrderRoutes.php') . file_get_contents(__DIR__ . '/../App/Core/Routes/Client/ComplaintRoutes.php');
foreach (['ajaxGetOrdersFromFranchise', 'ajaxGetComplaintsFromFranchise'] as $method) {
    preg_match("/addRoute\('(\w+)', '([^']+)', \[\s*[^\]]*'{$method}'/", $routes, $m);
    $r = $erp->request($m[1] ?? 'GET', $m[2] ?? '/absent', $admin);
    $check("nie : {$method} refusé avec la raison", $r['status'] === 409 && str_contains($r['json']['message'] ?? '', 'shops.collector = nie'), [$m[2] ?? null, $r['status'], $r['body']]);
}
$db->exec("UPDATE n_prod_param SET value = 'auto' WHERE code = 'shops.collector'");
$check('auto = comme avant : oui hors cohabitation', ShopCollector::enabled($db));
$_ENV['COHABITATION'] = '1'; putenv('COHABITATION=1');
$check('auto = comme avant : non en cohabitation', !ShopCollector::enabled($db) && !ShopCollector::status($db)['refuse'], [App\Core\Cohabitation::on()]);
$_ENV['COHABITATION'] = '0'; putenv('COHABITATION=0');
$check('valeur hors liste refusée', App\Domain\Params\ParamRules::rangeError('shops.collector', 'może') !== null && App\Domain\Params\ParamRules::rangeError('shops.collector', 'tak') === null);

echo $fail ? "\ncron_jobs_test : {$fail} échec(s)\n" : "\ncron_jobs_test: OK\n";
exit($fail ? 1 : 0);
