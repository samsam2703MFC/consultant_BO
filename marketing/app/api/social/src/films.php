<?php
declare(strict_types=1);

/**
 * Les films de la médiathèque, repris dans le Social (01/01/2027, lot 3).
 *
 * Sam, après le lot 2 : « récupérer des morceaux de film dans la médiathèque et des illustrations
 * dynamiques dans la médiathèque, pouvoir générer via la médiathèque des posts » et « que je puis
 * générer dans le social des posts et des animations et des mini-films en fonction des films de la
 * médiathèque ». Spécification : `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md` §9.
 *
 * TROIS SORTES DE MOUVEMENT dans la médiathèque, et rien d'autre (§9.1) :
 *   mini-film            un décor et un mouvement, 5 s au plus. Jamais un produit, un texte, un logo.
 *   illustration-animee  un dessin au trait de la marque animé par la régie. Ni modèle, ni crédit, ni clé.
 *   morceau              un extrait d'un film déjà versé, coupé à l'entrée et à la sortie.
 * Une quatrième étiquette, `image-de-film`, se pose sur la PHOTO tirée d'un instant.
 *
 * QUI FAIT QUOI. La régie est le seul endroit du dépôt qui tient ffmpeg : elle coupe, elle monte,
 * elle tire l'image d'un instant. Elle ne va jamais chercher un fichier sur le réseau : le Social,
 * qui sait lire la médiathèque, lui DÉPOSE le fichier (`POST …/films-trait/sources`), puis tout se
 * fait par identifiant. Le mouvement rendu revient ici, et repart dans la médiathèque du Marketing
 * avec ses étiquettes — celle-ci le verse ensuite chez TF Buddy par sa propre voie.
 *
 * CE QUE LE SOCIAL N'A PAS LE DROIT DE FAIRE (§9.4) :
 *   — le produit n'est jamais dans le film : un film est un décor, la vraie photo se pose par-dessus ;
 *   — rien ne part sans le clic : ces routes fabriquent et rangent, elles NE PUBLIENT PAS.
 *
 * Routes (siège) :
 *   GET  /siege/films                          les mouvements de la médiathèque (et les vidéos à découper)
 *   GET  /siege/films/{media}/instants         une frise d'instants, en JPEG, pour choisir
 *   POST /siege/films/{media}/instants         {t} → l'image de cet instant, versée (`image-de-film`)
 *   POST /siege/films/morceaux                 {media, de, a, nom} → le morceau, versé (`morceau`)
 *   POST /siege/films/montages                 {morceaux: [{media, de, a}], nom} → le mini-film, versé
 */

// `socCorpsBrut()` vit dans la médiathèque du Social : un fichier déposé s'y lit déjà comme ça.
require_once __DIR__ . '/mediatheque.php';

/** Ce qu'une vidéo peut être : les trois mouvements. */
const SOC_FILM_MOUVEMENTS = ['mini-film', 'illustration-animee', 'morceau'];
/** Et l'image d'un instant, qui est une PHOTO — le fond d'un post (§9.2). */
const SOC_FILM_IMAGE = 'image-de-film';
/** Ce que la liste accepte : les mouvements qui bougent, et l'image d'un instant. */
const SOC_FILM_LISTABLES = [...SOC_FILM_MOUVEMENTS, SOC_FILM_IMAGE];

/** Un mini-film dure 5 s au plus (§6) ; un morceau, le temps d'un plan. */
const SOC_FILM_MINI_MAX_S   = 5.0;
const SOC_FILM_MORCEAU_MAX_S = 20.0;
const SOC_FILM_MONTAGE_MIN  = 2;
const SOC_FILM_MONTAGE_MAX  = 4;

/** Combien de temps on attend un rendu de la régie avant de le dire. */
const SOC_FILM_ATTENTE_S = 90;

/** Les instants proposés dans la frise : assez pour choisir, pas assez pour faire un film. */
const SOC_FILM_INSTANTS_MAX = 8;

function socFilmsRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/siege/films')) { return null; }
    try {
        if ($method === 'GET' && $path === '/siege/films') { return [200, socFilmsListe($_GET)]; }
        if (preg_match('#^/siege/films/(\d{1,12})/instants$#', $path, $m)) {
            if ($method === 'GET') { return [200, socFilmInstants((int) $m[1], (int) ($_GET['n'] ?? 5))]; }
            if ($method === 'POST') { $b = body(); return [201, socFilmInstantVerser((int) $m[1], (float) ($b['t'] ?? 0), (string) ($b['nom'] ?? ''))]; }
        }
        if ($method === 'POST' && $path === '/siege/films/morceaux') { return [201, socFilmMorceau(body())]; }
        if ($method === 'POST' && $path === '/siege/films/montages') { return [201, socFilmMontage(body())]; }
        // Déposer un film, le morceler, le taguer, l'envoyer (§10).
        if ($method === 'POST' && $path === '/siege/films/depots') { return [201, socFilmDepot(socCorpsBrut(), $_GET)]; }
        if ($method === 'GET' && preg_match('#^/siege/films/(\d{1,12})/frise$#', $path, $m)) { return [200, socFilmFrise((int) $m[1])]; }
        if ($method === 'POST' && $path === '/siege/films/lots') { return [200, socFilmLot(body())]; }
    } catch (MarketingMediaError $e) {
        throw new HttpError($e->status, $e->getMessage());
    }
    throw new HttpError(404, 'route inconnue : ' . $method . ' ' . $path);
}

/* --- lire la médiathèque ------------------------------------------------------------------------ */

/**
 * Les vidéos de la médiathèque, du plus récent au plus ancien.
 *
 * `?mouvement=` n'en garde qu'une sorte ; sans lui, toutes les vidéos — on découpe un morceau dans
 * un film de campagne, qui n'a aucun mouvement. Chaque ligne porte sa durée (la médiathèque la lit
 * dans le fichier depuis le 01/01/2027) : sans elle, on ne choisit pas un instant.
 */
function socFilmsListe(array $get): array
{
    $mouvement = (string) ($get['mouvement'] ?? '');
    if ($mouvement !== '' && !in_array($mouvement, SOC_FILM_LISTABLES, true)) {
        throw new HttpError(422, 'Mouvement attendu : ' . implode(', ', SOC_FILM_LISTABLES) . '.');
    }
    // Le genre suit le mouvement : « image de film » est une PHOTO (l'instant
    // qu'on a versé), les trois autres sont des vidéos.
    $genre = $mouvement === SOC_FILM_IMAGE ? 'image' : 'video';
    $q = ['filter' => ['kind' => ['eq' => $genre]], 'perPage' => min(100, max(1, (int) ($get['perPage'] ?? 60))), 'sort' => '-createdAt'];
    if ($mouvement !== '') { $q['filter']['movement'] = ['eq' => $mouvement]; }
    if (isset($get['page'])) { $q['page'] = (int) $get['page']; }
    $r = MarketingMedia::call('GET', 'media-assets', $q);

    $films = array_map('socFilmCarte', (array) ($r['data'] ?? []));

    return ['films' => $films, 'meta' => (array) ($r['meta'] ?? []), 'mouvements' => SOC_FILM_MOUVEMENTS,
        'montage' => ['min' => SOC_FILM_MONTAGE_MIN, 'max' => SOC_FILM_MONTAGE_MAX, 'dureeMax' => SOC_FILM_MINI_MAX_S]];
}

/** Ce qu'un écran voit d'un film : son identité, sa durée, son format, d'où il sort. */
function socFilmCarte(array $m): array
{
    return [
        'id'        => (string) ($m['id'] ?? ''),
        'nom'       => (string) ($m['name'] ?? ''),
        'apercu'    => (string) ($m['thumbnailUrl'] ?? ''),
        'duree'     => isset($m['durationMs']) && $m['durationMs'] !== null ? round(((int) $m['durationMs']) / 1000, 1) : null,
        'largeur'   => $m['width'] ?? null,
        'hauteur'   => $m['height'] ?? null,
        'format'    => $m['format'] ?? null,
        'poids'     => $m['bytes'] ?? null,
        'mouvement' => (string) (((array) ($m['tags']['movements'] ?? []))[0] ?? ''),
        'origine'   => $m['clip'] ?? null,
        'saison'    => $m['season']['code'] ?? null,
    ];
}

/** La fiche d'une vidéo de la médiathèque ; 404 si elle n'existe pas, 422 si ce n'est pas une vidéo. */
function socFilmMedia(int $id): array
{
    if ($id < 1) { throw new HttpError(422, 'Numéro de média attendu.'); }
    $m = (array) (MarketingMedia::call('GET', 'media-assets/' . $id)['data'] ?? []);
    if (($m['kind'] ?? '') !== 'video') { throw new HttpError(422, 'Ce média n’est pas une vidéo : on n’en tire ni morceau ni instant.'); }
    return $m;
}

/**
 * Les octets d'un média de la médiathèque.
 *
 * L'adresse vient de l'API du Marketing elle-même (jamais de l'écran) : c'est le lien stable, qui
 * renvoie vers le fichier du serveur ou vers un lien signé de TF Buddy — d'où le seul endroit du
 * Social qui suive un renvoi, et au plus deux.
 */
final class SocFilmFichier
{
    /** @var null|callable(string $url): array{0:int,1:string} — remplacé par la recette */
    public static $transport = null;

    public static function lire(string $url): array
    {
        if (self::$transport) { return (self::$transport)($url); }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 2, CURLOPT_PROTOCOLS_STR => 'http,https']);
        $r = curl_exec($ch);
        $code = $r === false ? 0 : (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, $r === false ? '' : (string) $r];
    }
}

/* --- déposer chez la régie ---------------------------------------------------------------------- */

/**
 * Dépose le fichier d'un média chez la régie et rend le numéro de la source.
 *
 * Mémorisé le temps de la requête : un montage de quatre morceaux tirés du même film ne l'envoie
 * qu'une fois.
 */
function socFilmSource(array $media): string
{
    static $vues = [];
    // La recette rejoue le même média avec d'autres transports : sans cela elle lirait la
    // source de l'essai précédent. En ligne, une requête ne voit qu'une fois chaque film.
    if (array_key_exists('SOC_FILM_OUBLIER', $GLOBALS)) { $vues = []; unset($GLOBALS['SOC_FILM_OUBLIER']); }
    $id = (string) ($media['id'] ?? '');
    if (isset($vues[$id])) { return $vues[$id]; }

    $url = (string) ($media['stableUrls']['original'] ?? $media['url'] ?? '');
    if ($url === '') { throw new HttpError(422, 'Ce média n’a pas d’adresse de fichier.'); }
    [$code, $octets] = SocFilmFichier::lire($url);
    if ($code !== 200 || $octets === '') {
        throw new HttpError(502, 'Le fichier de « ' . ($media['name'] ?? $id) . ' » n’a pas pu être lu (HTTP ' . $code . ').');
    }
    [$c, $j] = SocRegie::envoyerFichier('/api/v1/films-trait/sources?nom=' . rawurlencode(mb_substr((string) ($media['name'] ?? ''), 0, 60)), $octets, 'video/mp4');
    if ($c !== 201 || !preg_match('/^[a-f0-9]{24}$/', (string) ($j['id'] ?? ''))) {
        throw new HttpError(502, 'La régie refuse le fichier (HTTP ' . $c . (isset($j['error']) ? ' : ' . $j['error'] : '') . ').');
    }
    return $vues[$id] = (string) $j['id'];
}

/** Attend qu'un rendu de la régie soit prêt ; rend son état. 504 si l'attente passe. */
function socFilmAttendre(string $rendu): array
{
    $limite = time() + SOC_FILM_ATTENTE_S;
    do {
        [$code, $j] = SocRegie::envoyer('/api/v1/films-trait/' . $rendu, null);
        if ($code === 404) { throw new HttpError(502, 'La régie a perdu ce rendu : relancez.'); }
        $statut = (string) ($j['status'] ?? '');
        if ($statut === 'erreur') { throw new HttpError(502, 'La régie n’a pas pu rendre ce film : ' . ($j['error'] ?? 'sans raison donnée')); }
        if ($statut === 'pret') { return $j; }
        sleep(2);
    } while (time() < $limite);
    throw new HttpError(504, 'Le rendu de la régie dure plus de ' . SOC_FILM_ATTENTE_S . ' s : il finira peut-être, réessayez dans un instant.');
}

/* --- verser dans la médiathèque ------------------------------------------------------------------ */

/**
 * Verse un fichier dans la médiathèque du Marketing, avec ses étiquettes.
 *
 * C'est la médiathèque du Marketing, pas celle de TF Buddy en direct : elle est la source de
 * vérité des écrans et du Social, elle porte les étiquettes de mouvement, et c'est elle qui verse
 * ensuite chez TF Buddy par sa propre voie. Un mouvement part toujours avec `ecrans` ET `reseaux`
 * (§9.1 : il sert à l'écran du magasin comme au post).
 */
function socFilmVerser(string $octets, string $type, string $nom, string $mouvement, array $extra = [], string $poster = ''): array
{
    $q = ['source' => 'social', 'name' => mb_substr($nom !== '' ? $nom : 'Mouvement', 0, 200),
        'movements' => [$mouvement], 'usages' => ['ecrans', 'reseaux']] + $extra;
    // Les listes passent en query : `movements[]=…`, comme la médiathèque les lit.
    $r = MarketingMedia::call('POST', 'media-assets', $q, $octets, $type);
    $media = (array) ($r['data'] ?? []);

    if ($poster !== '' && ($media['kind'] ?? '') === 'video' && empty($media['thumbnailUrl']) && isset($media['id'])) {
        try {
            $media = (array) (MarketingMedia::call('PUT', 'media-assets/' . rawurlencode((string) $media['id']) . '/thumbnail', [], $poster, 'image/jpeg')['data'] ?? $media);
        } catch (MarketingMediaError $e) {
            // Sans couverture, le mouvement reste versé : l'écran montre un pictogramme.
        }
    }
    return ['media' => $media, 'duplicate' => !empty($r['meta']['duplicate'])];
}

/** Le MP4 et l'image d'un rendu de la régie. */
function socFilmRenduOctets(string $rendu): array
{
    [$code, $mp4] = SocRegie::lire(SocRegie::base() . '/stories/' . $rendu . '.mp4');
    if ($code !== 200 || substr($mp4, 4, 4) !== 'ftyp') { throw new HttpError(502, 'La régie ne rend pas la vidéo de ce rendu (HTTP ' . $code . ').'); }
    [$c2, $jpg] = SocRegie::lire(SocRegie::base() . '/stories/' . $rendu . '.jpg');
    return [$mp4, $c2 === 200 && str_starts_with($jpg, "\xFF\xD8") ? $jpg : ''];
}

/* --- les trois sorties --------------------------------------------------------------------------- */

/**
 * La frise des instants d'un film : quelques images, pour en choisir une.
 *
 * Rien n'est gardé : ces JPEG servent à choisir. C'est l'instant RETENU qui se verse, une fois
 * (§9.2 : « on ne la refabrique pas à chaque aperçu »).
 */
function socFilmInstants(int $mediaId, int $combien): array
{
    $media = socFilmMedia($mediaId);
    $duree = isset($media['durationMs']) && $media['durationMs'] !== null ? ((int) $media['durationMs']) / 1000 : 0.0;
    if ($duree <= 0) { throw new HttpError(422, 'La durée de ce film n’est pas connue : son instant ne peut pas être choisi.'); }
    $n = max(2, min(SOC_FILM_INSTANTS_MAX, $combien));
    $source = socFilmSource($media);

    $instants = [];
    for ($i = 0; $i < $n; $i++) {
        // Répartis dans le film, sans la première ni la dernière image (souvent noires au montage).
        $t = round($duree * ($i + 0.5) / $n, 2);
        [$code, $j] = SocRegie::envoyer('/api/v1/films-trait/instants', ['source' => $source, 't' => $t, 'largeur' => 540]);
        if ($code !== 200 || !isset($j['image'])) { continue; }
        $instants[] = ['t' => $t, 'image' => (string) $j['image']];
    }
    if ($instants === []) { throw new HttpError(502, 'La régie n’a rendu aucune image de ce film.'); }
    return ['film' => ['id' => (string) $media['id'], 'nom' => (string) ($media['name'] ?? ''), 'duree' => round($duree, 1)], 'instants' => $instants];
}

/** L'image d'un instant, versée dans la médiathèque comme une photo (`image-de-film`). */
function socFilmInstantVerser(int $mediaId, float $t, string $nom): array
{
    $media = socFilmMedia($mediaId);
    $duree = isset($media['durationMs']) && $media['durationMs'] !== null ? ((int) $media['durationMs']) / 1000 : 0.0;
    if ($t < 0 || ($duree > 0 && $t > $duree)) { throw new HttpError(422, 'Cet instant est au-delà du film.'); }
    $source = socFilmSource($media);
    [$code, $j] = SocRegie::envoyer('/api/v1/films-trait/instants', ['source' => $source, 't' => $t, 'largeur' => 1080]);
    if ($code !== 200 || !preg_match('#^data:image/jpeg;base64,#', (string) ($j['image'] ?? ''))) {
        throw new HttpError(502, 'La régie n’a pas rendu l’image de cet instant (HTTP ' . $code . ').');
    }
    $jpg = base64_decode(substr((string) $j['image'], strlen('data:image/jpeg;base64,')), true);
    if ($jpg === false || $jpg === '') { throw new HttpError(502, 'L’image rendue par la régie est illisible.'); }

    $titre = $nom !== '' ? $nom : ((string) ($media['name'] ?? 'Film') . ' — ' . str_replace('.', ',', (string) round($t, 1)) . ' s');
    return socFilmVerser($jpg, 'image/jpeg', $titre, 'image-de-film', [
        'originMediaId' => (string) $media['id'],
        'clipFromMs'    => (string) (int) round($t * 1000),
    ]);
}

/** Un morceau : l'extrait d'un film de la médiathèque, coupé, rendu par la régie et versé. */
function socFilmMorceau(array $b): array
{
    $media = socFilmMedia((int) ($b['media'] ?? 0));
    $de = round((float) ($b['de'] ?? 0), 2);
    $a  = round((float) ($b['a'] ?? 0), 2);
    if ($a <= $de) { throw new HttpError(422, 'La fin du morceau doit venir après son début.'); }
    if ($a - $de > SOC_FILM_MORCEAU_MAX_S) {
        throw new HttpError(422, 'Un morceau dure ' . str_replace('.0', '', (string) SOC_FILM_MORCEAU_MAX_S) . ' secondes au plus.');
    }
    $source = socFilmSource($media);
    [$code, $j] = SocRegie::envoyer('/api/v1/films-trait/morceaux', ['source' => $source, 'de' => $de, 'a' => $a,
        'nom' => (string) ($b['nom'] ?? ''), 'largeur' => socFilmLargeur($media), 'hauteur' => socFilmHauteur($media)]);
    if ($code !== 202 || !preg_match('/^[a-f0-9]{24}$/', (string) ($j['id'] ?? ''))) {
        throw new HttpError(502, 'La régie refuse la coupe (HTTP ' . $code . (isset($j['error']) ? ' : ' . $j['error'] : '') . ').');
    }
    socFilmAttendre((string) $j['id']);
    [$mp4, $jpg] = socFilmRenduOctets((string) $j['id']);

    $titre = (string) ($b['nom'] ?? '');
    if ($titre === '') {
        $titre = (string) ($media['name'] ?? 'Film') . ' — morceau ' . socFilmSecondes($de) . ' → ' . socFilmSecondes($a);
    }
    // Les étiquettes du lot, s'il y en a (§10.3) : elles s'ajoutent à l'origine du morceau,
    // jamais à sa place — `originMediaId` et les bornes disent d'où il sort, et ça ne se négocie pas.
    $extra = is_array($b['extra'] ?? null) ? $b['extra'] : [];

    return socFilmVerser($mp4, 'video/mp4', $titre, 'morceau', $extra + [
        'originMediaId' => (string) $media['id'],
        'clipFromMs'    => (string) (int) round($de * 1000),
        'clipToMs'      => (string) (int) round($a * 1000),
    ], $jpg);
}

/**
 * Un mini-film : deux à quatre morceaux de la médiathèque bout à bout, rendus par la régie en un
 * film neuf, versé avec ses étiquettes. « Ce qui sort de la médiathèque y rentre » (§9.2).
 */
function socFilmMontage(array $b): array
{
    $liste = is_array($b['morceaux'] ?? null) ? array_values($b['morceaux']) : [];
    if (count($liste) < SOC_FILM_MONTAGE_MIN || count($liste) > SOC_FILM_MONTAGE_MAX) {
        throw new HttpError(422, 'Un mini-film se monte avec ' . SOC_FILM_MONTAGE_MIN . ' à ' . SOC_FILM_MONTAGE_MAX . ' morceaux.');
    }
    $morceaux = [];
    $total = 0.0;
    $premier = null;
    foreach ($liste as $i => $p) {
        $media = socFilmMedia((int) ((array) $p)['media'] ?? 0);
        // « Le produit n'est jamais dans le film » (§9.4) : un mini-film est un DÉCOR.
        // Ce que la médiathèque sait, elle le refuse ici ; le reste est dit à l'écran,
        // parce qu'aucun serveur ne voit ce qu'une image montre.
        if (((array) ($media['tags']['products'] ?? [])) !== []) {
            throw new HttpError(422, 'Morceau ' . ($i + 1) . ' : « ' . ($media['name'] ?? '') . ' » montre un produit. Un mini-film est un décor — le produit se pose par-dessus, en vraie photo.');
        }
        $premier ??= $media;
        $duree = isset($media['durationMs']) && $media['durationMs'] !== null ? ((int) $media['durationMs']) / 1000 : 0.0;
        $de = round((float) (((array) $p)['de'] ?? 0), 2);
        $a  = round((float) (((array) $p)['a'] ?? ($duree > 0 ? min($duree, $de + 2) : $de + 2)), 2);
        if ($a <= $de) { throw new HttpError(422, 'Morceau ' . ($i + 1) . ' : sa fin doit venir après son début.'); }
        $total += $a - $de;
        $morceaux[] = ['source' => socFilmSource($media), 'de' => $de, 'a' => $a];
    }
    if ($total > SOC_FILM_MINI_MAX_S) {
        throw new HttpError(422, 'Un mini-film dure ' . str_replace('.0', '', (string) SOC_FILM_MINI_MAX_S) . ' secondes au plus : celui-ci en ferait '
            . socFilmSecondes($total) . '.');
    }

    [$code, $j] = SocRegie::envoyer('/api/v1/films-trait/montages', ['morceaux' => $morceaux, 'nom' => (string) ($b['nom'] ?? ''),
        'largeur' => socFilmLargeur($premier ?? []), 'hauteur' => socFilmHauteur($premier ?? [])]);
    if ($code !== 202 || !preg_match('/^[a-f0-9]{24}$/', (string) ($j['id'] ?? ''))) {
        throw new HttpError(502, 'La régie refuse le montage (HTTP ' . $code . (isset($j['error']) ? ' : ' . $j['error'] : '') . ').');
    }
    socFilmAttendre((string) $j['id']);
    [$mp4, $jpg] = socFilmRenduOctets((string) $j['id']);

    $titre = (string) ($b['nom'] ?? '');
    if ($titre === '') { $titre = 'Mini-film · ' . count($morceaux) . ' morceaux · ' . socFilmSecondes($total); }
    return socFilmVerser($mp4, 'video/mp4', $titre, 'mini-film', [], $jpg);
}

/* --- le fond d'un visuel ---------------------------------------------------------------------------- */

/**
 * Le média qui sert de FOND à un post (§9.2), lu une fois par requête :
 *
 *   ['kind' => 'image'|'video', 'media' => …, 'image' => …|null]
 *
 * Une IMAGE (d'ordinaire une `image-de-film` déjà versée — l'instant choisi, gardé une fois) devient
 * le fond du visuel lui-même. Une VIDÉO ne peut pas entrer dans un SVG : elle passe SOUS le dessin,
 * à la régie, et seule l'animation la montre — « le post garde sa photo pour Instagram, sa vidéo
 * pour Facebook, exactement comme aujourd'hui ».
 *
 * `null` si le média n'existe pas ou ne se lit pas : le visuel garde alors son aplat de charte, sans
 * rien dire de faux.
 */
function socFilmFond(mixed $mediaId): ?array
{
    static $vus = [];
    $id = (int) (is_numeric($mediaId) ? $mediaId : 0);
    if ($id < 1) { return null; }
    if (array_key_exists($id, $vus)) { return $vus[$id]; }
    $vus[$id] = null;
    try {
        $m = (array) (MarketingMedia::call('GET', 'media-assets/' . $id)['data'] ?? []);
        $kind = (string) ($m['kind'] ?? '');
        if ($kind !== 'image' && $kind !== 'video') { return null; }
        $fond = ['kind' => $kind, 'media' => $m, 'image' => null];
        if ($kind === 'image') {
            [$code, $octets] = SocFilmFichier::lire((string) ($m['stableUrls']['original'] ?? $m['url'] ?? ''));
            if ($code !== 200 || $octets === '' || strlen($octets) > SOC_VIS_IMAGE_MAX) { return null; }
            $fond['image'] = socVisImagePrete($octets);
        }
        return $vus[$id] = $fond;
    } catch (Throwable $e) {
        error_log('films : fond ' . $id . ' — ' . $e->getMessage());
        return null;
    }
}

/** L'image d'un média de la médiathèque, prête à servir de fond à un visuel, ou null. */
function socFilmFondImage(mixed $mediaId): ?array
{
    return socFilmFond($mediaId)['image'] ?? null;
}

/* --- petites aides -------------------------------------------------------------------------------- */

/** Le format de sortie : celui du film d'origine, ramené à une taille paire que la régie accepte. */
function socFilmLargeur(array $media): int { return socFilmCote($media, true); }
function socFilmHauteur(array $media): int { return socFilmCote($media, false); }

function socFilmCote(array $media, bool $largeur): int
{
    $l = (int) ($media['width'] ?? 0);
    $h = (int) ($media['height'] ?? 0);
    // Sans taille connue, le format de la story : c'est celui des mouvements de la marque.
    if ($l < 200 || $h < 200) { return $largeur ? 1080 : 1920; }
    $l = min(1920, max(200, $l - ($l % 2)));
    $h = min(1920, max(200, $h - ($h % 2)));
    return $largeur ? $l : $h;
}

/** « 3,5 s », à la française. */
function socFilmSecondes(float $s): string
{
    return str_replace('.', ',', (string) round($s, 1)) . ' s';
}

/* --- Déposer un film, le morceler, le taguer, l'envoyer (01/01/2027, §10) ------------------------
 *
 * Sam : « Rajoute la possibilité de uploader une vidéo, de la morceler, la taguer et l'envoyer
 * vers la médiathèque. » Le §9 partait d'un film DÉJÀ dans la médiathèque ; ici le film arrive
 * de l'ordinateur, et les quatre verbes forment une seule traversée.
 *
 * Ce qui est neuf est le CHEMIN, pas les moyens : la coupe reste à la régie, le versement garde
 * la voie éprouvée du 12/12/2026 (multipart par cURL, jamais le champ `cutout`). */

/** Le pas de la frise : une image par seconde. */
const SOC_FILM_FRISE_PAS = 1.0;

/** Ce qu'un lot peut contenir : assez pour découper un film, pas de quoi en faire une usine. */
const SOC_FILM_LOT_MAX = 12;

/**
 * `POST /siege/films/depots` : le film qui arrive de l'ordinateur.
 *
 * Il est rangé dans la médiathèque du Marketing SANS mouvement : un film entier n'est ni un
 * mini-film, ni une illustration animée, ni un morceau — ce sont ses morceaux qui en seront.
 * Il est aussi remis à la régie comme source, pour qu'elle puisse le morceler tout de suite.
 *
 * Le corps est le fichier lui-même (corps brut) ; le nom et le type viennent de la query.
 */
function socFilmDepot(string $octets, array $get): array
{
    $type = (string) ($get['type'] ?? 'video/mp4');
    if (!in_array($type, ['video/mp4', 'video/quicktime', 'video/webm'], true)) {
        throw new HttpError(422, 'Un film se dépose en MP4, MOV ou WebM.');
    }
    if ($octets === '') { throw new HttpError(422, 'Aucun fichier reçu. Si le film est lourd, le serveur a pu refuser l’envoi.'); }

    // 1. La médiathèque du Marketing : elle mesure le fichier (durée, dimensions) et le garde.
    $nom = trim((string) ($get['nom'] ?? ''));
    $r = MarketingMedia::call('POST', 'media-assets', [
        'source' => 'social',
        'name'   => mb_substr($nom !== '' ? $nom : 'Film déposé', 0, 200),
        'usages' => ['ecrans', 'reseaux'],
    ], $octets, $type);
    $media = (array) ($r['data'] ?? []);
    if (!isset($media['id'])) { throw new HttpError(502, 'La médiathèque n’a pas rangé le film.'); }

    // 2. La régie, pour pouvoir le couper. Si elle refuse, le film reste rangé : on le dit, on
    //    ne défait rien — il est dans la médiathèque, c'est déjà la moitié de ce qui est demandé.
    $source = '';
    $ennui  = '';
    try {
        $source = socFilmSource($media);
    } catch (HttpError $e) {
        $ennui = $e->getMessage();
    }

    return ['media' => $media, 'source' => $source, 'duplicate' => !empty($r['meta']['duplicate']),
        'frisePas' => SOC_FILM_FRISE_PAS, 'lotMax' => SOC_FILM_LOT_MAX,
        'morceauMaxS' => SOC_FILM_MORCEAU_MAX_S, 'regie' => $ennui === '' ? null : $ennui];
}

/**
 * `GET /siege/films/{media}/frise` : une image toutes les secondes, pour décider où couper.
 *
 * Prise à la demande et jamais gardée, comme les instants : c'est un aperçu, pas un rendu.
 */
function socFilmFrise(int $id): array
{
    $media = socFilmMedia($id);
    $duree = (float) (($media['durationMs'] ?? 0) / 1000);
    if ($duree <= 0) { throw new HttpError(422, 'La durée de ce film n’est pas connue : on ne peut pas en faire la frise.'); }
    $source = socFilmSource($media);
    [$code, $j] = SocRegie::envoyer('/api/v1/films-trait/frises',
        ['source' => $source, 'duree' => $duree, 'pas' => SOC_FILM_FRISE_PAS, 'largeur' => 200]);
    if ($code !== 200 || !is_array($j['images'] ?? null)) {
        throw new HttpError(502, 'La régie n’a pas rendu la frise (HTTP ' . $code . (isset($j['error']) ? ' : ' . $j['error'] : '') . ').');
    }

    return ['film' => socFilmCarte($media), 'pas' => (float) ($j['pas'] ?? SOC_FILM_FRISE_PAS),
        'duree' => $duree, 'images' => array_values($j['images'])];
}

/**
 * `POST /siege/films/lots` : couper, taguer, ranger, et envoyer chez TF Buddy — en une fois.
 *
 * `{media, morceaux: [{de, a, nom, produits?}], commun: {...}, envoyer: bool}`
 *
 * Chaque morceau est traité à part et rend sa propre ligne : un refus n'arrête pas les autres,
 * parce qu'on ne fait pas recommencer tout un découpage pour un morceau qui coince.
 *
 * L'envoi chez TF Buddy passe par la médiathèque du Marketing (`POST media-assets/{id}/tfbuddy`),
 * qui connaît la forme que TF Buddy accepte. Le Social ne parle jamais à TF Buddy pour ça.
 */
function socFilmLot(array $b): array
{
    $media = socFilmMedia((int) ($b['media'] ?? 0));
    $liste = is_array($b['morceaux'] ?? null) ? array_values($b['morceaux']) : [];
    if ($liste === []) { throw new HttpError(422, 'Marquez au moins un morceau sur le film.'); }
    if (count($liste) > SOC_FILM_LOT_MAX) {
        throw new HttpError(422, 'Un lot porte ' . SOC_FILM_LOT_MAX . ' morceaux au plus. Faites-en deux.');
    }
    $commun  = is_array($b['commun'] ?? null) ? $b['commun'] : [];
    $envoyer = (bool) ($b['envoyer'] ?? true);

    // Ce qui vaut pour tout le lot. Le mouvement n'est pas demandé : ce qui sort d'un film déposé
    // est un morceau, et rien d'autre (§10.2). L'écran le montre, il ne le choisit pas.
    $base = [];
    foreach (['moments' => 'moments', 'seasons' => 'seasons', 'freeTags' => 'freeTags'] as $de => $vers) {
        if (is_array($commun[$de] ?? null) && $commun[$de] !== []) { $base[$vers] = array_values($commun[$de]); }
    }
    if (is_array($commun['usages'] ?? null) && $commun['usages'] !== []) { $base['usages'] = array_values($commun['usages']); }
    foreach (['category' => 'category', 'subcategory' => 'subcategory', 'shopId' => 'shopId'] as $de => $vers) {
        if (($commun[$de] ?? '') !== '' && $commun[$de] !== null) { $base[$vers] = (string) $commun[$de]; }
    }

    $lignes = [];
    foreach ($liste as $i => $m) {
        $nom = trim((string) ($m['nom'] ?? ''));
        try {
            $extra = $base;
            if (is_array($m['produits'] ?? null) && $m['produits'] !== []) { $extra['products'] = array_values($m['produits']); }
            $fait = socFilmMorceau(['media' => (int) $media['id'], 'de' => $m['de'] ?? 0, 'a' => $m['a'] ?? 0,
                'nom' => $nom, 'extra' => $extra]);
            $ligne = ['rang' => $i + 1, 'ok' => true, 'media' => $fait['media'],
                'nom' => (string) ($fait['media']['name'] ?? $nom), 'erreur' => null, 'tfbuddy' => null];
            if ($envoyer) { $ligne['tfbuddy'] = socFilmVersTfb((int) ($fait['media']['id'] ?? 0)); }
            $lignes[] = $ligne;
        } catch (HttpError $e) {
            $lignes[] = ['rang' => $i + 1, 'ok' => false, 'media' => null,
                'nom' => $nom !== '' ? $nom : 'Morceau ' . ($i + 1), 'erreur' => $e->getMessage(), 'tfbuddy' => null];
        } catch (MarketingMediaError $e) {
            $lignes[] = ['rang' => $i + 1, 'ok' => false, 'media' => null,
                'nom' => $nom !== '' ? $nom : 'Morceau ' . ($i + 1), 'erreur' => $e->getMessage(), 'tfbuddy' => null];
        }
    }

    $faits = count(array_filter($lignes, static fn (array $l): bool => $l['ok']));

    return ['film' => socFilmCarte($media), 'morceaux' => $lignes,
        'faits' => $faits, 'rates' => count($lignes) - $faits, 'envoye' => $envoyer];
}

/**
 * Envoie un média de la médiathèque du Marketing dans celle de TF Buddy.
 *
 * Un refus de TF Buddy n'est pas une panne d'ici : il revient en `{ok: false, message}` et
 * l'écran le montre à côté du morceau, qui reste rangé dans la médiathèque du Marketing.
 */
function socFilmVersTfb(int $mediaId): array
{
    if ($mediaId <= 0) { return ['ok' => false, 'tfbId' => null, 'message' => 'morceau sans numéro']; }
    try {
        $r = (array) (MarketingMedia::call('POST', 'media-assets/' . $mediaId . '/tfbuddy')['data'] ?? []);
    } catch (MarketingMediaError $e) {
        return ['ok' => false, 'tfbId' => null, 'message' => $e->getMessage()];
    }

    return ['ok' => !empty($r['ok']), 'tfbId' => isset($r['tfbId']) ? (int) $r['tfbId'] : null,
        'message' => (string) ($r['message'] ?? '')];
}
