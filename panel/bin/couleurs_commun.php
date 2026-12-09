<?php
declare(strict_types=1);

/**
 * Le commun des deux garde-fous des couleurs en dur du dashboard magasin (décision 24 de l'audit complet, 05/12/2026,
 * et 24b, 09/12/2026) : panel/bin/tests_couleurs_dashboard.php (dashboard.css, page par page) et
 * panel/bin/tests_couleurs_feuilles.php (les autres feuilles, feuille par feuille). Sans base, sans réseau.
 *   - la lecture d'une feuille (la règle, ses déclarations, leur ligne : css.cjs de la décision 24, porté ici) ;
 *   - les couleurs d'une valeur (hex, rgb/rgba, hsl, nommées ; ni url(…), ni nom de variable, ni chaîne) ;
 *   - les jetons de global.css, les couleurs dérivées du §3 ;
 *   - ccdDeTrop() : la règle commune, pourquoi une couleur écrite en dur est de trop (ou null si elle est permise
 *     par la règle : le blanc, une autre opacité d'un jeton en rgba()). Les PERMISES restent à chaque garde-fou.
 */

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; } else { $ko++; echo "  KO  $nom" . ($detail !== '' ? "\n      $detail" : '') . "\n"; }
}

/** Les jetons de global.css proposés au relevé (§3), dans l'ordre de relever.cjs, plus ceux de la décision 24. */
const CCD_JETONS = ['--ink', '--muted-2', '--muted', '--faint', '--paper', '--table-head', '--total-line', '--chip', '--prize-soft', '--stop-soft',
    '--line', '--row-line', '--accent', '--danger', '--green', '--prize', '--prize-ink', '--stop',
    '--mc-fb', '--mc-ig', '--mc-meta', '--mc-gg', '--mc-nl', '--chart-real', '--chart-prev', '--chart-goal', '--chart-goal-soft', '--color-popup',
    '--lev-trafic', '--lev-recurrence', '--lev-xp', '--lev-food-cost', '--lev-labour-cost', '--lev-overhead-cost',
    '--accent-hover', '--accent-soft', '--accent-soft-2', '--green-soft', '--pill-line', '--veil', '--canal-web', '--canal-pro'];
/** Les couleurs dérivées du design system (§3) : elles ont leur jeton de teinte, écrites en dur elles sont de trop. */
const CCD_DERIVEES = [[141, 29, 44, 0.05], [141, 29, 44, 0.08], [63, 122, 82, 0.12], [179, 38, 30, 0.07], [34, 34, 34, 0.14], [24, 18, 20, 0.42], [111, 22, 34, 1.0]];

/* ---- La lecture d'une feuille (css.cjs) ------------------------------------------------------------------------- */
/** Les règles : [{sel, media, ligne, section, decls: [{prop, val, ligne}]}] ; les commentaires deviennent des blancs. */
function ccdRegles(string $css): array
{
    $coms = []; $nu = ''; $n = strlen($css);
    for ($i = 0; $i < $n;) {
        if (substr($css, $i, 2) === '/*') {
            $f = strpos($css, '*/', $i + 2); $fin = $f === false ? $n : $f + 2; $t = substr($css, $i, $fin - $i);
            $coms[] = ['pos' => $i, 'texte' => trim(substr($t, 2, -2)), 'enTete' => $i === 0 || $css[$i - 1] === "\n"];
            $nu .= (string) preg_replace('/[^\n]/', ' ', $t); $i = $fin;
        } elseif ($css[$i] === '"' || $css[$i] === "'") {
            $j = $i + 1; while ($j < $n && $css[$j] !== $css[$i]) { if ($css[$j] === '\\') { $j++; } $j++; }
            $nu .= substr($css, $i, $j + 1 - $i); $i = $j + 1;
        } else { $nu .= $css[$i++]; }
    }
    $lignes = ccdIndexLignes($nu);
    $section = static function (int $pos) use ($coms): ?string { $s = null; foreach ($coms as $c) { if ($c['pos'] > $pos) { break; } if ($c['enTete']) { $s = $c['texte']; } } return $s; };
    $out = []; $pile = []; $debut = 0; $par = 0; $m = strlen($nu);
    for ($i = 0; $i < $m; $i++) {
        $ch = $nu[$i];
        if ($ch === '(') { $par++; } elseif ($ch === ')') { $par--; }
        elseif ($ch === '{' && $par === 0) {
            $brut = substr($nu, $debut, $i - $debut);
            $pile[] = ['tete' => (string) preg_replace('/\s+/', ' ', trim($brut)), 'pos' => $debut + (strlen($brut) - strlen(ltrim($brut))), 'corps' => $i + 1];
            $debut = $i + 1;
        } elseif ($ch === '}' && $par === 0) {
            $b = array_pop($pile); if ($b === null) { $debut = $i + 1; continue; }
            $dedans = substr($nu, $b['corps'], $i - $b['corps']);
            if (!preg_match('/^@(media|supports|keyframes|-webkit-keyframes|container|layer)/', $b['tete']) && !str_contains($dedans, '{')) {
                $out[] = ['sel' => $b['tete'], 'ligne' => ccdLigne($lignes, $b['pos']), 'section' => $section($b['pos']), 'decls' => ccdDeclarations($nu, $b['corps'], $i, $lignes)];
            }
            $debut = $i + 1;
        } elseif ($ch === ';' && $par === 0 && !$pile) { $debut = $i + 1; }
    }
    return $out;
}
function ccdDeclarations(string $nu, int $a, int $z, array $lignes): array
{
    $L = []; $d = $a; $par = 0;
    $pousser = static function (int $fin) use (&$d, &$L, $nu, $lignes): void {
        $brut = substr($nu, $d, $fin - $d); $k = strpos($brut, ':'); if ($k === false || trim($brut) === '') { return; }
        $prop = trim(substr($brut, 0, $k));
        $L[] = ['prop' => str_starts_with($prop, '--') ? $prop : strtolower($prop), 'val' => trim(substr($brut, $k + 1)), 'ligne' => ccdLigne($lignes, $d + (strlen($brut) - strlen(ltrim($brut))))];
    };
    for ($i = $a; $i < $z; $i++) {
        $ch = $nu[$i];
        if ($ch === '(') { $par++; } elseif ($ch === ')') { $par--; }
        elseif ($ch === '"' || $ch === "'") { $j = $i + 1; while ($j < $z && $nu[$j] !== $ch) { if ($nu[$j] === '\\') { $j++; } $j++; } $i = $j; }
        elseif ($ch === ';' && $par === 0) { $pousser($i); $d = $i + 1; }
    }
    $pousser($z);
    return $L;
}
function ccdIndexLignes(string $t): array { $idx = [0]; $o = 0; while (($p = strpos($t, "\n", $o)) !== false) { $idx[] = $p + 1; $o = $p + 1; } return $idx; }
function ccdLigne(array $idx, int $pos): int { $a = 0; $b = count($idx) - 1; while ($a < $b) { $m = ($a + $b + 1) >> 1; if ($idx[$m] <= $pos) { $a = $m; } else { $b = $m - 1; } } return $a + 1; }

/* ---- Les couleurs d'une valeur ---------------------------------------------------------------------------------- */
const CCD_NOMMEES = ['white' => [255, 255, 255], 'black' => [0, 0, 0], 'red' => [255, 0, 0], 'green' => [0, 128, 0], 'blue' => [0, 0, 255], 'gray' => [128, 128, 128], 'grey' => [128, 128, 128],
    'silver' => [192, 192, 192], 'orange' => [255, 165, 0], 'yellow' => [255, 255, 0], 'gold' => [255, 215, 0], 'purple' => [128, 0, 128], 'pink' => [255, 192, 203], 'brown' => [165, 42, 42],
    'navy' => [0, 0, 128], 'teal' => [0, 128, 128], 'maroon' => [128, 0, 0], 'olive' => [128, 128, 0], 'lime' => [0, 255, 0], 'aqua' => [0, 255, 255], 'cyan' => [0, 255, 255], 'fuchsia' => [255, 0, 255], 'magenta' => [255, 0, 255],
    'crimson' => [220, 20, 60], 'tomato' => [255, 99, 71], 'coral' => [255, 127, 80], 'salmon' => [250, 128, 114], 'khaki' => [240, 230, 140], 'beige' => [245, 245, 220], 'ivory' => [255, 255, 240], 'linen' => [250, 240, 230],
    'whitesmoke' => [245, 245, 245], 'gainsboro' => [220, 220, 220], 'lightgray' => [211, 211, 211], 'lightgrey' => [211, 211, 211], 'darkgray' => [169, 169, 169], 'darkgrey' => [169, 169, 169], 'dimgray' => [105, 105, 105], 'dimgrey' => [105, 105, 105],
    'firebrick' => [178, 34, 34], 'darkred' => [139, 0, 0], 'indianred' => [205, 92, 92], 'seagreen' => [46, 139, 87], 'forestgreen' => [34, 139, 34], 'darkgreen' => [0, 100, 0], 'steelblue' => [70, 130, 180], 'royalblue' => [65, 105, 225],
    'slategray' => [112, 128, 144], 'slategrey' => [112, 128, 144], 'tan' => [210, 180, 140], 'peru' => [205, 133, 63], 'sienna' => [160, 82, 45], 'chocolate' => [210, 105, 30], 'goldenrod' => [218, 165, 32], 'darkorange' => [255, 140, 0], 'orangered' => [255, 69, 0]];

/** Les couleurs écrites en dur dans une valeur : [{texte, i, rgba}]. Les url(…), les noms de variable et les chaînes ne comptent pas. */
function ccdCouleurs(string $val): array
{
    $blanc = static fn (array $m): string => str_repeat(' ', strlen($m[0]));
    $masque = (string) preg_replace_callback('/url\([^)]*\)/i', $blanc, $val);
    $masque = (string) preg_replace_callback('/var\(\s*--[\w-]+/i', $blanc, $masque);
    $masque = (string) preg_replace_callback('/(["\'])(?:\\\\.|(?!\1).)*\1/', $blanc, $masque);
    $re = '/#[0-9a-fA-F]{3,8}(?![0-9a-zA-Z_-])|\b(?:rgba?|hsla?)\(\s*[^()]*\)|(?<![\w#.-])(?:' . implode('|', array_keys(CCD_NOMMEES)) . ')(?![\w-]|\s*\()/i';
    preg_match_all($re, $masque, $m, PREG_OFFSET_CAPTURE);
    $L = [];
    foreach ($m[0] as [$t, $i]) {
        $tl = strtolower($t);
        if ($t[0] === '#') { $rgba = ccdHex($t); }
        elseif (str_starts_with($tl, 'rgb')) { $rgba = ccdRgb($t); }
        elseif (str_starts_with($tl, 'hsl')) { $rgba = ccdHsl($t); }
        else { $rgba = array_merge(CCD_NOMMEES[$tl], [1.0]); }
        if ($rgba !== null) { $L[] = ['texte' => $t, 'i' => $i, 'rgba' => $rgba]; }
    }
    return $L;
}
function ccdHex(string $t): ?array
{
    $h = substr($t, 1); if (!in_array(strlen($h), [3, 4, 6, 8], true)) { return null; }
    $p = strlen($h) <= 4 ? array_map(static fn ($c) => $c . $c, str_split($h)) : str_split($h, 2);
    $n = array_map('hexdec', $p);
    return [$n[0], $n[1], $n[2], count($n) > 3 ? round($n[3] / 255 * 1000) / 1000 : 1.0];
}
function ccdNombres(string $t): array { preg_match_all('/-?\d*\.?\d+%?/', substr($t, strpos($t, '(') + 1, -1), $m); return $m[0]; }
function ccdRgb(string $t): ?array
{
    $n = ccdNombres($t); if (count($n) < 3) { return null; }
    $c = array_map(static fn ($x) => str_ends_with($x, '%') ? (int) round((float) $x * 2.55) : (int) round((float) $x), array_slice($n, 0, 3));
    $a = !isset($n[3]) ? 1.0 : (str_ends_with($n[3], '%') ? (float) $n[3] / 100 : (float) $n[3]);
    return [$c[0], $c[1], $c[2], $a];
}
function ccdHsl(string $t): ?array
{
    $n = ccdNombres($t); if (count($n) < 3) { return null; }
    $h = fmod(fmod((float) $n[0], 360) + 360, 360) / 360; $s = (float) $n[1] / 100; $l = (float) $n[2] / 100;
    $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s; $p = 2 * $l - $q;
    $f = static function (float $x) use ($p, $q): float { $x = fmod($x + 1, 1); return $x < 1 / 6 ? $p + ($q - $p) * 6 * $x : ($x < 1 / 2 ? $q : ($x < 2 / 3 ? $p + ($q - $p) * (2 / 3 - $x) * 6 : $p)); };
    $a = !isset($n[3]) ? 1.0 : (str_ends_with($n[3], '%') ? (float) $n[3] / 100 : (float) $n[3]);
    return [(int) round($f($h + 1 / 3) * 255), (int) round($f($h) * 255), (int) round($f($h - 1 / 3) * 255), $a];
}
function ccdMemes(array $x, array $y): bool { return $x[0] === $y[0] && $x[1] === $y[1] && $x[2] === $y[2] && abs($x[3] - $y[3]) < 0.0005; }
/** La clé d'une valeur dans PERMISES : #RRGGBB, ou rgba(r, g, b, a). */
function ccdCle(array $c): string
{
    return $c[3] >= 1 ? sprintf('#%02X%02X%02X', $c[0], $c[1], $c[2]) : sprintf('rgba(%d, %d, %d, %s)', $c[0], $c[1], $c[2], rtrim(rtrim(number_format($c[3], 3, '.', ''), '0'), '.'));
}

/* ---- Les jetons de global.css ----------------------------------------------------------------------------------- */
/** [brut: toutes les variables du :root, J: nom → rgba des jetons proposés]. */
function ccdJetons(string $globalCss): array
{
    $brut = [];
    foreach (ccdRegles($globalCss) as $r) { if ($r['sel'] === ':root') { foreach ($r['decls'] as $d) { if (str_starts_with($d['prop'], '--')) { $brut[$d['prop']] = $d['val']; } } } }
    $J = [];
    foreach (CCD_JETONS as $n) { $c = isset($brut[$n]) ? (ccdCouleurs($brut[$n])[0]['rgba'] ?? null) : null; if ($c !== null) { $J[$n] = $c; } }
    return [$brut, $J];
}

/* ---- La règle commune (relever.cjs, interdites) ----------------------------------------------------------------- */
/** Pourquoi la couleur $c, lue dans la valeur $val, est de trop ; null si la règle la permet (le blanc, et le blanc en
 *  transparence ; une autre opacité d'un jeton écrite avec les trois nombres du jeton). $derivees : les couleurs dérivées
 *  du §3 tenues pour de trop (elles ont leur jeton de teinte). Les PERMISES ne sont pas vues ici. */
function ccdDeTrop(string $val, array $c, array $brut, array $J, array $derivees): ?string
{
    [$R, $G, $B, $a] = $c['rgba'];
    $blanc = $R === 255 && $G === 255 && $B === 255;
    if (preg_match('/var\(\s*(--[\w-]+)\s*,\s*$/', substr($val, 0, $c['i']), $mm) && isset($brut[$mm[1]])) { return 'le repli de ' . $mm[1] . ', que global.css définit toujours : à retirer'; }
    if ($blanc && $a >= 1) { return null; }
    foreach ($J as $n => $j) { if (ccdMemes($j, $c['rgba'])) { return 'égale à ' . $n . ' : var(' . $n . ')'; } }
    foreach ($derivees as $dv) { if (ccdMemes($dv, $c['rgba'])) { return 'une couleur dérivée du design system : son jeton (§3)'; } }
    if ($a < 1) {
        if ($blanc) { return null; }
        foreach ($J as $j) { if ($j[3] >= 1 && $j[0] === $R && $j[1] === $G && $j[2] === $B) { return null; } }
        return $R === 0 && $G === 0 && $B === 0 ? 'du noir en transparence : l’encre --ink (28, 26, 23)' : 'la transparence d’une couleur qui n’est pas un jeton';
    }
    return 'une couleur sans jeton, ou presque un jeton';
}
/** Le texte d'une feuille sans ses commentaires. */
function ccdSansCommentaires(string $css): string { return (string) preg_replace('~/\*.*?\*/~s', '', $css); }
/** Les couleurs dérivées du §3 qui ont un jeton de teinte dans global.css (le survol d'un bouton destructeur,
 *  rgba(179, 38, 30, 0.07), n'en a pas : c'est une opacité de --danger, permise en rgba()). */
function ccdDeriveesAvecJeton(array $brut): array
{
    $L = [];
    foreach (CCD_DERIVEES as $dv) {
        foreach ($brut as $v) { $c = ccdCouleurs($v); if (count($c) === 1 && trim($v) === $c[0]['texte'] && ccdMemes($c[0]['rgba'], $dv)) { $L[] = $dv; break; } }
    }
    return $L;
}
