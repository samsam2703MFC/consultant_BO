<?php
/**
 * Diagnostic du PDF du Scouting (étude de potentiel, dossier d'implantation) — LECTURE SEULE.
 * Charge l'API du CRM déployée, rend un petit dossier d'exemple (données fictives) avec chaque moteur
 * de rapPdfRendu, et dit ce que chaque moteur répond. Rien n'est écrit en base.
 *   php /dev/stdin
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
require_once "$api/lib/scouting/socle.php";
echo 'PHP ' . PHP_VERSION . ' · utilisateur ' . (function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '?') : '?') . "\n";
echo 'shell_exec : ' . (function_exists('shell_exec') ? 'oui' : 'NON') . "\n";
foreach (glob('/etc/php/*/apache2/php.ini') ?: [] as $ini) {
    $t = (string) @file_get_contents($ini);
    foreach (['post_max_size', 'upload_max_filesize', 'memory_limit', 'max_execution_time', 'disable_functions'] as $k) {
        if (preg_match('/^\s*' . $k . '\s*=\s*(.*)$/m', $t, $m)) echo "  $ini · $k = " . trim($m[1]) . "\n";
    }
}
$d = scoutingDossierValide(['commune' => 'Exemple', 'score' => 60, 'lang' => 'fr', 'zone' => '3 codes postaux',
    'essentiel' => [['Ménages', '12 000', ''], ['CA', '600 k€', '']], 'marche' => [['Marché', '1 M€', '']]]);
$doc = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>t</title></head><body>' . scoutingDossierHtml($d) . '</body></html>';
$tmpH = tempnam(sys_get_temp_dir(), 'dsc') . '.html';
file_put_contents($tmpH, rapPdfHtml($doc));
$tmpF = tempnam(sys_get_temp_dir(), 'dsc') . '.html';
file_put_contents($tmpF, rapPdfPiedHtml(['magasin' => 'Exemple', 'rapport' => 'Étude', 'genere' => date('d/m/Y H:i'), 'genereLib' => 'Généré le', 'envoye' => '']));
$wk = '--quiet --page-size A4 --print-media-type --enable-local-file-access --margin-top 14mm --margin-bottom 20mm --margin-left 15mm --margin-right 15mm --footer-spacing 4 --footer-html ' . escapeshellarg($tmpF);
foreach (['timeout 25 /usr/local/bin/wkhtmltopdf ' . $wk, 'timeout 25 wkhtmltopdf ' . $wk] as $c) {
    $p = tempnam(sys_get_temp_dir(), 'dsc') . '.pdf';
    $t0 = microtime(true);
    $out = (string) @shell_exec($c . ' ' . escapeshellarg($tmpH) . ' ' . escapeshellarg($p) . ' 2>&1; echo "code=$?"');
    printf("%s → %s octets en %.1f s · %s\n", substr($c, 0, 40), is_file($p) ? filesize($p) : 0, microtime(true) - $t0, trim(preg_replace('/\s+/', ' ', $out)));
    @unlink($p);
}
$t0 = microtime(true);
$r = rapPdfRendu($doc, ['magasin' => 'Exemple', 'rapport' => 'Étude', 'genere' => date('d/m/Y H:i'), 'genereLib' => 'Généré le', 'envoye' => '']);
printf("rapPdfRendu → %s en %.1f s\n", $r === null ? 'NULL (aucun moteur)' : strlen($r) . ' octets', microtime(true) - $t0);
@unlink($tmpH); @unlink($tmpF);
