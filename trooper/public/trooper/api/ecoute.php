<?php
// POST (corps : l'enregistrement audio du téléphone, Content-Type audio/…) → {texte, brut, relu, secondes} : la dictée.
// Scribe ENTEND (ElevenLabs, dans la langue du drapeau, ?l=fr-FR|pl-PL|en-GB), Claude RELIT (02/01/2027, Sam :
// « la nouvelle version de claude transcrit bcp mieux ») — `brut` est ce que Scribe a entendu, `texte` ce qui part
// à Troop. Une relecture qui échoue ne casse jamais la dictée : `texte` vaut alors `brut`.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || ($_SERVER['HTTP_X_TROOPER'] ?? '') !== '1') tr_erreur('requête refusée', 403);
    $langue = tr_langue((string) ($_GET['l'] ?? ''));
    $audio = (string) file_get_contents('php://input', false, null, 0, 25 * 1024 * 1024);
    try {
        $d = tr_el_transcrire($audio, (string) ($_SERVER['CONTENT_TYPE'] ?? 'audio/webm'), TR_ECOUTE_BUDGET, $langue);
        $r = tr_dictee_relire((string) $d['texte'], $langue);
        tr_json(['texte' => $r['texte'], 'brut' => $d['texte'], 'relu' => $r['relu'], 'secondes' => $d['secondes'] ?? 0, 'langue' => $langue]);
    }
    catch (TrRefusApi $e) { tr_erreur($e->getMessage(), $e->http >= 400 ? $e->http : 502); }
});
