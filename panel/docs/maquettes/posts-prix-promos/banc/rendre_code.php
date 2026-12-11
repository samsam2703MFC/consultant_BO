<?php
// Les posts prêts CODÉS avec ou sans prix et avec une promotion du réseau (11/12/2026, « Coder avec tes choix ») : chaque
// visuel est dessiné par le vrai moteur du Marketing, socVaPost, sur les photos de Halle (posts-gabarits/img/*.png) —
// les cinq mises en page à produit × quatre fonds, avec le prix, sans le prix (`-sans`), et avec la promotion « 2+1 »
// du réseau (`-promo`, au modèle à promotion), et « La gamme » (deux bûches). Rien n'est écrit ailleurs que dans <sortie>.
//   php banc/rendre_code.php <API Social> <sortie>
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
foreach (['creme', 'ruby', 'abricot', 'noir'] as $f) {
    foreach (['vitrine', 'plein', 'prix', 'deux-tons', 'etiquette'] as $mise) {
        $tpl = $mise === 'prix' ? $tpls['fp-remise'] : $tpls['fp-produit'];
        $n = $mise === 'prix' ? ['remise' => 20, 'du' => '2026-12-14', 'au' => '2026-12-20'] : [];
        $ecrire = static function (string $nom, string $i) use ($out) { file_put_contents("$out/$nom.jpg", base64_decode(substr($i, strpos($i, ',') + 1))); };
        $ecrire("$mise-$f", socVaPost($halle, $tpl, $buche, $n, 'fr', $ph('buche-choco'), $f, $mise));
        // sans prix : le produit sans prix (le serveur le donne ainsi au moteur, sfAbVisuel) ; « Le prix » garde sa remise
        $ecrire("$mise-$f-sans", socVaPost($halle, $tpl, ['price' => ''] + $buche, $n, 'fr', $ph('buche-choco'), $f, $mise));
        $ecrire("$mise-$f-promo", socVaPost($halle, $tpls['fp-offre'], $buche, $promo, 'fr', $ph('buche-choco'), $f, $mise));
    }
    $g = ['titre' => 'Bûches et galettes', 'produits' => [
        [['name' => 'Bûche chocolat', 'price' => '19,90'], $ph('buche-choco')],
        [['name' => 'Bûche fruits des bois', 'price' => '19,90'], $ph('buche-fdb')],
    ]];
    $i = socVaPost($halle, sfModeleGamme(), null, [], 'fr', null, $f, 'gamme', $g);
    file_put_contents("$out/gamme-$f.jpg", base64_decode(substr($i, strpos($i, ',') + 1)));
}
printf("%d visuels en %.1f s\n", count(glob("$out/*.jpg")), microtime(true) - $t0);
