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

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
