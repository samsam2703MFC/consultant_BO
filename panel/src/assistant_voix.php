<?php
/**
 * L'Assistant IA : la voix de l'agent et l'écoute de la question, relayées à Troop (09/12/2026).
 *
 * Sam : la voix ElevenLabs de Troop pour les magasins, comptée au budget IA du magasin (Troop › Budget : prix de la voix
 * par 1 000 caractères dits, de l'écoute par minute ; × le coefficient du client). Design :
 * docs/superpowers/specs/2026-12-09-assistant-trooper-design.md.
 *
 * - POST /assistant/magasin/voix {shop, question} → {audio, alignement, budget} : Troop dit le RÉSUMÉ GARDÉ de la question
 *   du magasin (panel_aia_question.reponse.resume, sans les marqueurs [[…]]) ; aucun texte ne vient du navigateur.
 * - POST /assistant/magasin/ecoute {shop, audio, type} → {texte, budget} : la dictée (Scribe), l'audio en base64, 4 Mo au
 *   plus une fois décodé ; le texte revient dans la case, rien ne part seul.
 * - Troop refuse quand le budget est épuisé (402 : le budget relu, pour la jauge) ou quand la boutique a trop parlé
 *   aujourd'hui (429) ; Troop muet : 503. Le dashboard ne lit jamais ai_tro_* : tout passe par boutique.php.
 */

/** L'audio d'une dictée, décodé : 4 Mo au plus (60 s d'Opus en font moins d'un). */
const AGV_AUDIO_MAX = 4 * 1024 * 1024;

/** Le magasin du corps, ou 0. */
function agvEntier(mixed $v): int
{
    return (is_int($v) || is_string($v)) && ctype_digit((string) $v) ? (int) $v : 0;
}

/**
 * Ce que Troop a répondu, tel que le navigateur le reçoit : la réponse (code 200), ou le refus avec son code
 * (402 et le budget relu, 429, 503 pour Troop muet, 502 sinon).
 */
function agvRelais(int $sid, int $code, ?array $j, callable $appel, callable $ok): array
{
    if ($code === 200 && is_array($j)) { return $ok($j); }
    if ($code === 0) { http_response_code(503); return ['error' => 'L’assistant ne répond pas pour le moment : réessayez dans un instant.']; }
    $msg = trim((string) ($j['erreur'] ?? ''));
    if ($code === 402) {
        http_response_code(402);
        $b = agtBudget($sid, $appel);
        return ['error' => $b !== null ? agtBudgetEpuise($b) : ($msg !== '' ? $msg : 'Le budget IA du mois est épuisé.'), 'budget' => $b];
    }
    if ($code === 429) { http_response_code(429); return ['error' => $msg !== '' ? $msg : 'Assez parlé pour aujourd’hui : la voix revient demain.']; }
    http_response_code(502);
    return ['error' => 'La voix n’a pas pu être préparée. Réessayez.'];
}

/** Le texte que la voix dit : le résumé gardé, sans les marqueurs [[…]], 400 caractères au plus. */
function agvTexte(?string $reponse): string
{
    $r = is_string($reponse) ? json_decode($reponse, true) : null;
    $t = is_array($r) ? (string) ($r['resume'] ?? '') : '';
    $t = trim(preg_replace('/\s+/u', ' ', preg_replace('/\[\[[^\]]*\]\]/u', '', $t)));
    return mb_substr($t, 0, 400);
}

/**
 * L'humeur du jour (1 à 5) de l'agent qui a répondu, pour le ton de sa voix (10/12/2026, Sam : « Humeur ») : celle que Troop
 * dit pour le magasin, sinon pour le réseau (op equipe, lecture de la mesure gardée, sans Claude). La clé gardée avec la
 * question est l'identifiant de l'agent coupé à 20 caractères (agtCleGardee). Troop muet, agent absent : 3, la voix neutre.
 */
function agvHumeur(int $sid, string $coach, callable $appel): int
{
    if ($coach === '') { return 3; }
    $b = agtBoutique($sid);
    try { [$code, $j] = $appel(['op' => 'equipe', 'client' => AGT_CLIENT, 'boutique' => ['id' => $b['id'], 'nom' => $b['nom'], 'autres' => $b['autres']]]); }
    catch (Throwable $e) { return 3; }
    if ((int) $code !== 200 || !is_array($j['agents'] ?? null)) { return 3; }
    foreach ($j['agents'] as $a) {
        if (!is_array($a) || agtCleGardee((string) ($a['id'] ?? '')) !== $coach) { continue; }
        $h = is_numeric($a['humeur'] ?? null) ? (int) $a['humeur'] : 0;
        return $h >= 1 && $h <= 5 ? $h : 3;
    }
    return 3;
}

/** POST /assistant/magasin/voix {shop, question} → {audio, alignement, budget}. `$appel` (tests) : à la place d'agtTroopAppel. */
function wr_assistant_voix(?callable $appel = null): array
{
    $appel ??= 'agtTroopAppel';
    $b = body();
    $sid = agvEntier($b['shop'] ?? null); $qid = agvEntier($b['question'] ?? null);
    if ($sid <= 0 || $qid <= 0) { http_response_code(422); return ['error' => 'magasin ou question manquant']; }
    try { $q = Db::row('SELECT id, shop_id, coach, reponse FROM panel_aia_question WHERE id = ? AND shop_id = ?', [$qid, $sid]); }
    catch (Throwable $e) { error_log('assistant_voix : ' . $e->getMessage()); http_response_code(503); return ['error' => 'La réponse n’a pas pu être relue. Réessayez.']; }
    $texte = $q !== null ? agvTexte($q['reponse'] ?? null) : '';
    if ($texte === '') { http_response_code(404); return ['error' => 'Rien à dire pour cette question.']; }
    $bq = agtBoutique($sid);
    $humeur = agvHumeur($sid, (string) ($q['coach'] ?? ''), $appel);
    try { [$code, $j] = $appel(['op' => 'voix_agent', 'client' => AGT_CLIENT, 'boutique' => ['id' => $bq['id'], 'nom' => $bq['nom']], 'texte' => $texte, 'humeur' => $humeur], 30); }
    catch (Throwable $e) { [$code, $j] = [0, null]; }
    return agvRelais($sid, (int) $code, $j, $appel, static fn (array $j): array => [
        'audio' => (string) ($j['audio'] ?? ''), 'alignement' => $j['alignement'] ?? null, 'budget' => agtBudgetDe($j['budget'] ?? null),
    ]);
}

/** POST /assistant/magasin/ecoute {shop, audio, type} → {texte, budget}. `$appel` (tests) : à la place d'agtTroopAppel. */
function wr_assistant_ecoute(?callable $appel = null): array
{
    $appel ??= 'agtTroopAppel';
    $b = body();
    $sid = agvEntier($b['shop'] ?? null);
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    $audio = is_string($b['audio'] ?? null) ? $b['audio'] : '';
    $brut = $audio !== '' ? base64_decode($audio, true) : false;
    if ($brut === false || $brut === '') { http_response_code(422); return ['error' => 'L’enregistrement est illisible : réessayez.']; }
    if (strlen($brut) > AGV_AUDIO_MAX) { http_response_code(422); return ['error' => 'L’enregistrement est trop long : une minute au plus.']; }
    $type = is_string($b['type'] ?? null) && preg_match('#^audio/[a-z0-9.+-]+(;[ a-z0-9=.,-]*)?$#i', $b['type']) ? $b['type'] : 'audio/webm';
    $bq = agtBoutique($sid);
    try { [$code, $j] = $appel(['op' => 'ecoute', 'client' => AGT_CLIENT, 'boutique' => ['id' => $bq['id'], 'nom' => $bq['nom']], 'audio' => $audio, 'type' => $type], 30); }
    catch (Throwable $e) { [$code, $j] = [0, null]; }
    return agvRelais($sid, (int) $code, $j, $appel, static fn (array $j): array => [
        'texte' => trim((string) ($j['texte'] ?? '')), 'budget' => agtBudgetDe($j['budget'] ?? null),
    ]);
}
