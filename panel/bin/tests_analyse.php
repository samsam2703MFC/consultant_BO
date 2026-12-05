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
    public static function produitsDisponibles(int $s): array { return $GLOBALS['dispo'] ?? []; }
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

echo "Décision 15, variante B (05/12/2026) : le CA HT = TTC encaissé ÷ (1 + TVA du produit), jamais sales_net\n";
// Lu en réel le 05/12/2026 : 115 lignes sur 137 ont sales_net = sales_value × 0,94 (TF Buddy écrit la TVA « TTC × taux »).
// Ici des cas de calcul, produits fictifs.
verifie('tvaTauxLigne : ÷ 1,06 et × 0,94 disent 6 %', tvaTauxLigne(106.0, 100.0) === 6.0 && tvaTauxLigne(100.0, 94.0) === 6.0 && tvaTauxLigne(2938.16, 2761.87) === 6.0);
verifie('tvaTauxLigne : 12 % et 21 %, justes ou « TTC × taux »', tvaTauxLigne(112.0, 100.0) === 12.0 && tvaTauxLigne(100.0, 88.0) === 12.0 && tvaTauxLigne(121.0, 100.0) === 21.0 && tvaTauxLigne(100.0, 79.0) === 21.0);
verifie('tvaTauxLigne : hors de ces six lectures, rien (une remise, deux taux mêlés, 0 %)', tvaTauxLigne(100.0, 95.0) === null && tvaTauxLigne(100.0, 91.0) === null && tvaTauxLigne(100.0, 100.0) === null);
verifie('tvaTauxLigne : quelques centimes où deux taux tombent : rien ; montants nuls ou de signes contraires : rien', tvaTauxLigne(0.10, 0.09) === null && tvaTauxLigne(0.0, 0.0) === null && tvaTauxLigne(10.0, -9.4) === null);
verifie('tvaTauxLigne : un retour (montants négatifs) se lit comme une vente', tvaTauxLigne(-100.0, -94.0) === 6.0);
[$h1, $t1, $s1] = tvaCaHtLigne(100.0, '94.00', 6.0);
verifie('tvaCaHtLigne : le taux du produit d’abord : 100 € TTC à 6 % = 94,34 € HT (pas les 94,00 € de sales_net)', $proche($h1, 94.34) && $t1 === 6.0 && $s1 === 'produit');
[$h2, $t2, $s2] = tvaCaHtLigne(121.0, '100.00', 6.0);
verifie('tvaCaHtLigne : le taux du produit l’emporte sur ce que la ligne laisse lire', $proche($h2, 121 / 1.06) && $t2 === 6.0 && $s2 === 'produit');
[$h3, $t3, $s3] = tvaCaHtLigne(100.0, '94.00', null);
[$h4, $t4] = tvaCaHtLigne(100.0, 79.0, null);
verifie('tvaCaHtLigne : sans taux connu, celui de la ligne (× 0,94 → 6 % : 94,34 € ; × 0,79 → 21 % : 82,64 €)', $proche($h3, 94.34) && $t3 === 6.0 && $s3 === 'ligne' && $proche($h4, 82.64) && $t4 === 21.0);
verifie('tvaCaHtLigne : aucun taux ne se lit : rien (l’appelant garde son estimation)', tvaCaHtLigne(100.0, '95.00', null) === [null, null, null] && tvaCaHtLigne(100.0, null, null) === [null, null, null]);
verifie('tvaCaHtLigne : un taux à 0 % est un taux ; un taux invraisemblable est ignoré', tvaCaHtLigne(50.0, null, 0.0) === [50.0, 0.0, 'produit'] && tvaCaHtLigne(100.0, '94.00', 600.0)[2] === 'ligne');

$l15 = static fn (int $id, float $ttc, ?float $net, array $plus = []): array => ['product_id' => $id, 'product_name' => 'Produit ' . $id, 'category_name' => 'Cat', 'sold_qty' => 1, 'sales_value' => $ttc] + ($net !== null ? ['sales_net' => number_format($net, 2, '.', '')] : []) + $plus;
$P15 = apCondense(['data' => [
    $l15(1, 180.0, 169.20),                                       // × 0,94 : 6 %
    $l15(2, 106.0, 100.0), $l15(2, 53.0, 49.82),                  // deux portions, ÷ 1,06 et × 0,94 : 6 %
    $l15(3, 24.2, 20.0), $l15(3, 10.6, 10.0),                     // 21 % puis 6 % : pas de taux
    $l15(4, 30.0, null),                                          // sans sales_net
    $l15(5, 121.0, 95.59), $l15(5, 0.0, 0.0),                     // × 0,79 : 21 % ; une ligne à 0 € ne compte pas
    $l15(6, 100.0, 95.0),                                         // rien ne se lit
]]);
verifie('apCondense : le taux lu sur les lignes à l’index 5 (6, 6, rien, rien, 21, rien)', ($P15[1][5] ?? null) === 6.0 && ($P15[2][5] ?? null) === 6.0 && $P15[3][5] === null && $P15[4][5] === null && ($P15[5][5] ?? null) === 21.0 && $P15[6][5] === null,
    json_encode(array_map(static fn ($x) => $x[5], $P15)));
verifie('apCondense : le CA TTC reste la somme des sales_value ; sales_net n’est pas gardé', $proche($P15[2][3], 159.0) && count($P15[1]) === 6 && !in_array(169.2, $P15[1], true));
$TL = apTauxLus([[1 => ['A', 'C', 1.0, 10.0, null, 6.0], 2 => ['B', 'C', 1.0, 10.0, null, 6.0], 3 => ['C', 'C', 1.0, 10.0, null, null]], null,
    [1 => ['A', 'C', 1.0, 10.0, null, 6.0], 2 => ['B', 'C', 1.0, 10.0, null, 21.0], 4 => ['D', 'C', 1.0, 10.0], 5 => ['E', 'C', 1.0, 10.0, 0, 12]]]);
verifie('apTauxLus : les tranches d’accord donnent le taux ; en désaccord, sans index 5 ou muettes : rien', $TL === [1 => 6.0, 5 => 12.0], json_encode($TL));
$TX = daTaux([1 => ['ttc' => 1.8, 'ht' => 1.7, 'cout' => 0.68, 'tva' => 6.0], 2 => ['ttc' => 2.0, 'ht' => 1.89, 'cout' => null, 'tva' => null], 5 => ['ttc' => 3.0, 'ht' => 2.48, 'cout' => 1.0, 'tva' => 21.0]],
    [[2 => ['B', 'C', 1.0, 10.0, null, 6.0], 5 => ['E', 'C', 1.0, 10.0, null, 6.0], 7 => ['G', 'C', 1.0, 10.0, null, 21.0]]]);
verifie('daTaux : le catalogue d’abord (1, 5), sinon les lignes (2, 7 hors catalogue)', $TX === [2 => 6.0, 5 => 21.0, 7 => 21.0, 1 => 6.0] || ($TX[1] === 6.0 && $TX[2] === 6.0 && $TX[5] === 21.0 && $TX[7] === 21.0 && count($TX) === 4), json_encode($TX));

$c15 = ['ttc' => 1.80, 'ht' => 1.70, 'cout' => 0.68];
[$caHt, $m, $motif, $methode] = daMarge(100, 180.0, $c15, 6.0);
verifie('daMarge : avec le taux du produit, CA HT = 180 ÷ 1,06 = 169,81 € (170,00 € par les prix du catalogue), marge à la pièce 101,81 €', $proche($caHt, 169.81) && $proche($m, 169.81 - 68.0) && $methode === 'pieces' && $motif === null, json_encode([$caHt, $m]));
[$caHt, $m, , $methode] = daMarge(100, 90.0, ['ttc' => 18.0, 'ht' => 17.0, 'cout' => 6.8], 6.0);
verifie('daMarge : en portions, le taux de la recette sur ce CA HT (90 ÷ 1,06 × 60 %)', $proche($caHt, 84.91) && $proche($m, 90 / 1.06 * 0.6) && $methode === 'taux', json_encode([$caHt, $m]));
[$caHt, $m, $motif] = daMarge(5, 12.1, null, 21.0);
verifie('daMarge : hors catalogue, le taux lu sur les lignes donne le CA HT (10,00 €) ; pas de marge', $proche($caHt, 10.0) && $m === null && $motif === 'prix du catalogue inconnu');
[$caHt, $m, $motif] = daMarge(100, 180.0, $c15 + ['incomplet' => true], 6.0);
verifie('daMarge : coût incomplet : pas de marge, le CA HT reste (169,81 €)', $proche($caHt, 169.81) && $m === null && $motif === 'coût de la recette à compléter');
[$caHt] = daMarge(100, 180.0, $c15);
[$caHt0] = daMarge(100, 180.0, $c15, null);
verifie('daMarge : sans taux, l’estimation d’avant (170,00 €)', $proche($caHt, 170.0) && $proche($caHt0, 170.0));

$D15 = $D;
foreach ($D15['produits'] as $i => $p15) { $D15['produits'][$i]['tva'] = $i === 0 ? 6.0 : ($i === 1 ? 21.0 : null); }
$X15 = daProduits($D15); $T15 = $X15['total'];
$tous15 = array_merge(...array_map(static fn ($f) => array_merge(...array_column($f['cats'], 'produits')), $X15['familles']));
$parNom15 = array_column($tous15, null, 'nom');
$n0 = (string) $D['produits'][0]['nom']; $n1 = (string) $D['produits'][1]['nom']; $n2 = (string) $D['produits'][2]['nom'];
$v15 = static fn (int $i): float => (float) array_sum((array) $D['produits'][$i]['v']);
verifie('daProduits : le CA HT de chaque produit = son TTC ÷ (1 + son taux) ; sans taux, l’estimation', $proche($parNom15[$n0]['ht'], $v15(0) / 1.06) && $proche($parNom15[$n1]['ht'], $v15(1) / 1.21)
    && $proche($parNom15[$n2]['ht'], (float) daMarge(1, $v15(2), ['ttc' => $D['produits'][2]['prix'], 'ht' => $D['produits'][2]['prixHt'], 'cout' => null])[0]), json_encode(array_column($tous15, 'ht', 'nom')));
verifie('daProduits : le total HT est la somme des produits', $proche($T15['ht'], (float) array_sum(array_column($tous15, 'ht'))), json_encode($T15['ht']));
$cr15 = $parNom15[$n0];
verifie('daProduits : le coût matière ne change pas (pièces × coût), la marge suit le CA HT', $proche($cr15['cm'], $cr['cm']) && $proche($cr15['marge'], $cr15['ht'] - $cr15['cm']) && $cr15['marge'] < $cr['marge'], json_encode([$cr15, $cr]));

// Une tranche gardée avec le statut (ms = 1) mais sans le taux lu : relue une fois, puis gardée (ms = 2).
$vieux3 = date('Y-m-d', strtotime('-45 days'));
$cle3 = 'apB3:' . $vieux3 . ':' . $vieux3;
$GLOBALS['reglages'] = [$cle3 => ['quand' => time() - 86400, 'ms' => 1, 'p' => [1 => ['Croissant', 'Croissants', 100.0, 180.0, 0]]]];
$GLOBALS['tfb'] = [$ch($vieux3) => ['data' => [['product_id' => 1, 'product_name' => 'Croissant', 'category_name' => 'Croissants', 'sold_qty' => 100, 'sales_value' => 180.0, 'sales_net' => '169.20', 'margin_status' => 'COMPLETE']]]];
$GLOBALS['lus'] = [];
apTranches2([[3, $vieux3, $vieux3]]);
verifie('15 : sans le statut demandé, la tranche gardée n’est pas relue', $GLOBALS['lus'] === []);
$lu = apTranches2([[3, $vieux3, $vieux3]], true);
verifie('15 : gardée sans le taux lu (ms 1) : relue une fois, le taux à l’index 5, ms 2', count($GLOBALS['lus']) === 1 && ($lu['3:' . $vieux3][1][5] ?? null) === 6.0 && ($GLOBALS['reglages'][$cle3]['ms'] ?? 0) === 2
    && ($GLOBALS['reglages'][$cle3]['p'][1][5] ?? null) == 6.0, json_encode($GLOBALS['reglages'][$cle3] ?? null));
$GLOBALS['lus'] = [];
$lu = apTranches2([[3, $vieux3, $vieux3]], true);
verifie('15 : …puis gardée, plus relue', $GLOBALS['lus'] === [] && (float) ($lu['3:' . $vieux3][1][5] ?? 0) === 6.0);
$GLOBALS['reglages'][$cle3] = ['quand' => time() - 86400, 'ms' => 1, 'p' => [1 => ['Croissant', 'Croissants', 100.0, 180.0, 0]]];
$GLOBALS['tfb'] = [];
$lu = apTranches2([[3, $vieux3, $vieux3]], true);
verifie('15 : TF Buddy muet pendant cette relecture : l’ancienne lecture est gardée telle quelle (sans taux lu)', abs((float) ($lu['3:' . $vieux3][1][3] ?? 0) - 180.0) < 0.001 && !isset($lu['3:' . $vieux3][1][5]));

// La période entière, comme l'écran la demande : un jour, deux produits ; le 1 au catalogue (6 %), le 2 hors catalogue (lu : 21 %).
$j15 = date('Y-m-d', strtotime('-50 days')); $jp15 = date('Y-m-d', strtotime('-51 days'));
$GLOBALS['reglages'] = [];
$GLOBALS['tfb'] = [$ch($j15) => ['data' => [
    ['product_id' => 1, 'product_name' => 'Croissant', 'category_name' => 'Croissants', 'sold_qty' => 100, 'sales_value' => 180.0, 'sales_net' => '169.20', 'margin_status' => 'COMPLETE'],
    ['product_id' => 2, 'product_name' => 'Eau plate', 'category_name' => 'Softs', 'sold_qty' => 10, 'sales_value' => 18.0, 'sales_net' => '14.22'],
    ['product_id' => 3, 'product_name' => 'Divers', 'category_name' => 'Divers', 'sold_qty' => 1, 'sales_value' => 10.0, 'sales_net' => '9.50']]],
    $ch($jp15) => ['data' => []]];
$GLOBALS['dispo'] = [['id' => 1, 'portion_price_gross' => 1.80, 'portion_price_net' => 1.70, 'tax_value_percent' => 6, 'recipe_cost_net' => 0.68],
    ['id' => 3, 'portion_price_gross' => 10.0, 'portion_price_net' => 9.43]];
$catal = adPrixCatalogue(3);
verifie('adPrixCatalogue : le taux de TVA du produit (`tva`), null s’il n’est pas dit', ($catal[1]['tva'] ?? null) === 6.0 && array_key_exists('tva', $catal[3]) && $catal[3]['tva'] === null);
$_GET = ['shop' => '3', 'du' => $j15, 'au' => $j15];
$R15 = ep_dashboard_analyse_periode();
$pr15 = array_column((array) ($R15['produits'] ?? []), null, 'id');
verifie('la période : `tva` par produit : 6 (catalogue), 21 (lu sur ses lignes), null (ni l’un ni l’autre)', ($pr15[1]['tva'] ?? null) === 6.0 && ($pr15[2]['tva'] ?? null) === 21.0 && array_key_exists('tva', $pr15[3] ?? []) && $pr15[3]['tva'] === null, json_encode(array_column($R15['produits'] ?? [], 'tva', 'id')));
$X16 = daProduits($R15); $par16 = array_column(array_merge(...array_map(static fn ($f) => array_merge(...array_column($f['cats'], 'produits')), $X16['familles'])), null, 'id');
verifie('la période : CA HT 169,81 € (pas 169,20 €), 14,88 € (pas 14,22 €), et l’estimation par les prix pour le dernier (9,43 €)', $proche($par16[1]['ht'], 169.81) && $proche($par16[2]['ht'], 14.88) && $proche($par16[3]['ht'], 9.43),
    json_encode(array_column($par16, 'ht', 'id')));
$_GET = [];
verifie('analyse.js : margeDe prend le taux du produit (p.tva), l’estimation sinon', str_contains($js, 'function margeDe(q, ca, ttc, ht, cout, tva) {')
    && str_contains($js, 'const caHt = tva != null && tva >= 0 ? ca / (1 + tva / 100) : (ttc && ht ? ca * ht / ttc : null);') && str_contains($js, 'M = margeDe(q13, v13, p.prix, p.prixHt, cout, p.tva);'));
$srcA = (string) file_get_contents(__DIR__ . '/../src/dashboard_analyse.php') . (string) file_get_contents(__DIR__ . '/../../consultant/src/analyse_produits.php');
verifie('ni l’Analyse ni les tranches ne prennent sales_net pour CA HT (il ne sert qu’à lire le taux)', substr_count($srcA, "['sales_net']") === 2 && str_contains($srcA, "tvaTauxLigne(\$ttc, (float) \$l['sales_net'])"));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
