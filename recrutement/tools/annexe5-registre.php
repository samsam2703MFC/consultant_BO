<?php
/**
 * Annexe 5 du DIP dans le Registre légal (24 nov. 2026) : déclenche les reprises du registre
 * (`legal_schema()` : comptes annuels d'Asima 2023-2025, extrait KRS au PESEL masqué) puis montre
 * les documents de l'annexe 5 et les fichiers joints à son modèle — noms, taille, pages, joint ou
 * pas. Aucune donnée de candidat.
 *   php /dev/stdin
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
require_once "$api/lib/legal.php";
legal_schema();
echo 'Reprise comptes annuels : ' . (setting('legal_annexe5_2026_11') ?? '—') . ' · ' . (setting('legal_annexe5_2026_11_bilan') ?? '') . "\n";
echo 'Reprise extrait KRS     : ' . (setting('legal_krs_2026_11') ?? '—') . ' · ' . (setting('legal_krs_2026_11_bilan') ?? '') . "\n";
$pages = function (string $data): string {
    $f = tempnam(sys_get_temp_dir(), 'a5');
    file_put_contents($f, $data);
    $o = (string) shell_exec('pdfinfo ' . escapeshellarg($f) . ' 2>/dev/null');
    @unlink($f);
    return preg_match('/Pages:\s+(\d+)/', $o, $m) ? $m[1] . ' p.' : '? p.';
};
$pdo = db();
echo "\nDocuments du registre rattachés à l'annexe 5 :\n";
foreach ($pdo->query("SELECT id, nom, fichier_nom, taille, template_file_id, data FROM crm_legal_docs WHERE annexe_code = 'dip-annexe-5' ORDER BY id") as $r) {
    $d = (string) $r['data'];
    echo '  · #' . $r['id'] . ' ' . $r['nom'] . ' — ' . ($r['fichier_nom'] ?: 'aucun fichier') . ' · ' . round((int) $r['taille'] / 1024) . ' Ko · '
        . (str_starts_with($d, '%PDF-') ? $pages($d) : '—') . ' · ' . ((int) $r['template_file_id'] ? 'joint (pièce ' . $r['template_file_id'] . ')' : 'PAS joint') . "\n";
    if (str_starts_with($d, '%PDF-')) {
        $f = tempnam(sys_get_temp_dir(), 'a5');
        file_put_contents($f, $d);
        $t = (string) shell_exec('pdftotext ' . escapeshellarg($f) . ' - 2>/dev/null');
        @unlink($f);
        if (preg_match('/\b\d{11}\b/', $t) && str_contains($t, 'PESEL')) echo "    ⚠ un numéro à 11 chiffres figure près de « PESEL » dans ce fichier\n";
    }
}
echo "\nDocuments finances / société sans annexe du DIP :\n";
foreach ($pdo->query("SELECT id, nom FROM crm_legal_docs WHERE annexe_code IS NULL AND categorie IN ('finances','societe') ORDER BY id") as $r) echo '  · #' . $r['id'] . ' ' . $r['nom'] . "\n";
$tpl = (int) $pdo->query("SELECT id FROM crm_doc_templates WHERE code = 'dip-annexe-5' LIMIT 1")->fetchColumn();
echo "\nFichiers joints au modèle de l'annexe 5 (ceux qui partent avec le DIP, français) :\n";
foreach (template_annex_files($tpl, '', 'fr') as $p) {
    $d = (string) ($p['data'] ?? '');
    echo '  · ' . ($p['filename'] ?? '?') . ' · ' . round(strlen($d) / 1024) . ' Ko · ' . (str_starts_with($d, '%PDF-') ? $pages($d) : ($p['mime'] ?? '?')) . "\n";
}
