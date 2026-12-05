<?php
declare(strict_types=1);

/**
 * Le compte TF Buddy du magasin (25/11/2026). Sam : « all should work either with admin, consultant or shop token ».
 * Les routes du panel sous `/panel/shops/{shop}/…` (entreprises B2B, bureaux, analyse B2B, livraisons) refusent les
 * comptes consultant et admin du cockpit (404 ORDER_NOT_FOUND, mesuré le 24/11/2026) et répondent à un employé du
 * magasin connecté au panel. Le dashboard propose donc cette connexion, celle du panel lui-même : téléphone, PIN, code
 * reçu par SMS (POST /panel/auth/login, /panel/auth/confirm), une session de 12 heures, un jeton d'accès de quelques
 * minutes renouvelé par /panel/auth/refresh.
 *
 * Rien n'est gardé au cockpit (comme l'écran /task, consultant/src/task_cadre.php) : la session vit dans le navigateur du
 * magasin, qui envoie son jeton d'accès dans l'en-tête `X-TFB-Jeton` ; le serveur l'impose à PanelApi le temps d'un
 * appel (PanelApi::$jetonImpose) et le rend tel quel. Jamais journalisé.
 *
 *   POST /dashboard/tfb/connexion   {shop, phone, pin}         → {etape: "sms", challenge} | {etape: "ok", jetons}
 *   POST /dashboard/tfb/confirmer   {shop, challenge, code}    → {jetons: {acces, renouvellement, expireAcces, expireSession}}
 *   POST /dashboard/tfb/sms         {shop, challenge}          → renvoyer le code
 *   POST /dashboard/tfb/renouveler  {shop, renouvellement}     → {jetons}
 *   POST /dashboard/tfb/deconnexion {shop, renouvellement}     → {ok}
 *   POST /dashboard/tfb/pin {shop, renouvellement, actuel, nouveau, confirmation} → {jetons} (03/12/2026, Mon profil :
 *        le PIN ne fait que passer vers TF Buddy, jamais gardé ni journalisé ; la session continue avec ses nouveaux jetons)
 */

const TFBM_ENTETE = 'HTTP_X_TFB_JETON';

/** Le jeton d'accès du magasin envoyé par le navigateur (en-tête X-TFB-Jeton), s'il a la forme d'un jeton. */
function tfbmJeton(): ?string
{
    [$j] = tfbmJetonRecu();
    return $j;
}

/**
 * Le jeton du magasin reçu et par où : [jeton | null, "entete" | "cookie" | null]. L'en-tête `X-TFB-Jeton` d'abord ; sinon
 * le cookie `tfb_jeton_{shop}` que le navigateur pose avec (26/11/2026 : « after code it does not connect » — le jeton
 * n'arrivait pas au serveur ; le cookie passe même si un intermédiaire retire un en-tête inconnu). Le magasin du cookie
 * est celui de la requête, que l'accès a déjà vérifié.
 */
function tfbmJetonRecu(): array
{
    $forme = static fn (string $j) => preg_match('/^[A-Za-z0-9._~+\/=\-]{20,4096}$/', $j) === 1;
    $j = trim((string) ($_SERVER[TFBM_ENTETE] ?? ''));
    if ($j !== '' && $forme($j)) { return [$j, 'entete']; }
    $shop = (int) ($_GET['shop'] ?? 0);
    if ($shop <= 0 && function_exists('body')) { $shop = (int) (body()['shop'] ?? 0); }
    $c = $shop > 0 ? trim((string) ($_COOKIE['tfb_jeton_' . $shop] ?? '')) : '';
    if ($c !== '' && $forme($c)) { return [$c, 'cookie']; }
    return [null, null];
}

/** La charge utile d'un JWT, lue sans la vérifier (TF Buddy la vérifie) ; null si ce n'en est pas un. */
function tfbmCharge(string $jwt): ?array
{
    $p = explode('.', $jwt);
    if (count($p) !== 3) { return null; }
    $c = json_decode((string) base64_decode(strtr($p[1], '-_', '+/') . str_repeat('=', (4 - strlen($p[1]) % 4) % 4), true), true);
    return is_array($c) ? $c : null;
}

/** L'échéance (timestamp) d'un JWT ; null sinon. */
function tfbmExpiration(string $jwt): ?int
{
    $c = tfbmCharge($jwt);
    return $c !== null && isset($c['exp']) && is_numeric($c['exp']) ? (int) $c['exp'] : null;
}

/** Les jetons d'une réponse de connexion ou de renouvellement du panel, dans la forme du dashboard ; null sans jeton. */
function tfbmJetons($c): ?array
{
    $c = is_array($c) ? $c : [];
    $d = is_array($c['data'] ?? null) ? $c['data'] : [];
    $acces = $c['token'] ?? $c['access_token'] ?? $d['token'] ?? $d['access_token'] ?? null;
    if (!is_string($acces) || $acces === '') { return null; }
    $ren = $c['refresh_token'] ?? $d['refresh_token'] ?? null;
    // La fin de la session : celle que porte le jeton du panel (`panel_session_expires_at`, la source sûre), sinon
    // `expires_at` de la réponse.
    $ch = tfbmCharge($acces);
    $ses = isset($ch['panel_session_expires_at']) && is_numeric($ch['panel_session_expires_at']) ? (int) $ch['panel_session_expires_at']
        : ($c['expires_at'] ?? $d['expires_at'] ?? null);
    $ses = is_numeric($ses) ? (int) $ses : (is_string($ses) && strtotime($ses) ? strtotime($ses) : null);
    // Une durée (43 200 s) plutôt qu'une date, ou des millisecondes : ramenées à une date en secondes (26/11/2026).
    if ($ses !== null && $ses > 1_000_000_000_000) { $ses = intdiv($ses, 1000); }
    elseif ($ses !== null && $ses > 0 && $ses < 1_000_000_000) { $ses = time() + $ses; }
    elseif ($ses !== null && $ses <= 0) { $ses = null; }
    return ['acces' => $acces, 'renouvellement' => is_string($ren) ? $ren : null,
        'expireAcces' => tfbmExpiration($acces) ?? time() + 240, 'expireSession' => $ses];
}

/** Un POST sans jeton vers les routes de connexion du panel : [code, corps]. */
function tfbmPost(string $chemin, array $corps): array
{
    if (!class_exists('PanelApi')) { return [0, null]; }
    $ch = curl_init(PanelApi::config()['base'] . $chemin);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($corps, JSON_UNESCAPED_UNICODE)]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$raw === false ? 0 : $code, $raw === false ? null : json_decode((string) $raw, true)];
}

/** Le code d'erreur de TF Buddy d'une réponse (`error`, sinon `description`, `message`). */
function tfbmCodeErreur($c): string
{
    return is_array($c) ? (string) ($c['error'] ?? $c['description'] ?? $c['message'] ?? '') : '';
}

/**
 * Le message d'un refus de connexion, lisible au magasin, avec le code de TF Buddy entre parenthèses. Les limites sont
 * celles de TF Buddy (spécification de /panel/auth/login et /resend, 25/11/2026), pas du cockpit : `PANEL_AUTH_LIMIT`
 * (trop d'essais par téléphone et par adresse IP — tous les magasins se connectent depuis l'adresse du serveur du
 * cockpit), `PANEL_AUTH_RESEND_WAIT` (60 s entre deux SMS), un code valable 5 minutes et 5 essais.
 */
function tfbmMotif(int $code, $c): string
{
    $e = tfbmCodeErreur($c);
    $lib = ['PANEL_INVALID_CREDENTIALS' => 'téléphone ou PIN incorrect, ou accès inactif', 'INVALID_CREDENTIALS' => 'téléphone ou PIN incorrect, ou accès inactif',
        'PANEL_AUTH_INPUT' => 'numéro de téléphone invalide : au format international (+32…, +48…)',
        'PANEL_CODE_INVALID' => 'code SMS incorrect, expiré ou déjà utilisé (5 minutes, 5 essais) : recommencez si besoin', 'PANEL_SMS_CODE_INVALID' => 'code SMS incorrect',
        'PANEL_SESSION_EXPIRED' => 'la session TF Buddy a expiré : reconnectez-vous',
        'PANEL_AUTH_RESEND_WAIT' => 'un code SMS vient d’être envoyé : saisissez-le ; un nouveau code n’est possible qu’après 60 secondes',
        'PANEL_AUTH_LIMIT' => 'TF Buddy bloque les connexions pour quelques minutes (trop d’essais pour ce téléphone ou depuis le serveur du cockpit) : c’est une limite de TF Buddy, pas du dashboard',
        'PANEL_SMS_UNAVAILABLE' => 'TF Buddy n’arrive pas à envoyer le SMS pour le moment', 'PANEL_AUTH_UNAVAILABLE' => 'la connexion TF Buddy est indisponible pour le moment'][$e] ?? null;
    if ($lib === null && $code === 429) { $lib = 'TF Buddy limite les connexions pour le moment : c’est une limite de TF Buddy, pas du dashboard'; }
    // Une majuscule et un point, comme les autres messages de la fenêtre (05/12/2026, audit complet, part 9, D12).
    $t = $lib !== null ? $lib . ($e !== '' ? ' (TF Buddy : ' . $e . ')' : ' (TF Buddy : HTTP ' . $code . ')')
        : ($code === 0 ? 'TF Buddy injoignable' : 'TF Buddy refuse (HTTP ' . $code . ($e !== '' ? ' : ' . mb_substr($e, 0, 120) : '') . ')');
    return mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1) . '.';
}

/**
 * Le compte qui vient de se connecter est-il celui du magasin de la page (05/12/2026, audit complet, part 9, A1) ? Le
 * jeton de TF Buddy dit son magasin (`id_shop`) ; un autre magasin, ou aucun, et la session n'est pas rendue : elle est
 * fermée chez TF Buddy (au mieux) et la fenêtre le dit. Null si c'est le bon, ou si la page ne dit pas son magasin.
 */
function tfbmAutreMagasin(array $j, $shop): ?array
{
    $shop = is_int($shop) ? $shop : (is_string($shop) && ctype_digit($shop) ? (int) $shop : 0);
    if ($shop <= 0) { return null; }
    $c = tfbmCharge((string) $j['acces']) ?? [];
    $s = null;
    foreach (['shop', 'id_shop', 'shop_id'] as $k) { if (isset($c[$k]) && is_numeric($c[$k])) { $s = (int) $c[$k]; break; } }
    if ($s === $shop) { return null; }
    if (is_string($j['renouvellement'] ?? null) && $j['renouvellement'] !== '') { tfbmPost('/panel/auth/logout', ['refresh_token' => $j['renouvellement']]); }
    http_response_code(409);
    return ['error' => $s === null ? 'Ce compte TF Buddy ne dit pas son magasin : la session n’est pas gardée. Connectez le compte d’un employé de ce magasin.'
        : 'Ce compte TF Buddy est celui d’un autre magasin : la session n’est pas gardée. Connectez le compte d’un employé de ce magasin.', 'autreMagasin' => true];
}

/**
 * Un appel à TF Buddy avec le jeton du magasin, s'il est là : {code, corps, erreur, compte: "magasin"} ; null sans jeton.
 * Le jeton est imposé à PanelApi le temps de l'appel ; périmé (401), PanelApi ne retombe pas sur un autre compte.
 */
function tfbmAppel(string $methode, string $chemin, ?array $corps = null, int $timeout = 25): ?array
{
    $j = tfbmJeton();
    if ($j === null || !class_exists('PanelApi') || !property_exists('PanelApi', 'jetonImpose')) { return null; }
    $avant = PanelApi::$jetonImpose;
    PanelApi::$jetonImpose = $j;
    try {
        if ($methode === 'GET') { $r = PanelApi::sondeGet($chemin, $timeout); return ['code' => (int) ($r['code'] ?? 0), 'corps' => $r['corps'] ?? null, 'erreur' => $r['erreur'] ?? null, 'compte' => 'magasin']; }
        $r = PanelApi::requete($methode, $chemin, $corps, $timeout);
        return ['code' => (int) ($r['code'] ?? 0), 'corps' => $r['data'] ?? null, 'erreur' => $r['erreur'] ?? null, 'compte' => 'magasin'];
    } finally {
        PanelApi::$jetonImpose = $avant;
    }
}

/* ── Les routes de connexion ─────────────────────────────────────────────────────────────────────────────────── */

function wr_tfb_connexion(): array
{
    $b = body();
    $tel = preg_replace('/[^\d+]/', '', (string) ($b['phone'] ?? ''));
    $pin = preg_replace('/\D/', '', (string) ($b['pin'] ?? ''));
    if (strlen($tel) < 8 || strlen($pin) < 4) { http_response_code(422); return ['error' => 'Le téléphone et le PIN sont attendus.']; }
    // Un numéro sans indicatif (05/12/2026, audit complet, part 9, A2) : 00… devient +…, un numéro belge 0… devient +32… ;
    // TF Buddy n'attend que le format international.
    $tel = str_starts_with($tel, '00') ? '+' . substr($tel, 2) : (str_starts_with($tel, '0') ? '+32' . substr($tel, 1) : $tel);
    if (preg_match('/^\+[1-9]\d{7,14}$/', $tel) !== 1) { http_response_code(422); return ['error' => 'Numéro de téléphone invalide : au format international (+32…, +48…).', 'code' => 'PANEL_AUTH_INPUT']; }
    [$code, $c] = tfbmPost('/panel/auth/login', ['phone' => $tel, 'pin' => $pin]);
    if ($code === 200 && ($j = tfbmJetons($c)) !== null) {
        if (($x = tfbmAutreMagasin($j, $b['shop'] ?? null)) !== null) { return $x; }
        return ['etape' => 'ok', 'jetons' => $j];
    }
    $ch = is_array($c) ? ($c['challenge'] ?? $c['data']['challenge'] ?? null) : null;
    if ($code >= 200 && $code < 300 && is_string($ch) && $ch !== '') {
        return ['etape' => 'sms', 'challenge' => $ch, 'texte' => 'Un code a été envoyé par SMS au ' . substr($tel, 0, 4) . '•••' . substr($tel, -2) . '.'];
    }
    // Pas de pause ajoutée ici : les limites d'essais sont celles de TF Buddy. `attente` : un code SMS est déjà parti
    // (PANEL_AUTH_RESEND_WAIT) ; le navigateur reprend le code en cours au lieu de redemander une connexion.
    // Un numéro refusé par TF Buddy (PANEL_AUTH_INPUT) se dit en 422, avec la phrase du format (A2).
    http_response_code($code === 0 ? 502 : ($code === 429 ? 429 : (tfbmCodeErreur($c) === 'PANEL_AUTH_INPUT' ? 422 : 401)));
    return ['error' => tfbmMotif($code, $c), 'code' => tfbmCodeErreur($c) ?: null, 'attente' => tfbmCodeErreur($c) === 'PANEL_AUTH_RESEND_WAIT'];
}

function wr_tfb_confirmer(): array
{
    $b = body();
    $ch = trim((string) ($b['challenge'] ?? ''));
    $sms = preg_replace('/\D/', '', (string) ($b['code'] ?? ''));
    if ($ch === '' || strlen($sms) < 4) { http_response_code(422); return ['error' => 'Le code reçu par SMS est attendu.']; }
    [$code, $c] = tfbmPost('/panel/auth/confirm', ['challenge' => $ch, 'code' => $sms]);
    if ($code >= 200 && $code < 300 && ($j = tfbmJetons($c)) !== null) {
        if (($x = tfbmAutreMagasin($j, $b['shop'] ?? null)) !== null) { return $x; }
        if (function_exists('journalAdd')) { journalAdd('dashboard', 'tfbuddy', null, 'Magasin ' . (int) ($b['shop'] ?? 0) . ' : connexion au panel TF Buddy depuis le dashboard'); }
        return ['ok' => true, 'jetons' => $j];
    }
    http_response_code($code === 0 ? 502 : ($code === 429 ? 429 : 401));
    return ['error' => tfbmMotif($code, $c), 'code' => tfbmCodeErreur($c) ?: null];
}

function wr_tfb_sms(): array
{
    $ch = trim((string) (body()['challenge'] ?? ''));
    if ($ch === '') { http_response_code(422); return ['error' => 'Le code SMS en cours est perdu : recommencez la connexion.']; }
    [$code, $c] = tfbmPost('/panel/auth/resend', ['challenge' => $ch]);
    if ($code >= 200 && $code < 300) { return ['ok' => true]; }
    http_response_code($code === 0 ? 502 : ($code === 429 ? 429 : 422));
    return ['error' => tfbmMotif($code, $c), 'code' => tfbmCodeErreur($c) ?: null];
}

function wr_tfb_renouveler(): array
{
    $r = trim((string) (body()['renouvellement'] ?? ''));
    if ($r === '') { http_response_code(422); return ['error' => 'La session TF Buddy a expiré : reconnectez-vous.']; }
    [$code, $c] = tfbmPost('/panel/auth/refresh', ['refresh_token' => $r]);
    if ($code >= 200 && $code < 300 && ($j = tfbmJetons($c)) !== null) {
        if ($j['renouvellement'] === null) { $j['renouvellement'] = $r; }
        return ['ok' => true, 'jetons' => $j];
    }
    http_response_code($code === 0 ? 502 : 401);
    return ['error' => tfbmMotif($code, $c), 'expire' => $code !== 0];
}

/**
 * POST /dashboard/tfb/pin — changer le PIN de la personne connectée (`/panel/auth/change-pin`, le jeton de renouvellement
 * et le PIN actuel, comme le panel). Les PIN ne font que passer : ni gardés, ni journalisés, ni rendus. TF Buddy invalide
 * les autres sessions de la personne et rend une nouvelle paire de jetons pour celle-ci.
 */
function wr_tfb_pin(): array
{
    $b = body();
    $r = trim((string) ($b['renouvellement'] ?? ''));
    $pin = static fn ($k) => is_string($b[$k] ?? null) ? $b[$k] : '';
    [$actuel, $nouveau, $conf] = [$pin('actuel'), $pin('nouveau'), $pin('confirmation')];
    if ($r === '') { http_response_code(401); return ['error' => 'La session TF Buddy a expiré : reconnectez-vous.', 'expire' => true]; }
    foreach ([$actuel, $nouveau, $conf] as $x) { if (preg_match('/^[0-9]{4}$/', $x) !== 1) { http_response_code(422); return ['error' => 'Un PIN a exactement 4 chiffres.']; } }
    if ($nouveau !== $conf) { http_response_code(422); return ['error' => 'La confirmation ne correspond pas au nouveau PIN.']; }
    if ($nouveau === $actuel) { http_response_code(422); return ['error' => 'Le nouveau PIN est celui d’aujourd’hui.']; }
    if (tfbmPinSimple($nouveau)) { http_response_code(422); return ['error' => 'PIN trop simple : ni quatre chiffres identiques, ni une suite (1234, 4321).']; }
    [$code, $c] = tfbmPost('/panel/auth/change-pin', ['refresh_token' => $r, 'current_pin' => $actuel, 'new_pin' => $nouveau, 'pin_confirm' => $conf]);
    if ($code >= 200 && $code < 300 && ($j = tfbmJetons($c)) !== null) {
        if ($j['renouvellement'] === null) { $j['renouvellement'] = $r; }
        return ['ok' => true, 'jetons' => $j, 'texte' => 'PIN changé. Vos autres sessions TF Buddy sont fermées ; celle-ci continue.'];
    }
    $e = tfbmCodeErreur($c);
    $lib = ['PANEL_PIN_CURRENT_INVALID' => 'Le PIN actuel est incorrect.', 'PANEL_PIN_INVALID' => 'TF Buddy refuse ce nouveau PIN (trop simple).',
        'PANEL_AUTH_LIMIT' => 'Trop d’essais : TF Buddy bloque le changement de PIN quelques minutes.'][$e] ?? null;
    // Sans réponse, le PIN a pu changer : « issue incertaine », jamais « injoignable » (05/12/2026, audit complet, part 9, B4).
    if ($code === 0) { http_response_code(504); return ['error' => 'TF Buddy n’a pas répondu : le PIN a peut-être changé. Essayez le nouveau à la prochaine connexion.', 'incertain' => true, 'expire' => false]; }
    http_response_code($code === 401 && $lib === null ? 401 : 422);
    return ['error' => $lib ?? tfbmMotif($code, $c), 'expire' => $code === 401 && $lib === null];
}
/** Quatre chiffres identiques ou une suite montante ou descendante. */
function tfbmPinSimple(string $p): bool
{
    if (count(array_unique(str_split($p))) === 1) { return true; }
    $d = array_map('intval', str_split($p));
    $mont = $desc = true;
    for ($i = 1; $i < 4; $i++) { $mont = $mont && $d[$i] === $d[$i - 1] + 1; $desc = $desc && $d[$i] === $d[$i - 1] - 1; }
    return $mont || $desc;
}

function wr_tfb_deconnexion(): array
{
    $r = trim((string) (body()['renouvellement'] ?? ''));
    if ($r !== '') { tfbmPost('/panel/auth/logout', ['refresh_token' => $r]); }
    return ['ok' => true];
}

/**
 * GET /dashboard/tfb/etat?shop= — le contrôle d'après connexion : le serveur reçoit-il le jeton du magasin (et par où), et
 * que répond TF Buddy avec lui sur une route du panel du magasin (la liste des bureaux) ? Ni le jeton ni ses données ne
 * sortent : le code HTTP et le code d'erreur de TF Buddy seulement.
 */
function ep_tfb_etat(): array
{
    $shop = (int) ($_GET['shop'] ?? 0);
    if ($shop <= 0) { http_response_code(400); return ['error' => 'Magasin manquant.']; }
    [$j, $par] = tfbmJetonRecu();
    $out = ['shop' => $shop, 'recu' => $j !== null, 'par' => $par, 'entete' => trim((string) ($_SERVER[TFBM_ENTETE] ?? '')) !== '',
        'cookie' => isset($_COOKIE['tfb_jeton_' . $shop]), 'expire' => $j !== null ? tfbmExpiration($j) : null, 'maintenant' => time()];
    if ($j !== null) {
        $r = tfbmAppel('GET', '/panel/shops/' . $shop . '/offices');
        $out['tfbuddy'] = $r === null ? null : ['code' => $r['code'], 'erreur' => $r['code'] >= 200 && $r['code'] < 300 ? null : (tfbmCodeErreur($r['corps']) ?: null)];
    }
    return $out;
}

function tfbmRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/tfb/')) { return null; }
    if ($method === 'GET' && $path === '/dashboard/tfb/etat') { return ep_tfb_etat(); }
    if ($method === 'POST') {
        switch ($path) {
            case '/dashboard/tfb/connexion': return wr_tfb_connexion();
            case '/dashboard/tfb/confirmer': return wr_tfb_confirmer();
            case '/dashboard/tfb/sms': return wr_tfb_sms();
            case '/dashboard/tfb/renouveler': return wr_tfb_renouveler();
            case '/dashboard/tfb/deconnexion': return wr_tfb_deconnexion();
            case '/dashboard/tfb/pin': return wr_tfb_pin();
        }
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
