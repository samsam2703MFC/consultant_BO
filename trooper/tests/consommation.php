<?php
// ============================================================================
//  Trooper — la consommation des agents au back office (12/12/2026, src/consommation.php) : chaque réponse rattachée à
//  son agent (question, rapport, mission, boutique, manuels), à un magasin (la boutique, le magasin unique de la
//  personne, sinon le réseau) et à une personne ; les dépenses déclarées des boutiques ; les questions par personne ;
//  les 12 semaines glissantes. Sans réseau : une base SQLite jetable.
//      php trooper/tests/consommation.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = sys_get_temp_dir() . '/trooper-conso-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
register_shutdown_function(function () use ($tmp) { exec('rm -rf ' . escapeshellarg($tmp)); });
require dirname(__DIR__) . '/src/tout.php';
tr_reglage('schema.version');   // la base et ses tables

$T = strtotime('2026-12-12 15:00:00');
$le = fn(string $d) => date('Y-m-d H:i:s', strtotime($d, $T));
// Une réponse de Claude : 1 000 jetons d'entrée, 200 de sortie, sur Sonnet.
$U = ['input_tokens' => 1000, 'output_tokens' => 200, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0];
$cout = tr_cout_conso('claude-sonnet-5-5', $U) / TR_DOLLARS_PAR_EURO;
$conv = fn(string $type, int $p = 0, string $client = '', string $btq = '', string $titre = '') =>
    tr_inserer('ai_tro_conversations', ['type' => $type, 'titre' => $titre, 'systeme' => '', 'personne_id' => $p, 'client' => $client, 'boutique' => $btq, 'cree' => $le('-40 days'), 'maj' => $le('-1 hour')]);
$rep = fn(int $c, string $quand, array $u = null) => tr_inserer('ai_tro_messages', ['conversation_id' => $c, 'role' => 'assistant', 'contenu' => '[]',
    'modele' => 'claude-sonnet-5-5', 'conso' => json_encode($u ?? $U), 'cree' => $le($quand)]);
$q = fn(int $c, int $p, string $role, string $quand, string $genre = 'question') => tr_inserer('ai_tro_questions', ['conversation_id' => $c, 'texte' => 'q', 'personne_id' => $p,
    'role' => $role, 'genre' => $genre, 'statut' => 'repondu', 'cree' => $le($quand), 'maj' => $le($quand)]);

// Les personnes : un franchisé d'un seul magasin (12), un consultant de deux magasins.
$fr = tr_inserer('ai_tro_personnes', ['nom' => 'Franchisé B', 'telephone' => '+32470000001', 'profil' => 'franchise', 'magasins' => '[12]', 'actif' => 1, 'cree' => $le('-60 days')]);
$co = tr_inserer('ai_tro_personnes', ['nom' => 'Consultant A', 'telephone' => '+32470000002', 'profil' => 'consultant', 'magasins' => '[12, 14]', 'actif' => 1, 'cree' => $le('-60 days')]);

// Le PDG : deux questions dans la même conversation (le financier, puis une question générale).
$c1 = $conv('troop');
$q($c1, 0, 'directeur-financier', '-3 days 10:00');
$rep($c1, '-3 days 10:00:05'); $rep($c1, '-3 days 10:00:20');
$q($c1, 0, '', '-3 days 11:00');
$rep($c1, '-3 days 11:00:04');
// Le franchisé : le contrôle qualité.
$c2 = $conv('troop', $fr);
$q($c2, $fr, 'controle-qualite', '-2 days 09:00'); $rep($c2, '-2 days 09:00:03');
// Le consultant : le spécialiste vente (deux magasins : le réseau).
$c3 = $conv('troop', $co);
$q($c3, $co, 'specialiste-vente', '-1 day 08:00'); $rep($c3, '-1 day 08:00:03');
// Un rapport du community manager (mission, au PDG).
$c4 = $conv('sousagent');
tr_inserer('ai_tro_missions', ['genre' => 'rapport', 'titre' => 'r', 'params' => json_encode(['role' => 'community-manager']), 'conversation_id' => $c4, 'statut' => 'fini', 'cree' => $le('-4 days'), 'maj' => $le('-4 days')]);
$rep($c4, '-4 days 07:40');
// Un sous-agent lancé par une question de l'acheteur.
$qa = $q($c1, 0, 'acheteur', '-5 days 12:00');
$c5 = $conv('sousagent');
$mp = tr_inserer('ai_tro_missions', ['genre' => 'sousagent', 'titre' => 'm', 'question_id' => $qa, 'statut' => 'fini', 'cree' => $le('-5 days'), 'maj' => $le('-5 days')]);
tr_inserer('ai_tro_missions', ['parent_id' => $mp, 'genre' => 'sousagent', 'titre' => 'enfant', 'conversation_id' => $c5, 'statut' => 'fini', 'cree' => $le('-5 days'), 'maj' => $le('-5 days')]);
$rep($c5, '-5 days 12:05');
// Une boutique : « Créer un post » (le community manager, magasin 12), et sa demande écrite.
$c6 = $conv('boutique', 0, 'atelierby', '12', 'Corbais');
tr_inserer('ai_tro_messages', ['conversation_id' => $c6, 'role' => 'user', 'contenu' => '[{"type":"text","text":"un post"}]', 'cree' => $le('-1 day 14:00')]);
tr_inserer('ai_tro_messages', ['conversation_id' => $c6, 'role' => 'user', 'contenu' => '[{"type":"tool_result","content":"x"}]', 'cree' => $le('-1 day 14:00:30')]);
$rep($c6, '-1 day 14:00:10');
// Les manuels : le formateur.
$c7 = $conv('formateur', $fr);
$q($c7, $fr, 'formateur', '-1 day 16:00', 'formateur'); $rep($c7, '-1 day 16:00:02');
// La révision d'un poste.
$c8 = $conv('formation');
tr_inserer('ai_tro_messages', ['conversation_id' => $c8, 'role' => 'user', 'contenu' => '[{"type":"text","text":"révision du poste recruteur"}]', 'cree' => $le('-6 days')]);
$rep($c8, '-6 days');
// Le mois dernier et il y a 13 semaines : hors de « ce mois », dans (ou hors) des 12 semaines.
$rep($c1, '-20 days');
$rep($c1, '-95 days');
// Les dépenses déclarées : une pub (community manager), une question de l'Assistant IA du dashboard, une pub rendue.
foreach ([['pub:1', 'pub', 'Pub', 2.5, 'engage'], ['assistant:9', 'ia', 'Question', 0.04, 'engage'], ['pub:2', 'pub', 'Pub', 3.0, 'rendu']] as [$ref, $g, $l, $e, $st])
    tr_inserer('ai_tro_btq_depenses', ['client' => 'atelierby', 'boutique' => '12', 'nom' => 'Corbais', 'ref' => $ref, 'genre' => $g, 'libelle' => $l, 'reel' => $e, 'statut' => $st, 'cree' => $le('-2 days'), 'maj' => $le('-2 days')]);

$e = tr_conso_etat('mois', ['12' => 'Corbais (cockpit)'], $T);
$cel = []; foreach ($e['conso'] as $x) $cel[$x['agent']][$x['magasin']] = $x;
$j = fn(string $a, string $m) => (int) ($cel[$a][$m]['jetons'] ?? 0);
$eu = fn(string $a, string $m) => (float) ($cel[$a][$m]['euros'] ?? 0);

echo "Chaque réponse, à son agent et à son magasin\n";
ok('la période : du 1er du mois à maintenant', $e['periode']['du'] === '2026-12-01 00:00:00' && $e['periode']['cle'] === 'mois', json_encode($e['periode']));
ok('le PDG au financier : deux réponses, au réseau', $j('directeur-financier', 'reseau') === 2400, json_encode($cel['directeur-financier'] ?? null));
ok('une question générale : Troop (sans poste)', $j('troop', 'reseau') === 1200);
ok('le franchisé d\'un seul magasin : à son magasin', $j('controle-qualite', '12') === 1200 && $j('controle-qualite', 'reseau') === 0);
ok('le consultant de deux magasins : au réseau', $j('specialiste-vente', 'reseau') === 1200);
ok('un rapport : le poste du rapport', $j('community-manager', 'reseau') === 1200);
ok('un sous-agent : le poste de la question d\'où part sa mission mère', $j('acheteur', 'reseau') === 1200);
ok('une boutique : le community manager, à son magasin (jetons de la conversation)', $j('community-manager', '12') === 1200);
ok('les dépenses déclarées : la pub engagée au community manager, la pub rendue non', abs($eu('community-manager', '12') - ($cout + 2.5)) < 1e-6, (string) $eu('community-manager', '12'));
ok('une question de l\'Assistant IA du dashboard : sa ligne, en euros seulement', abs($eu('magasins', '12') - 0.04) < 1e-6 && $j('magasins', '12') === 0);
ok('les manuels : le formateur', $j('formateur', '12') === 1200);
ok('la révision d\'un poste : ce poste', $j('recruteur', 'reseau') === 1200);
ok('le mois dernier ne compte pas dans « ce mois »', array_sum(array_map(fn($x) => $x['jetons'], $e['conso'])) === 1200 * 10, (string) array_sum(array_map(fn($x) => $x['jetons'], $e['conso'])));
ok('le coût : celui du modèle, en euros', abs($eu('troop', 'reseau') - $cout) < 1e-6);

echo "Les magasins et les personnes\n";
ok('les magasins : nommés par le cockpit, Réseau à la fin', array_column($e['magasins'], 'nom') === ['Corbais (cockpit)', 'Réseau'], json_encode($e['magasins'], JSON_UNESCAPED_UNICODE));
$p = []; foreach ($e['personnes'] as $x) $p[$x['cle']] = $x;
ok('le PDG : ses questions par agent (les rapports non)', ($p['0']['questions'] ?? null) == ['directeur-financier' => 1, 'troop' => 1, 'acheteur' => 1], json_encode($p['0']['questions'] ?? null));
ok('le PDG paie ses rapports et ses missions', abs(($p['0']['euros'] ?? 0) - 6 * $cout) < 1e-6, (string) ($p['0']['euros'] ?? ''));
ok('le franchisé : contrôle qualité et formateur ; ses magasins nommés', ($p[(string) $fr]['questions'] ?? null) == ['controle-qualite' => 1, 'formateur' => 1] && $p[(string) $fr]['magasins'] === ['Corbais (cockpit)'], json_encode($p[(string) $fr] ?? null, JSON_UNESCAPED_UNICODE));
ok('les boutiques : une demande écrite au community manager, une à l\'Assistant IA (pas les résultats d\'outils)', ($p['boutiques']['questions'] ?? null) == ['magasins' => 1, 'community-manager' => 1], json_encode($p['boutiques'] ?? null, JSON_UNESCAPED_UNICODE));
ok('les boutiques : leurs dépenses et leurs jetons', abs(($p['boutiques']['euros'] ?? 0) - ($cout + 2.54)) < 1e-6 && ($p['boutiques']['jetons'] ?? 0) === 1200);
ok('la plus coûteuse d\'abord', $e['personnes'][0]['cle'] === 'boutiques' || $e['personnes'][0]['euros'] >= $e['personnes'][1]['euros']);

echo "Les 12 semaines glissantes\n";
$s = $e['semaines'];
ok('douze semaines, la dernière finit aujourd\'hui', count($s['jetons']) === 12 && end($s['fins']) === '2026-12-12', json_encode($s['fins']));
ok('ce qui a 95 jours n\'y est pas ; ce qui a 20 jours, si', array_sum($s['jetons']) === 1200 * 11, (string) array_sum($s['jetons']));
ok('la semaine en cours : les réponses des 7 derniers jours', $s['jetons'][11] === 1200 * 10 && $s['jetons'][9] === 1200, json_encode($s['jetons']));
ok('par agent aussi, avec ses euros', ($s['agents']['troop']['jetons'][9] ?? 0) === 1200 && ($s['agents']['community-manager']['euros'] ?? 0) > 2.5, json_encode($s['agents']['troop'] ?? null));

echo "Les autres périodes\n";
$m = tr_conso_etat('mois_dernier', [], $T);
ok('le mois dernier : du 1er novembre au 1er décembre, une réponse', $m['periode']['du'] === '2026-11-01 00:00:00' && $m['periode']['au'] === '2026-12-01 00:00:00'
    && array_sum(array_map(fn($x) => $x['jetons'], $m['conso'])) === 1200, json_encode($m['periode']));
ok('le magasin sans nom du cockpit : celui de la boutique', in_array('Corbais', array_column(tr_conso_etat('mois', [], $T)['magasins'], 'nom'), true));
ok('une période inconnue : ce mois', tr_conso_etat('x', [], $T)['periode']['cle'] === 'mois');
ok('90 jours : la réponse d\'il y a 95 jours reste dehors', array_sum(array_map(fn($x) => $x['jetons'], tr_conso_etat('90j', [], $T)['conso'])) === 1200 * 11);

echo "\n$ok vérifications réussies, $ko échouée(s)\n";
exit($ko ? 1 : 0);
