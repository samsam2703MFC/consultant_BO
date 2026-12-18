<?php
declare(strict_types=1);

/*
 * Maquette « A4 en grand » (18/12/2026, Sam : « faire aussi un print A4 PDF aux couleurs de la marque, écrit en grand,
 * car c'est pour un atelier », puis « pas exagérer : fond blanc, logo, et font 20 % plus grand qu'un rapport »). La feuille à poser à l'atelier : un jour par page (ou la période sur une page), le nom du
 * produit, les pièces vendues et jetées (si le magasin a encodé ses pertes ce jour-là) au gabarit des documents de gestion (fond blanc, logo, filet Ruby), le texte 20 % plus grand. Les mêmes lignes que l'Excel (generer.php : le banc, FICTIF), les mêmes choix.
 *   php panel/docs/maquettes/rapport-ventes-excel/generer-a4.php   → a4-*.html ; puis capturer-a4.cjs → a4-*.pdf, a4-*.png
 */

require __DIR__ . '/generer.php';

const A4_PLACES = 24;
const A4_MOIS = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

function a4H(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }
function a4Q(float $q): string { return number_format($q, $q == floor($q) ? 0 : 1, ',', "\u{202F}"); }
function a4Eur(float $x): string { return number_format($x, 2, ',', "\u{202F}") . ' €'; }

/** Une page : l'en-tête (logo, filet Ruby), le titre, les catégories en intertitre, une ligne par produit, le total. */
function a4Page(string $titre, string $sous, string $choix, array $L, bool $prix, int $n, int $N, ?array $tout = null, string $pertes = ''): string
{
    $J = static fn ($j, bool $encode) => !$encode ? '—' : ($j ? a4Q($j) : '');   // jetés : vide pour 0, « — » si rien d'encodé
    $C = [];
    foreach ($L as $l) { $C[$l['secteur'] . ' › ' . $l['cat']][] = $l; }
    $corps = '';
    foreach ($C as $cat => $P) {
        [$sec, $c] = explode(' › ', $cat);
        $corps .= '<div class="cat"><span>' . a4H($c) . '</span><em>' . a4H($sec) . '</em></div>';
        foreach ($P as $l) {
            $corps .= '<div class="ligne"><span class="nom">' . a4H($l['nom']) . '</span>'
                . ($prix ? '<span class="ca">' . a4Eur($l['ht']) . '</span>' : '') . '<span class="q">' . a4Q($l['q']) . '</span><span class="j">' . $J($l['jetes'], $l['jetes'] !== null) . '</span></div>';
        }
    }
    $T = $tout === null ? null : mqTotal($tout);   // le total : sur la dernière page du jour (ou de la période) seulement
    return '<section class="page' . ($prix ? ' prix' : '') . '"><header><img src="../../../../shared/public/assets/img/logo.png" alt="L’Atelier"><span class="hd-r"><b>Ventes</b>L’Atelier By Gosselies</span></header>'
        . '<h1>' . a4H($titre) . ' <span>' . a4H($sous) . '</span></h1><p class="choix">' . a4H($choix) . '</p>' . ($pertes !== '' ? '<p class="pertes">' . a4H($pertes) . '</p>' : '')
        . '<div class="tete"><span>Produit</span>' . ($prix ? '<span class="ca">CA HT</span>' : '') . '<span class="q">Vendus</span><span class="j">Jetés</span></div>'
        . $corps
        . ($T === null ? '<p class="suite">la suite page ' . ($n + 1) . ' ›</p>'
            : '<div class="total"><span>Total</span>' . ($prix ? '<span class="ca">' . a4Eur($T['ht']) . '</span>' : '') . '<span class="q">' . a4Q($T['q']) . '</span><span class="j">' . ($T['jetes'] === null ? '—' : a4Q($T['jetes'])) . '</span></div>')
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
            $encode = array_filter($X, static fn ($l) => $l['jetes'] !== null) !== [];
            $pages[] = [ucfirst(mqJourLib($d)), (int) $dt->format('j') . ' ' . A4_MOIS[(int) $dt->format('n')] . ' ' . $dt->format('Y'), $X,
                $encode ? '' : 'Pas de perte encodée ce jour : « — » dans la colonne Jetés.'];
        }
    } else {
        $du = new DateTimeImmutable(MQ_DU); $au = new DateTimeImmutable(MQ_AU);
        $pages[] = ['La période', 'du ' . (int) $du->format('j') . ' au ' . (int) $au->format('j') . ' ' . A4_MOIS[(int) $au->format('n')] . ' ' . $au->format('Y'), mqTri(mqCumul($L), false), mqPertesPhrase($L)];
    }
    // Une page tient A4_PLACES lignes (un intertitre de catégorie compte pour une) ; au-delà, la suite, même titre.
    $feuilles = [];
    foreach ($pages as [$t, $s, $X, $p]) {
        $morceaux = [[]]; $places = 0; $cat = null;
        foreach ($X as $l) {
            $cout = 1 + ($l['cat'] !== $cat ? 1 : 0);
            if ($places + $cout > A4_PLACES) { $morceaux[] = []; $places = 0; $cout = 2; }
            $morceaux[count($morceaux) - 1][] = $l; $places += $cout; $cat = $l['cat'];
        }
        foreach ($morceaux as $k => $M) { $feuilles[] = [$k === 0 ? $t : $t . ' (suite)', $s, $M, $k === count($morceaux) - 1 ? $X : null, $p]; }
    }
    $N = count($feuilles);
    $html = '';
    foreach ($feuilles as $i => [$t, $s, $X, $tout, $p]) { $html .= a4Page($t, $s, $choix, $X, $o['prix'], $i + 1, $N, $tout, $p); }
    return '<!doctype html><html lang="fr"><meta charset="utf-8"><title>Ventes · A4 en grand</title><style>' . A4_CSS . '</style><body>' . $html . '</body></html>';
}

const A4_CSS = <<<'CSS'
/* Le gabarit des documents de gestion (DESIGN_SYSTEM §13.4, doc_magasin.php) avec un texte 20 % plus grand :
   fond blanc, logo, filet Ruby sous l'en-tête, Gotham Light et Medium, le Ruby pour le total seulement. */
@font-face { font-family: 'GothamA4'; src: url('../../../../shared/public/assets/ds/fonts/Gotham_Light.otf'); font-weight: 200; }
@font-face { font-family: 'GothamA4'; src: url('../../../../shared/public/assets/ds/fonts/Gotham_Medium.otf'); font-weight: 500; }
@page { size: A4; margin: 0; }
* { box-sizing: border-box; }
body { margin: 0; font: 200 13.2px/1.5 'GothamA4', Helvetica, Arial, sans-serif; color: #1c1a17; background: #eee; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.page { width: 210mm; height: 297mm; overflow: hidden; padding: 16mm 16mm 18mm; background: #fff; break-after: page; position: relative; margin: 0 auto 8mm; }
header { display: flex; align-items: flex-end; justify-content: space-between; border-bottom: 2px solid #8D1D2C; padding-bottom: 14px; margin-bottom: 24px; }
header img { height: 11mm; }
.hd-r { text-align: right; font-size: 12px; line-height: 1.5; color: #7a736a; } .hd-r b { display: block; font-size: 18px; letter-spacing: .06em; text-transform: uppercase; color: #1c1a17; font-weight: 500; }
h1 { font: 500 18px/1.3 'GothamA4'; margin: 0 0 4px; } h1 span { font-weight: 200; color: #7a736a; }
.choix { font-size: 11.4px; color: #7a736a; margin: 0 0 16px; } .choix:has(+ .pertes) { margin-bottom: 4px; }
.pertes { font-size: 11.4px; color: #7a736a; margin: 0 0 16px; }
.tete, .ligne, .total { display: grid; grid-template-columns: 1fr 26mm 22mm; align-items: baseline; gap: 4mm; }
.prix .tete, .prix .ligne, .prix .total { grid-template-columns: 1fr 32mm 24mm 20mm; }
.tete { font-size: 10.2px; letter-spacing: .06em; text-transform: uppercase; color: #7a736a; border-bottom: 1px solid #e6e0d8; padding: 0 2px 7px; }
.tete .j, .ligne .j, .total .j, .tete .q, .tete .ca, .ligne .q, .ligne .ca, .total .q, .total .ca { text-align: right; }
.cat { display: flex; align-items: baseline; justify-content: space-between; padding: 14px 2px 5px; border-bottom: 1px solid #e6e0d8; }
.cat span { font-size: 10.2px; letter-spacing: .07em; text-transform: uppercase; color: #7a736a; font-weight: 500; } .cat em { font-style: normal; font-size: 10.2px; color: #b8b2a8; }
.ligne { border-bottom: 1px solid #f0ebe4; padding: 6px 2px; }
.ligne .nom { font-size: 13.2px; } .ligne .q { font-size: 13.2px; font-weight: 500; } .ligne .ca { font-size: 13.2px; color: #7a736a; } .ligne .j { font-size: 13.2px; }
.total { margin-top: -1px; padding: 10px 2px 0; border-top: 1px solid #e6e0d8; font-size: 15.6px; font-weight: 500; }
.total .q { color: #8D1D2C; } .total .ca { color: #1c1a17; }
.suite { text-align: right; color: #7a736a; font-size: 11.4px; margin-top: 10px; }
footer { position: absolute; left: 16mm; right: 16mm; bottom: 9mm; display: flex; justify-content: space-between; font-size: 10.2px; color: #7a736a; border-top: 1px solid #e6e0d8; padding-top: 2.4mm; }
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
