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

/**
 * Composer son animation (19/12/2026, Sam : « je dois pouvoir développer plus les possibilités d'animations » ; « Oui code
 * it ») : une animation se compose partie par partie — le texte, la photo, le prix, une ambiance par-dessus, la durée.
 * Une composition s'écrit `c:texte.photo.prix.ambiance.duree` (c:monte.recule.pop.neige.8) : la carte la garde telle quelle
 * dans `anime`, comme un modèle. Enregistrée sous un nom (« Mes animations », un réglage du réseau `animations_reseau`,
 * src/assistantsiege.php), elle devient `m-<8 hex>`, proposée au siège, aux magasins, à côté des modèles.
 */
const SOC_ANIME_COMPO = [
    'texte' => ['fixe' => 'Fixe', 'monte' => 'Monte', 'fondu' => 'En fondu', 'devoile' => 'Se dévoile', 'machine' => 'Machine à écrire'],
    'photo' => ['fixe' => 'Fixe', 'recule' => 'Recule', 'approche' => 'S’approche', 'flotte' => 'Flotte', 'glisse' => 'Glisse', 'tourne' => 'Tourne doucement'],
    'prix' => ['fixe' => 'Fixe', 'pop' => 'Apparaît', 'bat' => 'Bat', 'tampon' => 'Coup de tampon', 'retourne' => 'Se retourne'],
    'ambiance' => ['aucune' => 'Aucune', 'neige' => 'Neige', 'etoiles' => 'Étoiles dorées', 'confettis' => 'Confettis', 'coeurs' => 'Cœurs', 'reflet' => 'Reflet brillant'],
];
const SOC_ANIME_DUREES = [6, 8, 10];
/** Les animations enregistrées du réseau : au plus tant. */
const SOC_ANIME_RESEAU_MAX = 40;

/** Une composition relue (`{texte, photo, prix, ambiance, duree}`), sinon null. */
function socAnimeCompoNette(mixed $c): ?array
{
    if (!is_array($c)) { return null; }
    $out = [];
    foreach (SOC_ANIME_COMPO as $k => $choix) {
        $v = (string) ($c[$k] ?? '');
        if (!isset($choix[$v])) { return null; }
        $out[$k] = $v;
    }
    $d = (int) ($c['duree'] ?? 0);
    if (!in_array($d, SOC_ANIME_DUREES, true)) { return null; }
    return $out + ['duree' => $d];
}

/** Une composition écrite pour la carte : `c:texte.photo.prix.ambiance.duree`. */
function socAnimeCompoCode(array $c): string
{
    return 'c:' . $c['texte'] . '.' . $c['photo'] . '.' . $c['prix'] . '.' . $c['ambiance'] . '.' . $c['duree'];
}

/** Les animations enregistrées du réseau (`[{id, nom, compo, cree}]`). */
function socAnimeReseau(): array
{
    $l = socSetting('animations_reseau', []);
    return array_values(array_filter(is_array($l) ? $l : [], static fn ($x) => is_array($x) && preg_match('/^m-[a-f0-9]{8}$/', (string) ($x['id'] ?? ''))
        && socAnimeCompoNette($x['compo'] ?? null) !== null));
}

/** La composition d'une animation (`c:…` ou une enregistrée `m-…`) ; null pour un modèle (ou rien). */
function socAnimeCompoDe(string $v): ?array
{
    if (str_starts_with($v, 'c:')) {
        $p = explode('.', substr($v, 2));
        return count($p) === 5 ? socAnimeCompoNette(array_combine(['texte', 'photo', 'prix', 'ambiance', 'duree'], $p)) : null;
    }
    if (preg_match('/^m-[a-f0-9]{8}$/', $v)) {
        foreach (socAnimeReseau() as $x) { if ($x['id'] === $v) { return socAnimeCompoNette($x['compo']); } }
    }
    return null;
}

/** Un modèle d'animation reconnu (un des quatre, une composition, une enregistrée), sinon null (une photo). */
function socAnimeModele(mixed $v): ?string
{
    if (!is_string($v) || strlen($v) > 60) { return null; }
    return isset(SOC_ANIME_MODELES[$v]) || socAnimeCompoDe($v) !== null ? $v : null;
}

/** Les modèles, pour la carte : les quatre, puis les animations enregistrées du réseau (avec leur composition). */
function socAnimeOptions(): array
{
    return array_merge(array_map(static fn ($k, $m) => ['id' => $k, 'nom' => $m['nom']], array_keys(SOC_ANIME_MODELES), SOC_ANIME_MODELES),
        array_map(static fn ($x) => ['id' => $x['id'], 'nom' => (string) $x['nom'], 'compo' => socAnimeCompoNette($x['compo']), 'reseau' => true], socAnimeReseau()));
}

/** Ce que « Composer » propose : les choix de chaque partie, les durées. */
function socAnimeComposer(): array
{
    $l = static fn (array $c) => array_map(static fn ($k, $n) => ['id' => $k, 'nom' => $n], array_keys($c), $c);
    return ['texte' => $l(SOC_ANIME_COMPO['texte']), 'photo' => $l(SOC_ANIME_COMPO['photo']), 'prix' => $l(SOC_ANIME_COMPO['prix']),
        'ambiance' => $l(SOC_ANIME_COMPO['ambiance']), 'durees' => SOC_ANIME_DUREES];
}

/** La durée d'un modèle pour `$n` produits (le défilement : 2,7 s chacun ; une composition : la sienne). */
function socAnimeDuree(string $modele, int $n = 1): float
{
    if (($c = socAnimeCompoDe($modele)) !== null) { return (float) $c['duree']; }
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
    if (($c = socAnimeCompoDe($modele)) !== null) { return socAnimePolices() . socAnimeCssCompo($c); }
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

/** Le SVG du dessin avec son animation : le CSS posé dans le SVG, juste après sa balise ; l'ambiance, par-dessus tout. */
function socAnimeSvg(string $svg, string $modele, int $n = 1): string
{
    $i = strpos($svg, '<svg');
    $j = $i === false ? false : strpos($svg, '>', $i);
    if ($j === false) { throw new RuntimeException('dessin sans balise svg'); }
    $out = substr($svg, 0, $j + 1) . '<style><![CDATA[' . socAnimeCss($modele, $n) . ']]></style>' . substr($svg, $j + 1);
    $c = socAnimeCompoDe($modele);
    if ($c !== null && $c['ambiance'] !== 'aucune' && ($k = strrpos($out, '</svg>')) !== false) {
        $W = preg_match('/<svg[^>]*\swidth="(\d+)/', $svg, $m) ? (int) $m[1] : 1080;
        $H = preg_match('/<svg[^>]*\sheight="(\d+)/', $svg, $m) ? (int) $m[1] : 1350;
        $out = substr($out, 0, $k) . socAnimeAmbiance($c['ambiance'], (float) $c['duree'], $W, $H) . substr($out, $k);
    }
    return $out;
}

/**
 * Le CSS d'une composition : chaque partie son mouvement, sur toute la durée (ou une fraction entière, pour boucler sans
 * à-coup). Les temps sont ceux des modèles (le texte d'abord, le prix ensuite, le bandeau à la fin).
 */
function socAnimeCssCompo(array $c): string
{
    $D = (float) $c['duree'];
    $pc = static fn (float $s, float $sur = 0.0): string => rtrim(rtrim(number_format(max(0.0, min(100.0, $s / ($sur > 0 ? $sur : $D) * 100)), 2, '.', ''), '0'), '.') . '%';
    $doux = 'animation-timing-function:cubic-bezier(.2,.7,.2,1)';
    $rebond = 'animation-timing-function:cubic-bezier(.3,1.6,.5,1)';
    $anim = static fn (string $sel, string $nom, float $duree = 0.0, string $fin = 'linear'): string => $sel . '{animation:' . $nom . ' ' . ($duree > 0 ? $duree : $D) . 's ' . $fin . ' infinite both}';
    $css = '';
    // Le texte : l'accroche, le titre et sa ligne, puis le bandeau.
    $temps = ['accroche' => [0.3, 1.1], 'titre' => [0.7, 1.7], 'sous' => [0.9, 1.9], 'bandeau' => [2.3, 3.1]];
    foreach ($temps as $el => [$de, $a]) {
        $nom = 'vc-t-' . $el;
        $etapes = match ($c['texte']) {
            'monte' => '0%,' . $pc($de) . '{opacity:0;transform:translateY(40px);' . $doux . '}' . $pc($a) . ',100%{opacity:1;transform:none}',
            'fondu' => '0%,' . $pc($de) . '{opacity:0}' . $pc($a + 0.3) . ',100%{opacity:1}',
            'devoile' => '0%,' . $pc($de) . '{clip-path:inset(-30px 100% -30px -30px);' . $doux . '}' . $pc($a + 0.2) . ',100%{clip-path:inset(-30px -30px -30px -30px)}',
            'machine' => '0%,' . $pc($de) . '{clip-path:inset(-30px 100% -30px -30px);animation-timing-function:steps(16,end)}' . $pc($a + 0.6) . ',100%{clip-path:inset(-30px -30px -30px -30px)}',
            default => '',
        };
        if ($etapes !== '') { $css .= '@keyframes ' . $nom . '{' . $etapes . '}' . $anim('.va-' . $el, $nom); }
    }
    // La photo (ses produits aussi, sur une sélection).
    $photo = '.va-photo,.va-produit';
    $centre = $photo . '{transform-box:fill-box;transform-origin:center}';
    $css .= match ($c['photo']) {
        'recule' => $centre . '@keyframes vc-p{0%{transform:scale(1.25);' . $doux . '}' . $pc($D * 0.9) . ',100%{transform:scale(1)}}' . $anim($photo, 'vc-p'),
        'approche' => $centre . '@keyframes vc-p{0%{transform:scale(1);animation-timing-function:ease-in-out}' . $pc($D * 0.9) . ',100%{transform:scale(1.15)}}' . $anim($photo, 'vc-p'),
        'flotte' => '@keyframes vc-p{0%,100%{transform:translateY(0);animation-timing-function:ease-in-out}50%{transform:translateY(-16px);animation-timing-function:ease-in-out}}' . $anim($photo, 'vc-p', $D / 2),
        'glisse' => '@keyframes vc-p{0%,' . $pc(0.2) . '{opacity:0;transform:translateX(320px);' . $doux . '}' . $pc(1.3) . ',100%{opacity:1;transform:none}}' . $anim($photo, 'vc-p'),
        'tourne' => $centre . '@keyframes vc-p{0%,100%{transform:rotate(-3deg);animation-timing-function:ease-in-out}50%{transform:rotate(3deg);animation-timing-function:ease-in-out}}' . $anim($photo, 'vc-p'),
        default => '',
    };
    // Le prix (sa pastille tourne autour de son centre : `transform-origin` posé par le dessin).
    $css .= match ($c['prix']) {
        'pop' => '@keyframes vc-x{0%,' . $pc(1.8) . '{opacity:0;transform:scale(0);' . $rebond . '}' . $pc(2.4) . ',100%{opacity:1;transform:scale(1)}}' . $anim('.va-prix', 'vc-x'),
        'bat' => '@keyframes vc-x{0%,' . $pc(1.0) . '{opacity:0;transform:scale(0);' . $rebond . '}' . $pc(1.6) . '{opacity:1;transform:scale(1)}'
            . $pc(3.0) . '{transform:scale(1)}' . $pc(3.3) . '{transform:scale(1.12)}' . $pc(3.6) . '{transform:scale(1)}'
            . $pc(4.6) . '{transform:scale(1)}' . $pc(4.9) . '{transform:scale(1.12)}' . $pc(5.2) . ',100%{opacity:1;transform:scale(1)}}' . $anim('.va-prix', 'vc-x'),
        'tampon' => '@keyframes vc-x{0%,' . $pc(1.6) . '{opacity:0;transform:scale(2.4) rotate(-14deg);animation-timing-function:cubic-bezier(.6,0,.9,.4)}'
            . $pc(1.9) . '{opacity:1;transform:scale(.94) rotate(-7deg);' . $rebond . '}' . $pc(2.2) . ',100%{opacity:1;transform:scale(1) rotate(-7deg)}}' . $anim('.va-prix', 'vc-x'),
        'retourne' => '@keyframes vc-x{0%,' . $pc(1.4) . '{opacity:0;transform:scaleX(0)}' . $pc(1.7) . '{opacity:1;transform:scaleX(-1)}' . $pc(2.1) . '{transform:scaleX(.6)}'
            . $pc(2.4) . ',100%{opacity:1;transform:scaleX(1)}}' . $anim('.va-prix', 'vc-x'),
        default => '',
    };
    return $css;
}

/** Un nombre au hasard, mais toujours le même pour la même graine (le SVG rangé ne change pas d'un dessin à l'autre). */
function socAnimeHasard(int &$graine, float $de, float $a): float
{
    $graine = ($graine * 1103515245 + 12345) & 0x7FFFFFFF;
    return $de + ($graine / 0x7FFFFFFF) * ($a - $de);
}

/** L'ambiance, par-dessus le dessin : ses éléments et leur CSS (chacun boucle sur la durée ou une de ses fractions). */
function socAnimeAmbiance(string $quoi, float $D, int $W, int $H): string
{
    $g = crc32($quoi) & 0xFFFF;
    $n = static fn (float $x): string => rtrim(rtrim(number_format($x, 1, '.', ''), '0'), '.');
    $els = ''; $css = '';
    switch ($quoi) {
        case 'neige':
            // Des flocons qui tombent en se balançant ; un trait léger les montre aussi sur les fonds clairs.
            $P = $D / 2;
            $css .= '@keyframes vc-neige{0%{transform:translate(0,0)}50%{transform:translate(22px,' . $n(($H + 60) / 2) . 'px)}100%{transform:translate(0,' . ($H + 60) . 'px)}}';
            for ($k = 0; $k < 46; $k++) {
                $r = socAnimeHasard($g, 4, 11); $x = socAnimeHasard($g, 10, $W - 10); $retard = socAnimeHasard($g, 0, $P);
                $els .= '<circle cx="' . $n($x) . '" cy="-30" r="' . $n($r) . '" fill="#FFFFFF" fill-opacity=".95" stroke="#B8A58F" stroke-width="1.8"'
                    . ' style="animation:vc-neige ' . $n($P) . 's linear infinite;animation-delay:-' . $n($retard) . 's"/>';
            }
            break;
        case 'etoiles':
            // Des étoiles dorées qui scintillent, plutôt sur les bords.
            $css .= '@keyframes vc-etoile{0%,100%{opacity:0;transform:scale(.2)}50%{opacity:1;transform:scale(1)}}';
            for ($k = 0; $k < 22; $k++) {
                $bord = $k % 4;
                $x = $bord === 0 ? socAnimeHasard($g, 30, 170) : ($bord === 1 ? socAnimeHasard($g, $W - 170, $W - 30) : socAnimeHasard($g, 40, $W - 40));
                $y = $bord === 2 ? socAnimeHasard($g, 30, 170) : ($bord === 3 ? socAnimeHasard($g, $H - 260, $H - 120) : socAnimeHasard($g, 60, $H - 120));
                $t = socAnimeHasard($g, 10, 22); $retard = socAnimeHasard($g, 0, 2);
                $d = 'M0,-' . $n($t) . ' L' . $n($t * .22) . ',-' . $n($t * .22) . ' L' . $n($t) . ',0 L' . $n($t * .22) . ',' . $n($t * .22) . ' L0,' . $n($t)
                    . ' L-' . $n($t * .22) . ',' . $n($t * .22) . ' L-' . $n($t) . ',0 L-' . $n($t * .22) . ',-' . $n($t * .22) . ' Z';
                $els .= '<g transform="translate(' . $n($x) . ',' . $n($y) . ')"><path d="' . $d . '" fill="#C8A24A" style="transform-box:fill-box;transform-origin:center;'
                    . 'animation:vc-etoile 2s ease-in-out infinite;animation-delay:-' . $n($retard) . 's"/></g>';
            }
            break;
        case 'confettis':
            $P = $D / 2;
            $css .= '@keyframes vc-confetti{0%{transform:translate(0,0) rotate(0deg)}100%{transform:translate(-30px,' . ($H + 60) . 'px) rotate(720deg)}}';
            $couleurs = ['#8D1D2C', '#F2C49B', '#C8A24A', '#2B2B2B', '#E8D9C4'];
            for ($k = 0; $k < 40; $k++) {
                $x = socAnimeHasard($g, 10, $W - 10); $retard = socAnimeHasard($g, 0, $P); $w = socAnimeHasard($g, 10, 18);
                $els .= '<rect x="' . $n($x) . '" y="-30" width="' . $n($w) . '" height="' . $n($w * .45) . '" rx="2" fill="' . $couleurs[$k % count($couleurs)] . '"'
                    . ' style="transform-box:fill-box;transform-origin:center;animation:vc-confetti ' . $n($P) . 's linear infinite;animation-delay:-' . $n($retard) . 's"/>';
            }
            break;
        case 'coeurs':
            // Des cœurs qui montent du bas en se balançant.
            $css .= '@keyframes vc-coeur{0%{opacity:0;transform:translate(0,0)}10%{opacity:.85}50%{transform:translate(26px,-' . $n(($H + 120) / 2) . 'px)}'
                . '90%{opacity:.85}100%{opacity:0;transform:translate(0,-' . ($H + 120) . 'px)}}';
            for ($k = 0; $k < 16; $k++) {
                $x = socAnimeHasard($g, 30, $W - 60); $t = socAnimeHasard($g, 0.9, 1.8); $retard = socAnimeHasard($g, 0, $D);
                $els .= '<g transform="translate(' . $n($x) . ',' . ($H + 40) . ') scale(' . $n($t) . ')"><path d="M15,27 C5,19 0,13 0,8 C0,3 4,0 8,0 C11,0 13,2 15,5 C17,2 19,0 22,0 C26,0 30,3 30,8 C30,13 25,19 15,27 Z"'
                    . ' fill="#8D1D2C" style="animation:vc-coeur ' . $n($D) . 's ease-in-out infinite;animation-delay:-' . $n($retard) . 's"/></g>';
            }
            break;
        case 'reflet':
            // Un reflet de lumière passe sur le visuel, une fois par boucle.
            $css .= '@keyframes vc-reflet{0%,' . rtrim(rtrim(number_format(1.4 / $D * 100, 2, '.', ''), '0'), '.') . '%{transform:translateX(-' . ($W + 300) . 'px) skewX(-18deg)}'
                . rtrim(rtrim(number_format(2.6 / $D * 100, 2, '.', ''), '0'), '.') . '%,100%{transform:translateX(' . ($W + 300) . 'px) skewX(-18deg)}}';
            $els .= '<defs><linearGradient id="vc-reflet-g" x1="0" x2="1" y1="0" y2="0"><stop offset="0" stop-color="#fff" stop-opacity="0"/>'
                . '<stop offset=".5" stop-color="#fff" stop-opacity=".55"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient></defs>'
                . '<rect x="' . (int) ($W / 2 - 130) . '" y="-100" width="260" height="' . ($H + 200) . '" fill="url(#vc-reflet-g)"'
                . ' style="animation:vc-reflet ' . $n($D) . 's ease-in-out infinite both"/>';
            break;
        default:
            return '';
    }
    return '<g class="va-ambiance" pointer-events="none"><style><![CDATA[' . $css . ']]></style>' . $els . '</g>';
}

/** Le nombre de produits qui défilent dans un dessin (ses groupes `va-produit-N`). */
function socAnimeProduits(string $svg): int
{
    return max(1, preg_match_all('/class="va-produit va-produit-\d+"/', $svg));
}

/**
 * L'animation du dernier dessin (SocVaTrace) pour `$modele` : [le SVG animé, sa durée] ; null sans dessin.
 */
function socAnimeDuDessin(?string $modele): ?array
{
    $svg = SocVaTrace::$svg;
    if ($modele === null || $svg === null) { return null; }
    $n = socAnimeProduits($svg);
    return [socAnimeSvg($svg, $modele, $n), socAnimeDuree($modele, $n)];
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

/** L'animation d'un post telle que sfPostCreer la garde (seulement celle que le Social a rangée lui-même), sinon null. */
function socAnimeDuPost(mixed $a): ?array
{
    if (!is_array($a) || socAnimeModele($a['modele'] ?? null) === null) { return null; }
    $f = (string) ($a['fichier'] ?? '');
    if (!preg_match('#^uploads/anime/[a-f0-9]{32}\.svg$#', $f) || !is_file(socUploadsDir() . '/' . substr($f, strlen('uploads/')))) { return null; }
    $d = (float) ($a['duree'] ?? 0);
    return ['modele' => (string) $a['modele'], 'fichier' => $f, 'duree' => $d > 0 && $d <= 20 ? $d : socAnimeDuree((string) $a['modele']), 'essais' => 0];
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
            [$code, $j] = SocRegie::envoyer('/api/v1/rendus-svg', ['svg' => $svg, 'duree' => (float) $a['duree'], 'largeur' => 1080, 'hauteur' => 1350]);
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
