<?php
/**
 * Contrôle page par page du DERNIER DIP généré (client, 5 nov. 2026 : « une page corrompue dans le
 * téléchargement du DIP »), avec le code déployé — LECTURE SEULE, rien n'est écrit en base.
 * Le dossier est assemblé comme au téléchargement (docpdf_dossier : DIP, annexes, fichiers joints) ;
 * chaque fichier joint est contrôlé à part, puis le fichier final. Aucun nom de candidat affiché.
 *   php /dev/stdin
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
if (!function_exists('docpdf_controle')) { echo "docpdf_controle absent : le code déployé n'a pas le double contrôle.\n"; exit(1); }
$pdo = db();
$dip = $pdo->query("SELECT d.id, d.template_id, d.prospect, d.stage_label, d.created_at FROM crm_documents d JOIN crm_doc_templates t ON t.id = d.template_id
                    WHERE t.code = 'dip' AND (d.file_path IS NULL OR d.file_path = '') ORDER BY d.id DESC LIMIT 1")->fetch();
if (!$dip) { echo "Aucun DIP généré.\n"; exit(0); }
echo 'Dernier DIP : document #' . $dip['id'] . ' · généré le ' . $dip['created_at'] . "\n";
$st = $pdo->prepare("SELECT d.id, t.code, t.annexe_no FROM crm_documents d JOIN crm_doc_templates t ON t.id = d.template_id
                     WHERE d.prospect = ? AND t.annexe_de = ? AND d.created_at BETWEEN ? AND DATE_ADD(?, INTERVAL 10 MINUTE) AND d.id > ?
                     ORDER BY t.annexe_no, d.id");
$st->execute([$dip['prospect'], $dip['template_id'], $dip['created_at'], $dip['created_at'], $dip['id']]);
$ids = [(int) $dip['id']];
$vu = [];
foreach ($st->fetchAll() as $a) { if (isset($vu[$a['code']])) continue; $vu[$a['code']] = 1; $ids[] = (int) $a['id']; }
echo 'Documents du dossier : ' . count($ids) . "\n";
$colLang = in_array('lang', array_column($pdo->query('SHOW COLUMNS FROM crm_documents')->fetchAll(), 'Field'), true) ? ', lang' : '';
$q = $pdo->prepare("SELECT id, name, body, file_path, template_id, prospect$colLang FROM crm_documents WHERE id = ?");
$docs = [];
foreach ($ids as $id) { $q->execute([$id]); $docs[] = $q->fetch(); }
// Les fichiers joints, un par un (noms des fichiers du registre : pas de donnée de candidat).
echo "\nFichiers joints :\n";
foreach ($docs as $d) {
    $tpl = (int) $d['template_id'];
    foreach (template_annex_files($tpl, '', trim((string) ($d['lang'] ?? '')) ?: 'fr') as $p) {
        $data = (string) ($p['data'] ?? '');
        if (!str_starts_with($data, '%PDF-')) { echo '  · ' . ($p['filename'] ?? '?') . " : image ou autre (" . ($p['mime'] ?? '?') . ")\n"; continue; }
        $c = docpdf_controle($data, true);
        echo '  · ' . ($p['filename'] ?? '?') . ' : ' . $c['pages'] . ' p. · ' . ($c['ok'] ? 'OK' : 'ABÎMÉ — pages ' . implode(',', $c['abimees']) . ' — ' . $c['err']) . "\n";
    }
}
$t = microtime(true);
$err = null; $info = [];
$pdf = docpdf_dossier($docs, $err, $info);
printf("\nDossier assemblé : %s en %.1f s\n", $pdf === null ? 'ÉCHEC ' . $err : (strlen($pdf) >> 10) . ' Ko', microtime(true) - $t);
foreach (['pieces' => 'Joints', 'reparees' => 'Réparés', 'manquees' => 'Retirés / manquants'] as $k => $l) {
    if (!empty($info[$k])) echo "  $l : " . implode(' · ', $info[$k]) . "\n";
}
if (!empty($info['controle'])) echo '  Contrôle : ' . $info['controle'] . "\n";
if ($pdf !== null) {
    $c = docpdf_controle($pdf, true);
    echo '  Contrôle final : ' . $c['pages'] . ' pages · ' . ($c['ok'] ? 'chaque page se dessine' : 'ABÎMÉ — pages ' . implode(',', $c['abimees']) . ' — ' . $c['err']) . "\n";
}
