<?php
/**
 * Examens théoriques : version néerlandaise (néerlandais de Belgique) des 189 questions de la première banque
 * (client, 12 déc. 2026 : « traduis les 189 questions en néerlandais belge »). Envoyé par SSH sur stdin par le workflow
 * « Examens — néerlandais » ; $EXNL (le fichier tools/fixtures/examens-nl-2026-12.json) et $MODE sont posés devant.
 *
 * Les questions vivent dans le portail de formation (table for_exam_question, même base). Pour chaque question du
 * fichier, par son code : écrit SEULEMENT si le français en base est encore celui qui a été traduit (énoncé et
 * réponses, dans le même ordre) — une question retouchée depuis est sautée et nommée —, et ne remplit que les champs
 * NL VIDES (énoncé, chaque réponse, explication) : jamais par-dessus une traduction. Ni le statut, ni la version, ni
 * le français ne bougent. Mode « simulation » : rien n'est écrit.
 */
if (!isset($EXNL) || !is_array($EXNL)) { echo "Fichier des traductions absent.\n"; exit(1); }
$MODE = ($MODE ?? 'simulation') === 'ecrire' ? 'ecrire' : 'simulation';
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
require "$api/db.php";
$pdo = db();
$norm = fn ($t) => trim(preg_replace('/\s+/u', ' ', (string) $t));
$lire = $pdo->prepare('SELECT id, enonce_fr, enonce_nl, choix, explication_fr, explication_nl, statut FROM for_exam_question WHERE code = ?');
$maj = $pdo->prepare('UPDATE for_exam_question SET enonce_nl = ?, choix = ?, explication_nl = ?, maj_le = NOW(), maj_par = ? WHERE id = ? AND enonce_fr = ?');
$b = ['fichier' => count($EXNL), 'ecrites' => 0, 'dejaNl' => 0, 'absentes' => [], 'retouchees' => [], 'champs' => 0];
echo "Mode : $MODE\n";
if ($MODE === 'ecrire') $pdo->beginTransaction();
try {
    foreach ($EXNL as $q) {
        $lire->execute([$q['code']]);
        $r = $lire->fetch(PDO::FETCH_ASSOC);
        if (!$r) { $b['absentes'][] = $q['code']; continue; }
        $choix = json_decode((string) $r['choix'], true);
        $frBase = array_map(fn ($c) => $norm($c['fr'] ?? ''), (array) $choix);
        $frFich = array_map($norm, $q['fr']['choix']);
        if ($norm($r['enonce_fr']) !== $norm($q['fr']['q']) || $frBase !== $frFich || count($q['nl']['choix']) !== count($frBase)) {
            $b['retouchees'][] = $q['code'];
            continue;
        }
        $n = 0;
        $enNl = trim((string) $r['enonce_nl']);
        if ($enNl === '' && trim($q['nl']['q']) !== '') { $enNl = trim($q['nl']['q']); $n++; }
        foreach ($choix as $i => &$c) {
            if (trim((string) ($c['nl'] ?? '')) === '' && trim($q['nl']['choix'][$i]) !== '') { $c['nl'] = mb_substr(trim($q['nl']['choix'][$i]), 0, 500); $n++; }
        }
        unset($c);
        $exNl = trim((string) $r['explication_nl']);
        if ($exNl === '' && trim((string) $r['explication_fr']) !== '' && trim($q['nl']['expl']) !== '') { $exNl = trim($q['nl']['expl']); $n++; }
        if ($n === 0) { $b['dejaNl']++; continue; }
        $b['champs'] += $n;
        $b['ecrites']++;
        if ($MODE === 'ecrire') {
            $maj->execute([mb_substr($enNl, 0, 2000), json_encode($choix, JSON_UNESCAPED_UNICODE), mb_substr($exNl, 0, 2000), 'Traduction NL (12/12/2026)', $r['id'], $r['enonce_fr']]);
            if ($maj->rowCount() !== 1) throw new RuntimeException('écriture refusée pour ' . $q['code']);
        }
    }
    if ($MODE === 'ecrire') $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo 'ÉCHEC, rien n’est écrit : ' . $e->getMessage() . "\n";
    exit(1);
}
echo "Questions dans le fichier : {$b['fichier']}\n";
echo ($MODE === 'ecrire' ? 'Questions complétées' : 'Questions qui seraient complétées') . " : {$b['ecrites']} ({$b['champs']} champs)\n";
echo "Déjà complètes en NL : {$b['dejaNl']}\n";
echo 'Absentes de la base : ' . count($b['absentes']) . ($b['absentes'] ? ' — ' . implode(', ', $b['absentes']) : '') . "\n";
echo 'Français retouché depuis (sautées) : ' . count($b['retouchees']) . ($b['retouchees'] ? ' — ' . implode(', ', $b['retouchees']) : '') . "\n";
if ($MODE === 'ecrire') {
    $t = $pdo->query("SELECT COUNT(*) n, SUM(COALESCE(enonce_nl,'') = '') sans FROM for_exam_question")->fetch(PDO::FETCH_ASSOC);
    echo "Relu : {$t['n']} questions en base, énoncé sans NL : " . (int) $t['sans'] . "\n";
}
