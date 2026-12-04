<?php
use FastRoute\RouteCollector;

// [285] Raport stanowisk (makieta 39) : zadania z minutami, wypełnienie dnia / tygodnia / miesiąca, zrobione — administrator.
return function (RouteCollector $r) {
    // [457] Audit UX (D-16) : widok « Raport stanowisk » ekranu Zadania zespołu (tylko administrator i profil CEO, jak dawniej).
    $r->addRoute('GET', '/organization/position-report', ['redirect' => '/organization/team-tasks?tab=raport']);
};
