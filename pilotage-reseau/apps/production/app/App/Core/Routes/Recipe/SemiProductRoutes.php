<?php
use FastRoute\RouteCollector;

return function(RouteCollector $r) {

    // [456] Liste : une seule page Receptury filtrée par type (formulaires et kalkulacja restent ici).
    $r->addRoute('GET', '/semi-products', ['redirect' => '/recipes?type=semi']);

    // [460] C-13 : un seul « Nowy półprodukt » — la fenêtre courte de la liste (?new=1 l'ouvre ; ?for_product= suivi).
    // L'ancienne page de création redirige ; la création passe uniquement par POST /ajax/semi-products/quick.
    $r->addRoute('GET', '/semi-products/new', ['redirect' => '/recipes?type=semi&new=1']);

    $r->addRoute('GET', '/ajax/semi-products/quick', [
        'controller' => App\Controllers\Web\Recipe\SemiProductController::class,
        'method'     => 'ajaxQuickOptions'
    ]);

    $r->addRoute('POST', '/ajax/semi-products/quick', [
        'controller' => App\Controllers\Web\Recipe\SemiProductController::class,
        'method'     => 'ajaxQuick'
    ]);

    $r->addRoute('GET', '/semi-products/{id:\d+}/edit', [
        'controller' => App\Controllers\Web\Recipe\SemiProductController::class,
        'method'     => 'editSemiProduct'
    ]);

    $r->addRoute('POST', '/semi-products/{id:\d+}/edit', [
        'controller' => App\Controllers\Web\Recipe\SemiProductController::class,
        'method'     => 'editSemiProduct'
    ]);

    $r->addRoute('GET', '/semi-products/{id:\d+}/delete', [
        'controller' => App\Controllers\Web\Recipe\SemiProductController::class,
        'method'     => 'deleteSemiProduct'
    ]);

    $r->addRoute('POST', '/semi-products/{id:\d+}/delete', [
        'controller' => App\Controllers\Web\Recipe\SemiProductController::class,
        'method'     => 'deleteSemiProduct'
    ]);

    $r->addRoute('GET', '/semi-products/{id:\d+}/calculation', [
        'controller' => App\Controllers\Web\Recipe\SemiProductController::class,
        'method'     => 'calculation'
    ]);


};
