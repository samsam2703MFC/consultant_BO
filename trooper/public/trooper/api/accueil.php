<?php
// GET → {texte} : la phrase d'accueil de l'assistant (29/11/2026, « Hello, on est à xxx % de l'objectif aujourd'hui.
// Comment puis-je t'aider ? »), avec le chiffre du réseau lu dans le cockpit ; sans objectif lisible, sans chiffre.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $o = tr_objectif_jour();
    // Au-delà de 100 % de l'objectif du jour, Troop danse (29/11/2026, Sam : « si on dépasse les 100 %, un Trooper dansant »).
    tr_json(['texte' => tr_phrase_accueil(), 'objectif' => $o, 'danse' => $o !== null && $o['pct'] >= 100]);
});
