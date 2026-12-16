<?php
// Maquette « cm-message-visuel » (16/12/2026) : le post du message du magasin, dessiné par le VRAI moteur du Marketing
// (socVaPost, socVaDonnees, socVaSvg), sur la photo de la bûche chocolat. Rien n'est lu en ligne, rien n'est écrit
// ailleurs que dans <sortie>.
//   avant.jpg      : ce qui est dessiné aujourd'hui (sfAnProposition : la Vitrine, le Crème, l'accroche du modèle, le nom du produit).
//   vitrine.jpg, mot.jpg, rdv.jpg : la même phrase de Trooper dans les trois mises en page proposées.
//   php panel/docs/maquettes/cm-message-visuel/banc/rendre.php marketing/app/api/social <sortie>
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
// La constante du texte d'une sélection (assistant.php), que sfModelesDefaut lit : reprise telle quelle, sans charger l'API.
$src = (string) file_get_contents($D . '/src/assistant.php');
if (preg_match('/^const SF_CM_TEXTE_SELECTION = \[.*?^\];/ms', $src, $m)) { eval($m[0]); }
require $D . '/src/visuel.php';
require_once $D . '/src/franchise.php';
require $D . '/src/visuel_affiche.php';
$tpls = []; foreach (sfModelesDefaut() as $t) { $tpls[$t['id']] = $t; }
$tpl = $tpls['fp-produit'];
// Corbais, comme sur la capture de Sam (16/12/2026) : l'adresse et les heures que son visuel montre.
$shop = ['id' => '2', 'name' => 'Corbais', 'address' => 'Grand Route 20, 1435 Corbais', 'phone' => '', 'hours' => 'de 6 h à 18 h 30', 'hoursNl' => ''];
$prod = ['id' => 'buche-choco', 'name' => 'Bûche Chocolat - 4/6 personnes', 'price' => '24,90'];
$photo = ['img' => socVisImagePrete((string) file_get_contents($IMG . 'buche-choco.png'))];
$n = ['jour' => '2026-12-18'];
$ecrire = static function (string $f, string $data) use ($out): void { file_put_contents("$out/$f.jpg", base64_decode(substr($data, strpos($data, ',') + 1))); };

// Aujourd'hui : ce que l'étape « apercu » dessine (sfAnProposition) — le message n'est pas sur l'image.
$ecrire('avant', socVaPost($shop, $tpl, $prod, $n, 'fr', $photo, 'creme', 'vitrine'));

// La phrase de Trooper (le « titre du visuel » d'annonces_boutique.php, 60 caractères au plus, sans prix) et son bandeau.
$phrase = 'Nos bûches sont en magasin dès vendredi';
$bandeau = 'Dès le vendredi 18 décembre · ouvert de 6 h à 18 h 30';
$base = socVaImageDe($photo) + socVaDonnees($shop, $tpl, $prod, $n, 'fr');
$court = 'Bûche chocolat';   // le nom du produit, en accroche manuscrite (sans « 4/6 personnes »)

// 1. Vitrine : la phrase en titre, le produit en accroche, la photo et le prix à leur place, le bandeau du message.
$d = $base; $d['accroche'] = $court; $d['titre'] = $phrase; $d['bandeau'] = $bandeau;
$ecrire('vitrine', socVisRendre(socVaSvg($d, socVaLogo('creme'), 'creme', 'vitrine')));

// 2. Le mot du boulanger : la phrase en grand (manuscrite), le produit en petit, signé par l'équipe du magasin.
// Proposé au code : « » » ne part jamais seul à la ligne (aujourd'hui il le peut) : le dernier mot descend avec lui.
// Le banc le montre en redessinant socVaSvgMot avec ce seul changement (socVaSvgMotBanc, plus bas).
$d = $base; $d['mot'] = $phrase; $d['titre'] = $court;
$ecrire('mot', socVisRendre(socVaSvgMotBanc($d, socVaLogo('abricot'), SOC_VA_FONDS['abricot'])));

// 3. Le rendez-vous : la phrase en titre, le jour en capitales, les heures en grand, le produit, « À très vite ».
$d = $base; $d['accroche'] = $court; $d['titre'] = $phrase; $d['periode'] = 'Dès le vendredi 18 décembre';
$ecrire('rdv', socVisRendre(socVaSvg($d, socVaLogo('noir'), 'noir', 'rdv')));

echo count(glob("$out/*.jpg")), " visuels\n";

/** socVaSvgMot du Marketing, où « » » ne reste jamais seul sur sa ligne (le seul changement proposé). */
function socVaSvgMotBanc(array $d, ?array $logo, array $p): string
{
    $defs = []; $o = [];
    socVaTete($o, $d, $logo, $p, false);
    $mot = '« ' . trim((string) ($d['mot'] ?? '')) . ' »';
    $t = 76; $lignes = socVisLignes('script', $t, $mot, 860, 9);
    while (count($lignes) > 4 && $t > 52) { $t -= 6; $lignes = socVisLignes('script', $t, $mot, 860, 5); }
    $n = count($lignes);
    if ($n > 1 && $lignes[$n - 1] === '»' && ($k = mb_strrpos($lignes[$n - 2], ' ')) !== false) {
        $lignes[$n - 1] = mb_substr($lignes[$n - 2], $k + 1) . ' »';
        $lignes[$n - 2] = mb_substr($lignes[$n - 2], 0, $k);
    }
    $y = 300.0;
    foreach ($lignes as $i => $l) { $o[] = socVaTexteG('Playwrite DE VA Light', $t, $p['accent'], 110, $y + $t + $i * $t * 1.38, $l); }
    $y += $t + (count($lignes) - 1) * $t * 1.38 + 70;
    $sig = trim((string) ($d['signature'] ?? ''));
    if ($sig !== '') { $o[] = socVaTexteG('Gotham Medium', 24, $p['encre'], 110, $y, mb_strtoupper($sig), 3.4); }
    $haut = max($y + 50, 860.0);
    $o[] = socVaAvecCadeau($defs, $d, $p, 560, $haut, 450, 1230 - $haut, $d['produit'], !empty($d['produitDetoure']), !empty($d['produitTrait']), false);
    $nom = socVisLignes('display', 70, mb_strtoupper(trim((string) ($d['titre'] ?? ''))), 430, 3);
    $ny = $haut + max(40, (1230 - $haut - count($nom) * 68) / 2) + 60;
    foreach ($nom as $i => $l) { $o[] = socVaTexteG('GC VANK', 70, $p['accent'], 110, $ny + $i * 68, $l); }
    $o[] = socVaPied((array) ($d['shop'] ?? []), $p);
    return socVaFin($defs, $o);
}
