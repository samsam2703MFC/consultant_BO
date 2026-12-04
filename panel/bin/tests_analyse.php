#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests des règles de Vendre › Analyse (src/franchise/dashboard_analyse.php), sans base ni panel :
 *   php bin/tests_analyse.php
 * la marge réalisée (à la pièce, au taux de la recette pour un produit vendu en portions, recette invraisemblable),
 * la découpe d'une période, l'évolution face à la période d'avant (au jour), la famille d'une catégorie ; Tous les produits
 * (famille › catégorie › produit, coût matière, food cost) et son document PDF (04/12/2026).
 * Les nombres sont des cas de calcul, pas des données du réseau.
 */

require __DIR__ . '/../src/dashboard_analyse.php';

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

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
