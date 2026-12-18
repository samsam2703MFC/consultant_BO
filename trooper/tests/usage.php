<?php
// ============================================================================
//  Trooper — les ouvertures du back office comptées (17/12/2026, rail unifié des portails : « ajoute les compteurs ») :
//  le back office de Troop est le portail « Agents IA » ; son navigateur appelle l'API de Troop (api/admin.php, ops
//  usage_ecran et usage_rail), qui relaie au cockpit (tr_cockpit_api, domaine « usage » : POST /ecrans/vue et
//  POST /ecrans/rail seulement, cookie du siège) avec le nom de la session de Troop. Un relais en panne ne se voit pas.
//  Sans réseau : SQLite, faux ERP (faux_erp.php), faux cockpit (faux_cockpit.php), vraies pages.
//      php trooper/tests/usage.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = sys_get_temp_dir() . '/trooper-usage-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
$site = dirname(__DIR__) . '/public/trooper';
[$pe, $ps, $pk, $pmort] = [18981, 18982, 18983, 18984];
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv("TROOPER_ERP_URL=http://127.0.0.1:$pe/api/v1");
putenv("TROOPER_COCKPIT_URL=http://127.0.0.1:$pk");
putenv('TROOPER_COCKPIT_CHEMIN');
putenv("FAUX_ERP_JOURNAL=$tmp/erp.jsonl");
putenv("FAUX_COCKPIT_JOURNAL=$tmp/cockpit.jsonl");
putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
foreach (['ANTHROPIC_API_KEY', 'WSM_ANTHROPIC_API_KEY', 'GITHUB_TOKEN'] as $e) putenv($e);
$log = fn($n) => [1 => ['file', "$tmp/$n.log", 'a'], 2 => ['file', "$tmp/$n.log", 'a']];
$erp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$pe", __DIR__ . '/faux_erp.php'], $log('erp'), $x1, null, null);
$fck = proc_open([PHP_BINARY, '-S', "127.0.0.1:$pk", __DIR__ . '/faux_cockpit.php'], $log('cockpit'), $x2, null, null);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$ps", '-t', $site], $log('site'), $x3, $site, null);
register_shutdown_function(function () use ($erp, $fck, $srv, $tmp) { proc_terminate($erp); proc_terminate($fck); proc_terminate($srv); exec('rm -rf ' . escapeshellarg($tmp)); });
usleep(700000);
require dirname(__DIR__) . '/src/tout.php';
// le secret du siège, comme dans le cockpit (ceo_app_setting, lu seulement) : le relais présente le cookie signé
tr_q('CREATE TABLE IF NOT EXISTS ceo_app_setting (`key` TEXT PRIMARY KEY, value TEXT)');
tr_q('INSERT INTO ceo_app_setting (`key`, value) VALUES (?, ?)', ['authSecret', json_encode('secret-du-siege-de-test')]);

/** Les requêtes reçues par le faux cockpit depuis le dernier relevé. */
function appels_cockpit(): array {
    global $tmp;
    $l = is_file("$tmp/cockpit.jsonl") ? array_map(fn($x) => json_decode($x, true), file("$tmp/cockpit.jsonl", FILE_IGNORE_NEW_LINES)) : [];
    @unlink("$tmp/cockpit.jsonl");
    return $l;
}
/** Une requête HTTP à l'API de Troop, avec le cookie de la personne ($qui). Rend [code, json]. */
function http(string $qui, string $chemin, ?array $corps = null): array {
    global $tmp, $ps;
    $ch = curl_init("http://127.0.0.1:$ps/api/$chemin");
    $h = ['Accept: application/json'];
    if ($corps !== null) { $h[] = 'Content-Type: application/json'; $h[] = 'X-Trooper: 1'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps)); }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_COOKIEJAR => "$tmp/c-$qui", CURLOPT_COOKIEFILE => "$tmp/c-$qui", CURLOPT_TIMEOUT => 60]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true) ?? $r];
}
/** L'exception levée par un appel (son nom de classe), ou '' s'il n'en lève pas. */
function leve(callable $f): string {
    try { $f(); return ''; } catch (Throwable $e) { return get_class($e); }
}

echo "Le domaine « usage » de tr_cockpit_api\n";
ok('GET /ecrans/vue : refusé (InvalidArgumentException)', leve(fn() => tr_cockpit_api('GET', '/ecrans/vue', [], null, 'usage')) === InvalidArgumentException::class);
ok('POST /stores : refusé', leve(fn() => tr_cockpit_api('POST', '/stores', [], ['x' => 1], 'usage')) === InvalidArgumentException::class);
ok('POST /ecrans/vues, PUT /ecrans/rail, DELETE /ecrans/vue : refusés',
    leve(fn() => tr_cockpit_api('POST', '/ecrans/vues', [], [], 'usage')) === InvalidArgumentException::class
    && leve(fn() => tr_cockpit_api('PUT', '/ecrans/rail', [], [], 'usage')) === InvalidArgumentException::class
    && leve(fn() => tr_cockpit_api('DELETE', '/ecrans/vue', [], null, 'usage')) === InvalidArgumentException::class);
ok('un chemin voisin (/ecrans/vue/../acces, /ecrans/vue/x, ecrans/vue?x=1) : refusé',
    leve(fn() => tr_cockpit_api('POST', '/ecrans/vue/../acces', [], [], 'usage')) === InvalidArgumentException::class
    && leve(fn() => tr_cockpit_api('POST', '/ecrans/vue/x', [], [], 'usage')) === InvalidArgumentException::class
    && leve(fn() => tr_cockpit_api('POST', 'ecrans/vue?x=1', [], [], 'usage')) === InvalidArgumentException::class);
ok('le domaine « cockpit » reste en lecture seule (POST refusé)', leve(fn() => tr_cockpit_api('POST', '/ecrans/vue', [], [], 'cockpit')) === InvalidArgumentException::class);
appels_cockpit();
[$code] = tr_cockpit_api('POST', '/ecrans/vue', [], ['ecran' => 'agents-budget', 'qui' => 'Essai'], 'usage', 5);
$a = appels_cockpit();
ok('POST /ecrans/vue passe : l\'adresse du domaine cockpit, le corps JSON, le cookie du siège', $code === 200 && count($a) === 1
    && $a[0]['methode'] === 'POST' && $a[0]['uri'] === '/consulant_bo/api/cockpit/ecrans/vue' && $a[0]['corps'] === ['ecran' => 'agents-budget', 'qui' => 'Essai']
    && preg_match('/^\d+\.[0-9a-f]{64}$/', (string) $a[0]['cookie']) === 1, json_encode($a));
[$code] = tr_cockpit_api('POST', '/ecrans/rail', [], ['portail' => 'agents', 'entrees' => []], 'usage', 5);
$a = appels_cockpit();
ok('POST /ecrans/rail passe aussi', $code === 200 && ($a[0]['uri'] ?? '') === '/consulant_bo/api/cockpit/ecrans/rail', json_encode($a));
putenv("TROOPER_COCKPIT_URL=http://127.0.0.1:$pmort");
$e = leve(fn() => tr_cockpit_api('POST', '/ecrans/vue', [], ['ecran' => 'agents-acces'], 'usage', 2));
ok('vers une adresse injoignable : la validation passe (une panne du transport, pas un refus)', $e !== InvalidArgumentException::class, $e);
putenv("TROOPER_COCKPIT_URL=http://127.0.0.1:$pk");

echo "Les ops usage_ecran et usage_rail d'api/admin.php\n";
[$c] = http('anon', 'admin.php', ['op' => 'usage_ecran', 'section' => 'budget']);
ok('sans connexion : 401, rien relayé', $c === 401 && appels_cockpit() === [], "HTTP $c");
[$c, $j] = http('pdg', 'connexion.php', ['realm' => 'admin', 'telephone' => '+32470000001', 'mot_de_passe' => 'pdg-secret']);
$nom = (string) ($j['moi']['nom'] ?? '');
ok('le PDG se connecte (session de Troop)', $c === 200 && ($j['moi']['profil'] ?? '') === 'pdg' && $nom !== '', json_encode($j));
appels_cockpit();
[$c, $j] = http('pdg', 'admin.php', ['op' => 'usage_ecran', 'section' => 'budget']);
$a = appels_cockpit();
ok('usage_ecran : {ok: true} seul (pas tout le back office)', $c === 200 && $j === ['ok' => true], json_encode($j));
ok('… relayé au cockpit : POST /ecrans/vue, clé agents-budget, le nom de la session', count($a) === 1 && $a[0]['methode'] === 'POST'
    && $a[0]['uri'] === '/consulant_bo/api/cockpit/ecrans/vue' && $a[0]['corps'] === ['ecran' => 'agents-budget', 'qui' => $nom], json_encode($a));
[$c, $j] = http('pdg', 'admin.php', ['op' => 'usage_ecran', 'section' => 'poste:directeur-financier']);
$a = appels_cockpit();
ok('la page d\'un poste : clé agents-poste-<id>', $c === 200 && ($a[0]['corps']['ecran'] ?? '') === 'agents-poste-directeur-financier', json_encode($a));
foreach (['', 'budget<script>', str_repeat('x', 40), 'a b'] as $s) {
    [$c] = http('pdg', 'admin.php', ['op' => 'usage_ecran', 'section' => $s]);
    ok('section illisible « ' . substr($s, 0, 12) . ' » : 422, rien relayé', $c === 422 && appels_cockpit() === [], "HTTP $c");
}
$entrees = [['id' => 'acces', 'label' => 'Accès', 'groupe' => 'Qui'], ['id' => 'postes', 'label' => 'Tous les postes', 'groupe' => 'Les postes', 'ecrans' => ['poste-assistant']]];
[$c, $j] = http('pdg', 'admin.php', ['op' => 'usage_rail', 'entrees' => $entrees]);
$a = appels_cockpit();
ok('usage_rail : {ok: true}, relayé à POST /ecrans/rail (portail agents, les entrées telles quelles)', $c === 200 && $j === ['ok' => true] && count($a) === 1
    && $a[0]['uri'] === '/consulant_bo/api/cockpit/ecrans/rail' && $a[0]['corps'] === ['portail' => 'agents', 'entrees' => $entrees], json_encode([$j, $a], JSON_UNESCAPED_UNICODE));
[$c] = http('pdg', 'admin.php', ['op' => 'usage_rail', 'entrees' => 'pas une liste']);
ok('usage_rail sans liste : 422, rien relayé', $c === 422 && appels_cockpit() === [], "HTTP $c");

echo "Un relais en panne ne se voit pas\n";
proc_terminate($fck); usleep(300000);
@file_put_contents("$tmp/site.log", '');
[$c, $j] = http('pdg', 'admin.php', ['op' => 'usage_ecran', 'section' => 'danses']);
ok('cockpit injoignable : {ok: true} quand même', $c === 200 && $j === ['ok' => true], "HTTP $c " . json_encode($j));
[$c, $j] = http('pdg', 'admin.php', ['op' => 'usage_rail', 'entrees' => $entrees]);
ok('… pour la déclaration du rail aussi', $c === 200 && $j === ['ok' => true], "HTTP $c " . json_encode($j));
usleep(200000);
$journal = (string) @file_get_contents("$tmp/site.log");
ok('l\'échec est journalisé, sans le nom de la personne', str_contains($journal, 'trooper usage') && !str_contains($journal, $nom), $journal);

echo "\n$ok ✓, $ko ✗\n";
exit($ko ? 1 : 0);
