<?php
/**
 * Entrée de l'API du CRM réduite au relais, pour tools/test-sf-relais.php (routeur de `php -S`, jamais sous Apache).
 * Relais allumé ; adresse du cockpit = SF_FAUX_COCKPIT_BASE ; chemin calculé comme index.php. Comme index.php, chaque
 * requête ouvre la session du CRM (`crm_sid`, fichiers dans SF_FAUX_SESSIONS) ; `/crm/api/session` ne fait que l'ouvrir
 * (le test vérifie qu'un relais lent ne la garde pas verrouillée) ; l'en-tête X-Test-Session dit si la session était encore
 * ouverte quand la réponse est partie.
 */
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }

function setting(string $k): ?string { return $k === 'sf_apps_cockpit' ? '1' : null; }
function nl_cockpit_base(): string { return rtrim((string) getenv('SF_FAUX_COCKPIT_BASE'), '/'); }
function db(): PDO { static $p = null; return $p ??= new PDO('sqlite::memory:'); }
function cles_jeton_service(PDO $pdo): string { return 'jeton-test'; }
require __DIR__ . '/../../lib/sf_relais.php';

session_save_path((string) getenv('SF_FAUX_SESSIONS'));
session_name('crm_sid');
session_start();
// Témoin pour le test : l'état de la session au moment où partent les en-têtes de la réponse (« ouverte » : le relais n'a
// pas encore libéré la session ; « fermee » : il l'a libérée avant d'attendre le cockpit).
header_register_callback(function (): void { header('X-Test-Session: ' . (session_status() === PHP_SESSION_ACTIVE ? 'ouverte' : 'fermee')); });

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = preg_replace('#^.*/api#', '', $path);
$path = '/' . trim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($path === '/session') { echo 'ok'; exit; }
sf_relais($method, $path) || http_response_code(404);
