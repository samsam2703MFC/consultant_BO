<?php
declare(strict_types=1);

// redevances.css — décision 24b de l'audit complet (09/12/2026), lot A. Les données de la feuille pour le garde-fou
// panel/bin/tests_couleurs_feuilles.php : seul le lot A écrit ce fichier. 'faite' => true quand la feuille est au jeton ;
// 'permises' : les valeurs gardées exprès (#RRGGBB, ou rgba(r, g, b, a)) => leur raison.
return [
    'lot' => 'A',
    'faite' => true,
    'permises' => [
        // Lot A, 09/12/2026 (24b-autres-feuilles/lotA.md).
        '#1F5F8B' => 'le paiement en cours chez Stripe, dans la fiche d’une facture (.red .ast-txt.cai-bleu) : laissé, montré à Sam (planche-lotA-d.png) — l’encre, comme .cai-bleu de caisse.css et reglages.css (audit complet, part 4, D5), serait à ΔE 29,8 ; --chart-goal, comme la commande « en cours » de la décision 24, à 6,1 (> 2)',
    ],
];
