<?php
declare(strict_types=1);

// clients.css — décision 24b de l'audit complet (09/12/2026), lot B. Les données de la feuille pour le garde-fou
// panel/bin/tests_couleurs_feuilles.php : seul le lot B écrit ce fichier. 'faite' => true quand la feuille est au jeton ;
// 'permises' : les valeurs gardées exprès (#RRGGBB, ou rgba(r, g, b, a)) => leur raison.
return [
    'lot' => 'B',
    'faite' => true,
    'permises' => [
        // Lot B, 09/12/2026 (24b-autres-feuilles/lotB.md).
        '#E6DFD3' => 'le fond d’un jour de week-end de la frise (.pcl-frise i.we) : presque --line (ΔE 1,8), le jeton des filets pour un fond ; non codé, le jeton n’a pas le rôle (comme #E6DED3 en 24, lot 4) ; --chip est à ΔE 2,2',
    ],
];
