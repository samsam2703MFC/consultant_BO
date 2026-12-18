<?php
declare(strict_types=1);
/* Les données FICTIVES de la vidéo Rapports › Ventes et marge (27-04-ventes-marge) :
 *   php panel/tools/videos/mocks/donnees/generer_rapports.php
 * Lit rapports-marge-semaine.json (la réponse de GET /dashboard/rapports/marge du banc, panel/docs/maquettes/clients-panel/
 * banc/rapports_sim.php : produits et montants inventés) et écrit rapports-a4-jour.html : l'A4 « en grand » des 7 derniers
 * jours de la vidéo (vendredi 13 au jeudi 19/11/2026), jour par jour, Boulangerie & Pâtisserie, sans prix, composé par le
 * vrai code (rvfA4Html), au nom du Magasin démo. Le jeudi 19 (aujourd'hui) n'a pas encore de perte encodée. */
require __DIR__ . '/../../../../src/rapport_ventes_fichiers.php';
require __DIR__ . '/../../../../src/doc_magasin.php';

$V = json_decode((string) file_get_contents(__DIR__ . '/rapports-marge-semaine.json'), true);
$du = '2026-11-13'; $au = '2026-11-19';
$jetes = [3101 => 6, 3102 => 2, 3111 => 1, 3201 => 5, 3202 => 3, 3211 => 2, 3311 => 2, 3313 => 1, 3301 => 1];
$L = []; $pertes = [];
foreach (rvfJours($du, $au) as $i => $jour) {
    $f = [0.92, 1.18, 1.31, 0.74, 0.88, 0.97, 0.62][$i];   // vendredi … jeudi ; le jeudi s'arrête à 15 h 40
    $encode = $jour !== $au;
    $pertes[$jour] = $encode ? 'oui' : 'non';
    foreach ($V['produits'] as $p) {
        $q = (int) round($p['qte'] / 7 * $f);
        if ($q < 1) { continue; }
        $ca = round($p['ca'] / 7 * $f, 2);
        $cout = $p['cout'] === null ? null : round($p['cout'] / 7 * $f, 2);
        $j = $encode ? (float) max(0, ($jetes[$p['id']] ?? 0) + (($p['id'] + $i) % 3) - 1) : null;
        $L[] = ['date' => $jour, 'id' => $p['id'], 'secteur' => $p['secteur'], 'groupe' => $p['groupe'], 'cat' => $p['cat'], 'nom' => $p['nom'],
            'qte' => (float) $q, 'ca' => $ca, 'cout' => $cout, 'marge' => $cout === null ? null : round($ca - $cout, 2),
            'pct' => $cout === null || $ca <= 0 ? null : round(($ca - $cout) / $ca * 100, 1),
            'jetes' => $j, 'coutJ' => null, 'seulJete' => false];
    }
}
$D = ['lignes' => $L, 'pertes' => $pertes];
$o = ['choix' => rvfChoix(['s' => ['Boulangerie & Pâtisserie'], 'c' => [], 'p' => []]), 'jour' => true, 'prix' => false,
    'du' => $du, 'au' => $au, 'magasin' => 'Magasin démo'];
file_put_contents(__DIR__ . '/rapports-a4-jour.html', rvfA4Html($D, $o));
echo "rapports-a4-jour.html\n";
