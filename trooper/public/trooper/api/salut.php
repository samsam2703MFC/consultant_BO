<?php
// GET → {texte} : la salutation de sapeur de l'ouverture, préparée d'avance (vide la première fois) ; la suivante se
// prépare aussitôt en tâche de fond.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $t = tr_salut_prendre();
    tr_lancer_tache('salut');
    tr_json(['texte' => $t]);
});
