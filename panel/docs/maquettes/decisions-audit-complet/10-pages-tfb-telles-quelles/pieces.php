<?php
declare(strict_types=1);
/*
 * Décision 10 de l'audit complet du 05/12/2026 : le serveur des trois cas du rapport du mois (outil de capture).
 * Le VRAI code du cockpit (`dmOriginal` de panel/src/doc_magasin.php, `rtrRefaire` de panel/src/rapport_transferts.php,
 * `rapPdfRendu`) devant un TF Buddy remplacé par trois PDF FICTIFS fabriqués ici :
 *   ?cas=refait    une page de caisse, une page « Document de transfert » qui retombe sur ses totaux
 *   ?cas=tel-quel  la même, une ligne à un centime de trop : le garde-fou la laisse telle quelle
 *   ?cas=sans      la page de caisse seule (un mois sans facture reportée)
 * Aucun réseau, aucune base. Lancer (depuis la racine du dépôt) :
 *   TMPDIR=<dossier> php -S 127.0.0.1:8930 panel/docs/maquettes/decisions-audit-complet/10-pages-tfb-telles-quelles/pieces.php
 */
const RACINE_P10 = __DIR__ . '/../../../../..';
require RACINE_P10 . '/panel/src/rapport_transferts.php';   // charge doc_magasin.php (dmOriginal)
require RACINE_P10 . '/consultant/src/rapports.php';        // rapPdfRendu : wkhtmltopdf, comme au serveur

/** Un PDF minimal (Helvetica) : $pages = liste de pages, chacune une liste de [x, y depuis le haut, texte]. */
function p10Pdf(array $pages): string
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

/** Le rapport du mois FICTIF de TF Buddy, selon le cas. */
function p10Rapport(string $cas): string
{
    $pied = 'Atelier by Exemple - Ville · Rue Fictive 1, 0000 Ville · TVA BE0000.000.000';
    $n = $cas === 'sans' ? 1 : 2;
    $caisse = [[420, 50, 'DOCUMENT DE CAISSE'], [400, 64, 'Novembre 2026 · édité le 05/12/2026'], [50, 120, 'Ventes du mois'], [50, 800, $pied], [500, 800, 'Page 1 / ' . $n]];
    if ($cas === 'sans') { return p10Pdf([$caisse]); }
    $ligne = static fn (int $y, string $f, string $d, string $ht, string $ttc): array => [[55, $y, $f], [200, $y, $d], [270, $y, '2026-10'], [330, $y, '2026-11'], [390, $y, '6'], [440, $y, $ht], [500, $y, $ttc]];
    $tr = array_merge([[50, 50, 'Document de transfert - entrees de facturation'], [50, 64, 'Mois: 2026-11'],
        [50, 110, 'Total HT : 196.78 | TVA : 11.82 | Total TTC : 208.60'], [50, 124, 'Factures : 3 | Transactions : 3'],
        [55, 150, 'Facture / Client'], [200, 150, 'Vente'], [270, 150, 'Mois source'], [330, 150, 'Mois cible'], [390, 150, 'TVA'], [440, 150, 'HT'], [500, 150, 'TTC']],
        // Le garde-fou : 92,46 au lieu de 92,45, les lignes ne retombent plus sur le total HT imprimé.
        $ligne(170, '260501', '2026-10-07', $cas === 'tel-quel' ? '92.46' : '92.45', '98.00'), $ligne(190, '260512', '2026-10-01', '7.17', '7.60'), [[55, 201, 'Bureau Fictif Bêta']],
        $ligne(220, '260513', '2026-10-01', '97.16', '103.00'), [[55, 231, 'Société Fictive Alpha']],
        [[55, 270, 'Taux de TVA'], [300, 270, 'Base HT'], [450, 270, 'Montant TVA'], [55, 290, '6'], [300, 290, '196.78'], [450, 290, '11.82'],
         [50, 330, 'Note : ce document est informatif et ne modifie pas le document de caisse, les totaux de caisse ni les fichiers CSV.'],
         [50, 800, $pied], [500, 800, 'Page 2 / 2']]);
    return p10Pdf([$caisse, $tr]);
}

// La seule doublure : la lecture du fichier chez TF Buddy (achBinaire de panel/src/achats.php, non chargé ici).
function achBinaire(string $chemin): array
{
    $cas = (string) ($_GET['cas'] ?? 'sans');
    return in_array($cas, ['refait', 'tel-quel', 'sans'], true) ? [200, p10Rapport($cas)] : [404, ''];
}

// Comme ep_rapports_document pour `type=mois-pdf` (panel/src/rapports_tfb.php) : le fichier de TF Buddy, les pages de
// transfert refaites si elles se relisent.
dmOriginal('/shops/3/reports/sales/monthly/new?month_year=2026-11', dmFichier('Rapport-du-mois', '2026-11'), 'rtrRefaire');
