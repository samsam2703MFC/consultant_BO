<?php
// Les visuels des posts de fin d'année 2026, dessinés avec les briques du moteur du Marketing (visuel_affiche.php).
//   php rendre.php <marketing/app/api/social> <plan.json> <sortie> [id du post] [fr|nl]   ->  <sortie>/{post}-{langue}.jpg
// Sam, 24/12/2026 : sans prix, sans nom de magasin (donc ni adresse ni téléphone), sans noir ; un ou deux produits par visuel.
class HttpError extends Exception { public int $status; function __construct(int $c, string $m) { $this->status = $c; parent::__construct($m, $c); } }
function socMediaType(string $b): ?string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : null; }
function socNomDePage(string $nom): string { return trim($nom); }
$GLOBALS['reg'] = [];
function socSetting(string $k) { return $GLOBALS['reg'][$k] ?? null; }
function socSettingPut(string $k, $v, bool $s = false): void { $GLOBALS['reg'][$k] = $v; }
// 1080 × 1260 : Facebook n'affiche pas plus haut (aperçu de la Page envoyé par Sam, 24/12/2026 : 45 px coupés en haut et en bas d'un 1080 × 1350).
const HAUT = 1260;
[, $D, $fPlan, $out] = $argv;
$seul = $argv[4] ?? ''; $seuleLangue = $argv[5] ?? '';
@mkdir($out, 0777, true);
require $D . '/src/visuel.php';
require $D . '/src/visuel_affiche.php';
$plan = json_decode((string) file_get_contents($fPlan), true, 512, JSON_THROW_ON_ERROR);
/** Le produit détouré (photos/{id}.png, detourer.py), recadré sur ce qui se voit. */
function produit(int $id): array
{
    static $c = [];
    return $c[$id] ??= socVaRogner(socVisImagePrete((string) file_get_contents(__DIR__ . "/photos/$id.png")));
}
/** Le logo : français (celui du moteur) ou néerlandais, « ZOET - ZOUT - ALTIJD MEE » sans « Halle » (logos/). */
function logo(string $L, string $fond): ?array
{
    if ($L !== 'nl') { return socVaLogo($fond); }
    return socVisImagePrete((string) file_get_contents(__DIR__ . '/logos/nl' . (SOC_VA_FONDS[$fond]['logoBlanc'] ? '-blanc' : '') . '.png'));
}
/** Un texte coupé en deux lignes de longueur voisine : pas de mot seul sur la seconde, pas de « & » en fin de ligne. */
function deuxLignes(string $police, float $taille, string $t): array
{
    $mots = explode(' ', $t); $mieux = [$t]; $large = INF;
    for ($i = 1; $i < count($mots); $i++) {
        if ($mots[$i - 1] === '&') { continue; }
        $l = [implode(' ', array_slice($mots, 0, $i)), implode(' ', array_slice($mots, $i))];
        $w = max(socVaLargeur($police, $taille, $l[0]), socVaLargeur($police, $taille, $l[1]));
        if ($w < $large) { $large = $w; $mieux = $l; }
    }
    return $mieux;
}
/** Le titre : une ligne si elle tient, sinon deux ; la place des deux lignes est toujours gardée. */
function titre(array &$o, string $t, float $y, string $couleur): void
{
    $t = mb_strtoupper($t); $taille = socVaTaille('display', $t, 104, 76, SOC_VA_LARGEUR);
    if ($taille !== null) { $o[] = socVaTexte('GC VANK', $taille, $couleur, $y + 6 + $taille * 0.95, $t); return; }
    foreach (deuxLignes('display', 80, $t) as $i => $l) { $o[] = socVaTexte('GC VANK', 80, $couleur, $y + 74 + $i * 84, $l); }
}
/** Une ligne d'information en capitales, lisible sur un téléphone. */
function ligne(string $t, float $x, float $y, string $couleur, string $ancre = 'start'): string
{
    return socVaTexteA('Gotham Medium', 26, $couleur, $x, $y, mb_strtoupper($t), $ancre, 1.6);
}
/** Un produit posé avec son ombre douce : dans une case (centré, `$ancre` « bas » pour le poser), ou à sa largeur ($h = 0). */
function pose(int $id, float $x, float $y, float $w, float $h = 0, string $ancre = 'centre'): string
{
    $im = produit($id); $r = $im['h'] / $im['w'];
    if ($h > 0) {
        $l = min($w, $h / $r); $x += ($w - $l) / 2; $y += ($h - $l * $r) * ($ancre === 'bas' ? 1 : 0.5); $w = $l;
    }
    return '<image filter="url(#ombre)" x="' . socVisN($x) . '" y="' . socVisN($y) . '" width="' . socVisN($w) . '" height="' . socVisN($w * $r) . '" xlink:href="' . $im['data'] . '"/>';
}
const OMBRE = '<filter id="ombre" x="-20%" y="-20%" width="140%" height="150%"><feGaussianBlur in="SourceAlpha" stdDeviation="13"/><feOffset dy="14" result="b"/>'
    . '<feFlood flood-color="#5A3214" flood-opacity="0.38"/><feComposite in2="b" operator="in" result="o"/><feMerge><feMergeNode in="o"/><feMergeNode in="SourceGraphic"/></feMerge></filter>';
// Des produits et leur nom dessous : [gauche, sol, largeur, centre du nom] (Sam, 24/12/2026 : « 3 pains avec le nom du pain », « un à côté de l'autre »).
const PLACES = [
    'na-5-pains' => [[62, 668, 468, 296], [552, 668, 462, 783], [286, 1008, 508, 540]],
    'na-6-viennoiseries' => [[64, 880, 412, 270], [496, 880, 520, 756]],
];
/** Les trois gâteaux, chacun sur la couleur de son propre post (Sam, 24/12/2026 : trois couleurs différentes). */
function bandes(array $o, array $produits, array $v, ?array $logo): string
{
    $C = SOC_VA_FONDS; $p = $C['abricot'];
    $o[] = '<rect width="1080" height="1260" fill="' . $p['fond'] . '"/>';
    $o[] = socVaLogoA($logo, 365, 50, 350, 60);
    $o[] = '<rect x="512" y="132" width="56" height="2" fill="' . $p['accent'] . '"/>';
    socVaAccroche($o, $v['accroche'], $p, 194);
    titre($o, $v['titre'], 210, $p['accent']);
    $photos = [];
    foreach (['creme', 'ruby', 'abricot'] as $i => $f) {
        $y = 344 + $i * 278; $gauche = $i % 2 === 0; $w = 400;
        $o[] = '<rect y="' . $y . '" width="1080" height="278" fill="' . $C[$f]['fond'] . '"/>';
        $im = produit((int) $produits[$i]); $w = min($w, 298 * $im['w'] / $im['h']); $h = $w * $im['h'] / $im['w'];
        $photos[] = pose((int) $produits[$i], ($gauche ? 264 : 816) - $w / 2, $y + 139 - $h / 2 - 6, $w);
        $nom = mb_strtoupper($v['noms'][$i]); $x = $gauche ? 772 : 308;
        $l = socVaLargeur('display', 74, $nom) <= 480 ? [$nom] : deuxLignes('display', 74, $nom);
        $t = 74; while ($t > 44 && max(array_map(static fn ($q) => socVaLargeur('display', $t, $q), $l)) > 500) { $t -= 2; }
        foreach ($l as $k => $q) { $o[] = socVaTexte('GC VANK', $t, $C[$f]['accent'], $y + 139 + $t * 0.36 + ($k - (count($l) - 1) / 2) * $t * 1.2, $q, 0, $x); }
    }
    $o[] = '<rect y="1178" width="1080" height="82" fill="' . $C['ruby']['fond'] . '"/>';
    $o = array_merge($o, $photos);
    $o[] = ligne($v['bandeau'], 540, 1228, $C['ruby']['accent'], 'middle');
    return fin($o);
}
const PHOTO = [90.0, 420.0, 900.0, 654.0];   // la place du produit : la même que le titre tienne sur une ou deux lignes

/** Le SVG fini, à la hauteur de ces posts. */
function fin(array $o): string
{
    return str_replace([' height="1350" viewBox', '0 0 1080 1350'], [' height="' . HAUT . '" viewBox', '0 0 1080 ' . HAUT], socVaFin([OMBRE], $o));
}
/** Un visuel : `$v` = accroche, titre, bandeau. */
function visuel(string $id, string $mise, array $produits, array $v, ?array $logo, array $p): string
{
    if ($mise === 'bandes') { return bandes([], $produits, $v, $logo); }
    $o = []; $g = (int) $produits[0]; [$x, $y, $w, $h] = PHOTO;
    $plat = '<rect width="1080" height="1260" fill="' . $p['fond'] . '"/>';
    $court = static fn (float $yy, string $c): string => '<rect x="512" y="' . $yy . '" width="56" height="2" fill="' . $c . '"/>';
    $tete = static function (bool $cadre = true) use (&$o, $v, $logo, $p, $plat, $court): void {
        $o[] = $plat;
        if ($cadre) { $o[] = '<rect x="30" y="30" width="1020" height="1200" rx="12" fill="none" stroke="' . $p['accent'] . '" stroke-width="2"/>'; }
        $o[] = socVaLogoA($logo, 365, 66, 350, 60);
        $o[] = $court(150, $p['accent']);
        socVaAccroche($o, $v['accroche'], $p, 218);
    };
    if ($mise === 'plein') {
        // Le produit en très grand, le texte en bas à gauche.
        $o = [$plat, socVaLogoA($logo, 78, 58, 320, 55, 'xMinYMid meet'), pose($g, 92, 122, 960, 768)];
        if (($t = socVaTaille('script', $v['accroche'], 34, 22, 900)) !== null) { $o[] = socVaTexteA('Playwrite DE VA Light', $t, $p['accent'], 78, 962, $v['accroche']); }
        socVaTitreA($o, $v['titre'], 76, 990, 924, 132, 76, $p['accent']);
        $o[] = '<rect x="78" y="1146" width="924" height="2" fill="' . $p['accent'] . '"/>';
        $o[] = ligne($v['bandeau'], 78, 1194, $p['encre']);
    } elseif ($mise === 'horizon') {
        // La galette se lève au bas du visuel, comme un soleil de nouvel an.
        $tete(false);
        $o[] = socVaTexte('GC VANK', socVaTaille('display', mb_strtoupper($v['titre']), 150, 90, 900) ?? 90, $p['accent'], 330, mb_strtoupper($v['titre']));
        foreach (deuxLignes('script', 40, $v['bandeau']) as $i => $t) { $o[] = socVaTexte('Playwrite DE VA Light', 40, $p['accent'], 420 + $i * 62, $t); }
        $o[] = pose($g, -76, 546, 1232);
    } elseif ($mise === 'geant') {
        // La galette plus grande que le visuel, le texte en haut à gauche.
        $o = [$plat, pose($g, 210, 440, 1080), socVaLogoA($logo, 80, 66, 350, 60, 'xMinYMid meet')];
        if (($t = socVaTaille('script', $v['accroche'], 34, 22, 860)) !== null) { $o[] = socVaTexteA('Playwrite DE VA Light', $t, $p['accent'], 80, 214, $v['accroche']); }
        socVaTitreA($o, $v['titre'], 78, 234, 924, 140, 90, $p['accent']);
        $o[] = ligne($v['bandeau'], 80, 418, $p['encre']);
    } elseif ($mise === 'table') {
        // Le titre en très grand sur deux lignes, la galette entière posée sur une table claire.
        $o = [$plat, '<ellipse cx="540" cy="1300" rx="900" ry="470" fill="' . SOC_VA_FONDS['creme']['fond'] . '"/>', socVaLogoA($logo, 365, 52, 350, 60), $court(134, $p['accent'])];
        socVaAccroche($o, $v['accroche'], $p, 198);
        $l = deuxLignes('display', 150, mb_strtoupper($v['titre']));
        $t = 150; while ($t > 70 && max(array_map(static fn ($q) => socVaLargeur('display', $t, $q), $l)) > 900) { $t -= 2; }
        foreach ($l as $i => $q) { $o[] = socVaTexte('GC VANK', $t, $p['accent'], 234 + $t * 0.74 + $i * $t * 1.04, $q); }
        $o[] = pose($g, 90, 514, 900, 640);
        $o[] = ligne($v['bandeau'], 540, 1210, SOC_VA_FONDS['creme']['accent'], 'middle');
    } elseif ($mise === 'etiquette') {
        // Le produit, et dessous son étiquette de vitrine.
        $tete(false);
        $o[] = pose($g, 90, 256, 900, 672);
        $o[] = '<rect x="80" y="956" width="920" height="164" rx="14" fill="' . $p['bandeau'] . '"/><rect x="94" y="970" width="892" height="136" rx="8" fill="none" stroke="' . $p['bandeauTexte'] . '" stroke-opacity=".45" stroke-width="2"/>';
        $t = socVaTaille('display', mb_strtoupper($v['titre']), 100, 60, 820) ?? 60.0;
        $o[] = socVaTexte('GC VANK', $t, $p['bandeauTexte'], 1043 + $t * 0.36, mb_strtoupper($v['titre']));
        $o[] = ligne($v['bandeau'], 540, 1186, $p['accent'], 'middle');
    } else {
        // Le produit (ou deux, trois, leur nom dessous) sous le titre, le bandeau en bas.
        $tete($mise !== 'deux-tons');
        if ($mise === 'deux-tons') { array_splice($o, 1, 0, ['<rect y="740" width="1080" height="520" fill="' . $p['bandeau'] . '"/>']); }
        titre($o, $v['titre'], 236, $p['accent']);
        if (isset(PLACES[$id])) {
            foreach (PLACES[$id] as $i => [$px, $sol, $pw, $cx]) {
                $im = produit((int) $produits[$i]);
                $o[] = pose((int) $produits[$i], $px, $sol - $pw * $im['h'] / $im['w'], $pw);
                $o[] = socVaTexte('GC VANK', 46, $p['accent'], $sol + 62, mb_strtoupper($v['noms'][$i]), 0, $cx);
            }
        }
        else { $o[] = pose($g, $x, $y, $w, $h); }
        $o[] = socVaBandeau($v['bandeau'], 1104, $mise === 'deux-tons' ? ['bandeau' => $p['accent'], 'bandeauTexte' => $p['fond']] + $p : $p);
    }
    return fin($o);
}
$n = 0;
foreach ($plan['posts'] as $p) {
    if ($seul !== '' && $p['id'] !== $seul) { continue; }
    foreach (['fr', 'nl'] as $L) {
        if ($seuleLangue !== '' && $L !== $seuleLangue) { continue; }
        // « Évite le noir » (Sam, 24/12/2026) : l'encre noire du fond Crème devient le brun de la marque.
        $svg = str_replace('#232220', '#6B4420', visuel($p['id'], $p['mise'], $p['produits'], $p['visuel'][$L], logo($L, $p['fond']), SOC_VA_FONDS[$p['fond']]));
        // L'écriture manuscrite avale ses espaces : un peu d'air devant chaque mot.
        $svg = preg_replace_callback('#(<text[^>]*Playwrite[^>]*>)([^<]*)(</text>)#u', static fn ($m) => $m[1] . preg_replace('/ (\S+)/u', ' <tspan dx="7">$1</tspan>', $m[2]) . $m[3], $svg);
        $img = socVisRendre($svg);
        file_put_contents("$out/{$p['id']}-$L.jpg", base64_decode(substr($img, strpos($img, ',') + 1)));
        $n++;
    }
}
echo "$n visuels\n";
