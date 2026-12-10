<?php
declare(strict_types=1);

// equipe.css — décision 24b de l'audit complet (09/12/2026), lot A. Les données de la feuille pour le garde-fou
// panel/bin/tests_couleurs_feuilles.php : seul le lot A écrit ce fichier. 'faite' => true quand la feuille est au jeton ;
// 'permises' : les valeurs gardées exprès (#RRGGBB, ou rgba(r, g, b, a)) => leur raison.
return [
    'lot' => 'A',
    'faite' => true,
    'permises' => [],
    'retirees' => [
        // Lot A, 09/12/2026 (24b-autres-feuilles/lotA.md) : la preuve par git grep y est.
        'eqp-alerte' => 'l’encadré or de « Responsabilités » (filet --prize à 32 %) : aucun JS, PHP ni HTML du dépôt ne l’écrit, ni en entier ni par une variable',
    ],
];
