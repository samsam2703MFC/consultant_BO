<?php
use FastRoute\RouteCollector;

// [465] Instrukcje receptur : assistant bureau (Opis → Etapy → Jakość → Zatwierdź), photos, approbation — droit « recipe_instructions ».
return function (RouteCollector $r) {
    $c = App\Controllers\Web\Recipe\RecipeInstructionController::class;
    $r->addRoute('GET', '/recipe-instructions/{recipeId:\d+}', ['controller' => $c, 'method' => 'index']);
    $r->addRoute('GET', '/recipe-instructions/photo/{id:\d+}', ['controller' => $c, 'method' => 'photo']);
    $r->addRoute('PUT', '/ajax/recipe-instructions/{recipeId:\d+}', ['controller' => $c, 'method' => 'save']);
    $r->addRoute('POST', '/ajax/recipe-instructions/{recipeId:\d+}/approve', ['controller' => $c, 'method' => 'approve']);
    $r->addRoute('POST', '/ajax/recipe-instructions/photos', ['controller' => $c, 'method' => 'upload']);
    // [465] B2 : blachy sklepów (écran « Pakowanie » de « Nowy produkt » sur la tablette).
    $t = App\Controllers\Web\Recipe\StoreTrayController::class;
    $r->addRoute('GET', '/recipe-instructions/trays', ['controller' => $t, 'method' => 'index']);
    $r->addRoute('PUT', '/ajax/recipe-instructions/trays', ['controller' => $t, 'method' => 'save']);
};
