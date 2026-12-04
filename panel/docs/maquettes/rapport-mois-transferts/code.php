<?php
declare(strict_types=1);
/*
 * La capture du code (04/12/2026, variante B codée) : un rapport du mois FICTIF de deux pages (une page de caisse, la
 * page « Document de transfert » de TF Buddy imitée, les données de la maquette), passé dans rtrRefaire. Le rendu
 * HTML → PDF se fait par Chromium (rendre.cjs, Playwright) au lieu de wkhtmltopdf ; le pied de TF Buddy est posé en
 * pied de page. Écrit code.png (la page refaite) :
 *   php panel/docs/maquettes/rapport-mois-transferts/code.php      (depuis la racine du dépôt ; poppler-utils requis)
 */
require __DIR__ . '/../../../src/rapport_transferts.php';

/** Un PDF minimal (Helvetica) : $pages = liste de pages, chacune une liste de [x, y depuis le haut, texte]. */
function codePdf(array $pages): string
{
    $o = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
    $kids = []; $n = 4;
    foreach ($pages as $lignes) {
        $f = '';
        foreach ($lignes as [$x, $y, $t]) { $f .= 'BT /F1 9 Tf ' . $x . ' ' . (842 - $y) . ' Td (' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], (string) mb_convert_encoding($t, 'Windows-1252', 'UTF-8')) . ") Tj ET\n"; }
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

$pied = 'Atelier by Exemple - Ville · Rue Fictive 1, 0000 Ville · TVA BE0000.000.000';
$caisse = [[420, 50, 'DOCUMENT DE CAISSE'], [400, 64, 'Novembre 2026 · édité le 04/12/2026'], [50, 800, $pied], [500, 800, 'Page 1 / 2']];
// Les lignes de la maquette : une par article, comme TF Buddy.
$L = [['260501', '', '2026-10-07', 21.70, 23.00], ['260501', '', '2026-10-07', 70.75, 75.00],
    ['260512', 'Bureau Fictif Bêta', '2026-10-01', 2.36, 2.50], ['260512', 'Bureau Fictif Bêta', '2026-10-01', 2.83, 3.00], ['260512', 'Bureau Fictif Bêta', '2026-10-01', 1.98, 2.10]];
foreach ([12.50, 12.50, 14.00, 12.50, 12.50, 25.00, 14.00] as $t) { $L[] = ['260513', 'Société Fictive Alpha', '2026-10-01', round($t / 1.06, 2), $t]; }
$ht = array_sum(array_map(static fn ($l) => (int) round($l[3] * 100), $L)); $ttc = array_sum(array_map(static fn ($l) => (int) round($l[4] * 100), $L));
$e = static fn (int $c): string => number_format($c / 100, 2, '.', '');
$tr = [[50, 40, 'Document de transfert - entrees de facturation'], [50, 54, 'Mois: 2026-11'], [50, 70, 'Atelier by Exemple - Ville - Rue Fictive 1, 0000 Ville - BE0000.000.000'],
    [50, 90, 'Total HT : ' . $e($ht) . ' | TVA : ' . $e($ttc - $ht) . ' | Total TTC : ' . $e($ttc)], [50, 104, 'Factures : 3 | Transactions : 3'],
    [55, 125, 'Facture / Client'], [200, 125, 'Vente'], [270, 125, 'Mois source'], [330, 125, 'Mois cible'], [390, 125, 'TVA'], [440, 125, 'HT'], [500, 125, 'TTC']];
$y = 145;
foreach ($L as $l) {
    array_push($tr, [55, $y, $l[0]], [200, $y, $l[2]], [270, $y, '2026-10'], [330, $y, '2026-11'], [390, $y, '6'], [440, $y, number_format($l[3], 2, '.', '')], [500, $y, number_format($l[4], 2, '.', '')]);
    if ($l[1] !== '') { $tr[] = [55, $y + 11, $l[1]]; }
    $y += 30;
}
array_push($tr, [55, $y + 20, 'Taux de TVA'], [300, $y + 20, 'Base HT'], [450, $y + 20, 'Montant TVA'], [55, $y + 40, '6'], [300, $y + 40, $e($ht)], [450, $y + 40, $e($ttc - $ht)],
    [50, 800, $pied], [500, 800, 'Page 2 / 2']);

$dir = __DIR__;
$rendu = static function (string $html, array $meta) use ($dir, $pied): ?string {
    $h = tempnam(sys_get_temp_dir(), 'rtrc') . '.html'; $p = tempnam(sys_get_temp_dir(), 'rtrc') . '.pdf';
    file_put_contents($h, $html);
    preg_match('/\((\d+)\+parseInt.*?" \/ (\d+)"/s', (string) ($meta['piedHtml'] ?? ''), $m);
    shell_exec('node ' . escapeshellarg($dir . '/rendre.cjs') . ' ' . escapeshellarg($h) . ' ' . escapeshellarg($p) . ' ' . escapeshellarg($pied) . ' ' . escapeshellarg('Page ' . ((int) ($m[1] ?? 0) + 1) . ' / ' . ($m[2] ?? '?')) . ' 2>&1');
    $out = is_file($p) ? (string) file_get_contents($p) : null;
    @unlink($h); @unlink($p);
    return $out;
};
$neuf = rtrRefaire(codePdf([$caisse, $tr]), $rendu);
if ($neuf === null) { fwrite(STDERR, "rtrRefaire n'a rien refait\n"); exit(1); }
$f = sys_get_temp_dir() . '/rtrc-code.pdf'; file_put_contents($f, $neuf);
shell_exec('pdftoppm -r 96 -f 2 -l 2 -png -singlefile ' . escapeshellarg($f) . ' ' . escapeshellarg($dir . '/code'));
@unlink($f);
echo "✓ code.png\n";
