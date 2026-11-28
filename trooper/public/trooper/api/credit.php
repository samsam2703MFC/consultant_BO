<?php
// GET → le crédit Anthropic estimé pour la roue (solde relevé dans la Console − dépenses depuis) ; ?frais=1 : sans cache.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    tr_json(tr_credit_etat(!empty($_GET['frais'])));
});
