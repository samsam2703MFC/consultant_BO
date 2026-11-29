<?php

$GLOBALS['ERP_T0'] = microtime(true);
require_once __DIR__ . '/vendor/autoload.php';
require __DIR__ . "/../App/Core/init.php";
erp_timing('init', $GLOBALS['ERP_T0']);

DEBUG ? ini_set('display_errors', 1) : ini_set('display_errors', 0);

// bootstrap DI container
$tContainer = microtime(true);
$container = require __DIR__ . '/../App/Core/bootstrap.php';
erp_timing('container', $tContainer);

use App\Core\Routes\ApiRoutes;
use FastRoute\Dispatcher;

$dispatcher = ApiRoutes::getDispatcher();

$httpMethod = $_SERVER['REQUEST_METHOD'];

// 1) bierz REDIRECT_URL jeśli jest, inaczej path z REQUEST_URI
$uri = $_SERVER['REDIRECT_URL'] ?? parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';

// 2) znormalizuj wielokrotne ukośniki
$uri = preg_replace('#/{2,}#', '/', $uri);

// 3) jeśli ktoś trafi w /api.php/coś, utnij prefix skryptu
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
if ($scriptName !== '' && str_starts_with($uri, $scriptName)) {
    $uri = substr($uri, strlen($scriptName));
    $uri = $uri === '' ? '/' : $uri;
}

// 3b) aplikacja w podkatalogu (np. Alias /production): utnij ten prefiks
$basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
if ($basePath !== '' && str_starts_with($uri, $basePath . '/')) {
    $uri = substr($uri, strlen($basePath));
}

// 4) kosmetyka
$uri = '/' . ltrim($uri, '/');

// 5) moduł produkcji pracowni: własne JWT, uprawnienia i format błędów
if ($uri === \App\Core\Routes\Api\WorkshopApiRoutes::PREFIX || str_starts_with($uri, \App\Core\Routes\Api\WorkshopApiRoutes::PREFIX . '/')) {
    ini_set('display_errors', '0');
    $response = $container->get(\App\Core\Api\Workshop\WorkshopApiKernel::class)
        ->handle(\Symfony\Component\HttpFoundation\Request::createFromGlobals(), $uri);
    $response->headers->set('Server-Timing', erp_server_timing());
    $response->send();
    exit;
}

$routeInfo = $dispatcher->dispatch($httpMethod, $uri);

switch ($routeInfo[0]) {
    case Dispatcher::FOUND:
        [$_, $handler, $vars] = $routeInfo;
        $controllerFQCN = $handler['controller'];
        $method         = $handler['method'];

        // [447] API interne : Device ID + clé de « Urządzenia API ». Journal d'abord (décision du 29.11.2026) : un appel sans
        // clé valable est noté (Urządzenia API) et refusé seulement si api.internal_auth_enforce = 1 (Ustawienia › Parametry).
        if (str_starts_with($uri, '/api/internal/')) {
            $refusal = $container->get(\App\Services\Api\InternalApiGate::class)->check($uri, $_SERVER);
            if ($refusal !== null) {
                header('Content-Type: application/json');
                http_response_code($refusal['status']);
                echo json_encode(['status' => 'error', 'description' => $refusal['description']]);
                exit;
            }
        }

        try {
            $controller = $container->get($controllerFQCN);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Dependency injection failed']);
            exit;
        }

        if (method_exists($controller, $method)) {
            $result = call_user_func_array([$controller, $method], $vars);

            if ($result instanceof \Symfony\Component\HttpFoundation\Response) {
                $result->send();
            } else {
                header('Content-Type: application/json');
                echo json_encode($result);
            }
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Method not found in controller']);
        }

        break;

    case Dispatcher::METHOD_NOT_ALLOWED:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        break;

    case Dispatcher::NOT_FOUND:
    default:
        http_response_code(404);
        echo json_encode(['error' => 'Not found']);
        break;
}
