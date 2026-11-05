<?php
declare(strict_types=1);

/**
 * Publicités Meta du CRM — le code nécessaire de Social & Ads RECOPIÉ ici (client, 5 nov. 2026 : « copier
 * depuis le module social l'intégralité du code nécessaire, et la clé à mettre en paramètre, pour que le
 * module de crm soit indépendant ») : appel Graph avec reprises (Meta::call), jetons de Page (pageTokens),
 * formulaire de prospects (socLeadformBody), image (socAdImageHash), vidéo (socAdVideo), créa
 * (socCreative), campagne → ad set → créa → pub (socAdCreate), statut et dépenses (socAdsSync).
 *
 * Clés : Paramètres → Intégrations → « Publicités Meta » — application (meta_ads_app_id), clé secrète
 * (meta_ads_app_secret, crm_keys), jeton de l'utilisateur système (meta_ads_system_token, crm_keys), Page
 * (meta_ads_page_id), compte publicitaire (meta_ads_act), DSA (bénéficiaire et payeur : ASIMA). « Reprendre
 * les clés de Social & Ads » les copie UNE fois depuis Social (mar_variable / mar_keys, clé maîtresse de
 * Social) ; ensuite le CRM ne lit plus rien chez lui.
 *
 * Tout est créé EN PAUSE chez Meta ; « Publier » active campagne, ensemble et pub. Tests : META_GRAPH_BASE.
 */

const MADS_VERSION_DEFAUT = 'v25.0';
const MADS_DSA_DEFAUT = 'ASIMA';
const MADS_CONFIDENTIALITE = 'https://franchise.atelierby.be/confidentialite/';

final class MadsErreur extends RuntimeException
{
    public function __construct(string $m, public int $metaCode = 0, public int $http = 0) { parent::__construct($m); }
}

function mads_config(): array
{
    $v = trim((string) setting('meta_ads_version')) ?: MADS_VERSION_DEFAUT;
    return [
        'appId' => preg_replace('/\D/', '', (string) setting('meta_ads_app_id')),
        'appSecret' => trim((string) setting('meta_ads_app_secret')),
        'token' => trim((string) setting('meta_ads_system_token')),
        'pageId' => preg_replace('/\D/', '', (string) (setting('meta_ads_page_id') ?: setting('meta_page_id'))),
        'act' => mads_act((string) setting('meta_ads_act')),
        'version' => preg_match('/^v\d+\.\d+$/', $v) ? $v : MADS_VERSION_DEFAUT,
        'dsaB' => trim((string) setting('meta_ads_dsa_beneficiaire')) ?: MADS_DSA_DEFAUT,
        'dsaP' => trim((string) setting('meta_ads_dsa_payeur')) ?: MADS_DSA_DEFAUT,
        'confidentialite' => trim((string) setting('meta_ads_confidentialite')) ?: MADS_CONFIDENTIALITE,
    ];
}

function mads_act(string $v): string
{
    $v = preg_replace('/[^0-9]/', '', str_replace('act_', '', trim($v)));
    return $v === '' ? '' : 'act_' . $v;
}

function mads_pret(): bool { $c = mads_config(); return $c['token'] !== '' && $c['act'] !== '' && $c['pageId'] !== ''; }

function mads_base(): string
{
    $f = getenv('META_GRAPH_BASE');   // serveur factice des essais locaux (sans version, comme meta_graph.php)
    return $f ? rtrim((string) $f, '/') . '/' : 'https://graph.facebook.com/' . mads_config()['version'] . '/';
}

/** Un appel Graph (recopié de Meta::call de Social) : tableaux en JSON, reprises sur les limites d'appels. */
function mads_call(string $method, string $path, array $params = [], ?string $token = null, ?string $base = null): array
{
    $url = str_starts_with($path, 'http') ? $path : ($base ?? mads_base()) . ltrim($path, '/');
    if (!str_contains($url, 'access_token=')) {
        $params['access_token'] = $token ?? mads_config()['token'];
        if ($params['access_token'] === '') unset($params['access_token']);
    }
    $fichier = false;
    foreach ($params as $k => $v) {
        if ($v instanceof CURLFile) { $fichier = true; continue; }
        if (is_array($v)) $params[$k] = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        elseif (is_bool($v)) $params[$k] = $v ? 'true' : 'false';
    }
    $delai = 1;
    for ($essai = 0; $essai < 5; $essai++) {
        [$code, $body] = mads_curl($method, $url, $params, $fichier);
        $err = is_array($body) ? ($body['error'] ?? null) : null;
        if ($code >= 200 && $code < 300 && $err === null) return is_array($body) ? $body : [];
        $ec = is_array($err) ? (int) ($err['code'] ?? 0) : 0;
        $msg = is_array($err) ? trim((string) ($err['error_user_msg'] ?? '') ?: (string) ($err['message'] ?? '')) : ('HTTP ' . $code);
        if ($code === 429 || in_array($ec, [4, 17, 32, 613, 80004], true)) {
            if ($essai < 3) { if (!getenv('META_GRAPH_BASE')) sleep($delai); $delai *= 2; continue; }
            throw new MadsErreur('limite d’appels Meta atteinte : ' . $msg, $ec, $code);
        }
        if ($code === 0) throw new MadsErreur('Meta injoignable : ' . $msg, 2, 0);
        if ($ec === 190) $msg .= ' → le jeton de l’utilisateur système est expiré ou révoqué : collez-en un nouveau (Paramètres → Intégrations → Publicités Meta).';
        if (preg_match('/en cours de d[ée]veloppement|in development mode/iu', $msg)) $msg .= ' → passer l’application Meta en mode Live (developers.facebook.com).';
        throw new MadsErreur($msg !== '' ? $msg : 'réponse illisible de Meta', $ec, $code);
    }
    throw new MadsErreur('limite d’appels Meta atteinte', 4, 429);
}

function mads_curl(string $method, string $url, array $params, bool $multipart = false): array
{
    $ch = curl_init();
    if ($method === 'GET' || $method === 'DELETE') {
        curl_setopt($ch, CURLOPT_URL, $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params));
        if ($method === 'DELETE') curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    } else {
        curl_setopt_array($ch, [CURLOPT_URL => $url, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $multipart ? $params : http_build_query($params)]);
    }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $multipart ? 300 : 60, CURLOPT_CONNECTTIMEOUT => 10]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $e = curl_error($ch);
    curl_close($ch);
    if ($raw === false) return [0, ['error' => ['message' => $e, 'code' => 2]]];
    return [$code, json_decode((string) $raw, true)];
}

/** Le jeton de la Page (me/accounts du jeton système), mémorisé le temps de la requête. */
function mads_page_token(string $pageId): string
{
    static $memo = null;
    if ($memo === null) {
        $memo = [];
        $path = 'me/accounts'; $params = ['fields' => 'id,name,access_token', 'limit' => 100];
        for ($p = 0; $p < 10; $p++) {
            $r = mads_call('GET', $path, $params);
            foreach ($r['data'] ?? [] as $pg) if (!empty($pg['id']) && !empty($pg['access_token'])) $memo[(string) $pg['id']] = ['token' => (string) $pg['access_token'], 'name' => (string) ($pg['name'] ?? '')];
            $next = $r['paging']['next'] ?? null;
            if (!is_string($next) || $next === '') break;
            $path = $next; $params = [];
        }
    }
    $t = $memo[$pageId]['token'] ?? null;
    if ($t === null) throw new MadsErreur('la Page ' . $pageId . ' n’est pas accessible à l’utilisateur système (Business Manager → Utilisateurs système → Ressources → Pages)', 190);
    return $t;
}

/* --------------------------------------------------------- les clés de Social & Ads, reprises UNE fois */

/** Lit les réglages Meta de Social & Ads (même base) : mar_variable / mar_keys (clé maîtresse de Social), sinon ses anciennes tables. */
function mads_social_lire(): array
{
    $noms = ['meta_app_id', 'meta_app_secret', 'meta_system_token', 'meta_version', 'meta_compte_reseau', 'meta_dsa'];
    $v = []; $source = '';
    $json = static function (string $s) { $d = json_decode($s, true); return $d === null && $s !== 'null' ? $s : $d; };
    $f = (string) (getenv('SOCIAL_KEYS_FILE') ?: (getenv('MAR_KEYS_FILE') ?: '/var/www/private/marketing/master.key'));
    $c = is_readable($f) ? trim((string) @file_get_contents($f)) : '';
    $k = strlen($c) === 64 && ctype_xdigit($c) ? hex2bin($c) : base64_decode($c, true);
    $k = is_string($k) && strlen($k) === 32 ? $k : null;
    $dechiffrer = static function (string $ch, string $nom) use ($k): ?string {
        if ($k === null || strlen($ch) < 4 || $ch[2] !== ':') return null;
        $raw = base64_decode(substr($ch, 3), true); $ad = 'mar_keys:social:' . $nom;
        if ($raw === false) return null;
        if (str_starts_with($ch, 'x1:') && strlen($raw) > 24 && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt')) {
            $p = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, 24), $ad, substr($raw, 0, 24), $k);
            return $p === false ? null : $p;
        }
        if (str_starts_with($ch, 'g1:') && strlen($raw) > 28) {
            $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $ad);
            return $p === false ? null : $p;
        }
        return null;
    };
    $in = "'" . implode("','", $noms) . "'";
    try {
        foreach (db()->query("SELECT name, value FROM mar_variable WHERE module = 'social' AND name IN ($in)") as $r) { $v[(string) $r['name']] = $json((string) $r['value']); $source = 'mar_variable'; }
    } catch (Throwable $e) { /* table absente */ }
    $illisibles = [];
    try {
        foreach (db()->query("SELECT name, ciphertext FROM mar_keys WHERE module = 'social' AND name IN ($in)") as $r) {
            $p = $dechiffrer((string) $r['ciphertext'], (string) $r['name']);
            if ($p === null) { $illisibles[] = (string) $r['name']; continue; }
            $v[(string) $r['name']] = $json($p); $source = 'mar_keys';
        }
    } catch (Throwable $e) { /* table absente */ }
    foreach (['mar_sa_parametre', 'social_parametre'] as $t) {
        try {
            foreach (db()->query("SELECT cle, valeur FROM $t WHERE cle IN ($in)") as $r) {
                if (!array_key_exists((string) $r['cle'], $v) || $v[(string) $r['cle']] === '' || $v[(string) $r['cle']] === null) { $v[(string) $r['cle']] = $json((string) $r['valeur']); $source = $source ?: $t; }
            }
        } catch (Throwable $e) { /* table absente */ }
    }
    // Le compte publicitaire et la Page « marque » (ligne marque de ses boutiques)
    try {
        $d = json_decode((string) db()->query("SELECT data FROM mar_sa_boutique WHERE shop_id = 'marque'")->fetchColumn(), true);
        if (is_array($d)) {
            if (empty($v['meta_compte_reseau']) && !empty($d['ids']['ad_account_id'])) $v['meta_compte_reseau'] = (string) $d['ids']['ad_account_id'];
            if (!empty($d['ids']['page_id'])) $v['page_id'] = (string) $d['ids']['page_id'];
        }
    } catch (Throwable $e) { /* table absente */ }
    return ['valeurs' => $v, 'source' => $source, 'illisibles' => $illisibles, 'cleSocial' => $k !== null];
}

/** POST /meta-ads/reprendre-social — copie application, clé, jeton système, compte et Page de Social & Ads dans le CRM. */
function mads_reprendre_social(): array
{
    $s = mads_social_lire(); $v = $s['valeurs'];
    $app = preg_replace('/\D/', '', (string) ($v['meta_app_id'] ?? ''));
    $sec = trim((string) ($v['meta_app_secret'] ?? '')); $tok = trim((string) ($v['meta_system_token'] ?? ''));
    if ($app === '' || $sec === '' || $tok === '') {
        $manque = array_keys(array_filter(['application' => $app, 'clé secrète' => $sec, 'jeton de l’utilisateur système' => $tok], static fn ($x) => $x === ''));
        return ['error' => 'incomplet', 'message' => 'Social & Ads : ' . implode(', ', $manque) . ' introuvable(s)'
            . ($s['illisibles'] ? ' — clés chiffrées illisibles (clé maîtresse de Social non lisible par le CRM)' : '') . '.', 'code' => 409];
    }
    setting_put('meta_ads_app_id', $app);
    setting_put('meta_ads_app_secret', $sec);
    setting_put('meta_ads_system_token', $tok);
    if (!empty($v['meta_compte_reseau']) && trim((string) setting('meta_ads_act')) === '') setting_put('meta_ads_act', mads_act((string) $v['meta_compte_reseau']));
    if (!empty($v['page_id']) && trim((string) setting('meta_ads_page_id')) === '') setting_put('meta_ads_page_id', preg_replace('/\D/', '', (string) $v['page_id']));
    if (!empty($v['meta_version']) && preg_match('/^v\d+\.\d+$/', (string) $v['meta_version'])) setting_put('meta_ads_version', (string) $v['meta_version']);
    setting_put('meta_ads_repris_social', date('Y-m-d H:i:s'));
    if (function_exists('audit_log')) { try { audit_log('meta_ads_reprise', 'social', 'Clés Meta reprises de Social & Ads'); } catch (Throwable $e) {} }
    return ['ok' => true, 'source' => $s['source']] + mads_etat(true);
}

/* ---------------------------------------------------------------------- état, comptes, Pages */

/** L'état de la connexion : jeton (validité, permissions, expiration), comptes publicitaires, Pages. */
function mads_etat(bool $verifier = false): array
{
    $c = mads_config();
    $out = ['appId' => $c['appId'], 'appSecretSet' => $c['appSecret'] !== '', 'tokenSet' => $c['token'] !== '', 'pageId' => $c['pageId'], 'act' => $c['act'],
        'version' => $c['version'], 'dsaBeneficiaire' => $c['dsaB'], 'dsaPayeur' => $c['dsaP'], 'confidentialite' => $c['confidentialite'],
        'reprisSocial' => (string) setting('meta_ads_repris_social'), 'pret' => mads_pret()];
    if (!$verifier || $c['token'] === '') return $out;
    try {
        if ($c['appId'] !== '' && $c['appSecret'] !== '') {
            $d = mads_call('GET', 'debug_token', ['input_token' => $c['token']], $c['appId'] . '|' . $c['appSecret'])['data'] ?? [];
            $out['jeton'] = ['valide' => !empty($d['is_valid']), 'type' => (string) ($d['type'] ?? ''), 'expire' => (int) ($d['expires_at'] ?? 0),
                'permissions' => array_values((array) ($d['scopes'] ?? [])), 'appOk' => (string) ($d['app_id'] ?? '') === $c['appId']];
            $manque = array_values(array_diff(['ads_management', 'leads_retrieval', 'pages_manage_ads', 'pages_read_engagement'], $out['jeton']['permissions']));
            $out['jeton']['manque'] = $manque;
        }
        $out['comptes'] = array_map(static fn ($a) => ['id' => (string) $a['id'], 'nom' => (string) ($a['name'] ?? ''), 'statut' => (int) ($a['account_status'] ?? 0), 'devise' => (string) ($a['currency'] ?? '')],
            (array) (mads_call('GET', 'me/adaccounts', ['fields' => 'id,name,account_status,currency', 'limit' => 50])['data'] ?? []));
        $out['pages'] = array_map(static fn ($p) => ['id' => (string) $p['id'], 'nom' => (string) ($p['name'] ?? '')],
            (array) (mads_call('GET', 'me/accounts', ['fields' => 'id,name', 'limit' => 100])['data'] ?? []));
    } catch (MadsErreur $e) { $out['erreur'] = $e->getMessage(); }
    return $out;
}

/** PUT /meta-ads/reglages — clés vides = gardées (secrets), Page, compte, DSA. */
function mads_reglages(array $b): array
{
    if (isset($b['appId'])) setting_put('meta_ads_app_id', preg_replace('/\D/', '', (string) $b['appId']));
    if (isset($b['appSecret']) && trim((string) $b['appSecret']) !== '') setting_put('meta_ads_app_secret', trim((string) $b['appSecret']));
    if (isset($b['token']) && trim((string) $b['token']) !== '') setting_put('meta_ads_system_token', trim((string) $b['token']));
    if (isset($b['pageId'])) setting_put('meta_ads_page_id', preg_replace('/\D/', '', (string) $b['pageId']));
    if (isset($b['act'])) setting_put('meta_ads_act', mads_act((string) $b['act']));
    foreach (['dsaBeneficiaire' => 'meta_ads_dsa_beneficiaire', 'dsaPayeur' => 'meta_ads_dsa_payeur', 'confidentialite' => 'meta_ads_confidentialite'] as $k => $s)
        if (isset($b[$k])) setting_put($s, mb_substr(trim((string) $b[$k]), 0, 250));
    return ['ok' => true] + mads_etat(!empty($b['verifier']));
}

/* ------------------------------------------------------------------------------------ médias */

/** Une image (octets) envoyée au compte publicitaire → son hash. */
function mads_image_hash(string $octets): string
{
    $r = mads_call('POST', mads_config()['act'] . '/adimages', ['bytes' => base64_encode($octets)]);
    foreach ((array) ($r['images'] ?? []) as $img) { $h = (string) ($img['hash'] ?? ''); if ($h !== '') return $h; }
    throw new MadsErreur('Meta n’a pas accepté l’image', 100);
}

/** Une vidéo (un lien public, ou un fichier du serveur) envoyée au compte publicitaire → son id. Traitement non attendu ici. */
function mads_video(string $lien, ?string $chemin = null, string $nom = 'video'): string
{
    $act = mads_config()['act'];
    if ($chemin !== null) {
        $f = getenv('META_GRAPH_BASE');
        $base = $f ? rtrim((string) $f, '/') . '/' : 'https://graph-video.facebook.com/' . mads_config()['version'] . '/';
        $r = mads_call('POST', $act . '/advideos', ['source' => new CURLFile($chemin, 'video/mp4', $nom), 'name' => $nom], null, $base);
    } else {
        $r = mads_call('POST', $act . '/advideos', ['file_url' => $lien, 'name' => $nom]);
    }
    $vid = (string) ($r['id'] ?? '');
    if ($vid === '') throw new MadsErreur('Meta n’a pas accepté la vidéo', 100);
    return $vid;
}

/** L'état de traitement d'une vidéo : ready · processing · error. */
function mads_video_etat(string $vid): string
{
    $st = mads_call('GET', $vid, ['fields' => 'status']);
    return (string) ($st['status']['video_status'] ?? 'ready');
}

/** La vignette d'une vidéo (pour la créa). */
function mads_video_vignette(string $vid): string
{
    $th = mads_call('GET', $vid . '/thumbnails', []);
    $uri = '';
    foreach ((array) ($th['data'] ?? []) as $t) if (!empty($t['is_preferred']) || $uri === '') $uri = (string) ($t['uri'] ?? '');
    return $uri;
}

/** GET /meta-ads/publications — les 25 dernières publications de la Page (pour en reprendre le média). */
function mads_publications(): array
{
    $c = mads_config();
    if ($c['pageId'] === '') return ['error' => 'page', 'message' => 'Page Facebook non renseignée (Paramètres → Intégrations → Publicités Meta).', 'code' => 400];
    try {
        $r = mads_call('GET', $c['pageId'] . '/published_posts', ['fields' => 'id,message,created_time,permalink_url,full_picture,attachments{media_type,target,media,url}', 'limit' => 25], mads_page_token($c['pageId']));
    } catch (MadsErreur $e) { return ['error' => 'meta', 'message' => $e->getMessage(), 'code' => 502]; }
    $out = [];
    foreach ((array) ($r['data'] ?? []) as $p) {
        $a = (array) ($p['attachments']['data'][0] ?? []);
        $type = strtolower((string) ($a['media_type'] ?? ''));
        $out[] = ['id' => (string) $p['id'], 'texte' => mb_substr((string) ($p['message'] ?? ''), 0, 400), 'le' => (string) ($p['created_time'] ?? ''),
            'lien' => (string) ($p['permalink_url'] ?? ''), 'image' => (string) ($p['full_picture'] ?? ''),
            'type' => str_contains($type, 'video') ? 'video' : ($p['full_picture'] ?? '' ? 'photo' : 'texte'),
            'videoId' => str_contains($type, 'video') ? (string) ($a['target']['id'] ?? '') : ''];
    }
    return ['publications' => $out];
}

/* ---------------------------------------------------------------- formulaire, campagne, publier */

/** Le corps Meta d'un formulaire de prospects (recopié de socLeadformBody). */
function mads_formulaire_corps(array $f): array
{
    $cle = static fn (string $v, string $repli) => trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $v) ?: $v)), '_') ?: $repli;
    $questions = [];
    foreach ((array) ($f['questions'] ?? []) as $i => $q) {
        if (($q['type'] ?? '') === 'CUSTOM') {
            $x = ['type' => 'CUSTOM', 'key' => mb_substr($cle((string) ($q['key'] ?? $q['label'] ?? ''), 'question_' . ($i + 1)), 0, 40), 'label' => trim((string) ($q['label'] ?? ''))];
            $vues = [];
            foreach ((array) ($q['options'] ?? []) as $k => $o) {
                $val = trim((string) (is_array($o) ? ($o['value'] ?? '') : $o));
                if ($val === '') continue;
                $ok = mb_substr($cle($val, 'option_' . ($k + 1)), 0, 40);
                while (isset($vues[$ok])) $ok .= '_' . ($k + 1);
                $vues[$ok] = true;
                $x['options'][] = ['key' => $ok, 'value' => $val];
            }
            $questions[] = $x;
        } elseif (!empty($q['type'])) {
            $questions[] = ['type' => (string) $q['type']];
        }
    }
    $b = ['name' => mb_substr((string) $f['name'], 0, 190), 'locale' => strtoupper((string) ($f['locale'] ?? 'fr_FR')), 'questions' => $questions,
        'privacy_policy' => ['url' => (string) $f['confidentialite'], 'link_text' => (string) ($f['lienConfidentialite'] ?? 'Politique de confidentialité')],
        'is_optimized_for_quality' => false];
    if (!empty($f['merci']['title'])) {
        $b['thank_you_page'] = array_filter(['title' => (string) $f['merci']['title'], 'body' => (string) ($f['merci']['body'] ?? ''), 'button_type' => 'VIEW_WEBSITE',
            'button_text' => (string) ($f['merci']['button_text'] ?? ''), 'website_url' => (string) ($f['merci']['website_url'] ?? 'https://franchise.atelierby.be')], static fn ($v) => $v !== '');
    }
    return $b;
}

function mads_iso(string $jour, string $heure): string
{
    return (new DateTimeImmutable($jour . ' ' . $heure, new DateTimeZone('Europe/Brussels')))->format('Y-m-d\TH:i:sO');
}

/** Le code Meta de la langue de ciblage (adlocale), mémorisé. */
function mads_locale(string $lang): ?int
{
    $memo = json_decode((string) setting('meta_ads_locales'), true) ?: [];
    if (!array_key_exists($lang, $memo)) {
        $q = $lang === 'nl' ? 'Dutch' : 'French';
        try {
            $hit = null;
            foreach ((array) (mads_call('GET', 'search', ['type' => 'adlocale', 'q' => $q])['data'] ?? []) as $l) if (stripos((string) $l['name'], $q) === 0) { $hit = (int) $l['key']; break; }
            $memo[$lang] = $hit;
            setting_put('meta_ads_locales', json_encode($memo));
        } catch (MadsErreur $e) { return null; }
    }
    return isset($memo[$lang]) ? (int) $memo[$lang] : null;
}

/**
 * Crée chez Meta, EN PAUSE : le formulaire (sur la Page), la campagne (prospects), l'ensemble (cercle autour
 * du lieu, langue, âge, budget, dates, DSA), la créa (image, vidéo ou média d'une publication + bouton du
 * formulaire) et la pub. Rend les ids ; au moindre échec, la campagne vide est retirée chez Meta.
 * $w : nom, lang, lat, lng, rayon, ageMin, ageMax, budgetJour, debut, fin, message, titre, description,
 *      media {type: image|video|post, octets?, videoId?, imageUrl?}, formulaire {questions, merci…}
 */
function mads_creer(array $w): array
{
    $c = mads_config();
    if (!mads_pret()) throw new MadsErreur('Publicités Meta non connectées : jeton, compte publicitaire et Page à renseigner (Paramètres → Intégrations → Publicités Meta).', 100);
    $ids = ['formId' => '', 'campaignId' => '', 'adsetId' => '', 'creativeId' => '', 'adId' => ''];
    $L = $w['lang'] === 'nl' ? 'nl' : 'fr';
    $pageToken = mads_page_token($c['pageId']);
    // 1. formulaire
    $f = mads_call('POST', $c['pageId'] . '/leadgen_forms', mads_formulaire_corps($w['formulaire'] + ['name' => $w['nom'] . ' · formulaire', 'locale' => $L === 'nl' ? 'nl_NL' : 'fr_FR', 'confidentialite' => $c['confidentialite'],
        'lienConfidentialite' => $L === 'nl' ? 'Privacybeleid' : 'Politique de confidentialité']), $pageToken);
    $ids['formId'] = (string) ($f['id'] ?? '');
    if ($ids['formId'] === '') throw new MadsErreur('Meta n’a pas créé le formulaire', 100);
    try {
        // 2. campagne
        $camp = mads_call('POST', $c['act'] . '/campaigns', ['name' => (string) $w['nom'], 'objective' => 'OUTCOME_LEADS', 'status' => 'PAUSED',
            'special_ad_categories' => [], 'buying_type' => 'AUCTION', 'is_adset_budget_sharing_enabled' => false]);
        $ids['campaignId'] = (string) ($camp['id'] ?? '');
        // 3. ensemble de publicités
        $targeting = ['geo_locations' => ['custom_locations' => [['latitude' => (float) $w['lat'], 'longitude' => (float) $w['lng'], 'radius' => (float) $w['rayon'], 'distance_unit' => 'kilometer']]],
            'age_min' => (int) $w['ageMin'], 'age_max' => (int) $w['ageMax'], 'publisher_platforms' => ['facebook', 'instagram'],
            'targeting_automation' => ['advantage_audience' => 0]];
        if (!empty($w['ciblerLangue']) && ($loc = mads_locale($L)) !== null) $targeting['locales'] = [$loc];
        $as = mads_call('POST', $c['act'] . '/adsets', ['name' => $w['nom'] . ' · ' . strtoupper($L), 'campaign_id' => $ids['campaignId'], 'status' => 'PAUSED',
            'billing_event' => 'IMPRESSIONS', 'optimization_goal' => 'LEAD_GENERATION', 'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP',
            'daily_budget' => (int) round(((float) $w['budgetJour']) * 100), 'start_time' => mads_iso((string) $w['debut'], '07:00'), 'end_time' => mads_iso((string) $w['fin'], '22:00'),
            'dsa_beneficiary' => $c['dsaB'], 'dsa_payor' => $c['dsaP'], 'promoted_object' => ['page_id' => $c['pageId']], 'targeting' => $targeting]);
        $ids['adsetId'] = (string) ($as['id'] ?? '');
        // 4. créa
        $cta = ['type' => 'SIGN_UP', 'value' => ['lead_gen_form_id' => $ids['formId']]];
        $m = (array) $w['media'];
        $spec = ['page_id' => $c['pageId']];
        $vid = (string) ($m['videoId'] ?? '');
        if ($vid !== '') {
            $vd = ['video_id' => $vid, 'message' => (string) $w['message'], 'title' => (string) $w['titre'], 'link_description' => (string) ($w['description'] ?? ''), 'call_to_action' => $cta];
            if (!empty($m['octets'])) $vd['image_hash'] = mads_image_hash((string) $m['octets']);
            elseif (!empty($m['imageUrl'])) $vd['image_url'] = (string) $m['imageUrl'];
            else { $u = mads_video_vignette($vid); if ($u === '') throw new MadsErreur('vignette de la vidéo indisponible : Meta la traite encore, réessayez dans quelques minutes', 2); $vd['image_url'] = $u; }
            $spec['video_data'] = array_filter($vd, static fn ($x) => $x !== '');
        } else {
            $link = ['link' => 'https://franchise.atelierby.be/', 'message' => (string) $w['message'], 'name' => (string) $w['titre'], 'description' => (string) ($w['description'] ?? ''), 'call_to_action' => $cta];
            if (!empty($m['octets'])) $link['image_hash'] = mads_image_hash((string) $m['octets']);
            elseif (!empty($m['imageUrl'])) $link['picture'] = (string) $m['imageUrl'];
            $spec['link_data'] = array_filter($link, static fn ($x) => $x !== '');
        }
        $cr = mads_call('POST', $c['act'] . '/adcreatives', ['name' => 'Créa · ' . $w['nom'], 'object_story_spec' => $spec]);
        $ids['creativeId'] = (string) ($cr['id'] ?? '');
        // 5. pub
        $ad = mads_call('POST', $c['act'] . '/ads', ['name' => (string) $w['nom'], 'adset_id' => $ids['adsetId'], 'creative' => ['creative_id' => $ids['creativeId']], 'status' => 'PAUSED']);
        $ids['adId'] = (string) ($ad['id'] ?? '');
    } catch (MadsErreur $e) {
        if ($ids['campaignId'] !== '') { try { mads_call('DELETE', $ids['campaignId']); } catch (MadsErreur $x) { /* vide et en pause : sans effet */ } }
        try { mads_call('POST', $ids['formId'], ['status' => 'ARCHIVED'], $pageToken); } catch (MadsErreur $x) { /* le formulaire reste, inutilisé */ }
        throw $e;
    }
    return $ids;
}

/** Active (ACTIVE) ou met en pause (PAUSED) campagne, ensemble et pub. */
function mads_statut(array $ids, string $statut): void
{
    foreach (['campaignId', 'adsetId', 'adId'] as $k) if (!empty($ids[$k])) mads_call('POST', (string) $ids[$k], ['status' => $statut]);
}

/** Statut effectif de la pub, motifs de refus, dépenses et prospects (insights de la campagne, depuis le début). */
function mads_lire(array $ids): array
{
    $out = ['statut' => '', 'motifs' => [], 'depense' => 0.0, 'impressions' => 0, 'clics' => 0, 'prospects' => 0, 'parJour' => []];
    if (!empty($ids['adId'])) {
        $r = mads_call('GET', (string) $ids['adId'], ['fields' => 'effective_status,ad_review_feedback']);
        $out['statut'] = (string) ($r['effective_status'] ?? '');
        foreach ((array) ($r['ad_review_feedback']['global'] ?? []) as $k => $v) $out['motifs'][] = is_string($v) ? $v : (string) $k;
    }
    if (!empty($ids['campaignId'])) {
        $i = mads_call('GET', (string) $ids['campaignId'] . '/insights', ['fields' => 'spend,impressions,clicks,actions', 'date_preset' => 'maximum', 'time_increment' => 1, 'limit' => 120]);
        foreach ((array) ($i['data'] ?? []) as $row) {
            $leads = 0;
            foreach ((array) ($row['actions'] ?? []) as $a) if (in_array((string) ($a['action_type'] ?? ''), ['lead', 'onsite_conversion.lead_grouped'], true)) $leads = max($leads, (int) $a['value']);
            $j = (string) ($row['date_start'] ?? '');
            $out['parJour'][] = ['jour' => $j, 'depense' => round((float) ($row['spend'] ?? 0), 2), 'impressions' => (int) ($row['impressions'] ?? 0), 'clics' => (int) ($row['clicks'] ?? 0), 'prospects' => $leads];
            $out['depense'] += (float) ($row['spend'] ?? 0); $out['impressions'] += (int) ($row['impressions'] ?? 0); $out['clics'] += (int) ($row['clicks'] ?? 0); $out['prospects'] += $leads;
        }
        $out['depense'] = round($out['depense'], 2);
    }
    return $out;
}

/** Les statuts de Meta en mots du CRM. */
function mads_statut_ecran(string $eff): string
{
    return match ($eff) {
        'ACTIVE' => 'Active', 'PAUSED', 'CAMPAIGN_PAUSED', 'ADSET_PAUSED' => 'En pause', 'PENDING_REVIEW', 'IN_PROCESS', 'PREAPPROVED' => 'En revue',
        'DISAPPROVED', 'WITH_ISSUES' => 'Refusée', 'ARCHIVED', 'DELETED' => 'Arrêtée', default => $eff === '' ? '' : $eff,
    };
}
