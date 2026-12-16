<?php
/**
 * Faux cockpit pour tools/test-sf-bascule.php (routeur de `php -S`, jamais sous Apache) : imite les routes
 * d'intégration du Suivi franchisé (`/formation/suivi-franchise/integration/*`).
 *   - sans le bon jeton (SF_FAUX_JETON) : 401 {"error":"jeton de service"}, comme le vrai ;
 *   - GET etat : {actif, migration, crmUrl}, servi même éteint (état lu dans le fichier SF_FAUX_ETAT) ;
 *   - GET dossiers/{n} : le dossier du fichier d'état, sinon 404 — comme le vrai (sf_dossier_lire), il porte son
 *     `id` ; un dossier sans `id` dans le fichier imite un cockpit d'avant (le CRM retombe sur la page des dossiers) ;
 *   - echo : rend ce qu'il a reçu ; lent : attend 3 s.
 * Chaque requête reçue est notée, une ligne JSON, dans SF_FAUX_JOURNAL.
 */
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }

$chemin = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
// L'API du cockpit vit sous « /api/cockpit » (l'adresse de nl_cockpit_base) ou à la racine : les deux sont servies.
$chemin = (string) preg_replace('#^/api/cockpit(?=/)#', '', $chemin);
$methode = $_SERVER['REQUEST_METHOD'] ?? '';
$corps = (string) file_get_contents('php://input');
$recu = [
    'methode' => $methode,
    'uri' => $_SERVER['REQUEST_URI'] ?? '',
    'jeton' => $_SERVER['HTTP_X_SERVICE_TOKEN'] ?? null,
    'contentType' => $_SERVER['CONTENT_TYPE'] ?? ($_SERVER['HTTP_CONTENT_TYPE'] ?? null),
    'accept' => $_SERVER['HTTP_ACCEPT'] ?? null,
    'corps' => $corps,
];
if (($j = getenv('SF_FAUX_JOURNAL')) !== false && $j !== '') file_put_contents($j, json_encode($recu, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);

header('Content-Type: application/json; charset=utf-8');
$p = '/formation/suivi-franchise/integration';
if (!str_starts_with($chemin, "$p/")) { http_response_code(404); echo '{"error":"Route inconnue"}'; exit; }
$jeton = (string) ($_SERVER['HTTP_X_SERVICE_TOKEN'] ?? '');
if ($jeton === '' || !hash_equals((string) getenv('SF_FAUX_JETON'), $jeton)) { http_response_code(401); echo '{"error":"jeton de service"}'; exit; }

$etat = json_decode((string) @file_get_contents((string) getenv('SF_FAUX_ETAT')), true);
$etat = is_array($etat) ? $etat : [];
$reste = substr($chemin, strlen($p));

if ($methode === 'GET' && $reste === '/etat') {
    echo json_encode(['actif' => (bool) ($etat['actif'] ?? false), 'migration' => (bool) ($etat['migration'] ?? false), 'crmUrl' => 'https://crm.test/crm']);
    exit;
}
if ($methode === 'GET' && preg_match('#^/dossiers/(\d+)$#', $reste, $m)) {
    $d = $etat['dossiers'][$m[1]] ?? null;
    if (!is_array($d)) { http_response_code(404); echo '{"error":"Dossier inconnu"}'; exit; }
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}
if ($reste === '/echo') { echo json_encode($recu, JSON_UNESCAPED_UNICODE); exit; }
if ($reste === '/lent') { sleep(3); echo '{"trop":"tard"}'; exit; }
http_response_code(404);
echo '{"error":"Route inconnue"}';
