<?php
declare(strict_types=1);
/*
 * Migrations tfb : ce que MySQL 8 (serveur en ligne) refuse et que MariaDB accepte, et la bascule hors cohabitation
 * (les migrations mises de côté passent APRÈS toutes les autres, donc après le renommage tfb_ → n_ de la 069).
 *
 *   php tests/migrations_mysql8_test.php        (partie 2 : base jetable, voir tests/support/test_erp_database.php)
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/test_erp_database.php';

use App\Services\Workshop\Migration\MigrationRunner;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail): void { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$dir = __DIR__ . '/../migrations/tfb';

// 1. Syntaxe, sans base. 020, 259 et 260 sont déjà livrées : leur collation est reprise par 070 / 079 et par 304.
$bad = $noCollate = [];
foreach (glob($dir . '/*.sql') ?: [] as $file) {
    $name = basename($file);
    foreach (MigrationRunner::splitStatements((string) file_get_contents($file)) as $sql) {
        if (preg_match('/\b(ADD|DROP|MODIFY|CHANGE)\s+(COLUMN|INDEX|KEY|UNIQUE(\s+(INDEX|KEY))?|FOREIGN\s+KEY|CONSTRAINT)\s+IF\s+(NOT\s+)?EXISTS\b|\bADD\s+IF\s+NOT\s+EXISTS\b|\b(CREATE\s+(UNIQUE\s+)?|DROP\s+)INDEX\s+IF\b/i', $sql)) $bad[$name] = $name;
        if (preg_match('/CREATE TABLE.*CHARSET\s*=\s*utf8mb4(?!.*COLLATE)/is', $sql) && !in_array(substr($name, 0, 3), ['020', '259', '260'], true)) $noCollate[$name] = $name;
    }
}
$check($bad === [], 'aucun ADD / DROP … IF [NOT] EXISTS, refusé par MySQL 8 : ' . implode(', ', $bad));
$check($noCollate === [], 'CREATE TABLE : COLLATE toujours écrit (MySQL 8 prend sinon utf8mb4_0900_ai_ci) : ' . implode(', ', $noCollate));
$check(MigrationRunner::withCurrentPrefix('UPDATE a JOIN tfb_prod_item i ON i.x = a.x SET a.my_tfb_x = 1') === 'UPDATE a JOIN n_prod_item i ON i.x = a.x SET a.my_tfb_x = 1', 'préfixe tfb_ → n_ des noms de tables seulement');

// 2. Bascule : COHABITATION=1 pendant toutes les migrations, puis 0.
if (testErpServer() === null) { echo "migrations_mysql8_test: PARTIAL (pas de serveur)\n"; exit($fail ? 1 : 0); }
putenv('COHABITATION=1'); $_ENV['COHABITATION'] = '1';
$pdo = testErpDatabase('erp_migrations_mysql8_test', 'testErpSampleData');
putenv('COHABITATION=0'); $_ENV['COHABITATION'] = '0';
$aside = array_map('strval', array_keys(MigrationRunner::skipList($dir . '/../cohabitation_skip.txt')));
sort($aside);
$waiting = array_column(array_filter((new MigrationRunner($pdo, $dir, true))->status(), static fn($r) => $r['state'] === 'skipped'), 'version');
$check(array_map('strval', $waiting) === $aside, 'cohabitation : seules les migrations de cohabitation_skip.txt attendent : ' . implode(' ', $waiting));
$pdo->exec("INSERT INTO n_prod_item (item_type, id_final_product) VALUES ('product', 1) ON DUPLICATE KEY UPDATE id_final_product = 1");
$item = (int) $pdo->query('SELECT id FROM n_prod_item WHERE id_final_product = 1 LIMIT 1')->fetchColumn();
$pdo->exec("INSERT INTO n_prod_product_settings (id_item, mode, stock_min) VALUES ({$item}, 'MTS', 121) ON DUPLICATE KEY UPDATE mode = 'MTS', stock_min = 121");
try {
    $done = (new MigrationRunner($pdo, $dir, false))->apply();
    $check(array_map('strval', $done) === $aside, 'bascule : les ' . count($aside) . ' migrations mises de côté passent après toutes les autres : ' . implode(' ', $done));
    $check((int) $pdo->query('SELECT stock_minimum FROM final_product WHERE id = 1')->fetchColumn() === 3, '034 : stock minimum de la carte produit repris (121 pièces = 3 cartons de 60)');
    $check((new MigrationRunner($pdo, $dir, false))->apply() === [], 'bascule : rien ne reste en attente');
} catch (Throwable $e) {
    $check(false, 'bascule : ' . $e->getMessage());
}
echo $fail ? "migrations_mysql8_test: {$fail} FAIL\n" : "migrations_mysql8_test: OK\n";
exit($fail ? 1 : 0);
