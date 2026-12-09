<?php
declare(strict_types=1);

// commandes.css — décision 24b de l'audit complet (09/12/2026), lot B. Les données de la feuille pour le garde-fou
// panel/bin/tests_couleurs_feuilles.php : seul le lot B écrit ce fichier. 'faite' => true quand la feuille est au jeton ;
// 'permises' : les valeurs gardées exprès (#RRGGBB, ou rgba(r, g, b, a)) => leur raison.
return [
    'lot' => 'B',
    'faite' => true,
    'permises' => [
        // Lot B, 09/12/2026 (24b-autres-feuilles/lotB.md).
        '#4A6478' => '« prête » en bleu-gris (--pco-pret) : Sam, 26/11/2026, « garder le bleu (ou bleu gris) », distinct du bleu du webshop ; identification gardée (d)',
        '#F2C9A0' => 'le filet et le bouton allumé de la bascule abricot du coffre (.pco-bascule) : sans jeton (ΔE 10,5) ; identification gardée (d)',
        '#7A3E12' => 'le texte de la bascule abricot du coffre (.pco-bascule button) : sans jeton (ΔE 11,1) ; identification gardée (d)',
        '#FBEBDB' => 'le survol d’un bouton de la bascule abricot (.pco-bascule button:hover) : presque --prize-soft, mais ΔE 4 (> 2) : laissé, montré à Sam (planche-lotB)',
    ],
];
