#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * La connexion d'un magasin au dashboard par TF Buddy (18/12/2026, shared/src/acces_magasin.php) et la page Pilotage ›
 * Franchisés › Accès & usage (consultant/src/acces_usage.php), sans base ni réseau : une base en mémoire (doublure de
 * Db) et un TF Buddy FICTIF servi en local (php -S) pour /panel/auth/login, /confirm et /logout.
 *
 *   php shared/bin/tests_acces_magasin_tel.php
 *
 * Ce qui doit rester vrai :
 *   - le magasin est celui du jeton de TF Buddy, jamais un choix de la page ; un magasin fermé ou absent : refusé, la
 *     session de TF Buddy fermée, le refus journalisé ;
 *   - la session vaut 24 heures, liée à sa ligne : fermée (déconnexion, Pilotage), elle ne vaut plus rien ; l'ancien
 *     cookie du code magasin ne vaut plus rien ;
 *   - quand la connexion des magasins est exigée (et la connexion du siège fermée), une route de magasin demande une
 *     session ; les appareils installés (tablette, caisse…) restent ouverts ; le siège voit tous les magasins ;
 *   - une minute ne se compte qu'une fois, pour la session du magasin seulement ;
 *   - ni le PIN ni le code SMS ne sont gardés.
 */

ob_start(); // http_response_code() et setcookie() des routes : rien n'est envoyé avant la fin
const SECRET_FICTIF = 'secret-fictif-du-test-acces-magasin';

/* ── Doublures ───────────────────────────────────────────────────────────────────────────────────────────────── */

final class FauxPdo { public function lastInsertId(): string { return (string) count($GLOBALS['base']['cx']); } }
final class Db
{
    public static function config(): array { return ['acces' => $GLOBALS['mode'] ?? 'ouvert']; }
    public static function pdo(): FauxPdo { return new FauxPdo(); }
    public static function exec(string $q, array $p = []): int
    {
        $GLOBALS['sql'][] = $q . ' ' . json_encode($p);
        if (str_starts_with($q, 'CREATE TABLE')) { return 0; }
        if (str_starts_with($q, 'INSERT INTO ceo_app_setting')) { $GLOBALS['reglages'][$p[0]] = json_decode($p[1], true); return 1; }
        if (str_starts_with($q, 'INSERT INTO panel_acces_connexion')) {
            [$shop, $emp, $nom, $tel, $app, $exp, $res, $motif] = $p;
            $GLOBALS['base']['cx'][] = ['id' => count($GLOBALS['base']['cx']) + 1, 'shop' => $shop, 'employe' => $emp, 'nom' => $nom, 'tel' => $tel,
                'appareil' => $app, 'expire' => $exp, 'resultat' => $res, 'motif' => $motif, 'ferme_le' => null, 'derniere' => null];
            return 1;
        }
        if (str_starts_with($q, 'UPDATE panel_acces_connexion SET ferme_le')) {
            $n = 0;
            foreach ($GLOBALS['base']['cx'] as &$l) {
                $vise = str_contains($q, 'WHERE id = ?') ? $l['id'] === $p[1] : $l['shop'] === $p[1] && $l['resultat'] === 'ok';
                if ($vise && $l['ferme_le'] === null) { $l['ferme_le'] = date('Y-m-d H:i:s'); $l['ferme_par'] = $p[0]; $n++; }
            }
            return $n;
        }
        if (str_starts_with($q, 'UPDATE panel_acces_connexion SET derniere')) { return 1; }
        if (str_starts_with($q, 'INSERT IGNORE INTO panel_usage_minute')) {
            $k = $p[0] . '|' . $p[1] . '|' . $p[2];
            if (isset($GLOBALS['base']['min'][$k])) { return 0; }
            $GLOBALS['base']['min'][$k] = $p[3];
            return 1;
        }
        throw new RuntimeException('requête inattendue : ' . $q);
    }
    public static function row(string $q, array $p = []): ?array
    {
        if (str_starts_with($q, 'SELECT id FROM panel_acces_connexion')) {
            foreach ($GLOBALS['base']['cx'] as $l) {
                if ($l['id'] === $p[0] && $l['shop'] === $p[1] && $l['resultat'] === 'ok' && $l['ferme_le'] === null && $l['expire'] > date('Y-m-d H:i:s')) { return ['id' => $l['id']]; }
            }
            return null;
        }
        if (str_starts_with($q, 'SELECT COUNT(*) n FROM panel_acces_connexion WHERE shop = ? AND resultat')) {
            $n = 0;
            foreach ($GLOBALS['base']['cx'] as $l) { if ($l['shop'] === $p[0] && $l['resultat'] === 'ok' && $l['ferme_le'] === null) { $n++; } }
            return ['n' => $n];
        }
        return null;
    }
    public static function rows(string $q, array $p = []): array { return []; }
}
function setting(string $k, mixed $d = null): mixed { return $k === 'authSecret' ? SECRET_FICTIF : ($GLOBALS['reglages'][$k] ?? $d); }
function authOk(): bool { return false; }
function authEnabled(): bool { return false; }
function authIsSetup(): bool { return false; }
function authSecret(): string { return SECRET_FICTIF; }
function body(): array { return $GLOBALS['corps']; }
function journalAdd(string $a, string $k, ?string $p, string $m, ?string $ts = null): void { $GLOBALS['journal'][] = $m; }
function ep_stores(): array { return [['id' => 3, 'nom' => 'Gosselies', 'status' => 'Ouvert'], ['id' => 4, 'nom' => 'Halle', 'status' => 'Ouvert'], ['id' => 9, 'nom' => 'Ancien', 'status' => 'Fermé']]; }
function connexionFermeture(): bool { return (bool) ($GLOBALS['fermeture'] ?? false); }
function connexionIdentite(): ?array { return $GLOBALS['siege'] ?? null; }
// La tablette du poste (formation/src/tablettes.php) : un appareil ouvert par le PIN du magasin, ou aucun.
function tabAppareil(): ?array { return !empty($GLOBALS['tablette']) ? ['acces' => 1, 'magasin' => 1, 'nom' => 'Gosselies', 'shop' => '3'] : null; }
final class PanelApi { public static function config(): array { return ['base' => $GLOBALS['tfb']]; } public static ?string $jetonImpose = null; }

foreach (['base' => ['cx' => [], 'min' => []], 'reglages' => [], 'corps' => [], 'journal' => [], 'sql' => [], 'tfb' => 'http://127.0.0.1:1'] as $k => $v) { $GLOBALS[$k] = $v; }
require __DIR__ . '/../src/acces.php';
require __DIR__ . '/../src/acces_magasin.php';
require __DIR__ . '/../../panel/src/tfb_magasin.php';
require __DIR__ . '/../../consultant/src/acces_usage.php';

/** Un JWT FICTIF (non signé : le cockpit ne fait que lire la charge, comme pour le vrai). */
function jwtFictif(array $charge): string
{
    $b = static fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    return $b('{"alg":"none"}') . '.' . $b(json_encode($charge)) . '.sig';
}

/* ── Un cas de la garde, dans un processus à part (accesIdentite se souvient de la première identité lue) ───── */

if (($argv[1] ?? '') === '--cas') {
    $c = json_decode((string) $argv[2], true);
    $GLOBALS['mode'] = $c['mode'] ?? 'ouvert';
    $GLOBALS['reglages']['magasinsConnexion'] = $c['exigee'] ?? '';
    $GLOBALS['fermeture'] = $c['fermeture'] ?? false;
    if (!empty($c['siege'])) { $GLOBALS['siege'] = ['role' => 'siege', 'source' => 'telephone', 'nom' => 'Sam', 'portails' => ['pilotage'], 'shops' => null]; }
    if (!empty($c['session'])) {
        $GLOBALS['base']['cx'][] = ['id' => 1, 'shop' => 3, 'resultat' => 'ok', 'ferme_le' => $c['fermee'] ?? null, 'expire' => date('Y-m-d H:i:s', time() + 3600)];
        $exp = time() + 3600;
        $_COOKIE['cockpit_m'] = $c['cookie'] ?? accesCookieMagasin('3', 1, $exp);
    }
    $GLOBALS['tablette'] = $c['tablette'] ?? false;
    $m = $c['methode'] ?? 'GET';
    $_GET = $c['get'] ?? []; $_SERVER['REQUEST_METHOD'] = $m;
    // `lien` : une page à lien du franchisé (suivi, audit) pour ce magasin (accesRefusLien), sinon la garde de l'API.
    $r = array_key_exists('lien', $c) ? accesRefusLien($c['lien']) : accesRefus($m, $c['path']);
    echo json_encode($r === null ? 200 : $r[0]);
    exit;
}

$reussis = 0; $echecs = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void
{
    global $reussis, $echecs;
    if ($vrai) { $reussis++; echo "  ok  $quoi\n"; return; }
    $echecs++; echo "  KO  $quoi" . ($detail !== '' ? " — $detail" : '') . "\n";
}
function cas(array $c): int
{
    $o = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --cas ' . escapeshellarg(json_encode($c)) . ' 2>&1', $o);
    return (int) implode('', $o);
}

echo "Les fonctions pures\n";
ok('0470 12 34 12 → +32470123412', amgTelephone('0470 12 34 12') === '+32470123412');
ok('0048 600 100 200 → +48600100200', amgTelephone('0048 600 100 200') === '+48600100200');
ok('« 12 » : illisible', amgTelephone('12') === null);
ok('le téléphone gardé : l’indicatif et les deux derniers chiffres', amgTelMasque('+32470123412') === '+32 •• •• 12');
ok('iPad · Safari', amgAppareil('Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1') === 'iPad · Safari');
ok('Windows · Chrome', amgAppareil('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36') === 'Windows · Chrome');
ok('Windows · Edge', amgAppareil('Mozilla/5.0 (Windows NT 10.0) Chrome/120.0 Safari/537.36 Edg/120.0') === 'Windows · Edge');
ok('le magasin du jeton : id_shop', amgMagasinDuJeton(['sub' => 7, 'id_shop' => 3]) === '3' && amgMagasinDuJeton(['sub' => 7]) === null && amgMagasinDuJeton(['shop' => 0]) === null);
ok('la page comptée', amgPage('jour') === 'jour' && amgPage('') === 'accueil' && amgPage('<x>') === 'x' && strlen(amgPage(str_repeat('a', 90))) === 40);
ok('la minute à Bruxelles (18/12/2026 08:30 UTC → 09:30)', amgMinute(strtotime('2026-12-18 08:30:00 UTC')) === ['2026-12-18', 570]);
ok('la période : 7, 30, 90, sinon 7', acuJours('30') === 30 && acuJours(90) === 90 && acuJours('12') === 7 && acuJours(null) === 7);
$j = acuListeJours(7, '2026-12-18');
ok('les jours de la période', count($j) === 7 && $j[0] === '2026-12-12' && $j[6] === '2026-12-18');
$r = acuResume(['2026-12-12' => 30, '2026-12-18' => 12, '2026-11-01' => 99], $j);
ok('le résumé d’un magasin (hors période ignoré)', $r['total'] === 42 && $r['moyenne'] === 6 && $r['joursActifs'] === 2 && $r['minutes']['2026-12-13'] === 0);
$c = acuChampsDe(['tel' => '+32 71 00 00 00', 'adresse' => 'Rue X 1', 'tva' => ''], 'magasin@exemple.test', '0470 12.34.12');
ok('les données à compléter', $c === ['email' => true, 'tel' => true, 'adresse' => true, 'tva' => false, 'iban' => false, 'smsGsm' => true], json_encode($c));
ok('un e-mail illisible n’est pas rempli', acuChampsDe([], 'pas-un-mail', '')['email'] === false);

echo "\nLa garde, mode ouvert\n";
$dash = ['path' => '/dashboard/barre/notifications', 'get' => ['shop' => '3']];
ok('sans exigence : le dashboard reste ouvert (comme avant)', cas($dash) === 200);
ok('exigée sans connexion du siège fermée : sans effet', cas($dash + ['exigee' => 'exigee']) === 200);
ok('exigée : sans session, 401', cas($dash + ['exigee' => 'exigee', 'fermeture' => true]) === 401);
ok('exigée : la tablette des vendeuses reste ouverte', cas(['path' => '/tablette/jour', 'get' => ['shop' => '3'], 'exigee' => 'exigee', 'fermeture' => true]) === 200);
ok('exigée : la caisse et la production restent ouvertes', cas(['path' => '/caisse/x', 'exigee' => 'exigee', 'fermeture' => true]) === 200
    && cas(['path' => '/production/plan', 'exigee' => 'exigee', 'fermeture' => true]) === 200);
ok('exigée : sa session ouvre son magasin', cas($dash + ['exigee' => 'exigee', 'fermeture' => true, 'session' => true]) === 200);
ok('exigée : sa session n’ouvre pas un autre magasin (403)', cas(['path' => '/dashboard/barre/notifications', 'get' => ['shop' => '4'], 'exigee' => 'exigee', 'fermeture' => true, 'session' => true]) === 403);
ok('exigée : une session fermée au Pilotage ne vaut plus (401)', cas($dash + ['exigee' => 'exigee', 'fermeture' => true, 'session' => true, 'fermee' => '2026-12-18 09:00:00']) === 401);
$exp = time() + 3600;
ok('exigée : l’ancien cookie du code magasin ne vaut plus (401)', cas($dash + ['exigee' => 'exigee', 'fermeture' => true, 'session' => true,
    'cookie' => "3.2.$exp." . hash_hmac('sha256', "m|3|2|$exp", SECRET_FICTIF)]) === 401);
ok('exigée : un cookie à la signature changée ne vaut rien (401)', cas($dash + ['exigee' => 'exigee', 'fermeture' => true, 'session' => true,
    'cookie' => "3.1.$exp." . str_repeat('a', 64)]) === 401);
ok('exigée : le siège ouvre tous les magasins', cas(['path' => '/dashboard/barre/notifications', 'get' => ['shop' => '4'], 'exigee' => 'exigee', 'fermeture' => true, 'siege' => true]) === 200);
ok('une session de magasin n’ouvre pas le Pilotage (401 : le siège seul)', cas(['path' => '/franchises/acces-usage', 'fermeture' => true, 'session' => true]) === 401);

echo "\nLes applications des magasins (18/12/2026)\n";
$ex = ['exigee' => 'exigee', 'fermeture' => true];
ok('exigée : la caisse, la production et l’autocontrôle lisent la liste des magasins (GET /stores)', cas(['path' => '/stores'] + $ex) === 200);
ok('exigée : /stores en écriture ne passe pas sans session (401)', cas(['path' => '/stores', 'methode' => 'POST'] + $ex) === 401);
ok('exigée : sous /stores/…, seule la liste est ouverte (401)', cas(['path' => '/stores/3/x'] + $ex) === 401);
ok('exigée : la tablette d’autocontrôle reste ouverte', cas(['path' => '/autocontrole/magasin/produits', 'get' => ['shop' => '3']] + $ex) === 200
    && cas(['path' => '/autocontrole/magasin/controles', 'methode' => 'POST'] + $ex) === 200);
ok('exigée : le catalogue de formation demande la connexion (401)', cas(['path' => '/formation/sop/liste'] + $ex) === 401
    && cas(['path' => '/formation/mediatheque/liste'] + $ex) === 401);
ok('exigée : sa session ouvre le catalogue', cas(['path' => '/formation/sop/liste', 'session' => true] + $ex) === 200);
ok('exigée : la tablette du poste lit le catalogue avec son jeton', cas(['path' => '/formation/sop/liste', 'tablette' => true] + $ex) === 200
    && cas(['path' => '/formation/ref/fiches/photo/12', 'tablette' => true] + $ex) === 200 && cas(['path' => '/formation/equipe-ia', 'tablette' => true] + $ex) === 200);
ok('exigée : le jeton de la tablette n’ouvre rien d’autre (401)', cas($dash + ['tablette' => true] + $ex) === 401
    && cas(['path' => '/formation/recherche/x', 'methode' => 'POST', 'tablette' => true] + $ex) === 401);
ok('pas exigée : le lien du suivi suffit, comme avant', cas(['lien' => '3']) === 200 && cas(['lien' => '3', 'fermeture' => true]) === 200);
ok('exigée : le lien du suivi sans session, 401', cas(['lien' => '3'] + $ex) === 401);
ok('exigée : le lien de son magasin, avec sa session', cas(['lien' => '3', 'session' => true] + $ex) === 200);
ok('exigée : le lien d’un autre magasin, 403', cas(['lien' => '4', 'session' => true] + $ex) === 403 && cas(['lien' => '', 'session' => true] + $ex) === 403);
ok('exigée : le siège ouvre le lien de tous les magasins', cas(['lien' => '4', 'siege' => true] + $ex) === 200);
ok('exigée : le jeton de la tablette n’ouvre pas un lien (401)', cas(['lien' => '3', 'tablette' => true] + $ex) === 401);
ok('la liste des applications du Pilotage : trois groupes, chaque ligne complète',
    count(array_unique(array_column(ACCES_APPLICATIONS, 'groupe'))) === 3
    && count(array_filter(ACCES_APPLICATIONS, static fn ($a) => count(array_filter([$a['nom'], $a['adresse'], $a['acces']])) === 3)) === count(ACCES_APPLICATIONS));

echo "\nLa garde, mode console\n";
ok('sans session : 401', cas($dash + ['mode' => 'console']) === 401);
ok('sa session : son magasin passe, un autre 403', cas($dash + ['mode' => 'console', 'session' => true]) === 200
    && cas(['path' => '/dashboard/x', 'get' => ['shop' => '4'], 'mode' => 'console', 'session' => true]) === 403);

/* ── La connexion, avec un TF Buddy FICTIF en local ──────────────────────────────────────────────────────────── */

echo "\nLa connexion par TF Buddy (FICTIF, local)\n";
$dir = sys_get_temp_dir() . '/tfb-fictif-' . getmypid();
@mkdir($dir);
$journalTfb = $dir . '/appels.log';
file_put_contents($dir . '/routeur.php', '<?php
$c = json_decode((string) file_get_contents("php://input"), true) ?: [];
$p = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
file_put_contents(' . var_export($journalTfb, true) . ', $p . " " . json_encode(array_keys($c)) . "\n", FILE_APPEND);
header("Content-Type: application/json");
$jwt = static function (array $ch): string { $b = static fn ($s) => rtrim(strtr(base64_encode($s), "+/", "-_"), "="); return $b("{}") . "." . $b(json_encode($ch + ["exp" => time() + 300])) . ".sig"; };
if ($p === "/panel/auth/login") {
    if (($c["pin"] ?? "") !== "1234") { http_response_code(401); echo json_encode(["error" => "PANEL_INVALID_CREDENTIALS"]); return; }
    echo json_encode(["challenge" => "defi-" . substr((string) $c["phone"], -2)]); return;
}
if ($p === "/panel/auth/confirm") {
    if (($c["code"] ?? "") !== "654321") { http_response_code(401); echo json_encode(["error" => "PANEL_CODE_INVALID"]); return; }
    $shop = ["defi-12" => 3, "defi-99" => 9, "defi-00" => 0][$c["challenge"]] ?? 3;
    echo json_encode(["token" => $jwt(["sub" => 41, "name" => "Marie Dupont"] + ($shop ? ["id_shop" => $shop] : [])), "refresh_token" => "renouv-fictif"]); return;
}
if ($p === "/panel/auth/logout") { echo "{}"; return; }
http_response_code(404); echo "{}";
');
$port = 18000 + getmypid() % 1000;
$srv = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, $dir . '/routeur.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
$GLOBALS['tfb'] = 'http://127.0.0.1:' . $port;
for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', $port) === false; $i++) { usleep(100000); }
$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) Version/17.0 Mobile/15E148 Safari/604.1';
$appel = static function (string $path, array $corps): array { $GLOBALS['corps'] = $corps; http_response_code(200); $r = amgRoute('POST', $path); return [http_response_code(), $r]; };

[$code, $r] = $appel('/acces/magasin/telephone', ['phone' => '0470 12 34 12', 'pin' => '1234']);
ok('téléphone et PIN : le code part par SMS', $code === 200 && ($r['etape'] ?? '') === 'sms' && ($r['challenge'] ?? '') === 'defi-12', json_encode($r));
ok('aucune session avant le code', $GLOBALS['base']['cx'] === []);
[$code, $r] = $appel('/acces/magasin/code', ['challenge' => 'defi-12', 'code' => '000000', 'phone' => '0470123412']);
ok('un mauvais code SMS : 401, refus journalisé', $code === 401 && end($GLOBALS['base']['cx'])['resultat'] === 'refuse');
[$code, $r] = $appel('/acces/magasin/code', ['challenge' => 'defi-12', 'code' => '654321', 'phone' => '0470123412']);
$l = end($GLOBALS['base']['cx']);
ok('le bon code : la session du magasin du jeton (Gosselies)', $code === 200 && ($r['ok'] ?? false) && $r['shop'] === '3' && $r['nom'] === 'Gosselies', json_encode($r));
ok('les jetons de TF Buddy rendus au navigateur', is_string($r['jetons']['acces'] ?? null) && ($r['jetons']['renouvellement'] ?? '') === 'renouv-fictif');
ok('la ligne : magasin, employé, nom, appareil, téléphone masqué', $l['resultat'] === 'ok' && $l['shop'] === 3 && $l['employe'] === '41' && $l['nom'] === 'Marie Dupont'
    && $l['appareil'] === 'iPad · Safari' && $l['tel'] === '+32 •• •• 12', json_encode($l));
$duree = strtotime((string) $l['expire']) - time();
ok('la session vaut 24 heures', $duree > 86300 && $duree <= 86400, (string) $duree);
ok('ni PIN ni code SMS dans la base', !preg_match('/1234|654321/', implode("\n", $GLOBALS['sql'])));
ok('la connexion est au journal', str_contains(implode("\n", $GLOBALS['journal']), 'Connexion au dashboard : Gosselies'));

[$code, $r] = $appel('/acces/magasin/code', ['challenge' => 'defi-99', 'code' => '654321', 'phone' => '0470000099']);
ok('le compte d’un magasin fermé : 403, refus journalisé', $code === 403 && end($GLOBALS['base']['cx'])['resultat'] === 'refuse' && end($GLOBALS['base']['cx'])['shop'] === 9);
ok('… et sa session de TF Buddy est fermée', str_contains((string) @file_get_contents($journalTfb), '/panel/auth/logout'));
[$code, $r] = $appel('/acces/magasin/code', ['challenge' => 'defi-00', 'code' => '654321']);
ok('un compte sans magasin : 403', $code === 403);
[$code, $r] = $appel('/acces/magasin/telephone', ['phone' => '0470123412', 'pin' => '9999']);
ok('un mauvais PIN : 401, le message de TF Buddy', $code === 401 && str_contains((string) ($r['error'] ?? ''), 'PIN incorrect'));
[$code, $r] = $appel('/acces/magasin/telephone', ['phone' => '12', 'pin' => '1234']);
ok('un téléphone illisible : 422 sans appel', $code === 422);

echo "\nLa session et les minutes\n";
$_COOKIE['cockpit_m'] = accesCookieMagasin('3', $l['id'], time() + 3600);
ok('le cookie désigne la ligne ouverte', accesMagasinSession() === ['shop' => '3', 'sid' => $l['id']]);
$GLOBALS['corps'] = ['shop' => '3', 'page' => 'jour'];
$p1 = amgPresence(); $p2 = amgPresence();
ok('une minute se compte une fois', $p1['compte'] === true && count($GLOBALS['base']['min']) === 1 && $p2['compte'] === true && count($GLOBALS['base']['min']) === 1);
$GLOBALS['corps'] = ['shop' => '4', 'page' => 'jour'];
ok('pas pour un autre magasin', amgPresence()['compte'] === false);
http_response_code(200); $GLOBALS['corps'] = ['shop' => 3];
$f = wr_acces_usage_fermer();
ok('Pilotage : fermer les sessions du magasin', ($f['fermees'] ?? 0) === 1 && accesMagasinSession() === null, json_encode($f));
$GLOBALS['corps'] = ['shop' => '3', 'page' => 'jour'];
ok('une session fermée ne compte plus', amgPresence()['compte'] === false);
http_response_code(200); $GLOBALS['corps'] = ['exigee' => true]; $GLOBALS['fermeture'] = false;
$x = wr_acces_usage_reglage();
ok('exiger sans connexion du siège fermée : 409, rien d’écrit', http_response_code() === 409 && !isset($GLOBALS['reglages']['magasinsConnexion']));
http_response_code(200); $GLOBALS['fermeture'] = true;
$x = wr_acces_usage_reglage();
ok('exiger avec la connexion du siège fermée : écrit', ($x['ok'] ?? false) && $GLOBALS['reglages']['magasinsConnexion'] === 'exigee');

proc_terminate($srv); proc_close($srv);
@unlink($journalTfb); @unlink($dir . '/routeur.php'); @rmdir($dir);

echo "\n" . ($echecs === 0 ? "OK : $reussis vérifications" : "ÉCHEC : $echecs sur " . ($reussis + $echecs)) . "\n";
exit($echecs === 0 ? 0 : 1);
