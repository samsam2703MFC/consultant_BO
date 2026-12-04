<?php

use FastRoute\RouteCollector;

return function (RouteCollector $r) {

    // [454] Audit UX A-17 : une seule page de noms (aliasy) — alergeny et surowce — sous /allergens/aliases (même droit
    // « materials » que /materials/aliases) ; /aliases n'était qu'une page de deux liens.
    $r->addRoute('GET', '/aliases', ['redirect' => '/allergens/aliases']);
    $r->addRoute('GET', '/materials/aliases', ['redirect' => '/allergens/aliases?kind=material']);

    $r->addRoute('PATCH', '/ajax/materials/{id:\d+}/aliases', [
        'controller' => App\Controllers\Web\Alias\MaterialController::class,
        'method'     => 'updateAliasByElementId'
    ]);

    $r->addRoute('GET', '/allergens/aliases', [
        'controller' => App\Controllers\Web\Alias\AllergenController::class,
        'method'     => 'aliases'
    ]);

    $r->addRoute('PATCH', '/ajax/allergens/{id:\d+}/aliases', [
        'controller' => App\Controllers\Web\Alias\AllergenController::class,
        'method'     => 'updateAliasByElementId'
    ]);
};

