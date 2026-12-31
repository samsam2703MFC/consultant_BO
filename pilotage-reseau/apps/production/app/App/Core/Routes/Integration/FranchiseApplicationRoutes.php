<?php
use App\Controllers\Web\Integration\FranchiseApplicationController;
use FastRoute\RouteCollector;

// Aplikacja franczyzy : jedno połączenie na sieć (administrator). Wysyłka produktu : ProductRoutes (katalog sieci).
return function (RouteCollector $r) {
    $c = FranchiseApplicationController::class;
    $r->addRoute('GET', '/settings/franchise-applications', ['controller' => $c, 'method' => 'index']);
    $r->addRoute('PUT', '/ajax/settings/franchise-applications', ['controller' => $c, 'method' => 'save']);
    $r->addRoute('PUT', '/ajax/settings/franchise-applications/auto-push', ['controller' => $c, 'method' => 'autoPush']);
    $r->addRoute('POST', '/ajax/settings/franchise-applications/{id:\d+}/check', ['controller' => $c, 'method' => 'check']);
    $r->addRoute('POST', '/ajax/settings/franchise-applications/{id:\d+}/verify', ['controller' => $c, 'method' => 'verify']);
};
