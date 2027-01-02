<?php

use FastRoute\RouteCollector;

return function (RouteCollector $r) {
    $controller = App\Controllers\Web\Audit\PalletInvoicingAuditController::class;

    $r->addRoute('GET', '/audits/pallet-invoicing', ['controller' => $controller, 'method' => 'index']);
    $r->addRoute('GET', '/audits/pallet-invoicing/csv', ['controller' => $controller, 'method' => 'csv']);
    // Raport roczny klienta (PDF do wysłania) : klient i rok w adresie.
    $r->addRoute('GET', '/audits/pallet-invoicing/report.pdf', ['controller' => $controller, 'method' => 'report']);
    $r->addRoute('GET', '/audits/pallet-invoicing/report-email', ['controller' => $controller, 'method' => 'reportEmail']);
    $r->addRoute('GET', '/ajax/audits/pallet-invoicing/{idPalet:\d+}', ['controller' => $controller, 'method' => 'detail']);
};
