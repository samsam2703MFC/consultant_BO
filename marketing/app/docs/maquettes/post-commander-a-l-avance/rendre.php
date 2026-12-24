<?php
// Les quatre posts « commander à l'avance » de Halle (24/12/2026), dessinés avec les briques du moteur du Marketing (visuel_affiche.php).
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
    '4-feestdagen' => ['fond' => 'abricot', 'accroche' => 'Bedankt voor uw vertrouwen', 'titre' => 'Open op 25 december|en 1 januari',
        'gras' => 'U kunt voor die dagen alles bestellen.', 'fin' => 'In de webshop, in de winkel of telefonisch.',
        'koeken' => [6700154 => [90, 930, 520], 6700139 => [520, 964, 470]]],
    // « changer le 4 » (Sam, 24/12/2026) : trois autres versions, au choix.
    '4a-dates' => ['fond' => 'abricot', 'accroche' => 'Ook met de feestdagen', 'titre' => 'We zijn open',
        'dates' => [['25', 'december'], ['1', 'januari']],
        'gras' => 'Alles kan besteld worden, ook voor die dagen.', 'fin' => 'In de webshop, in de winkel of telefonisch.',
        'koeken' => [6700154 => [408, 972, 270], 1610006 => [96, 966, 330], 6700139 => [690, 978, 280]]],
    '4b-gateau' => ['fond' => 'ruby', 'accroche' => 'Bedankt voor uw vertrouwen', 'titre' => 'Open op 25 december|en 1 januari',
        'gras' => 'U kunt voor die dagen alles bestellen.', 'fin' => 'In de webshop, in de winkel of telefonisch.',
        'koeken' => [6700154 => [245, 966, 590]]],
    '4c-rayon' => ['fond' => 'abricot', 'accroche' => 'Samen zorgen we ervoor', 'titre' => 'Niemand voor|een leeg rek',
        'gras' => 'Bestel vooraf, ook voor 25 december en 1 januari.', 'fin' => 'We zijn die dagen open.',
        'koeken' => [1210003 => [90, 712, 330], 1210011 => [376, 712, 330], 1210005 => [662, 712, 330],
            1610004 => [96, 966, 218], 1610008 => [320, 966, 216], 6700170 => [540, 966, 228], 1610005 => [764, 966, 232]]],
    // « encore 2 autres, avec des produits type viennoiserie, baguette et pain, tu peux en faire 3 » (Sam, 24/12/2026).
    // tournes : [id, centre x, centre y, largeur, angle], posés derrière les koeken.
    '4d-table' => ['fond' => 'creme', 'accroche' => 'Bedankt voor uw vertrouwen', 'titre' => 'Open op 25 december|en 1 januari',
        'gras' => 'Brood, stokbrood en koffiekoeken.', 'fin' => 'Alles kan besteld worden, ook voor die dagen.',
        'tournes' => [[1300003, 214, 716, 385, -70], [1300023, 872, 690, 300, -8]],
        'koeken' => [1200002 => [276, 806, 276], 1200003 => [520, 812, 290], 1610004 => [104, 972, 262], 1610006 => [330, 976, 420], 6700170 => [716, 972, 270]]],
    '4e-dates' => ['fond' => 'abricot', 'accroche' => 'Ook met de feestdagen', 'titre' => 'We zijn open',
        'dates' => [['25', 'december'], ['1', 'januari']],
        'gras' => 'Bestel uw brood, stokbrood en koffiekoeken.', 'fin' => 'In de webshop, in de winkel of telefonisch.',
        'tournes' => [[1300003, 560, 828, 590, 47]],
        'koeken' => [1200003 => [92, 980, 214], 1200006 => [296, 984, 268], 1610004 => [556, 982, 176], 1610006 => [716, 984, 270]]],
    '4f-trio' => ['fond' => 'ruby', 'accroche' => 'Bedankt voor uw vertrouwen', 'titre' => 'Open op 25 december|en 1 januari',
        'noms' => [[230, 'Brood'], [540, 'Stokbrood'], [850, 'Koffiekoeken']],
        'gras' => 'U kunt voor die dagen alles bestellen.', 'fin' => 'In de webshop, in de winkel of telefonisch.',
        'tournes' => [[1300003, 492, 692, 300, -50], [1300023, 590, 692, 245, -26]],
        'koeken' => [1200002 => [122, 698, 218], 1200003 => [112, 908, 232], 1610004 => [742, 706, 222], 1610006 => [692, 906, 322]]],
    // « style a et b mais je préfère un produit, max 2 par photo » (Sam, 24/12/2026).
    '4g-dates-koffiekoeken' => ['fond' => 'abricot', 'accroche' => 'Ook met de feestdagen', 'titre' => 'We zijn open',
        'dates' => [['25', 'december'], ['1', 'januari']],
        'gras' => 'Alles kan besteld worden, ook voor die dagen.', 'fin' => 'In de webshop, in de winkel of telefonisch.',
        'koeken' => [1610004 => [640, 974, 236], 1610006 => [190, 974, 470]]],
    '4h-dates-stokbrood' => ['fond' => 'abricot', 'accroche' => 'Ook met de feestdagen', 'titre' => 'We zijn open',
        'dates' => [['25', 'december'], ['1', 'januari']],
        'gras' => 'Alles kan besteld worden, ook voor die dagen.', 'fin' => 'In de webshop, in de winkel of telefonisch.',
        'tournes' => [[1300003, 540, 852, 570, 47]], 'koeken' => []],
    '4i-brood' => ['fond' => 'ruby', 'accroche' => 'Bedankt voor uw vertrouwen', 'titre' => 'Open op 25 december|en 1 januari',
        'gras' => 'U kunt voor die dagen alles bestellen.', 'fin' => 'In de webshop, in de winkel of telefonisch.',
        'koeken' => [1200003 => [322, 966, 436]]],
    '4j-chocoladekoek' => ['fond' => 'ruby', 'accroche' => 'Bedankt voor uw vertrouwen', 'titre' => 'Open op 25 december|en 1 januari',
        'gras' => 'U kunt voor die dagen alles bestellen.', 'fin' => 'In de webshop, in de winkel of telefonisch.',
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
    socVaTete($o, ['shop' => $shop], socVaLogo($q['fond']), $p);
    $y = socVaAccroche($o, $q['accroche'], $p);
    $lignes = explode('|', $q['titre']);   // « | » : où couper un titre sur deux lignes (mêmes places que socVaTitre)
    if (count($lignes) === 1) { socVaTitre($o, $q['titre'], $y, $p['accent']); }
    else { foreach ($lignes as $i => $l) { $o[] = socVaTexte('GC VANK', 80, $p['accent'], $y + 76 + $i * 86, mb_strtoupper($l)); } }
    $image = static function (int $id): array {
        $png = __DIR__ . "/photos/$id.png"; $det = is_file($png);
        return socVaRogner(socVaImageDe(['detoure' => $det, 'img' => socVisImagePrete((string) file_get_contents($det ? $png : __DIR__ . "/photos/$id.webp"))])['produit']);
    };
    foreach ($q['tournes'] ?? [] as $i => [$id, $cx, $cy, $w, $angle]) {
        $im = $image($id); $h = $w * $im['h'] / $im['w'];
        $o[] = '<g filter="url(#ombre)"><g transform="rotate(' . $angle . " $cx $cy)\">" . socVaImageDans($defs, $im, true, false, $p, $cx - $w / 2, $cy - $h / 2, $w, $h, "t$i") . '</g></g>';
    }
    foreach ($q['koeken'] as $id => [$x, $bas, $w]) {
        $im = $image($id); $h = $w * $im['h'] / $im['w'];
        $o[] = '<g filter="url(#ombre)">' . socVaImageDans($defs, $im, true, false, $p, $x, $bas - $h, $w, $h, "k$id") . '</g>';
    }
    foreach ($q['noms'] ?? [] as [$x, $nomProduit]) { $o[] = socVaTexte('Gotham Medium', 30, $p['accent'], 966, $nomProduit, 0, $x); }
    foreach ($q['dates'] ?? [] as $i => [$jour, $mois]) {
        $o[] = socVaTexte('GC VANK', 270, $p['accent'], 650, $jour, 0, 310 + $i * 460);
        $o[] = socVaTexte('Gotham Medium', 40, $p['accent'], 706, $mois, 0, 310 + $i * 460);
    }
    if (isset($q['dates'])) { $o[] = socVaTexte('Playwrite DE VA Light', 70, $p['accent'], 584, 'en'); }
    if (isset($q['pastille'])) { $o[] = socVaPastille(880, 520, $q['pastille'], $p); }
    $o[] = socVaTexte('Gotham Medium', 32, $p['accent'], 1040, $q['gras']);
    $o[] = socVaTexte('Gotham Light', 27, $p['encre'], 1088, $q['fin']);
    $o[] = socVaBandeau('webshop.atelierby.be', 1130, $p);
    $o[] = socVaPied($shop, $p);
    $img = socVisRendre(str_replace('fill="#232220"', 'fill="' . BRUN . '"', socVaFin($defs, $o)));
    file_put_contents("$out/$nom.jpg", base64_decode(substr($img, strpos($img, ',') + 1)));
}
