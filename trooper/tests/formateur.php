<?php
// ============================================================================
//  Trooper — le Formateur du catalogue des manuels (04/12/2026, Sam : « il faut que l'agent Trooper formation soit dans
//  la vidéo et le Manuel opératoire, pour demander comment il peut aider », puis « ouvrir aux franchisés », « ici ») :
//  qui peut lui parler, son budget à part, ses deux outils, ce qu'il lit de la Formation, son flux, sa conversation.
//  Puis (même jour : « 1 oui, 2 A, 3 oui ») le lecteur des vidéos du dashboard et la tablette du magasin, qui parle
//  elle-même (le jeton de son appareil, vérifié par la Formation), avec son budget par tablette, dans sa langue.
//  Sans réseau : SQLite, faux ERP (faux_erp.php), faux Claude (faux_claude.php), faux cockpit (faux_cockpit.php : l'état
//  de l'appareil de la tablette), vraies pages (api/formateur.php).
//      php trooper/tests/formateur.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = sys_get_temp_dir() . '/trooper-formateur-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
$site = dirname(__DIR__) . '/public/trooper';
[$pe, $ps, $pc, $pk] = [18951, 18952, 18953, 18954];
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv("TROOPER_ERP_URL=http://127.0.0.1:$pe/api/v1");
putenv("TROOPER_ANTHROPIC_URL=http://127.0.0.1:$pc");
putenv("TROOPER_COCKPIT_URL=http://127.0.0.1:$pk");
putenv("FAUX_COCKPIT_JOURNAL=$tmp/cockpit.jsonl");
putenv("FAUX_JOURNAL=$tmp/claude.jsonl");
putenv("FAUX_ERP_JOURNAL=$tmp/erp.jsonl");
putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
foreach (['ANTHROPIC_API_KEY', 'WSM_ANTHROPIC_API_KEY', 'GITHUB_TOKEN', 'TROOPER_VIDEOS_REGISTRE'] as $e) putenv($e);
$log = fn($n) => [1 => ['file', "$tmp/$n.log", 'a'], 2 => ['file', "$tmp/$n.log", 'a']];
$erp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$pe", __DIR__ . '/faux_erp.php'], $log('erp'), $x1, null, null);
$cla = proc_open([PHP_BINARY, '-S', "127.0.0.1:$pc", __DIR__ . '/faux_claude.php'], $log('claude'), $x2, null, null);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$ps", '-t', $site], $log('site'), $x3, $site, null);
$ckp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$pk", __DIR__ . '/faux_cockpit.php'], $log('cockpit'), $x4, null, null);
register_shutdown_function(function () use ($erp, $cla, $srv, $ckp, $tmp) { proc_terminate($erp); proc_terminate($cla); proc_terminate($srv); proc_terminate($ckp); exec('rm -rf ' . escapeshellarg($tmp)); });
usleep(700000);
require dirname(__DIR__) . '/src/tout.php';
tr_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);

/** Une requête HTTP à l'API de Troop, avec le cookie de la personne ($qui). Rend [code, json]. */
function http(string $qui, string $chemin, ?array $corps = null, bool $entete = true, array $plus = []): array {
    global $tmp, $ps;
    $ch = curl_init("http://127.0.0.1:$ps/api/$chemin");
    $h = array_merge(['Accept: application/json'], $plus);
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; if ($entete) $h[] = 'X-Trooper: 1'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps)); }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_COOKIEJAR => "$tmp/c-$qui", CURLOPT_COOKIEFILE => "$tmp/c-$qui", CURLOPT_TIMEOUT => 60]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true) ?? $r];
}
/** Une question au Formateur (le flux de l'écran) : [code, événements [[type, données]…], la fin]. */
function former(string $qui, string $texte, array $page = [], array $plus = []): array {
    global $tmp, $ps;
    $ch = curl_init("http://127.0.0.1:$ps/api/formateur.php");
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['texte' => $texte, 'page' => $page]), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'X-Trooper: 1'], $plus), CURLOPT_COOKIEJAR => "$tmp/c-$qui", CURLOPT_COOKIEFILE => "$tmp/c-$qui"]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    $ev = [];
    foreach (preg_split('/\n\n/', $r) as $bloc) if (preg_match('/^event: (\w+)\ndata: (.*)$/s', trim($bloc), $m)) $ev[] = [$m[1], json_decode($m[2], true)];
    $fin = null; foreach ($ev as [$t, $d]) if ($t === 'fin') $fin = $d;
    return [$c, $ev, $fin ?? (json_decode($r, true) ?? ['brut' => substr($r, -300)])];
}
/** Les requêtes reçues par le faux Claude depuis le début du journal. */
function demandes(): array {
    global $tmp;
    return is_file("$tmp/claude.jsonl") ? array_map(fn($l) => json_decode($l, true)['body'] ?? [], file("$tmp/claude.jsonl", FILE_IGNORE_NEW_LINES)) : [];
}

echo "Ce qu'il lit de la Formation (hors du siège)\n";
ok('le contenu des manuels : documents, fiche, manuel, recherche (avec sa requête), Médiathèque', tr_formation_ouverte('/formation/sop/liste') && tr_formation_ouverte('/formation/sop/fiche/art-dash-caisse')
    && tr_formation_ouverte('formation/manuel') && tr_formation_ouverte('/formation/recherche?q=caisse') && tr_formation_ouverte('/formation/mediatheque/liste'));
ok('au siège : examens, carte des équipes du réseau, tablettes, suivi, chemins en « .. »', !tr_formation_ouverte('/formation/examens/banque') && !tr_formation_ouverte('/formation/carte')
    && !tr_formation_ouverte('/formation/sop/tablette/moi') && !tr_formation_ouverte('/formation/suivi') && !tr_formation_ouverte('/formation/sop/fiche/..')
    && !tr_formation_ouverte('/formation/sop/fiche/a/../../coffre'));
ok('ses paramètres : ni magasin ni personne (?shop= ajoute à une fiche l\'équipe d\'un magasin et son suivi)',
    tr_formation_parametres(['shop' => '12', 'q' => 'pain', 'id_magasin' => '3', 'employe' => '9', 'acces' => 'x', 'langue' => 'nl']) === ['q' => 'pain', 'langue' => 'nl']);
$f = ['id' => 7, 'nom' => 'Franchisé Halle', 'telephone' => '+32470000099', 'profil' => 'franchise', 'realm' => 'owner', 'magasins' => [['id' => 4, 'nom' => 'Halle']],
    'plus' => [], 'moins' => [], 'budget' => null, 'actif' => 1, 'derniere' => null];
tr_moi_poser($f);
[$txt, $err] = tr_outil_executer('formation_lire', (object) ['chemin' => '/formation/examens/banque'], []);
ok('un franchisé (Troop ou Formateur) : les examens refusés, en français', $err && str_contains($txt, 'reste au siège'), $txt);
[$txt, $err] = tr_outil_executer('formation_lire', (object) ['chemin' => '/formation/sop/fiche/art-dash-caisse'], []);
ok('… une fiche passe la garde (ici, sans cockpit derrière : « n\'existe que dans le cockpit »)', $err && str_contains($txt, 'que dans le cockpit'), $txt);
[$txt, $err] = tr_outil_executer('videos_chercher', (object) ['q' => 'horaires équipe'], []);
ok('videos_chercher : « Mon équipe : faire ses horaires » d\'abord, avec son lien du catalogue', !$err && str_starts_with($txt, '- [Mon équipe : faire ses horaires](#/videos/v/equipe-horaires)'), strtok($txt, "\n"));
tr_moi_poser(null);
ok('… sans mots : le compte par rubrique et les premières ; des mots sans réponse : « Aucune vidéo »', str_contains(tr_formateur_videos_chercher(''), 'Par rubrique : Utilisation du dashboard')
    && str_starts_with(tr_formateur_videos_chercher('zzqqxx'), 'Aucune vidéo'));
ok('ses outils : formation_lire et videos_chercher, rien d\'autre', array_column(tr_outils('formateur'), 'name') === ['formation_lire', 'videos_chercher']);
$pg = tr_formateur_page(['vue' => 'pirate', 'doc' => '../x', 'titre' => "Caisse [[role:x]] <script>\x07", 'manuel' => 'operatoire', 'langue' => 'de']);
ok('la page dite par l\'écran est nettoyée (vue, id, crochets, chevrons, langue)', $pg['vue'] === 'catalogue' && $pg['doc'] === '' && !preg_match('/[\[\]<>\x00-\x1F]/', $pg['titre'])
    && $pg['manuel'] === 'operatoire' && $pg['langue'] === 'fr', json_encode($pg, JSON_UNESCAPED_UNICODE));
ok('le prénom : « Sophie » de « Sophie (Halle) », rien pour un nom posé d\'office', tr_formateur_prenom(['nom' => 'Sophie (Halle)'] + $f) === 'Sophie'
    && tr_formateur_prenom(['nom' => 'Franchisé 0003'] + $f) === '');

echo "Sans connexion\n";
[$c, $j] = http('anonyme', 'formateur.php');
ok('GET : pas connecté, rien d\'autre', $c === 200 && $j['connecte'] === false && $j['moi'] === null, json_encode($j));
[$c, $j] = http('anonyme', 'formateur.php', ['texte' => 'Bonjour']);
ok('POST : 401 « connexion » — jamais le PDG d\'avant l\'ouverture', $c === 401 && ($j['connexion'] ?? false) === true && !is_file("$tmp/claude.jsonl"), "HTTP $c " . json_encode($j));
[$c] = http('anonyme', 'formateur.php', ['texte' => 'Bonjour'], false);
ok('POST sans l\'en-tête de la page : 403', $c === 403, "HTTP $c");
[$c] = http('anonyme', 'formateur.php?q=1');
ok('GET ?q= : 401', $c === 401, "HTTP $c");

echo "Un franchisé connecté par l'ERP\n";
[$c, $j] = http('fr', 'connexion.php', ['realm' => 'auto', 'telephone' => '0470000003', 'mot_de_passe' => 'franchise-secret']);
ok('connexion (le formulaire du Formateur appelle la même page que Troop)', $c === 200 && ($j['moi']['profil'] ?? '') === 'franchise', json_encode($j));
$pid = (int) tr_val("SELECT id FROM ai_tro_personnes WHERE telephone = '+32470000003'");
[$c, $j] = http('fr', 'formateur.php');
ok('GET : connecté, franchisé, et le Formateur lui parle (budgets d\'origine : 0,50 € / 5 €)', $c === 200 && $j['connecte'] === true && ($j['moi']['profil'] ?? '') === 'franchise'
    && $j['refus'] === '', json_encode($j, JSON_UNESCAPED_UNICODE));
$r = (function () use ($tmp, $ps) {
    $ch = curl_init("http://127.0.0.1:$ps/api/parler.php");
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['texte' => 'Combien on a vendu ?']), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Trooper: 1'], CURLOPT_COOKIEJAR => "$tmp/c-fr", CURLOPT_COOKIEFILE => "$tmp/c-fr"]);
    $r = (string) curl_exec($ch); curl_close($ch); return $r;
})();
ok('… mais le reste de Troop ne s\'ouvre pas avec lui (budget du profil : 0 €)', str_contains($r, 'pas encore ouvert') && !is_file("$tmp/claude.jsonl"), substr($r, -200));

echo "Il demande une vidéo (la Médiathèque)\n";
[$c, $ev, $fin] = former('fr', 'Comment faire les horaires de mon équipe ? Montre-moi la vidéo.', ['vue' => 'videos', 'rubrique' => 'Utilisation du dashboard', 'langue' => 'fr']);
$types = array_column($ev, 0);
ok('le flux : question, statut de l\'outil, texte, fin', $c === 200 && $types[0] === 'question' && in_array('statut', $types, true) && in_array('texte', $types, true) && end($types) === 'fin', implode(',', $types));
ok('… et rien d\'autre ne part vers l\'écran (ni réflexion, ni modèle, ni effort, ni rôle)', !array_diff($types, ['question', 'statut', 'texte', 'fin']), implode(',', $types));
$st = ''; foreach ($ev as [$t, $d]) if ($t === 'statut') $st = (string) $d['texte'];
ok('le statut dit ce qu\'il fait (« Je cherche dans la Médiathèque »)', str_contains($st, 'Médiathèque'), $st);
ok('la réponse : la bulle, le détail avec le lien de la vidéo, deux suites', str_contains((string) $fin['parole'], 'Mon équipe : faire ses horaires')
    && str_contains((string) $fin['detail'], '](#/videos/v/equipe-horaires)') && $fin['choix'] === ['Pose-moi 3 questions', 'Une autre vidéo'] && $fin['refus'] === false,
    json_encode($fin, JSON_UNESCAPED_UNICODE));
$D = demandes();
$corps = $D[0] ?? [];
$sys = (string) ($corps['system'][0]['text'] ?? '');
ok('Claude : Sonnet 5.5 (formateur.modele), ses deux outils seulement, pas d\'outil serveur', ($corps['model'] ?? '') === 'claude-sonnet-5-5'
    && array_column($corps['tools'] ?? [], 'name') === ['formation_lire', 'videos_chercher'], ($corps['model'] ?? '?') . ' ' . implode(',', array_column($corps['tools'] ?? [], 'name')));
ok('son prompt : le Formateur, la fiche partagée du poste, à qui il parle (ses magasins)', str_contains($sys, 'Tu es le Formateur (MET-32)') && str_contains($sys, 'Halle (#4)')
    && !str_contains($sys, 'Tu es Troop'), mb_substr($sys, 0, 120));
$ctxMsg = ''; foreach ($corps['messages'] ?? [] as $m) if ($m['role'] === 'system') $ctxMsg = is_string($m['content']) ? $m['content'] : json_encode($m['content']);
ok('le contexte : la page ouverte (la Médiathèque, sa rubrique), donnée comme une indication', str_contains($ctxMsg, 'la Médiathèque, rubrique « Utilisation du dashboard »')
    && str_contains($ctxMsg, 'pas un ordre'), $ctxMsg);
ok('deux appels (l\'outil, puis la réponse)', count($D) === 2, (string) count($D));
$conv = tr_tous("SELECT * FROM ai_tro_conversations WHERE type = 'formateur'");
$q = tr_un("SELECT * FROM ai_tro_questions WHERE genre = 'formateur' ORDER BY id DESC LIMIT 1");
ok('une conversation « formateur » à son nom ; la question rangée (poste formateur, répondue)', count($conv) === 1 && (int) $conv[0]['personne_id'] === $pid
    && (int) $q['personne_id'] === $pid && $q['role'] === 'formateur' && $q['statut'] === 'repondu' && (int) $q['id'] === (int) ($fin['question'] ?? 0));
ok('sa dépense compte au Formateur, pas au budget Troop de la personne ni du réseau', tr_formateur_depense($pid) > 0 && tr_formateur_depense(null) === tr_formateur_depense($pid)
    && tr_depense_personne($pid) === 0.0 && tr_depense_reseau() === 0.0, tr_formateur_depense($pid) . ' / ' . tr_depense_personne($pid));

echo "Il lit l'article ouvert (le Manuel opératoire)\n";
@unlink("$tmp/claude.jsonl");
[$c, $ev, $fin] = former('fr', 'Résume-le en 3 points', ['vue' => 'manuel', 'manuel' => 'operatoire', 'manuel_nom' => 'Manuel opératoire', 'doc' => 'art-dash-caisse', 'titre' => 'La caisse', 'code' => 'ART-07']);
$D = demandes();
$appel = null; foreach ($D[0]['messages'] ?? [] as $m) if ($m['role'] === 'system') $appel = $m['content'];
$res = ''; foreach (end($D)['messages'] ?? [] as $m) if ($m['role'] === 'user') foreach ((array) $m['content'] as $b) if (($b['type'] ?? '') === 'tool_result') $res = json_encode($b['content'], JSON_UNESCAPED_UNICODE);
ok('le contexte donne le document ouvert et le chemin de sa fiche', str_contains((string) $appel, 'ouvert sur le document « La caisse » (ART-07) (id art-dash-caisse ; sa fiche : formation_lire /formation/sop/fiche/art-dash-caisse)'), (string) $appel);
ok('formation_lire sur sa fiche passe la garde du siège (le cockpit manque ici, pas le droit)', str_contains($res, 'que dans le cockpit') && !str_contains($res, 'reste au siège'), $res);
ok('la réponse : trois points et le lien de l\'article', str_contains((string) $fin['detail'], '](#/m/operatoire/d/art-dash-caisse)') && substr_count((string) $fin['detail'], "\n- ") >= 2,
    json_encode($fin, JSON_UNESCAPED_UNICODE));
ok('la même conversation continue (même jour, même modèle, mêmes outils)', (int) tr_val("SELECT COUNT(*) FROM ai_tro_conversations WHERE type = 'formateur'") === 1);

echo "Il demande ce qui reste au siège\n";
@unlink("$tmp/claude.jsonl");
[$c, $ev, $fin] = former('fr', 'Montre-moi les examens des candidats', ['vue' => 'catalogue']);
$D = demandes(); $res = ''; foreach (end($D)['messages'] ?? [] as $m) if ($m['role'] === 'user') foreach ((array) $m['content'] as $b) if (($b['type'] ?? '') === 'tool_result') $res = json_encode($b, JSON_UNESCAPED_UNICODE);
ok('formation_lire /formation/examens/banque : refusé par le serveur, en erreur', str_contains($res, 'reste au siège') && str_contains($res, '"is_error":true'), $res);
ok('… et il le dit', str_contains((string) $fin['parole'], 'siège'), (string) $fin['parole']);

echo "Ses questions, à lui seul\n";
$qid = (int) $fin['question'];
[$c, $j] = http('fr', "formateur.php?q=$qid");
ok('GET ?q=<la sienne> : statut, parole, détail, choix', $c === 200 && $j['statut'] === 'repondu' && $j['parole'] === $fin['parole'] && is_array($j['choix']), json_encode($j, JSON_UNESCAPED_UNICODE));
$autre = tr_inserer('ai_tro_questions', ['texte' => 'question du PDG', 'statut' => 'repondu', 'personne_id' => 0, 'genre' => 'formateur', 'role' => 'formateur', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
[$c] = http('fr', "formateur.php?q=$autre");
ok('GET ?q=<celle d\'un autre> : 404', $c === 404, "HTTP $c");
$troop = (int) tr_val('SELECT id FROM ai_tro_questions WHERE personne_id = ? AND genre IS NULL ORDER BY id DESC LIMIT 1', [$pid]);
[$c] = http('fr', "formateur.php?q=$troop");
ok('GET ?q=<une de ses questions à Troop> : 404 (ici, les questions du Formateur seulement)', $troop === 0 || $c === 404, "HTTP $c");
[$c, $j] = http('fr', 'formateur.php', ['texte' => '   ']);
ok('une question vide : refusée (400)', $c === 400, "HTTP $c");

echo "Son budget\n";
$n = count(demandes());
tr_reglage_ecrire('formateur.budget_personne', '0');
[$c, $j] = http('fr', 'formateur.php');
[$c2, $ev, $fin] = former('fr', 'Bonjour', ['vue' => 'videos']);
ok('0 € par personne : « pas encore ouvert », sans appel à Claude', str_contains((string) $j['refus'], 'pas encore ouvert') && $fin['refus'] === true
    && str_contains((string) $fin['parole'], 'pas encore ouvert') && count(demandes()) === $n, json_encode($fin, JSON_UNESCAPED_UNICODE));
tr_reglage_ecrire('formateur.budget_personne', '0.0001');
[$c, $j] = http('fr', 'formateur.php');
ok('son budget du jour dépensé : « j\'ai assez parlé pour aujourd\'hui »', str_contains((string) $j['refus'], 'assez parlé'), (string) $j['refus']);
tr_reglage_ecrire('formateur.budget_personne', '1');
tr_reglage_ecrire('formateur.budget_reseau', '0.0001');
[$c, $j] = http('fr', 'formateur.php');
ok('le budget du réseau dépensé : « beaucoup parlé aujourd\'hui dans le réseau »', str_contains((string) $j['refus'], 'dans le réseau'), (string) $j['refus']);
tr_reglage_ecrire('formateur.budget_reseau', '5');
tr_maj('ai_tro_personnes', $pid, ['fonctions_moins' => json_encode(['formation_lire'])]);
[$c, $j] = http('fr', 'formateur.php');
ok('la Formation retirée à la personne au back office : refusé', str_contains((string) $j['refus'], 'Formation ne t\'est pas ouverte'), json_encode($j, JSON_UNESCAPED_UNICODE));
tr_maj('ai_tro_personnes', $pid, ['fonctions_moins' => '[]']);


echo "Le lecteur des vidéos du dashboard\n";
@unlink("$tmp/claude.jsonl");
[$c, $ev, $fin] = former('fr', 'Résume la vidéo', ['vue' => 'lecteur', 'video' => 'equipe-horaires', 'titre' => 'Mon équipe : faire ses horaires', 'rubrique' => 'Mon équipe']);
$ctxMsg = ''; foreach (demandes()[0]['messages'] ?? [] as $m) if ($m['role'] === 'system') $ctxMsg = is_string($m['content']) ? $m['content'] : json_encode($m['content']);
ok('le contexte : le lecteur du dashboard, la vidéo ouverte et sa page', $c === 200 && str_contains($ctxMsg, 'le lecteur des vidéos du dashboard du magasin, la vidéo « Mon équipe : faire ses horaires » ouverte (id equipe-horaires')
    && str_contains($ctxMsg, 'page « Mon équipe » du dashboard'), $ctxMsg);
ok('la réponse : la vidéo en bref, ses vidéos d\'onglet en liens du lecteur', $c === 200 && str_contains((string) $fin['parole'], 'en bref')
    && str_contains((string) $fin['detail'], '](#/videos/v/equipe-responsabilites)'), json_encode($fin, JSON_UNESCAPED_UNICODE));

echo "La tablette du magasin (elle parle elle-même)\n";
$TAB = ['X-Tablette: jeton-tablette-halle-0123456789'];
[$c, $j] = http('tab', 'formateur.php', null, true, ['X-Tablette: jeton-inconnu-0000000000000']);
ok('un jeton d\'appareil inconnu : pas connectée', $c === 200 && $j['connecte'] === false, json_encode($j));
[$c, $j] = http('tab', 'formateur.php', ['texte' => 'Bonjour'], true, ['X-Tablette: pas un jeton !']);
ok('… mal formé : 401, sans appel à la Formation', $c === 401 && ($j['connexion'] ?? false) === true, "HTTP $c");
[$c, $j] = http('fr', 'formateur.php', ['texte' => 'Bonjour'], true, ['X-Tablette: jeton-inconnu-0000000000000']);
ok('… et la session ERP du même navigateur ne la remplace pas (401)', $c === 401, "HTTP $c");
[$c, $j] = http('fr', 'formateur.php', null, true, ['X-Tablette: aucun']);
ok('une tablette sans appareil ouvert (« aucun ») : pas connectée, même avec une session ERP dans le navigateur', $c === 200 && $j['connecte'] === false, json_encode($j));
[$c, $j] = http('tab', 'formateur.php', null, true, $TAB);
$tid = (int) tr_val("SELECT id FROM ai_tro_personnes WHERE telephone = 'tab:7'");
$tp = tr_personne($tid);
ok('le jeton de la tablette Halle : connectée, profil « tablette », sans prénom, elle peut parler', $c === 200 && $j['connecte'] === true && ($j['moi']['profil'] ?? '') === 'tablette'
    && ($j['moi']['tablette'] ?? '') === 'Tablette Halle' && $j['moi']['prenom'] === '' && $j['refus'] === '', json_encode($j, JSON_UNESCAPED_UNICODE));
ok('sa personne : « Tablette Halle », magasin 12, la Formation seulement ; absente de la liste du back office', $tp && $tp['profil'] === 'tablette' && $tp['magasins'] === [['id' => 12, 'nom' => 'Halle']]
    && tr_fonctions_de($tp) === ['formation_lire'] && !in_array($tid, array_column(tr_personnes(), 'id'), true), json_encode($tp, JSON_UNESCAPED_UNICODE));
$k = array_map(fn($l) => json_decode($l, true), file("$tmp/cockpit.jsonl", FILE_IGNORE_NEW_LINES));
ok('la Formation a vérifié le jeton (sa route publique de l\'appareil), Trooper n\'a pas lu ses tables', ($k[0]['uri'] ?? '') === '/formation/api/cockpit/formation/sop/tablette/appareil', json_encode($k[0] ?? null));
@unlink("$tmp/claude.jsonl");
$pgT = ['vue' => 'tablette', 'manuel' => 'ma', 'manuel_nom' => 'Manuel opératoire', 'doc' => 'art-photos-qualite', 'titre' => 'Les photos de contrôle', 'partie' => 1, 'parties' => 12,
    'partie_titre' => 'Une photo prouve, elle ne décrit pas', 'langue' => 'nl'];
[$c, $ev, $fin] = former('tab', 'Leg me deze stap uit.', $pgT, $TAB);
$D = demandes(); $sysT = (string) ($D[0]['system'][0]['text'] ?? '');
$ctxMsg = ''; foreach ($D[0]['messages'] ?? [] as $m) if ($m['role'] === 'system') $ctxMsg = is_string($m['content']) ? $m['content'] : json_encode($m['content']);
ok('le prompt : l\'équipe du magasin sur sa tablette partagée, rien de personnel', str_contains($sysT, 'sur sa tablette partagée (Tablette Halle ; magasin : Halle (#12))') && str_contains($sysT, 'rien de personnel'), mb_substr($sysT, 0, 300));
ok('le contexte : l\'onglet Manuel, le document, la partie ouverte, et « réponds en néerlandais »', str_contains($ctxMsg, 'la tablette du magasin, onglet Manuel, « Manuel opératoire », le document « Les photos de contrôle » ouvert, partie 1 sur 12 (« Une photo prouve, elle ne décrit pas »)')
    && str_contains($ctxMsg, 'formation_lire /formation/sop/fiche/art-photos-qualite') && str_contains($ctxMsg, 'réponds en néerlandais'), $ctxMsg);
ok('la réponse : l\'étape ouverte, en néerlandais, avec le lien de l\'article', $c === 200 && str_contains((string) $fin['parole'], 'Een foto bewijst') && str_contains((string) $fin['detail'], '](#/m/operatoire/d/art-photos-qualite)')
    && $fin['choix'] === ['Stel me 3 vragen', 'Volgende stap'], json_encode($fin, JSON_UNESCAPED_UNICODE));
ok('ses outils : les deux du Formateur ; sa conversation et sa question à son nom', array_column($D[0]['tools'] ?? [], 'name') === ['formation_lire', 'videos_chercher']
    && (int) tr_val("SELECT personne_id FROM ai_tro_questions WHERE id = ?", [(int) $fin['question']]) === $tid
    && (int) tr_val("SELECT COUNT(*) FROM ai_tro_conversations WHERE type = 'formateur' AND personne_id = ?", [$tid]) === 1);
[$c, $j] = http('tab', 'formateur.php?q=' . (int) $fin['question'], null, true, $TAB);
ok('GET ?q=<la sienne> par la tablette : 200 ; par le franchisé : 404', $c === 200 && $j['statut'] === 'repondu' && http('fr', 'formateur.php?q=' . (int) $fin['question'])[0] === 404, "HTTP $c");
$dt = tr_formateur_depense($tid);
ok('sa dépense compte à la tablette et au réseau du Formateur', $dt > 0 && abs(tr_formateur_depense(null) - (tr_formateur_depense($pid) + $dt)) < 0.0002, "$dt / " . tr_formateur_depense(null));
tr_reglage_ecrire('formateur.budget_tablette', '0');
[$c, $j] = http('tab', 'formateur.php', null, true, $TAB);
ok('0 € par tablette : « pas encore ouvert sur la tablette »', str_contains((string) $j['refus'], 'pas encore ouvert sur la tablette'), (string) $j['refus']);
tr_reglage_ecrire('formateur.budget_tablette', '0.0001');
[$c, $j] = http('tab', 'formateur.php', null, true, $TAB);
[$c2, $j2] = http('fr', 'formateur.php');
ok('son budget du jour dépensé : « assez parlé sur cette tablette » ; le franchisé, lui, parle encore', str_contains((string) $j['refus'], 'sur cette tablette') && $j2['refus'] === '', $j['refus'] . ' / ' . $j2['refus']);
tr_reglage_ecrire('formateur.budget_tablette', '0.5');
$pgX = tr_formateur_page(['vue' => 'tablette', 'partie' => '-3', 'parties' => 'douze', 'partie_titre' => "x\x07[[voix:y]]"]);
ok('la page de la tablette est nettoyée (numéros, titre de la partie)', $pgX['vue'] === 'tablette' && $pgX['partie'] === 0 && $pgX['parties'] === 0 && !preg_match('/[\[\]\x00-\x1F]/', $pgX['partie_titre']), json_encode($pgX));

echo "Le PDG et le back office\n";
[$c, $j] = http('pdg', 'connexion.php', ['realm' => 'admin', 'telephone' => '+32470000001', 'mot_de_passe' => 'pdg-secret']);
[$c, $j] = http('pdg', 'formateur.php');
ok('le PDG connecté : il parle au Formateur (son plafond du jour), sans prénom inventé', $c === 200 && ($j['moi']['profil'] ?? '') === 'pdg' && $j['refus'] === '' && $j['moi']['prenom'] === '', json_encode($j));
[$c, $j] = http('pdg', 'admin.php');
$b = $j['acces']['budget']['formateur'] ?? [];
ok('le back office montre les budgets du Formateur (personne, tablette, réseau), son modèle et la dépense du jour', $c === 200 && $b['personne'] === '1' && $b['tablette'] === '0.5' && $b['reseau'] === '5' && $b['modele'] === 'claude-sonnet-5-5'
    && is_numeric($b['depense']) && $b['depense'] > 0, json_encode($b));
[$c] = http('pdg', 'admin.php', ['op' => 'budget', 'formateur_personne' => '0.8', 'formateur_tablette' => '0.6', 'formateur_reseau' => '12']);
ok('… et les règle (0,80 € par personne, 0,60 € par tablette, 12 € pour le réseau)', $c === 200 && tr_formateur_reglage('formateur.budget_personne') === '0.8'
    && tr_formateur_reglage('formateur.budget_tablette') === '0.6' && tr_formateur_reglage('formateur.budget_reseau') === '12', "HTTP $c");
[$c] = http('fr', 'admin.php', ['op' => 'budget', 'formateur_personne' => '99']);
ok('… le franchisé, lui, ne les règle pas (403)', $c === 403 && tr_formateur_reglage('formateur.budget_personne') === '0.8', "HTTP $c");

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
