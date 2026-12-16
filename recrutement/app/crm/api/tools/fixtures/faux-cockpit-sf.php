<?php
/**
 * Faux cockpit pour tools/test-sf-relais.php (routeur de `php -S`, jamais sous Apache).
 * Rend ce qu'il reçoit (méthode, chemin, en-têtes utiles, empreinte du corps) et, sur des chemins réservés :
 * un PDF et un JPEG (fichiers donnés par SF_FAUX_PDF / SF_FAUX_JPEG), un Set-Cookie au chemin du cockpit,
 * une redirection, une attente de 30 s, une attente de 2 s (`app/attente` : le verrou de session du CRM).
 * Le PDF porte `X-Content-Type-Options: nosniff` (le relais doit le rendre).
 */
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }

// Chaque requête reçue, une ligne (le test vérifie que rien n'est arrivé quand rien ne devait arriver).
if (($j = getenv('SF_FAUX_JOURNAL')) !== false && $j !== '') file_put_contents($j, ($_SERVER['REQUEST_URI'] ?? '') . "\n", FILE_APPEND | LOCK_EX);
$chemin = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$corps = (string) file_get_contents('php://input');
$p = '/formation/suivi-franchise';

if ($chemin === '/lent') { sleep(30); echo 'trop tard'; exit; }
if ($chemin === "$p/app/attente") { sleep(2); header('Content-Type: application/json'); echo '{"ok":true}'; exit; }
if ($chemin === "$p/app/redir") { header('Location: https://ailleurs.example/'); http_response_code(302); exit; }
if (preg_match('#^' . preg_quote($p, '#') . '/app/pieces/\d+$#', $chemin)) {
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="annexe.pdf"');
    header('Cache-Control: private, max-age=60');
    header('X-Content-Type-Options: nosniff');
    readfile((string) getenv('SF_FAUX_PDF'));
    exit;
}
if ($chemin === "$p/formation-app/photo") {
    header('Content-Type: image/jpeg');
    readfile((string) getenv('SF_FAUX_JPEG'));
    exit;
}
if ($chemin === "$p/app/connexion") {
    header('Set-Cookie: cdn_app=x; path=/suivi-franchise/api/app/; HttpOnly', false);
    header('Set-Cookie: autre=1; Path=/suivi-franchise/; Domain=cockpit.test; Secure', false);
}
if ($chemin === "$p/app/absent") { http_response_code(404); header('Content-Type: application/json'); echo '{"error":"not_found"}'; exit; }

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'methode' => $_SERVER['REQUEST_METHOD'] ?? '',
    'uri' => $_SERVER['REQUEST_URI'] ?? '',
    'host' => $_SERVER['HTTP_HOST'] ?? '',
    'cookie' => $_SERVER['HTTP_COOKIE'] ?? null,
    'contentType' => $_SERVER['CONTENT_TYPE'] ?? ($_SERVER['HTTP_CONTENT_TYPE'] ?? null),
    'appToken' => $_SERVER['HTTP_X_APP_TOKEN'] ?? null,
    'xff' => $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
    'proto' => $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null,
    'jeton' => $_SERVER['HTTP_X_SERVICE_TOKEN'] ?? null,
    'autre' => $_SERVER['HTTP_X_AUTRE'] ?? null,
    'ua' => $_SERVER['HTTP_USER_AGENT'] ?? null,
    'corps' => hash('sha256', $corps),
    'taille' => strlen($corps),
]);
