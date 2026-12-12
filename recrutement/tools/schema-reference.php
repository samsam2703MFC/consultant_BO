<?php
declare(strict_types=1);

/*
 * Schéma de référence de la base du Recrutement — LECTURE SEULE (audit du 7 nov. 2026, lot 3 :
 * « aucun fichier ne décrit la base complète, 84 tables ne sont créées que par le code »).
 *
 * Lit la structure RÉELLE de la production (SHOW CREATE TABLE de chaque table crm_ et de erp_cles,
 * jamais une ligne de données) et la rend en `CREATE TABLE IF NOT EXISTS` sans compteur
 * AUTO_INCREMENT ni DROP : le résultat devient app/db/schema-reference.sql. Puis la liste des index
 * EN DOUBLE (un index dont les colonnes sont le début d'un autre index de la même table).
 *
 * Sortie : le SQL compressé en base64, coupé de « - » tous les 3 caractères (GitHub masque dans les
 * journaux tout texte égal à un secret, le nom d'utilisateur SSH compris : un base64 continu pouvait
 * en contenir un morceau). Décoder : retirer les « - », base64 -d, gunzip.
 * GitHub : workflow « Schéma de référence » (schema-reference.yml), le script part par stdin.
 * Essai local : CRM_CONFIG=<config.local.php> php tools/schema-reference.php
 */

$cfg = @include (getenv('CRM_CONFIG') ?: '/var/www/crm/public/api/config.local.php');
$d = is_array($cfg) ? ($cfg['db'] ?? $cfg) : null;
if (!is_array($d) || empty($d['name'])) { echo "config.local.php illisible.\n"; exit(1); }
try {
    $pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $d['host'] ?? 'localhost', $d['port'] ?? '3306', $d['name']),
        (string) ($d['user'] ?? ''), (string) ($d['pass'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (Throwable $e) { echo "Base injoignable.\n"; exit(1); }

$version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
$coll = (string) $pdo->query('SELECT @@collation_database')->fetchColumn();
$tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
                        AND (TABLE_NAME LIKE 'crm\\_%' OR TABLE_NAME = 'erp_cles') ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN);

$sql = "-- Schéma de référence de la base du Recrutement (CRM, questionnaire public, page franchise, pwa_rec_own)\n"
     . "-- Relevé sur la production le " . date('Y-m-d') . " (" . count($tables) . " tables, $version, collation de la base $coll).\n"
     . "-- GÉNÉRÉ par tools/schema-reference.php (workflow « Schéma de référence ») : ne pas éditer à la main.\n"
     . "-- Structure seulement, aucune donnée. Aucun DROP : rejouer ce fichier ne crée que les tables absentes.\n"
     . "-- Le code reste maître du schéma (créations et reprises sous drapeau) : ce fichier dit ce qui existe.\n\n"
     . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;   -- tables rangées par nom : une clé étrangère peut viser une table plus bas\n\n";
foreach ($tables as $t) {
    $c = (string) $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
    $c = preg_replace('/\sAUTO_INCREMENT=\d+/', '', $c);
    $c = preg_replace('/^CREATE TABLE /', 'CREATE TABLE IF NOT EXISTS ', $c);
    $sql .= $c . ";\n\n";
}

$sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";

// Index en double : colonnes = début d'un autre index de la même table (le plus long sert aux deux).
$ix = [];
foreach ($pdo->query("SELECT TABLE_NAME t, INDEX_NAME i, NON_UNIQUE u, GROUP_CONCAT(CONCAT(COLUMN_NAME, IFNULL(CONCAT('(', SUB_PART, ')'), '')) ORDER BY SEQ_IN_INDEX) c
                      FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME LIKE 'crm\\_%' OR TABLE_NAME = 'erp_cles')
                      GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE") as $r) $ix[$r['t']][$r['i']] = ['u' => (int) $r['u'], 'c' => explode(',', $r['c'])];
$doublons = [];
foreach ($ix as $t => $l) foreach ($l as $nom => $a) {
    if ($nom === 'PRIMARY' || $a['u'] === 0) continue;               // une clé unique ou primaire n'est jamais en trop
    foreach ($l as $autre => $b) {
        if ($autre === $nom || count($b['c']) < count($a['c'])) continue;
        if (count($b['c']) === count($a['c']) && strcmp($autre, $nom) > 0 && $b['u'] !== 0) continue;   // deux index identiques : un seul signalé
        if (array_slice($b['c'], 0, count($a['c'])) === $a['c']) { $doublons[] = "$t.$nom (" . implode(',', $a['c']) . ") couvert par $autre (" . implode(',', $b['c']) . ')'; break; }
    }
}

echo "Tables : " . count($tables) . " · moteur $version · collation $coll\n";
echo "Index en double : " . count($doublons) . "\n";
foreach ($doublons as $x) echo "  $x\n";
$b64 = base64_encode(gzencode($sql, 9));
echo "SCHEMA-DEBUT\n";
foreach (str_split($b64, 900) as $l) echo implode("-", str_split($l, 3)) . "\n";
echo "SCHEMA-FIN\n";
echo "Octets : " . strlen($sql) . " · empreinte " . substr(hash('sha256', $sql), 0, 16) . "\n";
