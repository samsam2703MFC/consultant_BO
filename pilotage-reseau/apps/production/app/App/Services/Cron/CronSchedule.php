<?php
declare(strict_types=1);

namespace App\Services\Cron;

/**
 * Tâches planifiées de l'ERP : la liste que « Dzisiaj » surveille et que Stan wysyłek affiche. Les heures sont celles de
 * deploy/server.sh (/etc/cron.d/production-erp-mail) ; tests/cron_jobs_test.php vérifie que les deux disent la même chose.
 * « alert » : minutes sans passage réussi avant l'alerte (3 fois l'intervalle, 30 minutes au moins ; tâches du jour : 2 passages
 * manqués).
 */
final class CronSchedule
{
    /** script (Bin/<script>.php, avec son option) => [libellé, planification cron, alerte (minutes), seulement si cet ERP prend les commandes] */
    public const JOBS = [
        'mail_dispatch' => ['E-maile automatyczne, kolejka wysyłek, ceny od daty', '*/5 * * * *', 30, false],
        'poller' => ['Pobieranie zamówień i reklamacji ze sklepów', '*/5 * * * *', 30, true],
        'worker_outbox' => ['Proformy do sklepów', '*/5 * * * *', 30, true],
        'shipments_retry --statuses' => ['Statusy dostaw ze sklepów', '0 * * * *', 180, true],
        'franchise_checks' => ['Porównanie cen i katalogu w sklepach', '20 * * * *', 180, true],
        'communication_imap_sync' => ['Odpowiedzi klientów na adresy ERP', '*/5 * * * *', 30, false],
        'user_mail_sync' => ['Poczta użytkowników', '*/5 * * * *', 30, false],
        'task_cron' => ['Zadania stanowisk i przypomnienia', '*/5 * * * *', 30, false],
        'hr_clock_reminder' => ['SMS « brak wejścia »', '* * * * *', 30, false],
        'clock_photo_check' => ['Zdjęcia odzieży roboczej : kontrola AI i usuwanie starych', '* * * * *', 60, false],
        'ai_routines' => ['Rutyny poranne AI', '*/10 * * * *', 30, false],
        'hr_followups' => ['HR : przypomnienia o follow-upach', '10 7 * * *', 2940, false],
        'hr_month_summary' => ['HR : podsumowanie miesiąca', '5 18 * * *', 2940, false],
        'forecast_panel_read' => ['Prognoza 13 tygodni : odczyt panelu', '10 6 * * *', 2940, false],
        'fx_rates_fetch' => ['Kursy walut NBP', '20 13 * * *', 2940, false],
    ];

    /** « co 5 minut », « co godzinę », « codziennie o 7:10 » — repris de la planification, jamais écrit à la main. */
    public static function every(string $code): string
    {
        [$m, $h] = explode(' ', self::JOBS[$code][1]);
        if ($m === '*') return 'co minutę';
        if (str_starts_with($m, '*/')) return 'co ' . substr($m, 2) . ' minut';
        return $h === '*' ? 'co godzinę' : sprintf('codziennie o %d:%02d', (int) $h, (int) $m);
    }
}
