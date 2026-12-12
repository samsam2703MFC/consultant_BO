<?php
/**
 * Portail de formation : les check-lists CHK-WKL-004 et CHK-WKL-005 (client, 12 déc. 2026 : « crée les check-lists
 * CHK-WKL-004 et 005 dans le portail »). Envoyé par SSH sur stdin par le workflow « Formation — check-lists CHK-WKL » ;
 * $MODE est posé devant.
 *
 * Relevé du 12/12/2026 : les deux check-lists EXISTENT déjà dans le portail (for_sop), renumérotées par le classement des
 * check-lists du Cockpit (shared/src/checklists_codes.php, « ex ») : CHK-WKL-004 = 1.4.01 (id ferm-quot, « Fermeture de la
 * boutique »), CHK-WKL-005 = 1.2.02 (id calmes, « Moments calmes »). Seules 5 questions d'examen citaient encore les
 * anciens codes : leur source était « introuvable » et la relecture mensuelle ne les suivait pas.
 *
 * Ce script les repointe comme le ferait l'éditeur du portail (formation/src/examens.php, enregistrement d'une question) :
 * source_ref = le nouveau code, source_lib = « Standard <code> — <titre> », le code cité dans l'explication FR et NL suit,
 * version inchangée (ni énoncé, ni réponses, ni « bloquante » ne changent), puis exPoserEmpreinte (le code DÉPLOYÉ du
 * Cockpit). Une transaction ; « simulation » n'écrit rien.
 */
$MODE = ($MODE ?? 'simulation') === 'repointer' ? 'repointer' : 'simulation';
$racine = rtrim(getenv('COCKPIT_DIR') ?: '/var/www/consulant_bo', '/');
foreach (['shared/src/Db.php', 'shared/src/writes.php', 'formation/src/sop.php', 'formation/src/examens.php'] as $f) {
    if (!is_file("$racine/$f")) { echo "Code du Cockpit introuvable : $racine/$f\n"; exit(1); }
}
require "$racine/shared/src/Db.php";
require_once "$racine/shared/src/writes.php";
require_once "$racine/formation/src/sop.php";
require_once "$racine/formation/src/examens.php";
echo "Mode : $MODE\n";

$ANCIENS = ['CHK-WKL-004' => 'ferm-quot', 'CHK-WKL-005' => 'calmes'];
$QUI = 'Siège — source repointée (12/12/2026)';
$cible = [];
foreach ($ANCIENS as $ancien => $id) {
    $s = Db::row('SELECT id, code, titre_fr, statut, version FROM for_sop WHERE id = ?', [$id]);
    if ($s === null || trim((string) $s['code']) === '') { echo "  $ancien : check-list $id introuvable dans le portail\n"; exit(1); }
    $t = exTexteSource('sop', (string) $s['code']);
    echo "  $ancien → {$s['code']} · « {$s['titre_fr']} » · {$s['statut']} v{$s['version']} · source lue : " . ($t === null ? 'AUCUNE' : mb_strlen($t) . ' caractères') . "\n";
    if ($t === null) { echo "  la source du nouveau code ne se lit pas : arrêt.\n"; exit(1); }
    $cible[$ancien] = $s;
}

$qs = Db::rows("SELECT * FROM for_exam_question WHERE source_type = 'sop' AND source_ref IN ('CHK-WKL-004', 'CHK-WKL-005') ORDER BY code");
echo 'Questions à repointer : ' . count($qs) . "\n";
$plan = [];
foreach ($qs as $q) {
    $s = $cible[$q['source_ref']];
    $lib = mb_substr('Standard ' . $s['code'] . ' — ' . $s['titre_fr'], 0, 190);
    $efr = str_replace($q['source_ref'], (string) $s['code'], (string) $q['explication_fr']);
    $enl = str_replace($q['source_ref'], (string) $s['code'], (string) $q['explication_nl']);
    echo "   {$q['code']} · {$q['statut']} v{$q['version']} · {$q['source_ref']} → {$s['code']} · libellé « {$q['source_lib']} » → « $lib »"
        . ' · explication FR ' . ($efr !== $q['explication_fr'] ? 'mise à jour' : 'inchangée') . ', NL ' . ($enl !== $q['explication_nl'] ? 'mise à jour' : 'inchangée') . "\n";
    $plan[] = [(int) $q['id'], (string) $s['code'], $lib, $efr, $enl, (string) $q['statut']];
}
if ($MODE !== 'repointer') { echo "Simulation : rien n’est écrit.\n"; exit(0); }

$pdo = Db::pdo();
$pdo->beginTransaction();
try {
    foreach ($plan as [$id, $code, $lib, $efr, $enl, $statut]) {
        Db::exec("UPDATE for_exam_question SET source_ref = ?, source_lib = ?, explication_fr = ?, explication_nl = ?, maj_le = NOW(), maj_par = ?
                  WHERE id = ? AND source_type = 'sop' AND source_ref IN ('CHK-WKL-004', 'CHK-WKL-005')", [$code, $lib, $efr, $enl, $QUI, $id]);
        if ($statut === 'validee') exPoserEmpreinte($id);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo 'ÉCHEC, rien n’est écrit : ' . $e->getMessage() . "\n";
    exit(1);
}
foreach (Db::rows('SELECT code, statut, version, source_ref, source_empreinte FROM for_exam_question WHERE id IN (' . implode(',', array_map(static fn ($p) => $p[0], $plan) ?: [0]) . ') ORDER BY code') as $q)
    echo "   relu : {$q['code']} · {$q['statut']} v{$q['version']} · {$q['source_ref']} · empreinte " . ($q['source_empreinte'] ? 'posée' : 'absente') . "\n";
echo 'Encore aux anciens codes : ' . (int) (Db::row("SELECT COUNT(*) AS n FROM for_exam_question WHERE source_ref IN ('CHK-WKL-004', 'CHK-WKL-005')")['n'] ?? 0) . "\n";
