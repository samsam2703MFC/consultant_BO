#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Tests de l'adaptation d'une sous-recette (consultant/bin/adapter_sous_recette.php, 04/12/2026) : le choix des
 * matières et les corps envoyés à TF Buddy, d'après le plan « Enrobage rocher noisette » et la sous-recette n° 632
 * telle que lue en production le 04/12/2026 (lignes et numéros réels ; les matières cherchées sont des doublures).
 * Rien n'est lu ni écrit.
 *
 *   php consultant/bin/tests_adapter_sous_recette.php
 */
const ASR_TEST = true;
require __DIR__ . '/adapter_sous_recette.php';

$echecs = 0;
$v = static function (bool $ok, string $m) use (&$echecs): void {
    if (!$ok) { $echecs++; fwrite(STDERR, 'ÉCHEC : ' . $m . "\n"); }
};

$plan = json_decode((string) file_get_contents(dirname(__DIR__) . '/docs/recettes/enrobage-rocher-noisette.json'), true);
$v(asrPlanErreur($plan) === null, 'le plan livré est complet : ' . (asrPlanErreur($plan) ?? ''));
$v(abs(array_sum(array_column($plan['matieres'], 'quantite')) - (float) $plan['sous_recette']['rendement']) < 0.001, 'le rendement est la somme des matières (1 040 g)');
$v(asrPlanErreur(['sous_recette' => ['id' => 1, 'nom' => 'A', 'nom_actuel' => 'B', 'rendement' => 0], 'matieres' => [['cle' => 'a', 'quantite' => 1, 'id' => 2]]]) !== null, 'un rendement nul est refusé');
$v(asrPlanErreur(['sous_recette' => $plan['sous_recette'], 'matieres' => [['cle' => 'a', 'quantite' => 1]]]) !== null, 'une matière sans numéro ni mots est refusée');

// Les noms.
$v(asrNorm('  Huile de Pépins de raisin ') === 'huile de pepins de raisin', 'nom sans accents ni casse');
$v(asrNorm('Réveillon – Chocolat & Praliné') === asrNorm('reveillon - chocolat &  praline'), 'tirets et signes unifiés');

// La liste des matières, sous plusieurs enveloppes.
$liste = [
    ['id' => 502, 'name' => 'Chocolat Callebaut 811', 'id_unit' => 3],
    ['id' => 503, 'name' => 'Brésilienne noisettes 30%', 'id_unit' => 3],
    ['id' => 397, 'name' => 'Crème debic 40 %', 'id_unit' => 3],
    ['id' => 900, 'name' => 'Chocolat Callebaut 823', 'id_unit' => '3'],
    ['id' => 901, 'name' => 'Huile de pépins de raisin', 'unit_name' => 'g'],
    ['id' => 902, 'name' => 'Pâte de noisette 100 % (Agronuts)', 'id_unit' => 3],
    ['id' => 903, 'name' => 'Noisettes torréfiées concassées', 'id_unit' => 3],
    ['id' => 904, 'name' => 'Pâte à tartiner noisette', 'id_unit' => 3],
    ['id' => 53, 'name' => 'Pain Noisettes Tradition 350 g.', 'id_unit' => 5],
    ['id' => 905, 'name' => 'Huile olive'],
    ['name' => 'sans numéro'],
];
$m = asrMatieres($liste);
$v(count($m) === 10 && $m[900]['unite'] === 3 && $m[901]['unite'] === 3 && $m[905]['unite'] === null, 'matières lues, unité par son numéro ou son nom');
$v(asrMatieres(['data' => $liste]) === $m && asrMatieres(['materials' => $liste]) === $m, 'la liste sous « data » ou « materials »');
$v(asrMatieres(null) === [] && asrMatieres('x') === [], 'une réponse sans liste : rien');

// Chaque ligne trouve sa matière.
$r = asrResoudre($plan, $m);
$v($r['manques'] === [], 'les cinq matières sont trouvées : ' . json_encode($r['manques'], JSON_UNESCAPED_UNICODE));
$v(array_column($r['lignes'], 'id', 'cle') === ['c811' => 502, 'c823' => 900, 'huile' => 901, 'pate' => 902, 'noisettes' => 903], 'les bonnes matières : ' . json_encode(array_column($r['lignes'], 'id', 'cle')));
$v(array_column($r['lignes'], 'quantite', 'cle') === ['c811' => 300.0, 'c823' => 300.0, 'huile' => 120.0, 'pate' => 80.0, 'noisettes' => 240.0], 'les quantités de la recette');

// Une matière absente : rien n'est pris à sa place, les proches sont listées.
$sans = $m; unset($sans[903]);
$r2 = asrResoudre($plan, $sans);
$v(count($r2['manques']) === 1 && $r2['manques'][0]['cle'] === 'noisettes', 'les noisettes manquent');
$v(in_array(503, array_column($r2['manques'][0]['candidats'], 'id'), true) && !in_array(53, array_column($r2['manques'][0]['candidats'], 'id'), true), 'proches : les matières en grammes au mot « noisette », pas le pain à la pièce');
$r3 = asrResoudre($plan, $sans, ['noisettes' => 503]);
$v($r3['manques'] === [] && array_column($r3['lignes'], 'id', 'cle')['noisettes'] === 503, 'le choix tranche');
$v(asrResoudre($plan, $sans, ['noisettes' => 53])['manques'][0]['raison'] !== '' && asrResoudre($plan, $sans, ['noisettes' => 53])['lignes'] !== $r3['lignes'], 'un choix à la pièce est refusé');
$v(count(asrResoudre($plan, $sans, ['noisettes' => 99999])['manques']) === 1, 'un choix inconnu est refusé');
$v(count(asrResoudre($plan, $sans, ['noisettes' => 902])['manques']) === 1, 'une matière prise par deux lignes est refusée');

$v($r2['manques'][0]['absente'] === true, 'absente : elle peut être créée');

// Le champ « prix » : le prix d'achat HT d'un conditionnement, jamais dans le plan (le dépôt est public).
$lus = asrPrix(base64_encode('c823:89.50/10kg, huile:14,20/5000g; pate = 31/2,5 kg'));
$v(asrPrix('') === [] && $lus === ['c823' => ['achat_ht' => 89.5, 'quantite' => 10.0, 'unite' => 'kg'], 'huile' => ['achat_ht' => 14.2, 'quantite' => 5000.0, 'unite' => 'g'],
    'pate' => ['achat_ht' => 31.0, 'quantite' => 2.5, 'unite' => 'kg']], 'prix lus, virgule décimale comprise : ' . json_encode($lus));
$v(asrPrix(base64_encode('c823:89.50')) === null && asrPrix(base64_encode('c823:0/10kg')) === null && asrPrix(base64_encode('c823:10/1l')) === null && asrPrix('%%') === null, 'prix sans quantité, nul ou en litres : refusé en entier');
$v(asrPrixCorps(['achat_ht' => 89.5, 'quantite' => 10.0, 'unite' => 'kg']) === ['reference_purchase_price_net' => 89.5, 'reference_purchase_quantity' => 10.0, 'reference_purchase_unit' => 'kg'], 'le trio du contrat');

// Une matière absente que le plan sait créer : le corps de POST /materials.
$alls = asrAllergenes([['id' => 1, 'code' => 'gluten', 'name' => 'gluten'], ['id' => 7, 'code' => 'milk', 'name' => 'milk'], ['id' => 6, 'code' => 'soybeans', 'name' => 'soybeans'], ['id' => 8, 'code' => 'nuts', 'name' => 'Fruits à coque']]);
$v($alls === ['gluten' => 1, 'milk' => 7, 'soybeans' => 6, 'nuts' => 8, 'fruits a coque' => 8] && asrAllergenes(['data' => [['id' => 7, 'code' => 'milk']]]) === ['milk' => 7], 'allergènes par code et par nom');
$modele = ['id' => 503, 'name' => 'Brésilienne noisettes 30%', 'id_category' => 12, 'id_unit' => 3, 'source_type' => 'OPEN', 'material_type' => 'RAW', 'reference_unit_price_net' => '0.03273000'];
$l823 = array_column($plan['matieres'], null, 'cle')['c823'];
$unPrix = ['achat_ht' => 89.5, 'quantite' => 10.0, 'unite' => 'kg'];
$k = asrCreation($l823, $modele, $alls, $unPrix);
$v($k['erreur'] === null && $k['corps'] === ['name' => 'Chocolat Callebaut 823', 'id_category' => 12, 'id_unit' => 3, 'source_type' => 'OPEN', 'material_type' => 'RAW', 'allergens' => [7, 6],
    'vat_rates' => [['country_code' => 'BE', 'vat_rate' => 6.0]], 'reference_purchase_price_net' => 89.5, 'reference_purchase_quantity' => 10.0, 'reference_purchase_unit' => 'kg'], 'le 823 à créer : ' . json_encode($k, JSON_UNESCAPED_UNICODE));
$v(asrCreation($l823, $modele, $alls, null)['erreur'] !== null, 'sans prix donné : rien');
$v(asrCreation($l823, null, $alls, $unPrix)['erreur'] !== null && asrCreation($l823, ['id_unit' => 5] + $modele, $alls, $unPrix)['erreur'] !== null, 'modèle illisible ou à la pièce : rien');
$v(asrCreation($l823, $modele, ['milk' => 7], $unPrix)['erreur'] !== null, 'un allergène inconnu de TF Buddy : rien, jamais une matière sans lui');
foreach ($plan['matieres'] as $pm) {
    if (!isset($pm['creer'])) { continue; }
    $avec = $m + [9999 => ['id' => 9999, 'nom' => $pm['creer']['nom'], 'unite' => 3]];
    foreach ([900, 901, 902, 903] as $x) { unset($avec[$x]); }
    $rr = asrResoudre($plan, $avec);
    $v(array_column($rr['lignes'], 'id', 'cle') === ['c811' => 502, $pm['cle'] => 9999] && count($rr['manques']) === 3, 'une fois créée, « ' . $pm['creer']['nom'] . ' » est retrouvée par sa seule ligne');
}
$mauvais = $plan; $mauvais['matieres'][1]['creer']['nom'] = 'Chocolat au lait';
$v(asrPlanErreur($mauvais) !== null, 'un nom à créer que « cherche » ne retrouverait pas est refusé');

// Deux matières possibles : rien n'est pris.
$deux = $m; $deux[906] = ['id' => 906, 'nom' => 'Callets lait 823 - 10 kg', 'unite' => 3];
$r4 = asrResoudre($plan, $deux);
$v(count($r4['manques']) === 1 && $r4['manques'][0]['cle'] === 'c823' && count($r4['manques'][0]['candidats']) === 2 && $r4['manques'][0]['absente'] === false, 'deux « 823 » : à trancher, jamais à créer');
// La matière fixée par son numéro doit porter son nom.
$autre = $m; $autre[502]['nom'] = 'Chocolat blanc W2';
$v(asrResoudre($plan, $autre)['manques'][0]['cle'] === 'c811', 'le n° 502 renommé arrête tout');
$v(asrResoudre($plan, [905 => $m[905]] + $m)['lignes'][2]['id'] === 901, 'une matière à l\'unité inconnue n\'est jamais prise');

// Le champ « choix ».
$v(asrChoix('') === [] && asrChoix(base64_encode(' c823:745, huile=812 ')) === ['c823' => 745, 'huile' => 812], 'choix lus');
$v(asrChoix('pas du base64 !') === null && asrChoix(base64_encode('c823:745; rm -rf /')) === null && asrChoix(base64_encode('c823')) === null, 'choix illisible : refusé en entier');

// La sous-recette n° 632 comme TF Buddy la rend (04/12/2026).
$lu = ['id' => 632, 'name' => 'Ganache Noisette', 'id_unit' => 3, 'yield_quantity' => '1250.00', 'id_storage' => 30, 'id_category' => 4, 'is_subrecipe' => 1,
    'materials' => [
        ['connection_id' => 1451, 'id' => 503, 'quantity' => '250.00', 'waste_amount_perc' => '0.0000', 'name' => 'Brésilienne noisettes 30%', 'id_unit' => 3],
        ['connection_id' => 1449, 'id' => 502, 'quantity' => '500.00', 'waste_amount_perc' => '0.0000', 'name' => 'Chocolat Callebaut 811', 'id_unit' => 3],
        ['connection_id' => 1450, 'id' => 397, 'quantity' => '500.00', 'waste_amount_perc' => '2.0000', 'name' => 'Crème debic 40 %', 'id_unit' => 3],
    ],
    'subrecipes' => [], 'preparation_types' => [['id' => 2, 'name' => 'Fonte', 'duration_second' => 600]], 'preparation_steps' => [], 'main_photo' => 'https://exemple/photo.jpg'];
$s = asrCorpsSous($plan, $lu, $r['lignes']);
$c = $s['corps'] ?? [];
$v($s['erreur'] === null && $s['deja'] === false, 'corps prêt : ' . ($s['erreur'] ?? ''));
$v(array_keys($c) === ['name', 'yield_quantity', 'id_unit', 'id_storage', 'id_category', 'materials', 'subrecipes', 'preparation_types', 'preparation_steps'], 'les champs du contrat, aucun champ photo ni id : ' . implode(',', array_keys($c)));
$v($c['name'] === 'Enrobage Rocher-Noisette' && $c['yield_quantity'] === 1040.0 && $c['id_storage'] === 30 && $c['id_category'] === 4, 'nom, rendement, stockage et catégorie gardés');
$v($c['materials'][0] === ['id' => 502, 'quantity' => 300.0, 'connection_id' => 1449, 'waste_amount_perc' => 0.0], 'le 811 garde sa ligne : ' . json_encode($c['materials'][0]));
$v($c['materials'][1] === ['id' => 900, 'quantity' => 300.0, 'waste_amount_perc' => 0.0], 'une matière neuve part sans ligne ni perte');
$v(array_column($c['materials'], 'id') === [502, 900, 901, 902, 903], 'la brésilienne et la crème ne repartent pas');
$v($c['subrecipes'] === [] && $c['preparation_types'] === [['id' => 2, 'duration_second' => 600]], 'types de préparation tels que lus, au format du contrat');
$v(count($c['preparation_steps']) === 6 && $c['preparation_steps'][3] === 'Ajouter les noisettes FROIDES.' && $c['preparation_steps'][5] === 'Napper à la louche.', 'les six étapes de la recette, en textes');

// La relecture.
$apres = ['name' => 'Enrobage Rocher-Noisette', 'yield_quantity' => '1040.00', 'id_unit' => 3,
    'materials' => array_map(static fn ($l, $i) => ['id' => $l['id'], 'connection_id' => 2000 + $i, 'quantity' => number_format($l['quantity'], 2, '.', ''), 'waste_amount_perc' => '0.0000'], $c['materials'], array_keys($c['materials'])),
    'preparation_steps' => array_map(static fn ($t, $i) => ['step_number' => $i + 1, 'step_description' => $t], $c['preparation_steps'], array_keys($c['preparation_steps']))];
$v(asrSousPareille($c, $apres), 'relue pareille (quantités en texte, étapes en objets)');
$v(!asrSousPareille($c, $lu) && !asrSousPareille($c, null) && !asrSousPareille($c, []), 'relue inchangée ou vide : pas pareille');
$v(asrCorpsSous($plan, $apres + ['id_storage' => 30, 'id_category' => 4], $r['lignes'])['deja'] === true, 'relancer : déjà en place');

// Ce qui arrête tout.
$v(asrCorpsSous($plan, ['name' => 'Ganache'] + $lu, $r['lignes'])['erreur'] !== null, 'un autre nom arrête tout');
$v(asrCorpsSous($plan, ['id_unit' => 5] + $lu, $r['lignes'])['erreur'] !== null, 'une sous-recette à la pièce arrête tout');
$v(asrCorpsSous($plan, array_diff_key($lu, ['id_storage' => 1]), $r['lignes'])['erreur'] !== null, 'sans stockage lu : rien');
$v(asrCorpsSous($plan, ['subrecipes' => [['id' => 346, 'quantity' => 10]]] + $lu, $r['lignes'])['erreur'] !== null, 'une sous-recette imbriquée arrête tout');
$v(asrCorpsSous($plan, $lu + ['competences' => [['id' => 1]]], $r['lignes'])['erreur'] !== null, 'des compétences requises arrêtent tout');
$v(asrCorpsSous($plan, ['materials' => [['id' => 503]]] + $lu, $r['lignes'])['erreur'] !== null, 'une ligne illisible arrête tout');

// La recette de produit n° 631 comme TF Buddy la rend (04/12/2026).
$r631 = ['id' => 631, 'name' => 'Réveillon – Chocolat & Praliné', 'id_product' => 6700154,
    'materials' => [['connection_id' => 1448, 'id' => 781, 'quantity' => '1.00', 'waste_amount_perc' => '0.0000', 'name' => 'Entremet 120Ø - Praline', 'id_unit' => 5]],
    'subrecipes' => [['connection_id' => 1452, 'id' => 632, 'quantity' => '150.00', 'name' => 'Ganache Noisette', 'id_unit' => 3]],
    'preparation_types' => [],
    'preparation_steps' => [['step_number' => 1, 'step_description' => 'Faire Chaufffer la crme fraiche'], ['step_number' => 2, 'step_description' => "ajouter le chocolat\r\n"],
        ['step_number' => 3, 'step_description' => 'rajouter la bréslienne'], ['step_number' => 4, 'step_description' => 'napper à 32 degré']]];
$x = asrCorpsRecette($plan['recettes'][0], $r631, 632, $plan['etapes']);
$cr = $x['corps'] ?? [];
$v($x['erreur'] === null && $x['deja'] === false, 'recette prête : ' . ($x['erreur'] ?? ''));
$v(array_keys($cr) === ['materials', 'subrecipes', 'preparation_types', 'preparation_steps'], 'les deux listes et les préparations, rien d\'autre');
$v($cr['materials'] === [['id' => 781, 'quantity' => 1.0, 'connection_id' => 1448, 'waste_amount_perc' => 0.0]], 'la matière telle que lue');
$v($cr['subrecipes'] === [['id' => 632, 'quantity' => 150.0, 'connection_id' => 1452]], 'les 150 g d\'enrobage gardés, sans perte (le contrat l\'exige nulle)');
$v($cr['preparation_steps'] === $plan['etapes'], 'les étapes du plan remplacent celles de la ganache');
$v(asrCorpsRecette($plan['recettes'][0], ['preparation_steps' => $plan['etapes']] + $r631, 632, $plan['etapes'])['deja'] === true, 'relancer : étapes déjà en place');
$v(asrCorpsRecette($plan['recettes'][0], ['name' => 'Autre'] + $r631, 632, $plan['etapes'])['erreur'] !== null, 'un autre nom : étapes non touchées');
$v(asrCorpsRecette($plan['recettes'][0], ['subrecipes' => []] + $r631, 632, $plan['etapes'])['erreur'] !== null, 'la recette ne porte plus la sous-recette : non touchée');
$v(asrCorpsRecette($plan['recettes'][0], ['materials' => [['id' => 781]]] + $r631, 632, $plan['etapes'])['erreur'] !== null, 'une ligne illisible : rien');

// --- Créer une sous-recette, l'ajouter à des recettes, remplacer un prix (la « Ganache Montée », 04/12/2026) -------------
$gm = json_decode((string) file_get_contents(__DIR__ . '/../docs/recettes/ganache-montee.json'), true);
$v(asrPlanErreur($gm) === null, 'le plan de la ganache montée est complet : ' . (asrPlanErreur($gm) ?? ''));
$v(abs(array_sum(array_column($gm['matieres'], 'quantite')) - $gm['sous_recette']['rendement']) < 0.001, 'ganache montée : le rendement est la somme des matières');
$v(!preg_match('/\d\s*(€|eur)/i', (string) file_get_contents(__DIR__ . '/../docs/recettes/ganache-montee.json')), 'aucun prix dans le plan (le dépôt est public)');
$mg = [397 => ['id' => 397, 'nom' => 'Crème debic 40 %', 'unite' => 3], 502 => ['id' => 502, 'nom' => 'Chocolat Callebaut 811', 'unite' => 3]];
$rg = asrResoudre($gm, $mg);
$v($rg['manques'] === [] && array_column($rg['lignes'], 'quantite', 'id') === [397 => 1000.0, 502 => 300.0], 'la crème et le 811, par leur numéro');

// Le plan : à adapter ou à créer, jamais les deux ; une sous-recette neuve demande une quantité à chaque recette.
$pe = static function (array $change, ?int $recette = null, array $rc = []) use ($gm): ?string {
    $p = $gm;
    $p['sous_recette'] = $change + $p['sous_recette'];
    if ($recette !== null) { $p['recettes'][$recette] = $rc + $p['recettes'][$recette]; }
    return asrPlanErreur($p);
};
$v($pe(['id' => 700]) !== null && $pe(['creer' => ['comme' => '632']]) !== null && $pe(['creer' => []]) !== null, 'créer : une sous-recette modèle, sans numéro');
$sansQ = $gm; unset($sansQ['recettes'][0]['quantite']);
$v(asrPlanErreur($sansQ) !== null && $pe([], 0, ['quantite' => 0]) !== null && $pe([], 0, ['quantite' => 'x']) !== null, 'sous-recette à créer : chaque recette dit son poids');
$v($pe([], 0, ['etapes' => 'non']) !== null && $pe([], 0, ['etapes' => ['']]) !== null && $pe([], 0, ['etapes' => ['Dresser.']]) === null, '« etapes » d\'une recette : une liste, ou false');
$v($pe([], 1, ['id' => 631]) !== null, 'une recette nommée deux fois est refusée');
$rp = $gm; $rp['matieres'][1]['remplacer_prix'] = 'oui';
$v(asrPlanErreur($rp) !== null && array_column($plan['matieres'], null, 'cle')['noisettes']['remplacer_prix'] === true, '« remplacer_prix » : vrai ou faux ; la ligne des noisettes (la Brésilienne, par « choix ») le porte');
$v(asrPlanErreur($plan) === null, 'le plan de l\'enrobage (à adapter) reste bon');

// La liste des sous-recettes, quelle que soit l'enveloppe.
$v(asrSousRecettes([['id' => 346, 'name' => 'Ganache'], ['id' => '632', 'name' => ' Enrobage Rocher-Noisette '], ['id' => 9], 'x']) === [346 => 'Ganache', 632 => 'Enrobage Rocher-Noisette']
    && asrSousRecettes(['data' => [['id' => 346, 'name' => 'Ganache']]]) === [346 => 'Ganache'] && asrSousRecettes(null) === [], 'sous-recettes lues');

// Le corps de POST /subrecipes, rangé comme la sous-recette modèle.
$mod = ['id' => 632, 'name' => 'Enrobage Rocher-Noisette', 'id_unit' => 3, 'id_storage' => 30, 'id_category' => 4];
$k = asrCorpsCreation($gm, $mod, 1, $rg['lignes']);
$v($k['erreur'] === null && $k['corps'] === ['id_brand' => 1, 'name' => 'Ganache Montée', 'is_subrecipe' => 1, 'id_unit' => 3, 'yield_quantity' => 1300.0, 'id_category' => 4, 'id_storage' => 30,
    'materials' => [['id' => 397, 'quantity' => 1000.0, 'waste_amount_perc' => 0.0], ['id' => 502, 'quantity' => 300.0, 'waste_amount_perc' => 0.0]], 'subrecipes' => [],
    'preparation_steps' => $gm['etapes']], 'la ganache montée à créer : ' . json_encode($k, JSON_UNESCAPED_UNICODE));
$v(asrCorpsCreation($gm, ['id_brand' => 3] + $mod, 1, $rg['lignes'])['corps']['id_brand'] === 3, 'la marque de la sous-recette modèle d\'abord');
$v(asrCorpsCreation($gm, null, 1, $rg['lignes'])['erreur'] !== null && asrCorpsCreation($gm, $mod, null, $rg['lignes'])['erreur'] !== null
    && asrCorpsCreation($gm, array_diff_key($mod, ['id_storage' => 1]), 1, $rg['lignes'])['erreur'] !== null && asrCorpsCreation($gm, $mod, 1, [])['erreur'] !== null, 'sans modèle, sans marque, sans stockage ou sans matière : rien');
$creee = ['id' => 641, 'name' => 'Ganache Montée', 'yield_quantity' => '1300.00', 'id_unit' => 3, 'id_storage' => 30, 'id_category' => 4,
    'materials' => [['id' => 397, 'connection_id' => 1460, 'quantity' => '1000.00', 'waste_amount_perc' => '0.0000'], ['id' => 502, 'connection_id' => 1461, 'quantity' => '300.00', 'waste_amount_perc' => '0.0000']],
    'subrecipes' => [], 'preparation_types' => [], 'preparation_steps' => array_map(static fn ($t, $i) => ['step_number' => $i + 1, 'step_description' => $t], $gm['etapes'], array_keys($gm['etapes']))];
$v(asrSousPareille($k['corps'], $creee) && !asrSousPareille($k['corps'], ['yield_quantity' => '1000.00'] + $creee), 'créée, puis relue pareille');
// Relancer : elle existe, le plan la reprend comme une sous-recette à adapter, et il n'y a rien à écrire.
$gm2 = $gm; $gm2['sous_recette'] = ['id' => 641, 'nom_actuel' => 'Ganache Montée'] + $gm['sous_recette'];
$v(asrCorpsSous($gm2, $creee, $rg['lignes'])['deja'] === true, 'relancer : la sous-recette créée est déjà en place');

// Une bûche reçoit ses 50 g : la ligne est ajoutée, ses matières et ses étapes restent les siennes.
$b628 = ['id' => 628, 'name' => 'Bûche Chocolat - 4/6 personnes', 'id_product' => 4100007,
    'materials' => [['connection_id' => 1440, 'id' => 776, 'quantity' => '1.00', 'waste_amount_perc' => '0.0000', 'name' => 'Buche Crème Fraiche Chocolat - 16 cm', 'id_unit' => 5]],
    'subrecipes' => [], 'preparation_types' => [], 'preparation_steps' => []];
$r628 = ['id' => 628, 'nom' => 'Bûche Chocolat - 4/6 personnes', 'quantite' => 50, 'etapes' => false];
$v(array_column($gm['recettes'], 'quantite', 'id') === [631 => 50, 624 => 50, 625 => 50], 'ganache montée : 50 g dans le Réveillon et les deux bûches chocolat praliné');
// Le Réveillon garde ses 150 g d'enrobage et ses étapes, et reçoit ses 50 g.
$x = asrCorpsRecette($gm['recettes'][0], ['preparation_steps' => $plan['etapes']] + $r631, 641, null);
$v($x['erreur'] === null && $x['ajout'] === true && $x['corps']['subrecipes'] === [['id' => 632, 'quantity' => 150.0, 'connection_id' => 1452], ['id' => 641, 'quantity' => 50.0]]
    && $x['corps']['preparation_steps'] === $plan['etapes'], 'le Réveillon : l\'enrobage gardé, la ganache ajoutée, ses étapes intactes');
// Le champ « recettes ».
$v(asrNumeros('') === [] && asrNumeros(base64_encode(' 631, 624 ;631')) === [631, 624] && asrNumeros(base64_encode('631,abc')) === null && asrNumeros('%%') === null, 'recettes choisies au lancement');
$x = asrCorpsRecette($r628, $b628, 641, null);
$v($x['erreur'] === null && $x['ajout'] === true && $x['deja'] === false && $x['corps'] === ['materials' => [['id' => 776, 'quantity' => 1.0, 'connection_id' => 1440, 'waste_amount_perc' => 0.0]],
    'subrecipes' => [['id' => 641, 'quantity' => 50.0]], 'preparation_types' => [], 'preparation_steps' => []], 'la bûche reçoit 50 g : ' . json_encode($x, JSON_UNESCAPED_UNICODE));
$avec = ['subrecipes' => [['connection_id' => 1470, 'id' => 641, 'quantity' => '50.00']]] + $b628;
$v(asrCorpsRecette($r628, $avec, 641, null)['deja'] === true && asrCorpsRecette($r628, $avec, 641, null)['ajout'] === false, 'relancer : les 50 g sont déjà là');
$x = asrCorpsRecette($r628, ['subrecipes' => [['connection_id' => 1470, 'id' => 641, 'quantity' => '80.00'], ['connection_id' => 1471, 'id' => 346, 'quantity' => '300.00']]] + $b628, 641, null);
$v($x['deja'] === false && $x['corps']['subrecipes'] === [['id' => 641, 'quantity' => 50.0, 'connection_id' => 1470], ['id' => 346, 'quantity' => 300.0, 'connection_id' => 1471]], 'un autre poids est corrigé, sa ligne et les autres sous-recettes gardées');
$x = asrCorpsRecette($r628, ['preparation_steps' => [['step_number' => 1, 'step_description' => 'Décongeler.']]] + $b628, 641, null);
$v($x['corps']['preparation_steps'] === ['Décongeler.'], '« etapes » : false laisse à la recette ses propres étapes');
$v(asrCorpsRecette($r628, ['name' => 'Autre'] + $b628, 641, null)['erreur'] !== null, 'une bûche d\'un autre nom n\'est pas touchée');
$v(asrCorpsRecette($plan['recettes'][0], $r631, 632, $plan['etapes'])['ajout'] === false, 'sans quantité : aucune ligne ajoutée');

// Remplacer un prix : le prix d'un gramme, les trois corps, la relecture dans un coût.
$p990 = asrPrix(base64_encode('c811:9,90/1kg'))['c811'];
$v(abs(asrPrixUnitaire($p990) - 0.0099) < 1e-12 && asrPrixGrammes($p990) === 1000.0 && abs(asrPrixUnitaire(['achat_ht' => 99.0, 'quantite' => 10000.0, 'unite' => 'g']) - 0.0099) < 1e-12, 'le prix d\'un gramme');
$v(asrNombre(9.9) === '9.9' && asrNombre(1.0) === '1' && asrNombre(0.0) === '0' && asrNombre(12.3456) === '12.3456' && asrNombre(2.50) === '2.5', 'les nombres en texte du contrat');
$v(asrPrixRemplacement($p990, [2, '3', 4, 5]) === ['central' => ['purchase_price_net' => '9.9', 'purchase_quantity' => '1', 'purchase_unit' => 'kg'],
    'fiche' => ['reference_purchase_price_net' => 9.9, 'reference_purchase_quantity' => 1.0, 'reference_purchase_unit' => 'kg'],
    'magasins' => ['shop_ids' => [2, 3, 4, 5], 'pack_price' => 9.9, 'package_size' => 1000.0]], 'les trois écritures d\'un prix remplacé');
$v(asrMemePrix('0.00990000', 0.0099) && asrMemePrix(0.0099, 0.0099) && !asrMemePrix('0.02462000', 0.0099) && !asrMemePrix(null, 0.0099) && !asrMemePrix('', 0.0099) && !asrMemePrix('0.00991000', 0.0099), 'un prix relu : le même, ou non');
$cout = ['id' => 632, 'elements' => [['material_id' => 503, 'ingredient_id' => 503, 'price_net' => 0.03273], ['material_id' => 502, 'ingredient_id' => 502, 'local_unit_price_net' => '0.02462000', 'price_net' => 0.02462],
    ['material_id' => 782, 'price_net' => null]]];
$v(asrPrixDansCout($cout, 502) === 0.02462 && asrPrixDansCout($cout, 782) === null && asrPrixDansCout($cout, 999) === null && asrPrixDansCout(null, 502) === null, 'le prix que le coût d\'un magasin prend pour une matière');

// Renommer une matière : la ligne la reconnaît sous son nom d'avant comme sous le nouveau (05/12/2026).
$v($gm['matieres'][0]['renommer'] === 'Crème fraiche 40%' && $gm['matieres'][0]['nom'] === 'Crème debic 40 %', 'ganache montée : la crème n° 397 est à renommer');
$v(asrResoudre($gm, $mg)['manques'] === [] && asrResoudre($gm, [397 => ['id' => 397, 'nom' => 'Crème fraiche 40%', 'unite' => 3]] + $mg)['manques'] === [], 'la crème est prise sous l\'ancien nom et sous le nouveau');
$v(count(asrResoudre($gm, [397 => ['id' => 397, 'nom' => 'Lait entier', 'unite' => 3]] + $mg)['manques']) === 1, 'sous un troisième nom, elle arrête tout');
$rn = $gm; $rn['matieres'][0]['renommer'] = ' ';
$rn2 = $gm; unset($rn2['matieres'][0]['id']); $rn2['matieres'][0]['cherche'] = [['creme']];
$v(asrPlanErreur($rn) !== null && asrPlanErreur($rn2) !== null, '« renommer » : un nom, et une matière nommée par son numéro');

// Poser des allergènes sur une matière qui existe : en plus de ceux qu'elle a, jamais à la place (05/12/2026).
$v(array_column($gm['matieres'], null, 'cle')['c811']['allergenes'] === ['milk', ['soy', 'soya', 'soja', 'soybeans', 'soybean']], 'ganache montée : lait et soja demandés sur le 811');
$cout2 = ['elements' => [['material_id' => 502, 'allergens' => []], ['material_id' => 397, 'allergens' => ['milk']], ['material_id' => 782, 'allergens' => [['code' => 'soybeans'], ['name' => 'milk']]], ['material_id' => 9]]];
$v(asrAllergenesDansCout($cout2, 502) === [] && asrAllergenesDansCout($cout2, 397) === ['milk'] && asrAllergenesDansCout($cout2, 782) === ['soybeans', 'milk']
    && asrAllergenesDansCout($cout2, 9) === null && asrAllergenesDansCout($cout2, 77) === null && asrAllergenesDansCout(null, 502) === null, 'les allergènes d\'une matière dans un coût');
$dem = $gm['matieres'][1]['allergenes'];
$v(asrAllergenesAPoser($dem, [], $alls) === ['ids' => [7, 6], 'manquants' => ['milk', 'soybeans'], 'deja' => false, 'erreur' => null], 'le 811 sans allergène reçoit lait et soja : ' . json_encode(asrAllergenesAPoser($dem, [], $alls)));
$x = asrAllergenesAPoser($dem, ['nuts', 'milk'], $alls);
$v($x['erreur'] === null && $x['ids'] === [8, 7, 6] && count($x['manquants']) === 1 && $x['deja'] === false, 'ceux qu\'elle porte repartent, seul le manquant s\'ajoute');
$v(asrAllergenesAPoser($dem, ['soybeans', 'milk'], $alls)['deja'] === true, 'relancer : déjà en place');
$v(asrAllergenesAPoser($dem, ['sesame'], $alls)['erreur'] !== null, 'un allergène porté que la liste ne connaît pas : rien, pour ne pas le retirer');
$v(asrAllergenesAPoser([['lupin']], [], $alls)['erreur'] !== null, 'un allergène demandé inconnu : rien');
$al = $gm; unset($al['matieres'][1]['id']); $al['matieres'][1]['cherche'] = [['811']]; unset($al['matieres'][1]['remplacer_prix']);
$v(asrPlanErreur($al) !== null, '« allergenes » sans numéro de matière est refusé');
$al = $gm; $al['matieres'][1]['allergenes'] = [];
$v(asrPlanErreur($al) !== null, '« allergenes » vide est refusé');

// Les étapes.
$v(asrEtapes([['step_number' => 2, 'step_description' => ' B '], ['step_number' => 1, 'step_description' => 'A'], ['step_number' => 3, 'step_description' => '']]) === ['A', 'B'], 'étapes dans l\'ordre, sans les vides');
$v(asrEtapes(['A', ' B ']) === ['A', 'B'] && asrEtapes(null) === [], 'étapes en textes, ou absentes');

echo $echecs === 0 ? "tests_adapter_sous_recette : tout est bon\n" : "tests_adapter_sous_recette : {$echecs} échec(s)\n";
exit($echecs === 0 ? 0 : 1);
