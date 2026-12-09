<?php
declare(strict_types=1);

// formation.css — décision 24b de l'audit complet (09/12/2026), lot C. Les données de la feuille pour le garde-fou
// panel/bin/tests_couleurs_feuilles.php : seul le lot C écrit ce fichier. 'faite' => true quand la feuille est au jeton ;
// 'permises' : les valeurs gardées exprès (#RRGGBB, ou rgba(r, g, b, a)) => leur raison.
return [
    'lot' => 'C',
    'faite' => true,
    'permises' => [
        // Lot C, 09/12/2026 (NOTE.md de 24b).
        'rgba(0, 0, 0, 0.6)' => 'l’ombre du jour écrit en blanc sur la photo du jour (.fs-j img+small) : gardée, Sam (décision 24) : les textes sur photo gardent leur ombre',
        'rgba(0, 0, 0, 0.28)' => 'le bord d’une couverture de manuel au survol (.fs-man-c:hover) : l’encre à 28 % serait à ΔE 2,6 sur la couverture noire (> 2) ; laissé, montré à Sam (planche-lotC.png)',
    ],
];
