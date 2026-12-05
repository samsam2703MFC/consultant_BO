#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * La graisse des documents composés, dans le PDF lui-même (04/12/2026, docs/maquettes/documents-graisse, variante A) :
 * une pièce au gabarit (doc_magasin.php) imprimée par le moteur du cockpit (rapPdfRendu) avec le wkhtmltopdf du serveur
 * (0.12.6.1, Qt patché, /usr/local/bin) ; ses polices, lues par pdffonts, doivent être Gotham-Light (le texte) et
 * Gotham-Medium (les accents), jamais Gotham-Black (le fichier Regular du moteur, pris pour le texte jusque-là).
 *
 *   php panel/bin/tests_documents_police.php
 *
 * Sans ce wkhtmltopdf ou sans pdffonts (poppler-utils), le test est sauté : Chromium, le repli, ne montre pas le défaut.
 *
 * Décision 13 de l'audit complet (05/12/2026) : une pièce dont le titre, une ligne et le pied portent un émoji et « ⌀ »
 * (des libellés de TF Buddy) ne sort qu'en Gotham-Light et Gotham-Medium, sans police de repli (dmTexte).
 * Décision 14 de l'audit complet (05/12/2026) : la page refaite des « Factures reportées » (rtrRefaire), pied compris,
 * ne sort qu'en Gotham-Light et Gotham-Medium ; dans un rapport de deux pages, la page de TF Buddy garde sa police.
 */

$R = dirname(__DIR__, 2);
$wk = '/usr/local/bin/wkhtmltopdf';
$v = is_executable($wk) ? (string) shell_exec(escapeshellarg($wk) . ' --version 2>/dev/null') : '';
if (!str_contains($v, 'patched qt') || trim((string) shell_exec('command -v pdffonts')) === '') {
    echo "sauté : wkhtmltopdf patché (/usr/local/bin) ou pdffonts absent\n\n0 ok, 0 KO\n";
    exit(0);
}
require_once $R . '/shared/src/doc.php';
require_once $R . '/panel/src/doc_magasin.php';
require_once $R . '/consultant/src/rapports.php';
require_once $R . '/panel/src/rapport_transferts.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; } else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

echo "Le PDF d'une pièce au gabarit\n";
$corps = '<h2>Détail</h2><p class="note">Texte courant, <b>un accent</b>.</p>'
    . dmTuiles([['Factures', '3'], ['Total TVAC', dmEur(208.60)]])
    . '<table class="t"><thead><tr><th>Facture</th><th class="num">Total</th></tr></thead><tbody>'
    . '<tr><td>260501<span class="sub">Société Fictive Alpha</span></td><td class="num">98,00 €</td></tr>'
    . '<tr class="tot"><td>Total</td><td class="num">98,00 €</td></tr></tbody></table>';
$pdf = rapPdfRendu(dmDoc(['type' => 'Essai', 'refs' => 'Novembre 2026', 'corps' => $corps, 'titre' => 'Essai', 'pied' => '']),
    ['piedHtml' => dmPiedHtml('Atelier by Exemple · essai', 'fr')]);
verifie('le moteur rend un PDF', is_string($pdf) && str_starts_with($pdf, '%PDF'));
$f = tempnam(sys_get_temp_dir(), 'dmpol');
file_put_contents($f, (string) $pdf);
$lignes = array_slice(explode("\n", trim((string) shell_exec('pdffonts ' . escapeshellarg($f) . ' 2>/dev/null'))), 2);
@unlink($f);
$polices = array_values(array_unique(array_map(static fn ($l) => (string) preg_replace('/^[A-Z]{6}\+/', '', (string) strtok($l, ' ')), array_filter($lignes))));
sort($polices);
verifie('le texte en Gotham-Light, les accents en Gotham-Medium', in_array('Gotham-Light', $polices, true) && in_array('Gotham-Medium', $polices, true), implode(', ', $polices));
verifie('ni Gotham-Black ni autre Gotham', array_values(array_filter($polices, static fn ($p) => str_starts_with($p, 'Gotham') && !in_array($p, ['Gotham-Light', 'Gotham-Medium'], true))) === [],
    implode(', ', $polices));

// --- Décision 13 : les émojis et « ⌀ » des libellés de TF Buddy, sans police de repli. ------------------------------
echo "Décision 13 : une pièce dont les libellés portent un émoji et « ⌀ »\n";
$corps13 = '<h2>' . dmE("\u{1F956} Gamme Standard") . '</h2>' . dmNote("\u{2744}\u{FE0F} Gamme Hivernale (Décembre à Février)")
    . dmTable([['Produit'], ['Total', 'num']], [[['t' => "ENTREMETS - 180\u{2300}", 's' => "Tarte \u{2300}28 cm \u{1F353}"], '98,00 €']]);
$pdf13 = rapPdfRendu(dmDoc(['type' => "\u{1F95E} Période de vente", 'refs' => "Chandeleur \u{1F95E}", 'corps' => $corps13, 'titre' => "\u{1F95E} Chandeleur", 'pied' => '']),
    ['piedHtml' => dmPiedHtml("Atelier by Exemple · \u{1F95E} Chandeleur 180\u{2300}", 'fr')]);
verifie('13 : le moteur rend un PDF', is_string($pdf13) && str_starts_with($pdf13, '%PDF'));
$f13 = tempnam(sys_get_temp_dir(), 'dmpol');
file_put_contents($f13, (string) $pdf13);
$l13 = array_slice(explode("\n", trim((string) shell_exec('pdffonts ' . escapeshellarg($f13) . ' 2>/dev/null'))), 2);
$t13 = (string) shell_exec('pdftotext -layout ' . escapeshellarg($f13) . ' - 2>/dev/null');
@unlink($f13);
$p13 = array_values(array_unique(array_map(static fn ($l) => (string) preg_replace('/^[A-Z]{6}\+/', '', (string) strtok($l, ' ')), array_filter($l13))));
sort($p13);
verifie('13 : Gotham-Light et Gotham-Medium, aucune police de repli', $p13 === ['Gotham-Light', 'Gotham-Medium'], implode(', ', $p13));
if (trim((string) shell_exec('command -v pdftotext')) !== '') {
    verifie('13 : « 180Ø » et « Ø28 cm » dans le texte du PDF, pas de « diam. »', str_contains($t13, '180Ø') && str_contains($t13, 'Ø28 cm') && !str_contains($t13, 'diam'), trim($t13));
}

// --- Décision 14 : la page refaite des « Factures reportées », son pied en Gotham Light. ----------------------------
/** Un PDF minimal, en Helvetica (la page de TF Buddy imitée) : $pages = des listes de [x, y depuis le haut, texte]. */
function polPdf(array $pages): string
{
    $o = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
    $kids = []; $n = 4;
    foreach ($pages as $lignes) {
        $f = '';
        foreach ($lignes as [$x, $y, $t]) {
            $f .= 'BT /F1 9 Tf ' . $x . ' ' . (842 - $y) . ' Td (' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], (string) mb_convert_encoding($t, 'Windows-1252', 'UTF-8')) . ") Tj ET\n";
        }
        $o[$n] = '<< /Length ' . strlen($f) . " >>\nstream\n" . $f . 'endstream';
        $o[$n + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . $n . ' 0 R >>';
        $kids[] = ($n + 1) . ' 0 R'; $n += 2;
    }
    $o[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    ksort($o);
    $pdf = "%PDF-1.4\n"; $pos = [];
    foreach ($o as $i => $c) { $pos[$i] = strlen($pdf); $pdf .= $i . " 0 obj\n" . $c . "\nendobj\n"; }
    $x = strlen($pdf); $pdf .= "xref\n0 " . (count($o) + 1) . "\n0000000000 65535 f \n";
    foreach ($pos as $p) { $pdf .= sprintf("%010d 00000 n \n", $p); }
    return $pdf . 'trailer << /Size ' . (count($o) + 1) . " /Root 1 0 R >>\nstartxref\n" . $x . "\n%%EOF\n";
}
/** Les polices d'une page d'un PDF (pdffonts -f -l), sans le préfixe de sous-ensemble, triées. */
function polPolices(string $pdf, int $page): array
{
    $f = tempnam(sys_get_temp_dir(), 'dmpol');
    file_put_contents($f, $pdf);
    $l = array_slice(explode("\n", trim((string) shell_exec('pdffonts -f ' . $page . ' -l ' . $page . ' ' . escapeshellarg($f) . ' 2>/dev/null'))), 2);
    @unlink($f);
    $p = array_values(array_unique(array_map(static fn ($x) => (string) preg_replace('/^[A-Z]{6}\+/', '', (string) strtok($x, ' ')), array_filter($l))));
    sort($p);
    return $p;
}
if (trim((string) shell_exec('command -v pdfunite')) === '' || trim((string) shell_exec('command -v pdftotext')) === '') {
    echo "Les « Factures reportées » : pdfunite ou pdftotext absent, sauté\n";
} else {
    echo "Décision 14 : la page refaite des « Factures reportées »\n";
    $piedTfb = 'Atelier by Exemple - Ville · Rue Fictive 1, 0000 Ville';
    $tr = static fn (string $page): array => [[50, 50, 'Document de transfert - entrees de facturation'], [50, 64, 'Mois: 2026-11'],
        [50, 110, 'Total HT : 92.45 | TVA : 5.55 | Total TTC : 98.00'], [50, 124, 'Factures : 1 | Transactions : 1'],
        [55, 150, 'Facture / Client'], [200, 150, 'Vente'], [270, 150, 'Mois source'], [330, 150, 'Mois cible'], [390, 150, 'TVA'], [440, 150, 'HT'], [500, 150, 'TTC'],
        [55, 170, '260501'], [200, 170, '2026-10-07'], [270, 170, '2026-10'], [330, 170, '2026-11'], [390, 170, '6'], [440, 170, '92.45'], [500, 170, '98.00'],
        [55, 181, 'Société Fictive Alpha'],
        [55, 220, 'Taux de TVA'], [300, 220, 'Base HT'], [450, 220, 'Montant TVA'], [55, 240, '6'], [300, 240, '92.45'], [450, 240, '5.55'],
        [50, 800, $piedTfb], [500, 800, $page]];
    $caisse = [[420, 50, 'DOCUMENT DE CAISSE'], [400, 64, 'Novembre 2026 · édité le 04/12/2026'], [50, 120, 'Ventes du mois'], [50, 800, $piedTfb], [500, 800, 'Page 1 / 2']];
    $seul = rtrRefaire(polPdf([$tr('Page 1 / 1')]));
    verifie('14 : servie seule, la page est refaite', is_string($seul) && str_starts_with($seul, '%PDF'));
    $ps = is_string($seul) ? polPolices($seul, 1) : [];
    verifie('14 : servie seule : Gotham-Light et Gotham-Medium, rien d’autre (le pied compris)', $ps === ['Gotham-Light', 'Gotham-Medium'], implode(', ', $ps));
    $mois = rtrRefaire(polPdf([$caisse, $tr('Page 2 / 2')]));
    verifie('14 : dans le rapport du mois, la page 2 est refaite', is_string($mois) && str_starts_with($mois, '%PDF'));
    $p1 = is_string($mois) ? polPolices($mois, 1) : []; $p2 = is_string($mois) ? polPolices($mois, 2) : [];
    verifie('14 : la page refaite (2 / 2) : Gotham-Light et Gotham-Medium, rien d’autre', $p2 === ['Gotham-Light', 'Gotham-Medium'], implode(', ', $p2));
    verifie('14 : la page de TF Buddy (1 / 2) garde sa police, sans Gotham', $p1 === ['Helvetica'], implode(', ', $p1));
}

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
