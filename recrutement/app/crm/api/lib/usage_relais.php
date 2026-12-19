<?php
/**
 * Les compteurs du rail commun (17/12/2026, consultant_BO : docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md).
 *
 * Le navigateur du CRM n'a pas la session du cockpit : il compte ici chaque écran ouvert (POST /usage/ecran {ecran}) et
 * déclare son rail (POST /usage/rail {entrees}) ; le CRM relaie au cockpit de serveur à serveur (POST /ecrans/vue,
 * POST /ecrans/rail), avec le jeton des portails (X-Service-Token, `cles_jeton_service` de lib/cles.php). Le cockpit
 * range l'ouverture dans son registre sous la clé `recrutement-<écran>`, au nom du consultant ; avec ce jeton, il
 * n'accepte que les clés `recrutement-…` et `marketing-…`.
 *
 * Seul le siège compte : une session de consultant du CRM (crm_users actif, connexion par mot de passe ou par le ticket
 * du cockpit — crm_current_user). Ni une requête sans cette session (candidat, franchisé, application, tablette), ni une
 * requête qui porte un jeton (service, application, Trooper) : 403, et rien ne part. Un corps hors des bornes : 422, et
 * rien ne part. Le relais en panne (cockpit muet, refus, exception) ne se voit pas : 200 {ok: true}.
 *
 * La requête part TOUJOURS par le serveur lui-même (sf_relais_requete : la règle de sf_relais_cible), en 3 s au plus.
 * Journal : le chemin et le code seulement — jamais le jeton, jamais le corps (un nom).
 *
 * Test : php app/crm/api/tools/test-usage-relais.php
 */
declare(strict_types=1);

require_once __DIR__ . '/sf_relais.php';

/** Les deux routes du cockpit que le relais emploie ; toute autre lève, et rien ne part. */
const USAGE_CHEMINS = ['/ecrans/vue', '/ecrans/rail'];

/** Le délai d'un relais : court, la mesure ne retient rien. */
const USAGE_DELAI = 3;

/** Le préfixe des clés du Recrutement au registre du cockpit. */
const USAGE_PORTAIL = 'recrutement';

/** Une clé d'écran : `recrutement-` (12) + l'écran tient dans les 40 caractères de `ceo_ecran_vue.ecran`. */
const USAGE_ECRAN_MAX = 28;

/** Le rail déclaré : ses entrées, ses libellés et ses groupes (caractères), les écrans d'une entrée, au plus. */
const USAGE_ENTREES_MAX = 100;
const USAGE_LIBELLE_MAX = 80;
const USAGE_ECRANS_MAX = 30;

/**
 * POST au cockpit (`$chemin` ∈ USAGE_CHEMINS, sinon InvalidArgumentException) : le code HTTP de la réponse, 0 si rien
 * n'a pu partir ou si le cockpit est injoignable (jeton illisible, corps illisible, adresse refusée, délai dépassé).
 */
function usage_cockpit(string $chemin, array $corps): int
{
    if (!in_array($chemin, USAGE_CHEMINS, true)) throw new InvalidArgumentException('chemin du cockpit refusé');
    try { $jeton = trim((string) cles_jeton_service(db())); } catch (Throwable $e) { $jeton = ''; }
    if ($jeton === '' || preg_match('/[\r\n]/', $jeton)) {
        error_log('crm usage: POST ' . $chemin . ' → jeton illisible');
        return 0;
    }
    $brut = json_encode($corps, JSON_UNESCAPED_UNICODE);
    if ($brut === false) return 0;
    try { $base = rtrim((string) nl_cockpit_base(), '/'); } catch (Throwable $e) { $base = ''; }
    if ($base === '') return 0;
    $r = sf_relais_requete('POST', $base . $chemin,
        ['X-Service-Token: ' . $jeton, 'Content-Type: application/json; charset=utf-8', 'Accept: application/json'], $brut, USAGE_DELAI);
    if ($r['erreur'] !== null || $r['code'] < 100) {
        error_log('crm usage: POST ' . $chemin . ' → injoignable');
        return 0;
    }
    if ($r['code'] < 200 || $r['code'] >= 300) error_log('crm usage: POST ' . $chemin . ' → ' . $r['code']);
    return $r['code'];
}

/**
 * Le siège : une session de consultant du CRM (`$user` = crm_current_user(), un compte actif nommé), et aucun jeton
 * porté par la requête — un jeton de service, d'application ou de Trooper n'est jamais l'identité d'un consultant.
 */
function usage_siege(?array $user, array $server): bool
{
    foreach (['HTTP_X_SERVICE_TOKEN', 'HTTP_X_APP_TOKEN', 'HTTP_X_TROOPER_JETON'] as $h) {
        if (isset($server[$h])) return false;
    }
    if ($user === null) return false;
    return trim((string) ($user['name'] ?? '')) !== '' || trim((string) ($user['email'] ?? '')) !== '';
}

/** Une clé d'écran : [A-Za-z0-9_-], USAGE_ECRAN_MAX caractères au plus. */
function usage_cle_ok(mixed $v): bool
{
    return is_string($v) && preg_match('/^[A-Za-z0-9_-]{1,' . USAGE_ECRAN_MAX . '}$/D', $v) === 1;
}

/** Une entrée déclarée : exactement {id, label, groupe, ecrans?} — `id` une clé, deux textes courts, une liste de clés. */
function usage_entree_ok(mixed $e): bool
{
    if (!is_array($e) || array_is_list($e) || array_diff(array_keys($e), ['id', 'label', 'groupe', 'ecrans']) !== []) return false;
    $texte = static fn (mixed $v): bool => is_string($v) && mb_strlen($v) <= USAGE_LIBELLE_MAX;
    if (!usage_cle_ok($e['id'] ?? null) || !$texte($e['label'] ?? null) || !$texte($e['groupe'] ?? null)) return false;
    if (!array_key_exists('ecrans', $e)) return true;
    $l = $e['ecrans'];
    return is_array($l) && array_is_list($l) && count($l) <= USAGE_ECRANS_MAX && count(array_filter($l, 'usage_cle_ok')) === count($l);
}

/**
 * Les deux routes : null pour tout autre chemin ; sinon [code HTTP, réponse]. `$relais` = usage_cockpit (un double en
 * essai). 403 hors du siège et 422 hors des bornes, sans appel ; une fois le corps lu, 200 {ok: true} quoi que rende le
 * relais.
 */
function usage_route(string $path, array $corps, ?array $user, array $server, ?callable $relais = null): ?array
{
    if ($path !== '/usage/ecran' && $path !== '/usage/rail') return null;
    if (!usage_siege($user, $server)) return [403, ['error' => 'siege']];
    $relais ??= 'usage_cockpit';

    if ($path === '/usage/ecran') {
        $ecran = $corps['ecran'] ?? null;
        if (!usage_cle_ok($ecran)) return [422, ['error' => 'ecran']];
        $envoi = ['ecran' => USAGE_PORTAIL . '-' . $ecran];
        $qui = mb_substr(trim((string) ($user['name'] ?? '')), 0, 80);
        if ($qui !== '') $envoi['qui'] = $qui;
        try { $relais('/ecrans/vue', $envoi); } catch (Throwable $e) { error_log('crm usage: /ecrans/vue → exception'); }
        return [200, ['ok' => true]];
    }

    $entrees = $corps['entrees'] ?? null;
    if (!is_array($entrees) || !array_is_list($entrees) || $entrees === [] || count($entrees) > USAGE_ENTREES_MAX) return [422, ['error' => 'entrees']];
    foreach ($entrees as $e) {
        if (!usage_entree_ok($e)) return [422, ['error' => 'entree']];
    }
    try { $relais('/ecrans/rail', ['portail' => USAGE_PORTAIL, 'entrees' => $entrees]); } catch (Throwable $e) { error_log('crm usage: /ecrans/rail → exception'); }
    return [200, ['ok' => true]];
}
