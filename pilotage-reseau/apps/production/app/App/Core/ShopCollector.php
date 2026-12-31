<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Réglage « ten ERP obsługuje sklepy » (n_prod_param « shops.collector », Ustawienia › Parametry) : une boutique donne chaque
 * commande une seule fois, au premier ERP qui la demande — un seul ERP doit donc prendre les commandes et réclamations.
 *  - auto (valeur de départ) : comme avant ce réglage — oui, sauf en cohabitation (l'ERP d'origine garde alors les boutiques) ;
 *  - tak / nie : décision du propriétaire pour ce serveur.
 * Lu au début de chaque tâche des boutiques (Bin/poller.php, worker_outbox.php, shipments_retry.php --statuses,
 * franchise_checks.php), montré sur Zamówienia klientów et Stan wysyłek. system.auto_send = 0 arrête aussi ces tâches.
 */
final class ShopCollector
{
    public const CODE = 'shops.collector';

    public static function mode(?\PDO $db = null): string
    {
        try {
            $db ??= (new Database())->getConnection();
            $st = $db->prepare('SELECT value FROM n_prod_param WHERE code = ?');
            $st->execute([self::CODE]);
            $v = strtolower(trim((string) $st->fetchColumn()));
            return in_array($v, ['tak', 'nie'], true) ? $v : 'auto';
        } catch (\Throwable) {
            return 'auto';
        }
    }

    public static function enabled(?\PDO $db = null): bool
    {
        $mode = self::mode($db);
        return $mode === 'auto' ? !Cohabitation::on() : $mode === 'tak';
    }

    /** Pour les scripts cron : true (et une ligne au journal) quand cet ERP ne s'occupe pas des boutiques. */
    public static function skip(string $script, ?\PDO $db = null): bool
    {
        if (self::enabled($db)) return false;
        echo json_encode(['script' => $script, 'skipped' => 'shops.collector = ' . self::mode($db) . ' (Ustawienia › Parametry)'], JSON_UNESCAPED_UNICODE) . PHP_EOL;
        return true;
    }

    /** Phrase montrée sur Zamówienia klientów et Stan wysyłek ; refuse = bouton « Pobierz… » refusé (choix « nie »). @return array{on:bool, refuse:bool, text:string, note:string} */
    public static function status(\PDO $db): array
    {
        $mode = self::mode($db);
        $every = \App\Services\Cron\CronSchedule::every('poller');
        if (!self::enabled($db)) {
            return ['on' => false, 'refuse' => $mode === 'nie', 'text' => 'Ten ERP nie pobiera zamówień ze sklepów.',
                'note' => $mode === 'auto' ? 'Pobiera je pierwotny ERP, który działa na tej samej bazie. Zmiana : Ustawienia › Parametry, shops.collector.'
                    : 'Wyłączone w Ustawienia › Parametry (shops.collector = nie). Zamówienia pobiera drugi ERP.'];
        }
        if (!AutoSend::enabled($db)) {
            return ['on' => false, 'refuse' => false, 'text' => 'Zamówienia ze sklepów nie są teraz pobierane.', 'note' => 'Wysyłki automatyczne są wyłączone (Ustawienia › Parametry, system.auto_send).'];
        }
        return ['on' => true, 'refuse' => false, 'text' => 'Ten ERP pobiera zamówienia ze sklepów ' . $every . '.', 'note' => 'Drugi ERP nie może ich pobierać w tym samym czasie : sklep oddaje każde zamówienie tylko raz.'];
    }
}
