<?php
declare(strict_types=1);

/*
 * Collations de la base (client, 7 nov. 2026 : « on passe aux collations de la base »).
 *
 * La production mêle deux collations dans les tables du CRM : la plupart suivent celle
 * de la base (utf8mb4_0900_ai_ci, MySQL 8), une partie a été créée en utf8mb4_unicode_ci
 * (anciens fichiers SQL, quelques CREATE TABLE qui l'imposaient). Comparer une colonne de
 * l'une à une colonne de l'autre (jointure, IN (SELECT …)) répond « Illegal mix of
 * collations » ; et la règle des espaces finaux diffère (PAD SPACE / NO PAD).
 *
 * Ce script ramène chaque table crm_ — et chacune de ses colonnes de texte — à la
 * collation PAR DÉFAUT DE LA BASE (@@collation_database), rien d'autre :
 *   simulation (défaut) : inventaire, LECTURE SEULE — collations par préfixe, tables et
 *     colonnes à convertir, taille, clés uniques, clés étrangères, vues ; doublons qu'une
 *     clé unique rencontrerait APRÈS conversion (comptés, jamais montrés).
 *   convertir : la structure de chaque table est sauvegardée (SHOW CREATE TABLE, dans
 *     ~/sauvegardes/), puis ALTER TABLE … CONVERT TO CHARACTER SET utf8mb4 COLLATE <cible>,
 *     table par table, et relue.
 * Une table n'est PAS touchée (dit) quand : une clé unique aurait des doublons, une colonne
 * est binaire (_bin) ou d'un autre jeu de caractères (sens voulu, à traiter à part), ou une
 * clé étrangère la lie à une table bloquée. Les tables des autres portails (ceo_, mar_,
 * erp_…) ne sont jamais touchées : leurs collations sont seulement comptées.
 * Aucune donnée de personne n'est lue ni écrite dans le journal.
 *
 * GitHub : workflow « Collations de la base » (collations.yml), le script part par stdin.
 * Essai local : CRM_CONFIG=<config.local.php> php tools/collations.php simulation
 */

$mode = ($argv[1] ?? 'simulation') === 'convertir' ? 'convertir' : 'simulation';

$cfg = @include (getenv('CRM_CONFIG') ?: '/var/www/crm/public/api/config.local.php');
$d = is_array($cfg) ? ($cfg['db'] ?? $cfg) : null;
if (!is_array($d) || empty($d['name'])) { echo "config.local.php illisible : rien fait.\n"; exit(1); }
try {
    $pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $d['host'] ?? 'localhost', $d['port'] ?? '3306', $d['name']),
        (string) ($d['user'] ?? ''), (string) ($d['pass'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (Throwable $e) { echo "Base injoignable : rien fait.\n"; exit(1); }

$q = fn(string $sql, array $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s; })();
$cible = (string) $pdo->query('SELECT @@collation_database')->fetchColumn();
echo 'Moteur : ' . $pdo->query('SELECT VERSION()')->fetchColumn() . " · collation de la base (la cible) : $cible\n";
echo "Mode : $mode\n\n";
if (!str_starts_with($cible, 'utf8mb4_')) { echo "La base n'est pas en utf8mb4 : rien fait.\n"; exit(1); }

// 1. Toutes les tables, par préfixe (comptes seulement).
echo "Collations des tables, par préfixe :\n";
$parPrefixe = $collDe = [];
foreach ($pdo->query("SELECT TABLE_NAME t, TABLE_COLLATION c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'") as $r) {
    $collDe[(string) $r['t']] = (string) $r['c'];
    $p = preg_match('/^([a-z]+)_/', (string) $r['t'], $m) ? $m[1] . '_' : '(autre)';
    $parPrefixe[$p][(string) $r['c']] = ($parPrefixe[$p][(string) $r['c']] ?? 0) + 1;
}
ksort($parPrefixe);
foreach ($parPrefixe as $p => $cs) { arsort($cs); echo sprintf("  %-10s %s\n", $p, implode(' · ', array_map(fn($c, $n) => "$c : $n", array_keys($cs), $cs))); }
echo "\n";

// 2. Les tables crm_ dont la table OU une colonne de texte n'est pas à la cible.
$tables = [];
foreach ($q("SELECT TABLE_NAME t, TABLE_COLLATION c, TABLE_ROWS n, ROUND((DATA_LENGTH + INDEX_LENGTH) / 1048576, 1) mo
             FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME LIKE 'crm\\_%' ORDER BY TABLE_NAME") as $r) {
    $tables[(string) $r['t']] = ['coll' => (string) $r['c'], 'lignes' => (int) $r['n'], 'mo' => (float) $r['mo'], 'cols' => [], 'bloque' => []];
}
foreach ($q("SELECT TABLE_NAME t, COLUMN_NAME c, CHARACTER_SET_NAME j, COLLATION_NAME k FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'crm\\_%' AND COLLATION_NAME IS NOT NULL") as $r) {
    $t = (string) $r['t'];
    if (!isset($tables[$t]) || $r['k'] === $cible) continue;
    $tables[$t]['cols'][(string) $r['c']] = (string) $r['k'];
    if ($r['j'] !== 'utf8mb4') $tables[$t]['bloque'][] = "colonne {$r['c']} en {$r['j']}";
    elseif (str_ends_with((string) $r['k'], '_bin')) $tables[$t]['bloque'][] = "colonne {$r['c']} binaire ({$r['k']})";
}
$aFaire = array_filter($tables, fn($t) => $t['coll'] !== $cible || $t['cols']);
if (!$aFaire) { echo "Toutes les tables crm_ et leurs colonnes sont déjà en $cible : rien à faire.\n"; exit(0); }

// 3. Clés uniques : doublons après conversion (comptés seulement).
$uniques = [];
foreach ($q("SELECT s.TABLE_NAME t, s.INDEX_NAME i, s.COLUMN_NAME c, s.SEQ_IN_INDEX o, s.SUB_PART p, c.COLLATION_NAME k
             FROM information_schema.STATISTICS s JOIN information_schema.COLUMNS c
               ON c.TABLE_SCHEMA = s.TABLE_SCHEMA AND c.TABLE_NAME = s.TABLE_NAME AND c.COLUMN_NAME = s.COLUMN_NAME
             WHERE s.TABLE_SCHEMA = DATABASE() AND s.NON_UNIQUE = 0 AND s.TABLE_NAME LIKE 'crm\\_%' ORDER BY s.TABLE_NAME, s.INDEX_NAME, s.SEQ_IN_INDEX") as $r) {
    if (!isset($aFaire[(string) $r['t']])) continue;
    $uniques[(string) $r['t']][(string) $r['i']][] = $r;
}
foreach ($uniques as $t => $idx) {
    foreach ($idx as $nom => $cols) {
        if (!array_filter($cols, fn($c) => $c['k'] !== null)) continue;   // clé sans texte : rien ne change
        $expr = array_map(function ($c) use ($cible) {
            $e = '`' . $c['c'] . '`';
            if ($c['p']) $e = "LEFT($e, " . (int) $c['p'] . ')';
            return $c['k'] !== null ? "$e COLLATE $cible" : $e;
        }, $cols);
        try {
            $n = (int) $pdo->query("SELECT COUNT(*) FROM (SELECT 1 FROM `$t` GROUP BY " . implode(', ', $expr) . ' HAVING COUNT(*) > 1) x')->fetchColumn();
            if ($n > 0) $aFaire[$t]['bloque'][] = "clé unique $nom : $n groupe(s) en double après conversion";
            $aFaire[$t]['uniques'][] = $nom;
        } catch (Throwable $e) { $aFaire[$t]['bloque'][] = "clé unique $nom illisible (" . substr($e->getMessage(), 0, 120) . ')'; }
    }
}

// 4. Clés étrangères (dans les deux sens) et vues qui citent ces tables.
$fks = $q("SELECT TABLE_NAME t, REFERENCED_TABLE_NAME r, CONSTRAINT_NAME n FROM information_schema.KEY_COLUMN_USAGE
           WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll();
$vues = $pdo->query('SELECT TABLE_NAME, VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE()')->fetchAll();
// Une table liée par une clé étrangère à une table bloquée (ou d'un autre portail) reste aussi telle quelle.
for ($tour = 0; $tour < 5; $tour++) {
    foreach ($fks as $f) {
        foreach ([[$f['t'], $f['r']], [$f['r'], $f['t']]] as [$a, $b]) {
            if (!isset($aFaire[$a]) || $aFaire[$a]['bloque']) continue;
            $autreBloquee = isset($aFaire[$b]) ? (bool) $aFaire[$b]['bloque'] : (($collDe[$b] ?? $cible) !== $cible);
            if ($autreBloquee) $aFaire[$a]['bloque'][] = "clé étrangère {$f['n']} vers $b, qui ne change pas";
        }
    }
}

echo count($aFaire) . " table(s) crm_ à ramener en $cible :\n";
$total = 0.0;
foreach ($aFaire as $t => $i) {
    $total += $i['mo'];
    $vs = array_values(array_map(fn($v) => $v['TABLE_NAME'], array_filter($vues, fn($v) => preg_match('/`?' . preg_quote($t, '/') . '`?(?![A-Za-z0-9_])/', (string) $v['VIEW_DEFINITION']))));
    $lie = array_values(array_unique(array_merge(array_column(array_filter($fks, fn($f) => $f['t'] === $t), 'r'), array_column(array_filter($fks, fn($f) => $f['r'] === $t), 't'))));
    $colsAutres = array_count_values($i['cols']);
    echo sprintf("  %-32s table %-20s ~%6d lignes %6.1f Mo · %d colonne(s) %s%s%s%s%s\n", $t, $i['coll'], $i['lignes'], $i['mo'], count($i['cols']),
        $colsAutres ? '(' . implode(', ', array_map(fn($k, $n) => "$n en $k", array_keys($colsAutres), $colsAutres)) . ')' : '',
        !empty($i['uniques']) ? ' · clés uniques : ' . implode(', ', $i['uniques']) : '',
        $lie ? ' · clés étrangères avec : ' . implode(', ', $lie) : '',
        $vs ? ' · vues : ' . implode(', ', $vs) : '',
        $i['bloque'] ? "\n      ⚠ GARDÉE TELLE QUELLE : " . implode(' ; ', $i['bloque']) : '');
}
printf("  Total : %.1f Mo à réécrire.\n\n", $total);

if ($mode !== 'convertir') { echo "Simulation : rien n'a été modifié.\n"; exit(0); }

// 5. Conversion.
if ((int) $pdo->query("SELECT GET_LOCK('crm_collations_2026_11', 5)")->fetchColumn() !== 1) { echo "Une autre conversion tourne : rien fait.\n"; exit(1); }
$dir = rtrim((string) (getenv('HOME') ?: '/tmp'), '/') . '/sauvegardes';
if (!is_dir($dir) && !@mkdir($dir, 0700, true)) { echo "Dossier $dir impossible à créer : rien fait.\n"; exit(1); }
$fichier = $dir . '/collations-structure-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.sql';
$sauve = "-- Structure des tables crm_ AVANT le passage en $cible — " . date('c') . "\n-- (les données ne changent pas : une conversion utf8mb4 → utf8mb4 ne réécrit que la collation)\n\n";
foreach ($aFaire as $t => $i) {
    if ($i['bloque']) continue;
    $sauve .= $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1] . ";\n\n";
}
if (@file_put_contents($fichier, $sauve) === false) { echo "Sauvegarde de la structure impossible : rien fait.\n"; exit(1); }
@chmod($fichier, 0600);
echo "Structure d'avant sauvegardée : $fichier\n";

$pdo->exec('SET SESSION FOREIGN_KEY_CHECKS = 0');
$ok = $ko = $garde = 0;
foreach ($aFaire as $t => $i) {
    if ($i['bloque']) { $garde++; echo "  $t : gardée telle quelle.\n"; continue; }
    $t0 = microtime(true);
    try {
        $pdo->exec("ALTER TABLE `$t` CONVERT TO CHARACTER SET utf8mb4 COLLATE $cible");
        $reste = (int) $q("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME IS NOT NULL AND COLLATION_NAME <> ?", [$t, $cible])->fetchColumn();
        $tc = (string) $q('SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t])->fetchColumn();
        if ($reste === 0 && $tc === $cible) { $ok++; printf("  %s : ✓ %.1f s\n", $t, microtime(true) - $t0); }
        else { $ko++; echo "  $t : ⚠ relue : table $tc, $reste colonne(s) encore autrement.\n"; }
    } catch (Throwable $e) { $ko++; echo "  $t : ✗ " . substr($e->getMessage(), 0, 200) . "\n"; }
}
$pdo->exec('SET SESSION FOREIGN_KEY_CHECKS = 1');
$bilan = ['le' => date('c'), 'cible' => $cible, 'converties' => $ok, 'echecs' => $ko, 'gardees' => $garde, 'sauvegarde' => basename($fichier)];
try { $q('INSERT INTO crm_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)', ['collations_2026_11_bilan', json_encode($bilan, JSON_UNESCAPED_UNICODE)]); } catch (Throwable $e) {}
$pdo->query("SELECT RELEASE_LOCK('crm_collations_2026_11')");
echo "\nBilan : $ok convertie(s), $ko échec(s), $garde gardée(s) telle(s) quelle(s).\n";
exit($ko ? 1 : 0);
