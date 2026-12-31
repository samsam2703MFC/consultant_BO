<?php

use FastRoute\RouteCollector;

return function(RouteCollector $r) {
    $r->addRoute('POST', '/ajax/clients/{id:\d+}/franchise-product-snapshot/refresh', [
        'controller' => \App\Controllers\Web\Client\PriceList\FranchiseProductSnapshotController::class,
        'method' => 'refresh',
    ]);
};
