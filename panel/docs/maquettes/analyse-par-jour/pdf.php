<?php
declare(strict_types=1);
/**
 * Maquette de l'export PDF de « Tous les produits » (Vendre › Analyse, 04/12/2026) : la page que composerait la route
 * proposée (GET /dashboard/analyse/document?shop=&du=&au=), avec les fonctions RÉELLES des documents du dashboard
 * (panel/src/doc_magasin.php : gabarit A4 version A, DESIGN_SYSTEM.md §13.4) et la marge du serveur (daMarge de
 * panel/src/dashboard_analyse.php). Les données : la réponse de /dashboard/analyse/periode, FICTIVE ici (fausse API des
 * vidéos), passée par fichier.
 *   php pdf.php <periode.json> "<magasin>"   → la page HTML sur la sortie (capturer.cjs l'imprime en PDF)
 */
require __DIR__ . '/../../../../shared/src/doc.php';
require __DIR__ . '/../../../src/doc_magasin.php';
require __DIR__ . '/../../../src/dashboard_analyse.php';

$D = json_decode((string) file_get_contents($argv[1] ?? ''), true);
$magasin = (string) ($argv[2] ?? 'Magasin');
if (!is_array($D) || !isset($D['produits'])) { fwrite(STDERR, "periode.json attendu\n"); exit(2); }

// Chaque produit : pièces, CA TTC et HT, coût matière (CA HT − marge), marge, la période d'avant.
$P = [];
foreach ($D['produits'] as $p) {
    $q = array_sum($p['q']); $v = array_sum($p['v']);
    $c = ['ttc' => $p['prix'], 'ht' => $p['prixHt'], 'cout' => $p['cout']];
    [$ht, $marge] = daMarge((float) $q, (float) $v, $p['prixHt'] !== null ? $c : null);
    $P[] = ['nom' => $p['nom'], 'cat' => $p['cat'], 'groupe' => $p['groupe'], 'q' => $q, 'v' => $v, 'ht' => $ht, 'marge' => $marge,
        'cm' => $marge !== null && $ht !== null ? $ht - $marge : null, 'vp' => (float) $p['vp']];
}
$j = (int) $D['jours']; $jp = (int) $D['precedent']['jours'];
$tot = static function (array $L): array {
    $C = array_filter($L, static fn ($p) => $p['cm'] !== null);
    $caC = array_sum(array_column($C, 'ht'));
    return ['q' => array_sum(array_column($L, 'q')), 'v' => array_sum(array_column($L, 'v')), 'ht' => array_sum(array_map(static fn ($p) => $p['ht'] ?? 0, $L)),
        'cm' => array_sum(array_column($C, 'cm')), 'marge' => array_sum(array_column($C, 'marge')), 'fc' => $caC > 0 ? 100 * array_sum(array_column($C, 'cm')) / $caC : null,
        'vp' => array_sum(array_column($L, 'vp')), 'manque' => count($L) - count($C)];
};
$T = $tot($P);
$zone = static fn (?float $fc): string => $fc === null ? 'mut' : ($fc <= 40 ? 'ok' : ($fc <= 60 ? 'att' : 'ko'));
$evo = static function (float $v, float $vp) use ($j, $jp): array {
    if ($vp <= 0) { return ['t' => 'nouveau', 'c' => 'mut']; }
    $x = 100 * (($v / $j) / ($vp / $jp) - 1);
    return ['t' => ($x >= 0.05 ? '+' : ($x <= -0.05 ? '−' : '')) . number_format(abs($x), 1, ',', ' ') . "\u{00A0}%", 'c' => $x >= 5 ? 'ok' : ($x <= -5 ? 'att' : 'mut')];
};
$cases = static function (array $t) use ($T, $zone, $evo): array {
    $sans = $t['manque'] > 0 && !$t['cm'];
    return [dmQ((float) $t['q']), dmEur($t['v']), dmEur($t['ht']), $sans ? ['t' => 'coût manquant', 'c' => 'mut'] : dmEur($t['cm']),
        ['t' => dmPct($t['fc']), 'c' => $zone($t['fc'])], $sans ? '—' : dmEur($t['marge']), dmPct($T['v'] > 0 ? 100 * $t['v'] / $T['v'] : null), $evo($t['v'], $t['vp'])];
};
$cols = [['Famille · catégorie · produit', '', null], ['Pièces', 'num', 16], ['CA TTC', 'num', 24], ['CA HT', 'num', 24], ['Coût matière', 'num', 24],
    ['Food cost', 'num', 18], ['Marge brute', 'num', 24], ['Part du CA', 'num', 17], ['Évolution', 'num', 18]];

// Par famille, puis famille › catégorie › produit.
$groupes = array_column($D['groupes'], 'nom');
$lignesF = []; $lignes = [];
foreach ($groupes as $g) {
    $L = array_values(array_filter($P, static fn ($p) => $p['groupe'] === $g));
    if ($L === []) { continue; }
    $lignesF[] = array_merge([$g], $cases($tot($L)));
    $cats = [];
    foreach ($L as $p) { $cats[$p['cat']][] = $p; }
    uasort($cats, static fn ($a, $b) => array_sum(array_column($b, 'v')) <=> array_sum(array_column($a, 'v')));
    foreach ($cats as $c => $Lc) {
        $lignes[] = ['groupe' => $g . ' · ' . $c, 'droite' => $cases($tot($Lc))];
        usort($Lc, static fn ($a, $b) => $b['v'] <=> $a['v']);
        foreach ($Lc as $p) { $lignes[] = array_merge([$p['nom']], $cases(['q' => $p['q'], 'v' => $p['v'], 'ht' => $p['ht'], 'cm' => $p['cm'], 'marge' => $p['marge'], 'fc' => $p['cm'] !== null && $p['ht'] ? 100 * $p['cm'] / $p['ht'] : null, 'vp' => $p['vp'], 'manque' => $p['cm'] === null ? 1 : 0])); }
    }
}
$totalL = ['total' => array_merge(['Total de la période'], $cases($T))];
$per = 'du ' . dmDate($D['du']) . ' au ' . dmDate($D['au']);
$corps = dmTuiles([['Chiffre d’affaires TTC', dmEur($T['v'], 0), null, $per], ['Chiffre d’affaires HT', dmEur($T['ht'], 0)], ['Coût matière', dmEur($T['cm'], 0)],
        ['Food cost', dmPct($T['fc']), $zone($T['fc']), 'du CA HT'], ['Marge brute', dmEur($T['marge'], 0)], ['Pièces vendues', dmQ((float) $T['q']), null, count($P) . ' références']])
    . dmTitre('Par famille') . dmTable($cols, array_merge($lignesF, [$totalL]))
    . dmTitre('Par catégorie et produit') . dmTable($cols, array_merge($lignes, [$totalL]))
    . dmNote('Ventes lues dans TF Buddy, jour par jour. Coût matière : pièces × coût de la recette (TF Buddy) ; food cost : coût matière ÷ CA HT ; '
        . 'une recette sans coût est « coût manquant » et sort du food cost et de la marge' . ($T['manque'] ? ' (' . $T['manque'] . ' ici)' : '') . '. Évolution : face aux '
        . $jp . ' jours d’avant (du ' . dmDate($D['precedent']['du']) . ' au ' . dmDate($D['precedent']['au']) . '), au jour.');
echo dmDoc(['lang' => 'fr', 'type' => 'Ventes par produit', 'refs' => $magasin . ' · ' . $per, 'corps' => $corps, 'paysage' => true,
    'pied' => dmPied(['nom' => $magasin], 'Ventes par produit', 'fr'), 'titre' => 'Ventes par produit']);
