<?php
/** Essais de app/crm/api/lib/dip_traduction.php (sans base) : php recrutement/tools/tests-dip-traduction.php */
require_once __DIR__ . '/../app/crm/api/lib/dip_traduction.php';

$echecs = 0;
$egal = function (string $nom, $obtenu, $attendu) use (&$echecs): void {
    if ($obtenu === $attendu) return;
    $echecs++;
    fwrite(STDERR, "ECHEC $nom\n  attendu : " . var_export($attendu, true) . "\n  obtenu  : " . var_export($obtenu, true) . "\n");
};

$egal('cle FR', dipt_cle_envoi(12, 'dip', 'DIP — Jan', false), '12');
$egal('cle traduction', dipt_cle_envoi(12, 'dip', 'PID — Jan (vertaling)', true), '12|t');
$egal('cle avenant', dipt_cle_envoi(40, 'avenant-contrat', 'Avenant n° 2 — Jan — Dour', false), '40|Avenant n° 2');
$egal('cle avenant traduit', dipt_cle_envoi(40, 'avenant-contrat', 'Avenant n° 2 — Jan — Dour', true), '40|Avenant n° 2|t');

$egal('garder : traduction plus ancienne que le FR écartée', dipt_garder_traductions(['12' => 20, '12|t' => 10]), ['12' => 20]);
$egal('garder : traduction plus récente gardée', dipt_garder_traductions(['12' => 10, '12|t' => 20]), ['12' => 10, '12|t' => 20]);
$egal('garder : sans FR la traduction part', dipt_garder_traductions(['12|t' => 10, '7' => 3]), ['12|t' => 10, '7' => 3]);

$phrase = 'Vertaling — alleen de Franse versie van het PID is officieel.';
$egal('pied extrait', dipt_pied('<p>x</p><p class="doc-traduction-pied">' . $phrase . '</p>'), [$phrase, '<p>x</p>']);
$egal('pied entites et balises', dipt_pied('<p>x</p><p class="a doc-traduction-pied" style="y"><b>Vertaling</b> &amp; co</p>'), ['Vertaling & co', '<p>x</p>']);
$egal('sans marqueur', dipt_pied('<p>x</p>'), ['', '<p>x</p>']);

$egal('autre classe', dipt_pied('<p class="doc-traduction-pied-x">y</p>'), ['', '<p class="doc-traduction-pied-x">y</p>']);

// Le moteur PDF (docpdf.php se charge sans base) : la ligne de pied, et le marqueur retiré du corps.
require_once __DIR__ . '/../app/crm/api/lib/docpdf.php';
$pied = docpdf_pied_html('', 0, 0, false, $phrase);
$egal('pied wk : la ligne', str_contains($pied, '<div class="t">' . htmlspecialchars($phrase, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</div>'), true);
$egal('pied wk : sans traduction, pas de ligne', str_contains(docpdf_pied_html('', 0, 0, false), '<div class="t">'), false);
$doc = '<html><head><style>p{margin:0}</style></head><body><h1>PID</h1><p class="doc-traduction-pied">' . $phrase . '</p><p>corps</p></body></html>';
$pap = docpdf_papier($doc);
$egal('papier : marqueur retiré du corps', str_contains($pap['html'], DIPT_PIED_CLASSE), false);
$egal('papier : ligne dans le pied', str_contains($pap['pied'], htmlspecialchars($phrase, ENT_QUOTES | ENT_HTML5, 'UTF-8')), true);
$chr = docpdf_pied_traduction($doc . '<p class="doc-traduction-pied">second</p>');
$egal('chromium : un seul marqueur', substr_count($chr, '<p class="doc-traduction-pied">'), 1);
$egal('chromium : style fixe', str_contains($chr, 'position:fixed'), true);
$egal('chromium : sans marqueur inchangé', docpdf_pied_traduction('<p>x</p>'), '<p>x</p>');

if ($echecs) { fwrite(STDERR, "$echecs échec(s)\n"); exit(1); }
echo "OK\n";
