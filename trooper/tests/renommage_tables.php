<?php
// Le rangement du 29/11/2026 (tables troop_ → ai_tro_) : une base « d'avant », avec ses données, s'ouvre sous les
// nouveaux noms ; rien n'est créé vide à côté, rien n'est perdu. Les anciens noms viennent du registre.
// php trooper/tests/renommage_tables.php
declare(strict_types=1);
define('TROOPER', 1);
require __DIR__ . '/../../shared/src/reorg_tables.php';
require __DIR__ . '/../src/schema.php';
$ok = 0; $ko = 0;
$v = function (bool $c, string $q) use (&$ok, &$ko) { echo ($c ? '  ✓ ' : '  ✗ ') . $q . "\n"; $c ? $ok++ : $ko++; };

$dir = sys_get_temp_dir() . '/tr_renommage_' . getmypid();
@mkdir($dir, 0700, true);
$base = "$dir/t.sqlite";
@unlink($base);
$prefixe = substr((string) array_search('ai_tro_reglages', REORG_TABLES['TRO'], true), 0, -strlen('reglages'));
$v($prefixe !== '' && count(REORG_TABLES['TRO']) === 13, 'le registre donne les 13 tables de Troop et leur ancien préfixe');

// La base d'avant : les mêmes tables sous l'ancien préfixe, avec des données.
$pdo = new PDO("sqlite:$base", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
// Seules les 13 tables du registre existaient avant ; les colonnes et la table ajoutées depuis viennent après.
// (un index sur une colonne ajoutée après coup, TR_COLONNES, vient après lui aussi)
$apres = array_unique(array_column(TR_COLONNES, 1));
$avant = static fn(string $sql): bool => (bool) preg_match('/(?:TABLE IF NOT EXISTS|ON) (ai_tro_\w+)/', $sql, $m) && in_array($m[1], REORG_TABLES['TRO'], true)
    && !array_filter($apres, static fn(string $c): bool => (bool) preg_match('/[(, ]' . $c . '[,)]/', $sql));
foreach (array_filter(TR_TABLES, $avant) as $sql) $pdo->exec(str_replace(['ai_tro_', 'AUTO_INCREMENT'], [$prefixe, 'AUTOINCREMENT'], $sql));
foreach (array_filter(TR_INDEX, $avant) as $sql) $pdo->exec(str_replace('ai_tro_', $prefixe, $sql));
$pdo->exec("INSERT INTO {$prefixe}memoire (genre, titre, contenu, cree, maj) VALUES ('idee', 'Ouvrir à Liège', 'avant 2027', '2026-11-01', '2026-11-01')");
$pdo->exec("INSERT INTO {$prefixe}reglages (cle, val, secret, maj) VALUES ('budget.jour', '3', 0, '2026-11-29')");
$pdo = null;

file_put_contents("$dir/config.php", "<?php return ['dsn' => 'sqlite:$base', 'donnees' => '$dir/donnees', 'boutiques' => '$dir/aucune'];\n");
putenv("TROOPER_CONFIG=$dir/config.php");
require __DIR__ . '/../src/tout.php';
$p = tr_pdo();

$tables = $p->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
$v(!array_filter($tables, fn($t) => str_starts_with($t, $prefixe)), 'plus aucune table sous l\'ancien préfixe');
$v(!array_diff(REORG_TABLES['TRO'], $tables), 'les 13 tables du registre sous ai_tro_');
$v((int) $p->query("SELECT COUNT(*) FROM ai_tro_memoire WHERE personne_id = 0")->fetchColumn() === 1, 'la colonne personne_id est ajoutée : la note d\'avant est au PDG (0)');
$m = $p->query("SELECT titre, contenu FROM ai_tro_memoire")->fetchAll(PDO::FETCH_ASSOC);
$v(count($m) === 1 && $m[0]['titre'] === 'Ouvrir à Liège', 'la mémoire d\'avant est là, sous ai_tro_memoire');
$v($p->query("SELECT val FROM ai_tro_reglages WHERE cle = 'budget.jour'")->fetchColumn() === '3', 'les réglages d\'avant sont gardés (budget.jour = 3)');
$index = $p->query("SELECT name FROM sqlite_master WHERE type = 'index' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
$v(!array_filter($index, fn($i) => str_starts_with($i, $prefixe)) && in_array('ai_tro_regles_cle', $index, true), 'les index suivent : ai_tro_regles_cle, aucun ancien nom');

// Une deuxième ouverture ne change rien (rien à renommer, rien de recréé).
tr_schema_renommer($p, false);
$v(count($p->query("SELECT * FROM ai_tro_memoire")->fetchAll()) === 1, 'rejoué : toujours une seule ligne de mémoire');

foreach (glob("$dir/*") ?: [] as $f) if (is_file($f)) @unlink($f);
echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
