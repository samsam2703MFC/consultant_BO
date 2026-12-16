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
 *   - les écritures de la Formation (POST, PUT, PATCH, DELETE sur /formation/…), sauf les tablettes (/formation/sop/tablette/…),
 *     ses imports et l'envoi de la médiathèque compris, exprès (R12 : TROOPER_INTERDITS ne filtre que les lectures).
 * Jamais la gestion des tablettes (/formation/tablettes… : PIN, nouveau PIN, déconnexion d'un appareil), ni en lecture ni
 * en écriture : le jeton voyage vers un autre serveur, un assistant vocal n'en a pas besoin.
 * Jamais un lien « capacité » (R31) — un lien qui authentifie une personne ou permet d'écrire, sans autre identité : la
 * route dont c'est l'objet est fermée (TROOPER_LIENS), le champ d'une route de données est retiré de ce que Trooper lit
 * (TROOPER_CHAMPS_RETIRES, trooperExpurger) ; les liens de lecture de médias (photos signées à durée courte) restent.
 *
 * Dès qu'une requête porte l'en-tête X-Trooper-Jeton, le jeton SEUL décide (trooperRequete, accesRefus) : ni cookie ni
 * session ne prennent le relais. Faux ou vide : 401 ; bon mais route fermée à Trooper : 403 (trooperFerme).
 * GET /trooper/routes (jeton de Trooper seulement) rend trooperBibliotheque() : la bibliothèque des lectures, un objet JSON.
 *
 * Le jeton Bureaux (12/12/2026, lot 1 des bureaux) : un SECOND jeton, la clé commune `trooper_jeton_bureaux` d'erp_cles
 * (tirée par `php shared/bin/trooper_jeton.php --bureaux`), présenté dans le même en-tête X-Trooper-Jeton. Il n'ouvre
 * qu'une liste fermée (trooperBureauxPermise) : GET /stores, GET /trooper/bureaux, GET /trooper/bureaux/meta/{id},
 * GET /trooper/bureaux/questionnaire/{id} et PUT /trooper/bureaux/meta/{id} (relier un lead à un magasin). Le jeton de
 * Trooper garde exactement ses droits ; il lit aussi GET /trooper/bureaux* (une lecture), jamais le PUT. Si les deux clés
 * rangées sont identiques (erreur de manipulation), l'en-tête vaut le jeton de Trooper et son seul droit : le PUT reste fermé.
 * Sans base dans ce fichier : erpCle() vient d'erp_cles.php, chargé avant par le routeur.
 */

/** Les routes fermées à Trooper (la même que TR_COCKPIT_INTERDITS de Troop). */
const TROOPER_INTERDITS = '~^/(coffre|auth|acces|admin|formation/suivi-franchise)(/|$)|/(cron|sync|tick|webhook|test|tester|generer|envoyer|envoi|importer|import|purger|relance|publier)(/|$)~';

/**
 * Les routes dont l'objet est un lien « capacité » (R31, 04/12/2026) : un lien qui authentifie une personne, ou permet
 * d'écrire, sans autre identité, ne sort jamais par le jeton de Trooper (« jeton volé = lecture seule »). Fermées en
 * lecture comme en écriture : GET /suivi/lien (le lien de la page du franchisé, qui envoie ses corrections et marque ses
 * rapports lus), POST /dashboard/social/ouvrir (un POST depuis le 05/12/2026 ; une session de l'espace boutique du Social, ouverte au Marketing).
 */
const TROOPER_LIENS = '~^/(suivi/lien|dashboard/social/ouvrir|formation/suivi-franchise)(/|$)~';

/**
 * Les champs de lien « capacité » retirés des routes de données que Trooper lit (R31) : [chemin => clés], `*` pour chaque
 * élément d'une liste. La route reste lisible, seul le lien sort de la réponse (trooperExpurger, appelé par le routeur).
 *   /masters              le lien personnel de chaque Master (/masterzone/?m=&jeton=, sa page) ;
 *   /consultants/gestion  le flux ICS de chaque consultant (permanent, signé du jeton des visites) et son adresse webcal ;
 *   /visites/reglages     l'adresse du cron des visites : le jeton des visites lui-même, clé des pages des franchisés et
 *                         des flux ICS, et horloge des visites, du helpdesk et du contrôle IA ;
 *   /rapports             l'adresse du cron des rapports (le jeton qui lance rapports, benchmarks, relances par e-mail) ;
 *   /marketing/newsletter l'adresse du cron des newsletters (le jeton qui les envoie).
 */
const TROOPER_CHAMPS_RETIRES = [
    '/masters' => ['masters.*.jeton'],
    '/consultants/gestion' => ['consultants.*.ics', 'consultant.ics', 'agenda.ics', 'agenda.webcal'],
    '/visites/reglages' => ['cronUrl'],
    '/rapports' => ['cronUrl'],
    '/marketing/newsletter' => ['reglages.cron'],
];

/** Le jeton d'un lien dans un texte (`?jeton=`, `&jeton=`, `&amp;jeton=` en HTML) : la valeur seule, masquée par « … ». */
const TROOPER_JETON_URL = '~((?:\?|&(?:amp;)?)jeton=)[^&#\s"\'<>]+~';

/** Le jeton de Trooper (X-Trooper-Jeton) est-il le bon ? Comparé à temps constant ; un jeton rangé de moins de 32 caractères ne vaut rien. */
function trooperJetonOk(): bool
{
    $h = (string) ($_SERVER['HTTP_X_TROOPER_JETON'] ?? '');
    if ($h === '') { return false; }   // sans en-tête, erp_cles n'est pas lue
    $v = erpCle('trooper_jeton_service');
    return strlen($v) >= 32 && hash_equals($v, $h);
}

/**
 * Le jeton Bureaux (12/12/2026, X-Trooper-Jeton) est-il le bon ? Même règles que trooperJetonOk (32 caractères au moins,
 * temps constant), et toujours faux si la valeur rangée égale celle de trooper_jeton_service : deux jetons identiques
 * n'ouvrent que les droits du jeton de Trooper.
 */
function trooperJetonBureauxOk(): bool
{
    $h = (string) ($_SERVER['HTTP_X_TROOPER_JETON'] ?? '');
    if ($h === '') { return false; }
    $v = erpCle('trooper_jeton_bureaux');
    if (strlen($v) < 32 || hash_equals(erpCle('trooper_jeton_service'), $v)) { return false; }
    return hash_equals($v, $h);
}

/** Les routes du jeton Bureaux (12/12/2026) : la liste fermée, `{id}` de 1 à 10 chiffres, aucune autre forme de chemin. */
function trooperBureauxPermise(string $method, string $path): bool
{
    if ($method === 'GET' && ($path === '/stores' || $path === '/trooper/bureaux')) { return true; }
    if ($method === 'GET' && preg_match('~^/trooper/bureaux/(meta|questionnaire)/[0-9]{1,10}$~D', $path)) { return true; }
    return $method === 'PUT' && preg_match('~^/trooper/bureaux/meta/[0-9]{1,10}$~D', $path) === 1;
}

/**
 * Cette route est-elle ouverte au jeton de Trooper ? `$corps` : le corps JSON de la requête (lu seulement pour
 * POST /rapports/apercu). Un chemin hors du jeu de caractères de Trooper (`..`, `//`, encodé…) est refusé d'office.
 */
function trooperRoutePermise(string $method, string $path, array $corps): bool
{
    if (!preg_match('~^(/[A-Za-z0-9_\-][A-Za-z0-9_.\-]*)+$~', $path)) { return false; }
    if (preg_match('~^/formation/tablettes(/|$)~', $path)) { return false; }   // PIN et appareils des tablettes : jamais
    if (preg_match(TROOPER_LIENS, $path)) { return false; }                     // les liens « capacité » : jamais (R31)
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

/**
 * Ce que Trooper reçoit d'une route qui lui est ouverte (R31) : sans les champs de TROOPER_CHAMPS_RETIRES, et le jeton de
 * chaque lien resté dans un texte masqué (l'aperçu d'un courriel au franchisé, du HTML…) — le texte, lui, reste. Les liens
 * de LECTURE de médias (photos signées à durée courte des tâches, aperçus) ne portent pas de `jeton=` : ils restent.
 * Appelé par le routeur sur la réponse faite, après le cache des lectures : le cockpit garde ses liens, le cache aussi.
 */
function trooperExpurger(string $path, mixed $out): mixed
{
    $retirer = static function (mixed $x, array $cles) use (&$retirer): mixed {
        if (!is_array($x) || $cles === []) { return $x; }
        $k = array_shift($cles);
        if ($k === '*') {
            foreach ($x as $i => $v) { $x[$i] = $retirer($v, $cles); }
        } elseif (array_key_exists($k, $x)) {
            if ($cles === []) { unset($x[$k]); } else { $x[$k] = $retirer($x[$k], $cles); }
        }
        return $x;
    };
    foreach (TROOPER_CHAMPS_RETIRES[$path] ?? [] as $champ) { $out = $retirer($out, explode('.', $champ)); }
    $masquer = static function (mixed $x) use (&$masquer): mixed {
        if (is_string($x)) { return str_contains($x, 'jeton=') ? (string) preg_replace(TROOPER_JETON_URL, '$1…', $x) : $x; }
        if (is_array($x)) { foreach ($x as $k => $v) { $x[$k] = $masquer($v); } }
        return $x;
    };
    return $masquer($out);
}

/** Le refus d'une requête de Trooper : 401 si son jeton (de Trooper ou Bureaux) est faux ou vide, 403 « route fermée à Trooper » s'il est bon. */
function trooperFerme(): array
{
    return trooperJetonOk() || trooperJetonBureauxOk()
        ? [403, ['error' => 'acces', 'message' => 'route fermée à Trooper']]
        : [401, ['error' => 'auth', 'message' => 'jeton de Trooper refusé']];
}

/**
 * Les routes de LECTURE du cockpit, lues dans son routeur (le bloc des GET de route(), jusqu'à son `default`), avec le
 * commentaire qui les précède : [chemin => commentaire], sans les routes fermées à Trooper (trooperRoutePermise). La
 * lecture que tr_api_bibliotheque de Troop faisait du même fichier, servie à GET /trooper/routes (trooperBibliotheque).
 * `$fichier` : un autre routeur à lire (les tests), jamais gardé ; [] s'il est illisible.
 */
function trooperRoutesLecture(?string $fichier = null): array
{
    static $garde = null;
    if ($fichier === null && $garde !== null) { return $garde; }
    $b = [];
    $f = $fichier ?? dirname(__DIR__) . '/public/api/index.php';
    if (!is_file($f)) { return $fichier === null ? $garde = $b : $b; }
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
    if ($fichier === null) { $garde = $b; }
    return $b;
}

/**
 * Les arguments de shared/bin/trooper_jeton.php (12/12/2026) : seulement `--remplacer` et `--bureaux`, chacun au plus
 * une fois. Une faute de frappe ne doit jamais faire tourner le jeton de Trooper à la place de celui des Bureaux.
 * ['remplacer' => bool, 'bureaux' => bool], ou null si un argument est inconnu ou répété.
 */
function trooperJetonArgs(array $args): ?array
{
    $r = ['remplacer' => false, 'bureaux' => false];
    foreach ($args as $a) {
        $k = $a === '--remplacer' ? 'remplacer' : ($a === '--bureaux' ? 'bureaux' : null);
        if ($k === null || $r[$k]) { return null; }
        $r[$k] = true;
    }
    return $r;
}

/**
 * shared/bin/trooper_jeton.php : un jeton déjà rangé ne se remplace qu'avec `--remplacer` (R32). `$existant` : la valeur
 * rangée de `$cle` (trooper_jeton_service, ou trooper_jeton_bureaux avec --bureaux, 12/12/2026) ('' : aucune) ; `$args` : les arguments du script. Le refus à afficher, ou null.
 */
function trooperJetonRemplacementRefuse(string $existant, array $args, string $cle = 'trooper_jeton_service'): ?string
{
    if ($existant === '' || in_array('--remplacer', $args, true)) { return null; }
    if ($cle === 'trooper_jeton_bureaux') {
        return "Un jeton Bureaux est déjà rangé ($cle, dans erp_cles) : rien n'est changé.\n"
            . "Le remplacer coupe seulement le lien des Bureaux (cockpit), jusqu'à ce que le nouveau jeton soit reporté dans la\n"
            . "configuration de Trooper. Pour le remplacer : php shared/bin/trooper_jeton.php --bureaux --remplacer";
    }
    return "Un jeton de Trooper est déjà rangé ($cle, dans erp_cles) : rien n'est changé.\n"
        . "Le remplacer coupe Trooper du cockpit, du Marketing et du Social (les trois API lisent cette clé), jusqu'à ce que\n"
        . "le nouveau jeton soit reporté dans sa configuration. Pour le remplacer : php shared/bin/trooper_jeton.php --remplacer";
}

/** Ce que sert GET /trooper/routes : un objet JSON {chemin: commentaire}, même vide ({} et non [], R32). */
function trooperBibliotheque(?string $fichier = null): stdClass
{
    return (object) trooperRoutesLecture($fichier);
}
