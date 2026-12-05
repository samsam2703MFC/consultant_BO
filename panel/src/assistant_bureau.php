<?php
/**
 * L'Assistant IA : une question restée sans réponse part au bureau, si le franchisé le veut (05/12/2026).
 *
 * Sam : « s'il n'y a pas de réponse à la question, demander s'il faut la transmettre au helpdesk ; si oui, utiliser l'API
 * en place pour envoyer au helpdesk » ; maquette docs/maquettes/assistant-sans-reponse-helpdesk validée (« ok », « oui
 * déduire »).
 *
 * - L'agent dit lui-même qu'il n'a pas la réponse : le champ `sansReponse` de sa réponse (amSchema). L'écran propose
 *   alors « Oui, transmettre au bureau » ; il le propose aussi sous une question tombée en erreur.
 * - POST /assistant/magasin/transmettre {shop, question} : la question GARDÉE (panel_aia_question, celle du magasin) est
 *   relue ici — rien du texte ne vient du navigateur — et part par l'écriture en place de « Nouvelle demande »
 *   (wr_assistance_demande, src/assistance_tfb.php : le helpdesk du cockpit, hdkPreparer / hdkSuivre, le compte TF Buddy
 *   du magasin s'il est connecté, sinon celui du cockpit). Une seule voie vers le bureau.
 * - Le sujet (obligatoire dans TF Buddy) se déduit de l'agent qui a répondu (AGB_DOMAINES), sans rien demander.
 * - Jamais deux fois : la question porte sa référence (colonnes `transmis_ref`, `transmis_le`). Elle est réservée AVANT
 *   l'envoi ; un refus net la libère, une issue incertaine la laisse réservée (« ? ») : elle ne repart pas d'ici.
 */

/** Le sujet de la demande d'après l'agent (son identifiant) ; les autres : les activités opérationnelles. */
const AGB_DOMAINES = [
    'community-manager' => 'social_media',
    'specialiste-vente' => 'sales', 'specialiste-marketing' => 'sales',
    'responsable-production' => 'product', 'acheteur' => 'product',
    'assistant-technique' => 'app_development',
    'directeur-financier' => 'strategy', 'assistant-direction' => 'strategy',
];
const AGB_DEFAUT = 'operational_activities';
/** La question est réservée, son envoi n'a pas été confirmé : elle ne repart pas d'ici. */
const AGB_INCERTAIN = '?';

/** Le sujet du helpdesk pour un agent, par son identifiant entier ou par la clé gardée avec la question (20 caractères). */
function agbDomaine(string $agent): string
{
    foreach (AGB_DOMAINES as $id => $d) {
        if ($agent === $id || $agent === agtCleGardee($id)) { return $d; }
    }
    return AGB_DEFAUT;
}

/** Le nom de l'agent d'une question gardée (sa clé coupée), tel que le magasin le lit ; '' si on ne le connaît pas. */
function agbNomAgent(string $cle): string
{
    foreach (AGT_AGENTS as $id => $a) {
        if ($cle === $id || $cle === agtCleGardee($id)) { return (string) $a['nom']; }
    }
    return '';
}

/**
 * Le corps de la demande, tel que « Nouvelle demande » l'envoie : le titre est la question, la description dit la
 * question, ce que l'agent a répondu (ou l'erreur) et d'où elle vient. Ni urgent, ni réunion, ni photo.
 */
function agbCorps(array $q): array
{
    $question = trim(preg_replace('/\s+/u', ' ', (string) ($q['question'] ?? '')));
    $cle = (string) ($q['coach'] ?? '');
    $nom = agbNomAgent($cle);
    $rep = is_string($q['reponse'] ?? null) ? json_decode($q['reponse'], true) : null;
    $dit = is_array($rep) ? trim(implode(' ', array_filter([(string) ($rep['resume'] ?? ''), (string) ($rep['conclusion'] ?? '')], static fn ($t) => trim($t) !== ''))) : '';
    $err = trim((string) ($q['erreur'] ?? ''));
    $suite = $dit !== '' ? 'L’agent' . ($nom !== '' ? ' (' . $nom . ')' : '') . ' a répondu : ' . mb_substr($dit, 0, 3000)
        : ($err !== '' ? 'L’agent' . ($nom !== '' ? ' (' . $nom . ')' : '') . ' n’a pas pu répondre : ' . mb_substr($err, 0, 300) : 'L’agent n’a pas donné de réponse.');
    return [
        'domaine' => agbDomaine($cle),
        'titre' => mb_substr($question, 0, 190),
        'description' => "Question posée à l’Assistant IA du dashboard, restée sans réponse :\n« " . $question . " »\n\n" . $suite
            . "\n\nTransmise au bureau par le franchisé depuis l’Assistant IA.",
        'contexte' => '', 'reunion' => null, 'passage' => false, 'urgent' => false, 'photos' => [],
    ];
}

/** Les deux colonnes de la question transmise, ajoutées à la table d'avant. */
function agbTable(): void
{
    static $fait = false;
    if ($fait) { return; }
    aiaSchema();
    if (Db::rows("SHOW COLUMNS FROM panel_aia_question LIKE 'transmis_ref'") === []) {
        Db::exec('ALTER TABLE panel_aia_question ADD COLUMN transmis_ref VARCHAR(60) NULL, ADD COLUMN transmis_le DATETIME NULL');
    }
    $fait = true;
}

/**
 * La décision après l'envoi, sans base : ce que devient la réservation de la question.
 * 'garder' (envoyée : la référence), 'incertain' (pas de confirmation : elle reste réservée), 'liberer' (refus net).
 */
function agbIssue(array $res, int $code): string
{
    if (!empty($res['ok'])) { return 'garder'; }
    if (!empty($res['incertain']) || $code === 504) { return 'incertain'; }
    return 'liberer';
}

/**
 * POST /assistant/magasin/transmettre {shop, question} → {ok, ref, texte} ; {ok, deja, ref} si elle est déjà partie.
 * `$envoi` (tests) : l'écriture de la demande, à la place de wr_assistance_demande.
 */
function wr_assistant_transmettre(?callable $envoi = null): array
{
    $b = body();
    $sid = (is_int($b['shop'] ?? null) || is_string($b['shop'] ?? null)) && ctype_digit((string) $b['shop']) ? (int) $b['shop'] : 0;
    $qid = (is_int($b['question'] ?? null) || is_string($b['question'] ?? null)) && ctype_digit((string) $b['question']) ? (int) $b['question'] : 0;
    if ($sid <= 0 || $qid <= 0) { http_response_code(422); return ['ok' => false, 'error' => 'magasin ou question manquant']; }
    try {
        agbTable();
        $q = Db::row('SELECT id, shop_id, coach, question, reponse, erreur, transmis_ref FROM panel_aia_question WHERE id = ? AND shop_id = ?', [$qid, $sid]);
    } catch (Throwable $e) { error_log('assistant_bureau : ' . $e->getMessage()); http_response_code(503); return ['ok' => false, 'error' => 'La question n’a pas pu être relue : rien n’est parti. Réessayez.']; }
    if ($q === null) { http_response_code(404); return ['ok' => false, 'error' => 'Question inconnue pour ce magasin.']; }
    $deja = $q['transmis_ref'];
    if ($deja === AGB_INCERTAIN) {
        http_response_code(409);
        return ['ok' => false, 'incertain' => true, 'error' => 'Cette question a déjà été envoyée au bureau, sans confirmation : regardez dans Assistance › Mes demandes avant de la renvoyer.'];
    }
    if ($deja !== null && $deja !== '') { return ['ok' => true, 'deja' => true, 'ref' => (string) $deja, 'texte' => 'Cette question est déjà au bureau (' . $deja . ').']; }
    // La réservation, avant l'envoi : deux clics, deux onglets, une seule demande.
    if (Db::exec('UPDATE panel_aia_question SET transmis_ref = ?, transmis_le = NOW() WHERE id = ? AND shop_id = ? AND transmis_ref IS NULL', [AGB_INCERTAIN, $qid, $sid]) !== 1) {
        http_response_code(409);
        return ['ok' => false, 'incertain' => true, 'error' => 'Cette question est déjà en cours d’envoi : regardez dans Assistance › Mes demandes.'];
    }
    $envoi ??= 'wr_assistance_demande';
    try { $res = $envoi(agbCorps($q), $sid); }
    catch (Throwable $e) { error_log('assistant_bureau : ' . $e->getMessage()); $res = ['ok' => false, 'incertain' => true, 'error' => 'L’envoi n’a pas abouti : issue incertaine, regardez dans Assistance › Mes demandes.']; http_response_code(504); }
    $res = is_array($res) ? $res : ['ok' => false, 'error' => 'La demande n’est pas partie.'];
    $issue = agbIssue($res, (int) http_response_code());
    if ($issue === 'garder') {
        $ref = trim((string) ($res['ref'] ?? '')) !== '' ? mb_substr((string) $res['ref'], 0, 60) : '#' . (int) ($res['id'] ?? 0);
        Db::exec('UPDATE panel_aia_question SET transmis_ref = ?, transmis_le = NOW() WHERE id = ? AND shop_id = ?', [$ref, $qid, $sid]);
        if (function_exists('journalAdd')) { journalAdd('Dashboard', 'Assistant', null, 'Magasin ' . $sid . ' : question ' . $qid . ' transmise au bureau (' . $ref . ')'); }
        return ['ok' => true, 'ref' => (string) ($res['ref'] ?? ''), 'texte' => 'Question transmise au bureau' . (($res['ref'] ?? '') !== '' ? ' (' . $res['ref'] . ')' : '') . '.'];
    }
    if ($issue === 'liberer') { Db::exec('UPDATE panel_aia_question SET transmis_ref = NULL, transmis_le = NULL WHERE id = ? AND shop_id = ? AND transmis_ref = ?', [$qid, $sid, AGB_INCERTAIN]); }
    else { $res['error'] = 'Le bureau n’a pas confirmé la demande : issue incertaine. Regardez dans Assistance › Mes demandes avant de la renvoyer.'; $res['incertain'] = true; }
    return $res;
}
