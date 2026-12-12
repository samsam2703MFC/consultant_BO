<?php
declare(strict_types=1);

/*
 * Efface les quatre anciennes tables de l'espace candidat que plus aucun code ne
 * lit (client, 31 oct. 2026 : « tables cd_ : efface si pas nécessaire ») :
 * cd_application_questions, cd_checklist, cd_financing_segments, cd_readings.
 * Restées en « vraies » tables lors du regroupement sous crm_ (prefixe_crm.php
 * ne les connaissait pas) ; aucune référence dans ce dépôt, le BO consultant,
 * Social & Ads ni les back-offices.
 *
 * Lancé par deploy.yml, sur le serveur : `ssh … 'php -f /dev/stdin' < tools/effacer-tables-orphelines.php`.
 * - Rien à faire quand elles n'existent plus : une seule fois, de fait.
 * - SAUVEGARDE d'abord (structure + données, SQL compressé) dans ~/sauvegardes/,
 *   hors du site ; sauvegarde ratée ou vide = RIEN n'est effacé.
 * - Une table qu'une vue ou une clé étrangère cite n'est pas effacée (dit).
 * - Aucune donnée dans le journal : le nombre de lignes par table seulement.
 * - N'arrête jamais la mise en ligne (code de sortie 0) : au pire, rien n'est effacé.
 */

$tables = ['cd_application_questions', 'cd_checklist', 'cd_financing_segments', 'cd_readings'];

$cfg = @include (getenv('CRM_CONFIG') ?: '/var/www/crm/public/api/config.local.php');   // CRM_CONFIG : essai local
$d = is_array($cfg) ? ($cfg['db'] ?? $cfg) : null;
if (!is_array($d) || empty($d['name'])) { echo "Tables orphelines : config.local.php illisible, rien effacé.\n"; exit(0); }
try {
    $pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $d['host'] ?? 'localhost', $d['port'] ?? '3306', $d['name']),
        (string) ($d['user'] ?? ''), (string) ($d['pass'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (Throwable $e) { echo "Tables orphelines : base injoignable, rien effacé.\n"; exit(0); }

$in = implode(',', array_fill(0, count($tables), '?'));
$st = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME IN ($in)");
$st->execute($tables);
$presentes = array_values(array_intersect($tables, $st->fetchAll(PDO::FETCH_COLUMN)));
if (!$presentes) { echo "Tables orphelines : rien à faire (déjà effacées).\n"; exit(0); }

// Citée par une vue ou une clé étrangère : gardée.
$garder = [];
$vues = $pdo->query('SELECT TABLE_NAME, VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE()')->fetchAll();
foreach ($presentes as $t) {
    foreach ($vues as $v) if (preg_match('/`?' . preg_quote($t, '/') . '`?(?![A-Za-z0-9_])/', (string) $v['VIEW_DEFINITION'])) $garder[$t] = 'citée par la vue ' . $v['TABLE_NAME'];
}
$fk = $pdo->prepare("SELECT REFERENCED_TABLE_NAME AS t, TABLE_NAME AS par FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IN ($in) AND TABLE_NAME NOT IN ($in)");
$fk->execute(array_merge($tables, $tables));
foreach ($fk->fetchAll() as $r) $garder[(string) $r['t']] = 'clé étrangère depuis ' . $r['par'];
foreach ($garder as $t => $pourquoi) echo "  $t : gardée ($pourquoi).\n";
$aEffacer = array_values(array_diff($presentes, array_keys($garder)));
if (!$aEffacer) { echo "Tables orphelines : rien effacé.\n"; exit(0); }

// Sauvegarde d'abord.
$dir = rtrim((string) (getenv('HOME') ?: '/tmp'), '/') . '/sauvegardes';
if (!is_dir($dir) && !@mkdir($dir, 0700, true)) { echo "Tables orphelines : dossier $dir impossible à créer, rien effacé.\n"; exit(0); }
$fichier = $dir . '/tables-orphelines-cd-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.sql.gz';   // jamais par-dessus une autre sauvegarde
$gz = @gzopen($fichier, 'wb6');
if (!$gz) { echo "Tables orphelines : sauvegarde impossible à écrire, rien effacé.\n"; exit(0); }
@chmod($fichier, 0600);
$lignes = [];
try {
    gzwrite($gz, "-- Sauvegarde des tables orphelines cd_* avant effacement — " . date('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");
    foreach ($aEffacer as $t) {
        $cree = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM);
        gzwrite($gz, "DROP TABLE IF EXISTS `$t`;\n" . $cree[1] . ";\n");
        $n = 0; $lot = [];
        $q = $pdo->query("SELECT * FROM `$t`");
        while ($r = $q->fetch(PDO::FETCH_ASSOC)) {
            $vals = array_map(fn ($v) => $v === null ? 'NULL' : (mb_check_encoding((string) $v, 'UTF-8') ? $pdo->quote((string) $v) : '0x' . bin2hex((string) $v)), array_values($r));
            $lot[] = '(' . implode(',', $vals) . ')';
            $n++;
            if (count($lot) >= 200) { gzwrite($gz, "INSERT INTO `$t` VALUES " . implode(",\n", $lot) . ";\n"); $lot = []; }
        }
        if ($lot) gzwrite($gz, "INSERT INTO `$t` VALUES " . implode(",\n", $lot) . ";\n");
        gzwrite($gz, "\n");
        $lignes[$t] = $n;
    }
    gzwrite($gz, "SET FOREIGN_KEY_CHECKS = 1;\n");
    gzclose($gz);
} catch (Throwable $e) {
    @gzclose($gz); @unlink($fichier);
    echo "Tables orphelines : sauvegarde ratée, rien effacé.\n";
    exit(0);
}
// Relue avant d'effacer : chaque table y est, avec sa structure.
$relu = (string) @gzdecode((string) @file_get_contents($fichier));
foreach ($aEffacer as $t) {
    if (!str_contains($relu, "CREATE TABLE `$t`")) { echo "Tables orphelines : sauvegarde incomplète ($t), rien effacé.\n"; exit(0); }
}
printf("Tables orphelines : sauvegarde %s (%s Ko).\n", $fichier, number_format(filesize($fichier) / 1024, 0, ',', ' '));

foreach ($aEffacer as $t) {
    try {
        $pdo->exec("DROP TABLE `$t`");
        printf("  %-26s %6d ligne(s) — effacée\n", $t, $lignes[$t]);
    } catch (Throwable $e) {
        printf("  %-26s non effacée (droit DROP ?)\n", $t);
    }
}
exit(0);
