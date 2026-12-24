<?php
// Les visuels des posts de fin d'année 2026, dessinés par le vrai moteur du Marketing (socVaSvg, visuel_affiche.php).
//   php rendre.php <marketing/app/api/social> <plan.json> <sortie> [id du post] [id du magasin]
class HttpError extends Exception { public int $status; function __construct(int $c, string $m) { $this->status = $c; parent::__construct($m, $c); } }
function socMediaType(string $b): ?string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : null; }
function socNomDePage(string $nom): string { return trim($nom); }
$GLOBALS['reg'] = [];
function socSetting(string $k) { return $GLOBALS['reg'][$k] ?? null; }
function socSettingPut(string $k, $v, bool $s = false): void { $GLOBALS['reg'][$k] = $v; }
function socFill(string $t, array $s, ?array $p, string $L): string { return strtr($t, ['{ville}' => $s['name']]); }
[, $D, $fPlan, $out] = $argv;
$seul = $argv[4] ?? ''; $seulShop = $argv[5] ?? '';
@mkdir($out, 0777, true);
require $D . '/src/visuel.php';
require $D . '/src/visuel_affiche.php';
$plan = json_decode((string) file_get_contents($fPlan), true, 512, JSON_THROW_ON_ERROR);
$photo = static function (int $id): array {
    static $c = [];
    if (isset($c[$id])) { return $c[$id]; }
    // photos/{id}.png : déjà détourée (detourer.py) ; sinon la photo de TF Buddy, que le moteur détoure.
    $png = __DIR__ . "/photos/$id.png"; $det = is_file($png);
    return $c[$id] = socVaImageDe(['detoure' => $det, 'img' => socVisImagePrete((string) file_get_contents($det ? $png : __DIR__ . "/photos/$id.webp"))]);
};
/**
 * « Le groupe » (Sam, 24/12/2026 : « refait » le post des viennoiseries, puis « sur tous les posts évite le noir ») : trois produits
 * détourés en grand, qui se chevauchent, les noms et les prix dessous. Place de chacun : gauche, centre, bas du produit, largeur.
 */
const GROUPE = [1610004 => [82, 806, 400, 240], 6700170 => [532, 806, 462, 840], 1610006 => [246, 968, 610, 540]];
function groupeSvg(array $d, ?array $logo, array $p): string
{
    $defs = ['<filter id="ombre" x="-20%" y="-20%" width="140%" height="150%"><feGaussianBlur in="SourceAlpha" stdDeviation="13"/><feOffset dy="14" result="b"/>'
        . '<feFlood flood-color="#5A3214" flood-opacity="0.38"/><feComposite in2="b" operator="in" result="o"/><feMerge><feMergeNode in="o"/><feMergeNode in="SourceGraphic"/></feMerge></filter>'];
    $o = [];
    socVaTete($o, $d, $logo, $p);
    socVaTitre($o, (string) $d['titre'], socVaAccroche($o, (string) $d['accroche'], $p), $p['accent']);
    foreach (GROUPE as $id => [$x, $sol, $w, $cx]) {
        $q = $d['groupe'][$id]; $im = socVaRogner($q['img']); $h = $w * $im['h'] / $im['w'];
        $o[] = '<g filter="url(#ombre)">' . socVaImageDans($defs, $im, true, false, $p, $x, $sol - $h, $w, $h, "g$id") . '</g>';
        $o[] = socVaTexte('Gotham Medium', 27, $p['accent'], 1034, $q['titre'], 0, $cx);
        $o[] = socVaTexte('Gotham Light', 27, $p['encre'], 1074, $q['prix'], 0, $cx);
    }
    $o[] = socVaBandeau((string) $d['bandeau'], 1130, $p);
    $o[] = socVaPied((array) $d['shop'], $p);
    return socVaFin($defs, $o);
}
$n = 0;
foreach ($plan['posts'] as $p) {
    if ($seul !== '' && $p['id'] !== $seul) { continue; }
    foreach ($plan['magasins'] as $m) {
        if ($seulShop !== '' && $m['id'] !== $seulShop) { continue; }
        $L = $m['langue']; $v = $p['visuel'][$L];
        $id0 = (int) $p['produits'][0];
        $prix = $plan['prix'][$m['id']][(string) $id0] . ' €';
        $d = ['shop' => ['id' => $m['id'], 'name' => $m['nom'], 'address' => $m['adresse'], 'phone' => $m['tel']], 'lang' => $L,
            'accroche' => $v['accroche'], 'titre' => $v['titre'], 'titreDeux' => true, 'sous' => '', 'pastille' => $prix, 'bandeau' => $v['bandeau'],
            'grand' => $prix, 'avant' => '', 'detail' => '', 'jour' => $p['jour'], 'position' => 'haut'];
        if ($p['mise'] === 'mot') { $d['mot'] = $v['bandeau']; $d['bandeau'] = ''; }
        if ($p['mise'] === 'selection') {
            $d['accrocheSel'] = $v['accroche']; $d['phraseSel'] = $v['titre']; $d['selection'] = [];
            foreach (array_slice($p['produits'], 0, 3) as $id) {   // trois au plus sur le visuel, tous dans la légende
                $im = $photo((int) $id);
                $d['selection'][] = ['titre' => $plan['produits'][(string) $id][$L], 'prix' => $plan['prix'][$m['id']][(string) $id] . ' €',
                    'img' => $im['produit'], 'detoure' => $im['produitDetoure'], 'trait' => false];
            }
        }
        if ($p['mise'] === 'groupe') {
            foreach ($p['produits'] as $id) {
                $d['groupe'][(int) $id] = ['titre' => $plan['produits'][(string) $id][$L], 'prix' => $plan['prix'][$m['id']][(string) $id] . ' €', 'img' => $photo((int) $id)['produit']];
            }
        }
        $d = $photo($id0) + $d;
        $svg = $p['mise'] === 'groupe' ? groupeSvg($d, socVaLogo($p['fond']), SOC_VA_FONDS[$p['fond']]) : socVaSvg($d, socVaLogo($p['fond']), $p['fond'], $p['mise']);
        // « Évite le noir » (Sam, 24/12/2026) : l'encre noire du fond Crème devient le brun de la marque.
        $img = socVisRendre(str_replace('fill="#232220"', 'fill="#6B4420"', $svg));
        file_put_contents("$out/{$p['id']}-{$m['id']}.jpg", base64_decode(substr($img, strpos($img, ',') + 1)));
        $n++;
    }
}
echo "$n visuels\n";
