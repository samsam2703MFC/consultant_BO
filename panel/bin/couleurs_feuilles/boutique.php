<?php
declare(strict_types=1);

// boutique.css — décision 24b de l'audit complet (09/12/2026), lot B. Les données de la feuille pour le garde-fou
// panel/bin/tests_couleurs_feuilles.php : seul le lot B écrit ce fichier. 'faite' => true quand la feuille est au jeton ;
// 'permises' : les valeurs gardées exprès (#RRGGBB, ou rgba(r, g, b, a)) => leur raison.
return [
    'lot' => 'B',
    'faite' => true,
    'permises' => [
        // Lot B, 09/12/2026 (24b-autres-feuilles/lotB.md).
        '#CFC8BD' => 'la piste d’un interrupteur allumé mais fixé par le réseau (.btq-pr-sw.is-fixe.is-on) : un gris sans jeton (d ; --faint et --line à ΔE 5,8), qui dit « allumé, pas à vous » ; gardé',
    ],
];
