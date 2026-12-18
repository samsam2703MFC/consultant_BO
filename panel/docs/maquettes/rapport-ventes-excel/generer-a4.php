<?php
declare(strict_types=1);

/*
 * Maquette « A4 en grand » (18/12/2026, Sam : « faire aussi un print A4 PDF aux couleurs de la marque, écrit en grand,
 * car c'est pour un atelier »). La feuille à poser à l'atelier : un jour par page (ou la période sur une page), le nom du
 * produit et sa quantité en très grand, aux couleurs de la marque (Ruby, Abricot, Beige, crème ; Vank pour le titre,
 * Gotham pour le reste). Les mêmes lignes que l'Excel (generer.php : le banc, FICTIF), les mêmes choix.
 *   php panel/docs/maquettes/rapport-ventes-excel/generer-a4.php   → a4-*.html ; puis capturer-a4.cjs → a4-*.pdf, a4-*.png
 */

require __DIR__ . '/generer.php';

const A4_PLACES = 10;
const A4_MOIS = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

function a4H(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }
function a4Q(float $q): string { return number_format($q, $q == floor($q) ? 0 : 1, ',', "\u{202F}"); }
function a4Eur(float $x): string { return number_format($x, 2, ',', "\u{202F}") . ' €'; }

/** Une page : la bande Ruby, le titre, les catégories (bande Abricot), une ligne par produit, le total. */
function a4Page(string $titre, string $sous, string $choix, array $L, bool $prix, int $n, int $N, ?array $tout = null): string
{
    $C = [];
    foreach ($L as $l) { $C[$l['secteur'] . ' › ' . $l['cat']][] = $l; }
    $corps = '';
    foreach ($C as $cat => $P) {
        [$sec, $c] = explode(' › ', $cat);
        $corps .= '<div class="cat"><span>' . a4H($c) . '</span><em>' . a4H($sec) . '</em></div>';
        foreach ($P as $l) {
            $corps .= '<div class="ligne"><span class="nom">' . a4H($l['nom']) . '</span>'
                . ($prix ? '<span class="ca">' . a4Eur($l['ht']) . '</span>' : '') . '<span class="q">' . a4Q($l['q']) . '</span></div>';
        }
    }
    $T = $tout === null ? null : mqTotal($tout);   // le total : sur la dernière page du jour (ou de la période) seulement
    return '<section class="page"><header><img src="../../../../shared/public/assets/img/newsletter/logo-white.png" alt="L’Atelier"><span>Gosselies</span></header>'
        . '<h1>' . a4H($titre) . '</h1><p class="sous">' . a4H($sous) . '</p><p class="choix">' . a4H($choix) . '</p>'
        . '<div class="tete"><span>Produit</span>' . ($prix ? '<span class="ca">CA HT</span>' : '') . '<span class="q">Pièces</span></div>'
        . $corps
        . ($T === null ? '<p class="suite">la suite page ' . ($n + 1) . ' ›</p>'
            : '<div class="total"><span>Total</span>' . ($prix ? '<span class="ca">' . a4Eur($T['ht']) . '</span>' : '') . '<span class="q">' . a4Q($T['q']) . '</span></div>')
        . '<footer><span>Ventes de TF Buddy · imprimé le 18/12/2026</span><span>' . $n . ' / ' . $N . '</span></footer></section>';
}

/** Le document : jour par jour (une page par jour) ou la période (une page, ou la suite si elle est longue). */
function a4Document(array $tout, array $o): string
{
    $f = $o['filtres'];
    $L = array_values(array_filter($tout, static fn ($l) => ($f['secteurs'] === [] || in_array($l['secteur'], $f['secteurs'], true))
        && ($f['categories'] === [] || in_array($l['cat'], $f['categories'], true)) && ($f['produits'] === [] || in_array($l['nom'], $f['produits'], true))));
    $quoi = static fn (array $x, string $tous) => $x === [] ? $tous : implode(', ', $x);
    $choix = 'Secteurs : ' . $quoi($f['secteurs'], 'tous') . ' · Catégories : ' . $quoi($f['categories'], 'toutes') . ' · Produits : ' . $quoi($f['produits'], 'tous');
    $pages = [];
    if ($o['parJour']) {
        $J = [];
        foreach (mqTri($L, true) as $l) { $J[$l['date']][] = $l; }
        foreach ($J as $d => $X) {
            $dt = new DateTimeImmutable($d);
            $pages[] = [mqJourLib($d), (int) $dt->format('j') . ' ' . A4_MOIS[(int) $dt->format('n')] . ' ' . $dt->format('Y'), $X];
        }
    } else {
        $du = new DateTimeImmutable(MQ_DU); $au = new DateTimeImmutable(MQ_AU);
        $pages[] = ['La période', 'du ' . (int) $du->format('j') . ' au ' . (int) $au->format('j') . ' ' . A4_MOIS[(int) $au->format('n')] . ' ' . $au->format('Y'), mqTri(mqCumul($L), false)];
    }
    // Une page tient A4_PLACES lignes (un intertitre de catégorie compte pour une) ; au-delà, la suite, même titre.
    $feuilles = [];
    foreach ($pages as [$t, $s, $X]) {
        $morceaux = [[]]; $places = 0; $cat = null;
        foreach ($X as $l) {
            $cout = 1 + ($l['cat'] !== $cat ? 1 : 0);
            if ($places + $cout > A4_PLACES) { $morceaux[] = []; $places = 0; $cout = 2; }
            $morceaux[count($morceaux) - 1][] = $l; $places += $cout; $cat = $l['cat'];
        }
        foreach ($morceaux as $k => $M) { $feuilles[] = [$k === 0 ? $t : $t . ' (suite)', $s, $M, $k === count($morceaux) - 1 ? $X : null]; }
    }
    $N = count($feuilles);
    $html = '';
    foreach ($feuilles as $i => [$t, $s, $X, $tout]) { $html .= a4Page($t, $s, $choix, $X, $o['prix'], $i + 1, $N, $tout); }
    return '<!doctype html><html lang="fr"><meta charset="utf-8"><title>Ventes · A4 en grand</title><style>' . A4_CSS . '</style><body>' . $html . '</body></html>';
}

const A4_CSS = <<<'CSS'
@font-face { font-family: 'Vank'; src: url('../../../../shared/public/assets/ds/fonts/GC_Vank.ttf'); }
@font-face { font-family: 'GothamA4'; src: url('../../../../shared/public/assets/ds/fonts/Gotham_Light.otf'); font-weight: 300; }
@font-face { font-family: 'GothamA4'; src: url('../../../../shared/public/assets/ds/fonts/Gotham_Medium.otf'); font-weight: 500; }
@page { size: A4; margin: 0; }
* { box-sizing: border-box; }
body { margin: 0; font: 300 14pt/1.3 'GothamA4', Arial, sans-serif; color: #222222; background: #EAE4DC; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.page { width: 210mm; height: 297mm; overflow: hidden; padding: 0 14mm 16mm; background: #F5EFE4; break-after: page; position: relative; margin: 0 auto 8mm; }
header { display: flex; align-items: center; justify-content: space-between; background: #8D1D2C; margin: 0 -14mm; padding: 7mm 14mm; }
header img { height: 11mm; } header span { color: #F5EFE4; font: 500 13pt 'GothamA4'; letter-spacing: .14em; text-transform: uppercase; }
h1 { font: 400 54pt/1 'Vank', 'GothamA4', sans-serif; text-transform: uppercase; color: #8D1D2C; margin: 10mm 0 2mm; letter-spacing: .02em; }
.sous { font: 500 22pt/1.1 'GothamA4'; margin: 0; } .choix { font-size: 11pt; color: #78554B; margin: 3mm 0 6mm; }
.tete, .ligne, .total { display: grid; grid-template-columns: 1fr 34mm; align-items: baseline; gap: 4mm; }
.page:has(.ca) .tete, .page:has(.ca) .ligne, .page:has(.ca) .total { grid-template-columns: 1fr 38mm 30mm; }
.tete { font: 500 10pt 'GothamA4'; letter-spacing: .12em; text-transform: uppercase; color: #78554B; border-bottom: 1.5pt solid #8D1D2C; padding-bottom: 2mm; }
.tete .q, .tete .ca, .ligne .q, .ligne .ca, .total .q, .total .ca { text-align: right; }
.cat { display: flex; align-items: baseline; justify-content: space-between; background: #F2C9A0; border-radius: 2mm; padding: 2.5mm 4mm; margin: 5mm 0 1mm; }
.cat span { font: 500 15pt 'GothamA4'; text-transform: uppercase; letter-spacing: .08em; } .cat em { font-style: normal; font-size: 10pt; color: #78554B; }
.ligne { border-bottom: 0.75pt solid #EAE4DC; padding: 2.2mm 1mm; }
.ligne .nom { font: 300 21pt/1.15 'GothamA4'; } .ligne .q { font: 500 30pt/1 'GothamA4'; color: #8D1D2C; } .ligne .ca { font-size: 14pt; color: #78554B; }
.total { margin-top: 5mm; padding: 3mm 1mm 0; border-top: 1.5pt solid #222; font: 500 20pt 'GothamA4'; text-transform: uppercase; }
.total .q { font-size: 32pt; color: #8D1D2C; } .total .ca { font-size: 16pt; }
.suite { text-align: right; color: #78554B; font-size: 12pt; margin-top: 4mm; }
footer { position: absolute; left: 14mm; right: 14mm; bottom: 7mm; display: flex; justify-content: space-between; font-size: 9pt; color: #78554B; }
@media print { body { background: none; } .page { margin: 0; } }
CSS;

$tout = [];
for ($d = new DateTimeImmutable(MQ_DU); $d <= new DateTimeImmutable(MQ_AU); $d = $d->modify('+1 day')) { array_push($tout, ...mqJour($d->format('Y-m-d'))); }
$cas = [
    'a4-atelier-jour-par-jour' => ['parJour' => true, 'prix' => false,
        'filtres' => ['secteurs' => ['Boulangerie & Pâtisserie'], 'categories' => ['Pains de tradition', 'Pur beurre'], 'produits' => []]],
    'a4-periode-avec-prix' => ['parJour' => false, 'prix' => true,
        'filtres' => ['secteurs' => ['Boulangerie & Pâtisserie'], 'categories' => ['Pains de tradition', 'Pur beurre', 'Garnies'], 'produits' => []]],
];
foreach ($cas as $nom => $o) { file_put_contents(__DIR__ . '/' . $nom . '.html', a4Document($tout, $o)); echo '✓ ', $nom, '.html', PHP_EOL; }
