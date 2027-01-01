<?php
declare(strict_types=1);

/*
 * SONDE — les heures du planning par magasin et par mois, 2026 (01/01/2027, réunion Objectif 2027 : CA TTC par
 * équivalent temps plein). Même source que le classement des vendeuses (consultant/src/ventes.php) : la table
 * franchisee_employee_schedule, sans les absences payées. Affiche les colonnes des tables du personnel, puis les heures
 * et le nombre de personnes par magasin et par mois, et par type de contrat quand la colonne existe.
 *
 * Lancée par `.github/workflows/sonde-etp.yml` : php -- /var/www/consulant_bo < consultant/tools/sonde_etp.php
 * LECTURE SEULE : des SELECT et SHOW. Aucun nom : des totaux par magasin.
 */

$dir = rtrim((string) ($argv[1] ?? '/var/www/consulant_bo'), '/');
$src = static fn (string $f): string => (string) (current(glob("$dir/{shared,marketing,formation,consultant,panel}/src/$f", GLOB_BRACE) ?: []) ?: "$dir/shared/src/$f");
foreach (['Db.php', 'erp_cles.php'] as $f) { require_once $src($f); }
if (is_file($src('equipe_absences.php'))) { @require_once $src('equipe_absences.php'); }

echo "=== Tables du personnel ===\n";
foreach (Db::rows("SHOW TABLES LIKE 'franchisee_employee%'") as $t) {
    $n = array_values($t)[0];
    $cols = array_map(static fn ($c) => $c['Field'] . ':' . $c['Type'], Db::rows("SHOW COLUMNS FROM `$n`"));
    echo $n, ' → ', implode(', ', $cols), "\n";
}
$cols = array_column(Db::rows('SHOW COLUMNS FROM franchisee_employee_schedule'), 'Field');
$empCols = array_column(Db::rows('SHOW COLUMNS FROM franchisee_employee'), 'Field');
$shopS = in_array('id_shop', $cols, true) ? 's.id_shop' : (in_array('shop_id', $cols, true) ? 's.shop_id' : null);
$shopE = in_array('id_shop', $empCols, true) ? 'e.id_shop' : (in_array('shop_id', $empCols, true) ? 'e.shop_id' : null);
$shop = $shopS ?? $shopE;
echo "\nmagasin lu par : ", $shop ?? 'rien', "\n";
if ($shop === null) { exit(0); }
$type = null;
foreach (['contract_type', 'type_contract', 'contract', 'employment_type'] as $c) { if (in_array($c, $empCols, true)) { $type = "e.$c"; break; } }
$sansAbs = function_exists('eqaSansAbsencesSql') ? eqaSansAbsencesSql('s') : '';
echo "absences payées retirées : ", $sansAbs !== '' ? 'oui' : 'non', "\n";
$h = '(TIME_TO_SEC(s.end_hour) - TIME_TO_SEC(s.start_hour) + 86400) % 86400 / 3600';
$sql = "SELECT $shop shop, DATE_FORMAT(s.work_date, '%Y-%m') mois, SUM($h) heures, COUNT(DISTINCT s.id_employee) personnes"
     . ($type ? ", $type t" : '')
     . " FROM franchisee_employee_schedule s LEFT JOIN franchisee_employee e ON e.id = s.id_employee"
     . " WHERE s.work_date >= '2026-01-01' AND s.work_date < '2027-01-01'$sansAbs"
     . " GROUP BY shop, mois" . ($type ? ', t' : '') . " ORDER BY shop, mois";
echo "\n=== Heures du planning par magasin et par mois (2026) ===\n";
foreach (Db::rows($sql) as $r) {
    printf("magasin %s\t%s\t%.1f h\t%d pers.%s\n", $r['shop'], $r['mois'], $r['heures'], $r['personnes'], $type ? "\t" . ($r['t'] ?? '') : '');
}
