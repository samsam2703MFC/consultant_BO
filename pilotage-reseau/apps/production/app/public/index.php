<?php

use App\Core\App;

$GLOBALS['ERP_T0'] = microtime(true);

// Własne ciasteczko sesji ERP, ograniczone do katalogu aplikacji: na wspólnym
// serwerze (cockpit, panel) sesja innej aplikacji nie może otworzyć ERP.
session_name('ERPSESSID');
session_set_cookie_params([
    'path'     => rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
$GLOBALS['ERP_TIMING']['session'] = (microtime(true) - $GLOBALS['ERP_T0']) * 1000;

$tInit = microtime(true);
require __DIR__ . "/../App/Core/init.php";
erp_timing('init', $tInit);

DEBUG ? ini_set('display_errors', 1) : ini_set('display_errors', 0);


try {
    (new App)->loadController();
} catch (\Throwable $e) {
    // Przed kontrolerem (baza niedostępna, kontener) : nigdy pustej strony ani śladu wywołań ; numer jest w logu.
    $message = \App\Core\Web\ErrorReference::message(\App\Core\Web\ErrorReference::log($e, 'index'));
    if (!headers_sent()) http_response_code(500);
    if (str_starts_with('/' . ltrim((string) ($_GET['url'] ?? ''), '/'), '/ajax/')) {
        if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['message' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        echo '<!DOCTYPE html><html lang="pl"><head><meta charset="UTF-8"><title>ERP — błąd</title></head><body><h1>ERP chwilowo nie odpowiada</h1><p>' . htmlspecialchars($message) . '</p></body></html>';
    }
}

