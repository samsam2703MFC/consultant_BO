<?php
declare(strict_types=1);

function expectInternalApiHttp(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$htaccess = file_get_contents(__DIR__ . '/../public/.htaccess');
$api = file_get_contents(__DIR__ . '/../public/api.php');
$routes = file_get_contents(__DIR__ . '/../App/Core/Routes/ApiRoutes.php');

expectInternalApiHttp(str_contains($htaccess, 'RewriteRule ^api/(.*)$ api.php [QSA,L]'), 'HTTP /api requests must be forwarded to api.php without a redirect.');
expectInternalApiHttp(!preg_match('/^\s*RewriteRule\b.*\[(?:[^\]]*,)?R(?:=\d+)?(?:,[^\]]*)?\]/mi', $htaccess) && !preg_match('/^\s*RewriteCond\b.*(?:HTTPS|X_FORWARDED_PROTO)/mi', $htaccess), 'The API rewrite configuration must not force HTTP requests to HTTPS.');
expectInternalApiHttp(str_contains($routes, '/api/internal/v1/client-orders'), 'The internal client-orders endpoint must remain registered.');
expectInternalApiHttp(!str_contains($routes, "'auth' => 'device'"), 'Internal API routes carry no per-route flag : the gate covers every /api/internal/ path.');
// [447] Décision du 29.11.2026 : contrôle par appareil rebranché, en journal d'abord (refus seulement si api.internal_auth_enforce = 1).
expectInternalApiHttp(str_contains($api, "str_starts_with(\$uri, '/api/internal/')") && str_contains($api, 'InternalApiGate::class)->check($uri, $_SERVER)'), 'The device gate must run for every /api/internal/ request.');
expectInternalApiHttp(str_contains((string) file_get_contents(__DIR__ . '/../migrations/tfb/261_internal_api_auth.sql'), "('api.internal_auth_enforce', '0', '0', 'bool'"), 'Journal first : enforcement is off by default.');

echo "internal_api_http_contract_test: OK\n";
