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
/** La largeur utile dans le cadre (le cadre est à 30 px du bord, le texte à 90). */
const SOC_VA_LARGEUR = 900;
/** Le détourage travaille sur une image de cette largeur au plus (le produit est dessiné à 920 px au plus). */
const SOC_VA_DETOURAGE_MAX = 900;
/** Quatre coins qui s'écartent de plus que cela (sur un canal) : la photo n'a pas un fond uni, elle n'est pas détourée. */
const SOC_VA_COINS_ECART = 14;
/** Le fondu du détourage : sur ce nombre de pixels au plus autour du fond relié aux bords. */
const SOC_VA_FONDU = 4;

/**
 * Les quatre fonds d'un post (10/12/2026, Sam : « bouton générer plus de variations (fond rouge, …) », maquette
 * consultant_BO panel/docs/maquettes/posts-variations : « Code A as drawn »). Chaque fond donne une couleur à chaque rôle
 * du dessin : le fond, l'accent (cadre, ville, filet, accroche, titre, heure, pastille), le texte, le texte de la
 * pastille, le bandeau et son texte, le pied ; le logo foncé ou blanc ; sur un fond foncé, la façade d'un événement
 * prend la couleur `teinte` (un dessin au trait : sa forme gardée). Une liste fermée : un autre nom est le Crème.
 */
const SOC_VA_FONDS = [
    'creme' => ['nom' => 'Crème', 'fond' => '#F5EFE4', 'accent' => '#8D1D2C', 'encre' => '#232220', 'pastilleTexte' => '#FFFFFF',
        'bandeau' => '#F2C9A0', 'bandeauTexte' => '#6B4420', 'pied' => '#78554B', 'logoBlanc' => false, 'teinte' => null],
    'ruby' => ['nom' => 'Ruby', 'fond' => '#8D1D2C', 'accent' => '#F5EFE4', 'encre' => '#F5EFE4', 'pastilleTexte' => '#8D1D2C',
        'bandeau' => '#F2C9A0', 'bandeauTexte' => '#8D1D2C', 'pied' => '#F2C9A0', 'logoBlanc' => true, 'teinte' => '#F5EFE4'],
    'abricot' => ['nom' => 'Abricot', 'fond' => '#F2C9A0', 'accent' => '#8D1D2C', 'encre' => '#6B4420', 'pastilleTexte' => '#FFFFFF',
        'bandeau' => '#F5EFE4', 'bandeauTexte' => '#8D1D2C', 'pied' => '#6B4420', 'logoBlanc' => false, 'teinte' => null],
    'noir' => ['nom' => 'Noir', 'fond' => '#232220', 'accent' => '#F2C9A0', 'encre' => '#F5EFE4', 'pastilleTexte' => '#232220',
        'bandeau' => '#8D1D2C', 'bandeauTexte' => '#F5EFE4', 'pied' => '#CFC3B5', 'logoBlanc' => true, 'teinte' => '#F2C9A0'],
];

/** Le fond demandé, s'il est de la liste ; sinon le Crème. */
function socVaFond(mixed $fond): string
{
    return is_string($fond) && isset(SOC_VA_FONDS[$fond]) ? $fond : 'creme';
}

/**
 * Les six modèles d'un post (10/12/2026, Sam : « de cette qualité-là je devrais avoir 5-6 sortes de templates », puis
 * « Six modèles en 4:5 » devant la maquette consultant_BO panel/docs/maquettes/posts-modeles). Chacun a son but et son fond
 * par défaut (un fond choisi passe avant) ; un modèle que les données ne permettent pas (la sélection sans second produit,
 * la promotion sans remise ni offre, le plein cadre sans photo) se dessine « En vitrine ». Une liste fermée.
 */
const SOC_VA_STYLES = [
    'vitrine' => ['nom' => 'En vitrine', 'fond' => 'creme', 'dit' => 'Un produit, sa photo détourée'],
    'plein' => ['nom' => 'Plein cadre', 'fond' => 'creme', 'dit' => 'La photo en grand, le texte dessous'],
    'selection' => ['nom' => 'La sélection', 'fond' => 'creme', 'dit' => 'Trois produits d’une même gamme'],
    'promotion' => ['nom' => 'La promotion', 'fond' => 'ruby', 'dit' => 'La remise ou l’offre en très grand'],
    'mot' => ['nom' => 'Le mot du boulanger', 'fond' => 'abricot', 'dit' => 'Une phrase en grand, le produit en petit'],
    'rdv' => ['nom' => 'Le rendez-vous', 'fond' => 'noir', 'dit' => 'Un jour, des heures, une raison de venir'],
];

/** Le modèle demandé, s'il est de la liste ; sinon « En vitrine ». */
function socVaStyle(mixed $style): string
{
    return is_string($style) && isset(SOC_VA_STYLES[$style]) ? $style : 'vitrine';
}

/** Les offres livrées avec les modèles, dites en néerlandais sur la pastille d'une boutique flamande ; une autre reste telle quelle. */
const SOC_VA_OFFRES_NL = ['1 acheté = 1 offert' => '1 gekocht = 1 gratis'];

const SOC_VA_TEXTES = [
    'fr' => ['vitrine' => 'En vitrine', 'ouvert' => 'Ouvert', 'auLieu' => '%s € au lieu de %s €', 'piece' => '%s € la pièce', 'promo' => 'au lieu de %s €',
        'bientot' => 'À très vite en boutique', 'du' => 'Du %s au %s', 'le' => 'Le %s', 'selection' => 'Notre sélection', 'equipe' => '— L’équipe de %s',
        // « Le mot du boulanger » sans phrase du réseau (`visual.quote` du modèle) : des phrases de la marque, sans fait à vérifier.
        'mots' => ['Préparé avec soin, pour vous, par toute l’équipe.', 'Le goût des bonnes choses, tout simplement.', 'Un petit plaisir qui fait la journée.'],
        'jours' => ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'],
        'mois' => ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']],
    'nl' => ['vitrine' => 'In de etalage', 'ouvert' => 'Open', 'auLieu' => '%s € i.p.v. %s €', 'piece' => '%s € per stuk', 'promo' => 'i.p.v. %s €',
        'bientot' => 'Tot snel in de winkel', 'du' => 'Van %s tot %s', 'le' => 'Op %s', 'selection' => 'Onze selectie', 'equipe' => '— Het team van %s',
        'mots' => ['Met zorg voor u gemaakt, door het hele team.', 'De smaak van lekkere dingen, gewoon.', 'Een klein plezier dat je dag goed maakt.'],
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
    // Seul le fond RELIÉ AUX BORDS devient transparent (10/12/2026 : le blanc d'un produit, la crème d'une bûche, proche
    // du gris du webshop, restait percé ; sur un fond Ruby ou Noir, on le voyait). Le fond plein (écart ≤ 10) se suit
    // depuis les bords ; le fondu (écart de 10 à 42) seulement sur SOC_VA_FONDU px autour de lui, sans s'y propager.
    $ecart = [];
    $px = [];
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $c = imagecolorat($im, $x, $y);
            $px[] = $c;
            $ecart[] = max(abs((($c >> 16) & 255) - $fond[0]), abs((($c >> 8) & 255) - $fond[1]), abs(($c & 255) - $fond[2]));
        }
    }
    imagedestroy($im);
    $n = $w * $h;
    $vu = array_fill(0, $n, -1); // -1 : pas atteint ; 0 : fond plein ; 1..SOC_VA_FONDU : distance au fond plein, dans le fondu
    $file = [];
    for ($x = 0; $x < $w; $x++) { foreach ([$x, ($h - 1) * $w + $x] as $i) { if ($ecart[$i] <= 10 && $vu[$i] < 0) { $vu[$i] = 0; $file[] = $i; } } }
    for ($y = 0; $y < $h; $y++) { foreach ([$y * $w, $y * $w + $w - 1] as $i) { if ($ecart[$i] <= 10 && $vu[$i] < 0) { $vu[$i] = 0; $file[] = $i; } } }
    for ($k = 0; $k < count($file); $k++) {
        $i = $file[$k]; $x = $i % $w; $niv = $vu[$i];
        foreach ([$x > 0 ? $i - 1 : -1, $x < $w - 1 ? $i + 1 : -1, $i - $w, $i + $w] as $j) {
            if ($j < 0 || $j >= $n || $vu[$j] >= 0 || $ecart[$j] >= 42) { continue; }
            if ($ecart[$j] <= 10 && $niv === 0) { $vu[$j] = 0; $file[] = $j; }
            elseif ($ecart[$j] > 10 && $niv < SOC_VA_FONDU) { $vu[$j] = $niv + 1; $file[] = $j; }
        }
    }
    $out = imagecreatetruecolor($w, $h);
    imagealphablending($out, false); imagesavealpha($out, true);
    for ($i = 0; $i < $n; $i++) {
        $d = $ecart[$i];
        $a = $vu[$i] < 0 ? 0 : ($d <= 10 ? 127 : (int) round(127 * (42 - $d) / 32));
        imagesetpixel($out, $i % $w, intdiv($i, $w), ($a << 24) | ($px[$i] & 0xFFFFFF));
    }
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
function socVaTitre(array &$o, string $titre, float $y, string $couleur = SOC_VA_FONDS['creme']['accent']): float
{
    $t = mb_strtoupper(trim($titre));
    if ($t === '') { return $y; }
    $taille = socVaTaille('display', $t, 104, 76, SOC_VA_LARGEUR);
    if ($taille !== null) { $o[] = socVaTexte('GC VANK', $taille, $couleur, $y + $taille * 0.95, $t); return $y + $taille * 1.15; }
    $lignes = socVisLignes('display', 80, $t, SOC_VA_LARGEUR, 2);
    foreach ($lignes as $i => $l) { $o[] = socVaTexte('GC VANK', 80, $couleur, $y + 76 + $i * 86, $l); }
    return $y + 76 + (count($lignes) - 1) * 86 + 16;
}

/** La pastille Ruby, inclinée : un prix, une remise, une offre (en Vank ; une offre longue en Gotham sur trois lignes). */
function socVaPastille(float $cx, float $cy, string $texte, array $p = SOC_VA_FONDS['creme']): string
{
    $r = 100;
    $g = '<g transform="rotate(-8 ' . socVisN($cx) . ' ' . socVisN($cy) . ')"><circle cx="' . socVisN($cx) . '" cy="' . socVisN($cy) . '" r="' . $r . '" fill="' . $p['accent'] . '"/>';
    $t = socVaTaille('display', $texte, 80, 40, 168);
    if ($t !== null) { return $g . socVaTexte('GC VANK', $t, $p['pastilleTexte'], $cy + $t * 0.34, $texte, 0, $cx) . '</g>'; }
    $lignes = socVisLignes('sans', 24, mb_strtoupper($texte), 150, 3, 1);
    $y0 = $cy - (count($lignes) - 1) * 15 + 8;
    foreach ($lignes as $i => $l) { $g .= socVaTexte('Gotham Medium', 24, $p['pastilleTexte'], $y0 + $i * 30, $l, 1, $cx); }
    return $g . '</g>';
}

/** Le bandeau Abricot (Gotham Medium en capitales, la largeur suit le texte) ; rend le SVG, vide s'il n'y a rien à dire. */
function socVaBandeau(string $texte, float $y, array $p = SOC_VA_FONDS['creme']): string
{
    $t = mb_strtoupper(trim($texte));
    if ($t === '') { return ''; }
    $taille = socVaTaille('sans', $t, 22, 17, 860, 1.3) ?? 17.0;
    $lignes = socVaLargeur('sans', $taille, $t, 1.3) <= 860 ? [$t] : socVisLignes('sans', $taille, $t, 860, 2, 1.3);
    $larg = max(array_map(static fn ($l) => socVaLargeur('sans', $taille, $l, 1.3), $lignes));
    $w = min(960, max(420, $larg + 90));
    $h = 74 + (count($lignes) - 1) * 32;
    $s = '<rect x="' . socVisN(540 - $w / 2) . '" y="' . socVisN($y) . '" width="' . socVisN($w) . '" height="' . $h . '" rx="10" fill="' . $p['bandeau'] . '"/>';
    foreach ($lignes as $i => $l) { $s .= socVaTexte('Gotham Medium', $taille, $p['bandeauTexte'], $y + 45 + $i * 32, $l, 1.3); }
    return $s;
}

/** Le pied : l'adresse de la boutique et son téléphone (le téléphone tombe s'il ne tient pas). */
function socVaPied(array $shop, array $p = SOC_VA_FONDS['creme']): string
{
    $adr = trim((string) preg_replace(['/\s*,\s*/u', '/\s+/u'], [' · ', ' '], (string) ($shop['address'] ?? '')));
    $tel = trim((string) ($shop['phone'] ?? ''));
    if ($adr === '' && $tel === '') { return ''; }
    $avecTel = $adr !== '' && $tel !== '' && socVaLargeur('sans', 19, "$adr | $tel", 1) <= 920;
    $txt = $adr !== '' ? socVisEsc($adr) : socVisEsc($tel);
    if ($avecTel) { $txt .= '<tspan dx="12" fill="' . $p['accent'] . '">|</tspan><tspan dx="12">' . socVisEsc($tel) . '</tspan>'; }
    return '<text x="540" y="1282" text-anchor="middle" font-family="Gotham Light" font-size="19" letter-spacing="1" fill="' . $p['pied'] . '">' . $txt . '</text>';
}

/**
 * Le SVG du post. `$d` : shop (socShop), lang, accroche, titre, sous (une ligne sous le titre), pastille (texte ou ''),
 * bandeau, produit (l'image : ['data','w','h'], ou null), produitDetoure (bool), produitTrait (une illustration du catalogue), phrase et heures (un événement),
 * decor (la façade ou l'illustration de saison, ou null). `$logo` : le logo du fond (socVaLogo). `$fond` : un des
 * SOC_VA_FONDS (socVaFond).
 */
function socVaSvg(array $d, ?array $logo, string $fond = 'creme', string $style = 'vitrine'): string
{
    $p = SOC_VA_FONDS[socVaFond($fond)];
    // Les autres modèles (10/12/2026), quand les données le permettent ; sinon « En vitrine », plus bas.
    $produit = empty($d['evenement']);
    $plan = match (socVaStyle($style)) {
        'plein' => $produit && !empty($d['photoBrute']) ? 'socVaSvgPlein' : null,
        'selection' => $produit && count((array) ($d['produits'] ?? [])) >= 2 ? 'socVaSvgSelection' : null,
        'promotion' => $produit && ($d['grand'] ?? '') !== '' ? 'socVaSvgPromotion' : null,
        'mot' => $produit && !empty($d['produit']) ? 'socVaSvgMot' : null,
        'rdv' => $produit ? 'socVaSvgRdv' : null,
        default => null,
    };
    if ($plan !== null) { return $plan($d, $logo, $p); }
    $defs = []; $o = [];
    socVaTete($o, $d, $logo, $p);
    $y = 214.0;
    $acc = trim((string) ($d['accroche'] ?? ''));
    if ($acc !== '' && ($t = socVaTaille('script', $acc, 34, 24, 860)) !== null) { $o[] = socVaTexte('Playwrite DE VA Light', $t, $p['accent'], 262, $acc); $y = 282; }
    $y = socVaTitre($o, (string) ($d['titre'] ?? ''), $y, $p['accent']);
    $sous = trim((string) ($d['sous'] ?? ''));
    if ($sous !== '') {
        $t = socVaTaille('sans', $sous, 30, 22, 880) ?? 22.0;
        $o[] = socVaTexte('Gotham Light', $t, $p['encre'], $y + 40, $sous);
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
                // Une illustration du catalogue (un dessin au trait, `produitTrait`) prend la couleur claire d'un fond foncé,
                // comme la façade : rouge sur Ruby, elle disparaissait (10/12/2026). Une photo détourée garde ses couleurs.
                $teinte = '';
                if (!empty($d['produitTrait']) && $p['teinte'] !== null) {
                    $defs[] = '<filter id="va-teinte-p"><feFlood flood-color="' . $p['teinte'] . '"/><feComposite in2="SourceAlpha" operator="in"/></filter>';
                    $teinte = ' filter="url(#va-teinte-p)"';
                }
                $o[] = '<image x="80" y="' . socVisN($haut) . '" width="920" height="' . socVisN($bas - $haut) . '" preserveAspectRatio="xMidYMid meet"' . $teinte . ' xlink:href="' . $img['data'] . '"/>';
            } else {
                $o[] = socVisPhotoDans($defs, $img, [], 160, $haut + 10, 760, $bas - $haut - 10, true, 18, null);
            }
        }
        if (($d['pastille'] ?? '') !== '') { $o[] = socVaPastille(870, $haut + 100, (string) $d['pastille'], $p); }
    } else {
        // Un événement : la phrase, l'heure qu'elle cite en grand, puis la façade (ou l'illustration de saison) en bas.
        $phrase = trim((string) ($d['phrase'] ?? ''));
        if ($phrase !== '') {
            $lignes = socVisLignes('sans', 32, $phrase, 860, 3);
            foreach ($lignes as $i => $l) { $o[] = socVaTexte('Gotham Light', 32, $p['encre'], $y + 44 + $i * 44, $l); }
            $y += 44 * count($lignes) + 10;
        }
        $heures = (array) ($d['heures'] ?? []);
        if ($heures) {
            $txt = implode(' – ', $heures);
            $t = count($heures) > 1 ? 120 : 176;
            $o[] = socVaTexte('Gotham Medium', $t, $p['accent'], $y + $t * 0.86, $txt, -3.5);
            $y += $t * 0.98;
        }
        if ($bandeau !== '') { $o[] = socVaBandeau($bandeau, $y + 18, $p); $y += 18 + 74 + 20; $bandeau = ''; }
        $decor = $d['decor'] ?? null;
        if ($decor && 1240 - $y > 220) {
            $y = max($y, 1240 - 620);
            // Sur un fond foncé, la façade (un dessin au trait) prend la couleur claire du fond : sa forme gardée.
            $teinte = '';
            if ($p['teinte'] !== null) {
                $defs[] = '<filter id="va-teinte"><feFlood flood-color="' . $p['teinte'] . '"/><feComposite in2="SourceAlpha" operator="in"/></filter>';
                $teinte = ' filter="url(#va-teinte)"';
            }
            $o[] = '<image x="70" y="' . socVisN($y) . '" width="940" height="' . socVisN(1240 - $y) . '" preserveAspectRatio="xMidYMax meet"' . $teinte . ' xlink:href="' . $decor['data'] . '"/>';
        }
    }
    if ($bandeau !== '') { $o[] = socVaBandeau($bandeau, 1130, $p); }
    $o[] = socVaPied((array) ($d['shop'] ?? []), $p);
    return socVaFin($defs, $o);
}

/** Le SVG d'un dessin : ses définitions, puis ses éléments. */
function socVaFin(array $defs, array $o): string
{
    [$W, $H] = SOC_VA_DIM;
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="' . $W . '" height="' . $H . '" viewBox="0 0 ' . $W . ' ' . $H . '">'
        . ($defs ? '<defs>' . implode('', $defs) . '</defs>' : '') . implode('', $o) . '</svg>';
}

/** La tête commune : le fond, le cadre (sauf `$cadre` faux), le logo, la ville sous son filet. */
function socVaTete(array &$o, array $d, ?array $logo, array $p, bool $cadre = true): void
{
    [$W, $H] = SOC_VA_DIM;
    $o[] = '<rect width="' . $W . '" height="' . $H . '" fill="' . $p['fond'] . '"/>';
    if ($cadre) { $o[] = '<rect x="30" y="30" width="1020" height="1290" rx="12" fill="none" stroke="' . $p['accent'] . '" stroke-width="2"/>'; }
    if ($logo) { $o[] = '<image x="375" y="76" width="330" height="56" preserveAspectRatio="xMidYMid meet" xlink:href="' . $logo['data'] . '"/>'; }
    $ville = mb_strtoupper(socNomDePage((string) ($d['shop']['name'] ?? '')));
    if ($ville !== '') { $o[] = socVaTexte('Gotham Medium', socVaTaille('sans', $ville, 17, 12, 800, 5.4) ?? 12, $p['accent'], 172, $ville, 5.4); }
    $o[] = '<rect x="512" y="198" width="56" height="2" fill="' . $p['accent'] . '"/>';
}

/** L'accroche manuscrite (à `$y`, la ligne de base) : rend la hauteur où le texte suivant commence, `$y0` sans accroche. */
function socVaAccroche(array &$o, string $acc, array $p, float $y = 262, float $y0 = 214): float
{
    $acc = trim($acc);
    if ($acc === '' || ($t = socVaTaille('script', $acc, 34, 24, 860)) === null) { return $y0; }
    $o[] = socVaTexte('Playwrite DE VA Light', $t, $p['accent'], $y, $acc);
    return $y + 20;
}

/** Une image de produit dans une case : détourée, entière ; sinon la photo dans un cadre arrondi. Une illustration au trait prend `teinte`. */
function socVaImageDans(array &$defs, array $img, bool $detoure, bool $trait, array $p, float $x, float $y, float $w, float $h, string $id): string
{
    if (!$detoure) { return socVisPhotoDans($defs, $img, [], $x + 10, $y + 10, $w - 20, $h - 20, true, 18, null); }
    $teinte = '';
    if ($trait && $p['teinte'] !== null) {
        $defs[] = '<filter id="va-t-' . $id . '"><feFlood flood-color="' . $p['teinte'] . '"/><feComposite in2="SourceAlpha" operator="in"/></filter>';
        $teinte = ' filter="url(#va-t-' . $id . ')"';
    }
    return '<image x="' . socVisN($x) . '" y="' . socVisN($y) . '" width="' . socVisN($w) . '" height="' . socVisN($h) . '" preserveAspectRatio="xMidYMid meet"' . $teinte . ' xlink:href="' . $img['data'] . '"/>';
}

/** Un texte aligné à gauche (SVG). */
function socVaTexteG(string $famille, float $taille, string $couleur, float $x, float $y, string $texte, float $espacement = 0.0): string
{
    return '<text x="' . socVisN($x) . '" y="' . socVisN($y) . '" font-family="' . socVisEsc($famille) . '" font-size="' . socVisN($taille) . '"'
        . ($espacement != 0.0 ? ' letter-spacing="' . socVisN($espacement) . '"' : '') . ' fill="' . $couleur . '">' . socVisEsc($texte) . '</text>';
}

/**
 * 2 · Plein cadre : la photo du webshop en haut, entière en largeur (sans détourage, 930 px), le texte sur le fond
 * dessous ; le logo foncé sur la photo, la pastille du prix sur elle. Pas de cadre ni de bandeau.
 */
function socVaSvgPlein(array $d, ?array $logo, array $p): string
{
    $defs = []; $o = [];
    $o[] = '<rect width="1080" height="1350" fill="' . $p['fond'] . '"/>';
    $o[] = socVisPhotoDans($defs, $d['photoBrute'], [], 0, 0, 1080, 930, true, 0, null);
    // Le logo sur une étiquette crème (sur la photo seule, il ne se lisait pas).
    if ($logo) {
        $o[] = '<rect x="360" y="0" width="360" height="118" rx="16" fill="' . SOC_VA_FONDS['creme']['fond'] . '"/>';
        $o[] = '<image x="390" y="40" width="300" height="50" preserveAspectRatio="xMidYMid meet" xlink:href="' . $logo['data'] . '"/>';
    }
    $y = socVaAccroche($o, (string) ($d['accroche'] ?? ''), $p, 996, 968);
    $y = socVaTitre($o, (string) ($d['titre'] ?? ''), $y, $p['accent']);
    $sous = trim((string) (($d['sous'] ?? '') !== '' ? $d['sous'] : ($d['periode'] ?? '')));
    if ($sous !== '' && $y < 1230) { $o[] = socVaTexte('Gotham Light', socVaTaille('sans', $sous, 30, 22, 880) ?? 22.0, $p['encre'], $y + 40, $sous); }
    if (($d['pastille'] ?? '') !== '') { $o[] = socVaPastille(900, 820, (string) $d['pastille'], $p); }
    $o[] = socVaPied((array) ($d['shop'] ?? []), $p);
    return socVaFin($defs, $o);
}

/**
 * 3 · La sélection : deux ou trois produits d'une même gamme côte à côte, leur nom dessous (et leur prix, avec le prix) ;
 * l'accroche dit la gamme, le titre « Notre sélection ».
 */
function socVaSvgSelection(array $d, ?array $logo, array $p): string
{
    $defs = []; $o = [];
    socVaTete($o, $d, $logo, $p);
    $x = SOC_VA_TEXTES[(string) ($d['lang'] ?? 'fr')] ?? SOC_VA_TEXTES['fr'];
    $gamme = trim((string) ($d['gamme'] ?? ''));
    $y = socVaAccroche($o, $gamme !== '' ? $gamme : (string) ($d['accroche'] ?? ''), $p);
    $y = socVaTitre($o, $x['selection'], $y, $p['accent']);
    $ps = array_slice((array) $d['produits'], 0, 3);
    $n = count($ps);
    $larg = 280; $pas = $n === 3 ? 280 : 340;
    $x0 = 540 - ($pas * ($n - 1)) / 2 - $larg / 2;
    $haut = max($y + 30, 470.0); $bas = 940.0;
    foreach ($ps as $i => $q) {
        $cx = $x0 + $i * $pas;
        if (!empty($q['img'])) { $o[] = socVaImageDans($defs, $q['img'], !empty($q['detoure']), !empty($q['trait']), $p, $cx, $haut, $larg, $bas - $haut, 's' . $i); }
        $lignes = socVisLignes('sans', 27, (string) ($q['titre'] ?? ''), $larg + 10, 2);
        foreach ($lignes as $k => $l) { $o[] = socVaTexte('Gotham Medium', 27, $p['accent'], 990 + $k * 33, $l, 0, $cx + $larg / 2); }
        if (($q['prix'] ?? '') !== '') { $o[] = socVaTexte('Gotham Light', 24, $p['encre'], 990 + count($lignes) * 33 + 8, (string) $q['prix'], 0, $cx + $larg / 2); }
    }
    $o[] = socVaBandeau((string) ($d['bandeau'] ?? ''), 1130, $p);
    $o[] = socVaPied((array) ($d['shop'] ?? []), $p);
    return socVaFin($defs, $o);
}

/**
 * 4 · La promotion : la remise, l'offre ou le prix promotionnel en très grand (Vank), le produit dessous, sa photo, la
 * période en bandeau. Sur Ruby par défaut.
 */
function socVaSvgPromotion(array $d, ?array $logo, array $p): string
{
    $defs = []; $o = [];
    socVaTete($o, $d, $logo, $p);
    $y = socVaAccroche($o, (string) ($d['accroche'] ?? ''), $p);
    $g = (string) $d['grand'];
    $t = socVaTaille('display', $g, 330, 120, 900);
    if ($t !== null) { $o[] = socVaTexte('GC VANK', $t, $p['accent'], $y + $t * 0.88, $g); $y += $t * 0.98; }
    else {
        $lignes = socVisLignes('display', 120, mb_strtoupper($g), 900, 2);
        foreach ($lignes as $i => $l) { $o[] = socVaTexte('GC VANK', 120, $p['accent'], $y + 110 + $i * 118, $l); }
        $y += 118 * count($lignes) + 10;
    }
    $titre = trim((string) ($d['titre'] ?? ''));
    if ($titre !== '') { $o[] = socVaTexte('Gotham Light', socVaTaille('sans', $titre, 36, 24, 880) ?? 24.0, $p['encre'], $y + 34, $titre); $y += 50; }
    $sous = trim((string) ($d['sous'] ?? ''));
    if ($sous !== '') { $o[] = socVaTexte('Gotham Light', socVaTaille('sans', $sous, 26, 20, 880) ?? 20.0, $p['encre'], $y + 32, $sous); $y += 44; }
    $bandeau = trim((string) ($d['bandeau'] ?? ''));
    $bas = $bandeau !== '' ? 1110 : 1230;
    if (!empty($d['produit']) && $bas - $y > 180) { $o[] = socVaImageDans($defs, $d['produit'], !empty($d['produitDetoure']), !empty($d['produitTrait']), $p, 150, $y + 10, 780, $bas - $y - 10, 'p'); }
    if ($bandeau !== '') { $o[] = socVaBandeau($bandeau, 1130, $p); }
    $o[] = socVaPied((array) ($d['shop'] ?? []), $p);
    return socVaFin($defs, $o);
}

/**
 * 5 · Le mot du boulanger : une phrase en grand, manuscrite, signée de l'équipe ; le produit en petit, son nom en Vank.
 * Sans cadre, sur Abricot par défaut. La phrase est celle du modèle (`visual.quote` / `quoteNl`), sinon une phrase de la
 * marque (SOC_VA_TEXTES, `mots`) : jamais un texte d'un modèle d'IA.
 */
function socVaSvgMot(array $d, ?array $logo, array $p): string
{
    $defs = []; $o = [];
    socVaTete($o, $d, $logo, $p, false);
    $mot = '« ' . trim((string) ($d['mot'] ?? '')) . ' »';
    $t = 76; $lignes = socVisLignes('script', $t, $mot, 860, 9);
    while (count($lignes) > 4 && $t > 52) { $t -= 6; $lignes = socVisLignes('script', $t, $mot, 860, 5); }
    $y = 300.0;
    foreach ($lignes as $i => $l) { $o[] = socVaTexteG('Playwrite DE VA Light', $t, $p['accent'], 110, $y + $t + $i * $t * 1.38, $l); }
    $y += $t + (count($lignes) - 1) * $t * 1.38 + 70;
    $sig = trim((string) ($d['signature'] ?? ''));
    if ($sig !== '') { $o[] = socVaTexteG('Gotham Medium', 24, $p['encre'], 110, $y, mb_strtoupper($sig), 3.4); }
    $haut = max($y + 50, 860.0);
    $o[] = socVaImageDans($defs, $d['produit'], !empty($d['produitDetoure']), !empty($d['produitTrait']), $p, 560, $haut, 450, 1230 - $haut, 'p');
    $nom = socVisLignes('display', 70, mb_strtoupper(trim((string) ($d['titre'] ?? ''))), 430, 3);
    $ny = $haut + max(40, (1230 - $haut - count($nom) * 68) / 2) + 60;
    foreach ($nom as $i => $l) { $o[] = socVaTexteG('GC VANK', 70, $p['accent'], 110, $ny + $i * 68, $l); }
    $o[] = socVaPied((array) ($d['shop'] ?? []), $p);
    return socVaFin($defs, $o);
}

/**
 * 6 · Le rendez-vous : le jour du post (ou la période) en capitales espacées, les heures de la boutique en grand, le
 * produit, « À très vite » en bandeau. Sur Noir par défaut. Un événement garde son dessin (la phrase, l'heure qu'elle cite,
 * la façade), avec ce fond.
 */
function socVaSvgRdv(array $d, ?array $logo, array $p): string
{
    $defs = []; $o = [];
    socVaTete($o, $d, $logo, $p);
    $L = (string) ($d['lang'] ?? 'fr');
    $x = SOC_VA_TEXTES[$L] ?? SOC_VA_TEXTES['fr'];
    $y = socVaAccroche($o, (string) ($d['accroche'] ?? ''), $p);
    $y = socVaTitre($o, (string) ($d['titre'] ?? ''), $y, $p['encre']);
    $quand = trim((string) (($d['periode'] ?? '') !== '' ? $d['periode'] : (($d['jour'] ?? '') !== '' ? socVaJour((string) $d['jour'], $L) : '')));
    if ($quand !== '') {
        $q = mb_strtoupper($quand);
        $o[] = socVaTexte('Gotham Medium', socVaTaille('sans', $q, 28, 18, 880, 8) ?? 18.0, $p['accent'], $y + 44, $q, 8);
        $y += 64;
    }
    $h = array_map(static fn ($v) => ltrim(substr($v, 0, 1), '0') . substr($v, 1), (array) ($d['heuresBoutique'] ?? []));
    if ($h !== []) {
        $txt = implode(' – ', $h);
        $t = count($h) > 1 ? 150 : 200;
        $t = socVaTaille('sans', $txt, $t, 90, 900, -3) ?? 90.0;
        $o[] = socVaTexte('Gotham Medium', $t, $p['accent'], $y + $t * 0.86, $txt, -3);
        $y += $t * 0.98;
    }
    if (!empty($d['produit']) && 1110 - $y > 180) { $o[] = socVaImageDans($defs, $d['produit'], !empty($d['produitDetoure']), !empty($d['produitTrait']), $p, 240, $y + 20, 600, 1110 - $y - 20, 'p'); }
    $o[] = socVaBandeau($x['bientot'], 1130, $p);
    $o[] = socVaPied((array) ($d['shop'] ?? []), $p);
    return socVaFin($defs, $o);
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
    $heures = trim((string) ($L === 'nl' && ($shop['hoursNl'] ?? '') !== '' ? $shop['hoursNl'] : ($shop['hours'] ?? '')));
    $d = ['shop' => $shop, 'lang' => $L, 'accroche' => $accroche, 'titre' => '', 'sous' => '', 'pastille' => '', 'bandeau' => $periode, 'evenement' => $prod === null,
        // Pour les autres modèles (10/12/2026) : la période et le jour du post, les heures de la boutique, la promotion en grand.
        'periode' => $periode, 'jour' => is_string($n['jour'] ?? null) ? (string) $n['jour'] : '', 'heuresBoutique' => socVaHeures($heures), 'grand' => '', 'gamme' => ''];
    if ($prod === null) {
        $d['titre'] = socFill((string) ($tpl['title'] ?? $tpl['name'] ?? ''), $shop, null, $L);
        $d['titre'] = trim((string) preg_replace('/\{[a-z_:0-9]+\}/', '', $d['titre']));
        $d['phrase'] = trim((string) ($n['phrase'] ?? ''));
        $d['heures'] = socVaHeures($d['phrase']);
        if ($d['bandeau'] === '') { $d['bandeau'] = $x['bientot']; }
        return $d;
    }
    $d['titre'] = (string) ($L === 'nl' && !empty($prod['nameNl']) ? $prod['nameNl'] : ($prod['name'] ?? ''));
    $d['gamme'] = trim((string) ($prod['gamme'] ?? ''));
    // Sans prix (le brief du community manager, 10/12/2026) : ni pastille de prix ni prix sous le titre ; la remise et
    // l'offre restent (c'est la promotion), sans le prix qui les accompagne.
    $sansPrix = !empty($n['sansPrix']);
    $prix = $sansPrix ? null : socVaNombre($prod['price'] ?? null);
    $kind = (string) ($tpl['promo']['kind'] ?? 'aucune');
    $remise = (int) ($n['remise'] ?? 0);
    $promo = $sansPrix ? null : socVaNombre($n['prixPromo'] ?? null);
    if ($kind === 'remise' && $remise > 0) {
        $d['pastille'] = $d['grand'] = '-' . $remise . ' %';
        if ($prix !== null) { $d['sous'] = sprintf($x['auLieu'], socVaPrix(round($prix * (100 - $remise) / 100, 2)), socVaPrix($prix)); }
    } elseif ($kind === 'offre' && ($n['offre'] ?? '') !== '') {
        $d['pastille'] = $d['grand'] = $L === 'nl' ? (SOC_VA_OFFRES_NL[(string) $n['offre']] ?? (string) $n['offre']) : (string) $n['offre'];
        if ($prix !== null) { $d['sous'] = sprintf($x['piece'], socVaPrix($prix)); }
    } elseif ($kind === 'prix' && $promo !== null) {
        $d['pastille'] = $d['grand'] = socVaPrix($promo) . ' €';
        if ($prix !== null) { $d['sous'] = sprintf($x['promo'], socVaPrix($prix)); }
    } elseif ($prix !== null) {
        $d['pastille'] = socVaPrix($prix) . ' €';
    }
    // « Le mot du boulanger » : la phrase du modèle, sinon une phrase de la marque (le même post, la même phrase).
    $mot = trim((string) ($L === 'nl' && !empty($vis['quoteNl']) ? $vis['quoteNl'] : ($vis['quote'] ?? '')));
    if ($mot === '') { $mots = $x['mots']; $mot = $mots[abs(crc32((string) ($n['jour'] ?? '') . '|' . ($prod['id'] ?? ''))) % count($mots)]; }
    $d['mot'] = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $mot)), 0, 160);
    $ville = socNomDePage((string) ($shop['name'] ?? ''));
    $d['signature'] = $ville !== '' ? sprintf($x['equipe'], $ville) : '';
    if ($d['bandeau'] === '') {
        $avec = $x['vitrine'] . ' · ' . $x['ouvert'] . ' ' . $heures;
        $d['bandeau'] = $heures !== '' && socVaLargeur('sans', 22, mb_strtoupper($avec), 1.3) <= 860 ? $avec : $x['vitrine'];
    }
    return $d;
}

/**
 * Le visuel d'un post de l'agent, de bout en bout : les données, l'image du produit (détourée si son fond est uni), la
 * façade ou l'illustration de saison pour un événement, le SVG, l'image (data:, JPEG). `$photo` : l'image du produit déjà
 * lue (socVisImage) et `cut` (une illustration du catalogue, déjà sans fond), ou null. `$fond` : un des SOC_VA_FONDS.
 */
function socVaPost(array $shop, array $tpl, ?array $prod, array $n, string $L, ?array $photo, string $fond = 'creme', string $style = 'vitrine', array $autres = []): string
{
    $d = socVaDonnees($shop, $tpl, $prod, $n, $L);
    $style = socVaStyle($style);
    if ($prod !== null && $photo !== null) {
        $d += socVaProduitImage($photo);
        // Plein cadre : la photo du webshop telle quelle (pas une illustration du catalogue).
        if (empty($photo['cut']) && empty($photo['detoure'])) { $d['photoBrute'] = $photo['img']; }
    }
    // La sélection : le produit du post et deux autres de sa gamme (`$autres` : [[produit, photo], …], relus par le serveur).
    if ($style === 'selection' && $prod !== null) {
        $avecPrix = empty($n['sansPrix']);
        $d['produits'] = [];
        foreach (array_merge([[$prod, $photo]], array_slice($autres, 0, 2)) as [$q, $ph]) {
            if (!is_array($q)) { continue; }
            $px = $avecPrix ? socVaNombre($q['price'] ?? null) : null;
            $d['produits'][] = ['titre' => (string) ($L === 'nl' && !empty($q['nameNl']) ? $q['nameNl'] : ($q['name'] ?? '')), 'prix' => $px !== null ? socVaPrix($px) . ' €' : '',
                'img' => null, 'detoure' => false, 'trait' => false];
            if (is_array($ph)) {
                $im = socVaProduitImage($ph);
                $k = count($d['produits']) - 1;
                $d['produits'][$k] = ['img' => $im['produit'], 'detoure' => $im['produitDetoure'], 'trait' => $im['produitTrait']] + $d['produits'][$k];
            }
        }
    }
    if ($prod === null) {
        $d['decor'] = socVaFacade((string) ($shop['id'] ?? '')) ?? socVaSaison((string) ($n['jour'] ?? date('Y-m-d')));
    }
    $fond = socVaFond($fond);
    // Plein cadre : le logo foncé, posé sur la photo claire du webshop, quel que soit le fond.
    return socVisRendre(socVaSvg($d, socVaLogo($style === 'plein' ? 'creme' : $fond), $fond, $style));
}

/** L'image d'un produit pour le dessin : détourée si son fond est uni (une illustration du catalogue l'est déjà). */
function socVaProduitImage(array $photo): array
{
    // Une photo de la Médiathèque déjà détourée (`detoure`, src/mediateka.php) se pose telle quelle.
    if (!empty($photo['detoure'])) { return ['produit' => $photo['img'], 'produitDetoure' => true, 'produitTrait' => false]; }
    $det = !empty($photo['cut']) ? $photo['img'] : socVaDetourer($photo['img']);
    return ['produit' => $det ?? $photo['img'], 'produitDetoure' => $det !== null, 'produitTrait' => !empty($photo['cut'])];
}

/** Le logo d'un fond : foncé sur un fond clair (Crème, Abricot), blanc sur un fond foncé (Ruby, Noir). */
function socVaLogo(string $fond): ?array
{
    return socVisLogo(SOC_VA_FONDS[socVaFond($fond)]['logoBlanc'] ? 'noir' : 'epure');
}
