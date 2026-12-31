<?php
use FastRoute\RouteCollector;

return function(RouteCollector $r) {

    $r->addRoute('GET', '/material-suppliers', [
        'controller' => App\Controllers\Web\Material\Supplier\MaterialSupplierController::class,
        'method'     => 'overview'
    ]);

    $r->addRoute('POST', '/ajax/material-suppliers', [
        'controller' => App\Controllers\Web\Material\Supplier\MaterialSupplierController::class,
        'method'     => 'ajaxCreate'
    ]);

    $r->addRoute('GET', '/material-suppliers/new', [
        'controller' => App\Controllers\Web\Material\Supplier\MaterialSupplierController::class,
        'method'     => 'newSupplier'
    ]);

    $r->addRoute('POST', '/material-suppliers/new', [
        'controller' => App\Controllers\Web\Material\Supplier\MaterialSupplierController::class,
        'method'     => 'newSupplier'
    ]);

    $r->addRoute('GET', '/material-suppliers/{id:\d+}/edit', [
        'controller' => App\Controllers\Web\Material\Supplier\MaterialSupplierController::class,
        'method'     => 'editSupplier'
    ]);

    $r->addRoute('POST', '/material-suppliers/{id:\d+}/edit', [
        'controller' => App\Controllers\Web\Material\Supplier\MaterialSupplierController::class,
        'method'     => 'editSupplier'
    ]);

    // Dostawcy się nie usuwa (historia zakupów) : wyłącza się go w jego karcie (« Aktywny »).
    $r->addRoute('GET', '/material-suppliers/{id:\d+}/delete', ['redirect' => '/material-suppliers/{id}/edit']);
};
