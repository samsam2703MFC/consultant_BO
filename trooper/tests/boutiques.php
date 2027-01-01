<?php
// ============================================================================
//  Trooper — le community manager des boutiques (04/12/2026, src/boutiques.php) : l'entrée de serveur à serveur que
//  le module Social appelle pour « Créer un post » d'une boutique. Jeton, client et boutique, humeur par la jauge du
//  community manager (magasin par magasin), propositions, conversation de la séance, budget du mois montré avec son
//  coefficient, voix et dictée. Sans réseau : SQLite, faux Claude, faux module Social, faux ElevenLabs, vraies pages.
//      php trooper/tests/boutiques.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = sys_get_temp_dir() . '/trooper-boutiques-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
$site = dirname(__DIR__) . '/public/trooper';
[$pc, $ps, $pso, $pel, $prg] = [18951, 18952, 18953, 18954, 18955];
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv("TROOPER_ANTHROPIC_URL=http://127.0.0.1:$pc");
putenv("TROOPER_SOCIAL_URL=http://127.0.0.1:$pso");
putenv('TROOPER_SOCIAL_JETON=jeton-social-test');
putenv("TROOPER_ELEVENLABS_URL=http://127.0.0.1:$pel");
putenv("FAUX_JOURNAL=$tmp/claude.jsonl");
putenv("FAUX_EL_JOURNAL=$tmp/el.jsonl");
putenv("FAUX_SOCIAL_ETAT=$tmp/social.json");
putenv("TROOPER_SIGNAGE_URL=http://127.0.0.1:$prg/signage");   // la régie des écrans, pour les films au trait (01/01/2027)
putenv("FAUSSE_REGIE_JOURNAL=$tmp/regie.jsonl");
putenv("FAUSSE_REGIE_ETAT=$tmp/regie.json");
putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
foreach (['ANTHROPIC_API_KEY', 'WSM_ANTHROPIC_API_KEY', 'GITHUB_TOKEN', 'ELEVENLABS_API_KEY'] as $e) putenv($e);
$log = fn($n) => [1 => ['file', "$tmp/$n.log", 'a'], 2 => ['file', "$tmp/$n.log", 'a']];
$procs = [
    proc_open([PHP_BINARY, '-S', "127.0.0.1:$pc", __DIR__ . '/faux_claude.php'], $log('claude'), $x1, null, null),
    proc_open([PHP_BINARY, '-S', "127.0.0.1:$ps", '-t', $site], $log('site'), $x2, $site, null),
    proc_open([PHP_BINARY, '-S', "127.0.0.1:$pso", __DIR__ . '/faux_social.php'], $log('social'), $x3, null, null),
    proc_open([PHP_BINARY, '-S', "127.0.0.1:$pel", __DIR__ . '/faux_elevenlabs.php'], $log('el'), $x4, null, null),
    proc_open([PHP_BINARY, '-S', "127.0.0.1:$prg", __DIR__ . '/fausse_regie.php'], $log('regie'), $x5, null, null),
];
register_shutdown_function(function () use ($procs, $tmp) { foreach ($procs as $p) proc_terminate($p); exec('rm -rf ' . escapeshellarg($tmp)); });
usleep(700000);
require dirname(__DIR__) . '/src/tout.php';
tr_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);
tr_reglage_ecrire('voix.elevenlabs_cle', 'el-test-cle-factice-123456', true);

/** L'entrée de serveur à serveur, comme le module Social l'appelle. Rend [code, json]. */
function btq(array $corps, ?string $jeton = 'jeton-social-test'): array {
    global $ps;
    $ch = curl_init("http://127.0.0.1:$ps/api/boutique.php");
    $h = ['Accept: application/json', 'Content-Type: application/json', 'X-Trooper: 1'];
    if ($jeton !== null) $h[] = 'X-Service-Token: ' . $jeton;
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => json_encode($corps), CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true) ?? $r];
}
$claude = fn(): array => is_file("$tmp/claude.jsonl") ? array_map(fn($l) => json_decode($l, true), file("$tmp/claude.jsonl", FILE_IGNORE_NEW_LINES)) : [];
$regie = fn(): array => is_file("$tmp/regie.jsonl") ? array_map(fn($l) => json_decode($l, true), file("$tmp/regie.jsonl", FILE_IGNORE_NEW_LINES)) : [];
$corbais = ['id' => '2', 'nom' => 'Berlo - Corbais', 'ville' => 'Corbais'];
$semaine = ['posts' => 0, 'quota' => 3, 'aTraiter' => 1, 'enRetard' => 0, 'note' => 4.6];
$j1 = date('Y-m-d', strtotime('+2 days')); $j2 = date('Y-m-d', strtotime('+5 days')); $j3 = date('Y-m-d', strtotime('+8 days'));
$contexte = ['regles' => ['heureMin' => '07:00', 'heureMax' => '20:00', 'delaiMinHeures' => 24, 'remiseMax' => 30, 'promoDureeMax' => 14, 'quotaSemaine' => 3],
    'modeles' => [['id' => 'fp-produit', 'nom' => 'Produit du jour', 'type' => 'Produit', 'produit' => 'choix', 'promo' => ['kind' => 'aucune'], 'libre' => 60, 'texte' => '{produit} : {prix} € chez L\'Atelier By {ville}.'],
        ['id' => 'fp-remise', 'nom' => 'Remise', 'type' => 'Produit', 'produit' => 'choix', 'promo' => ['kind' => 'remise', 'min' => 10, 'max' => 30], 'periode' => true]],
    'catalogue' => [['id' => 'p1', 'nom' => 'Brioche', 'prix' => '4,20', 'gamme' => 'Viennoiserie', 'photo' => true], ['id' => 'p9', 'nom' => 'Pain gris', 'prix' => '3,10', 'gamme' => 'Pains'],
        ['id' => 'p12', 'nom' => 'Bûche Praliné & Noisettes', 'prix' => '19,90', 'gamme' => 'Fêtes', 'photo' => true]],
    'prevus' => [['jour' => $j2, 'heure' => '10:00', 'qui' => 'réseau', 'titre' => 'Calendrier de l\'Avent']], 'recents' => [['jour' => date('Y-m-d', strtotime('-3 days')), 'titre' => 'Cougnou']]];

echo "La porte\n";
[$c] = btq(['op' => 'etat', 'client' => 'atelier-by', 'boutique' => $corbais], null);
ok('sans jeton de service : 401', $c === 401);
[$c] = btq(['op' => 'etat', 'client' => 'atelier-by', 'boutique' => $corbais], 'faux-jeton');
ok('un faux jeton : 401', $c === 401);
[$c, $j] = btq(['op' => 'etat', 'client' => 'Atelier By!', 'boutique' => $corbais]);
ok('un client mal écrit : 422', $c === 422 && str_contains((string) ($j['erreur'] ?? ''), 'client'), json_encode($j, JSON_UNESCAPED_UNICODE));
[$c] = btq(['op' => 'detruire', 'client' => 'atelier-by', 'boutique' => $corbais]);
ok('une opération inconnue : 422', $c === 422);

echo "L'humeur de la boutique\n";
[$c, $j] = btq(['op' => 'etat', 'client' => 'atelier-by', 'boutique' => $corbais, 'semaine' => $semaine]);
ok('Corbais : la jauge du community manager (0 post sur 3, 1 à traiter) le met en H4 « pas content »', $c === 200 && ($j['humeur']['n'] ?? 0) === 4 && ($j['humeur']['nom'] ?? '') === 'pas-content'
    && ($j['humeur']['mesure'] ?? false) === true, json_encode($j['humeur'] ?? $j, JSON_UNESCAPED_UNICODE));
ok('son portrait H4 (SVG du poste MET-26) et son ton', str_starts_with((string) ($j['portrait'] ?? ''), '<svg') || str_contains(substr((string) ($j['portrait'] ?? ''), 0, 300), '<svg')
    && str_contains((string) ($j['humeur']['ton'] ?? ''), 'Préoccupé'), substr((string) ($j['portrait'] ?? ''), 0, 80));
ok('sa phrase d\'accueil dit la semaine, dans le ton « on rattrape »', str_contains((string) ($j['phrase'] ?? ''), 'Zéro post sur 3 cette semaine à Corbais') && str_contains((string) $j['phrase'], 'On rattrape'), (string) ($j['phrase'] ?? ''));
ok('le budget du mois montré : 500 €, rien de dépensé, la voix ouverte', ($j['budget']['budget'] ?? 0) == 500 && ($j['budget']['depense'] ?? -1) == 0 && ($j['budget']['epuise'] ?? true) === false
    && !isset($j['budget']['coef']) && !isset($j['budget']['reel_budget']) && ($j['voix'] ?? false) === true, json_encode($j['budget'] ?? null));
[, $jh] = btq(['op' => 'etat', 'client' => 'atelier-by', 'boutique' => ['id' => '4', 'nom' => 'Halle', 'ville' => 'Halle'], 'semaine' => ['posts' => 3, 'quota' => 3]]);
ok('Halle (3 posts sur 3, rien à traiter) : H1, enthousiaste', ($jh['humeur']['n'] ?? 0) === 1 && str_contains((string) ($jh['phrase'] ?? ''), 'Belle semaine'), json_encode($jh['humeur'] ?? $jh, JSON_UNESCAPED_UNICODE));
[, $jp] = btq(['op' => 'etat', 'client' => 'atelier-by', 'boutique' => $corbais, 'semaine' => $semaine + ['programmes' => 2]]);
ok('les posts déjà programmés de la semaine, dits à part (le bilan ne compte que les publiés)', str_contains((string) ($jp['phrase'] ?? ''), 'Zéro post sur 3 cette semaine à Corbais (2 programmés)'), (string) ($jp['phrase'] ?? ''));
[, $ji] = btq(['op' => 'etat', 'client' => 'atelier-by', 'boutique' => ['id' => '99', 'nom' => 'Inconnue'], 'semaine' => []]);
ok('une boutique absente du bilan : neutre (H3), dit comme tel', ($ji['humeur']['n'] ?? 0) === 3 && ($ji['humeur']['mesure'] ?? true) === false);

echo "Ses propositions\n";
$avant = count($claude());
[$c, $j] = btq(['op' => 'proposer', 'client' => 'atelier-by', 'boutique' => $corbais, 'semaine' => $semaine, 'contexte' => $contexte,
    'demande' => ['genre' => 'proposer', 'jours' => [$j3, $j1, $j2], 'idee' => 'la bûche pour Noël', 'nouvelle' => true]]);
$q = $claude()[$avant]['body'] ?? [];
ok('trois jours demandés : trois propositions, une par jour, dans l\'ordre', $c === 200 && array_column($j['propositions'] ?? [], 'jour') === [$j1, $j2, $j3], json_encode($j, JSON_UNESCAPED_UNICODE));
ok('sa phrase suit son humeur (H4) ; humeur, portrait et budget rendus', str_starts_with((string) ($j['phrase'] ?? ''), 'Humeur H4') && ($j['humeur']['n'] ?? 0) === 4 && str_contains((string) ($j['portrait'] ?? ''), '<svg'));
ok('ses seuls outils pour Claude : proposer_posts et rendre_audit (ni mémoire, ni code, ni Facebook)', array_column($q['tools'] ?? [], 'name') === ['proposer_posts', 'rendre_audit'], implode(',', array_column($q['tools'] ?? [], 'name')));
$sysQ = (string) ($q['system'][0]['text'] ?? '');
ok('son prompt : le community manager de la boutique, sa fiche, ses règles ; rien du PDG ni du siège', str_contains($sysQ, 'COMMUNITY MANAGER (MET-26)') && str_contains($sysQ, 'Berlo - Corbais')
    && str_contains($sysQ, 'Fiche du poste « Community manager »') && !str_contains($sysQ, 'mémoire du PDG') && !str_contains($sysQ, 'Tes algorithmes'), mb_substr($sysQ, 0, 200));
$demande = json_encode($q['messages'] ?? [], JSON_UNESCAPED_UNICODE);
ok('la demande porte modèles, catalogue, déjà prévu, l\'idée, les jours et l\'humeur avec son ton', str_contains($demande, 'fp-remise — Remise') && str_contains($demande, 'p12 — Bûche Praliné')
    && str_contains($demande, "Calendrier de l'Avent") && str_contains($demande, 'la bûche pour Noël') && str_contains($demande, "($j1)") && str_contains($demande, 'Ton humeur : H4')
    && str_contains($demande, 'Préoccupé'), mb_substr($demande, 0, 300));
$conv = tr_un("SELECT * FROM ai_tro_conversations WHERE type = 'boutique' ORDER BY id DESC LIMIT 1");
ok('la conversation garde le client et la boutique (socle multi-clients), hors du PDG', ($conv['client'] ?? '') === 'atelier-by' && ($conv['boutique'] ?? '') === '2' && (int) ($conv['personne_id'] ?? -1) === 0
    && (int) ($j['conversation'] ?? 0) === (int) ($conv['id'] ?? -1));
ok('ses conversations ne comptent pas dans le plafond du jour du PDG', tr_budget_jour()['depense'] == 0.0 && tr_btq_depense('atelier-by', '2', date('Y-m-01')) > 0);

$avant = count($claude());
[$c, $j2r] = btq(['op' => 'proposer', 'client' => 'atelier-by', 'boutique' => $corbais, 'semaine' => $semaine,
    'demande' => ['genre' => 'message', 'message' => 'mets la bûche en premier', 'propositions' => $j['propositions']]]);
$q2 = $claude()[$avant]['body'] ?? [];
ok('le gérant lui parle : même conversation, il refait toutes les propositions', $c === 200 && count($j2r['propositions'] ?? []) === 3 && ($j2r['propositions'][0]['produit'] ?? '') === 'p12'
    && (int) $j2r['conversation'] === (int) $j['conversation'], json_encode($j2r, JSON_UNESCAPED_UNICODE));
$roles = array_column($q2['messages'] ?? [], 'role');
ok('pas deux messages « user » de suite : sa demande suit les résultats d\'outil du tour d\'avant', !str_contains(implode(',', $roles), 'user,user') && count(array_filter($roles, fn($r) => $r === 'user')) === 2, implode(',', $roles));
[$c, $j3r] = btq(['op' => 'proposer', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => ['genre' => 'autre', 'jour' => $j2, 'propositions' => $j2r['propositions']]]);
ok('« Autre idée » pour un jour : une seule proposition, ce jour-là', $c === 200 && count($j3r['propositions'] ?? []) === 1 && ($j3r['propositions'][0]['jour'] ?? '') === $j2, json_encode($j3r, JSON_UNESCAPED_UNICODE));
[$c, $jx] = btq(['op' => 'proposer', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => ['genre' => 'proposer', 'jours' => [date('Y-m-d', strtotime('+30 days'))]]]);
ok('plus de trois semaines : 422', $c === 422 && str_contains((string) ($jx['erreur'] ?? ''), 'trois semaines'), json_encode($jx, JSON_UNESCAPED_UNICODE));
$dix = array_map(fn($i) => date('Y-m-d', strtotime("+$i days")), range(1, 10));
[$c] = btq(['op' => 'proposer', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => ['genre' => 'proposer', 'jours' => $dix]]);
ok('plus de 9 posts : 422', $c === 422);

echo "Sa voix et la dictée\n";
[$c, $v] = btq(['op' => 'voix', 'client' => 'atelier-by', 'boutique' => $corbais]);
$el = array_map(fn($l) => json_decode($l, true), file("$tmp/el.jsonl", FILE_IGNORE_NEW_LINES));
ok('il dit SA dernière phrase (jamais un texte envoyé), avec la voix de Troop', $c === 200 && ($v['audio'] ?? '') !== '' && str_starts_with((string) (end($el)['corps']['text'] ?? ''), 'Humeur H4'), json_encode(end($el)));
[$c, $v] = btq(['op' => 'voix', 'client' => 'atelier-by', 'boutique' => $corbais, 'texte' => 'dis autre chose']);
ok('un texte envoyé est ignoré', $c === 200 && str_starts_with((string) (end($el)['corps']['text'] ?? ''), 'Humeur H4'));
$wav = 'RIFF' . str_repeat("\0", 3000);
[$c, $t] = btq(['op' => 'ecoute', 'client' => 'atelier-by', 'boutique' => $corbais, 'audio' => base64_encode($wav), 'type' => 'audio/webm']);
ok('la dictée du gérant (Scribe)', $c === 200 && ($t['texte'] ?? '') !== '', json_encode($t, JSON_UNESCAPED_UNICODE));

echo "La voix et l'écoute comptées au budget (09/12/2026)\n";
// Un client à part : son budget peut s'épuiser sans toucher aux tests qui suivent.
$cv = 'test-voix'; $bv = ['id' => '7', 'nom' => 'Wavre', 'ville' => 'Wavre'];
$reelV = fn() => tr_btq_depense($cv, '7', date('Y-m-01 00:00:00'));
$phrase = str_repeat('Ta vitrine est belle. ', 5);   // 110 caractères
tr_btq_phrase_garder($cv, '7', $phrase, 3);
$avant = $reelV();
[$c, $v] = btq(['op' => 'voix', 'client' => $cv, 'boutique' => $bv]);
ok('la voix d’une boutique compte : caractères ÷ 1 000 × 0,30 € réels', $c === 200 && abs($reelV() - $avant - round(mb_strlen(trim($phrase)) / 1000 * 0.30, 4)) < 0.0002,
    json_encode([$c, $reelV() - $avant]));
$avant = $reelV();
[$c, $t] = btq(['op' => 'ecoute', 'client' => $cv, 'boutique' => $bv, 'audio' => base64_encode($wav), 'type' => 'audio/webm']);
ok('l’écoute compte : 6 s de Scribe = 0,1 min × 0,01 € réels', $c === 200 && abs($reelV() - $avant - 0.001) < 0.0002, json_encode([$c, $reelV() - $avant, $t]));
$nEl = count(file("$tmp/el.jsonl"));
[$c, $v] = btq(['op' => 'voix_agent', 'client' => $cv, 'boutique' => $bv, 'texte' => 'Votre panier baisse.', 'humeur' => 5]);
$el = array_map(fn($l) => json_decode($l, true), file("$tmp/el.jsonl", FILE_IGNORE_NEW_LINES));
ok('voix_agent dit le texte du dashboard, et crie à l’humeur 5', $c === 200 && ($v['audio'] ?? '') !== '' && (end($el)['corps']['text'] ?? '') === 'Votre panier baisse.'
    && (end($el)['corps']['voice_settings'] ?? null) == (TR_EL_MODES['crie'] + ['use_speaker_boost' => true]) && isset($v['budget']['depense']), json_encode([$c, end($el)]));
[$c] = btq(['op' => 'voix_agent', 'client' => $cv, 'boutique' => $bv, 'texte' => '  ']);
ok('voix_agent sans texte : 422', $c === 422);
[$c, $b] = btq(['op' => 'budget', 'client' => $cv, 'boutique' => $bv, 'detail' => true]);
$d = $b['budget']['detail'] ?? [];
ok('le détail dit la voix à part, montrée (× 5), et la somme reste la dépense', ($d['voix'] ?? 0) > 0
    && abs(($d['questions'] ?? 0) + ($d['textes'] ?? 0) + ($d['pub'] ?? 0) + ($d['voix'] ?? 0) - ($b['budget']['depense'] ?? -1)) < 0.03, json_encode($b));
tr_reglage_ecrire("boutique.budget_mois.$cv", '0.01');
$nEl = count(file("$tmp/el.jsonl")); $nStt = count(file("$tmp/el.jsonl.stt"));
[$c1, $r1] = btq(['op' => 'voix', 'client' => $cv, 'boutique' => $bv]);
[$c2] = btq(['op' => 'voix_agent', 'client' => $cv, 'boutique' => $bv, 'texte' => 'Encore ?']);
[$c3] = btq(['op' => 'ecoute', 'client' => $cv, 'boutique' => $bv, 'audio' => base64_encode($wav), 'type' => 'audio/webm']);
ok('budget épuisé : voix, voix_agent et écoute refusées (402 budget), sans appel à ElevenLabs', $c1 === 402 && $c2 === 402 && $c3 === 402 && ($r1['type'] ?? '') === 'budget'
    && count(file("$tmp/el.jsonl")) === $nEl && count(file("$tmp/el.jsonl.stt")) === $nStt, json_encode([$c1, $c2, $c3, $r1]));
ok('les prix se règlent par client, en euros réels', tr_btq_prix($cv) === ['voix' => 0.30, 'ecoute' => 0.01]);

echo "L'audit Google (audit_google, rendre_audit)\n";
$faits = ['langue' => 'nl', 'releve' => ['le' => '2026-12-01 08:00', 'ancien' => false],
    'fiche' => ['ecarts' => [['gravite' => 3, 'quoi' => 'Horaires des fêtes absents', 'detail' => 'Le 24 et le 31.', 'qui' => 'vous']]],
    'classement' => [['theme' => 'cougnous', 'nom' => 'Cougnous', 'requete' => 'koekebrood Halle', 'rang' => 9, 'total' => 20, 'avant' => 12, 'devant' => ['A', 'B', 'C']]],
    'avis' => ['note' => 4.4, 'n' => 60, 'cible' => 4.6, 'aRepondre' => 1, 'reseau' => 1],
    'actions' => [['genre' => 'post', 'theme' => 'cougnous', 'nom' => 'Cougnous', 'requete' => 'koekebrood Halle', 'produits' => [['nom' => 'Koekebrood', 'prix' => '9,50']]]]];
$avant = count($claude());
[$c, $a] = btq(['op' => 'audit_google', 'client' => 'atelier-by', 'boutique' => $corbais, 'faits' => $faits]);
$req = $claude()[$avant]['body'] ?? [];
ok('audit : ses phrases et le texte Google de chaque idée, rendus tels quels', $c === 200 && str_starts_with($a['phrase'] ?? '', 'Humeur H')
    && ($a['fiche'] ?? '') !== '' && ($a['actions'][0] ?? null) === ['theme' => 'cougnous', 'google' => 'Texte Google pour cougnous'], json_encode($a, JSON_UNESCAPED_UNICODE));
ok('audit : la demande porte les faits et l’outil rendre_audit (dans la conversation de la boutique)', str_contains(json_encode($req, JSON_UNESCAPED_UNICODE), 'koekebrood Halle')
    && in_array('rendre_audit', array_column($req['tools'] ?? [], 'name'), true) && ($a['conversation'] ?? 0) > 0);
[$c, $v] = btq(['op' => 'voix', 'client' => 'atelier-by', 'boutique' => $corbais]);
$el = array_map(fn($l) => json_decode($l, true), file("$tmp/el.jsonl", FILE_IGNORE_NEW_LINES));   // relu : la liste de la ligne 129 est figée
ok('audit : sa phrase est celle qu’il dit ensuite', $c === 200 && str_contains((string) (end($el)['corps']['text'] ?? ''), 'ton audit'));
$f2 = $faits; $f2['marqueur'] = 'MARQUEUR_CHIFFRE_INCONNU';
[$c, $a] = btq(['op' => 'audit_google', 'client' => 'atelier-by', 'boutique' => $corbais, 'faits' => $f2]);
ok('audit : un chiffre hors faits dans sa phrase → phrase neutre, rendue', $c === 200 && !str_contains((string) ($a['phrase'] ?? ''), '37') && ($a['phrase'] ?? '') === 'Ton audit Google est prêt.', json_encode($a, JSON_UNESCAPED_UNICODE));
[$c, $v] = btq(['op' => 'voix', 'client' => 'atelier-by', 'boutique' => $corbais]);
$el = array_map(fn($l) => json_decode($l, true), file("$tmp/el.jsonl", FILE_IGNORE_NEW_LINES));
ok('audit : « Écouter » ne dit pas le chiffre refusé', $c === 200 && !str_contains((string) (end($el)['corps']['text'] ?? ''), '37') && str_contains((string) (end($el)['corps']['text'] ?? ''), 'audit Google est prêt'), json_encode(end($el)));
$f3 = $faits; $f3['marqueur'] = 'MARQUEUR_GOOGLE_LONG';
$f3['actions'][] = ['genre' => 'post', 'theme' => 'galettes', 'nom' => 'Galettes', 'requete' => 'galette Halle', 'produits' => []];
[$c, $a] = btq(['op' => 'audit_google', 'client' => 'atelier-by', 'boutique' => $corbais, 'faits' => $f3]);
$th = array_column($a['actions'] ?? [], 'theme');
ok('audit : un texte Google de plus de 750 caractères → l\'action tombe (jamais coupée)', $c === 200 && !in_array('cougnous', $th, true) && in_array('galettes', $th, true), json_encode($th));
[$c] = btq(['op' => 'audit_google', 'client' => 'atelier-by', 'boutique' => $corbais, 'faits' => ['langue' => 'fr']]);
ok('audit sans fiche, classement ni avis : 422', $c === 422);

echo "Le budget du mois (montré, coefficient)\n";
$b = tr_btq_budget('atelier-by', '2', true);
ok('montré = coût réel × 5 ; 500 montrés, le réel au plus 100 €', abs($b['depense'] - round($b['reel_depense'] * 5, 2)) < 0.06 && $b['budget'] == 500.0 && $b['reel_budget'] == 100.0 && $b['coef'] == 5.0, json_encode($b));
tr_reglage_ecrire('boutique.budget_mois', '0.02');
$avant = count($claude());
[$c, $j] = btq(['op' => 'proposer', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => ['genre' => 'proposer', 'jours' => [$j1]]]);
ok('budget épuisé : 402, en mots, sans appel à Claude', $c === 402 && str_contains((string) ($j['erreur'] ?? ''), 'budget du mois') && count($claude()) === $avant, json_encode($j, JSON_UNESCAPED_UNICODE));
$avant = count($claude());
[$c, $j] = btq(['op' => 'audit_google', 'client' => 'atelier-by', 'boutique' => $corbais, 'faits' => $faits]);
ok('audit, budget épuisé : 402, sans appel à Claude', $c === 402 && str_contains((string) ($j['erreur'] ?? ''), 'budget du mois') && count($claude()) === $avant);
[, $j] = btq(['op' => 'etat', 'client' => 'atelier-by', 'boutique' => $corbais, 'semaine' => $semaine]);
ok('l\'écran le voit : jauge pleine, phrase « épuisé »', ($j['budget']['epuise'] ?? false) === true && ($j['budget']['pct'] ?? 0) === 100 && str_contains((string) $j['phrase'], 'épuisé'));
ok('les autres boutiques gardent le leur (compté par boutique)', tr_btq_budget('atelier-by', '4')['depense'] == 0.0);
tr_reglage_ecrire('boutique.budget_mois.autre-client', '300');
ok('un réglage par client possible (socle multi-clients)', tr_btq_reglages('autre-client')['affiche'] == 300.0 && tr_btq_reglages('atelier-by')['affiche'] == 0.02);
tr_reglage_ecrire('boutique.budget_mois', null);
ok('les phrases gardées (btq.*) ne vont pas à la page des réglages', !array_filter(array_keys(tr_reglages_publics()), fn($k) => str_starts_with((string) $k, 'btq.')));
$liste = tr_btq_budgets_du_mois();
ok('le back office voit chaque boutique du mois, coût réel et montré', count($liste) >= 1 && ($liste[0]['boutique'] ?? '') === '2' && isset($liste[0]['reel_depense'], $liste[0]['coef']), json_encode($liste));

// En production, l'ancien défaut (100 montrés, coefficient 2) a pu être enregistré depuis le back office : il passe à 500 / 5
// à la mise à jour du schéma ; un montant choisi à la main reste.
tr_reglage_ecrire('schema.version', '9'); tr_reglage_ecrire('boutique.budget_mois', '100'); tr_reglage_ecrire('boutique.coef', '2');
tr_schema_a_jour(tr_pdo());
$rg = tr_btq_reglages('atelier-by');
tr_reglage_ecrire('schema.version', '9'); tr_reglage_ecrire('boutique.budget_mois', '150'); tr_reglage_ecrire('boutique.coef', '2');
tr_schema_a_jour(tr_pdo());
$rg2 = tr_btq_reglages('atelier-by');
tr_reglage_ecrire('boutique.budget_mois', null); tr_reglage_ecrire('boutique.coef', null);
ok('mise à jour : l\'ancien défaut enregistré passe à 500 / 5, un montant choisi reste', $rg['affiche'] == 500.0 && $rg['coef'] == 5.0 && $rg2['affiche'] == 150.0 && $rg2['coef'] == 2.0, json_encode([$rg, $rg2]));

echo "La pub des posts, en euros payés à Meta (12/12/2026 : son budget à part), et la rédaction de « Avec Trooper »\n";
$halle = ['id' => '7', 'nom' => 'Halle', 'ville' => 'Halle'];
[$c, $pb] = btq(['op' => 'pub_budgets', 'client' => 'atelier-by', 'boutique' => $halle, 'jours_max' => 7]);
$o = array_column($pb['options'] ?? [], null, 'n');
ok('montant par jour × durée : 1 à 5 € × 3, 5, 7 jours, en euros payés à Meta (montré = réel = le total)', $c === 200 && count($o) === 16
    && ($o[1]['montre'] ?? -1) == 0 && ($o[30005]['montre'] ?? 0) == 15.0 && ($o[30005]['reel'] ?? 0) == 15.0 && ($o[30005]['jours'] ?? 0) === 5
    && ($o[30005]['par_jour'] ?? 0) == 3.0 && ($o[30005]['rayon'] ?? 0) === 8 && ($o[50007]['montre'] ?? 0) == 35.0 && ($o[10003]['nom'] ?? '') === '1 € × 3 jours'
    && max(array_column($pb['options'], 'par_jour')) == 5.0, json_encode($pb, JSON_UNESCAPED_UNICODE));
ok('le conseil du réseau (3 € × 5 jours) et la grille pour l\'écran : montants, durées, mois (200 €)', ($pb['conseil'] ?? 0) === 30005
    && ($pb['grille']['montants'] ?? []) == [1, 2, 3, 4, 5] && ($pb['grille']['durees'] ?? []) == [3, 5, 7] && ($pb['grille']['mois']['plafond'] ?? 0) == 200.0
    && ($pb['grille']['mois']['reste'] ?? 0) == 200.0 && ($pb['grille']['jours_max'] ?? 0) === 7, json_encode($pb['grille'] ?? null, JSON_UNESCAPED_UNICODE));
[$c, $pbj] = btq(['op' => 'pub_budgets', 'client' => 'atelier-by', 'boutique' => $halle, 'jours_max' => 4]);
[$c2, $pbk] = btq(['op' => 'pub_budgets', 'client' => 'atelier-by', 'boutique' => $halle, 'jours_max' => 2]);
ok('les durées suivent la fin de la promotion ; si aucune ne tient, la durée qui reste', $c === 200 && array_unique(array_column(array_slice($pbj['options'], 1), 'jours')) == [3]
    && ($pbj['conseil'] ?? 0) === 30003 && $c2 === 200 && array_unique(array_column(array_slice($pbk['options'], 1), 'jours')) == [2], json_encode([$pbj['conseil'] ?? null, $pbk['options'] ?? null]));
$avant = tr_btq_budget('atelier-by', '7')['depense'];
[$c, $e1] = btq(['op' => 'pub_engager', 'client' => 'atelier-by', 'boutique' => $halle, 'ref' => 'post-tr-1', 'montre' => 15, 'n' => 30005, 'libelle' => 'Pub · Bûche Chocolat']);
ok('la pub engagée compte au budget pub du mois, en euros réels, pas au budget IA', $c === 200 && ($e1['reel'] ?? 0) == 15.0 && ($e1['pub']['engage'] ?? 0) == 15.0
    && ($e1['pub']['reste'] ?? 0) == 185.0 && ($e1['pub']['posts'] ?? 0) === 1 && abs(($e1['budget']['depense'] ?? -1) - $avant) < 0.01, json_encode($e1, JSON_UNESCAPED_UNICODE));
[$c, $e2] = btq(['op' => 'pub_engager', 'client' => 'atelier-by', 'boutique' => $halle, 'ref' => 'post-tr-1', 'montre' => 15, 'n' => 30005]);
ok('la même référence ne se paie pas deux fois', $c === 200 && !empty($e2['deja']) && ($e2['pub']['engage'] ?? 0) == 15.0);
[$c, $e5] = btq(['op' => 'pub_engager', 'client' => 'atelier-by', 'boutique' => $halle, 'ref' => 'post-tr-5', 'montre' => 18, 'n' => 60003]);
ok('au-delà de 5 € par jour (le plafond du réseau) : 422, en mots, rien n\'est engagé', $c === 422 && str_contains((string) ($e5['erreur'] ?? ''), '5 € par jour')
    && tr_btq_pub_mois('atelier-by', '7')['engage'] == 15.0, json_encode($e5, JSON_UNESCAPED_UNICODE));
[$c, $e3] = btq(['op' => 'pub_engager', 'client' => 'atelier-by', 'boutique' => $halle, 'ref' => 'post-tr-2', 'montre' => 186]);
ok('au-delà de ce qui reste du mois (185 €) : 402, en mots', $c === 402 && str_contains((string) ($e3['erreur'] ?? ''), 'budget pub du mois'), json_encode($e3, JSON_UNESCAPED_UNICODE));
[$c, $cs] = btq(['op' => 'conso', 'client' => 'atelier-by', 'boutique' => $halle, 'ref' => 'tr-textes-1', 'modele' => 'claude-opus-5-5', 'usage' => ['input_tokens' => 4000, 'output_tokens' => 1500]]);
$apres = (float) ($cs['budget']['depense'] ?? 0);
btq(['op' => 'conso', 'client' => 'atelier-by', 'boutique' => $halle, 'ref' => 'tr-textes-1', 'modele' => 'claude-opus-5-5', 'usage' => ['input_tokens' => 4000, 'output_tokens' => 1500]]);
ok('les textes de « Avec Trooper » comptent au budget IA (au prix de Troop, une fois par appel)', $c === 200 && $apres > $avant && abs(tr_btq_budget('atelier-by', '7')['depense'] - $apres) < 0.01, json_encode($cs));
[$c, $l] = btq(['op' => 'pub_liberer', 'client' => 'atelier-by', 'boutique' => $halle, 'ref' => 'post-tr-1']);
ok('une pub qui ne part pas revient au budget pub du mois', $c === 200 && !empty($l['rendu']) && ($l['pub']['engage'] ?? -1) == 0.0 && ($l['pub']['rendu'] ?? 0) == 15.0
    && abs(($l['budget']['depense'] ?? 0) - $apres) < 0.02, json_encode($l));
// Une pub d'avant le 12/12/2026 (genre `pub`, au coefficient) reste au budget IA, et se rend comme avant.
tr_q("INSERT INTO ai_tro_btq_depenses (client, boutique, nom, ref, genre, libelle, reel, statut, cree, maj) VALUES ('atelier-by', '7', 'Halle', 'post-ancien', 'pub', '', 3, 'engage', ?, ?)", [tr_maintenant(), tr_maintenant()]);
$avecAncienne = tr_btq_budget('atelier-by', '7')['depense'];
[$c, $l2] = btq(['op' => 'pub_liberer', 'client' => 'atelier-by', 'boutique' => $halle, 'ref' => 'post-ancien']);
ok('une pub d\'avant (au budget IA) y compte encore, et se rend', abs($avecAncienne - $apres - 15) < 0.02 && $c === 200 && !empty($l2['rendu']) && abs(($l2['budget']['depense'] ?? 0) - $apres) < 0.02, json_encode([$avecAncienne, $apres, $l2]));
$bo = array_values(array_filter(tr_btq_pub_du_mois(), fn($x) => $x['boutique'] === '7'))[0] ?? [];
ok('le back office voit la pub du mois de la boutique : engagé, reste, rendu', ($bo['nom'] ?? '') === 'Halle' && ($bo['plafond'] ?? 0) == 200.0 && ($bo['rendu'] ?? 0) == 15.0, json_encode($bo));
[, $e4] = btq(['op' => 'pub_engager', 'client' => 'atelier-by', 'boutique' => $halle, 'ref' => 'post-tr-3', 'montre' => 190]);
[$c, $pb3] = btq(['op' => 'pub_budgets', 'client' => 'atelier-by', 'boutique' => $halle, 'jours_max' => 7]);
ok('il reste 10 € : seules les options qui tiennent (jusqu\'à 10 €), le conseil : la plus grosse option dans ses bornes (2 € × 5 jours)', $c === 200 && max(array_column($pb3['options'], 'montre')) <= 10.0
    && count($pb3['options']) > 1 && ($pb3['conseil'] ?? 0) === 20005, json_encode([$e4, $pb3['conseil'] ?? null, array_column($pb3['options'], 'montre')], JSON_UNESCAPED_UNICODE));
tr_reglage_ecrire('pub.jour_max', '2'); tr_reglage_ecrire('pub.montants', '0.5, 1, 2, 3');
[$c, $pb4] = btq(['op' => 'pub_budgets', 'client' => 'atelier-by', 'boutique' => $halle, 'jours_max' => 7]);
tr_reglage_ecrire('pub.mois_max', '0');
[$c5, $pb5] = btq(['op' => 'pub_budgets', 'client' => 'atelier-by', 'boutique' => $halle, 'jours_max' => 7]);
[$c6, $e6] = btq(['op' => 'pub_engager', 'client' => 'atelier-by', 'boutique' => $halle, 'ref' => 'post-tr-6', 'montre' => 3]);
foreach (['jour_max', 'montants', 'mois_max'] as $k) tr_reglage_ecrire("pub.$k", null);
ok('les réglages du réseau : un montant sous 1 € ou au-dessus du plafond par jour n\'est pas proposé ; 0 par mois ferme la pub', $c === 200 && ($pb4['grille']['montants'] ?? []) == [1, 2]
    && $c5 === 200 && count($pb5['options'] ?? []) === 1 && ($pb5['conseil'] ?? 0) === 1 && $c6 === 402, json_encode([$pb4['grille'] ?? null, $e6], JSON_UNESCAPED_UNICODE));
[$c, $bud] = btq(['op' => 'budget', 'client' => 'atelier-by', 'boutique' => $halle]);
ok('le budget se lit seul, montré (jamais le coefficient)', $c === 200 && isset($bud['budget']['depense']) && !isset($bud['budget']['coef']) && !isset($bud['budget']['reel_depense']));
// Les questions posées aux agents dans le dashboard du magasin (l'Assistant IA, 05/12/2026) : le même budget, et le détail par usage.
$wavre = ['id' => '9', 'nom' => 'Wavre', 'ville' => 'Wavre'];
[$c, $q1] = btq(['op' => 'conso', 'client' => 'atelier-by', 'boutique' => $wavre, 'ref' => 'assistant:731', 'modele' => 'claude-opus-5-5', 'usage' => ['input_tokens' => 20000, 'output_tokens' => 2000], 'libelle' => 'Assistant IA · Acheteur']);
btq(['op' => 'conso', 'client' => 'atelier-by', 'boutique' => $wavre, 'ref' => 'assistant:731', 'modele' => 'claude-opus-5-5', 'usage' => ['input_tokens' => 20000, 'output_tokens' => 2000]]);
btq(['op' => 'conso', 'client' => 'atelier-by', 'boutique' => $wavre, 'ref' => 'tr-textes-9', 'modele' => 'claude-opus-5-5', 'usage' => ['input_tokens' => 4000, 'output_tokens' => 1500]]);
btq(['op' => 'pub_engager', 'client' => 'atelier-by', 'boutique' => $wavre, 'ref' => 'post-w-1', 'montre' => 20, 'n' => 40005]);
[$c2, $bd] = btq(['op' => 'budget', 'client' => 'atelier-by', 'boutique' => $wavre, 'detail' => true]);
$dt = $bd['budget']['detail'] ?? [];
ok('une question aux agents compte dans le budget de la boutique, une fois par référence', $c === 200 && ($q1['budget']['depense'] ?? 0) > 0
    && abs(($dt['questions'] ?? 0) - ($q1['budget']['depense'] ?? -1)) < 0.02, json_encode([$q1, $bd], JSON_UNESCAPED_UNICODE));
ok('le détail par usage, montré : questions, textes (la pub payée à Meta n\'y est plus) ; leur somme est la dépense', $c2 === 200 && ($dt['questions'] ?? 0) > 0 && ($dt['textes'] ?? 0) > 0 && ($dt['pub'] ?? -1) == 0.0
    && abs(array_sum($dt) - ($bd['budget']['depense'] ?? -1)) < 0.05 && !isset($bd['budget']['coef']) && !isset($bd['budget']['reel_depense']), json_encode($bd, JSON_UNESCAPED_UNICODE));
[, $bs] = btq(['op' => 'budget', 'client' => 'atelier-by', 'boutique' => $wavre]);
ok('sans le demander, pas de détail (le module Social garde sa réponse)', !isset($bs['budget']['detail']));

echo "Les affiches de la boutique (10/12/2026)\n";
$journalAvant = count($claude());
[$c, $af] = btq(['op' => 'affiche', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => 'Fais-moi une affiche A1 pour les bûches', 'format' => 'A1']);
ok('une affiche A1 : composée, vérifiée, rendue', $c === 200 && ($af['id'] ?? 0) > 0 && ($af['format'] ?? '') === 'a1' && ($af['titre'] ?? '') === 'Bûches de Noël — Corbais'
    && str_contains((string) ($af['phrase'] ?? ''), 'vitrine'), json_encode($af, JSON_UNESCAPED_UNICODE));
ok('trois formats A, le même dessin : A4, A3, A1 et leurs tailles', array_keys((array) ($af['formats'] ?? [])) === ['a4', 'a3', 'a1'] && ($af['formats']['a1']['taille'] ?? '') === '594 × 841 mm'
    && ($af['apercu'] ?? []) === ['l' => 620, 'h' => 877], json_encode($af['formats'] ?? null));
$appels = array_slice($claude(), $journalAvant);
$outilsVus = array_column($appels[0]['body']['tools'] ?? [], 'name');
ok('ses cinq outils, et seulement eux', $outilsVus === TR_BTQA_OUTILS, json_encode($outilsVus));
$refus = '';
foreach ($appels as $a) foreach ($a['body']['messages'] as $m) if ($m['role'] === 'user') foreach ((array) $m['content'] as $b) if (($b['type'] ?? '') === 'tool_result' && str_contains(json_encode($b['content'], JSON_UNESCAPED_UNICODE), 'ne t\'est pas ouvert')) $refus = 'oui';
ok('un outil hors de son rôle (préparer un post), appelé quand même : refusé par le serveur', $refus === 'oui');
ok('le prompt : le community manager de CETTE boutique, viewBox A', str_contains((string) ($appels[0]['body']['system'][0]['text'] ?? ''), "faiseur d'AFFICHES de la boutique « Berlo - Corbais » à Corbais")
    && str_contains((string) ($appels[0]['body']['system'][0]['text'] ?? ''), '0 0 1240 1754'));
$cv = tr_un('SELECT type, client, boutique FROM ai_tro_conversations WHERE id = ?', [(int) ($af['conversation'] ?? 0)]);
ok('sa conversation : type btq_affiche, client et boutique', ($cv['type'] ?? '') === 'btq_affiche' && ($cv['client'] ?? '') === 'atelier-by' && ($cv['boutique'] ?? '') === '2');
[$c, $fp] = btq(['op' => 'affiche_fichier', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $af['id'] ?? 0, 'f' => 'pdf', 'format' => 'a1']);
$pdf1 = base64_decode((string) ($fp['octets'] ?? ''));
$mediaBox = function (string $pdf): string {   // la taille de la page, dans un flux compressé du PDF (rsvg-convert)
    preg_match_all('#stream\r?\n(.*?)endstream#s', $pdf, $mm);
    foreach (array_merge([$pdf], array_map(fn($x) => (string) @gzuncompress($x), $mm[1])) as $t) if (preg_match('#/MediaBox\s*\[\s*([^\]]+?)\s*\]#', $t, $m)) return $m[1];
    return '';
};
ok('le PDF A1 : un PDF, à la page de 594 × 841 mm', $c === 200 && str_starts_with($pdf1, '%PDF') && ($fp['type'] ?? '') === 'application/pdf' && str_ends_with((string) ($fp['nom'] ?? ''), '-A1.pdf')
    && str_starts_with($mediaBox($pdf1), '0 0 1683.77'), (string) ($fp['nom'] ?? '') . ' ' . $mediaBox($pdf1));
[, $fp4] = btq(['op' => 'affiche_fichier', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $af['id'] ?? 0, 'f' => 'pdf', 'format' => 'a4']);
$pdf4 = base64_decode((string) ($fp4['octets'] ?? ''));
ok('le PDF A4 de la même affiche (595 × 842 pt)', str_starts_with($pdf4, '%PDF') && $mediaBox($pdf4) === '0 0 595.275591 841.889764', $mediaBox($pdf4));
[$c, $fpn] = btq(['op' => 'affiche_fichier', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $af['id'] ?? 0, 'f' => 'png']);
$png = base64_decode((string) ($fpn['octets'] ?? ''));
ok('l\'aperçu PNG, 620 × 877', $c === 200 && ($i = @getimagesizefromstring($png)) && $i[0] === 620 && $i[1] === 877);
[$c] = btq(['op' => 'affiche_fichier', 'client' => 'atelier-by', 'boutique' => ['id' => '7', 'nom' => 'Wavre'], 'id' => $af['id'] ?? 0, 'f' => 'pdf', 'format' => 'a1']);
ok('une autre boutique ne l\'ouvre pas : 404', $c === 404);
[$c] = btq(['op' => 'affiche_fichier', 'client' => 'autre-client', 'boutique' => $corbais, 'id' => $af['id'] ?? 0, 'f' => 'pdf', 'format' => 'a1']);
ok('un autre client non plus : 404', $c === 404);
$qa = tr_inserer('ai_tro_questions', ['texte' => 'affiche du PDG', 'statut' => 'fini', 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
tr_outil_executer('preparer_affiche', (object) ['visuel' => str_replace('BÛCHES', 'PDG', (string) file_get_contents(tr_donnees() . '/' . json_decode((string) tr_val('SELECT params FROM ai_tro_actions WHERE id = ?', [$af['id'] ?? 0]), true)['fichier'] . '.svg')), 'titre' => 'PDG'], ['question_id' => $qa]);
$idPdg = (int) tr_val("SELECT MAX(id) FROM ai_tro_actions WHERE genre = 'affiche'");
[$c] = btq(['op' => 'affiche_fichier', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $idPdg, 'f' => 'pdf', 'format' => 'a4']);
ok('une affiche du PDG ne sort pas par l\'entrée des boutiques : 404', $idPdg > (int) ($af['id'] ?? 0) && $c === 404);
[$c, $j] = btq(['op' => 'affiche', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => 'x', 'format' => 'a0']);
ok('un format hors A4, A3, A1 : 422', $c === 422 && str_contains((string) ($j['erreur'] ?? ''), 'format'));
[$c] = btq(['op' => 'affiche', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => '   ', 'format' => 'a4']);
ok('sans demande : 422', $c === 422);
$avant = count($claude());
[$c, $af2] = btq(['op' => 'affiche', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => 'Mets la bûche framboise', 'format' => 'a4']);
$der = array_slice($claude(), $avant);
ok('une retouche : la même conversation, la demande d\'avant gardée', $c === 200 && ($af2['conversation'] ?? 0) === ($af['conversation'] ?? -1)
    && str_contains(json_encode($der[0]['body']['messages'] ?? [], JSON_UNESCAPED_UNICODE), 'pour les bûches'), json_encode($af2, JSON_UNESCAPED_UNICODE));
[$c, $af3] = btq(['op' => 'affiche', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => 'Une affiche MARQUEUR_POLICE', 'format' => 'a3', 'nouvelle' => true]);
$der = array_slice($claude(), $avant);
ok('une affiche hors design system revient à Troop avec la raison, puis passe', $c === 200 && ($af3['titre'] ?? '') === 'Bûches corrigées' && ($af3['conversation'] ?? 0) !== ($af['conversation'] ?? 0)
    && str_contains(json_encode(end($der)['body']['messages'] ?? [], JSON_UNESCAPED_UNICODE), 'police hors design system : Comic Sans MS'), json_encode($af3, JSON_UNESCAPED_UNICODE));
[, $bd] = btq(['op' => 'budget', 'client' => 'atelier-by', 'boutique' => $corbais, 'detail' => true]);
ok('les affiches comptent au budget du mois de la boutique, sous « affiches »', ($bd['budget']['detail']['affiches'] ?? 0) > 0
    && abs(array_sum($bd['budget']['detail']) - ($bd['budget']['depense'] ?? -1)) < 0.05, json_encode($bd, JSON_UNESCAPED_UNICODE));
$auj = date('Y-m-d 00:00:00');
$btqSeul = 0.0;
foreach (tr_tous("SELECT m.modele, m.conso FROM ai_tro_messages m JOIN ai_tro_conversations c ON c.id = m.conversation_id AND c.type IN ('boutique', 'btq_affiche')
        WHERE m.role = 'assistant' AND m.conso IS NOT NULL AND m.cree >= ?", [$auj]) as $r) $btqSeul += tr_cout_conso((string) $r['modele'], (array) json_decode((string) $r['conso'], true));
ok('et pas dans le plafond du PDG', tr_btq_depense_conversations('atelier-by', '2', $auj, 'btq_affiche') > 0
    && abs(tr_depense_troop($auj) - tr_depense_troop($auj, false, true) - $btqSeul) < 1e-6, json_encode([tr_depense_troop($auj), tr_depense_troop($auj, false, true), $btqSeul]));
echo "« En faire un post » : l'affiche déclinée en 4:5 (10/12/2026)\n";
$depAvant = (float) (btq(['op' => 'budget', 'client' => 'atelier-by', 'boutique' => $corbais, 'detail' => true])[1]['budget']['detail']['affiches'] ?? 0);
$avant = count($claude());
[$c, $po] = btq(['op' => 'affiche_post', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $af['id'] ?? 0, 'langues' => ['fr']]);
$der = array_slice($claude(), $avant);
ok('le post de l\'affiche : composé, trois textes en français', $c === 200 && ($po['id'] ?? 0) > 0 && ($po['affiche'] ?? 0) === ($af['id'] ?? -1) && ($po['deja'] ?? true) === false
    && count($po['textes'] ?? []) === 3 && ($po['textes'][0] ?? []) === ['fr' => 'Nos bûches sont là 🎄'] && ($po['apercu'] ?? []) === ['l' => 540, 'h' => 675], json_encode($po, JSON_UNESCAPED_UNICODE));
$outilsVus = array_column($der[0]['body']['tools'] ?? [], 'name');
ok('ses cinq outils (rendre_post, pas rendre_affiche)', $outilsVus === TR_BTQA_POST_OUTILS, json_encode($outilsVus));
$refus = '';
foreach ($der as $a) foreach ($a['body']['messages'] as $m) if ($m['role'] === 'user') foreach ((array) $m['content'] as $b) if (($b['type'] ?? '') === 'tool_result' && str_contains(json_encode($b['content'], JSON_UNESCAPED_UNICODE), 'ne t\'est pas ouvert')) $refus = 'oui';
ok('un outil hors de son rôle : refusé par le serveur', $refus === 'oui');
$sys0 = (string) ($der[0]['body']['system'][0]['text'] ?? '');
$msg0 = json_encode($der[0]['body']['messages'][0] ?? [], JSON_UNESCAPED_UNICODE);
ok('le prompt : 4:5, l\'affiche recopiée, les langues', str_contains($sys0, '0 0 1080 1350') && str_contains($sys0, 'Berlo - Corbais') && str_contains($msg0, 'BÛCHES')
    && str_contains($msg0, 'Langues de la Page : fr'));
$cv = tr_un('SELECT type, close, boutique FROM ai_tro_conversations WHERE id = ?', [(int) ($po['conversation'] ?? 0)]);
ok('sa conversation : btq_affiche, fermée dès sa naissance (une retouche ne la reprend pas)', ($cv['type'] ?? '') === 'btq_affiche' && (int) ($cv['close'] ?? 0) === 1 && ($cv['boutique'] ?? '') === '2');
[$c, $fpp] = btq(['op' => 'affiche_fichier', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $po['id'] ?? 0, 'f' => 'post']);
$i = @getimagesizefromstring(base64_decode((string) ($fpp['octets'] ?? '')));
ok('son PNG : 1080 × 1350', $c === 200 && $i && $i[0] === 1080 && $i[1] === 1350 && ($fpp['type'] ?? '') === 'image/png', json_encode([$c, $i]));
[$c] = btq(['op' => 'affiche_fichier', 'client' => 'atelier-by', 'boutique' => ['id' => '7', 'nom' => 'Wavre'], 'id' => $po['id'] ?? 0, 'f' => 'post']);
[$c2] = btq(['op' => 'affiche_fichier', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $af['id'] ?? 0, 'f' => 'post']);
ok('le post d\'une autre boutique, ou une affiche prise pour un post : 404', $c === 404 && $c2 === 404);
$avant = count($claude());
[$c, $po2] = btq(['op' => 'affiche_post', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $af['id'] ?? 0, 'langues' => ['fr']]);
ok('redemandé : le même post, sans appel à Claude', $c === 200 && ($po2['id'] ?? 0) === ($po['id'] ?? -1) && ($po2['deja'] ?? false) === true && count($claude()) === $avant);
[$c] = btq(['op' => 'affiche_post', 'client' => 'atelier-by', 'boutique' => ['id' => '7', 'nom' => 'Wavre'], 'id' => $af['id'] ?? 0]);
[$c2] = btq(['op' => 'affiche_post', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $idPdg]);
ok('l\'affiche d\'une autre boutique, ou celle du PDG : 404', $c === 404 && $c2 === 404);
[$c, $pn] = btq(['op' => 'affiche_post', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $af2['id'] ?? 0, 'langues' => ['fr', 'nl']]);
ok('une Page bilingue : le néerlandais et le français dans chaque texte', $c === 200 && ($pn['langues'] ?? []) === ['nl', 'fr']
    && ($pn['textes'][0]['nl'] ?? '') === 'Onze kerststammen zijn er 🎄' && ($pn['textes'][2]['fr'] ?? '') !== '', json_encode($pn, JSON_UNESCAPED_UNICODE));
tr_q('UPDATE ai_tro_actions SET titre = ? WHERE id = ?', ['MARQUEUR_LIEN', (int) ($af3['id'] ?? 0)]);
$p3 = (array) json_decode((string) tr_val('SELECT params FROM ai_tro_actions WHERE id = ?', [(int) ($af3['id'] ?? 0)]), true);
$p3['titre'] = 'Bûches MARQUEUR_LIEN';
tr_q('UPDATE ai_tro_actions SET params = ? WHERE id = ?', [json_encode($p3, JSON_UNESCAPED_UNICODE), (int) ($af3['id'] ?? 0)]);
$avant = count($claude());
[$c, $pl] = btq(['op' => 'affiche_post', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $af3['id'] ?? 0]);
$der = array_slice($claude(), $avant);
ok('un texte avec un lien revient à Troop avec la raison, puis passe', $c === 200 && !str_contains(json_encode($pl['textes'] ?? [], JSON_UNESCAPED_UNICODE), 'http')
    && str_contains(json_encode(end($der)['body']['messages'] ?? [], JSON_UNESCAPED_UNICODE), 'ni lien'), json_encode($pl, JSON_UNESCAPED_UNICODE));
[, $bd] = btq(['op' => 'budget', 'client' => 'atelier-by', 'boutique' => $corbais, 'detail' => true]);
ok('les posts d\'affiche comptent au budget, sous « affiches »', ($bd['budget']['detail']['affiches'] ?? 0) > $depAvant, json_encode([$depAvant, $bd['budget']['detail'] ?? null]));
ok('les textes contrôlés comme au Marketing', (function () {
    foreach ([[[['fr' => 'a'], ['fr' => 'b']], 'trois'], [[['fr' => 'a'], ['fr' => '@moi'], ['fr' => 'c']], 'ni lien'], [[['fr' => 'a'], ['fr' => '#noel'], ['fr' => 'c']], 'ni lien'],
              [[['fr' => 'a'], ['fr' => str_repeat('x', 701)], ['fr' => 'c']], '700'], [[['fr' => 'a'], ['fr' => 'b'], ['fr' => 'c']], 'néerlandais', ['fr', 'nl']]] as $cas) {
        try { tr_btqa_textes($cas[0], $cas[2] ?? ['fr']); return false; } catch (InvalidArgumentException $e) { if (!str_contains($e->getMessage(), $cas[1])) return false; }
    }
    return tr_btqa_textes([['fr' => 'a', 'nl' => 'x'], ['fr' => 'b'], ['fr' => 'c']], ['fr']) === [['fr' => 'a'], ['fr' => 'b'], ['fr' => 'c']];
})());

echo "Le message d'un magasin, écrit dans le cadre (16/12/2026)\n";
$faitsG = ['produits' => [['id' => 'g1', 'nom' => 'Galette Frangipane', 'prix' => '24,90']],
    'promotions' => [['id' => '85', 'nom' => 'Pré Commande Galette des Rois', 'libelle' => '−5,00 € : 19,90 € au lieu de 24,90 €', 'quand' => 'du 01/11 au 20/12/2026, tous les jours de 6 h à 18 h']],
    'magasin' => ['adresse' => 'Rue de la Station 1, Corbais', 'heures' => 'lundi au samedi 6 h – 18 h']];
$msgG = 'Fais un post sur la galette des rois : la promotion de précommande, et les dégustations en magasin tout le mois de décembre.';
$avant = count($claude());
[$c, $an] = btq(['op' => 'annonce', 'client' => 'atelier-by', 'boutique' => $corbais, 'langues' => ['fr'], 'message' => $msgG, 'faits' => $faitsG]);
$der = array_slice($claude(), $avant);
ok('relu : la promotion ok, les dégustations à choisir, pas encore de texte', $c === 200 && ($an['complet'] ?? true) === false && ($an['textes'] ?? null) === []
    && ($an['affirmations'][0]['statut'] ?? '') === 'ok' && ($an['affirmations'][1]['statut'] ?? '') === 'choisir' && count($an['affirmations'][1]['options'] ?? []) === 3
    && ($an['affirmations'][1]['cle'] ?? '') === 'a2', json_encode($an, JSON_UNESCAPED_UNICODE));
ok('son seul outil : rendre_annonce ; les faits et le message dans la demande', array_column($der[0]['body']['tools'] ?? [], 'name') === ['rendre_annonce']
    && str_contains(json_encode($der[0]['body']['messages'][0] ?? [], JSON_UNESCAPED_UNICODE), 'Pré Commande Galette des Rois')
    && str_contains((string) ($der[0]['body']['system'][0]['text'] ?? ''), 'VOUVOIE'));
$cv = tr_un('SELECT type, close FROM ai_tro_conversations WHERE id = ?', [(int) ($an['conversation'] ?? 0)]);
ok('sa conversation : type boutique (au budget du mois), fermée', ($cv['type'] ?? '') === 'boutique' && (int) ($cv['close'] ?? 0) === 1);
[$c, $an2] = btq(['op' => 'annonce', 'client' => 'atelier-by', 'boutique' => $corbais, 'langues' => ['nl', 'fr'], 'message' => $msgG, 'faits' => $faitsG,
    'choix' => ['a2' => 'Chaque samedi et dimanche de décembre']]);
ok('avec le choix : le texte en néerlandais et en français, les dégustations « chez nous »', $c === 200 && ($an2['complet'] ?? false) === true
    && str_contains($an2['textes']['fr'] ?? '', 'chez nous') && str_contains($an2['textes']['nl'] ?? '', '19,90') && ($an2['affirmations'][1]['statut'] ?? '') === 'magasin'
    && ($an2['promotion'] ?? '') === '85' && ($an2['produit'] ?? '') === 'g1', json_encode($an2, JSON_UNESCAPED_UNICODE));
$avant = count($claude());
[$c, $an3] = btq(['op' => 'annonce', 'client' => 'atelier-by', 'boutique' => $corbais, 'langues' => ['fr'], 'message' => $msgG . ' MARQUEUR_PRIX', 'faits' => $faitsG,
    'choix' => ['a2' => 'Chaque samedi et dimanche de décembre']]);
$der = array_slice($claude(), $avant);
ok('un « −30 % » hors des faits : refusé, la raison repart à Troop, puis le bon texte', $c === 200 && !str_contains($an3['textes']['fr'] ?? '', '30')
    && str_contains(json_encode(end($der)['body']['messages'] ?? [], JSON_UNESCAPED_UNICODE), "n'est pas dans les faits"), json_encode($an3, JSON_UNESCAPED_UNICODE));
[$c, $an4] = btq(['op' => 'annonce', 'client' => 'atelier-by', 'boutique' => $corbais, 'langues' => ['fr'], 'message' => $msgG, 'faits' => $faitsG,
    'choix' => ['a2' => 'Chaque samedi et dimanche de décembre'], 'corriger' => ['textes' => ['fr' => 'VENEZ VITE !!!'], 'ecarts' => [['regle' => 'voix-cri', 'libelle' => 'Pas de cri', 'constat' => 'en capitales', 'correction' => 'en minuscules']]]]);
ok('les écarts de la charte : le texte réécrit', $c === 200 && str_starts_with($an4['textes']['fr'] ?? '', 'RÉÉCRIT'), json_encode($an4, JSON_UNESCAPED_UNICODE));
// Les mots du gérant (17/12/2026, Sam : « si le message donne une date ou un jour, il faut la garder », « et garder aussi
// l'action dégustation, disponible, tout ces nuances sont très importantes » ; maquette panel/docs/maquettes/cm-message-visuel/date-gardee).
ok('le prompt : l\'action, le jour, la date et l\'heure du gérant gardés tels quels, dans l\'image et dans chaque texte',
    str_contains(tr_btqn_systeme('atelier-by', 'Corbais', '', ['fr']), 'LES MOTS DU GÉRANT')
    && str_contains(tr_btqn_systeme('atelier-by', 'Corbais', '', ['fr']), '« le vendredi » ne devient pas « dès vendredi »'));
$avant = count($claude());
[$c, $an5] = btq(['op' => 'annonce', 'client' => 'atelier-by', 'boutique' => $corbais, 'langues' => ['fr'], 'message' => $msgG, 'faits' => $faitsG,
    'choix' => ['a2' => 'Chaque samedi et dimanche de décembre'], 'corriger' => ['textes' => ['fr' => 'Nos galettes sont là.'], 'ecarts' => [['regle' => 'mots-du-gerant',
    'libelle' => 'Les mots du gérant', 'constat' => 'il manque « dégustation » dans le titre de l\'image', 'correction' => 'garder « dégustation » tel quel']]]]);
$dm = json_encode(($tous = $claude())[array_key_last($tous)]['body']['messages'] ?? [], JSON_UNESCAPED_UNICODE);
ok('les mots du gérant qui manquent : la réécriture le dit sous son propre titre, sans parler de la charte', $c === 200
    && str_contains($dm, 'Des mots du gérant manquent') && !str_contains($dm, 'La charte du réseau a relu') && str_contains($dm, 'il manque « dégustation »')
    && str_starts_with($an5['textes']['fr'] ?? '', 'RÉÉCRIT'), $dm);
// Le texte du gérant, corrigé en trois versions (17/12/2026, Sam : « un input texte … avec une correction automatique et un
// choix éventuel des 3 versions » ; maquette panel/docs/maquettes/cm-message-texte-libre).
$txtG = 'venez gouter nos buches de noel ce vendredi, dégustation toute la journé chez nous !!';
$avant = count($claude());
[$c, $tx] = btq(['op' => 'annonce_texte', 'client' => 'atelier-by', 'boutique' => $corbais, 'langues' => ['nl', 'fr'], 'texte' => $txtG, 'faits' => $faitsG,
    'nuances' => ['dégustation', 'vendredi']]);
$der = array_slice($claude(), $avant);
ok('annonce_texte : trois versions, corrige · court · chaleureux, en néerlandais et en français', $c === 200
    && array_column($tx['versions'] ?? [], 'cle') === ['corrige', 'court', 'chaleureux'] && isset($tx['versions'][0]['textes']['nl'], $tx['versions'][2]['textes']['fr']),
    json_encode($tx, JSON_UNESCAPED_UNICODE));
ok('les corrections : celles du texte du gérant seulement (une correction inventée est écartée)', ($tx['corrections'] ?? null) === [['avant' => 'gouter', 'apres' => 'goûter'], ['avant' => 'buches', 'apres' => 'bûches']],
    json_encode($tx['corrections'] ?? null, JSON_UNESCAPED_UNICODE));
ok('son seul outil : rendre_textes ; les mots du gérant et le texte dans la demande', array_column($der[0]['body']['tools'] ?? [], 'name') === ['rendre_textes']
    && str_contains((string) ($der[0]['body']['system'][0]['text'] ?? ''), '« dégustation », « vendredi »')
    && str_contains(json_encode($der[0]['body']['messages'][0] ?? [], JSON_UNESCAPED_UNICODE), 'gouter nos buches'));
$cv = tr_un('SELECT type, close FROM ai_tro_conversations WHERE id = ?', [(int) ($tx['conversation'] ?? 0)]);
ok('sa conversation : type boutique (au budget du mois), fermée', ($cv['type'] ?? '') === 'boutique' && (int) ($cv['close'] ?? 0) === 1);
$avant = count($claude());
[$c, $tx2] = btq(['op' => 'annonce_texte', 'client' => 'atelier-by', 'boutique' => $corbais, 'langues' => ['fr'], 'texte' => $txtG . ' MARQUEUR_PRIX', 'faits' => $faitsG]);
$der = array_slice($claude(), $avant);
ok('un « −30 % » hors des faits dans une version : refusé, la raison repart à Troop, puis la bonne', $c === 200 && !str_contains(json_encode($tx2['versions'] ?? [], JSON_UNESCAPED_UNICODE), '30')
    && str_contains(json_encode(end($der)['body']['messages'] ?? [], JSON_UNESCAPED_UNICODE), "n'est pas dans les faits"), json_encode($tx2, JSON_UNESCAPED_UNICODE));
[$c] = btq(['op' => 'annonce_texte', 'client' => 'atelier-by', 'boutique' => $corbais, 'langues' => ['fr'], 'texte' => str_repeat('x', 501), 'faits' => $faitsG]);
ok('un texte de plus de 500 caractères : 422', $c === 422);
[$c] = btq(['op' => 'annonce_texte', 'client' => 'atelier-by', 'boutique' => $corbais, 'langues' => ['fr'], 'texte' => '  ', 'faits' => $faitsG]);
ok('sans texte : 422', $c === 422);
ok('la vérification des versions, sans Claude', (function () use ($faitsG) {
    $bon = ['corrige' => ['fr' => 'Venez le vendredi.'], 'court' => ['fr' => 'Vendredi.'], 'chaleureux' => ['fr' => 'On vous attend vendredi, de 6 h à 18 h.']];
    $cas = [[['court' => ['fr' => 'Bûche à 9,90 €']], 'pas dans les faits'], [['court' => ['fr' => 'Venez à 15 h.']], 'ni dans le texte du gérant'],
        [['court' => ['fr' => 'www.atelierby.be']], 'ni lien'], [['chaleureux' => ['fr' => '@nous']], 'ni lien'], [['court' => ['fr' => str_repeat('x', 501)]], '500'],
        [['court' => []], 'il manque le français']];
    foreach ($cas as [$change, $attendu]) {
        try { tr_btqn_textes_valider(['versions' => array_merge($bon, $change)], $faitsG, 'venez le vendredi', ['fr']); return "passé : $attendu"; }
        catch (InvalidArgumentException $e) { if (!str_contains($e->getMessage(), $attendu)) return $e->getMessage() . " ≠ $attendu"; }
    }
    try { tr_btqn_textes_valider(['versions' => $bon], $faitsG, 'venez le vendredi', ['nl', 'fr']); return 'passé : néerlandais'; }
    catch (InvalidArgumentException $e) { if (!str_contains($e->getMessage(), 'néerlandais')) return $e->getMessage(); }
    return count(tr_btqn_textes_valider(['versions' => $bon], $faitsG, 'venez le vendredi', ['fr'])['versions']) === 3;
})() === true);
[$c] = btq(['op' => 'annonce', 'client' => 'atelier-by', 'boutique' => $corbais, 'langues' => ['fr'], 'message' => '', 'faits' => $faitsG]);
ok('sans message : 422', $c === 422);
ok('la vérification du serveur, sans Claude', (function () use ($faitsG, $msgG) {
    $bon = ['phrase' => 'ok', 'affirmations' => [['dit' => 'promo', 'statut' => 'ok', 'source' => 'TF Buddy']], 'titre' => 'La galette', 'textes' => ['fr' => 'Précommandez avant le 20 décembre : 19,90 €.']];
    $cas = [[['textes' => ['fr' => 'Galette à 9,90 € !']], 'pas dans les faits'], [['textes' => ['fr' => 'Venez à 15 h.']], 'ni dans le message'],
        [['textes' => ['fr' => 'Voir www.atelierby.be']], 'ni lien'], [['textes' => ['fr' => 'Bon #galette']], 'ni lien'], [['produit' => 'zz'], 'produit'],
        [['promotion' => '99'], 'promotion'], [['titre' => str_repeat('x', 61)], 'titre'], [['textes' => ['fr' => str_repeat('x', 701)]], '700'],
        [['affirmations' => [['dit' => 'x', 'statut' => 'peut-être', 'source' => '']]], 'statut'],
        [['affirmations' => [['dit' => 'x', 'statut' => 'choisir', 'source' => '', 'options' => ['à 15 h', 'non']]]], 'ni dans le message']];
    foreach ($cas as [$change, $attendu]) {
        try { tr_btqn_valider(array_merge($bon, $change), $faitsG, $msgG, ['fr']); return "passé : $attendu"; }
        catch (InvalidArgumentException $e) { if (!str_contains($e->getMessage(), $attendu)) return $e->getMessage() . " ≠ $attendu"; }
    }
    $a = tr_btqn_valider($bon + ['produit' => 'g1'], $faitsG, $msgG . ' à 11 h', ['fr']);
    $b = tr_btqn_valider(array_merge($bon, ['textes' => ['fr' => 'Dégustation chez nous à 11 h, samedi.']]), $faitsG, $msgG . ' à 11 h', ['fr']);
    return $a['complet'] && $a['produit'] === 'g1' && $b['textes']['fr'] !== '' ? true : 'faux';
})() === true);

echo "Le message d'une campagne, cadre du post (voie 4, 16/12/2026)\n";
$faitsC = $faitsG + ['campagnes' => [['nom' => 'Galette 2027', 'quand' => 'en cours jusqu’au 20/12',
    'dire' => 'Précommandez avant le 20/12 : −5 €. Dégustation en boutique le week-end à 11 h.', 'eviter' => 'Pas de −10 % ; pas « fait maison ».']]];
ok('les faits donnés à Troop portent ce qu\'il faut dire et ce qu\'il ne faut pas dire', str_contains(tr_btqn_faits_texte($faitsC), "ce qu'il faut dire : « Précommandez")
    && str_contains(tr_btqn_faits_texte($faitsC), "ce qu'il ne faut pas dire : « Pas de −10 %"));
ok('le prompt dit que le message de la campagne est le cadre, et que ce qu\'il ne faut pas dire est hors', str_contains(tr_btqn_systeme('atelier-by', 'Corbais', '', ['fr']), 'LE MESSAGE D\'UNE CAMPAGNE')
    && str_contains(tr_btqn_systeme('atelier-by', 'Corbais', '', ['fr']), 'statut hors, tu ne l\'écris pas'));
ok('ce qu\'il faut dire ouvre ses nombres ; ce qu\'il ne faut pas dire n\'en ouvre aucun', (function () use ($faitsC) {
    $bon = ['phrase' => 'ok', 'affirmations' => [['dit' => 'précommande', 'statut' => 'ok', 'source' => 'Campagne « Galette 2027 » : ce qu\'il faut dire']], 'titre' => 'La galette'];
    $a = tr_btqn_valider($bon + ['textes' => ['fr' => 'Précommandez avant le 20/12 : −5 €. Dégustation le week-end à 11 h.']], $faitsC, 'fais un post sur la galette', ['fr']);
    try { tr_btqn_valider($bon + ['textes' => ['fr' => 'Galette à −10 % !']], $faitsC, 'fais un post sur la galette', ['fr']); return 'passé : −10 %'; }
    catch (InvalidArgumentException $e) { if (!str_contains($e->getMessage(), 'pas dans les faits')) return $e->getMessage(); }
    return $a['complet'] ? true : 'incomplet';
})() === true);

echo "Les promotions de TF Buddy reliées à une campagne (16/12/2026)\n";
$faitsP = $faitsG + ['campagnes' => [['nom' => 'Galette 2027', 'quand' => 'en cours', 'promotions' => [
    ['nom' => 'Pré Commande Galette des Rois', 'detail' => '−5 €, automatique en caisse, tous les jours 6 h–18 h, du 01/11/2026 au 20/12/2026, tout le réseau'],
    ['nom' => 'Galette Frangipane', 'detail' => '1 pour un prix fixe, avec un bon, sans dates, à Corbais, Gosselies, Halle, Sombreffe']]]]];
ok('les faits donnés à Troop portent les promotions reliées, nom et résumé', str_contains(tr_btqn_faits_texte($faitsP), 'promotion de TF Buddy reliée : « Pré Commande Galette des Rois » — −5 €, automatique en caisse')
    && str_contains(tr_btqn_faits_texte($faitsP), '« Galette Frangipane » — 1 pour un prix fixe, avec un bon'));
ok('le prompt dit de citer la promotion avec ses conditions, et hors de ses boutiques de ne pas l\'écrire',
    str_contains(tr_btqn_systeme('atelier-by', 'Corbais', '', ['fr']), 'LES PROMOTIONS RELIÉES À UNE CAMPAGNE')
    && str_contains(tr_btqn_systeme('atelier-by', 'Corbais', '', ['fr']), 'elle ne vaut pas ici : statut hors'));
ok('les nombres d\'une promotion reliée sont des faits ; un autre montant non', (function () use ($faitsP) {
    $bon = ['phrase' => 'ok', 'affirmations' => [['dit' => 'précommande', 'statut' => 'ok', 'source' => 'Campagne « Galette 2027 » : promotion « Pré Commande Galette des Rois »']], 'titre' => 'La galette'];
    $a = tr_btqn_valider($bon + ['textes' => ['fr' => 'Précommandez votre galette : −5 € en caisse, de 6 h à 18 h, jusqu’au 20/12.']], $faitsP, 'fais un post sur la galette', ['fr']);
    try { tr_btqn_valider($bon + ['textes' => ['fr' => 'Galette à −7 € !']], $faitsP, 'fais un post sur la galette', ['fr']); return 'passé : −7 €'; }
    catch (InvalidArgumentException $e) { if (!str_contains($e->getMessage(), 'pas dans les faits')) return $e->getMessage(); }
    return $a['complet'] ? true : 'incomplet';
})() === true);

tr_reglage_ecrire('boutique.budget_mois.atelier-by', '0.01');
$avant = count($claude());
[$c, $j] = btq(['op' => 'affiche', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => 'encore une', 'format' => 'a4']);
ok('budget épuisé : 402, sans appel à Claude', $c === 402 && ($j['type'] ?? '') === 'budget' && count($claude()) === $avant, json_encode($j, JSON_UNESCAPED_UNICODE));
[$c, $j] = btq(['op' => 'affiche_post', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $af['id'] ?? 0, 'langues' => ['nl']]);
[$c2, $j2] = btq(['op' => 'affiche_post', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $af['id'] ?? 0, 'langues' => ['fr']]);
ok('budget épuisé : un nouveau post d\'affiche 402 ; celui déjà fait revient', $c === 402 && ($j['type'] ?? '') === 'budget' && $c2 === 200 && ($j2['deja'] ?? false) === true
    && count($claude()) === $avant, json_encode([$j, $c2]));
tr_reglage_ecrire('boutique.budget_mois.atelier-by', '');

echo "Les films au trait de la boutique (01/01/2027, lot 2)\n";
// Ce que le gérant peut choisir, avant toute demande : les dessins de la régie, les couleurs de la charte, le décor fermé.
$avant = count($claude());
[$c, $ch] = btq(['op' => 'film_choix', 'client' => 'atelier-by', 'boutique' => $corbais]);
$hexs = array_column((array) ($ch['couleurs'] ?? []), 'hex');
ok('les choix du gérant : les dessins que la régie sert, les couleurs de la charte, sans appel à Claude',
    $c === 200 && count((array) ($ch['traits'] ?? [])) === 3 && ($ch['traits'][1]['nom'] ?? '') === 'Couronne des rois'
    && ($ch['regie'] ?? false) === true && count($claude()) === $avant, json_encode($ch['traits'] ?? $ch, JSON_UNESCAPED_UNICODE));
ok('ni noir ni fond clair dans les couleurs proposées : un trait doit se voir sur le fond crème',
    !in_array('#000000', $hexs, true) && !in_array('#FBF8F2', $hexs, true) && !in_array('#FFFFFF', $hexs, true) && !in_array('#F5EFE4', $hexs, true)
    && in_array('#8D1D2C', $hexs, true) && ($ch['couleur_defaut'] ?? '') === '#8D1D2C', implode(' ', $hexs));
ok('le décor IA est dit fermé, avec sa raison (lot 4) : le dashboard ne l\'invente pas',
    ($ch['decor']['ouvert'] ?? true) === false && str_contains((string) ($ch['decor']['raison'] ?? ''), 'fond crème'), json_encode($ch['decor'] ?? null));
ok('les bornes du magasin sont dites, jamais réglées par lui', ($ch['scenes_max'] ?? 0) === 3 && ($ch['duree_max'] ?? 0) == 12
    && ($ch['largeur'] ?? 0) === 1080 && ($ch['hauteur'] ?? 0) === 1920, json_encode([$ch['scenes_max'] ?? null, $ch['duree_max'] ?? null]));

// Le film lui-même : le gérant choisit son dessin et sa couleur, Troop compose, la régie rend.
$avantR = count($regie());
[$c, $f] = btq(['op' => 'film', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => 'un film pour la galette des rois',
    'produit' => ['nom' => 'Galette frangipane', 'prix' => '24,90', 'gamme' => 'Épiphanie'], 'trait' => 'assets/crown.png', 'couleur' => '#6E4A2B', 'nouvelle' => true]);
ok('le film est rendu : titre, phrase, durée, 1080 × 1920 et sa version légère', $c === 200 && ($f['titre'] ?? '') === 'Galette des rois — Corbais'
    && str_contains((string) ($f['phrase'] ?? ''), 'story') && ($f['duree'] ?? 0) == 7.5 && ($f['largeur'] ?? 0) === 1080 && ($f['hauteur'] ?? 0) === 1920
    && ($f['leger'] ?? false) === true && ($f['id'] ?? 0) > 0, json_encode($f, JSON_UNESCAPED_UNICODE));
$demande = '';
foreach ($claude() as $a) foreach ((array) ($a['body']['messages'] ?? []) as $m) foreach ((array) $m['content'] as $b)
    if (($b['type'] ?? '') === 'text' && str_contains((string) $b['text'], 'Le gérant demande')) $demande = (string) $b['text'];
ok('la demande porte les choix du gérant : son produit et son prix, son dessin, sa couleur', str_contains($demande, '« Galette frangipane » — 24,90 € (gamme Épiphanie)')
    && str_contains($demande, 'assets/crown.png') && str_contains($demande, '#6E4A2B'), $demande);
$env = [];
foreach ($regie() as $r) if (($r['quoi'] ?? '') === 'film') $env = $r;
ok('la régie reçoit les scènes AU PORTRAIT (p et boxP posés) et le nom du film', ($env['nom'] ?? '') === 'Galette des rois — Corbais'
    && isset($env['scenes'][0]['layers'][0]['p']['x']) && isset($env['scenes'][0]['layers'][1]['boxP']['x']), json_encode($env['scenes'][0]['layers'][0] ?? null));
ok('Troop a regardé son film avant de le faire rendre (essayer_film → aperçus de la régie)',
    count(array_filter($regie(), fn($r) => ($r['quoi'] ?? '') === 'apercus')) >= 1);
$sysF = ''; $outilsF = [];
foreach ($claude() as $a) {
    $t = (string) ($a['body']['system'][0]['text'] ?? '');
    if (!str_contains($t, 'faiseur de FILMS AU TRAIT')) continue;
    $sysF = $t;
    $outilsF = array_column((array) ($a['body']['tools'] ?? []), 'name');
}
ok('ses seuls outils : modele_film, essayer_film, rendre_film (ni affiche, ni post, ni publication)',
    $outilsF === ['modele_film', 'essayer_film', 'rendre_film'], implode(', ', $outilsF));
ok('son prompt : le community manager de CETTE boutique, pas de noir, le produit jamais redessiné, rien n\'est publié',
    str_contains($sysF, 'COMMUNITY MANAGER (MET-26)') && str_contains($sysF, 'Berlo - Corbais') && str_contains($sysF, 'JAMAIS de noir')
    && str_contains($sysF, "n'est JAMAIS redessiné") && str_contains($sysF, 'Tu ne publies rien')
    && !str_contains($sysF, 'mémoire du PDG') && !str_contains($sysF, 'Tes algorithmes'), mb_substr($sysF, 0, 200));
ok('un outil hors de ses droits est refusé même appelé (preparer_post_facebook, $ctx[permis])',
    (bool) count(array_filter($claude(), function ($a) {
        foreach ((array) ($a['body']['messages'] ?? []) as $m) foreach ((array) $m['content'] as $b)
            if (($b['type'] ?? '') === 'tool_result' && str_contains(json_encode($b, JSON_UNESCAPED_UNICODE), 'ne t\u2019est pas ouvert') || str_contains(json_encode($b, JSON_UNESCAPED_UNICODE), "ne t'est pas ouvert")) return true;
        return false;
    })));
$conv = tr_un('SELECT * FROM ai_tro_conversations WHERE type = ? ORDER BY id DESC LIMIT 1', ['btq_film']);
ok('sa conversation est du type btq_film, au client et à la boutique, hors du PDG',
    $conv && (string) $conv['client'] === 'atelier-by' && (string) $conv['boutique'] === '2' && (int) $conv['personne_id'] === 0, json_encode($conv ? [$conv['type'], $conv['client'], $conv['boutique']] : null));

// Les fichiers : à la boutique qui l'a demandé, et à elle seule.
[$c, $fi] = btq(['op' => 'film_fichier', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $f['id'] ?? 0, 'f' => 'mp4']);
ok('le MP4 revient à la boutique qui l\'a demandé, nommé d\'après le titre', $c === 200 && ($fi['type'] ?? '') === 'video/mp4'
    && str_starts_with((string) ($fi['nom'] ?? ''), 'Galette-des-rois') && str_contains(base64_decode((string) ($fi['octets'] ?? '')), 'ftyp'), json_encode([$c, $fi['nom'] ?? null, $fi['type'] ?? null]));
[$c, $fl] = btq(['op' => 'film_fichier', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $f['id'] ?? 0, 'f' => 'leger']);
ok('la version légère pour Facebook a son propre fichier', $c === 200 && str_contains((string) ($fl['nom'] ?? ''), '-facebook.mp4'), (string) ($fl['nom'] ?? ''));
[$c, $fa] = btq(['op' => 'film_fichier', 'client' => 'atelier-by', 'boutique' => $corbais, 'id' => $f['id'] ?? 0, 'f' => 'apercu']);
ok('l\'image du film aussi (JPEG)', $c === 200 && ($fa['type'] ?? '') === 'image/jpeg' && str_starts_with(base64_decode((string) ($fa['octets'] ?? '')), "\xFF\xD8"));
[$c, $j] = btq(['op' => 'film_fichier', 'client' => 'atelier-by', 'boutique' => ['id' => '4', 'nom' => 'Halle'], 'id' => $f['id'] ?? 0, 'f' => 'mp4']);
ok('une autre boutique ne le voit pas : 404', $c === 404, json_encode($j));
[$c] = btq(['op' => 'film_fichier', 'client' => 'autre-client', 'boutique' => $corbais, 'id' => $f['id'] ?? 0, 'f' => 'mp4']);
ok('un autre client non plus : 404', $c === 404);
$adr = (array) json_decode((string) tr_un('SELECT params FROM ai_tro_actions WHERE genre = ? ORDER BY id DESC LIMIT 1', ['film_boutique'])['params'], true);
ok('l\'action garde les trois adresses, remontées sur le préfixe public de la régie (/signage)',
    str_starts_with((string) ($adr['url'] ?? ''), '/signage/stories/') && str_ends_with((string) ($adr['url_leger'] ?? ''), '-leger.mp4')
    && str_ends_with((string) ($adr['apercu'] ?? ''), '.jpg') && ($adr['client'] ?? '') === 'atelier-by' && ($adr['boutique'] ?? '') === '2', json_encode($adr['url'] ?? null));

// Les règles de la marque sont vérifiées ICI, avant la régie : un film refusé repart à Troop avec la raison.
$avantR = count(array_filter($regie(), fn($r) => ($r['quoi'] ?? '') === 'film'));
[$c, $f2] = btq(['op' => 'film', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => 'MARQUEUR_NOIR un film de la galette', 'nouvelle' => true]);
$refus = '';
foreach ($claude() as $a) foreach ((array) ($a['body']['messages'] ?? []) as $m) foreach ((array) $m['content'] as $b)
    if (($b['type'] ?? '') === 'text' && str_contains((string) $b['text'], 'Le serveur refuse ton film')) $refus = (string) $b['text'];
ok('un trait noir est refusé avant tout appel à la régie, la raison repart à Troop, qui corrige', $c === 200 && str_contains($refus, 'le noir est interdit')
    && count(array_filter($regie(), fn($r) => ($r['quoi'] ?? '') === 'film')) === $avantR + 1, $refus !== '' ? 'refus dit' : json_encode($f2));
[$c, $f3] = btq(['op' => 'film', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => 'MARQUEUR_LONG un film de la galette', 'nouvelle' => true]);
$refus2 = '';
foreach ($claude() as $a) foreach ((array) ($a['body']['messages'] ?? []) as $m) foreach ((array) $m['content'] as $b)
    if (($b['type'] ?? '') === 'text' && str_contains((string) $b['text'], '3 scènes au plus')) $refus2 = (string) $b['text'];
ok('un film de magasin fait 3 scènes au plus (6 au siège) : refusé, dit, corrigé', $c === 200 && $refus2 !== '', $refus2);

// Ce que le magasin ne choisit pas.
[$c, $j] = btq(['op' => 'film', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => 'un film', 'couleur' => '#123456']);
ok('une couleur hors de la charte : 422, sans appel à la régie', $c === 422 && str_contains((string) ($j['erreur'] ?? ''), 'couleur'), json_encode($j, JSON_UNESCAPED_UNICODE));
[$c, $j] = btq(['op' => 'film', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => 'un film', 'trait' => '../../etc/passwd']);
ok('un dessin qui n\'est pas de la régie : 422', $c === 422 && str_contains((string) ($j['erreur'] ?? ''), 'trait'), json_encode($j, JSON_UNESCAPED_UNICODE));
[$c, $j] = btq(['op' => 'film', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => 'un film', 'decor' => 'ia']);
ok('le décor IA demandé : refusé poliment (409), il attend le lot 4', $c === 409 && ($j['type'] ?? '') === 'decor', json_encode($j, JSON_UNESCAPED_UNICODE));
[$c] = btq(['op' => 'film', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => '']);
ok('sans demande : 422', $c === 422);

// Le budget du mois de la boutique : les films s'y comptent, et s'y arrêtent.
[, $b] = btq(['op' => 'budget', 'client' => 'atelier-by', 'boutique' => $corbais, 'detail' => true]);
ok('les films ont leur ligne dans le détail du budget montré', isset($b['budget']['detail']['films']) && $b['budget']['detail']['films'] > 0
    && !isset($b['budget']['coef']), json_encode($b['budget']['detail'] ?? null));
tr_reglage_ecrire('boutique.budget_mois.atelier-by', '0,01');
$avant = count($claude());
[$c, $j] = btq(['op' => 'film', 'client' => 'atelier-by', 'boutique' => $corbais, 'demande' => 'encore un film']);
ok('budget épuisé : 402, sans appel à Claude ni à la régie', $c === 402 && ($j['type'] ?? '') === 'budget' && count($claude()) === $avant, json_encode($j, JSON_UNESCAPED_UNICODE));
tr_reglage_ecrire('boutique.budget_mois.atelier-by', '');

// Dans le cockpit (sans TROOPER_CONFIG), l'entrée de serveur à serveur lit le jeton avant tout accès à la base : la
// lecture des clés (erpCle, shared/src/erp_cles.php) doit être chargée par tr_social_jeton lui-même (en ligne le
// 04/12/2026, elle ne l'était pas : jeton vide, 401 au module Social). Processus à part, jeton jamais affiché.
$env = array_diff_key(getenv(), ['TROOPER_CONFIG' => 1, 'PROJET_CONFIG' => 1, 'TROOPER_SOCIAL_JETON' => 1]);
$code = 'define("TR_SANS_GARDE", true); require ' . var_export(dirname(__DIR__) . '/src/tout.php', true) . ';'
    . ' if (!tr_cockpit()) { echo "hors cockpit"; exit; } tr_social_jeton(); echo function_exists("erpCle") ? "chargée" : "absente";';
$p = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes, null, $env);
$sortie = trim((string) stream_get_contents($tubes[1])); fclose($tubes[1]); fclose($tubes[2]); proc_close($p);
ok('cockpit : le jeton de service se lit sans session (erp_cles chargé)', $sortie === 'chargée', $sortie);

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
