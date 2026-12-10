<?php
declare(strict_types=1);

/**
 * Le visuel d'un post de l'Assistant IA, au dessin de Trooper (10/12/2026, Sam : « la qualité des visuels des posts
 * réalisés est moins bonne dans l'assistant IA que dans Trooper », puis, devant la maquette consultant_BO
 * panel/docs/maquettes/posts-visuels-trooper : « Coder A en 4:5 »).
 *
 * C'est la famille des modèles produit-4x5 et annonce-4x5 de Troop (trooper/visuel/modeles), dessinée ici par des
 * règles, sans modèle d'IA : gratuit et toujours le même pour les mêmes données. 1080 × 1350, fond Crème, cadre Ruby, le
 * logo, le nom de la boutique sous un filet, une accroche manuscrite (celle du modèle de post), le titre en Vank, le
 * produit en grand et DÉTOURÉ (sa photo du webshop, le fond uni retiré ici par GD, comme tr_visuel_detourer de Troop),
 * le prix ou la promotion dans la pastille Ruby, un bandeau Abricot (la période, sinon « en vitrine » et les horaires),
 * l'adresse de la boutique en pied. Sans produit (un événement) : la phrase, l'heure qu'elle cite en grand, et la façade
 * de la boutique, lue sur la landing (réglage `landing_url`, comme Troop), sinon l'illustration de saison.
 *
 * Seuls les posts de l'agent passent ici (sfAbVisuel). « Créer un post » de l'espace boutique garde le dessin de son
 * modèle (visuel.php, le même que le canevas de l'écran). Le prix, la remise, l'offre et les dates viennent du serveur,
 * jamais d'un modèle d'IA ni du navigateur.
 */

const SOC_VA_DIM = [1080, 1350];
const SOC_VA_RUBY = '#8D1D2C';
const SOC_VA_ABRICOT = '#F2C9A0';
const SOC_VA_BRUN = '#6B4420';
const SOC_VA_PIED = '#78554B';
const SOC_VA_ENCRE = '#232220';
/** La largeur utile dans le cadre (le cadre est à 30 px du bord, le texte à 90). */
const SOC_VA_LARGEUR = 900;
/** Le détourage travaille sur une image de cette largeur au plus (le produit est dessiné à 920 px au plus). */
const SOC_VA_DETOURAGE_MAX = 900;
/** Quatre coins qui s'écartent de plus que cela (sur un canal) : la photo n'a pas un fond uni, elle n'est pas détourée. */
const SOC_VA_COINS_ECART = 14;

/** Les offres livrées avec les modèles, dites en néerlandais sur la pastille d'une boutique flamande ; une autre reste telle quelle. */
const SOC_VA_OFFRES_NL = ['1 acheté = 1 offert' => '1 gekocht = 1 gratis'];

const SOC_VA_TEXTES = [
    'fr' => ['vitrine' => 'En vitrine', 'ouvert' => 'Ouvert', 'auLieu' => '%s € au lieu de %s €', 'piece' => '%s € la pièce', 'promo' => 'au lieu de %s €',
        'bientot' => 'À très vite en boutique', 'du' => 'Du %s au %s', 'le' => 'Le %s',
        'jours' => ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'],
        'mois' => ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']],
    'nl' => ['vitrine' => 'In de etalage', 'ouvert' => 'Open', 'auLieu' => '%s € i.p.v. %s €', 'piece' => '%s € per stuk', 'promo' => 'i.p.v. %s €',
        'bientot' => 'Tot snel in de winkel', 'du' => 'Van %s tot %s', 'le' => 'Op %s',
        'jours' => ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'],
        'mois' => ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december']],
];

/* --- les données du dessin ----------------------------------------------------------------------------------------- */

/** « 19.9 » ou « 19,90 » → 19.9 ; illisible → null. */
function socVaNombre(mixed $v): ?float
{
    if ($v === null || $v === '') { return null; }
    $s = str_replace([' ', ','], ['', '.'], (string) $v);
    return is_numeric($s) && (float) $s > 0 ? (float) $s : null;
}

function socVaPrix(float $v): string
{
    return number_format($v, 2, ',', '');
}

/** Un jour « AAAA-MM-JJ » en toutes lettres : « lundi 14 décembre », sans le mois s'il est dit plus loin. */
function socVaJour(string $iso, string $L, bool $mois = true): string
{
    $t = strtotime($iso);
    if ($t === false) { return ''; }
    $x = SOC_VA_TEXTES[$L];
    return $x['jours'][(int) date('w', $t)] . ' ' . (int) date('j', $t) . ($mois ? ' ' . $x['mois'][(int) date('n', $t) - 1] : '');
}

/** La période d'une promotion : « Du lundi 14 au dimanche 20 décembre », « Le mardi 15 décembre ». */
function socVaPeriode(?string $du, ?string $au, string $L): string
{
    $x = SOC_VA_TEXTES[$L];
    if (!$du || !$au) { return ''; }
    if ($du === $au) { return sprintf($x['le'], socVaJour($du, $L)); }
    $memeMois = substr($du, 0, 7) === substr($au, 0, 7);
    return sprintf($x['du'], socVaJour($du, $L, !$memeMois), socVaJour($au, $L));
}

/** Les heures qu'une phrase cite (« dès 11h », « de 10 h 30 à 16 h ») : deux au plus, « 11:00 ». */
function socVaHeures(string $phrase): array
{
    preg_match_all('/(?<![\d,.:])([01]?\d|2[0-3])\s*(?:h|u|:)\s*([0-5]\d)?(?![\d])/iu', $phrase, $m, PREG_SET_ORDER);
    $out = [];
    foreach ($m as $x) {
        $h = sprintf('%02d:%02d', (int) $x[1], (int) ($x[2] ?? 0));
        if (!in_array($h, $out, true)) { $out[] = $h; }
    }
    return array_slice($out, 0, 2);
}

/** La largeur d'un texte en capitales espacées. */
function socVaLargeur(string $police, float $taille, string $texte, float $espacement = 0.0): float
{
    return socVisLargeur($police, $taille, $texte, $espacement);
}

/** La plus grande taille (de `max` à `min`) où le texte tient sur une ligne ; null s'il ne tient pas même à `min`. */
function socVaTaille(string $police, string $texte, float $max, float $min, float $largeur, float $espacement = 0.0): ?float
{
    for ($t = $max; $t >= $min; $t -= 2) {
        if (socVaLargeur($police, $t, $texte, $espacement) <= $largeur) { return $t; }
    }
    return null;
}

/* --- le détourage : tr_visuel_detourer de Troop -------------------------------------------------------------------- */

/**
 * La photo d'un produit sur fond uni (le gris du webshop) : ce fond devient transparent, en fondu sur les bords. Une
 * image déjà transparente aux coins est rendue telle quelle ; une photo dont les coins ne sont pas d'une même couleur
 * (un décor, une table) n'est pas détourée : null, elle sera posée dans un cadre arrondi.
 */
function socVaDetourer(array $img): ?array
{
    if (!function_exists('imagecreatefromstring')) { return null; }
    if (!preg_match('#^data:image/(png|jpeg);base64,#', (string) $img['data'], $m)) { return null; }
    $im = @imagecreatefromstring((string) base64_decode(substr((string) $img['data'], strlen($m[0])), true));
    if ($im === false) { return null; }
    if (imagesx($im) > SOC_VA_DETOURAGE_MAX) { $p = imagescale($im, SOC_VA_DETOURAGE_MAX, -1, IMG_BICUBIC); if ($p !== false) { imagedestroy($im); $im = $p; } }
    if (!imageistruecolor($im)) { imagepalettetotruecolor($im); }
    $w = imagesx($im); $h = imagesy($im);
    if ($w < 8 || $h < 8) { imagedestroy($im); return null; }
    $coins = [];
    foreach ([[2, 2], [$w - 3, 2], [2, $h - 3], [$w - 3, $h - 3]] as [$x, $y]) { $coins[] = imagecolorat($im, $x, $y); }
    // Déjà transparente aux coins (une illustration, une photo déjà détourée) : telle quelle.
    if (min(array_map(static fn (int $c): int => ($c >> 24) & 127, $coins)) >= 100) { imagedestroy($im); return $img; }
    $rgb = static fn (int $v): array => [($v >> 16) & 255, ($v >> 8) & 255, $v & 255];
    $cs = array_map($rgb, $coins);
    $fond = [];
    for ($k = 0; $k < 3; $k++) {
        $v = array_column($cs, $k);
        if (max($v) - min($v) > SOC_VA_COINS_ECART) { imagedestroy($im); return null; }
        sort($v);
        $fond[$k] = ($v[1] + $v[2]) / 2;
    }
    $out = imagecreatetruecolor($w, $h);
    imagealphablending($out, false); imagesavealpha($out, true);
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            [$r, $g, $b] = $rgb(imagecolorat($im, $x, $y));
            $d = max(abs($r - $fond[0]), abs($g - $fond[1]), abs($b - $fond[2]));
            $a = $d <= 10 ? 127 : ($d >= 42 ? 0 : (int) round(127 * (42 - $d) / 32));
            imagesetpixel($out, $x, $y, ($a << 24) | ($r << 16) | ($g << 8) | $b);
        }
    }
    imagedestroy($im);
    ob_start(); imagepng($out, null, 6); $png = (string) ob_get_clean();
    imagedestroy($out);
    return ['data' => 'data:image/png;base64,' . base64_encode($png), 'w' => $w, 'h' => $h];
}

/* --- la façade de la boutique : la landing, comme Troop ------------------------------------------------------------- */

final class SocVaLanding
{
    /** @var null|callable(string $url): array{0:int,1:string} — remplacé par la recette */
    public static $transport = null;

    /** L'adresse de la landing : le réglage `landing_url`, sinon celle du serveur (comme TROOPER_LANDING_URL de Troop). */
    public static function base(): string
    {
        return rtrim((string) (socSetting('landing_url') ?: 'http://127.0.0.1/landing'), '/');
    }

    /** GET → [code, corps]. Une adresse du réglage, jamais une adresse venue d'une requête. */
    public static function lire(string $url): array
    {
        if (self::$transport) { return (self::$transport)($url); }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_MAXFILESIZE => SOC_VIS_IMAGE_MAX]);
        $r = curl_exec($ch);
        $code = $r === false ? 0 : (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, $r === false ? '' : (string) $r];
    }
}

/**
 * L'illustration de la façade d'une boutique (`shops[].illus` de la landing, `img/uploads/….webp`), prête et détourée ;
 * null si la landing ne répond pas ou ne la connaît pas. La liste est gardée un jour (`landing_facades`).
 */
function socVaFacade(string $shopId): ?array
{
    $base = SocVaLanding::base();
    $c = socSetting('landing_facades');
    if (!is_array($c) || ($c['base'] ?? '') !== $base || ($c['le'] ?? 0) < time() - 86400) {
        try {
            [$code, $corps] = SocVaLanding::lire($base . '/lp_api.php?r=shops');
            $j = $code === 200 ? json_decode($corps, true) : null;
            if (!is_array($j)) { return null; }
            $carte = [];
            foreach ((array) (array_is_list($j) ? $j : ($j['shops'] ?? [])) as $s) {
                $illus = (string) ($s['illus'] ?? '');
                if (is_array($s) && isset($s['id']) && preg_match('#^img/[\w/.-]+\.(webp|png|jpe?g)$#i', $illus) && !str_contains($illus, '..')) { $carte[(string) $s['id']] = $illus; }
            }
            $c = ['base' => $base, 'le' => time(), 'carte' => $carte];
            socSettingPut('landing_facades', $c, false);
        } catch (Throwable $e) { return null; }
    }
    $illus = (string) ($c['carte'][$shopId] ?? '');
    if ($illus === '') { return null; }
    try {
        [$code, $octets] = SocVaLanding::lire($base . '/' . $illus);
        if ($code !== 200 || $octets === '' || strlen($octets) > SOC_VIS_IMAGE_MAX) { return null; }
        $img = socVisImagePrete($octets);
        return socVaDetourer($img) ?? $img;
    } catch (Throwable $e) { return null; }
}

/** L'illustration de saison du design system (`img/illus/seasonal/`), pour un événement sans façade. */
function socVaSaison(string $jour): ?array
{
    $md = (int) date('nd', strtotime($jour) ?: time());
    $f = match (true) {
        $md <= 131 => 'epiphany-galette-des-rois', $md <= 214 => 'valentines-day-range', $md <= 315 => 'winter-range',
        $md <= 420 => 'easter-range', $md <= 515 => 'mothers-day-range', $md <= 620 => 'spring-range', $md <= 831 => 'summer-range',
        $md <= 1115 => 'autumn-range', $md <= 1206 => 'saint-nicholas-range', default => 'christmas-new-year-range',
    };
    try { $img = socVisImage("img/illus/seasonal/$f.png"); }
    catch (Throwable $e) { return null; }
    return socVaDetourer($img) ?? $img;
}

/* --- le dessin ------------------------------------------------------------------------------------------------------ */

/** Un texte centré (SVG), à la police nommée (les familles de public/fonts, lues par fontconfig au rendu). */
function socVaTexte(string $famille, float $taille, string $couleur, float $y, string $texte, float $espacement = 0.0, float $x = 540): string
{
    return '<text x="' . socVisN($x) . '" y="' . socVisN($y) . '" text-anchor="middle" font-family="' . socVisEsc($famille) . '" font-size="' . socVisN($taille) . '"'
        . ($espacement != 0.0 ? ' letter-spacing="' . socVisN($espacement) . '"' : '') . ' fill="' . $couleur . '">' . socVisEsc($texte) . '</text>';
}

/** Le titre en Vank, en capitales : une ligne de 104 à 76, sinon deux lignes à 80 (la dernière finie par « … »). */
function socVaTitre(array &$o, string $titre, float $y): float
{
    $t = mb_strtoupper(trim($titre));
    if ($t === '') { return $y; }
    $taille = socVaTaille('display', $t, 104, 76, SOC_VA_LARGEUR);
    if ($taille !== null) { $o[] = socVaTexte('GC VANK', $taille, SOC_VA_RUBY, $y + $taille * 0.95, $t); return $y + $taille * 1.15; }
    $lignes = socVisLignes('display', 80, $t, SOC_VA_LARGEUR, 2);
    foreach ($lignes as $i => $l) { $o[] = socVaTexte('GC VANK', 80, SOC_VA_RUBY, $y + 76 + $i * 86, $l); }
    return $y + 76 + (count($lignes) - 1) * 86 + 16;
}

/** La pastille Ruby, inclinée : un prix, une remise, une offre (en Vank ; une offre longue en Gotham sur trois lignes). */
function socVaPastille(float $cx, float $cy, string $texte): string
{
    $r = 100;
    $g = '<g transform="rotate(-8 ' . socVisN($cx) . ' ' . socVisN($cy) . ')"><circle cx="' . socVisN($cx) . '" cy="' . socVisN($cy) . '" r="' . $r . '" fill="' . SOC_VA_RUBY . '"/>';
    $t = socVaTaille('display', $texte, 80, 40, 168);
    if ($t !== null) { return $g . socVaTexte('GC VANK', $t, '#FFFFFF', $cy + $t * 0.34, $texte, 0, $cx) . '</g>'; }
    $lignes = socVisLignes('sans', 24, mb_strtoupper($texte), 150, 3, 1);
    $y0 = $cy - (count($lignes) - 1) * 15 + 8;
    foreach ($lignes as $i => $l) { $g .= socVaTexte('Gotham Medium', 24, '#FFFFFF', $y0 + $i * 30, $l, 1, $cx); }
    return $g . '</g>';
}

/** Le bandeau Abricot (Gotham Medium en capitales, la largeur suit le texte) ; rend le SVG, vide s'il n'y a rien à dire. */
function socVaBandeau(string $texte, float $y): string
{
    $t = mb_strtoupper(trim($texte));
    if ($t === '') { return ''; }
    $taille = socVaTaille('sans', $t, 22, 17, 860, 1.3) ?? 17.0;
    $lignes = socVaLargeur('sans', $taille, $t, 1.3) <= 860 ? [$t] : socVisLignes('sans', $taille, $t, 860, 2, 1.3);
    $larg = max(array_map(static fn ($l) => socVaLargeur('sans', $taille, $l, 1.3), $lignes));
    $w = min(960, max(420, $larg + 90));
    $h = 74 + (count($lignes) - 1) * 32;
    $s = '<rect x="' . socVisN(540 - $w / 2) . '" y="' . socVisN($y) . '" width="' . socVisN($w) . '" height="' . $h . '" rx="10" fill="' . SOC_VA_ABRICOT . '"/>';
    foreach ($lignes as $i => $l) { $s .= socVaTexte('Gotham Medium', $taille, SOC_VA_BRUN, $y + 45 + $i * 32, $l, 1.3); }
    return $s;
}

/** Le pied : l'adresse de la boutique et son téléphone (le téléphone tombe s'il ne tient pas). */
function socVaPied(array $shop): string
{
    $adr = trim((string) preg_replace(['/\s*,\s*/u', '/\s+/u'], [' · ', ' '], (string) ($shop['address'] ?? '')));
    $tel = trim((string) ($shop['phone'] ?? ''));
    if ($adr === '' && $tel === '') { return ''; }
    $avecTel = $adr !== '' && $tel !== '' && socVaLargeur('sans', 19, "$adr | $tel", 1) <= 920;
    $txt = $adr !== '' ? socVisEsc($adr) : socVisEsc($tel);
    if ($avecTel) { $txt .= '<tspan dx="12" fill="' . SOC_VA_RUBY . '">|</tspan><tspan dx="12">' . socVisEsc($tel) . '</tspan>'; }
    return '<text x="540" y="1282" text-anchor="middle" font-family="Gotham Light" font-size="19" letter-spacing="1" fill="' . SOC_VA_PIED . '">' . $txt . '</text>';
}

/**
 * Le SVG du post. `$d` : shop (socShop), lang, accroche, titre, sous (une ligne sous le titre), pastille (texte ou ''),
 * bandeau, produit (l'image : ['data','w','h'], ou null), produitDetoure (bool), phrase et heures (un événement),
 * decor (la façade ou l'illustration de saison, ou null). `$logo` : le logo foncé (socVisLogo('epure')).
 */
function socVaSvg(array $d, ?array $logo): string
{
    [$W, $H] = SOC_VA_DIM;
    $defs = []; $o = [];
    $o[] = '<rect width="' . $W . '" height="' . $H . '" fill="' . SOC_VIS_CREME . '"/>';
    $o[] = '<rect x="30" y="30" width="1020" height="1290" rx="12" fill="none" stroke="' . SOC_VA_RUBY . '" stroke-width="2"/>';
    if ($logo) { $o[] = '<image x="375" y="76" width="330" height="56" preserveAspectRatio="xMidYMid meet" xlink:href="' . $logo['data'] . '"/>'; }
    $ville = mb_strtoupper(socNomDePage((string) ($d['shop']['name'] ?? '')));
    if ($ville !== '') { $o[] = socVaTexte('Gotham Medium', socVaTaille('sans', $ville, 17, 12, 800, 5.4) ?? 12, SOC_VA_RUBY, 172, $ville, 5.4); }
    $o[] = '<rect x="512" y="198" width="56" height="2" fill="' . SOC_VA_RUBY . '"/>';
    $y = 214.0;
    $acc = trim((string) ($d['accroche'] ?? ''));
    if ($acc !== '' && ($t = socVaTaille('script', $acc, 34, 24, 860)) !== null) { $o[] = socVaTexte('Playwrite DE VA Light', $t, SOC_VA_RUBY, 262, $acc); $y = 282; }
    $y = socVaTitre($o, (string) ($d['titre'] ?? ''), $y);
    $sous = trim((string) ($d['sous'] ?? ''));
    if ($sous !== '') {
        $t = socVaTaille('sans', $sous, 30, 22, 880) ?? 22.0;
        $o[] = socVaTexte('Gotham Light', $t, SOC_VA_ENCRE, $y + 40, $sous);
        $y += 56;
    }
    $bandeau = trim((string) ($d['bandeau'] ?? ''));
    $basBandeau = $bandeau !== '' ? 1130 : 1240;

    if (empty($d['evenement'])) {
        // Le produit, en grand, entre le titre et le bandeau ; la pastille en haut à droite de sa place.
        $haut = $y + 14; $bas = $basBandeau - 20;
        $img = $d['produit'] ?? null;
        if ($img && $bas - $haut > 200) {
            if (!empty($d['produitDetoure'])) {
                $o[] = '<image x="80" y="' . socVisN($haut) . '" width="920" height="' . socVisN($bas - $haut) . '" preserveAspectRatio="xMidYMid meet" xlink:href="' . $img['data'] . '"/>';
            } else {
                $o[] = socVisPhotoDans($defs, $img, [], 160, $haut + 10, 760, $bas - $haut - 10, true, 18, null);
            }
        }
        if (($d['pastille'] ?? '') !== '') { $o[] = socVaPastille(870, $haut + 100, (string) $d['pastille']); }
    } else {
        // Un événement : la phrase, l'heure qu'elle cite en grand, puis la façade (ou l'illustration de saison) en bas.
        $phrase = trim((string) ($d['phrase'] ?? ''));
        if ($phrase !== '') {
            $lignes = socVisLignes('sans', 32, $phrase, 860, 3);
            foreach ($lignes as $i => $l) { $o[] = socVaTexte('Gotham Light', 32, SOC_VA_ENCRE, $y + 44 + $i * 44, $l); }
            $y += 44 * count($lignes) + 10;
        }
        $heures = (array) ($d['heures'] ?? []);
        if ($heures) {
            $txt = implode(' – ', $heures);
            $t = count($heures) > 1 ? 120 : 176;
            $o[] = socVaTexte('Gotham Medium', $t, SOC_VA_RUBY, $y + $t * 0.86, $txt, -3.5);
            $y += $t * 0.98;
        }
        if ($bandeau !== '') { $o[] = socVaBandeau($bandeau, $y + 18); $y += 18 + 74 + 20; $bandeau = ''; }
        $decor = $d['decor'] ?? null;
        if ($decor && 1240 - $y > 220) {
            $y = max($y, 1240 - 620);
            $o[] = '<image x="70" y="' . socVisN($y) . '" width="940" height="' . socVisN(1240 - $y) . '" preserveAspectRatio="xMidYMax meet" xlink:href="' . $decor['data'] . '"/>';
        }
    }
    if ($bandeau !== '') { $o[] = socVaBandeau($bandeau, 1130); }
    $o[] = socVaPied((array) ($d['shop'] ?? []));

    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="' . $W . '" height="' . $H . '" viewBox="0 0 ' . $W . ' ' . $H . '">'
        . ($defs ? '<defs>' . implode('', $defs) . '</defs>' : '') . implode('', $o) . '</svg>';
}

/**
 * Ce que le post dit, tiré du modèle et des champs relus par le serveur (jamais du navigateur). `$prod` : le produit du
 * catalogue de la boutique ou null ; `$n` : la proposition relue (remise, offre, prixPromo, du, au, phrase).
 */
function socVaDonnees(array $shop, array $tpl, ?array $prod, array $n, string $L): array
{
    $x = SOC_VA_TEXTES[$L];
    $vis = (array) ($tpl['visual'] ?? []);
    $accroche = (string) ($L === 'nl' && !empty($vis['eyebrowNl']) ? $vis['eyebrowNl'] : ($vis['eyebrow'] ?? ''));
    $periode = !empty($tpl['period']) ? socVaPeriode($n['du'] ?? null, $n['au'] ?? null, $L) : '';
    $d = ['shop' => $shop, 'lang' => $L, 'accroche' => $accroche, 'titre' => '', 'sous' => '', 'pastille' => '', 'bandeau' => $periode, 'evenement' => $prod === null];
    if ($prod === null) {
        $d['titre'] = socFill((string) ($tpl['title'] ?? $tpl['name'] ?? ''), $shop, null, $L);
        $d['titre'] = trim((string) preg_replace('/\{[a-z_:0-9]+\}/', '', $d['titre']));
        $d['phrase'] = trim((string) ($n['phrase'] ?? ''));
        $d['heures'] = socVaHeures($d['phrase']);
        if ($d['bandeau'] === '') { $d['bandeau'] = $x['bientot']; }
        return $d;
    }
    $d['titre'] = (string) ($L === 'nl' && !empty($prod['nameNl']) ? $prod['nameNl'] : ($prod['name'] ?? ''));
    $prix = socVaNombre($prod['price'] ?? null);
    $kind = (string) ($tpl['promo']['kind'] ?? 'aucune');
    $remise = (int) ($n['remise'] ?? 0);
    $promo = socVaNombre($n['prixPromo'] ?? null);
    if ($kind === 'remise' && $remise > 0) {
        $d['pastille'] = '-' . $remise . ' %';
        if ($prix !== null) { $d['sous'] = sprintf($x['auLieu'], socVaPrix(round($prix * (100 - $remise) / 100, 2)), socVaPrix($prix)); }
    } elseif ($kind === 'offre' && ($n['offre'] ?? '') !== '') {
        $d['pastille'] = $L === 'nl' ? (SOC_VA_OFFRES_NL[(string) $n['offre']] ?? (string) $n['offre']) : (string) $n['offre'];
        if ($prix !== null) { $d['sous'] = sprintf($x['piece'], socVaPrix($prix)); }
    } elseif ($kind === 'prix' && $promo !== null) {
        $d['pastille'] = socVaPrix($promo) . ' €';
        if ($prix !== null) { $d['sous'] = sprintf($x['promo'], socVaPrix($prix)); }
    } elseif ($prix !== null) {
        $d['pastille'] = socVaPrix($prix) . ' €';
    }
    if ($d['bandeau'] === '') {
        $heures = trim((string) ($L === 'nl' && ($shop['hoursNl'] ?? '') !== '' ? $shop['hoursNl'] : ($shop['hours'] ?? '')));
        $avec = $x['vitrine'] . ' · ' . $x['ouvert'] . ' ' . $heures;
        $d['bandeau'] = $heures !== '' && socVaLargeur('sans', 22, mb_strtoupper($avec), 1.3) <= 860 ? $avec : $x['vitrine'];
    }
    return $d;
}

/**
 * Le visuel d'un post de l'agent, de bout en bout : les données, l'image du produit (détourée si son fond est uni), la
 * façade ou l'illustration de saison pour un événement, le SVG, l'image (data:, JPEG). `$photo` : l'image du produit déjà
 * lue (socVisImage) et `cut` (une illustration du catalogue, déjà sans fond), ou null.
 */
function socVaPost(array $shop, array $tpl, ?array $prod, array $n, string $L, ?array $photo): string
{
    $d = socVaDonnees($shop, $tpl, $prod, $n, $L);
    if ($prod !== null && $photo !== null) {
        $det = !empty($photo['cut']) ? $photo['img'] : socVaDetourer($photo['img']);
        $d['produit'] = $det ?? $photo['img'];
        $d['produitDetoure'] = $det !== null;
    }
    if ($prod === null) {
        $d['decor'] = socVaFacade((string) ($shop['id'] ?? '')) ?? socVaSaison((string) ($n['jour'] ?? date('Y-m-d')));
    }
    return socVisRendre(socVaSvg($d, socVisLogo('epure')));
}
