<?php
// Banc du CODE « Plus de variations » (10/12/2026) : les posts prêts dessinés par le vrai socVaPost du Marketing, avec
// le fond choisi (SOC_VA_FONDS), pour les captures des écrans codés. Les produits sont des illustrations du catalogue
// (déjà sans fond) ; le magasin est Halle, comme la maquette. Rien n'est écrit ailleurs que dans <sortie>.
//   php banc/rendre_code.php <API Social> <sortie>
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
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '', 'hours' => 'de 7 h à 18 h', 'hoursNl' => 'van 7 u tot 18 u', 'langs' => ['fr', 'nl']];
$prods = [
    'p1' => [['name' => 'Bûche framboise', 'nameNl' => 'Frambozenstronk', 'price' => '21,50'], 'cake.png'],
    'p2' => [['name' => 'Cougnou', 'nameNl' => 'Cougnou', 'price' => '6,50'], 'bread-2.png'],
    'p3' => [['name' => 'Tarte aux pommes', 'nameNl' => 'Appeltaart', 'price' => '18,00'], 'sweet-tart-big.png'],
];
$cas = ['fp-produit' => [], 'fp-remise' => ['remise' => 20, 'du' => '2026-12-14', 'au' => '2026-12-20'], 'fp-offre' => ['offre' => '1+1 gratuit', 'du' => '2026-12-14', 'au' => '2026-12-20']];
foreach ($prods as $pid => [$prod, $illus]) {
    $photo = ['cut' => true, 'img' => socVisImage('img/illus/products/' . $illus)];
    foreach ($cas as $tid => $n) {
        if (!isset($tpls[$tid])) { continue; }
        foreach (array_keys(SOC_VA_FONDS) as $f) {
            $img = socVaPost($halle, $tpls[$tid], $prod, $n, 'fr', $photo, $f);
            file_put_contents("$out/$tid-$pid-$f.jpg", base64_decode(substr($img, strpos($img, ',') + 1)));
        }
    }
    copy($D . '/public/img/illus/products/' . $illus, "$out/photo-$pid.png");
}
echo count(glob("$out/*.jpg")), " visuels\n";
