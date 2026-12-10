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
 *
 * « En faire un post » (10/12/2026, maquette docs/maquettes/cm-visuels-reseaux, question 3 : « Oui code comme dessiné ») :
 * - POST /assistant/magasin/affiche/post {shop, question} : l'affiche GARDÉE avec la question part chez Troop (op
 *   `affiche_post`, son numéro gardé, jamais un numéro du navigateur) ; Troop la décline en 4:5 (1080 × 1350) et écrit trois
 *   textes dans les langues de la Page (lues au Marketing : `affiches` du calendrier). « Avec Trooper » fermé par le réseau :
 *   403, rien ne part. Comptée au budget IA (« Affiches »), gardée avec la question (`affiche_post`, `affiche_post_le`) :
 *   jamais payée deux fois, réservée pendant la composition comme l'affiche.
 * - GET /assistant/magasin/affiche/fichier?…&f=post : le PNG du post, relayé de Troop.
 * - POST /assistant/magasin/affiche/programmer {shop, question, texte (0, 1, 2), jour} : LE CLIC DU FRANCHISÉ — l'agent ne
 *   programme jamais seul. Le visuel est pris chez Troop ici (de serveur à serveur, jamais du navigateur), le texte est
 *   l'un des trois gardés (le navigateur n'en donne que le rang), et le tout part au Marketing
 *   (`POST /integration/franchise/affiches`, clé `affiche:<n° chez Troop>`) : « Avec Trooper », ses règles (heure, réseaux,
 *   quota de la semaine, validation). Gardé avec la question (`post_prog`, `post_prog_le`). Réservé pendant l'envoi ; sans
 *   réponse du Marketing : 504 « issue incertaine », rien n'est renvoyé, la réservation reste six minutes ; un nouveau
 *   clic, ensuite, redemande au Marketing, qui reconnaît le post par sa clé (jamais deux posts pour une affiche).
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
    if (Db::rows("SHOW COLUMNS FROM panel_aia_question LIKE 'affiche_post'") === []) {   // « En faire un post » (10/12/2026)
        Db::exec('ALTER TABLE panel_aia_question ADD COLUMN affiche_post TEXT NULL, ADD COLUMN affiche_post_le DATETIME NULL, ADD COLUMN post_prog TEXT NULL, ADD COLUMN post_prog_le DATETIME NULL');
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
    if ($sid <= 0 || $qid <= 0 || !in_array($f, ['pdf', 'png', 'post'], true) || ($f === 'pdf' && !isset(AGA_FORMATS[$format]))) { return [422, null, 'magasin, question, fichier (pdf, png ou post) ou format (a4, a3, a1) manquant', null]; }
    try { agaTable(); $q = Db::row('SELECT affiche, affiche_post FROM panel_aia_question WHERE id = ? AND shop_id = ?', [$qid, $sid]); }
    catch (Throwable $e) { error_log('assistant_affiche : ' . $e->getMessage()); return [503, null, 'L’affiche n’a pas pu être relue. Réessayez.', null]; }
    $v = $q !== null ? agaVue(json_decode((string) ($q['affiche'] ?? ''), true)) : null;
    if ($v === null) { return [404, null, 'Aucune affiche pour cette question.', null]; }
    // le post : celui gardé avec la question (son numéro chez Troop), jamais un numéro du navigateur
    $pv = $f === 'post' ? agaPostVue(json_decode((string) ($q['affiche_post'] ?? ''), true)) : null;
    if ($f === 'post' && $pv === null) { return [404, null, 'Aucun post pour cette affiche.', null]; }
    $bq = agtBoutique($sid);
    try { [$code, $j] = $appel(['op' => 'affiche_fichier', 'client' => AGT_CLIENT, 'boutique' => ['id' => $bq['id'], 'nom' => $bq['nom']], 'id' => $pv['id'] ?? $v['id'], 'f' => $f,
        'format' => $f === 'pdf' ? $format : 'a4'], 60); }
    catch (Throwable $e) { [$code, $j] = [0, null]; }
    $o = (int) $code === 200 && is_string($j['octets'] ?? null) ? base64_decode($j['octets'], true) : false;
    $type = $f === 'pdf' ? 'application/pdf' : 'image/png';
    if ($o === false || $o === '' || ($f === 'pdf' ? !str_starts_with($o, '%PDF') : !str_starts_with($o, "\x89PNG"))) {
        return (int) $code === 404 ? [404, null, $f === 'post' ? 'Aucun post pour cette affiche.' : 'Aucune affiche pour cette question.', null] : [502, null, 'Le fichier de l’affiche n’a pas pu être lu. Réessayez.', null];
    }
    $nom = preg_match('/^[A-Za-z0-9-]{1,80}\.(pdf|png)$/', (string) ($j['nom'] ?? '')) ? (string) $j['nom'] : ($f === 'post' ? 'post.png' : 'affiche' . ($f === 'pdf' ? '-' . AGA_FORMATS[$format] . '.pdf' : '.png'));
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

/* --- « En faire un post » (10/12/2026) ------------------------------------------------------------------------------- */

/** Une demande au Marketing, de serveur à serveur : [code, corps, parti] (agpAppel, src/assistant_posts.php). */
function agaMarketing(): callable
{
    return static fn (string $methode, string $chemin, ?array $corps = null, int $delai = 25): array => agpAppel($methode, $chemin, $corps, $delai);
}

/** Ce que le dashboard garde d'un post rendu par Troop (liste blanche) ; null s'il est illisible. */
function agaPostVue(mixed $j): ?array
{
    if (!is_array($j) || (int) ($j['id'] ?? 0) <= 0 || !is_array($j['textes'] ?? null)) { return null; }
    $langues = array_values(array_intersect(['nl', 'fr'], array_map('strval', (array) ($j['langues'] ?? ['fr'])))) ?: ['fr'];
    $textes = [];
    foreach (array_slice(array_values($j['textes']), 0, 3) as $t) {
        $p = [];
        foreach ($langues as $l) { $x = is_array($t) && is_string($t[$l] ?? null) ? trim($t[$l]) : ''; if ($x === '') { return null; } $p[$l] = mb_substr($x, 0, 700); }
        $textes[] = $p;
    }
    if (count($textes) !== 3) { return null; }
    return ['id' => (int) $j['id'], 'titre' => mb_substr(trim((string) ($j['titre'] ?? '')), 0, 120), 'phrase' => mb_substr(trim((string) ($j['phrase'] ?? '')), 0, 400),
        'textes' => $textes, 'langues' => $langues];
}

/** Ce que l'écran reçoit du post gardé : sa vue sans le numéro chez Troop, et sa programmation si elle est faite. */
function agaPostEcran(array $pv, int $qid, ?array $prog = null): array
{
    unset($pv['id']);
    return ['question' => $qid] + $pv + ['programme' => $prog];
}

/** La programmation gardée (un JSON) ; null si rien n'est fait (vide, ou la réservation « ? »). */
function agaProgVue(mixed $s): ?array
{
    $j = is_string($s) && $s !== AGA_EN_COURS ? json_decode($s, true) : null;
    return is_array($j) && agpJour($j['jour'] ?? null) !== '' ? $j : null;
}

/** L'état « En faire un post » du Marketing (le calendrier) : ['lu', 'ouvert', 'langues', 'erreur']. */
function agaAffichesEtat(int $sid, callable $marketing): array
{
    [$code, $j, $parti] = $marketing('GET', '/integration/franchise/calendrier?shop=' . $sid, null, 20);
    if ($code !== 200 || !is_array($j)) { return ['lu' => false, 'ouvert' => false, 'langues' => ['fr'], 'erreur' => agpRefus($code === 200 ? 500 : $code, $j, $parti, false)[1]['error']]; }
    $a = is_array($j['affiches'] ?? null) ? $j['affiches'] : null;
    if ($a === null) { return ['lu' => false, 'ouvert' => false, 'langues' => ['fr'], 'erreur' => 'Le Marketing ne sait pas encore programmer le post d’une affiche (mise à jour à déployer).']; }
    return ['lu' => true, 'ouvert' => !empty($a['ouvert']), 'langues' => array_values(array_intersect(['nl', 'fr'], array_map('strval', (array) ($a['langues'] ?? ['fr'])))) ?: ['fr'], 'erreur' => ''];
}

/**
 * POST /assistant/magasin/affiche/post {shop, question} → {post, budget} ; {post, deja: true} s'il est déjà fait.
 * `$appel` (Troop) et `$marketing` (tests) : à la place d'agtTroopAppel et d'agpAppel.
 */
function wr_assistant_affiche_post(?callable $appel = null, ?callable $marketing = null): array
{
    $appel ??= 'agtTroopAppel';
    $marketing ??= agaMarketing();
    $b = body();
    $sid = agvEntier($b['shop'] ?? null); $qid = agvEntier($b['question'] ?? null);
    if ($sid <= 0 || $qid <= 0) { http_response_code(422); return ['error' => 'magasin ou question manquant']; }
    try {
        agaTable();
        $q = Db::row('SELECT id, shop_id, affiche, affiche_post, affiche_post_le, post_prog FROM panel_aia_question WHERE id = ? AND shop_id = ?', [$qid, $sid]);
    } catch (Throwable $e) { error_log('assistant_affiche : ' . $e->getMessage()); http_response_code(503); return ['error' => 'La question n’a pas pu être relue. Réessayez.']; }
    $v = $q !== null ? agaVue(json_decode((string) ($q['affiche'] ?? ''), true)) : null;
    if ($v === null) { http_response_code(404); return ['error' => 'Aucune affiche pour cette question.']; }
    if (($pv = agaPostVue(json_decode((string) ($q['affiche_post'] ?? ''), true))) !== null) {
        return ['post' => agaPostEcran($pv, $qid, agaProgVue($q['post_prog'] ?? null)), 'deja' => true];
    }
    $etat = agaAffichesEtat($sid, $marketing);
    if (!$etat['lu']) { http_response_code(502); return ['error' => $etat['erreur']]; }
    if (!$etat['ouvert']) { http_response_code(403); return ['error' => '« Avec Trooper » est fermé par le réseau : une affiche ne part pas en post.', 'ferme' => true]; }
    $pris = Db::exec('UPDATE panel_aia_question SET affiche_post = ?, affiche_post_le = NOW() WHERE id = ? AND shop_id = ? AND (affiche_post IS NULL OR affiche_post = \'\' OR (affiche_post = ? AND affiche_post_le < NOW() - INTERVAL ' . AGA_RESERVE . ' SECOND))',
        [AGA_EN_COURS, $qid, $sid, AGA_EN_COURS]);
    if ($pris !== 1) { http_response_code(409); return ['error' => 'Le community manager fait déjà ce post : il arrive.', 'enCours' => true]; }
    @set_time_limit(AGA_DELAI + 30);
    $bq = agtBoutique($sid);
    try { [$code, $j] = $appel(['op' => 'affiche_post', 'client' => AGT_CLIENT, 'boutique' => ['id' => $bq['id'], 'nom' => $bq['nom'], 'ville' => $bq['court']],
        'id' => $v['id'], 'langues' => $etat['langues']], AGA_DELAI); }
    catch (Throwable $e) { [$code, $j] = [0, null]; }
    $pv = (int) $code === 200 ? agaPostVue($j) : null;
    if ($pv === null) {
        Db::exec('UPDATE panel_aia_question SET affiche_post = NULL, affiche_post_le = NULL WHERE id = ? AND shop_id = ? AND affiche_post = ?', [$qid, $sid, AGA_EN_COURS]);
        if ((int) $code === 402) { return agvRelais($sid, 402, $j, $appel, static fn (array $j): array => []); }
        if ((int) $code === 0) { http_response_code(503); return ['error' => 'Le community manager n’a pas fini à temps : réessayez dans un instant.']; }
        http_response_code(502);
        $msg = trim((string) ($j['erreur'] ?? ''));
        return ['error' => $msg !== '' && (int) $code === 502 ? $msg : 'Le post n’a pas pu être composé. Réessayez.'];
    }
    Db::exec('UPDATE panel_aia_question SET affiche_post = ?, affiche_post_le = NOW() WHERE id = ? AND shop_id = ?', [json_encode($pv, JSON_UNESCAPED_UNICODE), $qid, $sid]);
    if (function_exists('journalAdd')) { journalAdd('Dashboard', 'Assistant', null, 'Magasin ' . $sid . ' : post 4:5 de l’affiche composé (question ' . $qid . ', « ' . $pv['titre'] . ' »)'); }
    return ['post' => agaPostEcran($pv, $qid), 'budget' => agtBudgetDe($j['budget'] ?? null)];
}

/** Le rang du texte choisi (0, 1 ou 2), ou −1. */
function agaRang(mixed $v): int
{
    return (is_int($v) || (is_string($v) && ctype_digit($v))) && (int) $v >= 0 && (int) $v <= 2 ? (int) $v : -1;
}

/**
 * POST /assistant/magasin/affiche/programmer {shop, question, texte, jour} → {programme} ; {programme, deja: true}.
 * Le clic du franchisé. `$appel` (Troop) et `$marketing` (tests) : à la place d'agtTroopAppel et d'agpAppel.
 */
function wr_assistant_affiche_programmer(?callable $appel = null, ?callable $marketing = null): array
{
    $appel ??= 'agtTroopAppel';
    $marketing ??= agaMarketing();
    $b = body();
    $sid = agvEntier($b['shop'] ?? null); $qid = agvEntier($b['question'] ?? null);
    $rang = agaRang($b['texte'] ?? null); $jour = agpJour($b['jour'] ?? null);
    if ($sid <= 0 || $qid <= 0) { http_response_code(422); return ['error' => 'magasin ou question manquant']; }
    if ($rang < 0) { http_response_code(422); return ['error' => 'Choisissez l’un des trois textes.']; }
    if ($jour === '') { http_response_code(422); return ['error' => 'Choisissez un jour.']; }
    try {
        agaTable();
        $q = Db::row('SELECT id, shop_id, affiche, affiche_post, post_prog, post_prog_le FROM panel_aia_question WHERE id = ? AND shop_id = ?', [$qid, $sid]);
    } catch (Throwable $e) { error_log('assistant_affiche : ' . $e->getMessage()); http_response_code(503); return ['error' => 'La question n’a pas pu être relue. Réessayez.']; }
    $v = $q !== null ? agaVue(json_decode((string) ($q['affiche'] ?? ''), true)) : null;
    $pv = $q !== null ? agaPostVue(json_decode((string) ($q['affiche_post'] ?? ''), true)) : null;
    if ($v === null || $pv === null) { http_response_code(404); return ['error' => 'Aucun post pour cette affiche.']; }
    if (($prog = agaProgVue($q['post_prog'] ?? null)) !== null) { return ['programme' => $prog, 'deja' => true]; }
    // La réservation, avant tout envoi : deux clics, deux onglets, un seul post. Restée « ? » (envoi en cours, ou sans
    // réponse du Marketing) : rien ne repart avant six minutes.
    $pris = Db::exec('UPDATE panel_aia_question SET post_prog = ?, post_prog_le = NOW() WHERE id = ? AND shop_id = ? AND (post_prog IS NULL OR post_prog = \'\' OR (post_prog = ? AND post_prog_le < NOW() - INTERVAL ' . AGA_RESERVE . ' SECOND))',
        [AGA_EN_COURS, $qid, $sid, AGA_EN_COURS]);
    if ($pris !== 1) {
        http_response_code(409);
        return ['error' => 'Ce post est déjà parti, ou son envoi est resté sans réponse : issue incertaine. Regardez le calendrier des Réseaux sociaux avant de recommencer.', 'incertain' => true];
    }
    $liberer = static fn () => Db::exec('UPDATE panel_aia_question SET post_prog = NULL, post_prog_le = NULL WHERE id = ? AND shop_id = ? AND post_prog = ?', [$qid, $sid, AGA_EN_COURS]);
    // Le visuel, pris chez Troop ici : jamais du navigateur.
    [$c, , , $png] = agaFichier($sid, $qid, 'post', '', $appel);
    if ($c !== 200 || !is_string($png)) { $liberer(); http_response_code(502); return ['error' => 'Le visuel du post n’a pas pu être relu chez le community manager. Réessayez.']; }
    [$code, $j, $parti] = $marketing('POST', '/integration/franchise/affiches', ['shop' => (string) $sid, 'cle' => 'affiche:' . $v['id'], 'jour' => $jour,
        'visuel' => 'data:image/png;base64,' . base64_encode($png), 'texte' => $pv['textes'][$rang], 'titre' => $pv['titre'] !== '' ? $pv['titre'] : $v['titre']], 60);
    if ($code !== 200 || !is_array($j) || empty($j['ok']) || agpJour($j['jour'] ?? null) === '') {
        [$st, $corps] = agpRefus($code === 200 ? 500 : $code, $j, $parti, true);
        if ($st !== 504) { $liberer(); }   // un refus net libère ; une issue incertaine garde la réservation
        http_response_code($st);
        return $corps;
    }
    $sem = agpSemaines([$j['semaine'] ?? null]);
    $prog = ['jour' => (string) $j['jour'], 'heure' => mb_substr((string) ($j['heure'] ?? ''), 0, 5), 'statut' => mb_substr((string) ($j['statut'] ?? ''), 0, 40),
        'titre' => mb_substr((string) ($j['titre'] ?? ''), 0, 200), 'canaux' => ['fb' => !empty($j['canaux']['fb']), 'ig' => !empty($j['canaux']['ig'])],
        'semaine' => $sem[0] ?? null, 'texte' => $rang, 'deja' => !empty($j['deja'])];
    Db::exec('UPDATE panel_aia_question SET post_prog = ?, post_prog_le = NOW() WHERE id = ? AND shop_id = ?', [json_encode($prog, JSON_UNESCAPED_UNICODE), $qid, $sid]);
    if (function_exists('journalAdd')) {
        journalAdd('Dashboard', 'Assistant', null, 'Magasin ' . $sid . ' (Community manager) : post de l’affiche « ' . $v['titre'] . ' » ' . ($prog['deja'] ? 'déjà programmé' : 'programmé par le franchisé')
            . ' — ' . $prog['jour'] . ' ' . $prog['heure'] . ' (' . $prog['statut'] . ')');
    }
    return ['programme' => $prog];
}
