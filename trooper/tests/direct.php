<?php
// ============================================================================
//  Trooper — « En direct » au back office (09/12/2026, src/direct.php) : où en est chaque prompt (étapes, outils, tour,
//  jetons, coût), la voix, les sous-agents, et chaque boutique en live ou au repos. Sans réseau : SQLite, faux Claude,
//  faux module Social, vraies pages.
//      php trooper/tests/direct.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = sys_get_temp_dir() . '/trooper-direct-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
$site = dirname(__DIR__) . '/public/trooper';
[$pc, $ps, $pso] = [18971, 18972, 18973];
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv("TROOPER_ANTHROPIC_URL=http://127.0.0.1:$pc");
putenv("TROOPER_SOCIAL_URL=http://127.0.0.1:$pso");
putenv('TROOPER_SOCIAL_JETON=jeton-social-test');
putenv("FAUX_JOURNAL=$tmp/claude.jsonl");
putenv("FAUX_SOCIAL_ETAT=$tmp/social.json");
putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
foreach (['ANTHROPIC_API_KEY', 'WSM_ANTHROPIC_API_KEY', 'GITHUB_TOKEN', 'ELEVENLABS_API_KEY'] as $e) putenv($e);
$log = fn($n) => [1 => ['file', "$tmp/$n.log", 'a'], 2 => ['file', "$tmp/$n.log", 'a']];
$procs = [
    proc_open([PHP_BINARY, '-S', "127.0.0.1:$pc", __DIR__ . '/faux_claude.php'], $log('claude'), $x1, null, null),
    proc_open([PHP_BINARY, '-S', "127.0.0.1:$ps", '-t', $site], $log('site'), $x2, $site, null),
    proc_open([PHP_BINARY, '-S', "127.0.0.1:$pso", __DIR__ . '/faux_social.php'], $log('social'), $x3, null, null),
];
register_shutdown_function(function () use ($procs, $tmp) { foreach ($procs as $p) proc_terminate($p); exec('rm -rf ' . escapeshellarg($tmp)); });
usleep(700000);
require dirname(__DIR__) . '/src/tout.php';
tr_reglage_ecrire('anthropic.cle', 'sk-ant-test-cle-factice-123456', true);

function http(string $chemin, ?array $corps = null, array $h = []): array {
    global $ps;
    $ch = curl_init("http://127.0.0.1:$ps/api/$chemin");
    $h[] = 'Accept: application/json';
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; $h[] = 'X-Trooper: 1'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps)); }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true) ?? $r];
}

echo "Un prompt du PDG, de bout en bout\n";
$r = tr_parler('Troop, note cette idée : un abonnement fleurs');
$qid = (int) $r['question']['id'];
$f = tr_direct_lire("q.$qid");
ok('sa fiche existe, finie, à l\'étape « Réponse »', $f && $f['fin'] !== null && TR_DIRECT_ETAPES['q'][$f['etape']] === 'Réponse' && !$f['erreur'], json_encode($f, JSON_UNESCAPED_UNICODE));
ok('qui : le PDG ; ce qu\'il a demandé', ($f['profil'] ?? '') === 'pdg' && str_contains((string) ($f['titre'] ?? ''), 'abonnement fleurs'));
ok('l\'outil passé au fil, avec sa durée ; le compte des outils', ($f['outils'] ?? 0) === 1 && str_starts_with((string) ($f['fil'][0]['o'] ?? ''), 'noter') && is_numeric($f['fil'][0]['s'] ?? null), json_encode($f['fil'] ?? null));
ok('les tours, le modèle, les jetons et le coût', ($f['tour'] ?? 0) >= 2 && ($f['modele'] ?? '') !== '' && ($f['jetons'] ?? 0) > 0 && ($f['cout'] ?? 0) > 0, json_encode([$f['tour'] ?? null, $f['modele'] ?? null, $f['jetons'] ?? null, $f['cout'] ?? null]));
ok('ce qui en sort, en quelques mots', ($f['resultat'] ?? '') !== '' && mb_strlen((string) $f['resultat']) <= 200, (string) ($f['resultat'] ?? ''));
$e = tr_direct_etat();
$p = array_values(array_filter($e['prompts'], fn($x) => $x['question_id'] === $qid))[0] ?? null;
ok('le back office la montre finie, avec ses étapes et le modèle lisible', $p && $p['fini'] && $p['etapes'] === TR_DIRECT_ETAPES['q'] && !str_starts_with($p['modele'], 'claude-'), json_encode($p, JSON_UNESCAPED_UNICODE));
tr_direct_voix();
ok('la voix demandée : l\'étape « Voix »', TR_DIRECT_ETAPES['q'][tr_direct_lire("q.$qid")['etape']] === 'Voix');
$public = tr_reglages_publics();
ok('les fiches ne sortent pas dans les réglages de la page', !array_filter(array_keys($public), fn($k) => str_starts_with((string) $k, 'direct.')));

echo "Un prompt en cours\n";
tr_moi_poser(['id' => 7, 'nom' => 'Julie Consultant', 'telephone' => '+32470000002', 'profil' => 'consultant', 'realm' => 'consultant', 'magasins' => [], 'plus' => [], 'moins' => [], 'budget' => null, 'actif' => 1, 'derniere' => null]);
$c = tr_direct_debut('q.9001', ['genre' => 'q', 'titre' => 'Les photos d\'hier de Waterloo ?', 'qui' => 'Julie Consultant', 'profil' => 'consultant', 'role' => 'controle-qualite']);
tr_direct_maj($c, ['etape_nom' => 'Claude réfléchit', 'tour' => 1, 'max' => 40]);
$t0 = tr_direct_outil_debut($c, 'cockpit_lire', (object) ['chemin' => '/controles/qualite?m=2026-12'], 'Je lis le cockpit');
$e = tr_direct_etat();
$p = array_values(array_filter($e['prompts'], fn($x) => $x['question_id'] === 9001))[0] ?? null;
ok('en cours : étape Outils, ce qu\'il lit maintenant, son poste et son portrait', $p && !$p['fini'] && $p['etapes'][$p['etape']] === 'Outils' && str_contains($p['detail'], '/controles/qualite')
    && $p['role_nom'] !== '' && str_contains((string) $p['portrait'], 'controle-qualite_H3'), json_encode($p, JSON_UNESCAPED_UNICODE));
ok('les prompts en cours passent devant ceux finis', ($e['prompts'][0]['question_id'] ?? 0) === 9001);
tr_direct_outil_fin($c, 'cockpit_lire', (object) ['chemin' => '/controles/qualite?m=2026-12'], $t0, false);
tr_direct_maj($c, ['etape_nom' => 'Claude réfléchit']);
$p = array_values(array_filter(tr_direct_etat()['prompts'], fn($x) => $x['question_id'] === 9001))[0] ?? null;
ok('revenu à Claude : un outil passé, l\'étape Outils comptée', $p['etape'] === 2 && $p['outils'] === 1 && count($p['fil']) === 1);
$mid = tr_inserer('ai_tro_missions', ['genre' => 'sousagent', 'titre' => 'Graphique des photos', 'statut' => 'en_cours', 'progression' => 40, 'etape' => 'lit les photos', 'question_id' => 9001, 'cree' => tr_maintenant(), 'maj' => tr_maintenant(), 'debut' => tr_maintenant()]);
$m = array_values(array_filter(tr_direct_etat()['missions'], fn($x) => $x['id'] === $mid))[0] ?? null;
ok('son sous-agent, sa progression et son étape', $m && $m['question_id'] === 9001 && $m['progression'] === 40 && $m['etape'] === 'lit les photos');
tr_direct_fin($c, 'Coupé', true);
ok('une erreur : finie, en erreur, à l\'étape où elle s\'est arrêtée', ($x = tr_direct_lire('q.9001')) && $x['erreur'] && $x['etape'] === 2 && str_starts_with($x['maintenant'], 'Arrêté'));
tr_direct_maj('q.9001', ['etape' => 0]);
ok('une fiche finie ne bouge plus', tr_direct_lire('q.9001')['etape'] === 2);
tr_moi_poser(null);

echo "Les fiches vieilles s'effacent\n";
tr_reglage_ecrire('direct.q.9002', json_encode(['genre' => 'q', 'fin' => date('Y-m-d H:i:s', time() - 600), 'maj' => date('Y-m-d H:i:s', time() - 600)]));
tr_reglage_ecrire('direct.q.9003', json_encode(['genre' => 'q', 'fin' => null, 'maj' => date('Y-m-d H:i:s', time() - 7200)]));
tr_direct_etat();
ok('finie depuis 10 min, ou sans nouvelle depuis 2 h : effacée', tr_reglage('direct.q.9002') === null && tr_reglage('direct.q.9003') === null);

echo "Les boutiques\n";
$j1 = date('Y-m-d', strtotime('+2 days'));
[$code, $j] = http('boutique.php', ['op' => 'proposer', 'client' => 'atelier-by', 'boutique' => ['id' => '2', 'nom' => 'Berlo - Corbais', 'ville' => 'Corbais'],
    'semaine' => ['posts' => 0, 'quota' => 3], 'contexte' => ['regles' => [], 'modeles' => [['id' => 'fp-produit', 'nom' => 'Produit du jour', 'type' => 'Produit', 'produit' => 'choix', 'promo' => ['kind' => 'aucune']]],
    'catalogue' => [['id' => 'p1', 'nom' => 'Brioche', 'prix' => '4,20']]], 'demande' => ['genre' => 'proposer', 'jours' => [$j1], 'nouvelle' => true]], ['X-Service-Token: jeton-social-test']);
ok('une demande « Créer un post » passe comme avant', $code === 200 && count($j['propositions'] ?? []) === 1, is_array($j) ? json_encode($j, JSON_UNESCAPED_UNICODE) : (string) $j);
$f = tr_direct_lire('b.atelier-by.2');
ok('sa fiche : finie, « Rendu », la demande en mots, la proposition comptée', $f && $f['fin'] !== null && TR_DIRECT_ETAPES['b'][$f['etape']] === 'Rendu' && str_starts_with((string) $f['titre'], 'Créer un post · 1 post (')
    && str_contains((string) $f['resultat'], '(1 proposition rendue)'), json_encode($f, JSON_UNESCAPED_UNICODE));
ok('le tour de Claude y est compté (jetons, coût)', ($f['jetons'] ?? 0) > 0 && ($f['tour'] ?? 0) >= 1);
tr_direct_debut('b.atelier-by.4', tr_direct_btq_info(['client' => 'atelier-by', 'boutique' => ['id' => '4', 'nom' => 'Halle'], 'faits' => []], 'audit_google'));
tr_direct_maj('b.atelier-by.4', ['etape_nom' => 'Claude', 'maintenant' => 'Claude écrit sa réponse']);
$e = tr_direct_etat();
$b = array_column($e['boutiques'], null, 'boutique');
ok('Halle en live (audit Google en cours), en tête', ($e['boutiques'][0]['boutique'] ?? '') === '4' && $b['4']['live'] && $b['4']['quoi'] === 'Audit Google de la boutique'
    && $b['4']['prompt']['etapes'][$b['4']['prompt']['etape']] === 'Claude', json_encode($b['4'] ?? null, JSON_UNESCAPED_UNICODE));
ok('Corbais au repos : sa demande, sa dernière phrase, son budget montré (sans le réel visible à la boutique)', isset($b['2']) && !$b['2']['live'] && str_starts_with($b['2']['quoi'], 'Créer un post')
    && $b['2']['phrase'] !== '' && ($b['2']['budget']['budget'] ?? 0) == 500 && ($b['2']['budget']['depense'] ?? -1) > 0, json_encode($b['2'] ?? null, JSON_UNESCAPED_UNICODE));
tr_inserer('ai_tro_btq_depenses', ['client' => 'atelier-by', 'boutique' => '2', 'nom' => 'Berlo - Corbais', 'ref' => 'assistant:77', 'genre' => 'ia', 'libelle' => '', 'reel' => 0.01, 'statut' => 'engage',
    'cree' => date('Y-m-d H:i:s', time() + 5), 'maj' => tr_maintenant()]);
$b = array_column(tr_direct_etat()['boutiques'], null, 'boutique');
ok('une question plus récente à l\'Assistant IA du dashboard : dite comme telle', ($b['2']['quoi'] ?? '') === 'Question à l\'Assistant IA du dashboard', (string) ($b['2']['quoi'] ?? ''));
[$code] = http('boutique.php', ['op' => 'proposer', 'client' => 'atelier-by', 'boutique' => ['id' => '5', 'nom' => ''], 'demande' => ['genre' => 'proposer', 'jours' => [$j1]]], ['X-Service-Token: jeton-social-test']);
$f = tr_direct_lire('b.atelier-by.5');
ok('une demande refusée (422) : sa fiche finie en erreur, rien ne reste « en live »', $code === 422 && $f && $f['fin'] !== null && $f['erreur'], json_encode($f, JSON_UNESCAPED_UNICODE));

echo "La page\n";
[$code] = http('admin.php?direct=1');
ok('sans connexion du siège : 401', $code === 401);
$js = (string) file_get_contents("$site/admin/admin.js");
ok('la section « En direct » relue toutes les 3 s', str_contains($js, "admin.php?direct=1") && str_contains($js, '3000') && str_contains($js, "ent('direct', 'En direct'"));   // son entrée dans le rail commun (17/12/2026)

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
