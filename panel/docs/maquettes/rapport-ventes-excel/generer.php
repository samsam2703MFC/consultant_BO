<?php
declare(strict_types=1);

/*
 * Maquette « Ventes et marge en Excel » (18/12/2026) : les classeurs d'exemple et leur rendu HTML (excel.html), pour la
 * planche. Les ventes sont celles du banc (rapports_sim.php, FICTIVES), lues jour par jour comme le code le fera
 * (`statistics/sales/product-category-groups?date_from=J&date_to=J`, un appel par jour). Le banc n'a pas de secteur :
 * la maquette en pose un par groupe, comme TF Buddy (Boulangerie & Pâtisserie, Traiteur, Epicerie ; les boissons sans
 * secteur, comme 56 lignes sur 124 à Gosselies le 15-16/12/2026).
 *   php panel/docs/maquettes/rapport-ventes-excel/generer.php
 */

require __DIR__ . '/../clients-panel/banc/rapports_sim.php';
require __DIR__ . '/../../../src/xlsx.php';

const MQ_DU = '2026-12-14';
const MQ_AU = '2026-12-17';
const MQ_SECTEURS = ['Pains' => 'Boulangerie & Pâtisserie', 'Viennoiseries' => 'Boulangerie & Pâtisserie', 'Pâtisseries' => 'Boulangerie & Pâtisserie',
    'Saint-Nicolas' => 'Boulangerie & Pâtisserie', 'Snacking' => 'Traiteur', 'Épicerie' => 'Epicerie'];
const MQ_SANS = 'Sans secteur';
const MQ_SANS_PERTES = ['2026-12-16'];   // un jour sans perte encodée, pour la maquette
const MQ_JOURS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];

/** Les lignes d'un jour, à plat : secteur, groupe, catégorie, produit, chiffres (CA HT = TTC ÷ (1 + TVA), règle 15 B). */
function mqJour(string $j): array
{
    $L = [];
    $encode = !in_array($j, MQ_SANS_PERTES, true);
    foreach (bancRptMargeLignes($j, $j) as $l) {
        $g = $l['group_name'];
        $tva = $g === 'Boissons froides' ? 0.21 : 0.06;
        $ht = round((float) $l['sales_value'] / (1 + $tva), 2);
        $connu = !$l['cost_unknown'];
        $q = (float) $l['sold_qty'];
        $cout = $connu ? round((float) $l['total_cost'], 2) : null;
        // Les pertes du jour (FICTIVES) : seulement si le magasin en a encodé ce jour-là ; sinon null (« pas encodé »).
        $jetes = $encode ? (bancRptN($l['product_name'] . $j, 0, 9) >= 6 ? (float) bancRptN($l['product_name'] . $j . 'p', 1, 4) : 0.0) : null;
        $coutJ = $jetes === null || $cout === null || $q <= 0 ? null : round($cout / $q * $jetes, 2);
        $L[] = ['date' => $j, 'secteur' => MQ_SECTEURS[$g] ?? MQ_SANS, 'groupe' => $g, 'cat' => $l['category_name'], 'nom' => $l['product_name'],
            'q' => $q, 'ht' => $ht, 'cout' => $cout, 'marge' => $connu ? round($ht - $cout, 2) : null, 'jetes' => $jetes, 'coutJ' => $coutJ];
    }
    return $L;
}

/** Trié par secteur (« Sans secteur » en dernier), catégorie, produit ; « jour par jour » : la date d'abord. */
function mqTri(array $L, bool $parJour): array
{
    $cle = static fn ($x) => [$parJour ? $x['date'] : '', $x['secteur'] === MQ_SANS ? 1 : 0, mb_strtolower($x['secteur']), mb_strtolower($x['cat']), mb_strtolower($x['nom'])];
    usort($L, static fn ($a, $b) => $cle($a) <=> $cle($b));
    return $L;
}

/** Une somme qui reste null tant qu'aucune valeur n'est connue (les pertes d'une période sans aucun encodage). */
function mqPlus(?float $a, ?float $b): ?float { return $a === null ? $b : ($b === null ? $a : $a + $b); }

/** La somme des lignes d'un même produit (le fichier cumulé d'aujourd'hui, avec le secteur en plus). */
function mqCumul(array $L): array
{
    $P = [];
    foreach ($L as $l) {
        $k = $l['secteur'] . '|' . $l['groupe'] . '|' . $l['cat'] . '|' . $l['nom'];
        $P[$k] ??= ['date' => '', 'secteur' => $l['secteur'], 'groupe' => $l['groupe'], 'cat' => $l['cat'], 'nom' => $l['nom'], 'q' => 0.0, 'ht' => 0.0, 'cout' => 0.0, 'marge' => 0.0,
            'jetes' => null, 'coutJ' => null];
        $P[$k]['q'] += $l['q']; $P[$k]['ht'] += $l['ht'];
        if ($l['cout'] === null || $P[$k]['cout'] === null) { $P[$k]['cout'] = null; $P[$k]['marge'] = null; }
        else { $P[$k]['cout'] += $l['cout']; $P[$k]['marge'] += $l['marge']; }
        $P[$k]['jetes'] = mqPlus($P[$k]['jetes'], $l['jetes']); $P[$k]['coutJ'] = mqPlus($P[$k]['coutJ'], $l['coutJ']);
    }
    return array_values($P);
}

function mqTotal(array $L): array
{
    $t = ['q' => 0.0, 'ht' => 0.0, 'htC' => 0.0, 'cout' => 0.0, 'marge' => 0.0, 'jetes' => null, 'coutJ' => null];
    foreach ($L as $l) {
        $t['q'] += $l['q']; $t['ht'] += $l['ht'];
        if ($l['cout'] !== null) { $t['htC'] += $l['ht']; $t['cout'] += $l['cout']; $t['marge'] += $l['marge']; }
        $t['jetes'] = mqPlus($t['jetes'], $l['jetes']); $t['coutJ'] = mqPlus($t['coutJ'], $l['coutJ']);
    }
    $t['pct'] = $t['htC'] > 0 ? $t['marge'] / $t['htC'] : null;
    $t['pctJ'] = $t['jetes'] === null || $t['q'] <= 0 ? null : $t['jetes'] / $t['q'];   // jetés ÷ vendus, comme TF Buddy (pct_waste_to_sold)
    return $t;
}

function mqDateLib(string $j): string { return substr($j, 8, 2) . '/' . substr($j, 5, 2) . '/' . substr($j, 0, 4); }
function mqJourLib(string $j): string { return MQ_JOURS[(int) (new DateTimeImmutable($j))->format('w')]; }

/** « Pertes encodées le 14, 15 et 17/12 ; rien d'encodé le 16/12. » */
function mqPertesPhrase(array $L): string
{
    $J = [];
    foreach ($L as $l) { $J[$l['date']] = ($J[$l['date']] ?? false) || $l['jetes'] !== null; }
    ksort($J);
    $oui = array_keys(array_filter($J)); $non = array_keys(array_filter($J, static fn ($x) => !$x));
    $liste = static fn (array $D) => count($D) === 1 ? substr($D[0], 8, 2) . '/' . substr($D[0], 5, 2) : implode(', ', array_map(static fn ($d) => (string) (int) substr($d, 8, 2), array_slice($D, 0, -1))) . ' et ' . (int) substr(end($D), 8, 2) . '/' . substr(end($D), 5, 2);
    if ($oui === []) { return 'Aucune perte encodée sur la période.'; }
    return 'Pertes encodées le ' . $liste($oui) . ($non !== [] ? ' ; rien d’encodé le ' . $liste($non) : '') . '.';
}

/**
 * Le classeur. $o : parJour, prix (avec prix et marge), filtres [secteurs, categories, produits] (listes vides = tout),
 * la note de la rangée 2 dit la période, les filtres et les jours où des pertes sont encodées.
 */
function mqClasseur(array $tout, array $o): array
{
    $f = $o['filtres'];
    $L = array_values(array_filter($tout, static fn ($l) => ($f['secteurs'] === [] || in_array($l['secteur'], $f['secteurs'], true))
        && ($f['categories'] === [] || in_array($l['cat'], $f['categories'], true)) && ($f['produits'] === [] || in_array($l['nom'], $f['produits'], true))));
    $pertes = mqPertesPhrase($L);
    $L = mqTri($o['parJour'] ? $L : mqCumul($L), $o['parJour']);
    $quoi = static fn (array $x, string $tous) => $x === [] ? $tous : implode(', ', $x);
    $note = 'Du ' . mqDateLib(MQ_DU) . ' au ' . mqDateLib(MQ_AU) . ' · Secteurs : ' . $quoi($f['secteurs'], 'tous') . ' · Catégories : ' . $quoi($f['categories'], 'toutes')
        . ' · Produits : ' . $quoi($f['produits'], 'tous') . '. ' . $pertes . ($o['prix'] ? ' Montants hors TVA.' : '');
    $E = ['Secteur', 'Groupe', 'Catégorie', 'Produit', 'Vendus', 'Jetés']; $F = ['txt', 'txt', 'txt', 'txt', 'int', 'int']; $W = [24, 18, 22, 30, 9, 9];
    if ($o['parJour']) { array_unshift($E, 'Date', 'Jour'); array_unshift($F, 'txt', 'txt'); array_unshift($W, 12, 10); }
    if ($o['prix']) { array_push($E, 'CA HT', 'Coût matière', 'Marge', 'Marge %', 'Coût des jetés', 'Coût connu'); array_push($F, 'eur', 'eur', 'eur', 'pct', 'eur', 'txt'); array_push($W, 12, 13, 12, 10, 13, 11); }
    $chiffres = static fn (array $l) => [round($l['ht'], 2), $l['cout'] === null ? null : round($l['cout'], 2), $l['marge'] === null ? null : round($l['marge'], 2),
        $l['marge'] === null || $l['ht'] <= 0 ? null : round($l['marge'] / $l['ht'], 4), $l['coutJ'] ? round($l['coutJ'], 2) : null, $l['cout'] === null ? 'non' : 'oui'];
    $lignes = array_map(static function ($l) use ($o, $chiffres) {
        $r = [$l['secteur'], $l['groupe'], $l['cat'], $l['nom'], $l['q'], $l['jetes'] ?: null];   // 0 ou pas encodé : la case reste vide
        if ($o['parJour']) { array_unshift($r, mqDateLib($l['date']), mqJourLib($l['date'])); }
        return $o['prix'] ? array_merge($r, $chiffres($l)) : $r;
    }, $L);
    $T = mqTotal($L);
    $tot = array_merge(array_fill(0, count($E) - ($o['prix'] ? 8 : 2), null), [$T['q'], $T['jetes']]);
    $tot[0] = 'Total';
    if ($o['prix']) { array_push($tot, round($T['ht'], 2), round($T['cout'], 2), round($T['marge'], 2), $T['pct'] === null ? null : round($T['pct'], 4), $T['coutJ'] === null ? null : round($T['coutJ'], 2), null); }
    $titre = 'Ventes et marge · L’Atelier By Gosselies' . ($o['parJour'] ? ' · jour par jour' : '');
    $feuilles = [['nom' => $o['parJour'] ? 'Jour par jour' : 'Ventes et marge', 'titre' => $titre, 'note' => $note, 'entetes' => $E, 'lignes' => $lignes,
        'formats' => $F, 'largeurs' => $W, 'total' => $tot]];
    if ($o['parJour']) {   // la seconde feuille : le total de chaque jour, ses pertes ou « pas encodé »
        $J = [];
        foreach ($L as $l) { $J[$l['date']][] = $l; }
        $E2 = ['Date', 'Jour', 'Vendus', 'Jetés', 'Jetés / vendus']; $F2 = ['txt', 'txt', 'int', 'int', 'pct']; $W2 = [12, 10, 10, 12, 14];
        if ($o['prix']) { array_push($E2, 'CA HT', 'Coût matière', 'Marge', 'Marge %', 'Coût des jetés'); array_push($F2, 'eur', 'eur', 'eur', 'pct', 'eur'); array_push($W2, 12, 13, 12, 10, 13); }
        $L2 = [];
        foreach ($J as $d => $X) {
            $t = mqTotal($X);
            $r = [mqDateLib($d), mqJourLib($d), $t['q'], $t['jetes'] ?? 'pas encodé', $t['pctJ'] === null ? null : round($t['pctJ'], 4)];
            $L2[] = $o['prix'] ? array_merge($r, [round($t['ht'], 2), round($t['cout'], 2), round($t['marge'], 2), $t['pct'] === null ? null : round($t['pct'], 4),
                $t['coutJ'] === null ? null : round($t['coutJ'], 2)]) : $r;
        }
        $t2 = ['Total', null, $T['q'], $T['jetes'], $T['pctJ'] === null ? null : round($T['pctJ'], 4)];
        if ($o['prix']) { array_push($t2, round($T['ht'], 2), round($T['cout'], 2), round($T['marge'], 2), $T['pct'] === null ? null : round($T['pct'], 4), $T['coutJ'] === null ? null : round($T['coutJ'], 2)); }
        $feuilles[] = ['nom' => 'Total par jour', 'titre' => $titre, 'note' => $note, 'entetes' => $E2, 'lignes' => $L2, 'formats' => $F2, 'largeurs' => $W2, 'total' => $t2];
    }
    return $feuilles;
}

/* ── Le rendu HTML d'une feuille, façon tableur (pour la planche) ───────────────────────────────────────────────── */
function mqH(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }
function mqVal($v, string $f): string
{
    if ($v === null) { return ''; }
    if (is_string($v)) { return mqH($v); }
    return match ($f) {
        'eur' => number_format((float) $v, 2, ',', "\u{202F}") . ' €',
        'pct' => number_format((float) $v * 100, 1, ',', '') . ' %',
        'int' => number_format((float) $v, 0, ',', "\u{202F}"),
        default => mqH((string) $v),
    };
}
function mqHtml(array $f, string $fichier, int $max, string $onglets): string
{
    $col = static fn (int $i) => chr(65 + $i);
    $nc = count($f['entetes']);
    $h = '<div class="xl"><div class="bar">' . mqH($fichier) . '</div><div class="t1">' . mqH($f['titre']) . '</div><div class="t2">' . mqH($f['note']) . '</div><div class="grid"><table>';
    $h .= '<tr><th class="no"></th>' . implode('', array_map(static fn ($i) => '<th>' . $col($i) . '</th>', range(0, $nc - 1))) . '</tr>';
    $h .= '<tr class="en"><td class="no">3</td>' . implode('', array_map(static fn ($e) => '<td>' . mqH($e) . ' ▾</td>', $f['entetes'])) . '</tr>';
    $L = $f['lignes'];
    $coupe = count($L) > $max;
    $vus = $coupe ? array_slice($L, 0, $max) : $L;
    $jourAvant = null;
    foreach ($vus as $i => $l) {
        $nouveau = $f['entetes'][0] === 'Date' && $jourAvant !== null && $l[0] !== $jourAvant;
        $jourAvant = $l[0];
        $h .= '<tr' . ($nouveau ? ' class="nj"' : '') . '><td class="no">' . ($i + 4) . '</td>' . implode('', array_map(static fn ($v, $k) => '<td class="' . (in_array($f['formats'][$k], ['eur', 'pct', 'int'], true) ? 'n' : '') . '">' . mqVal($v, $f['formats'][$k]) . '</td>', $l, array_keys($l))) . '</tr>';
    }
    if ($coupe) { $h .= '<tr class="saut"><td class="no">…</td><td colspan="' . $nc . '">… ' . (count($L) - $max) . ' lignes de plus …</td></tr>'; }
    $h .= '<tr class="tot"><td class="no">' . (count($L) + 4) . '</td>' . implode('', array_map(static fn ($v, $k) => '<td class="' . (in_array($f['formats'][$k], ['eur', 'pct', 'int'], true) ? 'n' : '') . '">' . mqVal($v, $f['formats'][$k]) . '</td>', $f['total'], array_keys($f['total']))) . '</tr>';
    return $h . '</table></div><div class="onglets">' . $onglets . '</div></div>';
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) !== __FILE__) { return; }   // inclus par generer-a4.php : les fonctions seules

$tout = [];
for ($d = new DateTimeImmutable(MQ_DU); $d <= new DateTimeImmutable(MQ_AU); $d = $d->modify('+1 day')) { array_push($tout, ...mqJour($d->format('Y-m-d'))); }

$rien = ['secteurs' => [], 'categories' => [], 'produits' => []];
$cas = [
    'A' => ['Ventes-et-marge-Gosselies-2026-12-14-2026-12-17.xlsx', ['parJour' => false, 'prix' => true, 'filtres' => $rien],
        'Aujourd’hui (le CSV), en Excel, avec le secteur : un produit par ligne, la somme de la période'],
    'B' => ['Ventes-et-marge-Gosselies-2026-12-14-2026-12-17-jour-par-jour.xlsx', ['parJour' => true, 'prix' => true, 'filtres' => $rien],
        '☑ Jour par jour · ☑ Prix et marge : chaque jour l’un sous l’autre, le détail des ventes'],
    'C' => ['Ventes-Gosselies-2026-12-14-2026-12-17-jour-par-jour.xlsx', ['parJour' => true, 'prix' => false,
        'filtres' => ['secteurs' => ['Boulangerie & Pâtisserie'], 'categories' => ['Pains de tradition', 'Pur beurre'], 'produits' => []]],
        '☑ Jour par jour · ☐ Prix et marge · filtré : un secteur, deux catégories'],
];
$blocs = '';
foreach ($cas as $k => [$nom, $o, $legende]) {
    $F = mqClasseur($tout, $o);
    file_put_contents(__DIR__ . '/' . $nom, xlsxClasseur($F));
    $ong = static fn (int $on) => implode('', array_map(static fn ($x, $i) => '<span class="' . ($i === $on ? 'on' : '') . '">' . mqH($x['nom']) . '</span>', $F, array_keys($F)));
    $blocs .= '<section><h2>' . $k . ' · ' . mqH($legende) . '</h2>' . mqHtml($F[0], $nom, $k === 'A' ? 16 : 22, $ong(0))
        . (isset($F[1]) ? '<div class="sous">' . mqHtml($F[1], $nom, 10, $ong(1)) . '</div>' : '') . '</section>';
    echo '✓ ', $nom, ' (', count($F[0]['lignes']), ' lignes)', PHP_EOL;
}

$css = <<<'CSS'
body { margin: 0; padding: 28px; background: #F7F3EC; font: 13px/1.35 "Segoe UI", Calibri, Arial, sans-serif; color: #222; width: 1480px; }
h1 { font: 600 20px Arial; margin: 0 0 4px; } p.s { margin: 0 0 18px; color: #666; }
h2 { font: 600 14px Arial; margin: 22px 0 8px; color: #8D1D2C; }
.xl { background: #fff; border: 1px solid #cfcfcf; border-radius: 6px; overflow: hidden; }
.bar { background: #1F6E43; color: #fff; padding: 6px 12px; font-size: 12px; }
.t1 { padding: 8px 12px 0; font-weight: 700; font-size: 14px; } .t2 { padding: 2px 12px 8px; color: #777; font-style: italic; font-size: 12px; }
.grid { border-top: 1px solid #ddd; }
table { border-collapse: collapse; width: 100%; font-size: 12px; }
th { background: #f2f2f2; color: #666; font-weight: 400; border: 1px solid #e0e0e0; padding: 2px 6px; }
td { border: 1px solid #ececec; padding: 3px 6px; white-space: nowrap; }
td.no, th.no { background: #f2f2f2; color: #888; text-align: center; width: 28px; }
td.n { text-align: right; font-variant-numeric: tabular-nums; }
tr.en td:not(.no) { background: #F5EFE4; font-weight: 700; border-bottom: 1px solid #8D1D2C; }
tr.tot td:not(.no) { font-weight: 700; border-top: 1px solid #222; }
tr.nj td { border-top: 1px solid #999; }
tr.saut td { color: #999; font-style: italic; text-align: center; }
.onglets { display: flex; gap: 2px; background: #f2f2f2; border-top: 1px solid #ddd; padding: 0 8px; font-size: 12px; }
.onglets span { padding: 4px 12px; color: #555; } .onglets span.on { background: #fff; color: #1F6E43; font-weight: 600; border-bottom: 2px solid #1F6E43; }
.sous { margin-top: 10px; width: 1000px; }
CSS;
file_put_contents(__DIR__ . '/excel.html', '<!doctype html><html lang="fr"><meta charset="utf-8"><title>Ventes et marge en Excel</title><style>' . $css . '</style><body>'
    . '<h1>Ventes et marge en Excel · les fichiers d’exemple</h1><p class="s">Banc, montants FICTIFS, Gosselies du 14 au 17/12/2026. Les vrais fichiers sont à côté de cette page (.xlsx).</p>'
    . $blocs . '</body></html>');
echo '✓ excel.html', PHP_EOL;
