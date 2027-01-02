<?php
declare(strict_types=1);

/**
 * L'accès à l'API du cockpit (13/11/2026, Sam : « sécurise l'API ») — fermée à qui ne s'est pas connecté.
 *
 * Jusqu'ici l'API répondait à tout le monde (`auth` => false : l'accès passait par un lien depuis l'ERP). Elle
 * demande désormais l'une de ces identités (choix de Sam, 13/11/2026 : la console franchisé n'est pas encore
 * installée sur le serveur, ses comptes s'ajouteront d'eux-mêmes quand elle le sera) :
 *   - le SIÈGE : le mot de passe du cockpit (src/auth.php, cookie signé cockpit_s, 30 jours). Il se crée, ou se
 *     réinitialise, en prouvant qu'on tient le compte ERP du cockpit (« Mon compte » : téléphone et mot de passe
 *     du compte admin ou du compte consultant, comparés à ceux que le serveur garde ; rien n'est affiché) ;
 *   - un MAGASIN : depuis le 18/12/2026 (Sam : « il faut qu'il puisse se connecter via le form de base, téléphone, code
 *     PIN et ensuite leur code SMS ; ils ne peuvent pas avoir leur accès via d'autres sites ; le token tient 24 h »), un
 *     employé du magasin se connecte à la page de connexion par le compte TF Buddy de son magasin (téléphone, PIN, code
 *     SMS : src/acces_magasin.php). La session est une ligne de `panel_acces_connexion` ; le cookie signé cockpit_m
 *     (« shop.sid.exp.sig », 24 h, SameSite Strict) la désigne et ne vaut que tant qu'elle est ouverte en base (le
 *     Pilotage peut la fermer). L'ancien code du magasin (ceo_app_setting.accesCodes) n'ouvre plus rien ;
 *   - un compte du SIÈGE de la console franchisé (dépôt WebShop, comptes bo_users, comme la page RH), quand elle répond :
 *     ses cookies de session sont relayés à {console}/bo/franchisor/me, la réponse gardée 60 secondes (dossier
 *     temporaire, par empreinte du cookie). Le compte franchisé de la console n'ouvre plus de magasin (18/12/2026 : un
 *     magasin n'entre que par la page de connexion).
 * Le siège ouvre tout. Un magasin (ou un franchisé) n'ouvre que les écrans des magasins (ACCES_FRANCHISE) et que
 * SES magasins : tout paramètre de magasin d'une requête (shop, shopId, magasin…) doit en faire partie, sinon 403.
 *
 * Restent ouvertes sans session, comme avant, les routes qui ont leur propre clé (index.php) : suivi des newsletters,
 * flux ICS, webhooks Meta, app employé, page de suivi du franchisé, tablettes SOP,
 * routes d'intégration des autres portails (X-Service-Token) ; les horloges (…/cron?jeton=) ; la recette de chaque
 * livraison (clé X-Recette tirée par bin/deploy.sh).
 *
 * Réglage `acces` de config.php : « console » (connexion exigée) ou « ouvert » (aucune connexion). En ligne, bin/deploy.sh
 * pose « ouvert » depuis le 13/11/2026 (Sam : « enlève la connexion, laisse ouvert ») ; COCKPIT_ACCES=console referme.
 * Absent : fermé.
 */

const ACCES_COOKIES = ['franchisee' => 'fb_franchisee_session', 'franchisor' => 'fb_franchisor_session'];
const ACCES_TTL = 60;
const ACCES_COOKIE_MAGASIN = 'cockpit_m';
const ACCES_TTL_MAGASIN = 86400;   // 24 heures (18/12/2026 ; 90 jours avec l'ancien code du magasin)

/**
 * Les routes de magasin qui restent ouvertes même quand le réglage `magasinsConnexion` exige la connexion des magasins
 * (18/12/2026) : celles des appareils installés au magasin, qui n'ont pas de page de connexion — la tablette des
 * vendeuses, la caisse, le planogramme, l'application de production, l'app employé, les photos des SOP et les fichiers
 * déposés. Le dashboard, le résultat au téléphone et tout le reste demandent une session.
 */
const ACCES_MAGASIN_APPAREILS = ['/tablette', '/caisse', '/planogramme', '/production', '/pwa', '/uploads', '/formation/sop/photo',
    // La tablette d'autocontrôle (18/12/2026, Sam : un appareil du magasin, ouvert) : `autocontrole/?shop=`.
    '/autocontrole/magasin'];

/**
 * Les lectures annexes des appareils (18/12/2026) : la caisse, la production et la tablette d'autocontrôle lisent la
 * liste des magasins (`GET /stores`) ; en lecture seulement, ouverte comme leurs propres routes.
 */
const ACCES_APPAREILS_LECTURE = ['/stores'];

/**
 * Le catalogue de formation lu par la tablette du poste (SOP) : elle y ouvre les manuels (« ../catalogue/ »). Quand la
 * connexion des magasins est exigée, ces lectures passent aussi avec le jeton de l'appareil (PIN du magasin,
 * formation/src/tablettes.php, en-tête X-Tablette ou son cookie), GET seulement (18/12/2026).
 */
const ACCES_CATALOGUE_TABLETTE = ['#^/formation/sop/liste\z#', '#^/formation/sop/fiche/[\w-]{1,32}\z#', '#^/formation/ref\z#',
    '#^/formation/v25\z#', '#^/formation/ref/fiches(/|\z)#', '#^/formation/mediatheque/liste\z#', '#^/formation/equipe-ia\z#',
    '#^/formation/recherche(/|\z)#'];

/**
 * Les applications des magasins et leur accès quand la connexion est exigée (18/12/2026, maquette
 * docs/maquettes/acces-applications-magasin) : ce que montre Pilotage › Franchisés › Accès & usage. La règle elle-même
 * est dans les constantes ci-dessus, accesRefus, accesRefusLien et garde.js ; cette liste la décrit.
 */
const ACCES_APPLICATIONS = [
    ['groupe' => 'connexion', 'nom' => 'Dashboard', 'adresse' => '/dashboard/', 'acces' => 'Connexion demandée'],
    ['groupe' => 'connexion', 'nom' => 'Résultat au téléphone', 'adresse' => '/resultat-mobile/', 'acces' => 'Connexion demandée'],
    ['groupe' => 'connexion', 'nom' => 'Catalogue de formation', 'adresse' => '/formation/catalogue/', 'acces' => 'Connexion demandée (la tablette du poste y lit avec son PIN)'],
    ['groupe' => 'connexion', 'nom' => 'Suivi des visites', 'adresse' => '/suivi/', 'acces' => 'Le lien du courriel, puis la connexion du magasin'],
    ['groupe' => 'connexion', 'nom' => 'Audit des fournisseurs', 'adresse' => '/audit/', 'acces' => 'Le lien du courriel, puis la connexion du magasin'],
    ['groupe' => 'appareil', 'nom' => 'Caisse', 'adresse' => '/caisse/', 'acces' => 'Ouvert'],
    ['groupe' => 'appareil', 'nom' => 'Production', 'adresse' => '/production/', 'acces' => 'Ouvert'],
    ['groupe' => 'appareil', 'nom' => 'Planogramme', 'adresse' => '/planogramme/', 'acces' => 'Ouvert'],
    ['groupe' => 'appareil', 'nom' => 'Tablette des vendeuses', 'adresse' => '/tablette/', 'acces' => 'Ouvert'],
    ['groupe' => 'appareil', 'nom' => 'Tablette du poste (SOP)', 'adresse' => '/formation/sop/', 'acces' => 'PIN du magasin, puis PIN de l’employé'],
    ['groupe' => 'appareil', 'nom' => 'Tablette d’autocontrôle', 'adresse' => '/autocontrole/', 'acces' => 'Ouvert'],
    ['groupe' => 'personnel', 'nom' => 'App employé', 'adresse' => '/pwa/', 'acces' => 'Le compte de l’employé'],
    ['groupe' => 'personnel', 'nom' => 'Page du Master', 'adresse' => '/masterzone/', 'acces' => 'Le lien personnel du Master'],
    ['groupe' => 'personnel', 'nom' => 'Suivi d’ouverture (futur franchisé)', 'adresse' => '/suivi-franchise/', 'acces' => 'Le PIN du futur franchisé'],
];

/**
 * Les écrans d'un franchisé : le premier segment des routes que lisent le dashboard du magasin, la caisse, la
 * production, le planogramme et la tablette des vendeuses (public/dashboard, caisse, production, planogramme,
 * resultat-mobile, tablette).
 * Tout le reste (réglages, réseau, marketing, visites, primes du réseau, documents des franchisés…) est au siège.
 */
const ACCES_FRANCHISE = ['/exploitation', '/ventes', '/fidelite', '/analyse', '/fournisseurs', '/push',
    '/production', '/soir', '/assistant/magasin', '/stores', '/benchmarks/magasin', '/benchmarks/releve', '/plan',
    '/leviers', '/equipe', '/caisse', '/planogramme', '/pwa', '/formation/sop/photo', '/uploads', '/dashboard', '/tablette',
    // Le plan de trésorerie (14/11/2026) : chaque franchisé a le sien — le `shop` de la requête et du corps est vérifié.
    '/tresorerie',
    // Le helpdesk (15/11/2026) : le franchisé lit et envoie SES demandes au bureau ; le reste du helpdesk est au siège.
    '/helpdesk/magasin',
    // Le coffre-fort (22/11/2026) : les documents de SA boutique ; le dépôt (multipart) revérifie le magasin (cofShopOk).
    '/coffre/magasin',
    // La recherche de la formation (22/11/2026) : l’index du catalogue, en lecture, pour « Formations et suivi ».
    '/formation/recherche',
    // La formation continue (22/11/2026) : SON dossier de formation (« Formations et suivi ») ; la photo (multipart) revérifie
    // le magasin (fcShopOk).
    '/formation/continue/magasin',
    // L'autocontrôle qualité (24/11/2026) : la tablette contrôle les produits de SA boutique ; les photos revérifient le
    // magasin du contrôle (aqShopOk). Les grilles et les résultats du réseau restent au siège.
    '/autocontrole/magasin',
    // La médiathèque (26/11/2026) : les vidéos publiées, en lecture, pour le catalogue de formation ; le reste est au siège.
    '/formation/mediatheque/liste',
    // Les fiches techniques des produits (04/12/2026, E20 de l'audit de la reprise) : en lecture (ftRoute ne répond qu'aux
    // GET), les fiches du réseau et leurs photos ; aucune donnée d'un magasin.
    '/formation/ref/fiches',
    // Le manuel « L'équipe IA » (05/12/2026) : les agents tels qu'ils sont réglés, en lecture, pour le catalogue des manuels ;
    // aucune donnée d'un magasin. L'écriture des traductions (PUT …/textes) revérifie le siège (eiaSiege).
    '/formation/equipe-ia'];

/**
 * Les lectures du catalogue des manuels (05/12/2026, dashboard › Formations et suivi › « Manuels à feuilleter ») :
 * ouvertes aux magasins en GET SEULEMENT, chemin entier — ces chemins portent aussi les écritures du siège
 * (PUT /formation/sop/fiche/{id}, PUT /formation/ref/…), qu'un préfixe d'ACCES_FRANCHISE ouvrirait avec elles. Chaque
 * route rend au magasin sa vue (formation/src/sop.php, foPourMagasin) : le contenu publié, ni brouillon, ni versions,
 * ni suivi du réseau. Le PDF d'un document, ses versions, les compétences par magasin et le référentiel du panel
 * restent au siège. Tests : php formation/bin/tests_manuels_magasin.php.
 */
const ACCES_FRANCHISE_LECTURE = ['#^/formation/sop/liste\z#', '#^/formation/sop/fiche/[\w-]{1,32}\z#', '#^/formation/ref\z#', '#^/formation/v25\z#'];

/** Les paramètres qui désignent un magasin, dans l'adresse ou dans le corps JSON. */
const ACCES_CLES_MAGASIN = ['shop', 'shops', 'shopId', 'shop_id', 'magasin', 'magasins', 'magasinId'];

function accesMode(): string
{
    $v = getenv('COCKPIT_ACCES');
    if (!is_string($v) || $v === '') { $v = (string) (Db::config()['acces'] ?? 'console'); }
    return $v === 'ouvert' ? 'ouvert' : 'console';
}

/**
 * L'adresse du cockpit (config.php `cockpitUrl`, posé par bin/deploy.sh ; sinon COCKPIT_URL), rendue par /acces/moi :
 * la garde (assets/js/garde.js) y trouve la page de connexion et le dashboard d'un franchisé, même quand elle est
 * chargée depuis un portail servi ailleurs (/commercial/, 19/11/2026). Un chemin depuis la racine ou une adresse
 * http(s), comme ep_formation_config ; sinon null, et la garde garde son calcul d'avant (à côté du script).
 */
function accesCockpit(): ?string
{
    $u = Db::config()['cockpitUrl'] ?? null;
    if (!is_string($u) || trim($u) === '') { $u = (string) (getenv('COCKPIT_URL') ?: ''); }
    $u = trim($u);
    $ok = preg_match('#^/(?!/)[^\s"\'<>]*$#', $u) === 1 || preg_match('#^https?://[^\s"\'<>]+$#i', $u) === 1;
    return $ok ? rtrim($u, '/') . '/' : null;
}

/**
 * Les portails (12/12/2026, Sam : « Marketing · Recrutement · Formation · Pilotage », une liste déroulante en tête de
 * chaque rail ; puis « un portail spécifique pour les Agents AI » = Troop, /trooper/) : clé, nom, rôle et adresse, dans
 * cet ordre. Une adresse illisible (ni http(s) ni « /… », ou porteuse
 * d'un guillemet ou d'un chevron) vaut null : le portail est montré grisé, jamais un lien douteux.
 * $rec et $mar sont les adresses des API (`rec_api_url`, `mar_api_url`) : le « /api » final est retiré. $tro : la page de
 * Troop (`tro_url` d'erp_cles), vide = /trooper/ de ce serveur (la règle du groupe Assistant IA du cockpit).
 */
function accesPortailsDe(?string $cockpit, string $rec, string $mar, string $tro = ''): array
{
    $propre = function (?string $u, string $suffixe = ''): ?string {
        $u = trim((string) $u);
        if ($suffixe !== '') { $u = preg_replace('#' . preg_quote($suffixe, '#') . '/?$#', '', rtrim($u, '/')) ?? ''; }
        $u = rtrim($u, '/');
        if ($u === '' || preg_match('#[\s"\'<>]#', $u)) { return null; }
        if (!preg_match('#^https?://[^/]+#i', $u) && !preg_match('#^/(?!/)#', $u)) { return null; }
        // Une adresse interne (l'API appelée de serveur à serveur) n'est jamais donnée au navigateur (12/12/2026).
        if (preg_match('#^https?://(127\.\d+\.\d+\.\d+|localhost|\[::1\])(:\d+)?(/|$)#i', $u)) { return null; }
        return $u . '/';
    };
    return [
        ['cle' => 'marketing',   'nom' => 'Marketing',   'role' => 'Campagnes, réseaux sociaux, catalogues', 'url' => $propre($mar, '/api')],
        ['cle' => 'recrutement', 'nom' => 'Recrutement', 'role' => 'Candidats, développement, contrats',      'url' => $propre($rec, '/api')],
        ['cle' => 'formation',   'nom' => 'Formation',   'role' => 'Formations, manuel du réseau, examens',    'url' => '/formation/'],
        // La pré-ouverture, sortie de Formation (16/12/2026) : suivi, candidats, formations pré-ouverture, compétences.
        ['cle' => 'ouvertures',  'nom' => 'Ouvertures',  'role' => 'Suivi des ouvertures, formation du franchisé', 'url' => '/ouvertures/'],
        ['cle' => 'pilotage',    'nom' => 'Pilotage',    'role' => 'Le cockpit du réseau',                     'url' => $propre($cockpit)],
        // Le back office de Troop (12/12/2026, Sam : « le back office de Agents doit être le back office par Trooper »).
        ['cle' => 'agents',      'nom' => 'Agents IA',   'role' => 'Le back office de Troop et des agents',    'url' => ($propre($tro) ?? '/trooper/') . 'admin/'],
        // Le portail des commerciaux B2B (12/12/2026, Sam : « sa propre colonne » dans la matrice des accès).
        ['cle' => 'commercial',  'nom' => 'Commercial',  'role' => 'Les commerciaux B2B sur le terrain',       'url' => '/commercial/'],
        // Les Investisseurs (02/01/2027, Sam : « dans la matrice ») : la page d'appel, les deux espaces et la gestion.
        ['cle' => 'invest',      'nom' => 'Investisseurs', 'role' => 'Appel, espace investisseur, espace candidat', 'url' => '/invest/'],
    ];
}

/** Les portails de ce serveur : le cockpit (accesCockpit), les API du Recrutement et du Marketing, la page de Troop (erp_cles). */
function accesPortails(): array
{
    $cle = function (string $nom): string { try { return function_exists('erpCle') ? erpCle($nom) : ''; } catch (Throwable $e) { return ''; } };
    // La page du Marketing vue du navigateur (config.php `marketingPage`, 12/12/2026) passe avant les adresses de son API :
    // `marketingApi` est celle du serveur (127.0.0.1), jamais une page à ouvrir.
    $page = trim((string) (Db::config()['marketingPage'] ?? ''));
    $mar = $page !== '' ? rtrim($page, '/') . '/api' : $cle('mar_api_url');
    if ($mar === '') { $mar = (string) (Db::config()['marketingApi'] ?? ''); }
    return accesPortailsDe(accesCockpit(), $cle('rec_api_url'), $mar, $cle('tro_url'));
}

/** L'adresse interne de l'API de la console (serveur à serveur), celle de la page RH. */
function accesConsoleInterne(): ?string
{
    $v = getenv('HR_CONSOLE_API_INTERNAL');
    if (!is_string($v) || $v === '') { $v = (string) (Db::config()['hr']['consoleApiInternal'] ?? ''); }
    return $v !== '' ? rtrim($v, '/') : null;
}

/** L'adresse de l'API de la console vue du navigateur (la page de connexion y envoie le formulaire). */
function accesConsolePublique(): ?string
{
    $v = getenv('HR_CONSOLE_API_BASE');
    if (!is_string($v) || $v === '') { $v = (string) (Db::config()['hr']['consoleApi'] ?? ''); }
    return $v !== '' ? rtrim($v, '/') : null;
}

/** Les seuls cookies de session de la console, tels que le navigateur les a envoyés (rien d'autre n'est relayé). */
function accesCookies(): string
{
    $out = [];
    foreach (ACCES_COOKIES as $nom) {
        $v = $_COOKIE[$nom] ?? null;
        if (is_string($v) && $v !== '' && strlen($v) < 4096) { $out[] = $nom . '=' . rawurlencode($v); }
    }
    return implode('; ', $out);
}

/** Un GET à la console : [code HTTP, JSON décodé ou null]. Code 0 : la console ne répond pas. */
function accesConsoleGet(string $url, string $cookie): array
{
    $ch = curl_init($url);
    $h = ['Accept: application/json'];
    if ($cookie !== '') { $h[] = 'Cookie: ' . $cookie; }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_FOLLOWLOCATION => false]);
    $corps = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if (!is_string($corps)) { return [0, null]; }
    $j = json_decode($corps, true);
    return [$code, is_array($j) ? $j : null];
}

function accesCacheFichier(string $cookie): string
{
    $dir = rtrim(sys_get_temp_dir(), '/') . '/cockpit_acces';
    if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
    return $dir . '/' . hash('sha256', $cookie) . '.json';
}

/**
 * Qui appelle : ['role' => 'siege'|'franchise', 'source' => 'motdepasse'|'code'|'console', 'nom' => …,
 * 'shops' => list<string>|null (null = tout le réseau), 'bo' => …, 'csrf' => …] ou null (personne).
 */
function accesIdentite(): ?array
{
    static $memo = false;
    if ($memo !== false) { return $memo; }
    // La connexion commune par téléphone (12/12/2026, src/connexion.php) passe d'abord ; l'ancien mot de passe du siège
    // vaut tant que la matrice ne l'a pas retiré (« Retirer les anciennes connexions »).
    if (function_exists('connexionIdentite') && ($tel = connexionIdentite()) !== null) { return $memo = $tel; }
    if (authOk() && !(function_exists('connexionTelephoneSeule') && connexionTelephoneSeule())) { return $memo = ['role' => 'siege', 'source' => 'motdepasse', 'nom' => 'Siège', 'shops' => null, 'bo' => null, 'csrf' => null]; }
    if (($m = accesMagasinSession()) !== null) {
        return $memo = ['role' => 'franchise', 'source' => 'magasin', 'nom' => accesNomMagasin($m['shop']), 'shops' => [$m['shop']],
            'sid' => $m['sid'], 'bo' => null, 'csrf' => null];
    }
    return $memo = accesIdentiteConsole();
}

/** L'identité de la console franchisé, si ses cookies sont là et qu'elle répond (sinon null, sans erreur). */
function accesIdentiteConsole(): ?array
{
    $cookie = accesCookies();
    $base = accesConsoleInterne();
    if ($cookie === '' || $base === null) { return null; }
    $f = accesCacheFichier($cookie);
    if (is_file($f) && filemtime($f) > time() - ACCES_TTL) {
        $c = json_decode((string) @file_get_contents($f), true);
        if (is_array($c) && array_key_exists('qui', $c)) { return is_array($c['qui']) ? $c['qui'] : null; }
    }
    $id = null; $muette = false;
    // Le compte franchisé de la console n'ouvre plus de magasin (18/12/2026) : seul le siège de la console est lu.
    foreach (['franchisor' => 'siege'] as $bo => $role) {
        if (!isset($_COOKIE[ACCES_COOKIES[$bo]])) { continue; }
        [$code, $j] = accesConsoleGet($base . '/bo/' . $bo . '/me', $cookie);
        if ($code === 0) { $muette = true; continue; }
        if ($code === 200 && is_array($j['user'] ?? null)) {
            $u = $j['user'];
            $shops = $role === 'franchise' ? array_values(array_map('strval', (array) ($u['shops'] ?? []))) : null;
            $id = ['role' => $role, 'source' => 'console', 'bo' => $bo,
                'nom' => trim((string) ($u['display_name'] ?? '')) ?: 'Compte ' . (int) ($u['id'] ?? 0),
                'shops' => $shops, 'csrf' => is_string($j['csrf'] ?? null) ? $j['csrf'] : null];
            break;
        }
    }
    if ($id === null && $muette) { return null; }   // la console se tait : rien de gardé, on redemandera
    @file_put_contents($f, json_encode(['qui' => $id], JSON_UNESCAPED_UNICODE), LOCK_EX);
    @chmod($f, 0600);
    return $id;
}

/** La console franchisé a-t-elle ses comptes (GET /bo/franchisee/me sans cookie → 401) ? Gardé 5 minutes. */
function accesConsoleDispo(): bool
{
    $base = accesConsoleInterne();
    if ($base === null) { return false; }
    $f = accesCacheFichier('dispo|' . $base);
    if (is_file($f) && filemtime($f) > time() - 300) { return trim((string) @file_get_contents($f)) === '1'; }
    [$code] = accesConsoleGet($base . '/bo/franchisee/me', '');
    $ok = $code === 401;
    @file_put_contents($f, $ok ? '1' : '0', LOCK_EX);
    return $ok;
}

/* --- Les magasins : la session d'un magasin ------------------------------------------------------------------------- */

/** Les magasins ouverts du réseau : [id => nom]. */
function accesMagasins(): array
{
    static $m = null;
    if ($m !== null) { return $m; }
    $m = [];
    try {
        foreach (ep_stores() as $s) {
            $statut = (string) ($s['status'] ?? $s['statut'] ?? '');
            if ($statut !== '' && !preg_match('/ouvert/i', $statut)) { continue; }
            $m[(string) $s['id']] = (string) ($s['nom'] ?? $s['name'] ?? ('Magasin ' . $s['id']));
        }
    } catch (Throwable $e) { /* sans liste, aucun magasin ne se connecte */ }
    return $m;
}

function accesNomMagasin(string $shop): string { return accesMagasins()[$shop] ?? ('Magasin ' . $shop); }

function accesSigne(string $quoi): string { return hash_hmac('sha256', $quoi, authSecret()); }

/** La valeur du cookie d'une session de magasin : « shop.sid.exp.signature » (18/12/2026). */
function accesCookieMagasin(string $shop, int $sid, int $exp): string
{
    return "$shop.$sid.$exp." . accesSigne("m2|$shop|$sid|$exp");
}

/**
 * La session de magasin de la requête : ['shop' => …, 'sid' => …] ou null. Le cookie cockpit_m doit être signé, pas
 * échu, ET sa ligne de `panel_acces_connexion` ouverte (ni fermée par le Pilotage ou la déconnexion, ni échue). Un cookie
 * de l'ancien code du magasin (« shop.gen.exp.sig », signé « m|… ») ne vaut plus rien.
 */
function accesMagasinSession(): ?array
{
    $c = (string) ($_COOKIE[ACCES_COOKIE_MAGASIN] ?? '');
    if (!preg_match('/^(\d{1,6})\.(\d{1,10})\.(\d{10})\.([a-f0-9]{64})$/', $c, $m) || authSecret() === '') { return null; }
    [, $shop, $sid, $exp, $sig] = $m;
    if ((int) $exp < time() || !hash_equals(accesSigne("m2|$shop|$sid|$exp"), $sig)) { return null; }
    return accesSessionMagasinOuverte((int) $sid, $shop) ? ['shop' => $shop, 'sid' => (int) $sid] : null;
}

/** Le magasin de la session, ou null. */
function accesMagasinConnecte(): ?string { return accesMagasinSession()['shop'] ?? null; }

/** La ligne de session est-elle ouverte en base ? Sans table (pas encore créée) ou sans base : non. */
function accesSessionMagasinOuverte(int $sid, string $shop): bool
{
    try {
        $r = Db::row("SELECT id FROM panel_acces_connexion WHERE id = ? AND shop = ? AND resultat = 'ok' AND ferme_le IS NULL AND expire > NOW()", [$sid, (int) $shop]);
        return is_array($r) && (int) ($r['id'] ?? 0) === $sid;
    } catch (Throwable $e) { return false; }
}

function accesCookie(string $nom, string $valeur, int $exp, string $samesite = 'Lax'): void
{
    setcookie($nom, $valeur, ['expires' => $exp, 'path' => '/', 'httponly' => true, 'samesite' => $samesite,
        'secure' => (($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')]);
}

/**
 * La connexion des magasins est-elle exigée (réglage `magasinsConnexion` = « exigee », Pilotage › Franchisés › Accès &
 * usage) ? Elle ne vaut que si la connexion commune du siège est fermée (un administrateur existe) : sans elle, le siège
 * ne pourrait plus prouver qu'il est le siège et ne verrait plus les dashboards.
 */
function accesMagasinsExige(): bool
{
    if (accesMode() !== 'ouvert') { return true; }
    return setting('magasinsConnexion', '') === 'exigee' && function_exists('connexionFermeture') && connexionFermeture();
}

/**
 * Une route d'appareil installé au magasin (ACCES_MAGASIN_APPAREILS), ouverte même quand la connexion est exigée ; avec
 * la méthode GET, ses lectures annexes aussi (ACCES_APPAREILS_LECTURE, chemin exact).
 */
function accesRouteAppareil(string $path, ?string $method = null): bool
{
    foreach (ACCES_MAGASIN_APPAREILS as $p) { if ($path === $p || str_starts_with($path, $p . '/')) { return true; } }
    return $method === 'GET' && in_array($path, ACCES_APPAREILS_LECTURE, true);
}

/** Une lecture du catalogue de formation par la tablette du poste, avec un jeton d'appareil valable (ACCES_CATALOGUE_TABLETTE). */
function accesCatalogueTablette(string $path, string $method): bool
{
    if ($method !== 'GET' || !function_exists('tabAppareil')) { return false; }
    $vu = false;
    foreach (ACCES_CATALOGUE_TABLETTE as $re) { if (preg_match($re, $path) === 1) { $vu = true; break; } }
    return $vu && tabAppareil() !== null;
}

/**
 * Une page à lien du franchisé (suivi des visites, audit des fournisseurs : leur jeton dans l'adresse) quand la
 * connexion des magasins est exigée (18/12/2026) : le lien ne suffit plus, il faut aussi la session du magasin du lien
 * (ou celle du siège, qui entre partout). null : passe (le jeton du lien est vérifié ensuite par la route) ;
 * sinon [code HTTP, réponse].
 */
function accesRefusLien(?string $shop): ?array
{
    if (!accesMagasinsExige()) { return null; }
    $id = accesIdentite();
    if ($id === null) { return [401, ['error' => 'auth', 'connexion' => 'magasin', 'message' => 'Connectez-vous : téléphone, PIN et code reçu par SMS.']]; }
    if (($id['role'] ?? '') === 'siege') { return null; }
    if ($shop === null || $shop === '' || !in_array($shop, array_map('strval', (array) ($id['shops'] ?? [])), true)) {
        return [403, ['error' => 'acces', 'message' => 'Ce lien est celui d’un autre magasin que celui de votre connexion.']];
    }
    return null;
}

/* --- Le frein : 8 essais ratés en 15 minutes par clé, puis refus ------------------------------------------------ */

function accesFreine(string $cle): bool
{
    $e = setting('accesEchecs', []);
    $l = is_array($e[$cle] ?? null) ? array_filter($e[$cle], static fn ($t) => (int) $t > time() - 900) : [];
    return count($l) >= 8;
}

function accesEchec(string $cle): void
{
    $e = setting('accesEchecs', []);
    $e = is_array($e) ? $e : [];
    foreach ($e as $k => $l) { $e[$k] = array_values(array_filter((array) $l, static fn ($t) => (int) $t > time() - 900)); if (!$e[$k]) { unset($e[$k]); } }
    $e[$cle][] = time();
    Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['accesEchecs', json_encode($e)]);
    usleep(600000);
}

/**
 * La preuve du siège pour créer ou réinitialiser le mot de passe : le téléphone et le mot de passe du compte ERP du
 * cockpit (compte admin, src/erp_api.php, ou compte consultant, src/panel_api.php), tels que le serveur les garde.
 */
function accesPreuveErp(string $tel, string $mdp): bool
{
    $chiffres = static fn (string $t): string => (string) preg_replace('/\D/', '', $t);
    $t = $chiffres($tel);
    if ($t === '' || $mdp === '') { return false; }
    $ok = false;
    foreach ([class_exists('ErpApi') ? ErpApi::config() : [], class_exists('PanelApi') ? PanelApi::config() : []] as $c) {
        $ct = $chiffres((string) ($c['phone'] ?? ''));
        $cm = (string) ($c['password'] ?? '');
        if ($ct !== '' && $cm !== '' && hash_equals($ct, $t) & hash_equals($cm, $mdp)) { $ok = true; }
    }
    return $ok;
}

/** Oublie l'identité gardée pour ces cookies (déconnexion). */
function accesOublier(): void
{
    $cookie = accesCookies();
    if ($cookie !== '') { @unlink(accesCacheFichier($cookie)); }
}

/**
 * Les clés voisines de celles du magasin, comparées sans casse ni « _ » ni « - » (05/12/2026, audit complet, part 9, A6) :
 * `id_shop`, `store`, `Shop`… ne sont lues par aucun gestionnaire ; une requête de magasin qui en porte une est refusée,
 * pour qu'un gestionnaire futur ne les lise jamais sans contrôle.
 */
const ACCES_CLES_VOISINES = ['shop', 'shops', 'shopid', 'idshop', 'store', 'stores', 'storeid', 'idstore', 'magasin', 'magasins', 'magasinid', 'idmagasin'];

/**
 * Les magasins nommés par la requête (adresse et corps JSON), en chaînes. `$illisible` : la première clé dont la valeur
 * n'est ni un entier positif ni une chaîne de chiffres, ou une clé voisine (ACCES_CLES_VOISINES) — la garde la refuse.
 * (05/12/2026, audit complet, part 9, B1) : un décimal (4.0, 4e0), un booléen, une chaîne vide, un objet passaient la garde,
 * ignorés, et le gestionnaire les lisait ensuite ((int) 4.0 = 4, (string) true = « 1 », (int) ['id' => 3] = 1). Une liste
 * n'est admise que pour `shops` et `magasins`, d'un seul niveau, d'entiers ou de chaînes de chiffres.
 */
function accesMagasinsDemandes(?string &$illisible = null): array
{
    $illisible = null;
    $vals = [];
    $prendre = static function ($v, string $k, bool $liste) use (&$vals, &$illisible, &$prendre): void {
        if (is_array($v)) {
            if (!$liste || $v === []) { $illisible ??= $k; return; }
            foreach ($v as $x) { if (is_array($x)) { $illisible ??= $k; return; } $prendre($x, $k, false); }
            return;
        }
        if (is_int($v) && $v > 0) { $vals[] = (string) $v; return; }
        if (is_string($v)) {
            $ps = array_values(array_filter(preg_split('/[\s,;]+/', $v) ?: [], static fn ($p) => $p !== ''));
            if ($ps !== [] && array_filter($ps, static fn ($p) => !ctype_digit($p)) === []) { array_push($vals, ...$ps); return; }
        }
        $illisible ??= $k;
    };
    $corps = in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['POST', 'PUT', 'PATCH', 'DELETE'], true) ? body() : [];
    foreach (ACCES_CLES_MAGASIN as $k) {
        if (array_key_exists($k, $_GET)) { $prendre($_GET[$k], $k, in_array($k, ['shops', 'magasins'], true)); }
        if (isset($corps[$k])) { $prendre($corps[$k], $k, in_array($k, ['shops', 'magasins'], true)); }
    }
    foreach ([array_keys($_GET), array_keys($corps)] as $cles) {
        foreach ($cles as $k) {
            $k = (string) $k;
            if (!in_array($k, ACCES_CLES_MAGASIN, true) && in_array(strtolower(str_replace(['_', '-'], '', $k)), ACCES_CLES_VOISINES, true)) { $illisible ??= $k; }
        }
    }
    return array_values(array_unique($vals));
}

/**
 * La route est-elle un écran de magasin (ACCES_FRANCHISE) ? Avec la méthode, et pour un GET seulement, les lectures
 * d'ACCES_FRANCHISE_LECTURE aussi ; sans méthode dite, elles restent fermées.
 */
function accesRouteFranchise(string $path, ?string $method = null): bool
{
    foreach (ACCES_FRANCHISE as $p) { if ($path === $p || str_starts_with($path, $p . '/')) { return true; } }
    if ($method === 'GET') {
        foreach (ACCES_FRANCHISE_LECTURE as $re) { if (preg_match($re, $path) === 1) { return true; } }
    }
    return false;
}

/**
 * Les horloges : chaque route …/cron vérifie son propre jeton (?jeton=, comparé à temps constant) ; le relevé des
 * inventaires n'en a pas et n'est appelé que par le serveur lui-même (bin/stock_cron.sh, 127.0.0.1).
 */
function accesHorloge(string $path): bool
{
    if (str_ends_with($path, '/cron') && isset($_GET['jeton'])) { return true; }
    $local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) && empty($_SERVER['HTTP_X_FORWARDED_FOR']);
    return $local && $path === '/stock/inventaires/releve';
}

/** La recette d'une livraison (bin/deploy.sh) : la clé tirée pour elle, dans l'en-tête X-Recette. */
function accesRecette(): bool
{
    $cle = (string) (Db::config()['accesRecette'] ?? '');
    $recu = (string) ($_SERVER['HTTP_X_RECETTE'] ?? '');
    return strlen($cle) >= 32 && $recu !== '' && hash_equals($cle, $recu);
}

/**
 * La garde de l'API : null (passe) ou [code HTTP, réponse]. `$service` : route d'intégration avec le bon jeton de
 * service. Le refus dit au navigateur où se connecter.
 */
function accesRefus(string $method, string $path, bool $service = false): ?array
{
    // Une requête de Trooper (en-tête X-Trooper-Jeton, shared/src/trooper_service.php) : son jeton SEUL décide, jamais un
    // cookie ni une session. Seule la garde du routeur, après son jeton et sa route, la laisse passer ($service).
    if (function_exists('trooperRequete') && trooperRequete()) { return $service ? null : trooperFerme(); }
    if ($service || accesHorloge($path) || accesRecette()) { return null; }
    if (accesMode() === 'ouvert') {
        // Les magasins (18/12/2026) : quand le Pilotage exige leur connexion, une route de magasin (hors appareils
        // installés) demande une session — celle du magasin (son magasin seulement) ou celle du siège (tous).
        if (accesRouteFranchise($path, $method) && !accesRouteAppareil($path, $method) && accesMagasinsExige()) {
            $id = accesIdentite();
            // La tablette du poste lit les manuels du catalogue avec le jeton de son appareil (18/12/2026).
            if ($id === null && accesCatalogueTablette($path, $method)) { return null; }
            if ($id === null) { return [401, ['error' => 'auth', 'connexion' => 'magasin', 'message' => 'Connectez-vous : téléphone, PIN et code reçu par SMS.']]; }
            return $id['role'] === 'siege' ? null : accesRefusMagasin($id);
        }
        // Siège seulement (12/12/2026) : dès qu'un administrateur de la connexion commune existe, les routes du siège
        // demandent une session ; celles des magasins restent ouvertes, comme depuis le 13/11/2026.
        if (function_exists('connexionFermeture') && connexionFermeture() && !accesRouteFranchise($path, $method)) {
            $id = accesIdentite();
            if (($id['role'] ?? '') !== 'siege') { return [401, ['error' => 'auth', 'connexion' => 'acces', 'message' => 'Connectez-vous avec votre téléphone.']]; }
            return accesRefusPortail($id, $path, $method);
        }
        return authEnabled() && !authOk() ? [401, ['error' => 'auth', 'setup' => authIsSetup()]] : null;
    }
    $id = accesIdentite();
    if ($id === null) { return [401, ['error' => 'auth', 'connexion' => 'acces', 'message' => 'Connectez-vous : mot de passe du siège, ou téléphone et PIN du magasin.']]; }
    if ($id['role'] === 'siege') { return accesRefusPortail($id, $path, $method); }
    if (!accesRouteFranchise($path, $method)) {
        return [403, ['error' => 'acces', 'message' => 'Cet écran est réservé au siège.']];
    }
    return accesRefusMagasin($id);
}

/** Les magasins d'une requête d'un franchisé : seulement les siens. */
function accesRefusMagasin(array $id): ?array
{
    // Un magasin illisible (décimal, booléen, objet, chaîne vide…) ou une clé voisine : refusé, jamais ignoré
    // (05/12/2026, audit complet, part 9, B1 et A6).
    $demandes = accesMagasinsDemandes($illisible);
    if ($illisible !== null) {
        return [400, ['error' => 'acces', 'message' => 'Magasin illisible (« ' . mb_substr($illisible, 0, 40) . ' ») : un numéro de magasin est attendu.']];
    }
    foreach ($demandes as $s) {
        if (!in_array((string) $s, $id['shops'] ?? [], true)) {
            return [403, ['error' => 'acces', 'message' => 'Ce magasin n’est pas sur votre session.', 'shops' => $id['shops']]];
        }
    }
    return null;
}

/** Un consultant connecté par téléphone n'ouvre que les portails cochés dans la matrice (Formation, Commercial, Pilotage). */
function accesRefusPortail(array $id, string $path, string $method = 'GET'): ?array
{
    if (($id['source'] ?? '') !== 'telephone' || !function_exists('connexionPortailDe')) { return null; }
    $p = connexionPortailDe($path);
    // « commun » (17/12/2026) : les compteurs des écrans, ouverts à toute identité du siège, quel que soit son portail.
    if ($p === 'commun') { return null; }
    $ps = (array) ($id['portails'] ?? []);
    if (in_array($p, $ps, true)) { return null; }
    // Ouvertures (16/12/2026) se sert des écrans pré-ouverture de l'application de Formation : il lit tout /formation/,
    // mais n'écrit que ce que ces écrans écrivent (référentiel, examens, compétences) — ni le manuel, ni les SOP, ni les
    // tablettes, ni la médiathèque, ni les imports du référentiel, qui restent à Formation.
    if ($p === 'formation' && in_array('ouvertures', $ps, true)
        && (in_array(strtoupper($method), ['GET', 'HEAD'], true) || accesEcritureOuvertures($path))) { return null; }
    return [403, ['error' => 'portail', 'portail' => $p, 'message' => 'Vous n’avez pas accès à ce portail.']];
}

/** Les écritures de /formation/ permises au portail Ouvertures : celles des écrans pré-ouverture. */
function accesEcritureOuvertures(string $path): bool
{
    if (preg_match('#^/formation/ref/importer#', $path)) { return false; }
    return preg_match('#^/formation/(ref|examens|competences?)(/|$)#', $path) === 1;
}

/**
 * Les routes /acces/* (ouvertes : la page de connexion les appelle avant toute session) :
 *   GET  /acces/config     ce que la page propose (mot de passe du siège créé ?, magasins, console disponible ?)
 *   GET  /acces/moi        qui est connecté (la garde des pages, assets/js/garde.js) ; `cockpit` : l'adresse du
 *                          cockpit (accesCockpit), où la garde trouve la connexion et le dashboard
 *   POST /acces/siege      {motDePasse} — la connexion du siège
 *   POST /acces/siege/creer {telephone, motDePasseErp, motDePasse} — créer ou réinitialiser le mot de passe du siège
 *   POST /acces/magasin/telephone|code|sms — la connexion d'un magasin par TF Buddy (src/acces_magasin.php, 18/12/2026)
 *   POST /acces/magasin    l'ancien code du magasin : 410, retiré le 18/12/2026
 *   POST /acces/sortir     — fermer la session (siège, magasin, et l'identité de console gardée)
 *   GET|POST /acces/codes  les codes des magasins : 410, retirés le 18/12/2026
 */
function accesRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/acces/')) { return null; }
    if (function_exists('connexionRoute') && ($r = connexionRoute($method, $path)) !== null) { return $r; }
    if (function_exists('amgRoute') && ($r = amgRoute($method, $path)) !== null) { return $r; }
    $ouvert = accesMode() === 'ouvert';
    if ($method === 'GET' && $path === '/acces/config') {
        $mags = [];
        foreach (accesMagasins() as $id => $nom) { $mags[] = ['id' => (string) $id, 'nom' => $nom]; }
        return ['mode' => accesMode(), 'motDePasse' => authIsSetup(), 'magasins' => $mags,
            'console' => accesConsoleDispo() ? accesConsolePublique() : null,
            // La connexion commune (12/12/2026) : l'ancien mot de passe du siège est-il encore proposé ?
            'telephoneSeule' => function_exists('connexionTelephoneSeule') && connexionTelephoneSeule()];
    }
    if ($method === 'GET' && $path === '/acces/moi') {
        // `portails` (12/12/2026) : les portails (Marketing, Recrutement, Formation, Pilotage, Agents IA), pour le siège seulement (un magasin n'en a pas à choisir).
        // `siege` (12/12/2026) : une identité du siège est là (téléphone ou ancien mot de passe) ; une page du siège
        // (garde.js, data-siege="1") repart sinon vers la connexion — dès qu'un administrateur de la matrice existe.
        // `portails` : ceux que la matrice permet à ce compte (tous pour l'ancien mot de passe du siège).
        $id = accesIdentite();
        $fermee = function_exists('connexionFermeture') && connexionFermeture();
        $siege = ($id['role'] ?? '') === 'siege';
        $tel = ($id['source'] ?? '') === 'telephone';
        // `magasinExige` (18/12/2026) : une page de magasin (le dashboard) repart vers la connexion sans session.
        // `tablette` (18/12/2026) : un appareil de la tablette du poste est ouvert dans ce navigateur (jeton du PIN du
        // magasin) ; le catalogue de formation s'ouvre alors sans la connexion du magasin (garde.js, data-tablette).
        $plus = ['cockpit' => accesCockpit(), 'fermeture' => $fermee, 'siege' => $siege || ($ouvert && !$fermee), 'magasinExige' => accesMagasinsExige(),
            'tablette' => function_exists('tabAppareil') && tabAppareil() !== null,
            'compte' => $tel ? ['nom' => $id['nom'], 'portails' => $id['portails'], 'admin' => $id['admin']] : null];
        if ($siege || ($ouvert && !$fermee)) { $plus['portails'] = $tel ? connexionPortailsDe($id['compte']) : accesPortails(); }
        if ($ouvert && !$siege && ($id['role'] ?? '') !== 'franchise') {
            return ['mode' => 'ouvert', 'connecte' => true, 'role' => 'siege', 'nom' => 'Banc', 'shops' => null, 'source' => 'ouvert'] + $plus;
        }
        if ($id === null) { return ['mode' => 'console', 'connecte' => false] + $plus; }
        return ['mode' => $ouvert ? 'ouvert' : 'console', 'connecte' => true] + array_intersect_key($id, array_flip(['role', 'source', 'nom', 'shops', 'bo', 'csrf']))
            + ['console' => $id['source'] === 'console' ? accesConsolePublique() : null] + $plus;
    }
    $b = $method === 'POST' ? body() : [];
    if ($method === 'POST' && $path === '/acces/siege') {
        if (!authIsSetup()) { http_response_code(409); return ['error' => 'Le mot de passe du siège n’est pas encore créé.']; }
        if (accesFreine('siege')) { http_response_code(429); return ['error' => 'Trop d’essais. Réessayez dans un quart d’heure.']; }
        if (!password_verify((string) ($b['motDePasse'] ?? ''), (string) authHash())) {
            accesEchec('siege');
            http_response_code(401);
            return ['error' => 'Mot de passe incorrect.'];
        }
        authIssue();
        return ['ok' => true];
    }
    if ($method === 'POST' && $path === '/acces/siege/creer') {
        if (accesFreine('preuve')) { http_response_code(429); return ['error' => 'Trop d’essais. Réessayez dans un quart d’heure.']; }
        if (!accesPreuveErp((string) ($b['telephone'] ?? ''), (string) ($b['motDePasseErp'] ?? ''))) {
            accesEchec('preuve');
            http_response_code(403);
            return ['error' => 'Ce n’est pas le compte ERP du cockpit (« Mon compte ») : téléphone ou mot de passe différent.'];
        }
        $pw = (string) ($b['motDePasse'] ?? '');
        if (mb_strlen($pw) < 10) { http_response_code(422); return ['error' => 'Le mot de passe du siège : 10 caractères au moins.']; }
        $existait = authIsSetup();
        // Un nouveau secret de session : réinitialiser ferme toutes les sessions ouvertes (siège et magasins).
        if ($existait) { Db::exec('UPDATE ceo_app_setting SET value = ? WHERE `key` = ?', [json_encode(bin2hex(random_bytes(32))), 'authSecret']); }
        Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            ['authPasswordHash', json_encode(password_hash($pw, PASSWORD_DEFAULT))]);
        journalAdd('Système', 'Sécurité', null, $existait ? 'Mot de passe du siège réinitialisé (preuve : compte ERP du cockpit)' : 'Mot de passe du siège créé (preuve : compte ERP du cockpit)');
        authIssue();
        return ['ok' => true];
    }
    // L'ancien code du magasin (13/11/2026) est retiré le 18/12/2026 : un magasin se connecte par TF Buddy.
    if ($path === '/acces/magasin' || $path === '/acces/codes') {
        http_response_code(410);
        return ['error' => 'Le code du magasin est retiré : le magasin se connecte avec le téléphone et le PIN de TF Buddy, puis le code reçu par SMS.'];
    }
    if ($method === 'POST' && $path === '/acces/sortir') {
        accesOublier();
        authClear();
        if (function_exists('connexionPdo')) { try { erpc_sortir(connexionPdo()); } catch (Throwable $e) { /* rien à fermer */ } }
        if (function_exists('amgFermerCourante')) { amgFermerCourante('deconnexion'); }
        accesCookie(ACCES_COOKIE_MAGASIN, '', time() - 3600, 'Strict');
        return ['ok' => true];
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
