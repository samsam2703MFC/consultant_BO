<?php
/**
 * [449] Premie zespołów : les employés de Pracownicy produkcji (/production-employees) sont ceux de la page /staff/team-bonus.
 * Décision du 04.12.2026 : chaque groupe liste les Pracownicy produkcji de son dział (jours de présence, part, premie) ;
 * mois en cours : « Osoby » = ceux actifs avec droit à la premie, et la vente par personne en découle ; mois clôturés :
 * analyse des coûts (inchangé). Employés d'un dział sans groupe : signalés.
 * Base : TFB_TEST_DSN (socket local), base erp_team_bonus_people_test recréée puis supprimée.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Repositories\Staff\TeamBonusRepository;
use App\Services\Staff\TeamBonusService;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

$pdo = new PDO(getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db = 'erp_team_bonus_people_test';
$pdo->exec("DROP DATABASE IF EXISTS {$db}"); $pdo->exec("CREATE DATABASE {$db}"); $pdo->exec("USE {$db}");
foreach ([
    'CREATE TABLE production_employee (id INT PRIMARY KEY, name VARCHAR(60), surname VARCHAR(60), id_section INT NULL, cost DECIMAL(10,2) NULL)',
    'CREATE TABLE n_prod_employee (id INT PRIMARY KEY, id_production_employee INT UNIQUE, active TINYINT DEFAULT 1, id_primary_group INT NULL)',
    'CREATE TABLE n_staff_pay (id_production_employee INT PRIMARY KEY, bonus_eligible TINYINT DEFAULT 1)',
    'CREATE TABLE n_prod_clock (id INT AUTO_INCREMENT PRIMARY KEY, id_employee INT, clock_in DATETIME)',
] as $sql) $pdo->exec($sql);
// Dział 1 (Piekarnia) : Anna (tablette, 10 jours), Bartek (tablette, 5 jours), Celina (sans profil tablette), Darek (inactif), Ewa (sans droit à la premie).
// Dział 2 : Filip — aucun groupe sur ce dział. Sans dział : Gosia (ignorée).
$pdo->exec("INSERT INTO production_employee VALUES (1, 'Anna', 'Adamska', 1, 6000), (2, 'Bartek', 'Bąk', 1, 6000), (3, 'Celina', 'Czajka', 1, 6000),
    (4, 'Darek', 'Duda', 1, 6000), (5, 'Ewa', 'Ekiert', 1, 6000), (6, 'Filip', 'Fik', 2, 6000), (7, 'Gosia', 'Gil', NULL, 6000)");
$pdo->exec('INSERT INTO n_prod_employee (id, id_production_employee, active) VALUES (11, 1, 1), (12, 2, 1), (14, 4, 0), (15, 5, 1)');
$pdo->exec('INSERT INTO n_staff_pay VALUES (5, 0)');
for ($d = 1; $d <= 10; $d++) $pdo->exec(sprintf("INSERT INTO n_prod_clock (id_employee, clock_in) VALUES (11, '2026-12-%02d 06:00:00')", $d));
for ($d = 1; $d <= 5; $d++) $pdo->exec(sprintf("INSERT INTO n_prod_clock (id_employee, clock_in) VALUES (12, '2026-12-%02d 06:00:00'), (12, '2026-12-%02d 13:00:00')", $d, $d));

$repo = new TeamBonusRepository($pdo);
$emp = $repo->sectionEmployees();
$byName = array_column($emp, null, 'name');
$check(count($emp) === 6 && $byName['Anna Adamska']['prod_id'] === 11 && $byName['Celina Czajka']['prod_id'] === null && $byName['Darek Duda']['active'] === false
    && $byName['Ewa Ekiert']['eligible'] === false && $byName['Celina Czajka']['active'] === true && !isset($byName['Gosia Gil']),
    'Pracownicy produkcji : every employee with a dział (tablet profile, active and bonus right default to yes)');
$p = $repo->presenceOf([11, 12, null], '2026-12-01', '2026-12-10');
$check($p['days'] === [11 => 10, 12 => 5] && $p['group_days'] === 10, 'presence : distinct days per person (two clock-ins the same day = 1), days of the group');

// Service : membres, parts et premie (réflexion : ProfitabilityService est final et lit toutes les ventes).
$svc = (new ReflectionClass(TeamBonusService::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(TeamBonusService::class, 'repo'))->setValue($svc, $repo);
$call = fn(string $m, ...$a) => (new ReflectionMethod(TeamBonusService::class, $m))->invoke($svc, ...$a);
$settings = ['min' => 30000.0, 'tiers' => [['from' => 30000.0, 'amount' => 300.0], ['from' => 40000.0, 'amount' => 1000.0]], 'prorata' => true];
$team = array_values(array_filter($emp, fn($e) => $e['section'] === 1));
$rows = $call('teamRows', $team, 1000.0, $settings, new DateTimeImmutable('2026-12-10'));
$r = array_column($rows['rows'], null, 'name');
$check(array_column($rows['rows'], 'name') === ['Anna Adamska', 'Bartek Bąk', 'Celina Czajka', 'Darek Duda', 'Ewa Ekiert'] && $rows['group_days'] === 10,
    'page : the whole dział listed, counted people first');
$check($r['Anna Adamska']['amount'] === 1000.0 && $r['Bartek Bąk']['amount'] === 500.0 && $r['Bartek Bąk']['share'] === 0.5 && $r['Celina Czajka']['days'] === 0 && $r['Celina Czajka']['tablet'] === false,
    'premie : tier × presence days ÷ days of the group (Anna 10/10 = 1000, Bartek 5/10 = 500 ; Celina without tablet profile : 0 day shown)');
$check($r['Darek Duda']['counted'] === false && $r['Darek Duda']['reason'] === 'nieaktywny' && $r['Ewa Ekiert']['reason'] === 'bez prawa do premii' && $r['Ewa Ekiert']['amount'] === null,
    'inactive / without bonus right : listed with the reason, no amount, not counted');

// Mois en cours : « Osoby » = 3 (Anna, Bartek, Celina) ; vente 99 000 zł au 1/3 du mois → prévision 297 000 ÷ 3 = 99 000 / pers.
$month = ['current' => true, 'groups' => [1 => ['revenue' => 99000.0, 'people' => 5.0, 'revenue_per_person' => 1.0]]];
$f = $call('figures', $month, 1, 1.0, $settings, 3.0, 1 / 3);
$check($f['people'] === 3.0 && $f['people_source'] === 'employees' && $f['per_person'] === 33000.0 && $f['projection'] === 99000.0 && $f['bonus'] === 300.0 && $f['bonus_projection'] === 1000.0,
    'current month : people = counted employees, sales per person today and at the current pace, tiers');
$closed = ['current' => false, 'groups' => [1 => ['revenue' => 150000.0, 'people' => 5.0, 'revenue_per_person' => 30000.0]]];
$c = $call('figures', $closed, 1, 1.0, $settings, 3.0, 1.0);
$check($c['people'] === 5.0 && !isset($c['people_source']) && $c['per_person'] === 30000.0, 'closed month : people paid (cost analysis), unchanged');
$none = $call('figures', $month, 1, 1.0, $settings, null, 1 / 3);
$check(!isset($none['people_source']) && $none['people'] === 5.0, 'no counted employee in the dział : cost analysis as before');

// Vue : noms, raison, employés sans groupe.
$tw = (string) file_get_contents(__DIR__ . '/../App/Views/staff/team_bonus.twig');
$check(str_contains($tw, '{% for t in g.team.rows %}') && str_contains($tw, 'nie liczy się') && str_contains($tw, 'Pracownicy produkcji bez grupy premii'), 'page : names under each group, reason, employees without a bonus group');

$pdo->exec("DROP DATABASE {$db}");
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
