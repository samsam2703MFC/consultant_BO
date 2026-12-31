<?php

use FastRoute\RouteCollector;

return function(RouteCollector $r) {
    
    $r->addRoute('GET', '/client-orders', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'overview'
    ]);

    $r->addRoute('GET', '/client-orders/archive', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'archive'
    ]);
    $r->addRoute('POST', '/client-orders', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'overview'
    ]);

    // Kreator « Nowe zamówienie » (audyt 2, P4) : krok 1 klient i typ → produkty klienta → zamówienie z proformą.
    $r->addRoute('GET', '/client-orders/new', ['controller' => App\Controllers\Web\Client\Order\OrderController::class, 'method' => 'newOrderWizard']);
    $r->addRoute('POST', '/client-orders/new', ['controller' => App\Controllers\Web\Client\Order\OrderController::class, 'method' => 'newOrderWizard']);

    // Do obsłużenia : sprawy zamówień, proform i wysyłek czekające na działanie (jedna linia na sprawę)
    $r->addRoute('GET', '/client-orders/queue', ['controller' => \App\Controllers\Web\Client\Order\OrderQueueController::class, 'method' => 'index']);

    // [369] Assistant « Zamówienia dnia » (Kierownik operacyjny) : nouvelles et modifiées → à vérifier → validation.
    $odc = \App\Controllers\Web\Client\Order\OrderDayCheckController::class;
    $r->addRoute('GET', '/client-orders/day-check', ['controller' => $odc, 'method' => 'index']);
    $r->addRoute('GET', '/ajax/client-orders/day-check', ['controller' => $odc, 'method' => 'data']);
    $r->addRoute('POST', '/ajax/client-orders/day-check/result', ['controller' => $odc, 'method' => 'result']);
    $r->addRoute('POST', '/ajax/client-orders/day-check/finish', ['controller' => $odc, 'method' => 'finish']);

    // [370] Assistant « Klienci bez zamówienia » (Kierownik operacyjny) : przegląd → do kontaktu → zatwierdzenie.
    $cno = \App\Controllers\Web\Client\Order\CustomersNoOrderController::class;
    $r->addRoute('GET', '/client-orders/missing', ['controller' => $cno, 'method' => 'index']);
    $r->addRoute('GET', '/ajax/client-orders/missing', ['controller' => $cno, 'method' => 'data']);
    $r->addRoute('POST', '/ajax/client-orders/missing/result', ['controller' => $cno, 'method' => 'result']);
    $r->addRoute('POST', '/ajax/client-orders/missing/finish', ['controller' => $cno, 'method' => 'finish']);

    // [371] Assistant « Domówienia dnia » (Kierownik operacyjny) : przegląd → do wyjaśnienia → zatwierdzenie.
    $sdc = \App\Controllers\Web\Client\Order\SupplementsDayCheckController::class;
    $r->addRoute('GET', '/client-orders/supplements', ['controller' => $sdc, 'method' => 'index']);
    $r->addRoute('GET', '/ajax/client-orders/supplements', ['controller' => $sdc, 'method' => 'data']);
    $r->addRoute('POST', '/ajax/client-orders/supplements/result', ['controller' => $sdc, 'method' => 'result']);
    $r->addRoute('POST', '/ajax/client-orders/supplements/finish', ['controller' => $sdc, 'method' => 'finish']);



    $r->addRoute('GET', '/client-orders/{id:\d+}/edit', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'editOrder'
    ]);

    $r->addRoute('POST', '/client-orders/{id:\d+}/edit', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'editOrder'
    ]);

    // [312] Płatność proformy zamówienia (przełącznik) i ponowne przypomnienie e-mail / SMS.
    $r->addRoute('POST', '/ajax/client-orders/{id:\d+}/paid', ['controller' => \App\Controllers\Web\Client\Order\OrderController::class, 'method' => 'ajaxSetPaid']);
    $r->addRoute('POST', '/ajax/client-orders/{id:\d+}/remind', ['controller' => \App\Controllers\Web\Client\Order\OrderController::class, 'method' => 'ajaxRemind']);

    $r->addRoute('PATCH', '/ajax/client-orders/{id:\d+}', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'ajaxUpdateOrder'
    ]);

    // Commande d'un franchisé expédiée sur facture ordinaire (sans WDT) ; étape avant l'expédition.
    $r->addRoute('GET', '/ajax/client-orders/{id:\d+}/shop-dispatch', ['controller' => \App\Controllers\Web\Client\Order\OrderController::class, 'method' => 'ajaxInvoiceShipmentPreview']);
    $r->addRoute('POST', '/ajax/client-orders/{id:\d+}/shop-dispatch', ['controller' => \App\Controllers\Web\Client\Order\OrderController::class, 'method' => 'ajaxShipWithInvoice']);
    $r->addRoute('POST', '/ajax/client-orders/{id:\d+}/restore', ['controller' => \App\Controllers\Web\Client\Order\OrderController::class, 'method' => 'ajaxRestoreOrder']);
    $r->addRoute('POST', '/ajax/client-orders/{id:\d+}/delivered', ['controller' => \App\Controllers\Web\Client\Order\OrderController::class, 'method' => 'ajaxCompleteOrder']);
    $r->addRoute('POST', '/ajax/client-orders/{id:\d+}/stage', ['controller' => \App\Controllers\Web\Client\Order\OrderController::class, 'method' => 'ajaxSetStage']);


    $r->addRoute('GET', '/client-orders/{id:\d+}/delete', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'deleteOrder'
    ]);


    $r->addRoute('POST', '/client-orders/{id:\d+}/delete', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'deleteOrder'
    ]);

    $r->addRoute('POST', '/ajax/client-orders/picking-list', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'ajaxGetPickingList'
    ]);

    $r->addRoute('PATCH', '/ajax/client-orders/{id:\d+}/notify-integrated', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'ajaxNotifyIntegrated'
    ]);

    $r->addRoute('POST', '/ajax/client-orders/fetch-from-franchise', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'ajaxGetOrdersFromFranchise'
    ]);

    // Ostatnie pobranie ze sklepów (przycisk i zadanie co 5 minut) : pasek na liście zamówień.
    $r->addRoute('GET', '/ajax/client-orders/synchronization-status', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'ajaxSynchronizationStatus'
    ]);

    $r->addRoute('GET', '/clients/{id:\d+}/orders/create', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'createOrderForClient'
    ]);

    $r->addRoute('POST', '/clients/{id:\d+}/orders/create', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'createOrderForClient'
    ]);

    $r->addRoute('GET', '/client-orders/{id:\d+}/changelog', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'showChangelog'
    ]);


    $r->addRoute('POST', '/ajax/client-orders/{id:\d+}/push-supplement', [
        'controller' => \App\Controllers\Web\Client\Order\OrderController::class,
        'method'     => 'ajaxPushSupplement'
    ]);

};
