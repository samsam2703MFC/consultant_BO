<?php
// Banc de la maquette « Plus de variations » : le dessin 4:5 des posts de l'agent (src/visuel_affiche.php), en quatre
// fonds. Prototype : les couleurs sont échangées dans le SVG rendu (rôle par rôle), le logo clair sur un fond foncé, la
// façade teintée par un filtre. Rien n'est codé dans le Marketing.
//   php banc/rendre_variantes.php <API Social> <sortie> <photo.jpg> <facade.webp>
class HttpError extends Exception { public int $status; function __construct(int $c, string $m) { $this->status = $c; parent::__construct($m, $c); } }
function socMediaType(string $b): ?string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : null; }
function socNomDePage(string $nom): string { $n = trim((string) preg_replace("/^l['’]\s*atelier\s+by\b\s*[-–—·:]?\s*/iu", '', trim($nom))); return $n !== '' ? $n : trim($nom); }
$GLOBALS['reg'] = [];
function socSetting(string $k) { return $GLOBALS['reg'][$k] ?? null; }
function socSettingPut(string $k, $v, bool $s = false): void { $GLOBALS['reg'][$k] = $v; }
function socFill(string $t, array $s, ?array $p, string $L): string { return strtr($t, ['{ville}' => $s['name']]); }
[, $D, $out, $photoF, $facadeF] = $argv;
require $D . '/src/visuel.php';
require_once $D . '/src/franchise.php';
require $D . '/src/visuel_affiche.php';
$tpls = []; foreach (sfModelesDefaut() as $t) { $tpls[$t['id']] = $t; }
SocVaLanding::$transport = static function (string $url) use ($facadeF) {
    if (str_ends_with($url, 'r=shops')) { return [200, json_encode([['id' => 4, 'illus' => 'img/uploads/facade.webp']])]; }
    return [200, file_get_contents($facadeF)];
};
// Les fonds : chaque couleur du dessin d'origine, par rôle, vers celle du fond (strtr : les échanges se font ensemble).
const C = '#F5EFE4'; const R = '#8D1D2C'; const A = '#F2C9A0'; const B = '#6B4420'; const P = '#78554B'; const E = '#232220'; const W = '#FFFFFF';
$FONDS = [
    'creme'   => ['nom' => 'Crème', 'clair' => true, 'teinte' => null, 'map' => []],
    'ruby'    => ['nom' => 'Ruby', 'clair' => false, 'teinte' => C, 'map' => [C => R, R => C, W => R, B => R, E => C, P => A]],
    'abricot' => ['nom' => 'Abricot', 'clair' => true, 'teinte' => null, 'map' => [C => A, A => C, B => R, E => B, P => B]],
    'noir'    => ['nom' => 'Noir', 'clair' => false, 'teinte' => A, 'map' => [C => E, R => A, W => E, E => C, A => R, B => C, P => '#CFC3B5']],
];
$logoF = socVisImagePrete((string) file_get_contents($D . '/public/img/logo.png'));
$logoC = socVisImagePrete((string) file_get_contents($D . '/public/img/logo-white.png'));
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '', 'hours' => '', 'hoursNl' => 'van 7 u tot 18 u', 'langs' => ['nl', 'fr']];
$buche = ['name' => 'Bûche praliné', 'nameNl' => 'Pralinéstronk', 'price' => '19,90'];
$photo = ['cut' => false, 'img' => socVisImagePrete(file_get_contents($photoF))];
$cas = [
    'produit'   => [$tpls['fp-produit'], $buche, [], $photo],
    'remise'    => [$tpls['fp-remise'], $buche, ['remise' => 20, 'du' => '2026-12-14', 'au' => '2026-12-20'], $photo],
    'framboise' => [$tpls['fp-produit'], ['name' => 'Bûche framboise', 'nameNl' => 'Frambozenstronk', 'price' => '21,50'], [], ['cut' => true, 'img' => socVisImage('img/illus/products/cake.png')]],
    'cougnou'   => [$tpls['fp-produit'], ['name' => 'Cougnou', 'nameNl' => 'Cougnou', 'price' => '6,50'], [], ['cut' => true, 'img' => socVisImage('img/illus/products/bread-2.png')]],
    'evenement' => [$tpls['fp-evenement'], null, ['phrase' => 'Proeverij van bûches en galettes, zaterdag en zondag vanaf 11 u', 'jour' => '2026-12-19'], null],
];
foreach ($cas as $nom => [$tpl, $prod, $n, $ph]) {
    $d = socVaDonnees($halle, $tpl, $prod, $n, 'nl');
    if ($ph) { $det = !empty($ph['cut']) ? $ph['img'] : socVaDetourer($ph['img']); $d['produit'] = $det ?? $ph['img']; $d['produitDetoure'] = $det !== null; }
    if ($prod === null) { $d['decor'] = socVaFacade('4') ?? socVaSaison($n['jour']); }
    foreach ($FONDS as $id => $f) {
        $svg = socVaSvg($d, $f['clair'] ? $logoF : $logoC);
        $svg = strtr($svg, array_merge(...array_map(static fn ($k, $v) => ['fill="' . $k . '"' => 'fill="' . $v . '"', 'stroke="' . $k . '"' => 'stroke="' . $v . '"'], array_keys($f['map']), $f['map'])));
        if ($f['teinte']) {
            // La façade (un dessin au trait) prend la couleur claire du fond : sa forme est gardée, sa couleur changée.
            $filtre = '<filter id="teinte"><feFlood flood-color="' . $f['teinte'] . '"/><feComposite in2="SourceAlpha" operator="in"/></filter>';
            $svg = str_replace('preserveAspectRatio="xMidYMax meet"', 'preserveAspectRatio="xMidYMax meet" filter="url(#teinte)"', $svg);
            $svg = str_contains($svg, '<defs>') ? str_replace('<defs>', '<defs>' . $filtre, $svg) : preg_replace('/(<svg[^>]*>)/', '$1<defs>' . $filtre . '</defs>', $svg, 1);
        }
        $img = socVisRendre($svg);
        file_put_contents("$out/$nom-$id.jpg", base64_decode(substr($img, strpos($img, ',') + 1)));
        echo "$nom-$id\n";
    }
}
