<?php
declare(strict_types=1);

/**
 * Le community manager du dashboard magasin (cockpit, consultant_BO `panel/`) — 09/12/2026, maquette
 * `panel/docs/maquettes/assistant-cm-posts` validée par Sam : « l'agent doit être capable de créer des posts en nombre, de
 * les poster », « bloqué sur le shop en question et les directives de la marque ».
 *
 * Dans l'Assistant IA du dashboard, le community manager propose un lot de posts et le franchisé les programme d'un clic,
 * sans quitter sa page. Le cockpit ne lit ni n'écrit les tables du module : il passe par ces trois routes, de serveur à
 * serveur (jeton de service de l'ERP, `X-Service-Token`), pour la boutique de SA session, qu'il a vérifiée :
 *
 *   GET  /integration/franchise/calendrier?shop=   les trois semaines, les places de chaque semaine, les règles du réseau
 *   POST /integration/franchise/propositions       un post par jour, proposé par Troop, relu, et dessiné ICI
 *   POST /integration/franchise/posts              le lot programmé, post par post, par la route des franchisés
 *   POST /integration/franchise/affiches           une affiche de Troop déclinée en post 4:5, programmée par « Avec Trooper »
 *   GET  /integration/franchise/produits?shop=     les produits de la gamme en cours et des campagnes du réseau (10/12/2026)
 *   POST /integration/franchise/prets              des posts prêts, sans jour, pour les produits cochés : par règles, sans IA
 *   POST /integration/franchise/apercus            un post relu et redessiné (un autre fond, un autre jour, le tiroir)
 *   GET  /integration/franchise/pub-options?shop=  les budgets d'un dark post, ceux de Troop (« Avec Trooper »)
 *
 * Les posts prêts (maquette consultant_BO panel/docs/maquettes/posts-variations, option A : « Code A as drawn ») : le
 * franchisé coche des produits de la gamme en cours ou d'une campagne du réseau (rien d'autre), le serveur prépare pour
 * chacun une à trois variations (modèle du réseau × fond du visuel), puis le franchisé les pose au calendrier, règle
 * chacun et les programme ensemble par `posts`, en post ou en dark post (une publicité seule, pas sur le mur :
 * src/pubposts.php). Le texte reste celui du modèle.
 *
 * Un autre produit (12/12/2026, maquette consultant_BO panel/docs/maquettes/posts-autres-produits, Sam : « Coder liste chat
 * brief », « si c'est en webshop, c'est dans la gamme ») : tout produit au webshop de la boutique peut aussi être mis en
 * avant. `produits` le rend en sources `webshop`, une par groupe de catégorie (Viennoiserie, Boulangerie…), les plus
 * vendus d'abord (ventes des 28 derniers jours, `rang`), et les meilleures ventes (`meilleures`) ; `prets` prend aussi
 * `gammes` (des sources : un post « La gamme » avec leurs trois produits les plus vendus).
 *
 * Le brief (10/12/2026, maquette consultant_BO panel/docs/maquettes/assistant-cm-brief, « Code avec les recos ») : le
 * calendrier dit les mises en page qu'il peut choisir (`styles` : celles de SOC_VA_MISES sauf « La gamme »), les buts et les modèles de brief du réseau (`briefs`, réglage
 * `cm_briefs`) ; `propositions` reçoit le brief (but, produits de la gamme ou des campagnes, avec ou sans prix, promotion,
 * styles), relu par `sfCmBrief` (src/assistant.php). Chaque proposition porte sa mise en page (`mise`), les autres
 * produits d'une sélection (`autres`) et `sansPrix` : le visuel sans pastille, le texte du modèle sans son prix.
 *
 * Plus strict que l'espace boutique :
 *  - le texte est celui du modèle (jamais « Avec Trooper », ni un modèle à photo déposée : `sfCmModeles`) ;
 *  - le visuel est dessiné par le serveur (`src/visuel.php`) à partir du modèle et du catalogue : rien ne vient de
 *    l'écran qu'une proposition (jour, heure, modèle, produit, remise, offre, période, phrase), relue ici
 *    (`sfCmNormaliser`) avant d'être programmée ;
 *  - chaque post passe par `sfPostCreer` : délai, horizon, jours, heures, quota de la semaine, bornes de la remise,
 *    validation du réseau si elle est exigée. Il compte au quota comme un post fait dans l'espace boutique.
 * Un post refusé par une règle est dit pour lui seul ; les autres partent. Rejoué, un lot ne crée rien en double.
 */

const SF_AB_APERCU = 540;   // la largeur de l'aperçu rendu au cockpit (le post, lui, garde le visuel entier)

function sfAbRoute(string $method, string $path): ?array
{
    if (!preg_match('#^/integration/franchise/(calendrier|propositions|posts|affiches|films|produits|prets|apercus|pub-options|illustrations|mois|annonces)$#', $path, $m)) { return null; }
    socInstall();
    sfJetonServiceExige();
    $lecture = in_array($m[1], ['calendrier', 'produits', 'pub-options', 'illustrations'], true);
    if ($method !== ($lecture ? 'GET' : 'POST')) { throw new HttpError(405, 'méthode : ' . ($lecture ? 'GET' : 'POST')); }
    $b = $lecture ? [] : body();
    $shop = sfAbBoutique($lecture ? ($_GET['shop'] ?? '') : ($b['shop'] ?? ''));
    return [200, match ($m[1]) {
        'calendrier' => sfAbCalendrier($shop),
        'propositions' => sfAbProposer($shop, $b),
        'posts' => sfAbProgrammer($shop, $b),
        'affiches' => sfAbAffiche($shop, $b),
        'films' => sfAbFilm($shop, $b),
        'produits' => sfAbProduits($shop),
        'prets' => sfAbPrets($shop, $b),
        'apercus' => sfAbApercuPost($shop, $b),
        'pub-options' => sfAbPub($shop),
        'illustrations' => sfAbIllustrations($shop, (string) ($_GET['produit'] ?? '')),
        // Les posts du mois (12/12/2026, src/agentmois.php).
        'mois' => sfAbMois($shop, $b),
        // Le message du magasin, écrit par Trooper dans le cadre (16/12/2026, src/agentannonce.php).
        'annonces' => sfAnnonce($shop, $b),
    }];
}

/** La boutique demandée par le cockpit : une boutique du réseau, l'espace franchisé ouvert. */
function sfAbBoutique(mixed $v): string
{
    $shop = is_string($v) || is_int($v) ? trim((string) $v) : '';
    if ($shop === '' || !in_array($shop, array_map('strval', array_column(socReseau(), 'id')), true)) { throw new HttpError(404, 'Boutique inconnue du réseau.'); }
    if (!sfRegles()['actif']) { throw new HttpError(403, 'L’espace franchisé est fermé par le franchiseur.'); }
    return $shop;
}

/** Où en est la semaine de chaque lundi donné : les posts de la boutique qui comptent au quota. */
function sfAbSemaines(string $shop, array $lundis): array
{
    $q = (int) sfRegles()['quotaSemaine'];
    $lundis = array_values(array_unique($lundis));
    sort($lundis);
    return array_map(static fn ($l) => ['lundi' => $l, 'utilises' => sfQuotaUtilise($shop, $l), 'quota' => $q], $lundis);
}

/** Le calendrier des trois semaines et les règles du réseau, telles que l'agent les dit (il ne les règle pas). */
function sfAbCalendrier(string $shop): array
{
    $r = sfRegles();
    return [
        'calendrier' => sfCmCalendrier($shop),
        'postsMax' => SF_CM_POSTS_MAX,
        'semaine' => ['quota' => (int) $r['quotaSemaine'], 'programmes' => sfQuotaUtilise($shop, date('Y-m-d'))],
        'regles' => ['quotaSemaine' => (int) $r['quotaSemaine'], 'heureMin' => (string) $r['heureMin'], 'heureMax' => (string) $r['heureMax'], 'delaiMinHeures' => (int) $r['delaiMinHeures'],
            'horizonJours' => (int) $r['horizonJours'], 'jours' => array_values(array_map('intval', (array) $r['jours'])), 'remiseMax' => (int) $r['remiseMax'],
            'promoDureeMax' => (int) $r['promoDureeMax'], 'validation' => (string) $r['validation']],
        'modeles' => array_map(static fn ($m) => ['id' => (string) $m['id'], 'nom' => (string) ($m['name'] ?? ''), 'type' => (string) ($m['type'] ?? ''),
            'promo' => ['kind' => (string) ($m['promo']['kind'] ?? 'aucune'), 'min' => (int) ($m['promo']['min'] ?? 5), 'max' => min((int) ($m['promo']['max'] ?? 30), (int) $r['remiseMax']),
                // Le tiroir des posts prêts (10/12/2026) : les offres du modèle et s'il porte une période.
                'offres' => array_values(array_map('strval', (array) ($m['promo']['offres'] ?? [])))],
            'periode' => !empty($m['period']), 'produit' => (string) ($m['product'] ?? 'aucun')], sfCmModeles()),
        // « En faire un post » sous une affiche de Troop (10/12/2026) : ouvert tant que le réseau ouvre « Avec Trooper ».
        'affiches' => sfAbAffichesEtat($shop),
        // Le brief des posts (10/12/2026) : les mises en page qu'il peut choisir (toutes sauf « La gamme », qui n'est que
        // celle du modèle fp-gamme), les buts, les modèles de brief du réseau.
        'styles' => array_values(array_map(static fn ($k) => ['id' => $k, 'nom' => SOC_VA_MISES[$k]['nom'], 'dit' => SOC_VA_MISES[$k]['detail'], 'fond' => socVaMiseFond($k)],
            array_values(array_filter(array_keys(SOC_VA_MISES), static fn ($k) => $k !== 'gamme')))),
        // Un but, un modèle de brief : seulement si le réseau ouvre un modèle de post qui le sert (sans photo à déposer) ;
        // sinon le but est dit fermé et le modèle de brief n'est pas montré — il finirait en refus.
        'buts' => array_map(static fn ($k, $x) => ['id' => $k, 'nom' => $x, 'ouvert' => sfCmButOuvert($k)], array_keys(SF_CM_BUTS), SF_CM_BUTS),
        'briefs' => array_values(array_filter(sfCmBriefsReseau(), static fn ($x) => sfCmModelesBrief($x['brief']) !== [])),
    ];
}

/** Les canaux d'un modèle pour la boutique : ceux que le modèle et le réseau ouvrent. */
function sfAbCanaux(array $tpl): array
{
    $r = sfRegles();
    // Pas d'Instagram pour les posts du magasin (17/12/2026, maquette docs/maquettes/magasin-sans-instagram).
    return ['fb' => !empty($tpl['fb']) && !empty($r['fb']), 'ig' => false];
}

/** Les modèles que l'agent peut prendre, par leur id (« La gamme » compris : les posts prêts s'en servent). */
function sfAbModeles(): array
{
    $t = [];
    foreach (sfCmModeles(true) as $m) { $t[(string) $m['id']] = $m; }
    return $t;
}

/** La photo d'un produit du catalogue : celle du webshop, sinon l'illustration du catalogue (déjà sans fond), sinon null. */
function sfAbPhoto(array $prod): ?array
{
    foreach ([[(string) ($prod['photo'] ?? ''), false], [(string) ($prod['img'] ?? ''), true]] as [$src, $cut]) {
        if ($src === '') { continue; }
        try { return ['cut' => $cut, 'img' => socVisImage($src)]; }
        catch (Throwable $e) { /* la photo ne se lit pas : la suivante, sinon le post sans image */ }
    }
    return null;
}

/**
 * La gamme en cours ou la campagne du réseau qui porte TOUS ces produits (deux ou trois) : sa source, sinon null. Le
 * titre du post « La gamme » est le sien (jamais un texte de l'écran).
 */
function sfAbGammeSource(array $sources, array $ids): ?array
{
    if (count($ids) < 2) { return null; }
    foreach ($sources as $x) {
        $ps = array_map(static fn ($p) => (string) $p['id'], (array) ($x['produits'] ?? []));
        if (!array_diff(array_map('strval', $ids), $ps)) { return $x; }
    }
    return null;
}

/** Le nom d'une source, tel que l'écran le montre : gamme « … » ou campagne « … ». */
function sfAbSourceNom(array $x): string
{
    return match ($x['type']) { 'gamme' => 'gamme « ', 'webshop' => 'catégorie « ', default => 'campagne « ' } . $x['titre'] . ' »';
}

/**
 * Le visuel d'une proposition relue, dessiné par le serveur au dessin de Trooper (src/visuel_affiche.php, 10/12/2026 :
 * 1080 × 1350, la photo du produit sur le webshop détourée, sinon l'illustration du catalogue ; sans produit, la façade
 * de la boutique). Un modèle à visuel fixe rend l'adresse de son visuel.
 */
function sfAbVisuel(string $shop, array $tpl, array $n, ?string $titreGamme = null): string
{
    if ((($tpl['visual']['style'] ?? '') === 'fixe')) {
        foreach ((array) ($tpl['visual']['media'] ?? []) as $m) {
            $src = (string) ($m['src'] ?? '');
            if ($src !== '' && !str_starts_with($src, 'data:') && ($m['kind'] ?? 'img') !== 'video') { return $src; }
        }
        return (string) ($tpl['visual']['src'] ?? '');
    }
    $s = socShop($shop) ?? throw new HttpError(404, 'boutique inconnue');
    $L = (string) ((array) (($s['langs'] ?? null) ?: ['fr']))[0] === 'nl' ? 'nl' : 'fr';
    $cat = [];
    // Sans prix (11/12/2026) : le visuel ne l'écrit nulle part (ni pastille, ni ligne, ni étiquette).
    foreach (sfCatalogue($shop) as $p) { $cat[(string) $p['id']] = !empty($n['sansPrix']) ? ['price' => ''] + $p : $p; }
    if (!empty($tpl['gamme'])) {
        // « La gamme » : ses produits relus dans le catalogue, chacun avec sa photo ; le titre est celui de sa source.
        $liste = [];
        foreach ((array) ($n['produits'] ?? []) as $id) { if (isset($cat[(string) $id])) { $liste[] = [$cat[(string) $id], socMtkPhoto($cat[(string) $id], $shop, 'gamme') ?? sfAbPhoto($cat[(string) $id])]; } }
        if (count($liste) < 2 || $titreGamme === null) { throw new HttpError(422, 'La gamme montre deux ou trois produits d’une même gamme ou campagne du réseau.'); }
        return socVaPost($s, $tpl, null, $n, $L, null, socVaFond($n['fond'] ?? null), 'gamme', ['titre' => $titreGamme, 'produits' => $liste]);
    }
    $prod = ($n['produit'] ?? null) !== null ? ($cat[(string) $n['produit']] ?? null) : null;
    $mise = socVaMise($n['mise'] ?? null);
    // La photo : celle de la Médiathèque de TF Buddy d'abord (10/12/2026, « surtout les fichiers de la médiathèque »,
    // src/mediateka.php), sinon celle du webshop.
    // L'illustration choisie dans « Tout ce qui est lié › » (12/12/2026, maquette posts-tout-du-produit), relue ici ; sinon
    // (ou si elle ne vaut plus) le choix d'office.
    $photo = $prod !== null ? (sfAbIllusPhoto($shop, $prod, $n['illus'] ?? null) ?? socMtkPhoto($prod, $shop, $mise) ?? sfAbPhoto($prod)) : null;
    // La sélection (11/12/2026) dessine aussi jusqu'à trois autres produits (deux jusqu'au 12/12/2026), relus dans le catalogue.
    $autres = [];
    if ($mise === 'selection' && $prod !== null) {
        foreach (array_slice((array) ($n['autres'] ?? []), 0, SF_CM_AUTRES_MAX) as $id) {
            if (isset($cat[(string) $id])) { $q = $cat[(string) $id]; $autres[] = [$q, socMtkPhoto($q, $shop, $mise) ?? sfAbPhoto($q)]; }
        }
    }
    // Le cadeau d'une promotion (12/12/2026, maquette consultant_BO panel/docs/maquettes/promo-cadeau-produit) : sa photo à
    // côté du produit, sauf « Le cadeau en photo » éteint sous le post ; le produit offert relu dans le catalogue.
    $cadeau = null;
    if ($prod !== null && empty($n['sansCadeau']) && is_array($n['promotion']['cadeau'] ?? null)) {
        foreach ((array) ($n['promotion']['cadeau']['produits'] ?? []) as $api) {
            foreach (sfCatalogueBrut($shop) as $q) {
                if ((int) ($q['apiId'] ?? 0) === (int) $api) { $cadeau = socMtkPhoto($q, $shop, $mise) ?? sfAbPhoto($q); break 2; }
            }
        }
    }
    return socVaPost($s, $tpl, $prod, $n, $L, $photo, socVaFond($n['fond'] ?? null), $mise, null, $autres, $cadeau);
}

/** La photo du cadeau d'une promotion existe-t-elle (pour proposer « Le cadeau en photo » sous le post) ? */
function sfAbCadeauPhoto(string $shop, array $cadeau): bool
{
    foreach ((array) ($cadeau['produits'] ?? []) as $api) {
        foreach (sfCatalogueBrut($shop) as $q) {
            if ((int) ($q['apiId'] ?? 0) === (int) $api) { return !empty($q['photo']) || !empty($q['img']); }
        }
    }
    return false;
}

/**
 * L'aperçu d'un visuel `data:` : réduit (le cockpit en montre jusqu'à neuf d'un coup) ; tel quel sans GD. Le visuel fixe
 * d'un modèle est rangé en chemin du module (`uploads/…`, `img/…`), qu'un autre serveur ne sait pas ouvrir : il est lu
 * ici et rendu en `data:` lui aussi ; une adresse https passe telle quelle.
 */
function sfAbApercu(string $visuel, int $largeur = SF_AB_APERCU): string
{
    if ($visuel !== '' && !str_starts_with($visuel, 'data:') && !preg_match('#^https?://#', $visuel)
        && preg_match('/\.(jpe?g|png|webp)$/i', $visuel, $x) && ($b64 = socImageBytes($visuel)) !== null) {
        $visuel = 'data:image/' . (in_array(strtolower($x[1]), ['jpg', 'jpeg'], true) ? 'jpeg' : strtolower($x[1])) . ';base64,' . $b64;
    }
    if (!preg_match('#^data:image/(jpeg|png|webp);base64,#', $visuel, $m) || !function_exists('imagecreatefromstring')) { return $visuel; }
    $gd = @imagecreatefromstring((string) base64_decode(substr($visuel, strlen($m[0])), true));
    if ($gd === false) { return $visuel; }
    $w = imagesx($gd); $h = imagesy($gd);
    if ($w <= $largeur) { imagedestroy($gd); return $visuel; }
    $png = $m[1] === 'png' && $largeur !== SF_AB_APERCU;   // une vignette d'illustration garde sa transparence
    if ($png) { imagealphablending($gd, false); imagesavealpha($gd, true); }
    $petit = imagescale($gd, $largeur, (int) round($h * $largeur / $w), IMG_BICUBIC);
    imagedestroy($gd);
    if ($petit === false) { return $visuel; }
    if ($png) {
        imagealphablending($petit, false); imagesavealpha($petit, true);
        ob_start(); imagepng($petit, null, 9); $b = (string) ob_get_clean(); imagedestroy($petit);
        return $b !== '' ? 'data:image/png;base64,' . base64_encode($b) : $visuel;
    }
    ob_start(); imagejpeg($petit, null, 82); $jpg = (string) ob_get_clean();
    imagedestroy($petit);
    return $jpg !== '' ? 'data:image/jpeg;base64,' . base64_encode($jpg) : $visuel;
}

/**
 * Les propositions du community manager de Troop (`sfCmProposer` : la demande, puis chaque proposition relue contre les
 * règles du réseau et de son modèle), chacune avec ses canaux et son aperçu dessiné ici. Un aperçu qui ne se dessine pas
 * est dit (`image` null) : le post sera redessiné à la programmation, et refusé là s'il ne se dessine toujours pas.
 */
function sfAbProposer(string $shop, array $b): array
{
    $out = sfCmProposer($shop, $b);
    $tpls = sfAbModeles();
    foreach ($out['propositions'] as &$p) {
        $tpl = $tpls[(string) $p['modele']] ?? null;
        $p['canaux'] = $tpl ? sfAbCanaux($tpl) : ['fb' => false, 'ig' => false];
        $p['image'] = null;
        if ($tpl !== null && $p['erreurs'] === []) {
            try { $p['image'] = sfAbApercu(sfAbVisuel($shop, $tpl, $p)) ?: null; }
            catch (Throwable $e) { error_log('agentboutique : aperçu du ' . $p['jour'] . ' — ' . $e->getMessage()); }
        }
    }
    unset($p);
    return $out + ['semaines' => sfAbSemaines($shop, array_merge([sfLundi(date('Y-m-d'))], array_map(static fn ($p) => sfLundi((string) $p['jour']), $out['propositions'])))];
}

/**
 * Un post de la boutique déjà programmé pour cette proposition (même jour, même modèle, même produit) : un lot rejoué.
 * L'heure n'entre pas dans la clé : la relecture peut la décaler entre deux envois (un post entré dans le délai
 * minimal), et le même post, le même jour, serait alors créé deux fois. Post ou dark post, si : ce sont deux choses.
 */
function sfAbDeja(string $shop, array $n, bool $dark = false): ?array
{
    foreach (socItems('posts') as $p) {
        if (($p['origin'] ?? '') !== 'franchise' || !empty($p['refus']) || ($p['status'] ?? '') === 'Brouillon') { continue; }
        if (!in_array($shop, array_map('strval', (array) ($p['shops'] ?? [])), true)) { continue; }
        if ((string) ($p['date'] ?? '') === $n['jour'] && (string) ($p['template'] ?? '') === $n['modele']
            && (string) ($p['product'] ?? '') === (string) ($n['produit'] ?? '') && !empty($p['darkBoutique']) === $dark) { return $p; }
    }
    return null;
}

/**
 * Le corps d'un post prêt pour sfPostCreer : le modèle, le produit, la promotion ou le menu (relus encore là-bas), sans
 * prix, la phrase et les autres produits d'une sélection, les canaux, le jour et l'heure. Le même pour le dashboard du
 * magasin (sfAbProgrammer) et pour le siège (socCmSiegeProgrammer, 17/12/2026) : un seul éditeur.
 */
function sfAbCorps(array $n, bool $fb, bool $ig): array
{
    return array_filter(['template' => $n['modele'], 'product' => $n['produit'], 'discount' => $n['remise'], 'offer' => $n['promotion'] ? null : $n['offre'], 'promoPrice' => $n['prixPromo'],
        'from' => $n['du'], 'to' => $n['au'], 'free' => $n['phrase'],
        // La promotion du réseau, relue encore par sfPostCreer (sfOffres) ; sans prix, son texte aussi.
        // Le menu de TF Buddy (11/12/2026), relu de même par son numéro.
        'offre' => $n['promotion'] ? ['genre' => 'promotion', 'id' => (int) $n['promotion']['id']]
            : (!empty($n['menu']['id']) ? ['genre' => 'formule', 'id' => (int) $n['menu']['id'], 'nom' => (string) $n['menu']['formule']] : null),
        'sansPrix' => $n['sansPrix'] ?: null,
        // La phrase d'une sélection (12/12/2026), relue par sfCmPhrase : elle ouvre le texte publié.
        'phraseSelection' => $n['mise'] === 'selection' ? ($n['phraseSelection'] ?: null) : null,
        // Ses autres produits (16/12/2026, maquette posts-texte-selection) : le texte publié les cite tous, relus par sfPostCreer.
        'autres' => $n['mise'] === 'selection' && ($n['autres'] ?? []) !== [] ? array_values($n['autres']) : null], static fn ($x) => $x !== null)
        + ['fb' => $fb, 'ig' => $ig, 'date' => $n['jour'], 'time' => $n['heure']];
}

/**
 * Le lot programmé : chaque proposition relue (rien n'est pris tel quel de l'écran), son visuel redessiné ici, puis le
 * post créé par la route des franchisés (`sfPostCreer` : toutes les règles du réseau, le quota de la semaine). Un refus
 * est dit pour ce post, les autres partent.
 */
function sfAbProgrammer(string $shop, array $b): array
{
    $liste = array_values(array_filter((array) ($b['propositions'] ?? []), 'is_array'));
    if (!$liste) { throw new HttpError(422, 'Aucun post à programmer.'); }
    // Le lot du mois (12/12/2026, src/agentmois.php) : douze posts au plus.
    if (count($liste) > SF_AB_MOIS_MAX) { throw new HttpError(422, SF_AB_MOIS_MAX . ' posts au plus.'); }
    $jours = array_map(static fn ($p) => (string) ($p['jour'] ?? ''), $liste);
    foreach ($jours as $j) { if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $j) || date('Y-m-d', (int) strtotime($j)) !== $j) { throw new HttpError(422, 'Jour invalide (AAAA-MM-JJ).'); } }
    if (count(array_unique($jours)) !== count($jours)) { throw new HttpError(422, 'Un post par jour : deux propositions portent le même jour.'); }
    $tpls = sfAbModeles();
    $relues = []; $entrees = []; $errPromo = [];
    foreach ($liste as $k => $p) { [$entrees[], $errPromo[$jours[$k]]] = sfAbRelire($shop, $p, $jours[$k]); }
    foreach (sfCmNormaliser($shop, $entrees, $jours, null, true) as $n) {
        if ($errPromo[$n['jour']] !== null) { $n['erreurs'][] = $errPromo[$n['jour']]; }
        $relues[$n['jour']] = $n;
    }
    // « La gamme » : ses produits relus dans une même gamme en cours ou campagne du réseau (lues une fois, s'il en faut).
    $sources = null;
    $voulus = array_combine($jours, $liste);
    $res = [];
    $faits = 0;
    foreach ($jours as $j) {
        $n = $relues[$j] ?? null;
        $v = $voulus[$j];
        if ($n !== null) { $n['illus'] = empty($n['produits']) ? sfAbIllusCle($v['illus'] ?? null) : null; }
        // Post ou dark post (10/12/2026) : un dark post est une publicité seule, sur Facebook, avec le budget de Troop.
        $dark = ($v['type'] ?? 'post') === 'dark';
        $ligne = ['jour' => $j, 'ok' => false, 'deja' => false, 'id' => null, 'statut' => null, 'heure' => $n['heure'] ?? null, 'titre' => $n['titre'] ?? null, 'dark' => $dark, 'erreur' => null];
        if ($n === null) { $res[] = ['erreur' => 'Ce modèle n’est pas (ou plus) ouvert par le réseau.'] + $ligne; continue; }
        if ($n['erreurs'] !== []) { $res[] = ['erreur' => implode(' ', $n['erreurs'])] + $ligne; continue; }
        $titreGamme = null;
        if (!empty($tpls[$n['modele']]['gamme'])) {
            $sources ??= sfAbSources($shop)[0];
            $src = sfAbGammeSource($sources, (array) $n['produits']);
            if ($src === null) { $res[] = ['erreur' => 'Ces produits ne sont plus ensemble dans une gamme en cours ou une campagne du réseau.'] + $ligne; continue; }
            $titreGamme = (string) $src['titre'];
        }
        if (($deja = sfAbDeja($shop, $n, $dark)) !== null) {
            $res[] = ['ok' => true, 'deja' => true, 'id' => (string) $deja['id'], 'statut' => (string) ($deja['status'] ?? ''), 'titre' => (string) ($deja['title'] ?? $n['titre']),
                'dark' => !empty($deja['darkBoutique'])] + $ligne;
            continue;
        }
        try {
            $tpl = $tpls[$n['modele']];
            $c = sfAbCanaux($tpl);
            // Les canaux : ceux du modèle et du réseau, moins ceux que le franchisé a décochés ; un dark post : Facebook.
            $fb = $c['fb'] && ($dark || !array_key_exists('fb', $v) || !empty($v['fb']));
            $ig = !$dark && $c['ig'] && (!array_key_exists('ig', $v) || !empty($v['ig']));
            if (!$fb && !$ig) { throw new HttpError(422, $dark ? 'Un dark post est une publicité Facebook : le réseau ne l’ouvre pas pour ce modèle.' : 'Cochez Facebook ou Instagram.'); }
            $corps = sfAbCorps($n, $fb, $ig);
            if ($dark) {
                $pub = is_array($v['pub'] ?? null) ? $v['pub'] : [];
                $corps['pub'] = ['n' => (int) ($pub['n'] ?? 0)] + (is_numeric($pub['montant'] ?? null) ? ['montant' => (float) $pub['montant']] : []);
            }
            if ((($tpl['visual']['style'] ?? '') !== 'fixe')) { $corps = socCmCorpsVisuel($corps, $shop, $tpl, $n, $titreGamme); }
            // Une phrase changée par le franchisé (12/12/2026, maquette posts-phrase-produits), ou un texte du visuel
            // (18/12/2026, maquette carte-post-textes-animation) : le post passe « À valider ».
            $p = sfPostCreer($shop, $corps, ['via' => 'assistant'] + ($dark ? ['dark' => true] : []) + (!empty($n['phraseLibre']) || !empty($n['textes']) ? ['valider' => true] : []));
            $faits++;
            $res[] = ['ok' => true, 'id' => (string) $p['id'], 'statut' => (string) $p['status'], 'heure' => (string) $p['time'], 'titre' => (string) $p['title'],
                'pub' => isset($p['pub']['montant']) ? (float) $p['pub']['montant'] : null] + $ligne;
        } catch (HttpError $e) {
            $res[] = ['erreur' => $e->getMessage()] + $ligne;
        } catch (Throwable $e) {
            error_log('agentboutique : post du ' . $j . ' — ' . $e->getMessage());
            $res[] = ['erreur' => 'Le post n’a pas pu être préparé : réessayez.'] + $ligne;
        }
    }
    return ['resultats' => $res, 'programmes' => $faits,
        'semaines' => sfAbSemaines($shop, array_merge([sfLundi(date('Y-m-d'))], array_map('sfLundi', $jours)))];
}


/* --- Les posts prêts : la gamme en cours et les campagnes du réseau (10/12/2026) ---------------------------------------
 *
 * Sam : « créer des posts suivant les produits désignés et/ou (obligatoirement) les produits de la gamme actuelle (période)
 * ou campagne commerciale ; ensuite prendre le calendrier, un clic sur le jour, choisir le post et paramétrer ». Pas d'IA :
 * chaque variation est un modèle du réseau à produit, un fond (SOC_VA_FONDS) et le visuel dessiné ici. « Plus de
 * variations » envoie les clés déjà montrées (`exclure`) et reçoit les suivantes.
 */

const SF_AB_PRETS_MAX = 12;       // posts prêts rendus d'un coup (un aperçu dessiné chacun)
const SF_AB_VARIATIONS_MAX = 3;   // variations par produit
const SF_AB_PRODUITS_MAX = 40;    // produits lus par gamme ou par campagne
const SF_AB_WEBSHOP_MAX = 150;    // produits lus par catégorie du webshop (12/12/2026)
const SF_AB_MEILLEURES = 6;       // les meilleures ventes montrées d'abord
const SF_AB_GAMMES_MAX = 3;       // catégories entières en « La gamme » d'un coup
const SF_AB_PHOTO_LECTURES = 40;  // produits sans photo au webshop ni illustration cherchés dans la Médiathèque d'un coup
const SF_AB_MENUS_LECTURES = 20;  // menus des produits du webshop lus d'un coup (sfAbMenusWebshop)
const SF_AB_MENUS_GARDE = 21600;  // et gardés 6 h
const SF_AB_PROMOS_PAR_PRODUIT = 4; // posts « avec la promotion ou le menu » par produit, les plus proches d'abord (12/12/2026)
const SF_AB_PHOTO_OUI = 21600;    // un produit qui a sa photo dans la Médiathèque : relu après 6 h
const SF_AB_PHOTO_NON = 300;      // un produit sans photo : relu après 5 min (« ajoutez une photo, puis redemandez-le-moi »)
const SF_AB_ILLUS_VIDE = 'img/illus/decorative/bubble.png';   // l'illustration de repli : pas un dessin du produit

/**
 * Les gammes en cours (périodes de TF Buddy) et les campagnes du réseau de la boutique, avec leurs produits du catalogue :
 * [sources, ce qui a été lu]. Une source illisible est dite, les autres restent.
 */
function sfAbSources(string $shop): array
{
    $cat = sfCatalogue($shop);
    $auj = date('Y-m-d');
    $sources = []; $lus = [];
    foreach (['socTrGammes' => 'Vos gammes en vente', 'socTrOperations' => 'Opérations du réseau'] as $f => $nom) {
        try { [$l, $etat] = $f($shop, $cat, $auj, SF_AB_PRODUITS_MAX); }
        catch (Throwable $e) { error_log('agentboutique : ' . $nom . ' — ' . $e->getMessage()); [$l, $etat] = [[], ['nom' => $nom, 'lu' => false, 'detail' => 'illisibles pour l’instant']]; }
        $lus[] = $etat;
        foreach ($l as $x) { if (!empty($x['produits'])) { $sources[] = $x; } }
    }
    // Les produits du webshop de la boutique (12/12/2026) : après la gamme et les campagnes, qui gardent leur nom de source.
    try { [$l, $etat] = sfAbWebshop($shop, $cat); }
    catch (Throwable $e) { error_log('agentboutique : webshop — ' . $e->getMessage()); [$l, $etat] = [[], ['nom' => 'Votre webshop', 'lu' => false, 'detail' => 'illisible pour l’instant']]; }
    $lus[] = $etat;
    foreach ($l as $x) { $sources[] = $x; }
    return [$sources, $lus];
}

/**
 * Le chiffre de caisse (TTC) des 28 derniers jours de la boutique, par n° de produit de TF Buddy, portions comprises :
 * gardé 6 h. Illisible : le dernier lu, sinon [] (les produits du webshop sont alors rangés par nom).
 */
function sfAbVentes(string $shop): array
{
    if (!ctype_digit($shop)) { return []; }
    $cle = 'tfb_cache_ventes28_' . $shop;
    $c = socSetting($cle);
    if (is_array($c) && ($c['le'] ?? 0) > time() - 21600 && is_array($c['ventes'] ?? null)) { return $c['ventes']; }
    try {
        $q = '?date_from=' . date('Y-m-d', strtotime('-28 days')) . '&date_to=' . date('Y-m-d', strtotime('-1 day'));
        $v = [];
        foreach (Tfb::liste(Tfb::get('/shops/' . $shop . '/statistics/sales/product-category-groups' . $q)) as $l) {
            $pid = is_array($l) ? (int) ($l['product_id'] ?? 0) : 0;
            if ($pid > 0) { $v[$pid] = round(($v[$pid] ?? 0) + (float) ($l['sales_value'] ?? $l['sold_qty'] ?? 0), 2); }
        }
        socSettingPut($cle, ['le' => time(), 'ventes' => $v], false);
        return $v;
    } catch (Throwable $e) {
        error_log('agentboutique : ventes — ' . $e->getMessage());
        return is_array($c['ventes'] ?? null) ? $c['ventes'] : [];
    }
}

/**
 * Les produits au webshop de la boutique (catalogue, `webshop`), une source par groupe de catégorie de TF Buddy
 * (Viennoiserie, Boulangerie…), les groupes et leurs produits les plus vendus d'abord. `rang` : la place du produit dans
 * les ventes de la boutique (1 = le plus vendu), null sans vente.
 */
function sfAbWebshop(string $shop, array $cat): array
{
    $ps = array_values(array_filter($cat, static fn ($p) => !empty($p['webshop'])));
    if (!$ps) { return [[], ['nom' => 'Votre webshop', 'lu' => true, 'detail' => 'aucun produit au webshop']]; }
    $ventes = sfAbVentes($shop);
    $vente = static fn (array $p): float => (float) ($ventes[(int) ($p['apiId'] ?? 0)] ?? 0);
    usort($ps, static fn ($a, $b) => [-$vente($a), (string) $a['name']] <=> [-$vente($b), (string) $b['name']]);
    $par = []; $total = []; $rang = 0;
    foreach ($ps as $p) {
        $g = trim((string) ($p['groupe'] ?? '')) ?: trim((string) ($p['gamme'] ?? '')) ?: 'Autres';
        $par[$g][] = ['rang' => $vente($p) > 0 ? ++$rang : null] + $p;
        $total[$g] = ($total[$g] ?? 0) + $vente($p);
    }
    uksort($par, static fn ($a, $b) => [-$total[$a], $a] <=> [-$total[$b], $b]);
    $out = [];
    foreach ($par as $g => $l) {
        $out[] = ['id' => 'w-' . substr(sha1($g), 0, 10), 'type' => 'webshop', 'titre' => $g, 'du' => null, 'au' => null, 'description' => '', 'nombre' => count($l),
            'produits' => array_map(static fn ($p) => socTrProduit($p) + ['rang' => $p['rang']], array_slice($l, 0, SF_AB_WEBSHOP_MAX))];
    }
    return [$out, ['nom' => 'Votre webshop', 'lu' => true, 'detail' => count($ps) . ' produits' . ($ventes ? '' : ' · ventes illisibles : rangés par nom')]];
}

/** Les meilleures ventes au webshop (ids), les plus vendues d'abord. */
function sfAbMeilleures(array $sources, int $n = SF_AB_MEILLEURES): array
{
    $t = [];
    foreach ($sources as $x) {
        if ($x['type'] !== 'webshop') { continue; }
        foreach ($x['produits'] as $p) { if (!empty($p['rang'])) { $t[(string) $p['id']] = (int) $p['rang']; } }
    }
    asort($t);
    return array_slice(array_keys($t), 0, $n);
}

/** Les produits permis, par id : [nom de la source, la source]. */
function sfAbPermis(array $sources): array
{
    $t = [];
    foreach ($sources as $x) {
        $src = sfAbSourceNom($x);
        foreach ($x['produits'] as $p) { $t[(string) $p['id']] ??= $src; }
    }
    return $t;
}

/**
 * Les produits SANS photo (12/12/2026, Sam : « si le produit demandé n'a pas de photo dans la médiathèque ou le webshop,
 * seulement le dire » ; maquette posts-sans-photo, « Aussi liste et brief » ; l'illustration du catalogue compte comme
 * une photo) : ids => true. Une photo, c'est la photo du webshop, l'illustration du catalogue qui dessine le produit (pas
 * la bulle de repli, `SF_AB_ILLUS_VIDE`), ou une image active et valable de la Médiathèque de TF Buddy pour la boutique
 * (`socMtkChoisir`, la règle du dessin). La Médiathèque n'est lue que pour les produits qui n'ont ni l'une ni l'autre,
 * SF_AB_PHOTO_LECTURES au plus par appel, gardée par boutique (une photo : 6 h ; aucune : 5 min). Une Médiathèque qui ne
 * répond pas, un produit sans n° de TF Buddy ou au-delà des lectures : pas lu, donc pas « sans photo » (rien n'est retiré
 * sur un doute).
 */
function sfAbSansPhoto(string $shop, array $sources): array
{
    $cle = 'tfb_cache_mtkphoto_' . preg_replace('/\W/', '', $shop);
    $c = socSetting($cle);
    $garde = is_array($c['p'] ?? null) ? $c['p'] : [];
    $now = time(); $lus = 0; $change = false; $sans = [];
    foreach ($sources as $x) {
        foreach ((array) ($x['produits'] ?? []) as $p) {
            $id = (string) $p['id'];
            if (isset($sans[$id]) || !empty($p['photo']) || (($p['img'] ?? '') !== '' && $p['img'] !== SF_AB_ILLUS_VIDE)) { continue; }
            $api = (int) ($p['apiId'] ?? 0);
            if ($api <= 0) { continue; }
            $g = $garde[$api] ?? null;
            if (is_array($g) && ($g['le'] ?? 0) > $now - (!empty($g['a']) ? SF_AB_PHOTO_OUI : SF_AB_PHOTO_NON)) { $a = !empty($g['a']); }
            else {
                if ($lus >= SF_AB_PHOTO_LECTURES) { continue; }
                $lus++;
                $items = socMtkLue($api);
                if ($items === null) { continue; }
                $a = socMtkChoisir($items, $api, ctype_digit($shop) ? (int) $shop : null, 'plein') !== null;
                $garde[$api] = ['a' => $a, 'le' => $now]; $change = true;
            }
            if (!$a) { $sans[$id] = true; }
        }
    }
    if ($change) {
        $garde = array_filter($garde, static fn ($g) => is_array($g) && ($g['le'] ?? 0) > $now - SF_AB_PHOTO_OUI);
        try { socSettingPut($cle, ['p' => $garde], false); } catch (Throwable $e) { /* pas gardé : relu la prochaine fois */ }
    }
    return $sans;
}

/** GET produits : ce que les posts peuvent mettre en avant, et les fonds du visuel. */
/**
 * Les menus de TF Buddy des produits du webshop (12/12/2026, Sam : « pas été récupérer tous les bundles ou promotions liés
 * au produit ») : seuls les produits que le webshop dit « avec menu » se lisent (Halle : 34 sur 249), chacun gardé
 * SF_AB_MENUS_GARDE par boutique (`tfb_cache_menusweb_{shop}`), SF_AB_MENUS_LECTURES lectures au plus par appel, les plus
 * vendus d'abord (ordre des sources) ; ceux pas encore lus viennent aux appels suivants. [id => menus], et si tout a pu se lire.
 */
function sfAbMenusWebshop(string $shop, array $sources): array
{
    $avec = [];
    try { foreach ((array) (socNavCatalogue(in_array($shop, socNavBoutiques(), true) ? $shop : '')['produits'] ?? []) as $p) { if (!empty($p['formules'])) { $avec[(int) $p['id']] = true; } } }
    catch (Throwable $e) { error_log('agentboutique : menus du webshop — ' . $e->getMessage()); return [[], false]; }
    if (!$avec) { return [[], true]; }
    $cle = 'tfb_cache_menusweb_' . preg_replace('/\W/', '', $shop);
    $c = socSetting($cle);
    $garde = is_array($c['p'] ?? null) ? $c['p'] : [];
    $out = []; $lus = 0; $tout = true; $change = false;
    foreach ($sources as $x) {
        if (($x['type'] ?? '') !== 'webshop') { continue; }
        foreach ((array) $x['produits'] as $p) {
            $api = (int) ($p['apiId'] ?? 0); $id = (string) $p['id'];
            if ($api <= 0 || !isset($avec[$api])) { continue; }
            $g = $garde[$api] ?? null;
            if (is_array($g) && (int) ($g['le'] ?? 0) > time() - SF_AB_MENUS_GARDE && is_array($g['m'] ?? null)) { $out[$id] = $g['m']; continue; }
            if ($lus >= SF_AB_MENUS_LECTURES) { continue; }
            $lus++;
            $l = sfAbMenus($shop, $id);
            if ($l === null) { $tout = false; continue; }
            $garde[$api] = ['le' => time(), 'm' => $l]; $change = true; $out[$id] = $l;
        }
    }
    if ($change) { socSettingPut($cle, ['p' => $garde], false); }
    return [$out, $tout];
}

function sfAbProduits(string $shop): array
{
    [$sources, $lus] = sfAbSources($shop);
    $https = static fn ($u) => is_string($u) && str_starts_with($u, 'https://') ? $u : null;
    // Sans photo (12/12/2026) : montré en gris « pas de photo », pas cochable ; ni post prêt ni brief pour lui.
    $sans = sfAbSansPhoto($shop, $sources);
    // Les promotions du réseau de chaque produit (11/12/2026) : n°, forme courte, dates, portée ; ni la mention ni le libellé
    // n'en sortent pour être réécrits — le serveur les relit à chaque aperçu.
    // Les promotions sont lues une fois (socPromotions, gardées) et rapprochées de chaque produit ici, produits du webshop
    // compris (12/12/2026, Sam : « pas été récupérer tous les bundles ou promotions liés au produit ») : aucune lecture de plus.
    $promosLues = true;
    $uniques = null;
    try {
        $vues = []; $uniques = [];
        foreach (socPromotions() as $x) { if (socPromoMuette($x) || isset($vues[$k = socPromoCle($x)])) { continue; } $vues[$k] = true; $uniques[] = $x; }
    } catch (Throwable $e) { error_log('agentboutique : promotions — ' . $e->getMessage()); $promosLues = false; }
    $parId = [];
    foreach (sfCatalogue($shop) as $p) { $parId[(string) $p['id']] = $p; }
    $auj = date('Y-m-d');
    $promos = static function (string $id) use ($shop, $uniques, $parId, $auj): array {
        if ($uniques === null || !isset($parId[$id])) { return []; }
        $l = array_values(array_filter(sfPromotionsDe($shop, $parId[$id], $uniques), static fn ($x) => empty($x['au']) || (string) $x['au'] >= $auj));
        return array_map(static fn ($x) => ['id' => (int) $x['id'], 'type' => (string) $x['type'], 'nom' => (string) $x['nom'], 'court' => (string) ($x['court'] ?: $x['nom']),
            'libelle' => (string) $x['libelle'], 'du' => $x['du'] ?: null, 'au' => $x['au'] ?: null, 'portee' => (string) $x['portee'],
            // Ses créneaux (12/12/2026, maquette cm-promos-creneaux-mois) : les jours (1 = lundi … 7) et les heures, et en mots.
            'creneaux' => (array) ($x['creneaux'] ?? []), 'jours' => socPromoJoursSemaine($x), 'quand' => socPromoCreneauTexte($x, 'fr'),
            // Le cadeau d'une promotion dite sur un produit acheté (12/12/2026, maquette promo-cadeau-produit) : son nom, sa phrase.
            'cadeau' => is_array($x['cadeau'] ?? null) ? ['nom' => (string) $x['cadeau']['nom'], 'phrase' => (string) $x['cadeau']['phrase']] : null], $l);
    };
    // Les menus de TF Buddy que chaque produit déclenche (11/12/2026) : n°, nom, prix, ce qu'il comprend ; relus à chaque aperçu.
    $menusLus = true;
    $menuVue = static fn ($x) => ['id' => (int) $x['id'], 'nom' => (string) $x['nom'], 'court' => (string) $x['court'], 'detail' => (string) $x['detail']];
    $menus = static function (string $id) use ($shop, &$menusLus, $menuVue): array {
        $l = sfAbMenus($shop, $id);
        if ($l === null) { $menusLus = false; return []; }
        return array_map($menuVue, $l);
    };
    // Les menus des produits du webshop : gardés par boutique, lus peu à peu (sfAbMenusWebshop).
    [$menusWeb, $menusWebLus] = sfAbMenusWebshop($shop, $sources);
    if (!$menusWebLus) { $menusLus = false; }
    return [
        'sources' => array_map(static fn ($x) => ['id' => (string) $x['id'], 'type' => in_array($x['type'], ['gamme', 'webshop'], true) ? $x['type'] : 'campagne', 'titre' => (string) $x['titre'],
            'du' => $x['du'] ?? null, 'au' => $x['au'] ?? null, 'detail' => mb_substr((string) ($x['description'] ?? ''), 0, 200)]
            + ($x['type'] === 'webshop' ? ['nombre' => (int) ($x['nombre'] ?? count($x['produits']))] : [])
            + ['produits' => array_map(static fn ($p) => ['id' => (string) $p['id'], 'nom' => (string) $p['nom'], 'nomNl' => (string) $p['nomNl'], 'prix' => (string) $p['prix'],
                'photo' => $https($p['photo'] ?? null)] + (isset($sans[(string) $p['id']]) ? ['sansPhoto' => true] : []) + ($x['type'] === 'webshop' ? ['rang' => $p['rang'] ?? null, 'promotions' => $promos((string) $p['id']), 'menus' => array_map($menuVue, $menusWeb[(string) $p['id']] ?? [])]
                : ['promotions' => $promos((string) $p['id']), 'menus' => $menus((string) $p['id'])]), $x['produits'])], $sources),
        'meilleures' => sfAbMeilleures($sources),
        'lus' => array_merge($lus, [['nom' => 'Promotions du réseau', 'lu' => $promosLues] + ($promosLues ? [] : ['detail' => 'illisibles pour l’instant']),
            ['nom' => 'Menus TF Buddy', 'lu' => $menusLus] + ($menusLus ? [] : ['detail' => 'illisibles pour l’instant'])]),
        'fonds' => array_map(static fn ($k, $f) => ['id' => $k, 'nom' => $f['nom'], 'couleur' => $f['fond']], array_keys(SOC_VA_FONDS), SOC_VA_FONDS),
        // Les mises en page (10/12/2026, « Coder les six » ; quatre de plus le 11/12) ; « La gamme » n'est offerte que si le
        // réseau ouvre son modèle.
        'mises' => array_values(array_filter(array_map(static fn ($k, $m) => ['id' => $k, 'nom' => $m['nom'], 'detail' => $m['detail']], array_keys(SOC_VA_MISES), SOC_VA_MISES),
            static fn ($m) => $m['id'] !== 'gamme' || sfAbModeleGamme() !== null)),
        'variationsMax' => SF_AB_VARIATIONS_MAX, 'pretsMax' => SF_AB_PRETS_MAX,
        // Les phrases de « La sélection » (12/12/2026, maquette posts-phrase-produits), dans la langue de la boutique, au
        // mois d'aujourd'hui ; le franchisé peut les adapter (`phraseMax` caractères, le post passe « À valider »).
        'phrases' => sfCmPhrases(sfLangue(socShop($shop) ?? []), date('Y-m-d')), 'phraseMax' => SF_CM_PHRASE_MAX, 'autresMax' => SF_CM_AUTRES_MAX,
    ];
}

/** Le jour d'un aperçu sans jour : le premier jour ouvert du calendrier, sinon demain (le texte dit ses dates de là). */
function sfAbJourProvisoire(string $shop): string
{
    foreach (sfCmCalendrier($shop)['jours'] as $j) { if ($j['ouvert']) { return (string) $j['jour']; } }
    return date('Y-m-d', strtotime('+1 day'));
}

/** Le modèle « La gamme », s'il est ouvert par le réseau. */
function sfAbModeleGamme(): ?array
{
    foreach (sfCmModeles(true) as $m) { if (!empty($m['gamme'])) { return $m; } }
    return null;
}

/* --- Prix et promotions du réseau sur les posts prêts (11/12/2026) ----------------------------------------------------
 *
 * Maquette consultant_BO panel/docs/maquettes/posts-prix-promos, Sam : « un toggle avec ou sans prix », « rajouter les
 * promotions liées avec les produits », puis « Coder avec tes choix ». Sans prix : ni prix au texte (sfSansPrix) ni au
 * visuel ; un modèle à prix promotionnel garde le sien. Une promotion du réseau : l'écran n'en donne que le n°, elle est
 * relue ici dans les promotions de TF Buddy qui portent sur le produit et valent dans la boutique (sfPromotionsDe) ;
 * choisie sur un modèle qui a sa propre remise, le post passe au modèle des promotions (sfAbModelePromo) — l'écran garde
 * le modèle d'avant pour « Sans promo ».
 */

/** Les promotions du réseau en cours pour un produit du catalogue de la boutique ; null : illisibles. */
function sfAbPromos(string $shop, string $produit): ?array
{
    try { $toutes = socPromotions(); }
    catch (Throwable $e) { error_log('agentboutique : promotions — ' . $e->getMessage()); return null; }
    $prod = null;
    foreach (sfCatalogue($shop) as $p) { if ((string) $p['id'] === $produit) { $prod = $p; break; } }
    if ($prod === null) { return []; }
    // Une seule des promotions identiques (TF Buddy en garde sous plusieurs numéros), aucune sans offre lisible.
    $vues = []; $uniques = [];
    foreach ($toutes as $x) {
        if (socPromoMuette($x) || isset($vues[$k = socPromoCle($x)])) { continue; }
        $vues[$k] = true; $uniques[] = $x;
    }
    $auj = date('Y-m-d');
    return array_values(array_filter(sfPromotionsDe($shop, $prod, $uniques), static fn ($x) => empty($x['au']) || (string) $x['au'] >= $auj));
}

/** Le modèle d'un post à promotion du réseau : « Offre spéciale » (la forme courte à la place de l'offre), sinon un modèle sans remise. */
function sfAbModelePromo(): ?array
{
    $ms = array_values(array_filter(sfCmModeles(), static fn ($m) => ($m['product'] ?? 'aucun') === 'choix'));
    usort($ms, static fn ($a, $b) => (int) ($a['order'] ?? 99) <=> (int) ($b['order'] ?? 99));
    foreach ([['offre', true], ['offre', false], ['aucune', false]] as [$k, $periode]) {
        foreach ($ms as $m) { if ((string) ($m['promo']['kind'] ?? 'aucune') === $k && (!$periode || !empty($m['period']))) { return $m; } }
    }
    return null;
}

/**
 * Les menus de TF Buddy dont le produit est un déclencheur (11/12/2026, maquette posts-promos-tfb, Sam : « tu peux rajouter
 * les menus si un des déclencheurs est dans le produit sélectionné ») : les formules que le webshop de la boutique ouvre
 * pour ce produit (socNavOffres). Null : illisibles.
 */
function sfAbMenus(string $shop, string $produit): ?array
{
    $prod = null;
    foreach (sfCatalogue($shop) as $p) { if ((string) $p['id'] === $produit) { $prod = $p; break; } }
    if ($prod === null || empty($prod['apiId'])) { return []; }
    try { $o = socNavOffres(['shop' => $shop, 'produit' => (int) $prod['apiId']]); }
    catch (Throwable $e) { error_log('agentboutique : menus — ' . $e->getMessage()); return null; }
    if (str_contains((string) ($o['erreur'] ?? ''), 'formules')) { return null; }
    $out = [];
    foreach ((array) ($o['formules'] ?? []) as $f) {
        if ((int) ($f['id'] ?? 0) <= 0 || trim((string) ($f['nom'] ?? '')) === '') { continue; }
        $nom = trim(trim((string) ($f['menu'] ?? '')) . ' · ' . trim((string) $f['nom']), ' ·');
        $out[] = ['id' => (int) $f['id'], 'nom' => $nom, 'menu' => (string) ($f['menu'] ?? ''), 'formule' => (string) $f['nom'],
            'court' => (string) ($f['court'] ?? ''), 'prix' => $f['prix'] ?? null, 'libelle' => (string) ($f['libelle'] ?? $nom),
            'libelleSansPrix' => (string) ($f['libelleSansPrix'] ?? $nom), 'detail' => (string) ($f['detail'] ?? '')];
    }
    return $out;
}

/** Le modèle d'un post sans promotion propre (« Produit du jour ») : le premier modèle à produit sans remise, offre ni prix. */
function sfAbModeleSans(): ?array
{
    $ms = array_values(array_filter(sfCmModeles(), static fn ($m) => ($m['product'] ?? 'aucun') === 'choix' && empty($m['gamme'])
        && (string) ($m['promo']['kind'] ?? 'aucune') === 'aucune'));
    usort($ms, static fn ($a, $b) => (int) ($a['order'] ?? 99) <=> (int) ($b['order'] ?? 99));
    return $ms[0] ?? null;
}

/**
 * Une proposition de l'écran, prête pour la relecture (sfCmNormaliser) : sa promotion relue (`_api`), le modèle changé
 * s'il a sa propre remise, et sans prix. Rend [l'entrée, l'erreur de la promotion ou null].
 */
function sfAbRelire(string $shop, array $p, string $jour): array
{
    $e = sfCmVersTroop(['jour' => $jour] + $p);
    $num = static fn ($v): int => is_numeric($v) ? (int) $v : (is_array($v) && is_numeric($v['id'] ?? null) ? (int) $v['id'] : 0);
    $id = $num($p['promotion'] ?? null);
    $menu = $id > 0 ? 0 : $num($p['menu'] ?? null);
    if ($menu > 0) { return sfAbRelireMenu($shop, $e, (string) ($p['produit'] ?? ''), $menu); }
    if ($id <= 0) { return [$e, null]; }
    $produit = (string) ($p['produit'] ?? '');
    $liste = $produit !== '' ? sfAbPromos($shop, $produit) : [];
    if ($liste === null) { return [$e, 'Les promotions du réseau ne se lisent pas pour l’instant : réessayez.']; }
    $api = null;
    foreach ($liste as $x) { if ((int) $x['id'] === $id) { $api = $x; break; } }
    if ($api === null) { return [$e, 'Cette promotion ne vaut plus pour ce produit dans votre boutique : choisissez-en une autre.']; }
    $tpl = sfAbModeles()[(string) ($e['modele'] ?? '')] ?? null;
    if ($tpl === null || in_array((string) ($tpl['promo']['kind'] ?? 'aucune'), ['remise', 'prix'], true) || ($tpl['product'] ?? 'aucun') !== 'choix') {
        $m = sfAbModelePromo();
        if ($m === null) { return [$e, 'Le réseau n’ouvre aucun modèle pour une promotion.']; }
        $e['modele'] = (string) $m['id'];
        unset($e['remise'], $e['prix_promo'], $e['offre'], $e['du'], $e['au']);
    }
    $e['_api'] = $api;
    return [$e, null];
}

/**
 * Un menu de TF Buddy sur une proposition : relu dans les menus que le produit déclenche (`_menu`), au modèle sans promotion
 * propre (un menu vient en plus du produit, au texte et sur le visuel).
 */
function sfAbRelireMenu(string $shop, array $e, string $produit, int $menu): array
{
    $liste = $produit !== '' ? sfAbMenus($shop, $produit) : [];
    if ($liste === null) { return [$e, 'Les menus de TF Buddy ne se lisent pas pour l’instant : réessayez.']; }
    $m = null;
    foreach ($liste as $x) { if ((int) $x['id'] === $menu) { $m = $x; break; } }
    if ($m === null) { return [$e, 'Ce menu n’est plus ouvert pour ce produit dans votre boutique : choisissez-en un autre.']; }
    $tpl = sfAbModeles()[(string) ($e['modele'] ?? '')] ?? null;
    if ($tpl === null || (string) ($tpl['promo']['kind'] ?? 'aucune') !== 'aucune' || ($tpl['product'] ?? 'aucun') !== 'choix' || !empty($tpl['gamme'])) {
        $sans = sfAbModeleSans();
        if ($sans === null) { return [$e, 'Le réseau n’ouvre aucun modèle de post sur un produit sans promotion.']; }
        $e['modele'] = (string) $sans['id'];
    }
    unset($e['remise'], $e['prix_promo'], $e['offre']);
    $e['_menu'] = $m;
    return [$e, null];
}

/**
 * Une proposition relue, son aperçu dessiné, ses canaux. Null : le modèle n'est pas (ou plus) ouvert. `$sources` : les
 * gammes et campagnes lues (sfAbSources), pour « La gamme » — ses produits doivent être d'une même source, qui la titre.
 */
function sfAbPrete(string $shop, array $p, string $jour, array $tpls, array $sources = [], ?array $annonce = null, bool $dessiner = true): ?array
{
    [$e, $errPromo] = sfAbRelire($shop, $p, $jour);
    $n = sfCmNormaliser($shop, [$e], [$jour], null, true)[0] ?? null;
    if ($n === null) { return null; }
    // Le message d'un magasin (16/12/2026, agentannonce.php) : sa phrase et son bandeau, déjà relus, vont au dessin.
    if ($annonce !== null) { $n['annonce'] = $annonce; }
    if ($errPromo !== null) { $n['erreurs'][] = $errPromo; }
    $n['illus'] = empty($n['produits']) ? sfAbIllusCle($p['illus'] ?? null) : null;
    if (is_array($n['promotion']['cadeau'] ?? null)) { $n['promotion']['cadeau']['photo'] = sfAbCadeauPhoto($shop, $n['promotion']['cadeau']); }
    $tpl = $tpls[$n['modele']];
    $n['canaux'] = sfAbCanaux($tpl);
    $n['image'] = null;
    $titreGamme = null;
    if (!empty($tpl['gamme']) && $n['erreurs'] === []) {
        $src = sfAbGammeSource($sources, (array) $n['produits']);
        if ($src === null) { $n['erreurs'][] = 'Ces produits ne sont pas ensemble dans une gamme en cours ou une campagne du réseau.'; }
        else { $titreGamme = (string) $src['titre']; $n['source'] = sfAbSourceNom($src); $n['titre'] = $titreGamme; }
    }
    // Le siège (17/12/2026, src/assistantsiege.php) relit chaque magasin d'une proposition, et ne dessine que celui qu'il montre.
    if ($dessiner && $n['erreurs'] === []) {
        try { $n['image'] = sfAbApercu(sfAbVisuel($shop, $tpl, $n, $titreGamme)) ?: null; }
        catch (Throwable $e) { error_log('agentboutique : aperçu ' . $n['modele'] . ' ' . ($n['produit'] ?? '') . ' — ' . $e->getMessage()); }
    }
    return $n;
}

/** La clé d'une variation : modèle, produit (les produits de « La gamme », joints par +), fond, mise en page. */
function sfAbCle(array $n): string
{
    $prod = is_array($n['produits'] ?? null) && $n['produits'] ? implode('+', $n['produits']) : (string) ($n['produit'] ?? '');
    return $n['modele'] . '|' . $prod . '|' . ($n['fond'] ?? 'creme') . '|' . ($n['mise'] ?? 'vitrine')
        . (!empty($n['promotion']['id']) ? '|p' . (int) $n['promotion']['id'] : '') . (!empty($n['menu']['id']) ? '|m' . (int) $n['menu']['id'] : '')
        . (!empty($n['sansCadeau']) ? '|sc' : '') . (!empty($n['sansPastille']) ? '|sp' : '');
}

/**
 * POST prets {shop, produits[], variations 1..3, mises[], exclure[]} : pour chaque produit coché (de la gamme en cours ou
 * d'une campagne du réseau), ses variations, chacune un modèle du réseau à produit, un fond et une mise en page cochée
 * (`mises`, toutes par défaut), en diagonale (le premier produit commence au premier fond et à la première mise en page,
 * le suivant au deuxième…). « La gamme » cochée et deux produits cochés au moins d'une même source : un post de plus, ses
 * deux ou trois premiers produits ensemble (au-delà de SF_AB_PRETS_MAX s'il le faut). Sans jour : `jour` null, l'aperçu
 * est fait au premier jour ouvert.
 */
function sfAbPrets(string $shop, array $b): array
{
    [$sources] = sfAbSources($shop);
    $permis = sfAbPermis($sources);
    $ids = array_values(array_unique(array_map('strval', array_filter((array) ($b['produits'] ?? []), 'is_scalar'))));
    // Une catégorie entière (12/12/2026) : un post « La gamme » avec ses trois produits les plus vendus.
    $gammesDem = array_slice(array_values(array_unique(array_map('strval', array_filter((array) ($b['gammes'] ?? []), 'is_scalar')))), 0, SF_AB_GAMMES_MAX);
    if (!$ids && !$gammesDem) { throw new HttpError(422, 'Cochez au moins un produit.'); }
    if (count($ids) > SF_AB_PRETS_MAX) { throw new HttpError(422, SF_AB_PRETS_MAX . ' produits au plus.'); }
    foreach ($ids as $id) {
        if (!isset($permis[$id])) { throw new HttpError(422, 'Un produit coché n’est ni dans la gamme en cours, ni dans une campagne du réseau, ni au webshop de la boutique.'); }
    }
    // Un produit sans photo (12/12/2026) : pas de post pour lui (le visuel aurait un vide au milieu) ; dans une catégorie
    // entière, il passe son tour.
    $sans = sfAbSansPhoto($shop, $sources);
    $ids = array_values(array_filter($ids, static fn ($id) => !isset($sans[$id])));
    $ensembles = [];
    foreach ($gammesDem as $sid) {
        $x = array_values(array_filter($sources, static fn ($s) => (string) $s['id'] === $sid))[0] ?? null;
        if ($x === null) { throw new HttpError(422, 'Cette catégorie n’est plus au webshop de la boutique : relisez la liste.'); }
        $ens = array_slice(array_values(array_filter(array_map(static fn ($p) => (string) $p['id'], (array) $x['produits']), static fn ($id) => !isset($sans[$id]))), 0, 3);
        if (count($ens) >= 2) { $ensembles[] = [$x, $ens]; }
    }
    if (!$ids && !$ensembles) { throw new HttpError(422, 'Aucun de ces produits n’a de photo, ni dans la médiathèque ni sur le webshop : ajoutez-en une dans la médiathèque de TF Buddy.'); }
    $nv = max(1, min(SF_AB_VARIATIONS_MAX, (int) ($b['variations'] ?? 2)));
    // L'illustration choisie pour chaque produit (12/12/2026) : une clé par produit, relue au dessin.
    $illus = [];
    foreach ((array) ($b['illus'] ?? []) as $id => $c) { if (in_array((string) $id, $ids, true) && ($c = sfAbIllusCle($c)) !== null) { $illus[(string) $id] = $c; } }
    $exclure = array_flip(array_map('strval', array_filter((array) ($b['exclure'] ?? []), 'is_string')));
    // Les mises en page cochées (liste fermée) ; rien de reconnu : toutes.
    $voulues = array_values(array_intersect(array_keys(SOC_VA_MISES), array_map('strval', array_filter((array) ($b['mises'] ?? []), 'is_string'))));
    if (!$voulues) { $voulues = array_keys(SOC_VA_MISES); }
    // Sans prix (11/12/2026) : pour tout le lot ; « Le prix » n'a alors rien à écrire en grand.
    $sansPrix = !empty($b['sansPrix']);
    $mises = array_values(array_filter($voulues, static fn ($m) => $m !== 'gamme' && !($sansPrix && $m === 'prix')));
    if (!$mises && !in_array('gamme', $voulues, true)) { $mises = ['vitrine']; }
    $gamme = in_array('gamme', $voulues, true) || $ensembles ? sfAbModeleGamme() : null;
    if ($ensembles && $gamme === null) { throw new HttpError(409, 'Le réseau n’ouvre pas le modèle « La gamme » : cochez des produits plutôt qu’une catégorie entière.'); }
    // Jamais de promotion inventée (11/12/2026, Sam : « ne pas inventer de promotions », « seulement celles dispo dans
    // TFB ») : les variations ne tirent que les modèles sans remise, offre ni prix promotionnel propres ; ceux-là ne
    // servent qu'à porter une promotion de TF Buddy (plus bas).
    $modeles = array_values(array_filter(sfCmModeles(), static fn ($m) => ($m['product'] ?? 'aucun') === 'choix' && empty($m['gamme'])
        && (string) ($m['promo']['kind'] ?? 'aucune') === 'aucune'));
    usort($modeles, static fn ($a, $b) => (int) ($a['order'] ?? 99) <=> (int) ($b['order'] ?? 99));
    if (!$modeles && $gamme === null) { throw new HttpError(409, 'Le réseau n’ouvre aucun modèle de post sur un produit.'); }
    $tpls = sfAbModeles();
    $fonds = array_keys(SOC_VA_FONDS);
    $T = count($modeles); $F = count($fonds); $M = count($mises);
    $jour = sfAbJourProvisoire($shop);
    $out = []; $reste = 0;
    if ($T > 0 && $M > 0) {
        foreach ($ids as $i => $id) {
            // Les triplets (modèle, fond, mise en page) dans l'ordre où ils sont proposés : d'abord en diagonale, puis tous.
            $suite = [];
            for ($k = 0; $k < $T * $F * $M; $k++) { $suite[($k % $T) . ',' . (($i + $k) % $F) . ',' . (($i + $k) % $M)] ??= [$k % $T, ($i + $k) % $F, ($i + $k) % $M]; }
            for ($t = 0; $t < $T; $t++) { for ($f = 0; $f < $F; $f++) { for ($m = 0; $m < $M; $m++) { $suite[$t . ',' . $f . ',' . $m] ??= [$t, $f, $m]; } } }
            $pris = 0;
            foreach ($suite as [$t, $f, $m]) {
                $cle = $modeles[$t]['id'] . '|' . $id . '|' . $fonds[$f] . '|' . $mises[$m];
                if (isset($exclure[$cle])) { continue; }
                if ($pris >= $nv || count($out) >= SF_AB_PRETS_MAX) { $reste++; continue; }
                $n = sfAbPrete($shop, ['modele' => (string) $modeles[$t]['id'], 'produit' => $id, 'fond' => $fonds[$f], 'mise' => $mises[$m], 'sansPrix' => $sansPrix, 'illus' => $illus[$id] ?? null], $jour, $tpls);
                // Une mise en page que ce modèle ne permet pas (la promotion sans remise ni offre, la sélection sans autre
                // produit de la gamme, le prix sans prix) : la variation est écartée, pas redessinée en Vitrine.
                if ($n === null || ($n['mise'] ?? '') !== $mises[$m]) { continue; }
                $pris++;
                $out[] = ['jour' => null, 'du' => null, 'au' => null, 'cle' => sfAbCle($n), 'source' => $permis[$id]] + $n;
            }
        }
    }
    // « La gamme » : les produits cochés de la première source qui en porte deux au moins (« La gamme » cochée), puis
    // chaque catégorie entière demandée (12/12/2026).
    if ($gamme !== null) {
        $faits = [];
        $lots = [];
        if (in_array('gamme', $voulues, true)) {
            foreach ($sources as $x) {
                $ps = array_map(static fn ($p) => (string) $p['id'], (array) $x['produits']);
                $ens = array_slice(array_values(array_intersect($ids, $ps)), 0, 3);
                if (count($ens) >= 2) { $lots[] = [$x, $ens]; break; }
            }
        }
        foreach (array_merge($lots, $ensembles) as [$x, $ens]) {
            if (isset($faits[$k = implode('+', $ens)])) { continue; }
            $faits[$k] = true;
            $pris = false;
            foreach ($fonds as $k => $_) {
                $f = $fonds[(count($out) + $k) % $F];
                if (isset($exclure[$gamme['id'] . '|' . implode('+', $ens) . '|' . $f . '|gamme'])) { continue; }
                if ($pris) { $reste++; break; }
                $n = sfAbPrete($shop, ['modele' => (string) $gamme['id'], 'produits' => $ens, 'fond' => $f, 'mise' => 'gamme', 'sansPrix' => $sansPrix], $jour, $tpls, [$x]);
                if ($n === null) { break; }
                $pris = true;
                $out[] = ['jour' => null, 'du' => null, 'au' => null, 'cle' => sfAbCle($n), 'source' => sfAbSourceNom($x)] + $n;
            }
        }
    }
    // Un post par promotion du réseau et par menu de TF Buddy (12/12/2026, maquette posts-chaque-promo, Sam : « si le
    // produit a une ou des promotions ou des bundles, propose une visualisation de chaque ») : pour chaque produit coché,
    // chaque promotion qui vaut au calendrier (la plus proche d'abord), au modèle des promotions, l'aperçu au premier jour
    // où elle vaut ; puis chaque menu qu'il déclenche, au modèle sans promotion propre. SF_AB_PROMOS_PAR_PRODUIT au plus par
    // produit (les autres restent dans « Promo ▾ » de chaque post), au-delà de SF_AB_PRETS_MAX s'il le faut. Chacun prend le
    // fond et la mise en page suivants (après ceux des variations du produit) : choisir la promotion sur une variation ne
    // retombe pas sur ce post-ci (même clé).
    $promosLues = true; $menusLus = true;
    $mpromo = !empty($b['promos']) && $M > 0 ? sfAbModelePromo() : null;
    $msans = !empty($b['menus'] ?? $b['promos'] ?? false) && $M > 0 ? sfAbModeleSans() : null;
    if ($mpromo !== null || $msans !== null) {
        // au calendrier des posts (SF_CM_JOURS) et pas au-delà de l'horizon du réseau : un post ne se pose qu'à un jour du calendrier
        $fin = min(date('Y-m-d', strtotime($jour . ' +' . max(1, (int) sfRegles()['horizonJours']) . ' days')), date('Y-m-d', strtotime('+' . SF_CM_JOURS . ' days')));
        foreach ($ids as $i => $id) {
            $k = 0;
            if ($mpromo !== null && $promosLues) {
                $liste = sfAbPromos($shop, $id);
                if ($liste === null) { $promosLues = false; }
                $valent = [];
                foreach ($liste ?? [] as $x) {
                    // le premier jour où elle vaut, ses créneaux compris (12/12/2026)
                    $j = socPromoPremierJour($x, $jour, $fin);
                    if ($j === null) { continue; }
                    $valent[] = [$j, $x];
                }
                usort($valent, static fn ($a, $b) => strcmp($a[0], $b[0]));
                foreach ($valent as [$j, $x]) {
                    if ($k >= SF_AB_PROMOS_PAR_PRODUIT) { break; }
                    $f = $fonds[($i + $nv + $k) % $F]; $m = $mises[($i + $nv + $k) % $M];
                    $k++;
                    if (isset($exclure[$mpromo['id'] . '|' . $id . '|' . $f . '|' . $m . '|p' . (int) $x['id']])) { continue; }
                    $n = sfAbPrete($shop, ['modele' => (string) $mpromo['id'], 'produit' => $id, 'fond' => $f, 'mise' => $m, 'sansPrix' => $sansPrix, 'promotion' => (int) $x['id'], 'illus' => $illus[$id] ?? null], $j, $tpls);
                    if ($n !== null) { $out[] = ['jour' => null, 'cle' => sfAbCle($n), 'source' => $permis[$id], 'jourApercu' => $j] + $n; }
                }
            }
            if ($msans !== null && $menusLus && $k < SF_AB_PROMOS_PAR_PRODUIT) {
                $liste = sfAbMenus($shop, $id);
                if ($liste === null) { $menusLus = false; continue; }
                foreach ($liste as $x) {
                    if ($k >= SF_AB_PROMOS_PAR_PRODUIT) { break; }
                    $f = $fonds[($i + $nv + $k) % $F]; $m = $mises[($i + $nv + $k) % $M];
                    $k++;
                    if (isset($exclure[$msans['id'] . '|' . $id . '|' . $f . '|' . $m . '|m' . (int) $x['id']])) { continue; }
                    $n = sfAbPrete($shop, ['modele' => (string) $msans['id'], 'produit' => $id, 'fond' => $f, 'mise' => $m, 'sansPrix' => $sansPrix, 'menu' => (int) $x['id'], 'illus' => $illus[$id] ?? null], $jour, $tpls);
                    if ($n !== null) { $out[] = ['jour' => null, 'cle' => sfAbCle($n), 'source' => $permis[$id]] + $n; }
                }
            }
        }
    }
    return ['prets' => $out, 'reste' => $reste, 'jourApercu' => $jour, 'promotionsLues' => $promosLues, 'menusLus' => $menusLus];
}

/* --- Tout ce qui est lié au produit : ses illustrations (12/12/2026) -------------------------------------------------
 *
 * Sam : « il doit montrer tout ce qui est lié au produit (menu, promotion, campagne, illustration) » ; maquette
 * posts-tout-du-produit, « 1 oui 2 non 3 clic » : un clic sur une illustration la prend pour les posts de ce produit ; une
 * campagne est dite, pas postée ; le bloc s'ouvre d'un clic. Les promotions, les menus, la gamme et les campagnes sont déjà
 * dans `produits` ; seules les illustrations se lisent ici, au clic : la photo du webshop, les images de la Médiathèque de
 * TF Buddy que la boutique peut prendre, le dessin du catalogue. Le choix voyage avec le post (`illus`) et se relit au
 * dessin (`sfAbIllusPhoto`) : rien du navigateur n'entre dans un visuel, rien n'est gardé.
 */
const SF_AB_ILLUS_MAX = 6;        // images de la Médiathèque montrées pour un produit
const SF_AB_ILLUS_VIGNETTE = 160; // la largeur du dessin du catalogue rendu à l'écran

/** Une clé d'illustration : `webshop`, `dessin` ou `mtk:<n° du média>` ; autre chose : null (le choix d'office). */
function sfAbIllusCle(mixed $v): ?string
{
    return is_string($v) && preg_match('/^(webshop|dessin|mtk:[1-9]\d{0,11})$/', $v) ? $v : null;
}

/** Le produit du catalogue de la boutique, s'il est permis aux posts (gamme, campagne ou webshop) ; sinon 404 / 422. */
function sfAbProduitPermis(string $shop, string $produit): array
{
    $prod = null;
    foreach (sfCatalogue($shop) as $p) { if ((string) $p['id'] === $produit) { $prod = $p; break; } }
    if ($prod === null) { throw new HttpError(404, 'Ce produit n’est pas au catalogue de la boutique.'); }
    if (!isset(sfAbPermis(sfAbSources($shop)[0])[$produit])) { throw new HttpError(422, 'Ce produit n’est ni dans la gamme en cours, ni dans une campagne du réseau, ni au webshop de la boutique.'); }
    return $prod;
}

/** Le dessin du catalogue d'un produit (pas la bulle de repli), ou ''. */
function sfAbDessin(array $prod): string
{
    $img = (string) ($prod['img'] ?? '');
    return $img !== '' && $img !== SF_AB_ILLUS_VIDE ? $img : '';
}

/**
 * GET illustrations?shop=&produit= : {produit, illustrations: [{cle, genre, nom, url, detoure}], auto, mediathequeLue}.
 * `auto` : celle que les posts prennent sans choix (pour « En vitrine »). Les liens de la Médiathèque sont signés 15 min :
 * l'écran les montre, il ne les garde pas.
 */
function sfAbIllustrations(string $shop, string $produit): array
{
    if (!preg_match('/^[\w-]{1,40}$/', $produit)) { throw new HttpError(422, 'produit manquant.'); }
    $prod = sfAbProduitPermis($shop, $produit);
    $out = [];
    $photo = (string) ($prod['photo'] ?? '');
    if (str_starts_with($photo, 'https://')) { $out[] = ['cle' => 'webshop', 'genre' => 'webshop', 'nom' => 'photo du webshop', 'url' => $photo, 'detoure' => false]; }
    $api = (int) ($prod['apiId'] ?? 0); $lue = true; $auto = null;
    if ($api > 0) {
        $items = socMtkLue($api);
        if ($items === null) { $lue = false; }
        else {
            $boutique = ctype_digit($shop) ? (int) $shop : null;
            $c = socMtkChoisir($items, $api, $boutique, 'vitrine');
            $auto = $c !== null ? 'mtk:' . $c['id'] : null;
            $l = socMtkValables($items, $api, $boutique);
            // la boutique d'abord, puis les plus récentes ; le choix d'office toujours dans la liste
            usort($l, static fn ($a, $b) => [is_numeric($b['shop_id'] ?? null) ? 1 : 0, (string) ($b['created_at'] ?? ''), (int) $b['id']]
                <=> [is_numeric($a['shop_id'] ?? null) ? 1 : 0, (string) ($a['created_at'] ?? ''), (int) $a['id']]);
            if ($c !== null) { usort($l, static fn ($a, $b) => ((int) $b['id'] === $c['id']) <=> ((int) $a['id'] === $c['id'])); }
            foreach (array_slice($l, 0, SF_AB_ILLUS_MAX) as $it) {
                try { $url = socMtkLien((int) $it['id']); } catch (Throwable $e) { continue; }   // pas de lien : pas montrée
                $out[] = ['cle' => 'mtk:' . (int) $it['id'], 'genre' => 'mediatheque', 'nom' => is_numeric($it['shop_id'] ?? null) ? 'médiathèque, la vôtre' : 'médiathèque du réseau',
                    'url' => $url, 'detoure' => (int) ($it['cutout'] ?? 0) === 1];
            }
        }
    }
    $dessin = sfAbDessin($prod);
    if ($dessin !== '') {
        $url = sfAbApercu($dessin, SF_AB_ILLUS_VIGNETTE);
        if (str_starts_with($url, 'data:image/')) { $out[] = ['cle' => 'dessin', 'genre' => 'dessin', 'nom' => 'dessin du catalogue', 'url' => $url, 'detoure' => true]; }
    }
    $cles = array_column($out, 'cle');
    $auto ??= in_array('webshop', $cles, true) && $photo !== '' ? 'webshop' : ($dessin !== '' ? 'dessin' : null);
    return ['produit' => $produit, 'illustrations' => $out, 'auto' => $auto !== null && in_array($auto, $cles, true) ? $auto : null, 'mediathequeLue' => $lue];
}

/**
 * La photo d'un post selon l'illustration choisie, relue : la photo du webshop, une image de la Médiathèque que la boutique
 * peut prendre pour ce produit, le dessin du catalogue. Null (pas de choix, ou il ne vaut plus) : le choix d'office.
 */
function sfAbIllusPhoto(string $shop, array $prod, mixed $cle): ?array
{
    $cle = sfAbIllusCle($cle);
    if ($cle === null) { return null; }
    try {
        if ($cle === 'webshop') { $src = (string) ($prod['photo'] ?? ''); return $src !== '' ? ['cut' => false, 'img' => socVisImage($src)] : null; }
        if ($cle === 'dessin') { $src = sfAbDessin($prod); return $src !== '' ? ['cut' => true, 'img' => socVisImage($src)] : null; }
        $id = (int) substr($cle, 4); $api = (int) ($prod['apiId'] ?? 0);
        if ($api <= 0) { return null; }
        foreach (socMtkValables(socMtkListe($api), $api, ctype_digit($shop) ? (int) $shop : null) as $it) {
            if ((int) $it['id'] === $id) { return ['cut' => false, 'detoure' => (int) ($it['cutout'] ?? 0) === 1, 'mtk' => $id, 'img' => socMtkImage($id)]; }
        }
    } catch (Throwable $e) {
        error_log('agentboutique : illustration ' . $cle . ' — ' . $e->getMessage());
    }
    return null;
}

/**
 * POST apercus {shop, proposition} : un post relu et redessiné — un autre fond, une autre mise en page, posé à un jour,
 * ou changé dans le tiroir (modèle, produit de la gamme ou d'une campagne, remise, offre, période, heure). « La gamme »
 * garde ses produits, relus dans une même source. Rien n'est gardé.
 */
function sfAbApercuPost(string $shop, array $b): array
{
    $p = is_array($b['proposition'] ?? null) ? $b['proposition'] : throw new HttpError(422, 'proposition manquante.');
    $jour = (string) ($p['jour'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $jour) || date('Y-m-d', (int) strtotime($jour)) !== $jour) { $jour = sfAbJourProvisoire($shop); }
    $sources = sfAbSources($shop)[0];
    if (($p['produit'] ?? null) !== null && !isset(sfAbPermis($sources)[(string) $p['produit']])) {
        throw new HttpError(422, 'Ce produit n’est ni dans la gamme en cours, ni dans une campagne du réseau, ni au webshop de la boutique.');
    }
    $n = sfAbPrete($shop, $p, $jour, sfAbModeles(), $sources) ?? throw new HttpError(422, 'Ce modèle n’est pas (ou plus) ouvert par le réseau.');
    return ['proposition' => ['cle' => sfAbCle($n)] + $n];
}

/** GET pub-options : les budgets d'un dark post (ceux de Troop) ; fermé, la raison. Le montant se relit à la programmation. */
function sfAbPub(string $shop): array
{
    try { $o = socPpOptions($shop, ['via' => 'assistant'], null); }
    catch (HttpError $e) { return ['ouvert' => false, 'raison' => $e->getMessage(), 'options' => []]; }
    catch (Throwable $e) { error_log('agentboutique : budgets pub — ' . $e->getMessage()); return ['ouvert' => false, 'raison' => 'Le budget pub ne se lit pas pour l’instant : réessayez.', 'options' => []]; }
    $o['options'] = array_values(array_filter($o['options'], static fn ($x) => $x['n'] > 1));
    return $o;
}


/* --- « En faire un post » : une affiche de Troop, déclinée au format des réseaux (10/12/2026) ------------------------
 *
 * Sam, devant la maquette consultant_BO panel/docs/maquettes/cm-visuels-reseaux (question 3) : « Oui code comme dessiné ».
 * Sous une affiche composée par Troop dans l'Assistant IA du dashboard, le franchisé en fait un post : Troop décline
 * l'affiche en 1080 × 1350 (vérifiée au design system chez Troop) et écrit trois textes ; le franchisé en choisit un et
 * un jour ; le cockpit remet ici le visuel (pris chez Troop, de serveur à serveur : jamais du navigateur) et le texte.
 * Le post part par le modèle « Avec Trooper » (`fp-trooper`) et `sfPostCreer` : quota, délai, horizon, jours, heures,
 * validation du réseau, pas de lien libre. Le réseau ferme « Avec Trooper » : la route répond 403 et l'écran n'offre plus
 * le bouton (`affiches.ouvert` du calendrier). Rejouée (même affiche), elle ne crée rien de plus.
 */

const SF_AB_AFFICHE_DIM = [1080, 1350];

/** Ce que l'écran doit savoir pour offrir « En faire un post » : ouvert ou non, les langues de la Page, les canaux. */
function sfAbAffichesEtat(string $shop): array
{
    $tpl = socTrModele();
    $c = $tpl ? sfAbCanaux($tpl) : ['fb' => false, 'ig' => false];
    $langs = array_values(array_intersect((array) (socShop($shop)['langs'] ?? ['fr']), ['fr', 'nl'])) ?: ['fr'];
    return ['ouvert' => $tpl !== null && ($c['fb'] || $c['ig']), 'langues' => $langs, 'canaux' => $c, 'heure' => '11:00'];
}

/** Un post de la boutique déjà programmé pour cette affiche (sa clé, gardée dans `trooper.proposition`). */
function sfAbAfficheDeja(string $shop, string $cle): ?array
{
    foreach (socItems('posts') as $p) {
        if (($p['origin'] ?? '') !== 'franchise' || !empty($p['refus']) || ($p['status'] ?? '') === 'Brouillon') { continue; }
        if (!in_array($shop, array_map('strval', (array) ($p['shops'] ?? [])), true)) { continue; }
        if ((string) ($p['trooper']['proposition'] ?? '') === $cle) { return $p; }
    }
    return null;
}

/**
 * Programme le post d'une affiche : {shop, cle « affiche:<n° chez Troop> », jour, visuel (data: PNG ou JPEG, 1080 × 1350),
 * texte {fr, nl}, titre}. Rend {ok, deja, id, statut, jour, heure, titre, canaux, semaine}.
 */
function sfAbAffiche(string $shop, array $b): array
{
    $etat = sfAbAffichesEtat($shop);
    if (!$etat['ouvert']) { throw new HttpError(403, '« Avec Trooper » est fermé par le réseau : une affiche ne part pas en post.'); }
    $cle = (string) ($b['cle'] ?? '');
    if (!preg_match('/^affiche:\d{1,12}$/', $cle)) { throw new HttpError(422, 'cle : affiche:<n°>.'); }
    $jour = (string) ($b['jour'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $jour) || date('Y-m-d', (int) strtotime($jour)) !== $jour) { throw new HttpError(422, 'Jour invalide (AAAA-MM-JJ).'); }
    $semaine = static fn (): array => sfAbSemaines($shop, [sfLundi($jour)])[0];
    if (($deja = sfAbAfficheDeja($shop, $cle)) !== null) {
        return ['ok' => true, 'deja' => true, 'id' => (string) $deja['id'], 'statut' => (string) ($deja['status'] ?? ''), 'jour' => (string) ($deja['date'] ?? ''),
            'heure' => (string) ($deja['time'] ?? ''), 'titre' => (string) ($deja['title'] ?? ''), 'canaux' => ['fb' => !empty($deja['fb']), 'ig' => !empty($deja['ig'])],
            'semaine' => sfAbSemaines($shop, [sfLundi((string) ($deja['date'] ?? $jour))])[0]];
    }
    $v = (string) ($b['visuel'] ?? '');
    $octets = preg_match('#^data:image/(png|jpeg);base64,#', $v, $m) && strlen($v) <= 6_000_000 ? base64_decode(substr($v, strlen($m[0])), true) : false;
    $dim = $octets !== false && $octets !== '' ? @getimagesizefromstring($octets) : false;
    if (!$dim || [(int) $dim[0], (int) $dim[1]] !== SF_AB_AFFICHE_DIM || !in_array($dim[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
        throw new HttpError(422, 'Le visuel doit être une image PNG ou JPEG de 1080 × 1350.');
    }
    $t = is_array($b['texte'] ?? null) ? $b['texte'] : [];
    $p = sfPostCreer($shop, [
        'template' => 'fp-trooper', 'fb' => $etat['canaux']['fb'], 'ig' => $etat['canaux']['ig'], 'date' => $jour, 'time' => sfCmHeure($jour, ''),
        'visual' => $v, 'texte' => (string) ($t['fr'] ?? ''), 'texteNl' => (string) ($t['nl'] ?? ''), 'titre' => (string) ($b['titre'] ?? ''),
        'postType' => 'Produit', 'link' => 'webshop', 'trooper' => ['proposition' => $cle, 'type' => 'affiche', 'gabarit' => 'affiche-4x5'],
    ], ['via' => 'assistant']);
    return ['ok' => true, 'deja' => false, 'id' => (string) $p['id'], 'statut' => (string) $p['status'], 'jour' => $jour, 'heure' => (string) $p['time'],
        'titre' => (string) $p['title'], 'canaux' => $etat['canaux'], 'semaine' => $semaine()];
}

/** La story déjà soumise pour ce film au trait (sa clé, gardée dans `filmCle`) : le même clic ne crée jamais deux posts. */
function sfAbFilmDeja(string $shop, string $cle): ?array
{
    foreach (socItems('posts') as $p) {
        if ((string) ($p['filmCle'] ?? '') !== $cle) { continue; }
        if (!in_array($shop, array_map('strval', (array) ($p['shops'] ?? [])), true)) { continue; }
        return $p;
    }
    return null;
}

/**
 * Le film au trait qu'un magasin remet au réseau (01/01/2027, lot 2 de la spec des films au trait ; le clic du franchisé
 * dans le dashboard, `panel/src/assistant_film.php`) : {shop, cle « film:<n° chez Troop> », video (l'adresse du rendu chez
 * la régie), titre, phrase, duree, largeur, hauteur}. Le MP4 est repris CHEZ LA RÉGIE et versé dans la médiathèque de TF
 * Buddy, puis la story part en validation du franchiseur (`mar_sa_validation`, « À valider ») comme celles du siège : rien
 * ne part chez Meta sans approbation, et Sam valide chaque post un par un. Rend {ok, deja, id, statut, quand, titre}.
 */
function sfAbFilm(string $shop, array $b): array
{
    $etat = sfAbAffichesEtat($shop);
    if (!$etat['ouvert']) { throw new HttpError(403, '« Avec Trooper » est fermé par le réseau : un film ne part pas en story.'); }
    if (!$etat['canaux']['fb']) { throw new HttpError(403, 'La Page Facebook du magasin n’est pas reliée : la story ne peut pas partir.'); }
    $cle = (string) ($b['cle'] ?? '');
    if (!preg_match('/^film:\d{1,12}$/', $cle)) { throw new HttpError(422, 'cle : film:<n°>.'); }
    if (($deja = sfAbFilmDeja($shop, $cle)) !== null) {
        return ['ok' => true, 'deja' => true, 'id' => (string) $deja['id'], 'statut' => (string) ($deja['status'] ?? ''),
            'quand' => trim(((string) ($deja['date'] ?? '')) . ' ' . ((string) ($deja['time'] ?? ''))), 'titre' => (string) ($deja['title'] ?? '')];
    }
    // La vidéo : une story rendue par la régie, jamais des octets venus de l'écran (socCmPubRenduRegie la vérifie).
    $rendu = socCmPubRenduRegie($b['video'] ?? null);
    $duree = socCmPubDuree(['duree' => $b['duree'] ?? null], []);
    if ($duree === null) { throw new HttpError(422, 'duree : la durée du film, en secondes.'); }
    $nom = mb_substr(trim((string) ($b['titre'] ?? '')), 0, 120) ?: 'Film au trait';
    // Le jour : le premier que le calendrier du réseau ouvre à ce magasin (le magasin n'a pas choisi d'heure).
    $jour = '';
    foreach (sfCmCalendrier($shop)['jours'] as $j) { if (!empty($j['ouvert'])) { $jour = (string) $j['jour']; break; } }
    if ($jour === '') { throw new HttpError(409, 'Aucun jour n’est ouvert pour ce magasin : le film attend (quota de la semaine, ou jours fermés par le réseau).'); }
    $le = $jour . ' ' . sfCmHeure($jour, (string) $etat['heure']);
    // Le MP4 part dans la médiathèque de TF Buddy hors de la transaction (plusieurs Mo).
    if (function_exists('set_time_limit')) { @set_time_limit(300); }
    $tfbId = socCmPubVerserTfb($rendu, ['nom' => $nom, 'filmId' => $cle], (string) (socShop($shop)['name'] ?? ''), $cle);
    $auteur = 'Magasin ' . (string) (socShop($shop)['name'] ?? $shop);
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        if (($deja = sfAbFilmDeja($shop, $cle)) !== null) {   // deux clics en même temps : le premier a gagné
            $pdo->commit();
            return ['ok' => true, 'deja' => true, 'id' => (string) $deja['id'], 'statut' => (string) ($deja['status'] ?? ''),
                'quand' => trim(((string) ($deja['date'] ?? '')) . ' ' . ((string) ($deja['time'] ?? ''))), 'titre' => (string) ($deja['title'] ?? '')];
        }
        $cid = 'cm' . bin2hex(random_bytes(8));
        $post = array_replace(socCmPubStoryPost([
            'contentId' => $cid, 'titre' => 'Story · ' . $nom, 'le' => $le, 'magasin' => $shop, 'fb' => true, 'ig' => false,
            'campagne' => null, 'boost' => 0, 'source' => 'film_trait', 'conversation' => null, 'auteur' => $auteur,
            'tfbId' => $tfbId, 'rendu' => $rendu, 'filmId' => $cle, 'filmNom' => $nom, 'duree' => $duree, 'sourceVideo' => null,
        ]), [
            // D'où il vient : la clé du film chez Troop (pas deux stories pour le même), et le magasin qui l'a demandé.
            'filmCle' => $cle, 'filmDe' => 'magasin', 'filmPhrase' => mb_substr(trim((string) ($b['phrase'] ?? '')), 0, 400),
        ]);
        socItemPut('posts', $post);
        socUnqueue($cid);
        socCmPubValidationDemander($cid, $auteur, $le . ':00', 0);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    socLog($auteur, 'Community manager', '« ' . $post['title'] . ' » soumise à validation, pour ' . socCmPubQuandLibelle($le));
    return ['ok' => true, 'deja' => false, 'id' => $cid, 'statut' => 'À valider', 'quand' => $le, 'titre' => (string) $post['title']];
}
