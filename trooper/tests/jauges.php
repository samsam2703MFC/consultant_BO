<?php
// ============================================================================
//  Trooper — les 5 humeurs d'un poste par seuils (29/11/2026, Sam : « seuil haut, bas, et on divise par 5, pour avoir
//  les 5 shades of humor of the agent »). Faux cockpit, SQLite.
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

echo "L'écart divisé par 5\n";
$j = ['sens' => 'haut', 'haut' => 105.0, 'bas' => 80.0];   // une tranche = 5
$h = array_map(fn($v) => tr_jauge_humeur($v, $j), [130, 105, 100, 99.9, 95, 94.9, 87, 85, 84.9, 80, 50]);
ok('plus haut = mieux (80 → 105, une tranche = 5) : ≥ 100 H1, 95–100 H2, 90–95 H3, 85–90 H4, < 85 H5', $h === [1, 1, 1, 2, 2, 3, 4, 4, 5, 5, 5], json_encode($h));
$jb = ['sens' => 'bas', 'haut' => 20.0, 'bas' => 0.0];   // une tranche = 4
$h = array_map(fn($v) => tr_jauge_humeur($v, $jb), [0, 2, 4, 4.1, 10, 19, 20, 35]);
ok('plus bas = mieux (0 → 20) : 0–4 H1, 4–8 H2, 10 H3, 16–20 H5, au-delà H5', $h === [1, 1, 1, 2, 3, 5, 5, 5], json_encode($h));
$t = tr_jauge_tranches($j);
ok('les tranches, pour l\'écran et le prompt', $t[1] === [100.0, null] && $t[2] === [95.0, 100.0] && $t[5] === [null, 85.0] && tr_jauge_tranches($jb)[1] === [null, 4.0] && tr_jauge_tranches($jb)[5] === [16.0, null], json_encode($t));

echo "Les jauges de chaque poste\n";
$js = tr_jauges();
ok('d\'origine : l\'assistant et le financier sur l\'objectif du jour, le contrôle qualité sur les photos à noter ; les autres sans jauge',
    $js['assistant-direction']['source'] === 'objectif' && $js['directeur-financier']['haut'] === 110.0 && $js['controle-qualite']['champ'] === '#etat=a_noter'
    && $js['community-manager'] === null && $js['recruteur'] === null && $js['specialiste-marketing'] === null);
ok('refusées : seuil haut ≤ bas, une route fermée, un {shop}, un poste inconnu, un seuil qui n\'est pas un nombre',
    $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x', 'source' => 'objectif', 'haut' => 5, 'bas' => 5]), 'plus grand')
    && $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x', 'source' => 'cockpit', 'chemin' => '/auth/sessions', 'haut' => 5, 'bas' => 1]))
    && $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x', 'source' => 'cockpit', 'chemin' => '/ventes/semaines?shop={shop}', 'haut' => 5, 'bas' => 1]), '{shop}')
    && $refus(fn() => tr_jauge_ecrire('inconnu', ['indicateur' => 'x', 'haut' => 5, 'bas' => 1]), 'poste') && $refus(fn() => tr_jauge_ecrire('recruteur', ['indicateur' => 'x', 'haut' => 'beaucoup', 'bas' => 1]), 'nombre'));

echo "Mesurer\n";
$m = tr_jauge_mesurer('controle-qualite', true);
ok('le contrôle qualité : 2 photos d\'hier à noter dans le réseau (somme des magasins) → H1 (0 → 20, une tranche = 4)', $m['valeur'] === 2.0 && $m['humeur'] === 1 && $m['magasins'] === 2, json_encode($m));
tr_jauge_ecrire('controle-qualite', ['indicateur' => 'Photos à noter', 'source' => 'cockpit', 'chemin' => '/controles/qualite?m={mois_hier}', 'liste' => 'lignes', 'groupe' => 'shop',
    'filtre' => 'date={hier}', 'champ' => '#etat=a_noter', 'agregat' => 'somme', 'sens' => 'bas', 'haut' => '5', 'bas' => '0', 'unite' => 'photos']);
ok('seuils resserrés (0 → 5, une tranche = 1) : les 2 photos font H2 ; la mesure gardée est oubliée au changement', tr_jauge_bilan('controle-qualite') === 2);
tr_jauge_ecrire('controle-qualite', ['indicateur' => 'Photos à noter, en moyenne', 'source' => 'cockpit', 'chemin' => '/controles/qualite?m={mois_hier}', 'liste' => 'lignes', 'groupe' => 'shop',
    'filtre' => 'date={hier}', 'champ' => '#etat=a_noter', 'agregat' => 'moyenne', 'sens' => 'bas', 'haut' => '5', 'bas' => '0', 'unite' => '']);
ok('la moyenne des magasins : (0 + 2) / 2 = 1 → H1', ($m = tr_jauge_mesurer('controle-qualite'))['valeur'] === 1.0 && $m['humeur'] === 1, json_encode($m));
tr_jauge_ecrire('recruteur', ['indicateur' => 'Taux des tâches d\'hier, Halle', 'source' => 'cockpit', 'chemin' => '/taches/classement?date={hier}', 'champ' => 'magasins.premier.taux',
    'sens' => 'haut', 'haut' => '100', 'bas' => '50']);
ok('un champ simple (magasins.premier.taux = 100, 50 → 100) → H1', tr_jauge_bilan('recruteur', true) === 1);
tr_jauge_ecrire('recruteur', ['indicateur' => 'x', 'source' => 'cockpit', 'chemin' => '/taches/classement', 'champ' => 'rien.ici', 'haut' => '100', 'bas' => '50']);
$m = tr_jauge_mesurer('recruteur', true);
ok('un champ introuvable : pas d\'humeur, l\'erreur est dite (le poste juge sur sa fiche)', $m['humeur'] === null && str_contains($m['erreur'], 'rien.ici') && tr_jauge_bilan('recruteur') === null);
$m = tr_jauge_mesurer('assistant-direction', true);
ok('hors cockpit, l\'objectif du jour ne se lit pas : pas d\'humeur, et c\'est dit', $m['humeur'] === null && str_contains($m['erreur'], 'objectif'));

echo "Dans le prompt et dans le rapport\n";
$tx = tr_jauge_texte('controle-qualite');
ok('le prompt du poste : son indicateur, ses seuils, les 5 tranches, la mesure et « C\'EST ton bilan »', str_contains($tx, 'seuil bas 0') && str_contains($tx, 'H1 ≤ 1') && str_contains($tx, 'H5 > 4')
    && str_contains($tx, 'Maintenant : 1') && str_contains($tx, '[[bilan:h1]]'), $tx);
ok('sans mesure : « juge sur ta fiche » ; sans jauge : rien', str_contains(tr_jauge_texte('recruteur'), 'juge sur ta fiche') && tr_jauge_texte('community-manager') === '');
$qid = tr_inserer('ai_tro_questions', ['texte' => 'Rapport', 'statut' => 'en_cours', 'genre' => 'rapport', 'role' => 'controle-qualite', 'personne_id' => 0, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
tr_rapport_finir($qid, 'controle-qualite', "## Les contrôles\n| a | b |", 'Résumé.', 5);
$q = tr_question($qid);
ok('la fin d\'un rapport : la jauge impose l\'humeur (H1), même si le sous-agent disait H5 ; le portrait suit', (int) $q['bilan'] === 1 && str_contains((string) $q['portrait'], '_H1-'), json_encode([$q['bilan'], $q['portrait']]));
$qid = tr_inserer('ai_tro_questions', ['texte' => 'Rapport', 'statut' => 'en_cours', 'genre' => 'rapport', 'role' => 'community-manager', 'personne_id' => 0, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
tr_rapport_finir($qid, 'community-manager', 'x', 'y', 4);
ok('un poste sans jauge garde le bilan de son rapport', (int) tr_question($qid)['bilan'] === 4);

echo "Retirer, revenir\n";
tr_jauge_ecrire('assistant-direction', null);
ok('retirer la jauge d\'un poste qui en avait une d\'origine : elle reste retirée', tr_jauge('assistant-direction') === null && tr_jauges_bo()['assistant-direction']['defaut']['source'] === 'objectif');
$bo = tr_jauges_bo();
ok('le back office voit chaque poste : sa jauge, celle d\'origine, ses tranches, sa dernière mesure', $bo['controle-qualite']['tranches'][1] === [null, 1.0] && $bo['controle-qualite']['mesure']['humeur'] === 1
    && $bo['community-manager']['jauge'] === null && count($bo) === 6);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
