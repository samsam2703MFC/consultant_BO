<?php
// Maquette « carte du post : textes, position du texte, photo ou animation » (18/12/2026). Les visuels « après » sont
// dessinés avec les briques du VRAI moteur (visuel_affiche.php : socVaTexte, socVaTitre, socVaPastille, socVaBandeau,
// socVaPied, les fonds et le logo), sur trois vraies bûches du webshop (photos détourées au banc de editeur-unique).
// Chaque élément est un groupe <g id> : la page anime.html les anime pour les modèles d'animation.
// Rien n'est écrit ailleurs que dans <sortie>.
//   php banc/rendre.php marketing/app/api/social <sortie>
class HttpError extends Exception { public int $status; function __construct(int $c, string $m) { $this->status = $c; parent::__construct($m, $c); } }
function socMediaType(string $b): ?string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : null; }
function socNomDePage(string $nom): string { $n = trim((string) preg_replace("/^l['’]\s*atelier\s+by\b\s*[-–—·:]?\s*/iu", '', trim($nom))); return $n !== '' ? $n : trim($nom); }
$GLOBALS['reg'] = [];
function socSetting(string $k) { return $GLOBALS['reg'][$k] ?? null; }
function socSettingPut(string $k, $v, bool $s = false): void { $GLOBALS['reg'][$k] = $v; }
function socFill(string $t, array $s, ?array $p, string $L): string { return strtr($t, ['{ville}' => $s['name']]); }
[, $D, $out] = $argv;
@mkdir($out, 0777, true);
require $D . '/src/visuel.php';
if (!defined('SF_CM_TEXTE_SELECTION')) { define('SF_CM_TEXTE_SELECTION', ['fr' => '', 'nl' => '']); }
require_once $D . '/src/franchise.php';
require $D . '/src/visuel_affiche.php';

$BANC = dirname(__DIR__, 2) . '/editeur-unique/banc/';
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => ''];
$photo = static fn (string $k) => socVaImageDe(['detoure' => true, 'img' => socVisImagePrete((string) file_get_contents($BANC . $k . '-detouree.png'))])['produit'];
// Les textes du post, tels que la carte les montre (Halle, en néerlandais) ; le titre raccourci à la main dans la carte.
$buches = [
    'chocolat' => ['Kerststronk chocolade', '24,90 €'],
    'cheesecake' => ['Kerststronk cheesecake', '24,90 €'],
    'praline' => ['Kerststronk praliné', '24,90 €'],
];
$ACC = 'Vandaag in de etalage';
$BANDEAU = 'In de etalage · open 7u00-19u00';

/** Le bloc de texte (accroche + titre), sa place réservée de deux lignes : rend les éléments, à partir de $y. */
function blocTexte(string $acc, string $titre, float $y, array $p): string
{
    $o = [];
    $o[] = '<g id="accroche">' . socVaTexte('Playwrite DE VA Light', socVaTaille('script', $acc, 34, 24, 860) ?? 24, $p['accent'], $y + 48, $acc) . '</g>';
    $t = [];
    socVaTitre($t, $titre, $y + 68, $p['accent']);
    $o[] = '<g id="titre">' . implode('', $t) . '</g>';
    return implode('', $o);
}

/**
 * Le post : $pos = haut | gauche | bas. La photo garde toujours sa taille (636 px de haut, la place d'un titre sur deux
 * lignes réservée) ; seule sa hauteur sur la page suit la position du texte.
 */
function post(array $shop, array $prods, string $pos, string $fond, string $acc, string $bandeau): string
{
    [$W, $H] = SOC_VA_DIM;
    $p = SOC_VA_FONDS[$fond];
    $logo = socVaLogo($fond);
    $defs = []; $o = [];
    $o[] = '<g id="fond"><rect width="' . $W . '" height="' . $H . '" fill="' . $p['fond'] . '"/>'
        . '<rect x="30" y="30" width="1020" height="1290" rx="12" fill="none" stroke="' . $p['accent'] . '" stroke-width="2"/></g>';
    $tete = '';
    if ($logo) { $tete .= '<image x="375" y="76" width="330" height="56" preserveAspectRatio="xMidYMid meet" xlink:href="' . $logo['data'] . '"/>'; }
    $tete .= socVaTexte('Gotham Medium', 17, $p['accent'], 172, 'HALLE', 5.4) . '<rect x="512" y="198" width="56" height="2" fill="' . $p['accent'] . '"/>';
    $o[] = '<g id="tete">' . $tete . '</g>';
    $HP = 636.0;
    [$yPhoto, $yTexte] = match ($pos) {
        'haut' => [474.0, 214.0],
        'bas' => [222.0, 852.0],
        'gauche' => [474.0, 0.0],
    };
    // Les produits (un, ou plusieurs qui défilent : un groupe chacun, l'un après l'autre à la même place).
    foreach ($prods as $i => [$img, $titre, $prix]) {
        $g = '<g id="produit' . $i . '" class="produit">';
        $g .= '<g class="photo"><image x="80" y="' . $yPhoto . '" width="920" height="' . $HP . '" preserveAspectRatio="xMidYMid meet" xlink:href="' . $img['data'] . '"/></g>';
        if ($pos === 'gauche') {
            // Le texte à gauche, aligné sur le bord, au-dessus de la photo (même taille, même place qu'« En haut ») ;
            // la ville et le filet restent au centre, le prix en face du titre.
            $t = [socVaTexteA('Playwrite DE VA Light', 30, $p['accent'], 90, 262, $GLOBALS['ACC'])];
            $g .= '<g id="accroche">' . $t[0] . '</g>';
            $t = [];
            socVaTitreA($t, $titre, 90, 282, 620, 96, 80, $p['accent']);
            $g .= '<g id="titre">' . implode('', $t) . '</g>';
        } else {
            $g .= blocTexte($GLOBALS['ACC'], $titre, $yTexte, $p);
        }
        if ($prix !== '') {
            $cy = match ($pos) { 'bas' => $yPhoto + 96, 'gauche' => 360.0, default => $yPhoto + 100 };
            $g .= '<g id="prix" class="prix" style="transform-origin:870px ' . $cy . 'px">' . socVaPastille(870, $cy, $prix, $p) . '</g>';
        }
        $o[] = $g . '</g>';
    }
    if ($bandeau !== '') { $o[] = '<g id="bandeau">' . socVaBandeau($bandeau, 1130, $p) . '</g>'; }
    $o[] = '<g id="pied">' . socVaPied($shop, $p) . '</g>';
    return socVaFin($defs, $o);
}

$imgs = []; foreach ($buches as $k => $_) { $imgs[$k] = $photo($k); }
$un = [[$imgs['chocolat'], $buches['chocolat'][0], $buches['chocolat'][1]]];
$tous = []; foreach ($buches as $k => [$t, $px]) { $tous[] = [$imgs[$k], $t, $px]; }
$n = 0;
foreach (['haut', 'gauche', 'bas'] as $pos) {
    $svg = post($halle, $un, $pos, 'creme', $ACC, $BANDEAU);
    file_put_contents("$out/texte-$pos.svg", $svg);
    $i = socVisRendre($svg);
    file_put_contents("$out/texte-$pos.jpg", base64_decode(substr($i, strpos($i, ',') + 1)));
    $n++;
}
// Le défilement des produits : les trois bûches dans le même dessin (anime.html les fait passer l'une après l'autre).
file_put_contents("$out/defile-haut.svg", post($halle, $tous, 'haut', 'creme', $ACC, $BANDEAU));
echo "$n visuels + defile-haut.svg\n";
