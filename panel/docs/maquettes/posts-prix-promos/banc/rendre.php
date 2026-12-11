<?php
// Maquette « posts-prix-promos » (11/12/2026, Sam : « un toggle avec ou sans prix », « rajouter les promotions liées avec
// les produits », « retirer la template arche mais proposer qqch d'autre »). Les visuels sont dessinés par le VRAI moteur
// du Marketing (socVaPost, polices, détourage, rendu rsvg), sur les photos du webshop de Halle de la maquette
// posts-gabarits. Les deux remplaçantes de L'arche (« La carte », « L'étiquette ») sont écrites ICI, dans une copie du
// moteur faite dans <sortie> : le dépôt n'est pas touché.   php banc/rendre.php <API Social> <sortie>
class HttpError extends Exception { public int $status; function __construct(int $c, string $m) { $this->status = $c; parent::__construct($m, $c); } }
function socMediaType(string $b): ?string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : null; }
function socNomDePage(string $nom): string { $n = trim((string) preg_replace("/^l['’]\s*atelier\s+by\b\s*[-–—·:]?\s*/iu", '', trim($nom))); return $n !== '' ? $n : trim($nom); }
$GLOBALS['reg'] = [];
function socSetting(string $k) { return $GLOBALS['reg'][$k] ?? null; }
function socSettingPut(string $k, $v, bool $s = false): void { $GLOBALS['reg'][$k] = $v; }
function socFill(string $t, array $s, ?array $p, string $L): string { return strtr($t, ['{ville}' => $s['name']]); }
[, $D, $out] = $argv;
@mkdir($out, 0777, true);

// La copie du moteur, avec les deux propositions à la place de L'arche.
$src = (string) file_get_contents($D . '/src/visuel_affiche.php');
$src = str_replace("    'arche' => ['nom' => 'L’arche', 'detail' => 'Le produit dans une vitrine en arche.'],",
    "    'arche' => ['nom' => 'L’arche', 'detail' => 'Le produit dans une vitrine en arche.'],\n    'carte' => ['nom' => 'La carte', 'detail' => ''],\n    'etiquette' => ['nom' => 'L’étiquette', 'detail' => ''],", $src, $n1);
$nouvelles = <<<'PHP'
    } elseif ($mise === 'carte') {
        // A · La carte : une photo posée de biais sur le fond, comme une carte de la vitrine ; l'accroche écrite dessous,
        // le prix en pastille sur son coin ; le titre et la ligne en bas.
        $o[] = socVaLogoA($logo, 70, 66, 250, 44, 'xMinYMid meet');
        if ($ville !== '') { $o[] = socVaTexteA('Gotham Medium', $villeTaille(560), $p['accent'], 1010, 96, $ville, 'end', 5.4); }
        $papier = socVaSombre($p['fond']) ? '#F5EFE4' : '#FFFFFF';
        $o[] = '<rect x="214" y="192" width="660" height="780" rx="6" fill="#000" opacity=".10" transform="rotate(-4 544 586)"/>';
        $o[] = '<g transform="rotate(-4 540 580)">';
        $o[] = '<rect x="210" y="186" width="660" height="780" rx="6" fill="' . $papier . '"/>';
        $o[] = '<rect x="240" y="216" width="600" height="600" fill="' . $p['bandeau'] . '"/>';
        if ($img) { $o[] = socVaProduitDans($defs, $img, $det, $trait && socVaSombre($p['bandeau']), $p, 255, 230, 570, 570); }
        if ($acc !== '' && ($t = socVaTaille('script', $acc, 38, 24, 560)) !== null) { $o[] = socVaTexte('Playwrite DE VA Light', $t, '#8D1D2C', 892, $acc); }
        $o[] = '</g>';
        if (($d['pastille'] ?? '') !== '') { $o[] = socVaPastille(860, 236, (string) $d['pastille'], $p); }
        socVaTitreA($o, (string) ($d['titre'] ?? ''), 540, 1040, 900, 104, 60, $p['accent'], 'middle');
        $o[] = socVaLigne((string) ($d['bandeau'] ?? ''), 540, 1222, $p['encre'], 880, 'middle');
        $o[] = socVaPied((array) $d['shop'], $p, 540, 'middle', 1282);
    } elseif ($mise === 'etiquette') {
        // B · L'étiquette : le produit en grand ; dessous, l'étiquette de vitrine — le nom à gauche, le prix à droite
        // (sans prix : le nom seul, sur toute la largeur).
        $o[] = socVaLogoA($logo, 375, 66, 330, 56);
        if ($ville !== '') { $o[] = socVaTexte('Gotham Medium', $villeTaille(800), $p['accent'], 162, $ville, 5.4); }
        if ($acc !== '' && ($t = socVaTaille('script', $acc, 34, 24, 860)) !== null) { $o[] = socVaTexte('Playwrite DE VA Light', $t, $p['accent'], 236, $acc); }
        if ($img) { $o[] = socVaProduitDans($defs, $img, $det, $trait, $p, 90, 262, 900, 650); }
        $o[] = '<rect x="80" y="936" width="920" height="246" rx="14" fill="' . $p['bandeau'] . '"/>';
        $o[] = '<rect x="96" y="952" width="888" height="214" rx="8" fill="none" stroke="' . $p['bandeauTexte'] . '" stroke-opacity=".45" stroke-width="2"/>';
        $grand = (string) ($d['grand'] ?? '');
        $larg = $grand !== '' ? 520 : 820;
        $y = socVaTitreA($o, (string) ($d['titre'] ?? ''), 130, 990, $larg, 84, 50, $p['bandeauTexte']);
        $sous = (string) (($d['avant'] ?? '') !== '' ? '' : ($d['detail'] ?? ''));
        if ($sous !== '' && $grand !== '') { $o[] = socVaTexteA('Gotham Light', socVaTaille('sans', $sous, 26, 18, $larg) ?? 18, $p['bandeauTexte'], 132, min(1140.0, $y + 34), $sous); }
        if ($grand !== '') {
            $tp = socVaTaille('display', $grand, 132, 70, 330) ?? 70.0;
            if (($d['avant'] ?? '') !== '') {
                $o[] = socVaTexteA('Gotham Light', 30, $p['bandeauTexte'], 950, 1012, (string) $d['avant'], 'end');
                $w = socVaLargeur('sans', 30, (string) $d['avant']);
                $o[] = '<rect x="' . socVisN(950 - $w - 4) . '" y="1001" width="' . socVisN($w + 8) . '" height="2.5" fill="' . $p['bandeauTexte'] . '"/>';
            }
            $o[] = socVaTexteA('GC VANK', $tp, $p['bandeauTexte'], 950, 1059 + $tp * 0.42, $grand, 'end');
        }
        $o[] = socVaLigne((string) ($d['bandeau'] ?? ''), 540, 1232, $p['encre'], 880, 'middle');
        $o[] = socVaPied((array) $d['shop'], $p, 540, 'middle', 1290);
    } else {
        // La gamme
PHP;
$src = str_replace("    } else {\n        // La gamme", $nouvelles, $src, $n2);
if ($n1 !== 1 || $n2 !== 1) { fwrite(STDERR, "le moteur a changé : la copie ne se fait pas ($n1, $n2)\n"); exit(1); }
file_put_contents("$out/moteur.php", $src);

require $D . '/src/visuel.php';
require_once $D . '/src/franchise.php';
require "$out/moteur.php";
$tpls = []; foreach (sfModelesDefaut() as $t) { $tpls[$t['id']] = $t; }
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '', 'hours' => 'de 7 h à 18 h', 'hoursNl' => 'van 7 u tot 18 u'];
$IMG = __DIR__ . '/../../posts-gabarits/img/';
$ph = static fn (string $f) => ['img' => socVisImagePrete((string) file_get_contents($IMG . $f . '.png'))];
$ecrire = static function (string $nom, string $i) use ($out) { file_put_contents("$out/$nom.jpg", base64_decode(substr($i, strpos($i, ',') + 1))); };
$cougnou = ['name' => 'Cougnou sucre', 'nameNl' => 'Cougnou suiker', 'price' => '2,90'];
$cougnouSans = ['price' => null] + $cougnou;
$t0 = microtime(true);

// 1. Avec ou sans prix, dans chaque mise en page qui le montre.
foreach (['vitrine', 'plein', 'prix', 'deux-tons'] as $m) {
    $ecrire("prix-$m-avec", socVaPost($halle, $tpls['fp-produit'], $cougnou, [], 'fr', $ph('cougnou'), 'creme', $m));
    $ecrire("prix-$m-sans", socVaPost($halle, $tpls['fp-produit'], $cougnouSans, [], 'fr', $ph('cougnou'), 'creme', $m));
}
$g = static fn (bool $avec) => ['titre' => 'Bûches et galettes', 'produits' => [
    [['name' => 'Bûche chocolat', 'price' => $avec ? '19,90' : null], $ph('buche-choco')],
    [['name' => 'Bûche fruits des bois', 'price' => $avec ? '19,90' : null], $ph('buche-fdb')],
    [['name' => 'Galette frangipane', 'price' => $avec ? '20,50' : null], $ph('galette')]]];
$ecrire('prix-gamme-avec', socVaPost($halle, sfModeleGamme(), null, [], 'fr', null, 'creme', 'gamme', $g(true)));
$ecrire('prix-gamme-sans', socVaPost($halle, sfModeleGamme(), null, [], 'fr', null, 'creme', 'gamme', $g(false)));

// 2. Une promotion du réseau liée au produit (exemples à la forme de sfOffres : « court » sur la pastille, la période en bandeau).
$promo = ['du' => '2026-12-14', 'au' => '2026-12-20'];
$ecrire('promo-2plus1-vitrine', socVaPost($halle, $tpls['fp-offre'], $cougnou, $promo + ['offre' => '2+1'], 'fr', $ph('cougnou'), 'creme', 'vitrine'));
$ecrire('promo-2plus1-prix', socVaPost($halle, $tpls['fp-offre'], $cougnou, $promo + ['offre' => '2+1'], 'fr', $ph('cougnou'), 'ruby', 'prix'));
$ecrire('promo-remise-deux-tons', socVaPost($halle, $tpls['fp-remise'], $cougnou, $promo + ['remise' => 20], 'fr', $ph('cougnou'), 'abricot', 'deux-tons'));

// 3. À la place de L'arche : A « La carte », B « L'étiquette », sur les quatre fonds, avec et sans prix.
foreach (['carte', 'etiquette', 'arche'] as $m) {
    foreach (['creme', 'ruby', 'abricot', 'noir'] as $f) {
        $ecrire("$m-$f", socVaPost($halle, $tpls['fp-produit'], ['name' => 'Croissant amandes', 'price' => '2,50'], [], 'fr', $ph('croissant-amandes'), $f, $m));
    }
    $ecrire("$m-sans", socVaPost($halle, $tpls['fp-produit'], $cougnouSans, [], 'fr', $ph('cougnou'), 'creme', $m));
    $ecrire("$m-promo", socVaPost($halle, $tpls['fp-offre'], $cougnou, $promo + ['offre' => '2+1'], 'fr', $ph('cougnou'), 'creme', $m));
}
printf("%d visuels en %.1f s\n", count(glob("$out/*.jpg")), microtime(true) - $t0);
