<?php
declare(strict_types=1);

namespace SuiviFranchise;

/**
 * Suivi franchisé — le client de l'API du CRM (routes d'intégration du Recrutement, jeton de service).
 * Même chemin que erpLireRecrutement(), avec en plus POST / PUT / DELETE et un corps JSON.
 */

/**
 * Un appel à `rec_api_url` + `/v1/integration/recrutement/<ressource>`. Rend la réponse décodée ; un refus du CRM (4xx)
 * rend son corps décodé avec `_http` = le code (ex. {error: 'homonyme', _http: 409}) — le CRM a répondu ; null si le CRM
 * est muet (adresse ou jeton absents, réseau, délai, 5xx, réponse illisible) — journalisé.
 * `$GLOBALS['SF_CRM_FAUX']` (un callable) remplace l'appel réseau, seulement si la constante SF_TESTS est définie.
 */
function sf_crm(string $methode, string $ressource, ?array $corps = null): ?array
{
    $methode = strtoupper($methode);
    if (defined('SF_TESTS') && isset($GLOBALS['SF_CRM_FAUX']) && is_callable($GLOBALS['SF_CRM_FAUX'])) {
        $r = ($GLOBALS['SF_CRM_FAUX'])($methode, $ressource, $corps);
        return is_array($r) ? $r : null;
    }
    $base = rtrim(\erpCle('rec_api_url'), '/');
    $tok = \erpCle('erp_jeton_service');
    if ($base === '' || $tok === '' || !preg_match('#^https?://#i', $base)) { return null; }
    $hote0 = strtolower((string) (parse_url($base, PHP_URL_HOST) ?? ''));
    if (!preg_match('#^https://#i', $base) && !in_array($hote0, ['127.0.0.1', 'localhost'], true)) {
        error_log('suivi franchisé : CRM refusé, rec_api_url n\'est pas en https');
        return null;
    }
    $url = $base . '/v1/integration/recrutement/' . ltrim($ressource, '/');
    $json = $corps !== null ? json_encode($corps, JSON_UNESCAPED_UNICODE) : null;
    $essai = static function (string $u, array $opts = []) use ($methode, $tok, $json): array {
        $h = ['Accept: application/json', 'X-Service-Token: ' . $tok];
        if ($json !== null) { $h[] = 'Content-Type: application/json'; }
        $ch = curl_init($u);
        curl_setopt_array($ch, $opts + [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_HTTPHEADER => $h]
            + ($json !== null ? [CURLOPT_POSTFIELDS => $json] : []));
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, is_string($raw) ? $raw : ''];
    };
    [$code, $raw] = $essai($url);
    // Même serveur : l'adresse publique peut ne pas répondre — résolution forcée en local.
    if ($code === 0) {
        $p = parse_url($url);
        $hote = (string) ($p['host'] ?? '');
        $port = (int) ($p['port'] ?? (($p['scheme'] ?? '') === 'https' ? 443 : 80));
        if ($hote !== '' && !filter_var($hote, FILTER_VALIDATE_IP)) { [$code, $raw] = $essai($url, [CURLOPT_RESOLVE => ["$hote:$port:127.0.0.1"]]); }
    }
    if ($code >= 400 && $code < 500) {
        error_log("suivi franchisé : CRM $methode $ressource : HTTP $code");
        $d = json_decode($raw, true);
        return (is_array($d) && !array_is_list($d) ? $d : ['error' => 'http']) + ['_http' => $code];
    }
    $d = ($code >= 200 && $code < 300) ? json_decode($raw, true) : null;
    if (!is_array($d)) { error_log("suivi franchisé : CRM $methode $ressource : HTTP $code"); return null; }
    return $d;
}

/**
 * L'adresse publique du CRM, gardée dans `sf.crm_public_url` ('' tant qu'inconnue). Jamais d'appel réseau à chaque
 * invocation : la valeur gardée d'abord ; sinon la lecture de l'équipe (en cache 10 minutes) la pose.
 */
function sf_crm_url(): string
{
    $u = (string) (setting('crm_public_url') ?? '');
    if ($u !== '') { return $u; }
    require_once __DIR__ . '/qui.php';
    sf_equipe_crm();
    return (string) (setting('crm_public_url') ?? '');
}
