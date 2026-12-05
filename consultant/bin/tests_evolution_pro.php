#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du B2B de GET /ventes/evolution (13/11/2026, bascule « ventes : Tout | Comptoir | B2B ») — sans base, sans
 * réseau, sans token.
 *
 *   php bin/tests_evolution_pro.php
 *
 * La base est une doublure : la caisse jour par jour (vsCaisseJours), la copie de caisse des clients pro
 * (vsProCopie), le dernier jour de la copie. Le panel ne répond pas. On vérifie : le filtre TVA appliqué à chaque
 * lecture, un jour sans ticket pro compté zéro (lu) et un jour absent de la copie compté manquant, le relevé du
 * panel qui prime depuis SV_DEBUT, le mois clos gravé seulement quand la copie le couvre, et `pro` posé sur
 * chaque mois et sur son N-1.
 *
 * Et la durée de vie des ventes gardées (audit fonctionnel du 04/12/2026, part 1, bloquant 1 ; ventesGardeValable,
 * shared/src/ventes_garde.php) : une période finie ne se garde pour de bon que lue 7 jours après sa fin, avant au plus
 * une heure ; une entrée gravée trop tôt ou sans heure se relit une fois, puis se garde — pour les mois du panel (vsP),
 * les pièces (vsA), la copie de caisse (vsPro), les jours par vendeuse (pvE), les KPIs du mois (pvCa) et le mois par
 * vendeuse (pvMois). Ici le panel répond ce que `PanelApi::$reponses` lui fait dire, et chaque appel est compté.
 */

// --- doublures : pas de base, pas de réseau ------------------------------------------------
final class Db
{
    public static int $lecturesPro = 0;
    public static bool $panne = false;
    public static function rows(string $sql, array $a = []): array
    {
        if (str_contains($sql, 'FROM shops')) { return [['id' => 4, 'name' => 'Atelier by - Essai']]; }
        // Les jours gravés par la moisson (resZGraves, décision 07) : tirés des réglages de la doublure.
        if (str_contains($sql, 'FROM ceo_app_setting')) {
            return array_values(array_filter(array_map(static fn ($k) => array_key_exists($k, $GLOBALS['reglages']) ? ['k' => $k, 'v' => json_encode($GLOBALS['reglages'][$k])] : null, $a)));
        }
        if (str_contains($sql, 'LEFT JOIN client')) {
            self::$lecturesPro++;
            if (self::$panne) { throw new RuntimeException('base muette'); }
            return array_values(array_filter($GLOBALS['copie'], static fn ($r) => $r['j'] >= substr($a[1], 0, 10) && $r['j'] < substr($a[2], 0, 10)));
        }
        if (str_contains($sql, 'COUNT(DISTINCT ticket_key) t')) {
            $out = [];
            for ($j = substr($a[1], 0, 10); $j < substr($a[2], 0, 10) && $j <= date('Y-m-d'); $j = date('Y-m-d', strtotime($j . ' +1 day'))) {
                if ($j >= $GLOBALS['ouverture']) { $out[] = ['j' => $j, 'ca' => 1000.0, 't' => 80]; }
            }
            return $out;
        }
        return [];
    }
    public static function row(string $sql, array $a = []): ?array
    {
        if (str_contains($sql, 'MAX(insert_timestamp)')) { return ['le' => $GLOBALS['copieAu'] . ' 18:00:00']; }
        return null;
    }
    public static function exec(string $sql, array $a = []): void
    {
        if (str_contains($sql, 'ceo_app_setting')) { $GLOBALS['reglages'][$a[0]] = json_decode($a[1], true); $GLOBALS['graves'][] = $a[0]; }
    }
}
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['reglages'][$k] ?? $d; }
function analyseListe($r): array { return is_array($r) && array_is_list($r) ? $r : (is_array($r) && isset($r['data']) ? $r['data'] : []); }
function nombreOuNull(array $x, array $cles): ?float { foreach ($cles as $c) { if (isset($x[$c]) && is_numeric($x[$c])) { return (float) $x[$c]; } } return null; }
final class PanelApi
{
    public static int $appels = 0;
    /** @var string[] les chemins demandés, dans l'ordre */
    public static array $lus = [];
    /** @var array<string,mixed> chemin → réponse ; un chemin absent : le panel ne répond pas */
    public static array $reponses = [];
    public static function configured(): bool { return true; }
    public static function get(string $p): mixed { self::$appels++; self::$lus[] = $p; return self::$reponses[$p] ?? null; }
    public static function getParallele(array $chemins, int $n = 6): array
    {
        $o = [];
        foreach ($chemins as $k => $p) { self::$appels++; self::$lus[] = $p; $o[$k] = self::$reponses[$p] ?? null; }
        return $o;
    }
}
// Ce que panelVentesMois demande au module Ventes du consultant (consultant/src/ventes.php), en doublure.
const VENTE_CRENEAU_BASCULE = 13;
function venteBornes(string $m): array { $t = strtotime($m . '-01'); return [date('Y-m-01 00:00:00', $t), date('Y-m-01 00:00:00', strtotime('+1 month', $t))]; }
function venteEmployes(): array { return [12 => ['nom' => 'Lina V.', 'shop' => '4']]; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}

require __DIR__ . '/../../panel/src/stats_ventes.php';
require __DIR__ . '/../../shared/src/panel_ventes.php';
require __DIR__ . '/../src/ventes_pro.php';
require __DIR__ . '/../../shared/src/ventes_semaines.php';
require __DIR__ . '/../../shared/src/resultat.php';   // resZGraves : le Z gravé de chaque jour (décision 07)

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$copieDe = static function (string $d1, string $d2, array $parJour, array $sauf = []): array {
    $out = [];
    for ($j = $d1; $j <= $d2; $j = date('Y-m-d', strtotime($j . ' +1 day'))) {
        if (in_array($j, $sauf, true)) { continue; }
        $out[] = ['j' => $j, 'cli' => 0, 'ca' => 900.0, 'n' => 77];                // les tickets sans client pro
        foreach ($parJour as [$cli, $ca, $n]) { $out[] = ['j' => $j, 'cli' => $cli, 'ca' => $ca, 'n' => $n]; }
    }
    return $out;
};
$sid = 4;
// c12 a une TVA valide, c13 non : ses tickets restent au comptoir.
$tva = ['c12' => [1, time(), null], 'c13' => [0, time(), null]];

echo "vsProJours : la copie de caisse, filtrée par la TVA\n";
$GLOBALS['reglages'] = ['vpTva:' . $sid => $tva]; $GLOBALS['graves'] = [];
$GLOBALS['copieAu'] = date('Y-m-d');
$GLOBALS['copie'] = array_merge(
    [['j' => '2025-03-03', 'cli' => 0, 'ca' => 900.0, 'n' => 77], ['j' => '2025-03-03', 'cli' => 12, 'ca' => 100.0, 'n' => 2], ['j' => '2025-03-03', 'cli' => 13, 'ca' => 50.0, 'n' => 1]],
    [['j' => '2025-03-04', 'cli' => 0, 'ca' => 950.0, 'n' => 80]]     // un jour vendu sans aucun ticket pro
);                                                                   // le 05/03 n'est pas dans la copie
$p = vsProJours($sid, ['2025-03-03', '2025-03-04', '2025-03-05']);
verifie('le pro à TVA valide seulement', ($p['2025-03-03'] ?? null) === ['ca' => 100.0, 'clients' => 2], json_encode($p['2025-03-03'] ?? null));
verifie('un jour vendu sans ticket pro : zéro, lu', ($p['2025-03-04'] ?? null) === ['ca' => 0.0, 'clients' => 0], json_encode($p['2025-03-04'] ?? null));
verifie('un jour absent de la copie : pas lu', !isset($p['2025-03-05']));
$s = vsProSomme($p, ['2025-03-03', '2025-03-04', '2025-03-05']);
verifie('la somme dit les jours lus', $s === ['clients' => 2, 'ca' => 100.0, 'joursLus' => 2], json_encode($s));
verifie('le mois clos couvert par la copie est gravé, brut', in_array('vsPro' . $sid . ':2025-03', $GLOBALS['graves'], true)
    && isset($GLOBALS['reglages']['vsPro' . $sid . ':2025-03']['j']['2025-03-03']['c13']));

echo "vsProJours : le mois gravé ne se relit pas, le filtre TVA se réapplique\n";
$n0 = Db::$lecturesPro;
$GLOBALS['copie'] = [];
$p = vsProJours($sid, ['2025-03-03']);
verifie('aucune lecture de la copie', Db::$lecturesPro === $n0, (string) (Db::$lecturesPro - $n0));
verifie('le gravé relu donne le même pro', ($p['2025-03-03'] ?? null) === ['ca' => 100.0, 'clients' => 2], json_encode($p['2025-03-03'] ?? null));
// Un autre magasin, gravé lors d'une requête d'avant ; depuis, la fiche de c13 a été complétée (TVA valide).
$GLOBALS['reglages']['vsPro5:2025-03'] = $GLOBALS['reglages']['vsPro' . $sid . ':2025-03'];
$GLOBALS['reglages']['vpTva:5'] = ['c12' => [1, time(), null], 'c13' => [1, time(), null]];
$p = vsProJours(5, ['2025-03-03']);
verifie('c13 revient au pro', ($p['2025-03-03'] ?? null) === ['ca' => 150.0, 'clients' => 3], json_encode($p['2025-03-03'] ?? null));

echo "vsProJours : un mois que la copie ne couvre pas encore n'est pas gravé\n";
$GLOBALS['reglages'] = ['vpTva:' . $sid => $tva]; $GLOBALS['graves'] = [];
$GLOBALS['copieAu'] = '2025-04-20'; vsCopieAu(true);
$GLOBALS['copie'] = $copieDe('2025-04-01', '2025-04-20', [[12, 60.0, 2]]);
$p = vsProJours($sid, ['2025-04-10', '2025-04-25']);
verifie('le jour couvert est lu', ($p['2025-04-10'] ?? null) === ['ca' => 60.0, 'clients' => 2]);
verifie('le jour d\'après la copie manque', !isset($p['2025-04-25']));
verifie('rien de gravé', $GLOBALS['graves'] === [], implode(',', $GLOBALS['graves']));

echo "vsProJours : le relevé du panel prime depuis SV_DEBUT\n";
$jR = date('Y-m-d', strtotime(SV_DEBUT . ' +4 days'));
$GLOBALS['reglages'] = ['vpTva:' . $sid => $tva];
$GLOBALS['copieAu'] = date('Y-m-d'); vsCopieAu(true);
$GLOBALS['copie'] = $copieDe($jR, $jR, [[12, 200.0, 5]]);
$GLOBALS['reglages']['svP' . $sid . ':' . $jR] = ['quand' => 0, 'b' => ['q' => 0, 'n' => 80, 'ca' => 1000.0, 't' => [['10:00', 'c12', 60.0, 0, 0], ['11:00', 'c13', 40.0, 0, 0]], 'h' => []]];
$p = vsProJours($sid, [$jR]);
verifie('le relevé, pas la copie (et c13 sans TVA en est retiré)', ($p[$jR] ?? null) === ['ca' => 60.0, 'clients' => 1], json_encode($p[$jR] ?? null));

echo "vsProJours : base muette\n";
Db::$panne = true;
$GLOBALS['reglages'] = ['vpTva:' . $sid => $tva];
$p = vsProJours($sid, ['2025-05-05']);
verifie('rien de lu, rien d\'inventé', $p === [], json_encode($p));
Db::$panne = false;

echo "GET /ventes/evolution : pro sur chaque mois et sur son N-1\n";
$GLOBALS['ouverture'] = '2025-01-01';
$GLOBALS['reglages'] = ['vpTva:' . $sid => $tva]; $GLOBALS['graves'] = [];
$GLOBALS['copieAu'] = date('Y-m-d');
$GLOBALS['copie'] = $copieDe('2025-01-01', date('Y-m-d'), [[12, 60.0, 2], [13, 40.0, 1]]);
// Un jour relevé au panel, différent de la copie : il prime.
$GLOBALS['reglages']['svP' . $sid . ':' . $jR] = ['quand' => 0, 'b' => ['q' => 0, 'n' => 80, 'ca' => 1000.0, 't' => [['10:00', 'c12', 75.0, 0, 0], ['10:30', 'c12', 0.0, 0, 0], ['11:00', 'c12', 0.0, 0, 0]], 'h' => []]];
$r = ep_ventes_evolution();
$M = [];
foreach ($r['magasins'][0]['mois'] ?? [] as $x) { $M[$x['mois']] = $x; }
$juin = $M['2025-06'] ?? null;
verifie('juin 2025 : le pro de ses 30 jours', $juin !== null && $juin['pro'] === ['clients' => 60, 'ca' => 1800.0, 'joursLus' => 30], json_encode($juin['pro'] ?? null));
verifie('juin 2025 : pas de N-1 (le magasin ouvre en 2025)', $juin !== null && $juin['n1'] === null);
$ymR = substr($jR, 0, 7); $mR = $M[$ymR] ?? null; $nR = (int) date('t', strtotime($jR));
verifie('le mois du relevé : le jour relevé remplace celui de la copie', $mR !== null && $mR['pro']['ca'] === round(($nR - 1) * 60.0 + 75.0, 2) && $mR['pro']['clients'] === ($nR - 1) * 2 + 3 && $mR['pro']['joursLus'] === $nR, json_encode($mR['pro'] ?? null));
$moisN1 = date('Y-m', strtotime($jR . ' -1 year'));
verifie('son N-1 porte le pro de ses jours', $mR !== null && $mR['n1'] !== null && $mR['n1']['pro']['joursLus'] === $mR['n1']['jours'] && $mR['n1']['pro']['ca'] === round($mR['n1']['jours'] * 60.0, 2), json_encode($mR['n1'] ?? null));
$cur = $M[date('Y-m')] ?? null;
verifie('le mois en cours : tous ses jours lus', $cur !== null && $cur['enCours'] && $cur['pro']['joursLus'] === $cur['jours'], json_encode($cur['pro'] ?? null));
verifie('la source du B2B est dite', str_contains((string) ($r['sourcePro'] ?? ''), 'TVA valide'));

echo "Les ventes gardées : 7 jours après la fin, sinon une heure (audit du 04/12/2026, bloquant 1)\n";
$t = static fn (string $q): int => (int) strtotime($q);
$maint = $t('2026-12-04 12:00:00');
verifie('finie il y a 2 jours (02/12), lue hier : relue', !ventesGardeValable($t('2026-12-03 10:00:00'), '2026-12-02', VENTES_RELUE, $maint));
verifie('finie il y a 10 jours (24/11), lue 8 jours après sa fin : gardée pour de bon', ventesGardeValable($t('2026-12-03 00:00:00'), '2026-11-24', VENTES_RELUE, $maint)
    && ventesGardeValable($t('2026-12-03 00:00:00'), '2026-11-24', VENTES_RELUE, $t('2027-12-04 12:00:00')));
verifie('gravée le lendemain de sa fin (format d’avant la règle) : relue', !ventesGardeValable($t('2026-11-25 08:00:00'), '2026-11-24', VENTES_RELUE, $maint));
verifie('pas sûre mais lue il y a moins d’une heure : gardée', ventesGardeValable($t('2026-12-04 11:30:00'), '2026-12-02', VENTES_RELUE, $maint));
verifie('sans heure, ou une heure illisible (format ancien) : relue, sans erreur', !ventesGardeValable(null, '2025-01-31', VENTES_RELUE, $maint) && !ventesGardeValable('hier', '2025-01-31', VENTES_RELUE, $maint));
verifie('le jour en cours : dix minutes si l’appelant le dit', ventesGardeValable($t('2026-12-04 11:55:00'), '2026-12-04', 600, $maint) && !ventesGardeValable($t('2026-12-04 11:45:00'), '2026-12-04', 600, $maint));
verifie('un mois : les 7 jours comptent depuis son dernier jour', !ventesGardeValable($t('2026-12-07 23:00:00'), '2026-11-30', VENTES_RELUE, $maint + 10 * 86400)
    && ventesGardeValable($t('2026-12-08 00:00:00'), '2026-11-30', VENTES_RELUE, $maint + 10 * 86400));

// Des dates relatives à aujourd'hui : le module lit l'horloge.
$J = static fn (int $n): string => date('Y-m-d', strtotime('-' . $n . ' days'));
$lendemain = static fn (string $fin, string $h = '10:00:00'): int => (int) strtotime(date('Y-m-d', strtotime($fin . ' +1 day')) . ' ' . $h);
$m3 = date('Y-m', strtotime(date('Y-m-01') . ' -3 months')); $fin3 = date('Y-m-t', strtotime($m3 . '-01'));
$m2 = date('Y-m', strtotime(date('Y-m-01') . ' -2 months')); $fin2 = date('Y-m-t', strtotime($m2 . '-01'));
$appels = static function (callable $f): array { PanelApi::$lus = []; $r = $f(); return [$r, PanelApi::$lus]; };

echo "  vsP — les mois du panel (margin-heatmap)\n";
$GLOBALS['reglages'] = []; $GLOBALS['graves'] = [];
$hm = static fn (string $ym): string => '/consultant/shops/4/margin-heatmap?' . http_build_query(['from' => $ym . '-01', 'to' => min(date('Y-m-t', strtotime($ym . '-01')), date('Y-m-d'))]);
PanelApi::$reponses = [$hm($m3) => ['days' => [['date' => $m3 . '-05', 'ca' => 2938.16, 'tickets' => 147, 'has_data' => true]]],
    $hm($m2) => ['days' => [['date' => $m2 . '-05', 'ca' => 999.0, 'tickets' => 1, 'has_data' => true]]]];
$GLOBALS['reglages']['vsP4:' . $m3] = ['quand' => $lendemain($fin3), 'j' => [$m3 . '-05' => ['ca' => 3137.30, 'tickets' => 150]]];
$GLOBALS['reglages']['vsP4:' . $m2] = ['quand' => (int) strtotime($fin2 . ' +9 days'), 'j' => [$m2 . '-05' => ['ca' => 500.0, 'tickets' => 40]]];
[$r, $lus] = $appels(static fn () => vsPanelJours(4, [[$m3 . '-01', $fin2]]));
verifie('gravé le lendemain de sa fin : relu une fois, le chiffre de TF Buddy', in_array($hm($m3), $lus, true) && abs(($r[$m3 . '-05']['ca'] ?? 0) - 2938.16) < 0.001, json_encode($r[$m3 . '-05'] ?? null));
verifie('lu 8 jours après sa fin : gardé, pas relu', !in_array($hm($m2), $lus, true) && abs(($r[$m2 . '-05']['ca'] ?? 0) - 500.0) < 0.001);
verifie('gardé de nouveau, avec l’heure de cette lecture', (int) ($GLOBALS['reglages']['vsP4:' . $m3]['quand'] ?? 0) >= time() - 5);
[$r, $lus] = $appels(static fn () => vsPanelJours(4, [[$m3 . '-01', $fin2]]));
verifie('…puis gardé : plus aucun appel', $lus === [] && abs(($r[$m3 . '-05']['ca'] ?? 0) - 2938.16) < 0.001, json_encode($lus));
if ((int) date('j') <= 7) {
    // Le mois dernier vient de finir : relu au plus toutes les heures pendant 7 jours.
    $m1 = date('Y-m', strtotime(date('Y-m-01') . ' -1 month'));
    $GLOBALS['reglages']['vsP4:' . $m1] = ['quand' => time() - 7200, 'j' => []];
    [$r, $lus] = $appels(static fn () => vsPanelJours(4, [[$m1 . '-01', date('Y-m-t', strtotime($m1 . '-01'))]]));
    verifie('le mois fini il y a moins de 7 jours, lu il y a 2 h : relu', in_array($hm($m1), $lus, true));
}
// Lu 2 jours après sa fin, il y a longtemps : pas sûr, à relire.
$GLOBALS['reglages']['vsP4:' . $m3] = ['quand' => (int) strtotime($fin3 . ' +3 days'), 'j' => [$m3 . '-05' => ['ca' => 1.0, 'tickets' => 1]]];
PanelApi::$reponses[$hm($m3)] = null;
[$r, $lus] = $appels(static fn () => vsPanelJours(4, [[$m3 . '-01', $fin3]]));
verifie('relu, mais TF Buddy muet : rien, jamais l’ancienne lecture à sa place', in_array($hm($m3), $lus, true) && !isset($r[$m3 . '-05']));

echo "  vsA — les pièces d’une fenêtre (sales-kpis)\n";
$GLOBALS['reglages'] = [];
$sk = static fn (string $d1, string $d2): string => '/consultant/shops/sales-kpis?' . http_build_query(['date_from' => $d1, 'date_to' => $d2]);
$w2 = [$J(8), $J(2)]; $w10 = [$J(16), $J(10)]; $wV = [$m3 . '-01', $fin3];
PanelApi::$reponses = [$sk(...$w2) => [['shop_id' => 4, 'products' => 222]], $sk(...$w10) => [['shop_id' => 4, 'products' => 999]], $sk(...$wV) => [['shop_id' => 4, 'products' => 333]]];
$GLOBALS['reglages']['vsA:' . implode('|', $w2)] = ['quand' => (int) strtotime($J(1) . ' 10:00:00'), 'p' => ['4' => 200]];
$GLOBALS['reglages']['vsA:' . implode('|', $w10)] = ['quand' => (int) strtotime($J(1) . ' 00:00:00'), 'p' => ['4' => 100]];
$GLOBALS['reglages']['vsA:' . implode('|', $wV)] = ['4' => 300];   // le format d'avant : les pièces seules, sans heure
[$A, $lus] = $appels(static fn () => vsArticles([$w2, $w10, $wV]));
verifie('finie il y a 2 jours, lue hier : relue', in_array($sk(...$w2), $lus, true) && ($A[implode('|', $w2)]['4'] ?? null) === 222, json_encode($A));
verifie('finie il y a 10 jours, lue 8 jours après sa fin : gardée', !in_array($sk(...$w10), $lus, true) && ($A[implode('|', $w10)]['4'] ?? null) === 100);
verifie('ancienne entrée sans heure : relue une fois…', in_array($sk(...$wV), $lus, true) && ($A[implode('|', $wV)]['4'] ?? null) === 333
    && ($GLOBALS['reglages']['vsA:' . implode('|', $wV)]['p']['4'] ?? null) === 333 && isset($GLOBALS['reglages']['vsA:' . implode('|', $wV)]['quand']));
[$A, $lus] = $appels(static fn () => vsArticles([$wV]));
verifie('…puis gardée', $lus === [] && ($A[implode('|', $wV)]['4'] ?? null) === 333);

echo "  vsPro — la copie de caisse d’un mois\n";
$GLOBALS['reglages'] = ['vpTva:' . $sid => $tva]; $GLOBALS['graves'] = [];
$GLOBALS['copieAu'] = date('Y-m-d'); vsCopieAu(true);
$GLOBALS['copie'] = $copieDe('2025-03-01', '2025-03-31', [[12, 80.0, 2]]);
$GLOBALS['reglages']['vsPro' . $sid . ':2025-03'] = ['j' => ['2025-03-03' => ['c12' => [100.0, 2]]]];   // gravé sans heure
$n0 = Db::$lecturesPro;
$p = vsProJours($sid, ['2025-03-03']);
verifie('gravé sans heure : relu une fois dans la copie', Db::$lecturesPro === $n0 + 1 && ($p['2025-03-03'] ?? null) === ['ca' => 80.0, 'clients' => 2], json_encode($p['2025-03-03'] ?? null));
$p = vsProJours($sid, ['2025-03-03']);
verifie('…puis gardé, avec l’heure de la lecture', Db::$lecturesPro === $n0 + 1 && (int) ($GLOBALS['reglages']['vsPro' . $sid . ':2025-03']['quand'] ?? 0) >= time() - 5);

echo "  pvE — les ventes d’un jour par vendeuse\n";
$GLOBALS['reglages'] = [];
$em = static fn (string $j): string => '/shops/4/statistics/sales/employees/' . $j;
foreach ([2, 10, 30] as $n) { PanelApi::$reponses[$em($J($n))] = [['display_name' => 'Lina V.', 'transactions_qty' => 12, 'total_receipt_value' => 150.0]]; }
$GLOBALS['reglages']['pvE4:' . $J(2)] = ['quand' => (int) strtotime($J(1) . ' 10:00:00'), 'e' => [12 => ['t' => 10, 'ca' => 120.0]]];
$GLOBALS['reglages']['pvE4:' . $J(10)] = ['quand' => (int) strtotime($J(1) . ' 00:00:00'), 'e' => [12 => ['t' => 9, 'ca' => 90.0]]];
$GLOBALS['reglages']['pvE4:' . $J(30)] = ['quand' => $lendemain($J(30), '08:00:00'), 'e' => [12 => ['t' => 8, 'ca' => 80.0]]];
$man = pvVentesJoursManquants(4, $J(30), $J(1));
verifie('les jours à relire : le pas sûr et l’ancien, pas celui lu 8 jours après', in_array($J(2), $man, true) && in_array($J(30), $man, true) && !in_array($J(10), $man, true));
[$e, $lus] = $appels(static fn () => pvVentesJour(4, $J(2)));
verifie('fini il y a 2 jours, lu hier : relu', $lus === [$em($J(2))] && ($e[12] ?? null) === ['t' => 12, 'ca' => 150.0], json_encode($e));
[$e, $lus] = $appels(static fn () => pvVentesJour(4, $J(10)));
verifie('fini il y a 10 jours, lu 8 jours après : gardé', $lus === [] && ($e[12]['ca'] ?? null) === 90.0);
[$e, $lus] = $appels(static fn () => pvVentesJour(4, $J(30)));
[$e2, $lus2] = $appels(static fn () => pvVentesJour(4, $J(30)));
verifie('gravé le lendemain : relu une fois, puis gardé', count($lus) === 1 && $lus2 === [] && (float) ($e2[12]['ca'] ?? 0) === 150.0, json_encode([$lus, $lus2, $e2]));
$GLOBALS['reglages']['pvE4:' . date('Y-m-d')] = ['quand' => time() - 300, 'e' => [12 => ['t' => 1, 'ca' => 9.0]]];
[$e, $lus] = $appels(static fn () => pvVentesJour(4, date('Y-m-d')));
verifie('aujourd’hui, lu il y a 5 minutes : gardé (dix minutes, comme avant)', $lus === [] && ($e[12]['ca'] ?? null) === 9.0);
$GLOBALS['reglages']['pvE4:' . $J(3)] = ['quand' => (int) strtotime($J(2) . ' 10:00:00'), 'e' => []];
PanelApi::$reponses[$em($J(1))] = [];
[$r, $lus] = $appels(static fn () => pvVentesJoursMoisson(1));
verifie('le cron : le plus récent d’abord, dans le budget', ($lus[0] ?? '') === $em($J(1)) && $r['joursFaits'] === 1 && $r['joursRestants'] > 0, json_encode([$lus[0] ?? null, $r]));

echo "  pvCa — les KPIs d’un mois\n";
$GLOBALS['reglages'] = [];
$kp = static fn (string $m): string => '/shops/4/statistics/sales/kpis?' . http_build_query(['date_from' => $m . '-01', 'date_to' => min(date('Y-m-t', strtotime($m . '-01')), date('Y-m-d'))]);
PanelApi::$reponses = [$kp($m3) => ['ca' => 2938.16, 'tickets' => 147, 'avg_basket' => 19.99], $kp($m2) => ['ca' => 1.0, 'tickets' => 1]];
$GLOBALS['reglages']['pvCa4:' . $m3] = ['quand' => $lendemain($fin3), 'ca' => 3137.30, 'tickets' => 150, 'panier' => 20.92];
$GLOBALS['reglages']['pvCa4:' . $m2] = ['quand' => (int) strtotime($fin2 . ' +9 days'), 'ca' => 500.0, 'tickets' => 40, 'panier' => 12.5];
[, $lus] = $appels(static fn () => pvKpisMoisLot([[4, $m3], [4, $m2]]));
verifie('le lot : seul le mois gravé le lendemain part au panel', $lus === [$kp($m3)], json_encode($lus));
[$k, $lus] = $appels(static fn () => pvKpisMois(4, $m3));
verifie('…relu : 2 938,16 €, pas 3 137,30 €, puis gardé', $lus === [] && abs(($k['ca'] ?? 0) - 2938.16) < 0.001, json_encode([$k, $lus]));
$GLOBALS['reglages']['pvCa4:' . $m3]['quand'] = $lendemain($fin3);
[$k, $lus] = $appels(static fn () => pvKpisMois(4, $m3));
verifie('pvKpisMois seul relit aussi le mois gravé trop tôt', $lus === [$kp($m3)] && abs(($k['ca'] ?? 0) - 2938.16) < 0.001);
[$k, $lus] = $appels(static fn () => pvKpisMois(4, $m2));
verifie('lu 9 jours après sa fin : gardé', $lus === [] && ($k['ca'] ?? null) === 500.0);

echo "  pvMois — le mois par vendeuse\n";
$GLOBALS['reglages'] = []; PanelApi::$reponses = [];
$nJ = (int) date('t', strtotime($m3 . '-01'));
for ($d = 1; $d <= $nJ; $d++) {
    $j = sprintf('%s-%02d', $m3, $d);
    PanelApi::$reponses['/shops/4/statistics/sales/employees/' . $j] = [['display_name' => 'Lina V.', 'transactions_qty' => 10, 'total_receipt_value' => 100.0]];
    PanelApi::$reponses['/shops/4/statistics/sales/hourly-distribution/' . $j] = [['hour_from' => '09:00', 'income' => 100.0]];
}
$GLOBALS['reglages']['pvMois' . $m3] = ['quand' => $lendemain($fin3), 'd' => ['ventes' => [12 => ['tickets' => 1, 'ca' => 1.0, 'lignes' => null]], 'sans' => ['tickets' => 0, 'ca' => 0.0], 'caSeg' => [], 'source' => 'endpoints']];
[$d, $lus] = $appels(static fn () => panelVentesMois($m3));
verifie('gravé le lendemain de sa fin : relu une fois (deux appels par jour)', count($lus) === 2 * $nJ && abs(($d['ventes'][12]['ca'] ?? 0) - 100.0 * $nJ) < 0.001, json_encode([count($lus), $d['ventes'][12] ?? null]));
[$d, $lus] = $appels(static fn () => panelVentesMois($m3));
verifie('…puis gardé', $lus === [] && abs(($d['ventes'][12]['ca'] ?? 0) - 100.0 * $nJ) < 0.001);
// La fusion des lignes moissonnées regrave le mois : elle garde l'heure de SA lecture, sans le rendre sûr.
for ($d = 1; $d <= $nJ; $d++) { $GLOBALS['reglages']['pvL4:' . sprintf('%s-%02d', $m3, $d)] = ['e' => [12 => ['l' => 3, 't' => 1]]]; }
$tot = pvLignesFusion($m3, ['ventes' => [12 => ['tickets' => 1, 'ca' => 1.0, 'lignes' => null]]], $lendemain($fin3));
verifie('la fusion des lignes garde l’heure de la lecture', !empty($tot['lignesFait']) && ($GLOBALS['reglages']['pvMois' . $m3]['quand'] ?? null) === $lendemain($fin3));
[$d, $lus] = $appels(static fn () => panelVentesMois($m3));
verifie('…le mois fusionné mais lu trop tôt se relit quand même', count($lus) === 2 * $nJ && ($d['ventes'][12]['lignes'] ?? null) === 3 * $nJ);
PanelApi::$reponses = [];

echo "La série au Z gravé de chaque jour (décisions de l'audit complet, 07, variante B, 05/12/2026)\n";
// Le mois d'il y a trois mois, gardé au panel (margin-heatmap) : le 05 a son Z gravé par la moisson, le 06 non. FICTIF.
$GLOBALS['reglages'] = ['vsP4:' . $m3 => ['quand' => time(), 'j' => [$m3 . '-05' => ['ca' => 3137.30, 'tickets' => 147], $m3 . '-06' => ['ca' => 1000.0, 'tickets' => 80]]],
    'dsJ:4:' . $m3 . '-05' => ['lab' => 300.0, 'oh' => 100.0, 'ca' => 3137.30, 'z' => 2938.16, 'le' => $fin3]];
PanelApi::$reponses = []; PanelApi::$lus = [];
$per = vsPeriodes('mois', $m3 . '-15', 2);
$lu = vsLireMagasin(4, $per);
verifie('un jour au Z gravé : son CA est le Z, ses tickets ceux de margin-heatmap', ($lu['panel'][$m3 . '-05'] ?? null) === ['ca' => 2938.16, 'tickets' => 147, 'z' => true], json_encode($lu['panel'][$m3 . '-05'] ?? null));
verifie('un jour sans Z gravé garde margin-heatmap, et le dit', ($lu['panel'][$m3 . '-06'] ?? null) === ['ca' => 1000.0, 'tickets' => 80, 'z' => false]);
verifie('aucune lecture de plus au panel pour le Z (le mois gardé)', !in_array($hm($m3), PanelApi::$lus, true), json_encode(PanelApi::$lus));
$_GET = ['shop' => '4', 'vue' => 'mois', 'date' => $m3 . '-15', 'n' => '2'];
$r = ep_ventes_semaines();
$pm = $r['semaines'][1] ?? null;
verifie('/ventes/semaines : le CA du mois change, pas ses tickets', $pm !== null && $pm['du'] === $m3 . '-01' && $pm['ca'] === round(2938.16 + 1000.0, 2) && $pm['tickets'] === 227 && $pm['panier'] === round(3938.16 / 227, 2), json_encode($pm));
verifie('/ventes/semaines : la source mixte, comptée', str_contains((string) $r['source'], 'rapport de caisse (Z) sur 1 jour, margin-heatmap sur 1 jour'), (string) $r['source']);
verifie('la source : tout au Z, rien au Z', str_starts_with(vsSourceTexte(['panel' => true], 'mois', [30, 0]), 'rapport de caisse (Z), par jour ·')
    && str_starts_with(vsSourceTexte(['panel' => true], 'mois', [0, 30]), 'panel (margin-heatmap, par jour) ·') && str_starts_with(vsSourceTexte(['panel' => true, 'caisse' => true], 'semaine'), 'panel (margin-heatmap, par jour) + copie de caisse'));
$_GET = [];

echo "\n" . ($ko === 0 ? "OK" : "ÉCHEC") . " — $ok ok, $ko KO\n";
exit($ko === 0 ? 0 : 1);
