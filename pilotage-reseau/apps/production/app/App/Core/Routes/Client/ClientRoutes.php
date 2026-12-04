<?php
use FastRoute\RouteCollector;

return function(RouteCollector $r) {

    $r->addRoute('GET', '/clients', [
        'controller' => App\Controllers\Web\Client\ClientController::class,
        'method'     => 'overview'
    ]);

    $r->addRoute('GET', '/clients/new', [
        'controller' => App\Controllers\Web\Client\ClientController::class,
        'method'     => 'newClient'
    ]);

    $r->addRoute('POST', '/clients/new', [
        'controller' => App\Controllers\Web\Client\ClientController::class,
        'method'     => 'newClient'
    ]);

    $r->addRoute('GET', '/clients/{id:\d+}/edit', [
        'controller' => App\Controllers\Web\Client\ClientController::class,
        'method'     => 'editClient'
    ]);

    $r->addRoute('POST', '/clients/{id:\d+}/edit', [
        'controller' => App\Controllers\Web\Client\ClientController::class,
        'method'     => 'editClient'
    ]);

    $r->addRoute('GET', '/clients/{id:\d+}/delete', [
        'controller' => App\Controllers\Web\Client\ClientController::class,
        'method'     => 'deleteClient'
    ]);

    $r->addRoute('POST', '/clients/{id:\d+}/delete', [
        'controller' => App\Controllers\Web\Client\ClientController::class,
        'method'     => 'deleteClient'
    ]);


    $r->addRoute('PATCH', '/ajax/clients/{id:\d+}', [
        'controller' => App\Controllers\Web\Client\ClientController::class,
        'method'     => 'ajaxUpdateClient'
    ]);

    $r->addRoute('POST', '/ajax/clients/vies-lookup', [
        'controller' => App\Controllers\Web\Client\ClientController::class,
        'method'     => 'ajaxViesLookup'
    ]);

    // [459] Rentowność klienta fusionnée dans Analiza sprzedaży filtrée sur le client (décision du 04.12.2026 :
    // même calcul ; le droit nécessaire devient « sales »).
    $r->addRoute('GET', '/clients/{id:\d+}/profitability', ['redirect' => '/finances/sales-analytics?customer_id={id}']);

    $r->addRoute('GET', '/ajax/clients/{id:\d+}/integration-invitation-code', [
        'controller' => App\Controllers\Web\Client\ClientController::class,
        'method'     => 'ajaxGenerateIntegrationInvitationCodeForFranchiseClient'
    ]);

    $r->addRoute('POST', '/ajax/clients/{id:\d+}/activate-integration', [
        'controller' => App\Controllers\Web\Client\ClientController::class,
        'method'     => 'ajaxActivateIntegration'
    ]);

    // Sprzedaż WDT klienta : Analiza sprzedaży z filtrem klienta (eksport PDF / CSV poniżej, przyciski w analizie)
    $r->addRoute('GET', '/clients/{id:\d+}/sales-summary', ['redirect' => '/finances/sales-analytics?customer_id={id}']);

    $r->addRoute('GET', '/ajax/clients/{id:\d+}/sales-summary/export/pdf', [
        'controller' => App\Controllers\Web\Client\ClientController::class,
        'method'     => 'exportSalesSummaryPdf'
    ]);

    $r->addRoute('GET', '/ajax/clients/{id:\d+}/sales-summary/export/xls', [
        'controller' => App\Controllers\Web\Client\ClientController::class,
        'method'     => 'exportSalesSummaryXls'
    ]);


};
