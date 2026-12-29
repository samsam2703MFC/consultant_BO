<?php
declare(strict_types=1);

/**
 * La suite de tests_equipe_horaire.php (qui la charge, avec ses doublures) : la semaine proposée à partir d'un planning de
 * panel fabriqué, puis les routes : l'option, les accès, les bornes, ce qui est gardé et ce qui est écrit au journal.
 */

// Ouvert du lundi au samedi de 7 h à 19 h ; la pointe de 9 h à 13 h.
$FERME = false;
function tmJours(int $sid, array $jours, int $budget = 8): array { global $FERME; return $FERME ? [] : array_map(static fn ($d) => (int) date('N', strtotime($d)) === 7 ? ['t' => []] : ['t' => ['x']], array_combine($jours, $jours)); }
function tmMesure(array $t, int $seuil, bool $detail = false): array
{
    if ($t === []) { return ['ferme' => true]; }
    return ['debut' => '07:00', 'fin' => '19:00', 'trous' => [], 'tickets' => 200, 'mort' => 0, 'heures' => array_map(static fn ($n) => ['tk' => $n], [7 => 10, 8 => 14, 9 => 30, 10 => 34, 11 => 32, 12 => 28, 13 => 12, 14 => 8, 15 => 8, 16 => 10, 17 => 12, 18 => 9])];
}
function resObjectifsJours(int $shop, array $jours): array { return ['jours' => array_fill_keys($jours, 2000.0), 'source' => 'mois', 'motif' => null]; }

$DU = date('Y-m-d', strtotime('next monday')); $J = static fn (int $n) => date('Y-m-d', strtotime($DU . ' ' . ($n >= 0 ? '+' : '') . $n . ' days'));
$REGLAGES['eqcChiffre:4:' . $DU] = ['le' => time(), 'r' => ['coef' => ['valeur' => 1.1], 'jours' => [['date' => $J(0), 'caN1' => 1000.0]]]];
$emp = static fn (int $id, string $n, array $w, array $p = []) => $p + ['id' => $id, 'id_shop' => 4, 'name' => $n, 'surname' => 'X', 'active' => true, 'money_per_hour' => 15, 'workstations' => array_map(static fn ($x) => ['id' => $x, 'name' => $x === 1 ? 'Vente' : ($x === 2 ? 'Boulanger' : 'Livraison')], $w)];
PanelApi::$reponses = [
    '/shops/4/employees?include=positions' => [$emp(1, 'Emma', [1]), $emp(2, 'Fatima', [1]), $emp(3, 'Karim', [2]), $emp(4, 'Inès', [1]), $emp(5, 'Marc', [3]), $emp(6, 'Léa', [2], ['active' => false]), $emp(9, 'Ailleurs', [1], ['id_shop' => 5])],
    '/operational-framework/workstations' => [['id' => 1, 'sector_id' => null], ['id' => 2, 'sector_id' => 3], ['id' => 3, 'sector_id' => null]],
    '/shops/4/products/available' => [['sector_id' => 3, 'sector_name' => 'Boulangerie']],
];
$sv = static fn (int $id, int $e, string $d, string $de, string $a) => ['id_schedule' => $id, 'id_employee' => $e, 'id_shop' => 4, 'work_date' => $d, 'start_hour' => $de, 'end_hour' => $a, 'name' => 'x'];
// Les quatre lundis d'avant : une personne à la boulangerie de 5 h à 11 h (Léa, partie depuis).
$auj = date('Y-m-d'); $n = 0; $d = $DU;
while ($n < 4) { $d = date('Y-m-d', strtotime($d . ' -7 days')); if ($d < $auj) { PanelApi::$reponses['/shops/4/schedule?date=' . $d] = [$sv(100 + $n, 6, $d, '05:00', '11:00')]; $n++; } }
$PROFILS = [1 => $g([1, 1, 1, 1, 1, 1, 1], [0, 0, 0, 0, 0, 0, 0])];
$cond = static fn (int $id, array $c) => Db::$souhaits['4:' . $id] = ['employe_id' => $id, 'maj_le' => '2026-12-29 10:00:00', 'donnees' => profilChiffrer((string) json_encode(['conditions' => $c + ['mat' => 'OOOOOOO', 'am' => 'OOOOOOO'], 'app' => null]))];
$cond(2, ['seul' => true]); $cond(1, ['mat' => 'OOOOOOO', 'am' => 'JJJJJJJ', 'seul' => true]);

// --- 5. La semaine proposée ----------------------------------------------------------------------------------------
$R = eqhSemaine(4, $DU);
$dit = static fn (array $L) => array_map(static fn ($s) => $s['date'] . ' ' . $s['section'] . ' ' . $s['de'] . '–' . $s['a'] . (isset($s['employe']) ? ' ' . $s['employe'] : ''), $L);
$tous = [...$R['services'], ...$R['trous']];
verif('le lundi : la boulangerie d’habitude, par la personne qui a le poste', in_array($J(0) . ' s3 05:00–11:00 3', $dit($R['services']), true), $dit($R['services']));
verif('le comptoir de 6 h 45 à 19 h 15, six jours', count(array_filter($tous, static fn ($s) => $s['role'] === 'base')) === 12, $dit($tous));
verif('le dimanche fermé : rien', array_filter($tous, static fn ($s) => $s['date'] === $J(6)) === []);
verif('les clés sont uniques', count(array_unique(array_column($tous, 'cle'))) === count($tous));
verif('le livreur n’est pas placé, et c’est dit', $R['sansPoste'] === ['Marc'] && !in_array(5, array_column($R['services'], 'employe'), true), $R['sansPoste']);
verif('ni l’inactive ni celui d’un autre magasin', array_intersect([6, 9], array_column($R['services'], 'employe')) === []);
verif('les fiches vides', $R['fiches'] === ['total' => 4, 'vides' => ['Inès', 'Karim'], 'illisibles' => []], $R['fiches']);
verif('un créneau vide dit pourquoi et propose qui', $R['trous'] !== [] && $R['trous'][0]['pourquoi'] !== '' && is_array($R['trous'][0]['choix']), $R['trous'][0] ?? null);
verif('le CA du lundi : N-1 × coefficient', abs($R['_plan']['jours'][0]['objectif'] - 1100.0) < 0.01 && $R['_plan']['jours'][1]['objectif'] === 2000.0);
$pris = [];
foreach ($R['services'] as $s) { $pris[$s['employe'] . $s['date']] = 1; }
verif('« Choisir quelqu’un » : jamais quelqu’un qui travaille déjà ce jour-là', array_filter($R['trous'], static fn ($t) => array_filter($t['choix'], static fn ($c) => isset($pris[$c['id'] . $t['date']])) !== []) === []);
$A = eqhSemaine(4, $DU, [2]);
verif('Fatima absente : aucun service, et pas dans les choix', !in_array(2, array_column($A['services'], 'employe'), true) && array_filter($A['trous'], static fn ($t) => in_array(2, array_column($t['choix'], 'id'), true)) === [] && count($A['trous']) > count($R['trous']));
$r = eqhResume($R, $R['_plan']);
verif('le résumé : les mêmes services et trous', $r['services'] === count($R['services']) && count($r['trous']) === count($R['trous']) && $r['cout'] === round($r['heures'] * 15, 2) && $r['ca'] === 13100.0, $r);
verif('le résumé : le budget de la cible au rouge', is_array($r['budget']) && $r['budget'][0] < $r['budget'][1], $r['budget']);
verif('le résumé : rien au planning avant, donc rien de « déjà »', $r['deja'] === 0, $r['deja']);
// Le Spécialiste R.H. : le même calcul, sa réponse écrite par le serveur.
$RH = ['id' => 'recruteur'];
$dem = static fn (string $sem = '', string $d = 'oui') => ['titre' => 'Inventé', 'resume' => 'Emma fera 40 h.', 'chiffres' => [['valeur' => '40 h', 'libelle' => 'Emma']], 'points' => [['titre' => 'x', 'texte' => 'y']], 'priorites' => [['titre' => 'x', 'constat' => '', 'gain' => '', 'ecran' => 'planning']], 'visuels' => [['x' => 1]], 'suites' => ['?'], 'sansReponse' => true, 'horaire' => ['demande' => $d, 'semaine' => $sem]];
verif('un autre agent, ou une autre question : pas d’horaire', eqhAssistant($dem(), ['id' => 'acheteur'], 4) === null && eqhAssistant($dem('', 'non'), $RH, 4) === null && eqhAssistant(['titre' => 'x'], $RH, 4) === null);
foreach ([['2026-12-02', '2026-11-30'], ['2026-11-19', '2026-11-16'], ['', '2026-11-23'], ['2026-11-15', '2026-11-23'], ['2027-11-01', '2026-11-23'], ['2026-02-31', '2026-11-23'], ['lundi', '2026-11-23']] as [$dit2, $veut]) {
    verif("la semaine « $dit2 » : $veut", eqhSemaineVoulue($dit2, '2026-11-19') === $veut, eqhSemaineVoulue($dit2, '2026-11-19'));
}
verif('la semaine dite', eqhSemaineDite('2026-11-30') === '30 novembre au 6 décembre' && eqhSemaineDite('2026-12-07') === '7 au 13 décembre' && eqhSemaineDite('2026-12-28') === '28 décembre au 3 janvier' && eqhSemaineDite('2027-02-01') === '1er au 7 février', eqhSemaineDite('2027-02-01'));
$ph = ['du' => '2026-11-30', 'heures' => 157.5, 'budget' => [145.8, 171.6], 'fichesVides' => 0, 'trous' => [['date' => '2026-12-02', 'de' => '12:45', 'section' => 'Comptoir', 'pourquoi' => 'Inès ne peut pas être seul·e']]];
verif('la phrase de la maquette', eqhPhrase($ph) === 'L’horaire du 30 novembre au 6 décembre est prêt : 157,5 h pour un budget de 145,8 à 171,6 h. Il reste un trou, mercredi après-midi au comptoir.', eqhPhrase($ph));
$ph['trous'][] = ['date' => '2026-12-03', 'de' => '05:00', 'section' => 'Pâtisserie', 'pourquoi' => '']; $ph['budget'] = null; $ph['fichesVides'] = 2;
verif('deux trous, pas de budget, des fiches vides', eqhPhrase($ph) === 'L’horaire du 30 novembre au 6 décembre est prêt : 157,5 h. Il reste 2 trous : mercredi après-midi au comptoir, jeudi matin en pâtisserie. 2 personnes n’ont encore aucune condition sur leur fiche.', eqhPhrase($ph));
// La semaine en partie remplie : ce qui est au planning reste, le reste se propose autour.
PanelApi::$reponses['/shops/4/schedule?date=' . $J(0)] = [$sv(1, 2, $J(0), '06:45', '13:00')];
$R2 = eqhSemaine(4, $DU);
$lun = array_values(array_filter([...$R2['services'], ...$R2['trous']], static fn ($s) => $s['date'] === $J(0) && $s['role'] === 'base'));
verif('le lundi matin déjà tenu ne se repropose pas', count($lun) === 1 && $lun[0]['de'] === '13:00', $dit($lun));
Db::$abs = [['id' => 1, 'employe_id' => 2, 'jour' => $J(0), 'service_id' => 1, 'de' => '06:45', 'a' => '13:00', 'motif' => 'maladie', 'payee' => 1, 'certificat' => 0, 'periode_du' => $J(0), 'periode_au' => $J(0), 'remplacant_id' => null, 'remplacant_service' => null, 'externe_nom' => null, 'externe_taux' => null]];
$R3 = eqhSemaine(4, $DU);
$lun = array_values(array_filter([...$R3['services'], ...$R3['trous']], static fn ($s) => $s['date'] === $J(0) && $s['role'] === 'base'));
verif('la personne au planning est absente ce jour-là : le matin se repropose, à quelqu’un d’autre', count($lun) === 2 && !in_array(2, array_column($lun, 'employe'), true), $dit($lun));
Db::$abs = []; unset(PanelApi::$reponses['/shops/4/schedule?date=' . $J(0)]);
// Une absence posée avant que la semaine soit planifiée : aucune ligne cette semaine, seule sa période le dit.
Db::$abs = [['id' => 2, 'employe_id' => 2, 'jour' => $J(-3), 'service_id' => 900, 'de' => '06:45', 'a' => '13:00', 'motif' => 'cp', 'payee' => 1, 'certificat' => 0, 'periode_du' => $J(-3), 'periode_au' => $J(2), 'remplacant_id' => null, 'remplacant_service' => null, 'externe_nom' => null, 'externe_taux' => null]];
$X = eqhSemaine(4, $DU);
$jF = array_column(array_filter($X['services'], static fn ($s) => $s['employe'] === 2), 'date'); sort($jF);
verif('en congé jusqu’au mercredi : pas placée avant jeudi, placée ensuite', $jF !== [] && $jF[0] >= $J(3), $jF);
verif('en congé : pas dans les choix non plus', array_filter($X['trous'], static fn ($t) => $t['date'] < $J(3) && in_array(2, array_column($t['choix'], 'id'), true)) === []);
Db::$abs = [];
// Ce qui ne se lit pas ne passe jamais pour « libre ».
$g1 = Db::$souhaits; Db::$souhaits['4:2']['donnees'] = 'illisible';
$X = eqhSemaine(4, $DU);
verif('une fiche illisible : la personne n’est pas placée, et c’est dit', !in_array(2, array_column($X['services'], 'employe'), true) && $X['fiches']['illisibles'] === ['Fatima'] && !in_array('Fatima', $X['fiches']['vides'], true), $X['fiches']);
Db::$souhaits = $g1;
$p1 = $PROFILS; unset(Db::$souhaits['4:2']); $PROFILS[2] = ['illisible']; $X = eqhSemaine(4, $DU); $PROFILS = $p1; Db::$souhaits = $g1;
verif('un profil de l’app illisible : pas « libre partout »', !in_array(2, array_column($X['services'], 'employe'), true) && $X['fiches']['illisibles'] === ['Fatima'], $X['fiches']);
foreach (['panel_equipe_souhait' => 'conditions', 'panel_equipe_absence' => 'absences'] as $table => $mot) { Db::$panne = $table; $X = eqhSemaine(4, $DU); Db::$panne = ''; verif('la base muette (' . $mot . ') : pas de proposition, dit', !isset($X['services']) && str_contains((string) ($X['error'] ?? ''), $mot), $X); }
foreach ([$J(2) => 'un jour de la semaine', $J(-1) => 'la veille', $J(7) => 'le lendemain'] as $d => $nom) {
    if ($d < $auj) { continue; }   // la veille passée est gardée une heure
    $k = '/shops/4/schedule?date=' . $d; $a0 = PanelApi::$reponses[$k] ?? null; PanelApi::$reponses[$k] = static fn () => null; $X = eqhSemaine(4, $DU);
    if ($a0 === null) { unset(PanelApi::$reponses[$k]); } else { PanelApi::$reponses[$k] = $a0; }
    verif('le planning muet, ' . $nom . ' : pas de proposition, dit', !isset($X['services']) && str_contains((string) ($X['error'] ?? ''), 'n’a pas répondu'), $X);
}
// « Jamais avec » quelqu'un sans poste reconnu, déjà au planning.
$g1 = Db::$souhaits; $cond(2, ['seul' => true, 'jamaisAvec' => 5]); PanelApi::$reponses['/shops/4/schedule?date=' . $J(1)] = [$sv(50, 5, $J(1), '06:00', '20:00')];
$X = eqhSemaine(4, $DU);
verif('jamais avec le livreur : pas placée le jour où il est là', !in_array($J(1) . '2', array_map(static fn ($s) => $s['date'] . $s['employe'], $X['services']), true) && $X['sansPoste'] === ['Marc'] && !in_array(5, array_column($X['services'], 'employe'), true) && array_filter($X['trous'], static fn ($t) => str_contains($t['pourquoi'], 'Marc :') || in_array(5, array_column($t['choix'], 'id'), true)) === [], $dit($X['services']));
unset(PanelApi::$reponses['/shops/4/schedule?date=' . $J(1)]); Db::$souhaits = $g1;
// Les week-ends du mois : ceux déjà planifiés plus tard comptent aussi.
$mois = date('Y-m-d', strtotime('first monday of +2 months')); $w = static fn (int $n) => date('Y-m-d', strtotime($mois . ' +' . $n . ' days'));
$cond(2, ['mat' => 'JJJJJOJ', 'am' => 'JJJJJJJ', 'seul' => true, 'weekends' => 1]); $sam = static fn (array $X) => count(array_filter($X['services'], static fn ($s) => $s['employe'] === 2 && $s['date'] >= $w(5)));
$x0 = $sam(eqhSemaine(4, $mois)); PanelApi::$reponses['/shops/4/schedule?date=' . $w(12)] = [$sv(60, 2, $w(12), '07:00', '12:00')]; $x1 = $sam(eqhSemaine(4, $mois)); unset(PanelApi::$reponses['/shops/4/schedule?date=' . $w(12)]);
verif('un week-end par mois : celui de la semaine d’après compte', $x0 === 1 && $x1 === 0, [$x0, $x1]);
Db::$souhaits = $g1;
// Un jour où le magasin ferme.
$X = eqhSemaine(4, $DU, [], null, [$J(4)]);
verif('le magasin ferme le vendredi : rien ce jour-là, le reste oui', array_filter([...$X['services'], ...$X['trous']], static fn ($s) => $s['date'] === $J(4)) === [] && $X['services'] !== []);
verif('le férié est signalé, pas décidé', array_column(eqhSemaine(4, '2026-12-28', [], '2026-12-28')['feries'] ?? [], 'nom') === ['Nouvel An']);
$X = eqhSemaine(4, $DU);
verif('le même horaire qu’au début', $X['services'] === $R['services'] && $X['trous'] === $R['trous']);
// Ni ticket, ni planning : rien à proposer, et pourquoi.
$FERME = true; $REGLAGES = []; $garde = PanelApi::$reponses;
PanelApi::$reponses = array_filter($garde, static fn ($k) => !str_contains($k, '/schedule'), ARRAY_FILTER_USE_KEY);
$R = eqhSemaine(4, $DU);
verif('magasin neuf : pas de proposition, un motif', $R['services'] === [] && $R['trous'] === [] && str_contains((string) $R['motif'], 'heures d’ouverture'), $R['motif']);
$FERME = false; PanelApi::$reponses = $garde;

// --- 6. Les routes -------------------------------------------------------------------------------------------------
$appel = static function (string $m, string $p, array $get = [], array $corps = []): array { global $CORPS; $_GET = $get; $CORPS = $corps; http_response_code(200); return [eqpRoute($m, $p), http_response_code()]; };
$P = '/dashboard/equipe/personne/horaire'; $S = '/dashboard/equipe/semaine/proposer';
Db::$souhaits = []; Db::$exec = [];
[$r] = $appel('GET', $P, ['shop' => '4', 'id' => '1']);
verif('la fiche d’Emma : préremplie par l’app', $r['conditions']['am'] === 'JJJJJJJ' && $r['gardee'] === false && $r['remplie'] === true && $r['appChange'] === [], $r);
[$r] = $appel('GET', $P, ['shop' => '4', 'id' => '4']);
verif('la fiche d’Inès : rien de dit', $r['remplie'] === false && $r['app'] === null, $r);
$corps = ['shop' => 4, 'id' => 1, 'conditions' => ['mat' => 'OOOOOOO', 'am' => 'EEEEEJJ', 'seul' => true, 'remarque' => 'SECRETDEFICHE', 'jamaisAvec' => 4]];
[$r] = $appel('POST', $P, [], $corps);
verif('gardée et relue', $r['gardee'] === true && $r['conditions']['am'] === 'EEEEEJJ' && $r['conditions']['jamaisAvec'] === 4, $r);
verif('gardée chiffrée', !str_contains(Db::$souhaits['4:1']['donnees'], 'SECRET') && str_starts_with(Db::$souhaits['4:1']['donnees'], 'v1:'));
verif('le journal dit qui, jamais quoi', count($JOURNAL) === 1 && str_contains(json_encode($JOURNAL, JSON_UNESCAPED_UNICODE), 'Conditions d’horaire d’Emma X modifiées') && !preg_match('/SECRET|EEEEE|Inès/', json_encode($JOURNAL, JSON_UNESCAPED_UNICODE)), $JOURNAL);
$PROFILS[1] = $g([0, 1, 1, 1, 1, 1, 1], [0, 0, 0, 0, 0, 0, 0]);
[$r] = $appel('GET', $P, ['shop' => '4', 'id' => '1']);
verif('l’app a changé depuis : signalé, rien d’écrasé', $r['conditions']['mat'] === 'OOOOOOO' && array_column($r['appChange'], 'dit') === ['lundi matin : plus libre'], $r['appChange']);
// L'app a encore changé pendant que la fiche était ouverte : ce que l'écran n'a pas montré reste signalé.
$PROFILS[1] = $g([0, 0, 1, 1, 1, 1, 1], [0, 0, 0, 0, 0, 0, 0]);
[$r, $c] = $appel('POST', $P, [], ['app' => ['mat' => 'JOOOOOO', 'am' => 'JJJJJJJ']] + $corps);
verif('gardé avec l’app que l’écran a vue : le changement d’après est signalé', $c === 200 && array_column($r['appChange'], 'dit') === ['mardi matin : plus libre'], $r['appChange'] ?? $r);
[$r, $c] = $appel('POST', $P, [], ['app' => ['mat' => 'X', 'am' => '']] + $corps); verif('une app fausse : 422', $c === 422, [$c, $r]);
$g1 = Db::$souhaits; $p1 = $PROFILS; unset(Db::$souhaits['4:2']); $PROFILS[2] = ['illisible']; [$r] = $appel('GET', $P, ['shop' => '4', 'id' => '2']); $PROFILS = $p1; Db::$souhaits = $g1;
verif('le profil de l’app illisible : la fiche le dit', $r['appIllisible'] === true && $r['gardee'] === false && $r['illisible'] === false, $r);
$q1 = $QUI; $QUI = null; [$r, $c] = $appel('GET', $P, ['shop' => '4', 'id' => '1']); $QUI = $q1;
verif('sans session : une phrase, pas un code', $c === 401 && str_contains($r['error'], 'connectez-vous') && $r['motif'] === 'auth', [$c, $r]);
$avant = Db::$souhaits['4:1']; Db::$souhaits['4:1']['donnees'] = 'illisible'; [$r] = $appel('GET', $P, ['shop' => '4', 'id' => '1']); Db::$souhaits['4:1'] = $avant;
verif('la fiche illisible le dit', $r['illisible'] === true && $r['gardee'] === false, $r);
[$r, $c] = $appel('POST', $P, [], ['conditions' => ['mat' => 'NON'] + $corps['conditions']] + $corps);
verif('une disponibilité fausse : 422', $c === 422, [$c, $r]);
[$r, $c] = $appel('POST', $P, [], ['conditions' => ['jamaisAvec' => 9] + $corps['conditions']] + $corps);
verif('quelqu’un d’un autre magasin dans « jamais avec »', $c === 422, [$c, $r]);
[$r, $c] = $appel('GET', $P, ['shop' => '4', 'id' => '9']);
verif('la fiche d’un autre magasin : 404', $c === 404, [$c, $r]);
foreach ([[null, 401], [['role' => 'magasin', 'nom' => 'Zoé', 'shops' => ['5']], 403]] as [$q, $code]) {
    $QUI = $q;
    foreach ([['GET', $P, ['shop' => '4', 'id' => '1'], []], ['POST', $P, [], $corps], ['GET', $S, ['shop' => '4', 'du' => $DU], []]] as [$m, $p, $get, $b]) {
        [$r, $c] = $appel($m, $p, $get, $b);
        verif("$m $p refusé ($code)", $c === $code && !str_contains(json_encode($r), 'EEEE'), [$c, $r]);
    }
}
$QUI = ['role' => 'siege', 'nom' => 'Siège', 'shops' => []];
[$r, $c] = $appel('GET', $S, ['shop' => '4', 'du' => $DU]);
verif('le siège lit l’horaire proposé ; le planning brut ne sort pas', $c === 200 && isset($r['services']) && !isset($r['_plan']), array_keys($r));
verif('aucune condition ni remarque dans la proposition', !str_contains(json_encode($r), 'SECRET') && !str_contains(json_encode($r), 'EEEEE'));
foreach (['', '2026-13-01', $J(1), $J(7 * 40)] as $faux) { [, $c] = $appel('GET', $S, ['shop' => '4', 'du' => $faux]); verif('du refusé : « ' . $faux . ' »', $c === 422, $c); }
[, $c] = $appel('GET', $S, ['shop' => '4', 'du' => $DU, 'absents' => '1;2']); verif('absents refusés', $c === 422, $c);
foreach (['demain', $J(9), $J(1) . ',x'] as $faux) { [, $c] = $appel('GET', $S, ['shop' => '4', 'du' => $DU, 'fermes' => $faux]); verif('fermes refusé : « ' . $faux . ' »', $c === 422, $c); }
[$x, $c] = $appel('GET', $S, ['shop' => '4', 'du' => $DU, 'fermes' => $J(0) . ',' . $J(1)]); verif('deux jours fermés par la route', $c === 200 && min(array_column($x['services'], 'date')) === $J(2), $c);
// Le Spécialiste R.H., bout à bout : les chiffres sont ceux de la route, rien du modèle ne reste.
$rh = eqhAssistant($dem($J(2)), $RH, 4); $txt = json_encode($rh['reponse'], JSON_UNESCAPED_UNICODE);
verif('le Spécialiste R.H. : la semaine, les services et les trous de la route', $rh['horaire']['du'] === $DU && $rh['horaire']['services'] === count($r['services']) && count($rh['horaire']['trous']) === count($r['trous']), $rh['horaire']);
verif('sa réponse : le texte du serveur, plus rien du modèle', str_starts_with($rh['reponse']['titre'], 'L’horaire du ') && str_contains($rh['reponse']['resume'], 'est prêt') && !str_contains($txt, '40 h') && $rh['reponse']['chiffres'] === [] && $rh['reponse']['priorites'] === [] && $rh['reponse']['suites'] === [] && $rh['reponse']['sansReponse'] === false, $rh['reponse']);
verif('la réponse gardée ne nomme personne ; l’horaire de l’écran ne porte ni condition ni remarque', !preg_match('/Emma|Fatima|Karim|Inès|Marc/u', $txt) && !preg_match('/SECRET|EEEEE|JJJJJ/', json_encode($rh['horaire'])), $txt);
$QUI = ['role' => 'magasin', 'nom' => 'Zoé', 'shops' => ['5']]; $x = eqhAssistant($dem(), $RH, 4);
verif('une session d’un autre magasin : pas d’horaire', $x['horaire'] === null && str_contains($x['reponse']['resume'], 'session de ce magasin'), $x);
$QUI = null; verif('sans session : pas d’horaire', eqhAssistant($dem(), $RH, 4)['horaire'] === null);
$QUI = ['role' => 'siege', 'nom' => 'Siège', 'shops' => []];
$g0 = PanelApi::$reponses; PanelApi::$reponses = []; $x = eqhAssistant($dem(), $RH, 4); PanelApi::$reponses = $g0;
verif('le panel muet : pas d’horaire, c’est dit', $x['horaire'] === null && $x['reponse']['resume'] !== '', $x);
Db::$options = '{"assistant":true}'; $x = eqhAssistant($dem(), $RH, 4);
verif('option éteinte : il dit où l’allumer', $x['horaire'] === null && str_contains($x['reponse']['resume'], 'Mon équipe › Options'), $x);
foreach ([$P, $S] as $p) { [$r, $c] = $appel('GET', $p, ['shop' => '4', 'id' => '1', 'du' => $DU]); verif('option éteinte : ' . $p, $c >= 400 && !isset($r['services']) && !isset($r['conditions']), [$c, $r]); }
$ecrits = array_filter(Db::$exec, static fn ($x) => !str_contains($x[0], 'ceo_app_setting') && !str_contains($x[0], 'CREATE TABLE') && !str_contains($x[0], 'panel_equipe_souhait'));
verif('rien d’autre n’est écrit', $ecrits === [], $ecrits);
