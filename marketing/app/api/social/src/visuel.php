<?php
declare(strict_types=1);

/**
 * Le visuel d'un modèle de « Créer un post », dessiné par le SERVEUR (04/12/2026, Sam : « faire dessiner les styles des
 * modèles par le serveur, en SVG », pour que Trooper, qui n'a pas de navigateur, publie avec les modèles des franchisés).
 *
 * C'est le portage du canevas de l'espace franchisé : `control()` / `vars()` de src/lib/franchise/visuel.ts et `dessiner()`
 * de src/views/franchise/VisuelPost.tsx (dépôt marketing), à la même mise en page (mêmes palettes, polices, marges,
 * tailles, ordre de dessin). Le SVG est rendu en image par rsvg-convert (paquet librsvg2-bin), avec les polices de la
 * marque livrées dans public/fonts. CHANGER L'UN, C'EST CHANGER L'AUTRE : les deux dessins doivent rester identiques.
 *
 * Le canevas mesure ses textes pour les couper en lignes ; ici, les largeurs viennent des fichiers de police eux-mêmes
 * (avances, ligatures et crénage, lus par socVisMetriques), aux mêmes valeurs que measureText du navigateur — à quelques
 * dixièmes de pour cent près pour la police manuscrite, dont les lettres liées (« calt ») ne sont pas lues.
 */

const SOC_VIS_PALETTES = [
    'epure' => ['bg' => '#F5EFE4', 'fg' => '#1c1a17', 'accent' => '#8D1D2C', 'doux' => '#7a736a', 'clair' => true],
    'abricot' => ['bg' => '#F2C9A0', 'fg' => '#1c1a17', 'accent' => '#8D1D2C', 'doux' => '#6b4420', 'clair' => true],
    'ruby' => ['bg' => '#8D1D2C', 'fg' => '#FFFFFF', 'accent' => '#F2C9A0', 'doux' => '#F4E3E5', 'clair' => false],
    'noir' => ['bg' => '#1c1a17', 'fg' => '#FFFFFF', 'accent' => '#F2C9A0', 'doux' => '#CFC6BA', 'clair' => false],
    'plein' => ['bg' => '#1c1a17', 'fg' => '#FFFFFF', 'accent' => '#F2C9A0', 'doux' => '#F4EFE8', 'clair' => false],
    'duo' => ['bg' => '#8D1D2C', 'fg' => '#FFFFFF', 'accent' => '#F2C9A0', 'doux' => '#F4E3E5', 'clair' => false],
];
/** Les formats d'image (largeur × hauteur), ceux de FORMATS dans visuel.ts. */
const SOC_VIS_FORMATS = ['carre' => [1080, 1080], 'portrait' => [1080, 1350], 'story' => [1080, 1920], 'paysage' => [1200, 630]];
/** Les polices du canevas (VisuelGotham, VisuelVank, VisuelScript) : leur fichier et leur famille pour le rendu (fontconfig). */
const SOC_VIS_POLICES = [
    'sans' => ['Gotham_Medium.otf', 'Gotham Medium'],
    'display' => ['GC_Vank.ttf', 'GC VANK'],
    'script' => ['PlaywriteDEVA-Regular.ttf', 'Playwrite DE VA'],
];
const SOC_VIS_CREME = '#F5EFE4';
const SOC_VIS_IMAGE_MAX = 15 * 1024 * 1024;

/* --- les réglages : control() et vars() de visuel.ts ------------------------------------------------------------- */

/** « AAAA-MM-JJ » → « JJ/MM » (jm de visuel.ts). */
function socVisJm(?string $iso): string
{
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $iso, $m) ? $m[3] . '/' . $m[2] : '';
}

/**
 * Les variables d'un modèle (vars de visuel.ts). `$c` : product (name, nameNl, price), discount, offer, promoPrice,
 * from, to, free.
 */
function socVisVars(array $tpl, array $c, string $lang): array
{
    $p = is_array($c['product'] ?? null) ? $c['product'] : null;
    $promo = (string) ($tpl['promo']['kind'] ?? 'aucune');
    return [
        'produit' => $p ? (string) ($lang === 'nl' && !empty($p['nameNl']) ? $p['nameNl'] : ($p['name'] ?? '')) : '',
        'prix' => $p ? (string) ($p['price'] ?? '') : '',
        'remise' => $promo === 'remise' && !empty($c['discount']) ? (string) $c['discount'] : '',
        'offre' => $promo === 'offre' ? (string) ($c['offer'] ?? '') : '',
        'prix_promo' => $promo === 'prix' ? (string) ($c['promoPrice'] ?? '') : '',
        'du' => socVisJm($c['from'] ?? null),
        'au' => socVisJm($c['to'] ?? null),
        'libre' => (string) ($c['free'] ?? ''),
    ];
}

/** fill de visuel.ts : les variables du modèle dans un texte. */
function socVisFill(?string $t, array $v): string
{
    return (string) preg_replace_callback('/\{(produit|prix|remise|offre|prix_promo|du|au|libre)\}/', static fn ($m) => (string) ($v[$m[1]] ?? ''), (string) $t);
}

/**
 * Les réglages du visuel d'un modèle (control de visuel.ts, puis ce qu'en fait l'écran Publier : format carré, fondu 60,
 * les champs vides masqués). `$photo` : celle du post, déjà choisie — ['src' => …, 'cut' => bool] — ou null.
 */
function socVisReglages(array $tpl, array $c, string $lang, ?array $photo, string $format = 'carre'): array
{
    $L = $lang === 'nl' ? 'nl' : 'fr';
    $v = socVisVars($tpl, $c, $L);
    $vis = is_array($tpl['visual'] ?? null) ? $tpl['visual'] : [];
    $promo = (string) ($tpl['promo']['kind'] ?? 'aucune');
    $per = $v['du'] !== '' && $v['au'] !== '' ? ($L === 'nl' ? "van {$v['du']} tot {$v['au']}" : "du {$v['du']} au {$v['au']}") : '';
    $promoTxt = $promo === 'remise' && $v['remise'] !== '' ? '-' . $v['remise'] . '%' : ($promo === 'offre' ? $v['offre'] : '');
    $price = $promo === 'prix' && $v['prix_promo'] !== '' ? $v['prix_promo'] : $v['prix'];
    $title = $v['produit'] !== '' ? $v['produit'] : (socVisFill($tpl['title'] ?? '', $v) ?: (string) ($tpl['name'] ?? ''));
    $eyebrow = implode(' · ', array_filter([$L === 'nl' ? (string) (($vis['eyebrowNl'] ?? '') ?: ($vis['eyebrow'] ?? '')) : (string) ($vis['eyebrow'] ?? ''), $promo !== 'aucune' ? $per : ''], static fn ($x) => $x !== ''));
    $r = [
        'style' => (string) (($vis['style'] ?? '') ?: 'epure'),
        'format' => isset(SOC_VIS_FORMATS[$format]) ? $format : 'carre',
        'fondu' => 60,
        'cutMode' => 'auto',
        'showLogo' => true,
        'showEyebrow' => !empty($vis['eyebrow']) || $per !== '',
        'eyebrow' => $eyebrow,
        'showTitle' => $title !== '',
        'title' => $title,
        'showPhrase' => $v['libre'] !== '',
        'phrase' => $v['libre'],
        'phraseFont' => 'script',
        // Le prix reste avec une offre (4+1…) : le visuel pose l'offre à côté du prix.
        'showPrice' => $price !== '',
        'price' => $price,
        'unit' => $L === 'nl' ? 'Per stuk' : 'La pièce',
        'showPromo' => $promoTxt !== '',
        'promo' => $promoTxt,
        'promoSub' => $promo === 'offre' ? ($L === 'nl' ? 'actie' : 'offre') : ($promo === 'remise' ? ($L === 'nl' ? 'korting' : 'de remise') : ''),
        'showSite' => true,
        'site' => 'www.latelierby.be',
        'photos' => $photo ? [$photo] : [],
    ];
    foreach (['Price' => 'price', 'Promo' => 'promo', 'Title' => 'title', 'Phrase' => 'phrase'] as $k => $champ) {
        $r['show' . $k] = $r['show' . $k] && trim((string) $r[$champ]) !== '';
    }
    return $r;
}

/* --- les polices : largeur d'un texte (measureText du canevas) --------------------------------------------------- */

/**
 * Les métriques d'une police, lues dans le fichier (OpenType / TrueType : head, hhea, hmtx, cmap au format 4 ou 12, les
 * ligatures de GSUB et le crénage de GPOS, que le navigateur et rsvg-convert appliquent tous deux). Rend ['upm',
 * 'glyphe' => [code point => glyphe], 'adv' => [glyphe => avance], 'ligatures' et 'kern' => leurs lookups].
 */
function socVisMetriques(string $fichier): array
{
    static $cache = [];
    if (isset($cache[$fichier])) { return $cache[$fichier]; }
    $d = @file_get_contents($fichier);
    if (!is_string($d) || strlen($d) < 12) { throw new RuntimeException('police illisible : ' . basename($fichier)); }
    $u16 = static fn (int $o): int => unpack('n', $d, $o)[1];
    $i16 = static fn (int $o): int => unpack('s', pack('v', unpack('n', $d, $o)[1]))[1];
    $u32 = static fn (int $o): int => unpack('N', $d, $o)[1];
    $tables = [];
    for ($i = 0, $n = $u16(4); $i < $n; $i++) { $tables[substr($d, 12 + 16 * $i, 4)] = $u32(12 + 16 * $i + 8); }
    foreach (['head', 'hhea', 'hmtx', 'cmap'] as $t) { if (!isset($tables[$t])) { throw new RuntimeException("police sans table $t : " . basename($fichier)); } }
    $upm = $u16($tables['head'] + 18);
    $nhm = $u16($tables['hhea'] + 34);
    $adv = [];
    for ($g = 0; $g < $nhm; $g++) { $adv[$g] = $u16($tables['hmtx'] + 4 * $g); }
    // La sous-table de caractères : Unicode complet (format 12) d'abord, sinon le plan de base (format 4).
    $cmap = $tables['cmap']; $f12 = null; $f4 = null;
    for ($i = 0, $n = $u16($cmap + 2); $i < $n; $i++) {
        $pid = $u16($cmap + 4 + 8 * $i); $eid = $u16($cmap + 6 + 8 * $i); $sub = $cmap + $u32($cmap + 8 + 8 * $i);
        $fmt = $u16($sub);
        if ($fmt === 12 && (($pid === 3 && $eid === 10) || $pid === 0)) { $f12 ??= $sub; }
        if ($fmt === 4 && (($pid === 3 && $eid === 1) || $pid === 0)) { $f4 ??= $sub; }
    }
    $glyphe = [];
    if ($f12 !== null) {
        for ($i = 0, $n = $u32($f12 + 12); $i < $n; $i++) {
            $o = $f12 + 16 + 12 * $i;
            [$de, $a, $g] = [$u32($o), $u32($o + 4), $u32($o + 8)];
            for ($c = $de; $c <= min($a, $de + 0xFFFF); $c++) { $glyphe[$c] = $g + $c - $de; }
        }
    } elseif ($f4 !== null) {
        $seg = intdiv($u16($f4 + 6), 2);
        $fin = $f4 + 14; $debut = $fin + 2 * $seg + 2; $delta = $debut + 2 * $seg; $ro = $delta + 2 * $seg;
        for ($i = 0; $i < $seg; $i++) {
            $a = $u16($fin + 2 * $i); $de = $u16($debut + 2 * $i); $dl = $u16($delta + 2 * $i); $r = $u16($ro + 2 * $i);
            for ($c = $de; $c <= $a && $c !== 0xFFFF; $c++) {
                if ($r === 0) { $g = ($c + $dl) & 0xFFFF; }
                else { $g = $u16($ro + 2 * $i + $r + 2 * ($c - $de)); if ($g !== 0) { $g = ($g + $dl) & 0xFFFF; } }
                if ($g !== 0) { $glyphe[$c] = $g; }
            }
        }
    } else {
        throw new RuntimeException('police sans table de caractères Unicode : ' . basename($fichier));
    }

    // Les lookups qu'un navigateur applique d'office à un texte latin : ceux des fonctions demandées dans le système
    // d'écriture « latn » (à défaut « DFLT »), langue par défaut, dans l'ordre de la liste des lookups.
    $lookups = static function (int $T, array $tags) use ($d, $u16): array {
        $sl = $T + $u16($T + 4); $fl = $T + $u16($T + 6);
        $script = null;
        foreach (['latn', 'DFLT'] as $voulu) {
            for ($i = 0, $n = $u16($sl); $i < $n && $script === null; $i++) {
                if (substr($d, $sl + 2 + 6 * $i, 4) === $voulu) { $script = $sl + $u16($sl + 6 + 6 * $i); }
            }
            if ($script !== null) { break; }
        }
        if ($script === null || $u16($script) === 0) { return []; }
        $ls = $script + $u16($script);
        $index = [];
        if ($u16($ls + 2) !== 0xFFFF) { $index[] = $u16($ls + 2); }
        for ($i = 0, $n = $u16($ls + 4); $i < $n; $i++) { $index[] = $u16($ls + 6 + 2 * $i); }
        $l = [];
        foreach ($index as $fi) {
            if (!in_array(substr($d, $fl + 2 + 6 * $fi, 4), $tags, true)) { continue; }
            $f = $fl + $u16($fl + 6 + 6 * $fi);
            for ($j = 0, $m = $u16($f + 2); $j < $m; $j++) { $l[$u16($f + 4 + 2 * $j)] = true; }
        }
        ksort($l);
        return array_keys($l);
    };
    // Les sous-tables d'un lookup, l'enveloppe d'extension (type 7 en GSUB, 9 en GPOS) ôtée : [type, [décalages]].
    $sousTables = static function (int $T, int $li, int $ext) use ($u16, $u32): array {
        $ll = $T + $u16($T + 8); $lk = $ll + $u16($ll + 2 + 2 * $li);
        $type = $u16($lk); $st = [];
        for ($j = 0, $m = $u16($lk + 4); $j < $m; $j++) {
            $o = $lk + $u16($lk + 6 + 2 * $j);
            if ($type === $ext) { $type = $u16($o + 2); $o += $u32($o + 4); }
            $st[] = $o;
        }
        return [$type, $st];
    };
    $couverture = static function (int $o) use ($u16): array {
        $c = [];
        if ($u16($o) === 1) { for ($i = 0, $n = $u16($o + 2); $i < $n; $i++) { $c[$u16($o + 4 + 2 * $i)] = $i; } }
        else { for ($i = 0, $n = $u16($o + 2); $i < $n; $i++) { $r = $o + 4 + 6 * $i; for ($g = $u16($r), $k = $u16($r + 4); $g <= $u16($r + 2); $g++, $k++) { $c[$g] = $k; } } }
        return $c;
    };
    $classes = static function (int $o) use ($u16): array {
        $c = [];
        if ($u16($o) === 1) { for ($i = 0, $de = $u16($o + 2), $n = $u16($o + 4); $i < $n; $i++) { $c[$de + $i] = $u16($o + 6 + 2 * $i); } }
        else { for ($i = 0, $n = $u16($o + 2); $i < $n; $i++) { $r = $o + 4 + 6 * $i; for ($g = $u16($r); $g <= $u16($r + 2); $g++) { $c[$g] = $u16($r + 4); } } }
        return $c;
    };

    // Les ligatures (GSUB, « liga » et « clig », lookups de type 4) : fi, fl… remplacent leurs lettres.
    $ligatures = [];
    if (isset($tables['GSUB'])) {
        $S = $tables['GSUB'];
        foreach ($lookups($S, ['liga', 'clig']) as $li) {
            [$type, $sts] = $sousTables($S, $li, 7);
            if ($type !== 4) { continue; }
            $lk = [];
            foreach ($sts as $st) {
                $sets = [];
                foreach ($couverture($st + $u16($st + 2)) as $g1 => $k) {
                    $ls = $st + $u16($st + 6 + 2 * $k);
                    for ($i = 0, $n = $u16($ls); $i < $n; $i++) {
                        $lg = $ls + $u16($ls + 2 + 2 * $i);
                        $comp = [];
                        for ($c = 1, $nc = $u16($lg + 2); $c < $nc; $c++) { $comp[] = $u16($lg + 2 + 2 * $c); }
                        $sets[$g1][] = [$u16($lg), $comp];
                    }
                }
                $lk[] = $sets;
            }
            $ligatures[] = $lk;
        }
    }

    // Le crénage (GPOS, « kern » et « dist », lookups de positionnement par paires, type 2) : chaque lookup s'ajoute aux
    // précédents ; dans un lookup, la première sous-table qui connaît la paire décide.
    $kern = [];
    if (isset($tables['GPOS'])) {
        $G = $tables['GPOS'];
        // Taille d'une ValueRecord, et la place de son XAdvance (bit 0x0004), selon son format.
        $taille = static fn (int $f): int => 2 * substr_count(decbin($f & 0xFF), '1');
        $xadv = static fn (int $f): ?int => ($f & 4) ? 2 * substr_count(decbin($f & 3), '1') : null;
        foreach ($lookups($G, ['kern', 'dist']) as $li) {
            [$type, $sts] = $sousTables($G, $li, 9);
            if ($type !== 2) { continue; }
            $lk = [];
            foreach ($sts as $st) {
                $fmt = $u16($st); $vf1 = $u16($st + 4); $vf2 = $u16($st + 6);
                $x1 = $xadv($vf1); $x2 = $xadv($vf2);
                $t1 = $taille($vf1); $t2 = $taille($vf2);
                $val = static fn (int $r): int => ($x1 !== null ? $i16($r + $x1) : 0) + ($x2 !== null ? $i16($r + $t1 + $x2) : 0);
                $cov = $couverture($st + $u16($st + 2));
                $sous = ['f' => $fmt, 'cov' => $cov, 'saute' => $vf2 !== 0];
                if ($fmt === 1) {
                    foreach ($cov as $g1 => $k) {
                        $ps = $st + $u16($st + 10 + 2 * $k);
                        for ($p = 0, $np = $u16($ps); $p < $np; $p++) {
                            $r = $ps + 2 + $p * (2 + $t1 + $t2);
                            $sous['paires'][$g1][$u16($r)] = $val($r + 2);
                        }
                    }
                } elseif ($fmt === 2) {
                    $sous['c1'] = $classes($st + $u16($st + 8)); $sous['c2'] = $classes($st + $u16($st + 10));
                    $n1 = $u16($st + 12); $n2 = $u16($st + 14); $sous['n2'] = $n2;
                    for ($a = 0; $a < $n1; $a++) {
                        for ($b = 0; $b < $n2; $b++) {
                            $v = $val($st + 16 + ($a * $n2 + $b) * ($t1 + $t2));
                            if ($v !== 0) { $sous['vals'][$a][$b] = $v; }
                        }
                    }
                } else {
                    continue;
                }
                $lk[] = $sous;
            }
            $kern[] = $lk;
        }
    }
    return $cache[$fichier] = ['upm' => max(1, $upm), 'glyphe' => $glyphe, 'adv' => $adv, 'nhm' => max(1, $nhm),
        'ligatures' => $ligatures, 'kern' => $kern];
}

/** Les glyphes d'un texte, ligatures faites (sauf avec un espacement de lettres, qui les défait comme dans le navigateur). */
function socVisGlyphes(array $m, string $texte, bool $ligatures): array
{
    $gs = [];
    foreach (mb_str_split($texte) as $ch) { $gs[] = $m['glyphe'][mb_ord($ch)] ?? 0; }
    if (!$ligatures) { return $gs; }
    foreach ($m['ligatures'] as $lk) {
        $sortie = [];
        for ($i = 0, $n = count($gs); $i < $n; $i++) {
            foreach ($lk as $sets) {
                foreach ($sets[$gs[$i]] ?? [] as [$lig, $comp]) {
                    if (array_slice($gs, $i + 1, count($comp)) === $comp) { $sortie[] = $lig; $i += count($comp); continue 3; }
                }
            }
            $sortie[] = $gs[$i];
        }
        $gs = $sortie;
    }
    return $gs;
}

function socVisDossierPolices(): string
{
    return __DIR__ . '/../public/fonts';
}

/**
 * La largeur d'un texte en pixels, comme measureText : avances des glyphes (ligatures faites), crénage, et l'espacement
 * de lettres après chaque caractère. Les variantes contextuelles (« calt », la liaison des lettres de la police manuscrite)
 * ne sont pas lues : sur cette police seule, une largeur peut s'écarter de quelques dixièmes de pour cent.
 */
function socVisLargeur(string $police, float $taille, string $texte, float $espacement = 0.0): float
{
    $m = socVisMetriques(socVisDossierPolices() . '/' . SOC_VIS_POLICES[$police][0]);
    $gs = socVisGlyphes($m, $texte, $espacement == 0.0);
    $u = 0;
    foreach ($gs as $g) { $u += $m['adv'][min($g, $m['nhm'] - 1)]; }
    foreach ($m['kern'] as $lk) {
        for ($i = 0, $n = count($gs) - 1; $i < $n; $i++) {
            foreach ($lk as $t) {
                if (!isset($t['cov'][$gs[$i]])) { continue; }
                if ($t['f'] === 1) {
                    if (!isset($t['paires'][$gs[$i]][$gs[$i + 1]])) { continue; }
                    $u += $t['paires'][$gs[$i]][$gs[$i + 1]];
                } else {
                    $c2 = $t['c2'][$gs[$i + 1]] ?? 0;
                    if ($c2 >= $t['n2']) { continue; }
                    $u += $t['vals'][$t['c1'][$gs[$i]] ?? 0][$c2] ?? 0;
                }
                if ($t['saute']) { $i++; }
                break;
            }
        }
    }
    return $u * $taille / $m['upm'] + mb_strlen($texte) * $espacement;
}

/** Les lignes d'un texte dans une largeur, au plus `max` (la dernière tronquée par « … ») : lignes() du canevas. */
function socVisLignes(string $police, float $taille, string $texte, float $largeur, int $max, float $espacement = 0.0): array
{
    $mesure = static fn (string $t): float => socVisLargeur($police, $taille, $t, $espacement);
    $out = []; $cur = '';
    foreach (preg_split('/\s+/u', $texte, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $mot) {
        $t = $cur !== '' ? "$cur $mot" : $mot;
        if ($mesure($t) <= $largeur || $cur === '') { $cur = $t; }
        else { $out[] = $cur; $cur = $mot; }
    }
    if ($cur !== '') { $out[] = $cur; }
    if (count($out) > $max) {
        $r = array_slice($out, 0, $max);
        $d = $r[$max - 1];
        while (mb_strlen($d) > 1 && $mesure($d . '…') > $largeur) { $d = mb_substr($d, 0, -1); }
        $r[$max - 1] = $d . '…';
        return $r;
    }
    return $out;
}

/* --- le dessin : dessiner() du canevas, en SVG -------------------------------------------------------------------- */

function socVisEsc(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function socVisN(float $x): string
{
    return rtrim(rtrim(sprintf('%.2F', $x), '0'), '.') ?: '0';
}

/** Un texte centré : fillText du canevas (ligne de base alphabétique, textAlign center). */
function socVisTexte(string $police, int $graisse, float $taille, string $couleur, float $x, float $y, string $texte, float $espacement = 0.0): string
{
    return '<text x="' . socVisN($x) . '" y="' . socVisN($y) . '" text-anchor="middle" font-family="' . socVisEsc(SOC_VIS_POLICES[$police][1]) . '" font-size="' . socVisN($taille)
        . '" font-weight="' . $graisse . '"' . ($espacement > 0 ? ' letter-spacing="' . socVisN($espacement) . '"' : '') . ' fill="' . $couleur . '">' . socVisEsc($texte) . '</text>';
}

/**
 * Une photo dans un cadre arrondi : entière (détourée) ou qui le remplit ; zoom et cadrage (x, y en %) ; fond crème sous
 * une photo détourée sur un style foncé. photoDans() du canevas. `$img` : ['data' => data:…, 'w' => …, 'h' => …].
 */
function socVisPhotoDans(array &$defs, array $img, array $ph, float $x, float $y, float $w, float $h, bool $couvrir, float $r, ?string $fond): string
{
    $iw = max(1, (int) $img['w']); $ih = max(1, (int) $img['h']);
    $k = ($couvrir ? max($w / $iw, $h / $ih) : min($w / $iw, $h / $ih)) * (float) ($ph['zoom'] ?? 1);
    $dw = $iw * $k; $dh = $ih * $k;
    $dx = $x + ($w - $dw) * ((float) ($ph['x'] ?? 50) / 100);
    $dy = $y + ($h - $dh) * ((float) ($ph['y'] ?? 50) / 100);
    $id = 'cadre' . count($defs);
    $defs[] = '<clipPath id="' . $id . '"><rect x="' . socVisN($x) . '" y="' . socVisN($y) . '" width="' . socVisN($w) . '" height="' . socVisN($h) . '" rx="' . socVisN($r) . '" ry="' . socVisN($r) . '"/></clipPath>';
    return '<g clip-path="url(#' . $id . ')">'
        . ($fond !== null ? '<rect x="' . socVisN($x) . '" y="' . socVisN($y) . '" width="' . socVisN($w) . '" height="' . socVisN($h) . '" fill="' . $fond . '"/>' : '')
        . '<image x="' . socVisN($dx) . '" y="' . socVisN($dy) . '" width="' . socVisN($dw) . '" height="' . socVisN($dh) . '" preserveAspectRatio="none" xlink:href="' . $img['data'] . '"/></g>';
}

/**
 * Le SVG du visuel. `$v` : les réglages (socVisReglages) ; `$photo` : l'image de photos[0] (['data', 'w', 'h']) ou null ;
 * `$logo` : le logo de la marque (idem), clair ou blanc selon la palette.
 */
function socVisSvg(array $v, ?array $photo, ?array $logo): string
{
    [$W, $H] = SOC_VIS_FORMATS[(string) ($v['format'] ?? 'carre')] ?? SOC_VIS_FORMATS['carre'];
    $style = (string) ($v['style'] ?? 'epure');
    $pal = SOC_VIS_PALETTES[$style] ?? SOC_VIS_PALETTES['epure'];
    $ph = $v['photos'][0] ?? null;
    $img = $ph !== null ? $photo : null;
    $u = min($W, $H) / 1080;
    $P = 64 * $u;
    $cut = !empty($ph['cut']);
    $couvrir = ($v['cutMode'] ?? 'auto') === 'full' || (($v['cutMode'] ?? 'auto') !== 'cut' && !$cut);
    $defs = [];
    $o = [];

    // Le fond, et la photo des styles où elle le remplit.
    $o[] = '<rect width="' . $W . '" height="' . $H . '" fill="' . $pal['bg'] . '"/>';
    $large = $W / $H > 1.4;
    $zone = ['x' => 0.0, 'y' => 0.0, 'w' => (float) $W, 'h' => (float) $H];
    if ($style === 'plein') {
        if ($img) { $o[] = socVisPhotoDans($defs, $img, $ph, 0, 0, $W, $H, !$cut, 0, $cut ? SOC_VIS_CREME : null); }
        $f = max(0, min(100, (float) ($v['fondu'] ?? 60))) / 100;
        $defs[] = '<linearGradient id="fonduBas" gradientUnits="userSpaceOnUse" x1="0" y1="' . socVisN($H * 0.25) . '" x2="0" y2="' . $H . '">'
            . '<stop offset="0" stop-color="#1c1a17" stop-opacity="0"/><stop offset="1" stop-color="#1c1a17" stop-opacity="' . sprintf('%.2F', 0.25 + 0.65 * $f) . '"/></linearGradient>';
        $defs[] = '<linearGradient id="fonduHaut" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="0" y2="' . socVisN($H * 0.3) . '">'
            . '<stop offset="0" stop-color="#1c1a17" stop-opacity="' . sprintf('%.2F', 0.15 + 0.35 * $f) . '"/><stop offset="1" stop-color="#1c1a17" stop-opacity="0"/></linearGradient>';
        $o[] = '<rect width="' . $W . '" height="' . $H . '" fill="url(#fonduBas)"/>';
        $o[] = '<rect width="' . $W . '" height="' . socVisN($H * 0.3) . '" fill="url(#fonduHaut)"/>';
    } elseif ($style === 'duo') {
        if ($large) {
            if ($img) { $o[] = socVisPhotoDans($defs, $img, $ph, $W / 2, 0, $W / 2, $H, !$cut, 0, $cut ? SOC_VIS_CREME : null); }
            $zone = ['x' => 0.0, 'y' => 0.0, 'w' => $W / 2, 'h' => (float) $H];
        } else {
            if ($img) { $o[] = socVisPhotoDans($defs, $img, $ph, 0, 0, $W, $H * 0.52, !$cut, 0, $cut ? SOC_VIS_CREME : null); }
            $zone = ['x' => 0.0, 'y' => $H * 0.52, 'w' => (float) $W, 'h' => $H * 0.48];
        }
    }

    $cx = $zone['x'] + $zone['w'] / 2;
    $lt = $zone['w'] - 2 * $P;
    $y = $zone['y'] + $P;

    // Haut : logo, mention, nom du produit.
    if (!empty($v['showLogo']) && $logo) {
        $lh = 46 * $u;
        $lw = ($logo['w'] / max(1, $logo['h'])) * $lh;
        $o[] = '<image x="' . socVisN($cx - $lw / 2) . '" y="' . socVisN($y) . '" width="' . socVisN($lw) . '" height="' . socVisN($lh) . '" preserveAspectRatio="none" xlink:href="' . $logo['data'] . '"/>';
        $y += $lh + 30 * $u;
    }
    if (!empty($v['showEyebrow']) && trim((string) $v['eyebrow']) !== '') {
        $t = 28 * $u; $ls = 3 * $u;
        foreach (socVisLignes('sans', $t, mb_strtoupper((string) $v['eyebrow']), $lt, 2, $ls) as $l) {
            $y += 30 * $u;
            $o[] = socVisTexte('sans', 400, $t, $pal['accent'], $cx, $y, $l, $ls);
        }
        $y += 22 * $u;
    }
    if (!empty($v['showTitle']) && trim((string) $v['title']) !== '') {
        $t = ($style === 'plein' || $style === 'duo' ? 92 : 84) * $u;
        foreach (socVisLignes('display', $t, mb_strtoupper((string) $v['title']), $lt, 2) as $l) {
            $y += $t * 0.92;
            $o[] = socVisTexte('display', 400, $t, $pal['fg'], $cx, $y, $l);
        }
        $y += 26 * $u;
    }

    // Bas : site, prix et offre, phrase (de bas en haut).
    $bas = $zone['y'] + $zone['h'] - $P;
    if (!empty($v['showSite']) && trim((string) $v['site']) !== '') {
        $o[] = socVisTexte('sans', 400, 24 * $u, $pal['doux'], $cx, $bas, (string) $v['site']);
        $bas -= 50 * $u;
    }
    $prix = !empty($v['showPrice']) && trim((string) $v['price']) !== '';
    $promo = !empty($v['showPromo']) && trim((string) $v['promo']) !== '';
    if ($prix || $promo) {
        $hBloc = 96 * $u;
        $top = $bas - $hBloc;
        $tp = $prix ? $v['price'] . ' €' : '';
        $wp = $prix ? socVisLargeur('sans', 64 * $u, $tp) : 0;
        $wu = $prix ? socVisLargeur('sans', 22 * $u, (string) $v['unit']) : 0;
        $wo = $promo ? socVisLargeur('sans', 50 * $u, (string) $v['promo']) : 0;
        $wos = $promo ? socVisLargeur('sans', 20 * $u, (string) $v['promoSub']) : 0;
        $bp = $prix ? max($wp, $wu) : 0;
        $bo = $promo ? max($wo, $wos) + 48 * $u : 0;
        $gap = $prix && $promo ? 34 * $u : 0;
        $x = $cx - ($bp + $gap + $bo) / 2;
        if ($prix) {
            $o[] = socVisTexte('sans', 700, 64 * $u, $pal['fg'], $x + $bp / 2, $top + 60 * $u, $tp);
            $o[] = socVisTexte('sans', 400, 22 * $u, $pal['doux'], $x + $bp / 2, $top + 90 * $u, (string) $v['unit']);
            $x += $bp + $gap;
        }
        if ($promo) {
            $o[] = '<rect x="' . socVisN($x) . '" y="' . socVisN($top) . '" width="' . socVisN($bo) . '" height="' . socVisN($hBloc) . '" rx="' . socVisN(14 * $u) . '" ry="' . socVisN(14 * $u) . '" fill="' . $pal['accent'] . '"/>';
            $sur = $pal['clair'] ? '#FFFFFF' : '#1c1a17';
            $o[] = socVisTexte('sans', 700, 50 * $u, $sur, $x + $bo / 2, $top + ((string) $v['promoSub'] !== '' ? 54 : 64) * $u, (string) $v['promo']);
            if ((string) $v['promoSub'] !== '') { $o[] = socVisTexte('sans', 400, 20 * $u, $sur, $x + $bo / 2, $top + 82 * $u, (string) $v['promoSub']); }
        }
        $bas = $top - 24 * $u;
    }
    if (!empty($v['showPhrase']) && trim((string) $v['phrase']) !== '') {
        $pf = (string) ($v['phraseFont'] ?? 'script');
        $t = ($pf === 'display' ? 54 : ($pf === 'sans' ? 40 : 44)) * $u;
        $police = $pf === 'display' ? 'display' : ($pf === 'sans' ? 'sans' : 'script');
        $ls = socVisLignes($police, $t, $pf === 'display' ? mb_strtoupper((string) $v['phrase']) : (string) $v['phrase'], $lt, 2);
        for ($i = count($ls) - 1; $i >= 0; $i--) {
            $o[] = socVisTexte($police, 400, $t, $pal['accent'], $cx, $bas, $ls[$i]);
            $bas -= $t * 1.3;
        }
        $bas -= 6 * $u;
    }

    // Au milieu : la photo des styles à fond uni.
    if ($style !== 'plein' && $style !== 'duo' && $img) {
        $h = $bas - $y - 10 * $u;
        if ($h > 80 * $u) {
            $w = min($lt, $h * 1.4);
            $o[] = socVisPhotoDans($defs, $img, $ph, $cx - $w / 2, $y, $w, $h, $couvrir, 18 * $u, !$couvrir && !$pal['clair'] ? SOC_VIS_CREME : null);
        }
    }

    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="' . $W . '" height="' . $H . '" viewBox="0 0 ' . $W . ' ' . $H . '">'
        . ($defs ? '<defs>' . implode('', $defs) . '</defs>' : '') . implode('', $o) . '</svg>';
}

/* --- les images du visuel ---------------------------------------------------------------------------------------- */

/**
 * Une image prête pour le SVG : ['data' => data:…, 'w', 'h']. PNG et JPEG passent tels quels ; WebP, GIF ou AVIF sont
 * remis en PNG quand PHP sait les lire (GD), pour ne pas dépendre de ce que la version de librsvg du serveur sait lire.
 */
function socVisImagePrete(string $octets): array
{
    $type = socMediaType($octets);
    if ($type === null) { throw new HttpError(422, 'photo : ce n’est pas une image (JPEG, PNG, WebP)'); }
    if (!in_array($type, ['image/png', 'image/jpeg'], true) && function_exists('imagecreatefromstring')) {
        $gd = @imagecreatefromstring($octets);
        if ($gd !== false) {
            imagesavealpha($gd, true);
            ob_start(); imagepng($gd); $octets = (string) ob_get_clean();
            imagedestroy($gd);
            $type = 'image/png';
        }
    }
    $dim = @getimagesizefromstring($octets);
    if (!$dim || $dim[0] < 1 || $dim[1] < 1) { throw new HttpError(422, 'photo : image illisible'); }
    return ['data' => 'data:' . $type . ';base64,' . base64_encode($octets), 'w' => (int) $dim[0], 'h' => (int) $dim[1]];
}

/**
 * Les octets d'une photo du visuel : une image data:, une illustration du module (img/…), la photo du webshop (R2,
 * comme /media/webshop), ou une adresse https publique (jamais une adresse du réseau interne ; pas de redirection).
 */
function socVisImage(string $src): array
{
    $src = trim($src);
    if (preg_match('#^data:image/(png|jpeg|webp|gif);base64,#', $src, $m)) {
        if (strlen($src) > SOC_VIS_IMAGE_MAX * 4 / 3 + 64) { throw new HttpError(422, 'photo trop lourde (15 Mo au plus)'); }
        $b = base64_decode(substr($src, strlen($m[0])), true);
        if ($b === false || $b === '') { throw new HttpError(422, 'photo : base64 illisible'); }
        return socVisImagePrete($b);
    }
    if (preg_match('#^img/[\w/.-]+\.(png|jpe?g|webp)$#', $src) && !str_contains($src, '..')) {
        $f = __DIR__ . '/../public/' . $src;
        if (!is_file($f)) { throw new HttpError(422, "illustration absente du module : $src"); }
        return socVisImagePrete((string) file_get_contents($f));
    }
    if (!preg_match('#^https://([^/?\#@:\s]+)(:\d+)?(/[^\s]*)?$#i', $src, $m)) { throw new HttpError(422, 'photo : une adresse https, ou une image data: (JPEG, PNG, WebP)'); }
    $hote = strtolower($m[1]);
    if (socMediaHoteAdmis($hote)) { return socVisImagePrete(socMediaWebshop($src)->octets); }
    return socVisImagePrete(socVisTelecharger($src, $hote));
}

/** Une adresse IP du réseau public (ni privée, ni réservée, ni locale). */
function socVisIpPublique(string $ip): bool
{
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
}

/**
 * Télécharge une photo https d'un hôte public : l'hôte est résolu ici, refusé s'il mène au réseau interne, et la
 * connexion est épinglée sur l'adresse vérifiée (CURLOPT_RESOLVE) ; aucune redirection n'est suivie.
 */
function socVisTelecharger(string $url, string $hote): string
{
    if (filter_var($hote, FILTER_VALIDATE_IP) !== false) {
        if (!socVisIpPublique($hote)) { throw new HttpError(422, 'photo : adresse du réseau interne refusée'); }
        $ip = $hote;
    } else {
        if ($hote === 'localhost' || !str_contains($hote, '.')) { throw new HttpError(422, 'photo : adresse du réseau interne refusée'); }
        $ips = @gethostbynamel($hote) ?: [];
        if (!$ips) { throw new HttpError(422, "photo : hôte inconnu ($hote)"); }
        foreach ($ips as $x) { if (!socVisIpPublique($x)) { throw new HttpError(422, 'photo : adresse du réseau interne refusée'); } }
        $ip = $ips[0];
    }
    $port = (int) (parse_url($url, PHP_URL_PORT) ?: 443);
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_RESOLVE => ["$hote:$port:$ip"], CURLOPT_HTTPHEADER => ['Accept: image/*'],
        CURLOPT_MAXFILESIZE => SOC_VIS_IMAGE_MAX]);
    $r = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($r === false || $code !== 200 || $r === '') { throw new HttpError(422, "photo illisible à cette adresse (HTTP $code)"); }
    if (strlen((string) $r) > SOC_VIS_IMAGE_MAX) { throw new HttpError(422, 'photo trop lourde (15 Mo au plus)'); }
    return (string) $r;
}

/* --- le rendu ------------------------------------------------------------------------------------------------------ */

/** Le SVG rendu en image (rsvg-convert, polices de la marque) : un JPEG qualité 90 comme le canevas, en PNG sans GD. */
function socVisRendre(string $svg): string
{
    $outil = trim((string) shell_exec('command -v rsvg-convert 2>/dev/null'));
    if ($outil === '') { throw new HttpError(503, 'rendu des visuels indisponible : rsvg-convert absent du serveur (paquet librsvg2-bin)'); }
    $tmp = sys_get_temp_dir() . '/social-visuel-' . bin2hex(random_bytes(6));
    @mkdir($tmp, 0700, true);
    $polices = realpath(socVisDossierPolices());
    // Le prix et l'offre sont en gras (700) dans une police Medium : comme le navigateur, fontconfig la grossit.
    file_put_contents("$tmp/fonts.conf", '<?xml version="1.0"?>' . "\n<fontconfig><dir>$polices</dir><cachedir>$tmp/cache</cachedir>"
        . '<match target="font"><test name="weight" compare="less_eq"><const>medium</const></test>'
        . '<test target="pattern" name="weight" compare="more_eq"><const>bold</const></test>'
        . '<edit name="embolden" mode="assign"><bool>true</bool></edit><edit name="weight" mode="assign"><const>bold</const></edit></match>'
        . "</fontconfig>\n");
    file_put_contents("$tmp/visuel.svg", $svg);
    $p = proc_open(['timeout', '60', $outil, '--format=png', '--output', "$tmp/visuel.png", "$tmp/visuel.svg"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp,
        ['FONTCONFIG_FILE' => "$tmp/fonts.conf", 'PATH' => '/usr/local/bin:/usr/bin:/bin', 'HOME' => $tmp]);
    $err = $p ? (string) stream_get_contents($pipes[2]) : 'proc_open';
    if ($p) { fclose($pipes[1]); fclose($pipes[2]); $code = proc_close($p); } else { $code = 1; }
    $png = is_file("$tmp/visuel.png") ? (string) file_get_contents("$tmp/visuel.png") : '';
    exec('rm -rf ' . escapeshellarg($tmp));
    if ($code !== 0 || $png === '') { throw new HttpError(502, 'rendu du visuel raté : ' . mb_substr(trim($err), 0, 300)); }
    if (function_exists('imagecreatefromstring') && ($gd = @imagecreatefromstring($png)) !== false) {
        ob_start(); imagejpeg($gd, null, 90); $jpg = (string) ob_get_clean();
        imagedestroy($gd);
        if ($jpg !== '') { return 'data:image/jpeg;base64,' . base64_encode($jpg); }
    }
    return 'data:image/png;base64,' . base64_encode($png);
}

/** Le logo de la marque pour une palette (logo.png sur fond clair, logo-white.png sur fond foncé). */
function socVisLogo(string $style): ?array
{
    $clair = (SOC_VIS_PALETTES[$style] ?? SOC_VIS_PALETTES['epure'])['clair'];
    $f = __DIR__ . '/../public/img/' . ($clair ? 'logo.png' : 'logo-white.png');
    return is_file($f) ? socVisImagePrete((string) file_get_contents($f)) : null;
}

/** Le visuel d'un modèle, de bout en bout : réglages → SVG → image (data:). `$photo` : l'image déjà lue (socVisImage) ou null. */
function socVisModele(array $reglages, ?array $photo): string
{
    return socVisRendre(socVisSvg($reglages, $photo, socVisLogo((string) $reglages['style'])));
}
