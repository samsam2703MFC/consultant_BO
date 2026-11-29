<?php
// Un faux ERP (TFBuddy) pour les tests de l'accès (29/11/2026) : trois réalms, trois comptes, leurs magasins.
// php -S 127.0.0.1:18941 trooper/tests/faux_erp.php — journal des appels dans FAUX_ERP_JOURNAL.
declare(strict_types=1);
$m = $_SERVER['REQUEST_METHOD']; $u = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$corps = json_decode((string) file_get_contents('php://input'), true) ?: [];
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
if ($j = getenv('FAUX_ERP_JOURNAL')) file_put_contents($j, json_encode(['m' => $m, 'u' => $_SERVER['REQUEST_URI'], 'auth' => $auth]) . "\n", FILE_APPEND);
header('Content-Type: application/json');
$rep = function (int $c, array $b) { http_response_code($c); echo json_encode($b); exit; };
const COMPTES = ['+32470000001' => ['admin', 'pdg-secret'], '+32470000002' => ['consultant', 'conseil-secret'], '+32470000003' => ['owner', 'franchise-secret'],
    '+32470000004' => ['admin', 'adjoint-secret']];
if ($m === 'POST' && preg_match('#^/api/v1/(admin|consultant|owner)/auth/login$#', $u, $r)) {
    $c = COMPTES[(string) ($corps['phone'] ?? '')] ?? null;
    if (!$c || $c[1] !== ($corps['password'] ?? '')) $rep(401, ['error' => 'invalid credentials']);
    if ($c[0] !== $r[1]) $rep(403, ['error' => 'no membership']);
    $rep(200, ['data' => ['access_token' => "tok-{$r[1]}-" . substr((string) $corps['phone'], -1), 'refresh_token' => "ref-{$r[1]}", 'expires_in' => 900]]);
}
if ($m === 'POST' && preg_match('#^/api/v1/(admin|consultant|owner)/auth/refresh$#', $u, $r))
    $rep(200, ['data' => ['access_token' => "tok-{$r[1]}-neuf", 'refresh_token' => "ref-{$r[1]}-2", 'expires_in' => 900]]);
$realm = preg_match('#^Bearer tok-(admin|consultant|owner)-#', $auth, $t) ? $t[1] : '';
if ($m === 'GET' && $u === '/api/v1/owner/shops') { if ($realm !== 'owner') $rep(401, []); $rep(200, ['data' => [['id' => 4, 'name' => 'Halle'], ['id' => 7, 'name' => 'Corbais']]]); }
if ($m === 'GET' && $u === '/api/v1/consultant/shops') { if ($realm !== 'consultant') $rep(401, []); $rep(200, ['data' => [['id' => 4, 'name' => 'Halle'], ['id' => 9, 'name' => 'Gosselies']]]); }
if ($m === 'GET' && $u === '/api/v1/owner/network/dashboard/today') { if ($realm !== 'owner') $rep(401, []); $rep(200, ['data' => ['revenue' => 1234.5, 'target' => 1100]]); }
if ($m === 'GET' && preg_match('#^/api/v1/consultant/shops/(\d+)/pnl$#', $u, $r)) { if ($realm !== 'consultant') $rep(401, []); $rep(200, ['data' => ['shop' => (int) $r[1], 'margin' => 0.31]]); }
$rep(404, ['error' => 'not found']);
