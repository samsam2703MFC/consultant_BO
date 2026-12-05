<?php
// Banc de l'équipe des agents : la production du cockpit en LECTURE SEULE. Tout ce qui n'est pas un GET est refusé ici.
//   php -S 127.0.0.1:<port> proxy_lecture.php
declare(strict_types=1);
const BANC_PROD = 'http://185.180.206.46';
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { http_response_code(403); echo '{"error":"banc : lecture seule"}'; return; }
$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
if (!str_starts_with($uri, '/consulant_bo/api/cockpit/')) { http_response_code(404); echo '{"error":"banc : hors du cockpit"}'; return; }
$ch = curl_init(BANC_PROD . $uri);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => ['Accept: application/json'], CURLOPT_FOLLOWLOCATION => false]);
$r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
http_response_code($r === false ? 504 : $code);
echo $r === false ? '{"error":"banc : production muette"}' : $r;
