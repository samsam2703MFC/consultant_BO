<?php
/**
 * Entrée de l'API du CRM réduite aux routes /suivi-franchise/* (lib/sf_cockpit.php), pour tools/test-sf-bascule.php
 * (routeur de `php -S`, jamais sous Apache). Réglages dans un fichier JSON (SF_FAUX_REGLAGES), fiches dans une base
 * SQLite (SF_FAUX_DB) ou MariaDB (SF_FAUX_DSN, SF_FAUX_DB_USER, SF_FAUX_DB_PASS), journal d'audit dans SF_FAUX_AUDIT. Le compte connecté est donné par les
 * en-têtes X-Test-Nom / X-Test-Role (banc d'essai seulement).
 */
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }

function reglages_lire(): array
{
    $r = json_decode((string) @file_get_contents((string) getenv('SF_FAUX_REGLAGES')), true);
    return is_array($r) ? $r : [];
}
function setting(string $k): ?string { $r = reglages_lire(); return isset($r[$k]) && $r[$k] !== '' ? (string) $r[$k] : null; }
function setting_put(string $k, string $v): void
{
    $r = reglages_lire();
    $r[$k] = $v;
    file_put_contents((string) getenv('SF_FAUX_REGLAGES'), json_encode($r), LOCK_EX);
}
// La règle de nl_cockpit_base : l'adresse réglée (`cockpit_api`).
function nl_cockpit_base(): string { return rtrim((string) setting('cockpit_api'), '/'); }
function db(): PDO
{
    static $p = null;
    if ($p === null) {
        // SF_FAUX_DSN (MariaDB crm_test, le passage de relais), sinon la base SQLite SF_FAUX_DB.
        $dsn = (string) getenv('SF_FAUX_DSN');
        $p = $dsn !== '' ? new PDO($dsn, (string) getenv('SF_FAUX_DB_USER'), (string) getenv('SF_FAUX_DB_PASS')) : new PDO('sqlite:' . getenv('SF_FAUX_DB'));
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }
    return $p;
}
function cles_jeton_service(PDO $pdo): string { return (string) getenv('SF_FAUX_JETON'); }
function audit_log(string $action, string $entityType = '', string $entityRef = '', $detail = null, ?array $actor = null): void
{
    $u = $actor ?? crm_current_user();   // comme le vrai : le compte connecté
    file_put_contents((string) getenv('SF_FAUX_AUDIT'), json_encode(['action' => $action, 'type' => $entityType, 'ref' => $entityRef, 'detail' => $detail, 'par' => $u['name'] ?? null]) . "\n", FILE_APPEND | LOCK_EX);
}
function crm_current_user(): ?array
{
    return ['id' => 1, 'name' => (string) ($_SERVER['HTTP_X_TEST_NOM'] ?? 'Pierre Test'), 'role' => (string) ($_SERVER['HTTP_X_TEST_ROLE'] ?? 'consultant')];
}
require __DIR__ . '/../../lib/sf_cockpit.php';
require __DIR__ . '/../../lib/projets.php';

header('Content-Type: application/json; charset=utf-8');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = '/' . trim((string) preg_replace('#^.*/api#', '', $path), '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$user = crm_current_user();
$corps = json_decode((string) file_get_contents('php://input'), true);
$r = sf_suivi_route($method, $path, $user, $_GET, is_array($corps) ? $corps : []);
if ($r === null) { http_response_code(404); echo '{"error":"not_found"}'; exit; }
$c = (int) ($r['_code'] ?? 200);
unset($r['_code']);
http_response_code($c);
echo json_encode($r, JSON_UNESCAPED_UNICODE);
