<?php
// Les quatre mises en page ajoutées le 11/12/2026 (maquette posts-modeles, fusionnée « comme maquette supplémentaire ») :
// la sélection, la promotion, le mot du boulanger, le rendez-vous, dessinées par le VRAI moteur du Marketing (socVaPost)
// sur les photos de Halle, aux quatre fonds (<mise>-<fond>.jpg) et à leur fond conseillé (<mise>.jpg, les aperçus de
// panel/public/dashboard/img/posts-mises/ réduits à 216 × 270). Rien n'est écrit ailleurs que dans <sortie>.
//   php panel/docs/maquettes/posts-gabarits/banc/rendre_quatre.php marketing/app/api/social <sortie>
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
$autres = [[['name' => 'Bûche fruits des bois', 'price' => '19,90'], $ph('buche-fdb')], [['name' => 'Galette frangipane', 'price' => '20,50'], $ph('galette')]];
$cas = [
    'selection' => [$tpls['fp-produit'], ['name' => 'Bûche chocolat', 'price' => '19,90'], ['jour' => '2026-12-19'], 'buche-choco', $autres],
    'promotion' => [$tpls['fp-remise'], ['name' => 'Bûche fruits des bois', 'price' => '19,90'], ['remise' => 20, 'du' => '2026-12-14', 'au' => '2026-12-20'], 'buche-fdb', []],
    'mot' => [$tpls['fp-produit'], ['name' => 'Croissant amandes', 'price' => '2,50'], ['jour' => '2026-12-19'], 'croissant-amandes', []],
    'rdv' => [$tpls['fp-produit'], ['name' => 'Cougnou', 'price' => '2,90'], ['jour' => '2026-12-19'], 'cougnou', []],
];
foreach ($cas as $mise => [$tpl, $prod, $n, $img, $a]) {
    foreach (['creme', 'ruby', 'abricot', 'noir'] as $f) {
        $i = socVaPost($halle, $tpl, $prod, $n, 'fr', $ph($img), $f, $mise, null, $a);
        file_put_contents("$out/$mise-$f.jpg", base64_decode(substr($i, strpos($i, ',') + 1)));
    }
    $i = socVaPost($halle, $tpl, $prod, $n, 'fr', $ph($img), socVaMiseFond($mise), $mise, null, $a);
    file_put_contents("$out/$mise.jpg", base64_decode(substr($i, strpos($i, ',') + 1)));
}
echo count(glob("$out/*.jpg")), " visuels\n";
