<?php
// Maquette « posts-promos-tfb » (11/12/2026, Sam devant les posts prêts d'une galette de Halle : « ne pas inventer de
// promotions », « seulement celles dispo dans TFB », « par contre tu peux rajouter les menus si un des déclencheurs est
// dans le produit sélectionné »). Les visuels sont dessinés par le VRAI moteur du Marketing (socVaPost) : la galette de
// posts-gabarits et le sandwich « Brie, Pommes & Miel » du webshop de Halle (img/sandwich-brie.png). Le menu est celui
// que TF Buddy rend pour ce produit (GET /webshop/shops/4/products/2300013/menus : « Menu Lunch · & Boisson », BASE_PLUS
// +2 €, 7,80 €). Rien n'est écrit ailleurs que dans <sortie>.   php banc/rendre.php <API Social> <sortie>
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
// La copie du moteur, avec ce que la maquette propose : le menu (accroche = nom du menu, son prix en pastille et en
// grand, ce qu'il comprend dessous) et l'étiquette dont le nom s'arrête avant le prix.
$src = (string) file_get_contents($D . '/src/visuel_affiche.php');
$avant1 = <<<'PHP'
    } elseif (($court = trim((string) ($n['promotion']['court'] ?? ''))) !== '') {
PHP;
$apres1 = <<<'PHP'
    } elseif (!empty($n['menu'])) {
        $d['accroche'] = (string) $n['menu']['nom'];
        $d['pastille'] = (string) $n['menu']['court'];
        $d['grand'] = $d['pastille'];
        $d['sous'] = (string) $n['menu']['detail'];
        $d['detail'] = $d['sous'];
        $d['promoGrand'] = $d['pastille'];
    } elseif (($court = trim((string) ($n['promotion']['court'] ?? ''))) !== '') {
PHP;
$avant2 = <<<'PHP'
        $larg = $grand !== '' ? 520 : 820;
PHP;
$apres2 = <<<'PHP'
        $larg = $grand !== '' ? (int) min(560, 950 - socVaLargeur('display', socVaTaille('display', $grand, 132, 70, 330) ?? 70.0, $grand) - 48 - 130) : 820;
PHP;
$src = str_replace($avant1, $apres1, $src, $n1);
$src = str_replace($avant2, $apres2, $src, $n2);
if ($n1 !== 1 || $n2 !== 1) { fwrite(STDERR, "copie du moteur : $n1 $n2\n"); exit(1); }
file_put_contents($out . '/visuel_affiche.copie.php', $src);
require $out . '/visuel_affiche.copie.php';
@unlink($out . '/visuel_affiche.copie.php');
$tpls = []; foreach (sfModelesDefaut() as $t) { $tpls[$t['id']] = $t; }
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '02 779 97 64', 'hours' => 'de 7 h 00 à 19 h 00', 'hoursNl' => '7u00–19u00'];
$ph = static fn (string $f) => ['img' => socVisImagePrete((string) file_get_contents($f))];
$galette = ['name' => 'Galette frangipane', 'nameNl' => 'Frangipane galette', 'price' => '20,50'];
$brie = ['name' => 'Brie, Pommes & Miel', 'nameNl' => 'Brie, appel & honing', 'price' => '5,80'];
$G = $ph(__DIR__ . '/../../posts-gabarits/img/galette.png');
$B = $ph(__DIR__ . '/../img/sandwich-brie.png');
$menu = ['menu' => ['nom' => 'Menu Lunch', 'court' => '7,80 €', 'detail' => 'Met een drankje, dessert naar keuze']];
$ecrire = static function (string $nom, string $i) use ($out) { file_put_contents("$out/$nom.jpg", base64_decode(substr($i, strpos($i, ',') + 1))); };
$ecrire('galette-etiquette-creme', socVaPost($halle, $tpls['fp-produit'], $galette, [], 'nl', $G, 'creme', 'etiquette'));
$ecrire('galette-plein-ruby', socVaPost($halle, $tpls['fp-produit'], $galette, [], 'nl', $G, 'ruby', 'plein'));
$ecrire('galette-vitrine-abricot', socVaPost($halle, $tpls['fp-produit'], $galette, [], 'nl', $G, 'abricot', 'vitrine'));
$ecrire('brie-vitrine-creme', socVaPost($halle, $tpls['fp-produit'], $brie, [], 'nl', $B, 'creme', 'vitrine'));
$ecrire('brie-menu-promotion-ruby', socVaPost($halle, $tpls['fp-produit'], $brie, $menu, 'nl', $B, 'ruby', 'promotion'));
$ecrire('brie-menu-etiquette-abricot', socVaPost($halle, $tpls['fp-produit'], $brie, $menu, 'nl', $B, 'abricot', 'etiquette'));
echo count(glob("$out/*.jpg")), " visuels\n";
