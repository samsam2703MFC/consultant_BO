<?php
/**
 * Supports de formation : qu'est-ce qui a sa version néerlandaise ? (client, 12 déc. 2026 : « est-ce que tous les
 * manuels et autres matériaux de formation sont traduits ? ») — LECTURE SEULE, aucune donnée personnelle (jamais
 * « maj_par », jamais un candidat). Envoyé par SSH sur stdin par le workflow « Formation — langues ».
 *
 * A. Portail de formation (tables for_* du Cockpit, même base) : standards / SOP (titre, objectif, étapes, quiz de la
 *    version en vigueur), référentiel (domaines, sous-catégories), blocs et compétences des guides, Guide pré-ouverture,
 *    médiathèque, examens théoriques.
 * B. CRM : textes du référentiel restés en français dans les guides NL (doc_nl_manquants), modèles des deux guides
 *    (version NL), intitulés du countdown.
 *   php /dev/stdin
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
if (!is_file("$api/index.php")) { echo "API du CRM introuvable ($api).\n"; exit(1); }
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
foreach (['formation', 'guides', 'countdown'] as $f) if (is_file("$api/lib/$f.php")) require_once "$api/lib/$f.php";
$pdo = db();
$court = fn ($t, int $n = 110) => mb_strlen((string) $t) > $n ? mb_substr((string) $t, 0, $n - 1) . '…' : (string) $t;
$vide = fn ($v) => trim((string) $v) === '';
$essai = function (string $nom, callable $f) { try { $f(); } catch (Throwable $e) { echo "  ($nom illisible : " . mb_substr($e->getMessage(), 0, 160) . ")\n"; } };
$liste = function (array $l, int $max = 40) use ($court) {
    foreach (array_slice($l, 0, $max) as $x) echo '     · ' . $court($x) . "\n";
    if (count($l) > $max) echo '     · … et ' . (count($l) - $max) . " autre(s)\n";
};
// Toute paire {fr, nl} d'un contenu JSON : [total, sans NL]
$paires = function ($v, array &$n) use (&$paires) {
    if (!is_array($v)) return;
    if (array_key_exists('fr', $v) && array_key_exists('nl', $v)) {
        if (is_array($v['fr'])) {
            foreach ($v['fr'] as $i => $fr) { if (trim((string) $fr) === '') continue; $n[0]++; if (trim((string) ($v['nl'][$i] ?? '')) === '') $n[1]++; }
        } elseif (is_scalar($v['fr']) && trim((string) $v['fr']) !== '') {
            $n[0]++; if (!is_scalar($v['nl']) || trim((string) $v['nl']) === '') $n[1]++;
        }
        return;
    }
    foreach ($v as $x) $paires($x, $n);
};

echo "=== A. PORTAIL DE FORMATION (Cockpit) ===\n\n";

echo "1. Standards / SOP (Manuel du réseau)\n";
$essai('for_sop', function () use ($pdo, $vide, $paires, $liste) {
    $rows = $pdo->query("SELECT id, code, statut, version, trad_nl, titre_fr, titre_nl, objectif_fr, objectif_nl FROM for_sop ORDER BY dossier, ordre")->fetchAll(PDO::FETCH_ASSOC);
    $parStatut = []; $trad = []; $sansTitre = []; $sansObj = 0; $etapes = [0, 0]; $sopIncomplets = [];
    $v = $pdo->prepare('SELECT contenu FROM for_sop_version WHERE sop_id = ? AND version = ?');
    foreach ($rows as $r) {
        $parStatut[$r['statut']] = ($parStatut[$r['statut']] ?? 0) + 1;
        if ($r['statut'] === 'archivee' || $r['statut'] === 'archive') continue;
        $trad[$r['trad_nl']] = ($trad[$r['trad_nl']] ?? 0) + 1;
        if ($vide($r['titre_nl'])) $sansTitre[] = ($r['code'] ?: $r['id']) . ' — ' . $r['titre_fr'];
        if (!$vide($r['objectif_fr']) && $vide($r['objectif_nl'])) $sansObj++;
        $v->execute([$r['id'], $r['version']]);
        $c = json_decode((string) ($v->fetchColumn() ?: ''), true);
        if (is_array($c)) {
            $n = [0, 0]; $paires($c, $n);
            $etapes[0] += $n[0]; $etapes[1] += $n[1];
            if ($n[1] > 0) $sopIncomplets[] = ($r['code'] ?: $r['id']) . ' — ' . $r['titre_fr'] . "  ({$n[1]} texte(s) sur {$n[0]} sans NL)";
        }
    }
    echo '   ' . count($rows) . ' standard(s) · statuts : ' . json_encode($parStatut, JSON_UNESCAPED_UNICODE) . "\n";
    echo '   état de la traduction NL (hors archivés) : ' . json_encode($trad, JSON_UNESCAPED_UNICODE) . "\n";
    echo '   titre sans NL : ' . count($sansTitre) . " · objectif sans NL : $sansObj\n";
    echo "   contenu de la version en vigueur (titres, étapes, quiz) : {$etapes[0]} texte(s), {$etapes[1]} sans NL\n";
    if ($sansTitre) { echo "   standards sans titre NL :\n"; $liste($sansTitre); }
    if ($sopIncomplets) { echo "   standards dont le contenu n'est pas complet en NL :\n"; $liste($sopIncomplets); }
});

echo "\n2. Référentiel (domaines et sous-catégories)\n";
$essai('for_ref_domaine', function () use ($pdo, $liste) {
    foreach (['for_ref_domaine' => 'domaines', 'for_ref_souscat' => 'sous-catégories'] as $t => $nom) {
        $r = $pdo->query("SELECT COUNT(*) n, SUM(nl = '') sans, SUM(nl <> '' AND nl_relu = 0) arelire FROM $t")->fetch(PDO::FETCH_ASSOC);
        echo "   $nom : {$r['n']} · sans NL : " . (int) $r['sans'] . ' · NL pas relu : ' . (int) $r['arelire'] . "\n";
        $l = $pdo->query("SELECT fr FROM $t WHERE nl = ''")->fetchAll(PDO::FETCH_COLUMN);
        if ($l) $liste($l, 20);
    }
});

echo "\n3. Guide des formations et compétences (blocs et compétences)\n";
$essai('for_ref_bloc', function () use ($pdo, $liste) {
    $b = $pdo->query("SELECT COUNT(*) n, SUM(nl = '') sans, SUM(role <> '' AND role_nl = '') roles FROM for_ref_bloc")->fetch(PDO::FETCH_ASSOC);
    echo "   blocs : {$b['n']} · nom sans NL : " . (int) $b['sans'] . ' · rôle sans NL : ' . (int) $b['roles'] . "\n";
    $i = $pdo->query("SELECT COUNT(*) n, SUM(nl = '') nom, SUM(COALESCE(dfr,'') <> '' AND COALESCE(dnl,'') = '') descr,
        SUM(COALESCE(critere_fr,'') <> '' AND COALESCE(critere_nl,'') = '') crit,
        SUM(COALESCE(critere_fr,'') = '' AND COALESCE(critere_prop_fr,'') <> '' AND COALESCE(critere_prop_nl,'') = '') prop FROM for_ref_item")->fetch(PDO::FETCH_ASSOC);
    echo "   compétences : {$i['n']} · nom sans NL : " . (int) $i['nom'] . ' · description sans NL : ' . (int) $i['descr']
        . ' · « Réussi si… » sans NL : ' . (int) $i['crit'] . ' · critère proposé sans NL : ' . (int) $i['prop'] . "\n";
    $l = $pdo->query("SELECT CONCAT(id, ' — ', fr) FROM for_ref_item WHERE nl = '' OR (COALESCE(dfr,'') <> '' AND COALESCE(dnl,'') = '') OR (COALESCE(critere_fr,'') <> '' AND COALESCE(critere_nl,'') = '') ORDER BY bloc, rang")->fetchAll(PDO::FETCH_COLUMN);
    if ($l) { echo "   compétences incomplètes en NL :\n"; $liste($l, 30); }
});

echo "\n4. Guide pré-ouverture (sections et points)\n";
$essai('for_ref_po_section', function () use ($pdo, $liste) {
    $s = $pdo->query("SELECT COUNT(*) n, SUM(nl = '') sans, SUM(COALESCE(intro_fr,'') <> '' AND COALESCE(intro_nl,'') = '') intro FROM for_ref_po_section")->fetch(PDO::FETCH_ASSOC);
    $p = $pdo->query("SELECT COUNT(*) n, SUM(nl = '') sans, SUM(preuve_fr <> '' AND preuve_nl = '') preuve FROM for_ref_po_point")->fetch(PDO::FETCH_ASSOC);
    echo "   sections : {$s['n']} · sans NL : " . (int) $s['sans'] . ' · introduction sans NL : ' . (int) $s['intro'] . "\n";
    echo "   points : {$p['n']} · sans NL : " . (int) $p['sans'] . ' · preuve sans NL : ' . (int) $p['preuve'] . "\n";
    $l = $pdo->query("SELECT fr FROM for_ref_po_point WHERE nl = '' OR (preuve_fr <> '' AND preuve_nl = '')")->fetchAll(PDO::FETCH_COLUMN);
    if ($l) $liste($l, 20);
});

echo "\n5. Médiathèque (vidéos publiées)\n";
$essai('for_mediatheque_video', function () use ($pdo, $liste) {
    $m = $pdo->query("SELECT COUNT(*) n, SUM(titre_nl = '') titre, SUM(COALESCE(resume,'') <> '' AND COALESCE(resume_nl,'') = '') resume FROM for_mediatheque_video WHERE publie = 1")->fetch(PDO::FETCH_ASSOC);
    echo "   vidéos : {$m['n']} · titre sans NL : " . (int) $m['titre'] . ' · résumé sans NL : ' . (int) $m['resume'] . "\n";
    $l = $pdo->query("SELECT CONCAT(collection, ' — ', titre) FROM for_mediatheque_video WHERE publie = 1 AND titre_nl = ''")->fetchAll(PDO::FETCH_COLUMN);
    if ($l) $liste($l, 20);
    echo "   (la vidéo elle-même — sa bande son, ses sous-titres — n'est pas vérifiable ici)\n";
});

echo "\n6. Examens théoriques\n";
$essai('for_exam_question', function () use ($pdo, $vide) {
    $t = $pdo->query("SELECT COUNT(*) n, SUM(nom_nl = '') sans FROM for_exam_theme")->fetch(PDO::FETCH_ASSOC);
    echo "   thèmes : {$t['n']} · nom sans NL : " . (int) $t['sans'] . "\n";
    $par = [];
    foreach ($pdo->query('SELECT theme, statut, enonce_nl, explication_fr, explication_nl, choix FROM for_exam_question') as $q) {
        $k = $q['statut'];
        $par[$k] ??= ['n' => 0, 'complete' => 0, 'enonce' => 0, 'expl' => 0, 'choix' => 0];
        $par[$k]['n']++;
        $e = $vide($q['enonce_nl']); $x = !$vide($q['explication_fr']) && $vide($q['explication_nl']);
        $c = false; foreach ((array) json_decode((string) $q['choix'], true) as $ch) if (!$vide($ch['fr'] ?? '') && $vide($ch['nl'] ?? '')) $c = true;
        if ($e) $par[$k]['enonce']++; if ($x) $par[$k]['expl']++; if ($c) $par[$k]['choix']++;
        if (!$e && !$x && !$c) $par[$k]['complete']++;
    }
    foreach ($par as $s => $p) echo "   questions « $s » : {$p['n']} · complètes en NL : {$p['complete']} · énoncé sans NL : {$p['enonce']} · réponses sans NL : {$p['choix']} · explication sans NL : {$p['expl']}\n";
});

echo "\n=== B. CRM ===\n\n";

echo "7. Textes du référentiel restés en français dans les guides NL générés\n";
$essai('doc_nl_manquants', function () use ($liste) {
    $m1 = []; $m2 = [];
    try { $r = fmt_referentiel(); $m1 = (array) ($r['manquantsNl'] ?? []); echo '   référentiel lu : ' . json_encode($r['source'] ?? '?', JSON_UNESCAPED_UNICODE) . "\n"; } catch (Throwable $e) { echo '   formation : ' . $e->getMessage() . "\n"; }
    try { $g = gd_html('', 'nl'); $m2 = (array) ($g['manquants'] ?? []); } catch (Throwable $e) { echo '   guides : ' . $e->getMessage() . "\n"; }
    $tous = array_values(array_unique(array_merge($m1, $m2)));
    echo '   ' . count($tous) . " texte(s) (Guide des formations : catalogue, compétences, plans, évaluations TF Buddy, qui forme quoi ; Guide pré-ouverture : calendrier, fidélité)\n";
    if ($tous) $liste($tous, 60);
});

echo "\n8. Modèles des guides (version NL du texte)\n";
$essai('crm_doc_templates', function () use ($pdo) {
    foreach ($pdo->query("SELECT code, name, active, CHAR_LENGTH(COALESCE(body,'')) fr, CHAR_LENGTH(COALESCE(body_nl,'')) nl FROM crm_doc_templates WHERE code LIKE 'guide-%' ORDER BY code") as $t)
        echo '   ' . str_pad($t['code'], 34) . ($t['active'] ? '' : '(inactif) ') . "FR {$t['fr']} car. · NL " . ($t['nl'] > 0 ? "{$t['nl']} car." : 'ABSENT') . "\n";
});

echo "\n9. Countdown : intitulés sans néerlandais\n";
$essai('countdown', function () use ($pdo, $liste) {
    $titres = [];
    foreach ($pdo->query('SELECT DISTINCT titre FROM crm_cdn_modele') as $x) $titres[trim((string) $x['titre'])] = 1;
    if (function_exists('doc_nl_charger')) doc_nl_charger(array_keys($titres));
    $sans = array_values(array_filter(array_keys($titres), fn ($t) => $t !== '' && (($GLOBALS['doc_nl_cache'][$t] ?? null) === null)));
    echo '   modèle : ' . count($titres) . ' intitulé(s), ' . count($sans) . " sans NL\n";
    if ($sans) $liste($sans, 20);
});
echo "\nFin.\n";
