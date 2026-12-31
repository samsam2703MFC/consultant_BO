<?php
declare(strict_types=1);

namespace App\Services\Cron;

use App\Core\ShopCollector;
use App\Repositories\Cron\JobStateRepository;
use App\Services\Communication\SendStatusService;
use PDO;

/**
 * Santé des tâches en arrière-plan : ce que Bin/cron.php a noté (n_job_state) comparé à la planification (CronSchedule).
 *  - « Dzisiaj » (administrateurs) : tâche qui ne passe plus, tâche qui finit en erreur depuis longtemps, boîte e-mail qui ne
 *    répond pas, dernière livraison de l'ERP en échec ;
 *  - Stan wysyłek : le dernier passage de chaque tâche.
 */
final class CronHealthService
{
    public function __construct(private JobStateRepository $states, private PDO $db) {}

    /** @return list<array{code:string, label:string, every:string, state:string, last_end:?string, last_success:?string, minutes:int, error:?string}> state : ok | off | stopped | failing */
    public function jobs(): array
    {
        $states = $this->states->states();
        $collector = ShopCollector::enabled($this->db);
        $out = [];
        foreach (CronSchedule::JOBS as $code => [$label, , $limit, $shops]) {
            $s = $states[$code] ?? $states['_since'] ?? null;
            $since = (int) ($s['age_end'] ?? 0);
            $failing = isset($states[$code]) && (int) $s['last_exit'] !== 0 && $s['last_end'] !== null;
            $out[] = [
                'code' => $code, 'label' => $label, 'every' => CronSchedule::every($code),
                'state' => match (true) {
                    $shops && !$collector => 'off',
                    $since > $limit => 'stopped',
                    // Tâches des boutiques : une boutique qui ne répond pas donne une erreur, déjà listée dans Stan wysyłek.
                    $failing && !$shops && (int) $s['age_success'] > $limit => 'failing',
                    default => 'ok',
                },
                'last_end' => $states[$code]['last_end'] ?? null, 'last_success' => $states[$code]['last_success'] ?? null,
                'minutes' => $since, 'error' => $failing ? SendStatusService::sanitize((string) $s['last_error']) : null,
            ];
        }
        return $out;
    }

    /** @return list<array{title:string, text:string}> vide = tout va bien, ou l'état ne peut pas être lu */
    public function alerts(?string $deployFile = null): array
    {
        $out = [];
        $failed = $this->deployFailure($deployFile ?? dirname(__DIR__, 4) . '/livraison_echec.txt');
        if ($failed) $out[] = $failed;
        try {
            $jobs = $this->jobs();
            $expected = array_filter($jobs, static fn($j) => $j['state'] !== 'off');
            // Les tâches du jour ont un délai long : l'arrêt général se voit sur celles qui passent au moins toutes les heures.
            $frequent = array_filter($expected, static fn($j) => CronSchedule::JOBS[$j['code']][2] < 1440);
            $stopped = array_filter($expected, static fn($j) => $j['state'] === 'stopped');
            if ($frequent && !array_filter($frequent, static fn($j) => $j['state'] !== 'stopped')) {
                $out[] = ['title' => 'Zadania w tle nie działają od ' . self::ago(min(array_column($frequent, 'minutes'))) . '.',
                    'text' => 'E-maile automatyczne, zamówienia ze sklepów i przypomnienia czekają. Poproś osobę od serwera o sprawdzenie usługi cron i pliku /var/log/production-erp-mail.log.'];
            } else {
                foreach ($stopped as $j) {
                    $out[] = ['title' => $j['label'] . ' : zadanie nie przeszło od ' . self::ago($j['minutes']) . '.',
                        'text' => 'Powinno działać ' . $j['every'] . '. Sprawdź na serwerze /var/log/production-erp-mail.log (' . $j['code'] . ').'];
                }
            }
            foreach ($expected as $j) {
                if ($j['state'] !== 'failing') continue;
                $out[] = ['title' => $j['label'] . ' : każda próba kończy się błędem' . ($j['last_success'] ? ' od ' . date('d.m.Y H:i', strtotime($j['last_success'])) : '') . '.',
                    'text' => 'Ostatni błąd : ' . ($j['error'] ?: 'brak opisu') . ' (' . $j['code'] . ').'];
            }
            foreach ($this->states->failingMailboxes(3) as $m) {
                $out[] = ['title' => 'Skrzynka ' . $m['from_email'] . ' nie odpowiada' . ($m['last_success'] ? ' od ' . date('d.m.Y H:i', strtotime($m['last_success'])) : '') . ' : odpowiedzi klientów nie są pobierane.',
                    'text' => 'Powód : ' . $m['last_error'] . ' Sprawdź hasło : Ustawienia › Skrzynki firmowe.'];
            }
        } catch (\Throwable $e) {
            error_log('[cron-health] ' . $e->getMessage());
        }
        return $out;
    }

    /** Dernière livraison arrêtée (deploy/server.sh, fin_livraison) : l'ancienne version tourne toujours. */
    private function deployFailure(string $file): ?array
    {
        $lines = is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES) : false;
        if (!$lines || !ctype_digit(trim($lines[0]))) return null;
        return ['title' => 'Ostatnia aktualizacja ERP nie weszła (' . date('d.m.Y H:i', (int) $lines[0]) . ').',
            'text' => 'Działa poprzednia wersja. Powód (po francusku, z dziennika wdrożenia) : ' . SendStatusService::sanitize(trim($lines[2] ?? '') ?: 'nieznany')];
    }

    private static function ago(int $minutes): string
    {
        return match (true) {
            $minutes >= 2880 => intdiv($minutes, 1440) . ' dni',
            $minutes >= 120 => intdiv($minutes, 60) . ' h',
            default => $minutes . ' min',
        };
    }
}
