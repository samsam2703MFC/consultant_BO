<?php
// Le post d'un produit SANS photo (12/12/2026) : ce que le vrai moteur du Marketing (socVaPost) dessine quand ni la
// Médiathèque de TF Buddy, ni le webshop, ni le catalogue n'ont d'image du produit (sfAbVisuel : $photo = null).
// « Damier - 100 g. » de Halle, sans webshop_image le 12/12/2026. Rien n'est écrit ailleurs que dans <sortie>.
//   php banc/rendre.php <API Social> <sortie>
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
require_once $D . '/src/franchise.php';
require $D . '/src/visuel_affiche.php';
$tpls = []; foreach (sfModelesDefaut() as $t) { $tpls[$t['id']] = $t; }
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '', 'hours' => 'de 7 h à 18 h', 'hoursNl' => 'van 7 u tot 18 u'];
$damier = ['name' => 'Damier - 100 g.', 'price' => '3,50'];
foreach ([['vitrine', 'creme'], ['plein', 'ruby']] as [$mise, $f]) {
    $i = socVaPost($halle, $tpls['fp-produit'], $damier, [], 'fr', null, $f, $mise);
    file_put_contents("$out/damier-$mise-$f.jpg", base64_decode(substr($i, strpos($i, ',') + 1)));
}
echo "ok\n";
