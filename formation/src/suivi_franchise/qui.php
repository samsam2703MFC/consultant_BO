<?php
declare(strict_types=1);

namespace SuiviFranchise;

require_once __DIR__ . '/crm.php';

/**
 * Suivi franchisé — qui agit : l'équipe réunie (CRM ∪ ERP) et l'identité de la personne devant l'écran.
 */

const SF_EQUIPE_TTL = 600;          // 10 minutes
const SF_QUI_COOKIE = 'sf_qui';
const SF_QUI_JOURS = 30;
const SF_DE_MAX = 600;              // ?de= vit 10 minutes au plus

function sf_b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function sf_b64u_dec(string $s): string { return (string) base64_decode(strtr($s, '-_', '+/'), true); }

/** La signature porte sur la charge utile base64url telle qu'elle voyage. */
function sf_signer(string $charge): string
{
    return hash_hmac('sha256', $charge, \erpCle('erp_jeton_service'));
}

/** Un jeton « base64url(json{nom,fonction,exp}).hmac », ou rien. */
function sf_jeton_faire(string $nom, string $fonction, int $exp): string
{
    $charge = sf_b64u((string) json_encode(['nom' => $nom, 'fonction' => $fonction, 'exp' => $exp], JSON_UNESCAPED_UNICODE));
    return $charge . '.' . sf_signer($charge);
}

/** Lit un jeton signé ; null s'il est faux, expiré, ou (`$maxVie`) trop lointain. */
function sf_jeton_lire(string $jeton, ?int $maxVie = null): ?array
{
    if ($jeton === '' || \erpCle('erp_jeton_service') === '' || substr_count($jeton, '.') !== 1) { return null; }
    [$p, $sig] = explode('.', $jeton);
    $d = json_decode(sf_b64u_dec($p), true);
    if (!is_array($d) || !is_string($d['nom'] ?? null) || !is_string($d['fonction'] ?? null) || !is_int($d['exp'] ?? null)) { return null; }
    if (!hash_equals(sf_signer($p), $sig)) { return null; }
    $now = time();
    if ($d['exp'] <= $now || ($maxVie !== null && $d['exp'] > $now + $maxVie)) { return null; }
    if (trim($d['nom']) === '') { return null; }
    return ['nom' => $d['nom'], 'fonction' => $d['fonction']];
}

/* ---- l'équipe ------------------------------------------------------------------------------------------------- */

/**
 * La réponse du CRM à `GET equipe`, gardée 10 minutes (sf.equipe_cache) : {lu, equipe, reglages}. `reglages` =
 * {leadMailTo, franchiseurRepresentant, formateursReseau: {n: nom}} — le CRM en reste la seule source. CRM muet : la
 * dernière réponse gardée ; une réponse sans `reglages` (CRM d'avant) garde les derniers connus. Un échec est daté dans le
 * cache (`echec`) : pendant SF_CRM_REPIT secondes, le CRM n'est plus rappelé (sinon 8 s + 8 s d'attente à chaque appel).
 */
const SF_CRM_REPIT = 60;

function sf_crm_equipe_cache(): array
{
    $c = json_decode((string) (setting('equipe_cache') ?? ''), true);
    $cache = is_array($c) && is_array($c['equipe'] ?? null) ? $c : null;
    if ($cache !== null && (int) ($c['lu'] ?? 0) > time() - SF_EQUIPE_TTL) { return $cache; }
    $vide = ['lu' => 0, 'equipe' => [], 'reglages' => []];
    if (is_array($c) && (int) ($c['echec'] ?? 0) > time() - SF_CRM_REPIT) { return $cache ?? $vide; }   // CRM muet il y a moins d'une minute
    $r = sf_crm('GET', 'equipe');
    if ($r === null || isset($r['_http'])) {   // CRM muet (ou refus) : la dernière réponse gardée, l'échec daté
        $garde = ($cache ?? $vide) + ['lu' => 0];
        $garde['echec'] = time();
        setting_put('equipe_cache', (string) json_encode($garde, JSON_UNESCAPED_UNICODE));
        return $cache ?? $vide;
    }
    $liste = array_is_list($r) ? $r : (is_array($r['equipe'] ?? null) ? $r['equipe'] : []);
    $u = is_array($r) && !array_is_list($r) ? trim((string) ($r['crmUrl'] ?? '')) : '';
    if ($u !== '' && setting('crm_public_url') !== $u) { setting_put('crm_public_url', $u); }
    $reglages = !array_is_list($r) && is_array($r['reglages'] ?? null) ? $r['reglages'] : (is_array($cache['reglages'] ?? null) ? $cache['reglages'] : []);
    $neuf = ['lu' => time(), 'equipe' => $liste, 'reglages' => $reglages];
    setting_put('equipe_cache', (string) json_encode($neuf, JSON_UNESCAPED_UNICODE));
    return $neuf;
}

function sf_equipe_crm(): array
{
    return sf_crm_equipe_cache()['equipe'];
}

/** Les réglages du CRM que le suivi lit (leadMailTo, franchiseurRepresentant, formateursReseau). */
function sf_reglages_crm(): array
{
    $r = sf_crm_equipe_cache()['reglages'] ?? [];
    return is_array($r) ? $r : [];
}

/** [{nom, email, telephone, fonction, source: 'crm'|'erp'}] : comptes du CRM ∪ consultants de l'ERP, sans doublon. */
function sf_equipe(): array
{
    $out = []; $mails = []; $noms = [];
    $poser = static function (array $p, string $source, string $fonction) use (&$out, &$mails, &$noms): void {
        $nom = trim((string) ($p['nom'] ?? ''));
        $email = mb_strtolower(trim((string) ($p['email'] ?? '')));
        if ($nom === '' && $email === '') { return; }
        $cn = mb_strtolower($nom);
        if (($email !== '' && isset($mails[$email])) || ($email === '' && $cn !== '' && isset($noms[$cn]))) { return; }
        if ($email !== '') { $mails[$email] = true; }
        if ($cn !== '') { $noms[$cn] = true; }
        $out[] = ['nom' => $nom, 'email' => $email, 'telephone' => trim((string) ($p['telephone'] ?? '')), 'fonction' => $fonction, 'source' => $source];
    };
    foreach (sf_equipe_crm() as $p) { if (is_array($p)) { $poser($p, 'crm', 'Recrutement & développement'); } }
    if (function_exists('ep_consultants')) {
        try { foreach (\ep_consultants() as $p) { if (is_array($p)) { $poser($p, 'erp', 'Consultant'); } } }
        catch (\Throwable $e) { error_log('suivi franchisé : consultants de l\'ERP : ' . $e->getMessage()); }
    }
    return $out;
}

/* ---- qui agit ------------------------------------------------------------------------------------------------- */

function sf_cookie_poser(string $nom, string $fonction): void
{
    $exp = time() + SF_QUI_JOURS * 86400;
    $j = sf_jeton_faire($nom, $fonction, $exp);
    $_COOKIE[SF_QUI_COOKIE] = $j;
    if (!headers_sent()) {
        @setcookie(SF_QUI_COOKIE, $j, ['expires' => $exp, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')]);
    }
}

/**
 * L'identité VÉRIFIÉE de la personne devant l'écran, ou null — jamais « Siège » par défaut :
 *   1) le lien ?de= signé par le CRM (10 minutes au plus), qui pose le cookie ; 2) le cookie sf_qui signé ;
 *   3) la console de l'ERP, seulement un compte du siège ; 4) le mot de passe du cockpit, seulement quand il est
 *   réellement en service (API fermée « console », ou authentification intégrée allumée dans config.php).
 * @return array{nom: string, fonction: string}|null
 */
function sf_qui_verifie(): ?array
{
    // Le portail Ouvertures (16/12/2026) : la personne connectée par la connexion commune (erp_s) signe elle-même, avant
    // l'identité gardée du CRM (?de=, cookie sf_qui) — sinon un ancien cookie signerait à la place du compte connecté.
    if (function_exists('connexionIdentite') && ($c = \connexionIdentite()) !== null && trim((string) ($c['nom'] ?? '')) !== '') {
        return ['nom' => trim((string) $c['nom']), 'fonction' => 'Ouvertures'];
    }
    if (is_string($_GET['de'] ?? null) && ($d = sf_jeton_lire($_GET['de'], SF_DE_MAX)) !== null) {
        sf_cookie_poser($d['nom'], $d['fonction']);
        return $d;
    }
    if (is_string($_COOKIE[SF_QUI_COOKIE] ?? null) && ($c = sf_jeton_lire($_COOKIE[SF_QUI_COOKIE], SF_QUI_JOURS * 86400 + 60)) !== null) { return $c; }
    if (function_exists('accesIdentiteConsole')) {
        $id = \accesIdentiteConsole();
        if (is_array($id) && ($id['role'] ?? '') === 'siege' && trim((string) ($id['nom'] ?? '')) !== '') {
            return ['nom' => trim((string) $id['nom']), 'fonction' => 'Consultant'];
        }
    }
    if (function_exists('authOk') && \authOk()
        && ((function_exists('accesMode') && \accesMode() === 'console') || (function_exists('authEnabled') && \authEnabled()))) {
        return ['nom' => 'Siège', 'fonction' => str_contains((string) ($_SERVER['HTTP_REFERER'] ?? ''), '/formation/') ? 'Formation' : ''];
    }
    return null;
}

/** @return array{nom: string, fonction: string} l'identité vérifiée, sinon « Siège » (qui signe une trace, jamais un droit). */
function sf_qui(): array
{
    if (($v = sf_qui_verifie()) !== null) { return $v; }
    // l'arrivée par le portail Formation
    if (str_contains((string) ($_SERVER['HTTP_REFERER'] ?? ''), '/formation/')) { return ['nom' => 'Siège', 'fonction' => 'Formation']; }
    return ['nom' => 'Siège', 'fonction' => ''];
}

/** « Pierre B. · Recrutement & développement » (ou « Siège ») : le `name` passé aux routes portées. */
function sf_par(): string
{
    $q = sf_qui();
    return $q['fonction'] !== '' ? $q['nom'] . ' · ' . $q['fonction'] : $q['nom'];
}
