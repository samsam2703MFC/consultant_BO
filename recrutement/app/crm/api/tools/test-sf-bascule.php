<?php
/**
 * Tests de la bascule du Suivi franchisé (lib/sf_cockpit.php), sans Apache.
 *   php app/crm/api/tools/test-sf-bascule.php
 * Lance des `php -S` sur des ports libres : un faux cockpit (fixtures/faux-cockpit-integration.php, qui imite les
 * routes d'intégration) et l'entrée du CRM réduite aux routes /suivi-franchise/* (fixtures/crm-suivi-entree.php).
 * Le client du cockpit (sf_cockpit), la page et le lien signé sont aussi testés ici même, avec des doublures.
 * Le passage de relais (sf_passer, sf_rattraper, dépôt du contrat signé) se teste sur une base MariaDB locale
 * `crm_test` (SF_CRM_DSN, SF_CRM_USER, SF_CRM_PASS ; défaut : socket /run/mysqld, utilisateur sf/sf — `GRANT ALL ON
 * crm_test.* TO 'sf'@'localhost'`) : le test y recrée les seules tables qu'il lit.
 * Les lectures du CRM basculé (guide pré-ouverture, pack de signature, formateurs, réseau, recherche, « signé ») se
 * testent sur la même base, avec les vraies lib/guides.php, formation.php, reseau.php, recherche.php et newsletters.php
 * (nl_cockpit_base lit COCKPIT_BASE, posée par base()) : basculé, aucune table crm_cdn_* / crm_fmt_* n'est lue ni créée.
 * Ce que le CRM basculé demande au cockpit (effacement RGPD, « Recommencer », « Remettre au DIP », renommage) se teste
 * sur la VRAIE API (index.php chargée en bibliothèque, fixtures/crm-index-cli.php, un processus par appel) : même base,
 * par TCP (SF_CRM_HOST, SF_CRM_PORT ; défaut 127.0.0.1:3306).
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$REGLAGES = [];
$JETON = 'jeton-test';   // 'lève' = cles_jeton_service() lève une exception
$AUDIT = [];
function setting(string $k): ?string { global $REGLAGES; return $REGLAGES[$k] ?? null; }
function setting_put(string $k, string $v): void { global $REGLAGES; $REGLAGES[$k] = $v; }
$DB = null;               // la base des tests du passage de relais (MariaDB crm_test), sinon une base vide en mémoire
$USER = null;             // le compte « connecté » (crm_current_user)
function db(): PDO { global $DB; return $DB ??= new PDO('sqlite::memory:'); }
function crm_current_user(): ?array { global $USER; return $USER; }
function cles_jeton_service(PDO $pdo): string { global $JETON; if ($JETON === 'lève') throw new RuntimeException('base'); return $JETON; }
function audit_log(string $action, string $entityType = '', string $entityRef = '', $detail = null, ?array $actor = null): void { global $AUDIT; $AUDIT[] = $action; }
// Les fonctions d'index.php que lisent guides.php, formation.php et reseau.php (cas « lire »).
function doc_termes_lire(): array { return ['reseau' => []]; }
function doc_valeurs_lire(string $prospect): array
{
    $q = db()->prepare('SELECT var_key, valeur FROM crm_doc_valeurs WHERE prospect = ?');
    $q->execute([$prospect]);
    return $q->fetchAll(PDO::FETCH_KEY_PAIR);
}
function opp_ensure_market_columns(): void {}
function ensure_crm_marketing_schema(): void {}
function tr_hash(string $fr): string { return sha1($fr); }   // lib/traduction.php (qui tire lib/cles.php, doublée ici)
function crm_colonnes_garanties(string $table, array $cols): void { foreach ($cols as $d) { try { db()->exec("ALTER TABLE $table $d"); } catch (Throwable $e) { /* déjà là */ } } }
/** L'adresse du cockpit : la vraie nl_cockpit_base (lib/newsletters.php) la lit dans COCKPIT_BASE. */
function base(string $b): void { putenv('COCKPIT_BASE=' . $b); }
base('');
require __DIR__ . '/../lib/sf_cockpit.php';
require __DIR__ . '/../lib/projets.php';
require __DIR__ . '/../lib/legal.php';
require __DIR__ . '/../lib/newsletters.php';
require __DIR__ . '/../lib/manuel.php';
require __DIR__ . '/../lib/guides.php';
require __DIR__ . '/../lib/reseau.php';
require __DIR__ . '/../lib/recherche.php';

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
base($base);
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
foreach (['texte illisible (UTF-8 invalide)' => ['nom' => "Jos\xB1"], 'nombre impossible (NAN)' => ['n' => NAN]] as $quoi => $corps) {
    $r = sf_cockpit('POST', 'echo', $corps, 15);
    ok("corps $quoi : code 0 « corps »", $r === ['code' => 0, 'json' => null, 'erreur' => 'corps'], json_encode($r, JSON_PARTIAL_OUTPUT_ON_ERROR));
}
ok('corps que json_encode n’écrit pas : rien n’est parti', count(recues()) === $avant);

base($mort);
$t = microtime(true);
$r = sf_cockpit('GET', 'etat');
$duree = microtime(true) - $t;
ok('cockpit arrêté : code 0 « injoignable »', $r['code'] === 0 && $r['erreur'] === 'injoignable' && $r['json'] === null, json_encode($r));
ok('cockpit arrêté : en moins de 9 s', $duree < 9, sprintf('%.1f s', $duree));
base($base);
$t = microtime(true);
$r = sf_cockpit('GET', 'lent', null, 1);
$duree = microtime(true) - $t;
ok('cockpit trop lent : code 0 au délai donné', $r['code'] === 0 && $r['erreur'] === 'injoignable' && $duree < 2.5, sprintf('%.1f s %s', $duree, json_encode($r)));
ok('journal : méthode, chemin, code — sans corps', ($jl = (string) @file_get_contents("$dossier/journal-crm.log")) !== ''
   && str_contains($jl, 'crm sf-cockpit: GET etat → 200') && !str_contains($jl, 'Élise'), $jl);

echo "Page et lien signé\n";
base('http://185.180.206.46/consulant_bo/api/cockpit');
ok('page du Suivi franchisé', sf_page_cockpit() === 'http://185.180.206.46/consulant_bo/suivi-franchise/', sf_page_cockpit());
base('https://pilotage.example/api/cockpit/');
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

echo "Refus d'allumage : la cause\n";
base($base);
$e = sf_etat_cockpit();
ok('état : le code et l’erreur du cockpit', $e === ['joignable' => true, 'actif' => false, 'migration' => false, 'code' => 200, 'erreur' => null], json_encode($e));
$JETON = 'autre';
$e = sf_etat_cockpit();
ok('état, jeton refusé : code 401', $e['joignable'] === false && $e['code'] === 401 && $e['erreur'] === 'jeton de service', json_encode($e));
$r = sf_bascule_ecrire(true);
ok('allumage, jeton refusé (401) : la cause dite', ($r['_code'] ?? 0) === 409 && str_contains((string) ($r['message'] ?? ''), 'jeton de service refusé par le cockpit'), json_encode($r));
$JETON = 'lève';
$r = sf_bascule_ecrire(true);
ok('allumage, jeton illisible : la même cause', ($r['_code'] ?? 0) === 409 && str_contains((string) ($r['message'] ?? ''), 'jeton de service refusé par le cockpit'), json_encode($r));
$JETON = 'jeton-test';
base($mort);
$r = sf_bascule_ecrire(true);
ok('allumage, code 0 : « le cockpit ne répond pas »', ($r['_code'] ?? 0) === 409 && str_contains((string) ($r['message'] ?? ''), 'le cockpit ne répond pas'), json_encode($r));
base("$base/ailleurs");
$e = sf_etat_cockpit();
$r = sf_bascule_ecrire(true);
ok('allumage, cockpit qui répond 404 : le code HTTP dit', $e['code'] === 404 && ($r['_code'] ?? 0) === 409 && str_contains((string) ($r['message'] ?? ''), '404'), json_encode([$e, $r]));
ok('refus d’allumage : rien d’écrit', !isset($REGLAGES['sf_apps_cockpit']) && $AUDIT === [], json_encode([$REGLAGES, $AUDIT]));
base($base);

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
ok('GET etat (éteint) : actif faux, l’état du cockpit', $c === 200 && $j === ['actif' => false, 'cockpit' => ['joignable' => true, 'actif' => false, 'migration' => false, 'code' => 200, 'erreur' => null]], "$c " . json_encode($j));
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
ok('GET etat, cockpit injoignable : joignable faux, code 0 « injoignable »', $c === 200 && $j === ['actif' => false, 'cockpit' => ['joignable' => false, 'actif' => false, 'migration' => false, 'code' => 0, 'erreur' => 'injoignable']], "$c " . json_encode($j));
ok('refus : interrupteur jamais écrit, rien au journal d’audit', !isset($reg()['sf_apps_cockpit']) && $audits() === [], json_encode([$reg(), $audits()]));
$r = $reg(); $r['cockpit_api'] = $cockpitApi; file_put_contents($reglages, json_encode($r));
[$c, $j] = http('PUT', "$api/suivi-franchise/bascule", $admin, ['actif' => true]);
ok('allumage, cockpit prêt : accepté, avec le bilan du rattrapage', $c === 200 && ($j['ok'] ?? null) === true && ($j['actif'] ?? null) === true
   && is_int($j['rattrapage']['passes'] ?? null) && is_int($j['rattrapage']['echecs'] ?? null), "$c " . json_encode($j));
// La base de cette entrée n'a pas les colonnes que lit le rattrapage (closed, stage_idx…) : il lève, l'allumage tient.
ok('allumage, rattrapage qui lève : rattrapage.erreur dite, l’allumage tient', str_contains((string) ($j['rattrapage']['erreur'] ?? ''), 'rattrapage')
   && ($reg()['sf_apps_cockpit'] ?? '') === '1', "$c " . json_encode($j, JSON_UNESCAPED_UNICODE));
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
// Les colonnes que lit la pastille (`signe`, sf_signe_le) — après le cas « rattrapage qui lève », qui en a besoin absentes.
foreach (['stage_idx INTEGER NOT NULL DEFAULT 0', 'stage_dates TEXT NULL', 'closed INTEGER NOT NULL DEFAULT 0'] as $col) $pdo->exec("ALTER TABLE crm_candidates ADD COLUMN $col");
$pdo->exec("INSERT INTO crm_candidates (id, name, suivi_franchise_le) VALUES (8, 'Id Illisible', '2026-12-15 10:00:00'), (9, 'Id Nul', '2026-12-15 10:00:00'), (10, 'Marqué Sans Dossier', '2026-12-15 10:00:00')");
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
// La pastille de la fiche (GET /suivi-franchise/dossier?cand=) : le dossier au cockpit, gardé 60 s ; éteint, rien demandé.
$r = $reg(); $r['cockpit_api'] = $cockpitApi; file_put_contents($reglages, json_encode($r));
foreach ([5, 6, 7, 10] as $n) @unlink(sys_get_temp_dir() . '/atelierby-sf-dossier-' . substr(sha1(realpath(__DIR__ . '/../lib') . '|' . $n), 0, 24) . '.json');   // un passage précédent
$avant = count(recues());
[$c, $j] = http('GET', "$api/suivi-franchise/dossier?cand=6");
ok('dossier, éteint : {passe: false}, rien demandé au cockpit', $c === 200 && $j === ['passe' => false] && count(recues()) === $avant, "$c " . json_encode($j));
$r = $reg(); $r['sf_apps_cockpit'] = '1'; file_put_contents($reglages, json_encode($r));
[$c, $j] = http('GET', "$api/suivi-franchise/dossier?cand=abc");
ok('dossier, cand illisible : 422', $c === 422, "$c " . json_encode($j));
[$c, $j] = http('GET', "$api/suivi-franchise/dossier?cand=6");
ok('dossier basculé : l’étape, le total, l’ouverture et J-n du cockpit', $c === 200 && $j === ['passe' => true, 'id' => 42, 'etape' => 2, 'etapeNom' => 'Bail', 'total' => 4,
    'ouverture' => '2027-03-01', 'joursRestants' => 75, 'statut' => 'ouvert'], "$c " . json_encode($j));
ok('dossier : jamais le lien de l’application (PIN) dans la réponse', !isset($j['lien']));
$avant = count(recues());
[$c, $j] = http('GET', "$api/suivi-franchise/dossier?cand=5");
ok('dossier, fiche pas marquée : {passe: false, signe}, rien demandé au cockpit', $c === 200 && $j === ['passe' => false, 'signe' => false] && count(recues()) === $avant, "$c " . json_encode($j));
[$c, $j] = http('GET', "$api/suivi-franchise/dossier?cand=10");
ok('dossier, fiche marquée que le cockpit n’a pas (404) : {passe: false, signe}', $c === 200 && $j === ['passe' => false, 'signe' => false] && count(recues()) === $avant + 1, "$c " . json_encode($j));
[$c, $j] = http('GET', "$api/suivi-franchise/dossier?cand=99");
ok('dossier, fiche inconnue : 404', $c === 404 && ($j['error'] ?? '') === 'introuvable', "$c " . json_encode($j));
$r = $reg(); $r['cockpit_api'] = "$mort/api/cockpit"; file_put_contents($reglages, json_encode($r));
[$c, $j] = http('GET', "$api/suivi-franchise/dossier?cand=6");
ok('dossier, cockpit muet dans les 60 s : la réponse gardée', $c === 200 && ($j['etapeNom'] ?? '') === 'Bail', "$c " . json_encode($j));
[$c, $j] = http('GET', "$api/suivi-franchise/dossier?cand=7");
ok('dossier, cockpit muet et rien de gardé : 502 suivi_franchise_injoignable', $c === 502 && ($j['error'] ?? '') === 'suivi_franchise_injoignable', "$c " . json_encode($j));
$r = $reg(); $r['sf_apps_cockpit'] = '0'; file_put_contents($reglages, json_encode($r));

// Ce que PHP voit de la requête (le contrôle d'avant la bascule) : https, l'adresse du client, un X-Forwarded-For.
$avant = count(recues());
[$c, $j] = http('GET', "$api/suivi-franchise/diag");
ok('GET diag sans être administrateur : 403', $c === 403 && ($j['error'] ?? '') === 'forbidden', "$c " . json_encode($j));
[$c, $j] = http('GET', "$api/suivi-franchise/diag", $admin);
ok('GET diag (administrateur) : https faux, adresse vue, pas de proxy', $c === 200 && $j === ['https' => false, 'remoteAddr' => '127.0.0.1', 'proxy' => false], "$c " . json_encode($j));
[$c, $j] = http('GET', "$api/suivi-franchise/diag", array_merge($admin, ['X-Forwarded-For: 203.0.113.9']));
ok('GET diag, X-Forwarded-For reçu : proxy vrai, l’adresse reste celle de PHP', $c === 200 && $j === ['https' => false, 'remoteAddr' => '127.0.0.1', 'proxy' => true], "$c " . json_encode($j));
ok('GET diag : rien demandé au cockpit', count(recues()) === $avant);
ok('GET diag : seulement en GET', http('POST', "$api/suivi-franchise/diag", $admin, [])[0] === 404);

[$c, $j] = http('GET', "$api/suivi-franchise/inconnue");
ok('route inconnue : pas pour sf_suivi_route', $c === 404 && ($j['error'] ?? '') === 'not_found', "$c " . json_encode($j));
ok('sf_suivi_route : hors de /suivi-franchise/, null', sf_suivi_route('GET', '/settings', [], [], []) === null);
arreter($crm);

echo "Passage de relais (MariaDB crm_test)\n";
$dsn = getenv('SF_CRM_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=crm_test;charset=utf8mb4';
$dbu = getenv('SF_CRM_USER') ?: 'sf';
$dbp = getenv('SF_CRM_PASS') ?: 'sf';
try {
    $DB = new PDO($dsn, $dbu, $dbp, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (Throwable $e) {
    ok('base crm_test joignable (GRANT ALL ON crm_test.* TO sf, ou SF_CRM_DSN)', false, $e->getMessage());
    throw new RuntimeException('base crm_test injoignable');
}
foreach (['crm_settings', 'crm_stages', 'crm_candidates', 'crm_cd_opportunities', 'crm_documents', 'crm_messages', 'crm_doc_valeurs'] as $t) $DB->exec("DROP TABLE IF EXISTS $t");
$DB->exec('CREATE TABLE crm_settings (skey VARCHAR(80) PRIMARY KEY, svalue TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$DB->exec('CREATE TABLE crm_stages (id INT AUTO_INCREMENT PRIMARY KEY, position INT NOT NULL, name VARCHAR(160) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$DB->exec("CREATE TABLE crm_candidates (id INT UNSIGNED PRIMARY KEY, name VARCHAR(160) NOT NULL, email VARCHAR(190) NULL, phone VARCHAR(60) NOT NULL DEFAULT '',
    lang VARCHAR(2) NOT NULL DEFAULT 'fr', zone VARCHAR(160) NOT NULL DEFAULT '', opp_id INT UNSIGNED NULL, stage_idx INT UNSIGNED NOT NULL DEFAULT 0,
    closed TINYINT(1) NOT NULL DEFAULT 0, closure_reason VARCHAR(120) NULL, stage_dates TEXT NULL, suivi_franchise_le DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$DB->exec('CREATE TABLE crm_cd_opportunities (id INT UNSIGNED PRIMARY KEY, city VARCHAR(120) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$DB->exec("CREATE TABLE crm_documents (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255) NOT NULL, prospect VARCHAR(160) NULL, stage_label VARCHAR(160) NULL,
    status VARCHAR(20) NULL, body MEDIUMTEXT NULL, file_path VARCHAR(255) NULL, mime VARCHAR(100) NULL, source_kind VARCHAR(20) NULL, created_by VARCHAR(160) NULL,
    piece VARCHAR(40) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$DB->exec("CREATE TABLE crm_messages (id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(160) NULL, direction VARCHAR(10) NOT NULL, channel VARCHAR(10) NOT NULL,
    subject VARCHAR(255) NULL, body TEXT NULL, status VARCHAR(20) NULL, tags VARCHAR(255) NULL, created_by VARCHAR(160) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$DB->exec('CREATE TABLE crm_doc_valeurs (prospect VARCHAR(160) NOT NULL, var_key VARCHAR(80) NOT NULL, valeur TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$DB->exec("INSERT INTO crm_settings (skey, svalue) VALUES ('state_rev', '40')");
$DB->exec("INSERT INTO crm_stages (position, name) VALUES (0, 'Dossier reçu'), (1, 'DIP'), (2, 'Signature du contract'), (3, 'Formation')");
$DB->exec("INSERT INTO crm_cd_opportunities (id, city) VALUES (4, 'Tubize')");
$fiche = $DB->prepare('INSERT INTO crm_candidates (id, name, email, phone, lang, zone, opp_id, stage_idx, closed, stage_dates) VALUES (?,?,?,?,?,?,?,?,?,?)');
foreach ([
    [21, 'Anne Valide', 'anne@test.be', '+32 470 00 00 21', 'nl', 'Tubize', 4, 3, 0, '{"1":"2026-11-02 10:00:00","2":"2026-12-10 12:00:00"}'],
    [22, 'Bruno Date', 'bruno@test.be', '', 'fr', 'Hannut — Place X', null, 2, 0, '{"2":"2026-12-12 09:30:00"}'],
    [23, 'Chloé Pièce', null, '', 'fr', 'Hannut — rue des Champs', null, 2, 0, null],
    [24, 'Denis Pas Signé', 'denis@test.be', '', 'fr', 'Dour', null, 2, 0, '{"1":"2026-11-01 10:00:00"}'],
    [25, 'Émile Arrêté', 'emile@test.be', '', 'fr', 'Dour', null, 3, 1, '{"2":"2026-12-01 10:00:00"}'],
    [26, 'Homonyme Test', null, '', 'fr', '', null, 3, 0, null],
    [27, 'Ancien Dossier', null, '', 'en', '', null, 3, 0, null],
    [28, 'Déjà Refusé', null, '', 'fr', '', null, 3, 0, null],
    [29, 'Countdown Existant', null, '', 'fr', '', null, 3, 0, null],
    [30, 'Rattrapé Test', null, '', 'fr', '', null, 3, 0, null],
    [31, 'Gaëlle Docusign', null, '', 'fr', 'Dour', null, 2, 0, null],
    [32, 'Hugo Docusign', null, '', 'fr', 'Dour', null, 2, 0, null],
    [33, 'Inès Valider', null, '', 'fr', 'Dour', null, 2, 0, '{"1":"2026-11-03 10:00:00"}'],
    [34, 'Jules Rejeu', null, '', 'fr', 'Dour', null, 3, 0, null],
    [35, 'Karim Route', null, '', 'fr', 'Dour', null, 2, 0, null],
] as $f) $fiche->execute($f);
$DB->exec("INSERT INTO crm_documents (name, prospect, piece, created_at) VALUES ('Chloé Pièce DIP - Contrat - DocuSign', 'Chloé Pièce', 'contrat-docusign', '2026-12-14 15:20:00')");
$rev = fn (): int => (int) $DB->query("SELECT svalue FROM crm_settings WHERE skey = 'state_rev'")->fetchColumn();
$marque = function (int $id) use ($DB): ?string { $q = $DB->prepare('SELECT suivi_franchise_le FROM crm_candidates WHERE id = ?'); $q->execute([$id]); $v = $q->fetchColumn(); return $v === false ? null : $v; };
$notes = function (string $nom) use ($DB): array { $q = $DB->prepare("SELECT subject, body, tags, created_by, direction, channel FROM crm_messages WHERE prospect = ? AND tags = 'Suivi franchisé'"); $q->execute([$nom]); return $q->fetchAll(); };
/** Les passages de relais reçus par le faux cockpit : [candId => [corps décodés…]]. */
$passages = function (): array {
    $out = [];
    foreach (recues() as $r) if (($r['methode'] ?? '') === 'POST' && str_ends_with((string) ($r['uri'] ?? ''), '/integration/dossiers')) {
        $c = json_decode((string) $r['corps'], true);
        $out[(int) ($c['candId'] ?? 0)][] = $c + ['_jeton' => $r['jeton']];
    }
    return $out;
};
$maj_etat = function (array $patch) use ($etat): void { $e = json_decode((string) file_get_contents($etat), true) ?: []; file_put_contents($etat, json_encode(array_replace($e, $patch))); };
// Jules Rejeu : le cockpit a déjà son dossier (un premier passage dont l'écriture au CRM a raté) — il répondra `cree` faux.
file_put_contents($etat, json_encode(['actif' => true, 'migration' => true, 'recus' => ['34' => ['id' => 134, 'pin' => '400034', 'countdownId' => 934]]]));
base($base);
$JETON = 'jeton-test';
$REGLAGES = ['crm_public_url' => 'https://crm.test/crm'];
$USER = ['id' => 3, 'name' => 'Sam Connecté', 'role' => 'consultant'];

$r = sf_passer(21, 'Pierre Test');
ok('éteint : « eteint », rien ne part', ($r['ok'] ?? null) === false && ($r['erreur'] ?? '') === 'eteint' && $passages() === [] && $marque(21) === null, json_encode($r));
ok('éteint : sf_rattraper ne fait rien', sf_rattraper() === ['passes' => 0, 'echecs' => 0] && $passages() === []);
ok('éteint : le passage horaire ne fait rien', sf_rattrapage_passe() === null && !isset($REGLAGES['sf_rattrapage_last']) && $passages() === []);

$r = sf_passer(33, 'Pierre Test', true);
$dates33 = fn (): array => json_decode((string) $DB->query('SELECT stage_dates FROM crm_candidates WHERE id = 33')->fetchColumn(), true) ?: [];
ok('éteint, avec valider : rien n’est posé', ($r['erreur'] ?? '') === 'eteint' && !isset($dates33()['2']), json_encode($dates33()));

$REGLAGES['sf_apps_cockpit'] = '1';
// La pastille d'une fiche pas encore passée : `signe` = la règle du passage (date de Signature, étape au-delà, pièce
// DocuSign) — la fiche propose alors « Envoyer au Suivi franchisé » ; rien n'est demandé au cockpit.
$avantN = count(recues());
$sg = fn (int $id) => sf_dossier_pastille($id);
ok('pastille, étape au-delà de Signature : signe vrai', $sg(21) === ['passe' => false, 'signe' => true], json_encode($sg(21)));
ok('pastille, contrat signé (DocuSign) déposé, étape avant : signe vrai', $sg(23) === ['passe' => false, 'signe' => true], json_encode($sg(23)));
ok('pastille, à la Signature sans date ni pièce : signe faux', $sg(24) === ['passe' => false, 'signe' => false], json_encode($sg(24)));
ok('pastille, dossier arrêté : signe faux', $sg(25) === ['passe' => false, 'signe' => false], json_encode($sg(25)));
ok('pastille, fiche pas marquée : rien demandé au cockpit', count(recues()) === $avantN);
$rev0 = $rev();
$r = sf_passer(21, 'Pierre Test');
$p = $passages();
ok('basculé, signée : ok, id, pin, lien, créé', ($r['ok'] ?? null) === true && $r['id'] === 121 && $r['pin'] === '400021' && $r['lien'] === 'https://crm.test/crm/app/#pin=400021' && $r['cree'] === true, json_encode($r));
$corps21 = $p[21][0] ?? [];
$jeton21 = $corps21['_jeton'] ?? null;
unset($corps21['_jeton']);
ok('corps reçu par le cockpit : les champs du passage, rien d’autre', $corps21 === ['candId' => 21, 'nom' => 'Anne Valide', 'email' => 'anne@test.be', 'telephone' => '+32 470 00 00 21',
    'lang' => 'nl', 'oppId' => 4, 'ville' => 'Tubize', 'consultant' => 'Pierre Test', 'signeLe' => '2026-12-10', 'crmUrl' => 'https://crm.test/crm'], json_encode($corps21, JSON_UNESCAPED_UNICODE));
ok('passage : avec le jeton de service', $jeton21 === 'jeton-test');
ok('passage : suivi_franchise_le posé', $marque(21) !== null && strtotime((string) $marque(21)) > time() - 120, (string) $marque(21));
$n = $notes('Anne Valide');
ok('passage : une note « Passé au Suivi franchisé » au fil, par Pierre Test', count($n) === 1 && $n[0]['subject'] === 'Passé au Suivi franchisé' && $n[0]['created_by'] === 'Pierre Test'
   && $n[0]['channel'] === 'note' && $n[0]['direction'] === 'sortant', json_encode($n, JSON_UNESCAPED_UNICODE));
ok('passage : state_rev + 1', $rev() === $rev0 + 1, $rev0 . ' → ' . $rev());
$le21 = $marque(21);
sleep(1);
$r = sf_passer(21, 'Pierre Test');
ok('rejoué : même id et pin, cree faux', ($r['ok'] ?? null) === true && $r['id'] === 121 && $r['pin'] === '400021' && $r['cree'] === false, json_encode($r));
ok('rejoué : pas de seconde note, date gardée, state_rev inchangé', count($notes('Anne Valide')) === 1 && $marque(21) === $le21 && $rev() === $rev0 + 1);

$r = sf_passer(22);
$c22 = $passages()[22][0] ?? [];
ok('Signature validée sur la fiche (date posée, étape inchangée) : passé', ($r['ok'] ?? null) === true && ($c22['signeLe'] ?? '') === '2026-12-12', json_encode([$r, $c22]));
ok('sans $par : le compte connecté, la ville du lieu saisi, oppId nul', ($c22['consultant'] ?? '') === 'Sam Connecté' && ($c22['ville'] ?? '') === 'Hannut' && array_key_exists('oppId', $c22) && $c22['oppId'] === null
   && ($notes('Bruno Date')[0]['created_by'] ?? '') === 'Sam Connecté', json_encode($c22, JSON_UNESCAPED_UNICODE));
$r = sf_passer(23, 'Pierre Test');
$c23 = $passages()[23][0] ?? [];
ok('contrat signé (DocuSign) déposé : passé, signeLe = date de la pièce', ($r['ok'] ?? null) === true && ($c23['signeLe'] ?? '') === '2026-12-14', json_encode([$r, $c23]));
$r = sf_passer(27, 'Pierre Test');
$c27 = $passages()[27][0] ?? [];
ok('dossier d’avant (étape passée, aucune date) : signeLe = aujourd’hui', ($r['ok'] ?? null) === true && ($c27['signeLe'] ?? '') === date('Y-m-d') && ($c27['lang'] ?? '') === 'en', json_encode([$r, $c27]));
ok('note : la date de signature citée quand elle vient de la fiche (Signature validée)', str_contains((string) ($notes('Anne Valide')[0]['body'] ?? ''), 'contrat signé le 10/12/2026'),
   json_encode($notes('Anne Valide'), JSON_UNESCAPED_UNICODE));
ok('note : la date de signature citée quand elle vient de la pièce DocuSign', str_contains((string) ($notes('Chloé Pièce')[0]['body'] ?? ''), 'contrat signé le 14/12/2026'),
   json_encode($notes('Chloé Pièce'), JSON_UNESCAPED_UNICODE));
ok('note : dossier d’avant (date par défaut) — « Passé au Suivi franchisé », sans date de signature', ($notes('Ancien Dossier')[0]['subject'] ?? '') === 'Passé au Suivi franchisé'
   && !str_contains((string) ($notes('Ancien Dossier')[0]['body'] ?? ''), 'contrat signé'), json_encode($notes('Ancien Dossier'), JSON_UNESCAPED_UNICODE));

$avantN = count(recues());
$r = sf_passer(33, 'Pierre Test');
ok('étape courante Signature, ni date ni pièce, sans valider : 409 pas_signe, rien ne part', ($r['erreur'] ?? '') === 'pas_signe' && ($r['code'] ?? 0) === 409
   && !isset($dates33()['2']) && count(recues()) === $avantN, json_encode($r));
$revV = $rev();
$r = sf_passer(33, 'Pierre Test', true);
$c33 = $passages()[33][0] ?? [];
ok('avec valider : la date de Signature posée (aujourd’hui), puis passé', ($r['ok'] ?? null) === true && str_starts_with((string) ($dates33()['2'] ?? ''), date('Y-m-d'))
   && ($dates33()['1'] ?? '') === '2026-11-03 10:00:00' && ($c33['signeLe'] ?? '') === date('Y-m-d') && $marque(33) !== null, json_encode([$r, $dates33()]));
ok('avec valider : state_rev + 2 (la date, puis la marque), une note', $rev() === $revV + 2 && count($notes('Inès Valider')) === 1, $revV . ' → ' . $rev());
$d33 = $dates33()['2'];
sleep(1);
sf_passer(33, 'Pierre Test', true);
ok('avec valider, date déjà posée : gardée', $dates33()['2'] === $d33);
$r = sf_passer(21, 'Pierre Test', true);
ok('avec valider, étape au-delà de Signature : aucune date ajoutée', ($r['ok'] ?? null) === true
   && json_decode((string) $DB->query('SELECT stage_dates FROM crm_candidates WHERE id = 21')->fetchColumn(), true) === ['1' => '2026-11-02 10:00:00', '2' => '2026-12-10 12:00:00']);

$r = sf_passer(34, 'Pierre Test');
ok('rejeu après une écriture ratée au CRM (cockpit : cree faux) : marqué, la note écrite une fois', ($r['ok'] ?? null) === true && $r['cree'] === false && $r['id'] === 134
   && $marque(34) !== null && count($notes('Jules Rejeu')) === 1, json_encode([$r, $notes('Jules Rejeu')]));
sf_passer(34, 'Pierre Test');
ok('rejeu suivant : pas de seconde note', count($notes('Jules Rejeu')) === 1);

$avant = count(recues());
foreach ([24 => 'pas signée', 25 => 'arrêtée'] as $id => $quoi) {
    $r = sf_passer($id, 'Pierre Test');
    ok("fiche $quoi : 409 pas_signe, rien ne part", ($r['ok'] ?? null) === false && ($r['code'] ?? 0) === 409 && ($r['erreur'] ?? '') === 'pas_signe' && ($r['message'] ?? '') !== '' && $marque($id) === null, json_encode($r));
}
$r = sf_passer(999, 'Pierre Test');
ok('fiche inconnue : 404', ($r['ok'] ?? null) === false && ($r['code'] ?? 0) === 404, json_encode($r));
ok('refus du CRM : aucune requête au cockpit', count(recues()) === $avant);

$maj_etat(['refus' => ['26' => [409, 'homonyme'], '29' => [409, 'countdown_existant']]]);
$rev1 = $rev();
$r = sf_passer(26, 'Pierre Test');
ok('cockpit 409 homonyme : le message en clair', ($r['ok'] ?? null) === false && ($r['code'] ?? 0) === 409 && ($r['erreur'] ?? '') === 'homonyme'
   && str_starts_with((string) ($r['message'] ?? ''), 'Deux dossiers portent ce nom dans le Suivi franchisé'), json_encode($r, JSON_UNESCAPED_UNICODE));
ok('homonyme : pas de marque, pas de note, state_rev inchangé', $marque(26) === null && $notes('Homonyme Test') === [] && $rev() === $rev1);
$r = sf_passer(29, 'Pierre Test');
ok('cockpit 409 countdown_existant : le message le dit', ($r['erreur'] ?? '') === 'countdown_existant' && str_contains((string) ($r['message'] ?? ''), 'countdown') && $marque(29) === null, json_encode($r, JSON_UNESCAPED_UNICODE));
$refus = json_decode((string) ($REGLAGES['sf_rattrapage_refus'] ?? ''), true);
ok('refus 409 gardés dans sf_rattrapage_refus', $refus === ['26' => 'homonyme', '29' => 'countdown_existant'], (string) ($REGLAGES['sf_rattrapage_refus'] ?? ''));
foreach (['crm_url' => 'adresse', 'inactif' => 'allumé'] as $err => $mot) {
    $maj_etat(['refus' => ['30' => [409, $err]]]);
    $r = sf_passer(30, 'Pierre Test');
    ok("cockpit 409 $err : un message en clair", ($r['erreur'] ?? '') === $err && str_contains((string) ($r['message'] ?? ''), $mot), json_encode($r, JSON_UNESCAPED_UNICODE));
    ok("cockpit 409 $err (refus global) : rien n’est gardé pour la fiche", !isset(json_decode((string) ($REGLAGES['sf_rattrapage_refus'] ?? '{}'), true)['30']), (string) ($REGLAGES['sf_rattrapage_refus'] ?? ''));
}
$maj_etat(['refus' => ['26' => [409, 'homonyme'], '29' => [409, 'countdown_existant']]]);
$REGLAGES['sf_rattrapage_refus'] = json_encode(['26' => 'homonyme', '29' => 'countdown_existant']);
base($mort);
$r = sf_passer(30, 'Pierre Test');
ok('cockpit arrêté : « injoignable », pas de marque', ($r['ok'] ?? null) === false && ($r['erreur'] ?? '') === 'injoignable' && ($r['code'] ?? 0) === 502
   && str_contains((string) ($r['message'] ?? ''), 'ne répond pas') && $marque(30) === null, json_encode($r, JSON_UNESCAPED_UNICODE));
ok('cockpit arrêté : pas gardé comme refus', !isset(json_decode((string) $REGLAGES['sf_rattrapage_refus'], true)['30']));
base($base);

echo "Rattrapage\n";
$REGLAGES['sf_rattrapage_refus'] = json_encode(['26' => 'homonyme', '28' => 'homonyme', '29' => 'countdown_existant']);
$avantP = $passages();
$r = sf_rattraper();
$apres = $passages();
$nouveaux = array_keys(array_filter($apres, fn ($l, $k) => count($l) > count($avantP[$k] ?? []), ARRAY_FILTER_USE_BOTH));
sort($nouveaux);
ok('rattrapage : la fiche signée passe, les refus 409 et les non signées sont laissés', $r === ['passes' => 1, 'echecs' => 0] && $nouveaux === [30], json_encode([$r, $nouveaux]));
ok('rattrapage : 30 marqué, 26 / 28 / 29 pas demandés', $marque(30) !== null && $marque(28) === null && !isset($apres[28]) && count($apres[26] ?? []) === count($avantP[26] ?? []), json_encode(array_keys($apres)));
for ($i = 40; $i < 52; $i++) $DB->exec("INSERT INTO crm_candidates (id, name, stage_idx) VALUES ($i, 'Lot $i', 3)");
$maj_etat(['refusTous' => [503, 'occupe']]);
$avantN = count(recues());
$r = sf_rattraper();
ok('rattrapage : 10 au plus par passage ; un 503 compte en échec', $r === ['passes' => 0, 'echecs' => 10] && count(recues()) - $avantN === 10, json_encode($r));
ok('rattrapage : un 503 n’est pas gardé comme refus (retenté au passage suivant)', array_keys(json_decode((string) $REGLAGES['sf_rattrapage_refus'], true)) === [26, 28, 29], (string) $REGLAGES['sf_rattrapage_refus']);
foreach (['inactif', 'crm_url'] as $err) {
    $maj_etat(['refusTous' => [409, $err]]);
    $refusAvant = $REGLAGES['sf_rattrapage_refus'];
    $avantN = count(recues());
    $r = sf_rattraper();
    ok("rattrapage, cockpit 409 $err : le lot s’arrête à la première fiche", $r === ['passes' => 0, 'echecs' => 1] && count(recues()) - $avantN === 1, json_encode($r));
    ok("rattrapage, cockpit 409 $err : rien n’est gardé", $REGLAGES['sf_rattrapage_refus'] === $refusAvant, (string) $REGLAGES['sf_rattrapage_refus']);
}
base($mort);
$r = sf_rattraper();
ok('rattrapage, cockpit arrêté : le lot s’arrête à la première fiche', $r === ['passes' => 0, 'echecs' => 1], json_encode($r));
base($base);
$maj_etat(['refusTous' => null, 'refus' => []]);

$REGLAGES['sf_rattrapage_last'] = date('Y-m-d H:i:s', time() - 600);
$avantN = count(recues());
ok('passage horaire : moins d’une heure après le dernier, rien', sf_rattrapage_passe() === null && count(recues()) === $avantN);
$REGLAGES['sf_rattrapage_last'] = date('Y-m-d H:i:s', time() - 3700);
$r = sf_rattrapage_passe();
ok('passage horaire : une heure après, le rattrapage tourne et se date', is_array($r) && $r['passes'] === 10 && strtotime((string) $REGLAGES['sf_rattrapage_last']) > time() - 60, json_encode($r));
ok('cockpit qui accepte de nouveau : la fiche refusée en « inactif » passe', $marque(40) !== null);
ok('le refus homonyme reste gardé, sa fiche n’a pas été demandée', isset(json_decode((string) $REGLAGES['sf_rattrapage_refus'], true)['26']) && $marque(26) === null);

$r = sf_passer(26, 'Pierre Test');
ok('bouton : un refus 409 se retente à la main ; réussi, la fiche sort des refus', ($r['ok'] ?? null) === true && $marque(26) !== null && !isset(json_decode((string) $REGLAGES['sf_rattrapage_refus'], true)['26']), (string) $REGLAGES['sf_rattrapage_refus']);

echo "Contrat signé (DocuSign) déposé\n";
$uploads = __DIR__ . '/../../uploads';
$uploadsAvant = [is_dir($uploads), is_dir("$uploads/documents")];
foreach (['legal_schema_v' => '4', 'legal_docs_2026_10' => 'x', 'legal_contrat_2026_10' => 'x', 'legal_serie_2026_11' => 'x', 'legal_serie_17_20_2026_11' => 'x',
          'legal_serie_19_2026_12' => 'x', 'legal_serie_20_2026_12' => 'x', 'legal_annexe5_2026_11' => 'x', 'legal_krs_2026_11' => 'x'] as $k => $v) $REGLAGES[$k] = $v;
/** Dépose un contrat signé (un seul morceau) au nom de $nom, comme l'écran (legal_piece_deposer). */
$deposer = function (string $nom) use ($dossier): array {
    $f = "$dossier/contrat.pdf";
    file_put_contents($f, "%PDF-1.4\n% contrat\n%%EOF\n");
    $_POST = ['prospect' => $nom, 'piece' => 'contrat-docusign', 'id' => bin2hex(random_bytes(16)), 'n' => '0', 'total' => '1', 'taille' => (string) filesize($f)];
    $_FILES = ['morceau' => ['tmp_name' => $f, 'error' => UPLOAD_ERR_OK]];
    return legal_piece_deposer('Pierre Test');
};
$REGLAGES['sf_apps_cockpit'] = '0';
$avantN = count(recues());
$r = $deposer('Gaëlle Docusign');
ok('éteint : le dépôt réussit, rien ne part au cockpit', ($r['ok'] ?? null) === true && !isset($r['suivi']) && count(recues()) === $avantN && $marque(31) === null, json_encode($r));
$REGLAGES['sf_apps_cockpit'] = '1';
$r = $deposer('Gaëlle Docusign');
$c31 = end($passages()[31]) ?: [];
ok('basculé : le dépôt passe le dossier au Suivi franchisé', ($r['ok'] ?? null) === true && ($r['suivi']['ok'] ?? null) === true && $marque(31) !== null
   && ($c31['consultant'] ?? '') === 'Pierre Test' && ($c31['signeLe'] ?? '') === date('Y-m-d'), json_encode([$r, $c31]));
base($mort);
$r = $deposer('Hugo Docusign');
ok('basculé, cockpit arrêté : le dépôt réussit quand même, dossier pas marqué', ($r['ok'] ?? null) === true && ($r['suivi']['ok'] ?? null) === false && $marque(32) === null, json_encode($r));
base($base);
$q = $DB->query("SELECT COUNT(*) FROM crm_documents WHERE piece = 'contrat-docusign' AND prospect IN ('Gaëlle Docusign', 'Hugo Docusign')");
ok('les trois pièces sont enregistrées', (int) $q->fetchColumn() === 3);
$_POST = []; $_FILES = [];

echo "Route POST /suivi-franchise/passer\n";
$reglages2 = "$dossier/reglages2.json";
file_put_contents($reglages2, json_encode(['cockpit_api' => "$base/api/cockpit", 'crm_public_url' => 'https://crm.test/crm', 'sf_apps_cockpit' => '1']));
$pe2 = port_libre();
$crm2 = lancer($pe2, __DIR__ . '/fixtures/crm-suivi-entree.php', ['SF_FAUX_JETON' => 'jeton-test', 'SF_FAUX_REGLAGES' => $reglages2, 'SF_FAUX_AUDIT' => $audit,
    'SF_FAUX_DSN' => $dsn, 'SF_FAUX_DB_USER' => $dbu, 'SF_FAUX_DB_PASS' => $dbp]);
$api2 = "http://127.0.0.1:$pe2/crm/api";
[$c, $j] = http('POST', "$api2/suivi-franchise/passer", ['X-Test-Nom: Lucie Route'], ['cand' => 32]);
$c32 = end($passages()[32]) ?: [];
ok('route : 200 et le dossier passé, au nom du compte connecté', $c === 200 && ($j['ok'] ?? null) === true && ($j['id'] ?? 0) === 132 && ($c32['consultant'] ?? '') === 'Lucie Route' && $marque(32) !== null, "$c " . json_encode($j));
[$c, $j] = http('POST', "$api2/suivi-franchise/passer", [], ['cand' => 24]);
ok('route : fiche pas signée → 409 pas_signe', $c === 409 && ($j['erreur'] ?? '') === 'pas_signe', "$c " . json_encode($j));
[$c, $j] = http('POST', "$api2/suivi-franchise/passer", [], ['cand' => 35]);
ok('route : étape Signature sans date, sans valider → 409 pas_signe', $c === 409 && ($j['erreur'] ?? '') === 'pas_signe', "$c " . json_encode($j));
[$c, $j] = http('POST', "$api2/suivi-franchise/passer", [], ['cand' => 35, 'valider' => true]);
$d35 = json_decode((string) $DB->query('SELECT stage_dates FROM crm_candidates WHERE id = 35')->fetchColumn(), true) ?: [];
ok('route : valider → date de Signature posée, dossier passé', $c === 200 && ($j['ok'] ?? null) === true && str_starts_with((string) ($d35['2'] ?? ''), date('Y-m-d')) && $marque(35) !== null, "$c " . json_encode([$j, $d35]));
[$c, $j] = http('POST', "$api2/suivi-franchise/passer", [], ['cand' => 'x']);
ok('route : cand illisible → 422', $c === 422, "$c " . json_encode($j));
file_put_contents($reglages2, json_encode(['cockpit_api' => "$base/api/cockpit", 'sf_apps_cockpit' => '0']));
$avantN = count(recues());
[$c, $j] = http('POST', "$api2/suivi-franchise/passer", [], ['cand' => 21]);
ok('route éteinte : 409 « eteint », aucune requête', $c === 409 && ($j['erreur'] ?? '') === 'eteint' && count(recues()) === $avantN, "$c " . json_encode($j));
arreter($crm2);
$jl = (string) @file_get_contents("$dossier/journal-crm.log");
ok('journal : « POST dossiers → 200 », sans nom ni e-mail', str_contains($jl, 'crm sf-cockpit: POST dossiers → 200') && !str_contains($jl, 'Anne') && !str_contains($jl, '@test.be'), $jl);
echo "Arrêter / Rouvrir une fiche passée (POST /suivi-franchise/statut)\n";
/** Les PUT dossiers/{n} reçus par le faux cockpit depuis $depuis : [chemin, corps décodé]. */
$puts = fn (int $depuis): array => array_values(array_map(fn ($x) => [preg_replace('#^.*/integration/#', '', (string) $x['uri']), json_decode((string) $x['corps'], true)],
    array_filter(array_slice(recues(), $depuis), fn ($x) => ($x['methode'] ?? '') === 'PUT')));
$maj_etat(['existants' => ['21']]);
$REGLAGES['sf_apps_cockpit'] = '0';
$n = count(recues());
$r = sf_statut_fiche(21, 'arrete', 'Projet abandonné', 'Pierre Test');
ok('statut éteint : rien demandé, le CRM arrête comme avant', $r === ['ok' => true, 'cockpit' => false] && count(recues()) === $n, json_encode($r));
$REGLAGES['sf_apps_cockpit'] = '1';
$r = sf_statut_fiche(24, 'arrete', 'Projet abandonné', 'Pierre Test');
ok('statut basculé, fiche pas passée : rien demandé', $r === ['ok' => true, 'cockpit' => false] && count(recues()) === $n, json_encode($r));
$r = sf_statut_fiche(21, 'gele', 'x', 'Pierre Test');
ok('statut inconnu : 422, rien demandé', ($r['_code'] ?? 0) === 422 && ($r['error'] ?? '') === 'statut' && count(recues()) === $n, json_encode($r));
$r = sf_statut_fiche(21, 'arrete', '  ', 'Pierre Test');
ok('arrêt sans motif : 422, rien demandé', ($r['_code'] ?? 0) === 422 && ($r['error'] ?? '') === 'motif' && count(recues()) === $n, json_encode($r));
$r = sf_statut_fiche(21, 'arrete', 'Projet abandonné', 'Pierre Test');
ok('arrêt d’une fiche passée : PUT dossiers/21 {statut, motif, par}, ok', $r === ['ok' => true, 'cockpit' => true]
   && $puts($n) === [['dossiers/21', ['statut' => 'arrete', 'motif' => 'Projet abandonné', 'par' => 'Pierre Test']]], json_encode([$r, $puts($n)], JSON_UNESCAPED_UNICODE));
$n = count(recues());
$r = sf_statut_fiche(21, 'ouvert', '', 'Pierre Test');
ok('réouverture : PUT dossiers/21 {statut: ouvert}', $r === ['ok' => true, 'cockpit' => true] && ($puts($n)[0][1]['statut'] ?? '') === 'ouvert', json_encode([$r, $puts($n)]));
$maj_etat(['existants' => []]);
$r = sf_statut_fiche(21, 'arrete', 'Projet abandonné', 'Pierre Test');
ok('cockpit 404 (pas de dossier) : on continue', $r === ['ok' => true, 'cockpit' => false], json_encode($r));
$maj_etat(['existants' => ['21'], 'refusDemande' => ['21' => [409, 'abouti']]]);
$r = sf_statut_fiche(21, 'arrete', 'Projet abandonné', 'Pierre Test');
ok('cockpit 409 abouti : refusé, le message le dit', ($r['ok'] ?? null) === false && ($r['_code'] ?? 0) === 409 && ($r['error'] ?? '') === 'suivi_franchise_injoignable'
   && str_contains((string) ($r['message'] ?? ''), 'clôturé'), json_encode($r, JSON_UNESCAPED_UNICODE));
$e = json_decode((string) file_get_contents($etat), true); unset($e['refusDemande']); poser_etat($e);
base($mort);
$r = sf_statut_fiche(21, 'arrete', 'Projet abandonné', 'Pierre Test');
ok('cockpit arrêté : refusé (409), « rien n’a été changé »', ($r['ok'] ?? null) === false && ($r['_code'] ?? 0) === 409 && ($r['error'] ?? '') === 'suivi_franchise_injoignable'
   && str_contains((string) ($r['message'] ?? ''), 'ne répond pas') && str_contains((string) ($r['message'] ?? ''), 'rien n’a été changé'), json_encode($r, JSON_UNESCAPED_UNICODE));
base($base);
$r = sf_suivi_route('POST', '/suivi-franchise/statut', ['name' => 'Lucie Route', 'role' => 'consultant'], [], ['cand' => 21, 'statut' => 'arrete', 'motif' => 'Autre lieu']);
$n2 = $puts(max(0, count(recues()) - 1));
ok('route POST /suivi-franchise/statut : au nom du compte connecté', ($r['ok'] ?? null) === true && ($n2[0][1]['par'] ?? '') === 'Lucie Route' && ($n2[0][1]['motif'] ?? '') === 'Autre lieu',
   json_encode([$r, $n2], JSON_UNESCAPED_UNICODE));
$r = sf_suivi_route('POST', '/suivi-franchise/statut', ['name' => 'Lucie Route'], [], ['cand' => 'x', 'statut' => 'arrete', 'motif' => 'a']);
ok('route : cand illisible → 422', ($r['_code'] ?? 0) === 422);
$r = sf_suivi_route('POST', '/suivi-franchise/statut', ['name' => 'Lucie Route'], [], ['cand' => 9999, 'statut' => 'arrete', 'motif' => 'a']);
ok('route : fiche inconnue → 404', ($r['_code'] ?? 0) === 404, json_encode($r));
$maj_etat(['existants' => []]);

echo "Lire chez le cockpit\n";
/** Les tables présentes dans crm_test. */
$tables = fn (string $like): array => $DB->query("SHOW TABLES LIKE '$like'")->fetchAll(PDO::FETCH_COLUMN);
/** Les lectures reçues par le faux cockpit (GET guide|formateurs|emplacement/…). */
$lectures = fn (): array => array_values(array_filter(array_map(fn ($r) => ($r['methode'] ?? '') === 'GET'
    && preg_match('#/integration/((?:guide|formateurs|emplacement)/\d+)$#', (string) ($r['uri'] ?? ''), $m) ? $m[1] : null, recues())));
/** Retire les tables du countdown et de la formation du CRM (celles que le CRM basculé ne doit plus lire ni créer). */
$vider = function () use ($DB, $tables): void { foreach (array_merge($tables('crm_cdn_%'), $tables('crm_fmt_%')) as $t) $DB->exec("DROP TABLE IF EXISTS `$t`"); };
$vider();
foreach (['crm_reseau_valid', 'crm_reseau_clients', 'crm_reseau_statut', 'crm_reseau_contact'] as $t) $DB->exec("DROP TABLE IF EXISTS $t");
foreach (['spot VARCHAR(120) NULL', 'postal_code VARCHAR(8) NULL', 'revenue VARCHAR(40) NULL', 'archived TINYINT(1) NOT NULL DEFAULT 0',
          'assigned_candidate_id INT NULL', "kind VARCHAR(12) NOT NULL DEFAULT 'prospect'", 'position INT NOT NULL DEFAULT 0'] as $col) {
    try { $DB->exec("ALTER TABLE crm_cd_opportunities ADD COLUMN $col"); } catch (Throwable $e) { /* déjà là */ }
}
$DB->exec("INSERT INTO crm_cd_opportunities (id, city, kind) VALUES (5, 'Dour', 'prospect')");
$DB->exec("UPDATE crm_candidates SET opp_id = 5 WHERE id = 24");
$DB->exec("INSERT INTO crm_doc_valeurs (prospect, var_key, valeur) VALUES ('Anne Valide', 'formateur_1', 'Ancien Formateur'), ('Anne Valide', 'formateur_2', 'Paul Crm'),
    ('Denis Pas Signé', 'formateur_1', 'Ancien Formateur')");
// Le référentiel du Cockpit muet depuis une minute : les guides servent leur contenu local, sans appel (MO_REF_ECHEC).
$REGLAGES[MO_REF_ECHEC] = json_encode(['at' => time(), 'erreur' => 'essai']);
$guide21 = ['points' => [
        ['id' => 1, 'n' => 1, 'ligne' => 'D', 'titre' => 'Bail commercial signé au cockpit', 'type' => 'T', 'date' => '2026-11-01', 'resp' => 'ensemble', 'statut' => 'done', 'faitLe' => '2026-11-02 10:00:00'],
        ['id' => 2, 'n' => 2, 'ligne' => 'A', 'titre' => 'Point futur au cockpit', 'type' => 'T', 'date' => '2027-02-01', 'resp' => 'franchise', 'statut' => 'todo', 'faitLe' => null],
        ['id' => 3, 'n' => 3, 'ligne' => 'A', 'titre' => 'Point pas nécessaire', 'type' => 'T', 'date' => '2027-01-15', 'resp' => 'franchise', 'statut' => 'na', 'faitLe' => null]],
    'lien' => 'https://crm.test/crm/app/#pin=400021', 'pin' => '400021', 'ouverture' => '2027-03-01',
    'consultant' => ['nom' => 'Sam Cockpit', 'email' => 'sam@atelierby.be', 'telephone' => '']];
$maj_etat(['guides' => ['21' => $guide21], 'formateurs' => ['21' => ['blocs' => ['1' => 'Zoé Formatrice', '3' => 'Marc Cockpit']]],
    'emplacements' => ['4' => ['ouverture' => '2027-03-01', 'countdownId' => 921]]]);
$REGLAGES['sf_apps_cockpit'] = '1';
sf_lectures_oublier();

$g = sf_guide_dossier(21);
ok('sf_guide_dossier : points, lien, pin, ouverture du cockpit', is_array($g) && $g['pin'] === '400021' && $g['lien'] === 'https://crm.test/crm/app/#pin=400021'
   && $g['ouverture'] === '2027-03-01' && count($g['points']) === 3
   && $g['consultant'] === ['nom' => 'Sam Cockpit', 'email' => 'sam@atelierby.be', 'telephone' => ''], json_encode($g));
$n = count($lectures());
ok('sf_guide_dossier : mémorisé pour la requête (une seule lecture)', sf_guide_dossier(21) === $g && count($lectures()) === $n && $lectures() === ['guide/21'], json_encode($lectures()));
ok('sf_guide_dossier : pas de dossier au cockpit (404) → null', sf_guide_dossier(24) === null);
ok('sf_formateurs_dossier : {blocs: {n: nom}}', sf_formateurs_dossier(21) === ['blocs' => [1 => 'Zoé Formatrice', 3 => 'Marc Cockpit']], json_encode(sf_formateurs_dossier(21)));
ok('sf_formateurs_dossier : pas de dossier → null', sf_formateurs_dossier(24) === null);
ok('sf_formateurs_valeurs : formateur_<n> d’une fiche passée', sf_formateurs_valeurs('Anne Valide') === ['formateur_1' => 'Zoé Formatrice', 'formateur_3' => 'Marc Cockpit'], json_encode(sf_formateurs_valeurs('Anne Valide')));
$n = count($lectures());
ok('sf_formateurs_valeurs : fiche pas passée → rien, aucune lecture', sf_formateurs_valeurs('Denis Pas Signé') === [] && count($lectures()) === $n);
$noms = fmt_noms('Anne Valide');
ok('fmt_noms basculé : le formateur du cockpit l’emporte, le CRM complète', ($noms[1] ?? null) === ['nom' => 'Zoé Formatrice', 'source' => 'cockpit']
   && ($noms[2] ?? null) === ['nom' => 'Paul Crm', 'source' => 'candidat'] && ($noms[3]['nom'] ?? '') === 'Marc Cockpit', json_encode($noms, JSON_UNESCAPED_UNICODE));

$h = gd_html('Anne Valide', 'fr');
ok('gd_html basculé : le QR du lien direct du cockpit', str_contains($h['retroplanning'], 'data-qr="https://crm.test/crm/app/#pin=400021"')
   && str_contains($h['retroplanning'], 'https://crm.test/crm/app/ · Code PIN : 400 021'), $h['retroplanning']);
ok('gd_html basculé : les points du dossier au cockpit (sans les « pas nécessaire »)', str_contains($h['retroplanning'], 'Bail commercial signé au cockpit')
   && str_contains($h['retroplanning'], 'Point futur au cockpit') && str_contains($h['retroplanning'], '01/02/2027') && !str_contains($h['retroplanning'], 'Point pas nécessaire'), $h['retroplanning']);
ok('gd_html basculé : l’ouverture du cockpit', str_contains($h['preouverture'], 'Ouverture prévue :</strong> 1er mars 2027') && str_contains($h['calendrier'], '01/03/2027 (J)'), mb_substr($h['preouverture'], 0, 300));
ok('gd_html basculé : la ligne « Votre consultant » du dossier au cockpit', str_contains($h['preouverture'], '<td>Votre consultant</td><td>Sam Cockpit</td>'), $h['preouverture']);
ok('gd_html basculé : les formateurs du cockpit dans les contacts', str_contains($h['preouverture'], 'Zoé Formatrice') && !str_contains($h['preouverture'], 'Ancien Formateur'));
ok('gd_html basculé : aucune table crm_cdn_* ni crm_fmt_* lue ni créée', $tables('crm_cdn_%') === [] && $tables('crm_fmt_%') === [], json_encode([$tables('crm_cdn_%'), $tables('crm_fmt_%')]));
$n = count($lectures());
$h = gd_html('Denis Pas Signé', 'fr');
ok('gd_html basculé, fiche pas passée : ni rétro-planning ni lecture', $h['retroplanning'] === '' && count($lectures()) === $n && $tables('crm_cdn_%') === []);

$r = gd_pack('Denis Pas Signé', [], false, 'Pierre Test');
ok('pack basculé, fiche pas passée : 422 pas_passe', $r === ['error' => 'pas_passe', 'message' => 'Envoyez d’abord le dossier au Suivi franchisé.', '_code' => 422], json_encode($r, JSON_UNESCAPED_UNICODE));
$r = gd_pack('Denis Pas Signé', [], true, 'Pierre Test');
ok('pack basculé, fiche pas passée, envoi : 422 pas_passe, rien ne part', ($r['error'] ?? '') === 'pas_passe' && ($r['_code'] ?? 0) === 422);
$r = gd_pack('Anne Valide', [], false, 'Pierre Test');
ok('pack basculé, fiche passée : le lien direct et le PIN du cockpit', ($r['ok'] ?? null) === true && str_contains((string) ($r['corps'] ?? ''), 'https://crm.test/crm/app/#pin=400021')
   && str_contains((string) ($r['corps'] ?? ''), 'Uw pincode: 400021'), json_encode($r, JSON_UNESCAPED_UNICODE));   // Anne lit le néerlandais
ok('pack basculé : ni l’application de formation du CRM, ni table crm_fmt_*', !str_contains((string) ($r['corps'] ?? ''), 'opleidingsapp') && $tables('crm_fmt_%') === []);
$r = gd_pack('Bruno Date', [], true, 'Pierre Test');
ok('pack basculé, guide illisible au cockpit : refusé, jamais sans lien ni PIN', ($r['error'] ?? '') === 'guide' && ($r['_code'] ?? 0) === 502 && !isset($r['ok']), json_encode($r, JSON_UNESCAPED_UNICODE));

$v = reseau_vue();
$ligne = function (array $v, int $opp): ?array { foreach (['travaux', 'signes', 'prospection'] as $s) foreach ($v[$s] as $l) if (($l['oppId'] ?? 0) === $opp) return $l + ['_section' => $s]; return null; };
$l4 = $ligne($v, 4);
ok('réseau basculé : l’ouverture et le countdown du cockpit', ($l4['_section'] ?? '') === 'signes' && $l4['ouverture'] === '2027-03-01' && $l4['countdownId'] === 921 && $l4['candidat'] === 'Anne Valide', json_encode($l4, JSON_UNESCAPED_UNICODE));
ok('réseau basculé : un emplacement sans countdown au cockpit reste en prospection', ($ligne($v, 5)['_section'] ?? '') === 'prospection' && $ligne($v, 5)['ouverture'] === null);
ok('réseau basculé : lu par GET emplacement/{opp}, sans crm_cdn_projets', in_array('emplacement/4', $lectures(), true) && in_array('emplacement/5', $lectures(), true) && $tables('crm_cdn_%') === []);

$DB->exec("CREATE TABLE crm_fmt_formateurs (id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(190) NOT NULL, email VARCHAR(190) NULL, token CHAR(32) NULL, cree_le DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$DB->exec("INSERT INTO crm_fmt_formateurs (nom, email) VALUES ('Zoé Formatrice', 'zoe@test.be')");
$DB->exec("CREATE TABLE crm_cdn_modele (id INT AUTO_INCREMENT PRIMARY KEY, titre VARCHAR(190) NOT NULL, description TEXT NULL, note VARCHAR(255) NOT NULL DEFAULT '', sous TEXT NULL, j_avant INT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$DB->exec("INSERT INTO crm_cdn_modele (titre) VALUES ('Point Formatrice du modèle')");
$types = fn (array $r): array => array_values(array_unique(array_column($r['results'], 'type')));
ok('recherche basculée : ni countdown ni formateur', $types(crm_search('Formatrice')) === [], json_encode(crm_search('Formatrice'), JSON_UNESCAPED_UNICODE));

$DB->exec("UPDATE crm_candidates SET suivi_franchise_le = '2026-12-15 10:00:00' WHERE id = 24");
ok('signé : une fiche passée au Suivi franchisé, restée sur l’étape Signature', proj_a_signe($DB, ['stage_idx' => 2, 'closed' => 0, 'suivi_franchise_le' => '2026-12-15 10:00:00']) === true);
ok('signé : étape Signature, pas passée → non', proj_a_signe($DB, ['stage_idx' => 2, 'closed' => 0, 'suivi_franchise_le' => null]) === false);
ok('signé : passée puis arrêtée sans aboutir → non (la règle des arrêts)', proj_a_signe($DB, ['stage_idx' => 2, 'closed' => 1, 'closure_reason' => 'Désistement', 'suivi_franchise_le' => '2026-12-15 10:00:00']) === false);
$DB->exec("UPDATE crm_candidates SET suivi_franchise_le = NULL WHERE id = 24");

$REGLAGES['sf_apps_cockpit'] = '0';
sf_lectures_oublier();
$n = count(recues());
ok('éteint : sf_formateurs_valeurs ne lit rien', sf_formateurs_valeurs('Anne Valide') === [] && count(recues()) === $n);
$noms = fmt_noms('Anne Valide');
ok('éteint : fmt_noms = les valeurs retenues au CRM', ($noms[1] ?? null) === ['nom' => 'Ancien Formateur', 'source' => 'candidat'], json_encode($noms, JSON_UNESCAPED_UNICODE));
$REGLAGES['cdn_schema_v'] = '4';   // le test crée lui-même les tables du countdown qu'il lit
$DB->exec("CREATE TABLE crm_cdn_projets (id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(190) NOT NULL, opp_id INT NULL, nom VARCHAR(190) NOT NULL DEFAULT '',
    ouverture DATE NULL, consultant VARCHAR(160) NULL, archive TINYINT(1) NOT NULL DEFAULT 0, pin CHAR(6) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$DB->exec("CREATE TABLE crm_cdn_points (id INT AUTO_INCREMENT PRIMARY KEY, projet_id INT NOT NULL, position INT NOT NULL DEFAULT 0, n INT NOT NULL DEFAULT 0, ligne CHAR(1) NOT NULL DEFAULT 'A',
    titre VARCHAR(190) NOT NULL DEFAULT '', type CHAR(1) NOT NULL DEFAULT 'T', date DATE NULL, date_manuelle TINYINT(1) NOT NULL DEFAULT 0, j_avant INT NULL, rec_j TEXT NULL,
    resp VARCHAR(12) NOT NULL DEFAULT 'franchise', resp_nom VARCHAR(160) NULL, statut VARCHAR(8) NOT NULL DEFAULT 'todo', fait_le DATETIME NULL, fait_par VARCHAR(160) NULL,
    note VARCHAR(255) NOT NULL DEFAULT '', description TEXT NULL, sous TEXT NULL, liens TEXT NULL, modele_id INT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$DB->exec("INSERT INTO crm_cdn_projets (id, prospect, opp_id, nom, ouverture, consultant, pin) VALUES (77, 'Anne Valide', 5, 'L’Atelier By Dour', '2027-05-01', 'Sam Consultant', '512345')");
$DB->exec("INSERT INTO crm_cdn_points (projet_id, titre, date, resp, statut) VALUES (77, 'Point du countdown du CRM', '2027-04-01', 'franchise', 'todo')");
$n = count($lectures());
$h = gd_html('Anne Valide', 'fr');
ok('éteint : gd_html lit le countdown du CRM (crm_cdn_*)', str_contains($h['retroplanning'], 'Point du countdown du CRM') && !str_contains($h['retroplanning'], 'au cockpit')
   && str_contains($h['retroplanning'], '#pin=512345') && str_contains($h['preouverture'], '1er mai 2027') && str_contains($h['preouverture'], 'Sam Consultant'), $h['retroplanning']);
$r = gd_pack('Denis Pas Signé', [], false, 'Pierre Test');
ok('éteint : le pack se compose sans passage', ($r['ok'] ?? null) === true && !str_contains((string) ($r['corps'] ?? ''), '#pin='), json_encode($r, JSON_UNESCAPED_UNICODE));
$v = reseau_vue();
ok('éteint : le réseau lit le countdown du CRM', ($ligne($v, 5)['_section'] ?? '') === 'signes' && $ligne($v, 5)['ouverture'] === '2027-05-01' && $ligne($v, 5)['countdownId'] === 77
   && $ligne($v, 4)['countdownId'] === null, json_encode([$ligne($v, 4), $ligne($v, 5)], JSON_UNESCAPED_UNICODE));
ok('éteint : la recherche trouve le countdown et le formateur', $types(crm_search('Formatrice')) === ['countdown', 'formateur'], json_encode($types(crm_search('Formatrice'))));
ok('éteint : aucune lecture au Suivi franchisé du cockpit', count($lectures()) === $n, json_encode(array_slice($lectures(), $n)));

$REGLAGES['sf_apps_cockpit'] = '1';
sf_lectures_oublier();
$v = reseau_vue();
ok('basculé : le countdown du CRM n’est plus lu (Dour en prospection)', ($ligne($v, 5)['_section'] ?? '') === 'prospection' && $ligne($v, 5)['countdownId'] === null
   && $ligne($v, 4)['countdownId'] === 921, json_encode([$ligne($v, 4), $ligne($v, 5)], JSON_UNESCAPED_UNICODE));
base($mort);
sf_lectures_oublier();
$t = microtime(true);
$v = reseau_vue();
$duree = microtime(true) - $t;
ok('basculé, cockpit arrêté : le réseau répond, sans ouverture ni countdown', ($ligne($v, 4)['_section'] ?? '') === 'prospection' && $ligne($v, 4)['countdownId'] === null
   && $ligne($v, 4)['ouverture'] === null && ($ligne($v, 5)['_section'] ?? '') === 'prospection' && $ligne($v, 5)['countdownId'] === null, json_encode([$ligne($v, 4), $ligne($v, 5)]));
ok('basculé, cockpit arrêté : une seule tentative pour toute la requête', $duree < 9, sprintf('%.1f s', $duree));
ok('basculé, cockpit arrêté : sf_guide_dossier → null', sf_guide_dossier(21) === null);
$r = gd_pack('Anne Valide', [], false, 'Pierre Test');
ok('basculé, cockpit arrêté : le pack est refusé', ($r['error'] ?? '') === 'guide' && ($r['_code'] ?? 0) === 502, json_encode($r, JSON_UNESCAPED_UNICODE));
base($base);
sf_lectures_oublier();
$vider();

echo "Demander au cockpit (index.php : effacement, recommencement, remise au DIP, renommage)\n";
// La VRAIE API du CRM, chargée en bibliothèque dans un processus à part (fixtures/crm-index-cli.php) : même base
// crm_test, l'interrupteur et le jeton de service lus en base, le cockpit donné par COCKPIT_BASE.
preg_match('/dbname=([A-Za-z0-9_]+)/', $dsn, $mm);
$appel = function (string $fn, array $args, string $cockpit) use ($dbu, $dbp, $mm, $dossier): array {
    $env = ['CRM_CLI_LIB' => '1', 'DB_HOST' => getenv('SF_CRM_HOST') ?: '127.0.0.1', 'DB_PORT' => getenv('SF_CRM_PORT') ?: '3306',
        'DB_NAME' => $mm[1] ?? 'crm_test', 'DB_USER' => $dbu, 'DB_PASS' => $dbp, 'COCKPIT_BASE' => $cockpit] + getenv();
    $p = proc_open([PHP_BINARY, '-d', 'error_log=' . "$dossier/journal-cli.log", __DIR__ . '/fixtures/crm-index-cli.php', json_encode(['fn' => $fn, 'args' => $args])],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $t, null, $env);
    fclose($t[0]);
    $sortie = stream_get_contents($t[1]); $err = stream_get_contents($t[2]);
    fclose($t[1]); fclose($t[2]); proc_close($p);
    $j = json_decode((string) $sortie, true);
    if (!is_array($j) || !array_key_exists('r', $j)) { ok("$fn : la fonction répond", false, trim($sortie . ' ' . $err)); return []; }
    return is_array($j['r']) ? $j['r'] : [];
};
/** Les demandes (PUT / DELETE dossiers/{n}) reçues par le faux cockpit depuis $depuis. */
$demandes = fn (int $depuis): array => array_values(array_filter(array_map(fn ($r) => in_array($r['methode'] ?? '', ['PUT', 'DELETE'], true)
    && preg_match('#/integration/(dossiers/\d+)(?:\?(.*))?$#', (string) ($r['uri'] ?? ''), $m) ? $r['methode'] . ' ' . $m[1] . (($m[2] ?? '') !== '' ? ' ' . rawurldecode($m[2]) : '')
    . ($r['methode'] === 'PUT' ? ' ' . $r['corps'] : '') : null,
    array_slice(recues(), $depuis))));
$existe = function (string $sql, array $p = []) use ($DB): int { $q = $DB->prepare($sql); $q->execute($p); return (int) $q->fetchColumn(); };
foreach (['waiting TINYINT(1) NOT NULL DEFAULT 0', "updated_label VARCHAR(160) NOT NULL DEFAULT ''", 'closure_note TEXT NULL', 'closed_date VARCHAR(40) NULL',
          'closed_stage_idx INT NULL', "closed_by VARCHAR(160) NOT NULL DEFAULT ''", "lead_status VARCHAR(60) NOT NULL DEFAULT ''", 'notes_text TEXT NULL',
          'stage_changed_at DATETIME NULL', 'last_activity_at DATETIME NULL', 'lead_at DATETIME NULL', 'auto_archived TINYINT(1) NOT NULL DEFAULT 0',
          "person_status VARCHAR(20) NOT NULL DEFAULT ''", 'converted_at DATETIME NULL', "converted_by VARCHAR(160) NOT NULL DEFAULT ''",
          "first_name VARCHAR(120) NOT NULL DEFAULT ''", "last_name VARCHAR(120) NOT NULL DEFAULT ''", 'jalons_etat TEXT NULL'] as $col) {
    try { $DB->exec("ALTER TABLE crm_candidates ADD COLUMN $col"); } catch (Throwable $e) { /* déjà là */ }
}
// Le jeton de service passe par l'accesseur de lib/cles.php (le schéma est créé par cles_schema).
// (cles.php est doublée ici par des bouchons : un processus à part charge la vraie et écrit le jeton.)
$graine = 'require ' . var_export(__DIR__ . '/../lib/cles.php', true) . '; $p = new PDO(' . var_export($dsn, true) . ', ' . var_export($dbu, true) . ', ' . var_export($dbp, true)
    . ', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); exit(cles_ecrire($p, "erp_jeton_service", "jeton-test", "test") ? 0 : 1);';
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($graine) . ' 2>&1', $sortieGraine, $codeGraine);
if ($codeGraine !== 0) ok('jeton de service posé par l\'accesseur cles_ecrire', false, implode(' ', $sortieGraine));
// Le countdown et la formation tels que les voit le CRM (les vues crm_cdn_* / crm_fmt_* sur les tables du cockpit).
$vider();
$DB->exec("CREATE TABLE crm_cdn_projets (id INT AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(190) NOT NULL, nom VARCHAR(190) NOT NULL DEFAULT '', ouverture DATE NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
foreach (['crm_cdn_points', 'crm_cdn_acces'] as $t) $DB->exec("CREATE TABLE $t (id INT AUTO_INCREMENT PRIMARY KEY, projet_id INT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$DB->exec("CREATE TABLE crm_fmt_suivis (prospect VARCHAR(190) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// Allumage : un rattrapage tout de suite — les dossiers repris par le cockpit n'ont jamais reçu la marque au CRM.
$DB->exec("UPDATE crm_candidates SET suivi_franchise_le = '2026-12-01 00:00:00' WHERE suivi_franchise_le IS NULL");   // seule la fiche 70 reste à marquer
$DB->exec("INSERT INTO crm_candidates (id, name, stage_idx) VALUES (70, 'Nora Reprise', 3)");
poser_etat(['actif' => true, 'migration' => true, 'refusTous' => [503, 'occupe']]);
$REGLAGES['sf_apps_cockpit'] = '0';
$n = count(recues());
$r = sf_bascule_ecrire(true);
ok('allumage, rattrapage refusé par le cockpit (503) : l’allumage tient, l’échec est compté', ($r['ok'] ?? null) === true && ($r['actif'] ?? null) === true
   && ($r['rattrapage'] ?? null) === ['passes' => 0, 'echecs' => 1] && ($REGLAGES['sf_apps_cockpit'] ?? '') === '1' && $marque(70) === null, json_encode($r));
poser_etat(['actif' => true, 'migration' => true]);
$REGLAGES['sf_apps_cockpit'] = '0';
$n = count(recues());
$r = sf_bascule_ecrire(true);
$posts = array_values(array_filter(array_slice(recues(), $n), fn ($x) => ($x['methode'] ?? '') === 'POST' && str_ends_with((string) ($x['uri'] ?? ''), '/integration/dossiers')));
ok('allumage : la fiche signée sans marque passe tout de suite (rattrapage {passes: 1})', ($r['rattrapage'] ?? null) === ['passes' => 1, 'echecs' => 0], json_encode($r));
ok('allumage : le faux cockpit reçoit le POST dossiers de la fiche, elle est marquée', count($posts) === 1 && (json_decode((string) $posts[0]['corps'], true)['candId'] ?? 0) === 70
   && $marque(70) !== null, json_encode($posts));
$r = sf_bascule_ecrire(false);
ok('extinction : sans rattrapage', $r === ['ok' => true, 'actif' => false], json_encode($r));
$REGLAGES['sf_apps_cockpit'] = '1';
$DB->exec('DELETE FROM crm_candidates WHERE id = 70');

$fiche = $DB->prepare('INSERT INTO crm_candidates (id, name, email, stage_idx, suivi_franchise_le) VALUES (?,?,?,?,?)');
foreach ([[61, 'Éva Effacée', 'eva@test.be', 2, '2026-12-15 10:00:00'], [62, 'Fred Sans Dossier', 'fred@test.be', 2, '2026-12-15 10:00:00'],
          [63, 'Gina Muette', 'gina@test.be', 2, '2026-12-15 10:00:00'], [64, 'Hugo Recommence', 'hugo@test.be', 2, '2026-12-15 10:00:00'],
          [65, 'Iris Remise', 'iris@test.be', 2, '2026-12-15 10:00:00'], [66, 'Jules Renomme', 'jules@test.be', 2, '2026-12-15 10:00:00'],
          [67, 'Karim Pas Passé', 'karim@test.be', 1, null], [68, 'Léa Éteint', 'lea@test.be', 2, '2026-12-15 10:00:00'],
          [69, 'Mila Sans Marque', 'mila@test.be', 3, null], [71, 'Olga Formation', 'olga@test.be', 1, null], [72, 'Paul Homonyme', 'paul@test.be', 1, null]] as $f) {
    $fiche->execute($f);
    $DB->prepare("INSERT INTO crm_messages (prospect, direction, channel, subject, status) VALUES (?, 'sortant', 'note', 'Note', 'envoye')")->execute([$f[1]]);
    $DB->prepare('INSERT INTO crm_cdn_projets (prospect) VALUES (?)')->execute([$f[1]]);
    $DB->prepare('INSERT INTO crm_fmt_suivis (prospect) VALUES (?)')->execute([$f[1]]);
}
$DB->exec("REPLACE INTO crm_settings (skey, svalue) VALUES ('sf_apps_cockpit', '1')");
poser_etat(['actif' => true, 'migration' => true, 'existants' => ['61', '64', '65', '66', '69'], 'nomsDossiers' => ['Paul Homonyme']]);
// Iris : au-delà de la Signature, avec ses dates et ses cases (la remise au DIP les ramène côté serveur).
$DB->exec("UPDATE crm_candidates SET stage_idx = 3, stage_dates = '{\"1\":\"2026-11-01 10:00:00\",\"2\":\"2026-12-01 10:00:00\"}',
    jalons_etat = '{\"0\":{\"a\":{\"at\":\"2026-10-01\"}},\"2\":{\"b\":{\"at\":\"2026-12-01\"}}}' WHERE id = 65");

$n = count(recues());
$r = $appel('candidat_effacement', ['eva@test.be', '', false], $base);
ok('effacement basculé, simulation : « Dossier du Suivi franchisé (cockpit) » listé', ($r['efface'][SF_DOSSIER_COCKPIT] ?? 0) === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
ok('effacement basculé, simulation : ni countdown ni formation du CRM listés', !array_filter(array_keys($r['efface'] ?? []), fn ($k) => str_contains($k, 'Countdown') || str_contains($k, 'Formation')), json_encode($r['efface'] ?? [], JSON_UNESCAPED_UNICODE));
ok('effacement basculé, simulation : rien demandé au cockpit', $demandes($n) === [], json_encode($demandes($n)));
$r = $appel('candidat_effacement', ['eva@test.be', '', true], $base);
ok('effacement basculé, cockpit 200 : appliqué', ($r['ok'] ?? null) === true && ($r['applique'] ?? null) === true, json_encode($r, JSON_UNESCAPED_UNICODE));
ok('effacement basculé, cockpit 200 : la fiche part', $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 61') === 0);
ok('effacement basculé : une requête DELETE dossiers/61 ?nom=&rgpd=1 reçue', $demandes($n) === ['DELETE dossiers/61 nom=Éva Effacée&rgpd=1'], json_encode($demandes($n)));
ok('effacement basculé : le CRM ne touche plus au countdown ni à la formation', $existe("SELECT COUNT(*) FROM crm_cdn_projets WHERE prospect = 'Éva Effacée'") === 1
   && $existe("SELECT COUNT(*) FROM crm_fmt_suivis WHERE prospect = 'Éva Effacée'") === 1);
$n = count(recues());
$r = $appel('candidat_effacement', ['fred@test.be', '', true], $base);
ok('effacement basculé, cockpit 404 (pas de dossier) : la fiche part', ($r['applique'] ?? null) === true && $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 62') === 0
   && $demandes($n) === ['DELETE dossiers/62 nom=Fred Sans Dossier&rgpd=1'], json_encode([$r, $demandes($n)], JSON_UNESCAPED_UNICODE));
$r = $appel('candidat_effacement', ['gina@test.be', '', true], $mort);
ok('effacement basculé, cockpit arrêté : refusé, suivi_franchise_injoignable', ($r['ok'] ?? null) === false && ($r['error'] ?? '') === 'suivi_franchise_injoignable'
   && ($r['applique'] ?? null) === false && str_contains((string) ($r['message'] ?? ''), 'Suivi franchisé'), json_encode($r, JSON_UNESCAPED_UNICODE));
ok('effacement basculé, cockpit arrêté : rien d’effacé au CRM', $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 63') === 1
   && $existe("SELECT COUNT(*) FROM crm_messages WHERE prospect = 'Gina Muette'") === 1);
$etatAvant = json_decode((string) file_get_contents($etat), true);
poser_etat($etatAvant + ['refusDemande' => ['63' => [503, 'occupe']]]);
$r = $appel('candidat_effacement', ['gina@test.be', '', true], $base);
ok('effacement basculé, cockpit 503 : refusé, la fiche reste', ($r['error'] ?? '') === 'suivi_franchise_injoignable' && $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 63') === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
poser_etat($etatAvant);
$r = $appel('candidat_effacement', ['mila@test.be', '', true], $mort);
ok('effacement basculé, fiche au-delà de la Signature SANS la marque, cockpit arrêté : refusé, la fiche reste', ($r['error'] ?? '') === 'suivi_franchise_injoignable'
   && $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 69') === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
$n = count(recues());
$r = $appel('candidat_effacement', ['mila@test.be', '', false], $base);
ok('effacement basculé, fiche sans la marque, simulation : « …, s’il existe » listé, rien demandé', ($r['efface'][SF_DOSSIER_COCKPIT] ?? 0) === 1 && $demandes($n) === [],
   json_encode($r['efface'] ?? [], JSON_UNESCAPED_UNICODE));
$r = $appel('candidat_effacement', ['mila@test.be', '', true], $base);
ok('effacement basculé, fiche sans la marque, cockpit 200 : DELETE dossiers/69 reçu, la fiche part', ($r['applique'] ?? null) === true
   && $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 69') === 0 && $demandes($n) === ['DELETE dossiers/69 nom=Mila Sans Marque&rgpd=1'], json_encode([$r, $demandes($n)], JSON_UNESCAPED_UNICODE));
// Une fiche PAS signée avec un suivi de formation ajouté à la main (rangé par son nom au cockpit) : l'effacement RGPD
// demande toujours, avec ?nom= — le cockpit efface ce qu'il range sous ce nom.
$n = count(recues());
$r = $appel('candidat_effacement', ['olga@test.be', '', false], $base);
ok('effacement basculé, fiche pas signée, simulation : le dossier du cockpit nommé, rien demandé', ($r['efface'][SF_DOSSIER_COCKPIT] ?? 0) === 1 && $demandes($n) === [], json_encode($r['efface'] ?? [], JSON_UNESCAPED_UNICODE));
$r = $appel('candidat_effacement', ['olga@test.be', '', true], $mort);
ok('effacement basculé, fiche pas signée, cockpit arrêté : refusé, la fiche reste', ($r['error'] ?? '') === 'suivi_franchise_injoignable' && $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 71') === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
$r = $appel('candidat_effacement', ['olga@test.be', '', true], $base);
ok('effacement basculé, fiche pas signée avec une formation : DELETE dossiers/71 ?nom=, effacée en entier (cockpit et CRM)', ($r['applique'] ?? null) === true
   && $demandes($n) === ['DELETE dossiers/71 nom=Olga Formation&rgpd=1'] && in_array('Olga Formation', json_decode((string) file_get_contents($etat), true)['effacesParNom'] ?? [], true)
   && $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 71') === 0, json_encode([$r, $demandes($n)], JSON_UNESCAPED_UNICODE));
$r = $appel('candidat_effacement', ['paul@test.be', '', true], $base);
ok('effacement basculé, nom porté par le dossier d’une autre fiche au cockpit : 409, rien d’effacé', ($r['error'] ?? '') === 'suivi_franchise_injoignable'
   && str_contains((string) ($r['message'] ?? ''), 'Paul Homonyme') && $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 72') === 1, json_encode($r, JSON_UNESCAPED_UNICODE));

$n = count(recues());
$r = $appel('candidat_recommencer', ['Hugo Recommence', false], $base);
ok('recommencer basculé, simulation : le dossier du cockpit listé, rien demandé', ($r['efface'][SF_DOSSIER_COCKPIT] ?? 0) === 1 && $demandes($n) === []
   && !array_filter(array_keys($r['efface'] ?? []), fn ($k) => str_contains($k, 'Countdown') || str_contains($k, 'Formation')), json_encode($r, JSON_UNESCAPED_UNICODE));
$r = $appel('candidat_recommencer', ['Hugo Recommence', true], $base);
$h = $DB->query('SELECT stage_idx, suivi_franchise_le FROM crm_candidates WHERE id = 64')->fetch();
ok('recommencer basculé, cockpit 200 : appliqué, suivi_franchise_le vidé', ($r['applique'] ?? null) === true && (int) $h['stage_idx'] === 0 && $h['suivi_franchise_le'] === null, json_encode([$r, $h], JSON_UNESCAPED_UNICODE));
ok('recommencer basculé : DELETE dossiers/64, countdown du CRM pas touché', $demandes($n) === ['DELETE dossiers/64'] && $existe("SELECT COUNT(*) FROM crm_cdn_projets WHERE prospect = 'Hugo Recommence'") === 1, json_encode($demandes($n)));
$r = $appel('candidat_recommencer', ['Gina Muette', true], $mort);
$h = $DB->query('SELECT stage_idx, suivi_franchise_le FROM crm_candidates WHERE id = 63')->fetch();
ok('recommencer basculé, cockpit arrêté : 409 suivi_franchise_injoignable, rien de changé', ($r['error'] ?? '') === 'suivi_franchise_injoignable' && (int) $h['stage_idx'] === 2
   && $h['suivi_franchise_le'] !== null && $existe("SELECT COUNT(*) FROM crm_messages WHERE prospect = 'Gina Muette'") === 1, json_encode([$r, $h], JSON_UNESCAPED_UNICODE));

$n = count(recues());
$r = $appel('candidat_remise_dip', ['Iris Remise', true, false], $base);
ok('remise au DIP basculée, simulation : le dossier du cockpit listé, rien demandé, pas de countdown du CRM', ($r['suiviFranchise'] ?? null) === true
   && array_key_exists('countdown', $r) && $r['countdown'] === null && $demandes($n) === [], json_encode($r, JSON_UNESCAPED_UNICODE));
$r = $appel('candidat_remise_dip', ['Gina Muette', true, true], $mort);
ok('remise au DIP basculée, cockpit arrêté : 409 suivi_franchise_injoignable, rien de changé', ($r['error'] ?? '') === 'suivi_franchise_injoignable' && ($r['ok'] ?? null) === false
   && $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 63 AND suivi_franchise_le IS NOT NULL') === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
$revRemise = (int) $DB->query("SELECT svalue FROM crm_settings WHERE skey = 'state_rev'")->fetchColumn();
$r = $appel('candidat_remise_dip', ['Iris Remise', true, true], $base);
ok('remise au DIP basculée, cockpit 200 : appliquée, suivi_franchise_le vidé', ($r['applique'] ?? null) === true && ($r['ok'] ?? null) === true
   && $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 65 AND suivi_franchise_le IS NULL') === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
$revApres = (int) $DB->query("SELECT svalue FROM crm_settings WHERE skey = 'state_rev'")->fetchColumn();
ok('remise au DIP basculée : state_rev + 1 dans la transaction, la révision rendue (un autre onglet ne réécrit pas l’ancienne étape)',
   $revApres === $revRemise + 1 && ($r['rev'] ?? null) === $revApres, $revRemise . ' → ' . $revApres . ' · ' . json_encode($r['rev'] ?? null));
ok('remise au DIP basculée : DELETE dossiers/65, countdown du CRM pas touché', $demandes($n) === ['DELETE dossiers/65'] && $existe("SELECT COUNT(*) FROM crm_cdn_projets WHERE prospect = 'Iris Remise'") === 1, json_encode($demandes($n)));
$i = $DB->query('SELECT stage_idx, stage_dates, jalons_etat FROM crm_candidates WHERE id = 65')->fetch();
ok('remise au DIP basculée : étape ramenée au DIP, dates et cases des étapes suivantes retirées, côté serveur', (int) $i['stage_idx'] === 1
   && json_decode((string) $i['stage_dates'], true) === [] && array_keys(json_decode((string) $i['jalons_etat'], true)) === [0], json_encode($i));
$n = count(recues());
sf_rattraper();
$passes = array_map(fn ($x) => (int) (json_decode((string) $x['corps'], true)['candId'] ?? 0), array_filter(array_slice(recues(), $n),
    fn ($x) => ($x['methode'] ?? '') === 'POST' && str_ends_with((string) ($x['uri'] ?? ''), '/integration/dossiers')));
ok('après la remise au DIP et le recommencement, le rattrapage ne repasse ni Iris ni Hugo', !in_array(65, $passes, true) && !in_array(64, $passes, true), json_encode($passes));

$n = count(recues());
poser_etat(json_decode((string) file_get_contents($etat), true) + ['refusDemande' => ['66' => [409, 'homonyme']]]);
$r = $appel('candidat_renommer', ['Jules Renomme', 'Jules Nouveau', 'Jules', 'Nouveau'], $base);
ok('renommage basculé, cockpit 409 homonyme : refus 409 homonyme', ($r['_code'] ?? 0) === 409 && ($r['error'] ?? '') === 'homonyme' && ($r['message'] ?? '') !== '', json_encode($r, JSON_UNESCAPED_UNICODE));
ok('renommage basculé, homonyme : nom inchangé au CRM', $existe("SELECT COUNT(*) FROM crm_candidates WHERE id = 66 AND name = 'Jules Renomme'") === 1
   && $existe("SELECT COUNT(*) FROM crm_messages WHERE prospect = 'Jules Renomme'") === 1);
ok('renommage basculé : PUT dossiers/66 {nom}', $demandes($n) === ['PUT dossiers/66 {"nom":"Jules Nouveau"}'], json_encode($demandes($n), JSON_UNESCAPED_UNICODE));
$e = json_decode((string) file_get_contents($etat), true); unset($e['refusDemande']); poser_etat($e);
$r = $appel('candidat_renommer', ['Jules Renomme', 'Jules Nouveau', 'Jules', 'Nouveau'], $mort);
ok('renommage basculé, cockpit arrêté : 409 suivi_franchise_injoignable, nom inchangé', ($r['_code'] ?? 0) === 409 && ($r['error'] ?? '') === 'suivi_franchise_injoignable'
   && $existe("SELECT COUNT(*) FROM crm_candidates WHERE id = 66 AND name = 'Jules Renomme'") === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
$n = count(recues());
$r = $appel('candidat_renommer', ['Jules Renomme', 'Jules Nouveau', 'Jules', 'Nouveau'], $base);
ok('renommage basculé, cockpit 200 : renommé au CRM', ($r['ok'] ?? null) === true && $existe("SELECT COUNT(*) FROM crm_candidates WHERE id = 66 AND name = 'Jules Nouveau'") === 1
   && $existe("SELECT COUNT(*) FROM crm_messages WHERE prospect = 'Jules Nouveau'") === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
ok('renommage basculé : la formation n’est plus renommée par le CRM', $existe("SELECT COUNT(*) FROM crm_fmt_suivis WHERE prospect = 'Jules Renomme'") === 1, json_encode($demandes($n)));
$n = count(recues());
$r = $appel('candidat_renommer', ['Karim Pas Passé', 'Karim Bis', 'Karim', 'Bis'], $mort);
ok('renommage basculé d’une fiche pas signée, cockpit arrêté : renommée, rien demandé', ($r['ok'] ?? null) === true
   && $existe("SELECT COUNT(*) FROM crm_candidates WHERE id = 67 AND name = 'Karim Bis'") === 1 && $demandes($n) === [], json_encode($r, JSON_UNESCAPED_UNICODE));
$DB->exec('UPDATE crm_candidates SET stage_idx = 3 WHERE id = 67');   // au-delà de la Signature, sans la marque (un dossier repris)
$r = $appel('candidat_renommer', ['Karim Bis', 'Karim Ter', 'Karim', 'Ter'], $mort);
ok('renommage basculé d’une fiche au-delà de la Signature sans la marque, cockpit arrêté : refusé, nom inchangé', ($r['error'] ?? '') === 'suivi_franchise_injoignable'
   && $existe("SELECT COUNT(*) FROM crm_candidates WHERE id = 67 AND name = 'Karim Bis'") === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
$n = count(recues());
$r = $appel('candidat_renommer', ['Karim Bis', 'Karim Ter', 'Karim', 'Ter'], $base);
ok('renommage basculé d’une fiche signée sans la marque, cockpit 404 : PUT demandé, renommée', ($r['ok'] ?? null) === true && $existe("SELECT COUNT(*) FROM crm_candidates WHERE id = 67 AND name = 'Karim Ter'") === 1
   && $demandes($n) === ['PUT dossiers/67 {"nom":"Karim Ter"}'], json_encode([$r, $demandes($n)], JSON_UNESCAPED_UNICODE));

// Le chemin inverse : le cockpit arrête un dossier (POST dossier-statut, lib/suivi_franchise.php) — la fiche se ferme au CRM,
// et rien ne repart au cockpit (pas de boucle).
$DB->exec("INSERT INTO crm_candidates (id, name, email, stage_idx, suivi_franchise_le) VALUES (74, 'Noé Retour', 'noe@test.be', 2, '2026-12-15 10:00:00')");
$n = count(recues());
$r = $appel('sf_dossier_statut', [['cand' => 74, 'statut' => 'arrete', 'motif' => 'Arrêté au cockpit', 'par' => 'Siège']], $base);
ok('dossier-statut (cockpit → CRM) basculé : la fiche est fermée, aucune requête au cockpit', ($r['ok'] ?? null) === true && ($r['change'] ?? null) === true
   && $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 74 AND closed = 1') === 1 && count(recues()) === $n, json_encode([$r, array_slice(recues(), $n)], JSON_UNESCAPED_UNICODE));
$DB->exec('DELETE FROM crm_candidates WHERE id = 74');

// La fiche ne se relit pas (colonne lue par sf_fiches_a_demander absente) : refusé, jamais le cockpit passé en silence.
$DB->exec('ALTER TABLE crm_candidates DROP COLUMN stage_dates');
$n = count(recues());
foreach ([['candidat_recommencer', ['Gina Muette', true]], ['candidat_remise_dip', ['Gina Muette', true, true]], ['candidat_renommer', ['Gina Muette', 'Gina Lecture', '', '']]] as [$fn, $args]) {
    $r = $appel($fn, $args, $base);
    ok("$fn basculé, fiche illisible : 409 suivi_franchise_lecture, rien fait", ($r['error'] ?? '') === 'suivi_franchise_lecture' && ($r['message'] ?? '') !== ''
       && $existe("SELECT COUNT(*) FROM crm_candidates WHERE id = 63 AND name = 'Gina Muette' AND stage_idx = 2 AND suivi_franchise_le IS NOT NULL") === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
}
ok('fiche illisible : rien demandé au cockpit', $demandes($n) === [], json_encode($demandes($n)));
$DB->exec('ALTER TABLE crm_candidates ADD COLUMN stage_dates TEXT NULL');

$DB->exec("REPLACE INTO crm_settings (skey, svalue) VALUES ('sf_apps_cockpit', '0')");
$n = count(recues());
$r = $appel('candidat_effacement', ['lea@test.be', '', false], $base);
ok('éteint, simulation : pas de dossier du cockpit, le countdown du CRM listé comme avant', !isset($r['efface'][SF_DOSSIER_COCKPIT])
   && ($r['efface']["Countdown d'ouverture et code PIN de l'app"] ?? 0) === 1, json_encode($r['efface'] ?? [], JSON_UNESCAPED_UNICODE));
ok('éteint, simulation : rien demandé au cockpit', $demandes($n) === [], json_encode($demandes($n)));
$r = $appel('candidat_effacement', ['lea@test.be', '', true], $base);
ok('éteint : effacement comme avant (fiche, countdown et formation du CRM partent)', ($r['applique'] ?? null) === true && $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 68') === 0
   && $existe("SELECT COUNT(*) FROM crm_cdn_projets WHERE prospect = 'Léa Éteint'") === 0 && $existe("SELECT COUNT(*) FROM crm_fmt_suivis WHERE prospect = 'Léa Éteint'") === 0, json_encode($r, JSON_UNESCAPED_UNICODE));
ok('éteint, cockpit 200 : l’effacement RGPD demande aussi au cockpit (DELETE ?nom=&rgpd=1)', $demandes($n) === ['DELETE dossiers/68 nom=Léa Éteint&rgpd=1'], json_encode($demandes($n)));
ok('éteint, cockpit 200 : rien à faire à la main pour le cockpit', !preg_grep('/Suivi franchisé \(cockpit\)/u', $r['manuel'] ?? []), json_encode($r['manuel'] ?? [], JSON_UNESCAPED_UNICODE));
$DB->exec("INSERT INTO crm_candidates (id, name, email, stage_idx) VALUES (73, 'Mona Muette', 'mona@test.be', 2)");
$r = $appel('candidat_effacement', ['mona@test.be', '', true], $mort);
ok('éteint, cockpit arrêté : la fiche est effacée au CRM quand même', ($r['applique'] ?? null) === true && ($r['ok'] ?? null) === true && $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 73') === 0,
   json_encode($r, JSON_UNESCAPED_UNICODE));
ok('éteint, cockpit arrêté : « Dossier du Suivi franchisé (cockpit) » à faire à la main', (bool) preg_grep('/^Dossier du Suivi franchisé \(cockpit\)/u', $r['manuel'] ?? []),
   json_encode($r['manuel'] ?? [], JSON_UNESCAPED_UNICODE));
$n = count(recues());
$r = $appel('candidat_remise_dip', ['Gina Muette', true, false], $base);
ok('éteint, remise au DIP : pas de dossier du cockpit, le countdown du CRM lu comme avant', ($r['suiviFranchise'] ?? null) === false
   && ($r['countdown']['id'] ?? 0) > 0, json_encode($r, JSON_UNESCAPED_UNICODE));
$r = $appel('candidat_renommer', ['Gina Muette', 'Gina Neuve', 'Gina', 'Neuve'], $mort);
ok('éteint : renommage comme avant, même cockpit arrêté (la formation du CRM suit)', ($r['ok'] ?? null) === true && $existe("SELECT COUNT(*) FROM crm_fmt_suivis WHERE prospect = 'Gina Neuve'") === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
$r = $appel('candidat_recommencer', ['Gina Neuve', true], $mort);
ok('éteint : recommencer comme avant, même cockpit arrêté (suivi_franchise_le gardé)', ($r['applique'] ?? null) === true
   && $existe('SELECT COUNT(*) FROM crm_candidates WHERE id = 63 AND suivi_franchise_le IS NOT NULL') === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
ok('éteint : aucune requête au cockpit', $demandes($n) === [], json_encode($demandes($n)));
echo "Diagnostic de la bascule (tools/diag-sf-bascule.php, la vraie API en bibliothèque)\n";
$diag = function (string $cockpit) use ($dbu, $dbp, $mm, $dossier): string {
    $env = ['CRM_API_DIR' => realpath(__DIR__ . '/..'), 'DB_HOST' => getenv('SF_CRM_HOST') ?: '127.0.0.1', 'DB_PORT' => getenv('SF_CRM_PORT') ?: '3306',
        'DB_NAME' => $mm[1] ?? 'crm_test', 'DB_USER' => $dbu, 'DB_PASS' => $dbp, 'COCKPIT_BASE' => $cockpit] + getenv();
    $p = proc_open([PHP_BINARY, '-d', 'error_log=' . "$dossier/journal-diag.log", __DIR__ . '/diag-sf-bascule.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $t, null, $env);
    fclose($t[0]);
    $sortie = (string) stream_get_contents($t[1]); stream_get_contents($t[2]);
    fclose($t[1]); fclose($t[2]); proc_close($p);
    return $sortie;
};
$DB->exec("REPLACE INTO crm_settings (skey, svalue) VALUES ('sf_apps_cockpit', '1')");
poser_etat(['actif' => false, 'migration' => true]);
$sortie = $diag($base);
ok('diagnostic : six parties', preg_match_all('/^— \d\. /m', $sortie) === 6, $sortie);
ok('diagnostic : adresse du cockpit lue, route du relais ok', str_contains($sortie, 'Adresse employée par le CRM : http par adresse IP (127.0.0.1)') && str_contains($sortie, 'Route du relais : ok'), $sortie);
ok('diagnostic, cockpit éteint : état lu, app/projet 503 attendu', str_contains($sortie, 'sf.actif : non · migration 008 : faite')
   && str_contains($sortie, 'Code 503 « suivi_franchise_eteint » — attendu tant que sf.actif ≠ 1'), $sortie);
ok('diagnostic : l’interrupteur du CRM', str_contains($sortie, 'sf_apps_cockpit : 1 (basculé'), $sortie);
ok('diagnostic : les fiches signées comptées', (bool) preg_match('/PAS encore passées : \d+/', $sortie) && str_contains($sortie, 'déjà passées (suivi_franchise_le) :'), $sortie);
ok('diagnostic : les limites de PHP', str_contains($sortie, 'post_max_size=') && str_contains($sortie, 'max_execution_time='), $sortie);
poser_etat(['actif' => true, 'migration' => true]);
$allume = $diag($base);
ok('diagnostic, cockpit allumé : app/projet 401 « acces » attendu', str_contains($allume, 'Code 401 « acces » — attendu une fois sf.actif = 1'), $allume);
$muet = $diag($mort);
ok('diagnostic, cockpit arrêté : dit sans s’arrêter', str_contains($muet, 'le cockpit ne répond pas') && str_contains($muet, 'Injoignable — le relais rendrait 502')
   && str_contains($muet, '— 6. '), $muet);
$fuites = [];
foreach ($DB->query("SELECT name, email FROM crm_candidates")->fetchAll(PDO::FETCH_ASSOC) as $c) {
    foreach ([(string) $c['name'], (string) ($c['email'] ?? '')] as $v) if (trim($v) !== '' && str_contains($sortie . $allume . $muet, $v)) $fuites[] = $v;
}
ok('diagnostic : aucun nom, aucune adresse e-mail, pas le jeton', $fuites === [] && !str_contains($sortie . $allume . $muet, 'jeton-test')
   && !preg_match('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[a-z]{2,}/i', $sortie . $allume . $muet), json_encode($fuites, JSON_UNESCAPED_UNICODE));
$DB->exec("DELETE FROM crm_settings WHERE skey = 'sf_apps_cockpit'");
$DB->exec('DELETE FROM crm_candidates WHERE id BETWEEN 61 AND 74');
foreach (['erp_cles', 'crm_audit_log', 'crm_erased'] as $t) $DB->exec("DROP TABLE IF EXISTS $t");
// Les vues aux anciens noms que pose db() de la vraie API (prefixe_crm.php) : crm_test ne garde que ses tables.
foreach ($DB->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'")->fetchAll(PDO::FETCH_NUM) as $v) $DB->exec('DROP VIEW IF EXISTS `' . str_replace('`', '', (string) $v[0]) . '`');
$vider();
foreach ($DB->query("SELECT file_path FROM crm_documents WHERE piece = 'contrat-docusign' AND file_path LIKE '/crm/uploads/documents/%'")->fetchAll(PDO::FETCH_COLUMN) as $p) {
    @unlink("$uploads/documents/" . basename((string) $p));
}
if (!$uploadsAvant[1]) @rmdir("$uploads/documents");   // créés par ce test seulement
if (!$uploadsAvant[0]) @rmdir($uploads);
} finally {
    arreter($cockpit);
    array_map('unlink', glob("$dossier/*") ?: []);
    @rmdir($dossier);
}

echo "\n$reussis réussis, $rates ratés\n";
exit($rates === 0 ? 0 : 1);
