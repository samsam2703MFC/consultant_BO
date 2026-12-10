<?php
// Maquette « six mises en page » des posts prêts (10/12/2026, Sam : « le style est correct, par contre de cette qualité
// je devrais avoir 5-6 sortes de templates et de vues »). Dessine, avec le moteur du Marketing (polices, détourage,
// pastille, bandeau, pied, rendu rsvg de visuel_affiche.php), six mises en page sur de vraies photos du webshop de Halle
// (img/*.png, lues par GET sur TF Buddy). La n° 1 est le dessin d'aujourd'hui (socVaPost) ; les cinq autres sont des
// PROPOSITIONS, écrites ici seulement : rien n'est codé dans le Marketing. Rien n'est écrit ailleurs que dans <sortie>.
//   php banc/rendre.php <API Social> <sortie> [--vignettes]   (la maquette : img/rendus, en vignettes)
class HttpError extends Exception { public int $status; function __construct(int $c, string $m) { $this->status = $c; parent::__construct($m, $c); } }
function socMediaType(string $b): ?string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : null; }
function socNomDePage(string $nom): string { $n = trim((string) preg_replace("/^l['’]\s*atelier\s+by\b\s*[-–—·:]?\s*/iu", '', trim($nom))); return $n !== '' ? $n : trim($nom); }
$GLOBALS['reg'] = [];
function socSetting(string $k) { return $GLOBALS['reg'][$k] ?? null; }
function socSettingPut(string $k, $v, bool $s = false): void { $GLOBALS['reg'][$k] = $v; }
function socFill(string $t, array $s, ?array $p, string $L): string { return strtr($t, ['{ville}' => $s['name']]); }
[, $D, $out] = $argv;
require $D . '/src/visuel.php';
require_once $D . '/src/franchise.php';
require $D . '/src/visuel_affiche.php';
$tpls = []; foreach (sfModelesDefaut() as $t) { $tpls[$t['id']] = $t; }
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '', 'hours' => 'de 7 h à 18 h', 'hoursNl' => 'van 7 u tot 18 u'];
$IMG = __DIR__ . '/../img/';

/** La photo du webshop détourée puis recadrée sur ce qui n'est pas transparent (le produit remplit sa boîte). */
function detoure(string $f): array
{
    $img = socVisImagePrete((string) file_get_contents($f));
    $d = socVaDetourer($img) ?? $img;
    $gd = imagecreatefromstring(base64_decode(substr($d['data'], strpos($d['data'], ',') + 1)));
    $w = imagesx($gd); $h = imagesy($gd); $x0 = $w; $y0 = $h; $x1 = 0; $y1 = 0;
    for ($y = 0; $y < $h; $y += 2) { for ($x = 0; $x < $w; $x += 2) {
        if (((imagecolorat($gd, $x, $y) >> 24) & 0x7F) < 100) { $x0 = min($x0, $x); $y0 = min($y0, $y); $x1 = max($x1, $x); $y1 = max($y1, $y); }
    } }
    $c = imagecrop($gd, ['x' => $x0, 'y' => $y0, 'width' => $x1 - $x0 + 1, 'height' => $y1 - $y0 + 1]);
    imagesavealpha($c, true); ob_start(); imagepng($c); $b = (string) ob_get_clean();
    return socVisImagePrete($b);
}

/** Un texte aligné à gauche ou à droite (le moteur n'a que le centré). */
function txt(string $fam, float $t, string $c, float $x, float $y, string $s, string $ancre = 'start', float $esp = 0): string
{
    return '<text x="' . socVisN($x) . '" y="' . socVisN($y) . '" text-anchor="' . $ancre . '" font-family="' . socVisEsc($fam) . '" font-size="' . socVisN($t) . '"'
        . ($esp != 0 ? ' letter-spacing="' . socVisN($esp) . '"' : '') . ' fill="' . $c . '">' . socVisEsc($s) . '</text>';
}
function img(array $i, float $x, float $y, float $w, float $h, string $ar = 'xMidYMid meet'): string
{
    return '<image x="' . socVisN($x) . '" y="' . socVisN($y) . '" width="' . socVisN($w) . '" height="' . socVisN($h) . '" preserveAspectRatio="' . $ar . '" xlink:href="' . $i['data'] . '"/>';
}
/** Le titre en Vank, aligné à gauche, sur une ou deux lignes dans $larg ; rend [svg, y du bas]. */
function titreG(string $s, float $x, float $y, float $larg, float $max, float $min, string $c, string $ancre = 'start'): array
{
    $s = mb_strtoupper($s);
    $t = socVaTaille('display', $s, $max, $min, $larg);
    if ($t !== null) { return [txt('GC VANK', $t, $c, $x, $y + $t * 0.95, $s, $ancre), $y + $t * 1.1]; }
    $lignes = socVisLignes('display', $min, $s, $larg, 2); $o = '';
    foreach ($lignes as $i => $l) { $o .= txt('GC VANK', $min, $c, $x, $y + $min * 0.95 + $i * $min * 1.06, $l, $ancre); }
    return [$o, $y + $min * 0.95 + (count($lignes) - 1) * $min * 1.06 + $min * 0.15];
}
function svg(array $defs, array $o): string
{
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="1080" height="1350" viewBox="0 0 1080 1350">'
        . ($defs ? '<defs>' . implode('', $defs) . '</defs>' : '') . implode('', $o) . '</svg>';
}
function pied(array $shop, array $p, float $x = 540, string $ancre = 'middle', ?string $c = null): string
{
    return txt('Gotham Light', 19, $c ?? $p['pied'], $x, 1282, str_replace(',', ' ·', (string) $shop['address']), $ancre, 1);
}
function ecrire(string $f, string $svg): void { $i = socVisRendre($svg); file_put_contents($f, base64_decode(substr($i, strpos($i, ',') + 1))); }
/** Les rendus de la maquette, en vignettes de 540 × 675 (le visuel réel fait 1080 × 1350). */
function vignettes(string $out): void
{
    foreach (glob("$out/*.jpg") as $f) { $g = imagecreatefromjpeg($f); $v = imagescale($g, 540, 675, IMG_BICUBIC); imagejpeg($v, $f, 86); }
}

/* 2 · Plein cadre : le produit en très grand, le titre à gauche en bas, le logo en haut à gauche. */
function gPleinCadre(array $shop, array $P, string $f): string
{
    $p = SOC_VA_FONDS[$f]; $o = []; $logo = socVaLogo($f);
    $o[] = '<rect width="1080" height="1350" fill="' . $p['fond'] . '"/>';
    if ($logo) { $o[] = img($logo, 70, 66, 250, 44, 'xMinYMid meet'); }
    $o[] = txt('Gotham Medium', 16, $p['accent'], 1010, 96, 'HALLE', 'end', 5.4);
    $o[] = img($P['img'], 30, 140, 1020, 800);
    $o[] = socVaPastille(905, 830, $P['pastille'], $p);
    $o[] = txt('Playwrite DE VA Light', 32, $p['accent'], 78, 1010, $P['accroche']);
    [$t] = titreG($P['titre'], 76, 1030, 920, 132, 84, $p['accent']);
    $o[] = $t;
    $o[] = '<rect x="78" y="1196" width="924" height="2" fill="' . $p['accent'] . '"/>';
    $o[] = txt('Gotham Medium', 18, $p['encre'], 78, 1240, mb_strtoupper($P['ligne']), 'start', 1.6);
    $o[] = pied($shop, $p, 78, 'start');
    return svg([], $o);
}

/* 3 · Le prix : le prix en géant à gauche, le produit qui déborde en bas à droite. */
function gPrix(array $shop, array $P, string $f): string
{
    $p = SOC_VA_FONDS[$f]; $o = []; $logo = socVaLogo($f);
    $o[] = '<rect width="1080" height="1350" fill="' . $p['fond'] . '"/>';
    $o[] = '<rect x="30" y="30" width="1020" height="1290" rx="12" fill="none" stroke="' . $p['accent'] . '" stroke-width="2"/>';
    if ($logo) { $o[] = img($logo, 90, 80, 250, 44, 'xMinYMid meet'); }
    $o[] = txt('Gotham Medium', 16, $p['accent'], 990, 110, 'HALLE', 'end', 5.4);
    $o[] = txt('Playwrite DE VA Light', 34, $p['accent'], 90, 250, $P['accroche']);
    [$t, $y] = titreG($P['titre'], 90, 280, 760, 96, 74, $p['encre']);
    $o[] = $t;
    if (!empty($P['avant'])) {
        $o[] = txt('Gotham Light', 34, $p['encre'], 96, $y + 64, $P['avant']);
        $w = socVaLargeur('sans', 34, $P['avant']);
        $o[] = '<rect x="94" y="' . socVisN($y + 52) . '" width="' . socVisN($w + 6) . '" height="2.5" fill="' . $p['accent'] . '"/>';
        $y += 60;
    }
    $prix = $P['prix'];
    $tp = socVaTaille('display', $prix, 290, 160, 700) ?? 160;
    $o[] = txt('GC VANK', $tp, $p['accent'], 82, $y + $tp * 0.92, $prix);
    $o[] = img($P['img'], 300, 690, 720, 560, 'xMaxYMax meet');
    $o[] = txt('Gotham Medium', 18, $p['encre'], 90, 1228, mb_strtoupper($P['ligne']), 'start', 1.6);
    $o[] = pied($shop, $p, 90, 'start');
    return svg([], $o);
}

/* 4 · Deux tons : le haut au fond choisi, le bas à sa couleur d'accompagnement, le produit à cheval. */
function gDeuxTons(array $shop, array $P, string $f): string
{
    $p = SOC_VA_FONDS[$f]; $o = []; $logo = socVaLogo($f);
    $bas = $p['bandeau']; $basTexte = $p['bandeauTexte'];
    $o[] = '<rect width="1080" height="1350" fill="' . $p['fond'] . '"/>';
    $o[] = '<rect y="800" width="1080" height="550" fill="' . $bas . '"/>';
    if ($logo) { $o[] = img($logo, 375, 70, 330, 56); }
    $o[] = socVaTexte('Gotham Medium', 16, $p['accent'], 166, 'HALLE', 5.4);
    $o[] = socVaTexte('Playwrite DE VA Light', 34, $p['accent'], 250, $P['accroche']);
    $t = []; socVaTitre($t, $P['titre'], 272, $p['accent']); $o[] = implode('', $t);
    $o[] = img($P['img'], 150, 430, 780, 650);
    $o[] = socVaTexte('GC VANK', 118, $basTexte, 1206, $P['prix']);
    if (!empty($P['avant'])) { $o[] = socVaTexte('Gotham Light', 26, $basTexte, 1110, $P['avantPhrase']); }
    $o[] = socVaTexte('Gotham Light', 19, $basTexte, 1282, str_replace(',', ' ·', $shop['address']) . '  |  ' . $P['heures'], 1);
    return svg([], $o);
}

/* 5 · La gamme : trois produits de la gamme, comme une carte. */
function gGamme(array $shop, array $L, string $f): string
{
    $p = SOC_VA_FONDS[$f]; $o = []; $logo = socVaLogo($f);
    $o[] = '<rect width="1080" height="1350" fill="' . $p['fond'] . '"/>';
    $o[] = '<rect x="30" y="30" width="1020" height="1290" rx="12" fill="none" stroke="' . $p['accent'] . '" stroke-width="2"/>';
    if ($logo) { $o[] = img($logo, 375, 70, 330, 56); }
    $o[] = socVaTexte('Gotham Medium', 16, $p['accent'], 166, 'HALLE', 5.4);
    $o[] = '<rect x="512" y="192" width="56" height="2" fill="' . $p['accent'] . '"/>';
    $o[] = socVaTexte('Playwrite DE VA Light', 34, $p['accent'], 262, $L['accroche']);
    $t = []; socVaTitre($t, $L['titre'], 282, $p['accent']); $o[] = implode('', $t);
    $y = 420; $h = 230;
    foreach ($L['produits'] as $i => $P) {
        if ($i > 0) { $o[] = '<rect x="110" y="' . ($y - 8) . '" width="860" height="1" fill="' . $p['accent'] . '" opacity=".35"/>'; }
        $o[] = img($P['img'], 100, $y + 10, 390, $h - 30);
        [$tt, $yb] = titreG($P['nom'], 540, $y + 50, 430, 56, 44, $p['accent']);
        $o[] = $tt;
        $o[] = txt('Gotham Medium', 38, $p['encre'], 540, $yb + 46, $P['prix']);
        $y += $h + 16;
    }
    $o[] = socVaBandeau($L['bandeau'], 1150, $p);
    $o[] = socVaPied($shop, $p);
    return svg([], $o);
}

/* 6 · L'arche : le produit dans une vitrine en arche, le titre dessous. */
function gArche(array $shop, array $P, string $f): string
{
    $p = SOC_VA_FONDS[$f]; $o = []; $logo = socVaLogo($f);
    $o[] = '<rect width="1080" height="1350" fill="' . $p['fond'] . '"/>';
    if ($logo) { $o[] = img($logo, 375, 66, 330, 56); }
    $o[] = socVaTexte('Gotham Medium', 16, $p['accent'], 162, 'HALLE', 5.4);
    $o[] = socVaTexte('Playwrite DE VA Light', 34, $p['accent'], 246, $P['accroche']);
    $o[] = '<path d="M180 1090 V660 A360 360 0 0 1 900 660 V1090 Z" fill="' . $p['bandeau'] . '"/>';
    $o[] = '<path d="M150 1110 V660 A390 390 0 0 1 930 660 V1110" fill="none" stroke="' . $p['accent'] . '" stroke-width="2"/>';
    $o[] = img($P['img'], 200, 430, 680, 640, 'xMidYMax meet');
    $o[] = socVaPastille(880, 420, $P['pastille'], $p);
    $o[] = '<rect x="120" y="1108" width="840" height="2" fill="' . $p['accent'] . '"/>';
    $t = []; socVaTitre($t, $P['titre'], 1124, $p['accent']); $o[] = implode('', $t);
    $o[] = socVaPied($shop, $p);
    return svg([], $o);
}

/* Les produits (photos du webshop de Halle, prix lus au webshop le 10/12/2026). */
$ph = [];
foreach (['buche-choco', 'buche-fdb', 'galette', 'cougnou', 'stnicolas', 'croissant-amandes'] as $n) { $ph[$n] = detoure("$IMG$n.png"); }
$heures = 'Ouvert de 7 h à 18 h';
$P = [
    'buche-choco' => ['titre' => 'Bûche chocolat', 'prix' => '19,90 €', 'pastille' => '19,90 €', 'accroche' => 'Aujourd’hui en vitrine', 'ligne' => 'En vitrine · ' . $heures],
    'galette' => ['titre' => 'Galette frangipane', 'prix' => '16,40 €', 'avant' => '20,50 €', 'avantPhrase' => '-20 % · au lieu de 20,50 € · du 14 au 20 décembre', 'pastille' => '-20 %', 'accroche' => 'Promotion', 'ligne' => 'Du lundi 14 au dimanche 20 décembre'],
    'cougnou' => ['titre' => 'Cougnou', 'prix' => '2,90 €', 'pastille' => '2+1', 'accroche' => 'Offre spéciale', 'ligne' => '2+1 · du 14 au 20 décembre'],
    'buche-fdb' => ['titre' => 'Bûche fruits des bois', 'prix' => '15,92 €', 'avant' => '19,90 €', 'pastille' => '-20 %', 'accroche' => 'Promotion', 'ligne' => 'Du lundi 14 au dimanche 20 décembre'],
    'stnicolas' => ['titre' => 'Saint Nicolas lait', 'prix' => '7,90 €', 'pastille' => '7,90 €', 'accroche' => 'Pour le 6 décembre', 'ligne' => 'En vitrine · ' . $heures],
    'croissant-amandes' => ['titre' => 'Croissant amandes', 'prix' => '2,50 €', 'pastille' => '2,50 €', 'accroche' => 'Aujourd’hui en vitrine', 'ligne' => 'En vitrine · ' . $heures],
];
foreach ($P as $k => &$v) { $v['img'] = $ph[$k]; $v['heures'] = $heures; } unset($v);
$gamme = ['titre' => 'Bûches et galettes', 'accroche' => 'Les fêtes à Halle', 'bandeau' => 'Sur commande au webshop · ' . $heures, 'produits' => [
    ['nom' => 'Bûche chocolat', 'prix' => '19,90 €', 'img' => $ph['buche-choco']],
    ['nom' => 'Bûche fruits des bois', 'prix' => '19,90 €', 'img' => $ph['buche-fdb']],
    ['nom' => 'Galette frangipane', 'prix' => '20,50 €', 'img' => $ph['galette']],
]];

/* 1 · Vitrine : le dessin d'aujourd'hui, le vrai socVaPost. */
$prodTfb = ['name' => 'Bûche chocolat', 'price' => '19,90'];
foreach (['creme', 'ruby', 'abricot', 'noir'] as $f) {
    $i = socVaPost($halle, $tpls['fp-produit'], $prodTfb, [], 'fr', ['img' => socVisImagePrete((string) file_get_contents($IMG . 'buche-choco.png'))], $f);
    file_put_contents("$out/1-vitrine-$f.jpg", base64_decode(substr($i, strpos($i, ',') + 1)));
}
foreach (['creme', 'ruby', 'abricot', 'noir'] as $f) {
    ecrire("$out/2-plein-cadre-$f.jpg", gPleinCadre($halle, $P['croissant-amandes'], $f));
    ecrire("$out/3-prix-$f.jpg", gPrix($halle, $P['buche-fdb'], $f));
    ecrire("$out/4-deux-tons-$f.jpg", gDeuxTons($halle, $P['stnicolas'], $f));
    ecrire("$out/5-gamme-$f.jpg", gGamme($halle, $gamme, $f));
    ecrire("$out/6-arche-$f.jpg", gArche($halle, $P['cougnou'], $f));
}
if (in_array('--vignettes', $argv, true)) { vignettes($out); }
echo count(glob("$out/*.jpg")), " visuels\n";
