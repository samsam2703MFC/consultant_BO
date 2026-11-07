<?php
declare(strict_types=1);

/**
 * Publicités Meta du CRM — le code nécessaire de Social & Ads RECOPIÉ ici (client, 5 nov. 2026 : « copier
 * depuis le module social l'intégralité du code nécessaire, et la clé à mettre en paramètre, pour que le
 * module de crm soit indépendant ») : appel Graph avec reprises (Meta::call), jetons de Page (pageTokens),
 * formulaire de prospects (socLeadformBody), image (socAdImageHash), vidéo (socAdVideo), créa
 * (socCreative), campagne → ad set → créa → pub (socAdCreate), statut et dépenses (socAdsSync).
 *
 * Application : la connexion Meta COMMUNE de l'ERP (lignes meta_app_id, meta_app_secret, meta_system_token
 * d'erp_cles) — celle de Social & Ads (client, 7 nov. 2026 : « mets aussi les Publicités Meta sur l'application de
 * Social ») ; les anciennes clés propres (meta_ads_app_id, meta_ads_app_secret, meta_ads_system_token) sont mises de
 * côté une fois dans meta_ads_avant_2026_11 (mads_commune_2026_11). Réglages propres : Page (meta_ads_page_id),
 * compte publicitaire (meta_ads_act), DSA (bénéficiaire et payeur : ASIMA), page de confidentialité. Le CRM ne lit rien chez Social (l'ancien « Reprendre les clés de Social & Ads »,
 * qui déchiffrait ses tables avec sa clé maîtresse, est retiré le 7 nov. 2026).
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
    mads_commune_2026_11();
    $v = trim((string) setting('meta_ads_version')) ?: MADS_VERSION_DEFAUT;
    return [
        // Une seule application Meta pour l'ERP : la connexion commune (celle de Social).
        'appId' => preg_replace('/\D/', '', (string) setting('meta_app_id')),
        'appSecret' => trim((string) setting('meta_app_secret')),
        'token' => trim((string) setting('meta_system_token')),
        'pageId' => preg_replace('/\D/', '', (string) (setting('meta_ads_page_id') ?: setting('meta_page_id'))),
        'act' => mads_act((string) setting('meta_ads_act')),
        'version' => preg_match('/^v\d+\.\d+$/', $v) ? $v : MADS_VERSION_DEFAUT,
        'dsaB' => trim((string) setting('meta_ads_dsa_beneficiaire')) ?: MADS_DSA_DEFAUT,
        'dsaP' => trim((string) setting('meta_ads_dsa_payeur')) ?: MADS_DSA_DEFAUT,
        'confidentialite' => trim((string) setting('meta_ads_confidentialite')) ?: MADS_CONFIDENTIALITE,
    ];
}

/**
 * Une fois (drapeau meta_ads_commune_2026_11) : les clés propres des Publicités Meta (application, clé secrète,
 * jeton) sont gardées ensemble dans meta_ads_avant_2026_11 (erp_cles, secret, JSON) puis retirées — les
 * publicités passent sur l'application commune. Rien n'est perdu ; rien n'est lu chez Social.
 */
function mads_commune_2026_11(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    if (setting('meta_ads_commune_2026_11') !== null) return;
    $avant = ['appId' => preg_replace('/\D/', '', (string) setting('meta_ads_app_id')),
        'appSecret' => trim((string) setting('meta_ads_app_secret')), 'token' => trim((string) setting('meta_ads_system_token'))];
    try {
        if (implode('', $avant) !== '') {
            setting_put('meta_ads_avant_2026_11', (string) json_encode($avant + ['le' => date('Y-m-d H:i:s')], JSON_UNESCAPED_SLASHES));
            if (trim((string) setting('meta_ads_avant_2026_11')) === '') return;   // pas relue : rien n'est retiré
            foreach (['meta_ads_app_id', 'meta_ads_app_secret', 'meta_ads_system_token'] as $k) setting_put($k, '');
            try { db()->prepare("DELETE FROM crm_settings WHERE skey IN ('meta_ads_app_id','meta_ads_app_secret','meta_ads_system_token')")->execute(); } catch (Throwable $e) { }
        }
        setting_put('meta_ads_commune_2026_11', (string) json_encode(['le' => date('Y-m-d H:i:s'), 'avant' => $avant['appId'], 'gardees' => implode('', $avant) !== '']));
    } catch (Throwable $e) { error_log('meta ads commune : ' . $e->getMessage()); }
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
        if ($ec === 190) $msg .= ' → le jeton de l’utilisateur système est expiré ou révoqué : c’est celui de l’application commune (Social & Ads) : collez-en un nouveau dans Social, ou dans Paramètres → Connexions → Meta › Formulaires de prospects.';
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

/* ---------------------------------------------------------------------- état, comptes, Pages */

/** L'état de la connexion : jeton (validité, permissions, expiration), comptes publicitaires, Pages. */
function mads_etat(bool $verifier = false): array
{
    $c = mads_config();
    $l = cles_ligne(db(), 'meta_app_id');
    $out = ['appId' => $c['appId'], 'appSource' => $l ? (string) ($l['maj_par'] ?? '') : '', 'appSecretSet' => $c['appSecret'] !== '', 'tokenSet' => $c['token'] !== '', 'pageId' => $c['pageId'], 'act' => $c['act'],
        'version' => $c['version'], 'dsaBeneficiaire' => $c['dsaB'], 'dsaPayeur' => $c['dsaP'], 'confidentialite' => $c['confidentialite'],
        'pret' => mads_pret()];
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

/** PUT /meta-ads/reglages — Page, compte, DSA. L'application est la connexion commune (bloc Meta › Formulaires). */
function mads_reglages(array $b): array
{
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
    if ($c['pageId'] === '') return ['error' => 'page', 'message' => 'Page Facebook non renseignée (Paramètres → Connexions → Meta › Publicités).', 'code' => 400];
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
    if (!mads_pret()) throw new MadsErreur('Publicités Meta non connectées : jeton de l’application commune (Meta › Formulaires de prospects), compte publicitaire et Page (Meta › Publicités) à renseigner.', 100);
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
