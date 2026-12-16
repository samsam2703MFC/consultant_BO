<?php
/**
 * Suivi franchisé — la bascule au CRM (plan 4, 16 déc. 2026) : le client des routes d'intégration du cockpit,
 * l'interrupteur et le lien signé vers un dossier.
 *
 * UN seul interrupteur : le réglage `sf_apps_cockpit` du plan 3 (il commande déjà le relais des deux applications
 * et l'arrêt des passes quotidiennes). Éteint, le CRM ne change rien et n'appelle le cockpit que sur les routes
 * /suivi-franchise/* qu'on lui demande explicitement (état, lien).
 *
 * Tout appel au cockpit passe par sf_cockpit() : jeton de service `X-Service-Token`, par le serveur lui-même
 * (sf_relais_cible, la règle de nl_http_get), 8 s pour une lecture, 15 s pour une écriture. Journal : méthode,
 * chemin, code — jamais une donnée personnelle.
 */

require_once __DIR__ . '/sf_relais.php';

/** Basculé : le cockpit porte les dossiers signés (même réglage que le relais). */
function sf_bascule_active(): bool
{
    return sf_relais_actif();
}

/**
 * Une route d'intégration du cockpit : `<nl_cockpit_base>/formation/suivi-franchise/integration/<chemin>`.
 * `$chemin` = « etat », « dossiers », « dossiers/12 »… (^[a-z-]+(/\d+)?$), sinon InvalidArgumentException — rien ne
 * part. Jeton de service illisible ou vide : code 0 « jeton », rien ne part. Cockpit injoignable (ou trop lent) :
 * code 0 « injoignable ». Une réponse HTTP : son code, son JSON (null s'il n'en est pas un), et `erreur` = null pour
 * un 2xx, sinon le champ `error` de la réponse (« http » à défaut).
 * @return array{code: int, json: ?array, erreur: ?string}
 */
function sf_cockpit(string $method, string $chemin, ?array $corps = null, int $delai = 8): array
{
    if (!preg_match('#^[a-z-]+(/\d+)?$#D', $chemin)) throw new InvalidArgumentException('chemin du cockpit refusé');
    try { $jeton = trim((string) cles_jeton_service(db())); } catch (Throwable $e) { $jeton = ''; }
    if ($jeton === '' || preg_match('/[\r\n]/', $jeton)) return ['code' => 0, 'json' => null, 'erreur' => 'jeton'];

    $entetes = ['X-Service-Token: ' . $jeton, 'Accept: application/json'];
    $brut = '';
    if ($corps !== null) {
        $entetes[] = 'Content-Type: application/json; charset=utf-8';
        $brut = (string) json_encode($corps, JSON_UNESCAPED_UNICODE);
    }
    $url = rtrim(nl_cockpit_base(), '/') . '/formation/suivi-franchise/integration/' . $chemin;
    $r = sf_relais_requete(strtoupper($method), $url, $entetes, $brut, max(1, $delai));
    if ($r['erreur'] !== null || $r['code'] < 100) {
        error_log('crm sf-cockpit: ' . strtoupper($method) . ' ' . $chemin . ' → injoignable (' . (string) $r['erreur'] . ')');
        return ['code' => 0, 'json' => null, 'erreur' => 'injoignable'];
    }
    error_log('crm sf-cockpit: ' . strtoupper($method) . ' ' . $chemin . ' → ' . $r['code']);
    $json = json_decode($r['corps'], true);
    $json = is_array($json) ? $json : null;
    $erreur = $r['code'] >= 200 && $r['code'] < 300 ? null : (is_string($json['error'] ?? null) && $json['error'] !== '' ? $json['error'] : 'http');
    return ['code' => $r['code'], 'json' => $json, 'erreur' => $erreur];
}

/** La page du Suivi franchisé au cockpit (« …/consulant_bo/suivi-franchise/ »). */
function sf_page_cockpit(): string
{
    return preg_replace('#/api/cockpit/?$#', '', rtrim(nl_cockpit_base(), '/')) . '/suivi-franchise/';
}

/**
 * Lien vers un dossier du Suivi franchisé, signé au nom de `$nom` (qui ouvre) : le cockpit le reconnaît par `?de=`
 * (sf_jeton_lire, formation/src/suivi_franchise/qui.php : base64url(json{nom, fonction, exp}) . '.' . HMAC-SHA256 de
 * la charge avec le jeton de service), valable 5 minutes. `$dossierId` 0 : la page des dossiers, sans « #… ».
 * Jeton de service illisible : le lien sans `?de=` (le cockpit demandera qui ouvre).
 */
function sf_lien_dossier(int $dossierId, string $nom): string
{
    $url = sf_page_cockpit();
    try { $cle = trim((string) cles_jeton_service(db())); } catch (Throwable $e) { $cle = ''; }
    $nom = trim($nom);
    if ($cle !== '' && $nom !== '') {
        $charge = rtrim(strtr(base64_encode((string) json_encode(
            ['nom' => $nom, 'fonction' => 'Recrutement & développement', 'exp' => time() + 300], JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');
        $url .= '?de=' . $charge . '.' . hash_hmac('sha256', $charge, $cle);
    }
    return $dossierId > 0 ? $url . '#dossier?id=' . $dossierId : $url;
}

/** L'état d'intégration du cockpit : {joignable, actif, migration} (GET integration/etat, servi même éteint). */
function sf_etat_cockpit(): array
{
    $r = sf_cockpit('GET', 'etat');
    $j = $r['code'] === 200 ? $r['json'] : null;
    return ['joignable' => $j !== null, 'actif' => ($j['actif'] ?? null) === true, 'migration' => ($j['migration'] ?? null) === true];
}

/**
 * Allume ou éteint la bascule. L'allumage exige un cockpit prêt (`GET integration/etat` : actif ET migration faite),
 * sinon 409 `cockpit` et sa raison, rien n'est écrit. L'extinction (retour au CRM) est toujours acceptée.
 * → ['ok' => true, 'actif' => bool] ou ['error' => 'cockpit', 'message' => string, '_code' => 409]
 */
function sf_bascule_ecrire(bool $actif): array
{
    if ($actif) {
        $e = sf_etat_cockpit();
        $raison = !$e['joignable'] ? 'Le Suivi franchisé du cockpit ne répond pas : rien n’a été basculé.'
            : (!$e['migration'] ? 'La migration du Suivi franchisé n’est pas faite au cockpit : rejouez la reprise d’abord.'
            : (!$e['actif'] ? 'Le Suivi franchisé n’est pas allumé au cockpit (sf.actif) : allumez-le d’abord.' : ''));
        if ($raison !== '') return ['error' => 'cockpit', 'message' => $raison, '_code' => 409];
    }
    $avant = sf_bascule_active();
    setting_put('sf_apps_cockpit', $actif ? '1' : '0');
    audit_log('sf_bascule', 'reglage', 'sf_apps_cockpit', ['actif' => $actif, 'avant' => $avant]);
    return ['ok' => true, 'actif' => $actif];
}

/**
 * Le lien d'un dossier du Suivi franchisé (`$candId` 0 : la page des dossiers). Une fiche pas encore passée :
 * 404 `pas_passe`. Le n° du dossier vient du cockpit (GET integration/dossiers/{cand}) ; s'il ne le donne pas (ou ne
 * répond pas), le lien mène à la page des dossiers.
 */
function sf_lien_fiche(int $candId, string $nom): array
{
    if ($candId <= 0) return ['url' => sf_lien_dossier(0, $nom)];
    try {
        $st = db()->prepare('SELECT suivi_franchise_le FROM crm_candidates WHERE id = ?');
        $st->execute([$candId]);
        $le = $st->fetchColumn();
    } catch (Throwable $e) {
        error_log('crm sf-cockpit: lien : ' . $e->getMessage());
        return ['error' => 'lecture', '_code' => 500];
    }
    if ($le === false) return ['error' => 'introuvable', '_code' => 404];
    if ($le === null || $le === '') return ['error' => 'pas_passe', '_code' => 404];
    $r = sf_cockpit('GET', 'dossiers/' . $candId);
    $id = $r['code'] === 200 && is_int($r['json']['id'] ?? null) ? (int) $r['json']['id'] : 0;
    return ['url' => sf_lien_dossier(max(0, $id), $nom)];
}

/**
 * Routes /suivi-franchise/* du CRM (session exigée par index.php). Rend null hors de ces routes ; sinon la réponse,
 * son code dans `_code` (200 à défaut).
 *   GET /suivi-franchise/etat     → {actif, cockpit: {joignable, actif, migration}}
 *   PUT /suivi-franchise/bascule  {actif: bool} — administrateur seulement (403 sinon)
 *   GET /suivi-franchise/lien?cand=<id> → {url}
 */
function sf_suivi_route(string $method, string $path, array $user, array $q, array $corps): ?array
{
    if (!str_starts_with($path, '/suivi-franchise/')) return null;
    if ($method === 'GET' && $path === '/suivi-franchise/etat') {
        return ['actif' => sf_bascule_active(), 'cockpit' => sf_etat_cockpit()];
    }
    if ($method === 'PUT' && $path === '/suivi-franchise/bascule') {
        if (($user['role'] ?? '') !== 'admin') return ['error' => 'forbidden', '_code' => 403];
        if (!is_bool($corps['actif'] ?? null)) return ['error' => 'actif', '_code' => 422];
        return sf_bascule_ecrire($corps['actif']);
    }
    if ($method === 'GET' && $path === '/suivi-franchise/lien') {
        $cand = (string) ($q['cand'] ?? '0');
        if (!preg_match('/^\d{1,10}$/D', $cand)) return ['error' => 'cand', '_code' => 422];
        return sf_lien_fiche((int) $cand, (string) ($user['name'] ?? ''));
    }
    return null;
}
