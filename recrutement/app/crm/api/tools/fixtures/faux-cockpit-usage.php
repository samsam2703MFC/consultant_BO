<?php
/**
 * Faux cockpit pour tools/test-usage-relais.php (routeur de `php -S`, jamais sous Apache).
 * Range chaque requête reçue dans le journal USAGE_FAUX_JOURNAL (une ligne JSON : méthode, chemin, jeton de service,
 * type du corps, corps) et répond 200 {ok: true} ; sur `/panne/…`, 500.
 */
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }

$chemin = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$ligne = [
    'methode' => $_SERVER['REQUEST_METHOD'] ?? '',
    'chemin'  => $chemin,
    'jeton'   => $_SERVER['HTTP_X_SERVICE_TOKEN'] ?? null,
    'type'    => $_SERVER['CONTENT_TYPE'] ?? ($_SERVER['HTTP_CONTENT_TYPE'] ?? ''),
    'corps'   => json_decode((string) file_get_contents('php://input'), true),
];
if (($j = getenv('USAGE_FAUX_JOURNAL')) !== false && $j !== '') {
    file_put_contents($j, json_encode($ligne, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}
header('Content-Type: application/json; charset=utf-8');
if (str_starts_with($chemin, '/panne/')) { http_response_code(500); echo '{"error":"panne"}'; exit; }
echo '{"ok":true}';
