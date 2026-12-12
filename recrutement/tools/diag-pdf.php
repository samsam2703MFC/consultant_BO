<?php
/**
 * Moteurs PDF du serveur — LECTURE SEULE (fichiers temporaires effacés).
 *
 * Les documents générés (DIP, contrat…) partent en PDF : il faut savoir quel
 * moteur le serveur possède (Chromium, wkhtmltopdf) et s'il rend une page de
 * test avec ce que nos documents utilisent (@page, n° de page, pied fixe).
 * Aucune donnée : une page de test écrite ici.
 */
$cmds = ['chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable', '/usr/local/bin/wkhtmltopdf', 'wkhtmltopdf', 'xvfb-run', 'pdfinfo', 'pdfunite', 'pdftoppm', 'qpdf', 'gs'];
foreach ($cmds as $c) {
    $p = trim((string) @shell_exec('command -v ' . escapeshellarg($c) . ' 2>/dev/null'));
    if ($p === '' && $c[0] === '/' && is_executable($c)) $p = $c;
    if ($p === '') { echo "  $c : absent\n"; continue; }
    $v = trim((string) @shell_exec('timeout 10 ' . escapeshellarg($p) . ' --version 2>&1 | head -1'));
    echo "  $c : $p · " . ($v ?: '?') . "\n";
}
$q = trim((string) @shell_exec('command -v qpdf 2>/dev/null')); $r = trim((string) @shell_exec('command -v pdftoppm 2>/dev/null'));
echo '  Tampon « Annexe n° » sur les fichiers joints : ' . ($q !== '' ? 'qpdf (le fichier reste du texte)' : ($r !== '' ? 'pdftoppm (pages en images 150 ppp — installer qpdf pour garder le texte)' : 'IMPOSSIBLE (ni qpdf ni pdftoppm)')) . "\n";
echo '  shell_exec : ' . (function_exists('shell_exec') ? 'oui' : 'non') . ' · disable_functions (CLI) : ' . (ini_get('disable_functions') ?: '—') . "\n";

$html = '<!doctype html><html><head><meta charset="utf-8"><style>'
    . '@page{size:A4;margin:10mm 0 10mm 0;@bottom-right{content:counter(page) " / " counter(pages);font:8pt sans-serif}}'
    . 'body{margin:0;font:11pt Georgia,serif}.p{padding:0 18mm}'
    . '.pied{position:fixed;bottom:0;left:18mm;right:18mm;font:8pt sans-serif;border-top:1px solid #999}'
    . '</style></head><body><div class="p">'
    . str_repeat('<p>Texte de test pour le rendu PDF des documents générés. Une ligne assez longue pour remplir la page et passer à la suivante.</p>', 60)
    . '</div><div class="pied">Paraphe des parties : ____ ____</div></body></html>';
$h = tempnam(sys_get_temp_dir(), 'dpdf') . '.html';
file_put_contents($h, $html);
$essais = [
    'chromium' => 'chromium', 'chromium-browser' => 'chromium-browser', 'google-chrome' => 'google-chrome',
    'wkhtmltopdf' => file_exists('/usr/local/bin/wkhtmltopdf') ? '/usr/local/bin/wkhtmltopdf' : 'wkhtmltopdf',
];
foreach ($essais as $nom => $bin) {
    if (trim((string) @shell_exec('command -v ' . escapeshellarg($bin) . ' 2>/dev/null')) === '' && !is_executable($bin)) continue;
    $out = tempnam(sys_get_temp_dir(), 'dpdf') . '.pdf';
    $profil = sys_get_temp_dir() . '/dpdf-' . getmypid() . '-' . $nom;
    $cmd = $nom === 'wkhtmltopdf'
        ? 'timeout 40 ' . escapeshellarg($bin) . ' --quiet --page-size A4 --print-media-type --enable-local-file-access ' . escapeshellarg($h) . ' ' . escapeshellarg($out) . ' 2>&1'
        : 'timeout 40 ' . escapeshellarg($bin) . ' --headless=new --disable-gpu --no-sandbox --disable-dev-shm-usage --no-first-run --no-pdf-header-footer --user-data-dir=' . escapeshellarg($profil) . ' --print-to-pdf=' . escapeshellarg($out) . ' ' . escapeshellarg('file://' . $h) . ' 2>&1';
    $t = microtime(true);
    $msg = trim((string) @shell_exec($cmd));
    $ms = (int) ((microtime(true) - $t) * 1000);
    $pdf = is_file($out) ? (string) file_get_contents($out) : '';
    $pages = preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    printf("  Rendu %s : %s · %d octets · %d pages · %d ms%s\n", $nom, str_starts_with($pdf, '%PDF-') ? 'PDF' : 'ÉCHEC', strlen($pdf), $pages, $ms,
        $pdf === '' && $msg !== '' ? ' · ' . mb_substr(preg_replace('/\s+/', ' ', $msg), 0, 200) : '');
    @unlink($out);
    @shell_exec('rm -rf ' . escapeshellarg($profil));
}
@unlink($h);
// Le PHP du SITE (Apache / FPM) : shell_exec y est-il permis ? (le rendu PDF des documents en dépend)
foreach (array_merge(glob('/etc/php/*/apache2/php.ini') ?: [], glob('/etc/php/*/fpm/php.ini') ?: [], glob('/etc/php/*/fpm/pool.d/*.conf') ?: [], glob('/etc/php/*/apache2/conf.d/*.ini') ?: []) as $ini) {
    foreach (file($ini, FILE_IGNORE_NEW_LINES) ?: [] as $l) {
        if (preg_match('/^\s*(php_admin_value\[)?(disable_functions|open_basedir)\]?\s*=\s*(.*)$/', $l, $m)) {
            echo "  $ini : {$m[2]} = " . (trim($m[3]) === '' ? '(vide)' : trim($m[3])) . (stripos($m[3], 'shell_exec') !== false ? '  ⚠ shell_exec DÉSACTIVÉ' : '') . "\n";
        }
    }
}
echo '  /tmp inscriptible : ' . (is_writable(sys_get_temp_dir()) ? 'oui' : 'non') . "\n";
