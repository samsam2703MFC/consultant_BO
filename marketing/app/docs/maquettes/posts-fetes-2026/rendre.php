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
        $d = $photo($id0) + $d;
        $img = socVisRendre(socVaSvg($d, socVaLogo($p['fond']), $p['fond'], $p['mise']));
        file_put_contents("$out/{$p['id']}-{$m['id']}.jpg", base64_decode(substr($img, strpos($img, ',') + 1)));
        $n++;
    }
}
echo "$n visuels\n";
