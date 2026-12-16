<?php
/**
 * PDF des documents générés avec le moteur de PRODUCTION — LECTURE SEULE.
 *
 * Le workflow envoie : $FIX (un DIP d'exemple, données fictives : DIP, annexe 1 avec sa
 * carte, annexe 11, annexe 13, annexes 19 et 20 FR et NL) puis lib/docpdf.php du dépôt, puis ce script. Rendu par
 * docpdf_rendre (le chemin de l'API), vérification, contrôle page par page (paraphe,
 * « n / N », texte hors de la feuille) et vignettes PNG en base64 (lignes « PNG … »).
 * Rien n'est écrit en base ; les fichiers temporaires sont effacés.
 */
putenv('CRM_PUBLIC_DIR=/var/www/crm/public');
if (!isset($FIX) || !is_array($FIX)) { echo "  exemple absent\n"; return; }
$m = docpdf_moteur();
echo '  Moteur : ' . ($m ? $m['type'] . ' · ' . $m['bin'] : 'aucun') . "\n";
$noms = ['Page de garde', 'DIP', 'Annexe 1 (carte)', 'Annexe 11 (budget)', 'Annexe 13 (accusé)', 'Annexe 19 (FR)', 'Annexe 19 (NL)', 'Annexe 20 (FR)', 'Annexe 20 (NL)'];
$vignettes = ['Page de garde' => [1], 'DIP' => [1], 'Annexe 1 (carte)' => [1], 'Annexe 19 (FR)' => [1, 2, 3, 4, 5], 'Annexe 19 (NL)' => [1, 2, 3, 4, 5], 'Annexe 20 (FR)' => [1, 2, 3, 4, 5], 'Annexe 20 (NL)' => [1, 2, 3, 4, 5]];
$tmp = sys_get_temp_dir();
foreach ($FIX as $i => $html) {
    $nom = $noms[$i] ?? "doc $i";
    $t = microtime(true);
    $err = null; $mot = null;
    $pdf = docpdf_rendre($html, $err, $mot);
    $ms = (int) ((microtime(true) - $t) * 1000);
    if ($pdf === null) { echo "  $nom : ÉCHEC — $err\n"; continue; }
    $v = docpdf_verifier($pdf);
    $f = $tmp . '/diagpdf-' . getmypid() . "-$i.pdf";
    file_put_contents($f, $pdf);
    $info = (string) @shell_exec('pdfinfo ' . escapeshellarg($f) . ' 2>&1');
    preg_match('/Pages:\s+(\d+)/', $info, $pg); preg_match('/Page size:\s+([^\n]+)/', $info, $sz);
    $n = (int) ($pg[1] ?? 0);
    printf("  %s : %s · %d pages · %s · %d Ko · %d ms\n", $nom, $v['ok'] ? 'PDF vérifié' : 'REFUSÉ ' . $v['err'], $n, trim($sz[1] ?? '?'), strlen($pdf) / 1024, $ms);
    // Page par page : paraphe et numéro, mots hors de la feuille ou sous le pied.
    $sans = []; $num = []; $hors = 0;
    $bbox = (string) @shell_exec('pdftotext -bbox ' . escapeshellarg($f) . ' - 2>/dev/null');
    $pages = preg_split('#<page #', $bbox);
    array_shift($pages);
    foreach ($pages as $k => $p) {
        preg_match('/width="([\d.]+)" height="([\d.]+)"/', $p, $wh);
        $W = (float) ($wh[1] ?? 595); $H = (float) ($wh[2] ?? 842);
        $texte = strip_tags($p);
        if (stripos($texte, 'Paraphe') === false && stripos($texte, 'Paraaf') === false) $sans[] = $k + 1;
        if (!preg_match('#\b' . ($k + 1) . '\s*/\s*' . $n . '\b#', $texte)) $num[] = $k + 1;
        if (preg_match_all('/xMin="([\d.-]+)" yMin="([\d.-]+)" xMax="([\d.-]+)" yMax="([\d.-]+)"/', $p, $ws, PREG_SET_ORDER)) {
            foreach ($ws as $w) if ((float) $w[3] > $W - 2 || (float) $w[1] < 2 || (float) $w[4] > $H - 2) $hors++;
        }
    }
    // La page « Présentation du point de vente proposé » (photos de l'emplacement) et la suivante.
    if ($nom === 'DIP') {
        foreach ($pages as $k => $p) {
            if (!preg_match('/SENTATION\s+DU\s+POINT\s+DE\s+VENTE/u', strip_tags($p))) continue;
            echo '    présentation du point de vente : page ' . ($k + 1) . "\n";
            $vignettes['DIP'] = [1, $k + 1, $k + 2];
            break;
        }
    }
    echo '    sans paraphe : ' . ($sans ? implode(',', array_slice($sans, 0, 12)) : 'aucune') . ' · sans n° : ' . ($num ? implode(',', array_slice($num, 0, 12)) : 'aucune') . " · mots hors feuille : $hors\n";
    foreach ($vignettes[$nom] ?? [] as $pnum) {
        if ($pnum > $n) continue;
        $base = $tmp . '/diagpdf-' . getmypid() . "-$i-$pnum";
        @shell_exec('pdftoppm -png -r 45 -f ' . $pnum . ' -l ' . $pnum . ' -singlefile ' . escapeshellarg($f) . ' ' . escapeshellarg($base) . ' 2>&1');
        if (is_file("$base.png")) { echo "PNG $i-$pnum " . base64_encode((string) file_get_contents("$base.png")) . "\n"; @unlink("$base.png"); }
    }
    @unlink($f);
}
// Le dossier en UN fichier (DIP + annexes) : pages et n° continus.
$err = null;
$t = microtime(true);
$pdf = docpdf_rendre($FIX, $err);
printf("  Dossier (%d documents, un fichier) : %s · %d ms\n", count($FIX), $pdf === null ? 'ÉCHEC — ' . $err : (docpdf_verifier($pdf)['ok'] ? 'PDF vérifié, ' . docpdf_verifier($pdf)['pages'] . ' pages' : 'REFUSÉ'), (int) ((microtime(true) - $t) * 1000));
if ($pdf !== null) {
    // Le dossier commence par la page de garde : pas de paraphe sur la page 1, le paraphe dès la page 2.
    $f = $tmp . '/diagpdf-' . getmypid() . '-dossier.pdf';
    file_put_contents($f, $pdf);
    $pp = preg_split('#<page #', (string) @shell_exec('pdftotext -bbox ' . escapeshellarg($f) . ' - 2>/dev/null'));
    array_shift($pp);
    $sans = [];
    foreach ($pp as $k => $p) if (stripos(strip_tags($p), 'Paraphe') === false && stripos(strip_tags($p), 'Paraaf') === false) $sans[] = $k + 1;
    echo '    dossier — sans paraphe : ' . ($sans ? implode(',', array_slice($sans, 0, 12)) : 'aucune') . "\n";
    foreach ([1, 2] as $pnum) {
        $base = $tmp . '/diagpdf-' . getmypid() . "-d-$pnum";
        @shell_exec('pdftoppm -png -r 45 -f ' . $pnum . ' -l ' . $pnum . ' -singlefile ' . escapeshellarg($f) . ' ' . escapeshellarg($base) . ' 2>&1');
        if (is_file("$base.png")) { echo "PNG D-$pnum " . base64_encode((string) file_get_contents("$base.png")) . "\n"; @unlink("$base.png"); }
    }
    @unlink($f);
}
