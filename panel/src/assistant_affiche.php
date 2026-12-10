<?php
/**
 * L'Assistant IA : le community manager compose des affiches, par Troop (10/12/2026).
 *
 * Sam, devant l'Assistant IA de Corbais (« Fait moi une affiche a1 pour les bûches » : l'agent ne faisait que lire les
 * chiffres) : « pourquoi il ne crée pas les visuels comme dans /trooper ? » ; maquette docs/maquettes/cm-visuels-reseaux,
 * « Oui code-le ».
 *
 * - L'agent dit lui-même qu'une affiche est demandée : le champ `affiche` de sa réponse (amSchema, community manager seul) —
 *   `format` (a4, a3, a1 ; « aucune » sinon) et `demande` (ce que l'affiche annonce, retouche comprise). L'écran reçoit
 *   `affiche: {format, demande}` et la fait composer aussitôt.
 * - POST /assistant/magasin/affiche {shop, question} : la question GARDÉE du magasin (panel_aia_question) est relue ici —
 *   aucun texte ne vient du navigateur — et part chez Troop (op `affiche` de trooper/public/trooper/api/boutique.php, de
 *   serveur à serveur, jeton erp_jeton_service). Troop la compose au design system, la vérifie et la rend en PDF A4, A3,
 *   A1 ; elle est comptée au budget IA du mois du magasin (« Affiches »). Épuisé : 402 sans appel.
 * - L'affiche est gardée avec sa question (colonnes `affiche`, `affiche_le`, ajoutées au premier appel) : une seconde
 *   demande rend la même, sans repayer. La question est réservée (« ? ») pendant la composition ; une réservation de
 *   plus de AGA_RESERVE secondes (composition perdue) se reprend.
 * - GET /assistant/magasin/affiche/fichier?shop=&question=&f=pdf|png&format=a4|a3|a1 : le fichier, relayé de Troop, qui ne
 *   le rend qu'à la boutique qui l'a demandé ; l'affiche est celle gardée avec la question du magasin, jamais un numéro
 *   venu du navigateur. Rien n'est imprimé ni publié.
 * Le dashboard ne lit jamais ai_tro_* : tout passe par boutique.php.
 */

const AGA_FORMATS = ['a4' => 'A4', 'a3' => 'A3', 'a1' => 'A1'];
const AGA_RESERVE = 360;       // secondes : une composition qui n'a pas répondu après six minutes est perdue
const AGA_DELAI = 290;         // secondes laissées à Troop (dix tours, trois rendus PDF)
const AGA_EN_COURS = '?';

/** Le champ `affiche` de la réponse du modèle, s'il en demande une : {format, demande} ; null sinon. */
function agaDemande(mixed $reponse): ?array
{
    $a = is_array($reponse) && is_array($reponse['affiche'] ?? null) ? $reponse['affiche'] : null;
    $f = strtolower(trim((string) ($a['format'] ?? '')));
    $d = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($a['demande'] ?? ''))), 0, 600);
    return isset(AGA_FORMATS[$f]) && $d !== '' ? ['format' => $f, 'demande' => $d] : null;
}

/** Ce que l'écran reçoit dans la réponse d'une question : l'affiche à composer, pour le community manager seul. */
function agaAnnonce(array $reponse, array $agent): ?array
{
    return ($agent['id'] ?? '') === 'community-manager' ? agaDemande($reponse) : null;
}

/** Les deux colonnes de l'affiche gardée, ajoutées à la table d'avant. */
function agaTable(): void
{
    static $fait = false;
    if ($fait) { return; }
    aiaSchema();
    if (Db::rows("SHOW COLUMNS FROM panel_aia_question LIKE 'affiche'") === []) {
        Db::exec('ALTER TABLE panel_aia_question ADD COLUMN affiche TEXT NULL, ADD COLUMN affiche_le DATETIME NULL');
    }
    $fait = true;
}

/** Ce que l'écran voit d'une affiche rendue par Troop (liste blanche) ; null si elle est illisible. */
function agaVue(mixed $j): ?array
{
    if (!is_array($j) || (int) ($j['id'] ?? 0) <= 0) { return null; }
    $formats = [];
    foreach (AGA_FORMATS as $k => $nom) {
        $f = is_array($j['formats'][$k] ?? null) ? $j['formats'][$k] : null;
        if ($f !== null) { $formats[$k] = ['nom' => $nom, 'taille' => mb_substr((string) ($f['taille'] ?? ''), 0, 30), 'ko' => (int) ($f['ko'] ?? 0)]; }
    }
    $format = (string) ($j['format'] ?? '');
    return ['id' => (int) $j['id'], 'titre' => mb_substr(trim((string) ($j['titre'] ?? '')), 0, 120), 'phrase' => mb_substr(trim((string) ($j['phrase'] ?? '')), 0, 400),
        'format' => isset(AGA_FORMATS[$format]) ? $format : 'a4', 'formats' => $formats,
        'apercu' => ['l' => (int) ($j['apercu']['l'] ?? 0), 'h' => (int) ($j['apercu']['h'] ?? 0)]];
}

/** Ce que l'écran reçoit d'une affiche gardée : sa vue, sans son numéro chez Troop (le navigateur demande par la question). */
function agaPourEcran(array $v, int $qid): array
{
    unset($v['id']);
    return ['question' => $qid] + $v;
}

/**
 * POST /assistant/magasin/affiche {shop, question} → {affiche, budget} ; {affiche, deja: true} si elle est déjà faite.
 * `$appel` (tests) : à la place d'agtTroopAppel.
 */
function wr_assistant_affiche(?callable $appel = null): array
{
    $appel ??= 'agtTroopAppel';
    $b = body();
    $sid = agvEntier($b['shop'] ?? null); $qid = agvEntier($b['question'] ?? null);
    if ($sid <= 0 || $qid <= 0) { http_response_code(422); return ['error' => 'magasin ou question manquant']; }
    try {
        agaTable();
        $q = Db::row('SELECT id, shop_id, coach, reponse, affiche, affiche_le FROM panel_aia_question WHERE id = ? AND shop_id = ?', [$qid, $sid]);
    } catch (Throwable $e) { error_log('assistant_affiche : ' . $e->getMessage()); http_response_code(503); return ['error' => 'La question n’a pas pu être relue. Réessayez.']; }
    $d = $q !== null && ($q['coach'] ?? '') === agtCleGardee('community-manager') ? agaDemande(json_decode((string) ($q['reponse'] ?? ''), true)) : null;
    if ($d === null) { http_response_code(404); return ['error' => 'Aucune affiche demandée pour cette question.']; }
    $garde = (string) ($q['affiche'] ?? '');
    if ($garde !== '' && $garde !== AGA_EN_COURS && ($v = agaVue(json_decode($garde, true))) !== null) { return ['affiche' => agaPourEcran($v, $qid), 'deja' => true]; }
    // La réservation, avant l'appel : deux clics, deux onglets, une seule affiche payée.
    $pris = Db::exec('UPDATE panel_aia_question SET affiche = ?, affiche_le = NOW() WHERE id = ? AND shop_id = ? AND (affiche IS NULL OR affiche = \'\' OR (affiche = ? AND affiche_le < NOW() - INTERVAL ' . AGA_RESERVE . ' SECOND))',
        [AGA_EN_COURS, $qid, $sid, AGA_EN_COURS]);
    if ($pris !== 1) { http_response_code(409); return ['error' => 'Le community manager compose déjà cette affiche : elle arrive.', 'enCours' => true]; }
    @set_time_limit(AGA_DELAI + 30);
    $bq = agtBoutique($sid);
    try { [$code, $j] = $appel(['op' => 'affiche', 'client' => AGT_CLIENT, 'boutique' => ['id' => $bq['id'], 'nom' => $bq['nom'], 'ville' => $bq['court']],
        'demande' => $d['demande'], 'format' => $d['format']], AGA_DELAI); }
    catch (Throwable $e) { [$code, $j] = [0, null]; }
    $v = (int) $code === 200 ? agaVue($j) : null;
    if ($v === null) {
        Db::exec('UPDATE panel_aia_question SET affiche = NULL, affiche_le = NULL WHERE id = ? AND shop_id = ? AND affiche = ?', [$qid, $sid, AGA_EN_COURS]);
        if ((int) $code === 402) { return agvRelais($sid, 402, $j, $appel, static fn (array $j): array => []); }
        if ((int) $code === 0) { http_response_code(503); return ['error' => 'Le community manager n’a pas fini à temps : réessayez dans un instant.']; }
        http_response_code(502);
        $msg = trim((string) ($j['erreur'] ?? ''));
        return ['error' => $msg !== '' && (int) $code === 502 ? $msg : 'L’affiche n’a pas pu être composée. Réessayez.'];
    }
    Db::exec('UPDATE panel_aia_question SET affiche = ?, affiche_le = NOW() WHERE id = ? AND shop_id = ?', [json_encode($v, JSON_UNESCAPED_UNICODE), $qid, $sid]);
    if (function_exists('journalAdd')) { journalAdd('Dashboard', 'Assistant', null, 'Magasin ' . $sid . ' : affiche ' . AGA_FORMATS[$v['format']] . ' composée (question ' . $qid . ', « ' . $v['titre'] . ' »)'); }
    return ['affiche' => agaPourEcran($v, $qid), 'budget' => agtBudgetDe($j['budget'] ?? null)];
}

/**
 * Le fichier d'une affiche, relayé de Troop : [code, type, nom, octets] ou [code, null, message, null]. Sans sortie ni
 * exit (testable) ; ep_assistant_affiche_fichier l'envoie.
 */
function agaFichier(int $sid, int $qid, string $f, string $format, ?callable $appel = null): array
{
    $appel ??= 'agtTroopAppel';
    if ($sid <= 0 || $qid <= 0 || !in_array($f, ['pdf', 'png'], true) || ($f === 'pdf' && !isset(AGA_FORMATS[$format]))) { return [422, null, 'magasin, question, fichier (pdf ou png) ou format (a4, a3, a1) manquant', null]; }
    try { agaTable(); $q = Db::row('SELECT affiche FROM panel_aia_question WHERE id = ? AND shop_id = ?', [$qid, $sid]); }
    catch (Throwable $e) { error_log('assistant_affiche : ' . $e->getMessage()); return [503, null, 'L’affiche n’a pas pu être relue. Réessayez.', null]; }
    $v = $q !== null ? agaVue(json_decode((string) ($q['affiche'] ?? ''), true)) : null;
    if ($v === null) { return [404, null, 'Aucune affiche pour cette question.', null]; }
    $bq = agtBoutique($sid);
    try { [$code, $j] = $appel(['op' => 'affiche_fichier', 'client' => AGT_CLIENT, 'boutique' => ['id' => $bq['id'], 'nom' => $bq['nom']], 'id' => $v['id'], 'f' => $f,
        'format' => $f === 'pdf' ? $format : 'a4'], 60); }
    catch (Throwable $e) { [$code, $j] = [0, null]; }
    $o = (int) $code === 200 && is_string($j['octets'] ?? null) ? base64_decode($j['octets'], true) : false;
    $type = $f === 'pdf' ? 'application/pdf' : 'image/png';
    if ($o === false || $o === '' || ($f === 'pdf' ? !str_starts_with($o, '%PDF') : !str_starts_with($o, "\x89PNG"))) {
        return (int) $code === 404 ? [404, null, 'Aucune affiche pour cette question.', null] : [502, null, 'Le fichier de l’affiche n’a pas pu être lu. Réessayez.', null];
    }
    $nom = preg_match('/^[A-Za-z0-9-]{1,80}\.(pdf|png)$/', (string) ($j['nom'] ?? '')) ? (string) $j['nom'] : 'affiche' . ($f === 'pdf' ? '-' . AGA_FORMATS[$format] . '.pdf' : '.png');
    return [200, $type, $nom, $o];
}

/** GET /assistant/magasin/affiche/fichier?shop=&question=&f=&format= : le PDF ou l'aperçu, puis exit. `dl=1` : à télécharger. */
function ep_assistant_affiche_fichier(): never
{
    [$code, $type, $nom, $o] = agaFichier(agvEntier($_GET['shop'] ?? null), agvEntier($_GET['question'] ?? null), (string) ($_GET['f'] ?? 'pdf'),
        strtolower((string) ($_GET['format'] ?? 'a4')));
    http_response_code($code);
    if ($type === null) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $nom], JSON_UNESCAPED_UNICODE); exit; }
    header('Content-Type: ' . $type);
    header('Content-Length: ' . strlen($o));
    header('Cache-Control: private, max-age=600');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . (!empty($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . $nom . '"');
    echo $o;
    exit;
}
