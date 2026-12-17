<?php
declare(strict_types=1);

/**
 * Les posts Instagram du siège (17/12/2026, Sam : « faire des posts spécifiquement pour Instagram, quand on demande à
 * l'agent, qu'il prenne les bonnes pratiques et les meilleurs designers pour les templates » ; maquette
 * docs/maquettes/siege-instagram-modeles, « Coder la maquette »).
 *
 * Facebook garde le visuel et le texte de la carte. Sur Instagram, chaque magasin reçoit un post à part : un des trois
 * modèles Instagram, dessiné ici en 1080 × 1350 (le 4:5, le plus haut que l'API de publication accepte), sur la charte
 * Instagram du réseau (le carrousel « bilan », DESIGN_SYSTEM.md §14 : Vank en capitales, Gotham, Crème / Ruby / Abricot /
 * Noir, aplats coupés en biais, marges de 64 px que le recadrage 3:4 de la grille ne touche pas, jamais de pastille) :
 *   - edito     Éditorial plein cadre : la photo seule, une ligne de titre, le prix à côté (un produit phare) ;
 *   - carrousel l'accroche, puis la matière (un produit) ou une diapositive par produit (une gamme, cinq au plus), puis le
 *               rendez-vous (le prix, le magasin, ses heures, le logo) ;
 *   - annonce   un aplat Abricot, un titre fort, le produit, la date ou le prix sur une ligne (une date, une nouveauté,
 *               une phrase du siège).
 * Et son texte Instagram, écrit par des règles (jamais par un modèle d'IA, jamais du navigateur sans relecture) : l'accroche
 * avant « plus » (125 signes au plus), le produit, le lieu et les heures, une invitation sans lien, cinq hashtags au plus ;
 * le texte alternatif de l'image. Les mêmes données que le visuel Facebook (socVaDonnees : le prix, la remise, la période,
 * relus par le serveur) ; la photo du produit garde sa place et sa taille dans chaque modèle, quel que soit le titre.
 */

const SOC_IG_MODELES = [
    'edito' => ['nom' => 'Éditorial plein cadre', 'detail' => 'La photo seule, une ligne de titre, le prix à côté.'],
    'carrousel' => ['nom' => 'Carrousel', 'detail' => 'L’accroche, la matière ou un produit par diapositive, le rendez-vous.'],
    'annonce' => ['nom' => 'L’annonce', 'detail' => 'Un aplat de couleur, un titre fort, le produit, la date ou le prix.'],
];
/** Les produits d'un carrousel au plus (une diapositive chacun, avec l'accroche et le rendez-vous : sept images au plus). */
const SOC_IG_PRODUITS_MAX = 5;
/** Ce qu'Instagram montre d'une légende avant « plus ». */
const SOC_IG_ACCROCHE_MAX = 125;
/** Les hashtags d'un post au plus (limite d'Instagram depuis décembre 2025). */
const SOC_IG_HASHTAGS_MAX = 5;
/** La légende au plus (limite d'Instagram). */
const SOC_IG_TEXTE_MAX = 2200;
const SOC_IG_ALT_MAX = 300;
const SOC_IG_MARGE = 64;
const SOC_IG_C = ['creme' => '#F5EFE4', 'ruby' => '#8D1D2C', 'abricot' => '#F2C9A0', 'noir' => '#232220'];

const SOC_IG_TEXTES = [
    'fr' => ['dès' => 'dès %s', 'venir' => 'À découvrir en boutique.', 'ouvert' => 'ouvert %s', 'choix' => 'Au choix : %s.', 'et' => ' et ', 'selection' => 'Notre sélection',
        'matiere' => 'Fait ici', 'tag' => 'boulangerie', 'alt' => '%s, chez L’Atelier By %s.', 'altPlus' => ' %d images.', 'rdv' => 'Le rendez-vous'],
    'nl' => ['dès' => 'vanaf %s', 'venir' => 'Te ontdekken in de winkel.', 'ouvert' => 'open %s', 'choix' => 'Keuze uit: %s.', 'et' => ' en ', 'selection' => 'Onze selectie',
        'matiere' => 'Hier gemaakt', 'tag' => 'bakkerij', 'alt' => '%s, bij L’Atelier By %s.', 'altPlus' => ' %d afbeeldingen.', 'rdv' => 'Afspraak'],
];

/** Le modèle demandé s'il est de la liste ; sinon celui que Trooper conseille pour cette proposition. */
function socIgModele(mixed $m, array $n): string
{
    return is_string($m) && isset(SOC_IG_MODELES[$m]) ? $m : socIgConseil($n);
}

/**
 * Le modèle que Trooper choisit : plusieurs produits (une sélection, une gamme) → le carrousel ; une phrase, une date, une
 * promotion, un événement → l'annonce ; un produit seul → l'éditorial.
 */
function socIgConseil(array $n): string
{
    if (count(array_filter((array) ($n['autres'] ?? []))) > 0 || count((array) ($n['produits'] ?? [])) > 1 || ($n['mise'] ?? null) === 'selection') { return 'carrousel'; }
    if (($n['produit'] ?? null) === null || is_array($n['annonce'] ?? null) || trim((string) ($n['phrase'] ?? '')) !== ''
        || !empty($n['promotion']) || (int) ($n['remise'] ?? 0) > 0 || (string) ($n['offre'] ?? '') !== '' || !empty($n['du'])) { return 'annonce'; }
    return 'edito';
}

/** Le choix Instagram d'une proposition, relu : {modele?, textes: {magasin: texte}} (le reste est ignoré). */
function socIgChoix(mixed $v): array
{
    $v = is_array($v) ? $v : [];
    $out = ['modele' => is_string($v['modele'] ?? null) && isset(SOC_IG_MODELES[$v['modele']]) ? $v['modele'] : null, 'textes' => []];
    foreach ((array) ($v['textes'] ?? []) as $k => $t) {
        if (is_string($t) && trim($t) !== '' && preg_match('/^[\w.\-]{1,64}$/', (string) $k)) { $out['textes'][(string) $k] = mb_substr(str_replace("\r", '', $t), 0, SOC_IG_TEXTE_MAX + 200); }
    }
    return $out;
}

/* --- les mots ------------------------------------------------------------------------------------------------------ */

function socIgSansAccents(string $s): string
{
    $s = strtr(mb_strtolower($s), ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
        'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae', 'ñ' => 'n']);
    return (string) preg_replace('/[^a-z0-9]+/', '', $s);
}

/** Le mot-clé d'un nom de produit : son premier mot de quatre lettres au moins (« Croissant au beurre » → croissant). */
function socIgMotCle(string $nom): string
{
    foreach (preg_split('/[\s\-\'’]+/u', $nom) ?: [] as $m) {
        $m = socIgSansAccents($m);
        if (mb_strlen($m) >= 4 && !preg_match('/^\d+$/', $m)) { return $m; }
    }
    return '';
}

/** Coupe un texte à `$max` signes sur un mot (« … » à la fin s'il est coupé). */
function socIgCouper(string $t, int $max): string
{
    $t = trim((string) preg_replace('/\s+/u', ' ', $t));
    if (mb_strlen($t) <= $max) { return $t; }
    $c = mb_substr($t, 0, $max - 1);
    $p = mb_strrpos($c, ' ');
    return rtrim($p !== false && $p > $max / 2 ? mb_substr($c, 0, $p) : $c, " ,;:.-") . '…';
}

/** Une liste lisible : « A, B et C ». */
function socIgListe(array $l, string $L): string
{
    $l = array_values(array_filter(array_map('trim', $l)));
    if (count($l) < 2) { return $l[0] ?? ''; }
    return implode(', ', array_slice($l, 0, -1)) . SOC_IG_TEXTES[$L]['et'] . $l[count($l) - 1];
}

/**
 * Le texte Instagram d'un magasin : l'accroche (la phrase du siège, sinon le titre du post), le produit et son prix (ou
 * la liste des produits), la période, le lieu et les heures, l'invitation à venir (pas de lien : il ne se clique pas
 * dans une légende), les hashtags (cinq au plus : la marque, la ville, le produit, le métier, la gamme). Rend
 * ['texte', 'alt', 'lieu'].
 */
function socIgLegende(array $d, array $shop, string $L, array $noms, string $modele, int $images): array
{
    $x = SOC_IG_TEXTES[$L];
    $ville = socNomDePage((string) ($shop['name'] ?? ''));
    $phrase = trim((string) ($d['igPhrase'] ?? ''));
    $produit = (string) ($noms[0] ?? '');
    $accroche = socIgCouper($phrase !== '' ? $phrase : ($d['titre'] !== '' ? (string) $d['titre'] : $produit), SOC_IG_ACCROCHE_MAX);
    $lignes = [$accroche];
    if (count($noms) > 1) { $lignes[] = sprintf($x['choix'], socIgListe($noms, $L)); }
    elseif ($produit !== '' && mb_strtolower($produit) !== mb_strtolower($accroche)) {
        $lignes[] = $produit . (($d['pastille'] ?? '') !== '' ? ' · ' . $d['pastille'] : '') . (($d['sous'] ?? '') !== '' && ($d['pastille'] ?? '') === '' ? ' · ' . $d['sous'] : '') . '.';
    } elseif (($d['pastille'] ?? '') !== '') { $lignes[] = (string) $d['pastille'] . (($d['sous'] ?? '') !== '' ? ' · ' . $d['sous'] : ''); }
    if (($d['periode'] ?? '') !== '') { $lignes[] = (string) $d['periode']; }
    $heures = trim((string) ($L === 'nl' && ($shop['hoursNl'] ?? '') !== '' ? $shop['hoursNl'] : ($shop['hours'] ?? '')));
    $lieu = 'L’Atelier By ' . $ville;
    $lignes[] = '📍 ' . $lieu . ($heures !== '' ? ' · ' . sprintf($x['ouvert'], $heures) : '');
    $lignes[] = $x['venir'];
    $tags = ['latelierby', socIgSansAccents($ville)];
    foreach ($noms as $nm) { $tags[] = socIgMotCle($nm); }
    $tags[] = $x['tag'];
    $tags[] = socIgSansAccents((string) ($d['gamme'] ?? ''));
    $tags = array_slice(array_values(array_unique(array_filter($tags, static fn ($t) => $t !== '' && mb_strlen($t) <= 30))), 0, SOC_IG_HASHTAGS_MAX);
    $texte = implode("\n", $lignes) . "\n\n" . implode(' ', array_map(static fn ($t) => '#' . $t, $tags));
    $sujet = count($noms) > 1 ? socIgListe($noms, $L) : ($produit !== '' ? $produit : $accroche);
    $alt = sprintf($x['alt'], mb_strtoupper(mb_substr($sujet, 0, 1)) . mb_substr($sujet, 1), $ville) . ($modele === 'carrousel' && $images > 1 ? sprintf($x['altPlus'], $images) : '');
    $adr = trim((string) ($shop['address'] ?? ''));
    return ['texte' => $texte, 'alt' => socIgCouper($alt, SOC_IG_ALT_MAX), 'lieu' => $lieu . ($adr !== '' ? ', ' . $adr : '')];
}

/**
 * Les règles d'un texte Instagram, montrées sous le texte (un point vert quand c'est bon) : rend [{ok, texte}]. Un texte
 * écrit dans la carte qui en manque une est refusé à la programmation (socIgVerifier).
 */
function socIgRegles(string $texte): array
{
    $t = trim(str_replace("\r", '', $texte));
    $premiere = trim((string) (preg_split('/\n/u', $t)[0] ?? ''));
    $n = mb_strlen($premiere);
    $h = preg_match_all('/(?<![\w&])#[\p{L}\p{N}_]+/u', $t);
    $lien = preg_match('#https?://|www\.\S|\b[\w-]+\.(be|com|fr|nl|eu|shop)\b(/|\s|$)#iu', $t) === 1;
    return [
        ['cle' => 'accroche', 'ok' => $n > 0 && $n <= SOC_IG_ACCROCHE_MAX, 'texte' => $n === 0 ? 'Une accroche en première ligne' : ($n <= SOC_IG_ACCROCHE_MAX
            ? "Accroche : $n signes, visible avant « plus »" : "Accroche : $n signes, coupée après " . SOC_IG_ACCROCHE_MAX)],
        ['cle' => 'hashtags', 'ok' => $h <= SOC_IG_HASHTAGS_MAX, 'texte' => $h . ' hashtag' . ($h > 1 ? 's' : '') . ' sur ' . SOC_IG_HASHTAGS_MAX . ($h > SOC_IG_HASHTAGS_MAX ? ' : trop' : '')],
        ['cle' => 'lien', 'ok' => !$lien, 'texte' => $lien ? 'Un lien ne se clique pas sur Instagram : retirez-le' : 'Pas de lien : le texte renvoie au magasin'],
        ['cle' => 'longueur', 'ok' => mb_strlen($t) <= SOC_IG_TEXTE_MAX, 'texte' => mb_strlen($t) . ' signes sur ' . SOC_IG_TEXTE_MAX],
    ];
}

/** Un texte Instagram écrit dans la carte : rend le texte net, ou lève 422 avec la première règle manquée. */
function socIgVerifier(string $texte): string
{
    $t = trim((string) preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $texte)));
    if ($t === '') { throw new HttpError(422, 'Le texte Instagram est vide.'); }
    foreach (socIgRegles($t) as $r) { if (!$r['ok']) { throw new HttpError(422, 'Texte Instagram : ' . lcfirst($r['texte']) . '.'); } }
    return $t;
}

/* --- le dessin ----------------------------------------------------------------------------------------------------- */

/** La plus grande taille (de `$max` à `$min`) où le texte tient en `$lignes` lignes ; à `$min`, la dernière finie par « … ». */
function socIgBloc(string $police, string $texte, float $largeur, float $max, float $min, int $lignes, float $esp = 0.0, ?float $hauteur = null): array
{
    for ($t = $max; $t >= $min; $t -= 4) {
        $l = socVisLignes($police, $t, $texte, $largeur, 99, $esp);
        $large = max(array_map(static fn ($x) => socVisLargeur($police, $t, $x, $esp), $l ?: ['']));
        // `$hauteur` : la zone du titre (la ligne de base de la dernière ligne n'en sort pas : la photo garde sa place).
        if (count($l) <= $lignes && $large <= $largeur && ($hauteur === null || $t * 0.86 + (count($l) - 1) * $t * 0.88 <= $hauteur)) { return [$t, $l]; }
    }
    return [$min, socVisLignes($police, $min, $texte, $largeur, $lignes, $esp)];
}

/** Des lignes alignées (start, middle, end), de la ligne de base `$y` vers le bas ; rend la ligne de base de la dernière. */
function socIgLignes(array &$o, string $famille, float $taille, array $lignes, string $couleur, float $x, float $y, float $interligne, string $ancre = 'start', float $esp = 0.0): float
{
    foreach ($lignes as $i => $l) { $o[] = socVaTexteA($famille, $taille, $couleur, $x, $y + $i * $interligne, $l, $ancre, $esp); }
    return $y + (count($lignes) - 1) * $interligne;
}

/** Le surtitre : deux mentions en capitales espacées, à gauche et à droite, dans les marges. */
function socIgSurtitre(array &$o, string $gauche, string $droite, string $couleur, float $y = 84): void
{
    $M = SOC_IG_MARGE;
    if ($gauche !== '') { $o[] = socVaLigne($gauche, $M, $y, $couleur, 620); }
    if ($droite !== '') { $o[] = socVaLigne($droite, 1080 - $M, $y, $couleur, 300, 'end'); }
}

/** L'ombre douce sous un produit détouré (la maquette : drop-shadow 0 30 40). */
function socIgOmbre(array &$defs): string
{
    $id = 'ig-o' . count($defs);
    $defs[] = '<filter id="' . $id . '" x="-20%" y="-20%" width="140%" height="150%"><feGaussianBlur in="SourceAlpha" stdDeviation="20"/><feOffset dy="30" result="b"/>'
        . '<feComponentTransfer in="b" result="c"><feFuncA type="linear" slope="0.28"/></feComponentTransfer><feMerge><feMergeNode in="c"/><feMergeNode in="SourceGraphic"/></feMerge></filter>';
    return $id;
}

/** Le produit dans sa place : détouré, entier, avec son ombre ; sinon la photo qui couvre un cadre arrondi. */
function socIgProduit(array &$defs, ?array $im, float $x, float $y, float $w, float $h, array $p = SOC_VA_FONDS['creme']): string
{
    if ($im === null || empty($im['img'])) { return ''; }
    if (empty($im['detoure'])) { return socVisPhotoDans($defs, $im['img'], [], $x, $y, $w, $h, true, 18, null); }
    $s = socVaProduitDans($defs, $im['img'], true, !empty($im['trait']), $p, $x, $y, $w, $h);
    return '<g filter="url(#' . socIgOmbre($defs) . ')">' . $s . '</g>';
}

/** La photo en plein cadre (la photo entière du produit, sans détourage), qui couvre la zone. */
function socIgPhotoPleine(array &$defs, ?array $brute, float $x, float $y, float $w, float $h): string
{
    return $brute === null ? '' : socVisPhotoDans($defs, $brute, [], $x, $y, $w, $h, true, 0, null);
}

/** Un dégradé vertical (de transparent à `$couleur`), posé sur le bas de l'image. */
function socIgVoile(array &$defs, float $y, float $h, string $couleur): string
{
    $id = 'ig-v' . count($defs);
    $defs[] = '<linearGradient id="' . $id . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $couleur . '" stop-opacity="0"/>'
        . '<stop offset="0.62" stop-color="' . $couleur . '" stop-opacity="0.78"/><stop offset="1" stop-color="' . $couleur . '" stop-opacity="0.9"/></linearGradient>';
    return '<rect x="0" y="' . socVisN($y) . '" width="1080" height="' . socVisN($h) . '" fill="url(#' . $id . ')"/>';
}

/** 1 · Éditorial plein cadre : la photo seule (en grand, détourée sur Noir, ou la photo entière en plein cadre), une ligne de titre, le prix. */
function socIgSvgEdito(array $d): string
{
    $C = SOC_IG_C; $M = SOC_IG_MARGE; $defs = []; $o = [];
    $o[] = '<rect width="1080" height="1350" fill="' . $C['noir'] . '"/>';
    $im = $d['ig']['produits'][0] ?? null;
    if ($im !== null && !empty($im['detoure'])) {
        // Le produit détouré : en grand, sur un halo un peu plus clair que le Noir ; sa place ne bouge pas avec le titre.
        $defs[] = '<radialGradient id="ig-halo" cx="0.5" cy="0.42" r="0.55"><stop offset="0" stop-color="#3a3532"/><stop offset="1" stop-color="' . $C['noir'] . '"/></radialGradient>';
        $o[] = '<rect width="1080" height="1350" fill="url(#ig-halo)"/>';
        $o[] = socIgProduit($defs, $im, 90, 170, 900, 760, SOC_VA_FONDS['noir']);
    } else {
        $o[] = socIgPhotoPleine($defs, $im['brute'] ?? null, 0, 0, 1080, 1350);
    }
    $o[] = socIgVoile($defs, 790, 560, $C['noir']);
    $o[] = socVaLogoA($d['ig']['logoBlanc'], $M, 60, 190, 34, 'xMinYMid meet');
    $prix = trim((string) ($d['pastille'] ?? ''));
    $lp = $prix !== '' ? socVisLargeur('display', 76, $prix) : 0.0;
    [$t, $l] = socIgBloc('display', mb_strtoupper((string) $d['ig']['titre']), 952 - ($lp > 0 ? $lp + 40 : 0), 104, 64, 2);
    $bas = 1350 - 150 - 12;
    socIgLignes($o, 'GC VANK', $t, $l, $C['creme'], $M, $bas - (count($l) - 1) * $t * 0.9, $t * 0.9);
    if ($prix !== '') { $o[] = socVaTexteA('GC VANK', 76, $C['abricot'], 1080 - $M, $bas, $prix, 'end'); }
    $ligne = (string) $d['ig']['ligne'];
    if ($ligne !== '') {
        $taille = socVaTaille('sans', $ligne, 26, 18, 952) ?? 18.0;
        $o[] = '<text x="' . $M . '" y="1238" font-family="Gotham Light" font-size="' . socVisN($taille) . '" fill="' . $C['creme'] . '" fill-opacity="0.86">' . socVisEsc($ligne) . '</text>';
    }
    return socVaFin($defs, $o);
}

/** 2a · La première diapositive du carrousel : l'accroche en très grand, la phrase manuscrite, le produit détouré, la flèche. */
function socIgSvgAccroche(array $d, int $n): string
{
    $C = SOC_IG_C; $M = SOC_IG_MARGE; $defs = []; $o = [];
    $o[] = '<rect width="1080" height="1350" fill="' . $C['creme'] . '"/>';
    socIgSurtitre($o, 'L’Atelier By / ' . $d['ig']['ville'], '01 / ' . sprintf('%02d', $n), $C['ruby']);
    // Le titre : trois lignes au plus dans sa zone (150 → 600) ; le produit ne bouge jamais.
    [$t, $l] = socIgBloc('display', mb_strtoupper((string) $d['ig']['titre']), 952, 176, 80, 3, 0.0, 400);
    socIgLignes($o, 'GC VANK', $t, $l, $C['ruby'], $M, 150 + $t * 0.86, $t * 0.88);
    $script = trim((string) $d['ig']['script']);
    if ($script !== '' && ($ts = socVaTaille('script', $script, 34, 22, 900)) !== null) {
        $o[] = '<text x="' . $M . '" y="660" transform="rotate(-3 ' . $M . ' 660)" font-family="Playwrite DE VA Light" font-size="' . socVisN($ts) . '" fill="' . $C['ruby'] . '">' . socVisEsc($script) . '</text>';
    }
    $o[] = socIgProduit($defs, $d['ig']['produits'][0] ?? null, 70, 720, 940, 470);
    // La flèche : « faites glisser ».
    $o[] = '<path d="M 896 1252 L 984 1252 M 956 1226 L 986 1252 L 956 1278" fill="none" stroke="' . $C['ruby'] . '" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>';
    return socVaFin($defs, $o);
}

/** 2b · La matière (un seul produit) : la photo entière en haut, l'aplat Ruby coupé en biais, la phrase de la marque. */
function socIgSvgMatiere(array $d, int $i, int $n): string
{
    $C = SOC_IG_C; $M = SOC_IG_MARGE; $defs = []; $o = [];
    $o[] = '<rect width="1080" height="1350" fill="' . $C['ruby'] . '"/>';
    $im = $d['ig']['produits'][0] ?? null;
    if ($im !== null && empty($im['trait']) && !empty($im['brute'])) { $o[] = socIgPhotoPleine($defs, $im['brute'], 0, 0, 1080, 1010); }
    else {
        // Une illustration du catalogue (pas une photo) : le produit en grand sur le Crème, à la même place.
        $o[] = '<rect width="1080" height="1010" fill="' . $C['creme'] . '"/>';
        $o[] = socIgProduit($defs, $im, 140, 170, 800, 640);
    }
    $o[] = '<polygon points="0,965 1080,880 1080,1350 0,1350" fill="' . $C['ruby'] . '"/>';
    $o[] = '<rect x="0" y="0" width="1080" height="140" fill="' . $C['noir'] . '" fill-opacity="0.28"/>';
    socIgSurtitre($o, SOC_IG_TEXTES[$d['lang']]['matiere'], sprintf('%02d / %02d', $i, $n), $C['creme']);
    [$t, $l] = socIgBloc('display', mb_strtoupper((string) $d['ig']['mot']), 952, 96, 56, 3);
    socIgLignes($o, 'GC VANK', $t, $l, $C['creme'], $M, 1350 - 150 - ($t * 0.92) * (count($l) - 1), $t * 0.92);
    return socVaFin($defs, $o);
}

/** 2c · Un produit de la gamme par diapositive : le produit en grand, son nom et son prix en bas (Crème et Abricot en alternance). */
function socIgSvgProduitDiapo(array $d, array $im, int $i, int $n): string
{
    $C = SOC_IG_C; $M = SOC_IG_MARGE; $defs = []; $o = [];
    $fond = $i % 2 === 0 ? $C['creme'] : $C['abricot'];
    $o[] = '<rect width="1080" height="1350" fill="' . $fond . '"/>';
    socIgSurtitre($o, (string) $d['ig']['gamme'], sprintf('%02d / %02d', $i, $n), $C['ruby']);
    $o[] = socIgProduit($defs, $im, 90, 190, 900, 760);
    $prix = trim((string) ($im['prix'] ?? ''));
    $lp = $prix !== '' ? socVisLargeur('display', 72, $prix) : 0.0;
    [$t, $l] = socIgBloc('display', mb_strtoupper((string) ($im['nom'] ?? '')), 952 - ($lp > 0 ? $lp + 40 : 0), 96, 56, 2);
    $bas = 1350 - 150;
    socIgLignes($o, 'GC VANK', $t, $l, $C['ruby'], $M, $bas - (count($l) - 1) * $t * 0.9, $t * 0.9);
    if ($prix !== '') { $o[] = socVaTexteA('GC VANK', 72, $C['noir'], 1080 - $M, $bas, $prix, 'end'); }
    return socVaFin($defs, $o);
}

/** 2d · Le rendez-vous : le nom, le prix en géant, le produit, le magasin et ses heures, le logo. */
function socIgSvgRdv(array $d, int $n): string
{
    $C = SOC_IG_C; $M = SOC_IG_MARGE; $defs = []; $o = [];
    $o[] = '<rect width="1080" height="1350" fill="' . $C['ruby'] . '"/>';
    $o[] = '<circle cx="290" cy="760" r="430" fill="none" stroke="' . $C['abricot'] . '" stroke-opacity="0.22" stroke-width="3"/>';
    $o[] = '<circle cx="290" cy="760" r="330" fill="none" stroke="' . $C['abricot'] . '" stroke-opacity="0.16" stroke-width="3"/>';
    socIgSurtitre($o, '', sprintf('%02d / %02d', $n, $n), $C['abricot']);
    $nom = mb_strtoupper((string) $d['ig']['nomRdv']);
    if ($nom !== '') { $o[] = socVaLigne($nom, $M, 178, $C['abricot'], 952); }
    $grand = mb_strtoupper(trim((string) ($d['ig']['grandRdv'] ?? ($d['pastille'] ?? ''))));
    if ($grand !== '') {
        $t = socVaTaille('display', $grand, 300, 120, 952) ?? 120.0;
        $o[] = socVaTexteA('GC VANK', $t, $C['creme'], $M, 210 + $t * 0.86, $grand);
    }
    $o[] = socIgProduit($defs, $d['ig']['produits'][0] ?? null, 400, 560, 640, 420, SOC_VA_FONDS['ruby']);
    $rdv = array_values(array_filter([(string) $d['ig']['lieu'], (string) $d['ig']['heures'], (string) ($d['periode'] ?? '')]));
    $y = 1350 - 190 - (count($rdv) - 1) * 46;
    foreach ($rdv as $k => $r) {
        $taille = socVaTaille('sans', $r, 34, 22, 600) ?? 22.0;
        $o[] = '<text x="' . $M . '" y="' . socVisN($y + $k * 46) . '" font-family="Gotham Light" font-size="' . socVisN($taille) . '" fill="' . $C['creme'] . '">' . socVisEsc($r) . '</text>';
    }
    $o[] = socVaLogoA($d['ig']['logoBlanc'], $M, 1350 - 140, 240, 42, 'xMinYMid meet');
    return socVaFin($defs, $o);
}

/** 3 · L'annonce : l'aplat Abricot coupé en biais, le titre fort, une ligne, le produit, la date ou le prix, le logo. */
function socIgSvgAnnonce(array $d): string
{
    $C = SOC_IG_C; $M = SOC_IG_MARGE; $defs = []; $o = [];
    $o[] = '<rect width="1080" height="1350" fill="' . $C['creme'] . '"/>';
    $o[] = '<polygon points="0,0 1080,0 1080,669 0,760" fill="' . $C['abricot'] . '"/>';
    socIgSurtitre($o, 'L’Atelier By / ' . $d['ig']['ville'], (string) $d['ig']['quand'], $C['ruby']);
    // Le titre : deux lignes au plus dans sa zone (160 → 500) ; le produit garde sa place.
    [$t, $l] = socIgBloc('display', mb_strtoupper((string) $d['ig']['titre']), 952, 168, 88, 2, 0.0, 330);
    socIgLignes($o, 'GC VANK', $t, $l, $C['ruby'], $M, 160 + $t * 0.86, $t * 0.88);
    $sous = (string) $d['ig']['sous'];
    if ($sous !== '') {
        [$ts, $ls] = socIgBloc('sans', $sous, 952, 36, 24, 1);
        $o[] = '<text x="' . $M . '" y="560" font-family="Gotham Light" font-size="' . socVisN($ts) . '" fill="' . $C['noir'] . '">' . socVisEsc($ls[0] ?? '') . '</text>';
    }
    $o[] = socIgProduit($defs, $d['ig']['produits'][0] ?? null, 230, 620, 620, 500);
    $infos = mb_strtoupper(implode(' · ', array_filter([(string) $d['ig']['quandLong'], trim((string) ($d['pastille'] ?? ''))])));
    if ($infos !== '') {
        $ti = socVaTaille('sans', $infos, 32, 20, 952, 1.9) ?? 20.0;
        $o[] = socVaTexteA('Gotham Medium', $ti, $C['ruby'], 540, 1350 - 150, $infos, 'middle', 1.9);
    }
    $o[] = socVaLogoA($d['ig']['logo'], 430, 1350 - 120, 220, 38);
    return socVaFin($defs, $o);
}

/* --- de bout en bout ----------------------------------------------------------------------------------------------- */

/** Le plus petit prix d'une gamme, « dès 0,90 € » ; vide sans prix. */
function socIgAPartirDe(array $images, string $L): string
{
    $px = array_values(array_filter(array_map(static fn ($im) => socVaNombre(str_replace([' €', ','], ['', '.'], (string) ($im['prix'] ?? ''))), $images), static fn ($v) => $v !== null));
    return $px ? sprintf(SOC_IG_TEXTES[$L]['dès'], socVaPrix(min($px)) . ' €') : '';
}

/** Une photo de produit pour le dessin Instagram : détourée si on peut, la photo entière à côté (plein cadre, matière). */
function socIgImage(?array $photo, array $prod, string $L, bool $sansPrix): array
{
    $im = socVaImageDe($photo);
    $px = $sansPrix ? null : socVaNombre($prod['price'] ?? null);
    return ['img' => $im['produit'] ?? null, 'detoure' => !empty($im['produitDetoure']), 'trait' => !empty($im['produitTrait']), 'brute' => $photo['img'] ?? null,
        'nom' => (string) ($L === 'nl' && !empty($prod['nameNl']) ? $prod['nameNl'] : ($prod['name'] ?? '')), 'prix' => $px !== null ? socVaPrix($px) . ' €' : ''];
}

/**
 * Le post Instagram d'un magasin pour une proposition relue (`$n` : sfAbPrete) : son modèle, ses images (data:, JPEG,
 * 1080 × 1350 ; une pour l'éditorial et l'annonce, trois à sept pour le carrousel), son texte, son texte alternatif, son
 * lieu et les règles du texte. `$modele` : le choix de la carte, sinon le conseil de Trooper ; `$texte` : le texte écrit
 * dans la carte pour ce magasin (relu par les règles), sinon celui des règles. `$dessiner` faux : le texte seul.
 */
function socIgPost(string $shop, array $tpl, array $n, ?string $modele = null, ?string $texte = null, bool $dessiner = true): array
{
    $s = socShop($shop) ?? throw new HttpError(404, 'boutique inconnue');
    $L = (string) ((array) (($s['langs'] ?? null) ?: ['fr']))[0] === 'nl' ? 'nl' : 'fr';
    $modele = socIgModele($modele, $n);
    $sansPrix = !empty($n['sansPrix']);
    $cat = [];
    foreach (sfCatalogue($shop) as $p) { $cat[(string) $p['id']] = $p; }
    // Les produits : celui du post, puis ceux de la sélection ou de la gamme (cinq au plus), lus dans SON catalogue.
    $ids = array_values(array_unique(array_filter(array_map('strval', array_merge([(string) ($n['produit'] ?? '')], (array) ($n['autres'] ?? []), (array) ($n['produits'] ?? []))))));
    $prods = array_values(array_filter(array_map(static fn ($id) => $cat[$id] ?? null, $ids)));
    $prods = array_slice($prods, 0, SOC_IG_PRODUITS_MAX);
    $prod = ($n['produit'] ?? null) !== null ? ($cat[(string) $n['produit']] ?? null) : ($prods[0] ?? null);
    $d = socVaDonnees($s, $tpl, $prod, ['sansPrix' => $sansPrix] + $n, $L);
    $noms = array_map(static fn ($q) => (string) ($L === 'nl' && !empty($q['nameNl']) ? $q['nameNl'] : ($q['name'] ?? '')), $prods);
    // La phrase du siège (celle d'une sélection, dans la langue de la Page, ou celle du modèle) : le titre Instagram.
    $phrase = trim((string) (is_array($n['annonce'] ?? null) ? ($n['annonce']['titre'] ?? '') : ($n['phraseSelection'] ?? '')));
    if ($phrase === '') { $phrase = trim((string) ($n['phrase'] ?? '')); }
    $d['igPhrase'] = $phrase;
    $titre = $phrase !== '' ? $phrase : ((string) ($d['titre'] ?? '') !== '' ? (string) $d['titre'] : ($noms[0] ?? ''));
    $nb = $modele === 'carrousel' ? (count($prods) > 1 ? count($prods) + 2 : 3) : 1;
    $leg = socIgLegende($d, $s, $L, $noms, $modele, $nb);
    $out = ['modele' => $modele, 'conseil' => socIgConseil($n), 'langue' => $L, 'texte' => $leg['texte'], 'texteRegles' => true, 'alt' => $leg['alt'], 'lieu' => $leg['lieu'], 'images' => []];
    if ($texte !== null && trim($texte) !== '') { $out['texte'] = trim(str_replace("\r", '', $texte)); $out['texteRegles'] = false; }
    $out['regles'] = socIgRegles($out['texte']);
    if (!$dessiner) { return $out; }
    $images = [];
    foreach ($prods as $q) {
        $mise = $modele === 'edito' ? 'plein' : 'vitrine';
        $ph = ($prod !== null && (string) $q['id'] === (string) $prod['id'] ? sfAbIllusPhoto($shop, $q, $n['illus'] ?? null) : null) ?? socMtkPhoto($q, $shop, $mise) ?? sfAbPhoto($q);
        $images[] = socIgImage($ph, $q, $L, $sansPrix);
    }
    $out['images'] = array_map('socVisRendre', socIgSvgs(socIgDessin($d, $images, $noms, $phrase, $titre, $s, $L), $modele));
    return $out;
}

/**
 * Ce que le dessin écrit, en plus des données du post (socVaDonnees) : `$d['ig']` — les photos, la ville, le titre, la
 * phrase manuscrite, la ligne de l'éditorial, le mot de la marque, la gamme, le rendez-vous, la date de l'annonce.
 */
function socIgDessin(array $d, array $images, array $noms, string $phrase, string $titre, array $s, string $L): array
{
    $ville = socNomDePage((string) ($s['name'] ?? ''));
    $heures = trim((string) ($L === 'nl' && ($s['hoursNl'] ?? '') !== '' ? $s['hoursNl'] : ($s['hours'] ?? '')));
    $quand = (string) ($d['periode'] ?? '') !== '' ? (string) $d['periode'] : ((string) ($d['jour'] ?? '') !== '' ? socVaJour((string) $d['jour'], $L, true) : '');
    $d['ig'] = ['produits' => $images, 'ville' => $ville, 'titre' => $titre, 'logo' => socVaLogo('creme'), 'logoBlanc' => socVaLogo('noir'),
        'script' => $phrase !== '' && count($noms) === 1 ? $noms[0] : trim((string) ($d['accroche'] ?? '')),
        'ligne' => implode(' · ', array_filter([$phrase !== '' ? ($noms[0] ?? '') : '', 'L’Atelier By ' . $ville])),
        'mot' => (string) ($d['mot'] ?? ''), 'gamme' => (string) ($d['gamme'] ?? '') !== '' ? (string) $d['gamme'] : SOC_IG_TEXTES[$L]['selection'],
        'nomRdv' => count($noms) > 1 ? ((string) ($d['gamme'] ?? '') !== '' ? (string) $d['gamme'] : SOC_IG_TEXTES[$L]['selection']) : ($noms[0] ?? $titre),
        // Une gamme : « à partir de » le plus petit prix (sans prix : rien en grand).
        'grandRdv' => count($images) > 1 ? socIgAPartirDe($images, $L) : (string) ($d['pastille'] ?? ''), 'lieu' => 'L’Atelier By ' . $ville, 'heures' => $heures !== '' ? sprintf(SOC_IG_TEXTES[$L]['ouvert'], $heures) : '',
        'quand' => mb_substr($quand, 0, 40), 'quandLong' => $quand, 'sous' => $phrase !== '' ? ($noms[0] ?? '') : (string) ($d['sous'] ?? '')];
    return $d;
}

/** Les SVG d'un modèle : une image pour l'éditorial et l'annonce ; l'accroche, la matière ou les produits, le rendez-vous pour le carrousel. */
function socIgSvgs(array $d, string $modele): array
{
    $images = $d['ig']['produits'];
    if ($modele === 'edito') { return [socIgSvgEdito($d)]; }
    if ($modele === 'annonce') { return [socIgSvgAnnonce($d)]; }
    $nb = count($images) > 1 ? count($images) + 2 : 3;
    $out = [socIgSvgAccroche($d, $nb)];
    if (count($images) > 1) { foreach ($images as $k => $im) { $out[] = socIgSvgProduitDiapo($d, $im, $k + 2, $nb); } }
    else { $out[] = socIgSvgMatiere($d, 2, $nb); }
    $out[] = socIgSvgRdv($d, $nb);
    return $out;
}
