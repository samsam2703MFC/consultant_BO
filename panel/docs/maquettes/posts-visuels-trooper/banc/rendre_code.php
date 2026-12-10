<?php
// Banc : le dessin 4:5 des posts de l'agent (src/visuel_affiche.php) sur une vraie photo et une vraie façade.
class HttpError extends Exception { public int $status; function __construct(int $c, string $m) { $this->status = $c; parent::__construct($m, $c); } }
function socMediaType(string $b): ?string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : null; }
function socNomDePage(string $nom): string { $n = trim((string) preg_replace("/^l['’]\s*atelier\s+by\b\s*[-–—·:]?\s*/iu", '', trim($nom))); return $n !== '' ? $n : trim($nom); }
$GLOBALS['reg'] = [];
function socSetting(string $k) { return $GLOBALS['reg'][$k] ?? null; }
function socSettingPut(string $k, $v, bool $s = false): void { $GLOBALS['reg'][$k] = $v; }
function socFill(string $t, array $s, ?array $p, string $L): string { return strtr($t, ['{ville}' => $s['name']]); }
// Arguments : le dossier de l’API Social, le dossier de sortie, une photo du webshop (buche.jpg), la façade de la landing (facade.webp).
$D = $argv[1]; $out = $argv[2]; $photoWebshop = $argv[3]; $facade = $argv[4];
require $D . '/src/visuel.php';
require_once $D . '/src/franchise.php';
require $D . '/src/visuel_affiche.php';
$tpls = []; foreach (sfModelesDefaut() as $t) $tpls[$t['id']] = $t;
SocVaLanding::$transport = static function (string $url) use ($facade) {
  if (str_ends_with($url, 'r=shops')) return [200, json_encode([['id' => 2, 'illus' => 'img/uploads/facade.webp']])];
  return [200, file_get_contents($facade)];
};
$corbais = ['id' => '2', 'name' => 'Corbais', 'address' => 'Grand Route 20, 1435 Corbais', 'phone' => '010 65 83 83', 'hours' => 'de 6 h 30 à 18 h 30', 'langs' => ['fr']];
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '', 'hours' => '', 'hoursNl' => 'van 7 u tot 18 u', 'langs' => ['nl', 'fr']];
$buche = ['name' => 'Bûche praliné', 'nameNl' => 'Pralinéstronk', 'price' => '19,90'];
$photo = ['cut' => false, 'img' => socVisImagePrete(file_get_contents($photoWebshop))];
$illus = ['cut' => true, 'img' => socVisImage('img/illus/products/cookies.png')];
$cas = [
  'produit' => [$corbais, $tpls['fp-produit'], $buche, [], 'fr', $photo],
  'remise' => [$corbais, $tpls['fp-remise'], $buche, ['remise' => 20, 'du' => '2026-12-14', 'au' => '2026-12-20'], 'fr', $photo],
  'offre-nl' => [$halle, $tpls['fp-offre'], ['name' => 'Cookie chocolat', 'nameNl' => 'Chocoladekoek', 'price' => '2,80'], ['offre' => '1 acheté = 1 offert', 'du' => '2026-12-28', 'au' => '2027-01-03'], 'nl', $illus],
  'evenement' => [$corbais, $tpls['fp-evenement'], null, ['phrase' => 'Dégustation de bûches et de galettes, samedi et dimanche dès 11 h', 'jour' => '2026-12-19'], 'fr', null],
  'evenement-saison' => [$halle, $tpls['fp-evenement'], null, ['phrase' => 'Proeverij van onze nieuwe galettes', 'jour' => '2027-01-06'], 'nl', null],
];
foreach ($cas as $nom => [$s, $tpl, $p, $n, $L, $ph]) {
  $t0 = microtime(true);
  $d = socVaPost($s, $tpl, $p, $n, $L, $ph);
  file_put_contents("$out/$nom.jpg", base64_decode(substr($d, strpos($d, ',') + 1)));
  printf("%s %.2fs %s\n", $nom, microtime(true) - $t0, json_encode(getimagesize("$out/$nom.jpg")[3]));
}
