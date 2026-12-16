<?php
declare(strict_types=1);

/**
 * Créer un post : le catalogue tel que le webshop le présente, lu dans l'API TFBuddy.
 *
 *   catégorie (groupe de catégories, ex. « Traiteur »)  — illustration du webshop
 *     → sous-catégorie (catégorie, ex. « Sandwiches garnis ») — illustration du webshop
 *       → produit — photo du webshop, prix de vente de la boutique choisie
 *   gamme (période de disponibilité, ex. « Automnale ») — photo de la gamme
 *
 * Sources (lecture seule) :
 *  - GET /shops/{id}/products/available?webshop_active=1&alias_type=webshop
 *        &include=webshop,portions,availability_periods,webshop_availability
 *    (l'appel du webshop : produits vendus en ligne, leur catégorie et son groupe avec leurs
 *    illustrations, la photo du produit, `portion_price` = prix de vente de la boutique) ;
 *  - GET /product-availability-periods (les gammes, avec leur photo) ;
 *  - GET /admin/promotions/{bundles|buy-x-get-y|quantity|scheduled-product-discount}[/{id}]
 *    (promotions et bundles : le détail porte les produits et catégories visés) ;
 *  - GET /webshop/shops/{id}/products/{p}/menus (les formules d'un produit).
 *
 * Un prix n'a de sens que pour une boutique : plusieurs boutiques visées, pas de prix.
 */

const SOC_NAV_CACHE = 1800;     // catalogue d'une boutique : 30 min
const SOC_PROMO_PAGES = 30;     // pages d'une liste de promotions lues au plus

/** URL d'une image du webshop (`{url: …}`) ou rien. */
function socNavImage(mixed $x): ?string
{
    $u = is_array($x) ? (string) ($x['url'] ?? '') : '';
    return preg_match('#^https://#', $u) ? $u : null;
}

/** Les boutiques du réseau qui ont une caisse (identifiant numérique de l'API). */
function socNavBoutiques(): array
{
    return array_values(array_filter(array_map(static fn ($s) => (string) $s['id'], socReseau()), 'ctype_digit'));
}

/**
 * La navigation du catalogue. `$shop` : la boutique dont on veut les prix (une seule) ;
 * vide : la structure seule, lue sur la première boutique, sans prix.
 */
function socNavCatalogue(string $shop = '', bool $forcer = false): array
{
    $caisses = socNavBoutiques();
    $prix = $shop !== '' && in_array($shop, $caisses, true);
    $ref = $prix ? $shop : ($caisses[0] ?? '');
    if ($ref === '') { throw new HttpError(409, 'aucune boutique de caisse : catalogue indisponible'); }
    $cache = socSetting('tfb_cache_nav');
    $cache = is_array($cache) && ($cache['v'] ?? 0) === 1 ? $cache : ['v' => 1, 'shops' => []];
    $c = $cache['shops'][$ref] ?? null;
    if ($forcer || !is_array($c) || ($c['le'] ?? 0) < time() - SOC_NAV_CACHE) {
        $c = socNavLire($ref);
        $cache['shops'][$ref] = $c;
        socSettingPut('tfb_cache_nav', $cache, false);
    }
    $out = $c['data'];
    $out['shop'] = $prix ? $shop : null;
    $out['prix'] = $prix;
    if (!$prix) { foreach ($out['produits'] as &$p) { $p['prix'] = null; } unset($p); }
    return $out;
}

/** Lit le catalogue webshop d'une boutique et le met en forme (groupes, catégories, produits, gammes). */
function socNavLire(string $shop): array
{
    $q = 'webshop_active=1&alias_type=webshop&include=webshop,portions,availability_periods,webshop_availability';
    $fr = Tfb::liste(Tfb::get('/shops/' . $shop . '/products/available?lang_code=fr&' . $q));
    $nl = [];
    try { foreach (Tfb::liste(Tfb::get('/shops/' . $shop . '/products/available?lang_code=nl&' . $q)) as $p) { $nl[(string) ($p['id'] ?? '')] = (string) ($p['name'] ?? ''); } }
    catch (Throwable $e) { /* sans les noms NL */ }
    $groupes = []; $cats = []; $produits = []; $parGamme = [];
    foreach ($fr as $p) {
        if (!is_array($p) || empty($p['id']) || empty($p['is_active'])) { continue; }
        $c = is_array($p['category'] ?? null) ? $p['category'] : [];
        $cid = (int) ($p['id_category'] ?? ($c['id'] ?? 0));
        $g = is_array($c['groups'][0] ?? null) ? $c['groups'][0] : null;
        $gid = $g ? (int) $g['id'] : 0;
        if ($gid && !isset($groupes[$gid])) { $groupes[$gid] = ['id' => $gid, 'name' => trim((string) ($g['name'] ?? $g['base_name'] ?? '')), 'image' => socNavImage($g['webshop_image'] ?? null), 'cats' => [], 'n' => 0]; }
        if ($cid && !isset($cats[$cid])) {
            $cats[$cid] = ['id' => $cid, 'name' => trim((string) ($c['name'] ?? $p['category_name'] ?? '')), 'image' => socNavImage($c['webshop_image'] ?? null), 'groupe' => $gid ?: null, 'n' => 0];
            if ($gid) { $groupes[$gid]['cats'][] = $cid; }
        }
        if ($gid) { $groupes[$gid]['n']++; }
        if ($cid) { $cats[$cid]['n']++; }
        $gammes = [];
        foreach ((array) ($p['availability_periods'] ?? []) as $a) { if (!empty($a['id'])) { $gammes[] = (int) $a['id']; $parGamme[(int) $a['id']] = ($parGamme[(int) $a['id']] ?? 0) + 1; } }
        $prix = is_numeric($p['portion_price'] ?? null) ? round((float) $p['portion_price'], 2) : null;
        $web = is_numeric($p['webshop']['price_gross'] ?? null) ? round((float) $p['webshop']['price_gross'], 2) : null;
        $produits[] = ['id' => (int) $p['id'], 'name' => socNomTfb((string) $p['name']), 'nameNl' => socNomTfb(($nl[(string) $p['id']] ?? '') ?: (string) $p['name']),
            'image' => socNavImage($p['webshop_image'] ?? null), 'cat' => $cid ?: null, 'groupe' => $gid ?: null,
            'prix' => $prix, 'prixWeb' => $web, 'gammes' => $gammes, 'formules' => !empty($p['has_menu_options'])];
    }
    // Les gammes vendues sur le webshop (et actives), avec leur photo et le nombre de produits.
    $listeGammes = [];
    try {
        foreach (Tfb::liste(Tfb::get('/product-availability-periods?lang_code=fr')) as $g) {
            if (!is_array($g) || empty($g['id']) || empty($g['is_active'])) { continue; }
            $listeGammes[] = ['id' => (int) $g['id'], 'name' => trim(preg_replace('/^[^\p{L}\p{N}]+/u', '', (string) ($g['name'] ?? ''))),
                'image' => socNavImage($g['photo'] ?? null), 'description' => trim((string) ($g['description'] ?? '')), 'webshop' => !empty($g['webshop_active']),
                'du' => isset($g['from_md']) ? sprintf('%02d/%02d', (int) $g['from_md'] % 100, intdiv((int) $g['from_md'], 100)) : null,
                'au' => isset($g['to_md']) ? sprintf('%02d/%02d', (int) $g['to_md'] % 100, intdiv((int) $g['to_md'], 100)) : null,
                'n' => $parGamme[(int) $g['id']] ?? 0];
        }
    } catch (Throwable $e) { /* sans les gammes */ }
    usort($produits, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));
    $groupes = array_values($groupes); usort($groupes, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));
    return ['le' => time(), 'data' => ['groupes' => $groupes, 'categories' => array_values($cats), 'produits' => $produits, 'gammes' => $listeGammes, 'lu' => date('Y-m-d H:i'), 'source' => $shop]];
}

/**
 * Le plan du webshop, tiré des catalogues déjà lus (cache) : catégorie → son groupe (0 : sans groupe),
 * produit → sa catégorie. Sert aux liens directs (socWebshopUrl). Une catégorie ou un produit absent
 * du plan relit le catalogue une fois par requête (lecture TFBuddy, 30 min de cache).
 */
function socWebshopPlan(int $categorie = 0, int $produit = 0): array
{
    static $relu = false;
    $plan = socWebshopPlanCache();
    $manque = ($categorie > 0 && !array_key_exists($categorie, $plan['cats'])) || ($produit > 0 && !isset($plan['prods'][$produit]));
    if ($manque && !$relu && Tfb::configured('admin')) {
        $relu = true;
        try { socNavCatalogue(''); $plan = socWebshopPlanCache(); } catch (Throwable $e) { /* le lien garde ce qu'on sait */ }
    }
    return $plan;
}

/** Le plan du webshop tel que les catalogues en cache le donnent, sans appel. */
function socWebshopPlanCache(): array
{
    $plan = ['cats' => [], 'prods' => []];
    $cache = socSetting('tfb_cache_nav');
    foreach ((array) (is_array($cache) ? ($cache['shops'] ?? []) : []) as $c) {
        foreach ((array) ($c['data']['categories'] ?? []) as $x) {
            if (!empty($x['id'])) { $plan['cats'][(int) $x['id']] = max((int) ($x['groupe'] ?? 0), (int) ($plan['cats'][(int) $x['id']] ?? 0)); }
        }
        foreach ((array) ($c['data']['produits'] ?? []) as $x) {
            if (!empty($x['id']) && !empty($x['cat'])) { $plan['prods'][(int) $x['id']] = (int) $x['cat']; }
        }
    }
    return $plan;
}

/* --- offres exactes à la publication ------------------------------------------------------ */

/** Une publication arrêtée parce qu'une donnée du post n'est plus exacte (prix, promotion). */
final class SocBlocage extends RuntimeException {}

/**
 * Les données d'offre d'un post sont-elles encore exactes ? Rend les écarts (liste vide : tout
 * est exact). Relu dans TFBuddy (caches 30 et 15 min) :
 *  - le prix du produit choisi pour une boutique (catalogue.prix, catalogue.shop) face à son prix
 *    de vente actuel ;
 *  - la promotion du post (offre.id) : toujours active, dans ses dates au jour de publication, et
 *    valable dans la boutique publiée (`$shopId` ; vide : toutes celles du post).
 * Si TFBuddy ne répond pas, rien n'est affirmé : la liste reste vide et `$injoignable` le dit.
 */
/**
 * Le prix d'un produit du webshop dans chaque boutique (« Prix de chaque boutique » du générateur) :
 * shopId → prix de vente de la boutique (TFBuddy, son catalogue en cache 30 min), ou null (produit absent,
 * prix non renseigné, magasin test sans caisse, TFBuddy injoignable).
 */
function socPrixParBoutique(int $produit, array $shops): array
{
    $out = [];
    foreach (array_slice(array_values(array_unique(array_map('strval', $shops))), 0, 60) as $sid) {
        $s = socShop($sid);
        if ($s === null || !empty($s['test']) || !ctype_digit($sid)) { $out[$sid] = null; continue; }
        try { $nav = socNavCatalogue($sid); } catch (Throwable $e) { $out[$sid] = null; continue; }
        $p = null;
        foreach ((array) ($nav['produits'] ?? []) as $x) { if ((int) $x['id'] === $produit) { $p = $x; break; } }
        $out[$sid] = !empty($nav['prix']) && $p !== null && $p['prix'] !== null ? (float) $p['prix'] : null;
    }
    return $out;
}

function socVerifierOffres(array $post, ?string $shopId = null, ?bool &$injoignable = null): array
{
    $injoignable = false;
    $ecarts = [];
    $noms = []; foreach (socShops() as $sh) { $noms[(string) $sh['id']] = (string) $sh['name']; }
    $cat = is_array($post['catalogue'] ?? null) ? $post['catalogue'] : null;
    try {
        if ($cat && ($cat['kind'] ?? '') === 'produit' && isset($cat['prix']) && is_numeric($cat['prix']) && !empty($cat['shop'])) {
            $shop = (string) $cat['shop'];
            $nav = socNavCatalogue($shop);
            $p = null; foreach ((array) ($nav['produits'] ?? []) as $x) { if ((int) $x['id'] === (int) ($cat['id'] ?? 0)) { $p = $x; break; } }
            $nom = (string) ($cat['name'] ?? 'le produit');
            if ($p === null) { $ecarts[] = '« ' . $nom . ' » n’est plus en vente sur le webshop de ' . ($noms[$shop] ?? $shop); }
            elseif ($p['prix'] === null || abs((float) $p['prix'] - (float) $cat['prix']) > 0.004) {
                $ecarts[] = 'prix de « ' . $nom . ' » changé dans TFBuddy : ' . socEur($cat['prix']) . ' → ' . ($p['prix'] !== null ? socEur($p['prix']) : 'non renseigné');
            }
        }
        // Un prix par boutique : celui de chaque boutique visée (ou de la seule boutique qui publie), relu dans TFBuddy.
        $pb = is_array($post['prixParBoutique'] ?? null) ? $post['prixParBoutique'] : [];
        if ($cat && ($cat['kind'] ?? '') === 'produit' && $pb) {
            $nom = (string) ($cat['name'] ?? 'le produit');
            foreach ($shopId !== null && $shopId !== '' ? [$shopId] : array_map('strval', array_keys($pb)) as $sid) {
                if (!is_numeric($pb[$sid] ?? null)) { continue; }
                $nav = socNavCatalogue($sid);
                $p = null; foreach ((array) ($nav['produits'] ?? []) as $x) { if ((int) $x['id'] === (int) ($cat['id'] ?? 0)) { $p = $x; break; } }
                if ($p === null) { $ecarts[] = '« ' . $nom . ' » n’est plus en vente sur le webshop de ' . ($noms[$sid] ?? $sid); }
                elseif ($p['prix'] === null || abs((float) $p['prix'] - (float) $pb[$sid]) > 0.004) {
                    $ecarts[] = 'prix de « ' . $nom . ' » à ' . ($noms[$sid] ?? $sid) . ' changé dans TFBuddy : ' . socEur($pb[$sid]) . ' → ' . ($p['prix'] !== null ? socEur($p['prix']) : 'non renseigné');
                }
            }
        }
        $of = is_array($post['offre'] ?? null) ? $post['offre'] : null;
        if ($of && !empty($of['id']) && ($of['genre'] ?? 'promotion') === 'promotion' && !Tfb::configured('admin')) { $injoignable = true; $of = null; }
        if ($of && !empty($of['id']) && ($of['genre'] ?? 'promotion') === 'promotion') {
            $x = null; foreach (socPromotions() as $pr) { if ((int) $pr['id'] === (int) $of['id']) { $x = $pr; break; } }
            $nom = (string) ($of['nom'] ?? $of['libelle'] ?? 'la promotion');
            $jour = (string) ($post['date'] ?? date('Y-m-d'));
            if ($x === null) { $ecarts[] = 'la promotion « ' . $nom . ' » n’est plus active dans TFBuddy'; }
            else {
                if (!empty($x['au']) && $x['au'] < $jour) { $ecarts[] = 'la promotion « ' . $nom . ' » se termine le ' . date('d/m/Y', strtotime($x['au'])) . ', avant la publication'; }
                if (!empty($x['du']) && $x['du'] > $jour) { $ecarts[] = 'la promotion « ' . $nom . ' » ne commence que le ' . date('d/m/Y', strtotime($x['du'])); }
                $cibles = $shopId !== null && $shopId !== '' ? [$shopId] : array_map('strval', (array) ($post['shops'] ?? []));
                if (empty($x['tous'])) {
                    $hors = array_values(array_filter($cibles, static fn ($id) => ctype_digit($id) && !in_array($id, (array) $x['shops'], true)));
                    if ($hors) { $ecarts[] = 'la promotion « ' . $nom . ' » n’est pas valable à ' . implode(', ', array_map(static fn ($id) => $noms[$id] ?? $id, $hors)); }
                }
            }
        }
    } catch (TfbError | HttpError $e) {
        $injoignable = true;
    }
    return $ecarts;
}

/* --- textes sur le visuel ----------------------------------------------------------------- */

/**
 * Les modèles d'étiquette enregistrés depuis le générateur (réglage `etiquettes_modeles`) : un style
 * de texte posé sur le visuel (forme, police, couleurs de la palette, taille, rotation, position).
 * Champs connus seulement, valeurs bornées, 40 modèles au plus.
 */
function socEtiquettesModeles(mixed $liste): array
{
    $formes = ['etiquette', 'pastille', 'bandeau', 'texte'];
    $polices = ['titre', 'gras', 'texte', 'script'];
    $couleurs = ['creme', 'beige', 'beige-clair', 'blanc', 'abricot', 'ruby', 'noir', 'popup', 'ambre'];
    $out = [];
    foreach (is_array($liste) ? $liste : [] as $m) {
        if (!is_array($m)) { continue; }
        $nom = trim(mb_substr((string) ($m['nom'] ?? ''), 0, 60));
        $id = preg_replace('/[^\w-]/', '', (string) ($m['id'] ?? ''));
        if ($nom === '' || $id === '') { continue; }
        $borne = static fn ($v, int $a, int $b, int $d) => is_numeric($v) ? max($a, min($b, (int) round((float) $v))) : $d;
        $out[] = ['id' => substr($id, 0, 40), 'nom' => $nom,
            'forme' => in_array($m['forme'] ?? '', $formes, true) ? $m['forme'] : 'etiquette',
            'police' => in_array($m['police'] ?? '', $polices, true) ? $m['police'] : 'titre',
            'couleur' => in_array($m['couleur'] ?? '', $couleurs, true) ? $m['couleur'] : 'blanc',
            'fond' => in_array($m['fond'] ?? '', $couleurs, true) ? $m['fond'] : null,
            'taille' => $borne($m['taille'] ?? null, 16, 220, 56), 'rot' => $borne($m['rot'] ?? null, -45, 45, 0),
            'x' => $borne($m['x'] ?? null, 0, 100, 50), 'y' => $borne($m['y'] ?? null, 0, 100, 50)];
        if (count($out) >= 40) { break; }
    }
    return $out;
}

/**
 * Les modèles de visuel complets enregistrés depuis le générateur (réglage `visuels_modeles`) :
 * style, format, fond, logo, fondu, illustration, textes posés, éléments affichés et textes fixes
 * (sur-titre, phrase, unité, site). Le produit, le prix et la photo restent ceux du post.
 * Champs connus seulement, valeurs bornées, 30 modèles au plus.
 */
function socVisuelsModeles(mixed $liste): array
{
    $mot = static fn ($v, array $ok, ?string $d) => in_array($v, $ok, true) ? $v : $d;
    $num = static fn ($v, int $a, int $b, int $d) => is_numeric($v) ? max($a, min($b, (int) round((float) $v))) : $d;
    $txt = static fn ($v, int $n) => trim(mb_substr((string) ($v ?? ''), 0, $n));
    $couleurs = ['creme', 'beige', 'beige-clair', 'blanc', 'abricot', 'ruby', 'noir', 'popup', 'ambre'];
    $out = [];
    foreach (is_array($liste) ? $liste : [] as $m) {
        if (!is_array($m) || !is_array($m['v'] ?? null)) { continue; }
        $id = substr((string) preg_replace('/[^\w-]/', '', (string) ($m['id'] ?? '')), 0, 40);
        $nom = $txt($m['nom'] ?? '', 60);
        if ($id === '' || $nom === '') { continue; }
        $v = $m['v'];
        $w = ['style' => preg_match('/^[a-z]{2,20}$/', (string) ($v['style'] ?? '')) ? (string) $v['style'] : 'epure',
            'format' => $mot($v['format'] ?? '', ['carre', 'portrait', 'story', 'paysage'], 'carre'),
            'fond' => $mot($v['fond'] ?? null, $couleurs, null),
            'logo' => $mot($v['logo'] ?? 'auto', ['auto', 'fonce', 'clair', 'noir', 'ruby', 'abricot', 'creme'], 'auto'),
            'fondu' => $num($v['fondu'] ?? null, 0, 100, 60), 'cutMode' => $mot($v['cutMode'] ?? 'auto', ['auto', 'cut', 'full'], 'auto'),
            'phraseFont' => $mot($v['phraseFont'] ?? 'script', ['script', 'display', 'sans'], 'script'),
            'phraseColor' => $mot($v['phraseColor'] ?? 'auto', array_merge(['auto', 'gris'], $couleurs), 'auto')];
        // La couleur choisie pour chaque texte du visuel (palette de la marque ; absente : celle du style).
        $w['couleurs'] = [];
        foreach (['eyebrow', 'title', 'price', 'unit', 'promo', 'promoSub', 'site'] as $k) {
            $c = $mot(((array) ($v['couleurs'] ?? []))[$k] ?? null, array_merge(['gris'], $couleurs), null);
            if ($c !== null) { $w['couleurs'][$k] = $c; }
        }
        foreach (['showLogo', 'showEyebrow', 'showTitle', 'showPhrase', 'showPrice', 'showPromo', 'showSite'] as $k) { if (array_key_exists($k, $v)) { $w[$k] = (bool) $v[$k]; } }
        foreach (['eyebrow' => 80, 'phrase' => 160, 'unit' => 40, 'site' => 60] as $k => $n) { if (isset($v[$k])) { $w[$k] = $txt($v[$k], $n); } }
        $il = is_array($v['illus'] ?? null) ? $v['illus'] : null;
        $w['illus'] = $il && preg_match('#^img/(illus|products)/[\w./-]+\.png$#', (string) ($il['src'] ?? '')) && !str_contains((string) $il['src'], '..')
            ? ['src' => (string) $il['src'], 'name' => $txt($il['name'] ?? '', 60), 'x' => $num($il['x'] ?? null, 0, 100, 82), 'y' => $num($il['y'] ?? null, 0, 100, 18),
                'taille' => $num($il['taille'] ?? null, 5, 80, 28), 'trait' => $mot($il['trait'] ?? 'auto', ['auto', 'origine', 'ruby', 'noir', 'blanc', 'abricot', 'creme'], 'auto')] : null;
        $w['textes'] = [];
        foreach (array_slice((array) ($v['textes'] ?? []), 0, 8) as $t) {
            if (!is_array($t)) { continue; }
            $e = socEtiquettesModeles([['id' => 'x', 'nom' => 'x'] + $t])[0] ?? null;
            if ($e === null) { continue; }
            unset($e['nom']);
            $w['textes'][] = ['id' => 't' . substr(md5(json_encode($t)), 0, 10), 'txt' => $txt($t['txt'] ?? '', 80), 'sous' => $txt($t['sous'] ?? '', 80)] + array_diff_key($e, ['id' => 1]);
        }
        $out[] = ['id' => $id, 'nom' => $nom, 'v' => $w];
        if (count($out) >= 30) { break; }
    }
    return $out;
}

/* --- images du webshop ---------------------------------------------------------------------- */

/**
 * Une image du catalogue servie par le module (même origine que l'écran). Les photos du webshop
 * sont sur Cloudflare R2, sans en-tête CORS : un visuel qui les dessine ne peut plus être exporté
 * en image, et le post partait avec la photo brute au lieu du visuel composé (logo, titre, prix).
 * Seules passent les images https d'un hôte R2 public (*.r2.dev) ou d'un hôte d'image du
 * catalogue en cache ; pas de redirection suivie, une image reconnue à ses octets, 15 Mo au plus.
 */
function socMediaWebshop(string $url): SocFichier
{
    $hote = strtolower((string) parse_url($url, PHP_URL_HOST));
    if (!preg_match('#^https://[^/?\#@]+/#i', $url) || !socMediaHoteAdmis($hote)) { throw new HttpError(422, 'image refusée : seules les images du catalogue du webshop passent'); }
    [$code, $octets] = Tfb::raw('GET', $url, ['Accept: image/*'], null, 20);
    if ($code !== 200 || $octets === '') { throw new HttpError(502, 'image du webshop illisible (HTTP ' . $code . ')'); }
    if (strlen($octets) > 15 * 1024 * 1024) { throw new HttpError(502, 'image du webshop trop lourde'); }
    $type = socMediaType($octets);
    if ($type === null) { throw new HttpError(502, 'le webshop n’a pas rendu une image'); }
    return new SocFichier($type, $octets);
}

function socMediaHoteAdmis(string $hote): bool
{
    if ($hote === '') { return false; }
    if (preg_match('/^[a-z0-9-]+\.r2\.dev$/', $hote)) { return true; }
    $cache = socSetting('tfb_cache_nav');
    $vu = json_encode(is_array($cache) ? $cache : []);
    return is_string($vu) && str_contains($vu, 'https:\/\/' . $hote . '\/');
}

/** Le type d'une image d'après ses premiers octets (JPEG, PNG, WebP, GIF, AVIF), sinon null. */
function socMediaType(string $o): ?string
{
    return match (true) {
        str_starts_with($o, "\xFF\xD8\xFF") => 'image/jpeg',
        str_starts_with($o, "\x89PNG\r\n\x1A\n") => 'image/png',
        str_starts_with($o, 'RIFF') && substr($o, 8, 4) === 'WEBP' => 'image/webp',
        str_starts_with($o, 'GIF87a'), str_starts_with($o, 'GIF89a') => 'image/gif',
        substr($o, 4, 8) === 'ftypavif' => 'image/avif',
        default => null,
    };
}

/* --- promotions et bundles ------------------------------------------------------------------ */

/** « 1,40 € ». */
function socEur(mixed $v): string
{
    return number_format((float) $v, 2, ',', ' ') . ' €';
}

/**
 * Les promotions actives de l'API (bundles, X acheté → Y, quantité, remises programmées),
 * avec les produits et catégories qu'elles visent et un libellé lisible. Lecture admin.
 *
 * Lues dans TF Buddy À CHAQUE FOIS, et là seulement (12/12/2026, Sam : « il faut à chaque fois et uniquement aller
 * chercher dans l'API TF Buddy promotion ») : ni cache gardé entre deux demandes, ni fiche gardée ; toutes les pages de
 * chaque liste, puis la fiche de chaque promotion active, lues 8 à la fois. Dans une même demande (les posts prêts d'un
 * lot, les posts d'un passage de la file), la lecture faite sert aux suivantes ; `$forcer` relit. Les essais
 * (bin/tests.php) posent leurs promotions dans `$GLOBALS['socPromosFixe']` : jamais en ligne.
 */
function socPromotions(bool $forcer = false): array
{
    if (is_array($GLOBALS['socPromosFixe'] ?? null)) { return array_values((array) ($GLOBALS['socPromosFixe']['items'] ?? [])); }
    if (!$forcer && is_array($GLOBALS['socPromosMemo'] ?? null)) { return $GLOBALS['socPromosMemo']; }
    if (!Tfb::configured('admin')) { return []; }
    $liste = []; $lus = 0; $derniere = null;
    foreach (['bundles', 'buy-x-get-y', 'quantity', 'scheduled-product-discount'] as $t) {
        try { foreach (socPromoPages($t) as $x) { $liste[(int) $x['id']] = $x; } $lus++; }
        catch (Throwable $e) { $derniere = $e; /* type indisponible */ }
    }
    // Aucune liste lue : TFBuddy ne répond pas (ne pas en conclure qu'il n'y a plus de promotion).
    if ($lus === 0) { throw new TfbError('promotions illisibles' . ($derniere ? ' : ' . $derniere->getMessage() : '')); }
    $chemins = [];
    foreach ($liste as $id => $x) {
        if (strtoupper((string) ($x['status'] ?? '')) !== 'ACTIVE') { continue; }
        $fin = substr((string) ($x['valid_to'] ?? ''), 0, 10);
        if ($fin !== '' && $fin < date('Y-m-d')) { continue; }  // terminée, dit déjà par la liste
        $type = strtoupper((string) ($x['promotion_type'] ?? ''));
        $route = match (true) { str_contains($type, 'BUNDLE') => 'bundles', str_contains($type, 'BUY') => 'buy-x-get-y', str_contains($type, 'QUANTITY') => 'quantity', default => 'scheduled-product-discount' };
        $chemins[$id] = '/admin/promotions/' . $route . '/' . $id;
    }
    $fiches = Tfb::getPlusieurs(array_values($chemins));
    $out = [];
    foreach ($chemins as $id => $c) {
        $d = $fiches[$c] ?? null;
        $d = is_array($d['data'] ?? null) ? $d['data'] : $d;
        if (!is_array($d)) { continue; }
        $n = socPromotionNorm($d + $liste[$id]);
        if ($n !== null) { $out[] = $n; }
    }
    return $GLOBALS['socPromosMemo'] = $out;
}

/**
 * Toutes les pages d'une liste de promotions de TF Buddy (12/12/2026, Sam : « je devrais avoir une promotion buy x get y
 * liée à ce produit » — les Cannelloni de Halle). La liste « X acheté → Y » est paginée (`page`, `limit`, 25 par défaut) :
 * seule la première page était lue, et les doublons (65 « Café » chez Halle) poussaient les autres plus loin. On suit les
 * pages jusqu'à la dernière annoncée, sinon tant qu'une page apporte des numéros nouveaux (SOC_PROMO_PAGES au plus) ; une
 * page suivante illisible garde ce qui est lu. La première illisible : l'erreur remonte (type indisponible).
 */
function socPromoPages(string $type): array
{
    $base = '/admin/promotions/' . $type . '?limit=100';
    $c = Tfb::get($base);
    $vus = [];
    $prendre = static function ($corps) use (&$vus): int {
        $n = 0;
        foreach (Tfb::liste($corps) as $x) { if (is_array($x) && (int) ($x['id'] ?? 0) > 0 && !isset($vus[(int) $x['id']])) { $vus[(int) $x['id']] = $x; $n++; } }
        return $n;
    };
    $prendre($c);
    $der = is_array($c) ? (int) ($c['last_page'] ?? $c['meta']['last_page'] ?? $c['pagination']['last_page'] ?? $c['pagination']['total_pages'] ?? $c['meta']['total_pages'] ?? 0) : 0;
    for ($p = 2; $p <= SOC_PROMO_PAGES && $vus !== []; $p++) {
        if ($der > 0 && $p > $der) { break; }
        try { if ($prendre(Tfb::get($base . '&page=' . $p)) === 0) { break; } }
        catch (Throwable $e) { error_log('promotions ' . $type . ' page ' . $p . ' — ' . $e->getMessage()); break; }
    }
    return array_values($vus);
}

/**
 * La clé d'une promotion telle que la boutique la voit : son nom, son offre, ses dates, ses boutiques et ce qu'elle vise.
 * Deux promotions de même clé sont la même pour un post (TF Buddy en compte parfois des dizaines d'identiques : 65 « Café »
 * chez Halle le 05/12/2026) : l'écran n'en montre qu'une.
 */
function socPromoCle(array $x): string
{
    $tri = static function (array $l): array { $l = array_map('strval', $l); sort($l); return $l; };
    return json_encode([mb_strtolower(trim((string) ($x['nom'] ?? ''))), trim((string) ($x['libelle'] ?? '')), trim((string) ($x['court'] ?? '')),
        $x['du'] ?? null, $x['au'] ?? null, $x['creneaux'] ?? [], !empty($x['tous']), $tri((array) ($x['shops'] ?? [])), $tri((array) ($x['produits'] ?? [])), $tri((array) ($x['categories'] ?? [])), $tri((array) ($x['exclus'] ?? []))]);
}

/** Une promotion dont TF Buddy ne donne pas l'offre : ni remise, ni prix, rien que son nom. */
function socPromoMuette(array $x): bool
{
    return trim((string) ($x['court'] ?? '')) === '' && mb_strtolower(trim((string) ($x['libelle'] ?? ''))) === mb_strtolower(trim((string) ($x['nom'] ?? '')));
}

/* --- Les créneaux d'une promotion (12/12/2026) --------------------------------------------------------------------------
 *
 * Sam : « il faut que le community manager lise les créneaux, c'est obligatoire comme données sur les posts » (maquette
 * consultant_BO panel/docs/maquettes/cm-promos-creneaux-mois, « Coder la maquette »). TF Buddy porte, sur une promotion,
 * `schedule` : [{day_of_week 1 (lundi) … 7 (dimanche), time_from "06:00:00", time_to "18:00:00"}]. Vide : tous les jours,
 * toute la journée. Une promotion à créneau ne se poste que ces jours-là, et le post dit ses jours et ses heures.
 */

/** Le `schedule` de TF Buddy, regroupé par heures : [{jours: [1..7], de: "06:00", a: "18:00"}] ; [] : tous les jours. */
function socPromoCreneaux(array $schedule): array
{
    $par = [];
    foreach ($schedule as $c) {
        if (!is_array($c)) { continue; }
        $j = (int) ($c['day_of_week'] ?? 0);
        if ($j < 1 || $j > 7) { continue; }
        $de = substr((string) ($c['time_from'] ?? ''), 0, 5); $a = substr((string) ($c['time_to'] ?? ''), 0, 5);
        if (!preg_match('/^\d{2}:\d{2}$/', $de)) { $de = '00:00'; }
        if (!preg_match('/^\d{2}:\d{2}$/', $a)) { $a = '23:59'; }
        $par[$de . '|' . $a][$j] = $j;
    }
    $out = [];
    foreach ($par as $k => $jours) { [$de, $a] = explode('|', $k); ksort($jours); $out[] = ['jours' => array_values($jours), 'de' => $de, 'a' => $a]; }
    usort($out, static fn ($x, $y) => $x['jours'][0] <=> $y['jours'][0]);
    // Les sept jours aux mêmes heures, toute la journée : comme sans créneau.
    if (count($out) === 1 && count($out[0]['jours']) === 7 && $out[0]['de'] === '00:00' && $out[0]['a'] >= '23:59') { return []; }
    return $out;
}

/** Les jours de la semaine (1 = lundi … 7) où vaut une promotion ; tous sans créneau. */
function socPromoJoursSemaine(array $x): array
{
    $j = [];
    foreach ((array) ($x['creneaux'] ?? []) as $c) { foreach ((array) ($c['jours'] ?? []) as $d) { $j[(int) $d] = (int) $d; } }
    ksort($j);
    return $j ? array_values($j) : [1, 2, 3, 4, 5, 6, 7];
}

/** La promotion vaut-elle ce jour-là : dans ses dates et, si elle en a, un jour de ses créneaux. */
function socPromoVautLe(array $x, string $jour): bool
{
    if (!empty($x['du']) && (string) $x['du'] > $jour) { return false; }
    if (!empty($x['au']) && (string) $x['au'] < $jour) { return false; }
    return in_array((int) date('N', (int) strtotime($jour)), socPromoJoursSemaine($x), true);
}

/** Le premier jour, à partir de `$jour` et jusqu'à `$fin` compris, où vaut la promotion ; null. */
function socPromoPremierJour(array $x, string $jour, string $fin): ?string
{
    for ($t = (int) strtotime($jour), $f = (int) strtotime($fin); $t <= $f; $t += 86400) {
        if (socPromoVautLe($x, date('Y-m-d', $t))) { return date('Y-m-d', $t); }
    }
    return null;
}

const SOC_PROMO_JN = ['fr' => [1 => 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'],
    'nl' => [1 => 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag', 'zondag']];

/** « 6 h » / « 6 u », « 6 h 30 » / « 6.30 u ». */
function socPromoHeure(string $h, string $L): string
{
    [$hh, $mm] = array_map('intval', explode(':', $h . ':0'));
    if ($L === 'nl') { return $hh . ($mm ? '.' . str_pad((string) $mm, 2, '0', STR_PAD_LEFT) : ''); }
    return $hh . ' h' . ($mm ? ' ' . str_pad((string) $mm, 2, '0', STR_PAD_LEFT) : '');
}

/** Des jours de la semaine en mots : « du lundi au vendredi », « samedi et dimanche », « lundi, mercredi et vendredi ». */
function socPromoJoursTexte(array $jours, string $L): string
{
    $n = SOC_PROMO_JN[$L === 'nl' ? 'nl' : 'fr'];
    sort($jours);
    if (count($jours) >= 7) { return $L === 'nl' ? 'elke dag' : 'tous les jours'; }
    $suite = count($jours) >= 3 && $jours[count($jours) - 1] - $jours[0] === count($jours) - 1;
    if ($suite) { return $L === 'nl' ? 'van ' . $n[$jours[0]] . ' tot ' . $n[$jours[count($jours) - 1]] : 'du ' . $n[$jours[0]] . ' au ' . $n[$jours[count($jours) - 1]]; }
    $mots = array_map(static fn ($j) => $n[(int) $j], $jours);
    $et = $L === 'nl' ? ' en ' : ' et ';
    $t = count($mots) > 1 ? implode(', ', array_slice($mots, 0, -1)) . $et . $mots[count($mots) - 1] : ($mots[0] ?? '');
    return $L === 'nl' ? 'elke ' . $t : $t;
}

/**
 * Les créneaux en mots (12/12/2026, maquette cm-promos-creneaux-mois) : « samedi et dimanche, de 6 h à 18 h », « elke
 * zaterdag en zondag, van 6 tot 18 u », « tous les jours » sans créneau. Les heures sont dites dès que TF Buddy en donne
 * (sauf la journée entière). `$court` : sans « de … à … » (le calendrier).
 */
function socPromoCreneauTexte(array $x, string $L = 'fr', bool $court = false): string
{
    $cs = (array) ($x['creneaux'] ?? []);
    if (!$cs) { return $L === 'nl' ? 'elke dag' : 'tous les jours'; }
    $parts = [];
    foreach ($cs as $c) {
        $j = socPromoJoursTexte((array) $c['jours'], $L);
        $toute = ($c['de'] ?? '00:00') <= '00:00' && ($c['a'] ?? '23:59') >= '23:59';
        $h = $court || $toute ? '' : ($L === 'nl' ? ', van ' . socPromoHeure((string) $c['de'], 'nl') . ' tot ' . socPromoHeure((string) $c['a'], 'nl') . ' u'
            : ', de ' . socPromoHeure((string) $c['de'], 'fr') . ' à ' . socPromoHeure((string) $c['a'], 'fr'));
        $parts[] = $j . $h;
    }
    return implode($L === 'nl' ? ' ; ' : ' ; ', $parts);
}

/**
 * Une promotion de l'API → {id, type, nom, libelle, court, libelleNl, courtNl, cadeau, du, au, tous, shops, produits,
 * categories}. `cadeau` : {produits, categories, quantite, achat, genre, valeur, noms, part} du produit offert quand ce n'est
 * pas celui qu'on achète, sinon null.
 */
/**
 * La part d'une pièce que vise un côté d'une promotion (12/12/2026, « 4/4 + 1/4 Gratuit - Quiches ») : 4 pour un quart
 * (`portion_scope` ONE_QUARTER), 2 pour une moitié ; null pour une pièce entière ou n'importe quelle portion.
 */
function socPromoPart(array $cote): ?int
{
    $parts = [];
    foreach (array_merge((array) ($cote['category_targets'] ?? []), (array) ($cote['product_targets'] ?? []), (array) ($cote['categories'] ?? []), (array) ($cote['products'] ?? [])) as $c) {
        if (!is_array($c) || !isset($c['portion_scope'])) { continue; }
        $sc = strtoupper((string) $c['portion_scope']);
        $parts[] = str_contains($sc, 'QUARTER') ? 4 : (str_contains($sc, 'HALF') ? 2 : 0);
    }
    $parts = array_values(array_unique($parts));
    return count($parts) === 1 && $parts[0] > 0 ? $parts[0] : null;
}

/** Ce qu'on achète en entier, dit d'après sa catégorie : une tarte, une quiche, sinon une pièce ([fr, nl, nl pluriel, fr féminin]). */
function socPromoPiece(string $noms): array
{
    $n = mb_strtolower($noms);
    return match (true) {
        str_starts_with($n, 'tarte') => ['tarte', 'taart', 'taarten', true],
        str_starts_with($n, 'quiche') => ['quiche', 'quiche', 'quiches', true],
        default => ['pièce', 'stuk', 'stukken', true],
    };
}

/**
 * Le nom court d'un produit pour une pastille (12/12/2026, maquette consultant_BO panel/docs/maquettes/promo-cadeau-produit :
 * « +1 baguette offerte », « +1 stokbrood gratis ») : sans poids ni chiffres ni ce qui suit un tiret ; en français le nom
 * vient d'abord (« Baguette Tradition »), en néerlandais il vient en dernier (« Traditioneel Stokbrood »). En minuscules.
 */
function socPromoNomCourt(string $nom, string $L): string
{
    $n = (string) preg_replace(['/\s+[-–]\s.*$/u', '/\b\d+([.,]\d+)?\s*(g|kg|cl|l|ml|cm|p|pc|pcs|pers)\b\.?/iu', '/[\d.,()]+/u', '/\s+/u'], ['', '', ' ', ' '], $nom);
    $mots = array_values(array_filter(explode(' ', trim($n)), static fn ($m) => mb_strlen($m) > 1 || ctype_alpha($m)));
    if (!$mots) { return mb_strtolower(trim($nom)); }
    return mb_strtolower($L === 'nl' ? $mots[count($mots) - 1] : $mots[0]);
}

/** Un nom français au féminin, d'après sa fin (une baguette, une tarte ; un pain, un cake, un fromage, un café). */
function socPromoFeminin(string $mot): bool
{
    $m = mb_strtolower(trim($mot));
    if ($m === '' || in_array($m, ['cake', 'beurre', 'verre', 'gâteau', 'pâté', 'café', 'thé', 'sandwich', 'muffin', 'cougnou', 'pistolet', 'éclair', 'chou', 'craquelin', 'cramique'], true)) { return false; }
    if (str_ends_with($m, 'age') || str_ends_with($m, 'isme') || str_ends_with($m, 'é')) { return false; }
    return str_ends_with($m, 'e') || str_ends_with($m, 'ion');
}

function socPromotionNorm(array $d): ?array
{
    $type = strtoupper((string) ($d['promotion_type'] ?? ''));
    $ids = static fn (array $l): array => array_values(array_unique(array_filter(array_map('intval', $l))));
    $noms = static function (array $cote): string {
        $n = array_merge(array_map(static fn ($p) => socNomTfb((string) ($p['name'] ?? '')), (array) ($cote['products'] ?? [])),
            array_map(static fn ($c) => socNomTfb((string) ($c['name'] ?? '')), (array) ($cote['categories'] ?? [])));
        return implode(', ', array_filter($n));
    };
    $produits = []; $categories = []; $libelle = (string) ($d['name'] ?? ''); $court = '';
    // Le néerlandais (11/12/2026, Sam : « Halle toujours tout en néerlandais ») : le libellé et la forme courte d'une boutique
    // flamande ; null, le même qu'en français.
    $libelleNl = null; $courtNl = null; $cadeau = null; $exclus = [];
    if (str_contains($type, 'BUNDLE')) {
        $items = (array) ($d['items'] ?? []);
        $produits = $ids(array_column($items, 'id_product'));
        $quoi = implode(' + ', array_map(static fn ($i) => rtrim(rtrim(number_format((float) ($i['quantity'] ?? 1), 2, ',', ''), '0'), ',') . ' × ' . socNomTfb((string) ($i['product_name'] ?? '')), $items));
        $libelle = 'Bundle : ' . $quoi . ' = ' . socEur($d['bundle_promotion']['bundle_price'] ?? $d['bundle_price'] ?? 0);
        $court = socEur($d['bundle_promotion']['bundle_price'] ?? $d['bundle_price'] ?? 0);
        $libelleNl = 'Bundel: ' . $quoi . ' = ' . $court;
    } elseif (str_contains($type, 'BUY')) {
        $t = (array) ($d['trigger'] ?? []); $r = (array) ($d['reward'] ?? []);
        $produits = $ids(array_merge((array) ($t['product_ids'] ?? []), (array) ($r['product_ids'] ?? [])));
        $categories = $ids(array_merge((array) ($t['category_ids'] ?? []), (array) ($r['category_ids'] ?? [])));
        $tq = (int) ($t['quantity'] ?? 1); $rq = (int) ($r['quantity'] ?? 1); $v = $r['value'] ?? null;
        $memes = $noms($t) === $noms($r);
        $cible = $memes ? '' : ' ' . $noms($r);
        $court = match (strtoupper((string) ($r['type'] ?? ''))) {
            'FREE' => $memes ? $tq . '+' . $rq : $rq . ' offert' . ($rq > 1 ? 's' : ''),
            'FIXED_PRICE' => socEur($v), 'FIXED_AMOUNT_DISCOUNT' => '−' . socEur($v),
            'PERCENTAGE_DISCOUNT', 'PERCENT' => '−' . rtrim(rtrim((string) $v, '0'), '.') . ' %', default => '',
        };
        $courtNl = strtoupper((string) ($r['type'] ?? '')) === 'FREE' && !$memes ? $rq . ' gratis' : null;
        // Le cadeau est un autre produit (« 20 cougnous achetés = 1 sapin offert ») : la promotion ne se dit que sur lui.
        // Ce qu'il faut acheter et ce qui est offert (12/12/2026, maquette consultant_BO panel/docs/maquettes/promo-cadeau-produit) :
        // la promotion se dit aussi sur les produits achetés, le cadeau toujours nommé (sfPromotionsDe, sfPromoCoteAchat).
        if (!$memes) {
            $cadeau = ['produits' => $ids((array) ($r['product_ids'] ?? [])), 'categories' => $ids((array) ($r['category_ids'] ?? [])),
                'quantite' => $rq, 'achat' => $tq, 'genre' => strtoupper((string) ($r['type'] ?? '')), 'valeur' => is_numeric($v) ? (float) $v : null,
                'noms' => $noms($r), 'part' => socPromoPart($r)];
        }
        $achete = static fn (string $L): string => $tq . ' ' . $noms($t) . ($L === 'nl' ? ' gekocht' : ' acheté' . ($tq > 1 ? 's' : ''));
        $libelleNl = match (strtoupper((string) ($r['type'] ?? ''))) {
            'FREE' => $memes ? $tq . ' + ' . $rq . ' gratis (' . $noms($t) . ')' : $achete('nl') . ' = ' . $rq . $cible . ' gratis',
            'FIXED_PRICE' => $achete('nl') . ' → ' . $rq . ($cible ?: ' extra') . ' aan ' . socEur($v),
            'FIXED_AMOUNT_DISCOUNT' => $achete('nl') . ' → −' . socEur($v) . ' op ' . $rq . ($cible ?: ' extra'),
            'PERCENTAGE_DISCOUNT', 'PERCENT' => $achete('nl') . ' → −' . rtrim(rtrim((string) $v, '0'), '.') . ' % op ' . $rq . ($cible ?: ' extra'),
            default => (string) ($d['name'] ?? ''),
        };
        $libelle = match (strtoupper((string) ($r['type'] ?? ''))) {
            'FREE' => $memes ? $tq . ' + ' . $rq . ' offert' . ($rq > 1 ? 's' : '') . ' (' . $noms($t) . ')' : $tq . ' ' . $noms($t) . ' acheté' . ($tq > 1 ? 's' : '') . ' = ' . $rq . $cible . ' offert' . ($rq > 1 ? 's' : ''),
            'FIXED_PRICE' => $tq . ' ' . $noms($t) . ' acheté' . ($tq > 1 ? 's' : '') . ' → ' . $rq . ($cible ?: ' de plus') . ' à ' . socEur($v),
            'FIXED_AMOUNT_DISCOUNT' => $tq . ' ' . $noms($t) . ' acheté' . ($tq > 1 ? 's' : '') . ' → −' . socEur($v) . ' sur ' . $rq . ($cible ?: ' de plus'),
            'PERCENTAGE_DISCOUNT', 'PERCENT' => $tq . ' ' . $noms($t) . ' acheté' . ($tq > 1 ? 's' : '') . ' → −' . rtrim(rtrim((string) $v, '0'), '.') . ' % sur ' . $rq . ($cible ?: ' de plus'),
            default => (string) ($d['name'] ?? ''),
        };
        // Un quart offert pour une pièce entière achetée (12/12/2026, Sam : « Corriger les deux ») : « 4 Quarts + 1 Gratuit »,
        // `trigger.quantity` 1 en PIECE_FRACTION et `reward` 1 en ONE_QUARTER. Pas « 1+1 », qui promettrait une tarte entière.
        $part = socPromoPart($r);
        if ($part !== null && socPromoPart($t) === null && strtoupper((string) ($r['type'] ?? '')) === 'FREE') {
            [$pFr, $pNl, $pNlPl] = socPromoPiece($noms($t));
            $qFr = $part === 4 ? 'quart' : 'demi'; $qNl = $part === 4 ? 'kwart' : 'helft';
            $court = $memes ? ($tq * $part) . '/' . $part . ' + ' . $rq . '/' . $part : $rq . '/' . $part . ' offert';
            $courtNl = $memes ? $court : $rq . '/' . $part . ' gratis';
            $entiere = $tq . ' ' . $pFr . ($tq > 1 ? 's' : '') . ' entière' . ($tq > 1 ? 's' : '') . ' achetée' . ($tq > 1 ? 's' : '');
            $libelle = $entiere . ' = ' . $rq . ' ' . $qFr . ($rq > 1 ? 's' : '') . ($memes ? '' : ' de ' . $noms($r)) . ' offert' . ($rq > 1 ? 's' : '') . ' (' . $noms($t) . ')';
            $libelleNl = $tq . ' ' . ($pNl === 'stuk' ? 'heel' : 'hele') . ' ' . ($tq > 1 ? $pNlPl : $pNl) . ' gekocht = ' . $rq . ' ' . $qNl . ($memes ? '' : ' ' . $noms($r)) . ' gratis (' . $noms($t) . ')';
        }
        // Les produits que TF Buddy exclut (12/12/2026 : « Cougnou 4+1 » sans le Cougnou Nature) : jamais de post sur eux.
        $exclus = $ids(array_merge((array) ($t['excluded_product_ids'] ?? []), (array) ($r['excluded_product_ids'] ?? [])));
    } elseif (str_contains($type, 'QUANTITY')) {
        $produits = $ids((array) ($d['eligible_product_ids'] ?? []));
        $categories = $ids((array) ($d['eligible_category_ids'] ?? []));
        // « 3 pour le prix de 2 » : le mécanisme décrit par le contrat de TF Buddy (`quantity_promotion`, exemple « 3 for 2 »).
        $qp = is_array($d['quantity_promotion'] ?? null) ? $d['quantity_promotion'] : [];
        $bq = (int) ($qp['bundle_quantity'] ?? 0); $fq = (int) ($qp['free_quantity'] ?? 0);
        if (strtoupper((string) ($qp['mechanism_type'] ?? '')) === 'BUY_X_GET_Y' && $bq > $fq && $fq > 0) {
            $court = $bq . ' pour ' . ($bq - $fq);
            $libelle = $bq . ' pour le prix de ' . ($bq - $fq);
            $courtNl = $bq . ' voor ' . ($bq - $fq);
            $libelleNl = $bq . ' voor de prijs van ' . ($bq - $fq);
        }
    } else {
        $produits = $ids((array) ($d['reward_product_ids'] ?? []));
        $categories = $ids((array) ($d['reward_category_ids'] ?? []));
        $v = $d['discount_value'] ?? null;
        if ($v !== null) { $court = '−' . (str_contains(strtoupper((string) ($d['discount_type'] ?? '')), 'PERC') ? rtrim(rtrim((string) $v, '0'), '.') . ' %' : socEur($v)); $libelle = $court . ' · ' . $libelle; $libelleNl = $libelle; }
    }
    $jour = static fn ($x) => is_string($x) && $x !== '' ? substr($x, 0, 10) : null;
    $au = $jour($d['valid_to'] ?? null);
    if ($au !== null && $au < date('Y-m-d')) { return null; }  // terminée
    $creneaux = socPromoCreneaux((array) ($d['schedule'] ?? []));
    return ['id' => (int) $d['id'], 'type' => match (true) { str_contains($type, 'BUNDLE') => 'bundle', str_contains($type, 'BUY') => 'offre', str_contains($type, 'QUANTITY') => 'quantite', default => 'remise' },
        'nom' => trim((string) ($d['name'] ?? '')), 'libelle' => $libelle, 'court' => $court, 'libelleNl' => $libelleNl ?? $libelle, 'courtNl' => $courtNl ?? $court,
        'cadeau' => $cadeau, 'du' => $jour($d['valid_from'] ?? null), 'au' => $au, 'creneaux' => $creneaux,
        'tous' => strtoupper((string) ($d['shop_scope_type'] ?? '')) === 'ALL_SHOPS',
        'shops' => array_values(array_map('strval', array_filter((array) ($d['shop_ids'] ?? []), 'is_numeric'))),
        'produits' => $produits, 'categories' => $categories, 'exclus' => $exclus];
}

/**
 * Les promotions, bundles et formules liés à ce qu'on a choisi (produit, sous-catégorie,
 * catégorie ou gamme), pour une boutique (ou toutes). Une promotion est liée si elle vise
 * le produit ou sa catégorie, ou (pour une catégorie) l'un de ses produits.
 */
function socNavOffres(array $q): array
{
    $shop = (string) ($q['shop'] ?? '');
    $nav = socNavCatalogue(in_array($shop, socNavBoutiques(), true) ? $shop : '');
    $prods = [];
    foreach ($nav['produits'] as $p) { $prods[$p['id']] = $p; }
    $pid = (int) ($q['produit'] ?? 0); $cid = (int) ($q['categorie'] ?? 0); $gid = (int) ($q['groupe'] ?? 0); $gam = (int) ($q['gamme'] ?? 0);
    // Les produits et catégories concernés par la sélection.
    $mesProduits = []; $mesCats = [];
    if ($pid) { $mesProduits = [$pid]; if (isset($prods[$pid]['cat'])) { $mesCats = [(int) $prods[$pid]['cat']]; } }
    elseif ($cid) { $mesCats = [$cid]; foreach ($prods as $p) { if ((int) $p['cat'] === $cid) { $mesProduits[] = $p['id']; } } }
    elseif ($gid) { foreach ($prods as $p) { if ((int) $p['groupe'] === $gid) { $mesProduits[] = $p['id']; $mesCats[(int) $p['cat']] = (int) $p['cat']; } } $mesCats = array_values($mesCats); }
    elseif ($gam) { foreach ($prods as $p) { if (in_array($gam, $p['gammes'], true)) { $mesProduits[] = $p['id']; $mesCats[(int) $p['cat']] = (int) $p['cat']; } } $mesCats = array_values($mesCats); }
    $promos = [];
    $erreur = null;
    try {
        $vues = [];
        foreach (socPromotions() as $x) {
            if (!array_intersect($x['produits'], $mesProduits) && !array_intersect($x['categories'], $mesCats)) { continue; }
            if ($pid && in_array($pid, (array) ($x['exclus'] ?? []), true)) { continue; }  // TF Buddy l'exclut (12/12/2026)
            if (isset($vues[$k = socPromoCle($x)])) { continue; }  // une seule des promotions identiques
            $vues[$k] = true;
            $ici = $x['tous'] || $shop === '' || in_array($shop, $x['shops'], true);
            $noms = array_map(static fn ($s) => (socShop($s) ?? ['name' => $s])['name'], $x['shops']);
            $promos[] = $x + ['ici' => $ici, 'portee' => $x['tous'] ? 'Toutes les boutiques' : implode(', ', $noms)];
        }
    } catch (Throwable $e) { $erreur = 'promotions : ' . $e->getMessage(); }
    // Les formules d'un produit (sandwich + boisson…) : prix de la boutique, ou de la boutique de référence.
    $formules = [];
    if ($pid && !empty($prods[$pid]['formules'])) {
        $ref = $nav['shop'] ?? $nav['source'];
        try {
            foreach (Tfb::liste(Tfb::get('/webshop/shops/' . $ref . '/products/' . $pid . '/menus?lang_code=fr', 'admin', false)) as $f) {
                if (!is_array($f)) { continue; }
                $mod = (float) ($f['price_modifier'] ?? 0);
                $base = $prods[$pid]['prix'] ?? null;
                $mode = strtoupper((string) ($f['price_mode'] ?? ''));
                $total = $mode === 'BASE_PLUS' && $base !== null ? $base + $mod : ($mode === 'FIXED' ? $mod : null);
                // Le total que TF Buddy calcule lui-même (prix de la boutique + supplément), s'il le donne.
                if (is_numeric($f['base_total'] ?? null) && (float) $f['base_total'] > 0) { $total = (float) $f['base_total']; }
                // Ce que comprend la formule, en clair : les étapes de choix (« Une boisson ? », « & Dessert ? »).
                $etapes = array_values(array_filter(array_map(static fn ($sl) => trim((string) preg_replace(['/\?+\s*$/u', '/^[&+]\s*/u'], '', trim((string) ($sl['label'] ?? '')))), (array) ($f['slots'] ?? [])), static fn ($t) => $t !== ''));
                $etapes = array_map(static fn ($t) => mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1), $etapes);
                $formules[] = ['id' => (int) ($f['id'] ?? 0), 'menuId' => (int) ($f['menu_id'] ?? 0),
                    'nom' => trim((string) ($f['name'] ?? '')), 'menu' => trim((string) ($f['menu_name'] ?? '')),
                    'detail' => implode(' · ', $etapes),
                    'libelleSansPrix' => trim(trim((string) ($f['menu_name'] ?? '')) . ' · ' . trim((string) ($f['name'] ?? '')), ' ·'),
                    // Le prix du menu entier quand on le connaît (11/12/2026 : « 7,80 € » plutôt que « +2,00 € », que le client
                    // ne sait pas lire seul), sinon le supplément.
                    'libelle' => trim((string) ($f['menu_name'] ?? '')) . ' · ' . trim((string) ($f['name'] ?? '')) . ($total !== null ? ' : ' . socEur($total) : ($mode === 'BASE_PLUS' ? ' : +' . socEur($mod) : '')),
                    'prix' => $total !== null ? round($total, 2) : null,
                    'court' => $total !== null ? socEur($total) : ($mode === 'BASE_PLUS' ? '+' . socEur($mod) : ''),
                    'choix' => array_values(array_map(static fn ($sl) => trim((string) ($sl['label'] ?? '')), (array) ($f['slots'] ?? [])))];
            }
        } catch (Throwable $e) { $erreur = ($erreur ? $erreur . ' · ' : '') . 'formules : ' . $e->getMessage(); }
    }
    return ['promotions' => $promos, 'formules' => $formules, 'shop' => $nav['shop'], 'erreur' => $erreur];
}
