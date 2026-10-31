<?php
declare(strict_types=1);

/*
 * Sauvegarde des tables cd_* / fl_* / meta_connexion AVANT leur renommage sous
 * crm_ (prefixe_crm.php). Lancé par deploy.yml, sur le serveur, avant la copie
 * des fichiers : `ssh … 'php -f /dev/stdin' < tools/sauvegarde-avant-prefixe.php`.
 *
 * - Ne fait RIEN si le renommage est déjà fait (plus aucune ancienne table
 *   « vraie ») : la sauvegarde n'a lieu qu'une fois.
 * - Écrit un fichier SQL compressé (structure + données, INSERT par lots) dans
 *   le dossier personnel de l'utilisateur SSH (~/sauvegardes/), hors du site.
 * - LECTURE seule sur la base. Aucune donnée n'est affichée dans le journal :
 *   seulement le nombre de lignes par table et la taille du fichier.
 * - Code de sortie ≠ 0 si la sauvegarde échoue : la mise en ligne s'arrête.
 */

$tables = [
    'cd_agenda_slots', 'cd_applications', 'cd_appointments', 'cd_badges', 'cd_candidate_badges',
    'cd_candidate_steps', 'cd_candidates', 'cd_documents', 'cd_investors', 'cd_journey_steps',
    'cd_locations', 'cd_opportunities', 'cd_password_resets', 'cd_video_progress', 'cd_videos',
    'fl_geo_cache', 'fl_leads', 'fl_meta_leads', 'fl_photos', 'fl_videos',
    'meta_connexion',
];

$cfg = @include (getenv('CRM_CONFIG') ?: '/var/www/crm/public/api/config.local.php');   // CRM_CONFIG : essai local
$d = is_array($cfg) ? ($cfg['db'] ?? $cfg) : null;
if (!is_array($d) || empty($d['name'])) { echo "Sauvegarde : config.local.php illisible.\n"; exit(1); }
try {
    $pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $d['host'] ?? 'localhost', $d['port'] ?? '3306', $d['name']),
        (string) ($d['user'] ?? ''), (string) ($d['pass'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (Throwable $e) { echo "Sauvegarde : base injoignable.\n"; exit(1); }

$st = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME IN (" . implode(',', array_fill(0, count($tables), '?')) . ')');
$st->execute($tables);
$presentes = array_values(array_intersect($tables, $st->fetchAll(PDO::FETCH_COLUMN)));
if (!$presentes) { echo "Sauvegarde : rien à faire (tables déjà regroupées sous crm_).\n"; exit(0); }

$dir = rtrim((string) (getenv('HOME') ?: '/tmp'), '/') . '/sauvegardes';
if (!is_dir($dir) && !@mkdir($dir, 0700, true)) { echo "Sauvegarde : dossier $dir impossible à créer.\n"; exit(1); }
$fichier = $dir . '/avant-prefixe-crm-' . date('Ymd-His') . '.sql.gz';
$gz = @gzopen($fichier, 'wb6');
if (!$gz) { echo "Sauvegarde : fichier impossible à écrire.\n"; exit(1); }
@chmod($fichier, 0600);

try {
    gzwrite($gz, "-- Sauvegarde avant regroupement sous crm_ — " . date('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");
    foreach ($presentes as $t) {
        $cree = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM);
        gzwrite($gz, "DROP TABLE IF EXISTS `$t`;\n" . $cree[1] . ";\n");
        $n = 0; $lot = [];
        $q = $pdo->query("SELECT * FROM `$t`");
        while ($r = $q->fetch(PDO::FETCH_ASSOC)) {
            // binaire (fichiers, photos en base) en hexadécimal : jamais abîmé par le jeu de caractères
            $vals = array_map(fn ($v) => $v === null ? 'NULL' : (mb_check_encoding((string) $v, 'UTF-8') ? $pdo->quote((string) $v) : '0x' . bin2hex((string) $v)), array_values($r));
            $lot[] = '(' . implode(',', $vals) . ')';
            $n++;
            if (count($lot) >= 200) { gzwrite($gz, "INSERT INTO `$t` VALUES " . implode(",\n", $lot) . ";\n"); $lot = []; }
        }
        if ($lot) gzwrite($gz, "INSERT INTO `$t` VALUES " . implode(",\n", $lot) . ";\n");
        gzwrite($gz, "\n");
        printf("  %-22s %6d ligne(s)\n", $t, $n);
    }
    gzwrite($gz, "SET FOREIGN_KEY_CHECKS = 1;\n");
    gzclose($gz);
} catch (Throwable $e) {
    @gzclose($gz); @unlink($fichier);
    echo "Sauvegarde : ÉCHEC pendant l'écriture — la mise en ligne s'arrête.\n";
    exit(1);
}
printf("Sauvegarde : %d table(s) dans %s (%s Ko).\n", count($presentes), $fichier, number_format(filesize($fichier) / 1024, 0, ',', ' '));
