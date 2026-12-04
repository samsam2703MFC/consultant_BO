<?php
use FastRoute\RouteCollector;

// [281] Kontrola (profil CEO) : wszyscy dziś, tydzień stanowisk, decyzje (odblokuj, przypomnij — istniejące wywołania).
// [457] Audit UX (D-16) : widok « Dziś » ekranu Zadania zespołu (tylko administrator i profil CEO, jak dawniej).
return function (RouteCollector $r) {
    $r->addRoute('GET', '/control', ['redirect' => '/organization/team-tasks?tab=dzis']);
};
