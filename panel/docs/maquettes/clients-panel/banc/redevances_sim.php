<?php
declare(strict_types=1);

/*
 * Le banc : TF Buddy simulé pour Trésorerie › Redevances (03/12/2026, module 12 du transfert ; panel/src/redevances_tfb.php).
 * Les routes `/panel/royalties/*` (le compte du magasin seul, le magasin lu dans le jeton) : les factures, une facture,
 * son PDF, le paiement (Stripe Checkout simulé) et `reconcile` (le paiement en cours devient payé), `billing-status`.
 * SOCIÉTÉS FICTIVES (exemple.be, IBAN BE00…). Il garde ses écritures (banc-redevances.json) ; GET /banc/redevances-raz le
 * remet à zéro. Les leurres (LEURRE) : une clé dans l'instantané du vendeur, une note interne du destinataire, l'identifiant
 * client Stripe de la facture, l'intention de paiement — rien de cela ne doit arriver au navigateur.
 */

function bancRedFichier(): string { return sys_get_temp_dir() . '/banc-redevances.json'; }
function bancRedDepart(): array
{
    $vendeur = ['seller_company_name' => 'Atelier By Franchise SA (exemple)', 'seller_company_address' => 'Avenue de l’Exemple 1', 'seller_company_postcode' => '1000',
        'seller_company_city' => 'Bruxelles', 'seller_tax_id' => 'BE0000000196', 'seller_bank_name' => 'Banque Exemple', 'seller_bank_iban' => 'BE00 0000 0000 0000', 'seller_api_key' => 'LEURRE-CLE'];
    $dest = ['buyer_company_name' => 'SRL Boulangerie Exemple', 'buyer_company_address' => 'Rue de l’Exemple 12', 'buyer_company_postcode' => '6041', 'buyer_company_city' => 'Gosselies',
        'buyer_tax_id' => 'BE0000000097', 'billing_email' => 'compta@exemple.be', 'buyer_internal_note' => 'LEURRE-NOTE'];
    $f = static function (int $id, string $mois, float $ca, string $emise, string $ech, string $st, string $pay, array $paiements = []) use ($vendeur, $dest) {
        $parts = [['Redevance de marque', 2.0], ['Redevance d’assistance', 1.5], ['Fonds marketing', 1.0]];
        $lignes = []; $net = 0.0;
        foreach ($parts as [$lib, $pct]) { $n = round($ca * $pct / 100, 2); $net += $n; $lignes[] = ['line_label' => $lib . ' — ' . number_format($pct, 1, ',', '') . ' % du CA net', 'net_amount' => $n, 'vat_amount' => round($n * 0.21, 2), 'gross_amount' => round($n * 1.21, 2), 'currency' => 'EUR']; }
        $tva = round(array_sum(array_column($lignes, 'vat_amount')), 2);
        $fin = date('Y-m-t', strtotime($mois . '-01'));
        return ['invoice' => ['id' => $id, 'invoice_number' => 'RB-' . str_replace('-', '', $mois) . '-0003', 'period_start' => $mois . '-01', 'period_end' => $fin, 'issue_date' => $emise,
            'due_date' => $ech, 'net_amount' => round($net, 2), 'vat_amount' => $tva, 'gross_amount' => round($net + $tva, 2), 'currency' => 'EUR', 'status' => $st, 'payment_status' => $pay,
            'seller_snapshot' => json_encode($vendeur, JSON_UNESCAPED_UNICODE), 'buyer_snapshot' => $dest, 'stripe_customer_id' => 'cus_LEURRE'],
            'settlement' => ['period_start' => $mois . '-01', 'period_end' => $fin, 'turnover_amount' => $ca, 'turnover_currency' => 'EUR', 'royalties_percentage' => 4.5, 'final_amount' => round($net, 2), 'currency' => 'EUR'],
            'lines' => $lignes, 'payments' => $paiements];
    };
    $ok = static fn (string $le, float $m) => ['status' => 'succeeded', 'amount' => $m, 'currency' => 'EUR', 'created_at' => $le . ' 10:02:00', 'paid_at' => $le . ' 10:03:12', 'stripe_payment_intent' => 'pi_LEURRE'];
    $F = [
        $f(112, '2026-11', 38412.50, '2026-12-01', '2026-12-15', 'issued', 'unpaid'),
        $f(108, '2026-10', 36870.20, '2026-11-02', '2026-11-16', 'issued', 'unpaid'),
        $f(104, '2026-09', 35210.00, '2026-10-01', '2026-10-15', 'paid', 'paid'),
        $f(99, '2026-08', 31980.40, '2026-09-01', '2026-09-15', 'paid', 'paid'),
        $f(95, '2026-07', 33105.90, '2026-08-01', '2026-08-15', 'paid', 'paid'),
        $f(91, '2026-06', 34502.10, '2026-07-01', '2026-07-15', 'void', 'unpaid'),
    ];
    foreach ([104 => '2026-10-14', 99 => '2026-09-12', 95 => '2026-08-13'] as $id => $le) {
        foreach ($F as &$x) { if ($x['invoice']['id'] === $id) { $x['payments'][] = $ok($le, $x['invoice']['gross_amount']); } }
        unset($x);
    }
    // La facture de septembre : une carte refusée avant le paiement réussi.
    array_unshift($F[2]['payments'], ['status' => 'failed', 'amount' => $F[2]['invoice']['gross_amount'], 'currency' => 'EUR', 'created_at' => '2026-10-13 18:40:00', 'paid_at' => null, 'failure_reason' => 'Carte refusée par la banque.']);
    return ['factures' => $F];
}
function bancRedEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancRedFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $x = is_file(bancRedFichier()) ? json_decode((string) file_get_contents(bancRedFichier()), true) : null;
    return is_array($x) && isset($x['factures']) ? $x : bancRedEtat(bancRedDepart());
}
function bancRedStatut(array $F): array
{
    $auj = date('Y-m-d');
    $retard = []; $du = 0.0; $vieille = null; $proch = null;
    foreach ($F as $x) {
        $i = $x['invoice'];
        if ($i['status'] === 'void' || $i['payment_status'] === 'paid') { continue; }
        $du += $i['gross_amount'];
        if ($i['due_date'] < $auj) { $retard[] = $i['id']; $vieille = $vieille === null || $i['due_date'] < $vieille ? $i['due_date'] : $vieille; }
        elseif ($proch === null || $i['due_date'] < $proch['due_date']) { $proch = $i; }
    }
    return ['is_blocked' => false, 'reason' => $retard ? 'LEURRE-RAISON' : null, 'payment_state' => $retard ? 'overdue' : ($proch ? 'upcoming' : 'clear'), 'overdue_invoice_ids' => $retard,
        'oldest_due_date' => $vieille, 'amount_due' => round($du, 2), 'currency' => 'EUR', 'payment_terms_days' => 14, 'grace_period_days' => 7,
        'upcoming_invoice_id' => $proch['id'] ?? null, 'upcoming_due_date' => $proch['due_date'] ?? null, 'upcoming_amount_due' => $proch['gross_amount'] ?? 0,
        'days_until_due' => $proch ? (int) ((strtotime($proch['due_date']) - strtotime($auj)) / 86400) : null];
}
function bancRedBinaire(string $chem, bool $magasin): ?array
{
    if (!preg_match('#^/panel/royalties/invoices/(\d+)/pdf$#', $chem, $x)) { return null; }
    if (!$magasin) { return [401, '', 'application/json']; }
    foreach (bancRedEtat()['factures'] as $f) { if ($f['invoice']['id'] === (int) $x[1]) { return [200, bancAchPdf('Banc TF Buddy : facture de redevances ' . $f['invoice']['invoice_number']), 'application/pdf']; } }
    return [404, '', 'application/json'];
}
function bancRedevances(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    if (!str_starts_with($chem, '/panel/royalties/')) { return null; }
    if (!$magasin) { return [401, ['status' => 401, 'error' => 'NO_SHOP_IN_TOKEN']]; }
    $E = bancRedEtat();
    if ($m === 'GET' && $chem === '/panel/royalties/invoices') { return [200, ['data' => ['invoices' => array_column($E['factures'], 'invoice')]]]; }
    if ($m === 'GET' && $chem === '/panel/royalties/billing-status') { return [200, ['data' => bancRedStatut($E['factures'])]]; }
    if (!preg_match('#^/panel/royalties/invoices/(\d+)(/pay|/reconcile)?$#', $chem, $x)) { return [404, ['description' => 'ROUTE_NOT_FOUND']]; }
    $k = null;
    foreach ($E['factures'] as $i => $f) { if ($f['invoice']['id'] === (int) $x[1]) { $k = $i; } }
    if ($k === null) { return [404, ['description' => 'ROYALTY_INVOICE_NOT_FOUND']]; }
    $F = &$E['factures'][$k];
    $act = $x[2] ?? '';
    if ($m === 'GET' && $act === '') { return [200, ['data' => $F]]; }
    if ($m === 'POST' && $act === '/pay') {
        if ($F['invoice']['payment_status'] === 'paid' || in_array($F['invoice']['status'], ['paid', 'void'], true)) { return [409, ['description' => 'ROYALTY_INVOICE_NOT_PAYABLE']]; }
        $F['invoice']['payment_status'] = 'pending';
        $F['payments'][] = ['status' => 'pending', 'amount' => $F['invoice']['gross_amount'], 'currency' => 'EUR', 'created_at' => date('Y-m-d H:i:s'), 'paid_at' => null, 'stripe_payment_intent' => 'pi_LEURRE'];
        bancRedEtat($E);
        return [200, ['data' => ['checkout_url' => 'https://checkout.stripe.com/c/pay/cs_test_banc' . $F['invoice']['id'], 'payment_id' => 7000 + $F['invoice']['id'], 'session_id' => 'cs_test_banc']]];
    }
    if ($m === 'POST' && $act === '/reconcile') {
        // Le banc : un paiement en attente est réputé payé chez Stripe.
        if ($F['invoice']['payment_status'] === 'pending') {
            $F['invoice']['payment_status'] = 'paid'; $F['invoice']['status'] = 'paid';
            foreach ($F['payments'] as &$p) { if ($p['status'] === 'pending') { $p['status'] = 'succeeded'; $p['paid_at'] = date('Y-m-d H:i:s'); } }
            unset($p);
            bancRedEtat($E);
        }
        return [200, ['data' => ['status' => $F['invoice']['payment_status'], 'payment_status' => $F['invoice']['payment_status'], 'invoice_id' => $F['invoice']['id']]]];
    }
    return [405, ['description' => 'METHOD_NOT_ALLOWED']];
}
