<?php
use FastRoute\RouteCollector;

return function(RouteCollector $r) {

    // Listy produktów ERP (wszystkie / kategorii) : lista w Kartach produktów (filtry kategorii i aktywności w ERP).
    $r->addRoute('GET', '/products', ['redirect' => '/workshop/products#/?erp=all']);
    $r->addRoute('GET', '/products/all', ['redirect' => '/workshop/products#/?erp=all']);

    // Katalog sieci franczyzowej : stan, porównanie i wysyłka jednego produktu ; publish-saved = po zapisie (gdy włączone).
    $sync = App\Controllers\Web\Product\ProductSynchronizationController::class;
    $r->addRoute('GET', '/ajax/products/catalog-states', ['controller' => $sync, 'method' => 'states']);
    $r->addRoute('POST', '/ajax/products/{id:\d+}/synchronize', ['controller' => $sync, 'method' => 'synchronize']);
    $r->addRoute('POST', '/ajax/products/{id:\d+}/compare', ['controller' => $sync, 'method' => 'compare']);
    $r->addRoute('POST', '/ajax/products/{id:\d+}/publish-saved', ['controller' => $sync, 'method' => 'publishSaved']);

    $r->addRoute('GET', '/products/new', [
        'controller' => App\Controllers\Web\Product\ProductController::class,
        'method'     => 'newProduct'
    ]);

    // Kreator „Nowy produkt z recepturą” (koszt szkicu: POST /ajax/recipes/draft-cost w RecipeRoutes)
    $r->addRoute('GET', '/products/new-with-recipe', [
        'controller' => App\Controllers\Web\Product\ProductRecipeWizardController::class,
        'method'     => 'index'
    ]);

    $r->addRoute('POST', '/ajax/products/with-recipe', [
        'controller' => App\Controllers\Web\Product\ProductRecipeWizardController::class,
        'method'     => 'ajaxCreate'
    ]);

    // Receptura produktu = 1 karton [201] : lista receptur « na 1 sztukę » do sprawdzenia i decyzja (× sztuk w kartonie / już na karton).
    $r->addRoute('GET', '/ajax/products/recipe-check', [
        'controller' => App\Controllers\Web\Product\ProductRecipeWizardController::class,
        'method'     => 'ajaxUnitCheck'
    ]);

    $r->addRoute('POST', '/ajax/products/{id:\d+}/recipe-check', [
        'controller' => App\Controllers\Web\Product\ProductRecipeWizardController::class,
        'method'     => 'ajaxUnitDecide'
    ]);

    $r->addRoute('POST', '/products/new', [
        'controller' => App\Controllers\Web\Product\ProductController::class,
        'method'     => 'newProduct'
    ]);

    $r->addRoute('GET', '/product-categories/{idCategory:\d+}/products/new', [
        'controller' => App\Controllers\Web\Product\ProductController::class,
        'method'     => 'newProduct'
    ]);

    $r->addRoute('POST', '/product-categories/{idCategory:\d+}/products/new', [
        'controller' => App\Controllers\Web\Product\ProductController::class,
        'method'     => 'newProduct'
    ]);

    $r->addRoute('GET', '/products/{id:\d+}/edit', [
        'controller' => App\Controllers\Web\Product\ProductController::class,
        'method'     => 'editProduct'
    ]);

    $r->addRoute('POST', '/products/{id:\d+}/edit', [
        'controller' => App\Controllers\Web\Product\ProductController::class,
        'method'     => 'editProduct'
    ]);

    $r->addRoute('PATCH', '/ajax/products/{id:\d+}', [
        'controller' => App\Controllers\Web\Product\ProductController::class,
        'method'     => 'ajaxUpdateProduct'
    ]);


    $r->addRoute('GET', '/products/{id:\d+}/delete', [
        'controller' => App\Controllers\Web\Product\ProductController::class,
        'method'     => 'deleteProduct'
    ]);


    $r->addRoute('POST', '/products/{id:\d+}/delete', [
        'controller' => App\Controllers\Web\Product\ProductController::class,
        'method'     => 'deleteProduct'
    ]);


    $r->addRoute('GET', '/product-categories/{idCategory:\d+}/products', ['redirect' => '/workshop/products#/?erp=all&category={idCategory}']);


    $r->addRoute('GET', '/products/export', [
        'controller' => App\Controllers\Web\Product\ProductExportController::class,
        'method'     => 'index'
    ]);

    $r->addRoute('POST', '/ajax/products/export', [
        'controller' => App\Controllers\Web\Product\ProductExportController::class,
        'method'     => 'export'
    ]);

    // Kartony i palety [205] : katalog kartonów (wymiary, waga, maks. ładunek, układ na palecie, produkty) ; krok « Paleta ».
    $ct = App\Controllers\Web\Product\CartonController::class;
    $r->addRoute('GET', '/products/cartons', ['controller' => $ct, 'method' => 'index']);
    $r->addRoute('GET', '/ajax/products/cartons', ['controller' => $ct, 'method' => 'data']);
    $r->addRoute('GET', '/ajax/products/cartons/candidates', ['controller' => $ct, 'method' => 'candidates']);
    $r->addRoute('POST', '/ajax/products/cartons', ['controller' => $ct, 'method' => 'add']);
    $r->addRoute('GET', '/ajax/products/cartons/{id:\d+}', ['controller' => $ct, 'method' => 'show']);
    $r->addRoute('PUT', '/ajax/products/cartons/{id:\d+}', ['controller' => $ct, 'method' => 'save']);
    $r->addRoute('GET', '/ajax/pallet/plan', ['controller' => $ct, 'method' => 'plan']);
    $r->addRoute('GET', '/ajax/products/{id:\d+}/pallet', ['controller' => $ct, 'method' => 'product']);

    // Paleta mieszana [215] : pełne warstwy kilku produktów klienta jedna na drugiej (propozycje dnia, edytor, etykieta).
    $mx = App\Controllers\Web\Product\MixedPalletController::class;
    $r->addRoute('GET', '/products/cartons/mixed', ['controller' => $mx, 'method' => 'index']);
    $r->addRoute('GET', '/products/cartons/mixed/label', ['controller' => $mx, 'method' => 'label']);
    $r->addRoute('GET', '/ajax/products/cartons/mixed', ['controller' => $mx, 'method' => 'data']);
    $r->addRoute('GET', '/ajax/products/cartons/mixed/preview', ['controller' => $mx, 'method' => 'preview']);
    $r->addRoute('POST', '/ajax/products/cartons/mixed', ['controller' => $mx, 'method' => 'confirm']);
    $r->addRoute('DELETE', '/ajax/products/cartons/mixed/{id:\d+}', ['controller' => $mx, 'method' => 'delete']);
};
