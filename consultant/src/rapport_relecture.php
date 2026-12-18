<?php
declare(strict_types=1);

/**
 * La relecture du rapport de visite au bureau (18/12/2026, Sam : « côté consultant avec un bouton corriger via IA », puis, pour
 * la revue du contrôle qualité, « le but n'est pas de changer la note des contrôles qualité, c'est demander au franchisé pourquoi
 * ça a été fait comme ça, rajouter une note (bouton corriger l'orthographe et mettre en forme via IA), valider, c'est tout » ;
 * maquette consultant/docs/maquettes/checklist-franchise-ia). Préfixe `rrl`.
 *
 *  - Les commentaires de la checklist : la tablette les garde tels quels (con_visite_point) ; le bureau en valide une version
 *    relue, gardée dans le rapport (`commentaires` : réf. du point => texte) et lue partout à la place de celui de la tablette
 *    (suChecklistPoints). Un texte remis tel que la tablette l'avait retire la version relue.
 *  - La note de chaque produit contrôlé : la réponse du franchisé à « pourquoi ? », validée au bureau (`qualiteNotes` du
 *    rapport : n° du contrôle => {texte, le, par}). Le score du contrôle ne change jamais ici (aqScore le lit du bilan).
 *  - « Corriger via IA » : Claude corrige l'orthographe et met en forme des textes donnés, sans en changer le sens ; il PROPOSE
 *    seulement, rien n'est écrit : le bureau valide.
 * Tout se fait avant l'envoi au franchisé : après, 409.
 *
 * Routes (bureau) : POST /suivi/rapport/{id}/commentaires {commentaires: {ref: texte}, qui} ; POST /suivi/rapport/{id}/qualite
 * {controle, texte, qui} ; POST /suivi/rapport/{id}/corriger {textes: {cle: texte}} → {textes: {cle: texte}} (503 sans clé
 * Anthropic, 502 refus de l'IA). Les deux premières rendent le rapport (suRapportVue).
 * Tests : php consultant/bin/tests_rapport_relecture.php
 */

const RRL_TEXTE_MAX = 1000;     // caractères d'un commentaire ou d'une note
const RRL_TEXTES_MAX = 80;      // textes envoyés à l'IA en une fois
const RRL_IA_JETONS = 6000;
const RRL_IA_DELAI_S = 60;

/** Les commentaires relus au bureau : [réf. du point => texte]. */
function rrlCommentaires(array $v): array
{
    $r = suJson($v['rapport'] ?? null);
    $out = [];
    foreach ((array) ($r['commentaires'] ?? []) as $ref => $t) { if (is_string($t)) { $out[(string) $ref] = $t; } }
    return $out;
}

/** Les notes validées de la revue du contrôle qualité : [n° du contrôle => {texte, le, par}]. */
function rrlNotesQualite(array $v): array
{
    $r = suJson($v['rapport'] ?? null);
    $out = [];
    foreach ((array) ($r['qualiteNotes'] ?? []) as $id => $n) {
        if (is_array($n) && is_string($n['texte'] ?? null) && trim($n['texte']) !== '') { $out[(string) (int) $id] = ['texte' => $n['texte'], 'le' => $n['le'] ?? null, 'par' => $n['par'] ?? null]; }
    }
    return $out;
}

/** Un texte au propre pour être gardé : espaces de bord retirés, fins de ligne unifiées, longueur bornée. */
function rrlTexte(mixed $t): string
{
    $t = str_replace(["\r\n", "\r"], "\n", is_scalar($t) ? (string) $t : '');
    return mb_substr(trim($t), 0, RRL_TEXTE_MAX);
}

/** La visite à relire : terminée, rapport pas encore envoyé ; sinon [code, erreur]. */
function rrlVisite(string $id): array
{
    ensureSuivi();
    $v = viVisiteParId($id);
    if ($v === null) { return [404, 'visite inconnue']; }
    if ($v['statut'] !== 'terminee') { return [409, 'la visite n’est pas terminée']; }
    if (($v['rapport_statut'] ?? null) === 'envoye') { return [409, 'le rapport est envoyé : il ne se relit plus']; }
    return [0, $v];
}

/** POST /suivi/rapport/{id}/commentaires {commentaires: {ref: texte}} — les commentaires de la checklist relus, validés. */
function wr_suivi_rapport_commentaires(string $id): array
{
    [$code, $v] = rrlVisite($id);
    if ($code) { http_response_code($code); return ['error' => $v]; }
    $b = body();
    if (!is_array($b['commentaires'] ?? null) || $b['commentaires'] === []) { http_response_code(422); return ['error' => 'aucun commentaire à valider']; }
    $tablette = [];
    foreach (Db::rows('SELECT point_ref, commentaire FROM con_visite_point WHERE visite_id = ?', [(int) $v['id']]) as $p) { $tablette[(string) $p['point_ref']] = (string) ($p['commentaire'] ?? ''); }
    $c = rrlCommentaires($v);
    foreach ($b['commentaires'] as $ref => $t) {
        $ref = (string) $ref;
        if (!array_key_exists($ref, $tablette)) { http_response_code(422); return ['error' => 'point inconnu : ' . mb_substr($ref, 0, 60)]; }
        $t = rrlTexte($t);
        if ($t === trim($tablette[$ref])) { unset($c[$ref]); } else { $c[$ref] = $t; }
    }
    suRapportPoser((int) $v['id'], ['commentaires' => $c]);
    return ['ok' => true] + suRapportVue(Db::row('SELECT * FROM con_visite WHERE id = ?', [(int) $v['id']]));
}

/** POST /suivi/rapport/{id}/qualite {controle, texte} — la note d'un produit contrôlé, validée ; un texte vide la retire. */
function wr_suivi_rapport_qualite(string $id): array
{
    [$code, $v] = rrlVisite($id);
    if ($code) { http_response_code($code); return ['error' => $v]; }
    $b = body();
    $cid = (int) ($b['controle'] ?? 0);
    $k = null;
    try { if (function_exists('aqTables')) { aqTables(); } $k = $cid > 0 ? Db::row('SELECT id FROM con_aq_controle WHERE id = ? AND visite_id = ?', [$cid, (int) $v['id']]) : null; }
    catch (Throwable $e) { $k = null; }
    if ($k === null) { http_response_code(422); return ['error' => 'ce contrôle n’est pas de cette visite']; }
    $n = rrlNotesQualite($v);
    $t = rrlTexte($b['texte'] ?? '');
    if ($t === '') { unset($n[(string) $cid]); } else { $n[(string) $cid] = ['texte' => $t, 'le' => date('Y-m-d H:i:s'), 'par' => viQui($b + ['qui' => 'Bureau'])]; }
    suRapportPoser((int) $v['id'], ['qualiteNotes' => $n]);
    return ['ok' => true] + suRapportVue(Db::row('SELECT * FROM con_visite WHERE id = ?', [(int) $v['id']]));
}

/** La consigne de Claude. */
const RRL_CONSIGNE = "Tu relis des textes courts écrits vite par un consultant pendant la visite d'un magasin de boulangerie-pâtisserie"
    . " franchisé (L'Atelier By, Belgique) : des commentaires de checklist et des notes sur des produits contrôlés. Pour chaque texte :"
    . " corrige l'orthographe, les accords, la ponctuation et la typographie (apostrophe ’, espaces, majuscule en tête, point final),"
    . " et mets-le en forme en phrases claires et courtes. Garde exactement le sens, la langue du texte (français ou néerlandais,"
    . " ne traduis jamais), les chiffres, les noms et les unités. N'ajoute aucune information, aucun conseil, aucune formule de"
    . " politesse ; ne retire rien. Un texte déjà correct revient tel quel. Rends chaque texte avec sa clé.";

/** POST /suivi/rapport/{id}/corriger {textes: {cle: texte}} — l'orthographe et la mise en forme par Claude ; rien n'est écrit. */
function wr_suivi_rapport_corriger(string $id): array
{
    [$code, $v] = rrlVisite($id);
    if ($code) { http_response_code($code); return ['error' => $v]; }
    $b = body();
    $textes = [];
    foreach (is_array($b['textes'] ?? null) ? $b['textes'] : [] as $cle => $t) {
        $t = rrlTexte($t);
        if ($t !== '') { $textes[mb_substr((string) $cle, 0, 80)] = $t; }
        if (count($textes) >= RRL_TEXTES_MAX) { break; }
    }
    if ($textes === []) { http_response_code(422); return ['error' => 'aucun texte à corriger']; }
    if (!Anthropic::configured()) {
        http_response_code(503);
        return ['error' => 'Claude n’est pas branché : aucune clé Anthropic au serveur (Paramètres › Assistance IA).', 'sansCle' => true];
    }
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['textes'], 'properties' => [
        'textes' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['cle', 'texte'],
            'properties' => ['cle' => ['type' => 'string'], 'texte' => ['type' => 'string']]]]]];
    $entree = json_encode(['textes' => array_map(static fn ($k, $t) => ['cle' => (string) $k, 'texte' => $t], array_keys($textes), array_values($textes))], JSON_UNESCAPED_UNICODE);
    $r = Anthropic::json(RRL_CONSIGNE, (string) $entree, $schema, RRL_IA_JETONS, null, RRL_IA_DELAI_S);
    if (!is_array($r['json'] ?? null)) {
        http_response_code(502);
        return ['error' => 'Claude ne répond pas : ' . ($r['erreur'] ?? 'réponse vide') . '.'];
    }
    // Seules les clés envoyées reviennent ; une clé oubliée garde son texte.
    $out = $textes;
    foreach ((array) ($r['json']['textes'] ?? []) as $x) {
        $k = (string) ($x['cle'] ?? '');
        if (array_key_exists($k, $out)) { $t = rrlTexte($x['texte'] ?? ''); if ($t !== '') { $out[$k] = $t; } }
    }
    return ['ok' => true, 'textes' => $out, 'changes' => count(array_filter(array_keys($out), static fn ($k) => $out[$k] !== $textes[$k])), 'modele' => (string) ($r['modele'] ?? '')];
}
