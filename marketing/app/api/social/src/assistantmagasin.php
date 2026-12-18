<?php
declare(strict_types=1);

/*
 * L'éditeur unique, côté magasin (17/12/2026, maquette docs/maquettes/editeur-unique-magasin ; Sam : « il faut que les
 * deux soient les mêmes sauf que celui qui est dans le dashboard franchisé soit bloqué sur un magasin (id shop + langue) »,
 * « pas d'Instagram et de pages marque dans les modules de shop »).
 *
 * L'éditeur du siège (src/assistantsiege.php) devient celui du magasin : mêmes réponses, mêmes cartes. Ici, le magasin
 * est celui de la session (`$shop`, relu par sfRoute), jamais celui de la requête ; sa langue est celle de sa Page. Un
 * post part sur sa Page Facebook seulement : ni Instagram, ni Page de la marque. Les règles du réseau restent : le quota
 * de la semaine, le délai, les heures (sfPostCreer, via assistant), une phrase changée passe « À valider », le budget IA
 * du magasin (Troop). En plus du siège : le post ou le dark post (le budget pub du magasin).
 *
 *   POST /franchise/assistant/apercu         {proposition} → la proposition relue chez lui, son texte, son visuel, les options
 *   GET  /franchise/assistant/produits        les produits qu'il peut poster, par catégorie
 *   GET  /franchise/assistant/illustrations?produit=   les illustrations d'un produit (photo du webshop, médiathèque, dessin)
 *   GET  /franchise/assistant/pub             les budgets d'un dark post
 *   POST /franchise/assistant/posts           {propositions: [{…, type: post|dark, pub}]} → programmés sur sa Page Facebook
 */

/** Les routes de l'éditeur du magasin ; null : pas une des siennes. */
function sfCmEdRoute(string $method, string $path, string $shop): ?array
{
    if ($method === 'POST' && $path === '/franchise/assistant/apercu') { return [200, sfCmEdApercu($shop, body())]; }
    if ($method === 'GET' && $path === '/franchise/assistant/produits') { return [200, sfCmEdProduits($shop)]; }
    if ($method === 'GET' && $path === '/franchise/assistant/illustrations') { return [200, sfAbIllustrations($shop, (string) ($_GET['produit'] ?? ''))]; }
    if ($method === 'GET' && $path === '/franchise/assistant/pub') { return [200, sfAbPub($shop)]; }
    if ($method === 'POST' && $path === '/franchise/assistant/posts') { return [201, sfCmEdProgrammer($shop, body())]; }
    return null;
}

/** Le magasin de la session, tel que l'éditeur le montre : son nom de Page, sa langue, sa Page Facebook reliée ou non. */
function sfCmEdMagasin(string $shop): array
{
    $s = socShop($shop) ?? throw new HttpError(404, 'boutique inconnue');
    // Son nom tel que ses posts le disent (« L’Atelier By Halle »), pas le nom court du siège.
    $marque = trim((string) (socBrand()['name'] ?? '')) ?: 'L’Atelier By';
    return ['id' => (string) $s['id'], 'nom' => $marque . ' ' . socNomDePage((string) $s['name']), 'langue' => sfLangue($s),
        'facebook' => (string) ($s['ids']['page_id'] ?? '') !== ''];
}

/** Le magasin d'une proposition : il peut la publier (Page reliée), ou pourquoi pas. */
function sfCmEdMagasinDe(string $shop, ?string $raison = null): array
{
    $m = sfCmEdMagasin($shop);
    $raison ??= $m['facebook'] ? null : 'pas de Page Facebook reliée';
    return ['id' => $m['id'], 'nom' => $m['nom'], 'langue' => $m['langue'], 'ok' => $raison === null, 'raison' => $raison];
}

/** Un jour AAAA-MM-JJ ; le calendrier du magasin se relit à la programmation. */
function sfCmEdJour(array $p): string
{
    $j = (string) ($p['jour'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $j) || date('Y-m-d', (int) strtotime($j)) !== $j) { throw new HttpError(422, 'Jour invalide (AAAA-MM-JJ).'); }
    return $j;
}

/**
 * L'aperçu d'une proposition chez le magasin : relue par le moteur du dashboard (sfAbPrete), son texte dans la langue de
 * sa Page et à son prix, son visuel. La même réponse que l'aperçu du siège (un seul magasin) : l'écran est le même.
 */
function sfCmEdApercu(string $shop, array $b): array
{
    $p = is_array($b['proposition'] ?? null) ? $b['proposition'] : throw new HttpError(422, 'proposition attendue');
    $jour = sfCmEdJour($p);
    $sources = sfAbSources($shop)[0];
    if (($p['produit'] ?? null) !== null && !isset(sfAbPermis($sources)[(string) $p['produit']])) {
        throw new HttpError(422, 'Ce produit n’est ni dans la gamme en cours, ni dans une campagne du réseau, ni au webshop de la boutique.');
    }
    SocVaTrace::$svg = null; SocVaTrace::$textes = null;
    $n = sfAbPrete($shop, $p, $jour, sfAbModeles(), $sources) ?? throw new HttpError(422, 'Ce modèle n’est pas (ou plus) ouvert par le réseau.');
    $err = array_values((array) $n['erreurs']);
    $mag = sfCmEdMagasinDe($shop, $err[0] ?? null);
    $page = $mag + ['texte' => (string) ($n['texte'] ?? ''), 'titre' => (string) ($n['titre'] ?? '')];
    $prop = array_diff_key($n, array_flip(['image', 'canaux', 'texte', 'erreurs', 'accrocheSelection', 'jour', 'heure']))
        + ['jour' => $jour, 'heure' => (string) ($n['heure'] ?? sfCmHeure($jour, (string) ($p['heure'] ?? ''))),
            'titre' => (string) ($n['titre'] ?? ''), 'erreurs' => $err, 'magasins' => [sfCmEdMagasinDe($shop)]];
    foreach (['modeleAvant', 'type', 'pub'] as $k) { if (isset($p[$k])) { $prop[$k] = $p[$k]; } }
    $options = socCmSiegeOptions($shop, ($n['produit'] ?? null) !== null ? (string) $n['produit'] : null, $jour);
    // Les phrases du réseau dans la langue de sa Page (la carte du siège les montre en français).
    $options['phrases'] = sfCmPhrases($mag['langue'], $jour);
    // La carte du post (18/12/2026) : ses textes changés (le sien seulement), ceux de Trooper, son animation.
    $prop['textes'] = array_intersect_key(socVaTextesCarte($p['textes'] ?? null), [$shop => true]);
    return ['proposition' => $prop, 'voir' => $shop, 'image' => $n['image'], 'pages' => [$page], 'options' => $options] + socCmCarteDuDessin($n);
}

/** Les produits qu'il peut poster (son catalogue, gamme, campagnes et webshop), par catégorie ; sans photo, dit. */
function sfCmEdProduits(string $shop): array
{
    $out = socCmSiegeProduits([$shop]);
    try { $permis = sfAbPermis(sfAbSources($shop)[0]); }
    catch (Throwable $e) { error_log('assistantmagasin : produits — ' . $e->getMessage()); $permis = null; }
    if ($permis !== null) {
        $out['produits'] = array_values(array_filter($out['produits'], static fn ($x) => isset($permis[$x['id']])));
        $out['categories'] = array_values(array_unique(array_column($out['produits'], 'categorie')));
    }
    return $out;
}

/**
 * Programmer : le chemin du dashboard du magasin (sfAbProgrammer : quota, délai, heures, « À valider » pour une phrase
 * changée), sur sa Page Facebook seulement. Instagram demandé : refusé. La réponse de l'éditeur (un post par proposition).
 */
function sfCmEdProgrammer(string $shop, array $b): array
{
    $props = array_values(array_filter((array) ($b['propositions'] ?? []), 'is_array'));
    if (!$props) { throw new HttpError(422, 'Aucun post à programmer.'); }
    if (count($props) > SF_CM_POSTS_MAX) { throw new HttpError(422, SF_CM_POSTS_MAX . ' posts au plus.'); }
    $ig = !empty($b['reseaux']['ig']) || array_filter($props, static fn ($p) => !empty($p['ig'])) !== [];
    if ($ig) { throw new HttpError(422, 'Instagram : les posts du magasin partent sur sa Page Facebook seulement.'); }
    $m = sfCmEdMagasin($shop);
    if (!$m['facebook']) { throw new HttpError(422, 'Pas de Page Facebook reliée : le post n’a nulle part où partir.'); }
    $props = array_map(static fn ($p) => ['fb' => true, 'ig' => false, 'type' => ($p['type'] ?? 'post') === 'dark' ? 'dark' : 'post'] + $p, $props);
    $r = sfAbProgrammer($shop, ['propositions' => $props]);
    $posts = []; $publications = 0;
    foreach ($r['resultats'] as $x) {
        $neuf = !empty($x['ok']) && empty($x['deja']);
        $publications += (int) $neuf;
        $posts[] = ['jour' => (string) $x['jour'], 'heure' => (string) ($x['heure'] ?? ''), 'id' => $x['id'], 'ids' => $x['id'] !== null ? [(string) $x['id']] : [],
            'titre' => (string) ($x['titre'] ?? ''), 'statut' => (string) ($x['statut'] ?? ''), 'magasins' => !empty($x['ok']) ? [$shop] : [],
            'publications' => (int) $neuf, 'refus' => [], 'erreur' => $x['erreur'], 'dark' => !empty($x['dark']), 'pub' => $x['pub'] ?? null];
    }
    return ['posts' => $posts, 'programmes' => count(array_filter($posts, static fn ($x) => $x['id'] !== null)), 'publications' => $publications,
        'semaines' => $r['semaines']];
}
