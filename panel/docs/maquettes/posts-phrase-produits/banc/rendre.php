<?php
// Maquette « posts-phrase-produits » (12/12/2026) : plusieurs produits et une phrase choisie, dessinés par le VRAI moteur
// du Marketing (visuel_affiche.php : polices, détourage, bandeau, pied, rendu rsvg) ; seule `bancSvgPhrase` est une
// proposition, écrite ici (la sélection d'en ligne, son titre « Notre sélection » remplacé par la phrase, jusqu'à quatre
// produits). Rien n'est écrit ailleurs que dans <sortie>.
//   php panel/docs/maquettes/posts-phrase-produits/banc/rendre.php marketing/app/api/social <sortie>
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

/** La proposition : l'accroche manuscrite, la phrase en Vank (une ou deux lignes), deux à quatre produits côte à côte. */
function bancSvgPhrase(array $d, ?array $logo, array $p): string
{
    $defs = []; $o = [];
    socVaTete($o, $d, $logo, $p);
    $y = socVaAccroche($o, (string) ($d['accroche'] ?? ''), $p);
    // La place de la phrase est toujours celle de deux lignes (12/12/2026, Sam : « faire toujours en sorte que les photos
    // aient la même taille que s'il y avait deux lignes ») : les photos ne changent ni de taille ni de place avec la phrase.
    $y2 = $y + 76 + 86 + 16;
    $y = max($y2, socVaTitre($o, (string) $d['phrase'], $y, $p['accent']));
    $ps = array_slice((array) $d['selection'], 0, 4);
    $n = count($ps);
    $larg = [2 => 400, 3 => 300, 4 => 222][$n]; $pas = [2 => 420, 3 => 300, 4 => 226][$n];
    $x0 = 540 - ($pas * ($n - 1)) / 2 - $larg / 2;
    // Les produits posés sur une même ligne (rognés, à leur taille), leurs noms juste dessous ; le groupe centré entre la
    // phrase et le bandeau.
    $t = $n === 4 ? 24 : 27; $hMax = [2 => 470, 3 => 420, 4 => 380][$n];
    $imgs = []; $hs = []; $nl = 1;
    foreach ($ps as $i => $q) {
        $im = !empty($q['img']) && !empty($q['detoure']) ? socVaRogner($q['img']) : ($q['img'] ?? null);
        $imgs[$i] = $im;
        $hs[$i] = $im ? min($hMax, $larg * (float) $im['h'] / max(1.0, (float) $im['w'])) : 0.0;
        $nl = max($nl, count(socVisLignes('sans', $t, (string) ($q['titre'] ?? ''), min($larg, $pas) - 16, 3)));
    }
    $prix = count(array_filter($ps, static fn ($q) => ($q['prix'] ?? '') !== '')) > 0;
    $groupe = max($hs) + 40 + $nl * ($t + 6) + ($prix ? 36 : 0);
    $sol = $y + 40 + max(0.0, (1090 - $y - 40 - $groupe) / 2) + max($hs);
    foreach ($ps as $i => $q) {
        $cx = $x0 + $i * $pas;
        if ($imgs[$i]) { $o[] = socVaImageDans($defs, $imgs[$i], !empty($q['detoure']), !empty($q['trait']), $p, $cx, $sol - $hs[$i], $larg, $hs[$i], 's' . $i); }
        $lignes = socVisLignes('sans', $t, (string) ($q['titre'] ?? ''), min($larg, $pas) - 16, 3);
        foreach ($lignes as $k => $l) { $o[] = socVaTexte('Gotham Medium', $t, $p['accent'], $sol + 40 + $t + $k * ($t + 6), $l, 0, $cx + $larg / 2); }
        if (($q['prix'] ?? '') !== '') { $o[] = socVaTexte('Gotham Light', 24, $p['encre'], $sol + 40 + $t + count($lignes) * ($t + 6) + 8, (string) $q['prix'], 0, $cx + $larg / 2); }
    }
    $o[] = socVaBandeau((string) ($d['bandeau'] ?? ''), 1130, $p);
    $o[] = socVaPied((array) ($d['shop'] ?? []), $p);
    return socVaFin($defs, $o);
}

$tpls = []; foreach (sfModelesDefaut() as $t) { $tpls[$t['id']] = $t; }
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '', 'hours' => 'de 7 h à 18 h', 'hoursNl' => 'van 7 u tot 18 u'];
$ph = static fn (string $f) => ['img' => socVisImagePrete((string) file_get_contents($IMG . $f . '.png'))];
$cas = [
    // [fichier, fond, phrase, accroche, [[nom, prix, image], …]]
    ['1-trois-creme', 'creme', 'Warm en huisgemaakt', 'Vandaag in de etalage',
        [['Cannelloni ricotta & spinazie', '', 'cannelloni'], ['Soep van de dag', '', 'soupe'], ['Focaccia', '', 'focaccia']]],
    ['2-deux-lignes-abricot', 'abricot', 'Bestel nu uw bûche voor de feestdagen', 'Kerst bij L’Atelier',
        [['Bûche chocolade', '19,90 €', 'buche-choco'], ['Bûche cheesecake', '19,90 €', 'buche-cheese'], ['Frangipanetaart', '20,50 €', 'galette']]],
    ['3-quatre-ruby', 'ruby', 'Een goed ontbijt begint hier', 'Elke ochtend vers',
        [['Amandelcroissant', '', 'croissant-amandes'], ['Brioche', '', 'brioche'], ['Hoevebrood', '', 'pain-fermier'], ['Cougnou', '', 'cougnou']]],
    ['4-deux-noir', 'noir', 'Ons weekendduo', 'Dit weekend',
        [['Focaccia', '', 'focaccia'], ['Soep van de dag', '', 'soupe']]],
];
foreach ($cas as [$f, $fond, $phrase, $acc, $prods]) {
    $d = socVaDonnees($halle, $tpls['fp-produit'], ['name' => $prods[0][0], 'price' => ''], ['jour' => '2026-12-19'], 'nl');
    $d['accroche'] = $acc; $d['phrase'] = $phrase; $d['selection'] = [];
    $x = SOC_VA_TEXTES['nl'];
    $d['bandeau'] = $x['webshop'] . ' · ' . $x['ouvert'] . ' ' . $halle['hoursNl'];
    foreach ($prods as [$nom, $prix, $img]) {
        $im = socVaImageDe($ph($img));
        $d['selection'][] = ['titre' => $nom, 'prix' => $prix, 'img' => $im['produit'] ?? null, 'detoure' => !empty($im['produitDetoure']), 'trait' => !empty($im['produitTrait'])];
    }
    $i = socVisRendre(bancSvgPhrase($d, socVaLogo($fond), SOC_VA_FONDS[$fond]));
    file_put_contents("$out/$f.jpg", base64_decode(substr($i, strpos($i, ',') + 1)));
}
echo count(glob("$out/*.jpg")), " visuels\n";
