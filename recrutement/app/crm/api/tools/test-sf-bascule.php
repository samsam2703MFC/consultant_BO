<?php
/**
 * Tests de la bascule du Suivi franchisé (lib/sf_cockpit.php) — sans MySQL, sans Apache.
 *   php app/crm/api/tools/test-sf-bascule.php
 * Lance deux `php -S` sur des ports libres : un faux cockpit (fixtures/faux-cockpit-integration.php, qui imite les
 * routes d'intégration) et l'entrée du CRM réduite aux routes /suivi-franchise/* (fixtures/crm-suivi-entree.php).
 * Le client du cockpit (sf_cockpit), la page et le lien signé sont aussi testés ici même, avec des doublures.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$REGLAGES = [];
$BASE = '';
$JETON = 'jeton-test';   // 'lève' = cles_jeton_service() lève une exception
$AUDIT = [];
function setting(string $k): ?string { global $REGLAGES; return $REGLAGES[$k] ?? null; }
function setting_put(string $k, string $v): void { global $REGLAGES; $REGLAGES[$k] = $v; }
function nl_cockpit_base(): string { global $BASE; return $BASE; }
function db(): PDO { static $p = null; return $p ??= new PDO('sqlite::memory:'); }
function cles_jeton_service(PDO $pdo): string { global $JETON; if ($JETON === 'lève') throw new RuntimeException('base'); return $JETON; }
function audit_log(string $action, string $entityType = '', string $entityRef = '', $detail = null, ?array $actor = null): void { global $AUDIT; $AUDIT[] = $action; }
require __DIR__ . '/../lib/sf_cockpit.php';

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
function lancer(int $port, string $routeur, array $env): array
{
    $p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", $routeur], [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $tubes, null, $env + getenv());
    for ($i = 0; $i < 100; $i++) {
        $c = @fsockopen('127.0.0.1', $port, $en, $es, 0.1);
        if ($c) { fclose($c); return [$p, $tubes]; }
        usleep(50000);
    }
    fwrite(STDERR, "serveur $routeur injoignable sur $port\n");
    exit(2);
}
function arreter(array $s): void { proc_terminate($s[0]); proc_close($s[0]); }
/** Requête HTTP vers l'entrée du CRM : [code, json]. */
function http(string $method, string $url, array $entetes = [], ?array $corps = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => array_merge($entetes, ['Content-Type: application/json', 'Expect:'])]);
    if ($corps !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps));
    $b = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode((string) $b, true)];
}

/** La lecture du jeton ?de= par le cockpit (formation/src/suivi_franchise/qui.php, sf_jeton_lire), recopiée. */
function cockpit_jeton_lire(string $jeton, string $cle, ?int $maxVie = null): ?array
{
    $dec = fn (string $s): string => (string) base64_decode(strtr($s, '-_', '+/'), true);
    if ($jeton === '' || $cle === '' || substr_count($jeton, '.') !== 1) { return null; }
    [$p, $sig] = explode('.', $jeton);
    $d = json_decode($dec($p), true);
    if (!is_array($d) || !is_string($d['nom'] ?? null) || !is_string($d['fonction'] ?? null) || !is_int($d['exp'] ?? null)) { return null; }
    if (!hash_equals(hash_hmac('sha256', $p, $cle), $sig)) { return null; }
    $now = time();
    if ($d['exp'] <= $now || ($maxVie !== null && $d['exp'] > $now + $maxVie)) { return null; }
    if (trim($d['nom']) === '') { return null; }
    return ['nom' => $d['nom'], 'fonction' => $d['fonction'], 'exp' => $d['exp']];
}
/** Le ?de= d'un lien. */
function de_du_lien(string $url): string
{
    parse_str((string) parse_url(explode('#', $url, 2)[0], PHP_URL_QUERY), $q);
    return (string) ($q['de'] ?? '');
}

$dossier = sys_get_temp_dir() . '/sf-bascule-' . bin2hex(random_bytes(4));
mkdir($dossier);
ini_set('error_log', "$dossier/journal-crm.log");
$journal = "$dossier/recues.txt";
$etat = "$dossier/etat.json";
touch($journal);
file_put_contents($etat, json_encode(['actif' => false, 'migration' => false]));
/** Requêtes reçues par le faux cockpit. */
function recues(): array
{
    global $journal;
    clearstatcache();
    return array_map(fn ($l) => json_decode($l, true), file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
}
function poser_etat(array $e): void { global $etat; file_put_contents($etat, json_encode($e)); }

$pc = port_libre();
$cockpit = lancer($pc, __DIR__ . '/fixtures/faux-cockpit-integration.php', ['SF_FAUX_JETON' => 'jeton-test', 'SF_FAUX_ETAT' => $etat, 'SF_FAUX_JOURNAL' => $journal, 'PHP_CLI_SERVER_WORKERS' => '4']);
$base = "http://127.0.0.1:$pc";
$mort = 'http://127.0.0.1:' . port_libre();   // personne n'écoute

try {
echo "Interrupteur\n";
ok('absent : éteint', sf_bascule_active() === false);
$REGLAGES['sf_apps_cockpit'] = '0';
ok('« 0 » : éteint', sf_bascule_active() === false);
$REGLAGES['sf_apps_cockpit'] = '1';
ok('« 1 » : basculé', sf_bascule_active() === true && sf_relais_actif() === true);
$REGLAGES = [];

echo "Client du cockpit\n";
$BASE = $base;
$r = sf_cockpit('GET', 'etat');
$d = recues();
$der = end($d) ?: [];
ok('GET etat : 200 et la réponse du cockpit', $r['code'] === 200 && $r['json'] === ['actif' => false, 'migration' => false, 'crmUrl' => 'https://crm.test/crm'] && $r['erreur'] === null, json_encode($r));
ok('GET etat : à l’adresse …/formation/suivi-franchise/integration/etat', ($der['uri'] ?? '') === '/formation/suivi-franchise/integration/etat' && ($der['methode'] ?? '') === 'GET', json_encode($der));
ok('GET etat : avec X-Service-Token', ($der['jeton'] ?? null) === 'jeton-test', json_encode($der));
$r = sf_cockpit('POST', 'echo', ['nom' => 'Élise', 'n' => 3], 15);
ok('POST : corps JSON envoyé tel quel', $r['code'] === 200 && json_decode((string) ($r['json']['corps'] ?? ''), true) === ['nom' => 'Élise', 'n' => 3]
   && str_starts_with((string) ($r['json']['contentType'] ?? ''), 'application/json'), json_encode($r));
$r = sf_cockpit('GET', 'dossiers/4');
ok('réponse non 2xx : son code et son erreur', $r['code'] === 404 && $r['erreur'] === 'Dossier inconnu', json_encode($r));
$JETON = 'autre';
$r = sf_cockpit('GET', 'etat');
ok('mauvais jeton : 401 du cockpit', $r['code'] === 401 && ($r['json']['error'] ?? '') === 'jeton de service', json_encode($r));
$JETON = 'jeton-test';

$avant = count(recues());
foreach (['../x', 'etat?x=1', 'Etat', 'dossiers/12/x', 'dossiers/a', '', '/etat', 'dossiers/', 'etat/../dossiers', "etat\n"] as $faux) {
    $leve = false;
    try { sf_cockpit('GET', $faux); } catch (InvalidArgumentException $e) { $leve = true; }
    ok('chemin « ' . addcslashes($faux, "\n") . ' » : refusé (exception)', $leve);
}
ok('chemins refusés : rien n’est parti', count(recues()) === $avant);
foreach (['', 'lève'] as $j) {
    $JETON = $j;
    $r = sf_cockpit('GET', 'etat');
    ok('jeton ' . ($j === '' ? 'vide' : 'illisible') . ' : code 0 « jeton »', $r === ['code' => 0, 'json' => null, 'erreur' => 'jeton'], json_encode($r));
}
$JETON = 'jeton-test';
ok('jeton vide : rien n’est parti', count(recues()) === $avant);

$BASE = $mort;
$t = microtime(true);
$r = sf_cockpit('GET', 'etat');
$duree = microtime(true) - $t;
ok('cockpit arrêté : code 0 « injoignable »', $r['code'] === 0 && $r['erreur'] === 'injoignable' && $r['json'] === null, json_encode($r));
ok('cockpit arrêté : en moins de 9 s', $duree < 9, sprintf('%.1f s', $duree));
$BASE = $base;
$t = microtime(true);
$r = sf_cockpit('GET', 'lent', null, 1);
$duree = microtime(true) - $t;
ok('cockpit trop lent : code 0 au délai donné', $r['code'] === 0 && $r['erreur'] === 'injoignable' && $duree < 2.5, sprintf('%.1f s %s', $duree, json_encode($r)));
ok('journal : méthode, chemin, code — sans corps', ($jl = (string) @file_get_contents("$dossier/journal-crm.log")) !== ''
   && str_contains($jl, 'crm sf-cockpit: GET etat → 200') && !str_contains($jl, 'Élise'), $jl);

echo "Page et lien signé\n";
$BASE = 'http://185.180.206.46/consulant_bo/api/cockpit';
ok('page du Suivi franchisé', sf_page_cockpit() === 'http://185.180.206.46/consulant_bo/suivi-franchise/', sf_page_cockpit());
$BASE = 'https://pilotage.example/api/cockpit/';
ok('page : adresse finie par « / »', sf_page_cockpit() === 'https://pilotage.example/suivi-franchise/', sf_page_cockpit());
$lien = sf_lien_dossier(12, 'Jean Test');
$de = de_du_lien($lien);
$lu = cockpit_jeton_lire($de, 'jeton-test', 600);
ok('lien : la page, ?de=, puis #dossier?id=12', str_starts_with($lien, 'https://pilotage.example/suivi-franchise/?de=') && str_ends_with($lien, '#dossier?id=12'), $lien);
ok('lien : ?de= se relit comme au cockpit', $lu !== null && $lu['nom'] === 'Jean Test' && $lu['fonction'] === 'Recrutement & développement', json_encode($lu));
ok('lien : exp ≤ maintenant + 300 s', $lu !== null && $lu['exp'] <= time() + 300 && $lu['exp'] > time() + 200, json_encode($lu));
ok('lien : une autre clé ne le relit pas', cockpit_jeton_lire($de, 'autre-cle', 600) === null);
$lien0 = sf_lien_dossier(0, 'Jean Test');
ok('lien 0 : la page des dossiers, sans #', str_starts_with($lien0, 'https://pilotage.example/suivi-franchise/?de=') && !str_contains($lien0, '#')
   && cockpit_jeton_lire(de_du_lien($lien0), 'jeton-test', 600) !== null, $lien0);
$JETON = '';
ok('lien sans jeton de service : la page, sans ?de=', sf_lien_dossier(3, 'Jean Test') === 'https://pilotage.example/suivi-franchise/#dossier?id=3', sf_lien_dossier(3, 'Jean Test'));
$JETON = 'jeton-test';

echo "Routes du CRM\n";
$sqlite = "$dossier/crm.sqlite";
$pdo = new PDO("sqlite:$sqlite");
$pdo->exec('CREATE TABLE crm_candidates (id INTEGER PRIMARY KEY, name TEXT, suivi_franchise_le TEXT NULL)');
$pdo->exec("INSERT INTO crm_candidates (id, name, suivi_franchise_le) VALUES (5, 'Pas Passé', NULL), (6, 'Déjà Passé', '2026-12-15 10:00:00'), (7, 'Passé Sans Id', '2026-12-15 10:00:00')");
$pdo = null;
$reglages = "$dossier/reglages.json";
$audit = "$dossier/audit.txt";
file_put_contents($reglages, json_encode(['cockpit_api' => "$base/api/cockpit"]));
touch($audit);
$pe = port_libre();
$crm = lancer($pe, __DIR__ . '/fixtures/crm-suivi-entree.php', ['SF_FAUX_JETON' => 'jeton-test', 'SF_FAUX_REGLAGES' => $reglages, 'SF_FAUX_DB' => $sqlite, 'SF_FAUX_AUDIT' => $audit]);
$api = "http://127.0.0.1:$pe/crm/api";
$admin = ['X-Test-Role: admin', 'X-Test-Nom: Sam Admin'];
$reg = fn (): array => json_decode((string) file_get_contents($reglages), true) ?: [];
$audits = function () use ($audit): array { clearstatcache(); return array_map(fn ($l) => json_decode($l, true), file($audit, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []); };
$cockpitApi = "$base/api/cockpit";

[$c, $j] = http('GET', "$api/suivi-franchise/etat");
ok('GET etat (éteint) : actif faux, l’état du cockpit', $c === 200 && $j === ['actif' => false, 'cockpit' => ['joignable' => true, 'actif' => false, 'migration' => false]], "$c " . json_encode($j));
$avant = count(recues());
[$c, $j] = http('PUT', "$api/suivi-franchise/bascule", [], ['actif' => true]);
ok('PUT bascule sans être administrateur : 403', $c === 403 && ($j['error'] ?? '') === 'forbidden', "$c " . json_encode($j));
ok('403 : rien d’écrit, rien demandé au cockpit', !isset($reg()['sf_apps_cockpit']) && count(recues()) === $avant && $audits() === []);
[$c, $j] = http('PUT', "$api/suivi-franchise/bascule", $admin, ['actif' => 'oui']);
ok('PUT bascule, actif pas un booléen : 422', $c === 422, "$c " . json_encode($j));
[$c, $j] = http('PUT', "$api/suivi-franchise/bascule", $admin, ['actif' => true]);
ok('allumage, cockpit éteint et migration pas faite : 409 cockpit', $c === 409 && ($j['error'] ?? '') === 'cockpit' && ($j['message'] ?? '') !== '', "$c " . json_encode($j));
poser_etat(['actif' => false, 'migration' => true]);
[$c, $j] = http('PUT', "$api/suivi-franchise/bascule", $admin, ['actif' => true]);
ok('allumage, cockpit éteint : 409 qui le dit', $c === 409 && ($j['error'] ?? '') === 'cockpit' && str_contains((string) ($j['message'] ?? ''), 'pas allumé'), "$c " . json_encode($j));
poser_etat(['actif' => true, 'migration' => false]);
[$c, $j] = http('PUT', "$api/suivi-franchise/bascule", $admin, ['actif' => true]);
ok('allumage, migration pas faite : 409 qui le dit', $c === 409 && str_contains((string) ($j['message'] ?? ''), 'migration'), "$c " . json_encode($j));
poser_etat(['actif' => true, 'migration' => true]);
$r = $reg(); $r['cockpit_api'] = "$mort/api/cockpit"; file_put_contents($reglages, json_encode($r));
[$c, $j] = http('PUT', "$api/suivi-franchise/bascule", $admin, ['actif' => true]);
ok('allumage, cockpit injoignable : 409 qui le dit', $c === 409 && ($j['error'] ?? '') === 'cockpit' && str_contains((string) ($j['message'] ?? ''), 'ne répond pas'), "$c " . json_encode($j));
[$c, $j] = http('GET', "$api/suivi-franchise/etat");
ok('GET etat, cockpit injoignable : joignable faux', $c === 200 && $j === ['actif' => false, 'cockpit' => ['joignable' => false, 'actif' => false, 'migration' => false]], "$c " . json_encode($j));
ok('refus : interrupteur jamais écrit, rien au journal d’audit', !isset($reg()['sf_apps_cockpit']) && $audits() === [], json_encode([$reg(), $audits()]));
$r = $reg(); $r['cockpit_api'] = $cockpitApi; file_put_contents($reglages, json_encode($r));
[$c, $j] = http('PUT', "$api/suivi-franchise/bascule", $admin, ['actif' => true]);
ok('allumage, cockpit prêt : accepté', $c === 200 && $j === ['ok' => true, 'actif' => true], "$c " . json_encode($j));
ok('allumage : sf_apps_cockpit = 1', ($reg()['sf_apps_cockpit'] ?? '') === '1');
$a = $audits();
ok('allumage : audit sf_bascule, par l’administrateur', count($a) === 1 && $a[0]['action'] === 'sf_bascule' && ($a[0]['detail']['actif'] ?? null) === true && $a[0]['par'] === 'Sam Admin', json_encode($a));
[$c, $j] = http('GET', "$api/suivi-franchise/etat");
ok('GET etat (basculé) : actif vrai', $c === 200 && ($j['actif'] ?? null) === true && ($j['cockpit']['actif'] ?? null) === true, "$c " . json_encode($j));
$r = $reg(); $r['cockpit_api'] = "$mort/api/cockpit"; file_put_contents($reglages, json_encode($r));
[$c, $j] = http('PUT', "$api/suivi-franchise/bascule", $admin, ['actif' => false]);
ok('retour au CRM, même cockpit injoignable : accepté', $c === 200 && $j === ['ok' => true, 'actif' => false], "$c " . json_encode($j));
ok('retour au CRM : sf_apps_cockpit = 0, audit', ($reg()['sf_apps_cockpit'] ?? '') === '0' && count($audits()) === 2 && ($audits()[1]['detail']['actif'] ?? null) === false);
[$c, $j] = http('PUT', "$api/suivi-franchise/bascule", [], ['actif' => false]);
ok('retour au CRM sans être administrateur : 403', $c === 403 && count($audits()) === 2);
$r = $reg(); $r['cockpit_api'] = $cockpitApi; file_put_contents($reglages, json_encode($r));

$pdo = new PDO("sqlite:$sqlite");
$pdo->exec("INSERT INTO crm_candidates (id, name, suivi_franchise_le) VALUES (8, 'Id Illisible', '2026-12-15 10:00:00'), (9, 'Id Nul', '2026-12-15 10:00:00')");
$pdo = null;
// La réponse du vrai cockpit (sf_dossier_lire) : id, etape, etapeNom, etapeIdx, total, ouverture, joursRestants, statut, lien.
$dossier6 = ['id' => 42, 'etape' => 2, 'etapeNom' => 'Bail', 'etapeIdx' => 1, 'total' => 4, 'ouverture' => '2027-03-01', 'joursRestants' => 75, 'statut' => 'ouvert', 'lien' => 'https://crm.test/app/#pin=123456'];
poser_etat(['actif' => true, 'migration' => true, 'dossiers' => ['6' => $dossier6, '7' => ['etape' => 1, 'etapeNom' => 'Accueil'],
    '8' => ['id' => '42'] + $dossier6, '9' => ['id' => 0] + $dossier6]]);
$page = 'http://127.0.0.1:' . $pc . '/suivi-franchise/';
[$c, $j] = http('GET', "$api/suivi-franchise/lien?cand=0", ['X-Test-Nom: Pierre Test']);
$u = (string) ($j['url'] ?? '');
ok('lien cand=0 : la page des dossiers, signée au nom du compte', $c === 200 && str_starts_with($u, $page . '?de=') && !str_contains($u, '#')
   && (cockpit_jeton_lire(de_du_lien($u), 'jeton-test', 600)['nom'] ?? '') === 'Pierre Test', "$c " . json_encode($j));
[$c, $j] = http('GET', "$api/suivi-franchise/lien?cand=5");
ok('lien d’une fiche pas passée : 404 pas_passe', $c === 404 && ($j['error'] ?? '') === 'pas_passe', "$c " . json_encode($j));
[$c, $j] = http('GET', "$api/suivi-franchise/lien?cand=99");
ok('lien d’une fiche inconnue : 404', $c === 404, "$c " . json_encode($j));
[$c, $j] = http('GET', "$api/suivi-franchise/lien?cand=6");
ok('lien d’une fiche passée : son dossier au cockpit', $c === 200 && str_starts_with((string) ($j['url'] ?? ''), $page . '?de=') && str_ends_with((string) ($j['url'] ?? ''), '#dossier?id=42'), "$c " . json_encode($j));
$d = recues(); $der = end($d) ?: [];
ok('lien : le n° du dossier demandé au cockpit (GET dossiers/6, jeton de service)', ($der['uri'] ?? '') === '/api/cockpit/formation/suivi-franchise/integration/dossiers/6'
   && ($der['jeton'] ?? null) === 'jeton-test', json_encode($der));
foreach (['8' => 'en texte', '9' => 'nul'] as $cand => $quoi) {
    [$c, $j] = http('GET', "$api/suivi-franchise/lien?cand=$cand");
    ok("lien, id $quoi : la page des dossiers", $c === 200 && str_starts_with((string) ($j['url'] ?? ''), $page . '?de=') && !str_contains((string) ($j['url'] ?? ''), '#'), "$c " . json_encode($j));
}
[$c, $j] = http('GET', "$api/suivi-franchise/lien?cand=7");
ok('lien, le cockpit ne donne pas le n° du dossier : la page des dossiers', $c === 200 && !str_contains((string) ($j['url'] ?? ''), '#'), "$c " . json_encode($j));
$r = $reg(); $r['cockpit_api'] = "$mort/api/cockpit"; file_put_contents($reglages, json_encode($r));
[$c, $j] = http('GET', "$api/suivi-franchise/lien?cand=6");
ok('lien, cockpit injoignable : la page des dossiers', $c === 200 && !str_contains((string) ($j['url'] ?? ''), '#'), "$c " . json_encode($j));
[$c, $j] = http('GET', "$api/suivi-franchise/inconnue");
ok('route inconnue : pas pour sf_suivi_route', $c === 404 && ($j['error'] ?? '') === 'not_found', "$c " . json_encode($j));
ok('sf_suivi_route : hors de /suivi-franchise/, null', sf_suivi_route('GET', '/settings', [], [], []) === null);
arreter($crm);
} finally {
    arreter($cockpit);
    array_map('unlink', glob("$dossier/*") ?: []);
    @rmdir($dossier);
}

echo "\n$reussis réussis, $rates ratés\n";
exit($rates === 0 ? 0 : 1);
