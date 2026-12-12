<?php
/**
 * PDO connection factory (singleton per request).
 */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = (require __DIR__ . '/config.php')['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $cfg['host'], $cfg['port'], $cfg['name'], $cfg['charset']
    );

    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        error_log('db connect: ' . $e->getMessage());
        echo json_encode(['error' => 'db_connection_failed']);
        exit;
    }

    // Tables cd_* / fl_* / meta_connexion regroupées sous crm_ (prefixe_crm.php) : fait une fois, avant toute requête.
    require_once __DIR__ . '/prefixe_crm.php';
    try {
        prefixe_crm_2026_10($pdo);
    } catch (Throwable $e) {
        error_log('db prefixe: ' . $e->getMessage());
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'db_migration_failed']);
        exit;
    }

    return $pdo;
}
