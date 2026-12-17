#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Le contrôle de nuit du Z gravé (resZControle, shared/src/resultat.php, 17/12/2026, audit du CA) et les accesseurs du Z
 * de TF Buddy (czMois, czPeriode) : une semaine dont la somme des Z gravés ne tombe pas au centime sur le total de TF
 * Buddy se relit jour par jour et se regrave ; le mois touché perd son Z gardé ; rien d'autre ne s'écrit.
 *
 *   php shared/bin/tests_z_controle.php
 */
$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

/** La table des réglages en mémoire : ce que le contrôle lit et écrit. */
$GLOBALS['REG'] = [];
$GLOBALS['JOURNAL'] = [];
final class Db {
    static function rows(string $sql, array $p = []): array
    {
        $o = [];
        foreach ($p as $k) { if (isset($GLOBALS['REG'][$k])) { $o[] = ['k' => $k, 'v' => $GLOBALS['REG'][$k]]; } }
        return $o;
    }
    static function exec(string $sql, array $p = []): int
    {
        if (str_starts_with($sql, 'DELETE')) { unset($GLOBALS['REG'][$p[0]]); return 1; }
        $GLOBALS['REG'][$p[0]] = $p[1];
        return 1;
    }
}
function setting(string $k, mixed $d = null): mixed { return isset($GLOBALS['REG'][$k]) ? json_decode($GLOBALS['REG'][$k], true) : $d; }
function journalAdd(string $a, string $k, ?string $p, string $m, ?string $ts = null): void { $GLOBALS['JOURNAL'][] = $m; }
function nombreOuNull(array $d, array $cles): ?float { foreach ($cles as $c) { if (is_numeric($d[$c] ?? null)) { return (float) $d[$c]; } } return null; }
function analyseListe($x): array { return is_array($x) ? $x : []; }

final class PanelApi {
    static int $appels = 0; static array $planning = []; static array $mensuel = [];
    static function configured(): bool { return true; }
    static function getParallele(array $ch, int $f = 4, int $t = 25): array
    {
        $o = [];
        foreach ($ch as $k => $c) {
            self::$appels++;
            preg_match('#/shops/(\d+)/#', $c, $m);
            if (str_contains($c, 'production-planning')) { $o[$k] = ['summary' => ['total_sales' => self::$planning[(int) $m[1]] ?? 0]]; }
            elseif (str_contains($c, 'monthly-summary')) { $o[$k] = self::$mensuel[(int) $m[1]] ?? null; }
        }
        return $o;
    }
}
require __DIR__ . '/../src/resultat.php';

$auj = '2026-12-17';
$clos = '2026-12-15';
/** Grave 35 jours d'un magasin à 1 000 € de Z. */
function graver(int $id, float $z = 1000.0): void
{
    global $clos;
    for ($i = 0; $i < 35; $i++) {
        $j = date('Y-m-d', strtotime($clos . " -$i day"));
        $GLOBALS['REG']['dsJ:' . $id . ':' . $j] = json_encode(['lab' => 100, 'oh' => 50, 'ca' => 990, 'z' => $z, 'le' => '2026-12-17']);
    }
}

echo "Le contrôle du Z gravé\n";
graver(4);
$lus = [];
$lire = static function (array $ch) use (&$lus) {
    $o = [];
    foreach ($ch as $k => $c) {
        $lus[] = $c;
        if (str_contains($c, 'production-planning')) {
            parse_str((string) parse_url($c, PHP_URL_QUERY), $q);
            // La semaine du 3 au 9/12 : TF Buddy dit 199,14 € de moins (le 3/12).
            $o[$k] = ['summary' => ['total_sales' => $q['date_from'] <= '2026-12-03' && $q['date_to'] >= '2026-12-03' ? 6800.86 : 7000.0]];
        } elseif (str_contains($c, 'daily-summary')) {
            $j = substr($c, -10);
            $o[$k] = ['employee_cost' => 120, 'shop_cost' => 50, 'income' => 980, 'correction_financials' => ['gross' => ['sales_before_corrections' => $j === '2026-12-03' ? 800.86 : 1000.0]]];
        }
    }
    return $o;
};
$GLOBALS['REG']['czM:4:2026-12'] = json_encode(['ca' => 1, 'tickets' => 1]);
$GLOBALS['REG']['czM:4:2026-11'] = json_encode(['ca' => 2, 'tickets' => 2]);
$r = resZControle($auj, $lire, [4]);
verifie('cinq semaines lues', $r['semaines'] === 5, json_encode($r));
verifie('une semaine en écart', $r['ecarts'] === 1);
verifie('un seul jour regravé', $r['regraves'] === 1 && ($r['jours'][0]['date'] ?? '') === '2026-12-03');
$g = setting('dsJ:4:2026-12-03');
verifie('le Z du 3/12 regravé', abs((float) $g['z'] - 800.86) < 0.001);
verifie('le personnel relu avec', (float) $g['lab'] === 120.0);
verifie('le 4/12 inchangé (même Z)', json_decode($GLOBALS['REG']['dsJ:4:2026-12-04'], true)['lab'] === 100);
verifie('le mois touché perd son Z gardé', !isset($GLOBALS['REG']['czM:4:2026-12']));
verifie('les autres mois le gardent', isset($GLOBALS['REG']['czM:4:2026-11']));
verifie('au journal', count($GLOBALS['JOURNAL']) === 1 && str_contains($GLOBALS['JOURNAL'][0], '2026-12-03'));
$dailies = count(array_filter($lus, static fn ($c) => str_contains($c, 'daily-summary')));
verifie('sept jours relus, pas plus', $dailies === 7, (string) $dailies);
verifie('jamais au-delà du jour clos', !array_filter($lus, static fn ($c) => str_contains($c, '2026-12-16') || str_contains($c, '2026-12-17')));

echo "Une deuxième passe\n";
$lus = [];
$lire2 = static function (array $ch) use (&$lus) {
    $o = [];
    foreach ($ch as $k => $c) {
        $lus[] = $c;
        parse_str((string) parse_url($c, PHP_URL_QUERY), $q);
        $o[$k] = ['summary' => ['total_sales' => $q['date_from'] <= '2026-12-03' && $q['date_to'] >= '2026-12-03' ? 6800.86 : 7000.0]];
    }
    return $o;
};
$r = resZControle($auj, $lire2, [4]);
verifie('tout tombe au centime : rien relu, rien regravé', $r['ecarts'] === 0 && $r['regraves'] === 0 && count($lus) === 5);

echo "Un jour pas encore gravé\n";
unset($GLOBALS['REG']['dsJ:4:2026-12-10']);
$lus = [];
$r = resZControle($auj, $lire2, [4]);
verifie('la semaine laissée à la moisson', $r['semaines'] === 4 && count($lus) === 4);

echo "TF Buddy muet\n";
$r = resZControle($auj, static fn (array $ch) => [], [4]);
verifie('rien ne change', $r['ok'] && $r['regraves'] === 0 && $r['semaines'] === 0);

echo "Le Z d'un mois (czMois)\n";
PanelApi::$mensuel[7] = ['data' => [['period' => '2026-11', 'sales_before_corrections' => 65824.46, 'transactions_count' => 3900], ['period' => '2026-12', 'sales_before_corrections' => 44732.10, 'transactions_count' => 2692]]];
$m = czMois([7], '2026-11', '2026-12');
verifie('novembre au Z', abs((float) ($m[7]['2026-11']['ca'] ?? 0) - 65824.46) < 0.001, json_encode($m));
verifie('décembre au Z', abs((float) ($m[7]['2026-12']['ca'] ?? 0) - 44732.10) < 0.001);
verifie('ses tickets', (int) ($m[7]['2026-12']['tickets'] ?? 0) === 2692);

echo "Le Z d'une période (czPeriode)\n";
PanelApi::$planning[7] = 42714.50;
$p = czPeriode([7], '2026-12-01', '2026-12-16');
verifie('le total de production-planning', abs((float) ($p[7] ?? 0) - 42714.50) < 0.001, json_encode($p));
verifie('une date illisible : rien', czPeriode([7], '2026-12', '2026-12-16') === []);

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
