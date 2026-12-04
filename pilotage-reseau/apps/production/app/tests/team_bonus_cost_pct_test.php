<?php
declare(strict_types=1);
/*
 * [464] Premie zespołów, décision du 04.12.2026 : minimum et paliers à partir du coût brut moyen d'un employé de
 * production (réglage saisi) et de la part de ce coût dans la vente par personne : seuil = coût × 100 ÷ %, arrondi au
 * 1 000 zł (8 000 zł et 17,5 % → 46 000 zł). Les seuils calculés restent là où la tablette et le calcul les lisent.
 *
 *   php tests/team_bonus_cost_pct_test.php
 *
 * Base : MariaDB locale (TFB_TEST_DSN, défaut mysql:unix_socket=/run/mysqld/mysqld.sock), base erp_team_bonus_cost_pct_test
 * recréée puis supprimée ; migrations 111 et 275 jouées (275 deux fois : rejouable).
 */
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Repositories\Staff\TeamBonusRepository;
use App\Repositories\Workshop\ParamRepository;
use App\Services\Staff\TeamBonusService as B;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

$check(B::thresholdFor(8000, 17.5) === 46000.0 && B::thresholdFor(8000, 16) === 50000.0 && B::thresholdFor(8000, 14) === 57000.0 && B::thresholdFor(8000, 13.9) === 58000.0,
    'seuil = coût × 100 ÷ %, arrondi au 1 000 zł (45 714 → 46 000 ; 50 000 ; 57 143 → 57 000 ; 57 554 → 58 000)');
$check(B::thresholdFor(9000, 17.5) === 51000.0, 'le coût change → le seuil suit (9 000 zł, 17,5 % → 51 429 → 51 000 zł)');

$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "team_bonus_cost_pct_test: PARTIAL (bez bazy : {$e->getMessage()})\n";
    exit($fail ? 1 : 0);
}
$db = 'erp_team_bonus_cost_pct_test';
$pdo->exec("DROP DATABASE IF EXISTS {$db}");
$pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$pdo->exec("USE {$db}");
$pdo->exec("CREATE TABLE n_prod_group (id INT PRIMARY KEY, active TINYINT DEFAULT 1)");
$pdo->exec("CREATE TABLE n_prod_param (code VARCHAR(64) PRIMARY KEY, value TEXT NOT NULL, default_value TEXT NOT NULL,
    value_type ENUM('int','decimal','string','bool','time','json') NOT NULL, unit VARCHAR(16) NULL, description_pl VARCHAR(255) NOT NULL,
    description_fr VARCHAR(255) NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, updated_by INT NULL)");
$run = function (string $file) use ($pdo): void {
    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(__DIR__ . '/../migrations/tfb/' . $file));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $st) $pdo->exec($st);
};
$run('111_team_bonus.sql');
// Situation du serveur (capture du 04.12.2026) : minimum 52 000, paliers 56 000 → 250, 60 000 → 750, 64 000 → 1 000.
$pdo->exec("UPDATE n_prod_param SET value = '52000' WHERE code = 'bonus.min_per_person_pln'");
$pdo->exec('DELETE FROM n_bonus_tier');
$pdo->exec('INSERT INTO n_bonus_tier (from_per_person_pln, amount_pln) VALUES (56000, 250), (60000, 750), (64000, 1000)');
$run('275_team_bonus_cost_pct.sql');
$run('275_team_bonus_cost_pct.sql');
$cols = array_column($pdo->query("SHOW COLUMNS FROM n_bonus_tier")->fetchAll(), 'Field');
$params = array_column($pdo->query("SELECT code, value FROM n_prod_param")->fetchAll(), 'value', 'code');
$check(in_array('cost_pct', $cols, true) && $params['bonus.avg_gross_cost_pln'] === '8000' && $params['bonus.min_cost_pct'] === '17.5' && $params['bonus.min_per_person_pln'] === '52000',
    'migration 275 (deux fois) : colonne cost_pct, réglages 8 000 zł et 17,5 % ; minimum enregistré inchangé tant qu\'on n\'enregistre pas');

$svc = (new ReflectionClass(B::class))->newInstanceWithoutConstructor();
foreach (['repo' => new TeamBonusRepository($pdo), 'params' => new ParamRepository($pdo), 'tx' => new TransactionManager($pdo)] as $k => $v) {
    (new ReflectionProperty(B::class, $k))->setValue($svc, $v);
}
$s = $svc->settings();
$check($s['avg_cost'] === 8000.0 && $s['min_pct'] === 17.5 && $s['min'] === 52000.0 && array_column($s['tiers'], 'from') === [56000.0, 60000.0, 64000.0],
    'page avant enregistrement : coût et % lus, minimum et paliers actuels inchangés');
$check($s['tiers'][0]['pct'] === 14.29 && $s['tiers'][0]['pct_derived'] && $s['tiers'][2]['pct'] === 12.5,
    'anciens paliers sans % : part du coût déduite du seuil (8 000 ÷ 56 000 = 14,29 % ; 8 000 ÷ 64 000 = 12,5 %), signalée « à vérifier »');

$svc->saveSettings(['avg_cost' => '8 000', 'min_pct' => '17,5', 'tiers' => [['pct' => '15', 'amount' => '250'], ['pct' => '14', 'amount' => '750'], ['pct' => '', 'amount' => ''], ['pct' => '12,5', 'amount' => '1 000']]], 7);
$s = $svc->settings();
$check($s['min'] === 46000.0 && array_map(fn($t) => [$t['from'], $t['amount'], $t['pct']], $s['tiers']) === [[53000.0, 250.0, 15.0], [57000.0, 750.0, 14.0], [64000.0, 1000.0, 12.5]],
    'enregistrement : minimum 46 000 zł ; 15 % → 53 000, 14 % → 57 000, 12,5 % → 64 000 zł ; montants inchangés ; ligne vide ignorée');
$check(!$s['tiers'][0]['pct_derived'] && $pdo->query("SELECT value FROM n_prod_param WHERE code = 'bonus.min_per_person_pln'")->fetchColumn() === '46000',
    'seuils calculés enregistrés là où la tablette et le calcul des primes les lisent (bonus.min_per_person_pln, n_bonus_tier)');
$check(B::tierFor(55000.0, $s['min'], $s['tiers'])['amount'] === 250.0 && B::tierFor(45000.0, $s['min'], $s['tiers']) === null,
    'calcul inchangé : 55 000 zł / osobę → palier 15 % (250 zł) ; 45 000 → sous le minimum');

$svc->saveSettings(['avg_cost' => '9000', 'min_pct' => '17.5', 'tiers' => [['pct' => '15', 'amount' => '250']]], 7);
$s = $svc->settings();
$check($s['min'] === 51000.0 && $s['tiers'][0]['from'] === 60000.0 && $s['avg_cost'] === 9000.0, 'coût passé à 9 000 zł : minimum 51 000, palier 15 % → 60 000 zł');

$refus = function (array $in, string $needle, string $label) use ($svc, $check, $pdo) {
    $before = $pdo->query('SELECT from_per_person_pln, amount_pln, cost_pct FROM n_bonus_tier ORDER BY id')->fetchAll();
    try { $svc->saveSettings($in, 7); $check(false, $label); }
    catch (CustomException $e) { $check(str_contains($e->getMessage(), $needle) && $pdo->query('SELECT from_per_person_pln, amount_pln, cost_pct FROM n_bonus_tier ORDER BY id')->fetchAll() === $before, $label . ' : « ' . $e->getMessage() . ' », rien d\'enregistré'); }
};
$refus(['avg_cost' => '0', 'min_pct' => '17.5', 'tiers' => [['pct' => '15', 'amount' => '1']]], 'Średni koszt', 'coût nul refusé');
$refus(['avg_cost' => '8000', 'min_pct' => '150', 'tiers' => [['pct' => '15', 'amount' => '1']]], 'Minimum', 'minimum à 150 % refusé');
$refus(['avg_cost' => '8000', 'min_pct' => '17.5', 'tiers' => [['pct' => '18', 'amount' => '100']]], 'wyższy niż minimum', 'palier à 18 % (sous le minimum) refusé');
$refus(['avg_cost' => '8000', 'min_pct' => '17.5', 'tiers' => [['pct' => '14', 'amount' => '100'], ['pct' => '14.1', 'amount' => '200']]], 'po zaokrągleniu', 'deux paliers arrondis au même seuil refusés');
$refus(['avg_cost' => '8000', 'min_pct' => '17.5', 'tiers' => [['pct' => '14', 'amount' => '']]], 'premia', 'palier sans montant refusé');

// Ancien formulaire (min et from en zł) : toujours accepté (aucun appelant ne dépend du nouveau champ).
$svc->saveSettings(['min' => '30000', 'tiers' => [['from' => '35000', 'amount' => '600']]], 7);
$s = $svc->settings();
$check($s['min'] === 30000.0 && $s['tiers'][0]['from'] === 35000.0 && $s['tiers'][0]['pct_derived'], 'ancien formulaire en zł toujours accepté ; le % est alors déduit');

$tw = (string) file_get_contents(__DIR__ . '/../App/Views/staff/team_bonus.twig');
$check(str_contains($tw, 'name="avg_cost"') && str_contains($tw, 'name="min_pct"') && str_contains($tw, 'data-pct') && str_contains($tw, 'data-from-out')
    && str_contains($tw, "avg_cost: form.avg_cost.value, min_pct: form.min_pct.value") && !str_contains($tw, 'name="min"'),
    'page : coût, % du minimum, % par palier, seuil calculé affiché ; plus de saisie du minimum en zł');

$pdo->exec("DROP DATABASE {$db}");
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
