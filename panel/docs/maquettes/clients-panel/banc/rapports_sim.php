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
    // La TVA du résumé comme TF Buddy la calcule (audit du 04/12/2026, bloquant 3) : TTC × taux, au lieu de TTC × 6/106.
    // La bonne est dans le bloc SUMMARY du CSV du rapport (bancRptCsv).
    $tva = static fn (float $x): float => round($x * 0.06, 2);
    $f = ['gross' => [], 'tax' => [], 'net' => []];
    foreach (['sales_before_corrections' => $avant, 'corrections_created' => $creees, 'corrections_cancelled_reversals' => $annul, 'corrections_net_effect' => $effet, 'sales_after_corrections' => $apres] as $k => $v) {
        $f['gross'][$k] = $v; $f['tax'][$k] = $tva($v); $f['net'][$k] = round($v - $tva($v), 2);
    }
    $nc = $creees < 0 ? max(1, (int) round(-$creees / 6)) : 0;
    return ['sales_before_corrections' => $avant, 'corrections_created' => $creees, 'corrections_cancelled_reversals' => $annul, 'corrections_net_effect' => $effet,
        'sales_after_corrections' => $apres, 'corrections_count_created' => $nc, 'corrections_count_cancelled' => $annul > 0 ? 1 : 0, 'correction_financials' => $f,
        // Le mode de remboursement : TF Buddy rend son code, le nom vide (vu sur les vraies données, audit du 04/12/2026, 11).
        'corrections_by_refund_payment_type' => $creees < 0 ? [
            ['id_refund_payment_type' => 1, 'name' => '', 'code' => 'CASH', 'corrections_created' => round($creees * 0.6, 2), 'corrections_cancelled_reversals' => $annul, 'corrections_net_effect' => round($creees * 0.6 + $annul, 2)],
            ['id_refund_payment_type' => 2, 'name' => '', 'code' => 'CARD', 'corrections_created' => round($creees * 0.4, 2), 'corrections_cancelled_reversals' => 0, 'corrections_net_effect' => round($creees * 0.4, 2)],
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

/**
 * Un mois de `monthly-summary` avec les chiffres de l'efficacité des ventes (04/12/2026, lot 4 : la forme du panel,
 * `revenue_dashboard.twig`) ; le mois en cours au prorata de ses jours. Montants FICTIFS.
 */
function bancRptMoisVentes(string $mo): array
{
    $ce = date('Y-m'); $part = $mo === $ce ? max(1, (int) date('j')) / (int) date('t') : 1.0;
    $saison = [0.86, 0.88, 0.97, 1.02, 1.05, 1.0, 0.9, 0.84, 1.0, 1.04, 1.06, 1.22][(int) substr($mo, 5, 2) - 1];
    $an = (int) substr($mo, 0, 4) - 2024;
    $ca = round((52000 + bancRptN($mo . 'ca', 0, 9000)) * $saison * (1 + 0.05 * $an) * $part, 2);
    $tva = round($ca - $ca / 1.06, 2); $ht = $ca - $tva;
    $tk = (int) round($ca / (12.2 + bancRptN($mo . 'pn', 0, 18) / 10));
    $b2b = round($ca * (0.06 + bancRptN($mo . 'b', 0, 6) / 100), 2);
    $mat = round($ht * (0.37 + bancRptN($mo . 'm', 0, 6) / 100), 2); $emp = round($ht * (0.17 + bancRptN($mo . 'e', 0, 5) / 100), 2);
    $sh = round($ht * 0.29, 2); $ws = round($ca * (0.018 + bancRptN($mo . 'w', 0, 30) / 1000), 2);   // les pertes, comptées dans le résultat
    $net = round($ht - $mat - $emp - $sh - $ws, 2);
    $jours = $mo === $ce ? (int) date('j') : (int) (new DateTimeImmutable($mo . '-01'))->format('t');
    $inc = $mo === '2026-02';   // un mois au coût matière incomplet (une recette sans coût) : « — », comme au panel
    return ['month' => $mo, 'period' => $mo, 'total_sales' => $ca, 'total_tax' => $tva, 'net_income' => $inc ? null : $net, 'profit_margin' => $inc ? null : round($net / $ht * 100, 1),
        'transactions_count' => $tk, 'avg_transactions_count' => round($tk / $jours, 1), 'avg_ticket_value' => round($ca / max(1, $tk), 2), 'avg_products_per_transaction' => 1.8 + bancRptN($mo . 'pp', 0, 9) / 10,
        'material_cost' => $inc ? null : $mat, 'material_cost_share' => $inc ? null : round($mat / $ht * 100, 1), 'employee_cost' => $emp, 'employee_cost_share' => round($emp / $ca * 100, 1),
        // Les pertes : le résumé mensuel de TF Buddy ne les donne pas (vraies données, audit du 04/12/2026, 12).
        'shop_cost' => $sh, 'shop_cost_share' => round($sh / $ca * 100, 1), 'waste_cost' => null, 'waste_cost_share' => null,
        'b2b_total_sales' => $b2b, 'b2b_transactions_count' => (int) round($b2b / 38), 'b2b_unique_clients_count' => 9 + bancRptN($mo . 'bc', 0, 12),
        'webshop_pickup_count' => (int) round(40 * $part) + bancRptN($mo . 'wp', 0, 30), 'webshop_pickup_sales' => round((620 + bancRptN($mo . 'wps', 0, 400)) * $part, 2),
        'webshop_delivery_count' => (int) round(12 * $part) + bancRptN($mo . 'wd', 0, 10), 'webshop_delivery_sales' => round((310 + bancRptN($mo . 'wds', 0, 300)) * $part, 2)];
}

/**
 * La comparaison des magasins (`/panel/shops/{s}/insights`, 04/12/2026, lot 4) : neuf mesures, le classement avec le nom
 * de magasins FICTIFS (il ne doit pas sortir du cockpit). Avant juin 2025 : moins de trois magasins, 422.
 */
function bancRptInsights(int $an, int $mois): ?array
{
    if (sprintf('%04d-%02d', $an, $mois) < '2025-06') { return null; }
    $k = $an . '-' . $mois; $V = bancRptMoisVentes(sprintf('%04d-%02d', $an, $mois));
    $noms = ['Magasin Fictif Nord', 'Magasin Fictif Sud', 'Magasin Fictif Est', 'Magasin Fictif Ouest', 'Magasin Fictif Centre', 'Magasin Fictif Gare', 'Magasin Fictif Parc'];
    // Les articles par ticket : le libellé que TF Buddy rend sans Accept-Language (en polonais, vu sur les vraies données le
    // 04/12/2026) et des décimales. Les pertes et les clients pro : un écart à la moyenne qui s'arrondit à zéro à l'écran
    // (le dernier magasin fictif est réglé pour : `$presque`, l'écart voulu).
    $def = ['revenue' => ['Revenue', 'currency', (float) $V['total_sales'], false, 2], 'transactions_count' => ['Transactions', 'count', (float) $V['transactions_count'], false, 0],
        'avg_ticket' => ['Average ticket', 'currency', (float) $V['avg_ticket_value'], false, 2], 'avg_products_per_transaction' => ['Śr. produktów na paragon', 'count', round((float) $V['avg_products_per_transaction'] + 2.4, 2), false, 2],
        'b2b_clients_count' => ['B2B clients', 'count', (float) $V['b2b_unique_clients_count'], false, 0],
        'net_margin_pct' => ['Net margin', 'pct', 9.4, false, 2], 'material_cost_pct' => ['Material cost', 'pct', 39.2, true, 2], 'employee_cost_pct' => ['Employee cost', 'pct', (float) $V['employee_cost_share'], true, 2],
        'shop_cost_pct' => ['Shop cost', 'pct', (float) $V['shop_cost_share'], true, 2], 'waste_pct' => ['Waste', 'pct', 2.4, true, 2]];
    $presque = ['b2b_clients_count' => -0.25, 'waste_pct' => 0.03];
    $M = [];
    foreach ($def as $cle => [$lab, $u, $moi, $bas, $dec]) {
        $vals = [];
        foreach ($noms as $i => $n) { $vals[] = ['label' => $n, 'value' => round($moi * (0.8 + bancRptN($k . $cle . $i, 0, 40) / 100), $dec), 'is_current' => false]; }
        if (isset($presque[$cle])) {
            $n = count($vals) + 1;
            $vals[count($vals) - 1]['value'] = round($n * ($moi - $presque[$cle]) - $moi - array_sum(array_column(array_slice($vals, 0, -1), 'value')), $dec);
        }
        $vals[] = ['label' => 'Gosselies (fictif)', 'value' => round($moi, 2), 'is_current' => true];
        usort($vals, static fn ($a, $b) => $bas ? $a['value'] <=> $b['value'] : $b['value'] <=> $a['value']);
        $rang = 1 + (int) array_search(true, array_column($vals, 'is_current'), true);
        $moy = round(array_sum(array_column($vals, 'value')) / count($vals), 2);
        $M[$cle] = ['label' => $lab, 'unit' => $u, 'your_value' => round($moi, 2), 'network_avg' => $moy, 'leader_value' => $vals[0]['value'], 'your_rank' => $rang,
            'total_count' => count($vals), 'delta' => round($moi - $moy, 2), 'delta_pct' => $moy ? round(($moi - $moy) / abs($moy) * 100, 1) : null, 'ranking' => $vals];
    }
    return ['period' => sprintf('%04d-%02d', $an, $mois), 'shop_count' => count($noms) + 1, 'metrics' => $M];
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
        // Chaque mois de la période jusqu'à celui-ci (04/12/2026, lot 4 : la période et N-1 de l'efficacité des ventes).
        $mo = (string) ($Q['date_from'] ?? date('Y-m')); $fin = min((string) ($Q['date_to'] ?? $mo), date('Y-m'));
        $L = [];
        for ($x = $mo, $i = 0; $x <= $fin && $i < 60; $x = (new DateTimeImmutable($x . '-01'))->modify('+1 month')->format('Y-m'), $i++) { $L[] = bancRptMoisVentes($x) + bancRptResume($x, 26.0); }
        return [200, ['success' => true, 'data' => $L]];
    }
    if ($chem === '/panel/shops/3/insights') {
        $I = bancRptInsights((int) ($Q['year'] ?? date('Y')), (int) ($Q['month'] ?? date('n')));
        return $I === null ? [422, ['success' => false, 'error' => 'INSUFFICIENT_DATA']] : [200, ['success' => true, 'data' => $I]];
    }
    if ($chem === '/shops/3/reports/sales/original-period-later-corrections') {
        // Refusées aux comptes du cockpit, comme en vrai (401 ; audit du 04/12/2026, 9) : le compte du magasin les lit.
        if (!$magasin) { return [401, ['status' => 'error', 'description' => 'INVALID_TOKEN', 'code' => 'INVALID_TOKEN']]; }
        $du = (string) ($Q['date_from'] ?? date('Y-m-01')); $au = (string) ($Q['date_to'] ?? date('Y-m-t'));
        $it = [];
        // Les corrections de la caisse simulée faites un autre jour que la vente (04/12/2026, lot 4 : le lien mène à elles).
        if (function_exists('bancCaiEtat')) {
            foreach (bancCaiEtat()['corrections'] as $c) {
                $v = (string) $c['jour']; $k = substr((string) $c['created_at'], 0, 10);
                if ($k <= $v || $v < $du || $v > $au) { continue; }
                $g = -round(array_sum(array_map(static fn ($l) => (float) $l['gross'] * (float) $l['quantity'], $c['items'])), 2);
                $a = $c['status'] === 'CANCELLED' ? -$g : 0.0;
                $it[] = ['id' => (int) $c['id'], 'number' => $c['correction_number'], 'ticket_key' => bancCaiCorrection($c, false)['original_ticket_key'] ?? null, 'sale_date' => $v, 'correction_date' => $k,
                    'cancellation_date' => $a ? $k : null, 'created_effect' => ['gross' => $g], 'cancelled_reversal' => ['gross' => $a], 'current_analytic_effect' => ['gross' => round($g + $a, 2)]];
            }
        }
        foreach ($it ? [] : [[4, 9, -6.9, 0], [12, 16, -12.4, 12.4], [21, 27, -3.5, 0]] as $i => [$jv, $jc, $cree, $annul]) {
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
            'outgoing' => ['items' => [['id_invoice' => 4410, 'invoice_number' => 'FV/' . str_replace('-', '/', $mo) . '/031', 'client_name' => 'Société Fictive Alpha', 'source_month' => $mo, 'target_month' => $apres, 'gross_value' => 184.5]],
                'summary' => ['invoices_count' => 1, 'transactions_count' => 3, 'gross_value' => 184.5]],
            // Une facture qui couvre les ventes de deux mois fait deux lignes, une par mois de ventes (vu sur les vraies données).
            'incoming' => ['items' => [['id_invoice' => 4377, 'invoice_number' => 'FV/' . str_replace('-', '/', $avant) . '/058', 'client_name' => 'Bureau Fictif Bêta', 'source_month' => $avant, 'target_month' => $mo, 'gross_value' => 96.2],
                ['id_invoice' => 4379, 'invoice_number' => 'FV/' . str_replace('-', '/', $avant) . '/060', 'client_name' => 'Cabinet Fictif Gamma', 'source_month' => $avant, 'target_month' => $mo, 'gross_value' => 342.0],
                ['id_invoice' => 4379, 'invoice_number' => 'FV/' . str_replace('-', '/', $avant) . '/060', 'client_name' => 'Cabinet Fictif Gamma', 'source_month' => (new DateTimeImmutable($mo . '-01'))->modify('-2 month')->format('Y-m'), 'target_month' => $mo, 'gross_value' => 58.4]],
                'summary' => ['invoices_count' => 2, 'transactions_count' => 7, 'gross_value' => 496.6]]]]];
    }
    if ($chem === '/panel/shops/3/targets/evaluation') {
        if (!$magasin) { return [401, ['status' => 401, 'error' => 'INVALID_TOKEN']]; }
        if (!isset($Q['month'])) { return [500, ['status' => 'error', 'description' => 'missing getForPanelYear']]; }
        return [200, ['success' => true, 'data' => bancRptObjectifs((int) ($Q['year'] ?? date('Y')), (int) $Q['month'])]];
    }
    return null;
}

/**
 * Le CSV des ventes d'un jour ou d'un mois, à la forme de TF Buddy (04/12/2026, audit, bloquant 3) : des lignes de ventes
 * FICTIVES, puis le bloc « DAILY SUMMARY » ou « MONTHLY SUMMARY » (`clé;valeur`, virgule décimale). Le brut est celui du
 * résumé (`sales_before_corrections`), réparti entre 6 % et 21 % ; la base et la TVA de chaque taux comme le rapport PDF :
 * brut × 100 / (100 + taux), brut × taux / (100 + taux).
 */
function bancRptCsv(string $bloc, float $brut): string
{
    $b21 = round($brut * 0.011, 2); $b6 = round($brut - $b21, 2);
    $v = static fn (float $x): string => number_format($x, 2, ',', '');
    $L = ['id;product_name;total_gross_value_after_discount;quantity;total_tax_value_after_discount;item_tax_perc;insert_date;payment_type_name',
        '9001,00;Croissant;1,80;1,00;0,10;6,00;2026-12-03;Carte', '9002,00;Coca-Cola;2,95;1,00;0,51;21,00;2026-12-03;Espèces', '',
        '"' . $bloc . '"', 'total_gross;' . $v($brut)];
    foreach ([6 => $b6, 21 => $b21] as $t => $g) {
        $L[] = 'total_vat_' . $t . '_perc_gross;' . $v($g);
        $L[] = 'total_vat_' . $t . '_perc_net;' . $v(round($g * 100 / (100 + $t), 2));
        $L[] = 'total_vat_' . $t . '_perc_value;' . $v(round($g * $t / (100 + $t), 2));
    }
    $L[] = 'sales_quantity;' . $v(round($brut / 14.5));
    return "\u{FEFF}" . implode("\n", $L) . "\n";
}

/** Les fichiers des rapports de ventes : [code, octets, type] ou null. */
function bancRptBinaire(string $chem, bool $magasin): ?array
{
    if (!preg_match('#^/shops/3/reports/sales/(.+)$#', $chem, $m)) { return null; }
    $r = $m[1];
    // Le banc ne reçoit que le chemin (banc.php) : le jour ou le mois est celui de la requête du dashboard.
    $mois = (string) ($_GET['mois'] ?? date('Y-m'));
    // Un mois où TF Buddy ne rend pas ses CSV à temps (code 0 : le délai passé, comme Corbais en novembre au premier
    // essai, audit du 04/12/2026, bloquant 2) : septembre 2026.
    if ($mois === '2026-09' && in_array($r, ['monthly/csv', 'monthly/cash-flow/csv'], true)) { return [0, null, null]; }
    if ($r === 'daily/csv') {
        $d = (string) ($_GET['date'] ?? date('Y-m-d'));
        return [200, bancRptCsv('DAILY SUMMARY', (float) bancRptResume($d, 1.0)['sales_before_corrections']), 'text/csv;charset=UTF-8'];
    }
    if ($r === 'monthly/csv') { return [200, bancRptCsv('MONTHLY SUMMARY', (float) bancRptResume($mois, 26.0)['sales_before_corrections']), 'text/csv;charset=UTF-8']; }
    if (str_ends_with($r, 'csv')) {
        $csv = "Data;Produkt;Ilosc;Brutto\r\n2026-12-03;Croissant;42;79,80\r\n2026-12-03;Baguette Tradition;31;71,30\r\n";
        return [200, $csv, 'text/csv'];
    }
    if (in_array($r, ['daily', 'daily/new', 'monthly', 'monthly/new', 'marge', 'monthly/invoice-period-transfers/document'], true)) {
        return [200, bancAchPdf('Banc TF Buddy : rapport ' . $r), 'application/pdf'];
    }
    return [404, '', 'text/plain'];
}
