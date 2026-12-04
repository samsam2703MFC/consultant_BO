#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests des Franchisés Master (consultant/src/masters.php, 03/12/2026) — sans base, sans réseau : le calcul seul.
 *
 *   php consultant/bin/tests_masters.php
 *
 * Les paliers, le scoring (critère sans mesure neutre), les réglages refusés, le CA moyen (le mois d'ouverture écarté),
 * le 1 % du mois et le 0,5 % de l'année (scoring et objectif de l'année), les actions fantômes (1 ‰ de la valeur du réseau), et la page du Master qui ne
 * montre que son cheptel.
 */

require __DIR__ . '/../src/masters.php';
require __DIR__ . '/../../shared/src/trooper_service.php';   // trooperExpurger : ce que Trooper lit de GET /masters (R31)

$ko = 0; $n = 0;
function ok(bool $c, string $quoi): void
{
    global $ko, $n;
    $n++;
    if (!$c) { $ko++; echo "  KO  $quoi\n"; } else { echo "  ok  $quoi\n"; }
}

$R = mstReglagesDefaut();
$crit = array_column($R['criteres'], null, 'k');
$T = $crit['taches']['paliers'];

// --- les paliers -----------------------------------------------------------------------------------------------------
ok(mstPalier($T, 4.8) === 100, 'notes des tâches 4,8/5 → toute la part');
ok(mstPalier($T, 4.2) === 90, 'notes des tâches 4,2 → palier 90 %');
ok(mstPalier($T, 4.0) === 90, 'notes des tâches 4 pile → palier 90 %');
ok(mstPalier($T, 3.6) === 80, 'notes des tâches 3,6 → palier 80 %');
ok(mstPalier($T, 3.4) === 0, 'notes des tâches sous 3,5 → rien');
ok(mstPalier($T, null) === 0, 'pas de mesure → rien');
ok(mstPalier($crit['visites']['paliers'], 85.0) === 100 && mstPalier($crit['visites']['paliers'], 72.0) === 80, 'visite de marque : 85 → 100 %, 72 → 80 %');

// --- le scoring --------------------------------------------------------------------------------------------------------
$c = mstCriteres($R, ['google' => 4.3, 'objectif' => 115, 'taches' => 4.2, 'visites' => 72]);
ok($c['score'] == 87.5, 'Google 4,3 (20/25), objectif 115 % (25), tâches 4,2 (22,5), visite 72 (20) → 87,5');
ok($c['criteres']['taches']['points'] == 22.5 && $c['criteres']['google']['points'] == 20.0, 'les points de chaque critère');
$c = mstCriteres($R, ['google' => 4.7, 'objectif' => 106, 'taches' => 3.2, 'visites' => null]);
ok($c['score'] == 66.7 && $c['criteres']['visites']['compte'] === false, 'sans visite depuis 3 mois : le critère ne compte pas (50 sur 75 → 66,7)');
$x = $R; $x['sansMesure'] = 'zero';
ok(mstCriteres($x, ['google' => 4.7, 'objectif' => 106, 'taches' => 3.2, 'visites' => null])['score'] == 50.0, 'réglage « zero » : sans mesure, 0 point');
ok(mstCriteres($R, ['google' => null, 'objectif' => null, 'taches' => null, 'visites' => null])['score'] === null, 'aucune mesure : pas de score');

// --- les réglages ------------------------------------------------------------------------------------------------------
[$v, $e] = mstValiderReglages($R);
ok($v !== null && $e === null && $v['tauxMensuel'] == 1.0 && $v['tauxAnnuel'] == 0.5, 'les réglages par défaut : 1 % par mois, 0,5 % sur l’année');
$x = $R; $x['criteres'][0]['poids'] = 40;
[$v, $e] = mstValiderReglages($x);
ok($v === null && str_contains((string) $e, '115'), 'des poids qui ne font pas 100 sont refusés');
$x = $R; $x['criteres'][2]['paliers'] = [[3.5, 80], [4.5, 100], [4, 90]];
[$v] = mstValiderReglages($x);
ok($v !== null && $v['criteres'][2]['paliers'] === [[4.5, 100], [4, 90], [3.5, 80]], 'les paliers se rangent du plus haut seuil au plus bas');
$x = $R; $x['criteres'][0]['paliers'] = [[6, 100]];
[$v] = mstValiderReglages($x);
ok($v === null, 'une note Google au-dessus de 5 est refusée');
$x = $R; $x['criteres'][2]['paliers'] = [[6, 100]];
[$v] = mstValiderReglages($x);
ok($v === null, 'une note des tâches au-dessus de 5 est refusée');
$x = $R; $x['criteres'][1]['paliers'] = [[90, 90], [90, 80]];
[$v] = mstValiderReglages($x);
ok($v === null, 'deux paliers au même seuil sont refusés');
$x = $R; array_pop($x['criteres']);
[$v] = mstValiderReglages($x);
ok($v === null, 'un critère manquant est refusé');
$x = $R; $x['bonusMois'] = 3;
[$v] = mstValiderReglages($x);
ok($v !== null && !isset($v['bonusMois']), 'l’ancien mois de versement du bonus annuel est ignoré (le trimestriel est versé le mois suivant)');
ok(mstMoisTrimestre('2026-11', mstFenetre('2026-11')) === ['2026-10', '2026-11'] && mstMoisTrimestre('2026-03', mstFenetre('2026-03')) === ['2026-01', '2026-02', '2026-03'],
    'le trimestre : de son premier mois au mois demandé');
$x = $R; $x['tauxMensuel'] = 12;
[$v] = mstValiderReglages($x);
ok($v === null, 'un taux du mois au-dessus de 10 % est refusé');
$x = $R; $x['seuilScoring'] = '75'; $x['tauxAnnuel'] = '0.6'; $x['mensuelSelonScoring'] = 1;
[$v] = mstValiderReglages($x);
ok($v !== null && $v['seuilScoring'] === 75 && $v['tauxAnnuel'] === 0.6 && $v['mensuelSelonScoring'] === true, 'seuil, taux en texte et 1 % pondéré acceptés');

// --- le CA moyen, la fenêtre ---------------------------------------------------------------------------------------------
[$moy, $nb] = mstCaMoyen(['2026-01' => null, '2026-02' => 9000.0, '2026-03' => 50000.0, '2026-04' => 52000.0, '2026-05' => 48000.0]);
ok($nb === 3 && $moy == 50000.0, 'le mois d’ouverture (9 000 €) ne compte pas dans le CA moyen');
ok(mstCaMoyen([]) === [0.0, 0], 'sans vente : 0');
$F = mstFenetre('2026-11');
ok(count($F) === 12 && $F[0] === '2025-12' && $F[11] === '2026-11', 'la fenêtre : les 12 mois jusqu’au mois demandé');

// --- le calcul complet --------------------------------------------------------------------------------------------------
$ventes = []; $budgets = []; $notes = []; $visites = [];
foreach ($F as $m) {
    $ventes['3'][$m] = ['ht' => 50000.0, 'ttc' => 53000.0];
    $ventes['5'][$m] = ['ht' => 50000.0, 'ttc' => 53000.0];
    $ventes['2'][$m] = ['ht' => 150000.0, 'ttc' => 159000.0];
    $ventes['4'][$m] = ['ht' => $m < '2026-02' ? 0.0 : 50000.0, 'ttc' => $m < '2026-02' ? 0.0 : 53000.0];
    $budgets['3'][$m] = 50000.0; $budgets['5'][$m] = 50000.0; $budgets['2'][$m] = 150000.0;
    $notes['3'][$m] = 4.8; $notes['5'][$m] = 4.2; $notes['2'][$m] = 3.2;
    $visites['3'][$m] = ['score' => 85, 'le' => $m . '-10']; $visites['5'][$m] = ['score' => 72, 'le' => $m . '-12'];
}
$ventes['5']['2026-11'] = ['ht' => 66000.0, 'ttc' => 70000.0];
$budgets['5']['2026-11'] = 61000.0;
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
    'tachesNotes' => $notes, 'tachesJours' => ['releves' => 30, 'total' => 30], 'visitesScore' => $visites, 'budgets' => $budgets,
    'masters' => [['id' => 1, 'nom' => 'Master A', 'email' => 'a@exemple.be', 'region' => 'Charleroi', 'couleur' => '#8D1D2C', 'taux' => null, 'depuis' => null, 'jeton' => 'x'],
        ['id' => 2, 'nom' => 'Master B', 'email' => null, 'region' => 'Brabant wallon', 'couleur' => null, 'taux' => '2.00', 'depuis' => null, 'jeton' => 'y']],
    'cps' => [['cp' => '6041', 'master_id' => 1, 'origine' => 'cercle'], ['cp' => '5140', 'master_id' => 1, 'origine' => 'cercle'],
        ['cp' => '1435', 'master_id' => 2, 'origine' => 'province']],
    'chalandise' => ['3' => [['cp' => '6041', 'origine' => 'cercle']]]];
// La reprise par la marque est essayée plus bas : ici, sans elle (seuil 0, jamais atteint).
$p['role'] = ['repriseSeuil' => 0] + mstRoleDefaut();
$D = mstCalcul($p);
$parId = []; foreach ($D['magasins'] as $m) { $parId[$m['id']] = $m; }
$msA = $D['masters'][0]; $msB = $D['masters'][1];
ok($parId['3']['master'] === 1 && $parId['5']['master'] === 1 && $parId['2']['master'] === 2 && $parId['4']['master'] === null, 'le cheptel se déduit du code postal ; Halle hors zone');
ok($msA['magasins'] === ['3', '5'], 'le cheptel de A : Gosselies et Sombreffe');
ok(count($D['moisAn']) === 11 && $D['moisAn'][0] === '2026-01', 'l’année : de janvier au mois demandé');
ok($parId['3']['score'] == 100.0 && $parId['5']['score'] == 87.5 && $parId['2']['score'] == 66.7, 'le scoring du mois : 100, 87,5, 66,7');
ok($parId['5']['objectifPct'] === 115 && $parId['5']['taches']['note'] == 4.2 && $parId['5']['visite']['score'] === 72, 'les mesures du mois');
ok($parId['5']['mensuel'] == 660.0 && $parId['5']['mensuelMax'] == 660.0, 'Sombreffe : 1 % de 66 000 € = 660 €, versé quel que soit le scoring');
ok($parId['3']['mensuel'] == 500.0 && $msA['mensuel'] == 1160.0, 'le 1 % du Master : la somme de ses magasins');
ok($msB['taux'] == 2.0 && $msB['tauxPropre'] === true && $parId['2']['mensuel'] == 3000.0, 'un taux propre au Master (2 %) remplace le 1 %');
ok($D['moisTri'] === ['2026-10', '2026-11'] && $parId['5']['annuel']['mois'] === 2, 'le bonus trimestriel : octobre et novembre (T4)');
ok($parId['5']['annuel']['caHt'] == 116000.0 && $parId['5']['annuel']['enJeu'] == 580.0, 'le 0,5 % : sur le CA HT du trimestre (116 000 € → 580 €)');
ok($parId['5']['annuel']['scoring'] == 87.5 && $parId['5']['annuel']['scoringOk'] && $parId['5']['annuel']['objectifPct'] === 111 && $parId['5']['annuel']['acquis'] == 580.0,
    'Sombreffe : scoring 87,5 ≥ 80 et objectif du trimestre 111 % → le 0,5 % est acquis');
ok($parId['2']['annuel']['scoringOk'] === false && $parId['2']['annuel']['acquis'] == 0.0 && $parId['2']['annuel']['enJeu'] == 1500.0, 'Corbais : scoring 66,7 sous 80 → le 0,5 % n’est pas acquis');
ok($msA['annuelEnJeu'] == 1080.0 && $msA['annuelAcquis'] == 1080.0 && $msB['annuelAcquis'] == 0.0, 'le 0,5 % du Master : en jeu et acquis');
ok($parId['4']['mensuel'] === null && $parId['4']['annuel']['enJeu'] === null, 'hors zone : rien');
ok($parId['4']['moisMoyenne'] === 10 && $parId['4']['caMoyen'] == 50000.0, 'Halle : CA moyen sur ses 10 mois vendus');
$p3 = $p; $p3['reglages']['mensuelSelonScoring'] = true;
$D3 = mstCalcul($p3);
ok(array_column($D3['magasins'], null, 'id')['5']['mensuel'] == 577.5, 'réglage « 1 % selon le scoring » : 660 € × 87,5 % = 577,50 €');
$p4 = $p; $p4['budgets']['5'] = ['2026-11' => 80000.0];
ok(array_column(mstCalcul($p4)['magasins'], null, 'id')['5']['annuel']['objectifOk'] === false, 'objectif du trimestre manqué → le 0,5 % n’est pas acquis');
$p5 = $p; $p5['reglages']['seuilObjectif'] = 0; $p5['reglages']['seuilScoring'] = 50; unset($p5['budgets']['2']);
ok(array_column(mstCalcul($p5)['magasins'], null, 'id')['2']['annuel']['acquis'] == 1500.0, 'objectif à 0 : pas de condition de CA, même sans budget (Corbais : sans budget, scoring 50 sur Google et tâches, seuil 50)');
// Valeur : CA moyen × 12 × 0,7.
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
ok($D2['reseau'] == $D['reseau'] && $D2['masters'][0]['mensuel'] == $msA['mensuel'], 'un magasin à ouvrir ne compte ni dans la rémunération ni dans la valeur du réseau');
ok(array_column(mstVueMaster($D2, 1)['prevus'], 'id') === ['p7'], 'la page du Master montre ses magasins à ouvrir, pas les autres');
ok($pv['p7']['compte'] === false && $D2['masters'][0]['prevuMensuel'] == 0.0, 'un magasin à ouvrir ne compte pas dans la rémunération prévue par défaut');
$p3 = $p2; $p3['prevus'][0]['compte'] = 1;
$D3 = mstCalcul($p3); $pv3 = array_column($D3['prevus'], null, 'id');
ok($D3['caMoyenReseau'] > 0 && $pv3['p7']['caPrevuEff'] == $D3['caMoyenReseau'] && $D3['masters'][0]['prevuMensuel'] == round($D3['caMoyenReseau'] / 100, 2),
    'compté sans CA prévu : la moyenne des magasins ouverts × 1 %');
ok($D3['masters'][0]['mensuel'] == $msA['mensuel'] && $D3['reseau'] == $D['reseau'], 'compté : dans la rémunération prévue seulement, jamais dans la réelle ni la valeur du réseau');
$p3['prevus'][0]['ca_prevu'] = '45000';
ok(mstCalcul($p3)['masters'][0]['prevuMensuel'] == 450.0, 'compté avec un CA prévu de 45 000 € : 450 € par mois');
[$v] = mstChampsMagasin(['compte' => true, 'caPrevu' => '45000'], false);
ok($v === ['compte' => 1, 'ca_prevu' => 45000.0], 'le toggle et le CA prévu s’enregistrent');
[$v] = mstChampsMagasin(['caPrevu' => ''], false);
ok($v === ['ca_prevu' => null], 'CA prévu vide : la moyenne du réseau');
[$v, $e] = mstChampsMagasin(['caPrevu' => -5], false);
ok($v === null, 'un CA prévu négatif est refusé');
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

// --- GET /masters lu par Trooper (R31) : jamais le lien personnel d'un Master ------------------------------------------
$Dt = trooperExpurger('/masters', $D);
ok(array_column($D['masters'], 'jeton') === ['x', 'y'], 'le cockpit garde le lien de chaque Master');
ok(!array_filter($Dt['masters'], static fn ($x) => array_key_exists('jeton', $x)), 'lu avec le jeton de Trooper : aucun Master n’a son jeton');
ok(array_column($Dt['masters'], 'nom') === ['Master A', 'Master B'] && $Dt['masters'][0]['magasins'] === ['3', '5'] && $Dt['magasins'] === $D['magasins'],
    'lu avec le jeton de Trooper : la liste reste lisible');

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

// --- le glisser-déposer : où va le code postal -------------------------------------------------------------------------------
ok(mstDestination(['master' => 3]) === [3, null], 'déposé sur un Master');
ok(mstDestination(['master' => '3']) === [3, null], 'identifiant en texte');
ok(mstDestination(['master' => null]) === [null, null], 'déposé hors zone');
ok(mstDestination([])[1] !== null, 'sans master : refusé');
ok(mstDestination(['master' => 0])[1] !== null && mstDestination(['master' => 'x'])[1] !== null && mstDestination(['master' => 2.5])[1] !== null, 'identifiant illisible : refusé');

$z = ['6000' => 1, '6040' => 1, '6220' => 1, '1300' => 2, '5000' => 3];
$d = mstDeplacement(['6220', '6000', '6040', '5000', '5030'], $z, 2, 1);
ok($d['poser'] === ['6220', '6000', '6040', '5000', '5030'], 'vers B : le magasin et toute sa chalandise');
ok($d['retirer'] === ['6220', '6000', '6040', '5000'] && $d['pris'] === ['5000' => 3], 'vers B : retirés de A, 5000 pris à C');
$d = mstDeplacement(['6220', '1300', '5030'], $z, 2, 1);
ok($d['poser'] === ['6220', '5030'] && $d['retirer'] === ['6220'], 'déjà chez B : laissé');
$d = mstDeplacement(['6220', '6000', '1300', '5030'], $z, null, 1);
ok($d['retirer'] === ['6220', '6000'] && $d['poser'] === [], 'hors zone : seuls les codes de son Master sortent');
ok(mstDeplacement(['5030'], $z, null, null) === ['retirer' => [], 'poser' => [], 'pris' => []], 'hors zone déjà : rien');

// --- le magasin pilote ----------------------------------------------------------------------------------------------------
ok(mstPilote('12') === ['12', null] && mstPilote('p3') === ['p3', null] && mstPilote(7) === ['7', null] && mstPilote(null) === [null, null], 'pilote : un magasin, un magasin à ouvrir, ou aucun');
ok(mstPilote('x; DROP')[1] !== null && mstPilote(['1'])[1] !== null, 'pilote illisible : refusé');
ok(mstPiloteDuCheptel('5', ['3', '5'], []) === '5' && mstPiloteDuCheptel('p7', ['3'], ['p7']) === 'p7', 'le pilote dans le cheptel');
ok(mstPiloteDuCheptel('4', ['3', '5'], []) === null && mstPiloteDuCheptel(null, ['3'], []) === null, 'un pilote sorti du cheptel ne compte plus');
$pp = $p; $pp['masters'][0]['pilote'] = '5'; $pp['masters'][1]['pilote'] = '3';
$Dp = mstCalcul($pp);
ok($Dp['masters'][0]['pilote'] === '5' && $Dp['masters'][1]['pilote'] === null, 'le calcul : Sombreffe pilote de A ; Gosselies n’est pas chez B');

// --- le rôle du Master ------------------------------------------------------------------------------------------------------
ok(mstValiderRole(mstRoleDefaut())[0] === ['ans' => 3, 'caMin' => 480000, 'scoring' => 80, 'mois' => 6, 'primeFormation' => 5000, 'repriseSeuil' => 70, 'repriseMois' => 3, 'retourSeuil' => 80], 'rôle : les défauts passent');
ok(mstValiderRole(['ans' => '5', 'caMin' => '550000', 'scoring' => 85, 'mois' => 12, 'primeFormation' => '7500'])[0] === ['ans' => 5, 'caMin' => 550000, 'scoring' => 85, 'mois' => 12, 'primeFormation' => 7500, 'repriseSeuil' => 70, 'repriseMois' => 3, 'retourSeuil' => 80], 'rôle : des nombres en texte');
ok(mstValiderRole(['ans' => 3, 'scoring' => 120, 'mois' => 6, 'primeFormation' => 5000])[1] !== null, 'rôle : scoring au-delà de 100 refusé');
ok(mstValiderRole(['ans' => 3, 'scoring' => 80, 'mois' => 0, 'primeFormation' => 5000])[1] !== null, 'rôle : 0 mois refusé');
ok(mstValiderRole(['ans' => 3, 'scoring' => 80, 'mois' => 6, 'primeFormation' => 5000])[0]['caMin'] === 480000, 'rôle : un réglage d’avant le CA prend 480 000 €');
ok(mstValiderRole(['ans' => 3, 'caMin' => -1, 'scoring' => 80, 'mois' => 6, 'primeFormation' => 5000])[1] !== null, 'rôle : CA négatif refusé');
ok(mstValiderRole(['ans' => 2.5, 'scoring' => 80, 'mois' => 6, 'primeFormation' => 5000])[1] !== null && mstValiderRole('x')[1] !== null, 'rôle : pas de demi-année, un objet');

// --- le magasin repris par la marque ---------------------------------------------------------------------------------------
$r = mstRepris(['01' => 65, '02' => 60, '03' => 69, '04' => 72, '05' => 79, '06' => 80, '07' => 90], 3, 70, 80);
ok($r === ['01' => false, '02' => false, '03' => false, '04' => true, '05' => true, '06' => false, '07' => false], '3 mois sous 70 : repris le mois suivant, rendu au premier mois à 80');
ok(!in_array(true, mstRepris(['01' => 65, '02' => 75, '03' => 60, '04' => 69], 3, 70, 80), true), 'une remontée au-dessus de 70 casse la suite');
ok(!in_array(true, mstRepris(['01' => 65, '02' => null, '03' => 60, '04' => 69], 3, 70, 80), true), 'un mois sans score casse la suite');
ok(mstRepris(['01' => 50, '02' => 50, '03' => 50, '04' => null, '05' => 85], 3, 70, 80)['04'] === true, 'un mois sans score ne rend pas le magasin');
ok(mstValiderRole(['retourSeuil' => 60] + mstRoleDefaut())[1] !== null, 'rôle : le retour sous le seuil de reprise est refusé');
$pr = $p; $pr['role'] = mstRoleDefaut();   // 70, 3 mois, 80
$Dr = mstCalcul($pr); $rId = array_column($Dr['magasins'], null, 'id'); $rB = array_column($Dr['masters'], null, 'id')[2];
ok($rId['2']['repris'] === true && $rId['2']['mensuel'] == 0.0 && $rId['2']['annuel']['acquis'] == 0.0, 'Corbais, 66,7 chaque mois : repris par la marque, ni 1 % ni bonus pour le Master');
ok($rB['repris'] === ['2'] && $rB['mensuel'] == 0.0, 'le Master B voit Corbais repris, son 1 % à 0');
ok($rId['5']['repris'] === false && $rId['5']['mensuel'] == 660.0, 'Sombreffe (87,5) reste au Master');

echo "\n" . ($n - $ko) . " / $n\n";
exit($ko ? 1 : 0);
