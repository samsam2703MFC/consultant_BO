<?php
/**
 * Tests des compteurs du rail commun (lib/usage_relais.php, 17/12/2026) — sans base, sans Apache.
 *   php app/crm/api/tools/test-usage-relais.php
 *
 * usage_cockpit() : seules /ecrans/vue et /ecrans/rail partent (sinon une exception, rien ne part) ; un cockpit
 * injoignable rend 0 sans exception ; la requête porte le jeton de service, jamais écrit au journal. Le faux cockpit
 * (fixtures/faux-cockpit-usage.php, `php -S` sur un port libre) range ce qu'il reçoit.
 * usage_route() : la garde du siège (403 sans appel), les bornes du corps (422 sans appel), `{ok: true}` quand le
 * relais échoue.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$BASE = '';
$JETON = 'jeton-secret-de-test-0123456789';   // 'lève' = cles_jeton_service() lève une exception
function setting(string $k): ?string { return null; }
function nl_cockpit_base(): string { global $BASE; return $BASE; }
function db(): PDO { static $p = null; return $p ??= new PDO('sqlite::memory:'); }
function cles_jeton_service(PDO $pdo): string { global $JETON; if ($JETON === 'lève') throw new RuntimeException('base'); return $JETON; }
require __DIR__ . '/../lib/usage_relais.php';

$reussis = 0; $rates = 0;
function ok(string $nom, bool $v, string $detail = ''): void
{
    global $reussis, $rates;
    if ($v) { $reussis++; echo "  ok   $nom\n"; } else { $rates++; echo "  RATÉ $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function port_libre(): int
{
    $s = stream_socket_server('tcp://127.0.0.1:0');
    $n = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1);
    fclose($s);
    return $n;
}
/** Le journal du faux cockpit, une requête par ligne. */
function recues(string $f): array
{
    $l = is_file($f) ? array_filter(explode("\n", (string) file_get_contents($f))) : [];
    return array_map(fn ($x) => json_decode($x, true), array_values($l));
}

$dossier = sys_get_temp_dir() . '/usage-relais-' . bin2hex(random_bytes(4));
mkdir($dossier);
$journalCrm = "$dossier/journal-crm.log";
ini_set('error_log', $journalCrm);
$recu = "$dossier/recues.txt";

echo "Chemins\n";
foreach (['/stores', '/ecrans/vues', '/ecrans/vue/../stores', 'ecrans/vue', '/ecrans/vue?x=1', ''] as $c) {
    $leve = false;
    try { usage_cockpit($c, []); } catch (InvalidArgumentException $e) { $leve = true; }
    ok("usage_cockpit('$c') lève InvalidArgumentException", $leve);
}

echo "Cockpit injoignable\n";
$BASE = 'http://127.0.0.1:' . port_libre() . '/api/cockpit';   // personne n'écoute
$t = microtime(true);
$code = -1; $exception = null;
try { $code = usage_cockpit('/ecrans/vue', ['ecran' => 'recrutement-parcours', 'qui' => 'Sam']); } catch (Throwable $e) { $exception = $e; }
ok('rend 0, sans exception', $code === 0 && $exception === null, $exception ? $exception->getMessage() : (string) $code);
ok('rend vite (moins de 4 s)', microtime(true) - $t < 4);
$BASE = 'https://10.0.0.1/api/cockpit';   // https par adresse IP : refusé par la règle du relais, rien ne part
$code = -1; $exception = null;
try { $code = usage_cockpit('/ecrans/rail', ['portail' => 'recrutement', 'entrees' => []]); } catch (Throwable $e) { $exception = $e; }
ok('https par adresse IP : 0, sans exception', $code === 0 && $exception === null);

echo "Faux cockpit\n";
$port = port_libre();
$serveur = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/fixtures/faux-cockpit-usage.php'],
    [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $tubes, null, ['USAGE_FAUX_JOURNAL' => $recu] + getenv());
for ($i = 0; $i < 100; $i++) {
    $c = @fsockopen('127.0.0.1', $port, $en, $es, 0.1);
    if ($c) { fclose($c); break; }
    usleep(50000);
}
$BASE = "http://127.0.0.1:$port/api/cockpit/";

$code = usage_cockpit('/ecrans/vue', ['ecran' => 'recrutement-retours', 'qui' => 'Sam Verhaegen']);
$r = recues($recu);
ok('/ecrans/vue : le code du cockpit (200)', $code === 200, (string) $code);
ok('/ecrans/vue : un POST au chemin du cockpit', count($r) === 1 && $r[0]['methode'] === 'POST' && $r[0]['chemin'] === '/api/cockpit/ecrans/vue', json_encode($r));
ok('/ecrans/vue : le jeton de service en X-Service-Token', ($r[0]['jeton'] ?? null) === $JETON);
ok('/ecrans/vue : le corps en JSON', str_starts_with((string) ($r[0]['type'] ?? ''), 'application/json')
    && ($r[0]['corps'] ?? null) === ['ecran' => 'recrutement-retours', 'qui' => 'Sam Verhaegen'], json_encode($r[0] ?? null));
@unlink($recu);
$code = usage_cockpit('/ecrans/rail', ['portail' => 'recrutement', 'entrees' => [['id' => 'agences', 'label' => 'Agences', 'groupe' => 'Développement']]]);
$r = recues($recu);
ok('/ecrans/rail : 200 et le corps tel quel', $code === 200 && ($r[0]['chemin'] ?? '') === '/api/cockpit/ecrans/rail'
    && ($r[0]['corps']['entrees'][0]['groupe'] ?? '') === 'Développement', json_encode($r));
@unlink($recu);
$BASE = "http://127.0.0.1:$port/panne";
ok('cockpit en panne (500) : rend 500, sans exception', usage_cockpit('/ecrans/vue', ['ecran' => 'recrutement-x']) === 500);
$BASE = "http://127.0.0.1:$port/api/cockpit";
@unlink($recu);
foreach (['' => 'vide', 'lève' => 'illisible', "a\nb" => 'à saut de ligne'] as $j => $nom) {
    $JETON = $j;
    ok("jeton $nom : 0, rien ne part", usage_cockpit('/ecrans/vue', ['ecran' => 'recrutement-x']) === 0 && recues($recu) === []);
}
$JETON = 'jeton-secret-de-test-0123456789';
proc_terminate($serveur); proc_close($serveur);
$journal = (string) @file_get_contents($journalCrm);
ok('le journal du CRM ne porte jamais le jeton', $journal !== '' && !str_contains($journal, $JETON) && !str_contains($journal, 'secret'), $journal);

echo "Routes : la garde du siège\n";
$APPELS = [];
$RELAIS_CODE = 200;
$relais = function (string $chemin, array $corps) use (&$APPELS, &$RELAIS_CODE): int {
    $APPELS[] = [$chemin, $corps];
    if ($RELAIS_CODE === -1) throw new RuntimeException('panne');
    return $RELAIS_CODE;
};
$sam = ['id' => 3, 'email' => 'sam@atelier.test', 'name' => 'Sam Verhaegen', 'role' => 'admin'];
$route = fn (string $p, array $b, ?array $u, array $srv = []) => usage_route($p, $b, $u, $srv, $relais);

ok('une autre route : null (pas pour nous)', $route('/state', [], $sam) === null && $route('/usage', [], $sam) === null && $APPELS === []);
foreach (['/usage/ecran' => ['ecran' => 'parcours'], '/usage/rail' => ['entrees' => [['id' => 'parcours', 'label' => 'Candidats', 'groupe' => 'Candidats']]]] as $p => $b) {
    $APPELS = [];
    ok("$p sans session de consultant : 403, aucun appel", $route($p, $b, null)[0] === 403 && $APPELS === []);
    foreach (['HTTP_X_SERVICE_TOKEN' => 'jeton de service', 'HTTP_X_APP_TOKEN' => 'jeton d’application', 'HTTP_X_TROOPER_JETON' => 'jeton de Trooper'] as $h => $nom) {
        $APPELS = [];
        ok("$p avec un $nom : 403, aucun appel (même avec une session)", $route($p, $b, $sam, [$h => 'x'])[0] === 403 && $APPELS === []);
    }
    $APPELS = [];
    ok("$p sans nom ni e-mail de compte : 403", $route($p, $b, ['id' => 0, 'name' => '', 'email' => ''])[0] === 403 && $APPELS === []);
}

echo "Routes : /usage/ecran\n";
$APPELS = [];
$r = $route('/usage/ecran', ['ecran' => 'retours'], $sam);
ok('200 {ok: true}', $r === [200, ['ok' => true]], json_encode($r));
ok('relayé à /ecrans/vue, préfixé recrutement-, avec le nom', $APPELS === [['/ecrans/vue', ['ecran' => 'recrutement-retours', 'qui' => 'Sam Verhaegen']]], json_encode($APPELS));
$APPELS = [];
$route('/usage/ecran', ['ecran' => 'parcours'], ['id' => 4, 'name' => '', 'email' => 'x@atelier.test', 'role' => 'consultant']);
ok('sans nom : relayé sans `qui`', $APPELS === [['/ecrans/vue', ['ecran' => 'recrutement-parcours']]], json_encode($APPELS));
$long = str_repeat('a', USAGE_ECRAN_MAX);
foreach (['' => 'vide', 'a b' => 'à espace', 'a/b' => 'à barre', 'é' => 'accentué', $long . 'a' => 'trop long', '<x>' => 'balise'] as $e => $nom) {
    $APPELS = [];
    ok("écran $nom : 422, aucun appel", $route('/usage/ecran', ['ecran' => $e], $sam)[0] === 422 && $APPELS === []);
}
foreach ([['ecran' => 12], ['ecran' => ['a']], ['ecran' => null], []] as $b) {
    $APPELS = [];
    ok('écran ' . json_encode($b) . ' : 422, aucun appel', $route('/usage/ecran', $b, $sam)[0] === 422 && $APPELS === []);
}
$APPELS = [];
ok("écran de " . USAGE_ECRAN_MAX . " caractères : la clé tient dans les 40 du cockpit", $route('/usage/ecran', ['ecran' => $long], $sam)[0] === 200
    && strlen($APPELS[0][1]['ecran']) <= 40);
foreach ([0 => 'injoignable (0)', 500 => 'en panne (500)', 403 => 'qui refuse (403)', -1 => 'qui lève'] as $c => $nom) {
    $RELAIS_CODE = $c;
    ok("cockpit $nom : 200 {ok: true} quand même", $route('/usage/ecran', ['ecran' => 'agences'], $sam) === [200, ['ok' => true]]);
}
$RELAIS_CODE = 200;

echo "Routes : /usage/rail\n";
$e = fn (array $x = []) => $x + ['id' => 'agences', 'label' => 'Agences', 'groupe' => 'Développement'];
$APPELS = [];
$entrees = [$e(), $e(['id' => 'parcours', 'label' => 'Candidats', 'groupe' => 'Candidats']), $e(['ecrans' => ['agences', 'retours', 'biens']])];
$r = $route('/usage/rail', ['entrees' => $entrees], $sam);
ok('200 {ok: true}', $r === [200, ['ok' => true]], json_encode($r));
ok('relayé à /ecrans/rail, portail recrutement, entrées telles quelles', $APPELS === [['/ecrans/rail', ['portail' => 'recrutement', 'entrees' => $entrees]]], json_encode($APPELS));
$cent = array_map(fn ($i) => $e(['id' => "e$i"]), range(1, USAGE_ENTREES_MAX));
$APPELS = [];
ok(USAGE_ENTREES_MAX . ' entrées : acceptées', $route('/usage/rail', ['entrees' => $cent], $sam)[0] === 200 && count($APPELS) === 1);
$mauvais = [
    'sans entrees' => [],
    'entrees vide' => ['entrees' => []],
    'entrees pas une liste' => ['entrees' => ['a' => $e()]],
    'entrees texte' => ['entrees' => 'x'],
    'trop d’entrées' => ['entrees' => array_merge($cent, [$e(['id' => 'de-trop'])])],
    'entrée pas un objet' => ['entrees' => ['agences']],
    'clé en trop' => ['entrees' => [$e(['href' => '#/x'])]],
    'id manquant' => ['entrees' => [['label' => 'A', 'groupe' => 'B']]],
    'label manquant' => ['entrees' => [['id' => 'a', 'groupe' => 'B']]],
    'groupe manquant' => ['entrees' => [['id' => 'a', 'label' => 'A']]],
    'id illisible' => ['entrees' => [$e(['id' => 'a b'])]],
    'id trop long' => ['entrees' => [$e(['id' => str_repeat('a', USAGE_ECRAN_MAX + 1)])]],
    'id nombre' => ['entrees' => [$e(['id' => 12])]],
    'label trop long' => ['entrees' => [$e(['label' => str_repeat('é', USAGE_LIBELLE_MAX + 1)])]],
    'groupe pas un texte' => ['entrees' => [$e(['groupe' => ['x']])]],
    'ecrans pas une liste' => ['entrees' => [$e(['ecrans' => 'agences'])]],
    'ecrans objet' => ['entrees' => [$e(['ecrans' => ['a' => 'agences']])]],
    'trop d’écrans' => ['entrees' => [$e(['ecrans' => array_map(fn ($i) => "x$i", range(0, USAGE_ECRANS_MAX))])]],
    'écran illisible' => ['entrees' => [$e(['ecrans' => ['agences', 'a/b']])]],
];
foreach ($mauvais as $nom => $b) {
    $APPELS = [];
    $r = $route('/usage/rail', $b, $sam);
    ok("$nom : 422, aucun appel", $r[0] === 422 && $APPELS === [], json_encode($r));
}
$APPELS = [];
ok('libellé de ' . USAGE_LIBELLE_MAX . ' caractères accentués : accepté', $route('/usage/rail', ['entrees' => [$e(['label' => str_repeat('é', USAGE_LIBELLE_MAX)])]], $sam)[0] === 200);
$RELAIS_CODE = 0;
ok('cockpit injoignable : 200 {ok: true} quand même', $route('/usage/rail', ['entrees' => [$e()]], $sam) === [200, ['ok' => true]]);

@array_map('unlink', glob("$dossier/*") ?: []);
@rmdir($dossier);
echo "\n$reussis réussis, $rates ratés\n";
exit($rates ? 1 : 0);
