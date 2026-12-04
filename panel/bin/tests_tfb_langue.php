#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de la langue demandée à TF Buddy (shared/src/panel_api.php, PanelApi::http ; décision 02 de l'audit du
 * 04/12/2026, `docs/maquettes/decisions-audit/02-accept-language-fr`) — contre un faux TF Buddy local (`php -S`), sans
 * base : les réglages vivent en mémoire.
 *
 *   php panel/bin/tests_tfb_langue.php
 *
 * Une lecture (GET) part avec `Accept-Language: fr` : le message d'un refus revient en français, comme TF Buddy le fait
 * (« Token invalide » au lieu de « Token nieprawidłowy »). Une écriture (POST, PATCH, PUT, DELETE) et la connexion partent
 * sans en-tête de langue, comme avant ; une lecture dont l'adresse dit déjà sa langue (`lang=`, `language=`, `locale=`)
 * aussi.
 */
$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// --- Le faux TF Buddy : chaque requête est notée (verbe, chemin, en-tête de langue reçu) ; `/refus` rend le 401 de TF
// Buddy dans la langue demandée (polonais sans en-tête, comme le vrai).
$dir = sys_get_temp_dir() . '/tests_tfb_langue_' . getmypid();
@mkdir($dir);
$journal = $dir . '/journal';
file_put_contents($journal, '');
file_put_contents($dir . '/routeur.php', '<?php
header("Content-Type: application/json");
$uri = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
$langue = $_SERVER["HTTP_ACCEPT_LANGUAGE"] ?? "";
file_put_contents(' . var_export($journal, true) . ', json_encode([$_SERVER["REQUEST_METHOD"], $_SERVER["REQUEST_URI"], $langue]) . "\n", FILE_APPEND);
if ($uri === "/api/v1/consultant/auth/login") { echo json_encode(["access_token" => "neuf"]); return true; }
if ($uri === "/api/v1/refus") {
    http_response_code(401);
    echo json_encode(["status" => "error", "code" => 401, "description" => str_starts_with($langue, "fr") ? "Token invalide" : "Token nieprawidłowy"]);
    return true;
}
echo json_encode(["data" => ["chemin" => $uri]]);
return true;
');
$s = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1);
fclose($s);
$srv = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, $dir . '/routeur.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $tubes);
$pret = false;
for ($i = 0; $i < 50 && !$pret; $i++) { $c = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.2); if ($c) { fclose($c); $pret = true; } else { usleep(100000); } }
register_shutdown_function(static function () use ($srv, $dir): void {
    proc_terminate($srv);
    foreach (glob($dir . '/*') ?: [] as $f) { @unlink($f); }
    @rmdir($dir);
});

// --- Doublures : la base et les réglages en mémoire.
$GLOBALS['REGLAGES'] = [];
final class Db {
  static function config(): array { return ['panelApi' => ['base' => $GLOBALS['BASE'], 'phone' => '0470000000', 'password' => 'x']]; }
  static function exec(string $q, array $a = []): int
  {
      if (str_starts_with($q, 'INSERT INTO ceo_app_setting')) { $GLOBALS['REGLAGES'][$a[0]] = json_decode($a[1], true); }
      if (str_starts_with($q, 'DELETE FROM ceo_app_setting')) { unset($GLOBALS['REGLAGES'][$a[0]]); }
      return 1;
  }
}
function setting(string $k, $d = null) { return $GLOBALS['REGLAGES'][$k] ?? $d; }
$GLOBALS['BASE'] = 'http://127.0.0.1:' . $port . '/api/v1';
require __DIR__ . '/../../shared/src/panel_api.php';

/** Les requêtes reçues par le faux TF Buddy depuis le dernier appel : [verbe, adresse, langue]. */
$recues = static function () use ($journal): array {
    $l = array_values(array_filter(array_map(static fn ($x) => json_decode($x, true), explode("\n", (string) file_get_contents($journal)))));
    file_put_contents($journal, '');
    return $l;
};
/** La langue reçue pour le verbe et le chemin donnés (null : la requête n'est pas arrivée). */
$langueDe = static function (array $L, string $verbe, string $debut): ?string {
    foreach ($L as [$v, $u, $lg]) { if ($v === $verbe && str_starts_with($u, '/api/v1' . $debut)) { return $lg; } }
    return null;
};

echo "La langue demandée à TF Buddy (décision 02)\n";
verifie('le faux TF Buddy répond', $pret);

$r = PanelApi::get('/shops/3/statistics/daily-summary?date=2026-12-01');
$L = $recues();
verifie('la connexion (POST) : sans en-tête de langue', $langueDe($L, 'POST', '/consultant/auth/login') === '', json_encode($L));
verifie('une lecture (get) : Accept-Language: fr', $langueDe($L, 'GET', '/shops/3/statistics/daily-summary') === 'fr', json_encode($L));

PanelApi::sondeGet('/shops/3/products');
PanelApi::requete('GET', '/shops/3/clients');
PanelApi::sonde('GET', '/shops/3/costs');
$L = $recues();
verifie('sondeGet, requete GET, sonde GET : fr', $langueDe($L, 'GET', '/shops/3/products') === 'fr' && $langueDe($L, 'GET', '/shops/3/clients') === 'fr'
    && $langueDe($L, 'GET', '/shops/3/costs') === 'fr', json_encode($L));

PanelApi::requete('POST', '/shops/3/corrections', ['a' => 1]);
PanelApi::requete('PATCH', '/shops/3/clients/7', ['b' => 2]);
PanelApi::envoi('PUT', '/shops/3/costs/4', ['c' => 3]);
PanelApi::sonde('DELETE', '/shops/3/notes/5');
PanelApi::post('/shops/3/notes', ['d' => 4]);
$L = $recues();
verifie('les écritures (POST, PATCH, PUT, DELETE) : sans en-tête de langue, comme avant',
    $langueDe($L, 'POST', '/shops/3/corrections') === '' && $langueDe($L, 'PATCH', '/shops/3/clients/7') === ''
    && $langueDe($L, 'PUT', '/shops/3/costs/4') === '' && $langueDe($L, 'DELETE', '/shops/3/notes/5') === ''
    && $langueDe($L, 'POST', '/shops/3/notes') === '', json_encode($L));

PanelApi::sondeGet('/shops/3/price-list?lang=nl');
PanelApi::sondeGet('/shops/3/templates?type=x&language=en');
PanelApi::sondeGet('/shops/3/rapport?locale=pl');
$L = $recues();
verifie('une adresse qui dit sa langue (lang, language, locale) : sans en-tête', $langueDe($L, 'GET', '/shops/3/price-list') === ''
    && $langueDe($L, 'GET', '/shops/3/templates') === '' && $langueDe($L, 'GET', '/shops/3/rapport') === '', json_encode($L));

$r = PanelApi::sondeGet('/refus');
verifie('le refus de TF Buddy revient en français (« Token invalide »), ce que le dashboard montre',
    (int) $r['code'] === 401 && (($r['corps']['description'] ?? '') === 'Token invalide'), json_encode($r, JSON_UNESCAPED_UNICODE));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
