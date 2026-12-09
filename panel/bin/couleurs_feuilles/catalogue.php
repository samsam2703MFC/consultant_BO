<?php
declare(strict_types=1);

// catalogue.css — décision 24b de l'audit complet (09/12/2026), lot B. Les données de la feuille pour le garde-fou
// panel/bin/tests_couleurs_feuilles.php : seul le lot B écrit ce fichier. 'faite' => true quand la feuille est au jeton ;
// 'permises' : les valeurs gardées exprès (#RRGGBB, ou rgba(r, g, b, a)) => leur raison.
return [
    'lot' => 'B',
    'faite' => true,
    'permises' => [
        // Lot B, 09/12/2026 (24b-autres-feuilles/lotB.md).
        '#4A6478' => '« prête » en bleu-gris (.cm-et.pret), comme --pco-pret des Commandes : Sam, 26/11/2026, « garder le bleu (ou bleu gris) » ; identification gardée (d)',
        '#8A4B00' => 'le prix qui manque sur une page du catalogue (.cat-price--none), un brun d’alerte du rendu du Marketing ; sans jeton (--prize-ink à ΔE 7,1) : identification gardée (d)',
        '#F2C9A0' => 'l’abricot des filets, le repli de --ab (la couleur « Filets » de la charte, posée par page() de catalogue.js, défaut #F2C9A0) : une couleur de la charte du catalogue, pas de l’interface ; gardé (d)',
        '#9A948C' => 'la poignée qu’on attrape pour déplacer un bloc (.mep-poi) : un gris sans jeton (--faint à ΔE 9) ; gardé (d)',
        '#F0EBE4' => 'le filet des lignes du tableau des produits de la mise en page (.mep-tab td) : presque --chip (ΔE 1,2), un jeton de surface pour un filet ; non codé, le jeton n’a pas le rôle (comme #F0E9DF en 24, lot 4) ; --line est à ΔE 2,4',
        'rgba(24, 18, 20, 0.55)' => 'le voile du zoom sur une page (.cm-zoom), plus sombre que --veil (0,42) : gardé (d, une page agrandie à lire dessus) ; à redire à Sam avec les voiles',
        'rgba(36, 28, 26, 0.55)' => 'le prix barré d’une page (.cat-old) : l’encre de la charte du catalogue (#241C1A) à 55 % ; l’encre du système à 55 % serait à ΔE 2,5 sur blanc, 2,3 sur le fond de page (> 2) : laissé, montré à Sam (planche-lotB)',
        'rgba(36, 28, 26, 0.72)' => 'la disponibilité (.cat-avail) et le pied de page (.cat-foot) d’une page : l’encre de la charte à 72 % ; l’encre du système à 72 % serait à ΔE 2 sur blanc mais 3,3 sur le fond de page #F6EFE5 (> 2) : laissé, montré à Sam (planche-lotB) ; .cat-offer__items (sur blanc seulement) est codé',
        'rgba(36, 28, 26, 0.62)' => 'le fond du livre en plein écran (.fb-plein) : l’encre à 62 % serait à ΔE 2,6 (> 2) : laissé, montré à Sam (planche-lotB)',
        '#C9C1B5' => 'le cadre pointillé d’une place vide de la mise en page (.mep-vide) : presque --faint, mais ΔE 4,2 (> 2) : laissé, montré à Sam (planche-lotB)',
    ],
];
