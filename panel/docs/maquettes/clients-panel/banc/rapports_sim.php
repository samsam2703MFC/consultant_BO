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
 * Un mois de `monthly-summary` cohérent, comme le vrai TF Buddy (décisions de l'audit complet du 05/12/2026, 08) :
 * `total_sales` est le CA après corrections, le Z (`sales_before_corrections`) ce CA moins l'effet net des corrections du
 * mois (au prorata pour le mois en cours), la TVA « TTC × taux ». Avant, les deux CA étaient tirés chacun de son côté
 * (novembre 2026 : 68 043 € et 77 481 €) et l'Efficacité ne recoupait pas Rapports › Mois. Montants FICTIFS.
 */
function bancRptMoisZ(string $mo): array
{
    $V = bancRptMoisVentes($mo); $C = bancRptResume($mo, 26.0);
    $part = $mo === date('Y-m') ? max(1, (int) date('j')) / (int) date('t') : 1.0;
    $apres = (float) $V['total_sales'];
    $creees = round((float) $C['corrections_created'] * $part, 2); $annul = round((float) $C['corrections_cancelled_reversals'] * $part, 2);
    $effet = round($creees + $annul, 2); $avant = round($apres - $effet, 2);
    $tva = static fn (float $x): float => round($x * 0.06, 2);
    $f = ['gross' => [], 'tax' => [], 'net' => []];
    foreach (['sales_before_corrections' => $avant, 'corrections_created' => $creees, 'corrections_cancelled_reversals' => $annul, 'corrections_net_effect' => $effet, 'sales_after_corrections' => $apres] as $k => $v) {
        $f['gross'][$k] = $v; $f['tax'][$k] = $tva($v); $f['net'][$k] = round($v - $tva($v), 2);
    }
    return array_merge($V, $C, ['total_tax' => $tva($apres), 'sales_before_corrections' => $avant, 'corrections_created' => $creees, 'corrections_cancelled_reversals' => $annul,
        'corrections_net_effect' => $effet, 'sales_after_corrections' => $apres, 'correction_financials' => $f]);
}

/**
 * Le cas de Halle (05/12/2026, demande de Sam « fix all the missing datas » ; maquette demandes-2026-12-05/efficacite) :
 * GET /banc/rapports-halle?on=1 le met, ?on=0 l'ôte. Le magasin vend depuis la mi-février 2026 (2025 : douze mois à 0) ;
 * janvier : aucune vente, ses frais fixes en résultat (−20 000 €) ; ensuite TF Buddy ne rend ni la matière, ni les pertes,
 * ni le résultat (coût de recette incomplet), le personnel et les frais oui ; le webshop en retraits seuls. Montants FICTIFS,
 * la forme des vraies réponses lues le 05/12/2026 (`reel-marge/constat.md` de la session).
 */
function bancRptHalle(): bool { return is_file(sys_get_temp_dir() . '/banc-rapports-halle'); }

/** Un mois de `monthly-summary` au cas de Halle. */
function bancRptMoisHalle(string $mo): array
{
    $V = bancRptMoisVentes($mo);
    $zero = ['period' => $mo, 'month' => $mo, 'transactions_count' => 0, 'total_sales' => 0, 'total_tax' => 0, 'avg_ticket_value' => 0, 'avg_transactions_count' => 0,
        'avg_products_per_transaction' => 0, 'material_cost' => '0.00000000000000000', 'employee_cost' => 0, 'net_income' => 0, 'profit_margin' => null,
        'b2b_transactions_count' => 0, 'b2b_unique_clients_count' => 0, 'b2b_total_sales' => 0,
        'webshop_pickup_count' => 0, 'webshop_pickup_sales' => 0, 'webshop_delivery_count' => 0, 'webshop_delivery_sales' => 0];
    if ($mo < '2026-01') { return $zero + ['shop_cost' => 0]; }
    if ($mo === '2026-01') { return ['shop_cost' => 20000, 'net_income' => -20000] + $zero; }
    $part = $mo === '2026-02' ? 0.13 : 1.0;
    $ca = round((float) $V['total_sales'] * $part, 2); $tk = (int) round($V['transactions_count'] * $part);
    $emp = round($ca * (0.05 + ($mo === '2026-02' ? 0 : bancRptN($mo . 'he', 8, 15) / 100)) + bancRptN($mo . 'hec', 0, 480), 2);
    $frais = round(9000 + bancRptN($mo . 'hf', 0, 6000) + ($mo === '2026-02' ? 8000 : 0), 2);
    $b2b = $mo < '2026-05' ? round(164.5 * $part, 2) : round($ca * 0.012, 2);
    $pick = $mo === '2026-02' ? 3 : 10 + bancRptN($mo . 'hp', 0, 14);
    return ['period' => $mo, 'month' => $mo, 'transactions_count' => $tk, 'total_sales' => $ca, 'total_tax' => round($ca * 0.06, 2),
        'avg_ticket_value' => round($ca / max(1, $tk), 2), 'avg_transactions_count' => round($tk / ($mo === '2026-02' ? 4 : 30), 0), 'avg_products_per_transaction' => 4.2 + bancRptN($mo . 'hpp', 0, 5) / 10,
        'material_cost' => null, 'material_cost_share' => null, 'net_income' => null, 'profit_margin' => null,
        'employee_cost' => $emp, 'employee_cost_share' => round($emp / $ca * 100, 2), 'shop_cost' => $frais, 'shop_cost_share' => round($frais / $ca * 100, 2),
        'b2b_total_sales' => $b2b, 'b2b_transactions_count' => $b2b > 0 ? 1 + (int) ($b2b / 160) : 0, 'b2b_unique_clients_count' => $b2b > 0 ? 1 + bancRptN($mo . 'hbc', 0, 2) : 0,
        'webshop_pickup_count' => $pick, 'webshop_pickup_sales' => round($pick * (11.5 + bancRptN($mo . 'hps', 0, 25) / 10), 2), 'webshop_delivery_count' => 0, 'webshop_delivery_sales' => 0,
        'cost_details' => ['cost_unknown' => 1, 'margin_status' => 'COST_INCOMPLETE', 'material_cost' => null]];
}

/**
 * Les pertes d'une période au cas de Halle (`products/waste`, 05/12/2026) : le coût de recette jeté (TTC) d'un mois, 1,2 à
 * 2,5 % du CA ; février, rien de déclaré. TF Buddy y joint la fiche du magasin : un leurre que le cockpit ne doit pas rendre.
 * Null hors du cas de Halle (produits_sim.php garde sa réponse).
 */
function bancRptPertes(array $Q): ?array
{
    $du = (string) ($Q['date_from'] ?? ''); $au = (string) ($Q['date_to'] ?? '');
    if (!bancRptHalle() && $du !== '' && $du === $au) { return bancRptPertesJour($du); }   // un jour : Ventes et marge (18/12/2026)
    if (!bancRptHalle()) { return null; }
    $mo = substr((string) ($Q['date_from'] ?? date('Y-m-d')), 0, 7);
    $ca = (float) bancRptMoisHalle($mo)['total_sales'];
    $brut = $mo === '2026-02' || $ca <= 0 ? 0.0 : round($ca * (1.2 + bancRptN($mo . 'hw', 0, 13) / 10) / 100, 2);
    $P = $brut > 0 ? [['id_product' => 9100, 'product_name' => 'Croissant au beurre', 'category_name' => 'Viennoiserie', 'waste_qty' => round($brut * 0.4 / 0.52), 'recipe_waste_gross' => round($brut * 0.4, 2), 'ca_waste_net' => round($brut * 0.4 / 0.3, 2), 'top_reason' => 'expiration', 'top_reason_count' => 6],
        ['id_product' => 9106, 'product_name' => 'Sandwich jambon-fromage', 'category_name' => 'Sandwichs', 'waste_qty' => round($brut * 0.6 / 2.1), 'recipe_waste_gross' => round($brut * 0.6, 2), 'ca_waste_net' => round($brut * 0.6 / 0.41, 2), 'top_reason' => 'expiration', 'top_reason_count' => 9]] : [];
    return [200, ['success' => true, 'data' => ['shop' => ['id' => 3, 'email_password' => 'LEURRE-NE-DOIT-PAS-SORTIR', 'bank_iban' => 'BE00LEURRE'],
        'period_summary' => ['net_turnover' => round($ca / 1.06, 2), 'total_waste_qty' => array_sum(array_column($P, 'waste_qty')), 'total_ca_waste_net' => round(array_sum(array_column($P, 'ca_waste_net')), 2),
            'total_recipe_waste_gross' => $brut], 'products' => $P, 'grouped_products' => []]]];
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
        for ($x = $mo, $i = 0; $x <= $fin && $i < 60; $x = (new DateTimeImmutable($x . '-01'))->modify('+1 month')->format('Y-m'), $i++) { $L[] = bancRptHalle() ? bancRptMoisHalle($x) : bancRptMoisZ($x); }
        return [200, ['success' => true, 'data' => $L]];
    }
    if ($chem === '/panel/shops/3/insights') {
        // Comme en vrai (31/12/2026) : une route `/panel/…` ne répond qu'au compte TF Buddy du magasin ; sans lui, le
        // franchisé n'a pas la comparaison des magasins (`tests_rapports.php` le vérifie côté cockpit).
        if (!$magasin) { return [401, ['status' => 'error', 'description' => 'INVALID_TOKEN', 'code' => 'INVALID_TOKEN']]; }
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
    // Ventes et marge (05/12/2026) : les ventes par produit d'une période, FICTIVES (bancRptMargeLignes). L'Efficacité y
    // lit aussi la matière d'un mois que le résumé mensuel ne donne pas (05/12/2026).
    if ($chem === '/shops/3/statistics/sales/product-category-groups') {
        $du = (string) ($Q['date_from'] ?? date('Y-m-01')); $au = (string) ($Q['date_to'] ?? date('Y-m-d'));
        return [200, bancRptMargeLignes($du, $au)];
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
    if ($r === 'monthly/csv') { return [200, bancRptCsv('MONTHLY SUMMARY', (float) bancRptMoisZ($mois)['sales_before_corrections']), 'text/csv;charset=UTF-8']; }
    if (str_ends_with($r, 'csv')) {
        $csv = "Data;Produkt;Ilosc;Brutto\r\n2026-12-03;Croissant;42;79,80\r\n2026-12-03;Baguette Tradition;31;71,30\r\n";
        return [200, $csv, 'text/csv'];
    }
    // Ventes et marge (05/12/2026) : l'original reconstruit avec ses défauts, sur la période de la requête du dashboard.
    if ($r === 'marge' && ($pdf = bancRptMargeOriginal((string) ($_GET['du'] ?? date('Y-m-01')), (string) ($_GET['au'] ?? date('Y-m-d')))) !== null) { return [200, $pdf, 'application/pdf']; }
    // Le rapport du mois et ses pages « Document de transfert » (décision 10 de l'audit complet, 05/12/2026) : octobre 2026
    // les a et elles se relisent (refaites), novembre 2026 en a une ligne à un centime de trop (laissées telles quelles :
    // `X-Document: tel-quel`) ; les autres mois n'en ont pas.
    if ($r === 'monthly/new' && in_array($mois, ['2026-10', '2026-11'], true)) { return [200, bancRptMoisPdf($mois, $mois === '2026-11'), 'application/pdf']; }
    if (in_array($r, ['daily', 'daily/new', 'monthly', 'monthly/new', 'marge', 'monthly/invoice-period-transfers/document'], true)) {
        return [200, bancAchPdf('Banc TF Buddy : rapport ' . $r), 'application/pdf'];
    }
    return [404, '', 'text/plain'];
}

/** Un PDF minimal (Helvetica) : $pages = liste de pages, chacune une liste de [x, y depuis le haut, texte]. */
function bancRptPdfPages(array $pages): string
{
    $o = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
    $kids = []; $n = 4;
    foreach ($pages as $lignes) {
        $f = '';
        foreach ($lignes as [$x, $y, $t]) { $f .= 'BT /F1 9 Tf ' . $x . ' ' . (842 - $y) . ' Td (' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], (string) mb_convert_encoding($t, 'Windows-1252', 'UTF-8')) . ") Tj ET\n"; }
        $o[$n] = '<< /Length ' . strlen($f) . " >>\nstream\n" . $f . 'endstream';
        $o[$n + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . $n . ' 0 R >>';
        $kids[] = ($n + 1) . ' 0 R'; $n += 2;
    }
    $o[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    ksort($o);
    $pdf = "%PDF-1.4\n"; $pos = [];
    foreach ($o as $i => $c) { $pos[$i] = strlen($pdf); $pdf .= $i . " 0 obj\n" . $c . "\nendobj\n"; }
    $x = strlen($pdf); $pdf .= "xref\n0 " . (count($o) + 1) . "\n0000000000 65535 f \n";
    foreach ($pos as $p) { $pdf .= sprintf("%010d 00000 n \n", $p); }
    return $pdf . 'trailer << /Size ' . (count($o) + 1) . " /Root 1 0 R >>\nstartxref\n" . $x . "\n%%EOF\n";
}

/**
 * Le rapport du mois FICTIF avec ses pages « Document de transfert » (le modèle de
 * docs/maquettes/decisions-audit-complet/10-pages-tfb-telles-quelles/pieces.php) : une page de caisse, puis trois
 * factures reportées du mois d'avant. `$faux` : une ligne à un centime de trop, le garde-fou les laisse telles quelles.
 */
function bancRptMoisPdf(string $mois, bool $faux): string
{
    $noms = [1 => 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
    $avant = date('Y-m', strtotime($mois . '-01 -1 month'));
    $pied = 'Atelier by Exemple - Gosselies · Rue Fictive 1, 0000 Ville · TVA BE0000.000.000';
    $caisse = [[420, 50, 'DOCUMENT DE CAISSE'], [400, 64, $noms[(int) substr($mois, 5)] . ' ' . substr($mois, 0, 4) . ' · édité le 05/12/2026'], [50, 120, 'Ventes du mois'], [50, 800, $pied], [500, 800, 'Page 1 / 2']];
    $ligne = static fn (int $y, string $f, string $d, string $ht, string $ttc): array => [[55, $y, $f], [200, $y, $d], [270, $y, $avant], [330, $y, $mois], [390, $y, '6'], [440, $y, $ht], [500, $y, $ttc]];
    $tr = array_merge([[50, 50, 'Document de transfert - entrees de facturation'], [50, 64, 'Mois: ' . $mois],
        [50, 110, 'Total HT : 196.78 | TVA : 11.82 | Total TTC : 208.60'], [50, 124, 'Factures : 3 | Transactions : 3'],
        [55, 150, 'Facture / Client'], [200, 150, 'Vente'], [270, 150, 'Mois source'], [330, 150, 'Mois cible'], [390, 150, 'TVA'], [440, 150, 'HT'], [500, 150, 'TTC']],
        $ligne(170, '260501', $avant . '-07', $faux ? '92.46' : '92.45', '98.00'), $ligne(190, '260512', $avant . '-01', '7.17', '7.60'), [[55, 201, 'Bureau Fictif Bêta']],
        $ligne(220, '260513', $avant . '-01', '97.16', '103.00'), [[55, 231, 'Société Fictive Alpha']],
        [[55, 270, 'Taux de TVA'], [300, 270, 'Base HT'], [450, 270, 'Montant TVA'], [55, 290, '6'], [300, 290, '196.78'], [450, 290, '11.82'],
         [50, 330, 'Note : ce document est informatif et ne modifie pas le document de caisse, les totaux de caisse ni les fichiers CSV.'],
         [50, 800, $pied], [500, 800, 'Page 2 / 2']]);
    return bancRptPdfPages([$caisse, $tr]);
}

/*
 * Ventes et marge (05/12/2026, demande de Sam : « refaire l'ux et fix les datas »). Le catalogue et les quantités sont
 * FICTIFS. `GET /shops/3/statistics/sales/product-category-groups` à la forme réelle (une liste, une ligne par produit ;
 * nombres en chaînes, `total_cost` à 17 décimales, `margin_percent` à 8 ; lectures réelles du 05/12/2026, Halle) ; des
 * produits au coût inconnu (`cost_unknown` 1, COST_INCOMPLETE : coût partiel ou 0), un au coût 0 que TF Buddy dit complet,
 * un au prix de référence (COMPLETE_REFERENCE). Le PDF `reports/sales/marge` est une RECONSTRUCTION des défauts vus sur
 * l'original réel (« 262145 » collé aux nombres, « financial_summary », la ligne « NET · LEGACY_RECIPE_COST… », coût et
 * marge du résumé vides, % à 8 décimales, produits sans coût gardés dans la marge du groupe), sur les mêmes lignes.
 */

/** [groupe, catégorie, id, produit, prix TTC, coût HT de l'unité (null : inconnu), vendus par jour, statut]. */
function bancRptMargeCatalogue(): array
{
    return [
        ['Pains', 'Pains de tradition', 3101, 'Baguette tradition', 1.60, 0.38, 46, 'COMPLETE'],
        ['Pains', 'Pains de tradition', 3102, 'Pain gris', 3.40, 0.82, 18, 'COMPLETE'],
        ['Pains', 'Pains de tradition', 3103, 'Pain aux céréales', 3.90, 1.02, 14, 'COMPLETE'],
        ['Pains', 'Pains spéciaux', 3111, 'Pain au levain', 4.50, 1.15, 9, 'COMPLETE'],
        ['Pains', 'Pains spéciaux', 3112, 'Fougasse aux olives', 3.80, 0.64, 6, 'COST_INCOMPLETE'],
        ['Viennoiseries', 'Pur beurre', 3201, 'Croissant', 1.40, 0.36, 58, 'COMPLETE'],
        ['Viennoiseries', 'Pur beurre', 3202, 'Pain au chocolat', 1.60, 0.44, 44, 'COMPLETE'],
        ['Viennoiseries', 'Pur beurre', 3203, 'Pain aux raisins', 1.90, 0.52, 17, 'COMPLETE'],
        ['Viennoiseries', 'Garnies', 3211, 'Couque suisse', 2.40, 0.71, 15, 'COMPLETE'],
        ['Viennoiseries', 'Garnies', 3212, 'Chausson aux pommes', 2.20, 0.62, 12, 'COMPLETE'],
        ['Pâtisseries', 'Tartes', 3301, 'Tarte au riz', 18.50, 5.10, 3, 'COMPLETE'],
        ['Pâtisseries', 'Tartes', 3302, 'Tarte aux pommes', 17.50, 4.60, 2.4, 'COMPLETE'],
        ['Pâtisseries', 'Individuelles', 3311, 'Éclair au café', 3.40, 0.95, 11, 'COMPLETE'],
        ['Pâtisseries', 'Individuelles', 3312, 'Mille-feuille', 3.90, 1.05, 9, 'COMPLETE'],
        ['Pâtisseries', 'Individuelles', 3313, 'Merveilleux', 3.60, 1.12, 8, 'COMPLETE'],
        ['Pâtisseries', 'Bûches et entremets', 3321, 'Bûche moka 6 pers.', 29.00, 7.90, 1.2, 'COMPLETE'],
        ['Pâtisseries', 'Bûches et entremets', 3322, 'Entremets trois chocolats', 26.00, null, 0.8, 'COST_INCOMPLETE'],
        ['Snacking', 'Sandwichs', 3401, 'Sandwich jambon-fromage', 4.90, 1.48, 21, 'COMPLETE'],
        ['Snacking', 'Sandwichs', 3402, 'Club poulet curry', 5.60, 0.92, 9, 'COST_INCOMPLETE'],
        ['Snacking', 'Sandwichs', 3403, 'Sandwich végétarien', 5.20, 1.55, 9, 'COMPLETE'],
        ['Snacking', 'Salades et soupes', 3411, 'Salade du moment', 8.50, null, 4, 'COST_INCOMPLETE'],
        ['Snacking', 'Salades et soupes', 3412, 'Soupe du jour', 3.80, 0.70, 12, 'COMPLETE'],
        ['Boissons chaudes', 'Cafés', 3501, 'Espresso', 2.20, null, 14, 'COST_INCOMPLETE'],
        ['Boissons chaudes', 'Cafés', 3502, 'Cappuccino', 3.20, null, 10, 'COST_INCOMPLETE'],
        ['Boissons chaudes', 'Cafés', 3503, 'Latte', 3.60, null, 7, 'COST_INCOMPLETE'],
        ['Boissons chaudes', 'Thés', 3511, 'Thé en vrac', 2.60, null, 4, 'COST_INCOMPLETE'],
        ['Boissons froides', 'Softs', 3601, 'Eau plate 50 cl', 1.80, 0.42, 16, 'COMPLETE'],
        ['Boissons froides', 'Softs', 3602, 'Jus d’orange 25 cl', 2.90, 0.95, 10, 'COMPLETE_REFERENCE'],
        ['Épicerie', 'Confiseries', 3701, 'Pralines, ballotin 250 g', 14.50, 6.20, 2.2, 'COMPLETE'],
        ['Épicerie', 'Confiseries', 3702, 'Biscuits au beurre, sachet', 5.90, 2.10, 3, 'COMPLETE'],
        ['Épicerie', 'Emballages', 3711, 'Sac cadeau', 0.50, 0.0, 4, 'COMPLETE'],
        ['Saint-Nicolas', 'Spéculoos et massepain', 3801, 'Spéculoos 300 g', 6.50, 1.90, 5, 'COMPLETE'],
        ['Saint-Nicolas', 'Spéculoos et massepain', 3802, 'Figurine en massepain', 4.50, 1.60, 4, 'COMPLETE'],
        ['Saint-Nicolas', 'Cougnous', 3811, 'Cougnou 500 g', 7.50, 2.05, 6, 'COMPLETE'],
    ];
}

/**
 * Les lignes de `product-category-groups` d'une période, à la forme de TF Buddy : 6 % de TVA, 21 % pour les boissons
 * froides. `sales_net` y est écrit comme TF Buddy le fait le plus souvent (lu en réel le 05/12/2026 : 115 lignes sur 137),
 * « TTC × taux » — TTC × (1 − taux) au lieu de TTC ÷ (1 + taux) ; une ligne sur six environ est juste (décision 15, B).
 */
function bancRptMargeLignes(string $du, string $au): array
{
    $j = max(1, (int) (new DateTimeImmutable($du))->diff(new DateTimeImmutable($au))->days + 1);
    $s = static fn (float $x, int $d): string => number_format($x, $d, '.', '');
    $L = [];
    foreach (bancRptMargeCatalogue() as [$g, $c, $id, $nom, $prix, $cu, $parJour, $statut]) {
        $q = round($parJour * $j * (0.85 + bancRptN($id . $du . $au, 0, 30) / 100));
        if ($q <= 0) { continue; }
        $tva = $g === 'Boissons froides' ? 0.21 : 0.06;
        $ttc = round($q * $prix, 2); $ht = round($id % 6 === 1 ? $ttc / (1 + $tva) : $ttc * (1 - $tva), 2);
        $inconnu = $statut === 'COST_INCOMPLETE';
        $cout = $cu === null ? 0.0 : $q * $cu;
        $marge = $inconnu ? null : $ht - $cout;
        [$sid, $sec] = bancRptSecteur($g);
        $L[] = ['group_name' => $g, 'category_name' => $c, 'product_id' => $id, 'product_name' => $nom, 'is_pdm' => 0, 'sector_id' => $sid, 'sector_name' => $sec,
            'preparation_lead_time_hours' => null, 'product_portion_id' => null, 'product_portion_type' => null, 'product_portion_label' => null,
            'sold_qty' => $s($q, 3), 'sold_portion_quantity' => $s(0, 3), 'full_product_equivalent' => $s($q, 9), 'total_earning' => $s($ttc, 2), 'sales_value' => $s($ttc, 2),
            'total_cost' => $s($cout, 17), 'portion_cost' => $s(0, 17), 'total_cost_gross' => $s($cout * (1 + $tva), 17), 'portion_cost_gross' => $s(0, 17), 'sales_net' => $s($ht, 2),
            'cost_unknown' => $inconnu ? 1 : 0, 'uses_reference_price' => $statut === 'COMPLETE_REFERENCE' ? 1 : 0, 'legacy_line_count' => '0',
            'margin_value' => $marge === null ? null : $s($marge, 2), 'margin_percent' => $marge === null || $ht <= 0 ? null : $s($marge / $ht * 100, 8),
            'food_cost_percent' => $marge === null || $ht <= 0 ? null : $s($cout / $ht * 100, 8), 'margin_status' => $statut, 'uses_reference_prices' => $statut === 'COMPLETE_REFERENCE'];
    }
    return $L;
}

/**
 * Le secteur d'un groupe (18/12/2026, Ventes et marge : les choix par secteur) : TF Buddy le laisse souvent vide, ici les
 * boissons n'en ont pas (« Sans secteur » à l'écran).
 */
function bancRptSecteur(string $g): array
{
    return match ($g) {
        'Pains', 'Viennoiseries', 'Pâtisseries', 'Saint-Nicolas' => [1, 'Boulangerie & Pâtisserie'],
        'Snacking' => [2, 'Traiteur'], 'Épicerie' => [3, 'Epicerie'], default => [null, null],
    };
}

/**
 * Les pertes d'UN jour (`products/waste?date_from=J&date_to=J`, 18/12/2026, Ventes et marge jour par jour) : un produit
 * vendu sur trois environ, 1 à 4 pièces ; un jour sur sept rien d'encodé ; un jour sur quatre, un « Pain d'épices » (3999)
 * jeté sans avoir été vendu. FICTIF, avec la
 * fiche du magasin en leurre.
 */
function bancRptPertesJour(string $d): array
{
    $P = [];
    if (bancRptN($d . 'enc', 0, 6) !== 0) {
        foreach (bancRptMargeCatalogue() as [$g, $c, $id, $nom, $prix, $cu]) {
            if (bancRptN($id . $d . 'w', 0, 2) !== 0) { continue; }
            $q = bancRptN($id . $d . 'q', 1, 4);
            $P[$c][] = ['id_product' => $id, 'product_name' => $nom, 'category_name' => $c, 'waste_qty' => $q, 'sold_qty' => 0,
                'recipe_waste_gross' => round($q * (float) $cu * 1.06, 2), 'ca_waste_net' => round($q * $prix / 1.06, 2), 'top_reason' => 'expiration', 'top_reason_count' => 1];
        }
        if (bancRptN($d . 'pe', 0, 3) === 0) {
            $P['Biscuits'][] = ['id_product' => 3999, 'product_name' => 'Pain d’épices', 'category_name' => 'Biscuits', 'waste_qty' => 2, 'sold_qty' => 0,
                'recipe_waste_gross' => 1.4, 'ca_waste_net' => 6.6, 'top_reason' => 'casse', 'top_reason_count' => 1];
        }
    }
    $G = []; $tq = 0;
    foreach ($P as $c => $L) { $G[] = ['category_name' => $c, 'products' => $L]; $tq += array_sum(array_column($L, 'waste_qty')); }
    return [200, ['success' => true, 'data' => ['shop' => ['id' => 3, 'email_password' => 'LEURRE-NE-DOIT-PAS-SORTIR', 'bank_iban' => 'BE00LEURRE'],
        'period_summary' => ['total_waste_qty' => $tq], 'products' => array_merge([], ...array_values($P)), 'grouped_products' => $G]]];
}

/** Le PDF « Ventes et marge » de TF Buddy, RECONSTRUIT avec ses défauts (voir plus haut), sur les mêmes lignes. */
function bancRptMargeOriginal(string $du, string $au): ?string
{
    if (!is_file('/usr/local/bin/wkhtmltopdf')) { return null; }
    $L = bancRptMargeLignes($du, $au);
    $x = static fn (float $v): string => number_format($v, 2, '.', '') . '262145';
    $e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $G = [];
    foreach ($L as $l) { $G[$l['group_name']][] = $l; }
    $brut = array_sum(array_map(static fn ($l) => (float) $l['sales_value'], $L)); $net = array_sum(array_map(static fn ($l) => (float) $l['sales_net'], $L));
    $fr = static fn (float $v): string => number_format($v, 2, ',', ' ') . ' 262145';
    $h = '<html><head><meta charset="utf-8"><style>body{font:10px/1.35 "DejaVu Sans",Arial,sans-serif;color:#111}h1{font-size:16px;margin:0 0 2px}h2{font-size:12px;margin:14px 0 4px;background:#e6e6e6;padding:3px 5px}'
        . 'table{width:100%;border-collapse:collapse}td,th{border:1px solid #bbb;padding:2px 4px;text-align:right}td:first-child,th:first-child{text-align:left}th{background:#f2f2f2}tr.g td{font-weight:bold;background:#fafafa}</style></head><body>'
        . '<h1>Ventes et marge</h1><div>Atelier By Max &amp; Sandra - Gosselies</div><div>' . $e($du) . ' - ' . $e($au) . '</div>'
        . '<h2>financial_summary</h2><table><tr><th></th><th>Montant</th><th>Coût</th><th>Marge</th><th>Marge %</th></tr>'
        . '<tr><td>BRUT</td><td>' . $fr($brut) . '</td><td>—</td><td>—</td><td>—</td></tr>'
        . '<tr><td>TVA</td><td>' . $fr($brut - $net) . '</td><td>—</td><td>—</td><td>—</td></tr>'
        . '<tr><td>NET · LEGACY_RECIPE_COST: 0 · MANUFACTURING_COST_SNAPSHOT: ' . count($L) * 11 . '</td><td>' . $fr($net) . '</td><td>—</td><td>—</td><td>—</td></tr></table>';
    foreach ($G as $g => $P) {
        $h .= '<h2>' . $e($g) . '</h2><table><tr><th>Produit</th><th>Catégorie</th><th>Quantité</th><th>CA HT</th><th>Coût</th><th>Marge</th><th>Marge %</th></tr>';
        $ca = 0.0; $co = 0.0;
        foreach ($P as $l) {
            $ht = (float) $l['sales_net']; $c = (float) $l['total_cost']; $ca += $ht; $co += $c;
            $sans = (int) $l['cost_unknown'] === 1;
            $h .= '<tr><td>' . $e($l['product_name']) . '</td><td>' . $e($l['category_name']) . '</td><td>' . $x((float) $l['sold_qty']) . '</td><td>' . $x($ht) . '</td>'
                . '<td>' . ($sans ? '' : $x($c)) . '</td><td>' . ($sans ? '' : $x($ht - $c)) . '</td><td>' . ($sans || $ht <= 0 ? '' : number_format(($ht - $c) / $ht * 100, 8, '.', '') . '%') . '</td></tr>';
        }
        // Le total du groupe garde le CA des produits sans coût, et leur coût à 0 : la marge du groupe en est gonflée.
        $h .= '<tr class="g"><td>Total</td><td></td><td></td><td>' . $x($ca) . '</td><td>' . $x($co) . '</td><td>' . $x($ca - $co) . '</td><td>' . ($ca > 0 ? number_format(($ca - $co) / $ca * 100, 8, '.', '') . '%' : '') . '</td></tr></table>';
    }
    // wkhtmltopdf sans le gabarit du cockpit (rapPdfRendu pose Gotham) : une police quelconque, comme l'original.
    $t = tempnam(sys_get_temp_dir(), 'bm'); $f = $t . '.html'; $o = $t . '.pdf';
    file_put_contents($f, $h . '</body></html>');
    @shell_exec('timeout 25 /usr/local/bin/wkhtmltopdf --quiet --page-size A4 --margin-top 12mm --margin-bottom 12mm --margin-left 12mm --margin-right 12mm ' . escapeshellarg($f) . ' ' . escapeshellarg($o) . ' 2>&1');
    $pdf = is_file($o) ? (string) file_get_contents($o) : null;
    @unlink($t); @unlink($f); @unlink($o);
    return $pdf !== null && str_starts_with($pdf, '%PDF') ? $pdf : null;
}
