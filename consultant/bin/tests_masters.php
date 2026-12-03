#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests des Franchisés Master (consultant/src/masters.php, 03/12/2026) — sans base, sans réseau : le calcul seul.
 *
 *   php consultant/bin/tests_masters.php
 *
 * Les paliers (tâches 100/90/80), la part due, les réglages refusés, le CA moyen (le mois d'ouverture écarté), la
 * redevance par magasin et par Master, les actions fantômes (1 ‰ de la valeur du réseau), et la page du Master qui ne
 * montre que son cheptel.
 */

require __DIR__ . '/../src/masters.php';

$ko = 0; $n = 0;
function ok(bool $c, string $quoi): void
{
    global $ko, $n;
    $n++;
    if (!$c) { $ko++; echo "  KO  $quoi\n"; } else { echo "  ok  $quoi\n"; }
}

$R = mstReglagesDefaut();
$T = $R['criteres'][1]['paliers'];

// --- les paliers -----------------------------------------------------------------------------------------------------
ok(mstPalier($T, 100.0) === 100, 'tâches 100 % → toute la part');
ok(mstPalier($T, 93.0) === 90, 'tâches 93 % → palier 90 %');
ok(mstPalier($T, 90.0) === 90, 'tâches 90 % pile → palier 90 %');
ok(mstPalier($T, 84.0) === 80, 'tâches 84 % → palier 80 %');
ok(mstPalier($T, 79.9) === 0, 'tâches sous 80 % → rien');
ok(mstPalier($T, null) === 0, 'pas de mesure → rien');
ok(mstPalier([[4.5, 100]], 4.5) === 100 && mstPalier([[4.5, 100]], 4.3) === 0, 'Google en tout ou rien (4,5)');

// --- la part due -------------------------------------------------------------------------------------------------------
$c = mstCriteres($R, ['google' => 4.3, 'taches' => 91, 'objectif' => 108, 'visites' => 100]);
ok($c['part'] == 67.0, 'Sombreffe : Google 4,3 (0/30), tâches 91 % (27/30), objectif, visites → 67 %');
ok($c['criteres']['taches']['points'] == 27.0 && $c['criteres']['google']['points'] == 0.0, 'les points de chaque critère');
$c = mstCriteres($R, ['google' => 4.7, 'taches' => 84, 'objectif' => 104, 'visites' => 0]);
ok($c['part'] == 84.0, 'Corbais : tâches 84 % (24/30), visite manquée (0/10) → 84 %');
$c = mstCriteres($R, ['google' => 4.6, 'taches' => 100, 'objectif' => 104, 'visites' => 100]);
ok($c['part'] == 100.0, 'tout bon → 100 %');

// --- les réglages ------------------------------------------------------------------------------------------------------
[$v, $e] = mstValiderReglages($R);
ok($v !== null && $e === null, 'les réglages par défaut sont valables');
$x = $R; $x['criteres'][0]['poids'] = 40;
[$v, $e] = mstValiderReglages($x);
ok($v === null && str_contains((string) $e, '110'), 'des poids qui ne font pas 100 sont refusés');
$x = $R; $x['criteres'][1]['paliers'] = [[80, 80], [100, 100], [90, 90]];
[$v] = mstValiderReglages($x);
ok($v !== null && $v['criteres'][1]['paliers'] === [[100, 100], [90, 90], [80, 80]], 'les paliers se rangent du plus haut seuil au plus bas');
$x = $R; $x['criteres'][0]['paliers'] = [[6, 100]];
[$v] = mstValiderReglages($x);
ok($v === null, 'une note Google au-dessus de 5 est refusée');
$x = $R; $x['criteres'][1]['paliers'] = [[90, 90], [90, 80]];
[$v] = mstValiderReglages($x);
ok($v === null, 'deux paliers au même seuil sont refusés');
$x = $R; array_pop($x['criteres']);
[$v] = mstValiderReglages($x);
ok($v === null, 'un critère manquant est refusé');
$x = $R; $x['taux'] = 12;
[$v] = mstValiderReglages($x);
ok($v === null, 'un taux au-dessus de 10 % est refusé');
$x = $R; $x['tacheFaite'] = 'controlee'; $x['taux'] = '1.8';
[$v] = mstValiderReglages($x);
ok($v !== null && $v['tacheFaite'] === 'controlee' && $v['taux'] === 1.8, 'tâche « contrôlée » et taux en texte acceptés');

// --- le CA moyen, la fenêtre ---------------------------------------------------------------------------------------------
[$moy, $nb] = mstCaMoyen(['2026-01' => null, '2026-02' => 9000.0, '2026-03' => 50000.0, '2026-04' => 52000.0, '2026-05' => 48000.0]);
ok($nb === 3 && $moy == 50000.0, 'le mois d’ouverture (9 000 €) ne compte pas dans le CA moyen');
ok(mstCaMoyen([]) === [0.0, 0], 'sans vente : 0');
$F = mstFenetre('2026-11');
ok(count($F) === 12 && $F[0] === '2025-12' && $F[11] === '2026-11', 'la fenêtre : les 12 mois jusqu’au mois demandé');

// --- le calcul complet --------------------------------------------------------------------------------------------------
$ventes = [];
foreach ($F as $m) {
    $ventes['3'][$m] = ['ht' => 50000.0, 'ttc' => 53000.0];
    $ventes['5'][$m] = ['ht' => 50000.0, 'ttc' => 53000.0];
    $ventes['2'][$m] = ['ht' => 150000.0, 'ttc' => 159000.0];
    $ventes['4'][$m] = ['ht' => $m < '2026-02' ? 0.0 : 50000.0, 'ttc' => $m < '2026-02' ? 0.0 : 53000.0];
}
$ventes['5']['2026-11'] = ['ht' => 66000.0, 'ttc' => 70000.0];
$p = ['mois' => '2026-11', 'fenetre' => $F, 'reglages' => $R,
    'magasins' => ['2' => ['id' => '2', 'nom' => 'Corbais', 'court' => 'Corbais', 'cp' => '1435', 'tauxTfb' => 0.0],
        '3' => ['id' => '3', 'nom' => 'Gosselies', 'court' => 'Gosselies', 'cp' => '6041', 'tauxTfb' => 0.0],
        '4' => ['id' => '4', 'nom' => 'Halle', 'court' => 'Halle', 'cp' => '1500', 'tauxTfb' => 1.5],
        '5' => ['id' => '5', 'nom' => 'Sombreffe', 'court' => 'Sombreffe', 'cp' => '5140', 'tauxTfb' => 1.5]],
    'ventes' => $ventes,
    'google' => ['2' => ['note' => 4.7, 'avis' => 540], '3' => ['note' => 4.6, 'avis' => 312], '5' => ['note' => 4.3, 'avis' => 188]],
    'taches' => ['3' => ['attendues' => 124, 'faites' => 124, 'manquees' => []],
        '5' => ['attendues' => 123, 'faites' => 112, 'manquees' => [['Relevé des températures du soir', 5]]],
        '2' => ['attendues' => 124, 'faites' => 104, 'manquees' => []]],
    'tachesJours' => ['releves' => 30, 'total' => 30],
    'visites' => ['3' => ['attendu' => 2, 'faites' => 2], '5' => ['attendu' => 1, 'faites' => 1], '2' => ['attendu' => 1, 'faites' => 0]],
    'budgets' => ['3' => ['2026-11' => 50000.0], '5' => ['2026-11' => 61000.0], '2' => ['2026-11' => 150000.0]],
    'masters' => [['id' => 1, 'nom' => 'Master A', 'email' => 'a@exemple.be', 'region' => 'Charleroi', 'couleur' => '#8D1D2C', 'taux' => null, 'depuis' => null, 'jeton' => 'x'],
        ['id' => 2, 'nom' => 'Master B', 'email' => null, 'region' => 'Brabant wallon', 'couleur' => null, 'taux' => '2.00', 'depuis' => null, 'jeton' => 'y']],
    'cps' => [['cp' => '6041', 'master_id' => 1, 'origine' => 'cercle'], ['cp' => '5140', 'master_id' => 1, 'origine' => 'cercle'],
        ['cp' => '1435', 'master_id' => 2, 'origine' => 'province']],
    'chalandise' => ['3' => [['cp' => '6041', 'origine' => 'cercle']]]];
$D = mstCalcul($p);
$parId = []; foreach ($D['magasins'] as $m) { $parId[$m['id']] = $m; }
$msA = $D['masters'][0]; $msB = $D['masters'][1];
ok($parId['3']['master'] === 1 && $parId['5']['master'] === 1 && $parId['2']['master'] === 2 && $parId['4']['master'] === null, 'le cheptel se déduit du code postal ; Halle hors zone');
ok($msA['magasins'] === ['3', '5'], 'le cheptel de A : Gosselies et Sombreffe');
ok($parId['5']['part'] == 67.0 && $parId['5']['redevanceMax'] == 990.0 && $parId['5']['redevance'] == 663.3, 'Sombreffe : 67 % de 1,5 % de 66 000 € = 663,30 €');
ok($parId['3']['part'] == 100.0 && $parId['3']['redevance'] == 750.0, 'Gosselies : tout bon, 750 €');
ok($msA['redevance'] == 1413.3 && $msA['redevanceMax'] == 1740.0, 'la redevance de A : la somme de ses magasins');
ok($msB['taux'] == 2.0 && $msB['tauxPropre'] === true && $parId['2']['redevanceMax'] == 3000.0, 'un taux propre au Master (2 %) remplace le taux général');
ok($parId['2']['taches']['pasFaites'] === 20 && $parId['2']['taches']['taux'] === 84, 'Corbais : 20 tâches pas faites, 84 %');
ok($parId['4']['redevance'] === null, 'hors zone : pas de redevance');
ok($parId['4']['moisMoyenne'] === 10 && $parId['4']['caMoyen'] == 50000.0, 'Halle : CA moyen sur ses 10 mois vendus');
ok($parId['5']['objectifPct'] === 115, 'l’objectif : le CA TTC du mois face au budget');
// Valeur : CA moyen × 12 × 0,7. 3 : 420 000 ; 5 : (50 000×11 + 66 000)/12 → moyenne 51 333,33 × 12 × 0,7 ; 2 : 1 260 000 ; 4 : 420 000.
$v5 = round(round((50000 * 11 + 66000) / 12, 2) * 12, 2) * 0.7;
ok(abs($D['reseau']['valeur'] - (420000 + round($v5, 2) + 1260000 + 420000)) < 0.02, 'la valeur du réseau : 0,7 × le CA HT annuel de tous les magasins');
ok($msA['prime'] == round($D['reseau']['valeur'] / 1000, 2) && $msB['prime'] === $msA['prime'], 'la prime : 1 ‰ de la valeur du réseau, la même pour chaque Master');
ok($msA['partReseau'] === (int) round($msA['valeurCheptel'] / $D['reseau']['valeur'] * 100), 'la part du réseau du cheptel');
ok($msB['couleur'] === MST_COULEURS[1], 'sans couleur : celle de la palette');
ok($parId['3']['chalandise'] === [['cp' => '6041', 'origine' => 'cercle']], 'la zone de chalandise du magasin suit');

// --- les magasins à ouvrir ------------------------------------------------------------------------------------------------
$p2 = $p;
$p2['prevus'] = [['id' => 7, 'nom' => 'Fleurus', 'cp' => '6041', 'adresse' => 'rue X', 'ouverture' => '2027-03-01'],
    ['id' => 8, 'nom' => 'Namur', 'cp' => '5000', 'adresse' => '', 'ouverture' => null]];
$p2['chalandise']['p7'] = [['cp' => '6040', 'origine' => 'cercle']];
$D2 = mstCalcul($p2);
$pv = array_column($D2['prevus'], null, 'id');
ok($pv['p7']['master'] === 1 && $pv['p8']['master'] === null, 'un magasin à ouvrir entre dans le cheptel par son code postal');
ok($D2['masters'][0]['prevus'] === ['p7'] && $D2['masters'][1]['prevus'] === [], 'le Master voit ses magasins à ouvrir');
ok($pv['p7']['chalandise'] === [['cp' => '6040', 'origine' => 'cercle']], 'sa zone de chalandise suit (clé p7)');
ok($D2['reseau'] == $D['reseau'] && $D2['masters'][0]['redevance'] == $msA['redevance'], 'un magasin à ouvrir ne compte ni dans la redevance ni dans la valeur du réseau');
ok(array_column(mstVueMaster($D2, 1)['prevus'], 'id') === ['p7'], 'la page du Master montre ses magasins à ouvrir, pas les autres');
[$v, $e] = mstChampsMagasin(['nom' => 'Fleurus', 'cp' => '6220', 'ouverture' => '2027-03'], true);
ok($v !== null && $v['ouverture'] === '2027-03-01', 'ouverture prévue : un mois suffit');
[$v, $e] = mstChampsMagasin(['nom' => 'Fleurus', 'cp' => '62'], true);
ok($v === null, 'un magasin à ouvrir sans code postal lisible est refusé');

// --- la page du Master ---------------------------------------------------------------------------------------------------
$Vu = mstVueMaster($D, 1);
ok($Vu !== null && array_column($Vu['magasins'], 'id') === ['3', '5'], 'le Master ne voit que son cheptel');
ok(!isset($Vu['master']['jeton']) && !isset($Vu['master']['email']) && !isset($Vu['masters']), 'ni son jeton, ni son e-mail, ni les autres Masters');
ok($Vu['reseau']['valeur'] === $D['reseau']['valeur'], 'le total du réseau, sans le détail des autres magasins');
ok(mstVueMaster($D, 9) === null, 'un Master inconnu : rien');

// --- les champs envoyés ----------------------------------------------------------------------------------------------------
[$L, $e] = mstCodes([['cp' => '6041', 'origine' => 'cercle'], '5140', ['cp' => '6041', 'origine' => 'x']]);
ok($L === ['5140' => 'manuel', '6041' => 'manuel'], 'les codes : dédoublonnés, une origine inconnue devient « manuel »');
[$L, $e] = mstCodes([['cp' => '60411']]);
ok($L === null, 'un code postal illisible est refusé');
[$v, $e] = mstChamps(['nom' => '  ', 'email' => 'x'], true);
ok($v === null, 'un Master sans nom est refusé');
[$v, $e] = mstChamps(['nom' => 'Th. Lambert', 'email' => 'th@exemple.be', 'taux' => '', 'couleur' => '#4b3c8c'], true);
ok($v !== null && $v['taux'] === null && $v['couleur'] === '#4B3C8C', 'taux vide = le taux général ; couleur rangée');
[$v, $e] = mstChamps(['taux' => 11], false);
ok($v === null, 'un taux propre au-dessus de 10 % est refusé');

echo "\n" . ($n - $ko) . " / $n\n";
exit($ko ? 1 : 0);
