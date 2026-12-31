<?php
use FastRoute\RouteCollector;

return function (RouteCollector $r) {

    // Strona kompetencji usunięta : stary adres prowadzi do budżetu personelu. Kompetencje zapisuje formularz receptury.
    $r->addRoute('GET', '/hr/recipe-competencies', ['redirect' => '/production-employees']);
};
