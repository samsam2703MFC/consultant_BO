<?php
/**
 * Franchise Landing — minimal API. Only endpoint: POST /lead (contact form).
 */
declare(strict_types=1);

require __DIR__ . '/db.php';
$config = require __DIR__ . '/config.php';

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = array_map('trim', explode(',', (string) ($config['cors_origins'] ?? '')));
if ($origin && in_array($origin, $allowed, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
}
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }

function out($d, int $c = 200): void { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = preg_replace('#^.*/api#', '', $path);
$path = '/' . trim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST' && $path === '/lead') {
    $raw = file_get_contents('php://input');
    $b = json_decode($raw ?: '[]', true);
    if (!is_array($b)) $b = $_POST;
    $first = trim((string) ($b['first'] ?? ''));
    $last  = trim((string) ($b['last'] ?? ''));
    $email = trim((string) ($b['email'] ?? ''));
    if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        out(['error' => 'invalid', 'message' => 'Prénom, nom et e-mail valides requis.'], 422);
    }
    try {
        $st = db()->prepare(
            'INSERT INTO fl_leads (first_name, last_name, email, phone, message, source, created_at)
             VALUES (?,?,?,?,?,?, NOW())'
        );
        $st->execute([
            $first, $last, $email,
            trim((string) ($b['phone'] ?? '')),
            trim((string) ($b['message'] ?? '')),
            'franchise-landing',
        ]);
        out(['ok' => true, 'id' => (int) db()->lastInsertId()]);
    } catch (Throwable $e) {
        out(['error' => 'server_error', 'message' => $e->getMessage()], 500);
    }
}

out(['error' => 'not_found', 'path' => $path], 404);
