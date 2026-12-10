#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de PanelApi::utiliser() (10/12/2026) — la VRAIE classe (shared/src/panel_api.php), sans base : Db et setting()
 * sont des doublures qui notent ce qui touche à `panelApiToken`. Le « panel » est un serveur PHP local (127.0.0.1),
 * aucun hôte de TF Buddy n'est contacté.
 *
 *   php shared/bin/tests_panel_api_utiliser.php
 *
 * Ce que l'essai sur l'environnement de test exige : un compte de remplacement qui ne lit, n'écrit et n'efface jamais le
 * jeton de production en cache, et qui écarte un jeton d'administrateur imposé.
 */

final class Db
{
    public static array $exec = [];
    public static function exec(string $sql, array $a = []): void { self::$exec[] = [$sql, $a]; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function config(): array { return ['panelApi' => ['base' => 'https://production.invalide/api/v1', 'phone' => 'prod', 'password' => 'prod']]; }
}
$LECTURES = [];
function setting(string $k, mixed $d = null): mixed
{
    global $LECTURES;
    $LECTURES[] = $k;
    if ($k === 'panelApiToken') { return ['token' => 'JETON-DE-PRODUCTION', 'exp' => time() + 1000]; }
    return $d;
}

require __DIR__ . '/../src/panel_api.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// Le « panel » de test : un serveur PHP local qui accepte la connexion et répond à /ping avec le jeton reçu.
$dir = sys_get_temp_dir() . '/tests_panel_api_utiliser_' . getmypid();
mkdir($dir);
file_put_contents($dir . '/routeur.php', <<<'PHP'
<?php
$chemin = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
if ($chemin === '/api/v1/consultant/auth/login') {
    $c = json_decode(file_get_contents('php://input'), true) ?: [];
    if (($c['phone'] ?? '') === 'tel-test' && ($c['password'] ?? '') === 'mdp-test') { echo json_encode(['access_token' => 'JETON-DE-TEST']); }
    else { http_response_code(401); echo json_encode(['message' => 'refuse']); }
    return;
}
if ($chemin === '/api/v1/ping') { echo json_encode(['jeton' => $_SERVER['HTTP_AUTHORIZATION'] ?? '']); return; }
http_response_code(404); echo '{}';
PHP);
$sock = stream_socket_server('tcp://127.0.0.1:0', $en, $es);
$port = (int) substr(stream_socket_get_name($sock, false), strrpos(stream_socket_get_name($sock, false), ':') + 1);
fclose($sock);
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, $dir . '/routeur.php'], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(static function () use ($proc, $dir): void { proc_terminate($proc); @unlink($dir . '/routeur.php'); @rmdir($dir); });
for ($i = 0; $i < 50; $i++) { $c = @fsockopen('127.0.0.1', $port, $n, $s, 0.1); if ($c) { fclose($c); break; } usleep(100000); }

echo "utiliser()\n";
$base = 'http://127.0.0.1:' . $port . '/api/v1';
PanelApi::$jetonImpose = 'JETON-ADMIN';
try { PanelApi::utiliser([]); verifie('utiliser([]) est refusé', false); }
catch (InvalidArgumentException $e) { verifie('utiliser([]) est refusé', true); }
verifie('un compte incomplet est refusé aussi', (static function (): bool { try { PanelApi::utiliser(['base' => 'x', 'phone' => 'y']); return false; } catch (InvalidArgumentException $e) { return true; } })());

PanelApi::utiliser(['base' => $base . '/', 'phone' => 'tel-test', 'password' => 'mdp-test']);
verifie('utiliser() change la base', PanelApi::config()['base'] === $base, PanelApi::config()['base']);
verifie('le compte de remplacement est configuré', PanelApi::configured());

$r = PanelApi::requete('GET', '/ping');
verifie('la connexion de test marche', $r['code'] === 200, json_encode($r));
verifie('la requête porte le jeton de test, ni celui de production ni celui de l\'administrateur', ($r['data']['jeton'] ?? '') === 'Bearer JETON-DE-TEST', json_encode($r['data']));
PanelApi::oublierJeton();
PanelApi::$jetonImpose = 'JETON-ADMIN';
$r = PanelApi::requete('GET', '/ping');
verifie('un jeton imposé après coup est écarté', ($r['data']['jeton'] ?? '') === 'Bearer JETON-DE-TEST', json_encode($r['data']));
verifie('oublierJeton() garde la configuration de test', PanelApi::config()['base'] === $base);

echo "le jeton de production reste en cache\n";
global $LECTURES;
verifie('panelApiToken n\'est jamais lu', !in_array('panelApiToken', $LECTURES, true), implode(',', $LECTURES));
$touche = array_filter(Db::$exec, static fn (array $e): bool => str_contains(json_encode($e), 'panelApiToken'));
verifie('panelApiToken n\'est jamais écrit ni supprimé', $touche === [], json_encode(array_values($touche)));
verifie('aucune écriture en base du tout', Db::$exec === [], json_encode(Db::$exec));

echo "\n$ok ok, $ko KO\n";
exit($ko === 0 ? 0 : 1);
