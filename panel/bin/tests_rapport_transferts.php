#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests des pages « Document de transfert » du rapport du mois refaites au gabarit (panel/src/rapport_transferts.php,
 * 04/12/2026) — sans base, sans réseau, données FICTIVES.
 *
 *   php panel/bin/tests_rapport_transferts.php
 *
 * La relecture du texte de TF Buddy (lignes, client sous sa ligne, résumé, TVA par taux, pied), le garde-fou (un centime
 * d'écart : rien n'est refait), une ligne par facture, date et taux, les sorties (« Facturée en »), le HTML au gabarit ;
 * puis, si poppler-utils est là, le PDF entier : des PDF fabriqués ici (une page de caisse, une page de transfert), le
 * rendu HTML → PDF en doublure : les pages d'avant gardées, la page de transfert remplacée, le pied et la numérotation
 * suivis, le PDF tel quel quand rien ne se relit.
 */

require __DIR__ . '/../src/rapport_transferts.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; } else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// Le texte d'une page de TF Buddy, comme pdftotext -layout le rend (magasin, factures et clients fictifs).
$entrees = <<<TXT
                   Document de transfert - entrees de facturation
                   Mois: 2026-11
                   Factures émises ce mois-ci pour des ventes des mois précédents.

                   Atelier by Exemple - Ville - Rue Fictive 1, 0000 Ville - BE0000.000.000

                   Résumé
                   Total HT : 196.78 | TVA : 11.82 | Total TTC : 208.60
                   Factures : 3 | Transactions : 3

                    Facture / Client                         Vente            Mois source     Mois cible     TVA    HT       TTC

                    260501                                   2026-10-07       2026-10         2026-11        6     21.70    23.00

                    260501                                   2026-10-07       2026-10         2026-11        6     70.75    75.00

                    260512                                   2026-10-01       2026-10         2026-11        6      2.36     2.50
                    Bureau Fictif Bêta

                    260512                                   2026-10-01       2026-10         2026-11        6      4.81     5.10
                    Bureau Fictif Bêta

                    260513                                   2026-10-01       2026-10         2026-11        6     97.16   103.00
                    Société Fictive Alpha


                    Taux de TVA                                                    Base HT          Montant TVA

                    6                                                               196.78               11.82

                   Note : ce document est informatif et ne modifie pas le document de caisse, les totaux de caisse ni les fichiers CSV.

                   Atelier by Exemple - Ville · Rue Fictive 1, 0000 Ville · TVA BE0000.000.000                  Page 5 / 5
Powered by TCPDF (www.tcpdf.org)
TXT;

echo "La relecture\n";
verifie('montants : « 212.44 », « -3.10 », « 1,234.56 »', rtrCentimes('212.44') === 21244 && rtrCentimes('-3.10') === -310 && rtrCentimes('1,234.56') === 123456 && rtrCentimes('abc') === null);
$T = rtrLire($entrees);
$s = $T['sections'][0] ?? [];
verifie('une section, entrées, novembre 2026', $T !== null && count($T['sections']) === 1 && ($s['sens'] ?? '') === 'entrees' && ($s['mois'] ?? '') === '2026-11', json_encode($T));
verifie('le résumé en centimes (HT, TVA, TTC ; 3 factures, 3 tickets)', ($s['ht'] ?? 0) === 19678 && ($s['tva'] ?? 0) === 1182 && ($s['ttc'] ?? 0) === 20860 && ($s['factures'] ?? 0) === 3 && ($s['tickets'] ?? 0) === 3);
verifie('cinq lignes, la TVA par taux', count($s['lignes'] ?? []) === 5 && ($s['taux'][0] ?? null) === ['taux' => 6.0, 'base' => 19678, 'tva' => 1182]);
verifie('le client sous sa ligne, pas sur la suivante', ($s['lignes'][0]['client'] ?? '?') === '' && ($s['lignes'][1]['client'] ?? '?') === ''
    && ($s['lignes'][2]['client'] ?? '') === 'Bureau Fictif Bêta' && ($s['lignes'][4]['client'] ?? '') === 'Société Fictive Alpha');
verifie('le pied de TF Buddy, la ligne du magasin', ($T['pied'] ?? '') === 'Atelier by Exemple - Ville · Rue Fictive 1, 0000 Ville · TVA BE0000.000.000'
    && str_contains((string) ($T['magasin'] ?? ''), 'BE0000.000.000'));
$G = rtrGrouper($s['lignes'] ?? []);
verifie('une ligne par facture, date et taux : 3 lignes, les montants additionnés', count($G) === 3 && $G[0]['ht'] === 9245 && $G[0]['ttc'] === 9800
    && $G[1]['ht'] === 717 && $G[1]['ttc'] === 760 && $G[1]['client'] === 'Bureau Fictif Bêta', json_encode($G));

echo "Le garde-fou\n";
verifie('un centime d’écart sur une ligne : rien n’est relu', rtrLire(str_replace('70.75    75.00', '70.76    75.00', $entrees)) === null);
verifie('TTC − HT ≠ TVA : rien', rtrLire(str_replace('TVA : 11.82', 'TVA : 11.83', $entrees)) === null);
verifie('la TVA par taux qui ne retombe pas : rien', rtrLire(str_replace('196.78               11.82', '196.78               11.80', $entrees)) === null);
verifie('sans résumé : rien', rtrLire(str_replace('Total HT : 196.78 | TVA : 11.82 | Total TTC : 208.60', '', $entrees)) === null);
verifie('sans titre de transfert : rien', rtrLire(str_replace('Document de transfert - entrees de facturation', 'Autre chose', $entrees)) === null);
$vide = "  Document de transfert - entrées de facturation\n  Mois: 2026-11\n  Total HT : 0.00 | TVA : 0.00 | Total TTC : 0.00\n  Factures : 0 | Transactions : 0\n";
verifie('aucune facture reportée : une section vide, relue', (rtrLire($vide)['sections'][0]['lignes'] ?? null) === []);

echo "Les sorties\n";
$sorties = "  Document de transfert - sorties de facturation\n  Mois: 2026-11\n  Total HT : 47.17 | TVA : 2.83 | Total TTC : 50.00\n  Factures : 1 | Transactions : 2\n"
    . "   Facture / Client                Vente          Mois source    Mois cible    TVA    HT      TTC\n"
    . "   260620                          2026-11-28     2026-11        2026-12       6     47.17   50.00\n   Cabinet Fictif Gamma\n"
    . "   Taux de TVA                                   Base HT       Montant TVA\n   6                                              47.17          2.83\n";
$T2 = rtrLire($entrees . "\n\f" . $sorties);
verifie('entrées puis sorties : deux sections', $T2 !== null && count($T2['sections']) === 2 && $T2['sections'][1]['sens'] === 'sorties'
    && $T2['sections'][1]['lignes'][0]['cible'] === '2026-12' && $T2['sections'][1]['lignes'][0]['client'] === 'Cabinet Fictif Gamma');

echo "Le format réel, dès 1 000 € (05/12/2026, audit complet, part 3, B4 et A3)\n";
// TF Buddy sépare les milliers par une espace : « Total HT : 5 824.73 ». Le texte de deux pages (entrées, puis sorties
// sur la page suivante), tel que pdftotext -layout le rend ; magasin, factures et clients fictifs.
verifie('montants à espace : « 5 824.73 », insécable, fine, « 1 234 567.00 »', rtrCentimes('5 824.73') === 582473 && rtrCentimes("5\u{00A0}824.73") === 582473
    && rtrCentimes("5\u{202F}824.73") === 582473 && rtrCentimes("5\u{2009}824.73") === 582473 && rtrCentimes('1 234 567.00') === 123456700 && rtrCentimes('-1 000.50') === -100050);
verifie('un groupe qui n’a pas trois chiffres n’est pas un montant', rtrCentimes('5 82.73') === null && rtrCentimes('58 24.73') === null && rtrCentimes('5  824.73') === null);
$reel = <<<TXT
                   Document de transfert - entrees de facturation
                   Mois: 2026-11
                   Factures émises ce mois-ci pour des ventes des mois précédents.

                   Atelier by Exemple - Ville - Rue Fictive 1, 0000 Ville - BE0000.000.000

                   Résumé
                   Total HT : 5 824.73 | TVA : 349.48 | Total TTC : 6 174.21
                   Factures : 3 | Transactions : 4

                    Facture / Client                         Vente            Mois source     Mois cible     TVA       HT          TTC

                    260601                                   2026-10-07       2026-10         2026-11        6     1 132.08     1 200.00
                    Société Fictive Alpha

                    260601                                   2026-10-07       2026-10         2026-11        6     2 358.49     2 500.00
                    Société Fictive Alpha

                    260602                                   2026-10-15       2026-10         2026-11        6     1 886.79     2 000.00
                    Bureau Fictif Bêta

                    260603                                   2026-10-20       2026-10         2026-11        6       447.37       474.21


                    Taux de TVA                                                    Base HT          Montant TVA

                    6                                                             5 824.73               349.48

                   Atelier by Exemple - Ville · Rue Fictive 1, 0000 Ville · TVA BE0000.000.000                  Page 5 / 6
\f                   Document de transfert - sorties de facturation
                   Mois: 2026-11

                   Résumé
                   Total HT : 2 037.74 | TVA : 272.26 | Total TTC : 2 310.00
                   Factures : 2 | Transactions : 2

                    Facture / Client                         Vente            Mois source     Mois cible     TVA       HT          TTC

                    260650                                   2026-11-28       2026-11         2026-12        6     1 037.74     1 100.00
                    Cabinet Fictif Gamma

                    260651                                   2026-11-29       2026-11         2026-12        21    1 000.00     1 210.00
                    Cabinet Fictif Gamma

                    Taux de TVA                                                    Base HT          Montant TVA

                    6                                                             1 037.74                62.26
                    21                                                            1 000.00               210.00

                   Note : ce document est informatif et ne modifie pas le document de caisse, les totaux de caisse ni les fichiers CSV.

                   Atelier by Exemple - Ville · Rue Fictive 1, 0000 Ville · TVA BE0000.000.000                  Page 6 / 6
Powered by TCPDF (www.tcpdf.org)
TXT;
$R = rtrLire($reel);
$e = $R['sections'][0] ?? []; $o = $R['sections'][1] ?? [];
verifie('deux sections sur deux pages, relues', $R !== null && count($R['sections']) === 2 && ($e['sens'] ?? '') === 'entrees' && ($o['sens'] ?? '') === 'sorties', json_encode($R));
verifie('entrées : 5 824,73 € HT, 349,48 € de TVA, 6 174,21 € TTC, quatre lignes', ($e['ht'] ?? 0) === 582473 && ($e['tva'] ?? 0) === 34948 && ($e['ttc'] ?? 0) === 617421 && count($e['lignes'] ?? []) === 4
    && ($e['lignes'][0]['ht'] ?? 0) === 113208 && ($e['lignes'][3]['ttc'] ?? 0) === 47421 && ($e['taux'][0] ?? null) === ['taux' => 6.0, 'base' => 582473, 'tva' => 34948]);
verifie('sorties : deux taux (6 et 21 %), 2 310,00 € TTC', ($o['ttc'] ?? 0) === 231000 && count($o['taux'] ?? []) === 2 && ($o['taux'][1] ?? null) === ['taux' => 21.0, 'base' => 100000, 'tva' => 21000]
    && ($o['lignes'][1]['taux'] ?? 0) === 21.0 && ($o['lignes'][1]['client'] ?? '') === 'Cabinet Fictif Gamma');
verifie('le pied de la dernière page, une ligne par facture', ($R['pied'] ?? '') === 'Atelier by Exemple - Ville · Rue Fictive 1, 0000 Ville · TVA BE0000.000.000' && count(rtrGrouper($e['lignes'] ?? [])) === 3);
verifie('le garde-fou tient au format réel : un centime d’écart, rien', rtrLire(str_replace('1 886.79     2 000.00', '1 886.80     2 000.00', $reel)) === null);
$hR = rtrHtml($R['sections'] ?? [], ['type' => 'Document de caisse', 'refs' => 'Novembre 2026']);
$hR = str_replace(["\u{00A0}", "\u{202F}"], ' ', $hR);
verifie('les montants au gabarit : « 6 174,21 », « 3 490,57 » (une ligne par facture)', str_contains($hR, '6 174,21') && str_contains($hR, '3 490,57'));

echo "La page au gabarit\n";
$h = rtrHtml($T2['sections'] ?? [], ['type' => 'Document de caisse', 'refs' => 'Novembre 2026 · édité le 04/12/2026']);
verifie('en-tête : Document de caisse, le mois et la date d’édition', str_contains($h, 'Document de caisse') && str_contains($h, 'Novembre 2026 · édité le 04/12/2026'));
verifie('les titres, la police du gabarit (Gotham, rien par-dessus)', str_contains($h, 'Factures reportées sur ce mois')
    && str_contains($h, 'Ventes du mois facturées sur un autre mois') && str_contains($h, "font:200 11px/1.5 'GothamDoc'") && !str_contains($h, 'font-family:Helvetica'));
verifie('trois lignes groupées en entrées (pas de Mois source ni de Mois cible)', substr_count(explode('class="saut"', $h)[0], '<td class="num">6') === 3
    && !str_contains($h, 'Mois source') && !str_contains($h, 'Mois cible'), (string) substr_count($h, '<td class="num">6'));
verifie('les montants au format belge', str_contains($h, '92,45') && str_contains($h, '208,60') && str_contains($h, 'Ventes à 6'));
verifie('les sorties : « Facturée en » Décembre 2026', str_contains($h, 'Facturée en') && str_contains($h, 'Décembre 2026'));
verifie('le client échappé', str_contains(rtrHtml([['sens' => 'entrees', 'mois' => '2026-11', 'ht' => 100, 'tva' => 6, 'ttc' => 106, 'factures' => 1, 'tickets' => 1,
    'lignes' => [['facture' => 'F1', 'client' => '<b>x</b>', 'vente' => '2026-10-01', 'source' => '2026-10', 'cible' => '2026-11', 'taux' => 6.0, 'ht' => 100, 'ttc' => 106]],
    'taux' => [['taux' => 6.0, 'base' => 100, 'tva' => 6]]]], []), '&lt;b&gt;x&lt;/b&gt;'));
$p = rtrPiedHtml('Atelier by Exemple', 5, 5);
verifie('le pied : le texte de TF Buddy, la page comptée depuis 5, « / 5 »', str_contains($p, 'Atelier by Exemple') && str_contains($p, '(4+parseInt') && str_contains($p, '" / 5"'));
// Décision 14 (05/12/2026) : le pied en Gotham Light, celui des autres documents composés (dmPiedHtml), plus en Helvetica.
verifie('14 : le pied en Gotham Light (GothamDoc, graisse 200), les polices déclarées, plus d’Helvetica en tête',
    str_contains($p, "td{font:200 8.5px/1.6 'GothamDoc',Helvetica,Arial,sans-serif") && str_contains($p, "@font-face{font-family:'GothamDoc'")
    && str_contains($p, 'Gotham_Light.otf') && !str_contains($p, '400 8.5px/1.6 Helvetica'));
$styleDe = static fn (string $h): string => preg_match('/td\{[^}]*\}/', $h, $m) ? $m[0] : '';
verifie('14 : la même cellule que le pied des autres documents (dmPiedHtml)', $styleDe($p) !== '' && $styleDe($p) === $styleDe(dmPiedHtml('x', 'fr')), $styleDe($p));

// --- Le PDF entier : des PDF fabriqués ici (Helvetica, texte posé ligne à ligne). -----------------------------------
/** Un PDF minimal : $pages = liste de pages, chacune une liste de [x, y depuis le haut, texte]. */
function pdfMini(array $pages): string
{
    $o = []; $kids = [];
    $o[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $o[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $n = 4;
    foreach ($pages as $lignes) {
        $flux = '';
        foreach ($lignes as [$x, $y, $t]) {
            $t = (string) mb_convert_encoding($t, 'Windows-1252', 'UTF-8');
            $flux .= 'BT /F1 9 Tf ' . $x . ' ' . (842 - $y) . ' Td (' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $t) . ") Tj ET\n";
        }
        $o[$n] = '<< /Length ' . strlen($flux) . " >>\nstream\n" . $flux . "endstream";
        $o[$n + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . $n . ' 0 R >>';
        $kids[] = ($n + 1) . ' 0 R'; $n += 2;
    }
    $o[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    ksort($o);
    $pdf = "%PDF-1.4\n"; $pos = [];
    foreach ($o as $i => $c) { $pos[$i] = strlen($pdf); $pdf .= $i . " 0 obj\n" . $c . "\nendobj\n"; }
    $x = strlen($pdf);
    $pdf .= "xref\n0 " . (count($o) + 1) . "\n0000000000 65535 f \n";
    foreach ($o as $i => $c) { $pdf .= sprintf("%010d 00000 n \n", $pos[$i]); }
    return $pdf . 'trailer << /Size ' . (count($o) + 1) . " /Root 1 0 R >>\nstartxref\n" . $x . "\n%%EOF\n";
}
$caisse = [[420, 50, 'DOCUMENT DE CAISSE'], [400, 64, 'Novembre 2026 · édité le 04/12/2026'], [50, 120, 'Ventes du mois'], [50, 800, 'Atelier by Exemple - Ville · Rue Fictive 1, 0000 Ville'], [500, 800, 'Page 1 / 2']];
$ligne = static fn (int $y, string $f, string $d, string $ht, string $ttc): array => [[55, $y, $f], [200, $y, $d], [270, $y, '2026-10'], [330, $y, '2026-11'], [390, $y, '6'], [440, $y, $ht], [500, $y, $ttc]];
$transfert = array_merge([[50, 50, 'Document de transfert - entrees de facturation'], [50, 64, 'Mois: 2026-11'],
    [50, 110, 'Total HT : 196.78 | TVA : 11.82 | Total TTC : 208.60'], [50, 124, 'Factures : 3 | Transactions : 3'],
    [55, 150, 'Facture / Client'], [200, 150, 'Vente'], [270, 150, 'Mois source'], [330, 150, 'Mois cible'], [390, 150, 'TVA'], [440, 150, 'HT'], [500, 150, 'TTC']],
    $ligne(170, '260501', '2026-10-07', '92.45', '98.00'), $ligne(190, '260512', '2026-10-01', '7.17', '7.60'), [[55, 201, 'Bureau Fictif Bêta']],
    $ligne(220, '260513', '2026-10-01', '97.16', '103.00'), [[55, 231, 'Société Fictive Alpha']],
    [[55, 270, 'Taux de TVA'], [300, 270, 'Base HT'], [450, 270, 'Montant TVA'], [55, 290, '6'], [300, 290, '196.78'], [450, 290, '11.82'],
     [50, 330, 'Note : ce document est informatif et ne modifie pas le document de caisse, les totaux de caisse ni les fichiers CSV.'],
     [50, 800, 'Atelier by Exemple - Ville · Rue Fictive 1, 0000 Ville'], [500, 800, 'Page 2 / 2']]);
$vu = [];
$rendu = static function (string $html, array $meta) use (&$vu): string {
    $vu[] = [$html, $meta];
    return pdfMini([[[50, 50, 'REFAIT-BANC'], [50, 70, str_contains($html, 'Factures reportées sur ce mois') ? 'GABARIT' : '?']]]);
};

if (rtrOutil('pdfunite', ['-v']) === null && rtrOutil('pdfinfo', ['-v']) === null) {
    echo "Le PDF entier : poppler-utils absent, sauté\n";
} else {
    echo "Le PDF entier\n";
    $restes = glob(sys_get_temp_dir() . '/rtr-*');
    $avant = pdfMini([$caisse, $transfert]);
    $texte = static function (string $pdf, int $p): string {
        $f = tempnam(sys_get_temp_dir(), 'rtrt'); file_put_contents($f, $pdf);
        $t = (string) rtrOutil('pdftotext', ['-layout', '-f', $p, '-l', $p, $f, '-']); unlink($f);
        return $t;
    };
    verifie('le PDF fabriqué se relit (page 2)', rtrLire($texte($avant, 2)) !== null, $texte($avant, 2));
    $apres = rtrRefaire($avant, $rendu);
    $f = tempnam(sys_get_temp_dir(), 'rtrt'); file_put_contents($f, (string) $apres); $nb = rtrPages($f); unlink($f);
    verifie('refait : deux pages', $apres !== null && $nb === 2, var_export($nb, true));
    verifie('la page de caisse gardée telle quelle', $apres !== null && str_contains($texte($apres, 1), 'DOCUMENT DE CAISSE'));
    verifie('la page de transfert remplacée par la page au gabarit', $apres !== null && str_contains($texte($apres, 2), 'REFAIT-BANC') && str_contains($texte($apres, 2), 'GABARIT')
        && !str_contains($texte($apres, 2), 'Document de transfert'));
    $m = $vu[0][1]['piedHtml'] ?? '';
    verifie('le pied de TF Buddy, la page 2 / 2', str_contains($m, 'Atelier by Exemple - Ville · Rue Fictive 1, 0000 Ville') && str_contains($m, '(1+parseInt') && str_contains($m, '" / 2"'), $m);
    verifie('l’en-tête repris de la page 1 (« Novembre 2026 · édité le 04/12/2026 »)', str_contains($vu[0][0] ?? '', 'Novembre 2026 · édité le 04/12/2026')
        && str_contains($vu[0][0] ?? '', 'Document de caisse'));
    $vu = [];
    verifie('sans page de transfert : tel quel (null), rien de rendu', rtrRefaire(pdfMini([$caisse]), $rendu) === null && $vu === []);
    $faux = $transfert; $faux[] = [55, 240, '260514']; $faux[] = [200, 240, '2026-10-01']; $faux[] = [270, 240, '2026-10']; $faux[] = [330, 240, '2026-11'];
    $faux[] = [390, 240, '6']; $faux[] = [440, 240, '1.00']; $faux[] = [500, 240, '1.06'];
    // Décision 10 (05/12/2026) : des pages de transfert trouvées mais laissées : false (dmOriginal dit « tel-quel »).
    verifie('10 : une ligne de plus que les totaux : tel quel (false), rien de rendu', rtrRefaire(pdfMini([$caisse, $faux]), $rendu) === false && $vu === []);
    verifie('10 : un rendu qui échoue : tel quel (false)', rtrRefaire($avant, static fn (): ?string => null) === false);
    verifie('pas un PDF : null', rtrRefaire('<html>', $rendu) === null);
    $vu = [];
    $seul = rtrRefaire(pdfMini([$transfert]), $rendu);
    verifie('le document seul : refait en entier, « Factures reportées », pied « / 1 »', $seul !== null && str_contains($vu[0][0] ?? '', 'Factures reportées</b>')
        && str_contains($vu[0][0] ?? '', 'Novembre 2026 · édité le ') && str_contains($vu[0][1]['piedHtml'] ?? '', '" / 1"'));
    // Dès 1 000 € (B4) : le même document, montants à espace de milliers, est refait.
    $grand = array_merge([[50, 50, 'Document de transfert - entrees de facturation'], [50, 64, 'Mois: 2026-11'],
        [50, 110, 'Total HT : 1 132.08 | TVA : 67.92 | Total TTC : 1 200.00'], [50, 124, 'Factures : 1 | Transactions : 1'],
        [55, 150, 'Facture / Client'], [200, 150, 'Vente'], [270, 150, 'Mois source'], [330, 150, 'Mois cible'], [390, 150, 'TVA'], [440, 150, 'HT'], [500, 150, 'TTC']],
        $ligne(170, '260601', '2026-10-07', '1 132.08', '1 200.00'), [[55, 181, 'Société Fictive Alpha']],
        [[55, 220, 'Taux de TVA'], [300, 220, 'Base HT'], [450, 220, 'Montant TVA'], [55, 240, '6'], [300, 240, '1 132.08'], [450, 240, '67.92'],
         [50, 800, 'Atelier by Exemple - Ville · Rue Fictive 1, 0000 Ville'], [500, 800, 'Page 2 / 2']]);
    $vu = [];
    $g = rtrRefaire(pdfMini([$caisse, $grand]), $rendu);
    verifie('dès 1 000 € (« 1 132.08 ») : la page de transfert est refaite', $g !== null && str_contains($texte($g, 2), 'REFAIT-BANC') && str_contains(str_replace(["\u{00A0}", "\u{202F}"], ' ', $vu[0][0] ?? ''), '1 200,00'), $texte(pdfMini([$caisse, $grand]), 2));
    verifie('rien ne reste dans le dossier temporaire', glob(sys_get_temp_dir() . '/rtr-*') === $restes);
}

echo "Décision 10 (05/12/2026) : l'en-tête de la réponse\n";
// dmOriginal sort par exit : lu dans le source. « refait » si le PDF est neuf, « tel-quel » si rtrRefaire rend false.
$srcDm = (string) file_get_contents(__DIR__ . '/../src/doc_magasin.php');
verifie('10 : dmOriginal pose X-Document: tel-quel quand des pages de transfert sont laissées (false), rien quand null',
    (bool) preg_match("/header\('X-Document: refait'\); \}\s*\/\/[^\n]*\n\s*elseif \(\\\$neuf === false\) \{ header\('X-Document: tel-quel'\); \}/", $srcDm)
    && substr_count($srcDm, 'X-Document: tel-quel') === 1);

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
