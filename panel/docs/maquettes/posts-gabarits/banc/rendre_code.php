<?php
// Les six mises en page CODÉES (10/12/2026, Sam : « Coder les six ») : chaque visuel est dessiné par le vrai moteur du
// Marketing, socVaPost($shop, $tpl, $prod, $n, $L, $photo, $fond, $mise, $gamme), sur les photos de Halle (img/*.png).
// Rien n'est écrit ailleurs que dans <sortie>.   php banc/rendre_code.php <API Social> <sortie>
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
$IMG = __DIR__ . '/../img/';
$ph = static fn (string $f) => ['img' => socVisImagePrete((string) file_get_contents($IMG . $f . '.png'))];
$cas = [
    'vitrine' => [$tpls['fp-produit'], ['name' => 'Bûche chocolat', 'price' => '19,90'], [], 'buche-choco'],
    'plein' => [$tpls['fp-produit'], ['name' => 'Croissant amandes', 'price' => '2,50'], [], 'croissant-amandes'],
    'prix' => [$tpls['fp-remise'], ['name' => 'Bûche fruits des bois', 'price' => '19,90'], ['remise' => 20, 'du' => '2026-12-14', 'au' => '2026-12-20'], 'buche-fdb'],
    'deux-tons' => [$tpls['fp-produit'], ['name' => 'Saint Nicolas lait', 'price' => '7,90'], [], 'stnicolas'],
    'arche' => [$tpls['fp-offre'], ['name' => 'Cougnou', 'price' => '2,90'], ['offre' => '2+1', 'du' => '2026-12-14', 'au' => '2026-12-20'], 'cougnou'],
];
$t0 = microtime(true);
foreach (['creme', 'ruby', 'abricot', 'noir'] as $f) {
    foreach ($cas as $mise => [$tpl, $prod, $n, $img]) {
        $i = socVaPost($halle, $tpl, $prod, $n, 'fr', $ph($img), $f, $mise);
        file_put_contents("$out/$mise-$f.jpg", base64_decode(substr($i, strpos($i, ',') + 1)));
    }
    $g = ['titre' => 'Bûches et galettes', 'produits' => [
        [['name' => 'Bûche chocolat', 'price' => '19,90'], $ph('buche-choco')],
        [['name' => 'Bûche fruits des bois', 'price' => '19,90'], $ph('buche-fdb')],
        [['name' => 'Galette frangipane', 'price' => '20,50'], $ph('galette')],
    ]];
    $i = socVaPost($halle, $tpls['fp-produit'], null, [], 'fr', null, $f, 'gamme', $g);
    file_put_contents("$out/gamme-$f.jpg", base64_decode(substr($i, strpos($i, ',') + 1)));
}
printf("%d visuels en %.1f s\n", count(glob("$out/*.jpg")), microtime(true) - $t0);
