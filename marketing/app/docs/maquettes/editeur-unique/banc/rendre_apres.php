<?php
// Maquette « editeur-unique » (17/12/2026) : les visuels « après » dessinés par le VRAI moteur du Marketing (socVaSvg,
// visuel_affiche.php : celui de l'Assistant IA du dashboard magasin), sur trois vraies bûches du webshop (TF Buddy,
// photos R2, détourées au banc). Rien n'est écrit ailleurs que dans <sortie>.
//   php marketing/app/docs/maquettes/editeur-unique/banc/rendre_apres.php marketing/app/api/social <sortie>
class HttpError extends Exception { public int $status; function __construct(int $c, string $m) { $this->status = $c; parent::__construct($m, $c); } }
function socMediaType(string $b): ?string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : null; }
function socNomDePage(string $nom): string { $n = trim((string) preg_replace("/^l['’]\s*atelier\s+by\b\s*[-–—·:]?\s*/iu", '', trim($nom))); return $n !== '' ? $n : trim($nom); }
$GLOBALS['reg'] = [];
function socSetting(string $k) { return $GLOBALS['reg'][$k] ?? null; }
function socSettingPut(string $k, $v, bool $s = false): void { $GLOBALS['reg'][$k] = $v; }
function socFill(string $t, array $s, ?array $p, string $L): string { return strtr($t, ['{ville}' => $s['name']]); }
[, $D, $out] = $argv;
$IMG = __DIR__ . '/';
@mkdir($out, 0777, true);
require $D . '/src/visuel.php';
if (!defined('SF_CM_TEXTE_SELECTION')) { define('SF_CM_TEXTE_SELECTION', ['fr' => '', 'nl' => '']); }
require_once $D . '/src/franchise.php';
require $D . '/src/visuel_affiche.php';

$tpls = []; foreach (sfModelesDefaut() as $t) { $tpls[$t['id']] = $t; }
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '', 'hours' => 'de 7 h à 18 h', 'hoursNl' => 'van 7 u tot 18 u'];
$corbais = ['id' => '2', 'name' => 'Corbais', 'address' => 'Grand Route 20, 1435 Corbais', 'phone' => '', 'hours' => 'de 6 h 30 à 18 h 30', 'hoursNl' => ''];
$ph = static fn (string $f) => socVaImageDe(['detoure' => true, 'img' => socVisImagePrete((string) file_get_contents($IMG . $f . '-detouree.png'))]);
$buches = [
    'chocolat' => ['Bûche chocolat', 'Chocoladebûche', 24.90],
    'cheesecake' => ['Bûche cheesecake', 'Cheesecakebûche', 24.90],
    'praline' => ['Bûche praliné', 'Pralinébûche', 24.90],
];
// Un produit : « Produit du jour », mise et fond au choix, avec ou sans prix.
$un = [
    ['corbais-vitrine-creme', $corbais, 'fr', 'vitrine', 'creme', false],
    ['corbais-vitrine-sans-prix', $corbais, 'fr', 'vitrine', 'creme', true],
    ['corbais-etiquette-ruby', $corbais, 'fr', 'etiquette', 'ruby', false],
    ['halle-vitrine-creme', $halle, 'nl', 'vitrine', 'creme', false],
];
foreach ($un as [$f, $shop, $L, $mise, $fond, $sansPrix]) {
    [$fr, $nl, $prix] = $buches['chocolat'];
    $d = socVaDonnees($shop, $tpls['fp-produit'], ['name' => $fr, 'nameNl' => $nl, 'price' => $prix], ['jour' => '2026-12-18', 'sansPrix' => $sansPrix], $L);
    $im = $ph('chocolat');
    $d = $im + $d;
    $i = socVisRendre(socVaSvg($d, socVaLogo($fond), $fond, $mise));
    file_put_contents("$out/$f.jpg", base64_decode(substr($i, strpos($i, ',') + 1)));
}
// Plusieurs produits de la catégorie « Bûches » : « La sélection », la phrase à la typo du titre.
$sel = [
    ['corbais-selection', $corbais, 'fr', 'Nos bûches de Noël', 'Aujourd’hui en vitrine', false],
    ['corbais-selection-sans-prix', $corbais, 'fr', 'Nos bûches de Noël', 'Aujourd’hui en vitrine', true],
    ['halle-selection', $halle, 'nl', 'Onze kerstbûches', 'Vandaag in de etalage', false],
];
foreach ($sel as [$f, $shop, $L, $phrase, $acc, $sansPrix]) {
    [$fr0, $nl0] = $buches['chocolat'];
    $d = socVaDonnees($shop, $tpls['fp-produit'], ['name' => $fr0, 'price' => ''], ['jour' => '2026-12-18'], $L);
    $d['gamme'] = 'Noël'; $d['phraseSel'] = $phrase; $d['accrocheSel'] = $acc; $d['selection'] = [];
    foreach ($buches as $k => [$fr, $nl, $prix]) {
        $im = $ph($k);
        $d['selection'][] = ['titre' => $L === 'nl' ? $nl : $fr, 'prix' => $sansPrix ? '' : socVaPrix($prix) . ' €', 'img' => $im['produit'] ?? null, 'detoure' => !empty($im['produitDetoure']), 'trait' => !empty($im['produitTrait'])];
    }
    $i = socVisRendre(socVaSvg($d, socVaLogo('creme'), 'creme', 'selection'));
    file_put_contents("$out/$f.jpg", base64_decode(substr($i, strpos($i, ',') + 1)));
}
echo count(glob("$out/*.jpg")), " visuels\n";
