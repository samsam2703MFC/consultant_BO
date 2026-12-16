<?php
/**
 * Entrée de l'API du CRM réduite au relais, pour tools/test-sf-relais.php (routeur de `php -S`, jamais sous Apache).
 * Relais allumé ; adresse du cockpit = SF_FAUX_COCKPIT_BASE ; chemin calculé comme index.php.
 */
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }

function setting(string $k): ?string { return $k === 'sf_apps_cockpit' ? '1' : null; }
function nl_cockpit_base(): string { return rtrim((string) getenv('SF_FAUX_COCKPIT_BASE'), '/'); }
function db(): PDO { static $p = null; return $p ??= new PDO('sqlite::memory:'); }
function cles_jeton_service(PDO $pdo): string { return 'jeton-test'; }
require __DIR__ . '/../../lib/sf_relais.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = preg_replace('#^.*/api#', '', $path);
$path = '/' . trim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
sf_relais($method, $path) || http_response_code(404);
