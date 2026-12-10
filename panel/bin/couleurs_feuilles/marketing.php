<?php
declare(strict_types=1);

// marketing.css — décision 24b de l'audit complet (09/12/2026), lot B. Les données de la feuille pour le garde-fou
// panel/bin/tests_couleurs_feuilles.php : seul le lot B écrit ce fichier. 'faite' => true quand la feuille est au jeton ;
// 'permises' : les valeurs gardées exprès (#RRGGBB, ou rgba(r, g, b, a)) => leur raison.
return [
    'lot' => 'B',
    'faite' => true,
    'permises' => [],
    'retirees' => [
        'mm-ok' => 'le message vert de l’ancien Mon marketing (.mm-ok), qu’aucun JS, PHP ou HTML n’écrit (git grep, hors *.sql, variables comprises) : retiré le 09/12/2026 (24b, lot B)',
        'mm-c' => 'les choix de l’ancien formulaire « nouveau post » (.mm-c, .mm-c.on), qu’aucun JS, PHP ou HTML n’écrit (git grep, hors *.sql, variables comprises) : retirés le 09/12/2026 (24b, lot B)',
    ],
];
