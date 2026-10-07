<?php
/**
 * Meta (Facebook / Instagram) — le strict nécessaire de la Graph API pour les
 * formulaires de prospects (« Lead Ads »).
 *
 * COPIE IDENTIQUE dans deux applications déployées séparément :
 *   app/crm/api/lib/meta_graph.php      (réglages, connexion, rattrapage)
 *   app/franchise/api/meta_graph.php    (webhook : création du candidat)
 * `tools/check-traduction.sh` échoue si elles divergent.
 *
 * Aucune dépendance au reste de l'application : ni base, ni réglages.
 */

const META_GRAPH_VERSION = 'v25.0';

/** Racine de la Graph API (META_GRAPH_BASE = serveur factice pour les tests locaux). */
function meta_graph_base(): string
{
    $b = getenv('META_GRAPH_BASE');
    return $b ? rtrim((string) $b, '/') : 'https://graph.facebook.com/' . META_GRAPH_VERSION;
}

/**
 * Appel Graph. `$path` relatif (« 123/leads ») ou URL complète de pagination
 * (`paging.next`, qui porte déjà le jeton).
 *
 * @return array{ok: bool, code: int, data: array, error: ?string}
 */
function meta_graph(string $method, string $path, array $params = [], ?string $token = null, int $timeout = 20): array
{
    if (!function_exists('curl_init')) return ['ok' => false, 'code' => 0, 'data' => [], 'error' => 'Extension cURL absente du serveur.'];
    if ($token !== null && $token !== '') $params['access_token'] = $token;
    $url = preg_match('#^https?://#', $path) ? $path : meta_graph_base() . '/' . ltrim($path, '/');
    $ch = curl_init();
    if ($method === 'GET') {
        if ($params) $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($params);
        curl_setopt($ch, CURLOPT_URL, $url);
    } else {
        curl_setopt_array($ch, [CURLOPT_URL => $url, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($params)]);
        if ($method === 'DELETE') curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 8]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($raw === false) return ['ok' => false, 'code' => 0, 'data' => [], 'error' => 'Meta injoignable : ' . $cerr];
    $d = json_decode((string) $raw, true);
    if (!is_array($d)) $d = [];
    if ($code >= 400 || isset($d['error'])) return ['ok' => false, 'code' => $code, 'data' => $d, 'error' => meta_error_text($d)];
    return ['ok' => true, 'code' => $code, 'data' => $d, 'error' => null];
}

/** Une erreur Meta en clair, avec la cause la plus probable et le remède. */
function meta_error_text(array $d): string
{
    $e = is_array($d['error'] ?? null) ? $d['error'] : [];
    $msg = (string) ($e['message'] ?? 'réponse inattendue');
    $code = (int) ($e['code'] ?? 0);
    $aide = '';
    if ($code === 190) $aide = "jeton invalide ou expiré — utilisez le jeton d'un utilisateur système du Business Manager, qui n'expire pas";
    elseif (in_array($code, [10, 200, 283, 3], true)) $aide = "permission manquante — le jeton doit porter leads_retrieval, pages_manage_metadata, pages_manage_ads, pages_show_list, pages_read_engagement et ads_management, être demandé par une personne qui peut faire de la publicité sur la Page, et l'application doit avoir l'accès aux prospects (Business Manager → Page → Accès aux prospects)";
    elseif ($code === 100) $aide = "identifiant ou champ refusé — vérifiez l'ID de la Page et celui de l'application";
    elseif (in_array($code, [4, 17, 32, 613], true)) $aide = 'limite d’appels Meta atteinte — réessayez plus tard';
    return "Meta ($code) : $msg" . ($aide !== '' ? " — $aide." : '');
}

/** Signature d'un webhook (en-tête X-Hub-Signature-256) : HMAC-SHA256 du corps BRUT avec le secret de l'application. */
function meta_signature_ok(string $raw, string $header, string $secret): bool
{
    if ($secret === '' || strncmp($header, 'sha256=', 7) !== 0) return false;
    return hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $header);
}

/**
 * `field_data` d'un lead → [clé normalisée => valeur] et la liste
 * [clé, valeur] dans l'ordre du formulaire (rien ne se perd : ce qui n'a pas
 * de champ dans le CRM part en note).
 *
 * @return array{0: array<string,string>, 1: list<array{0:string,1:string}>}
 */
function meta_lead_fields(array $fieldData): array
{
    $flat = []; $qa = [];
    foreach ($fieldData as $f) {
        if (!is_array($f)) continue;
        $k = mb_strtolower(trim((string) ($f['name'] ?? '')));
        if ($k === '') continue;
        $v = trim(implode(', ', array_map('strval', (array) ($f['values'] ?? []))));
        $flat[$k] = $v;
        $qa[] = [$k, $v];
    }
    return [$flat, $qa];
}

/** Première valeur non vide parmi des clés possibles. */
function meta_pick(array $flat, array $keys): string
{
    foreach ($keys as $k) if (isset($flat[$k]) && trim($flat[$k]) !== '') return trim($flat[$k]);
    return '';
}

/** Locale d'un formulaire Meta (nl_BE, en_GB, fr_FR…) → langue du CRM. */
function meta_lang(?string $locale): string
{
    $l = strtolower(substr((string) $locale, 0, 2));
    return in_array($l, ['nl', 'en'], true) ? $l : 'fr';
}

/** Libellé lisible d'une clé de question (« quel_emplacement_? » → « Quel emplacement ? »). */
function meta_question_label(string $key): string
{
    // Les champs standard de Meta ont un nom anglais : on les dit en français.
    $std = ['city' => 'Ville', 'zip' => 'Code postal', 'zip_code' => 'Code postal', 'post_code' => 'Code postal', 'postal_code' => 'Code postal',
        'street_address' => 'Adresse', 'state' => 'Région', 'province' => 'Province', 'country' => 'Pays', 'date_of_birth' => 'Date de naissance',
        'gender' => 'Genre', 'job_title' => 'Fonction', 'company_name' => 'Entreprise', 'marital_status' => 'État civil', 'military_status' => 'Statut militaire',
        'relationship_status' => 'Situation familiale', 'work_email' => 'E-mail professionnel', 'work_phone_number' => 'Téléphone professionnel'];
    if (isset($std[$key])) return $std[$key];
    $s = trim(str_replace('_', ' ', $key));
    return $s === '' ? $key : mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}
