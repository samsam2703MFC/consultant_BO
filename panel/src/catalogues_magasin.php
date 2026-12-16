<?php
declare(strict_types=1);

/**
 * « Mon catalogue » du dashboard magasin (14/11/2026, Sam : « dans le dashboard, un module où les franchisés peuvent
 * créer leur catalogue, sous contrainte »).
 *
 * Les catalogues vivent dans le portail MARKETING (dépôt marketing, module Catalogues) : le cockpit n'en garde rien,
 * il ne lit aucune table `mar_`. Il RELAIE les gestes du dashboard à l'API d'intégration du Marketing
 * (docs/PORTAILS.md, « Entre portails ») :
 *   {mar_api_url}/v1/integration/marketing/shops/{shopId}/…   en-tête X-Service-Token = erp_jeton_service
 * où `shopId` est l'identifiant de caisse ERP de la boutique — celui des magasins du cockpit (table `shops`, ep_stores).
 *
 * Le jeton de service ne quitte jamais le serveur. La boutique n'est jamais prise dans le corps : elle est celle de la
 * SESSION (src/acces.php). Un magasin ou un franchisé n'a que les siens (un seul : il n'a rien à dire ; plusieurs :
 * `?shop=` choisit parmi eux, accesRefus refuse les autres) ; le siège (ou l'accès « ouvert ») désigne le magasin
 * regardé par `?shop=`, comme pour tous les écrans du dashboard.
 *
 * Toutes les contraintes (produits vendus par la boutique, ses prix, couverture et dernière page de la charte, 8 à 16
 * pages par 2, six mises en page dont les présentations de gamme et les grandes vignettes 2 × 2, gabarits A · B · C,
 * en-tête titre · bandeau · grande illustration, une page par catégorie ajoutée, place libre — photo de la
 * médiathèque du réseau ou de la boutique, ou illustration —, source gamme ou choix) sont appliquées par le Marketing : ses réponses — succès ou erreurs
 * `{success:false, error:{code, message, details}}` — repartent telles quelles, avec leur code HTTP.
 *
 * Routes du cockpit (sous /dashboard, donc ouvertes aux sessions des magasins — ACCES_FRANCHISE) :
 *   GET    /dashboard/catalogues/produits                  → …/catalogue-products
 *   GET    /dashboard/catalogues/medias?page=&q=            → …/catalogue-media?perPage=24&page=&filter[name][like]=
 *          (les images de la médiathèque que la boutique peut mettre à la place libre d'une page : réseau et siennes)
 *   POST   /dashboard/catalogues/medias {name, contentBase64} → …/catalogue-media
 *          (une photo que la boutique importe, pour une page ou la vignette d'une promotion — 15/11/2026)
 *   GET    /dashboard/catalogues                           → …/catalogues?perPage=100&sort=-updatedAt
 *   POST   /dashboard/catalogues                           → …/catalogues
 *   GET    /dashboard/catalogues/{id}                      → …/catalogues/{id}
 *   PUT    /dashboard/catalogues/{id}                      → …/catalogues/{id}
 *   DELETE /dashboard/catalogues/{id}                      → …/catalogues/{id}
 *   GET    /dashboard/catalogues/{id}/document?lang=fr|nl  → …/catalogues/{id}/document
 *   POST   /dashboard/catalogues/{id}/impression {lang}    → …/catalogues/{id}/print-links
 *
 * L'assistant du franchisé (15/11/2026, client : « choix du catalogue, ensuite les gammes, la présentation, validation et
 * exportation PDF ») — pour un de MES catalogues ({base} = /dashboard/catalogues) ou un catalogue de la MARQUE préparé
 * pour ma boutique ({base} = /dashboard/catalogues/marque) :
 *   GET    {base}/{id}/verifications?lang=           → …/{catalogues|brand-catalogues}/{id}/checks (les points à voir)
 *   PUT    {base}/{id}/verifications/{code} {seen}   → …/{id}/checks/{code}
 *   POST   {base}/{id}/imprime {quantity}            → …/{id}/prints (« Marquer imprimé · N ex. », charte figée)
 *   GET    {base}/{id}/lien                          → …/{id}/public-links (le lien permanent du catalogue en ligne)
 *   POST   {base}/{id}/lien                          → …/{id}/public-links (« Nouveau lien » : l'ancien est révoqué)
 * Les catalogues de la marque reçus :
 *   GET    /dashboard/catalogues/marque              → …/brand-catalogues?perPage=50
 *   GET    /dashboard/catalogues/marque/{id}[/document?lang=]
 *   PUT    /dashboard/catalogues/marque/{id}/reception {status: pris}   (« Le prendre tel quel »)
 *   POST   /dashboard/catalogues/marque/{id}/adaptation                 (« L'adapter à ma boutique » : une copie à moi)
 *   POST   /dashboard/catalogues/marque/{id}/impression {lang}          (lien d'impression de MA version)
 *
 * Le bon de commande (25/11/2026, client : « conditions par magasin – contenu exact de ce qu'il y a dans le catalogue »,
 * puis « cadre vide à remplir, délai boutique sous chaque catégorie ») :
 *   GET    /dashboard/catalogues/conditions          → …/order-conditions (mes conditions, une fois pour tous mes bons)
 *   PUT    /dashboard/catalogues/conditions          → …/order-conditions {minDelay, depositPct, holidayDeadlines, pickup,
 *                                                       delivery, note} (le Marketing valide : 422 champ nommé)
 *   GET    {base}/{id}/bon?lang=fr|nl                → …/{catalogues|brand-catalogues}/{id}/order-form (le bon composé)
 * Le PDF du bon : la page d'impression du Marketing, par le même lien signé que le catalogue (…/impression), avec
 * `&bon=fr,nl` (`&mode=printer` : traits de coupe).
 *
 * Le bon de la boutique (29/11/2026, Sam : « une entrée dans le rail : le franchisé choisit une ou deux langues, quels
 * produits du webshop, les données variables (heure de retrait…) ; logo de la boutique, QR vers son webshop obligatoire ») :
 *   GET    /dashboard/catalogues/bon                 → …/order-form (titre, langues, produits)
 *   PUT    /dashboard/catalogues/bon                 → …/order-form {title, langs, products}
 *   GET    /dashboard/catalogues/bon/document?lang=  → …/order-form/document (le bon composé : aperçu, avertissements)
 *   POST   /dashboard/catalogues/bon/impression {lang} → …/order-form/print-links (le lien de la page d'impression)
 *   POST   /dashboard/catalogues/bon/apercu?lang=   → …/order-form/previews (v1.27 : le brouillon composé, rien d'écrit)
 *   GET    /dashboard/catalogues/bon/produits        → …/catalogue-products?direct=1 (les produits à cocher, v1.28)
 *   GET    /dashboard/catalogues/carte-visite        → …/business-card (Marketing v1.33, 10/12/2026 : la carte de visite du
 *          magasin — ses coordonnées, son logo, les couleurs de la charte publiée ; Marketing › Cartes de visite)
 *   PUT    /dashboard/catalogues/carte-visite {logoMediaId?, options?} → …/business-card (son logo et, Marketing v1.34, ses
 *          choix de carte : couleur, police, illustration et sa place, lignes ; les seuls champs qu'il écrit d'ici)
 * Ses jours de retrait, son contact et son webshop (le QR) passent par …/conditions (pickupSlots, contact, webshopUrl).
 * Lecture directe (03/12/2026, Sam : « bon de commande : lecture directe dans les API, sans cache » ; Marketing v1.28) :
 * le Marketing lit TF Buddy à chaque appel du bon (produits, aperçu, bon composé, PDF), sans sa lecture gardée ni repli.
 * Le cockpit ne garde rien non plus : il relaie.
 *
 * Réglages (aucun écrit en dur) :
 *   - l'adresse de l'API du Marketing : `mar_api_url` d'erp_cles (portail commun, comme rec_api_url / pil_api_url ;
 *     ex. « https://<hôte>/marketing/api »), à défaut `marketingApi` de config/config.php ;
 *   - le jeton de service : `erp_jeton_service` d'erp_cles (le même que pour le Recrutement).
 */

/** `offers` ({type, id, on} : les promotions de TFBuddy cochées) et `showAvailability` (booléen) : 14/11/2026. */
const CM_CHAMPS_CREER = ['title', 'source', 'format', 'pageCount', 'langs', 'products', 'pages', 'offers', 'showAvailability'];
/** Les conditions du bon de commande que la boutique règle (25/11/2026). */
const CM_CHAMPS_CONDITIONS = ['minDelay', 'depositPct', 'holidayDeadlines', 'pickup', 'delivery', 'note', 'pickupSlots', 'contact', 'webshopUrl'];
/** Le bon de la boutique, hors de tout catalogue (Marketing v1.26, 29/11/2026) : son titre, ses langues, ses produits ;
 * avec ou sans la description du webshop sous chaque produit (`descriptions`, booléen, Marketing v1.32, 04/12/2026). */
const CM_CHAMPS_BON = ['title', 'langs', 'products', 'descriptions'];
/** L'attente des produits du bon (…/bon/produits) : le Marketing les lit dans TF Buddy en 22 à 25 s ; les autres appels
 *  gardent 25 s (05/12/2026, audit complet, part 8, B4). L'aperçu du bon (…/bon/apercu) fait la même lecture directe :
 *  il attend autant (09/12/2026 : à 25 s il tombait au bord du délai). Les produits de Mon catalogue (…/produits) aussi
 *  (10/12/2026), et tout ce que le Marketing compose à partir d'eux : la vérification d'un catalogue (…/verifications),
 *  son aperçu (…/document), son bon (…/bon) et le bon de la boutique (…/bon/document) (10/12/2026, Sam : « La vérification
 *  n'a pas pu être faite — Le Marketing ne répond pas »). */
const CM_DELAI_PRODUITS_BON = 45;
/** Gamme par gamme (Marketing v1.23, 27/11/2026) : `gammeBlocks`, `gammesOk`, `presentations` passent aussi (le
 * Marketing les valide ; le dashboard ne les envoie pas encore, il les garde en ne les envoyant pas). */
const CM_CHAMPS_MODIFIER = ['title', 'format', 'pageCount', 'langs', 'products', 'pages', 'status', 'printQty', 'offers', 'showAvailability', 'gammeBlocks', 'gammesOk', 'presentations', 'gammesSansPresentation'];

/** Une erreur au format du standard (celui du Marketing), pour ce que le cockpit dit lui-même. */
function cmErreur(int $http, string $code, string $message): array
{
    http_response_code($http);
    return ['success' => false, 'error' => ['code' => $code, 'message' => $message, 'details' => []], 'meta' => ['source' => 'cockpit']];
}

/**
 * Le début d'un corps reçu, lisible sur une ligne : sans balises, espaces resserrés, le jeton de service retiré, $max
 * caractères au plus.
 */
function cmExtrait(string $brut, string $jeton, int $max): string
{
    $t = $jeton !== '' ? str_replace($jeton, '[jeton]', $brut) : $brut;
    $t = mb_convert_encoding($t, 'UTF-8', 'UTF-8');
    $t = trim((string) preg_replace('/\s+/u', ' ', strip_tags($t)));
    return mb_strlen($t) > $max ? mb_substr($t, 0, $max) . '…' : $t;
}

/**
 * Le message d'une réponse du Marketing sans son enveloppe JSON, pour l'écran : ce qui est arrivé, dit en clair. Un 200
 * vide : le Marketing n'a pas pu écrire sa réponse (un JSON impossible à composer) ; un 200 qui n'est pas du JSON : son
 * début, pour que la cause se lise (un avertissement de PHP, une page au lieu de l'API).
 */
function cmReponseIllisible(int $code, string $cible, string $brut, string $jeton = ''): string
{
    // La carte de visite est du Marketing v1.33 : un Marketing plus ancien ne connaît pas la route (404 sans enveloppe).
    if ($code === 404 && $cible === '/business-card') { return 'Le Marketing n’a pas encore la carte de visite (v1.33) : mise à jour à déployer.'; }
    if ($code === 404) { return 'L’adresse du Marketing (mar_api_url) ne mène pas à son API : réponse 404 sans contenu.'; }
    $extrait = cmExtrait($brut, $jeton, 140);
    if ($extrait === '') {
        return 'Le Marketing a répondu sans contenu (HTTP ' . $code . ') : sa réponse n’a pas pu être écrite. Prévenez le siège, le détail est dans son journal.';
    }
    return 'Réponse illisible du Marketing (HTTP ' . $code . ') : « ' . $extrait . ' ». Prévenez le siège.';
}

/** L'adresse de l'API du Marketing (sans barre finale, se terminant par /api), ou '' si elle n'est pas réglée. */
function cmAdresseMarketing(): string
{
    $v = erpCle('mar_api_url');
    if ($v === '') { $v = trim((string) (Db::config()['marketingApi'] ?? '')); }
    $v = rtrim($v, '/');
    if ($v === '' || !preg_match('#^https?://[^/\s]+#i', $v)) { return ''; }
    // On accepte l'adresse du module (« …/marketing ») comme celle de son API (« …/marketing/api »).
    return preg_match('#/api$#', $v) ? $v : $v . '/api';
}

/**
 * La boutique de la session : [identifiant ERP, null] ou [null, réponse d'erreur]. Jamais le corps de la requête.
 */
function cmBoutique(): array
{
    $demande = isset($_GET['shop']) ? trim((string) $_GET['shop']) : '';
    $id = accesMode() === 'ouvert' ? null : accesIdentite();
    $siens = $id === null ? null : ($id['shops'] ?? null);
    if (is_array($siens)) {
        // Un magasin ou un franchisé : ses magasins seulement (accesRefus a déjà refusé un autre ?shop=).
        if ($demande === '') {
            if (count($siens) !== 1) { return [null, cmErreur(422, 'VALIDATION_FAILED', 'Choisissez le magasin.')]; }
            $demande = (string) $siens[0];
        }
        if (!in_array($demande, array_map('strval', $siens), true)) {
            return [null, cmErreur(403, 'PERM_SHOP_FORBIDDEN', 'Ce magasin n’est pas sur votre session.')];
        }
    } elseif ($demande === '') {
        return [null, cmErreur(422, 'VALIDATION_FAILED', 'Magasin attendu (?shop=).')];
    }
    if (!ctype_digit($demande) || (int) $demande <= 0) { return [null, cmErreur(422, 'VALIDATION_FAILED', 'Identifiant de magasin invalide.')]; }
    return [(int) $demande, null];
}

/**
 * Un appel au Marketing : [code HTTP, corps décodé ou null, texte brut]. Code 0 : injoignable. Même serveur : si
 * l'adresse publique ne répond pas (NAT en épingle), un second essai résout le nom en local (comme erpLireRecrutement).
 * `$delai` : l'attente de la réponse, en secondes (25 ; 45 pour les produits du bon, B4 du 05/12/2026, son aperçu et les
 * produits de Mon catalogue).
 * Le second essai ne part que si le premier n'a rien envoyé (pas de connexion) : une requête envoyée et restée sans
 * réponse n'est jamais renvoyée (une écriture depuis le 05/12/2026, une lecture depuis le 10/12/2026). 4e valeur : la
 * requête est-elle partie (05/12/2026, audit
 * complet, part 8).
 */
function cmAppel(string $url, string $methode, ?array $corps, string $jeton, int $delai = 25): array
{
    $essai = static function (array $opts = []) use ($url, $methode, $corps, $jeton, $delai): array {
        $ch = curl_init($url);
        $h = ['Accept: application/json', 'X-Service-Token: ' . $jeton];
        // Les dessins du document (en-tête, repli des vignettes) sont des adresses absolues que le Marketing compose avec
        // l'hôte qu'il voit : l'appel interne lui montrerait 127.0.0.1, que le navigateur ne joint pas. On lui passe celui
        // de la page du dashboard (MediaService::publicUrl lit X-Forwarded-Host).
        $hote = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if (preg_match('/^[A-Za-z0-9.-]+(:\d+)?$/', $hote) === 1) { $h[] = 'X-Forwarded-Host: ' . $hote; }
        $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $delai, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_CUSTOMREQUEST => $methode,
            CURLOPT_FOLLOWLOCATION => false];
        if ($corps !== null) {
            $h[] = 'Content-Type: application/json';
            $o[CURLOPT_POSTFIELDS] = json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $o[CURLOPT_HTTPHEADER] = $h;
        curl_setopt_array($ch, $opts + $o);
        $brut = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        // Partie : la connexion était faite et la requête prête à l'envoi (sinon rien n'a quitté le serveur).
        $parti = (float) curl_getinfo($ch, CURLINFO_PRETRANSFER_TIME) > 0;
        curl_close($ch);
        return [$code, is_string($brut) ? $brut : '', $parti];
    };
    [$code, $brut, $parti] = $essai();
    // Le second essai ne part que si rien n'est parti (pas de connexion : le NAT en épingle). Une lecture partie et restée
    // sans réponse n'est pas refaite : le Marketing l'a reçue, il est lent, pas injoignable, et un second délai porterait
    // l'attente à 90 s, au-delà des 60 s du serveur web (10/12/2026).
    if ($code === 0 && !$parti) {
        $p = parse_url($url);
        $hote = (string) ($p['host'] ?? '');
        $port = (int) ($p['port'] ?? (($p['scheme'] ?? '') === 'https' ? 443 : 80));
        if ($hote !== '' && !filter_var($hote, FILTER_VALIDATE_IP) && $hote !== 'localhost') {
            [$code, $brut, $parti] = $essai([CURLOPT_RESOLVE => ["$hote:$port:127.0.0.1"]]);
        }
    }
    $j = $brut !== '' ? json_decode($brut, true) : null;
    return [$code, is_array($j) ? $j : null, $brut, $parti];
}

/**
 * Ne garde du corps que les champs que le Marketing accepte d'une boutique (jamais une boutique, jamais un prix). Les
 * pages intérieures (`pages`) partent telles quelles — {layout, category, product, template, gamme, text, textNl, filler, header,
 * script, fillerMediaId} : le Marketing les valide champ par champ (422 nommé), y compris la photo d'une autre boutique
 * (`product` : le produit d'une pleine page, `layout: pleine`, 17/11/2026). Les
 * promotions cochées (`offers` : [{type, id, on, mediaId}] — `mediaId` : l'image de la médiathèque de la vignette) et `showAvailability` aussi : une promotion que TFBuddy ne rend pas
 * pour la boutique (celle d'une autre, finie, inconnue) est refusée par le Marketing (422 `offers[i].id`).
 */
function cmCorps(array $champs): array
{
    $b = body();
    return array_intersect_key($b, array_flip($champs));
}

/**
 * L'appel enregistre-t-il quelque chose au Marketing ? Tout sauf un GET — et sauf l'aperçu du bon
 * (`POST …/order-form/previews`), composé sans rien garder.
 */
function cmEcrit(string $method, string $cible): bool
{
    return $method !== 'GET' && $cible !== '/order-form/previews' && !preg_match('#^/catalogues/\d+/previews$#', $cible);
}

/**
 * Le Marketing n'a rien répondu (code 0) : [code d'erreur, message]. Une écriture PARTIE a pu se faire (« issue
 * incertaine », jamais renvoyée). L'aperçu du bon, parti et resté sans réponse, n'a rien enregistré : « n'a pas répondu à
 * temps », l'écran propose « Réessayer » (09/12/2026, Sam, maquette `docs/maquettes/bon-apercu-sans-reponse` : il lisait
 * « l'enregistrement a pu se faire » sous un aperçu). Le reste (une lecture, ou rien n'est parti) : « ne répond pas ».
 *
 * @return array{0:string, 1:string}
 */
function cmSansReponse(string $method, string $cible, bool $parti): array
{
    if ($parti && cmEcrit($method, $cible)) {
        return ['ISSUE_INCERTAINE', 'Le Marketing n’a pas répondu : l’enregistrement a pu se faire. Relisez la page avant de recommencer.'];
    }
    if ($parti && $method !== 'GET') {
        return ['DEPENDENCY_UNAVAILABLE', 'Le Marketing n’a pas répondu à temps.'];
    }
    return ['DEPENDENCY_UNAVAILABLE', 'Le Marketing ne répond pas. Réessayez dans un instant ; si cela dure, prévenez le siège.'];
}

/** Les routes /dashboard/catalogues* : la réponse (tableau), ou null si la route n'est pas la sienne. */
function cmRoute(string $method, string $path): ?array
{
    if ($path !== '/dashboard/catalogues' && !str_starts_with($path, '/dashboard/catalogues/')) { return null; }
    $suite = substr($path, strlen('/dashboard/catalogues'));

    // La route d'abord (une adresse inconnue reste un 404, réglages ou pas).
    $cible = null; $corps = null; $requete = []; $delai = 25;
    if ($suite === '/produits' && $method === 'GET') {
        // Les produits de Mon catalogue : la même lecture directe de TF Buddy que ceux du bon (Marketing, sans cache depuis
        // le 02/12/2026), 22 à 25 s : à 25 s ils tombaient au bord du délai (10/12/2026, « Le Marketing ne répond pas »).
        $cible = '/catalogue-products';
        $delai = CM_DELAI_PRODUITS_BON;
    } elseif ($suite === '/medias' && $method === 'GET') {
        // Les images de la place libre : le Marketing ne rend que celles du réseau et de la boutique du chemin.
        $cible = '/catalogue-media';
        $page = (string) ($_GET['page'] ?? '1');
        $requete = ['page' => ctype_digit($page) && (int) $page > 0 ? (int) $page : 1, 'perPage' => 24];
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
        if ($q !== '') { $requete['filter'] = ['name' => ['like' => $q]]; }
    } elseif ($suite === '/medias' && $method === 'POST') {
        // Une photo importée par la boutique (15/11/2026) : dans la médiathèque du Marketing, rangée à SA boutique.
        $cible = '/catalogue-media';
        $b = body();
        $corps = ['name' => mb_substr(trim((string) ($b['name'] ?? '')), 0, 120), 'contentBase64' => (string) ($b['contentBase64'] ?? '')];
    } elseif ($suite === '/bon/produits' && $method === 'GET') {
        // Les produits à cocher du bon : lus dans TF Buddy à l'instant (Marketing v1.28), comme ceux de Mon catalogue.
        $cible = '/catalogue-products';
        $requete = ['direct' => 1];
        // Le Marketing met 22 à 25 s à les lire dans TF Buddy : 45 s d'attente au lieu de 25 (05/12/2026, audit complet, part 8, B4).
        $delai = CM_DELAI_PRODUITS_BON;
    } elseif ($suite === '/bon' && in_array($method, ['GET', 'PUT'], true)) {
        $cible = '/order-form';
        if ($method === 'PUT') { $corps = cmCorps(CM_CHAMPS_BON); }
    } elseif ($suite === '/bon/document' && $method === 'GET') {
        $cible = '/order-form/document';
        $requete = ['lang' => ($_GET['lang'] ?? 'fr') === 'nl' ? 'nl' : 'fr'];
        $delai = CM_DELAI_PRODUITS_BON;   // composé à partir des produits lus dans TF Buddy à l'instant (10/12/2026)
    } elseif ($suite === '/bon/apercu' && $method === 'POST') {
        // L'aperçu du brouillon (Marketing v1.27) : composé sans rien enregistrer, lu dans TF Buddy à chaque appel (v1.28).
        $cible = '/order-form/previews';
        $delai = CM_DELAI_PRODUITS_BON;
        $requete = ['lang' => ($_GET['lang'] ?? 'fr') === 'nl' ? 'nl' : 'fr'];
        $corps = cmCorps(array_merge(CM_CHAMPS_BON, ['conditions']));
        if (isset($corps['conditions']) && is_array($corps['conditions'])) {
            $corps['conditions'] = array_intersect_key($corps['conditions'], array_flip(CM_CHAMPS_CONDITIONS));
        }
    } elseif ($suite === '/bon/impression' && $method === 'POST') {
        $cible = '/order-form/print-links';
        $corps = ['lang' => (body()['lang'] ?? 'fr') === 'nl' ? 'nl' : 'fr'];
    } elseif ($suite === '/carte-visite' && in_array($method, ['GET', 'PUT'], true)) {
        // La carte de visite du magasin (Marketing v1.33, 10/12/2026) : ses coordonnées, son logo, les couleurs publiées ;
        // il n'écrit que son logo (une image de …/medias, ou null) et ses choix de carte (v1.34), le reste se lit. Le
        // Marketing valide les choix (422, champ nommé) : le relais ne laisse passer que ces deux clés.
        $cible = '/business-card';
        if ($method === 'PUT') { $corps = cmCorps(['logoMediaId', 'options']); }
    } elseif ($suite === '/conditions' && in_array($method, ['GET', 'PUT'], true)) {
        $cible = '/order-conditions';
        if ($method === 'PUT') { $corps = cmCorps(CM_CHAMPS_CONDITIONS); }
    } elseif (preg_match('#^(/marque)?/(\d{1,10})/bon$#', $suite, $m) && $method === 'GET') {
        $cible = ($m[1] !== '' ? '/brand-catalogues/' : '/catalogues/') . $m[2] . '/order-form';
        $requete = ['lang' => ($_GET['lang'] ?? 'fr') === 'nl' ? 'nl' : 'fr'];
        $delai = CM_DELAI_PRODUITS_BON;   // composé à partir des produits lus dans TF Buddy à l'instant (10/12/2026)
    } elseif ($suite === '' && $method === 'GET') {
        $cible = '/catalogues';
        $requete = ['perPage' => 100, 'sort' => '-updatedAt'];
        $st = (string) ($_GET['statut'] ?? '');
        if (in_array($st, ['brouillon', 'pret', 'imprime'], true)) { $requete['filter[status][eq]'] = $st; }
    } elseif ($suite === '' && $method === 'POST') {
        $cible = '/catalogues'; $corps = cmCorps(CM_CHAMPS_CREER);
    } elseif (preg_match('#^/(\d{1,10})$#', $suite, $m) && in_array($method, ['GET', 'PUT', 'DELETE'], true)) {
        $cible = '/catalogues/' . $m[1];
        if ($method === 'PUT') { $corps = cmCorps(CM_CHAMPS_MODIFIER); }
    } elseif (preg_match('#^/(\d{1,10})/apercu$#', $suite, $m) && $method === 'POST') {
        // L'aperçu d'une modification (Marketing v1.35, 16/12/2026, maquette `docs/maquettes/catalogue-pages-libres`) : le
        // corps d'un PUT, le catalogue tel qu'il serait (le vrai nombre de pages d'un retrait), rien n'est enregistré.
        $cible = '/catalogues/' . $m[1] . '/previews';
        $corps = cmCorps(CM_CHAMPS_MODIFIER);
    } elseif (preg_match('#^/(\d{1,10})/document$#', $suite, $m) && $method === 'GET') {
        $cible = '/catalogues/' . $m[1] . '/document';
        $requete = ['lang' => ($_GET['lang'] ?? 'fr') === 'nl' ? 'nl' : 'fr'];
        $delai = CM_DELAI_PRODUITS_BON;   // composé à partir des produits lus dans TF Buddy à l'instant (10/12/2026)
    } elseif (preg_match('#^/(\d{1,10})/impression$#', $suite, $m) && $method === 'POST') {
        $cible = '/catalogues/' . $m[1] . '/print-links';
        $corps = ['lang' => (body()['lang'] ?? 'fr') === 'nl' ? 'nl' : 'fr'];
    } elseif ($suite === '/marque' && $method === 'GET') {
        $cible = '/brand-catalogues';
        $requete = ['perPage' => 50];
    } elseif (preg_match('#^/marque/(\d{1,10})$#', $suite, $m) && $method === 'GET') {
        $cible = '/brand-catalogues/' . $m[1];
    } elseif (preg_match('#^/marque/(\d{1,10})/document$#', $suite, $m) && $method === 'GET') {
        $cible = '/brand-catalogues/' . $m[1] . '/document';
        $requete = ['lang' => ($_GET['lang'] ?? 'fr') === 'nl' ? 'nl' : 'fr'];
        $delai = CM_DELAI_PRODUITS_BON;   // composé à partir des produits lus dans TF Buddy à l'instant (10/12/2026)
    } elseif (preg_match('#^/marque/(\d{1,10})/reception$#', $suite, $m) && $method === 'PUT') {
        $cible = '/brand-catalogues/' . $m[1] . '/reception';
        $corps = ['status' => (string) (body()['status'] ?? '')];
    } elseif (preg_match('#^/marque/(\d{1,10})/adaptation$#', $suite, $m) && $method === 'POST') {
        $cible = '/brand-catalogues/' . $m[1] . '/adaptations';
        $corps = [];
    } elseif (preg_match('#^/marque/(\d{1,10})/impression$#', $suite, $m) && $method === 'POST') {
        $cible = '/brand-catalogues/' . $m[1] . '/print-links';
        $corps = ['lang' => (body()['lang'] ?? 'fr') === 'nl' ? 'nl' : 'fr'];
    } elseif (preg_match('#^(/marque)?/(\d{1,10})/verifications$#', $suite, $m) && $method === 'GET') {
        $cible = ($m[1] !== '' ? '/brand-catalogues/' : '/catalogues/') . $m[2] . '/checks';
        $requete = ['lang' => ($_GET['lang'] ?? 'fr') === 'nl' ? 'nl' : 'fr'];
        $delai = CM_DELAI_PRODUITS_BON;   // composé à partir des produits lus dans TF Buddy à l'instant (10/12/2026)
    } elseif (preg_match('#^(/marque)?/(\d{1,10})/verifications/([a-z0-9-]{1,60})$#', $suite, $m) && $method === 'PUT') {
        $cible = ($m[1] !== '' ? '/brand-catalogues/' : '/catalogues/') . $m[2] . '/checks/' . $m[3];
        $corps = ['seen' => (body()['seen'] ?? null) === true];
    } elseif (preg_match('#^(/marque)?/(\d{1,10})/imprime$#', $suite, $m) && $method === 'POST') {
        $cible = ($m[1] !== '' ? '/brand-catalogues/' : '/catalogues/') . $m[2] . '/prints';
        $q = body()['quantity'] ?? null;
        $corps = ['quantity' => is_int($q) ? $q : (is_string($q) && ctype_digit($q) ? (int) $q : 0)];
    } elseif (preg_match('#^(/marque)?/(\d{1,10})/lien$#', $suite, $m) && in_array($method, ['GET', 'POST'], true)) {
        $cible = ($m[1] !== '' ? '/brand-catalogues/' : '/catalogues/') . $m[2] . '/public-links';
        if ($method === 'POST') { $corps = []; }
    } else {
        return cmErreur(404, 'RESOURCE_NOT_FOUND', 'Route inconnue.');
    }

    [$shop, $refus] = cmBoutique();
    if ($refus !== null) { return $refus; }

    $base = cmAdresseMarketing();
    if ($base === '') {
        return cmErreur(503, 'DEPENDENCY_UNAVAILABLE', 'L’adresse du Marketing n’est pas réglée (clé « mar_api_url » de la table des clés erp_cles). Le siège doit la renseigner.');
    }
    $jeton = erpCle('erp_jeton_service');
    if ($jeton === '') {
        return cmErreur(503, 'DEPENDENCY_UNAVAILABLE', 'Le jeton de service entre portails n’est pas réglé (clé « erp_jeton_service » de erp_cles). Le siège doit le renseigner.');
    }

    $url = $base . '/v1/integration/marketing/shops/' . $shop . $cible . ($requete ? '?' . http_build_query($requete) : '');
    [$code, $j, $brut, $parti] = cmAppel($url, $method, $corps, $jeton, $delai);
    if ($code === 0) {
        // Une écriture partie et restée sans réponse a pu être faite : jamais renvoyée, et l'écran le dit. L'aperçu du
        // bon n'enregistre rien : resté sans réponse, il le dit comme une lecture (cmSansReponse).
        [$quoi, $msg] = cmSansReponse($method, $cible, $parti);
        error_log('catalogues magasin : ' . ($quoi === 'ISSUE_INCERTAINE' ? 'écriture sans réponse du Marketing' : ($parti ? 'Marketing sans réponse dans le délai' : 'Marketing injoignable'))
            . ' (' . $method . ' ' . $cible . ')');
        return cmErreur(502, $quoi, $msg);
    }
    if ($code === 204) { http_response_code(200); return ['success' => true, 'data' => null, 'meta' => []]; }
    if (!is_array($j) || !array_key_exists('success', $j)) {
        // Le début de ce qui est arrivé va au journal (10/12/2026 : « Réponse illisible du Marketing (HTTP 200) » sans
        // rien d'autre, la cause ne se voyait nulle part).
        error_log('catalogues magasin : réponse illisible du Marketing, HTTP ' . $code . ' (' . $method . ' ' . $cible . ') : '
            . ($brut === '' ? 'corps vide' : cmExtrait($brut, $jeton, 300)));
        return cmErreur(502, 'DEPENDENCY_UNAVAILABLE', cmReponseIllisible($code, $cible, $brut, $jeton));
    }
    // Un 401 du Marketing vise le jeton de service du cockpit, pas la session du magasin : il repart en 502 (le
    // navigateur ne doit pas le prendre pour une déconnexion), son corps intact, le message précisé.
    if ($code === 401) {
        $j['error']['message'] = 'Le Marketing refuse le jeton de service du cockpit (' . (string) ($j['error']['code'] ?? '401')
            . ') : erp_jeton_service doit être le même des deux côtés. Prévenez le siège.';
        $code = 502;
    }
    // La réponse du Marketing repart telle quelle, avec son code — ses adresses de fichiers récrites pour le navigateur.
    http_response_code($code);
    if ($code >= 200 && $code < 300) {
        $j = cmAdressesPourLeNavigateur($j, cmBasePublique($base), cmCheminModule($base));
    }
    return $j;
}

/**
 * Le chemin du module sur le serveur, lu dans l'adresse de son API : « http://127.0.0.1/marketing/api » → « /marketing »
 * (vide si le module est à la racine de son hôte).
 */
function cmCheminModule(string $baseApi): string
{
    $chemin = (string) parse_url($baseApi, PHP_URL_PATH);
    return rtrim((string) preg_replace('#/api/?$#', '', $chemin), '/');
}

/**
 * L'adresse du Marketing telle que le NAVIGATEUR du dashboard la joint : le schéma et l'hôte de la page du dashboard
 * (même serveur), puis le chemin du module. '' si l'hôte de la requête est illisible.
 */
function cmBasePublique(string $baseApi): string
{
    $hote = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (preg_match('/^[A-Za-z0-9.-]+(:\d+)?$/', $hote) !== 1) { return ''; }
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    return ($https ? 'https' : 'http') . '://' . $hote . cmCheminModule($baseApi);
}

/**
 * Les adresses des fichiers du Marketing (dessins de saison et de famille, logo, photos de sa médiathèque, lien
 * d'impression) récrites vers l'adresse que le navigateur joint (29/11/2026, Sam : la couverture de « Fêtes de fin
 * d'année », l'illustration d'Épiphanie et les pictogrammes des pages manquaient au dashboard de Corbais, pas dans le
 * Marketing). Le Marketing compose ces adresses avec ce que LUI voit de l'appel du cockpit (le schéma de l'appel
 * interne, l'hôte passé en X-Forwarded-Host, le chemin de mar_api_url, ou son « Adresse publique du module ») : l'une
 * de ces pièces peut ne pas valoir pour le navigateur (https sur une adresse IP servie en http, un autre nom, un autre
 * chemin), alors que l'écran du Marketing, lui, prend ses dessins par un chemin relatif et ne voit rien.
 *
 * La base fausse se lit sur un dessin de la réponse (`drawing` = « img/print/noel.png » et `drawingUrl` = sa base +
 * « /img/print/noel.png ») ; toute adresse qui commence par elle passe sur `$bonne`. Sans dessin (la liste de la
 * médiathèque), une adresse sous le chemin du module (« …/marketing/… ») change de schéma et d'hôte. Les photos du
 * webshop (R2, un autre hôte) et tout le reste ne bougent pas.
 *
 * @param array<mixed> $j
 * @return array<mixed>
 */
function cmAdressesPourLeNavigateur(array $j, string $bonne, string $chemin): array
{
    if ($bonne === '') { return $j; }
    $fausses = [];
    $relever = static function ($v) use (&$relever, &$fausses): void {
        if (!is_array($v)) { return; }
        foreach (['drawing' => 'drawingUrl'] as $rel => $abs) {
            $r = $v[$rel] ?? null; $a = $v[$abs] ?? null;
            if (is_string($r) && $r !== '' && !preg_match('#^[a-z]+:#i', $r) && is_string($a) && preg_match('#^https?://#i', $a)) {
                $fin = '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($r, '/'))));
                if (str_ends_with($a, $fin) && strlen($a) > strlen($fin)) { $fausses[substr($a, 0, -strlen($fin))] = true; }
            }
        }
        foreach ($v as $x) { $relever($x); }
    };
    $relever($j);
    unset($fausses[$bonne]);
    $sousModule = $chemin !== '' ? '~^https?://[^/?#]+' . preg_quote($chemin, '~') . '(?=/)~i' : null;
    $recrire = static function ($v) use (&$recrire, $fausses, $bonne, $sousModule) {
        if (is_array($v)) { foreach ($v as $k => $x) { $v[$k] = $recrire($x); } return $v; }
        if (!is_string($v) || !preg_match('#^https?://#i', $v)) { return $v; }
        foreach (array_keys($fausses) as $f) {
            if (str_starts_with($v, $f . '/')) { return $bonne . substr($v, strlen($f)); }
        }
        return $sousModule !== null ? (string) preg_replace_callback($sousModule, static fn (): string => $bonne, $v, 1) : $v;
    };
    return $recrire($j);
}
