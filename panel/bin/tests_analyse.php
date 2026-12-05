#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests des règles de Vendre › Analyse (src/franchise/dashboard_analyse.php), sans base ni panel :
 *   php bin/tests_analyse.php
 * la marge réalisée (à la pièce, au taux de la recette pour un produit vendu en portions, recette invraisemblable),
 * la découpe d'une période, l'évolution face à la période d'avant (au jour), la famille d'une catégorie ; Tous les produits
 * (famille › catégorie › produit, coût matière, food cost) et son document PDF (04/12/2026) ; les tranches de ventes
 * gardées (consultant/src/analyse_produits.php, apTrancheValable, apTranches2 : audit du 04/12/2026, bloquant 1).
 * Les nombres sont des cas de calcul, pas des données du réseau (sauf les deux montants du 03/12, ceux de l'audit).
 */

// --- doublures des tranches gardées : les réglages en mémoire, TF Buddy par chemin ---------------------------------
$GLOBALS['reglages'] = []; $GLOBALS['tfb'] = []; $GLOBALS['lus'] = [];
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['reglages'][$k] ?? $d; }
function analyseListe($r): array { return is_array($r) && array_is_list($r) ? $r : (is_array($r['data'] ?? null) ? $r['data'] : []); }
final class Db
{
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function exec(string $sql, array $a = []): int
    {
        if (str_contains($sql, 'ceo_app_setting') && count($a) === 2) { $GLOBALS['reglages'][$a[0]] = json_decode((string) $a[1], true); }
        return 1;
    }
}
final class PanelApi
{
    public static function configured(): bool { return true; }
    public static function toutes(string $p): array { return []; }
    public static function getParallele(array $paths, int $front = 4, int $timeout = 25, bool $texte = false, bool $reessai = true): array
    {
        $o = [];
        foreach ($paths as $k => $p) { $GLOBALS['lus'][] = $p; $o[$k] = $GLOBALS['tfb'][$p] ?? null; }
        return $o;
    }
}

require __DIR__ . '/../src/dashboard_analyse.php';
require __DIR__ . '/../../consultant/src/analyse_produits.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$proche = static fn (?float $a, float $b): bool => $a !== null && abs($a - $b) < 0.005;

echo "Marge\n";
$c = ['ttc' => 1.80, 'ht' => 1.70, 'cout' => 0.68];
[$caHt, $m, $motif, $methode] = daMarge(100, 180.0, $c);
verifie('à la pièce : CA HT − pièces × recette', $proche($caHt, 170.0) && $proche($m, 102.0) && $methode === 'pieces', json_encode([$caHt, $m, $methode]));
[$caHt, $m, , $methode] = daMarge(100, 90.0, ['ttc' => 18.0, 'ht' => 17.0, 'cout' => 6.8]);
verifie('vendu en portions : le taux de la recette', $proche($caHt, 85.0) && $proche($m, 85.0 * 0.6) && $methode === 'taux', json_encode([$caHt, $m, $methode]));
[, $m, $motif] = daMarge(10, 18.0, ['ttc' => 1.8, 'ht' => 1.7, 'cout' => 2.0]);
verifie('recette plus chère que le prix : pas de marge', $m === null && $motif === 'recette à vérifier');
[, $m, $motif] = daMarge(10, 18.0, ['ttc' => 1.8, 'ht' => 1.7, 'cout' => null]);
verifie('recette sans coût : pas de marge, le motif', $m === null && $motif === 'coût de la recette manquant');
[, $m] = daMarge(0, 0.0, $c);
verifie('rien vendu : marge nulle', $m === 0.0);
[, $m, $motif] = daMarge(5, 9.0, null);
verifie('hors catalogue : pas de marge', $m === null && $motif === 'prix du catalogue inconnu');

echo "Période\n";
[$pas, $T] = daDecoupe('2026-11-09', '2026-11-15');
verifie('une semaine : 7 jours', $pas === 'jour' && count($T) === 7 && $T[6] === ['2026-11-15', '2026-11-15']);
[$pas, $T] = daDecoupe('2026-10-01', '2026-12-31');
verifie('un trimestre : des semaines coupées aux bornes', $pas === 'semaine' && $T[0] === ['2026-10-01', '2026-10-04'] && end($T) === ['2026-12-28', '2026-12-31'], json_encode([$T[0], end($T)]));
[$pas, $T] = daDecoupe('2026-01-01', '2026-12-31');
verifie('une année : 12 mois', $pas === 'mois' && count($T) === 12 && $T[1] === ['2026-02-01', '2026-02-28']);
verifie('les jours, bornes comprises', daJours('2026-10-01', '2026-10-31') === 31);

echo "Évolution\n";
$e = daEvoPeriode(310.0, 100.0, 31, 300.0, 95.0, 30, array_fill(0, 31, 10.0));
verifie('au jour : 310 € sur 31 j face à 300 € sur 30 j, stable', $e['verdict'] === 'stable' && abs($e['pct'] - 0.0) < 0.05, json_encode($e));
$e = daEvoPeriode(120.0, 60.0, 7, 100.0, 50.0, 7, array_fill(0, 7, 1.0));
verifie('+20 % : en hausse', $e['verdict'] === 'monte' && abs($e['pct'] - 20.0) < 0.05);
$e = daEvoPeriode(100.0, 50.0, 7, 0.0, 0.0, 7, [0, 0, 0, 20, 30, 25, 25]);
verifie('rien avant : nouveau, depuis la 4e tranche', $e['verdict'] === 'nouveau' && $e['depuisI'] === 3, json_encode($e));
$e = daEvoPeriode(0.0, 0.0, 7, 100.0, 50.0, 7, array_fill(0, 7, 0.0));
verifie('plus rien : arrêté', $e['verdict'] === 'arrete');

echo "Famille\n";
verifie('premier segment du groupe', daGroupeDe('Viennoiserie Ind.', ['Viennoiserie Ind.' => 'Viennoiserie · Individuelle']) === 'Viennoiserie');
verifie('catégorie inconnue : Autres', daGroupeDe('?', []) === 'Autres');

echo "Tous les produits (04/12/2026)\n";
$D = ['shop' => 4, 'du' => '2026-11-17', 'au' => '2026-11-17', 'jours' => 1, 'precedent' => ['du' => '2026-11-10', 'au' => '2026-11-10', 'jours' => 1],
    'produits' => [
        ['id' => 1, 'nom' => 'Croissant', 'cat' => 'Croissants', 'groupe' => 'Viennoiserie', 'q' => [100], 'v' => [180.0], 'vp' => 150.0, 'prix' => 1.80, 'prixHt' => 1.70, 'cout' => 0.68],
        ['id' => 2, 'nom' => 'Pain au chocolat', 'cat' => 'Pains au chocolat', 'groupe' => 'Viennoiserie', 'q' => [50], 'v' => [100.0], 'vp' => 100.0, 'prix' => 2.0, 'prixHt' => 1.887, 'cout' => 0.566],
        ['id' => 3, 'nom' => 'Nougat', 'cat' => 'Confiserie', 'groupe' => 'Biscuiterie', 'q' => [4], 'v' => [16.0], 'vp' => 0.0, 'prix' => 4.0, 'prixHt' => 3.774, 'cout' => null],
    ]];
$X = daProduits($D); $T = $X['total'];
verifie('les familles, du plus gros chiffre au plus petit', array_column($X['familles'], 'nom') === ['Viennoiserie', 'Biscuiterie']);
verifie('les catégories d’une famille, triées', array_column($X['familles'][0]['cats'], 'nom') === ['Croissants', 'Pains au chocolat']);
$cr = $X['familles'][0]['cats'][0]['produits'][0];
verifie('coût matière = CA HT − marge (100 × 0,68)', $proche($cr['cm'], 68.0) && $proche($cr['fc'], 40.0), json_encode($cr));
verifie('total : CA TTC de tous, pièces de tous', $proche($T['v'], 296.0) && $proche($T['q'], 154.0));
verifie('recette sans coût : hors du coût et du food cost, comptée', $T['manque'] === 1 && $proche($T['cm'], 68.0 + 50 * 0.566));
verifie('food cost du total sur les seuls produits au coût connu', $proche($T['fc'], 100 * (68.0 + 28.3) / (170.0 + 94.35)), (string) $T['fc']);
verifie('échelle du food cost : 40 % bon, 45 % à surveiller, 61 % faible, inconnu gris', daZoneFc(40.0) === 'ok' && daZoneFc(45.0) === 'att' && daZoneFc(61.0) === 'ko' && daZoneFc(null) === 'mut');
$h = daDocumentHtml($D, 'Magasin test');
verifie('le PDF : titre, magasin, jour, A4 paysage', str_contains($h, 'Ventes par produit') && str_contains($h, 'Magasin test · le 17/11/2026') && str_contains($h, 'A4 landscape'));
verifie('le PDF : familles, catégories, coût manquant, total du jour', str_contains($h, 'Viennoiserie · Croissants') && str_contains($h, 'coût manquant') && str_contains($h, 'Total du jour'));
verifie('le PDF : l’évolution face au jour d’avant, « nouveau » sans vente avant', str_contains($h, '+20,0') && str_contains($h, 'nouveau'));

echo "Les tranches gardées (audit du 04/12/2026, bloquant 1)\n";
// Gosselies, le 03/12 : la tranche gardée le soir même (3 137,30 €) restait « close » pour toujours ; TF Buddy rend
// aujourd'hui 2 938,16 € (une remise de facture faite après coup). Mêmes montants, produits fictifs.
$t = static fn (string $q): int => (int) strtotime($q);
$soir = ['quand' => $t('2026-12-03 20:00:00'), 'p' => [1 => ['Plateau', 'Traiteur', 1.0, 3137.30]]];
verifie('lue le soir même : plus gardée le lendemain (plus d’une heure, moins de 7 jours après la fin)', !apTrancheValable($soir, '2026-12-03', $t('2026-12-04 15:00:00')));
verifie('lue il y a moins d’une heure : gardée', apTrancheValable($soir, '2026-12-03', $t('2026-12-03 20:30:00')));
verifie('lue 7 jours après la fin (minuit qui suit le jour) : gardée pour de bon', apTrancheValable(['quand' => $t('2026-12-11 00:00:00'), 'p' => []], '2026-12-03', $t('2027-06-01 12:00:00')));
verifie('lue une minute avant ces 7 jours : relue', !apTrancheValable(['quand' => $t('2026-12-10 23:59:00'), 'p' => []], '2026-12-03', $t('2026-12-12 12:00:00')));
verifie('une semaine : les 7 jours comptent depuis son dernier jour', !apTrancheValable(['quand' => $t('2026-12-10 12:00:00'), 'p' => []], '2026-12-06', $t('2026-12-20 12:00:00'))
    && apTrancheValable(['quand' => $t('2026-12-14 00:00:00'), 'p' => []], '2026-12-06', $t('2026-12-20 12:00:00')));
verifie('rien de gardé, ou sans produits, ou sans heure : relue', !apTrancheValable(null, '2026-12-03') && !apTrancheValable(['quand' => time()], '2026-12-03') && !apTrancheValable(['p' => []], '2020-01-01'));

$hier = date('Y-m-d', strtotime('-1 day')); $vieux = date('Y-m-d', strtotime('-30 days')); $dix = date('Y-m-d', strtotime('-10 days')); $auj = date('Y-m-d');
$ch = static fn (string $d): string => '/shops/3/statistics/sales/product-category-groups?date_from=' . $d . '&date_to=' . $d;
$ligne = static fn (float $ca): array => ['data' => [['product_id' => 1, 'product_name' => 'Plateau', 'category_name' => 'Traiteur', 'sold_qty' => 1, 'sales_value' => $ca]]];
$GLOBALS['reglages'] = [
    'apB3:' . $hier . ':' . $hier => ['quand' => time() - 7200, 'p' => [1 => ['Plateau', 'Traiteur', 1.0, 3137.30]]],
    'apB3:' . $vieux . ':' . $vieux => ['quand' => time() - 86400, 'p' => [1 => ['Plateau', 'Traiteur', 1.0, 100.0]]],
    'apB3:' . $dix . ':' . $dix => ['quand' => (int) strtotime($dix . ' 08:00:00 +1 day'), 'p' => [1 => ['Plateau', 'Traiteur', 1.0, 50.0]]],
    'apB3:' . $auj . ':' . $auj => ['quand' => time() - 600, 'p' => [1 => ['Plateau', 'Traiteur', 1.0, 20.0]]],
];
$GLOBALS['tfb'] = [$ch($hier) => $ligne(2938.16), $ch($vieux) => $ligne(999.0), $ch($dix) => $ligne(55.0), $ch($auj) => $ligne(999.0)];
$GLOBALS['lus'] = [];
$lu = apTranches2([[3, $hier, $hier], [3, $vieux, $vieux], [3, $dix, $dix], [3, $auj, $auj]]);
verifie('la tranche d’hier gardée hier : relue, le chiffre de TF Buddy (2 938,16 €, pas 3 137,30 €)', abs((float) ($lu['3:' . $hier][1][3] ?? 0) - 2938.16) < 0.001, json_encode($lu['3:' . $hier] ?? null));
verifie('…et gardée de nouveau, avec l’heure de cette lecture', abs((float) $GLOBALS['reglages']['apB3:' . $hier . ':' . $hier]['p'][1][3] - 2938.16) < 0.001 && $GLOBALS['reglages']['apB3:' . $hier . ':' . $hier]['quand'] >= time() - 5);
verifie('gravée avant la règle, lue le lendemain de sa fin : relue une fois (55 € au lieu de 50 €)', abs((float) ($lu['3:' . $dix][1][3] ?? 0) - 55.0) < 0.001);
verifie('lue 29 jours après sa fin : gardée, pas relue', abs((float) ($lu['3:' . $vieux][1][3] ?? 0) - 100.0) < 0.001 && !in_array($ch($vieux), $GLOBALS['lus'], true));
verifie('aujourd’hui, lue il y a 10 minutes : gardée', abs((float) ($lu['3:' . $auj][1][3] ?? 0) - 20.0) < 0.001 && !in_array($ch($auj), $GLOBALS['lus'], true));
verifie('deux lectures seulement', count($GLOBALS['lus']) === 2, json_encode($GLOBALS['lus']));
$GLOBALS['lus'] = [];
apTranches2([[3, $dix, $dix]]);
verifie('relue plus de 7 jours après sa fin : gardée pour de bon ensuite', $GLOBALS['lus'] === []);
$GLOBALS['reglages']['apB3:' . $hier . ':' . $hier]['quand'] = time() - 7200;
unset($GLOBALS['tfb'][$ch($hier)]);
$lu = apTranches2([[3, $hier, $hier]]);
verifie('TF Buddy muet sur une tranche pas sûre : rien (null), jamais l’ancienne lecture', array_key_exists('3:' . $hier, $lu) && $lu['3:' . $hier] === null);

echo "Le coût que TF Buddy dit incomplet (05/12/2026, audit complet, part 5, B1)\n";
// Les chiffres sont fictifs : un croissant à 1,80 € TTC (1,70 € HT), une recette à 0,68 € que TF Buddy dit incomplète.
$P = apCondense(['data' => [
    ['product_id' => 1, 'product_name' => 'Croissant', 'category_name' => 'Croissants', 'sold_qty' => 100, 'sales_value' => 180.0, 'margin_status' => 'COST_INCOMPLETE', 'total_cost' => 68.0],
    ['product_id' => 2, 'product_name' => 'Baguette', 'category_name' => 'Pains', 'sold_qty' => 10, 'sales_value' => 14.0, 'margin_status' => 'COMPLETE'],
    ['product_id' => 3, 'product_name' => 'Éclair', 'category_name' => 'Pâtisserie', 'sold_qty' => 5, 'sales_value' => 15.0],
    ['product_id' => 4, 'product_name' => 'Tarte', 'category_name' => 'Pâtisserie', 'sold_qty' => 2, 'sales_value' => 30.0, 'margin_status' => 'COMPLETE_REFERENCE', 'cost_unknown' => true],
]]);
verifie('apCondense : COST_INCOMPLETE → 1, COMPLETE → 0, sans statut → null, cost_unknown → 1', $P[1][4] === 1 && $P[2][4] === 0 && $P[3][4] === null && $P[4][4] === 1, json_encode(array_column($P, 4)));
$I = apCoutsIncomplets([[1 => ['Croissant', 'C', 1.0, 1.0, 1], 2 => ['Baguette', 'P', 1.0, 1.0, 1]], null, [1 => ['Croissant', 'C', 1.0, 1.0, 0], 2 => ['Baguette', 'P', 1.0, 1.0, null]]]);
verifie('apCoutsIncomplets : la tranche la plus récente qui en dit quelque chose l’emporte', $I === [2 => true], json_encode($I));
[$caHt, $m, $motif] = daMarge(100, 180.0, ['ttc' => 1.80, 'ht' => 1.70, 'cout' => 0.68, 'incomplet' => true]);
verifie('daMarge : coût incomplet → pas de marge, « coût de la recette à compléter », le CA HT reste (170 €)', $m === null && $motif === 'coût de la recette à compléter' && $proche($caHt, 170.0), json_encode([$caHt, $m, $motif]));
[, $m, $motif] = daMarge(10, 18.0, ['ttc' => 1.8, 'ht' => 1.7, 'cout' => 0.0, 'incomplet' => false]);
verifie('daMarge : le piège du coût 0 reste (« recette à vérifier »)', $m === null && $motif === 'recette à vérifier');
[, $m, $motif] = daMarge(10, 18.0, ['ttc' => 1.8, 'ht' => 1.7, 'cout' => null, 'incomplet' => true]);
verifie('daMarge : sans coût du tout, « manquant » d’abord', $m === null && $motif === 'coût de la recette manquant');
$D2 = $D; $D2['produits'][0]['coutIncomplet'] = true;
$X2 = daProduits($D2); $T2 = $X2['total']; $cr2 = $X2['familles'][0]['cats'][0]['produits'][0];
verifie('daProduits : le croissant au coût incomplet sort du coût matière et de la marge', $cr2['cm'] === null && $cr2['marge'] === null && $cr2['fc'] === null && $cr2['inc'] === true, json_encode($cr2));
verifie('total : 2 sans coût (le nougat manquant, le croissant à compléter), coût matière du seul pain au chocolat (28,30 €)', $T2['manque'] === 2 && $T2['inc'] === 1 && $proche($T2['cm'], 50 * 0.566), json_encode([$T2['manque'], $T2['inc'], $T2['cm']]));
verifie('total : food cost sur le seul produit au coût complet (30,0 % au lieu de 36,4 %)', $proche($T2['fc'], 100 * 28.3 / 94.35) && !$proche($T['fc'], $T2['fc']), json_encode([$T['fc'], $T2['fc']]));
$D3 = $D; $D3['produits'] = [$D['produits'][0] + ['coutIncomplet' => true]];
$h3 = daDocumentHtml($D3, 'Magasin test');
verifie('le PDF : « coût à compléter » quand tous les manquants sont incomplets, et la note le dit', str_contains($h3, 'coût à compléter') && !str_contains($h3, '>coût manquant<') && str_contains($h3, 'coût incomplet dans TF Buddy'));
// Une tranche gardée « pour de bon » avant la règle (sans le statut) : relue une fois quand l'écran veut le statut.
$vieux2 = date('Y-m-d', strtotime('-40 days'));
$GLOBALS['reglages'] = ['apB3:' . $vieux2 . ':' . $vieux2 => ['quand' => time() - 86400, 'p' => [1 => ['Croissant', 'Croissants', 100.0, 180.0]]]];
$GLOBALS['tfb'] = [$ch($vieux2) => ['data' => [['product_id' => 1, 'product_name' => 'Croissant', 'category_name' => 'Croissants', 'sold_qty' => 100, 'sales_value' => 180.0, 'margin_status' => 'COST_INCOMPLETE']]]];
$GLOBALS['lus'] = [];
apTranches2([[3, $vieux2, $vieux2]]);
verifie('sans le statut demandé : la tranche gardée n’est pas relue', $GLOBALS['lus'] === []);
$lu = apTranches2([[3, $vieux2, $vieux2]], true);
verifie('avec le statut : relue une fois, le statut gardé (ms)', count($GLOBALS['lus']) === 1 && ($lu['3:' . $vieux2][1][4] ?? null) === 1 && !empty($GLOBALS['reglages']['apB3:' . $vieux2 . ':' . $vieux2]['ms']));
$GLOBALS['lus'] = [];
apTranches2([[3, $vieux2, $vieux2]], true);
verifie('…puis gardée, plus relue', $GLOBALS['lus'] === []);
$GLOBALS['reglages']['apB3:' . $vieux2 . ':' . $vieux2] = ['quand' => time() - 86400, 'p' => [1 => ['Croissant', 'Croissants', 100.0, 180.0]]];
$GLOBALS['tfb'] = [];
$lu = apTranches2([[3, $vieux2, $vieux2]], true);
verifie('TF Buddy muet pendant cette relecture : l’ancienne lecture, sûre, est gardée', abs((float) ($lu['3:' . $vieux2][1][3] ?? 0) - 180.0) < 0.001);
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/analyse.js');
verifie('analyse.js : un coût incomplet n’a pas de coût à l’écran (coutDe), « à compléter »', str_contains($js, 'if (p.coutIncomplet) { return null; }') && str_contains($js, "p.coutIncomplet ? 'à compléter' : 'manquant'"));

echo "Analyse, l'écran (05/12/2026, audit complet, part 5, B5, D1, D3, D4)\n";
verifie('B5 : une plage décalée ne finit jamais après aujourd’hui', str_contains($js, 'if (p.au > auj && p.du <= auj) { p.au = auj; }'));
verifie('D1 : l’en-tête « Évolution », le détail en titre', str_contains($js, '<th class="sep" title="${esc(P.face)}, au jour">Évolution</th>'));
$css = (string) file_get_contents(__DIR__ . '/../public/dashboard/analyse.css');
verifie('D3, D4 : pas de pastille ronde, les couleurs de la frise en jetons', !preg_match('/\.an-qn\s*\{[^}]*border-radius:\s*50%/', $css) && str_contains($css, 'var(--chart-prev)') && str_contains($css, 'var(--chip)'));

echo "La marge de la page Marketing du dashboard (05/12/2026, réunion des correctifs, part 5, B1)\n";
$mk = (string) file_get_contents(__DIR__ . '/../src/dashboard_marketing.php');
verifie('les ventes de la période se lisent avec le statut du coût', str_contains($mk, 'apTranches2([[$shop, $du, $auLu]], true)'));
verifie('un coût incomplet y sort de la marge, comme dans l’Analyse', str_contains($mk, "foreach (apCoutsIncomplets([\$p]) as \$id => \$_) { if (isset(\$prix[\$id])) { \$prix[\$id]['incomplet'] = true; } }"));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
