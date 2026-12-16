<?php
/**
 * Tests du relais du Suivi franchisé (lib/sf_relais.php) — sans base, sans Apache.
 *   php app/crm/api/tools/test-sf-relais.php
 * Lance deux `php -S` sur des ports libres : un faux cockpit (fixtures/faux-cockpit-sf.php) et l'entrée du CRM
 * réduite au relais allumé (fixtures/crm-relais-entree.php), puis interroge l'un et l'autre.
 */
declare(strict_types=1);

$REGLAGES = [];
$BASE = '';
$APPELS_BASE = 0;
function setting(string $k): ?string { global $REGLAGES; return $REGLAGES[$k] ?? null; }
function nl_cockpit_base(): string { global $BASE, $APPELS_BASE; $APPELS_BASE++; return $BASE; }
function db(): PDO { static $p = null; return $p ??= new PDO('sqlite::memory:'); }
$JETON = 'jeton-test';   // 'lève' = cles_jeton_service() lève une exception
function cles_jeton_service(PDO $pdo): string { global $JETON; if ($JETON === 'lève') throw new RuntimeException('base'); return $JETON; }
require __DIR__ . '/../lib/sf_relais.php';

$reussis = 0; $rates = 0;
function ok(string $nom, bool $v, string $detail = ''): void
{
    global $reussis, $rates;
    if ($v) { $reussis++; echo "  ok   $nom\n"; } else { $rates++; echo "  RATÉ $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function echo_de(array $r): array { return json_decode((string) $r['corps'], true) ?: []; }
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
/** Requête HTTP brute vers l'entrée du CRM (le client, vu du CRM). */
function http(string $method, string $url, array $entetes = [], string $corps = ''): array
{
    $h = [];
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => array_merge($entetes, ['Expect:']), CURLOPT_FOLLOWLOCATION => false, CURLOPT_PATH_AS_IS => true,
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$h) {
            if (preg_match('#^HTTP/#', $l)) $h = [];
            elseif (($i = strpos($l, ':')) !== false) $h[strtolower(trim(substr($l, 0, $i)))][] = trim(substr($l, $i + 1));
            return strlen($l);
        }]);
    if ($corps !== '') curl_setopt($ch, CURLOPT_POSTFIELDS, $corps);
    if ($method === 'HEAD') curl_setopt($ch, CURLOPT_NOBODY, true);
    $b = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'entetes' => $h, 'corps' => (string) $b];
}

// Fichiers binaires : un PDF de 300 Ko et un JPEG, tous les octets possibles dedans.
$dossier = sys_get_temp_dir() . '/sf-relais-' . bin2hex(random_bytes(4));
mkdir($dossier);
$pdf = "%PDF-1.4\n" . random_bytes(300 * 1024) . "\n%%EOF\n";
$jpeg = "\xFF\xD8\xFF\xE0" . random_bytes(40 * 1024) . "\xFF\xD9";
file_put_contents("$dossier/a.pdf", $pdf);
file_put_contents("$dossier/a.jpg", $jpeg);
$empreintePdf = hash('sha256', $pdf);
$empreinteJpeg = hash('sha256', $jpeg);

$p1 = port_libre();
// Le journal du relais dans un fichier (relu plus bas) ; en ligne de commande, les en-têtes sont déjà partis : sans bruit.
ini_set('error_log', "$dossier/journal-relais.log");
set_error_handler(fn (int $n, string $m) => str_contains($m, 'headers already sent'), E_WARNING);
$journal = "$dossier/recues.txt";
touch($journal);
$cockpit = lancer($p1, __DIR__ . '/fixtures/faux-cockpit-sf.php', ['SF_FAUX_PDF' => "$dossier/a.pdf", 'SF_FAUX_JPEG' => "$dossier/a.jpg", 'SF_FAUX_JOURNAL' => $journal, 'PHP_CLI_SERVER_WORKERS' => '4']);
/** Nombre de requêtes reçues par le faux cockpit. */
function recues(): int { global $journal; clearstatcache(); return count(file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []); }
$base = "http://127.0.0.1:$p1";

echo "Relais éteint ou hors de son chemin\n";
/** sf_relais() sans rien envoyer : rend [valeur, sortie]. */
function muet(string $m, string $p): array { ob_start(); $v = sf_relais($m, $p); return [$v, ob_get_clean()]; }
ok('éteint : rien n’est relayé', muet('GET', '/app/projet') === [false, '']);
$REGLAGES['sf_apps_cockpit'] = '0';
ok('éteint : sf_apps_cockpit ≠ 1 ne relaie pas', muet('POST', '/formation-app/valider') === [false, '']);
ok('éteint : l’adresse du cockpit n’est même pas lue', $APPELS_BASE === 0);
ok('éteint : sf_relais_actif() faux', sf_relais_actif() === false);
$REGLAGES['sf_apps_cockpit'] = '1';
ok('allumé : sf_relais_actif() vrai', sf_relais_actif() === true);
ok('autre chemin : rien', muet('GET', '/candidates') === [false, '']);
ok('« /app » seul : rien', muet('GET', '/app') === [false, '']);
ok('« /application/x » : rien', muet('GET', '/application/x') === [false, '']);
// Allumé, une requête FORGÉE (chemin de l'app de forme douteuse, requête avec espace ou « # ») reçoit 400 : elle ne retombe
// jamais dans les routes /app/* du CRM lui-même (qui écrivent, par les vues crm_cdn_*, dans les tables du cockpit). Le code
// HTTP et la session se vérifient plus bas, par l'entrée de test (en ligne de commande, les en-têtes sont déjà partis).
foreach (['/app/../../X', '/app/%2e%2e/X', '/app//x', '/formation-app/./vue', '/app/projet/..', '/app/pro jet', "/app/projet\n",
          '/formation-app/vue.php', '/app/api/app/x%2F..'] as $douteux) {
    ok("chemin douteux « " . addcslashes($douteux, "\n") . " » : refusé (400 JSON), pas les routes du CRM", muet('GET', $douteux) === [true, '{"error":"chemin"}']);
}
ok('hors chemin : l’adresse du cockpit n’est pas lue', $APPELS_BASE === 0);
$_SERVER['QUERY_STRING'] = 'a=1#/../../x';
ok('requête avec « # » : refusée (400)', muet('GET', '/app/projet') === [true, '{"error":"chemin"}']);
$_SERVER['QUERY_STRING'] = 'a=1 b';
ok('requête avec espace : refusée (400)', muet('GET', '/app/projet') === [true, '{"error":"chemin"}']);
unset($_SERVER['QUERY_STRING']);
$REGLAGES['sf_apps_cockpit'] = '0';
ok('éteint, chemin douteux : rien (le CRM répond lui-même, comme avant)', muet('GET', '/app/../../X') === [false, '']);
$REGLAGES['sf_apps_cockpit'] = '1';
ok('routes réelles acceptées', sf_relais_chemin_ok('/app/pieces/7') && sf_relais_chemin_ok('/app/examen/commencer')
   && sf_relais_chemin_ok('/formation-app/vue') && sf_relais_chemin_ok('/app/points/12') && !sf_relais_chemin_ok('/app'));

echo "Cookie\n";
ok('cookie au chemin du CRM', sf_relais_cookie('cdn_app=x; path=/suivi-franchise/api/app/; HttpOnly', '/crm/api/app/', true)
   === 'cdn_app=x; path=/crm/api/app/; HttpOnly; Secure');
ok('Secure retiré en http', !str_contains(sf_relais_cookie('cdn_app=x; Path=/a/; Secure', '/crm/api/app/', false), 'Secure'));
ok('Secure pas doublé', substr_count(sf_relais_cookie('cdn_app=x; Path=/a/; Secure; HttpOnly', '/crm/api/app/', true), 'Secure') === 1);
ok('Domain du cockpit retiré', sf_relais_cookie('cdn_app=x; Domain=pilotage.example; Path=/a/', '/crm/api/app/', false) === 'cdn_app=x; Path=/crm/api/app/');
ok('sans Path : il est posé', sf_relais_cookie('cdn_app=; expires=Thu, 01 Jan 1970 00:00:01 GMT; Max-Age=0', '/crm/api/app/', false)
   === 'cdn_app=; expires=Thu, 01 Jan 1970 00:00:01 GMT; Max-Age=0; Path=/crm/api/app/');

echo "Toujours par le serveur lui-même (127.0.0.1)\n";
$c = sf_relais_cible('https://pilotage.example.be/api/cockpit/formation/suivi-franchise/app/projet');
ok('https par nom : même adresse, résolue en 127.0.0.1 (certificat vérifié)', $c['erreur'] === null
   && $c['url'] === 'https://pilotage.example.be/api/cockpit/formation/suivi-franchise/app/projet'
   && $c['resoudre'] === ['pilotage.example.be:443:127.0.0.1'] && $c['entetes'] === []);
$c = sf_relais_cible('https://pilotage.example.be:8443/x');
ok('https par nom, port donné', $c['resoudre'] === ['pilotage.example.be:8443:127.0.0.1']);
$c = sf_relais_cible('http://185.180.206.46/consulant_bo/api/cockpit/formation/suivi-franchise/app/projet?a=1');
ok('http par IP : 127.0.0.1 et Host d’origine', $c['erreur'] === null && $c['resoudre'] === []
   && $c['url'] === 'http://127.0.0.1:80/consulant_bo/api/cockpit/formation/suivi-franchise/app/projet?a=1'
   && $c['entetes'] === ['Host: 185.180.206.46']);
$c = sf_relais_cible('http://cockpit.test:8080/x');
ok('http par nom et port : Host avec le port', $c['url'] === 'http://127.0.0.1:8080/x' && $c['entetes'] === ['Host: cockpit.test:8080']);
ok('https par IP : refusé (pas de route locale vérifiable)', sf_relais_cible('https://185.180.206.46/x')['erreur'] !== null);
ok('déjà local : tel quel', sf_relais_cible("$base/x")['url'] === "$base/x" && sf_relais_cible("$base/x")['entetes'] === []);

echo "Jeton de service illisible : rien ne part\n";
$BASE = $base;
foreach (['lève' => 'lecture qui lève', '' => 'jeton vide'] as $mode => $nom) {
    $JETON = $mode; $avant = recues();
    ok("$nom : 502 JSON", muet('GET', '/app/projet') === [true, '{"error":"suivi_franchise_injoignable"}']);
    ok("$nom : rien n’est arrivé au cockpit", recues() === $avant);
}
ok('journal : méthode, chemin, code et « jeton », rien d’autre', preg_match_all('#crm sf-relais: GET /app/projet → 502 \(jeton\)$#m', (string) file_get_contents("$dossier/journal-relais.log")) === 2);
$JETON = 'jeton-test';
$avant = recues();
ok('jeton lu : la requête part (contrôle)', muet('GET', '/app/projet')[0] === true && recues() === $avant + 1);

echo "User-Agent\n";
/** Ce que le faux cockpit a reçu, pour un appel du relais dans ce processus. */
function recu_par_relais(string $m, string $p): array { return json_decode(muet($m, $p)[1], true) ?: []; }
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X)';
ok('User-Agent transmis tel quel', (recu_par_relais('GET', '/app/projet')['ua'] ?? null) === 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X)');
$_SERVER['HTTP_USER_AGENT'] = "Android\x01\x7F x" . str_repeat('é', 400);
$ua = recu_par_relais('GET', '/app/projet')['ua'] ?? '';
ok('User-Agent : caractères de contrôle retirés, 300 caractères au plus', str_starts_with($ua, 'Android x') && mb_strlen($ua, 'UTF-8') === 300 && !preg_match('/[\x00-\x1F\x7F]/', $ua), $ua === '' ? '' : (string) mb_strlen($ua, 'UTF-8'));
$_SERVER['HTTP_USER_AGENT'] = "\x01\x02";
ok('User-Agent vide après nettoyage : pas d’en-tête', array_key_exists('ua', $r0 = recu_par_relais('GET', '/app/projet')) && $r0['ua'] === null);
unset($_SERVER['HTTP_USER_AGENT']);
ok('sans User-Agent : pas d’en-tête (cURL n’en invente pas)', array_key_exists('ua', $r0 = recu_par_relais('GET', '/app/projet')) && $r0['ua'] === null);

echo "Méthodes et délais\n";
$avant = recues();
foreach (['PUT', 'PATCH', 'OPTIONS', 'TRACE'] as $m) {
    ok("$m : 405 JSON", muet($m, '/app/projet') === [true, '{"error":"methode"}']);
}
ok('… et rien n’est arrivé au cockpit', recues() === $avant);
ok('journal du refus : « PUT /app/projet → 405 »', str_contains((string) file_get_contents("$dossier/journal-relais.log"), 'crm sf-relais: PUT /app/projet → 405'));
ok('GET, POST, DELETE, HEAD : relayés', muet('GET', '/app/projet')[0] === true && muet('POST', '/app/deconnexion')[0] === true
   && muet('DELETE', '/formation-app/photo')[0] === true && muet('HEAD', '/app/projet')[0] === true && recues() === $avant + 4);
ok('HEAD : rien d’écrit (pas de corps)', muet('HEAD', '/app/projet') === [true, '']);
ok('délai long (45 s) pour /app/projet', sf_relais_delai('/app/projet') === 45);
ok('délai long (45 s) pour /formation-app/rapport et /formation-app/attestation', sf_relais_delai('/formation-app/rapport') === 45
   && sf_relais_delai('/formation-app/attestation') === 45);
ok('20 s ailleurs (pièces, vue, connexion, examen)', sf_relais_delai('/app/pieces/7') === 20 && sf_relais_delai('/formation-app/vue') === 20
   && sf_relais_delai('/app/connexion') === 20 && sf_relais_delai('/app/examen/terminer') === 20 && sf_relais_delai('/app/projet/1') === 20);

echo "Chemin du cookie\n";
$cheminPour = function (string $uri): string { $_SERVER['REQUEST_URI'] = $uri; $c = sf_relais_chemin_cookie(); unset($_SERVER['REQUEST_URI']); return $c; };
ok('chemin de l’API du CRM', $cheminPour('/crm/api/app/connexion') === '/crm/api/app/');
ok('requête après « ? » ignorée', $cheminPour('/crm/api/app/connexion?x=/a;b') === '/crm/api/app/');
ok('autre dossier d’installation gardé', $cheminPour('/atelier-crm/api/app/projet') === '/atelier-crm/api/app/');
ok('« ;Domain=evil » dans l’adresse : chemin par défaut', $cheminPour('/crm/api/x;Domain=evil;Path=/;q=/api/app/connexion') === '/crm/api/app/');
ok('virgule, espace, %, caractère de contrôle : chemin par défaut', $cheminPour('/crm,x/api/app/x') === '/crm/api/app/'
   && $cheminPour('/crm x/api/app/x') === '/crm/api/app/' && $cheminPour('/crm%3B/api/app/x') === '/crm/api/app/'
   && $cheminPour("/crm\x01/api/app/x") === '/crm/api/app/');
ok('sans « /api » : « /app/ » (forme sûre, comme avant)', $cheminPour('/app/connexion') === '/app/');

echo "sf_relais_requete\n";
$r = sf_relais_requete('POST', "$base/formation/suivi-franchise/app/connexion", ['Content-Type: application/json', 'Cookie: cdn_app=abc'], '{"pin":"123456"}');
ok('méthode, chemin, corps et cookie transmis', $r['code'] === 200 && echo_de($r)['methode'] === 'POST' && echo_de($r)['cookie'] === 'cdn_app=abc'
   && echo_de($r)['corps'] === hash('sha256', '{"pin":"123456"}') && echo_de($r)['contentType'] === 'application/json');
ok('les deux Set-Cookie rendus', count($r['entetes']['set-cookie'] ?? []) === 2);
$p = sf_relais_requete('GET', "$base/formation/suivi-franchise/app/pieces/7?k=a&e=b", [], '');
ok('PDF à l’octet près', hash('sha256', $p['corps']) === $empreintePdf && $p['entetes']['content-type'][0] === 'application/pdf');
$r = sf_relais_requete('GET', "http://cockpit.test:$p1/formation/suivi-franchise/app/projet", [], '');
ok('nom inconnu du DNS : atteint quand même par 127.0.0.1, Host gardé', $r['code'] === 200 && echo_de($r)['host'] === "cockpit.test:$p1");
$r = sf_relais_requete('GET', "$base/formation/suivi-franchise/app/../../x", [], '');
ok('cURL ne réécrit pas le chemin (« .. » gardé)', (echo_de($r)['uri'] ?? '') === '/formation/suivi-franchise/app/../../x');
$r = sf_relais_requete('GET', "$base/formation/suivi-franchise/app/redir", [], '');
ok('redirection pas suivie', $r['code'] === 302);
$t = microtime(true); $m = sf_relais_requete('GET', "$base/lent", [], '', 2);
ok('cockpit muet : erreur en moins de 3 s', $m['erreur'] !== null && microtime(true) - $t < 3);

echo "De bout en bout (entrée du CRM → relais → faux cockpit)\n";
$p2 = port_libre();
mkdir("$dossier/sessions");
$crm = lancer($p2, __DIR__ . '/fixtures/crm-relais-entree.php', ['SF_FAUX_COCKPIT_BASE' => "http://cockpit.test:$p1",
    'SF_FAUX_SESSIONS' => "$dossier/sessions", 'PHP_CLI_SERVER_WORKERS' => '4']);
$api = "http://127.0.0.1:$p2/crm/api";

$r = http('POST', "$api/app/connexion", ['Content-Type: application/json', 'Cookie: crm_sid=zzz; cdn_app=abc; autre=2',
    'X-Forwarded-For: 6.6.6.6, 7.7.7.7', 'X-Forwarded-Proto: https', 'X-App-Token: tok', 'X-Service-Token: forge', 'X-Autre: non'], '{"pin":"123456"}');
$e = echo_de($r);
ok('POST connexion : 200 et méthode', $r['code'] === 200 && ($e['methode'] ?? '') === 'POST');
ok('chemin du cockpit', ($e['uri'] ?? '') === '/formation/suivi-franchise/app/connexion');
ok('par 127.0.0.1, Host du cockpit gardé', ($e['host'] ?? '') === "cockpit.test:$p1");
ok('seul le cookie cdn_app passe', ($e['cookie'] ?? null) === 'cdn_app=abc');
ok('X-Forwarded-For = l’adresse vue par le CRM, une seule, jamais celle du client', ($e['xff'] ?? null) === '127.0.0.1');
ok('X-Forwarded-Proto = la requête du CRM (http), pas celle du client', ($e['proto'] ?? null) === 'http');
ok('jeton de service du CRM, pas celui du client', ($e['jeton'] ?? null) === 'jeton-test');
ok('X-App-Token et Content-Type transmis', ($e['appToken'] ?? null) === 'tok' && ($e['contentType'] ?? null) === 'application/json');
ok('autre en-tête : pas transmis', array_key_exists('autre', $e) && $e['autre'] === null);
ok('corps transmis', ($e['corps'] ?? '') === hash('sha256', '{"pin":"123456"}'));
$ck = $r['entetes']['set-cookie'] ?? [];
ok('Set-Cookie au chemin /crm/api/app/ (http : sans Secure)', in_array('cdn_app=x; path=/crm/api/app/; HttpOnly', $ck, true));
ok('second Set-Cookie : chemin du CRM, sans Domain ni Secure', in_array('autre=1; Path=/crm/api/app/', $ck, true));
$r = http('POST', "http://127.0.0.1:$p2/crm/api/x;Domain=evil;Path=/;q=/api/app/connexion", ['Content-Type: application/json'], '{"pin":"1"}');
$ck = $r['entetes']['set-cookie'] ?? [];
ok('« ;Domain=evil » dans l’adresse : relayé, Set-Cookie au chemin par défaut, sans Domain', $r['code'] === 200
   && in_array('cdn_app=x; path=/crm/api/app/; HttpOnly', $ck, true) && !preg_grep('/domain|evil/i', $ck), json_encode($ck));
$r = http('GET', "$api/app/projet", ['User-Agent: Mozilla/5.0 (Linux; Android 15)']);
ok('User-Agent du téléphone transmis de bout en bout', (echo_de($r)['ua'] ?? null) === 'Mozilla/5.0 (Linux; Android 15)');
ok('Content-Type du cockpit', str_starts_with($r['entetes']['content-type'][0] ?? '', 'application/json'));

$r = http('GET', "$api/app/pieces/7?k=a%2Fb&e=123&p=4");
ok('PDF à l’octet près, avec Content-Type, Content-Disposition, Cache-Control', $r['code'] === 200 && hash('sha256', $r['corps']) === $empreintePdf
   && ($r['entetes']['content-type'][0] ?? '') === 'application/pdf'
   && ($r['entetes']['content-disposition'][0] ?? '') === 'inline; filename="annexe.pdf"'
   && ($r['entetes']['cache-control'][0] ?? '') === 'private, max-age=60');
$r = http('GET', "$api/formation-app/photo?t=abc");
ok('JPEG (formation-app) à l’octet près', $r['code'] === 200 && hash('sha256', $r['corps']) === $empreinteJpeg && ($r['entetes']['content-type'][0] ?? '') === 'image/jpeg');
$r = http('GET', "$api/app/projet?x=1&y=%C3%A9");
ok('requête d’origine gardée', (echo_de($r)['uri'] ?? '') === '/formation/suivi-franchise/app/projet?x=1&y=%C3%A9');
$gros = json_encode(['photo' => base64_encode(random_bytes(200 * 1024))]);
$r = http('POST', "$api/formation-app/photo-envoi", ['Content-Type: application/json'], $gros);
ok('photo envoyée (200 Ko de JSON) intacte', (echo_de($r)['corps'] ?? '') === hash('sha256', $gros) && (echo_de($r)['taille'] ?? 0) === strlen($gros));
$r = http('DELETE', "$api/formation-app/photo-envoi?id=3");
ok('DELETE transmis', (echo_de($r)['methode'] ?? '') === 'DELETE');
$r = http('POST', "$api/app/deconnexion");
ok('POST sans corps transmis', (echo_de($r)['methode'] ?? '') === 'POST' && (echo_de($r)['taille'] ?? -1) === 0);
$r = http('GET', "$api/app/absent");
ok('404 du cockpit rendu tel quel', $r['code'] === 404 && $r['corps'] === '{"error":"not_found"}');
$avant = recues();
foreach (["/crm/api/q/q/q/api/app/../../../X", "/crm/api/app/../../../X", "/crm/api/app/%2e%2e/%2e%2e/X", "/crm/api/app//x",
          "/crm/api/formation-app/./vue?t=a", "/crm/api/zz/api/formation-app/../../stores?a=1"] as $brut) {
    $r = http('GET', "http://127.0.0.1:$p2$brut");
    ok("adresse brute « $brut » : pas relayée, 400 (jamais les routes /app/* du CRM), contrôlée la session encore ouverte",
       $r['code'] === 400 && $r['corps'] === '{"error":"chemin"}' && ($r['entetes']['x-test-session'][0] ?? '') === 'ouverte', $r['code'] . ' ' . $r['corps'] . ' ' . json_encode($r['entetes']['x-test-session'] ?? null));
}
ok('… et rien n’est arrivé au cockpit', recues() === $avant);
$r = http('GET', "$api/app/projet");
ok('relayée : la session est libérée avant l’attente du cockpit (témoin de l’entrée)', $r['code'] === 200 && ($r['entetes']['x-test-session'][0] ?? '') === 'fermee', json_encode($r['entetes']['x-test-session'] ?? null));
$r = http('GET', "$api/candidates");
ok('chemin hors relais : 404 de l’entrée de test (rien de relayé)', $r['code'] === 404 && $r['corps'] === '');

$r = http('GET', "$api/app/pieces/7?k=a&e=b");
ok('X-Content-Type-Options du cockpit transmis (nosniff)', ($r['entetes']['x-content-type-options'][0] ?? '') === 'nosniff');
$r = http('GET', "$api/app/projet");
ok('… pas inventé quand le cockpit ne l’envoie pas', !isset($r['entetes']['x-content-type-options']));
$r = http('HEAD', "$api/app/projet");
ok('HEAD : 200, sans corps ni Content-Length', $r['code'] === 200 && $r['corps'] === '' && !isset($r['entetes']['content-length']),
   json_encode($r['entetes']['content-length'] ?? null));
ok('HEAD : Content-Type du cockpit rendu', str_starts_with($r['entetes']['content-type'][0] ?? '', 'application/json'));
$avant = recues();
$r = http('PUT', "$api/app/projet", ['Content-Type: application/json'], '{}');
ok('PUT : 405 JSON, Allow: GET, POST, DELETE, HEAD', $r['code'] === 405 && $r['corps'] === '{"error":"methode"}'
   && ($r['entetes']['allow'][0] ?? '') === 'GET, POST, DELETE, HEAD');
ok('… et rien n’est arrivé au cockpit', recues() === $avant);

// La session du CRM n'est pas gardée verrouillée pendant le relais : une autre requête du même navigateur (même
// cookie crm_sid) passe tout de suite, pendant que le cockpit met 2 s à répondre.
$cookie = 'Cookie: crm_sid=sfrelais' . bin2hex(random_bytes(6));
$mh = curl_multi_init();
$lent = curl_init("$api/app/attente");
$vite = curl_init("$api/session");
foreach ([$lent, $vite] as $c) curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => [$cookie]]);
curl_multi_add_handle($mh, $lent);
$t0 = microtime(true);
$ajoute = false;
do {
    curl_multi_exec($mh, $actifs);
    if (!$ajoute && microtime(true) - $t0 > 0.4) { curl_multi_add_handle($mh, $vite); $ajoute = true; $actifs = 1; }
    curl_multi_select($mh, 0.05);
} while ($actifs > 0 || !$ajoute);
ok('relais lent (2 s) : la session du CRM est libérée tout de suite (une autre requête passe en moins d’1 s)',
   curl_multi_getcontent($vite) === 'ok' && curl_getinfo($vite, CURLINFO_TOTAL_TIME) < 1.0 && curl_getinfo($lent, CURLINFO_TOTAL_TIME) >= 1.9,
   sprintf('lent %.2f s, autre %.2f s', curl_getinfo($lent, CURLINFO_TOTAL_TIME), curl_getinfo($vite, CURLINFO_TOTAL_TIME)));
foreach ([$lent, $vite] as $c) { curl_multi_remove_handle($mh, $c); curl_close($c); }
curl_multi_close($mh);

arreter($cockpit);
$t = microtime(true);
$r = http('GET', "$api/app/projet");
ok('cockpit arrêté : 502 JSON', $r['code'] === 502 && $r['corps'] === '{"error":"suivi_franchise_injoignable"}'
   && str_starts_with($r['entetes']['content-type'][0] ?? '', 'application/json'));
ok('… et vite (< 20 s)', microtime(true) - $t < 20);
arreter($crm);

array_map('unlink', glob("$dossier/sessions/*"));
rmdir("$dossier/sessions");
array_map('unlink', glob("$dossier/*"));
rmdir($dossier);
echo "\n$reussis réussis, $rates ratés\n";
exit($rates === 0 ? 0 : 1);
