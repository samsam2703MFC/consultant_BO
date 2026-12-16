<?php
// Maquette « cm-message-visuel », le CODE (16/12/2026, « Coder la maquette ») : les trois mises en page telles que le
// Marketing les dessine désormais (socVaPost avec `$n['annonce']`, comme sfAnApercu et sfAbPrete), sur la bûche de Corbais.
// Rien n'est lu en ligne, rien n'est écrit ailleurs que dans <sortie> (code-vitrine.jpg, code-mot.jpg, code-rdv.jpg,
// code-vitrine-1ligne.jpg : une phrase d'une ligne, la photo à la même place).
//   php panel/docs/maquettes/cm-message-visuel/banc/rendre_code.php marketing/app/api/social <sortie>
class HttpError extends Exception { public int $status; function __construct(int $c, string $m) { $this->status = $c; parent::__construct($m, $c); } }
function socMediaType(string $b): ?string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : null; }
function socNomDePage(string $nom): string { $n = trim((string) preg_replace("/^l['’]\s*atelier\s+by\b\s*[-–—·:]?\s*/iu", '', trim($nom))); return $n !== '' ? $n : trim($nom); }
$GLOBALS['reg'] = [];
function socSetting(string $k) { return $GLOBALS['reg'][$k] ?? null; }
function socSettingPut(string $k, $v, bool $s = false): void { $GLOBALS['reg'][$k] = $v; }
function socFill(string $t, array $s, ?array $p, string $L): string { return strtr($t, ['{ville}' => $s['name']]); }
[, $D, $out] = $argv;
$IMG = __DIR__ . '/../../posts-gabarits/img/';
@mkdir($out, 0777, true);
$src = (string) file_get_contents($D . '/src/assistant.php');
if (preg_match('/^const SF_CM_TEXTE_SELECTION = \[.*?^\];/ms', $src, $m)) { eval($m[0]); }
require $D . '/src/visuel.php';
require_once $D . '/src/franchise.php';
require $D . '/src/visuel_affiche.php';
$tpls = []; foreach (sfModelesDefaut() as $t) { $tpls[$t['id']] = $t; }
$tpl = $tpls['fp-produit'];
$shop = ['id' => '2', 'name' => 'Corbais', 'address' => 'Grand Route 20, 1435 Corbais', 'phone' => '', 'hours' => 'de 6 h à 18 h 30', 'hoursNl' => ''];
$prod = ['id' => 'buche-choco', 'name' => 'Bûche Chocolat - 4/6 personnes', 'price' => '24,90'];
$photo = ['img' => socVisImagePrete((string) file_get_contents($IMG . 'buche-choco.png'))];
$ecrire = static function (string $f, string $data) use ($out): void { file_put_contents("$out/$f.jpg", base64_decode(substr($data, strpos($data, ',') + 1))); };
$annonce = ['titre' => 'Nos bûches sont en magasin dès vendredi', 'bandeau' => 'Dès le vendredi 18 décembre'];
foreach (['vitrine', 'mot', 'rdv'] as $mise) {
    $ecrire('code-' . $mise, socVaPost($shop, $tpl, $prod, ['jour' => '2026-12-18', 'annonce' => $annonce], 'fr', $photo, socVaMiseFond($mise), $mise));
}
$ecrire('code-vitrine-1ligne', socVaPost($shop, $tpl, $prod, ['jour' => '2026-12-18', 'annonce' => ['titre' => 'Nos bûches sont là', 'bandeau' => 'Dès le vendredi 18 décembre']], 'fr', $photo, 'creme', 'vitrine'));
echo count(glob("$out/code-*.jpg")), " visuels\n";
