<?php
declare(strict_types=1);

/*
 * Le banc : TF Buddy simulé pour Les chiffres › Rapports (03/12/2026, module 7 du transfert ; panel/src/rapports_tfb.php).
 * Les montants sont FICTIFS, tirés de la date ; aucun client réel (les noms des factures reportées sont inventés).
 * Les rapports de ventes de TF Buddy ne demandent pas le compte du magasin (le panel les ouvre ainsi) ; les objectifs
 * (`/panel/…/targets/evaluation`) le demandent.
 */

/** Un nombre tiré d'une clé : stable d'un appel à l'autre. */
function bancRptN(string $cle, int $min, int $max): int { return $min + (crc32($cle) % max(1, $max - $min + 1)); }

/** Le résumé des corrections d'un jour ou d'un mois (forme de `statistics/daily-summary`). */
function bancRptResume(string $cle, float $echelle): array
{
    $avant = round(bancRptN($cle . 'v', 1800, 3200) * $echelle + bancRptN($cle . 'c', 0, 99) / 100, 2);
    $creees = -round(bancRptN($cle . 'k', 0, 60) * $echelle / 4 + 0.4, 2);
    $annul = round(bancRptN($cle . 'a', 0, 2) > 1 ? 3.2 * $echelle / 4 : 0, 2);
    $effet = round($creees + $annul, 2); $apres = round($avant + $effet, 2);
    $tva = static fn (float $x): float => round($x - $x / 1.06, 2);
    $f = ['gross' => [], 'tax' => [], 'net' => []];
    foreach (['sales_before_corrections' => $avant, 'corrections_created' => $creees, 'corrections_cancelled_reversals' => $annul, 'corrections_net_effect' => $effet, 'sales_after_corrections' => $apres] as $k => $v) {
        $f['gross'][$k] = $v; $f['tax'][$k] = $tva($v); $f['net'][$k] = round($v - $tva($v), 2);
    }
    $nc = $creees < 0 ? max(1, (int) round(-$creees / 6)) : 0;
    return ['sales_before_corrections' => $avant, 'corrections_created' => $creees, 'corrections_cancelled_reversals' => $annul, 'corrections_net_effect' => $effet,
        'sales_after_corrections' => $apres, 'corrections_count_created' => $nc, 'corrections_count_cancelled' => $annul > 0 ? 1 : 0, 'correction_financials' => $f,
        'corrections_by_refund_payment_type' => $creees < 0 ? [
            ['id_refund_payment_type' => 1, 'name' => 'Espèces', 'code' => 'CASH', 'corrections_created' => round($creees * 0.6, 2), 'corrections_cancelled_reversals' => $annul, 'corrections_net_effect' => round($creees * 0.6 + $annul, 2)],
            ['id_refund_payment_type' => 2, 'name' => 'Carte', 'code' => 'CARD', 'corrections_created' => round($creees * 0.4, 2), 'corrections_cancelled_reversals' => 0, 'corrections_net_effect' => round($creees * 0.4, 2)],
        ] : []];
}

/** Les objectifs d'un mois (forme de `targets/evaluation`). */
function bancRptObjectifs(int $an, int $mois): array
{
    $k = $an . '-' . $mois;
    $m = static fn (string $cle, string $lab, string $u, bool $bas, ?float $r, ?float $p, ?array $t, string $src) => ['metric' => $cle, 'label' => $lab, 'unit' => $u, 'lower_is_better' => $bas,
        'realized' => $r, 'prev_realized' => $p, 'target' => $t ? ['t1' => $t[0], 't2' => $t[1], 't3' => $t[2]] : null, 'source' => $src,
        'trend' => $r === null || $p === null ? null : (abs($r - $p) < 0.05 * max(1, abs($p)) ? 'flat' : (($r < $p) === $bas ? 'better' : 'worse')),
        'level' => $t === null ? 'no_target' : ($r === null ? 'no_data' : ($bas ? ($r <= $t[0] ? 'good' : ($r <= $t[1] ? 'medium' : ($r <= $t[2] ? 'medium_bad' : 'bad')))
            : ($r >= $t[0] ? 'good' : ($r >= $t[1] ? 'medium' : ($r >= $t[2] ? 'medium_bad' : 'bad')))))];
    $ca = 58000 + bancRptN($k . 'ca', 0, 12000);
    return [
        $m('b2b_clients_count', 'B2B clients', 'count', false, (float) bancRptN($k . 'b2b', 14, 26), (float) bancRptN(($an . '-' . ($mois - 1)) . 'b2b', 14, 26), [25, 20, 15], 'consultant'),
        $m('avg_ticket', 'Average ticket', 'amount', false, 11.4 + bancRptN($k . 'p', 0, 25) / 10, 12.1, [13, 12, 11], 'admin'),
        $m('transactions_count', 'Transactions', 'count', false, (float) bancRptN($k . 't', 4300, 5600), 4980.0, [5200, 4800, 4400], 'consultant'),
        $m('employee_cost_pct', 'Employee cost', 'pct', true, 16.0 + bancRptN($k . 'e', 0, 50) / 10, 18.2, [17, 19, 21], 'admin'),
        $m('material_cost_pct', 'Material cost', 'pct', true, 38.5 + bancRptN($k . 'm', 0, 40) / 10, 40.9, [40, 42, 44], 'admin'),
        $m('shop_cost_pct', 'Shop cost', 'pct', true, 14.2, 14.6, null, 'default'),
        $m('revenue', 'Revenue', 'amount', false, (float) $ca, 61240.0, [66000, 60000, 54000], 'consultant'),
        $m('net_margin_pct', 'Net margin', 'pct', false, null, 7.8, [10, 7, 4], 'admin'),
    ];
}

/** Le TF Buddy simulé des rapports et des objectifs : [code, corps] ou null si la route n'est pas la sienne. */
function bancRapports(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    if ($m !== 'GET') { return null; }
    if ($chem === '/shops/3/statistics/daily-summary') {
        $d = (string) ($Q['date'] ?? date('Y-m-d'));
        // Le coût matière incomplet (04/12/2026, audit A, gênant 13) : un jour sur trois, deux produits sans coût connu.
        $R = bancRptResume($d, 1.0);
        if ((int) substr($d, 8, 2) % 3 !== 2) {
            $R += ['cost_complete' => false, 'cost_details' => ['line_count' => 184, 'known_line_count' => 179, 'unknown_line_count' => 5, 'issues' => [
                ['product_id' => 41, 'product_name' => 'Club poulet curry', 'portion_type' => 'ONE_HALF', 'line_count' => 3, 'quantity' => 3, 'reason' => 'HISTORICAL_RECIPE_COST_MISSING', 'configuration_errors' => [], 'missing_materials' => [['material_id' => 592, 'name' => 'Pain baguette demi']]],
                ['product_id' => 77, 'product_name' => 'Salade du moment', 'portion_type' => null, 'line_count' => 2, 'quantity' => 2, 'reason' => 'RECIPE_NOT_CONFIGURED', 'configuration_errors' => ['RECIPE_NOT_CONFIGURED: recette 31'], 'missing_materials' => []]]]];
        } else { $R += ['cost_complete' => true]; }
        return [200, ['success' => true, 'data' => $R]];
    }
    // Sur place, à emporter, livraison, heure par heure (04/12/2026, audit A, gênant 14).
    if (preg_match('#^/shops/3/statistics/sales/hourly-distribution/(\d{4}-\d{2}-\d{2})$#', $chem)) {
        $H = [];
        foreach ([7 => [2, 9, 0], 8 => [4, 18, 0], 9 => [3, 11, 0], 10 => [2, 8, 0], 11 => [6, 22, 3], 12 => [14, 41, 9], 13 => [9, 27, 4], 14 => [3, 9, 0], 15 => [2, 6, 0], 16 => [1, 7, 0], 17 => [0, 5, 0]] as $h => [$a, $e, $l]) {
            $H[] = ['hour' => $h, 'eat_in_qty' => $a, 'take_away_qty' => $e, 'delivery_qty' => $l];
        }
        return [200, ['success' => true, 'data' => $H]];
    }
    // Les vendeurs du jour : première et dernière vente (04/12/2026, lot 4, audit A confort 26).
    if (preg_match('#^/shops/3/statistics/sales/employees/(\d{4}-\d{2}-\d{2})$#', $chem, $mm)) {
        $d = $mm[1];
        return [200, ['success' => true, 'data' => [
            ['id_employee' => 57, 'display_name' => 'Julie', 'total_receipt_value' => 612.4, 'transactions_qty' => 71, 'first_sale_time' => $d . ' 07:02:00', 'last_sale_time' => $d . ' 11:48:00', 'money_per_hour' => 14.2],
            ['id_employee' => 58, 'display_name' => 'Nadia', 'total_receipt_value' => 840.1, 'transactions_qty' => 88, 'first_sale_time' => $d . ' 10:55:00', 'last_sale_time' => $d . ' 15:21:00', 'money_per_hour' => 14.2],
            ['id_employee' => 59, 'display_name' => 'Sarah', 'total_receipt_value' => 301.7, 'transactions_qty' => 33, 'first_sale_time' => $d . ' 14:40:00', 'last_sale_time' => $d . ' 18:56:00', 'money_per_hour' => 14.2]]]];
    }
    if ($chem === '/shops/3/statistics/monthly-summary') {
        $mo = (string) ($Q['date_from'] ?? date('Y-m'));
        return [200, ['success' => true, 'data' => [['month' => $mo] + bancRptResume($mo, 26.0)]]];
    }
    if ($chem === '/shops/3/reports/sales/original-period-later-corrections') {
        $du = (string) ($Q['date_from'] ?? date('Y-m-01'));
        $it = [];
        foreach ([[4, 9, -6.9, 0], [12, 16, -12.4, 12.4], [21, 27, -3.5, 0]] as $i => [$jv, $jc, $cree, $annul]) {
            $v = substr($du, 0, 8) . sprintf('%02d', $jv); $c = substr($du, 0, 8) . sprintf('%02d', $jc);
            if ($c > date('Y-m-d')) { continue; }
            $it[] = ['id' => 880 + $i, 'number' => 'KOR/' . substr($du, 0, 4) . '/' . (880 + $i), 'ticket_key' => 'T-3-' . (51200 + 37 * $i), 'sale_date' => $v, 'correction_date' => $c,
                'cancellation_date' => $annul ? $c : null, 'created_effect' => ['gross' => $cree], 'cancelled_reversal' => ['gross' => $annul], 'current_analytic_effect' => ['gross' => round($cree + $annul, 2)]];
        }
        $s = static fn (string $k) => ['gross' => round(array_sum(array_map(static fn ($x) => $x[$k]['gross'], $it)), 2)];
        return [200, ['success' => true, 'data' => ['date_from' => $du, 'date_to' => (string) ($Q['date_to'] ?? ''), 'items' => $it,
            'summary' => ['corrections_count' => count($it), 'created_effect' => $s('created_effect'), 'cancelled_reversals' => $s('cancelled_reversal'), 'current_analytic_effect' => $s('current_analytic_effect')]]]];
    }
    if ($chem === '/shops/3/reports/sales/monthly/invoice-period-transfers') {
        $mo = (string) ($Q['month_year'] ?? date('Y-m'));
        $avant = (new DateTimeImmutable($mo . '-01'))->modify('-1 month')->format('Y-m'); $apres = (new DateTimeImmutable($mo . '-01'))->modify('+1 month')->format('Y-m');
        return [200, ['success' => true, 'data' => ['month_year' => $mo,
            'outgoing' => ['items' => [['id_invoice' => 4410, 'invoice_number' => 'FV/' . str_replace('-', '/', $mo) . '/031', 'client_name' => 'Société Fictive Alpha', 'source_month' => $mo, 'target_month' => $apres, 'gross_value' => 184.5]], 'summary' => ['count' => 1, 'gross_value' => 184.5]],
            'incoming' => ['items' => [['id_invoice' => 4377, 'invoice_number' => 'FV/' . str_replace('-', '/', $avant) . '/058', 'client_name' => 'Bureau Fictif Bêta', 'source_month' => $avant, 'target_month' => $mo, 'gross_value' => 96.2],
                ['id_invoice' => 4379, 'invoice_number' => 'FV/' . str_replace('-', '/', $avant) . '/060', 'client_name' => 'Cabinet Fictif Gamma', 'source_month' => $avant, 'target_month' => $mo, 'gross_value' => 342.0]], 'summary' => ['count' => 2, 'gross_value' => 438.2]]]]];
    }
    if ($chem === '/panel/shops/3/targets/evaluation') {
        if (!$magasin) { return [401, ['status' => 401, 'error' => 'INVALID_TOKEN']]; }
        if (!isset($Q['month'])) { return [500, ['status' => 'error', 'description' => 'missing getForPanelYear']]; }
        return [200, ['success' => true, 'data' => bancRptObjectifs((int) ($Q['year'] ?? date('Y')), (int) $Q['month'])]];
    }
    return null;
}

/** Les fichiers des rapports de ventes : [code, octets, type] ou null. */
function bancRptBinaire(string $chem, bool $magasin): ?array
{
    if (!preg_match('#^/shops/3/reports/sales/(.+)$#', $chem, $m)) { return null; }
    $r = $m[1];
    if (str_ends_with($r, 'csv')) {
        $csv = "Data;Produkt;Ilosc;Brutto\r\n2026-12-03;Croissant;42;79,80\r\n2026-12-03;Baguette Tradition;31;71,30\r\n";
        return [200, $csv, 'text/csv'];
    }
    if (in_array($r, ['daily', 'daily/new', 'monthly', 'monthly/new', 'marge', 'monthly/invoice-period-transfers/document'], true)) {
        return [200, bancAchPdf('Banc TF Buddy : rapport ' . $r), 'application/pdf'];
    }
    return [404, '', 'text/plain'];
}
