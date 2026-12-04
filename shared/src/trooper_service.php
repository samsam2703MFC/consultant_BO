<?php

declare(strict_types=1);

/**
 * Le jeton de service de Trooper (04/12/2026, lot 1 du socle Trooper) : Trooper est sorti du cockpit (dépôt WSB,
 * dossier trooper/) et l'appelle désormais en HTTPS avec SON jeton, en-tête `X-Trooper-Jeton`, au lieu d'appels locaux
 * avec le cookie du siège. Le jeton est la clé commune `trooper_jeton_service` d'erp_cles (lue par erpCle(), tirée par
 * `php shared/bin/trooper_jeton.php`) ; il n'est jamais une identité (ni siège, ni magasin) : il ne fait que laisser
 * passer, dans la garde du routeur (shared/public/api/index.php, accesRefus), les routes de trooperRoutePermise.
 *
 * Ce qu'il ouvre, et rien d'autre :
 *   - les lectures (GET) hors des routes fermées à Trooper (TROOPER_INTERDITS : coffre-fort, auth, acces, admin, et les
 *     routes qui lancent un travail : cron, sync, envoi, import, publier…) ;
 *   - POST /rapports/apercu sans `envoyer` ni `destinataires` : l'aperçu d'un rapport, jamais d'e-mail ;
 *   - les écritures de la Formation (POST, PUT, PATCH, DELETE sur /formation/…), sauf les tablettes (/formation/sop/tablette/…).
 * Jamais la gestion des tablettes (/formation/tablettes… : PIN, nouveau PIN, déconnexion d'un appareil), ni en lecture ni
 * en écriture : le jeton voyage vers un autre serveur, un assistant vocal n'en a pas besoin.
 *
 * Dès qu'une requête porte l'en-tête X-Trooper-Jeton, le jeton SEUL décide (trooperRequete, accesRefus) : ni cookie ni
 * session ne prennent le relais. Faux ou vide : 401 ; bon mais route fermée à Trooper : 403 (trooperFerme).
 * GET /trooper/routes (jeton de Trooper seulement) rend trooperRoutesLecture() : la bibliothèque des lectures.
 * Sans base dans ce fichier : erpCle() vient d'erp_cles.php, chargé avant par le routeur.
 */

/** Les routes fermées à Trooper (la même que TR_COCKPIT_INTERDITS de Troop). */
const TROOPER_INTERDITS = '~^/(coffre|auth|acces|admin)(/|$)|/(cron|sync|tick|webhook|test|tester|generer|envoyer|envoi|importer|import|purger|relance|publier)(/|$)~';

/** Le jeton de Trooper (X-Trooper-Jeton) est-il le bon ? Comparé à temps constant ; un jeton rangé de moins de 32 caractères ne vaut rien. */
function trooperJetonOk(): bool
{
    $h = (string) ($_SERVER['HTTP_X_TROOPER_JETON'] ?? '');
    if ($h === '') { return false; }   // sans en-tête, erp_cles n'est pas lue
    $v = erpCle('trooper_jeton_service');
    return strlen($v) >= 32 && hash_equals($v, $h);
}

/**
 * Cette route est-elle ouverte au jeton de Trooper ? `$corps` : le corps JSON de la requête (lu seulement pour
 * POST /rapports/apercu). Un chemin hors du jeu de caractères de Trooper (`..`, `//`, encodé…) est refusé d'office.
 */
function trooperRoutePermise(string $method, string $path, array $corps): bool
{
    if (!preg_match('~^(/[A-Za-z0-9_\-][A-Za-z0-9_.\-]*)+$~', $path)) { return false; }
    if (preg_match('~^/formation/tablettes(/|$)~', $path)) { return false; }   // PIN et appareils des tablettes : jamais
    if ($method === 'GET') { return !preg_match(TROOPER_INTERDITS, $path); }
    if ($method === 'POST' && $path === '/rapports/apercu') { return empty($corps['envoyer']) && empty($corps['destinataires']); }
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        return str_starts_with($path, '/formation/') && !str_starts_with($path, '/formation/sop/tablette/');
    }
    return false;
}

/**
 * La requête porte-t-elle l'en-tête X-Trooper-Jeton (même vide) ? Alors son jeton SEUL décide : la garde du routeur
 * l'admet ou non (trooperJetonOk et trooperRoutePermise), et accesRefus ne consulte plus ni cookie ni session.
 */
function trooperRequete(): bool
{
    return isset($_SERVER['HTTP_X_TROOPER_JETON']);
}

/** Le refus d'une requête de Trooper : 401 si son jeton est faux ou vide, 403 « route fermée à Trooper » s'il est bon. */
function trooperFerme(): array
{
    return trooperJetonOk()
        ? [403, ['error' => 'acces', 'message' => 'route fermée à Trooper']]
        : [401, ['error' => 'auth', 'message' => 'jeton de Trooper refusé']];
}

/**
 * Les routes de LECTURE du cockpit, lues dans son routeur (le bloc des GET de route(), jusqu'à son `default`), avec le
 * commentaire qui les précède : [chemin => commentaire], sans les routes fermées à Trooper (trooperRoutePermise). La
 * lecture que tr_api_bibliotheque de Troop faisait du même fichier, servie à GET /trooper/routes.
 */
function trooperRoutesLecture(): array
{
    static $b = null;
    if ($b !== null) { return $b; }
    $b = [];
    $f = dirname(__DIR__) . '/public/api/index.php';
    if (!is_file($f)) { return $b; }
    $dans = false; $com = '';
    foreach (file($f) ?: [] as $l) {
        if (!$dans) { if (preg_match('/^\s+if \(\$method === \'GET\'\) \{\s*$/', $l)) { $dans = true; } continue; }
        if (preg_match('/^\s+default\s+=>/', $l)) { break; }
        if (preg_match('#^\s*//\s*(.*)$#', $l, $m)) { $com = trim($m[1]); continue; }
        if (preg_match_all('#\$path === \'(/[A-Za-z0-9_\-/.]+)\'#', $l, $m)) {
            foreach ($m[1] as $p) { if (trooperRoutePermise('GET', $p, [])) { $b[$p] = mb_substr($com, 0, 160); } }
        }
    }
    unset($b['/trooper/routes']);
    ksort($b);
    return $b;
}
