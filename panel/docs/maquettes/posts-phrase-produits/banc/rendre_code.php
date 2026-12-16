<?php
// Maquette « posts-phrase-produits », le CODE (12/12/2026, Sam : « Coder avec les recos ») : les visuels de « La sélection »
// dessinés par le VRAI moteur du Marketing (socVaSvg, mise « selection » : socVaSvgSelection), la phrase dans `phraseSel`,
// son accroche dans `accrocheSel`, comme socVaPost les pose. Rien n'est écrit ailleurs que dans <sortie>.
//   php panel/docs/maquettes/posts-phrase-produits/banc/rendre_code.php marketing/app/api/social <sortie>
class HttpError extends Exception { public int $status; function __construct(int $c, string $m) { $this->status = $c; parent::__construct($m, $c); } }
function socMediaType(string $b): ?string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : null; }
function socNomDePage(string $nom): string { $n = trim((string) preg_replace("/^l['’]\s*atelier\s+by\b\s*[-–—·:]?\s*/iu", '', trim($nom))); return $n !== '' ? $n : trim($nom); }
$GLOBALS['reg'] = [];
function socSetting(string $k) { return $GLOBALS['reg'][$k] ?? null; }
function socSettingPut(string $k, $v, bool $s = false): void { $GLOBALS['reg'][$k] = $v; }
function socFill(string $t, array $s, ?array $p, string $L): string { return strtr($t, ['{ville}' => $s['name']]); }
[, $D, $out] = $argv;
$IMG = __DIR__ . '/../img/';
@mkdir($out, 0777, true);
require $D . '/src/visuel.php';
require_once $D . '/src/franchise.php';
require $D . '/src/visuel_affiche.php';

$tpls = []; foreach (sfModelesDefaut() as $t) { $tpls[$t['id']] = $t; }
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '', 'hours' => 'de 7 h à 18 h', 'hoursNl' => 'van 7 u tot 18 u'];
$ph = static fn (string $f) => ['img' => socVisImagePrete((string) file_get_contents($IMG . $f . '.png'))];
$trois = [['Cannelloni ricotta & spinazie', '', 'cannelloni'], ['Soep van de dag', '', 'soupe'], ['Focaccia', '', 'focaccia']];
$cas = [
    // [fichier, fond, phrase (vide : « Onze selectie »), accroche (vide : la gamme), produits]
    ['selectie-creme', 'creme', '', '', $trois],
    ['warm-creme', 'creme', 'Warm en huisgemaakt', 'Vandaag in de etalage', $trois],
    ['libre-creme', 'creme', 'Lekker warm deze winter', '', $trois],
    ['ontbijt-ruby', 'ruby', 'Een goed ontbijt begint hier', 'Elke ochtend vers',
        [['Amandelcroissant', '', 'croissant-amandes'], ['Brioche', '', 'brioche'], ['Hoevebrood', '', 'pain-fermier'], ['Cougnou', '', 'cougnou']]],
];
foreach ($cas as [$f, $fond, $phrase, $acc, $prods]) {
    $d = socVaDonnees($halle, $tpls['fp-produit'], ['name' => $prods[0][0], 'price' => ''], ['jour' => '2026-12-19'], 'nl');
    $d['gamme'] = 'Winter'; $d['phraseSel'] = $phrase; $d['accrocheSel'] = $acc; $d['selection'] = [];
    foreach ($prods as [$nom, $prix, $img]) {
        $im = socVaImageDe($ph($img));
        $d['selection'][] = ['titre' => $nom, 'prix' => $prix, 'img' => $im['produit'] ?? null, 'detoure' => !empty($im['produitDetoure']), 'trait' => !empty($im['produitTrait'])];
    }
    $i = socVisRendre(socVaSvg($d, socVaLogo($fond), $fond, 'selection'));
    file_put_contents("$out/$f.jpg", base64_decode(substr($i, strpos($i, ',') + 1)));
}
echo count(glob("$out/*.jpg")), " visuels\n";
