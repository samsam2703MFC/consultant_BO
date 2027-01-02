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

/** La place du texte sur le visuel « La vitrine » (18/12/2026, maquette docs/maquettes/carte-post-textes-animation). */
const SOC_VA_POSITIONS = ['haut', 'gauche', 'bas'];
/** Le détourage travaille sur une image de cette largeur au plus (le produit est dessiné à 920 px au plus). */
const SOC_VA_DETOURAGE_MAX = 900;
/** Quatre coins qui s'écartent de plus que cela (sur un canal) : la photo n'a pas un fond uni, elle n'est pas détourée. */
const SOC_VA_COINS_ECART = 14;
/** Le fondu du détourage : sur ce nombre de pixels au plus autour du fond relié aux bords. */
const SOC_VA_FONDU = 4;
/** L'ombre portée d'une photo : un gris neutre plus foncé que le fond d'au plus cela (sur 255), relié au fond. */
const SOC_VA_OMBRE = 80;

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

/**
 * Le voile posé sur une image de film qui sert de fond (01/01/2027, §9.2 de la spec des films au
 * trait). Sans lui, les textes de la marque ne se lisent pas sur une photo. C'est la couleur du
 * fond de la charte qui voile — jamais du noir (règle de Sam du 27/12/2026).
 */
const SOC_VA_VOILE = 0.58;

/** Le fond demandé, s'il est de la liste ; sinon le Crème. */
function socVaFond(mixed $fond): string
{
    return is_string($fond) && isset(SOC_VA_FONDS[$fond]) ? $fond : 'creme';
}

/**
 * Les six mises en page d'un post (10/12/2026, Sam : « de cette qualité je devrais avoir 5-6 sortes de templates et de
 * vues », puis « Coder les six » devant la maquette consultant_BO panel/docs/maquettes/posts-gabarits). Une liste fermée :
 * un autre nom est la Vitrine, le dessin d'avant. « La gamme » montre trois produits : elle n'est que celle du modèle
 * `fp-gamme` (sfModeleGamme), et ce modèle n'a qu'elle.
 */
const SOC_VA_MISES = [
    'vitrine' => ['nom' => 'Vitrine', 'detail' => 'Centré, le produit au milieu, le prix en pastille.'],
    'plein' => ['nom' => 'Plein cadre', 'detail' => 'Le produit en très grand, le titre en bas à gauche.'],
    'prix' => ['nom' => 'Le prix', 'detail' => 'Le prix en géant, le produit qui déborde.'],
    'deux-tons' => ['nom' => 'Deux tons', 'detail' => 'Deux couleurs de la marque, le produit à cheval.'],
    'gamme' => ['nom' => 'La gamme', 'detail' => 'Trois produits de la gamme, comme une carte.'],
    'etiquette' => ['nom' => 'L’étiquette', 'detail' => 'Le produit en grand, le nom et le prix sur une étiquette de vitrine.'],
    // Les quatre de la maquette posts-modeles (11/12/2026, Sam : « fusionne avec ce qui est en place, comme maquette
    // supplémentaire ») : ajoutées aux six d'en ligne ; « En vitrine » et « Plein cadre » y étaient déjà.
    'selection' => ['nom' => 'La sélection', 'detail' => 'Trois produits d’une même gamme, côte à côte.', 'fond' => 'creme'],
    'promotion' => ['nom' => 'La promotion', 'detail' => 'La promotion ou le menu de TF Buddy en très grand.', 'fond' => 'ruby'],
    'mot' => ['nom' => 'Le mot du boulanger', 'detail' => 'Une phrase en grand, le produit en petit.', 'fond' => 'abricot'],
    'rdv' => ['nom' => 'Le rendez-vous', 'detail' => 'Un jour, des heures, une raison de venir.', 'fond' => 'noir'],
];

/** Le fond conseillé d'une mise en page (un fond choisi passe avant) : Crème, sauf pour les quatre ajoutées le 11/12. */
function socVaMiseFond(string $mise): string
{
    return socVaFond(SOC_VA_MISES[$mise]['fond'] ?? 'creme');
}

/**
 * La mise en page demandée, si elle est de la liste ; sinon la Vitrine. L'arche est retirée le 11/12/2026 (Sam, devant la
 * maquette consultant_BO panel/docs/maquettes/posts-prix-promos : « B L'étiquette ») : un onglet pas rechargé ou un brief
 * gardé qui la demande encore reçoit L'étiquette, qui a pris sa place.
 */
function socVaMise(mixed $mise): string
{
    if ($mise === 'arche') { return 'etiquette'; }
    return is_string($mise) && isset(SOC_VA_MISES[$mise]) ? $mise : 'vitrine';
}

/** Les offres livrées avec les modèles, dites en néerlandais sur la pastille d'une boutique flamande ; une autre reste telle quelle. */
const SOC_VA_OFFRES_NL = ['1 acheté = 1 offert' => '1 gekocht = 1 gratis'];

const SOC_VA_TEXTES = [
    'fr' => ['vitrine' => 'En vitrine', 'ouvert' => 'Ouvert', 'auLieu' => '%s € au lieu de %s €', 'piece' => '%s € la pièce', 'promo' => 'au lieu de %s €',
        'bientot' => 'À très vite en boutique', 'du' => 'Du %s au %s', 'jusque' => 'Jusqu’au %s', 'le' => 'Le %s', 'webshop' => 'En boutique et au webshop',
        'selection' => 'Notre sélection', 'equipe' => '— L’équipe de %s',
        // « Le mot du boulanger » sans phrase du réseau (`visual.quote` du modèle) : des phrases de la marque, sans fait à vérifier.
        'mots' => ['Préparé avec soin, pour vous, par toute l’équipe.', 'Le goût des bonnes choses, tout simplement.', 'Un petit plaisir qui fait la journée.'],
        'jours' => ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'],
        'mois' => ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']],
    'nl' => ['vitrine' => 'In de etalage', 'ouvert' => 'Open', 'auLieu' => '%s € i.p.v. %s €', 'piece' => '%s € per stuk', 'promo' => 'i.p.v. %s €',
        'bientot' => 'Tot snel in de winkel', 'du' => 'Van %s tot %s', 'jusque' => 'Tot %s', 'le' => 'Op %s', 'webshop' => 'In de winkel en in de webshop',
        'selection' => 'Onze selectie', 'equipe' => '— Het team van %s',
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
function socVaJour(string $iso, string $L, bool $mois = true, ?string $ref = null): string
{
    $t = strtotime($iso);
    if ($t === false) { return ''; }
    $x = SOC_VA_TEXTES[$L];
    // L'année d'une date à plus de six mois du jour du post (ou d'aujourd'hui) (12/12/2026, maquette
    // cm-promos-creneaux-mois : « tot 5 december » se lisait 2026 pour une promotion qui finit en 2028) ; « 31 janvier »
    // lu en décembre reste sans année.
    $r = strtotime($ref ?? date('Y-m-d')) ?: time();
    $an = $mois && abs($t - $r) > 183 * 86400 ? ' ' . date('Y', $t) : '';
    return $x['jours'][(int) date('w', $t)] . ' ' . (int) date('j', $t) . ($mois ? ' ' . $x['mois'][(int) date('n', $t) - 1] . $an : '');
}

/**
 * Le bandeau d'une promotion du réseau (12/12/2026, maquette consultant_BO panel/docs/maquettes/cm-promos-creneaux-mois,
 * « Coder la maquette ») : ses créneaux d'abord (« Elke zaterdag en zondag · van 6 tot 18 u », « Chaque samedi et dimanche ·
 * de 6 h à 18 h »), puis sa fin si la ligne tient ; sans créneau, « Tous les jours · jusqu’au … » une fois commencée.
 * Rien d'inventé : sans dates ni créneau, rien.
 */
function socVaPeriodePromo(array $promo, string $L, ?string $jour): string
{
    $fin = socVaPeriode($promo['du'] ?? null, $promo['au'] ?? null, $L, $jour);
    $cs = (array) ($promo['creneaux'] ?? []);
    $tient = static fn (string $t): bool => socVaLargeur('sans', 17, mb_strtoupper($t), 1.3) <= 860;   // le bandeau descend à 17 px
    if (!$cs) {
        $tous = $L === 'nl' ? 'Elke dag' : 'Tous les jours';
        $jusque = $jour !== null && !empty($promo['au']) && (empty($promo['du']) || (string) $promo['du'] < $jour);
        return $jusque && $tient($tous . ' · ' . $fin) ? $tous . ' · ' . lcfirst($fin) : $fin;
    }
    if (count($cs) === 1) {
        $c = $cs[0];
        $j = socPromoJoursTexte((array) $c['jours'], $L);
        if ($L === 'fr' && count((array) $c['jours']) < 7 && !str_starts_with($j, 'du ')) { $j = 'chaque ' . $j; }
        $toute = ($c['de'] ?? '00:00') <= '00:00' && ($c['a'] ?? '23:59') >= '23:59';
        $h = $toute ? '' : ($L === 'nl' ? 'van ' . socPromoHeure((string) $c['de'], 'nl') . ' tot ' . socPromoHeure((string) $c['a'], 'nl') . ' u'
            : 'de ' . socPromoHeure((string) $c['de'], 'fr') . ' à ' . socPromoHeure((string) $c['a'], 'fr'));
        $t = implode(' · ', array_filter([mb_strtoupper(mb_substr($j, 0, 1)) . mb_substr($j, 1), $h]));
    } else {
        $t = socPromoCreneauTexte($promo, $L);
        $t = mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
    }
    return $fin !== '' && $tient($t . ' · ' . $fin) ? $t . ' · ' . lcfirst($fin) : $t;
}

/**
 * La période d'une promotion : « Du lundi 14 au dimanche 20 décembre », « Le mardi 15 décembre ». Avec le jour du post
 * (`$jour`, une promotion du réseau, 11/12/2026 : Sam, « bandeau jusqu’au ») : déjà commencée, « Jusqu’au dimanche 31
 * janvier » ; sans fin, rien.
 */
function socVaPeriode(?string $du, ?string $au, string $L, ?string $jour = null): string
{
    $x = SOC_VA_TEXTES[$L];
    if ($jour !== null && $au && (!$du || $du < $jour)) { return sprintf($x['jusque'], socVaJour($au, $L, true, $jour)); }
    if (!$du || !$au) { return ''; }
    if ($du === $au) { return sprintf($x['le'], socVaJour($du, $L, true, $jour)); }
    $memeMois = substr($du, 0, 7) === substr($au, 0, 7);
    return sprintf($x['du'], socVaJour($du, $L, !$memeMois, $jour), socVaJour($au, $L, true, $jour));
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
    // L'ombre portée de la photo (10/12/2026, maquette posts-gabarits : sur Ruby ou Noir, une tache grise restait sous le
    // croissant, le cougnou) : le gris neutre, plus foncé que le fond d'au plus SOC_VA_OMBRE, relié au fond, devient une
    // ombre noire transparente (la part de lumière qu'il retire), qui va sur tous les fonds. Un gris très foncé (l'ardoise
    // d'une bûche) ou coloré (une croûte) reste au produit.
    $lum = ($fond[0] + $fond[1] + $fond[2]) / 3;
    $ombre = [];
    $file2 = [];
    for ($i = 0; $i < $n; $i++) { if ($vu[$i] >= 0) { $file2[] = $i; } }
    for ($k = 0; $k < count($file2); $k++) {
        $i = $file2[$k]; $x = $i % $w;
        foreach ([$x > 0 ? $i - 1 : -1, $x < $w - 1 ? $i + 1 : -1, $i - $w, $i + $w] as $j) {
            if ($j < 0 || $j >= $n || $vu[$j] >= 0 || isset($ombre[$j])) { continue; }
            $c = $px[$j]; $r = ($c >> 16) & 255; $g = ($c >> 8) & 255; $b = $c & 255;
            $l = ($r + $g + $b) / 3;
            if (max($r, $g, $b) - min($r, $g, $b) > 14 || $l >= $lum - 4 || $lum - $l > SOC_VA_OMBRE) { continue; }
            $ombre[$j] = min(1.0, ($lum - $l) / max(1.0, $lum) * 1.6);
            $file2[] = $j;
        }
    }
    $out = imagecreatetruecolor($w, $h);
    imagealphablending($out, false); imagesavealpha($out, true);
    for ($i = 0; $i < $n; $i++) {
        $d = $ecart[$i];
        $c = $px[$i] & 0xFFFFFF;
        if (isset($ombre[$i])) { $a = (int) round(127 * (1 - $ombre[$i])); $c = 0; }
        elseif ($vu[$i] < 0) { $a = 0; }
        elseif ($d <= 10) { $a = 127; }
        else {
            $a = (int) round(127 * (42 - $d) / 32);
            // Le fondu garde la couleur du produit, sans le gris du fond qui s'y mêlait (le liseré clair sur un fond foncé).
            $o = 1 - $a / 127;
            if ($o > 0.05) {
                $v = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
                for ($q = 0; $q < 3; $q++) { $v[$q] = (int) max(0, min(255, round($fond[$q] + ($v[$q] - $fond[$q]) / $o))); }
                $c = ($v[0] << 16) | ($v[1] << 8) | $v[2];
            }
        }
        imagesetpixel($out, $i % $w, intdiv($i, $w), ($a << 24) | $c);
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

/**
 * Le fond du visuel : l'aplat de la charte, ou l'image d'un instant de film voilée par cet aplat.
 *
 * « On choisit un instant du film ; l'image de cet instant devient le FOND du visuel. Par-dessus :
 * la vraie photo du produit, le trait, le logo, les textes » (§9.2). Le produit n'est jamais
 * redessiné : il reste la photo du webshop, posée par-dessus comme d'habitude.
 */
function socVaFondSvg(array $d, array $p, float $W, float $H): string
{
    $rect = static fn (string $classe, string $fin): string => '<rect class="' . $classe . '" width="' . socVisN($W) . '" height="' . socVisN($H) . '" fill="' . $p['fond'] . '"' . $fin . '/>';
    $aplat = $rect('va-fond', '');
    $voile = $rect('va-voile', ' opacity="' . SOC_VA_VOILE . '"');
    $film = is_array($d['fondFilm'] ?? null) && isset($d['fondFilm']['data']) ? $d['fondFilm'] : null;

    // Une VIDÉO ne peut pas entrer dans un SVG : le film passe sous le dessin, à la régie, et
    // l'image fixe garde son aplat. Le voile est dessiné mais caché : le modèle d'animation
    // (src/anime.php) échange les deux, et lui seul — « sa photo pour Instagram, sa vidéo pour
    // Facebook, exactement comme aujourd'hui » (§9.2).
    if (!empty($d['fondFilmVideo'])) {
        return $aplat . $rect('va-voile', ' opacity="' . SOC_VA_VOILE . '" style="display:none"');
    }
    if ($film === null) { return $aplat; }

    // L'aplat d'abord (si l'image ne couvrait pas tout), l'image en « slice » (elle remplit le
    // cadre sans se déformer), puis le voile de la même couleur : le décor se voit, les textes se lisent.
    return $aplat
        . '<image class="va-fond-film" x="0" y="0" width="' . socVisN($W) . '" height="' . socVisN($H) . '" preserveAspectRatio="xMidYMid slice" xlink:href="' . $film['data'] . '"/>'
        . $voile;
}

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

/** Le pied : l'adresse de la boutique et son téléphone (le téléphone tombe s'il ne tient pas) ; centré, ou à `$x` aligné. */
function socVaPied(array $shop, array $p = SOC_VA_FONDS['creme'], float $x = 540, string $ancre = 'middle', float $y = 1282, ?string $couleur = null): string
{
    $adr = trim((string) preg_replace(['/\s*,\s*/u', '/\s+/u'], [' · ', ' '], (string) ($shop['address'] ?? '')));
    $tel = trim((string) ($shop['phone'] ?? ''));
    if ($adr === '' && $tel === '') { return ''; }
    $avecTel = $adr !== '' && $tel !== '' && socVaLargeur('sans', 19, "$adr | $tel", 1) <= 920;
    $txt = $adr !== '' ? socVisEsc($adr) : socVisEsc($tel);
    if ($avecTel) { $txt .= '<tspan dx="12" fill="' . $p['accent'] . '">|</tspan><tspan dx="12">' . socVisEsc($tel) . '</tspan>'; }
    return '<text x="' . socVisN($x) . '" y="' . socVisN($y) . '" text-anchor="' . $ancre . '" font-family="Gotham Light" font-size="19" letter-spacing="1" fill="' . ($couleur ?? $p['pied']) . '">' . $txt . '</text>';
}

/**
 * Le SVG du post. `$d` : shop (socShop), lang, accroche, titre, sous (une ligne sous le titre), pastille (texte ou ''),
 * bandeau, produit (l'image : ['data','w','h'], ou null), produitDetoure (bool), produitTrait (une illustration du catalogue), phrase et heures (un événement),
 * decor (la façade ou l'illustration de saison, ou null). `$logo` : le logo du fond (socVaLogo). `$fond` : un des
 * SOC_VA_FONDS (socVaFond).
 */
function socVaSvg(array $d, ?array $logo, string $fond = 'creme', string $mise = 'vitrine'): string
{
    [$W, $H] = SOC_VA_DIM;
    $p = SOC_VA_FONDS[socVaFond($fond)];
    // Les autres mises en page (un événement garde la Vitrine : sa façade, son heure en grand).
    $mise = socVaMise($mise);
    // Les quatre ajoutées (11/12/2026), quand les données le permettent ; sinon la Vitrine, plus bas.
    $produit = empty($d['evenement']);
    $plan = match ($mise) {
        'selection' => $produit && count((array) ($d['selection'] ?? [])) >= 2 ? 'socVaSvgSelection' : null,
        'promotion' => $produit && ($d['promoGrand'] ?? '') !== '' ? 'socVaSvgPromotion' : null,
        'mot' => $produit && !empty($d['produit']) ? 'socVaSvgMot' : null,
        'rdv' => $produit ? 'socVaSvgRdv' : null,
        default => null,
    };
    if ($plan !== null) { return $plan($d, $logo, $p); }
    if (in_array($mise, ['selection', 'promotion', 'mot', 'rdv'], true)) { $mise = 'vitrine'; }
    if ($mise !== 'vitrine' && empty($d['evenement'])) { return socVaSvgMise($d, $logo, $p, $mise); }
    $defs = []; $o = [];
    // Chaque élément dans son groupe (`va-…`, 18/12/2026, maquette docs/maquettes/carte-post-textes-animation) : les modèles
    // d'animation (src/anime.php) les font bouger ; l'image fixe n'en change pas.
    $g = static fn (string $classe, string $svg, string $style = ''): string => $svg === '' ? '' : '<g class="va-' . $classe . '"' . ($style !== '' ? ' style="' . $style . '"' : '') . '>' . $svg . '</g>';
    $tete = '<rect x="30" y="30" width="1020" height="1290" rx="12" fill="none" stroke="' . $p['accent'] . '" stroke-width="2"/>';
    if ($logo) { $tete .= '<image x="375" y="76" width="330" height="56" preserveAspectRatio="xMidYMid meet" xlink:href="' . $logo['data'] . '"/>'; }
    $ville = mb_strtoupper(socNomDePage((string) ($d['shop']['name'] ?? '')));
    if ($ville !== '') { $tete .= socVaTexte('Gotham Medium', socVaTaille('sans', $ville, 17, 12, 800, 5.4) ?? 12, $p['accent'], 172, $ville, 5.4); }
    $tete .= '<rect x="512" y="198" width="56" height="2" fill="' . $p['accent'] . '"/>';
    $o[] = socVaFondSvg($d, $p, $W, $H);
    $o[] = $g('tete', $tete);
    // La place du texte (18/12/2026) : en haut (d'office), à gauche ou en bas ; un événement garde la sienne.
    $pos = (string) ($d['position'] ?? 'haut');
    if (!empty($d['evenement']) || !in_array($pos, SOC_VA_POSITIONS, true)) { $pos = 'haut'; }
    // Le défilement (modèle d'animation « Les produits défilent ») : les produits d'une sélection, l'un après l'autre à
    // la même place, chacun avec son titre et son prix.
    $defile = empty($d['evenement']) ? array_values(array_filter((array) ($d['defile'] ?? []), 'is_array')) : [];
    $acc = trim((string) ($d['accroche'] ?? ''));
    $sous = trim((string) ($d['sous'] ?? ''));
    $bandeau = trim((string) ($d['bandeau'] ?? ''));
    $basBandeau = $bandeau !== '' ? 1130 : 1240;
    // Le titre, à sa place ($x null : centré ; sinon aligné à gauche) : [son SVG, le bas du titre].
    $titreDe = static function (string $titre, float $y, ?float $x) use ($p): array {
        $t = [];
        $bas = $x === null ? socVaTitre($t, $titre, $y, $p['accent']) : socVaTitreA($t, $titre, $x, $y, 620, 96, 80, $p['accent']);
        return [implode('', $t), $bas];
    };
    // Le texte : l'accroche, le titre, la ligne dessous ; `$yTitre` : où le titre commence.
    $texte = static function (float $y0, ?float $x, string $titre) use ($acc, $sous, $p, $titreDe, $g): array {
        $s = ''; $y = $y0;
        if ($acc !== '') {
            if ($x === null && ($t = socVaTaille('script', $acc, 34, 24, 860)) !== null) { $s .= $g('accroche', socVaTexte('Playwrite DE VA Light', $t, $p['accent'], $y0 + 48, $acc)); $y = $y0 + 68; }
            elseif ($x !== null && ($t = socVaTaille('script', $acc, 30, 22, 600)) !== null) { $s .= $g('accroche', socVaTexteA('Playwrite DE VA Light', $t, $p['accent'], $x, $y0 + 48, $acc)); $y = $y0 + 68; }
        }
        return [$s, $y];
    };
    $sousDe = static function (float $y, ?float $x) use ($sous, $p, $g): array {
        if ($sous === '') { return ['', $y]; }
        $t = socVaTaille('sans', $sous, 30, 22, $x === null ? 880 : 620) ?? 22.0;
        $svg = $x === null ? socVaTexte('Gotham Light', $t, $p['encre'], $y + 40, $sous) : socVaTexteA('Gotham Light', $t, $p['encre'], $x, $y + 40, $sous);
        return [$g('sous', $svg), $y + 56];
    };

    if (empty($d['evenement'])) {
        $xTexte = $pos === 'gauche' ? 90.0 : null;
        $titre = (string) ($d['titre'] ?? '');
        $deux = !empty($d['titreDeux']) || $defile !== [] || $pos !== 'haut';
        if ($pos === 'bas') {
            // En bas : la photo d'abord, sous le filet ; le texte (place de deux lignes réservée) entre elle et le bandeau.
            $hTexte = ($acc !== '' ? 68 : 0) + SOC_VA_DEUX_LIGNES + ($sous !== '' ? 56 : 0);
            $haut = 222.0; $bas = $basBandeau - 20 - $hTexte;
            [$sAcc, $yT] = $texte($bas, null, $titre);
        } else {
            [$sAcc, $yT] = $texte(214.0, $xTexte, $titre);
            [, $yFin] = $titreDe($titre, $yT, $xTexte);
            if ($deux) { $yFin = max($yFin, $yT + SOC_VA_DEUX_LIGNES); }
            [, $yFin] = $sousDe($yFin, $xTexte);
            $haut = $yFin + 14; $bas = $basBandeau - 20;
        }
        $o[] = $sAcc;
        // Le prix : en face du titre à gauche, sinon en haut à droite de la photo.
        $cyPrix = $pos === 'gauche' ? 340.0 : ($pos === 'bas' ? $haut + 96 : $haut + 100);
        $prixDe = static fn (string $txt): string => $txt === '' ? '' : $g('prix', socVaPastille(870, $cyPrix, $txt, $p), 'transform-origin:870px ' . socVisN($cyPrix) . 'px');
        $photoDe = static function (array &$defs, ?array $img, bool $detoure, bool $trait, string $k) use ($haut, $bas, $p, $g): string {
            if (!$img || $bas - $haut <= 200) { return ''; }
            if ($detoure) {
                // Une illustration du catalogue (un dessin au trait, `produitTrait`) prend la couleur claire d'un fond foncé,
                // comme la façade : rouge sur Ruby, elle disparaissait (10/12/2026). Une photo détourée garde ses couleurs.
                $teinte = '';
                if ($trait && $p['teinte'] !== null) {
                    $defs[] = '<filter id="va-teinte-p' . $k . '"><feFlood flood-color="' . $p['teinte'] . '"/><feComposite in2="SourceAlpha" operator="in"/></filter>';
                    $teinte = ' filter="url(#va-teinte-p' . $k . ')"';
                }
                return $g('photo', '<image x="80" y="' . socVisN($haut) . '" width="920" height="' . socVisN($bas - $haut) . '" preserveAspectRatio="xMidYMid meet"' . $teinte . ' xlink:href="' . $img['data'] . '"/>');
            }
            return $g('photo', socVisPhotoDans($defs, $img, [], 160, $haut + 10, 760, $bas - $haut - 10, true, 18, null));
        };
        $yTitre = $yT;
        if ($defile !== []) {
            foreach ($defile as $k => $x) {
                [$sT] = $titreDe((string) ($x['titre'] ?? ''), $yTitre, $xTexte);
                $o[] = '<g class="va-produit va-produit-' . $k . '">' . $photoDe($defs, is_array($x['img'] ?? null) ? $x['img'] : null, !empty($x['detoure']), !empty($x['trait']), (string) $k)
                    . $g('titre', $sT) . $prixDe((string) ($x['prix'] ?? '')) . '</g>';
            }
        } else {
            [$sT, $yF] = $titreDe($titre, $yTitre, $xTexte);
            $o[] = $g('titre', $sT);
            if ($deux) { $yF = max($yF, $yTitre + SOC_VA_DEUX_LIGNES); }
            [$sS] = $sousDe($yF, $xTexte);
            $o[] = $sS;
            // Le produit, en grand, à sa place ; la pastille en haut à droite de sa place.
            $img = $d['produit'] ?? null;
            if ($img && $bas - $haut > 200 && !empty($d['cadeau'])) {
                // Avec le cadeau d'une promotion (12/12/2026) : les deux côte à côte, le cadeau incliné en bas à droite.
                $o[] = $g('photo', socVaAvecCadeau($defs, $d, $p, 80, $haut, 920, $bas - $haut, $img, !empty($d['produitDetoure']), !empty($d['produitTrait']), false));
            } else {
                $o[] = $photoDe($defs, $img, !empty($d['produitDetoure']), !empty($d['produitTrait']), '');
            }
            $o[] = $prixDe((string) ($d['pastille'] ?? ''));
        }
    } else {
        $y = 214.0;
        if ($acc !== '' && ($t = socVaTaille('script', $acc, 34, 24, 860)) !== null) { $o[] = $g('accroche', socVaTexte('Playwrite DE VA Light', $t, $p['accent'], 262, $acc)); $y = 282; }
        $yT = $y;
        $t = [];
        $y = socVaTitre($t, (string) ($d['titre'] ?? ''), $y, $p['accent']);
        $o[] = $g('titre', implode('', $t));
        // La phrase d'un message du magasin (16/12/2026) : toujours la place de deux lignes, la photo ne bouge pas.
        if (!empty($d['titreDeux'])) { $y = max($y, $yT + SOC_VA_DEUX_LIGNES); }
        [$sS, $y] = $sousDe($y, null);
        $o[] = $sS;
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
        if ($bandeau !== '') { $o[] = $g('bandeau', socVaBandeau($bandeau, $y + 18, $p)); $y += 18 + 74 + 20; $bandeau = ''; }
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
    if ($bandeau !== '') { $o[] = $g('bandeau', socVaBandeau($bandeau, 1130, $p)); }
    $o[] = $g('pied', socVaPied((array) ($d['shop'] ?? []), $p));

    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="' . $W . '" height="' . $H . '" viewBox="0 0 ' . $W . ' ' . $H . '">'
        . ($defs ? '<defs>' . implode('', $defs) . '</defs>' : '') . implode('', $o) . '</svg>';
}

/* --- les quatre mises en page ajoutées (11/12/2026, maquette posts-modeles) --------------------------------------- */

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
    $o[] = socVaFondSvg($d, $p, $W, $H);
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

/**
 * Une ligne centrée de `$max` à `$min`, sinon deux lignes à `$min` (la dernière finie par « … ») : jamais plus large que
 * `$largeur`. Rend le bas du texte (11/12/2026 : un nom long sortait du cadre, sur une seule ligne).
 */
function socVaLignesC(array &$o, string $famille, string $texte, float $max, float $min, float $largeur, string $couleur, float $y): float
{
    $police = str_starts_with($famille, 'Gotham') ? 'sans' : 'display';
    $t = socVaTaille($police, $texte, $max, $min, $largeur);
    if ($t !== null) { $o[] = socVaTexte($famille, $t, $couleur, $y + $t * 0.95, $texte); return $y + $t * 1.4; }
    $lignes = socVisLignes($police, $min, $texte, $largeur, 2);
    foreach ($lignes as $i => $l) { $o[] = socVaTexte($famille, $min, $couleur, $y + $min * 0.95 + $i * $min * 1.25, $l); }
    return $y + $min * 0.95 + (count($lignes) - 1) * $min * 1.25 + $min * 0.45;
}

/** Un texte aligné à gauche (SVG). */
function socVaTexteG(string $famille, float $taille, string $couleur, float $x, float $y, string $texte, float $espacement = 0.0): string
{
    return '<text x="' . socVisN($x) . '" y="' . socVisN($y) . '" font-family="' . socVisEsc($famille) . '" font-size="' . socVisN($taille) . '"'
        . ($espacement != 0.0 ? ' letter-spacing="' . socVisN($espacement) . '"' : '') . ' fill="' . $couleur . '">' . socVisEsc($texte) . '</text>';
}

/**
 * La sélection (ajoutée le 11/12/2026) : deux à quatre produits côte à côte, leur nom dessous (et leur prix, avec le prix).
 * La phrase (12/12/2026, maquette consultant_BO panel/docs/maquettes/posts-phrase-produits, Sam : « Coder avec les recos ») :
 * le titre est la phrase du post (`phraseSel`, une des phrases du réseau ou celle du franchisé, relue : sfAbPhrase), à la
 * typo du titre (Vank, une ou deux lignes), sous son accroche manuscrite (`accrocheSel`, sinon la gamme) ; sans phrase,
 * « Notre sélection ». La place de la phrase est TOUJOURS celle de deux lignes (Sam : « faire toujours en sorte que les
 * photos aient la même taille que s'il y avait deux lignes ») : les produits ne changent ni de taille ni de place avec
 * elle. Ils sont posés sur une même ligne, rognés à leur taille, leurs noms juste dessous, le groupe centré entre la
 * phrase et le bandeau.
 */
function socVaSvgSelection(array $d, ?array $logo, array $p): string
{
    $defs = []; $o = [];
    socVaTete($o, $d, $logo, $p);
    $x = SOC_VA_TEXTES[(string) ($d['lang'] ?? 'fr')] ?? SOC_VA_TEXTES['fr'];
    $acc = trim((string) ($d['accrocheSel'] ?? ''));
    $gamme = trim((string) ($d['gamme'] ?? ''));
    $y = socVaAccroche($o, $acc !== '' ? $acc : ($gamme !== '' ? $gamme : (string) ($d['accroche'] ?? '')), $p);
    $phrase = trim((string) ($d['phraseSel'] ?? ''));
    $y = max($y + 76 + 86 + 16, socVaTitre($o, $phrase !== '' ? $phrase : $x['selection'], $y, $p['accent']));
    $ps = array_slice((array) $d['selection'], 0, 4);
    $n = max(2, count($ps));
    $larg = [2 => 400, 3 => 300, 4 => 222][$n]; $pas = [2 => 420, 3 => 300, 4 => 226][$n];
    $x0 = 540 - ($pas * (count($ps) - 1)) / 2 - $larg / 2;
    $t = $n === 4 ? 24 : 27; $hMax = [2 => 470, 3 => 420, 4 => 380][$n];
    $imgs = []; $hs = [0.0]; $nl = 1; $prix = false;
    foreach ($ps as $i => $q) {
        $im = !empty($q['img']) ? (!empty($q['detoure']) ? socVaRogner($q['img']) : $q['img']) : null;
        $imgs[$i] = $im;
        $hs[$i] = $im ? min($hMax, $larg * (float) ($im['h'] ?? 1) / max(1.0, (float) ($im['w'] ?? 1))) : 0.0;
        $nl = max($nl, count(socVisLignes('sans', $t, (string) ($q['titre'] ?? ''), min($larg, $pas) - 16, 3)));
        $prix = $prix || ($q['prix'] ?? '') !== '';
    }
    $haut = max($hs);
    $groupe = $haut + 40 + $nl * ($t + 6) + ($prix ? 36 : 0);
    $sol = $y + 40 + max(0.0, (1090 - $y - 40 - $groupe) / 2) + $haut;
    foreach ($ps as $i => $q) {
        $cx = $x0 + $i * $pas;
        if ($imgs[$i]) { $o[] = socVaImageDans($defs, $imgs[$i], !empty($q['detoure']), !empty($q['trait']), $p, $cx, $sol - $hs[$i], $larg, $hs[$i], 's' . $i); }
        // Les noms de deux produits voisins gardent de l'air entre eux, sur trois lignes au plus (11/12/2026).
        $lignes = socVisLignes('sans', $t, (string) ($q['titre'] ?? ''), min($larg, $pas) - 16, 3);
        foreach ($lignes as $k => $l) { $o[] = socVaTexte('Gotham Medium', $t, $p['accent'], $sol + 40 + $t + $k * ($t + 6), $l, 0, $cx + $larg / 2); }
        if (($q['prix'] ?? '') !== '') { $o[] = socVaTexte('Gotham Light', 24, $p['encre'], $sol + 40 + $t + count($lignes) * ($t + 6) + 8, (string) $q['prix'], 0, $cx + $larg / 2); }
    }
    $o[] = socVaBandeau((string) ($d['bandeau'] ?? ''), 1130, $p);
    $o[] = socVaPied((array) ($d['shop'] ?? []), $p);
    return socVaFin($defs, $o);
}

/**
 * La promotion (ajoutée le 11/12/2026) : la remise, l'offre ou le prix promotionnel en très grand (Vank), le produit dessous, sa photo, la
 * période en bandeau. Sur Ruby par défaut.
 */
function socVaSvgPromotion(array $d, ?array $logo, array $p): string
{
    $defs = []; $o = [];
    socVaTete($o, $d, $logo, $p);
    $y = socVaAccroche($o, (string) ($d['accroche'] ?? ''), $p);
    $g = (string) $d['promoGrand'];
    $t = socVaTaille('display', $g, 330, 120, 900);
    // Sous la ligne de base, la place de la virgule et des jambages (« −5,00 € ») : le nom dessous ne les touche pas (11/12/2026).
    if ($t !== null) { $o[] = socVaTexte('GC VANK', $t, $p['accent'], $y + $t * 0.88, $g); $y += $t * 1.08; }
    else {
        $lignes = socVisLignes('display', 120, mb_strtoupper($g), 900, 2);
        foreach ($lignes as $i => $l) { $o[] = socVaTexte('GC VANK', 120, $p['accent'], $y + 110 + $i * 118, $l); }
        $y += 118 * count($lignes) + 24;
    }
    $titre = trim((string) ($d['titre'] ?? ''));
    if ($titre !== '') { $y = socVaLignesC($o, 'Gotham Light', $titre, 36, 24, 880, $p['encre'], $y); }
    $sous = trim((string) ($d['sous'] ?? ''));
    if ($sous !== '') { $o[] = socVaTexte('Gotham Light', socVaTaille('sans', $sous, 26, 20, 880) ?? 20.0, $p['encre'], $y + 32, $sous); $y += 44; }
    $bandeau = trim((string) ($d['bandeau'] ?? ''));
    $bas = $bandeau !== '' ? 1110 : 1230;
    if (!empty($d['produit']) && $bas - $y > 180) { $o[] = socVaAvecCadeau($defs, $d, $p, 150, $y + 10, 780, $bas - $y - 10, $d['produit'], !empty($d['produitDetoure']), !empty($d['produitTrait']), false); }
    if ($bandeau !== '') { $o[] = socVaBandeau($bandeau, 1130, $p); }
    $o[] = socVaPied((array) ($d['shop'] ?? []), $p);
    return socVaFin($defs, $o);
}

/**
 * Le mot du boulanger (ajouté le 11/12/2026) : une phrase en grand, manuscrite, signée de l'équipe ; le produit en petit, son nom en Vank.
 * Sans cadre, sur Abricot par défaut. La phrase est celle du modèle (`visual.quote` / `quoteNl`), sinon une phrase de la
 * marque (SOC_VA_TEXTES, `mots`) : jamais un texte d'un modèle d'IA.
 */
/** La hauteur d'un titre sur deux lignes (socVaTitre : 76 + 86 + 16). */
const SOC_VA_DEUX_LIGNES = 178.0;

/**
 * Les lignes du mot du boulanger, entre guillemets ; « » » ne reste jamais seul sur sa ligne (16/12/2026, maquette
 * consultant_BO panel/docs/maquettes/cm-message-visuel) : le dernier mot descend avec lui.
 */
function socVaMotLignes(string $mot, float $taille, float $largeur, int $max = 9): array
{
    $l = socVisLignes('script', $taille, '« ' . trim($mot) . ' »', $largeur, $max);
    $n = count($l);
    if ($n > 1 && $l[$n - 1] === '»' && ($k = mb_strrpos($l[$n - 2], ' ')) !== false) {
        $l[$n - 1] = mb_substr($l[$n - 2], $k + 1) . ' »';
        $l[$n - 2] = mb_substr($l[$n - 2], 0, $k);
    }
    return $l;
}

/** Le nom court d'un produit, pour une accroche : la partie avant « - », « – » ou « — » (« Bûche Chocolat - 4/6 personnes »). */
function socVaNomCourt(string $nom): string
{
    $c = trim((string) preg_split('/\s[-–—]\s/u', trim($nom), 2)[0]);
    return $c !== '' ? $c : trim($nom);
}

/**
 * Le message d'un magasin (16/12/2026, maquette consultant_BO panel/docs/maquettes/cm-message-visuel, Sam : « il faut que le
 * message que je mets dans le chat box se retrouve dans le visuel ») : la phrase que Trooper a écrite pour l'image (relue
 * par le Marketing et par la charte du réseau) et son bandeau, dans la mise en page choisie. Vitrine et Rendez-vous : la
 * phrase en titre (la place de deux lignes gardée), le nom court du produit en accroche ; la Vitrine dit le bandeau (et les
 * heures s'il reste la place), le Rendez-vous le prend pour son jour ; Le mot du boulanger : la phrase en grand, le bandeau
 * dessous (`quand`, 17/12/2026 : le jour ou la date du message ne se perd plus, maquette consultant_BO
 * panel/docs/maquettes/cm-message-visuel/date-gardee), le produit en petit. `$annonce` : {titre, bandeau}.
 */
function socVaAnnonce(array $d, array $annonce, ?array $prod, array $shop, string $L, string $mise): array
{
    $phrase = trim((string) ($annonce['titre'] ?? ''));
    if ($phrase === '' || $prod === null) { return $d; }
    $bandeau = trim((string) ($annonce['bandeau'] ?? ''));
    $court = socVaNomCourt((string) ($L === 'nl' && !empty($prod['nameNl']) ? $prod['nameNl'] : ($prod['name'] ?? '')));
    if ($mise === 'mot') { return ['mot' => $phrase, 'titre' => $court, 'quand' => $bandeau] + $d; }
    $d = ['accroche' => $court, 'titre' => $phrase, 'titreDeux' => true, 'sous' => ''] + $d;
    if ($mise === 'rdv') { return $bandeau !== '' ? ['periode' => $bandeau] + $d : $d; }
    if ($bandeau !== '') {
        $x = SOC_VA_TEXTES[$L] ?? SOC_VA_TEXTES['fr'];
        $heures = trim((string) ($L === 'nl' && ($shop['hoursNl'] ?? '') !== '' ? $shop['hoursNl'] : ($shop['hours'] ?? '')));
        $avec = $bandeau . ' · ' . $x['ouvert'] . ' ' . $heures;
        $d['bandeau'] = $heures !== '' && socVaLargeur('sans', 22, mb_strtoupper($avec), 1.3) <= 860 ? $avec : $bandeau;
    }
    return $d;
}

function socVaSvgMot(array $d, ?array $logo, array $p): string
{
    $defs = []; $o = [];
    socVaTete($o, $d, $logo, $p, false);
    $mot = trim((string) ($d['mot'] ?? ''));
    $t = 76; $lignes = socVaMotLignes($mot, $t, 860, 9);
    while (count($lignes) > 4 && $t > 52) { $t -= 6; $lignes = socVaMotLignes($mot, $t, 860, 5); }
    $y = 300.0;
    foreach ($lignes as $i => $l) { $o[] = socVaTexteG('Playwrite DE VA Light', $t, $p['accent'], 110, $y + $t + $i * $t * 1.38, $l); }
    $y += $t + (count($lignes) - 1) * $t * 1.38 + 70;
    $quand = trim((string) ($d['quand'] ?? ''));
    if ($quand !== '') { $o[] = socVaTexteG('Gotham Medium', 30, $p['accent'], 110, $y, mb_strtoupper($quand), 3.4); $y += 56; }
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

/**
 * Le rendez-vous (ajouté le 11/12/2026) : le jour du post (ou la période) en capitales espacées, les heures de la boutique en grand, le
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
    $yT = $y;
    $y = socVaTitre($o, (string) ($d['titre'] ?? ''), $y, $p['encre']);
    if (!empty($d['titreDeux'])) { $y = max($y, $yT + SOC_VA_DEUX_LIGNES); }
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
    if (!empty($d['produit']) && 1110 - $y > 180) { $o[] = socVaAvecCadeau($defs, $d, $p, 240, $y + 20, 600, 1110 - $y - 20, $d['produit'], !empty($d['produitDetoure']), !empty($d['produitTrait']), false); }
    $o[] = socVaBandeau($x['bientot'], 1130, $p);
    $o[] = socVaPied((array) ($d['shop'] ?? []), $p);
    return socVaFin($defs, $o);
}

/* --- les cinq autres mises en page (10/12/2026, maquette posts-gabarits) -------------------------------------------- */

/** Un texte aligné (start, middle, end). */
function socVaTexteA(string $famille, float $taille, string $couleur, float $x, float $y, string $texte, string $ancre = 'start', float $espacement = 0.0): string
{
    return '<text x="' . socVisN($x) . '" y="' . socVisN($y) . '" text-anchor="' . $ancre . '" font-family="' . socVisEsc($famille) . '" font-size="' . socVisN($taille) . '"'
        . ($espacement != 0.0 ? ' letter-spacing="' . socVisN($espacement) . '"' : '') . ' fill="' . $couleur . '">' . socVisEsc($texte) . '</text>';
}

/** Le titre en Vank, en capitales, aligné : une ligne de `$max` à `$min`, sinon deux lignes à `$min` ; rend le bas du titre. */
function socVaTitreA(array &$o, string $titre, float $x, float $y, float $largeur, float $max, float $min, string $couleur, string $ancre = 'start'): float
{
    $t = mb_strtoupper(trim($titre));
    if ($t === '') { return $y; }
    $taille = socVaTaille('display', $t, $max, $min, $largeur);
    if ($taille !== null) { $o[] = socVaTexteA('GC VANK', $taille, $couleur, $x, $y + $taille * 0.95, $t, $ancre); return $y + $taille * 1.1; }
    $lignes = socVisLignes('display', $min, $t, $largeur, 2);
    foreach ($lignes as $i => $l) { $o[] = socVaTexteA('GC VANK', $min, $couleur, $x, $y + $min * 0.95 + $i * $min * 1.06, $l, $ancre); }
    return $y + $min * 0.95 + (count($lignes) - 1) * $min * 1.06 + $min * 0.15;
}

/** Une image détourée, recadrée sur ce qui n'est pas transparent : le produit remplit sa place. Telle quelle sinon. */
function socVaRogner(array $img): array
{
    if (!function_exists('imagecreatefromstring') || !preg_match('#^data:image/png;base64,#', (string) $img['data'], $m)) { return $img; }
    $gd = @imagecreatefromstring((string) base64_decode(substr((string) $img['data'], strlen($m[0])), true));
    if ($gd === false) { return $img; }
    $w = imagesx($gd); $h = imagesy($gd); $x0 = $w; $y0 = $h; $x1 = -1; $y1 = -1;
    for ($y = 0; $y < $h; $y += 2) {
        for ($x = 0; $x < $w; $x += 2) {
            if (((imagecolorat($gd, $x, $y) >> 24) & 127) < 100) { $x0 = min($x0, $x); $y0 = min($y0, $y); $x1 = max($x1, $x); $y1 = max($y1, $y); }
        }
    }
    if ($x1 < 0 || ($x1 - $x0 > $w - 8 && $y1 - $y0 > $h - 8)) { imagedestroy($gd); return $img; }
    $x0 = max(0, $x0 - 2); $y0 = max(0, $y0 - 2); $x1 = min($w - 1, $x1 + 2); $y1 = min($h - 1, $y1 + 2);
    $c = imagecrop($gd, ['x' => $x0, 'y' => $y0, 'width' => $x1 - $x0 + 1, 'height' => $y1 - $y0 + 1]);
    imagedestroy($gd);
    if ($c === false) { return $img; }
    imagealphablending($c, false); imagesavealpha($c, true);
    ob_start(); imagepng($c, null, 6); $png = (string) ob_get_clean();
    $r = ['data' => 'data:image/png;base64,' . base64_encode($png), 'w' => imagesx($c), 'h' => imagesy($c)];
    imagedestroy($c);
    return $r;
}

/**
 * Le produit dans sa place : détouré (recadré ; une illustration au trait prend la couleur claire d'un fond foncé), ou,
 * pas détouré, la photo dans un cadre arrondi qu'elle couvre. Vide sans image.
 */
function socVaProduitDans(array &$defs, array $img, bool $detoure, bool $trait, array $p, float $x, float $y, float $w, float $h, string $ar = 'xMidYMid meet'): string
{
    if (!$detoure) { return socVisPhotoDans($defs, $img, [], $x, $y, $w, $h, true, 18, null); }
    $teinte = '';
    if ($trait && $p['teinte'] !== null) {
        $id = 'va-t' . count($defs);
        $defs[] = '<filter id="' . $id . '"><feFlood flood-color="' . $p['teinte'] . '"/><feComposite in2="SourceAlpha" operator="in"/></filter>';
        $teinte = ' filter="url(#' . $id . ')"';
    }
    $img = socVaRogner($img);
    return '<image x="' . socVisN($x) . '" y="' . socVisN($y) . '" width="' . socVisN($w) . '" height="' . socVisN($h) . '" preserveAspectRatio="' . $ar . '"' . $teinte
        . ' xlink:href="' . $img['data'] . '"/>';
}

/**
 * Le produit dans sa place, et le cadeau d'une promotion à côté (12/12/2026, maquette promo-cadeau-produit) : le produit
 * sur les trois quarts de gauche, le cadeau en bas à droite, incliné, sur un peu plus du tiers de la place. Sans cadeau,
 * le produit sur toute sa place. `$rogne` : le produit recadré (socVaProduitDans), sinon entier (socVaImageDans).
 */
function socVaAvecCadeau(array &$defs, array $d, array $p, float $x, float $y, float $w, float $h, array $img, bool $det, bool $trait, bool $rogne = true, string $ar = 'xMidYMid meet'): string
{
    $produit = static function (array &$defs, float $a, float $b, float $c, float $e) use ($img, $det, $trait, $p, $rogne, $ar): string {
        return $rogne ? socVaProduitDans($defs, $img, $det, $trait, $p, $a, $b, $c, $e, $ar) : socVaImageDans($defs, $img, $det, $trait, $p, $a, $b, $c, $e, 'p');
    };
    $c = is_array($d['cadeau'] ?? null) ? $d['cadeau'] : null;
    if ($c === null || empty($c['img'])) { return $produit($defs, $x, $y, $w, $h); }
    $s = $produit($defs, $x, $y, $w * 0.76, $h);
    $cw = $w * 0.38; $ch = $h * 0.56;
    $cx = $x + $w - $cw; $cy = $y + $h - $ch;
    $g = socVaProduitDans($defs, $c['img'], !empty($c['detoure']), !empty($c['trait']), $p, $cx, $cy, $cw, $ch);
    return $s . '<g transform="rotate(-16 ' . socVisN($cx + $cw / 2) . ' ' . socVisN($cy + $ch / 2) . ')">' . $g . '</g>';
}

/** Une couleur foncée (« #RRGGBB ») : un dessin au trait y prend la couleur claire du fond (`teinte`). */
function socVaSombre(string $c): bool
{
    $v = array_map('hexdec', str_split(ltrim($c, '#'), 2));
    return count($v) === 3 && (0.299 * $v[0] + 0.587 * $v[1] + 0.114 * $v[2]) < 128;
}

/** Le logo, aligné à gauche ou centré. */
function socVaLogoA(?array $logo, float $x, float $y, float $w, float $h, string $ar = 'xMidYMid meet'): string
{
    return $logo ? '<image x="' . socVisN($x) . '" y="' . socVisN($y) . '" width="' . socVisN($w) . '" height="' . socVisN($h) . '" preserveAspectRatio="' . $ar . '" xlink:href="' . $logo['data'] . '"/>' : '';
}

/** Une ligne en capitales espacées (la période, « en vitrine » et les horaires), réduite pour tenir dans `$largeur`. */
function socVaLigne(string $texte, float $x, float $y, string $couleur, float $largeur, string $ancre = 'start'): string
{
    $t = mb_strtoupper(trim($texte));
    if ($t === '') { return ''; }
    $taille = socVaTaille('sans', $t, 19, 13, $largeur, 1.6) ?? 13.0;
    return socVaTexteA('Gotham Medium', $taille, $couleur, $x, $y, $t, $ancre, 1.6);
}

/** Le SVG d'une des cinq autres mises en page : Plein cadre, Le prix, Deux tons, L'étiquette, La gamme. */
function socVaSvgMise(array $d, ?array $logo, array $p, string $mise): string
{
    $defs = []; $o = [];
    $o[] = socVaFondSvg($d, $p, 1080, 1350);
    $ville = mb_strtoupper(socNomDePage((string) ($d['shop']['name'] ?? '')));
    $acc = trim((string) ($d['accroche'] ?? ''));
    $img = $d['produit'] ?? null;
    $det = !empty($d['produitDetoure']); $trait = !empty($d['produitTrait']);
    $cadre = '<rect x="30" y="30" width="1020" height="1290" rx="12" fill="none" stroke="' . $p['accent'] . '" stroke-width="2"/>';
    $villeTaille = static fn (float $l): float => socVaTaille('sans', $ville, 16, 11, $l, 5.4) ?? 11.0;

    if ($mise === 'plein') {
        // Le produit en très grand ; le titre en bas à gauche ; le logo en haut à gauche, la boutique à droite.
        $o[] = socVaLogoA($logo, 70, 66, 250, 44, 'xMinYMid meet');
        if ($ville !== '') { $o[] = socVaTexteA('Gotham Medium', $villeTaille(560), $p['accent'], 1010, 96, $ville, 'end', 5.4); }
        if ($img) { $o[] = socVaAvecCadeau($defs, $d, $p, 40, 140, 1000, 800, $img, $det, $trait); }
        // Avec le cadeau en bas à droite (12/12/2026), la pastille monte en haut à droite.
        if (($d['pastille'] ?? '') !== '') { $o[] = socVaPastille(905, !empty($d['cadeau']) ? 250 : 830, (string) $d['pastille'], $p); }
        if ($acc !== '' && ($t = socVaTaille('script', $acc, 32, 22, 900)) !== null) { $o[] = socVaTexteA('Playwrite DE VA Light', $t, $p['accent'], 78, 1010, $acc); }
        socVaTitreA($o, (string) ($d['titre'] ?? ''), 76, 1030, 924, 132, 76, $p['accent']);
        $o[] = '<rect x="78" y="1196" width="924" height="2" fill="' . $p['accent'] . '"/>';
        $o[] = socVaLigne(implode(' · ', array_filter([(string) ($d['phraseCadeau'] ?? ''), (string) ($d['bandeau'] ?? '')])), 78, 1240, $p['encre'], 924);
        $o[] = socVaPied((array) $d['shop'], $p, 78, 'start');
    } elseif ($mise === 'prix') {
        // Le prix en géant à gauche (l'ancien barré au-dessus), le produit qui déborde en bas à droite.
        $o[] = $cadre;
        $o[] = socVaLogoA($logo, 90, 80, 250, 44, 'xMinYMid meet');
        if ($ville !== '') { $o[] = socVaTexteA('Gotham Medium', $villeTaille(560), $p['accent'], 990, 110, $ville, 'end', 5.4); }
        $y = 210.0;
        if ($acc !== '' && ($t = socVaTaille('script', $acc, 34, 22, 860)) !== null) { $o[] = socVaTexteA('Playwrite DE VA Light', $t, $p['accent'], 90, 250, $acc); $y = 280; }
        $y = socVaTitreA($o, (string) ($d['titre'] ?? ''), 90, $y, 800, 96, 70, $p['encre']);
        if (($d['avant'] ?? '') !== '') {
            $o[] = socVaTexteA('Gotham Light', 34, $p['encre'], 96, $y + 64, (string) $d['avant']);
            $o[] = '<rect x="94" y="' . socVisN($y + 52) . '" width="' . socVisN(socVaLargeur('sans', 34, (string) $d['avant']) + 6) . '" height="2.5" fill="' . $p['accent'] . '"/>';
            $y += 60;
        }
        $grand = (string) ($d['grand'] ?? '');
        if ($grand !== '') {
            // La place de la virgule sous la ligne de base ; trop long pour une ligne, deux lignes à 120 (11/12/2026).
            $tp = socVaTaille('display', $grand, 290, 120, 880);
            if ($tp !== null) { $o[] = socVaTexteA('GC VANK', $tp, $p['accent'], 82, $y + $tp * 0.92, $grand); $y += $tp * 1.1; }
            else {
                $lignes = socVisLignes('display', 120, $grand, 880, 2);
                foreach ($lignes as $i => $l) { $o[] = socVaTexteA('GC VANK', 120, $p['accent'], 82, $y + 110 + $i * 118, $l); }
                $y += 118 * count($lignes) + 24;
            }
        }
        if (($d['avant'] ?? '') === '' && ($d['detail'] ?? '') !== '') { $o[] = socVaTexteA('Gotham Light', 30, $p['encre'], 90, $y + 36, (string) $d['detail']); $y += 50; }
        $haut = max(690.0, $y + 20);
        if ($img && 1200 - $haut > 200) { $o[] = socVaAvecCadeau($defs, $d, $p, 300, $haut, 720, 1200 - $haut, $img, $det, $trait, true, 'xMaxYMax meet'); }
        $o[] = socVaLigne((string) ($d['bandeau'] ?? ''), 90, 1228, $p['encre'], 900);
        $o[] = socVaPied((array) $d['shop'], $p, 90, 'start');
    } elseif ($mise === 'deux-tons') {
        // Le haut au fond choisi, le bas à sa couleur d'accompagnement ; le produit à cheval ; le prix en bas.
        $o[] = '<rect y="800" width="1080" height="550" fill="' . $p['bandeau'] . '"/>';
        $o[] = socVaLogoA($logo, 375, 70, 330, 56);
        if ($ville !== '') { $o[] = socVaTexte('Gotham Medium', $villeTaille(800), $p['accent'], 166, $ville, 5.4); }
        $y = 210.0;
        if ($acc !== '' && ($t = socVaTaille('script', $acc, 34, 24, 860)) !== null) { $o[] = socVaTexte('Playwrite DE VA Light', $t, $p['accent'], 250, $acc); $y = 272; }
        $y = socVaTitre($o, (string) ($d['titre'] ?? ''), $y, $p['accent']);
        if ($img) { $o[] = socVaAvecCadeau($defs, $d, $p, 150, $y + 20, 780, 1050 - $y - 20, $img, $det, $trait); }
        if (($d['detail'] ?? '') !== '') { $o[] = socVaTexte('Gotham Light', socVaTaille('sans', (string) $d['detail'], 28, 20, 900) ?? 20, $p['bandeauTexte'], 1096, (string) $d['detail']); }
        if (($d['grand'] ?? '') !== '') { $o[] = socVaTexte('GC VANK', socVaTaille('display', (string) $d['grand'], 118, 40, 900) ?? 40, $p['bandeauTexte'], 1200, (string) $d['grand']); }
        $o[] = socVaLigne((string) ($d['bandeau'] ?? ''), 540, 1248, $p['bandeauTexte'], 900, 'middle');
        $o[] = socVaPied((array) $d['shop'], $p, 540, 'middle', 1290, $p['bandeauTexte']);
    } elseif ($mise === 'etiquette') {
        // L'étiquette (11/12/2026, à la place de L'arche) : le produit en grand ; dessous, l'étiquette de vitrine — le nom à
        // gauche, le prix (ou la promotion) à droite en grand, l'ancien prix barré au-dessus ; sans prix, le nom seul.
        $o[] = socVaLogoA($logo, 375, 66, 330, 56);
        if ($ville !== '') { $o[] = socVaTexte('Gotham Medium', $villeTaille(800), $p['accent'], 162, $ville, 5.4); }
        if ($acc !== '' && ($t = socVaTaille('script', $acc, 34, 24, 860)) !== null) { $o[] = socVaTexte('Playwrite DE VA Light', $t, $p['accent'], 236, $acc); }
        if ($img) { $o[] = socVaAvecCadeau($defs, $d, $p, 90, 262, 900, 650, $img, $det, $trait); }
        $o[] = '<rect x="80" y="936" width="920" height="246" rx="14" fill="' . $p['bandeau'] . '"/>';
        $o[] = '<rect x="96" y="952" width="888" height="214" rx="8" fill="none" stroke="' . $p['bandeauTexte'] . '" stroke-opacity=".45" stroke-width="2"/>';
        $grand = (string) ($d['grand'] ?? '');
        // Le prix (ou la promotion) d'abord : sa largeur mesurée, le nom prend la place qui reste à sa gauche, 40 px d'écart
        // (11/12/2026 : une offre longue passait sur le nom). Trop long pour 400 px à 56, il passe sur deux lignes.
        $gl = []; $tp = 0.0; $wg = 0.0;
        if ($grand !== '') {
            $tp = socVaTaille('display', $grand, 132, 56, 400) ?? 0.0;
            if ($tp > 0) { $gl = [$grand]; } else { $tp = 56.0; $gl = socVisLignes('display', $tp, $grand, 400, 2); }
            $wg = max(array_map(static fn ($l) => socVaLargeur('display', $tp, $l), $gl));
            if (($d['avant'] ?? '') !== '') { $wg = max($wg, socVaLargeur('sans', 30, (string) $d['avant']) + 4); }
        }
        $larg = $grand !== '' ? max(300.0, 950 - $wg - 40 - 130) : 820;
        $y = socVaTitreA($o, (string) ($d['titre'] ?? ''), 130, 990, $larg, 84, 50, $p['bandeauTexte']);
        $sous = (string) (($d['avant'] ?? '') !== '' ? '' : ($d['detail'] ?? ''));
        if ($sous !== '' && $grand !== '') { $o[] = socVaTexteA('Gotham Light', socVaTaille('sans', $sous, 26, 18, $larg) ?? 18, $p['bandeauTexte'], 132, min(1140.0, $y + 34), $sous); }
        if ($grand !== '') {
            if (($d['avant'] ?? '') !== '') {
                $o[] = socVaTexteA('Gotham Light', 30, $p['bandeauTexte'], 950, 1012, (string) $d['avant'], 'end');
                $w = socVaLargeur('sans', 30, (string) $d['avant']);
                $o[] = '<rect x="' . socVisN(950 - $w - 4) . '" y="1001" width="' . socVisN($w + 8) . '" height="2.5" fill="' . $p['bandeauTexte'] . '"/>';
            }
            if (count($gl) === 1) { $o[] = socVaTexteA('GC VANK', $tp, $p['bandeauTexte'], 950, 1059 + $tp * 0.42, $grand, 'end'); }
            else { foreach ($gl as $i => $l) { $o[] = socVaTexteA('GC VANK', $tp, $p['bandeauTexte'], 950, 1040 + $i * 60, $l, 'end'); } }
        }
        $o[] = socVaLigne((string) ($d['bandeau'] ?? ''), 540, 1232, $p['encre'], 880, 'middle');
        $o[] = socVaPied((array) $d['shop'], $p, 540, 'middle', 1290);
    } else {
        // La gamme : deux ou trois produits, comme une carte (le produit à gauche, son nom et son prix à droite).
        $o[] = $cadre;
        $o[] = socVaLogoA($logo, 375, 70, 330, 56);
        if ($ville !== '') { $o[] = socVaTexte('Gotham Medium', $villeTaille(800), $p['accent'], 166, $ville, 5.4); }
        $o[] = '<rect x="512" y="192" width="56" height="2" fill="' . $p['accent'] . '"/>';
        $y = 214.0;
        if ($acc !== '' && ($t = socVaTaille('script', $acc, 34, 24, 860)) !== null) { $o[] = socVaTexte('Playwrite DE VA Light', $t, $p['accent'], 262, $acc); $y = 282; }
        $y = socVaTitre($o, (string) ($d['titre'] ?? ''), $y, $p['accent']);
        $liste = (array) ($d['produits'] ?? []);
        $k = max(1, count($liste));
        $haut = max($y + 20, 400.0);
        $h = min(250.0, (1120 - $haut) / $k);
        foreach ($liste as $i => $pr) {
            $yy = $haut + $i * $h;
            if ($i > 0) { $o[] = '<rect x="110" y="' . socVisN($yy - 6) . '" width="860" height="1" fill="' . $p['accent'] . '" opacity=".35"/>'; }
            if (!empty($pr['produit'])) { $o[] = socVaProduitDans($defs, $pr['produit'], !empty($pr['produitDetoure']), !empty($pr['produitTrait']), $p, 100, $yy + 10, 390, $h - 30); }
            $yb = socVaTitreA($o, (string) $pr['nom'], 540, $yy + $h / 2 - 50, 430, 56, 40, $p['accent']);
            if ($pr['prix'] !== '') { $o[] = socVaTexteA('Gotham Medium', 38, $p['encre'], 540, $yb + 46, (string) $pr['prix']); }
        }
        $o[] = socVaBandeau((string) ($d['bandeau'] ?? ''), 1150, $p);
        $o[] = socVaPied((array) $d['shop'], $p);
    }
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="1080" height="1350" viewBox="0 0 1080 1350">'
        . ($defs ? '<defs>' . implode('', $defs) . '</defs>' : '') . implode('', array_filter($o, static fn ($x) => $x !== '')) . '</svg>';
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
    // Une promotion du réseau : sa période au jour du post (« Jusqu’au … » une fois commencée).
    $jourPromo = !empty($n['promotion']) && is_string($n['jour'] ?? null) ? (string) $n['jour'] : null;
    $periode = !empty($tpl['period']) ? socVaPeriode($n['du'] ?? null, $n['au'] ?? null, $L, $jourPromo) : '';
    // Une promotion du réseau : ses créneaux au bandeau, obligatoires (12/12/2026, maquette cm-promos-creneaux-mois).
    if ($jourPromo !== null && is_array($n['promotion'] ?? null) && ($periode !== '' || !empty($n['promotion']['creneaux']))) {
        $periode = socVaPeriodePromo(['du' => $n['du'] ?? $n['promotion']['du'] ?? null, 'au' => $n['au'] ?? $n['promotion']['au'] ?? null] + $n['promotion'], $L, $jourPromo);
    }
    $heures = trim((string) ($L === 'nl' && ($shop['hoursNl'] ?? '') !== '' ? $shop['hoursNl'] : ($shop['hours'] ?? '')));
    $d = ['shop' => $shop, 'lang' => $L, 'accroche' => $accroche, 'titre' => '', 'sous' => '', 'pastille' => '', 'bandeau' => $periode, 'evenement' => $prod === null,
        // Pour les quatre mises en page ajoutées (11/12/2026) : la période et le jour du post, les heures de la boutique,
        // la promotion en grand (la remise, l'offre ou le prix promotionnel), la gamme du produit.
        'periode' => $periode, 'jour' => is_string($n['jour'] ?? null) ? (string) $n['jour'] : '', 'heuresBoutique' => socVaHeures($heures), 'promoGrand' => '', 'gamme' => ''];
    if ($prod === null && is_array($n['evenement'] ?? null) && ($n['evenement']['quoi'] ?? '') !== '') {
        // L'événement du plan du mois (12/12/2026, maquette cm-promos-creneaux-mois) : ce que le franchisé a écrit en titre
        // et en phrase, le jour et les heures au bandeau, dans la langue de la boutique (sfCmEvenement).
        $ev = $n['evenement'];
        $d['titre'] = (string) $ev['quoi'];
        $d['phrase'] = trim((string) ($ev['phrase'] ?? ''));
        $d['heures'] = array_values(array_filter([(string) ($ev['de'] ?? ''), (string) ($ev['a'] ?? '')]));
        $q = sfCmEvenementQuand($ev, $L);
        $d['bandeau'] = mb_strtoupper(mb_substr($q, 0, 1)) . mb_substr($q, 1);
        $d['periode'] = $d['bandeau'];
        $d['jour'] = (string) $ev['jour'];
        return $d;
    }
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
    // `grand` : ce que les mises en page « Le prix » et « Deux tons » écrivent en grand ; `avant` : l'ancien prix (barré) ;
    // `detail` : la ligne qui l'accompagne.
    $d += ['grand' => '', 'avant' => '', 'detail' => ''];
    if ($kind === 'remise' && $remise > 0) {
        $d['pastille'] = '-' . $remise . ' %';
        if ($prix !== null) {
            $d['sous'] = sprintf($x['auLieu'], socVaPrix(round($prix * (100 - $remise) / 100, 2)), socVaPrix($prix));
            $d['grand'] = socVaPrix(round($prix * (100 - $remise) / 100, 2)) . ' €';
            $d['avant'] = socVaPrix($prix) . ' €';
            $d['detail'] = $d['pastille'] . ' · ' . sprintf($x['promo'], socVaPrix($prix));
        } else { $d['grand'] = $d['pastille']; }
    } elseif ($kind === 'offre' && ($n['offre'] ?? '') !== '') {
        // La forme courte d'une promotion du réseau a son néerlandais (« 1 gratis », 11/12/2026).
        $offreNl = (string) ($n['promotion']['courtNl'] ?? '') !== '' ? (string) $n['promotion']['courtNl'] : (SOC_VA_OFFRES_NL[(string) $n['offre']] ?? (string) $n['offre']);
        $d['pastille'] = $L === 'nl' ? $offreNl : (string) $n['offre'];
        if ($prix !== null) { $d['sous'] = sprintf($x['piece'], socVaPrix($prix)); }
        $d['grand'] = $d['pastille'];
        $d['detail'] = $d['sous'];
    } elseif ($kind === 'prix' && $promo !== null) {
        $d['pastille'] = socVaPrix($promo) . ' €';
        if ($prix !== null) { $d['sous'] = sprintf($x['promo'], socVaPrix($prix)); $d['avant'] = socVaPrix($prix) . ' €'; $d['detail'] = $d['sous']; }
        $d['grand'] = $d['pastille'];
    } elseif (is_array($n['menu'] ?? null) && trim((string) ($n['menu']['nom'] ?? '')) !== '') {
        // Un menu de TF Buddy (11/12/2026, maquette posts-promos-tfb) : le produit déclenche une formule (« Menu Lunch ·
        // & Boisson ») ; son nom en accroche, son prix en pastille et en grand (sans prix : son nom), ce qu'il comprend dessous.
        $menu = $n['menu'];
        $d['accroche'] = mb_substr(trim((string) $menu['nom']), 0, 40);
        $court = $sansPrix ? '' : trim((string) ($menu['court'] ?? ''));
        $d['pastille'] = mb_substr($court, 0, 14);
        $d['grand'] = $court !== '' ? $d['pastille'] : mb_substr(trim((string) $menu['nom']), 0, 20);
        $d['sous'] = mb_substr(trim((string) ($menu['detail'] ?? '')), 0, 60);
        $d['detail'] = $d['sous'];
        $d['promoGrand'] = $d['grand'];
    } elseif (($court = trim((string) ($L === 'nl' && ($n['promotion']['courtNl'] ?? '') !== '' ? $n['promotion']['courtNl'] : ($n['promotion']['court'] ?? '')))) !== '') {
        // Une promotion du réseau sur un modèle sans remise (11/12/2026, posts prêts) : sa forme courte (« 2+1 », « -20 % »)
        // en pastille et en grand, le prix de la pièce dessous ; ses dates au bandeau quand le modèle n'en a pas.
        $d['pastille'] = mb_substr($court, 0, 14);
        if ($prix !== null) { $d['sous'] = sprintf($x['piece'], socVaPrix($prix)); }
        $d['grand'] = $d['pastille'];
        $d['detail'] = $d['sous'];
        $d['promoGrand'] = $d['pastille'];
        if ($d['bandeau'] === '' && (!empty($n['promotion']['au']) || !empty($n['promotion']['creneaux']))) {
            $d['bandeau'] = socVaPeriodePromo($n['promotion'], $L, $jourPromo);
        }
    } elseif ($prix !== null) {
        $d['pastille'] = socVaPrix($prix) . ' €';
        $d['grand'] = $d['pastille'];
    }
    // Une promotion qui offre un autre produit, sur un produit qu'on achète (12/12/2026, maquette consultant_BO
    // panel/docs/maquettes/promo-cadeau-produit) : la pastille nomme le cadeau (« +1 stokbrood gratis »), la condition sous
    // le titre (« Bij aankoop van 2 · 10,40 € per stuk ») ; sans pastille (un choix sous le post), le cadeau et la condition
    // sous le titre. Le cadeau est toujours dit quelque part.
    $cad = is_array($n['promotion']['cadeau'] ?? null) ? $n['promotion']['cadeau'] : null;
    if ($cad !== null) {
        $court = trim((string) ($L === 'nl' && ($n['promotion']['courtNl'] ?? '') !== '' ? $n['promotion']['courtNl'] : ($n['promotion']['court'] ?? '')));
        $cond = trim((string) ($cad[$L === 'nl' ? 'conditionNl' : 'condition'] ?? ''));
        $phrase = trim((string) ($cad[$L === 'nl' ? 'phraseNl' : 'phrase'] ?? ($court . ' ' . $cond)));
        $sansPastille = !empty($n['sansPastille']);
        $d['pastille'] = $sansPastille ? '' : mb_substr($court, 0, 30);
        $d['sous'] = $sansPastille ? $phrase : implode(' · ', array_filter([$cond !== '' ? mb_strtoupper(mb_substr($cond, 0, 1)) . mb_substr($cond, 1) : '', $prix !== null ? sprintf($x['piece'], socVaPrix($prix)) : '']));
        $d['grand'] = $court; $d['promoGrand'] = $court; $d['detail'] = $d['sous'];
        // Plein cadre n'a pas de ligne sous le titre : sans pastille, le cadeau y passe dans la ligne de la période.
        $d['phraseCadeau'] = $sansPastille ? $phrase : '';
    }
    // La promotion en grand : la remise, l'offre ou le prix promotionnel (jamais un simple prix).
    if ($cad === null && (($kind === 'remise' && $remise > 0) || ($kind === 'offre' && ($n['offre'] ?? '') !== '') || ($kind === 'prix' && $promo !== null))) {
        $d['promoGrand'] = $kind === 'remise' ? '-' . $remise . ' %' : $d['pastille'];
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
function socVaPost(array $shop, array $tpl, ?array $prod, array $n, string $L, ?array $photo, string $fond = 'creme', string $mise = 'vitrine', ?array $gamme = null, array $autres = [], ?array $cadeau = null): string
{
    $fond = socVaFond($fond);
    $mise = socVaMise($mise);
    if ($gamme !== null) {
        // La gamme : le titre de la gamme ou de la campagne (lu au serveur), ses produits (deux ou trois), chacun détouré.
        $d = socVaDonnees($shop, $tpl, null, $n, $L);
        $d['evenement'] = false;
        $d['titre'] = (string) ($gamme['titre'] ?? '');
        $x = SOC_VA_TEXTES[$L];
        $heures = trim((string) ($L === 'nl' && ($shop['hoursNl'] ?? '') !== '' ? $shop['hoursNl'] : ($shop['hours'] ?? '')));
        $avec = $x['webshop'] . ' · ' . $x['ouvert'] . ' ' . $heures;
        $d['bandeau'] = $heures !== '' && socVaLargeur('sans', 22, mb_strtoupper($avec), 1.3) <= 860 ? $avec : $x['webshop'];
        $d['produits'] = [];
        foreach (array_slice((array) ($gamme['produits'] ?? []), 0, 3) as [$p, $ph]) {
            $prix = socVaNombre($p['price'] ?? null);
            $d['produits'][] = ['nom' => (string) ($L === 'nl' && !empty($p['nameNl']) ? $p['nameNl'] : ($p['name'] ?? '')),
                'prix' => $prix !== null ? socVaPrix($prix) . ' €' : ''] + socVaImageDe($ph);
        }
        return socVisRendre(socVaSvg($d, socVaLogo($fond), $fond, 'gamme'));
    }
    $d = socVaDonnees($shop, $tpl, $prod, $n, $L);
    if ($prod !== null && $photo !== null) { $d = socVaImageDe($photo) + $d; }
    // Le message d'un magasin (16/12/2026) : la phrase de Trooper sur l'image, dans la mise en page choisie.
    if (is_array($n['annonce'] ?? null)) { $d = socVaAnnonce($d, $n['annonce'], $prod, $shop, $L, $mise); }
    // Les textes du visuel (18/12/2026, maquette docs/maquettes/carte-post-textes-animation) : ceux de Trooper gardés pour
    // la carte, puis ceux que la carte a changés pour ce magasin ; la place du texte (La vitrine).
    SocVaTrace::$textes = socVaTextesDe($d);
    $d = socVaTextesAppliquer($d, is_array($n['textes'] ?? null) ? $n['textes'] : null);
    $d['position'] = is_string($n['position'] ?? null) ? (string) $n['position'] : 'haut';
    // Le fond de film (01/01/2027, §9.2) : l'instant choisi dans un film de la médiathèque, versé
    // une fois comme photo. Le produit reste sa vraie photo, posée par-dessus — jamais redessiné.
    if (!empty($n['fondFilm'])) {
        require_once __DIR__ . '/films.php';
        $f = socFilmFond($n['fondFilm']);
        $d['fondFilm'] = $f['image'] ?? null;
        $d['fondFilmVideo'] = ($f['kind'] ?? '') === 'video';
    }
    // La photo du cadeau d'une promotion (12/12/2026, maquette promo-cadeau-produit), détourée, à côté du produit.
    if ($prod !== null && $cadeau !== null && !empty($d['produit'])) {
        $im = socVaImageDe($cadeau);
        if (!empty($im['produit'])) { $d['cadeau'] = ['img' => $im['produit'], 'detoure' => !empty($im['produitDetoure']), 'trait' => !empty($im['produitTrait'])]; }
    }
    // La sélection (11/12/2026) : le produit du post et jusqu'à trois autres (`$autres` : [[produit, photo], …], relus par
    // le serveur ; deux jusqu'au 12/12/2026), leur prix sauf sans prix ; sa phrase et son accroche (12/12/2026, relues :
    // sfAbPhrase), sinon « Notre sélection ».
    if ($mise === 'selection' && $prod !== null) {
        $d['selection'] = [];
        $d['phraseSel'] = is_string($n['phraseSelection'] ?? null) ? (string) $n['phraseSelection'] : '';
        $d['accrocheSel'] = is_string($n['accrocheSelection'] ?? null) ? (string) $n['accrocheSelection'] : '';
        foreach (array_merge([[$prod, $photo]], array_slice($autres, 0, 3)) as [$q, $ph]) {
            if (!is_array($q)) { continue; }
            $px = empty($n['sansPrix']) ? socVaNombre($q['price'] ?? null) : null;
            $im = socVaImageDe(is_array($ph) ? $ph : null);
            $d['selection'][] = ['titre' => (string) ($L === 'nl' && !empty($q['nameNl']) ? $q['nameNl'] : ($q['name'] ?? '')), 'prix' => $px !== null ? socVaPrix($px) . ' €' : '',
                'img' => $im['produit'] ?? null, 'detoure' => !empty($im['produitDetoure']), 'trait' => !empty($im['produitTrait'])];
        }
    }
    // « Les produits défilent » (modèle d'animation, 18/12/2026) : les produits de la sélection l'un après l'autre, à la place
    // du produit de La vitrine ; l'image fixe montre le premier.
    if (($n['anime'] ?? null) === 'defile' && $mise === 'selection' && count((array) ($d['selection'] ?? [])) >= 2) {
        $d['defile'] = array_map(static fn ($x) => ['titre' => $x['titre'], 'prix' => $x['prix'], 'img' => $x['img'], 'detoure' => $x['detoure'], 'trait' => $x['trait']], $d['selection']);
        $mise = 'vitrine';
    }
    if ($prod === null) {
        $d['decor'] = socVaFacade((string) ($shop['id'] ?? '')) ?? socVaSaison((string) ($n['jour'] ?? date('Y-m-d')));
    }
    return socVisRendre(SocVaTrace::$svg = socVaSvg($d, socVaLogo($fond), $fond, $mise === 'gamme' ? 'vitrine' : $mise));
}

/**
 * Ce que le dernier dessin de socVaPost a laissé (18/12/2026) : son SVG (les modèles d'animation, src/anime.php, l'animent)
 * et les textes de Trooper avant ceux de la carte (la carte les montre dans ses champs).
 */
final class SocVaTrace
{
    public static ?string $svg = null;
    /** @var array{accroche:string,titre:string,bandeau:string,pied:string}|null */
    public static ?array $textes = null;
}

/** Les champs de texte de la carte et leur longueur maximale (18/12/2026). */
const SOC_VA_TEXTES_MAX = ['accroche' => 40, 'titre' => 45, 'bandeau' => 48, 'pied' => 70];

/** Le pied tel qu'il s'écrit : l'adresse (ses virgules en « · ») et le téléphone, s'il tient. */
function socVaPiedTexte(array $shop): string
{
    $adr = trim((string) preg_replace(['/\s*,\s*/u', '/\s+/u'], [' · ', ' '], (string) ($shop['address'] ?? '')));
    $tel = trim((string) ($shop['phone'] ?? ''));
    if ($adr === '' || $tel === '') { return $adr !== '' ? $adr : $tel; }
    return socVaLargeur('sans', 19, "$adr | $tel", 1) <= 920 ? "$adr | $tel" : $adr;
}

/** Les textes d'un dessin : accroche, titre, bandeau, pied. */
function socVaTextesDe(array $d): array
{
    return ['accroche' => trim((string) ($d['accroche'] ?? '')), 'titre' => trim((string) ($d['titre'] ?? '')),
        'bandeau' => trim((string) ($d['bandeau'] ?? '')), 'pied' => socVaPiedTexte((array) ($d['shop'] ?? []))];
}

/** Un texte de la carte relu : ni lien, ni @, ni #, ni retour à la ligne ; borné. */
function socVaTexteNet(mixed $v, int $max): string
{
    if (!is_string($v)) { return ''; }
    $t = (string) preg_replace(['#https?://\S+|www\.\S+#iu', '/[@\#]\w+/u', '/[\x00-\x1F\x7F]+/u', '/\s+/u'], ['', '', ' ', ' '], $v);
    return mb_substr(trim($t), 0, $max);
}

/** Les textes changés d'UN magasin (`{accroche?, titre?, bandeau?, pied?}`), relus ; null s'il n'y en a aucun. */
function socVaTextesNets(mixed $v): ?array
{
    if (!is_array($v)) { return null; }
    $out = [];
    foreach (SOC_VA_TEXTES_MAX as $k => $max) {
        $t = socVaTexteNet($v[$k] ?? null, $max);
        if ($t !== '') { $out[$k] = $t; }
    }
    return $out ?: null;
}

/** Les textes changés de chaque magasin d'une carte (`{magasin: {…}}`), relus. */
function socVaTextesCarte(mixed $v): array
{
    $out = [];
    if (!is_array($v)) { return $out; }
    foreach (array_slice($v, 0, 60, true) as $shop => $t) {
        if (!preg_match('/^[\w.-]{1,40}$/', (string) $shop)) { continue; }
        if (($x = socVaTextesNets($t)) !== null) { $out[(string) $shop] = $x; }
    }
    return $out;
}

/** Les textes changés posés sur le dessin ; le pied remplace l'adresse et le téléphone du magasin. */
function socVaTextesAppliquer(array $d, ?array $t): array
{
    if ($t === null) { return $d; }
    foreach (['accroche', 'titre', 'bandeau'] as $k) { if (($t[$k] ?? '') !== '') { $d[$k] = (string) $t[$k]; } }
    if (($t['pied'] ?? '') !== '') { $d['shop'] = ['address' => (string) $t['pied'], 'phone' => ''] + (array) ($d['shop'] ?? []); }
    return $d;
}

/** L'image d'un produit pour le dessin : `produit`, `produitDetoure`, `produitTrait` (vide sans photo). */
function socVaImageDe(?array $photo): array
{
    if ($photo === null) { return []; }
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
