<?php
declare(strict_types=1);

/**
 * Le post animé (18/12/2026, maquette docs/maquettes/carte-post-textes-animation ; Sam : « décider si le post est une photo
 * ou une animation (templates d'animation) »). La carte choisit « Photo | Animation » et un des quatre modèles ; le
 * visuel est le même dessin (socVaSvg, La vitrine), ses éléments groupés (`va-accroche`, `va-titre`, `va-photo`,
 * `va-prix`, `va-bandeau`, `va-produit-N`…) et animés par CSS dans le SVG lui-même : la carte le montre tel quel (une
 * image SVG qui bouge), la régie le rend image par image en MP4 (1080 × 1350, 30 i/s, H.264 ≤ 4 Mbit/s,
 * `signage/server/story-render.js`, route interne `/api/v1/rendus-svg`). Le MP4 est versé dans la médiathèque de TF Buddy
 * (comme une story du community manager) et part sur la Page en vidéo ; Instagram garde la photo.
 *
 * Sur le post : `anime` = {modele, fichier (uploads/anime/<sha>.svg), duree, rendu?, tfbId?, essais, erreur?}. Le cron
 * (`cm`, socAnimeCron) le prépare dès qu'il approche ; la publication l'attend au besoin (socAnimeVideo), et sans vidéo le
 * post part en photo, la raison gardée dans `anime.erreur`.
 */

/** Les modèles : leur nom et leur durée (en secondes ; le défilement : par produit). */
const SOC_ANIME_MODELES = [
    'entree' => ['nom' => 'Le texte entre', 'duree' => 6.0],
    'zoom' => ['nom' => 'Zoom sur le produit', 'duree' => 7.0],
    'prix' => ['nom' => 'Le prix apparaît', 'duree' => 6.0],
    'defile' => ['nom' => 'Les produits défilent', 'duree' => 2.7],
];
/** Une vidéo est préparée dès que sa publication est à moins de tant d'heures. */
const SOC_ANIME_AVANCE_H = 36;
/** Essais de rendu avant de laisser le post partir en photo. */
const SOC_ANIME_ESSAIS = 3;
const SOC_ANIME_TFB_CATEGORIE = 'Posts animés';

/** Un modèle d'animation reconnu, sinon null (une photo). */
function socAnimeModele(mixed $v): ?string
{
    return is_string($v) && isset(SOC_ANIME_MODELES[$v]) ? $v : null;
}

/** Les modèles, pour la carte. */
function socAnimeOptions(): array
{
    return array_map(static fn ($k, $m) => ['id' => $k, 'nom' => $m['nom']], array_keys(SOC_ANIME_MODELES), SOC_ANIME_MODELES);
}

/** La durée d'un modèle pour `$n` produits (le défilement : 2,7 s chacun). */
function socAnimeDuree(string $modele, int $n = 1): float
{
    $d = (float) SOC_ANIME_MODELES[$modele]['duree'];
    return $modele === 'defile' ? round($d * max(2, $n), 2) : $d;
}

/** Les polices de la marque (celles que rsvg-convert reçoit), en @font-face embarquées : l'image animée se suffit. */
function socAnimePolices(): string
{
    static $css = null;
    if ($css !== null) { return $css; }
    $dir = __DIR__ . '/../public/fonts';
    $css = '';
    foreach (['GC VANK' => 'GC_Vank.ttf', 'Gotham Light' => 'Gotham_Light.otf', 'Gotham Medium' => 'Gotham_Medium.otf', 'Playwrite DE VA Light' => 'PlaywriteDEVA-Light.ttf'] as $nom => $f) {
        $b = @file_get_contents($dir . '/' . $f);
        if ($b === false) { continue; }
        $css .= "@font-face{font-family:'" . $nom . "';src:url(data:font/" . (str_ends_with($f, '.otf') ? 'otf' : 'ttf') . ';base64,' . base64_encode($b) . ')}';
    }
    return $css;
}

/**
 * Le CSS d'un modèle : des animations sans fin, chacune sur toute la durée (ses étapes en pourcentage de la durée), pour
 * que la carte la fasse tourner en boucle et que la régie en prenne n'importe quel instant (`currentTime`).
 */
function socAnimeCss(string $modele, int $n = 1): string
{
    $D = socAnimeDuree($modele, $n);
    $pc = static fn (float $s): string => rtrim(rtrim(number_format(max(0.0, min(100.0, $s / $D * 100)), 2, '.', ''), '0'), '.') . '%';
    $doux = 'animation-timing-function:cubic-bezier(.2,.7,.2,1)';
    $rebond = 'animation-timing-function:cubic-bezier(.3,1.6,.5,1)';
    $anim = static fn (string $sel, string $nom): string => $sel . '{animation:' . $nom . ' ' . $D . 's linear infinite both}';
    $monte = static fn (string $nom, float $de, float $a): string => '@keyframes ' . $nom . '{0%,' . $pc($de) . '{opacity:0;transform:translateY(40px);' . $doux . '}' . $pc($a) . ',100%{opacity:1;transform:none}}';
    $parait = static fn (string $nom, float $de, float $a): string => '@keyframes ' . $nom . '{0%,' . $pc($de) . '{opacity:0}' . $pc($a) . ',100%{opacity:1}}';
    $pop = static fn (string $nom, float $de, float $a): string => '@keyframes ' . $nom . '{0%,' . $pc($de) . '{opacity:0;transform:scale(0);' . $rebond . '}' . $pc($a) . ',100%{opacity:1;transform:scale(1)}}';
    $css = match ($modele) {
        // Le texte entre : l'accroche, puis le titre et sa ligne montent ; le prix arrive ; le bandeau monte.
        'entree' => $monte('va-a', 0.3, 1.0) . $monte('va-t', 0.7, 1.5) . $monte('va-s', 0.9, 1.7) . $pop('va-p', 1.8, 2.3) . $monte('va-b', 2.3, 2.9)
            . $anim('.va-accroche', 'va-a') . $anim('.va-titre', 'va-t') . $anim('.va-sous', 'va-s') . $anim('.va-prix', 'va-p') . $anim('.va-bandeau', 'va-b'),
        // Zoom sur le produit : la photo recule lentement ; les textes apparaissent, le prix arrive.
        'zoom' => '@keyframes va-z{0%{transform:scale(1.3);' . $doux . '}' . $pc(6.5) . ',100%{transform:scale(1)}}'
            . $parait('va-t', 1.0, 1.8) . $pop('va-p', 2.6, 3.1) . $parait('va-b', 3.0, 3.6)
            . '.va-photo{transform-box:fill-box;transform-origin:center}' . $anim('.va-photo', 'va-z')
            . $anim('.va-accroche', 'va-t') . $anim('.va-titre', 'va-t') . $anim('.va-sous', 'va-t') . $anim('.va-prix', 'va-p') . $anim('.va-bandeau', 'va-b'),
        // Le prix apparaît : tout est là ; le prix arrive puis bat deux fois.
        'prix' => '@keyframes va-p{0%,' . $pc(1.0) . '{opacity:0;transform:scale(0);' . $rebond . '}' . $pc(1.6) . '{opacity:1;transform:scale(1)}'
            . $pc(3.0) . '{transform:scale(1)}' . $pc(3.3) . '{transform:scale(1.12)}' . $pc(3.6) . '{transform:scale(1)}'
            . $pc(4.8) . '{transform:scale(1)}' . $pc(5.1) . '{transform:scale(1.12)}' . $pc(5.4) . ',100%{opacity:1;transform:scale(1)}}'
            . $anim('.va-prix', 'va-p'),
        // Les produits défilent : chacun entre par la droite, reste, sort par la gauche (0,4 s pour passer).
        'defile' => socAnimeCssDefile($n, $D, $pc, $anim),
    };
    return socAnimePolices() . $css;
}

/** Le défilement de `$n` produits (`va-produit-0` … ) sur `$D` secondes. */
function socAnimeCssDefile(int $n, float $D, callable $pc, callable $anim): string
{
    $n = max(2, $n);
    $s = $D / $n; $pas = 0.4;
    $dehors = 'transform:translateX(1080px)'; $parti = 'transform:translateX(-1080px)'; $la = 'transform:none';
    $css = '';
    for ($k = 0; $k < $n; $k++) {
        $deb = $k * $s; $fin = ($k + 1) * $s;
        $etapes = $k === 0 ? '0%,' . $pc($fin - $pas) . '{' . $la . '}' : '0%,' . $pc($deb - $pas) . '{' . $dehors . '}' . $pc($deb) . ($k < $n - 1 ? ',' . $pc($fin - $pas) : ',100%') . '{' . $la . '}';
        if ($k < $n - 1) { $etapes .= $pc($fin) . ',100%{' . $parti . '}'; }
        $css .= '@keyframes va-d' . $k . '{' . $etapes . '}' . $anim('.va-produit-' . $k, 'va-d' . $k);
    }
    return $css;
}

/** Le SVG du dessin avec son animation : le CSS posé dans le SVG, juste après sa balise. */
function socAnimeSvg(string $svg, string $modele, int $n = 1, bool $fondFilm = false): string
{
    $i = strpos($svg, '<svg');
    $j = $i === false ? false : strpos($svg, '>', $i);
    if ($j === false) { throw new RuntimeException('dessin sans balise svg'); }
    // Un film passe sous le dessin (01/01/2027, §9.2) : l'aplat de charte s'efface pour le laisser
    // voir, et le voile prend sa place pour que les textes restent lisibles dessus. L'image fixe du
    // post ne change pas : elle garde l'aplat, parce qu'elle n'a pas le film.
    $css = socAnimeCss($modele, $n) . ($fondFilm ? '.va-fond{display:none}.va-voile{display:block}' : '');
    return substr($svg, 0, $j + 1) . '<style><![CDATA[' . $css . ']]></style>' . substr($svg, $j + 1);
}

/** Le nombre de produits qui défilent dans un dessin (ses groupes `va-produit-N`). */
function socAnimeProduits(string $svg): int
{
    return max(1, preg_match_all('/class="va-produit va-produit-\d+"/', $svg));
}

/**
 * L'animation du dernier dessin (SocVaTrace) pour `$modele` : [le SVG animé, sa durée] ; null sans dessin.
 */
function socAnimeDuDessin(?string $modele, mixed $fondFilm = null): ?array
{
    $svg = SocVaTrace::$svg;
    if ($modele === null || $svg === null) { return null; }
    $n = socAnimeProduits($svg);
    return [socAnimeSvg($svg, $modele, $n, (int) $fondFilm > 0), socAnimeDuree($modele, $n)];
}

/** Le SVG animé rangé avec les envois du Social (`uploads/anime/<sha>.svg`) : ce que le post garde. */
function socAnimeRanger(string $svgAnime, string $modele, float $duree): array
{
    $dir = socUploadsDir() . '/anime';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) { throw new RuntimeException('dossier des animations impossible à créer'); }
    $nom = substr(hash('sha256', $svgAnime), 0, 32) . '.svg';
    if (!is_file($dir . '/' . $nom) && @file_put_contents($dir . '/' . $nom, $svgAnime) === false) { throw new RuntimeException('animation impossible à ranger'); }
    return ['modele' => $modele, 'fichier' => 'uploads/anime/' . $nom, 'duree' => $duree, 'essais' => 0];
}

/** Le film qui passe sous l'animation d'un post, s'il y en a un : son numéro dans la médiathèque, ou 0. */
function socAnimeFondFilm(array $a): int
{
    return (int) ($a['fondFilm'] ?? 0);
}

/** L'animation d'un post telle que sfPostCreer la garde (seulement celle que le Social a rangée lui-même), sinon null. */
function socAnimeDuPost(mixed $a): ?array
{
    if (!is_array($a) || socAnimeModele($a['modele'] ?? null) === null) { return null; }
    $f = (string) ($a['fichier'] ?? '');
    if (!preg_match('#^uploads/anime/[a-f0-9]{32}\.svg$#', $f) || !is_file(socUploadsDir() . '/' . substr($f, strlen('uploads/')))) { return null; }
    $d = (float) ($a['duree'] ?? 0);
    $out = ['modele' => (string) $a['modele'], 'fichier' => $f, 'duree' => $d > 0 && $d <= 20 ? $d : socAnimeDuree((string) $a['modele']), 'essais' => 0];
    if (socAnimeFondFilm($a) > 0) { $out['fondFilm'] = socAnimeFondFilm($a); }
    return $out;
}

/**
 * Prépare la vidéo d'un post animé, pas à pas : demande le rendu à la régie, puis (rendu prêt) le verse dans la
 * médiathèque de TF Buddy. Rend l'état du post après ce pas. `$attendre` : jusqu'à la vidéo (la publication), sinon un
 * pas (le cron). Une erreur est gardée dans `anime.erreur` ; après SOC_ANIME_ESSAIS rendus manqués, plus d'essai.
 */
function socAnimePreparer(string $postId, bool $attendre = false): ?array
{
    $limite = time() + ($attendre ? 150 : 0);
    do {
        $post = socItem('posts', $postId);
        $a = is_array($post['anime'] ?? null) ? $post['anime'] : null;
        if ($post === null || $a === null || (int) ($a['tfbId'] ?? 0) > 0 || (int) ($a['essais'] ?? 0) >= SOC_ANIME_ESSAIS) { return $post; }
        $a = socAnimePas($post, $a);
        $post['anime'] = $a;
        socItemPut('posts', $post);
        if ((int) ($a['tfbId'] ?? 0) > 0 || (int) ($a['essais'] ?? 0) >= SOC_ANIME_ESSAIS) { return $post; }
        if ($attendre && time() < $limite) { sleep(2); }
    } while ($attendre && time() < $limite);
    return $post;
}

/** Un pas de la préparation : rend l'animation du post mise à jour. */
function socAnimePas(array $post, array $a): array
{
    $rendu = (string) ($a['rendu'] ?? '');
    try {
        if ($rendu === '') {
            $svg = @file_get_contents(socUploadsDir() . '/' . substr((string) $a['fichier'], strlen('uploads/')));
            if ($svg === false || $svg === '') { return ['erreur' => 'Le dessin animé du post est introuvable.', 'essais' => SOC_ANIME_ESSAIS] + $a; }
            // Le film de décor (01/01/2027, §9.2) : déposé à la régie, qui le glisse SOUS le dessin.
            // S'il ne se lit pas, le post garde son aplat et part quand même : on ne perd pas un post
            // pour un décor. La raison est gardée, comme toute autre.
            $fond = null;
            if (socAnimeFondFilm($a) > 0) {
                require_once __DIR__ . '/films.php';
                $f = socFilmFond(socAnimeFondFilm($a));
                if (($f['kind'] ?? '') === 'video') {
                    try { $fond = socFilmSource($f['media']); }
                    catch (Throwable $e) { error_log('anime : fond de film — ' . $e->getMessage()); }
                }
            }
            $corps = ['svg' => $svg, 'duree' => (float) $a['duree'], 'largeur' => 1080, 'hauteur' => 1350];
            if ($fond !== null) { $corps['fond'] = $fond; }
            [$code, $j] = SocRegie::envoyer('/api/v1/rendus-svg', $corps);
            if ($code !== 202 || !preg_match('/^[a-f0-9]{24}$/', (string) ($j['id'] ?? ''))) {
                $raison = (string) ($j['error'] ?? '');
                return ['erreur' => 'La régie refuse le rendu (HTTP ' . $code . ($raison !== '' ? ' : ' . $raison : '') . ').', 'essais' => (int) ($a['essais'] ?? 0) + 1] + $a;
            }
            return ['rendu' => (string) $j['id']] + array_diff_key($a, ['erreur' => 1]);
        }
        [$code, $j] = SocRegie::envoyer('/api/v1/rendus-svg/' . $rendu, null);
        $statut = (string) ($j['status'] ?? '');
        if ($code === 404 || $statut === 'erreur') {
            // Rendu perdu (régie redémarrée) ou manqué : un autre essai, au prochain pas.
            return ['erreur' => 'Rendu de la régie manqué : ' . ($j['error'] ?? 'rendu inconnu'), 'essais' => (int) ($a['essais'] ?? 0) + 1] + array_diff_key($a, ['rendu' => 1]);
        }
        if ($statut !== 'pret') { return $a; }
        $shop = socShop((string) (((array) ($post['shops'] ?? []))[0] ?? ''));
        $id = socAnimeVerserTfb($rendu, (string) ($post['title'] ?? ''), (string) ($shop['name'] ?? ''), (string) ($post['id'] ?? ''));
        return ['tfbId' => $id] + array_diff_key($a, ['erreur' => 1]);
    } catch (Throwable $e) {
        error_log('anime : post ' . ($post['id'] ?? '?') . ' — ' . $e->getMessage());
        return ['erreur' => mb_substr($e->getMessage(), 0, 300), 'essais' => (int) ($a['essais'] ?? 0) + 1] + array_diff_key($a, ['rendu' => 1]);
    }
}

/** Le MP4 d'un rendu de la régie versé dans la médiathèque de TF Buddy (compte admin) : son numéro. */
function socAnimeVerserTfb(string $rendu, string $titre, string $magasin, string $postId): int
{
    [$code, $mp4] = SocRegie::lire(SocRegie::base() . '/stories/' . $rendu . '.mp4');
    if ($code !== 200 || substr($mp4, 4, 4) !== 'ftyp') { throw new RuntimeException('la régie ne rend pas la vidéo (HTTP ' . $code . ')'); }
    if (strlen($mp4) > SOC_STORY_TFB_MAX) { throw new RuntimeException('la vidéo dépasse les 40 Mo de la médiathèque de TF Buddy'); }
    [$c2, $jpg] = SocRegie::lire(SocRegie::base() . '/stories/' . $rendu . '.jpg');
    $champs = [
        ['title', mb_substr('Post animé · ' . ($titre !== '' ? $titre : 'post') . ($magasin !== '' ? ' · ' . $magasin : ''), 0, 100)],
        ['description', mb_substr('Post animé rendu par la régie (post ' . $postId . ', rendu ' . $rendu . ').', 0, 300)],
        ['category', SOC_ANIME_TFB_CATEGORIE], ['profile', (string) json_encode(['category' => SOC_ANIME_TFB_CATEGORIE, 'usages' => ['social']])],
        ['video_width', '1080'], ['video_height', '1350'],
    ];
    $fichiers = ['file' => ['octets' => $mp4, 'type' => 'video/mp4', 'nom' => 'post-' . $rendu . '.mp4']];
    if ($c2 === 200 && str_starts_with($jpg, "\xFF\xD8") && strlen($jpg) <= 4 * 1024 * 1024) {
        $fichiers['poster'] = ['octets' => $jpg, 'type' => 'image/jpeg', 'nom' => 'post-' . $rendu . '.jpg'];
    }
    try {
        $j = Tfb::envoyer('/admin/media-library', $champs, $fichiers);
    } catch (TfbError $e) {
        throw new RuntimeException('la médiathèque de TF Buddy refuse la vidéo : ' . $e->getMessage());
    }
    $id = (int) ($j['data']['id'] ?? $j['id'] ?? 0);
    if ($id < 1) { throw new RuntimeException('la médiathèque de TF Buddy n’a pas rendu de numéro pour la vidéo'); }
    return $id;
}

/**
 * La vidéo d'un post animé pour Facebook (un lien signé de TF Buddy), préparée au besoin ; null : le post part en photo
 * (la raison est dans `anime.erreur`).
 */
function socAnimeVideo(array $post): ?string
{
    if (!is_array($post['anime'] ?? null)) { return null; }
    if ((int) ($post['anime']['tfbId'] ?? 0) < 1) { $post = socAnimePreparer((string) $post['id'], true) ?? $post; }
    $id = (int) ($post['anime']['tfbId'] ?? 0);
    if ($id < 1) { return null; }
    try {
        return socCmPubLienTfb($id, 'video');
    } catch (Throwable $e) {
        $post['anime']['erreur'] = 'Lien de la vidéo refusé par TF Buddy : ' . mb_substr($e->getMessage(), 0, 200);
        socItemPut('posts', $post);
        return null;
    }
}

/** Le cron (`cm`) : un pas pour chaque post animé qui part bientôt. Rend le nombre de posts touchés. */
function socAnimeCron(): array
{
    $limite = date('Y-m-d H:i', time() + SOC_ANIME_AVANCE_H * 3600);
    $n = 0; $pretes = 0;
    foreach (socItems('posts') as $p) {
        $a = $p['anime'] ?? null;
        if (!is_array($a) || (int) ($a['tfbId'] ?? 0) > 0 || (int) ($a['essais'] ?? 0) >= SOC_ANIME_ESSAIS) { continue; }
        if (!in_array((string) ($p['status'] ?? ''), ['Programmé', 'À valider'], true)) { continue; }
        if ((string) ($p['date'] ?? '') . ' ' . (string) ($p['time'] ?? '00:00') > $limite) { continue; }
        $x = socAnimePreparer((string) $p['id']);
        $n++;
        if ((int) ($x['anime']['tfbId'] ?? 0) > 0) { $pretes++; }
    }
    return ['touches' => $n, 'pretes' => $pretes];
}
