<?php
// Le post « commander à l'avance » de Halle (24/12/2026), dessiné avec les briques du moteur du Marketing (visuel_affiche.php).
//   php rendre.php [sortie.jpg]
class HttpError extends Exception { public int $status; function __construct(int $c, string $m) { $this->status = $c; parent::__construct($m, $c); } }
function socMediaType(string $b): ?string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : null; }
function socNomDePage(string $nom): string { return trim($nom); }
function socSetting(string $k) { return $GLOBALS['reg'][$k] ?? null; }
function socSettingPut(string $k, $v, bool $s = false): void { $GLOBALS['reg'][$k] = $v; }
$S = __DIR__ . '/../../../api/social/src';
require "$S/visuel.php";
require "$S/visuel_affiche.php";

const BRUN = '#6B4420';   // jamais de noir sur un post (Sam, 24/12/2026)
// Cinq koffiekoeken, comme le dit la phrase. id TF Buddy : gauche, bas, largeur (ordre : du fond vers l'avant).
const KOEKEN = [
    1610004 => [88, 782, 336],    // Chocoladekoek
    6700170 => [650, 782, 346],   // Boterkoek
    1610008 => [382, 752, 322],   // Bolus
    1610006 => [96, 962, 500],   // Croissant
    1610005 => [560, 962, 430],   // Acht
];
$p = SOC_VA_FONDS['creme'];
$d = ['shop' => ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '02.779.97.64']];
$defs = ['<filter id="ombre" x="-20%" y="-20%" width="140%" height="150%"><feGaussianBlur in="SourceAlpha" stdDeviation="13"/><feOffset dy="14" result="b"/>'
    . '<feFlood flood-color="#5A3214" flood-opacity="0.38"/><feComposite in2="b" operator="in" result="o"/><feMerge><feMergeNode in="o"/><feMergeNode in="SourceGraphic"/></feMerge></filter>'];
$o = [];
socVaTete($o, $d, socVaLogo('creme'), $p);
socVaTitre($o, 'Bestel uw koffiekoeken vooraf', socVaAccroche($o, 'Vers vraagt tijd', $p), $p['accent']);
foreach (KOEKEN as $id => [$x, $bas, $w]) {
    $im = socVaRogner(socVaImageDe(['detoure' => true, 'img' => socVisImagePrete((string) file_get_contents(__DIR__ . "/photos/$id.png"))])['produit']);
    $h = $w * $im['h'] / $im['w'];
    $o[] = '<g filter="url(#ombre)">' . socVaImageDans($defs, $im, true, false, $p, $x, $bas - $h, $w, $h, "k$id") . '</g>';
}
$o[] = socVaTexte('Gotham Medium', 32, $p['accent'], 1040, 'Ook 5 koffiekoeken maken een verschil.');
$o[] = socVaTexte('Gotham Light', 27, BRUN, 1088, 'Online bestellen kan tot 22 uur de avond voordien.');
$o[] = socVaBandeau('webshop.atelierby.be', 1130, $p);
$o[] = socVaPied($d['shop'], $p);
$img = socVisRendre(str_replace('fill="#232220"', 'fill="' . BRUN . '"', socVaFin($defs, $o)));
file_put_contents($argv[1] ?? __DIR__ . '/visuel-halle.jpg', base64_decode(substr($img, strpos($img, ',') + 1)));
