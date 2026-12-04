<?php
use FastRoute\RouteCollector;

return function (RouteCollector $r) {
    $c = App\Controllers\Web\Workshop\WorkshopUiController::class;
    $r->addRoute('GET', '/workshop/products', ['controller' => $c, 'method' => 'products']);
    // Magazyn (zakładki) : ta sama aplikacja co Karty produktów, otwarta na stanie magazynu albo zapasie MTS.
    $r->addRoute('GET', '/workshop/stock', ['controller' => $c, 'method' => 'stock']);
    $r->addRoute('GET', '/workshop/stock/mts', ['controller' => $c, 'method' => 'stockMts']);
    // Prognoza zapasu [216] : zapas potrzebny wg planu logistyki, okresy stanów wyjątkowych (Boże Narodzenie…).
    $sp = App\Controllers\Web\Workshop\StockPlanController::class;
    $r->addRoute('GET', '/workshop/stock/forecast', ['controller' => $sp, 'method' => 'index']);
    $r->addRoute('GET', '/ajax/stock/forecast', ['controller' => $sp, 'method' => 'data']);
    $r->addRoute('POST', '/ajax/stock/periods', ['controller' => $sp, 'method' => 'create']);
    $r->addRoute('PUT', '/ajax/stock/periods/{id:\d+}', ['controller' => $sp, 'method' => 'update']);
    $r->addRoute('POST', '/ajax/stock/periods/{id:\d+}/approve', ['controller' => $sp, 'method' => 'approve']);
    $r->addRoute('POST', '/ajax/stock/periods/{id:\d+}/reopen', ['controller' => $sp, 'method' => 'reopen']);
    $r->addRoute('DELETE', '/ajax/stock/periods/{id:\d+}', ['controller' => $sp, 'method' => 'delete']);
    // « Plan tygodnia i surowce » usunięty : planuje się na tablicy « Tydzień produkcji ».
    $r->addRoute('GET', '/workshop/planning', ['redirect' => '/workshop/gantt']);
    $r->addRoute('GET', '/workshop/gantt', ['controller' => $c, 'method' => 'gantt']);
    $r->addRoute('GET', '/workshop/sheet', ['controller' => $c, 'method' => 'sheet']);
    $r->addRoute('GET', '/workshop/manager', ['controller' => $c, 'method' => 'manager']);
    // [256] Karta stanowiska A4 osoby na stanowisku kierownika produkcji (strona wspólna, treść tylko dla niej i administratora).
    $r->addRoute('GET', '/my-card', ['controller' => App\Controllers\Web\Workshop\ManagerCardController::class, 'method' => 'card']);
    $r->addRoute('GET', '/workshop/supply', ['controller' => $c, 'method' => 'supply']);
    // Zakupy tygodnia : kreator w 3 krokach (co kupić → komu i jak → wyślij), oferty, wyniki, dostawcy pozycji.
    $r->addRoute('GET', '/workshop/buy', ['controller' => $c, 'method' => 'buy']);
    // Link dostawcy z zapytania ofertowego : bez logowania (token w adresie), ceny i minimum zamówienia.
    $offer = App\Controllers\Web\Supply\OfferController::class;
    $r->addRoute('GET', '/offer/{token:[a-f0-9]{48}}', ['controller' => $offer, 'method' => 'show']);
    $r->addRoute('POST', '/offer/{token:[a-f0-9]{48}}', ['controller' => $offer, 'method' => 'submit']);
    // Finanse (Administracja i fakturowanie) : faktury i koszty (przypisz, zatwierdź, wzrosty cen), koszty usług miesiąca.
    $r->addRoute('GET', '/finances/invoices', ['controller' => $c, 'method' => 'financeInvoices']);
    $r->addRoute('GET', '/finances/costs', ['controller' => $c, 'method' => 'financeCosts']);
    $r->addRoute('GET', '/workshop/deliveries', ['controller' => $c, 'method' => 'deliveries']);
    $r->addRoute('GET', '/workshop/team-sheet', ['controller' => $c, 'method' => 'teamSheet']);
    $r->addRoute('GET', '/workshop/execution', ['controller' => $c, 'method' => 'execution']);
    $r->addRoute('GET', '/workshop/production-days', ['controller' => $c, 'method' => 'productionDays']);
    $r->addRoute('GET', '/workshop/group-orders', ['controller' => $c, 'method' => 'groupOrders']);
    $r->addRoute('GET', '/workshop/workstations', ['controller' => $c, 'method' => 'workstations']);
    $r->addRoute('GET', '/workshop/data-sheet', ['controller' => $c, 'method' => 'dataSheet']);
    // [455] Audit UX : une seule carte de temps de travail A4, celle de Czas pracy (droit « time », décision du 04.12.2026) ;
    // ?employee=ID&month=YYYY-MM conservés. Heures de nuit, remarques et signatures de la tablette sont dans le PDF.
    $r->addRoute('GET', '/workshop/timesheet', ['redirect' => '/time/sheet.pdf']);
    // Ruchy magazynowe produktów gotowych (przyjęcia, wydania, saldo, rozbieżności) — z kartonów, bez drugiego wpisywania
    $ledger = App\Controllers\Web\Workshop\StockLedgerController::class;
    $r->addRoute('GET', '/workshop/stock-movements', ['controller' => $ledger, 'method' => 'index']);
    $r->addRoute('GET', '/workshop/stock-movements.csv', ['controller' => $ledger, 'method' => 'csv']);
    $r->addRoute('GET', '/workshop/stock-movements/{id:\d+}', ['controller' => $ledger, 'method' => 'product']);
    $r->addRoute('GET', '/workshop/traceability', ['controller' => App\Controllers\Web\Workshop\TraceabilityController::class, 'method' => 'index']);
    $r->addRoute('GET', '/workshop/traceability/photo/{id:\d+}', ['controller' => App\Controllers\Web\Workshop\TraceabilityController::class, 'method' => 'photo']);
    // Tablety (27/10/2026) : /tablet/production?team=N, /tablet/office, /tablet/driver ; [453] dawne /kiosk, /office, /driver przekierowują tutaj.
    $r->addRoute('GET', '/tablet/production', ['controller' => $c, 'method' => 'kiosk']);
    $r->addRoute('GET', '/tablet/office', ['controller' => $c, 'method' => 'office']);
    $r->addRoute('GET', '/tablet/driver', ['controller' => $c, 'method' => 'driver']);
    // Tablet pakowania (28/10/2026) : kartony, sztuki, czas, licznik spakowanych — każdy sparowany tablet.
    $r->addRoute('GET', '/tablet/packing', ['controller' => $c, 'method' => 'packing']);
    // [415] Tablet jakości Kierownika produkcji : obchód, kontrola partii, śledzenie partii — sparowany tablet, osoba ze stanowiska
    // Kierownik produkcji albo Jakość (PIN).
    $r->addRoute('GET', '/tablet/quality', ['controller' => $c, 'method' => 'quality']);
    // [453] Audit UX : anciennes adresses des tablettes = même page que /tablet/* → redirection (?team=N conservé).
    $r->addRoute('GET', '/kiosk', ['redirect' => '/tablet/production']);
    $r->addRoute('GET', '/kiosk/scan', ['controller' => $c, 'method' => 'kioskScan']);
    $r->addRoute('GET', '/driver', ['redirect' => '/tablet/driver']);
    $r->addRoute('GET', '/office', ['redirect' => '/tablet/office']);
    $r->addRoute('POST', '/ajax/workshop/token', ['controller' => $c, 'method' => 'token']);
};
