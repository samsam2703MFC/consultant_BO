<?php
declare(strict_types=1);
/*
 * Décision 07 de l'audit complet du 05/12/2026, variante B, codée : le calcul du code livré sur les journées FICTIVES du
 * magasin de démo (outil de capture, ETAPE=code de capturer.cjs). Aucun réseau, aucune base : TF Buddy et la table des
 * réglages sont des doublures nourries par l'entrée.
 *   echo '{"shop":4,"auj":"2026-11-19","jours":{"2026-11-02":{"ca":…,"tickets":…,"z":…},…}}' | php code.php
 *     → {"serie": {jour: {ca, z}}, "mois": {AAAA-MM: CA}} :
 *       - serie : les jours tels que vsLireMagasin (shared/src/ventes_semaines.php) les rend, margin-heatmap puis le Z gravé ;
 *       - mois : resZMois pour chaque mois clos, resCoutsPeriode pour le mois en cours (shared/src/resultat.php).
 *     Les jours jusqu'à deux jours avant `auj` sont gravés (dsJ, avec leur Z), comme la moisson les laisse ; les deux
 *     derniers se lisent au daily-summary (son Z).
 *   php code.php source <vue> <jours au Z> <jours margin-heatmap>  → le texte de vsSourceTexte.
 */
$R = dirname(__DIR__, 5);
final class Db
{
    public static function rows(string $q, array $a = []): array
    {
        if (!str_contains($q, 'ceo_app_setting')) { return []; }   // la copie de caisse (`transaction`) : rien
        $o = [];
        foreach ($a as $k) { if (isset($GLOBALS['reglages'][$k])) { $o[] = ['k' => $k, 'v' => json_encode($GLOBALS['reglages'][$k])]; } }
        return $o;
    }
    public static function row(string $q, array $a = []): ?array { return null; }
    public static function exec(string $q, array $a = []): int { if (str_contains($q, 'ceo_app_setting')) { $GLOBALS['reglages'][$a[0]] = json_decode($a[1], true); } return 1; }
}
function setting(string $k, $d = null) { return $GLOBALS['reglages'][$k] ?? $d; }
function nombreOuNull(array $d, array $cles): ?float { foreach ($cles as $c) { if (isset($d[$c]) && is_numeric($d[$c])) { return (float) $d[$c]; } } return null; }
function analyseListe($x) { return is_array($x) && array_is_list($x) ? $x : []; }
final class PanelApi
{
    public static function configured(): bool { return true; }
    public static function get(string $p) { return self::lire($p); }
    public static function getParallele(array $ch, int $f = 4, int $t = 25): array { return array_map([self::class, 'lire'], $ch); }
    /** margin-heatmap d'un mois, daily-summary d'un jour : tirés des journées de l'entrée. */
    public static function lire(string $p): ?array
    {
        $u = parse_url($p); parse_str($u['query'] ?? '', $Q); $J = $GLOBALS['jours'];
        if (str_ends_with($u['path'], '/margin-heatmap')) {
            $days = [];
            foreach ($J as $d => $x) { if ($d >= $Q['from'] && $d <= $Q['to']) { $days[] = ['date' => $d, 'ca' => $x['ca'], 'tickets' => $x['tickets'], 'has_data' => $x['ca'] > 0]; } }
            return ['days' => $days];
        }
        if (str_ends_with($u['path'], '/daily-summary') && isset($J[$Q['date'] ?? ''])) {
            $x = $J[$Q['date']];
            return ['employee_cost' => 300.0, 'shop_cost' => 100.0, 'income' => $x['ca'], 'sales_before_corrections' => $x['z']];
        }
        return null;
    }
}
require $R . '/shared/src/resultat.php';
require $R . '/shared/src/ventes_semaines.php';

if (($argv[1] ?? '') === 'source') { echo vsSourceTexte(['panel' => true], (string) $argv[2], [(int) $argv[3], (int) $argv[4]]); return; }

$E = json_decode((string) stream_get_contents(STDIN), true);
$sid = (int) $E['shop']; $auj = (string) $E['auj']; $GLOBALS['jours'] = $J = $E['jours'];
ksort($J);
$clos = date('Y-m-d', strtotime($auj . ' -2 day'));
$GLOBALS['reglages'] = [];
foreach ($J as $d => $x) { if ($d <= $clos) { $GLOBALS['reglages']['dsJ:' . $sid . ':' . $d] = ['lab' => 300.0, 'oh' => 100.0, 'ca' => $x['ca'], 'z' => $x['z'], 'le' => $auj]; } }
$du = array_key_first($J);
$lu = vsLireMagasin($sid, [['du' => $du, 'jusqua' => $auj, 'du1' => $du, 'au1' => $du, 'futur' => false]]);
$serie = [];
foreach ($lu['panel'] as $d => $x) { $serie[$d] = ['ca' => $x['ca'], 'z' => $x['z']]; }
$mois = [];
for ($ym = substr($du, 0, 7); $ym <= substr($auj, 0, 7); $ym = date('Y-m', strtotime($ym . '-01 +1 month'))) {
    if ($ym < substr($auj, 0, 7)) { $mois[$ym] = resZMois($sid, $ym); continue; }
    $b = 12; $co = resCoutsPeriode($sid, $ym . '-01', date('Y-m-t', strtotime($ym . '-01')), $b, $auj);
    $mois[$ym] = $co['manque'] === 0 && $co['sansZ'] === 0 ? $co['ca'] : null;
}
echo json_encode(['serie' => $serie, 'mois' => $mois]);
