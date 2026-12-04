#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Tests du plan de la checklist « Période de Fêtes » (consultant/bin/checklist_periode_fetes.php, 04/12/2026) : le corps
 * donné à l'assistant de l'écran Tâches, d'après un panel en doublure. Rien n'est lu ni écrit.
 *
 *   php consultant/bin/tests_checklist_periode_fetes.php
 */
const CPF_TEST = true;
require __DIR__ . '/checklist_periode_fetes.php';

$echecs = 0;
$v = static function (bool $ok, string $m) use (&$echecs): void {
    if (!$ok) { $echecs++; fwrite(STDERR, 'ÉCHEC : ' . $m . "\n"); }
};

// Le panel en doublure : 1.1.02 (tâches sans jour, fréquence quotidienne), 1.3.02 (samedi et dimanche), 2.2.02.
$taches = [
    101 => ['id' => 101, 'name' => 'Photo du comptoir - pains', 'day_of_week' => null, 'frequency' => 'daily', 'requires_photo' => 1, 'execution_time' => '07:00:00'],
    102 => ['id' => 102, 'name' => 'Photo du comptoir - viennoiseries', 'day_of_week' => null, 'frequency' => 'daily', 'requires_photo' => 1, 'execution_time' => '07:00:00'],
    201 => ['id' => 201, 'name' => 'Photo du comptoir - pains (après-midi)', 'day_of_week' => 'saturday', 'frequency' => 'weekly', 'requires_photo' => 1, 'execution_time' => '14:30:00'],
    202 => ['id' => 202, 'name' => 'Photo du comptoir - pains (après-midi)', 'day_of_week' => 'sunday', 'frequency' => 'weekly', 'requires_photo' => 1, 'execution_time' => '14:30:00'],
    301 => ['id' => 301, 'name' => 'Contrôle qualité pâtisserie', 'day_of_week' => null, 'frequency' => 'daily', 'requires_photo' => 1, 'execution_time' => '09:00:00'],
];
$cls = [
    ['id' => 43, 'name' => '1.1.02 · Photos des comptoirs', 'tasks' => [['task_id' => 102, 'sort_order' => 2], ['task_id' => 101, 'sort_order' => 1]]],
    ['id' => 63, 'name' => '1.3.02 · Photos des comptoirs (après-midi)', 'tasks' => [['task_id' => 201, 'sort_order' => 1], ['task_id' => 202, 'sort_order' => 2]]],
    ['id' => 45, 'name' => '2.2.02 · Contrôle qualité pâtisserie (un produit par jour)', 'tasks' => [['task_id' => 301, 'sort_order' => 1]]],
    ['id' => 58, 'name' => '1.2.01 · Facing et FIFO en service', 'tasks' => []],
];
$nivs = [['id' => 7, 'name' => 'Vendeur', 'position_name' => 'Vente'], ['id' => 9, 'name' => 'Franchisé', 'position_name' => 'Franchise'],
    ['id' => 11, 'name' => '1'], ['id' => 12, 'name' => 'Indépandant'], ['id' => 13, 'name' => ' indépandant '], ['id' => 14, 'name' => 'Équipier 1'],
    ['id' => 15, 'name' => 'Master'], ['id' => 16, 'name' => "Candidat Franchise\u{0301}"], ['id' => 17, 'name' => 'Franchisé multi-boutique']];

$p = cpfSpec($cls, $taches, $nivs);
$v($p['erreur'] === null, 'plan sans erreur : ' . ($p['erreur'] ?? ''));
$s = $p['spec'] ?? [];
$v(($s['checklist']['mode'] ?? '') === 'nouvelle', 'checklist nouvelle');
$v(($s['checklist']['nom'] ?? '') === '1.2.03 · Période de Fêtes', 'nom avec le code 1.2.03 : ' . ($s['checklist']['nom'] ?? ''));
$v(($s['checklist']['heure'] ?? '') === '11:00', 'checklist à 11:00');
$v(($s['checklist']['modeleId'] ?? 0) === 43, 'forme de la checklist : celle de 1.1.02');
$v(count($s['lignes'] ?? []) === 3, 'trois tâches');
foreach ($s['lignes'] ?? [] as $l) {
    $v($l['heure'] === '11:00' && $l['obligatoire'] === true && $l['photo'] === true, $l['nom'] . ' : 11:00, obligatoire, photo');
    $v($l['garderNiveaux'] === false && $l['garderControleurs'] === false, $l['nom'] . ' : niveaux et contrôleurs de l\'étape 3 seulement');
}
$v(($s['lignes'][0]['jours'] ?? null) === ['saturday', 'sunday'] && ($s['lignes'][0]['modeleId'] ?? 0) === 201, 'bûches : samedi et dimanche, forme de 1.3.02');
$v(($s['lignes'][1]['jours'] ?? null) === ['saturday', 'sunday'], 'galettes : samedi et dimanche');
$v(($s['lignes'][2]['jours'] ?? null) === [] && ($s['lignes'][2]['modeleId'] ?? 0) === 101, 'bons de commande : tous les jours, forme de 1.1.02');
$v(($s['niveaux'] ?? []) === [7, 9, 14, 17], 'tous les niveaux de poste, franchisé compris, sans « 1 », « Indépandant », « Master » ni « Candidat Franchisé » : ' . json_encode($s['niveaux'] ?? null));
$v(array_keys(cpfNiveauxExclus($nivs)) === [11, 12, 13, 15, 16], 'niveaux écartés : nom exact, sans casse, accent composé ou non');
$v(count($p['resume']['exclus'] ?? []) === 5, 'le résumé dit les niveaux écartés');

// Le champ « niveaux » de l'action : en base64, séparé par « ; ».
$v(cpfNomsEnPlus(base64_encode(' Vendeur ; ;Équipier 1')) === ['Vendeur', 'Équipier 1'], 'noms en plus lus');
$v(cpfNomsEnPlus('pas du base64 !') === [] && cpfNomsEnPlus(base64_encode("\xff\xfe")) === [], 'noms en plus illisibles : rien');
$d2 = CPF_DEF; $d2['exclureNiveaux'][] = 'Vendeur';
$v(array_keys(cpfNiveauxExclus($nivs, $d2)) === [7, 11, 12, 13, 15, 16], 'un nom en plus s\'ajoute aux niveaux écartés');
$v(($s['controleursDe'] ?? 0) === 301, 'contrôleurs de 2.2.02');

// 1.1.02 à une tâche par jour : les sept jours.
$jours7 = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
$t7 = $taches; $c7 = $cls; $c7[0]['tasks'] = [];
foreach ($jours7 as $i => $j) { $t7[500 + $i] = ['id' => 500 + $i, 'name' => 'Photo du comptoir', 'day_of_week' => $j, 'frequency' => 'weekly', 'requires_photo' => 1]; $c7[0]['tasks'][] = ['task_id' => 500 + $i, 'sort_order' => $i]; }
$p7 = cpfSpec($c7, $t7, $nivs);
$v(($p7['spec']['lignes'][2]['jours'] ?? null) === $jours7, 'bons de commande : les sept jours quand 1.1.02 a une tâche par jour');

// 1.1.02 à trois jours seulement : rien n'est fait.
$c3 = $c7; $c3[0]['tasks'] = array_slice($c7[0]['tasks'], 0, 3);
$v(cpfSpec($c3, $t7, $nivs)['erreur'] !== null, 'jours inattendus : refus');

// 1.2.03 pris par une autre checklist : le code suivant libre.
$cp = $cls; $cp[] = ['id' => 70, 'name' => '1.2.03 · Autre chose', 'tasks' => []];
$v((cpfSpec($cp, $taches, $nivs)['spec']['checklist']['nom'] ?? '') === '1.2.04 · Période de Fêtes', 'code pris : 1.2.04');

// Déjà créée : on la complète, on ne la recrée pas ; la pause la trouve.
$ce = $cls; $ce[] = ['id' => 80, 'name' => '1.2.03 · Période de Fêtes', 'tasks' => []];
$pe = cpfSpec($ce, $taches, $nivs);
$v(($pe['spec']['checklist'] ?? null) === ['mode' => 'existante', 'id' => 80], 'checklist existante : complétée');
$v(count(cpfTrouver($ce)) === 1 && count(cpfTrouver($cls)) === 0, 'la pause trouve la checklist');

// Modèle absent : rien n'est fait.
$v(cpfSpec(array_slice($cls, 1), $taches, $nivs)['erreur'] !== null, 'sans 1.1.02 : refus');
$v(cpfSpec($cls, $taches, [])['erreur'] !== null, 'sans niveau de poste : refus');

echo $echecs === 0 ? "tests_checklist_periode_fetes : OK\n" : 'tests_checklist_periode_fetes : ' . $echecs . " échec(s)\n";
exit($echecs === 0 ? 0 : 1);
