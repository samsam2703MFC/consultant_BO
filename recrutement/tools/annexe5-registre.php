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
// Le dossier d'un DIP précis (son n° retenu, `dip_numero`) : l'annexe 5 générée avec lui et les fichiers
// qui partent avec elle au téléchargement du dossier (lus à chaque téléchargement, dans SA langue).
$num = preg_replace('/[^A-Za-z0-9-]/', '', (string) (getenv('DIP_NUMERO') ?: ''));
if ($num !== '') {
    echo "\nDossier du DIP n° $num :\n";
    $q = $pdo->prepare("SELECT prospect FROM crm_doc_valeurs WHERE var_key = 'dip_numero' AND valeur = ? LIMIT 1");
    $q->execute([$num]);
    $p = $q->fetchColumn();
    if (!$p) { echo "  introuvable (aucun candidat n'a ce n° retenu)\n"; exit(0); }
    $d = $pdo->prepare("SELECT d.id, d.created_at, d.lang FROM crm_documents d JOIN crm_doc_templates t ON t.id = d.template_id WHERE d.prospect = ? AND t.code = ? ORDER BY d.id DESC LIMIT 1");
    foreach (['dip', 'dip-annexe-5'] as $code) {
        $d->execute([$p, $code]);
        $r = $d->fetch();
        echo '  · ' . $code . ' : ' . ($r ? 'document #' . $r['id'] . ' du ' . $r['created_at'] . ' (' . ($r['lang'] ?: 'fr') . ')' : 'pas généré') . "\n";
        if ($r && $code === 'dip-annexe-5') {
            foreach (template_annex_files($tpl, '', trim((string) $r['lang']) ?: 'fr') as $f) echo '      → joint au téléchargement : ' . ($f['filename'] ?? '?') . "\n";
        }
    }
    $v = $pdo->prepare("SELECT COUNT(*) FROM crm_documents WHERE prospect = ? AND piece IN ('dip-docusign','dip-remise')");
    try { $v->execute([$p]); echo '  · DIP verrouillé (DocuSign ou scan de remise déposé) : ' . ((int) $v->fetchColumn() ? 'oui' : 'non') . "\n"; } catch (Throwable $e) {}
}
// DIP v50 (réponse aux observations du candidat de Dour) : la mise à jour des modèles et sa reprise.
if (function_exists('crm_dip_maj')) {
    crm_dip_maj();
    echo "\nModèles du DIP : version " . (setting('dip_lib_version') ?? '?') . "\n";
    $mb = json_decode((string) setting('dip_maj_bilan'), true);
    foreach ((array) ($mb['modeles'] ?? []) as $k => $v) if ($v !== 'à jour') echo "  · $k : $v\n";
    echo 'Reprise v50 : ' . (setting('dip_v50_2026_11') ?? '—') . "\n  " . (setting('dip_v50_2026_11_bilan') ?? '') . "\n";
}
// Dour (DIP v50) : les conditions propres au lieu, et si le dernier DIP du dossier porte l'allègement de la
// redevance de marque (phrase lue dans le corps, jamais affiché).
echo "\nConditions du lieu « Dour » :\n";
foreach ($pdo->query("SELECT id, city, address FROM crm_cd_opportunities WHERE LOWER(TRIM(city)) = 'dour'") as $o) {
    echo '  Emplacement #' . $o['id'] . "\n";
    $q = $pdo->prepare("SELECT var_key, valeur FROM crm_doc_termes WHERE portee = ? ORDER BY var_key");
    $q->execute(['opp:' . (int) $o['id']]);
    foreach ($q->fetchAll() as $t) echo '    · ' . $t['var_key'] . ' = ' . mb_substr((string) $t['valeur'], 0, 90) . "\n";
}
if ($num !== '' && !empty($p)) {
    echo "\nTextes du dossier n° $num (tous les documents générés, le plus récent de chaque modèle) :\n";
    $d = $pdo->prepare("SELECT d.id, d.created_at, d.body, t.code FROM crm_documents d JOIN crm_doc_templates t ON t.id = d.template_id WHERE d.prospect = ? AND d.id IN (SELECT MAX(d2.id) FROM crm_documents d2 WHERE d2.prospect = ? GROUP BY d2.template_id) ORDER BY d.id");
    $d->execute([$p, $p]);
    foreach ($d->fetchAll() as $r) {
        $b = html_entity_decode(strip_tags((string) $r['body']), ENT_QUOTES, 'UTF-8');
        $m = [];
        foreach (['allègement marque' => 'premiers mois d’exploitation', 'conditions suspensives' => 'conditions suspensives', 'Asima sp. z o.o.' => 'Asima sp. z o.o.', 'garantie bancaire exigée' => 'garantie bancaire', 'visio 4.4.4' => '4.4.4', 'investissement 302.500' => '302.500', 'marketing 2,5 %' => '2,5 %'] as $k => $s) $m[] = $k . (mb_stripos($b, $s) !== false ? ' ✓' : ' —');
        echo '  · ' . $r['code'] . ' #' . $r['id'] . ' du ' . $r['created_at'] . ' : ' . implode(' · ', $m) . "\n";
    }
}
