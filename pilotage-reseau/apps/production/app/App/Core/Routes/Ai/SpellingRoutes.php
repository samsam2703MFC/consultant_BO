<?php
use FastRoute\RouteCollector;

// [465] « Popraw pisownię » : propositions de corrections pour les champs [data-spell] d'une page (assets/js/spell-panel.js).
return function (RouteCollector $r) {
    $r->addRoute('POST', '/ajax/spelling', ['controller' => App\Controllers\Web\Ai\SpellingController::class, 'method' => 'check']);
};
