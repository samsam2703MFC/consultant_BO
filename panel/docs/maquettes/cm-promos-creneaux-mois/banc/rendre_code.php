<?php
// Maquette cm-promos-creneaux-mois (12/12/2026, Sam : « Coder la maquette ») : trois visuels par le vrai moteur du Marketing
// (socVaPost), à Halle (néerlandais) — les pistolets du week-end (le créneau en bandeau), les cannellonis un jeudi (tous
// les jours, l'année de la fin), l'événement écrit par le franchisé (sfCmEvenement, le modèle fp-evenement-cm). Les
// promotions sont celles de TF Buddy (#23, #119) ; l'événement est FICTIF. Rien n'est écrit ailleurs que dans <sortie>.
//   php banc/rendre_code.php <API Social> <sortie>
class HttpError extends Exception { public int $status; function __construct(int $c, string $m) { $this->status = $c; parent::__construct($m, $c); } }
function socNomDePage(string $nom): string { $n = trim((string) preg_replace("/^l['’]\s*atelier\s+by\b\s*[-–—·:]?\s*/iu", '', trim($nom))); return $n !== '' ? $n : trim($nom); }
$GLOBALS['reg'] = [];
function socSetting(string $k) { return $GLOBALS['reg'][$k] ?? null; }
function socSettingPut(string $k, $v, bool $s = false): void { $GLOBALS['reg'][$k] = $v; }
function socFill(string $t, array $s, ?array $p, string $L): string { return strtr($t, ['{ville}' => $s['name']]); }
[, $D, $out] = $argv;
@mkdir($out, 0777, true);
require $D . '/src/visuel.php';
require_once $D . '/src/catalogue.php';
require_once $D . '/src/franchise.php';
require_once $D . '/src/assistant.php';
require $D . '/src/visuel_affiche.php';
$tpls = []; foreach (sfModelesDefaut() as $t) { $tpls[$t['id']] = $t; }
$tpls['fp-evenement-cm'] = sfModeleEvenementCm();
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '', 'hours' => 'de 7 h à 18 h', 'hoursNl' => 'van 7 u tot 18 u'];
$IMG = __DIR__ . '/../img/';
$ph = static function (string $f) use ($IMG) { $b = (string) file_get_contents($IMG . $f); if (str_ends_with($f, '.webp') && function_exists('imagecreatefromwebp')) { $g = imagecreatefromwebp($IMG . $f); ob_start(); imagepng($g); $b = (string) ob_get_clean(); } return ['img' => socVisImagePrete($b)]; };
$ecrire = static function (string $nom, string $i) use ($out) { file_put_contents("$out/$nom.jpg", base64_decode(substr($i, strpos($i, ',') + 1))); };

// #23 Pistolekes en Sandwichke van de weekend : samedi et dimanche, 6 h – 18 h, jusqu'au 18/10/2027 (schedule de TF Buddy).
$pist = ['court' => '+5 gratis', 'courtNl' => '+5 gratis', 'du' => '2026-01-01', 'au' => '2027-10-18', 'creneaux' => [['jours' => [6, 7], 'de' => '06:00', 'a' => '18:00']]];
$ecrire('pistolets-samedi', socVaPost($halle, $tpls['fp-offre'], ['name' => 'Pistolets & sandwiches', 'nameNl' => 'Pistolets & sandwiches', 'price' => '0,60'],
    ['promotion' => $pist, 'jour' => '2026-12-19'], 'nl', $ph('pistolet.webp'), 'creme', 'vitrine'));
// #119 Cannellonis & Baguette : sans créneau (tous les jours), jusqu'au 05/12/2028.
$can = ['court' => '+1 baguette offerte', 'courtNl' => '+1 stokbrood gratis', 'du' => '2026-12-05', 'au' => '2028-12-05', 'creneaux' => [],
    'cadeau' => ['condition' => 'pour 2 achetés', 'conditionNl' => 'bij aankoop van 2', 'phrase' => '+1 baguette offerte pour 2 achetés', 'phraseNl' => '+1 stokbrood gratis bij aankoop van 2']];
$ecrire('cannellonis-jeudi', socVaPost($halle, $tpls['fp-offre'], ['name' => 'Cannelloni ricotta & épinards', 'nameNl' => 'Cannelloni ricotta & spinazie', 'price' => '10,40'],
    ['promotion' => $can, 'jour' => '2026-12-17'], 'nl', $ph('cannelloni-detouree.png'), 'creme', 'vitrine', null, [], $ph('baguette-detouree.png')));
// L'événement (FICTIF), tel que le franchisé l'écrit ; le moment en néerlandais, le reste tel quel.
[$ev, $err] = sfCmEvenement(['quoi' => 'Proeverij van kerststronken', 'jour' => '2026-12-19', 'de' => '10:00', 'a' => '16:00', 'phrase' => 'Kom onze vier kerststronken proeven'], '2026-12-14', 'nl');
if ($err !== null) { fwrite(STDERR, $err . "\n"); exit(1); }
$ecrire('evenement', socVaPost($halle, $tpls['fp-evenement-cm'], null, ['evenement' => $ev, 'jour' => '2026-12-19', 'phrase' => $ev['texte']], 'nl', null, 'ruby', 'vitrine'));
echo implode("\n", glob("$out/*.jpg")), "\n";
