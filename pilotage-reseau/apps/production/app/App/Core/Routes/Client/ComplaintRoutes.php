<?php

use FastRoute\RouteCollector;

return function(RouteCollector $r) {

    $r->addRoute('GET', '/franchise-complaints', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'overview'
    ]);

    $r->addRoute('PATCH', '/ajax/franchise-complaints/{id:\d+}', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'ajaxUpdateFranchiseComplaint'
    ]);

    // Decyzja dla reklamacji spoza ERP (29.11.2026) : décision par clé (CMP-…) pour une réclamation jamais reçue par l'ERP.
    $r->addRoute('POST', '/ajax/franchise-complaints/external-decision', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'ajaxExternalDecision'
    ]);

    // Decyzja → sklep (29.11.2026) : wyślij ponownie decyzję, której system franczyzy nie przyjął.
    $r->addRoute('POST', '/ajax/franchise-complaints/{id:\d+}/resend', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'ajaxResendFranchiseComplaint'
    ]);

    // Decyzje w kolejce do sklepu (réglage complaints.shop_queue) : état des envois affichés, relu par la liste.
    $r->addRoute('GET', '/ajax/franchise-complaints/delivery', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'ajaxDeliveryStates'
    ]);





    // P8 : Zwroty do wysłania — une page (réclamations sans décision, remplacements, cartons de retour)
    $r->addRoute('GET', '/client-complaints/to-ship', [
        'controller' => App\Controllers\Web\Client\Complaint\ReturnsController::class,
        'method' => 'index'
    ]);
    // Audit UX A-12 : « Oczekujące produkty » et « Oczekujące zwroty » étaient les sections 1 et 2 de « Zwroty do wysłania »
    // (mêmes lignes, même action « Wysłane ») ; la date d'expédition modifiable y est reprise.
    $r->addRoute('GET', '/client-complaints/pending-products', ['redirect' => '/client-complaints/to-ship']);
    $r->addRoute('GET', '/client-complaints/pending-shipment', ['redirect' => '/client-complaints/to-ship']);

    $r->addRoute('GET', '/client-complaints/{id:\d+}/realisation', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'realisation'
    ]);

    $r->addRoute('POST', '/client-complaints/{id:\d+}/realisation', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'realisation'
    ]);


    $r->addRoute('PATCH', '/ajax/client-complaints/pending-shipment/{id:\d+}', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'ajaxUpdatePendingShipment'
    ]);

    $r->addRoute('GET', '/client-complaints/picking-list', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'shippingList'
    ]);

    $r->addRoute('GET', '/ajax/client-complaints/picking-list', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'ajaxGetPickingList'
    ]);

    $r->addRoute('GET', '/ajax/client-orders/picking-list', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'ajaxGetPickingList'
    ]);

    $r->addRoute('GET', '/client-complaints/shipping-documents', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'shippingDocuments'
    ]);

    $r->addRoute('GET', '/ajax/client-complaints/shipping-documents/{id:\d+}', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'ajaxGetShippingDocument'
    ]);

    // [363] Détail d'une réclamation (fenêtre du graphique) : réclamation d'origine, photos, ce qui a été envoyé.
    $r->addRoute('GET', '/ajax/franchise-complaints/{id:\d+}/detail', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'ajaxDetail'
    ]);

    $r->addRoute('GET', '/ajax/franchise-complaints/attachment/{id}/presigned-url', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'ajaxGetPresignedUrl'
    ]);

    $r->addRoute('GET', '/ajax/franchise-complaints/fetch-from-franchise', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'ajaxGetComplaintsFromFranchise'
    ]);

    // Ostatnie pobranie ze sklepów (przycisk i zadanie co 5 minut) : pasek na liście reklamacji.
    $r->addRoute('GET', '/ajax/franchise-complaints/synchronization-status', [
        'controller' => \App\Controllers\Web\Client\Complaint\ComplaintController::class,
        'method'     => 'ajaxSynchronizationStatus'
    ]);
};
