<?php
// ============================================================================
//  Trooper — l'équipe d'une boutique (04/12/2026, src/equipe_boutique.php) : les deux demandes que le dashboard d'un
//  magasin fait à l'entrée de serveur à serveur (api/boutique.php) — « equipe » (les postes, leur humeur pour la
//  boutique ou celle du réseau, leurs questions, la plus basse d'abord) et « concerne » (le poste d'une question).
//  Sans réseau : SQLite, faux cockpit, la vraie page.
//      php trooper/tests/equipe_boutique.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = sys_get_temp_dir() . '/trooper-equipe-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
$site = dirname(__DIR__) . '/public/trooper';
[$ps, $pk] = [18961, 18962];
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv("TROOPER_COCKPIT_URL=http://127.0.0.1:$pk");
putenv('TROOPER_SOCIAL_JETON=jeton-equipe-test');
putenv("FAUX_COCKPIT_JOURNAL=$tmp/cockpit.jsonl");
putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
foreach (['ANTHROPIC_API_KEY', 'WSM_ANTHROPIC_API_KEY', 'GITHUB_TOKEN', 'ELEVENLABS_API_KEY'] as $e) putenv($e);
$log = fn($n) => [1 => ['file', "$tmp/$n.log", 'a'], 2 => ['file', "$tmp/$n.log", 'a']];
$procs = [
    proc_open([PHP_BINARY, '-S', "127.0.0.1:$ps", '-t', $site], $log('site'), $x1, $site, null),
    proc_open([PHP_BINARY, '-S', "127.0.0.1:$pk", __DIR__ . '/faux_cockpit.php'], $log('cockpit'), $x2, null, null),
];
register_shutdown_function(function () use ($procs, $tmp) { foreach ($procs as $p) proc_terminate($p); exec('rm -rf ' . escapeshellarg($tmp)); });
usleep(700000);
require dirname(__DIR__) . '/src/tout.php';

/** L'entrée de serveur à serveur, comme le dashboard l'appelle. Rend [code, json, texte brut]. */
function btq(array $corps, ?string $jeton = 'jeton-equipe-test'): array {
    global $ps;
    $ch = curl_init("http://127.0.0.1:$ps/api/boutique.php");
    $h = ['Accept: application/json', 'Content-Type: application/json', 'X-Trooper: 1'];
    if ($jeton !== null) $h[] = 'X-Service-Token: ' . $jeton;
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => json_encode($corps), CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true) ?? $r, $r];
}
$agent = fn(array $j, string $id): array => array_values(array_filter($j['agents'] ?? [], fn($a) => $a['id'] === $id))[0] ?? [];
$waterloo = ['id' => '14', 'nom' => 'Atelier by Jean - Waterloo', 'autres' => ['Waterloo']];
$halle = ['id' => '12', 'nom' => 'Halle'];
$claude = fn(): int => (int) tr_val("SELECT COUNT(*) FROM ai_tro_messages");

echo "La porte\n";
[$c] = btq(['op' => 'equipe', 'client' => 'atelier-by', 'boutique' => $waterloo], null);
ok('sans jeton de service : 401', $c === 401);
[$c] = btq(['op' => 'equipe', 'client' => 'atelier-by', 'boutique' => $waterloo], 'faux-jeton');
ok('un faux jeton : 401', $c === 401);
[$c, $j] = btq(['op' => 'equipe', 'client' => 'Atelier By!', 'boutique' => $waterloo]);
ok('un client mal écrit : 422', $c === 422 && str_contains((string) ($j['erreur'] ?? ''), 'client'), json_encode($j, JSON_UNESCAPED_UNICODE));
[$c, $j] = btq(['op' => 'equipe', 'client' => 'atelier-by', 'boutique' => ['id' => '', 'nom' => 'Waterloo']]);
ok('sans identifiant de boutique : 422', $c === 422, json_encode($j, JSON_UNESCAPED_UNICODE));

echo "Avant toute mesure\n";
[$c, $j] = btq(['op' => 'equipe', 'client' => 'atelier-by', 'boutique' => $waterloo]);
$ids = array_column($j['agents'] ?? [], 'id');
ok('les douze postes actifs, dans l\'ordre de la matrice', $c === 200 && $ids === array_keys(tr_roles()) && count($ids) === 12, json_encode($ids));
$cq = $agent($j, 'controle-qualite');
ok('pas mesuré aujourd\'hui : ni humeur ni portée, le portrait neutre, c\'est dit', array_key_exists('humeur', $cq) && $cq['humeur'] === null && $cq['portee'] === null && $cq['questions'] === []
    && str_ends_with($cq['portrait'], 'MET-23_controle-qualite_H3-neutre.svg') && is_file("$site/" . $cq['portrait']) && str_contains($cq['phrase'], 'Pas encore mesuré'), json_encode($cq, JSON_UNESCAPED_UNICODE));
ok('rien n\'a été mesuré ni demandé au cockpit par cette lecture', !is_file("$tmp/cockpit.jsonl") && tr_reglage('humeurs.mesure.controle-qualite', '') === '');

echo "L'humeur du poste pour la boutique\n";
tr_controles_graine();
// la projection de fin de journée (lue au cockpit en ligne ; ici posée : Halle finirait à 110 %, Waterloo à 100 %)
tr_reglage_ecrire('projection.jour', json_encode(['date' => date('Y-m-d'), 'quand' => time(), 'pct' => 106, 'magasins' => ['Halle' => 110.0, 'Waterloo' => 100.0], 'n' => 2]));
tr_jauge_mesurer('controle-qualite', true);
tr_jauge_mesurer('assistant-direction', true);
tr_jauge_mesurer('recruteur', true);
// un poste que rien ne mesure dans les magasins : l'acheteur ne lit ici qu'un chiffre du réseau (2 réclamations ouvertes)
foreach (tr_jauges_de('acheteur') as $x) tr_jauge_supprimer('acheteur', (string) $x['id']);
tr_jauge_ecrire('acheteur', ['indicateur' => 'Combien de réclamations ouvertes dans le réseau ?', 'source' => 'cockpit', 'chemin' => '/fournisseurs/reclamations?mois=3', 'liste' => '',
    'champ' => 'ouvertes', 'type' => 'compte', 'haut' => 0, 'bas' => 4, 'poids' => 1, 'unite' => 'réclamations']);
tr_jauge_mesurer('acheteur', true);
$lectures = count(file("$tmp/cockpit.jsonl"));
[$c, $j, $brut] = btq(['op' => 'equipe', 'client' => 'atelier-by', 'boutique' => $waterloo]);
$cq = $agent($j, 'controle-qualite');
ok('Waterloo, reconnu par son autre nom : le contrôle qualité est à SON score (50 % → H5, pas content du tout), pas à celui du réseau (73,8 %)',
    $c === 200 && $cq['portee'] === 'boutique' && $cq['humeur'] === 5 && $cq['score'] == 50.0 && $cq['humeur_nom'] === tr_humeurs()['bilans'][5]
    && str_ends_with($cq['portrait'], 'MET-23_controle-qualite_H5-pas-content-du-tout.svg') && $cq['ton'] === TR_ECHELLE_DEFAUT[5]['ton'], json_encode($cq, JSON_UNESCAPED_UNICODE));
$pcts = array_column($cq['questions'], 'pct');
$bas = $cq['questions'][0];
$triees = $pcts; sort($triees);
ok('ses questions, la plus basse d\'abord, chacune avec le chiffre de la boutique, son % de l\'objectif, son humeur et la route lue',
    count($cq['questions']) === 5 && $pcts === $triees && $bas['portee'] === 'boutique' && $bas['sorte'] === 'ouinon' && $bas['pct'] == 0.0 && $bas['humeur'] === 5
    && (str_starts_with($bas['chemin'], '/taches/classement') || str_starts_with($bas['chemin'], '/controles/qualite')), json_encode($cq['questions'], JSON_UNESCAPED_UNICODE));
$textes = array_column($cq['questions'], 'texte', 'question');
ok('un oui / non qui dit non : le constat du contrôle avec le chiffre lu pour la boutique, accordé (« 2 tâches … pas faites », « 1 photo … jamais rendue »)',
    ($textes["Les tâches obligatoires d'hier sont-elles toutes faites ?"] ?? '') === "2 tâches obligatoires d'hier pas faites"
    && ($textes["Les photos des tâches d'hier ont-elles toutes été rendues ?"] ?? '') === "1 photo de tâche d'hier jamais rendue", json_encode($textes, JSON_UNESCAPED_UNICODE));
$rec = array_values(array_filter($cq['questions'], fn($q) => $q['cle'] === 'j:reclamations-ouvertes'))[0] ?? [];
ok('un chiffre : la valeur de la boutique (2 réclamations), sa normale (2), le sens (moins, c\'est mieux), dite en quelques mots',
    ($rec['valeur'] ?? null) == 2 && ($rec['normale'] ?? null) == 2 && ($rec['sens'] ?? '') === 'bas' && ($rec['pct'] ?? 0) == 100.0 && str_contains($rec['texte'] ?? '', '2 réclamations'), json_encode($rec, JSON_UNESCAPED_UNICODE));
ok('la phrase de la vignette : quand ça coince, la question la plus basse de la boutique', $cq['phrase'] === $bas['texte'] . '.', $cq['phrase']);
ok('d\'un autre magasin, rien ne sort : ni son nom, ni sa ligne', !str_contains($brut, 'Halle') && !str_contains($brut, '"magasins"'));
ok('la lecture ne mesure rien : aucune demande de plus au cockpit, aucun appel à Claude', count(file("$tmp/cockpit.jsonl")) === $lectures && $claude() === 0);

[, $jh] = btq(['op' => 'equipe', 'client' => 'atelier-by', 'boutique' => $halle]);
$cqh = $agent($jh, 'controle-qualite');
ok('Halle, le même poste : 115 % → H1, très content ; la phrase cite sa question la plus lourde', $cqh['portee'] === 'boutique' && $cqh['humeur'] === 1 && $cqh['score'] == 115.0
    && str_ends_with($cqh['portrait'], 'H1-tres-content.svg') && $cqh['phrase'] !== '' && !str_contains($cqh['phrase'], 'pas faite'), json_encode([$cqh['humeur'], $cqh['score'], $cqh['phrase']], JSON_UNESCAPED_UNICODE));
$ad = $agent($jh, 'assistant-direction');
ok('l\'assistant de direction de Halle : la projection de SA journée (110 %) et ses tâches d\'hier (100 %) ; quand ça va, la phrase cite l\'objectif',
    $ad['portee'] === 'boutique' && $ad['humeur'] === 1 && $ad['phrase'] === "On finirait à 110 % de l'objectif.", json_encode([$ad['humeur'], $ad['score'], $ad['phrase'], $ad['questions']], JSON_UNESCAPED_UNICODE));
$adw = $agent($j, 'assistant-direction');
$t = array_values(array_filter($adw['questions'], fn($q) => $q['cle'] === 'j:taches-hier'))[0] ?? [];
ok('… et de Waterloo : tâches d\'hier à 71 % (normale 90 %) → la question la plus basse, citée', ($t['valeur'] ?? 0) == 71 && ($t['normale'] ?? 0) == 90 && ($t['unite'] ?? '') === '%'
    && $adw['questions'][0]['cle'] === 'j:taches-hier' && $adw['humeur'] >= 4 && str_contains($adw['phrase'], '71 %'), json_encode([$adw['humeur'], $adw['phrase'], $t], JSON_UNESCAPED_UNICODE));

echo "L'humeur du réseau, dite comme telle\n";
$ach = $agent($j, 'acheteur');
ok('un poste que rien ne mesure dans la boutique : l\'humeur du réseau (2 réclamations = la normale → H3), portée « reseau », ses questions aussi',
    $ach['portee'] === 'reseau' && $ach['humeur'] === 3 && $ach['score'] == 100.0 && count($ach['questions']) === 1 && $ach['questions'][0]['portee'] === 'reseau'
    && str_contains($ach['phrase'], '2'), json_encode($ach, JSON_UNESCAPED_UNICODE));
[, $ji] = btq(['op' => 'equipe', 'client' => 'atelier-by', 'boutique' => ['id' => '99', 'nom' => 'Atelier by Jean - Waterloo']]);
$cqi = $agent($ji, 'controle-qualite');
ok('une boutique que la mesure ne cite sous aucun de ses noms : le réseau (73,8 % → H5), jamais le magasin d\'un autre', $cqi['portee'] === 'reseau' && $cqi['score'] == 73.8
    && !array_filter($cqi['questions'], fn($q) => $q['portee'] === 'boutique') && str_contains($cqi['questions'][0]['texte'], 'magasins sur'), json_encode($cqi, JSON_UNESCAPED_UNICODE));
$fo = $agent($j, 'formateur');
ok('un poste sans réponse lisible (le formateur, hors du faux cockpit) : pas mesuré', $fo['humeur'] === null && $fo['portee'] === null);

echo "Une mesure d'hier ne dit pas l'humeur d'aujourd'hui\n";
$m = json_decode((string) tr_reglage('humeurs.mesure.recruteur', ''), true);
ok('le Spécialiste R.H. est mesuré (main-d\'œuvre du mois de Waterloo : 23 %, sous la normale)', ($agent($j, 'recruteur')['portee'] ?? '') === 'boutique' && $agent($j, 'recruteur')['humeur'] >= 4
    && $agent($j, 'recruteur')['nom'] === 'Spécialiste R.H.', json_encode($agent($j, 'recruteur'), JSON_UNESCAPED_UNICODE));
$m['le'] = date('Y-m-d H:i:s', strtotime('-1 day')); $m['t'] = time() - 86400;
tr_reglage_ecrire('humeurs.mesure.recruteur', json_encode($m, JSON_UNESCAPED_UNICODE));
[, $j2] = btq(['op' => 'equipe', 'client' => 'atelier-by', 'boutique' => $waterloo]);
ok('sa mesure datée d\'hier : plus d\'humeur, « pas encore mesuré »', $agent($j2, 'recruteur')['humeur'] === null && str_contains($agent($j2, 'recruteur')['phrase'], 'Pas encore mesuré'));

echo "Le poste qu'une question regarde\n";
$conc = fn(string $q) => btq(['op' => 'concerne', 'client' => 'atelier-by', 'question' => $q]);
[$c, $r] = $conc('Comment faire plus de posts Facebook cette semaine ?');
ok('« posts Facebook » → le community manager', $c === 200 && $r['agent'] === 'community-manager', json_encode($r));
[, $r] = $conc('Mon panier moyen baisse, que faire ?');
ok('« panier moyen » → le spécialiste vente', $r['agent'] === 'specialiste-vente', json_encode($r));
[, $r] = $conc('Bonjour, comment ça va ?');
ok('une question générale : aucun poste', $r['agent'] === null, json_encode($r));
[$c] = $conc('');
ok('sans question : 422', $c === 422);
tr_reglage_ecrire('postes', json_encode(['community-manager' => ['actif' => false]]));
[, $r] = $conc('Comment faire plus de posts Facebook cette semaine ?');
[, $j3] = btq(['op' => 'equipe', 'client' => 'atelier-by', 'boutique' => $waterloo]);
ok('un poste éteint au back office n\'est ni proposé ni montré', $r['agent'] === null && count($j3['agents']) === 11 && $agent($j3, 'community-manager') === []);

// Face à UN magasin, aucun agent ne dit « chaque magasin » (04/12/2026, Sam) : ni pour le chiffre de la boutique, ni pour
// celui du réseau montré faute de mieux.
ok('un indicateur ne dit plus « de chaque magasin », que le chiffre soit celui de la boutique ou celui du réseau',
    tr_eqb_dit(['sorte' => 'chiffre', 'item' => ['indicateur' => 'Note Google de chaque magasin', 'unite' => '★']], [], ['valeur' => 4.1]) === 'Note Google : 4,1 ★'
    && tr_eqb_dit(['sorte' => 'chiffre', 'item' => ['indicateur' => 'Note Google de chaque magasin', 'unite' => '★']], ['valeur' => 4.4], null) === 'Note Google : 4,4 ★');
$quota = ['sorte' => 'chiffre', 'item' => ['id' => 'posts-quota', 'indicateur' => 'Chaque magasin a-t-il publié son quota de la semaine ?', 'unite' => '% du quota']];
ok('le quota de posts : « Posts de la semaine : 0 % du quota » pour la boutique, « … : 40 % du quota » pour le réseau (plus « Chaque magasin : … »)',
    tr_eqb_dit($quota, [], ['valeur' => 0]) === 'Posts de la semaine : 0 % du quota'
    && tr_eqb_dit($quota, ['valeur' => 40], null) === 'Posts de la semaine : 40 % du quota', tr_eqb_dit($quota, ['valeur' => 40], null));
$libre = ['sorte' => 'chiffre', 'item' => ['id' => 'ajoutee-au-back-office', 'indicateur' => 'Chaque boutique a-t-elle rendu ses photos de vitrine ?', 'unite' => '%']];
ok('une question du même tour, ajoutée au back office : son objet, pas « Chaque boutique »', tr_eqb_dit($libre, [], ['valeur' => 60]) === 'Photos de vitrine : 60 %', tr_eqb_dit($libre, [], ['valeur' => 60]));
$planning = ['sorte' => 'ouinon', 'item' => ['question' => 'Chaque magasin ouvert hier avait-il un planning ?', 'si_non_message' => '{magasin} : ouvert hier sans planning.']];
ok('le planning d\'hier (oui / non) : « Planning d\'hier : oui », « Ouvert hier sans planning », et pour le réseau « Planning d\'hier : 11 magasins sur 12 »',
    tr_eqb_dit($planning, [], ['valeur' => 1]) === "Planning d'hier : oui"
    && tr_eqb_dit($planning, [], ['valeur' => 0, 'lu' => 0]) === 'ouvert hier sans planning'
    && tr_eqb_dit($planning, ['oui' => 11, 'non' => 1], null) === "Planning d'hier : 11 magasins sur 12", tr_eqb_dit($planning, [], ['valeur' => 1]) . ' | ' . tr_eqb_dit($planning, [], ['valeur' => 0, 'lu' => 0]));
$ouinon = static fn(string $q, string $msg = '') => ['sorte' => 'ouinon', 'item' => ['question' => $q, 'si_non_message' => $msg]];
ok('un oui / non écrit au back office : l\'objet ou l\'attribut de la question, jamais son sujet « Chaque magasin »',
    tr_eqb_dit($ouinon('Chaque magasin a-t-il fait son inventaire du mois ?'), [], ['valeur' => 0]) === 'Inventaire du mois : non'
    && tr_eqb_dit($ouinon('Chaque boutique est-elle ouverte le dimanche ?'), [], ['valeur' => 1]) === 'Ouverte le dimanche : oui'
    && tr_eqb_dit($ouinon('Chaque magasin a-t-il affiché l\'offre du mois ?'), [], ['valeur' => 1]) === 'Offre du mois : oui',
    tr_eqb_dit($ouinon('Chaque magasin a-t-il fait son inventaire du mois ?'), [], ['valeur' => 0]) . ' | ' . tr_eqb_dit($ouinon('Chaque boutique est-elle ouverte le dimanche ?'), [], ['valeur' => 1]));
ok('le constat d\'un contrôle qui parlerait de « chaque magasin » est relu lui aussi',
    tr_eqb_dit($ouinon('Les vitrines sont-elles propres ?', '{magasin} : {valeur} vitrine(s) sale(s), à vérifier dans chaque magasin.'), [], ['valeur' => 0, 'lu' => 2]) === '2 vitrines sales, à vérifier');
ok('le filet : « magasin par magasin », « par magasin », « à chaque magasin », « Chaque boutique » ; « le réseau » devient « le magasin » quand le chiffre est le sien, pas sinon',
    tr_eqb_une_boutique('Le food cost du mois tient-il, magasin par magasin ?') === 'Le food cost du mois tient-il ?'
    && tr_eqb_une_boutique('Combien de signaux d\'alerte par magasin (visite due…) ?') === 'Combien de signaux d\'alerte (visite due…) ?'
    && tr_eqb_une_boutique('Un rappel est-il envoyé à chaque magasin ?') === 'Un rappel est-il envoyé au magasin ?'
    && tr_eqb_une_boutique('Chaque boutique a ses règles.') === 'La boutique a ses règles.'
    && tr_eqb_une_boutique('Combien de CA par personne et par heure hier, en moyenne du réseau et magasin par magasin ?') === 'Combien de CA par personne et par heure hier, en moyenne du réseau ?'
    && tr_eqb_une_boutique('Le réseau atteint-il l\'objectif du jour ?') === 'Le magasin atteint-il l\'objectif du jour ?'
    && tr_eqb_une_boutique('Le réseau atteint-il l\'objectif du jour ?', false) === 'Le réseau atteint-il l\'objectif du jour ?'
    && tr_eqb_une_boutique('Combien de campagnes sont en cours dans le réseau ?') === 'Combien de campagnes sont en cours ?');
$cmd = ['sorte' => 'chiffre', 'item' => ['indicateur' => 'Combien de commandes des franchisés attendent, par magasin ?', 'unite' => 'commandes']];
ok('« commandes des franchisés » : pour la boutique, les siennes (« 35 commandes en attente ») ; pour le réseau, celles des franchisés',
    tr_eqb_dit($cmd, [], ['valeur' => 35]) === '35 commandes en attente' && tr_eqb_dit($cmd, ['valeur' => 115], null) === '115 commandes des franchisés en attente', tr_eqb_dit($cmd, [], ['valeur' => 35]));

// Toutes les questions de départ de tous les postes, et tous les contrôles de départ, dites pour une boutique puis pour le
// réseau : aucun texte ne parle de « chaque magasin ».
$interdit = '/chaque\s+(?:magasin|boutique)|(?:magasin|boutique)\s+par\s+(?:magasin|boutique)|\bpar\s+(?:magasin|boutique)\b/iu';
$fautes = []; $vus = 0;
foreach (array_keys(tr_roles()) as $role) foreach (tr_questions_ponderees($role) as $q) {
    $it = $q['item']; $brut = (string) ($q['sorte'] === 'chiffre' ? ($it['indicateur'] ?? '') : ($it['question'] ?? ''));
    $dits = [tr_eqb_dit($q, [], ['valeur' => 1, 'lu' => 1]), tr_eqb_dit($q, [], ['valeur' => 0, 'lu' => 3]), tr_eqb_dit($q, ['valeur' => 2, 'oui' => 9, 'non' => 3], null),
        tr_eqb_une_boutique($brut), tr_eqb_une_boutique($brut, false)];
    foreach ($dits as $d) { $vus++; if ($d === '' || preg_match($interdit, $d)) $fautes[] = "$role · $brut → « $d »"; }
}
foreach (TR_CONTROLES_GRAINE as $c) {
    $q = ['sorte' => 'ouinon', 'item' => $c];
    foreach ([tr_eqb_dit($q, [], ['valeur' => 1]), tr_eqb_dit($q, [], ['valeur' => 0, 'lu' => 3]), tr_eqb_dit($q, [], ['valeur' => 0]), tr_eqb_dit($q, ['oui' => 9, 'non' => 3], null), tr_eqb_une_boutique((string) $c['question'])] as $d) {
        $vus++; if ($d === '' || preg_match($interdit, $d)) $fautes[] = "contrôle · {$c['question']} → « $d »";
    }
}
ok("les questions et les contrôles de départ de tous les postes ($vus textes) : aucun ne dit « chaque magasin », « magasin par magasin » ni « par magasin »", $vus > 60 && $fautes === [], implode("\n      ", array_slice($fautes, 0, 12)));
// … et dans la réponse entière de « equipe », telle que le dashboard la reçoit (phrases, questions, textes)
$textes = [];
foreach ([$waterloo, ['id' => '99', 'nom' => 'Ailleurs']] as $b) { [, $jx] = btq(['op' => 'equipe', 'client' => 'atelier-by', 'boutique' => $b]);
    foreach ((array) ($jx['agents'] ?? []) as $a) { $textes[] = (string) $a['phrase']; foreach ($a['questions'] as $qq) { $textes[] = (string) $qq['texte']; $textes[] = (string) $qq['question']; } } }
$fautes = array_values(array_filter($textes, static fn($t) => preg_match($interdit, $t)));
ok('la réponse « equipe » d\'une boutique (' . count($textes) . ' textes : phrases, questions, constats) : aucun « chaque magasin »', count($textes) > 10 && $fautes === [], implode(' | ', array_slice($fautes, 0, 8)));
echo "Le manuel de l'équipe (la Formation)\n";
[$c] = btq(['op' => 'manuel', 'client' => 'atelier-by'], null);
ok('sans jeton de service : 401', $c === 401);
[$c, $jm, $brut] = btq(['op' => 'manuel', 'client' => 'atelier-by']);
$pm = fn(string $id): array => array_values(array_filter($jm['postes'] ?? [], fn($p) => $p['id'] === $id))[0] ?? [];
ok('les douze postes actifs, dans l\'ordre de la matrice, avec les noms des cinq humeurs et la garde de la mesure',
    $c === 200 && array_column($jm['postes'] ?? [], 'id') === array_keys(tr_roles()) && count($jm['humeurs'] ?? []) === 5 && ($jm['garde'] ?? 0) === TR_JAUGE_CACHE && (float) ($jm['pente'] ?? 0) === (float) TR_JAUGE_PENTE, mb_substr($brut, 0, 200));
$sv = $pm('specialiste-vente');
ok('la fiche : la mission telle quelle, les responsabilités ligne par ligne, sans puce', ($sv['mission'] ?? '') === TR_FICHES['specialiste-vente']['mission']
    && count($sv['responsabilites'] ?? []) === substr_count(TR_FICHES['specialiste-vente']['responsabilites'], "\n") + 1 && !str_starts_with($sv['responsabilites'][0], '-'), json_encode($sv['responsabilites'] ?? null, JSON_UNESCAPED_UNICODE));
$panier = array_values(array_filter($sv['questions'] ?? [], fn($q) => $q['cle'] === 'j:panier-semaine'))[0] ?? [];
$jp = array_values(array_filter(tr_jauges_de('specialiste-vente'), fn($j) => $j['id'] === 'panier-semaine'))[0];
ok('une question chiffrée : ses points et son poids, ceux du réglage', ($panier['sorte'] ?? '') === 'chiffre' && (float) $panier['haut'] === (float) $jp['haut'] && (float) $panier['bas'] === (float) $jp['bas']
    && (float) $panier['poids'] === (float) $jp['poids'] && $panier['unite'] === trim((string) $jp['unite']), json_encode($panier, JSON_UNESCAPED_UNICODE));
// un point changé au back office : le manuel le dit, pas la valeur d'origine
tr_jauge_ecrire('specialiste-vente', array_merge($jp, ['haut' => (float) $jp['haut'] + 1]));
[, $jm2] = btq(['op' => 'manuel', 'client' => 'atelier-by']);
$sv2 = array_values(array_filter($jm2['postes'], fn($p) => $p['id'] === 'specialiste-vente'))[0];
$panier2 = array_values(array_filter($sv2['questions'], fn($q) => $q['cle'] === 'j:panier-semaine'))[0] ?? [];
ok('un point haut changé au back office : le manuel rend la nouvelle valeur', (float) ($panier2['haut'] ?? 0) === (float) $jp['haut'] + 1, json_encode($panier2, JSON_UNESCAPED_UNICODE));
tr_jauge_ecrire('specialiste-vente', $jp);
$cq = $pm('controle-qualite');
$on = array_values(array_filter($cq['questions'] ?? [], fn($q) => $q['sorte'] === 'ouinon'));
ok('un contrôle oui / non : son heure, ses points en % des magasins, et qui il prévient si non', count($on) >= 3 && preg_match('/^\d\d:\d\d$/', $on[0]['heure']) === 1
    && (float) $on[0]['haut'] === 100.0 && $on[0]['si_non'] === ['action' => 'notification', 'a' => 'pdg'] && $on[0]['si_oui'] === null, json_encode($on[0] ?? null, JSON_UNESCAPED_UNICODE));
ok('la question dite à un magasin accompagne celle du siège', isset($on[0]['boutique']) && !preg_match($interdit, $on[0]['boutique']), (string) ($on[0]['boutique'] ?? ''));
$lignes = array_merge(...array_map(fn($p) => array_merge([$p['mission'], $p['limites']], $p['responsabilites'], $p['controles'], $p['rapport']), $jm['postes']));
$techniques = array_values(array_filter($lignes, fn($l) => preg_match('#(?:^|[(\s→])/[a-z]{3,}|→|\b[a-z]+_[a-z]+\b|\((?:realise|objectif|precedent)\)#u', $l) === 1));
ok('rien de technique ne sort (' . count($lignes) . ' lignes) : ni route (/…), ni flèche, ni outil, ni série de graphique, ni source, ni vision', $techniques === [] && !isset($sv['sources']) && !isset($sv['vision']), implode("\n      ", array_slice($techniques, 0, 12)));
ok('le rapport et les points de contrôle du siège, ligne par ligne', count($sv['rapport'] ?? []) >= 5 && count($sv['controles'] ?? []) >= 4 && str_ends_with($sv['controles'][0], '?'), json_encode([$sv['rapport'] ?? null, $sv['controles'] ?? null], JSON_UNESCAPED_UNICODE));
ok('l\'échelle du poste : cinq humeurs, leurs bornes en % de l\'objectif', ($sv['echelle']['1'] ?? $sv['echelle'][1] ?? null) === ['de' => 115.0, 'a' => null] || ($sv['echelle']['1']['de'] ?? null) == 115, json_encode($sv['echelle'] ?? null));
echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
