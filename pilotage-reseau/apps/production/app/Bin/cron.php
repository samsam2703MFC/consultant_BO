#!/usr/bin/env php
<?php
declare(strict_types=1);
/*
 * Lance une tâche planifiée et en garde la trace (lignes de /etc/cron.d/production-erp-mail, deploy/server.sh) :
 *   php Bin/cron.php Bin/poller.php            php Bin/cron.php Bin/shipments_retry.php --statuses
 *  - chaque ligne écrite par le script arrive au journal avec l'heure et le nom de la tâche ;
 *  - un seul passage à la fois par tâche : le suivant est sauté (noté au journal) ; un passage bloqué finit donc par déclencher
 *    l'alerte de « Dzisiaj » ;
 *  - début, fin, code de sortie et dernière erreur dans n_job_state (App\Services\Cron\CronSchedule).
 * Le code de sortie est celui du script. Base injoignable : le script est lancé quand même.
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

$script = $argv[1] ?? '';
if (!preg_match('/^(?:Bin\/)?([a-z0-9_]+)\.php$/D', $script, $m) || $m[1] === 'cron' || !is_file(__DIR__ . '/' . $m[1] . '.php')) {
    fwrite(STDERR, "Usage : php Bin/cron.php Bin/<script>.php [options]\n");
    exit(2);
}
$options = array_slice($argv, 2);
$code = implode(' ', [$m[1], ...$options]);
$say = static fn(string $line) => print('[' . date('Y-m-d H:i:s') . ' ' . $code . '] ' . $line . PHP_EOL);

require_once __DIR__ . '/../public/vendor/autoload.php';
date_default_timezone_set('Europe/Warsaw');
if (is_file(__DIR__ . '/../.env')) Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$lock = @fopen(sys_get_temp_dir() . '/erp_cron_' . preg_replace('/[^a-z0-9_]+/', '_', $code) . '.lock', 'c');
if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
    $say('poprzedni przebieg jeszcze trwa — ten pominięty');
    exit(0);
}
if (!$lock) $say('brak dostępu do pliku blokady (utworzony przez innego użytkownika ?) — przebieg bez blokady');

/** L'état est noté par une connexion ouverte juste avant : un script long ne perd pas la sienne. */
$note = static function (callable $write) use ($say): void {
    try {
        $write(new App\Repositories\Cron\JobStateRepository((new App\Core\Database())->getConnection()));
    } catch (Throwable $e) {
        $say('stan zadania nie zapisany : ' . $e->getMessage());
    }
};
$note(static fn($jobs) => $jobs->started($code));

$process = proc_open([PHP_BINARY, __DIR__ . '/' . $m[1] . '.php', ...$options],
    [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, dirname(__DIR__));
$last = '';
if (!is_resource($process)) {
    $exit = 1;
    $say($last = 'nie udało się uruchomić skryptu');
} else {
    while (($line = fgets($pipes[1])) !== false) {
        $line = rtrim($line);
        if ($line === '') continue;
        $last = $line;
        $say($line);
    }
    fclose($pipes[1]);
    $exit = proc_close($process);
    if ($exit !== 0) $say('koniec z błędem, kod ' . $exit);
}
$note(static fn($jobs) => $jobs->finished($code, $exit, App\Services\Communication\SendStatusService::sanitize($last !== '' ? $last : 'kod ' . $exit)));
exit($exit);
