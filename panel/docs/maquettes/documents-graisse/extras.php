<?php
declare(strict_types=1);
/*
 * Les documents que le banc ne sert pas, rendus par le moteur du cockpit (rapPdfRendu : wkhtmltopdf patché, comme en
 * production), sur des données FICTIVES : « Ventes par produit » (Vendre › Analyse) et la page refaite du rapport du mois
 * (dans le rapport, puis seule : « Factures reportées »). Écrit trois PDF dans <dossier> :
 *   php panel/docs/maquettes/documents-graisse/extras.php <dossier>
 */
$R = dirname(__DIR__, 4);
require_once $R . '/shared/src/doc.php';
require_once $R . '/panel/src/doc_magasin.php';
require_once $R . '/consultant/src/rapports.php';
require_once $R . '/panel/src/dashboard_analyse.php';
require_once $R . '/panel/src/rapport_transferts.php';
$out = rtrim((string) ($argv[1] ?? ''), '/');
if ($out === '' || !is_dir($out)) { fwrite(STDERR, "dossier de sortie attendu\n"); exit(2); }
$pied = 'Atelier by Exemple - Ville · Rue Fictive 1, 0000 Ville · TVA BE0000.000.000';

// 1. Ventes par produit : quatre familles, des catégories, des produits (une recette sans coût).
$P = []; $id = 0;
$cat = ['Viennoiserie' => ['Croissants' => ['Croissant' => [1.80, 0.62, 412], 'Croissant amandes' => [2.60, 0.98, 96]], 'Pains au chocolat' => ['Pain au chocolat' => [2.00, 0.57, 288]]],
    'Traiteur' => ['Sandwiches garnis' => ['Club' => [5.70, 2.02, 694], 'Italien' => [6.10, 2.20, 425], 'Poulet César' => [6.10, 2.06, 226]], 'Quiches' => ['Quiche lorraine' => [4.90, 1.95, 184]]],
    'Pâtisserie' => ['Tartes' => ['Tarte aux pommes' => [18.50, 6.66, 64], 'Tarte au citron' => [21.00, 7.14, 41]], 'Éclairs' => ['Éclair café' => [3.20, 1.41, 158]]],
    'Biscuiterie' => ['Confiserie' => ['Nougat' => [4.00, null, 22], 'Sablés' => [5.50, 2.86, 37]]]];
foreach ($cat as $g => $cs) {
    foreach ($cs as $c => $ps) {
        foreach ($ps as $nom => [$prix, $cout, $q]) {
            $ht = round($prix / 1.06, 3);
            $P[] = ['id' => ++$id, 'nom' => $nom, 'cat' => $c, 'groupe' => $g, 'q' => [$q], 'v' => [round($q * $prix, 2)], 'vp' => round($q * $prix * (0.9 + 0.04 * ($id % 5)), 2),
                'prix' => $prix, 'prixHt' => $ht, 'cout' => $cout];
        }
    }
}
$D = ['shop' => 3, 'du' => '2026-11-01', 'au' => '2026-11-30', 'jours' => 30, 'precedent' => ['du' => '2026-10-01', 'au' => '2026-10-30', 'jours' => 30], 'produits' => $P];
$pdf = rapPdfRendu(daDocumentHtml($D, 'Atelier by Exemple'), ['magasin' => '', 'rapport' => 'Ventes par produit', 'piedHtml' => dmPiedHtml(dmPied(['nom' => 'Atelier by Exemple'], 'Ventes par produit', 'fr'), 'fr'), 'paysage' => true]);
file_put_contents($out . '/21-ventes-par-produit.pdf', (string) $pdf);

// 2. Le rapport du mois : une page de caisse, puis la page « Document de transfert » de TF Buddy (imitée), refaite.
function exPdf(array $pages): string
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
$L = [['260501', '', '2026-10-07', 21.70, 23.00], ['260501', '', '2026-10-07', 70.75, 75.00],
    ['260512', 'Bureau Fictif Bêta', '2026-10-01', 2.36, 2.50], ['260512', 'Bureau Fictif Bêta', '2026-10-01', 2.83, 3.00], ['260512', 'Bureau Fictif Bêta', '2026-10-01', 1.98, 2.10]];
foreach ([12.50, 12.50, 14.00, 12.50, 12.50, 25.00, 14.00] as $t) { $L[] = ['260513', 'Société Fictive Alpha', '2026-10-01', round($t / 1.06, 2), $t]; }
$ht = array_sum(array_map(static fn ($l) => (int) round($l[3] * 100), $L)); $ttc = array_sum(array_map(static fn ($l) => (int) round($l[4] * 100), $L));
$e = static fn (int $c): string => number_format($c / 100, 2, '.', '');
$tr = static function (string $page) use ($L, $ht, $ttc, $e, $pied): array {
    $t = [[50, 40, 'Document de transfert - entrees de facturation'], [50, 54, 'Mois: 2026-11'], [50, 70, 'Atelier by Exemple - Ville - Rue Fictive 1, 0000 Ville - BE0000.000.000'],
        [50, 90, 'Total HT : ' . $e($ht) . ' | TVA : ' . $e($ttc - $ht) . ' | Total TTC : ' . $e($ttc)], [50, 104, 'Factures : 3 | Transactions : 3'],
        [55, 125, 'Facture / Client'], [200, 125, 'Vente'], [270, 125, 'Mois source'], [330, 125, 'Mois cible'], [390, 125, 'TVA'], [440, 125, 'HT'], [500, 125, 'TTC']];
    $y = 145;
    foreach ($L as $l) {
        array_push($t, [55, $y, $l[0]], [200, $y, $l[2]], [270, $y, '2026-10'], [330, $y, '2026-11'], [390, $y, '6'], [440, $y, number_format($l[3], 2, '.', '')], [500, $y, number_format($l[4], 2, '.', '')]);
        if ($l[1] !== '') { $t[] = [55, $y + 11, $l[1]]; }
        $y += 30;
    }
    array_push($t, [55, $y + 20, 'Taux de TVA'], [300, $y + 20, 'Base HT'], [450, $y + 20, 'Montant TVA'], [55, $y + 40, '6'], [300, $y + 40, $e($ht)], [450, $y + 40, $e($ttc - $ht)],
        [50, 800, $pied], [500, 800, $page]);
    return $t;
};
$caisse = [[420, 50, 'DOCUMENT DE CAISSE'], [400, 64, 'Novembre 2026 · édité le 04/12/2026'], [50, 800, $pied], [500, 800, 'Page 1 / 2']];
$mois = rtrRefaire(exPdf([$caisse, $tr('Page 2 / 2')]));
$seul = rtrRefaire(exPdf([$tr('Page 1 / 1')]));
if ($mois === null || $seul === null) { fwrite(STDERR, "rtrRefaire n'a rien refait (poppler-utils ?)\n"); exit(1); }
file_put_contents($out . '/22-rapport-du-mois-page-refaite.pdf', $mois);
file_put_contents($out . '/23-factures-reportees.pdf', $seul);
echo "✓ extras\n";
