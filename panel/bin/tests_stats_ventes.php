#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de la durée de vie des relevés gravés des statistiques de vente (panel/src/stats_ventes.php, svGraveValide) —
 * sans base, sans réseau.
 *
 *   php panel/bin/tests_stats_ventes.php
 *
 * Audit fonctionnel du 04/12/2026 (part 1) : les heures d'un jour (svH, `hourly-distribution`) restaient gravées pour
 * toujours dès qu'elles avaient été lues le lendemain, le défaut du bloquant 1 (une remise de facture faite après coup
 * chez TF Buddy ne se voyait jamais). Elles suivent maintenant la règle commune des ventes gardées (ventesGardeValable,
 * shared/src/ventes_garde.php) : pour de bon lues 7 jours après le jour ; avant, relues au plus toutes les heures, et
 * toutes les dix minutes pour un instantané pris le jour même. Les produits (svP, des lignes de tickets) gardent leur
 * règle. Puis svHeuresJours avec un TF Buddy en doublure : ce qu'il relit, ce qu'il garde, ce qu'il regrave.
 */

// --- doublures -----------------------------------------------------------------------
$GLOBALS['reglages'] = [];
final class Db
{
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    /** svGrave : la valeur gravée, relue par setting(). */
    public static function exec(string $sql, array $a = []): int { if (str_contains($sql, 'ceo_app_setting')) { $GLOBALS['reglages'][$a[0]] = json_decode((string) $a[1], true); } return 1; }
}
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['reglages'][$k] ?? $d; }
function analyseListe($r): array { return is_array($r) && array_is_list($r) ? $r : (is_array($r) && isset($r['data']) && is_array($r['data']) ? $r['data'] : []); }
/** TF Buddy : `hourly-distribution` d'un jour posé dans $GLOBALS['heures'] (absent : muet) ; les chemins lus. */
final class PanelApi
{
    public static array $lus = [];
    public static function configured(): bool { return true; }
    public static function get(string $p): mixed { self::$lus[] = $p; return null; }
    public static function getParallele(array $chemins, int $n = 6, int $t = 25): array
    {
        $o = [];
        foreach ($chemins as $k => $p) { self::$lus[] = $p; $o[$k] = $GLOBALS['heures'][$p] ?? null; }
        return $o;
    }
}

require __DIR__ . '/../src/stats_ventes.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$t = static fn (string $s): int => (int) strtotime($s);
$h = static fn (int $quand): array => ['quand' => $quand, 'h' => ['10' => ['h' => 10, 'ca' => 100.0]]];
$p = static fn (int $quand): array => ['quand' => $quand, 'p' => ['10' => []]];

echo "Les heures gravées (svH) : la règle commune des ventes gardées\n";
$maint = $t('2026-12-04 12:00:00');
verifie('lues le lendemain (le 04 à 08:00) : relues — avant, gardées pour toujours (bloquant 1)', !svGraveValide($h($t('2026-12-04 08:00:00')), 'h', '2026-12-03', $maint));
verifie('lues il y a moins d’une heure : gardées', svGraveValide($h($t('2026-12-04 11:30:00')), 'h', '2026-12-03', $maint));
verifie('lues 7 jours après la fin du jour : gardées pour de bon', svGraveValide($h($t('2026-12-02 00:00:00')), 'h', '2026-11-24', $maint)
    && svGraveValide($h($t('2026-12-02 00:00:00')), 'h', '2026-11-24', $t('2027-12-04 12:00:00')));
verifie('lues 6 jours et 23 heures après : relues', !svGraveValide($h($t('2026-12-01 23:00:00')), 'h', '2026-11-24', $maint));
verifie('un instantané pris le jour même : dix minutes, même le jour passé', svGraveValide($h($t('2026-12-03 23:55:00')), 'h', '2026-12-03', $t('2026-12-04 00:04:00'))
    && !svGraveValide($h($t('2026-12-03 23:55:00')), 'h', '2026-12-03', $t('2026-12-04 00:06:00')));
verifie('la journée en cours : dix minutes', svGraveValide($h($t('2026-12-04 11:55:00')), 'h', '2026-12-04', $maint) && !svGraveValide($h($t('2026-12-04 11:45:00')), 'h', '2026-12-04', $maint));
verifie('sans heure (ancienne forme) : tenues pour closes, comme avant', svGraveValide(['h' => []], 'h', '2026-11-01', $maint) && svGraveValide(['quand' => 0, 'h' => []], 'h', '2026-11-01', $maint));
verifie('rien de gravé, ou pas ce champ : non', !svGraveValide(null, 'h', '2026-12-03', $maint) && !svGraveValide(['quand' => $maint, 'p' => []], 'h', '2026-12-03', $maint));

echo "Les produits gravés (svP, des lignes de tickets) : leur règle ne change pas\n";
verifie('lus le lendemain : gardés (un ticket garde ses lignes)', svGraveValide($p($t('2026-12-04 08:00:00')), 'p', '2026-12-03', $maint));
verifie('un instantané pris le jour même : dix minutes', !svGraveValide($p($t('2026-12-03 22:00:00')), 'p', '2026-12-03', $maint)
    && svGraveValide($p($t('2026-12-04 11:55:00')), 'p', '2026-12-04', $maint));
verifie('sans heure : clos', svGraveValide(['p' => []], 'p', '2026-11-01', $maint));

echo "svHeuresJours : ce qui est relu, gardé, regravé\n";
$J2 = date('Y-m-d', strtotime('-2 days'));    // fini avant-hier, gravé hier : relu
$J10 = date('Y-m-d', strtotime('-10 days'));  // fini il y a 10 jours, gravé 8 jours après : gardé
$J3 = date('Y-m-d', strtotime('-3 days'));    // gravé hier, TF Buddy muet : l'instantané sert
$ligne = static fn (float $ca): array => ['hour_from' => '10:00', 'income' => $ca, 'transactions_qty' => 9, 'material_cost' => 30.0, 'employee_cost' => 20.0, 'employee_qty' => 2, 'total_margin' => $ca - 50.0];
$GLOBALS['reglages']['svH3:' . $J2] = ['quand' => strtotime($J2 . ' +1 day 08:00:00'), 'h' => ['10' => ['h' => 10, 'ca' => 484.0, 'tickets' => 9, 'mat' => 30.0, 'marge' => 434.0]]];
$GLOBALS['reglages']['svH3:' . $J10] = ['quand' => strtotime($J10 . ' +8 days 09:00:00'), 'h' => ['10' => ['h' => 10, 'ca' => 210.0, 'tickets' => 4, 'mat' => 30.0, 'marge' => 160.0]]];
$GLOBALS['reglages']['svH3:' . $J3] = ['quand' => strtotime($J3 . ' +1 day 08:00:00'), 'h' => ['10' => ['h' => 10, 'ca' => 150.0, 'tickets' => 3, 'mat' => 30.0, 'marge' => 100.0]]];
// TF Buddy, aujourd'hui : le jour d'avant-hier a perdu une remise faite après coup (484,00 € → 305,80 €).
$GLOBALS['heures']['/shops/3/statistics/sales/hourly-distribution/' . $J2] = ['data' => [$ligne(305.8)]];
$GLOBALS['heures']['/shops/3/statistics/sales/hourly-distribution/' . $J10] = ['data' => [$ligne(999.0)]];
PanelApi::$lus = [];
$H = svHeuresJours(3, [$J10, $J3, $J2]);
verifie('fini avant-hier, gravé hier : relu, le chiffre de TF Buddy d’aujourd’hui', ($H[$J2]['10']['ca'] ?? null) === 305.8 && in_array('/shops/3/statistics/sales/hourly-distribution/' . $J2, PanelApi::$lus, true), json_encode([$H[$J2] ?? null, PanelApi::$lus]));
verifie('…et regravé avec l’heure de cette lecture', ($GLOBALS['reglages']['svH3:' . $J2]['h']['10']['ca'] ?? null) === 305.8 && ($GLOBALS['reglages']['svH3:' . $J2]['quand'] ?? 0) >= time() - 5);
verifie('fini il y a 10 jours, gravé 8 jours après : gardé, pas relu', ($H[$J10]['10']['ca'] ?? null) === 210.0 && !in_array('/shops/3/statistics/sales/hourly-distribution/' . $J10, PanelApi::$lus, true));
verifie('TF Buddy muet : l’instantané gardé sert, rien n’est regravé', ($H[$J3]['10']['ca'] ?? null) === 150.0 && ($GLOBALS['reglages']['svH3:' . $J3]['quand'] ?? 0) === strtotime($J3 . ' +1 day 08:00:00'));
PanelApi::$lus = [];
$H = svHeuresJours(3, [$J2]);
verifie('relu il y a moins d’une heure : pas relu de nouveau', PanelApi::$lus === [] && ($H[$J2]['10']['ca'] ?? null) === 305.8, json_encode(PanelApi::$lus));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
