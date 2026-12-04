<?php
use FastRoute\RouteCollector;

return function(RouteCollector $r) {

    // [458] Audit UX (lot F n° 12) : jedna lista pojazdów — Logistyka › Pojazdy i kierowcy (filtr przewoźnika ?carrier=).
    // Dawna lista przewoźnika i dawny formularz edycji → przekierowanie (zapytanie zachowane) ; dane pojazdu i kierowcy
    // edytuje się w wierszu pojazdu (« Dane pojazdu i kierowcy »).
    $r->addRoute('GET', '/product-carriers/{idCarrier:\d+}/vehicles', ['redirect' => '/logistics/vehicles?carrier={idCarrier}']);

    // Nowy pojazd : jeden formularz (Logistyka → Pojazdy i pojemność), przewoźnik wybrany z adresu
    $r->addRoute('GET', '/product-carriers/{idCarrier:\d+}/vehicles/new', ['redirect' => '/logistics/vehicles?carrier={idCarrier}']);

    $r->addRoute('GET', '/product-carrier-vehicles/{id:\d+}/edit', ['redirect' => '/logistics/vehicles?vehicle={id}']);

    // Usunięcie pojazdu : strona potwierdzenia zostaje (link « Usuń pojazd » w wierszu pojazdu), powrót do listy Logistyki.
    $r->addRoute('GET', '/product-carrier-vehicles/{id:\d+}/delete', [
        'controller' => App\Controllers\Web\Carrier\ProductCarrierVehicleController::class,
        'method'     => 'deleteVehicle'
    ]);

    $r->addRoute('POST', '/product-carrier-vehicles/{id:\d+}/delete', [
        'controller' => App\Controllers\Web\Carrier\ProductCarrierVehicleController::class,
        'method'     => 'deleteVehicle'
    ]);

};
