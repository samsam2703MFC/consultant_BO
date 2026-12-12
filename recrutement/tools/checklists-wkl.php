<?php
/**
 * Portail de formation : créer les check-lists CHK-WKL-004 (« Checklist de fermeture quotidienne ») et CHK-WKL-005
 * (« Moments calmes à l'Atelier Halle ») — client, 12 déc. 2026 : « crée les check-lists CHK-WKL-004 et 005 dans le
 * portail ». Envoyé par SSH sur stdin par le workflow « Formation — check-lists CHK-WKL » ; $MODE est posé devant.
 *
 * Les deux check-lists sont déjà écrites (FR + NL) dans le dépôt du Cockpit : formation/data/formation/sops/ferm-quot.json
 * et calmes.json. La reprise du Cockpit (formation/src/sop.php, foImporter) ne tourne que sur une base vide : elles ne sont
 * jamais entrées dans for_sop. On charge le code DÉPLOYÉ du Cockpit et on refait EXACTEMENT sa reprise (mêmes fonctions,
 * mêmes colonnes), pour ces deux fichiers seulement, s'ils sont absents (id et code). Puis, pour les questions d'examen
 * validées qui les citent et n'ont pas encore d'empreinte de source, exPoserEmpreinte (le geste du portail) : la relecture
 * mensuelle les suivra. Une transaction ; « simulation » n'écrit rien.
 */
$MODE = ($MODE ?? 'simulation') === 'creer' ? 'creer' : 'simulation';
$racine = rtrim(getenv('COCKPIT_DIR') ?: '/var/www/consulant_bo', '/');
foreach (['shared/src/Db.php', 'shared/src/writes.php', 'formation/src/sop.php', 'formation/src/examens.php'] as $f) {
    if (!is_file("$racine/$f")) { echo "Code du Cockpit introuvable : $racine/$f\n"; exit(1); }
}
require "$racine/shared/src/Db.php";
require_once "$racine/shared/src/writes.php";
require_once "$racine/formation/src/sop.php";
require_once "$racine/formation/src/examens.php";
echo "Mode : $MODE\n";

$CIBLES = ['ferm-quot' => 'CHK-WKL-004', 'calmes' => 'CHK-WKL-005'];
$index = json_decode((string) @file_get_contents(foDataDir() . '/index.json'), true);
$ordre = is_array($index) && is_array($index['ordre'] ?? null) ? array_flip(array_map('strval', $index['ordre'])) : [];
$reprise = is_array($index) ? (string) ($index['reprise'] ?? '') : '';

// Ce que la reprise ferait d'autre (information seulement : rien n'est fait pour ces fichiers-là).
$absents = [];
foreach (glob(foDataDir() . '/sops/*.json') ?: [] as $f) {
    $j = json_decode((string) file_get_contents($f), true);
    $id = is_array($j) ? foId($j['id'] ?? null) : null;
    if ($id !== null && Db::row('SELECT id FROM for_sop WHERE id = ?', [$id]) === null) { $absents[] = $id . ' (' . ($j['code'] ?? '?') . ')'; }
}
echo 'SOP en base : ' . (int) (Db::row('SELECT COUNT(*) AS n FROM for_sop')['n'] ?? 0) . ' · fichiers du dépôt absents de la base : '
    . count($absents) . ($absents ? ' — ' . implode(', ', $absents) : '') . "\n";

$prets = [];
foreach ($CIBLES as $id => $code) {
    $f = foDataDir() . "/sops/$id.json";
    if (!is_file($f)) { echo "  $code : fichier $id.json absent du serveur\n"; continue; }
    $brut = (string) file_get_contents($f);
    $j = json_decode($brut, true);
    if (!is_array($j) || foId($j['id'] ?? null) !== $id || ($j['code'] ?? '') !== $code) { echo "  $code : fichier illisible ou inattendu\n"; continue; }
    $parId = Db::row('SELECT id, code, statut FROM for_sop WHERE id = ?', [$id]);
    $parCode = Db::row('SELECT id, code, statut FROM for_sop WHERE code = ?', [$code]);
    if ($parId !== null || $parCode !== null) {
        $x = $parId ?? $parCode;
        echo "  $code : déjà en base (id {$x['id']}, statut {$x['statut']}) — rien à créer\n";
        $s = Db::row('SELECT id, code, statut, version, version_revalider, maj_le, maj_par FROM for_sop WHERE id = ?', [$x['id']]);
        echo '     ligne : ' . json_encode($s, JSON_UNESCAPED_UNICODE) . "\n";
        foreach (Db::rows('SELECT version, LENGTH(contenu) AS l, publie_le, publie_par FROM for_sop_version WHERE sop_id = ? ORDER BY publie_le', [$x['id']]) as $v)
            echo '     version : ' . json_encode($v, JSON_UNESCAPED_UNICODE) . "\n";
        $t = exTexteSource('sop', $code);
        echo '     source lue par le portail (exTexteSource) : ' . ($t === null ? 'AUCUNE' : mb_strlen($t) . ' caractères') . "\n";
        continue;
    }
    $c = foContenu($j);
    $st = foStats($c);
    $lo = strtoupper((string) ($j['langue_origine'] ?? 'FR'));
    $lo = in_array($lo, ['FR', 'NL', 'FR-NL', 'NL-FR'], true) ? str_replace('NL-FR', 'FR-NL', $lo) : 'FR';
    $ver = foVersion((string) ($j['version'] ?? '1.0'));
    $statut = ($j['statut'] ?? null) === 'a_valider' ? 'a_valider' : 'publiee';
    $nlVides = 0; $fr = 0;
    $compter = function ($v) use (&$compter, &$nlVides, &$fr) {
        if (!is_array($v)) return;
        if (array_key_exists('fr', $v) && is_string($v['fr']) && trim($v['fr']) !== '') { $fr++; if (trim((string) ($v['nl'] ?? '')) === '') $nlVides++; }
        foreach ($v as $k => $x) if ($k !== 'fr' && $k !== 'nl') $compter($x);
    };
    $compter($c);
    echo "  $code ($id) : « " . $c['titre']['fr'] . " » / « " . $c['titre']['nl'] . " »\n";
    echo "     type " . foType($j['type'] ?? 'SOP') . " · dossier " . foDossier($j['dossier'] ?? '01') . " · poste " . foPoste($j['poste'] ?? 'vente')
        . " · moment " . (string) ($j['moment'] ?? '') . " · version $ver · langue d'origine $lo · statut $statut\n";
    echo "     sections " . count((array) ($c['sections'] ?? [])) . " · étapes {$st['etapes']} · photos {$st['photos']} · quiz " . count((array) ($c['quiz'] ?? []))
        . " · textes FR $fr (sans NL : $nlVides) · empreinte du fichier " . substr(sha1($brut), 0, 12) . "\n";
    $prets[$id] = [$j, $c, $st, $lo, $ver, $statut, $code];
}

$questions = Db::rows("SELECT id, code, statut, source_ref, source_empreinte FROM for_exam_question WHERE source_type = 'sop' AND source_ref IN ('CHK-WKL-004', 'CHK-WKL-005') ORDER BY code");
echo 'Questions d’examen qui les citent : ' . count($questions) . "\n";
foreach ($questions as $q) echo "   {$q['code']} · {$q['statut']} · {$q['source_ref']} · empreinte " . ($q['source_empreinte'] ? 'posée' : 'absente') . "\n";

if ($MODE !== 'creer') { echo "Simulation : rien n’est écrit.\n"; exit(0); }

$pdo = Db::pdo();
$pdo->beginTransaction();
try {
    $n = 0;
    foreach ($prets as $id => [$j, $c, $st, $lo, $ver, $statut, $code]) {
        $now = date('Y-m-d H:i:s');
        Db::exec('INSERT INTO for_sop (id, code, type, dossier, poste, moment, statut, version, version_revalider, langue_origine, trad_fr, trad_nl,
                    titre_fr, titre_nl, objectif_fr, objectif_nl, duree, nb_etapes, nb_photos, ordre, source, maj_le, maj_par)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $id, foCourt($j['code'] ?? null, 40), foType($j['type'] ?? 'SOP'), foDossier($j['dossier'] ?? '01'), foPoste($j['poste'] ?? 'vente'),
            foCourt($j['moment'] ?? null, 20), $statut, $ver, $ver, $lo,
            str_contains($lo, 'FR') ? 'origine' : 'a_relire', str_contains($lo, 'NL') ? 'origine' : 'a_relire',
            mb_substr($c['titre']['fr'] ?: $c['titre']['nl'], 0, 190), mb_substr($c['titre']['nl'], 0, 190), $c['objectif']['fr'], $c['objectif']['nl'],
            foCourt($c['duree'], 190), $st['etapes'], $st['photos'], (int) ($ordre[$id] ?? 900 + $n),
            isset($j['source']) ? json_encode($j['source'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, $now, 'Reprise du Drive']);
        Db::exec('INSERT INTO for_sop_version (sop_id, version, contenu, note, revalider, publie_le, publie_par) VALUES (?, ?, ?, ?, 0, ?, ?)',
            [$id, $ver, foJson($c), 'Reprise du Drive' . ($reprise !== '' ? ' (' . $reprise . ')' : ''), $now, 'Reprise du Drive']);
        $n++;
    }
    $poses = 0;
    foreach ($questions as $q) {
        if ($q['statut'] !== 'validee' || $q['source_empreinte']) continue;
        exPoserEmpreinte((int) $q['id']);
        $poses++;
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo 'ÉCHEC, rien n’est écrit : ' . $e->getMessage() . "\n";
    exit(1);
}
if ($n > 0) { try { journalAdd('Formation', 'Reprise', null, $n . ' check-list(s) CHK-WKL reprises du Drive et rangées dans nos bases (FR et NL)'); } catch (Throwable $e) { } }
echo "Check-lists créées : $n · empreintes de source posées : $poses\n";
foreach (Db::rows("SELECT s.id, s.code, s.statut, s.version, s.nb_etapes, (SELECT COUNT(*) FROM for_sop_version v WHERE v.sop_id = s.id) AS versions FROM for_sop s WHERE s.code IN ('CHK-WKL-004', 'CHK-WKL-005')") as $r)
    echo "   relu : {$r['code']} · {$r['id']} · {$r['statut']} · v{$r['version']} · {$r['nb_etapes']} étapes · {$r['versions']} version(s)\n";
foreach (Db::rows("SELECT code, source_empreinte FROM for_exam_question WHERE source_type = 'sop' AND source_ref IN ('CHK-WKL-004', 'CHK-WKL-005') ORDER BY code") as $q)
    echo "   relu : {$q['code']} · empreinte " . ($q['source_empreinte'] ? 'posée' : 'absente') . "\n";
