<?php
declare(strict_types=1);

namespace SuiviFranchise;

/**
 * Suivi franchisé — le client de l'API du CRM (routes d'intégration du Recrutement, jeton de service).
 * Même chemin que erpLireRecrutement(), avec en plus POST / PUT / DELETE et un corps JSON.
 */

/**
 * Un appel à `rec_api_url` + `/v1/integration/recrutement/<ressource>`. Rend la réponse décodée, ou null si le CRM
 * est muet (adresse ou jeton absents, réseau, HTTP ≠ 2xx, réponse illisible) — journalisé.
 * `$GLOBALS['SF_CRM_FAUX']` (un callable) remplace l'appel réseau : essais seulement.
 */
function sf_crm(string $methode, string $ressource, ?array $corps = null): ?array
{
    $methode = strtoupper($methode);
    if (isset($GLOBALS['SF_CRM_FAUX']) && is_callable($GLOBALS['SF_CRM_FAUX'])) {
        $r = ($GLOBALS['SF_CRM_FAUX'])($methode, $ressource, $corps);
        return is_array($r) ? $r : null;
    }
    $base = rtrim(\erpCle('rec_api_url'), '/');
    $tok = \erpCle('erp_jeton_service');
    if ($base === '' || $tok === '' || !preg_match('#^https?://#i', $base)) { return null; }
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
    $d = ($code >= 200 && $code < 300) ? json_decode($raw, true) : null;
    if (!is_array($d)) { error_log("suivi franchisé : CRM $methode $ressource : HTTP $code"); return null; }
    return $d;
}

/** L'adresse publique du CRM, rendue par `equipe` et gardée dans `sf.crm_public_url` ('' tant qu'inconnue). */
function sf_crm_url(): string
{
    $r = sf_crm('GET', 'equipe');
    $u = is_array($r) ? trim((string) ($r['crmUrl'] ?? '')) : '';
    if ($u !== '' && preg_match('#^https?://#i', $u)) {
        if (setting('crm_public_url') !== $u) { setting_put('crm_public_url', $u); }
        return $u;
    }
    return (string) (setting('crm_public_url') ?? '');
}
