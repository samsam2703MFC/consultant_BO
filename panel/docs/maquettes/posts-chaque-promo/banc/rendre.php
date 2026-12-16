<?php
// Maquette posts-chaque-promo (12/12/2026, Sam : « si le produit a une ou des promotions ou des bundles, propose une
// visualisation de chaque ») : les visuels de la bûche par le vrai moteur du Marketing (socVaPost), sans promotion et avec
// chacune de ses trois promotions du réseau (2+1, le bundle à 24,00 €, −15 %). Rien n'est écrit ailleurs que dans <sortie>.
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
$IMG = __DIR__ . '/../../posts-gabarits/img/';
$ph = static fn (string $f) => ['img' => socVisImagePrete((string) file_get_contents($IMG . $f . '.png'))];
$buche = ['name' => 'Bûche chocolat', 'price' => '19,90'];
$promo = ['promotion' => ['court' => '2+1', 'du' => '2026-11-19', 'au' => '2026-12-01']];
$t0 = microtime(true);
$promos = [901 => '2+1', 902 => '24,00 €', 904 => '−15 %'];
foreach (['creme', 'ruby', 'abricot', 'noir'] as $f) {
    foreach (['vitrine', 'plein', 'etiquette'] as $mise) {
        $ecrire = static function (string $nom, string $i) use ($out) { file_put_contents("$out/$nom.jpg", base64_decode(substr($i, strpos($i, ',') + 1))); };
        $ecrire("$mise-$f", socVaPost($halle, $tpls['fp-produit'], $buche, [], 'fr', $ph('buche-choco'), $f, $mise));
        foreach ($promos as $id => $court) {
            $ecrire("$mise-$f-p$id", socVaPost($halle, $tpls['fp-offre'], $buche, ['promotion' => ['court' => $court, 'du' => '2026-11-19', 'au' => '2026-12-10']], 'fr', $ph('buche-choco'), $f, $mise));
        }
    }
}
printf("%d visuels en %.1f s\n", count(glob("$out/*.jpg")), microtime(true) - $t0);
