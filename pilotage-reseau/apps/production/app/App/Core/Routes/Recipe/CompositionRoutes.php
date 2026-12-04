<?php
use FastRoute\RouteCollector;

return function(RouteCollector $r) {

    // [456] Liste : une seule page Receptury filtrée par type (formulaires et kalkulacja restent ici).
    $r->addRoute('GET', '/compositions', ['redirect' => '/recipes?type=composition']);

    $r->addRoute('GET', '/compositions/new', [
        'controller' => App\Controllers\Web\Recipe\CompositionController::class,
        'method'     => 'newComposition'
    ]);

    $r->addRoute('POST', '/compositions/new', [
        'controller' => App\Controllers\Web\Recipe\CompositionController::class,
        'method'     => 'newComposition'
    ]);

    $r->addRoute('GET', '/compositions/{id:\d+}/edit', [
        'controller' => App\Controllers\Web\Recipe\CompositionController::class,
        'method'     => 'editComposition'
    ]);

    $r->addRoute('POST', '/compositions/{id:\d+}/edit', [
        'controller' => App\Controllers\Web\Recipe\CompositionController::class,
        'method'     => 'editComposition'
    ]);

    $r->addRoute('GET', '/compositions/{id:\d+}/delete', [
        'controller' => App\Controllers\Web\Recipe\CompositionController::class,
        'method'     => 'deleteComposition'
    ]);

    $r->addRoute('POST', '/compositions/{id:\d+}/delete', [
        'controller' => App\Controllers\Web\Recipe\CompositionController::class,
        'method'     => 'deleteComposition'
    ]);

    $r->addRoute('GET', '/compositions/{id:\d+}/calculation', [
        'controller' => App\Controllers\Web\Recipe\CompositionController::class,
        'method'     => 'calculation'
    ]);

    // Kroki przygotowania : [465] assistant « Instrukcja receptury » pour tous les types de recettes (/recipe-instructions/{id})
    $r->addRoute('GET', '/compositions/{id:\d+}/preparation-steps', ['redirect' => '/recipe-instructions/{id}']);
};
