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

    $films = array_map(static fn (array $m): array => [
        'id'        => (string) ($m['id'] ?? ''),
        'nom'       => (string) ($m['name'] ?? ''),
        'apercu'    => (string) ($m['thumbnailUrl'] ?? ''),
        'duree'     => isset($m['durationMs']) && $m['durationMs'] !== null ? round(((int) $m['durationMs']) / 1000, 1) : null,
        'largeur'   => $m['width'] ?? null,
        'hauteur'   => $m['height'] ?? null,
        'format'    => $m['format'] ?? null,
        'mouvement' => (string) ((array) ($m['tags']['movements'] ?? []))[0] ?? '',
        'origine'   => $m['clip'] ?? null,
        'saison'    => $m['season']['code'] ?? null,
    ], (array) ($r['data'] ?? []));

    return ['films' => $films, 'meta' => (array) ($r['meta'] ?? []), 'mouvements' => SOC_FILM_MOUVEMENTS,
        'montage' => ['min' => SOC_FILM_MONTAGE_MIN, 'max' => SOC_FILM_MONTAGE_MAX, 'dureeMax' => SOC_FILM_MINI_MAX_S]];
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
    return socFilmVerser($mp4, 'video/mp4', $titre, 'morceau', [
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
