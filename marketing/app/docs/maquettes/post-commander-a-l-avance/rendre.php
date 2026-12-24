<?php
// Les cinq posts « commander à l'avance » de Halle (24/12/2026), dessinés avec les briques du moteur du Marketing (visuel_affiche.php).
//   php rendre.php [dossier de sortie] [début du nom d'un post]
class HttpError extends Exception { public int $status; function __construct(int $c, string $m) { $this->status = $c; parent::__construct($m, $c); } }
function socMediaType(string $b): ?string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : null; }
function socNomDePage(string $nom): string { return trim($nom); }
function socSetting(string $k) { return $GLOBALS['reg'][$k] ?? null; }
function socSettingPut(string $k, $v, bool $s = false): void { $GLOBALS['reg'][$k] = $v; }
$S = __DIR__ . '/../../../api/social/src';
require "$S/visuel.php";
require "$S/visuel_affiche.php";

const BRUN = '#6B4420';   // jamais de noir sur un post (Sam, 24/12/2026)
// koeken : id TF Buddy => [gauche, bas, largeur], du fond vers l'avant. Les photos commencent sous la place de deux lignes de titre.
const POSTS = [
    '1-waarom' => ['fond' => 'creme', 'accroche' => 'Vers vraagt tijd', 'titre' => 'Waarom vooraf bestellen?', 'pastille' => '2,5 UUR',
        'gras' => 'Onze koffiekoeken rijzen ongeveer 2,5 uur.', 'fin' => 'Snel bijmaken lukt dus niet.',
        'koeken' => [1610006 => [110, 950, 860]]],
    '2-elke-nacht' => ['fond' => 'ruby', 'accroche' => 'Terwijl u slaapt', 'titre' => 'Elke nacht|plannen we onze productie',
        'gras' => 'Uw bestelling helpt ons goed te plannen.', 'fin' => 'Zo vindt iedereen waarvoor hij komt.',
        'koeken' => [1210003 => [84, 770, 500], 1210011 => [500, 780, 490], 1210005 => [270, 960, 560]]],
    '3-vijf-koffiekoeken' => ['fond' => 'creme', 'accroche' => 'Elke bestelling telt', 'titre' => 'Ook 5 koffiekoeken|maken een verschil',
        'gras' => 'Online bestellen kan tot 22 uur de avond voordien.', 'fin' => 'Wij werken toch ’s nachts.',
        'koeken' => [1610004 => [88, 790, 330], 6700170 => [650, 790, 340], 1610008 => [382, 762, 318], 1610006 => [96, 966, 496], 1610005 => [560, 966, 426]]],
    // Choisis par Sam parmi dix versions (« A1 et B2 », 24/12/2026) : un produit par visuel, deux au plus.
    '4-feestdagen' => ['fond' => 'abricot', 'accroche' => 'Ook met de feestdagen', 'titre' => 'We zijn open',
        'dates' => [['25', 'december'], ['1', 'januari']],
        'gras' => 'Alles kan besteld worden, ook voor die dagen.', 'fin' => 'In de webshop, in de winkel of telefonisch.',
        'koeken' => [1610004 => [640, 974, 236], 1610006 => [190, 974, 470]]],
    // « mixed » (Sam) : les dates de A1, le fond et le grand produit de B2 ; le produit entre les deux dates.
    '4-feestdagen-mix' => ['fond' => 'ruby', 'accroche' => 'Ook met de feestdagen', 'titre' => 'We zijn open',
        'dates' => [['25', 'december'], ['1', 'januari']], 'placesDates' => [216, 910, 770, 832], 'placeEn' => [790, 704, 58],
        'gras' => 'Alles kan besteld worden, ook voor die dagen.', 'fin' => 'In de webshop, in de winkel of telefonisch.',
        'koeken' => [1610004 => [364, 884, 374]]],
    '5-nieuwjaar' => ['fond' => 'ruby', 'accroche' => 'Bedankt voor uw vertrouwen', 'titre' => 'Open op 1 januari',
        'gras' => 'U kunt voor die dag alles bestellen.', 'fin' => 'In de webshop, in de winkel of telefonisch.',
        'koeken' => [1610004 => [308, 966, 464]]],
];
$out = $argv[1] ?? __DIR__ . '/visuels';
@mkdir($out, 0777, true);
$shop = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '02.779.97.64'];
foreach (POSTS as $nom => $q) {
    if (isset($argv[2]) && !str_starts_with($nom, $argv[2])) { continue; }
    $p = SOC_VA_FONDS[$q['fond']];
    $defs = ['<filter id="ombre" x="-20%" y="-20%" width="140%" height="150%"><feGaussianBlur in="SourceAlpha" stdDeviation="13"/><feOffset dy="14" result="b"/>'
        . '<feFlood flood-color="' . ($q['fond'] === 'ruby' ? '#4A0C15' : '#5A3214') . '" flood-opacity="' . ($q['fond'] === 'ruby' ? '0.6' : '0.38') . '"/><feComposite in2="b" operator="in" result="o"/><feMerge><feMergeNode in="o"/><feMergeNode in="SourceGraphic"/></feMerge></filter>'];
    $o = [];
    // Le logo néerlandais de Halle (en couleur : le fichier de Sam ; en blanc : la charte de la marque, p. 37) : « ZOET - ZOUT - ALTIJD MEE », le filet et « Halle » en font
    // partie. Il remplace le logo français, la ville et le petit filet de la tête commune ; jamais recomposé (charte, p. 58).
    socVaTete($o, ['shop' => ['name' => '']], null, $p);
    array_pop($o);
    $o[] = '<image x="350" y="70" width="380" height="115" preserveAspectRatio="xMidYMid meet" xlink:href="data:image/png;base64,'
        . base64_encode((string) file_get_contents(__DIR__ . '/logos/halle' . ($p['logoBlanc'] ? '-blanc' : '') . '.png')) . '"/>';
    $y = socVaAccroche($o, $q['accroche'], $p);
    $lignes = explode('|', $q['titre']);   // « | » : où couper un titre sur deux lignes (mêmes places que socVaTitre)
    if (count($lignes) === 1) { socVaTitre($o, $q['titre'], $y, $p['accent']); }
    else { foreach ($lignes as $i => $l) { $o[] = socVaTexte('GC VANK', 80, $p['accent'], $y + 76 + $i * 86, mb_strtoupper($l)); } }
    $image = static function (int $id): array {
        $png = __DIR__ . "/photos/$id.png"; $det = is_file($png);
        return socVaRogner(socVaImageDe(['detoure' => $det, 'img' => socVisImagePrete((string) file_get_contents($det ? $png : __DIR__ . "/photos/$id.webp"))])['produit']);
    };
    foreach ($q['koeken'] as $id => [$x, $bas, $w]) {
        $im = $image($id); $h = $w * $im['h'] / $im['w'];
        $o[] = '<g filter="url(#ombre)">' . socVaImageDans($defs, $im, true, false, $p, $x, $bas - $h, $w, $h, "k$id") . '</g>';
    }
    // placesDates : centre de la première date, de la seconde, ligne de base du jour, du mois.
    [$x1, $x2, $yJour, $yMois] = $q['placesDates'] ?? [310, 770, 650, 706];
    foreach ($q['dates'] ?? [] as $i => [$jour, $mois]) {
        $o[] = socVaTexte('GC VANK', 270, $p['accent'], $yJour, $jour, 0, $i ? $x2 : $x1);
        $o[] = socVaTexte('Gotham Medium', 40, $p['accent'], $yMois, $mois, 0, $i ? $x2 : $x1);
    }
    // « en » toujours écrit entre les deux dates : sans lui, on lirait « du 25/12 au 01/01 ».
    [$xEn, $yEn, $tEn] = $q['placeEn'] ?? [540, 584, 70];
    if (isset($q['dates'])) { $o[] = socVaTexte('Playwrite DE VA Light', $tEn, $p['accent'], $yEn, 'en', 0, $xEn); }
    if (isset($q['pastille'])) { $o[] = socVaPastille(880, 520, $q['pastille'], $p); }
    $o[] = socVaTexte('Gotham Medium', 32, $p['accent'], 1040, $q['gras']);
    $o[] = socVaTexte('Gotham Light', 27, $p['encre'], 1088, $q['fin']);
    $o[] = socVaBandeau('webshop.atelierby.be', 1130, $p);
    $o[] = socVaPied($shop, $p);
    $img = socVisRendre(str_replace('fill="#232220"', 'fill="' . BRUN . '"', socVaFin($defs, $o)));
    file_put_contents("$out/$nom.jpg", base64_decode(substr($img, strpos($img, ',') + 1)));
}
