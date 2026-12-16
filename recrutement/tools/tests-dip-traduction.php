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

$phrase = 'Vertaling — alleen de Franse versie van het PID is officieel.';
$egal('pied extrait', dipt_pied('<p>x</p><p class="doc-traduction-pied">' . $phrase . '</p>'), [$phrase, '<p>x</p>']);
$egal('pied entites et balises', dipt_pied('<p>x</p><p class="a doc-traduction-pied" style="y"><b>Vertaling</b> &amp; co</p>'), ['Vertaling & co', '<p>x</p>']);
$egal('sans marqueur', dipt_pied('<p>x</p>'), ['', '<p>x</p>']);

$egal('autre classe', dipt_pied('<p class="doc-traduction-pied-x">y</p>'), ['', '<p class="doc-traduction-pied-x">y</p>']);

if ($echecs) { fwrite(STDERR, "$echecs échec(s)\n"); exit(1); }
echo "OK\n";
