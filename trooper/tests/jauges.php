<?php
// ============================================================================
//  Trooper — les indicateurs de chaque poste et ses 5 humeurs par seuils (29/11/2026, Sam : « seuil haut, bas, et on
//  divise par 5 », « chaque poste a un tableau avec chaque fois les demandes (API), le type de réponse qu'on veut, seuil
//  haut et bas », « le contrôle qualité doit checker les contrôles qualité des magasins et les réclamations aux
//  fournisseurs »). Faux cockpit, SQLite.
//      php trooper/tests/jauges.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = sys_get_temp_dir() . '/trooper-jauges-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
$pk = 18997;
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv("TROOPER_COCKPIT_URL=http://127.0.0.1:$pk");
putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
$fck = proc_open([PHP_BINARY, '-S', "127.0.0.1:$pk", __DIR__ . '/faux_cockpit.php'], [1 => ['file', "$tmp/ck.log", 'a'], 2 => ['file', "$tmp/ck.log", 'a']], $x1, null, null);
register_shutdown_function(function () use ($fck, $tmp) { proc_terminate($fck); exec('rm -rf ' . escapeshellarg($tmp)); });
usleep(600000);
require dirname(__DIR__) . '/src/tout.php';
$refus = function (callable $f, string $mot = ''): bool { try { $f(); return false; } catch (InvalidArgumentException $e) { return $mot === '' || str_contains($e->getMessage(), $mot); } };
$ligne = fn(array $m, string $id) => array_values(array_filter($m['lignes'], fn($x) => $x['id'] === $id))[0] ?? [];

echo "L'écart divisé par 5\n";
$j = ['sens' => 'haut', 'haut' => 105.0, 'bas' => 80.0];   // une tranche = 5
$h = array_map(fn($v) => tr_jauge_humeur($v, $j), [130, 105, 100, 99.9, 95, 94.9, 87, 85, 84.9, 80, 50]);
ok('plus haut = mieux (80 → 105, une tranche = 5) : ≥ 100 H1, 95–100 H2, 90–95 H3, 85–90 H4, < 85 H5', $h === [1, 1, 1, 2, 2, 3, 4, 4, 5, 5, 5], json_encode($h));
$jb = ['sens' => 'bas', 'haut' => 20.0, 'bas' => 0.0];   // une tranche = 4
$h = array_map(fn($v) => tr_jauge_humeur($v, $jb), [0, 2, 4, 4.1, 10, 19, 20, 35]);
ok('plus bas = mieux (0 → 20) : 0–4 H1, 4–8 H2, 10 H3, 16–20 H5, au-delà H5', $h === [1, 1, 1, 2, 3, 5, 5, 5], json_encode($h));
$t = tr_jauge_tranches($j);
ok('les tranches et leurs bornes (la borne commune va à la meilleure)', $t[1] === [100.0, null] && $t[2] === [95.0, 100.0] && $t[5] === [null, 85.0]
    && tr_jauge_borne(...[...$t[1], 'haut']) === '≥ 100' && tr_jauge_borne(null, 4.0, 'bas') === '≤ 4' && tr_jauge_borne(16.0, null, 'bas') === '> 16');
ok('combiner : la moyenne arrondie, ou la pire', tr_jauge_combiner([1, 2, 4], 'moyenne') === 2 && tr_jauge_combiner([1, 2, 4], 'pire') === 4 && tr_jauge_combiner([null], 'pire') === null);

echo "Le tableau de chaque poste\n";
$js = tr_jauges();
ok('d\'origine : l\'assistant et le financier sur l\'objectif du jour ; le contrôle qualité : photos à noter, non rendues, réclamations fournisseurs ouvertes et de plus de 7 jours',
    $js['assistant-direction'][0]['source'] === 'objectif' && $js['directeur-financier'][0]['haut'] === 110.0
    && array_column($js['controle-qualite'], 'id') === ['photos-a-noter', 'photos-non-rendues', 'reclamations-ouvertes', 'reclamations-7j']
    && $js['community-manager'] === [] && tr_jauge_combinaison('controle-qualite') === 'pire' && tr_jauge_combinaison('assistant-direction') === 'moyenne');
tr_reglage_ecrire('humeurs.jauges', json_encode(['recruteur' => ['indicateur' => 'ancien format', 'source' => 'objectif', 'sens' => 'haut', 'haut' => 100, 'bas' => 50]]));
ok('l\'ancien format (une jauge seule) se relit comme une liste d\'un indicateur', count(tr_jauges_de('recruteur')) === 1 && tr_jauges_de('recruteur')[0]['indicateur'] === 'ancien format');
tr_jauges_origine('recruteur');
ok('refusées : seuil haut ≤ bas, une route fermée, un {shop}, un type inconnu, un filtre mal écrit, une liste sans champ du magasin',
    $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x', 'source' => 'objectif', 'haut' => 5, 'bas' => 5]), 'plus grand')
    && $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x', 'source' => 'cockpit', 'chemin' => '/auth/sessions', 'haut' => 5, 'bas' => 1]))
    && $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x', 'source' => 'cockpit', 'chemin' => '/ventes/semaines?shop={shop}', 'haut' => 5, 'bas' => 1]), '{shop}')
    && $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x', 'type' => 'couleur', 'haut' => 5, 'bas' => 1]), 'type')
    && $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x', 'source' => 'cockpit', 'chemin' => '/x', 'liste' => 'l', 'groupe' => 'g', 'filtre' => 'a=>1', 'haut' => 5, 'bas' => 1]))
    && $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x', 'source' => 'cockpit', 'chemin' => '/x', 'liste' => 'l', 'haut' => 5, 'bas' => 1]), 'champ du magasin'));

echo "Le contrôle qualité : contrôles photo et réclamations aux fournisseurs, magasin par magasin\n";
$m = tr_jauge_mesurer('controle-qualite', true);
$an = $ligne($m, 'photos-a-noter'); $nr = $ligne($m, 'photos-non-rendues'); $ro = $ligne($m, 'reclamations-ouvertes'); $r7 = $ligne($m, 'reclamations-7j');
$par = fn(array $l) => array_column($l['magasins'] ?? [], null, 'magasin');
ok('photos d\'hier à noter : Waterloo 2 (H2 : 0 → 5, une tranche = 1), Halle 0 (H1) ; réseau 2', ($par($an)['Waterloo']['valeur'] ?? null) === 2.0 && ($par($an)['Waterloo']['humeur'] ?? null) === 2
    && ($par($an)['Halle']['humeur'] ?? null) === 1 && $an['valeur'] === 2.0, json_encode($an, JSON_UNESCAPED_UNICODE));
ok('photos jamais rendues : Waterloo 1, Halle 0 (absent de la liste filtrée : compté zéro)', ($par($nr)['Waterloo']['valeur'] ?? null) === 1.0 && ($par($nr)['Halle']['valeur'] ?? null) === 0.0);
ok('réclamations aux fournisseurs ouvertes : Waterloo 2 (H2), Halle 0 — la réglée ne compte pas', ($par($ro)['Waterloo']['valeur'] ?? null) === 2.0 && ($par($ro)['Waterloo']['humeur'] ?? null) === 2
    && ($par($ro)['Halle']['valeur'] ?? null) === 0.0, json_encode($ro, JSON_UNESCAPED_UNICODE));
ok('… ouvertes depuis plus de 7 jours (filtre ouverte=1&age>7) : Waterloo 1 → H2 (0 → 2,5, une tranche = 0,5)', ($par($r7)['Waterloo']['valeur'] ?? null) === 1.0 && ($par($r7)['Waterloo']['humeur'] ?? null) === 2
    && ($par($r7)['Halle']['valeur'] ?? null) === 0.0, json_encode($r7, JSON_UNESCAPED_UNICODE));
ok('l\'humeur du poste : la PIRE des lignes (H2), chaque ligne la pire de ses magasins', $m['humeur'] === 2 && $an['humeur'] === 2 && $m['combinaison'] === 'pire');
tr_jauge_combinaison_ecrire('controle-qualite', 'moyenne');
ok('… en moyenne : la moyenne des magasins, puis des lignes', tr_jauge_bilan('controle-qualite', true) === 2 && tr_jauge_mesurer('controle-qualite')['combinaison'] === 'moyenne');
tr_jauge_combinaison_ecrire('controle-qualite', 'pire');

echo "Ajouter, changer, supprimer une demande\n";
$id = tr_jauge_ecrire('recruteur', ['indicateur' => 'Taux des tâches d\'hier', 'source' => 'cockpit', 'chemin' => '/taches/classement?date={hier}', 'liste' => 'magasins', 'groupe' => 'nom',
    'champ' => 'taux', 'agregat' => 'moyenne', 'type' => 'pourcentage', 'sens' => 'haut', 'haut' => '100', 'bas' => '50', 'unite' => '%']);
$m = tr_jauge_mesurer('recruteur', true);
$x = $ligne($m, $id);
ok('un champ par magasin (taux : Halle 100 → H1, Waterloo 71 → H3), le réseau en moyenne (85,5), l\'humeur en moyenne (H2)', ($par($x)['Halle']['humeur'] ?? null) === 1
    && ($par($x)['Waterloo']['humeur'] ?? null) === 3 && $x['valeur'] === 85.5 && $m['humeur'] === 2, json_encode($x, JSON_UNESCAPED_UNICODE));
tr_jauge_ecrire('recruteur', ['id' => $id, 'indicateur' => 'Taux des tâches', 'source' => 'cockpit', 'chemin' => '/taches/classement', 'champ' => 'rien.ici', 'haut' => '100', 'bas' => '50']);
$x = $ligne(tr_jauge_mesurer('recruteur', true), $id);
ok('changée (même id) ; un champ introuvable : pas d\'humeur, l\'erreur est dite', count(tr_jauges_de('recruteur')) === 1 && $x['humeur'] === null && str_contains($x['erreur'], 'rien.ici'));
tr_jauge_supprimer('recruteur', $id);
ok('supprimée : le poste n\'a plus d\'indicateur, il juge sur sa fiche', tr_jauges_de('recruteur') === [] && tr_jauge_mesurer('recruteur') === null && tr_jauge_texte('recruteur') === '');
$x = $ligne(tr_jauge_mesurer('assistant-direction', true), 'objectif');
ok('hors cockpit, l\'objectif du jour ne se lit pas : pas d\'humeur, et c\'est dit', $x['humeur'] === null && str_contains($x['erreur'], 'objectif'));

echo "Deux demandes combinées, et l'essai de l'assistant\n";
$rec = ['source' => 'cockpit', 'chemin' => '/fournisseurs/reclamations?mois=3', 'liste' => 'lignes', 'groupe' => 'magasin', 'champ' => '#', 'agregat' => 'somme'];
$id = tr_jauge_ecrire('specialiste-marketing', ['indicateur' => 'Part des réclamations ouvertes qui traînent'] + $rec + ['filtre' => 'ouverte=1&age>7', 'op' => '%',
    'b' => $rec + ['filtre' => 'ouverte=1'], 'type' => 'pourcentage', 'sens' => 'bas', 'bas' => '0', 'haut' => '100', 'unite' => '%']);
$x = $ligne(tr_jauge_mesurer('specialiste-marketing', true), $id);
ok('A ÷ B en % (ouvertes depuis plus de 7 jours ÷ ouvertes), magasin par magasin : Waterloo 1 ÷ 2 = 50 % (H3) ; Halle 0 ÷ 0 n\'a pas de sens, écarté ; réseau 50 %',
    $x['valeur'] === 50.0 && count($x['magasins']) === 1 && $x['magasins'][0]['magasin'] === 'Waterloo' && $x['magasins'][0]['valeur'] === 50.0 && $x['magasins'][0]['humeur'] === 3, json_encode($x, JSON_UNESCAPED_UNICODE));
ok('… et le prompt dit l\'opération', str_contains(tr_jauge_texte('specialiste-marketing'), '÷ (en %) GET /fournisseurs/reclamations?mois=3 (liste lignes, ouverte=1, #)'));
ok('refusées : une opération inconnue, une opération sans seconde demande', $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x', 'op' => '^', 'haut' => 5, 'bas' => 1]), 'opération')
    && $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x', 'op' => '+', 'haut' => 5, 'bas' => 1]), 'seconde'));
$e = tr_jauge_essai(['source' => 'cockpit', 'chemin' => '/fournisseurs/reclamations?mois=3']);
$l = array_values(array_filter($e['a']['structure'], fn($x) => $x['genre'] === 'liste'))[0] ?? [];
ok('l\'essai, sans seuils ni nom, n\'enregistre rien : la forme de la réponse (la liste « lignes », 3 lignes, ses champs ouverte, age, magasin)', ($l['chemin'] ?? '') === 'lignes' && ($l['n'] ?? 0) === 3
    && isset($l['cles']['ouverte'], $l['cles']['age'], $l['cles']['magasin']) && $e['a']['code'] === 200 && count(tr_jauges_de('recruteur')) === 0, json_encode($e['a'], JSON_UNESCAPED_UNICODE));
$e = tr_jauge_essai(['source' => 'cockpit', 'chemin' => '/fournisseurs/reclamations?mois=3', 'liste' => 'lignes', 'groupe' => 'magasin', 'filtre' => 'ouverte=1', 'champ' => '#']);
ok('… puis avec la liste, le champ du magasin, le filtre : Waterloo 2, Halle 0 ; réseau 2', $e['mesure']['valeur'] === 2.0 && array_column($e['mesure']['magasins'], 'valeur', 'magasin') === ['Halle' => 0.0, 'Waterloo' => 2.0]);
tr_jauges_origine('specialiste-marketing');

echo "Dans le prompt et dans le rapport\n";
$tx = tr_jauge_texte('controle-qualite');
ok('le prompt : le tableau des demandes (route, seuils, H1, H5, maintenant), le tableau magasin par magasin, « C\'EST ton bilan »', str_contains($tx, '| Indicateur | Demande | Seuil bas | Seuil haut | H1 | H5 |')
    && str_contains($tx, 'GET /fournisseurs/reclamations?mois=3 (liste lignes, ouverte=1&age>7, #)') && str_contains($tx, '| Magasin | Photos des tâches d\'hier encore à noter')
    && str_contains($tx, '| Waterloo | 2 (H2) | 1 (H1) | 2 (H2) | 1 (H2) |') && str_contains($tx, 'la pire') && str_contains($tx, '[[bilan:h2]]'), $tx);
$qid = tr_inserer('ai_tro_questions', ['texte' => 'Rapport', 'statut' => 'en_cours', 'genre' => 'rapport', 'role' => 'controle-qualite', 'personne_id' => 0, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
tr_rapport_finir($qid, 'controle-qualite', "## Les contrôles\n| a | b |", 'Résumé.', 5);
$q = tr_question($qid);
ok('la fin d\'un rapport : les indicateurs imposent l\'humeur (H2), même si le sous-agent disait H5 ; le portrait suit', (int) $q['bilan'] === 2 && str_contains((string) $q['portrait'], '_H2-'), json_encode([$q['bilan'], $q['portrait']]));
$qid = tr_inserer('ai_tro_questions', ['texte' => 'Rapport', 'statut' => 'en_cours', 'genre' => 'rapport', 'role' => 'community-manager', 'personne_id' => 0, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
tr_rapport_finir($qid, 'community-manager', 'x', 'y', 4);
ok('un poste sans indicateur garde le bilan de son rapport', (int) tr_question($qid)['bilan'] === 4);

echo "Le back office\n";
$bo = tr_jauges_bo();
ok('chaque poste : ses lignes et leurs tranches, celles d\'origine, la combinaison, la dernière mesure', count($bo) === 6 && count($bo['controle-qualite']['lignes']) === 4
    && $bo['controle-qualite']['lignes'][3]['tranches'][1] === [null, 0.5] && $bo['controle-qualite']['combinaison'] === 'pire' && $bo['controle-qualite']['mesure']['humeur'] === 2
    && $bo['community-manager']['lignes'] === [] && count($bo['controle-qualite']['defaut']) === 4);
tr_jauge_supprimer('controle-qualite', 'photos-a-noter'); tr_jauges_origine('controle-qualite');
ok('indicateurs d\'origine repris', count(tr_jauges_de('controle-qualite')) === 4);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
