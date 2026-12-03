<?php
declare(strict_types=1);
/* Banc : le menu Finances › Factures et Paiements différés de TF Buddy simulé (03/12/2026), pour Les chiffres › Factures
 * (panel/src/factures.php). Magasin 3. TOUT EST FICTIF : les clients sont les entreprises du banc (banc.php, 800 et
 * suivants), les tickets à facturer, les factures émises, leurs numéros, leurs montants, leurs paiements et leur état
 * Peppol. L'état vit dans un fichier temporaire : chaque écriture s'y garde (et se note dans banc-factures-ecrit.json) ;
 * GET /banc/factures-raz le remet à zéro. Comme TF Buddy : le compte consultant lit ; les écritures ne répondent qu'au
 * compte du magasin. Les formes suivent le panel TF Buddy (dépôt ThaiZu/tfb-panel, InvoiceRepository.php) et la
 * spécification test.tfbuddy.com/docs/openapi.json. */

function bancFacFichier(): string { return sys_get_temp_dir() . '/banc-factures.json'; }

/** Les produits des tickets fictifs : [nom, prix TTC, TVA]. */
function bancFacProduits(): array
{
    return [1 => ['Club', 6.20, 6], 2 => ['Pain Doré', 3.10, 6], 3 => ['Mini sandwich garni', 2.20, 6], 4 => ['Café', 2.30, 6], 5 => ['Couque au beurre', 1.60, 6],
        6 => ['Plateau de sandwichs (12)', 38.00, 6], 7 => ['Salade du chef', 9.50, 6], 8 => ['Jus d’orange pressé', 3.40, 6]];
}

/** Un ticket fictif : [id, jour (décalage en jours), heure, lignes [[produit, quantité]], options]. */
function bancFacTicket(int $id, int $decal, string $h, array $L, array $o = []): array
{
    $P = bancFacProduits(); $lignes = []; $tot = 0.0;
    foreach ($L as $k => [$p, $q]) {
        $tot += $P[$p][1] * $q;
        $lignes[] = ['id_product' => $p, 'product_name' => $P[$p][0], 'unit_gross_price' => $P[$p][1], 'quantity' => $q, 'item_tax_perc' => $P[$p][2], 'item_discount_value' => 0, 'personal_discount_value' => 0];
    }
    $jour = date('Y-m-d', strtotime(($decal >= 0 ? '+' : '') . $decal . ' days'));
    return ['id' => $id, 'id_shop' => 3, 'ticket_key' => '3' . str_replace('-', '', $jour) . str_pad((string) $id, 7, '0', STR_PAD_LEFT), 'insert_timestamp' => $jour . ' ' . $h . ':00',
        'total_gross_amount_after_discount' => round($tot, 2), 'products' => $lignes, 'remark' => $o['remark'] ?? null, 'po_hash' => $o['po'] ?? null,
        'order_transaction' => !empty($o['commande']) ? 1 : 0, 'webshop_invoice_request' => !empty($o['webshop']) ? 1 : 0];
}

function bancFacDepart(): array
{
    // Les tickets marqués « facture requise » (payés à la caisse) et ceux en paiement différé, par client.
    $j = (int) date('j');
    $mPrec = -$j - 4; // quelques jours avant le début du mois : un ticket « d'un autre mois »
    $A = [
        802 => [bancFacTicket(910001, $mPrec, '08:12', [[6, 1], [4, 6]]), bancFacTicket(910002, -6, '12:31', [[1, 4], [8, 4]]), bancFacTicket(910003, -2, '12:48', [[7, 3], [2, 2]]),
            bancFacTicket(910004, -1, '09:05', [[5, 12], [4, 8]], ['remark' => 'réunion du conseil'])],
        801 => [bancFacTicket(910011, -3, '11:40', [[6, 2]], ['webshop' => 1, 'commande' => 1]), bancFacTicket(910012, -1, '12:10', [[1, 3], [2, 3]])],
        806 => [bancFacTicket(910021, -5, '15:20', [[5, 30], [2, 20]])],
    ];
    $D = [
        800 => [bancFacTicket(920001, -9, '12:55', [[3, 16], [8, 6]], ['po' => 'BC-2026-118', 'commande' => 1]), bancFacTicket(920002, -7, '13:02', [[6, 2], [4, 10]], ['po' => 'BC-2026-118', 'commande' => 1]),
            bancFacTicket(920003, -2, '13:03', [[3, 16]]), bancFacTicket(920004, -1, '13:05', [[6, 2], [8, 8]]), bancFacTicket(920005, 0, '13:06', [[6, 3], [4, 12]])],
        804 => [bancFacTicket(920011, -4, '12:20', [[1, 6], [7, 2]]), bancFacTicket(920012, -1, '12:24', [[1, 5], [8, 5]])],
    ];
    // Les factures émises, de trois mois. [client, décalage, lignes, différée, payée (décalage du paiement | null), peppol (envoyee | erreur | null)]
    $E = [
        [800, -60, [[6, 3], [4, 20]], 1, -35, 'envoyee'], [802, -55, [[1, 10], [8, 10]], 0, -54, 'envoyee'], [803, -48, [[7, 6], [2, 6]], 0, -40, null],
        [804, -41, [[1, 8], [8, 8]], 1, -20, 'envoyee'], [800, -30, [[6, 4], [3, 24]], 1, null, 'envoyee'], [805, -26, [[1, 5], [5, 10]], 0, null, 'erreur'],
        [802, -21, [[6, 2], [4, 12]], 0, -15, 'envoyee'], [801, -18, [[1, 12], [2, 12], [8, 12]], 0, null, null], [807, -12, [[5, 20], [4, 20]], 0, -3, null],
        [800, -8, [[6, 2], [8, 10]], 1, null, null], [803, -5, [[7, 4], [1, 4]], 0, null, null], [809, -3, [[6, 1], [4, 6]], 0, -3, null],
        [804, -2, [[1, 6], [8, 6]], 1, null, null], [802, -1, [[5, 24], [4, 24]], 0, null, null],
        // Une facture différée de 800 restée impayée après son échéance (03/12/2026, doublon 8 : échu et à échoir chez le même client).
        [800, -50, [[6, 2], [4, 8]], 1, null, 'envoyee'],
    ];
    $F = []; $n = 0; $P = bancFacProduits();
    foreach ($E as [$cl, $dec, $L, $diff, $paye, $pep]) {
        $n++; $id = 6000 + $n;
        $t = bancFacTicket(930000 + $n, $dec, '12:00', $L);
        $F[$id] = bancFacNouvelle($id, $cl, $t['insert_timestamp'] ? substr($t['insert_timestamp'], 0, 10) : date('Y-m-d'), [$t], (bool) $diff, $diff ? ($cl === 800 ? 30 : 14) : 14, 0.0, $n);
        if ($paye !== null) { $F[$id]['was_paid'] = 1; $F[$id]['date_of_payment'] = date('Y-m-d', strtotime($paye . ' days')); }
        if ($pep === 'envoyee') { $F[$id]['was_sent_peppol'] = 1; $F[$id]['peppol_status'] = 'DELIVERED'; }
        if ($pep === 'erreur') { $F[$id]['peppol_status'] = 'ERROR'; $F[$id]['peppol_error'] = 'Le destinataire n’est pas inscrit sur Peppol (0208:0567203448).'; }
    }
    // Une note de crédit sur la facture 6002 (deux jus en moins).
    $F[6002]['corrections'][] = ['id' => 7001, 'correction_number' => 'NC-3-2026-0004', 'invoiced_date' => date('Y-m-d', strtotime('-50 days')), 'total_gross' => -6.80, 'was_sent_peppol' => 1, 'quantities' => ['8|3.40|6' => 8]];
    $F[6002]['invoice_value_after_corrections'] = round($F[6002]['invoice_value'] - 6.80, 2);
    return ['attente' => $A, 'differes' => $D, 'factures' => $F, 'n' => $n, 'nc' => 4];
}

/** Une facture fictive, dans la forme de TF Buddy. */
function bancFacNouvelle(int $id, int $cl, string $date, array $tickets, bool $differe, int $delai, float $remisePct, int $num): array
{
    $c = bancDonnees()['b2b'][$cl] ?? ['company_name' => 'client ' . $cl, 'tax_number' => '', 'city' => ''];
    $tot = 0.0; $tva = 0.0; $prods = [];
    foreach ($tickets as $t) {
        foreach ($t['products'] as $p) {
            $g = round($p['unit_gross_price'] * $p['quantity'] - $p['item_discount_value'] - ($remisePct > 0 ? $p['unit_gross_price'] * $p['quantity'] * $remisePct / 100 : 0), 2);
            $tot += $g; $tva += round($g - $g / (1 + $p['item_tax_perc'] / 100), 2);
            $k = $p['id_product'] . '|' . number_format($p['unit_gross_price'], 2, '.', '') . '|' . $p['item_tax_perc'];
            if (!isset($prods[$k])) { $prods[$k] = ['group_key' => $k, 'id_product' => $p['id_product'], 'product_name' => $p['product_name'], 'unit_gross_price' => $p['unit_gross_price'], 'quantity' => 0, 'item_tax_perc' => $p['item_tax_perc'], 'item_discount_value' => 0.0, 'total_gross_value_after_discount' => 0.0]; }
            $prods[$k]['quantity'] += $p['quantity']; $prods[$k]['item_discount_value'] += round($p['unit_gross_price'] * $p['quantity'] - $g, 2); $prods[$k]['total_gross_value_after_discount'] += $g;
        }
    }
    $tot = round($tot, 2);
    return ['id' => $id, 'id_shop' => 3, 'id_client' => $cl, 'is_b2b_client' => 1, 'invoice_number' => 'F-3-' . substr($date, 0, 4) . '-' . str_pad((string) (100 + $num), 4, '0', STR_PAD_LEFT),
        'invoice_type' => 'INVOICE', 'consignee_name' => $c['company_name'], 'consignee_tax_number' => $c['tax_number'] ?? '', 'consignee_address_1' => trim(($c['street'] ?? '') . ' ' . ($c['street_number'] ?? '')), 'consignee_address_2' => $c['city'] ?? '',
        'invoiced_date' => $date, 'due_date' => date('Y-m-d', strtotime($date . ' +' . $delai . ' days')), 'deferral_invoice' => $differe ? 1 : 0, 'was_paid' => 0, 'date_of_payment' => null,
        'invoice_value' => $tot, 'invoice_value_after_corrections' => $tot, 'total_gross' => $tot, 'total_tax' => round($tva, 2), 'total_net' => round($tot - $tva, 2),
        'was_sent_peppol' => 0, 'peppol_status' => null, 'peppol_error' => null, 'date_last_emailed' => null, 'corrections' => [],
        'products' => array_values(array_map(static fn ($p) => $p + ['total_gross_value_after_discount' => round($p['total_gross_value_after_discount'], 2)], $prods)),
        'tickets' => array_map(static fn ($t) => ['id' => $t['id'], 'ticket_key' => $t['ticket_key'], 'insert_timestamp' => $t['insert_timestamp'], 'total_gross_amount_after_discount' => $t['total_gross_amount_after_discount'], 'remark' => $t['remark']], $tickets)];
}

function bancFacEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancFacFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $E = json_decode((string) @file_get_contents(bancFacFichier()), true);
    if (!is_array($E) || !isset($E['factures'])) { return bancFacEtat(bancFacDepart()); }
    // Les clés numériques reviennent en texte du JSON : on les remet en nombres.
    foreach (['attente', 'differes', 'factures'] as $k) { $E[$k] = array_combine(array_map('intval', array_keys($E[$k])), array_values($E[$k])) ?: []; }
    return $E;
}

function bancFacNote(string $m, string $chem, $b): void
{
    $f = sys_get_temp_dir() . '/banc-factures-ecrit.json';
    $J = json_decode((string) @file_get_contents($f), true) ?: [];
    $J[] = [$m, $chem, $b];
    file_put_contents($f, json_encode($J, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/** Les lignes d'une facture après ses corrections. */
function bancFacApres(array $f): array
{
    $L = [];
    foreach ($f['products'] as $p) {
        $q = $p['quantity'];
        foreach ($f['corrections'] as $c) { if (isset($c['quantities'][$p['group_key']])) { $q = $c['quantities'][$p['group_key']]; } }
        $rem = $p['quantity'] > 0 ? round($p['item_discount_value'] * $q / $p['quantity'], 2) : 0;
        $L[] = $p + ['quantity_original' => $p['quantity'], 'quantity_after_corrections' => $q, 'total_gross_value_after_discount' => round($p['unit_gross_price'] * $q - $rem, 2)];
        $L[count($L) - 1]['total_gross_value_after_discount'] = round($p['unit_gross_price'] * $q - $rem, 2);
    }
    return $L;
}

/** Une facture telle que la liste la rend (sans ses lignes). */
function bancFacListe(array $f): array { $x = $f; unset($x['products'], $x['tickets']); foreach ($x['corrections'] as &$c) { unset($c['quantities']); } return $x; }

function bancFacClient(int $id): array
{
    $c = bancDonnees()['b2b'][$id] ?? ['id' => $id, 'company_name' => 'client ' . $id];
    $termes = [800 => 30, 804 => 14];
    return array_merge($c, ['is_b2b' => 1, 'can_deferral' => isset($termes[$id]) ? 1 : 0, 'payment_terms' => $termes[$id] ?? null, 'personal_discount_percent' => $id === 800 ? 5 : 0,
        'peppol_identifier' => in_array($id, [800, 802, 804], true) ? '0208:' . preg_replace('/\D/', '', (string) ($c['tax_number'] ?? '')) : null, 'email' => 'compta@exemple.test']);
}

/** Les PDF des Factures. → [code, octets, type] ou null. */
function bancFacBinaire(string $chem, bool $magasin): ?array
{
    if (!preg_match('#^/(invoices/\d+/document|corrections/\d+/document|shops/3/invoices/summary)$#', $chem)) { return null; }
    return [200, bancAchPdf('Banc TF Buddy : ' . $chem), 'application/pdf'];
}

/** Le TF Buddy simulé des Factures : [code, corps] ou null si la route n'est pas la sienne. */
function bancFactures(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    if (!preg_match('#^/(shops/3/clients/(invoice-pending|deferral-pending|\d+/transactions/(invoice|deferral)-pending|\d+/transactions/generate-(invoice|deferral)|\d+/unpaid-invoices)|shops/3/invoices|invoices/|corrections/\d+|client/\d+/invoices/reminders/)#', $chem)) { return null; }
    $E = bancFacEtat();
    $ecrit = $m !== 'GET';
    if ($ecrit && !$magasin) { return [403, ['status' => 'error', 'description' => 'FORBIDDEN', 'errors' => []]]; }
    if ($ecrit) { bancFacNote($m, $chem, $b); }

    if ($m === 'GET' && preg_match('#^/shops/3/clients/(invoice|deferral)-pending$#', $chem, $mm)) {
        $src = $mm[1] === 'invoice' ? $E['attente'] : $E['differes'];
        return [200, ['data' => array_values(array_map('bancFacClient', array_keys(array_filter($src))))]];
    }
    if ($m === 'GET' && preg_match('#^/shops/3/clients/(\d+)/transactions/(invoice|deferral)-pending$#', $chem, $mm)) {
        $src = $mm[2] === 'invoice' ? $E['attente'] : $E['differes'];
        return [200, ['data' => array_values($src[(int) $mm[1]] ?? [])]];
    }
    if ($m === 'POST' && preg_match('#^/shops/3/clients/(\d+)/transactions/generate-(invoice|deferral)$#', $chem, $mm)) {
        $cl = (int) $mm[1]; $k = $mm[2] === 'invoice' ? 'attente' : 'differes';
        $pris = array_values(array_filter($E[$k][$cl] ?? [], static fn ($t) => in_array($t['id'], array_map('intval', (array) ($b['transactions'] ?? [])), true)));
        if (count($pris) !== count((array) ($b['transactions'] ?? [])) || $pris === []) { return [404, ['status' => 'error', 'description' => 'TRANSACTIONS_ALREADY_INVOICED', 'errors' => []]]; }
        $E['n']++; $id = 6000 + $E['n'];
        $remise = $k === 'differes' && !empty($b['include_personal_discount']) ? (float) bancFacClient($cl)['personal_discount_percent'] : 0.0;
        $E['factures'][$id] = bancFacNouvelle($id, $cl, (string) $b['invoiced_date'], $pris, $k === 'differes', (int) ($b['term_payment'] ?? 14), $remise, $E['n']);
        if (!empty($b['po_hash'])) { $E['factures'][$id]['reference_comment'] = 'Bon de commande ' . $b['po_hash']; }
        $E[$k][$cl] = array_values(array_filter($E[$k][$cl], static fn ($t) => !in_array($t['id'], array_column($pris, 'id'), true)));
        if ($E[$k][$cl] === []) { unset($E[$k][$cl]); }
        bancFacEtat($E);
        return [201, ['status' => 'success', 'message' => 'Invoice generated', 'inserted_id' => $id]];
    }
    if ($m === 'GET' && $chem === '/shops/3/invoices') {
        $d = (string) ($Q['date'] ?? '');
        $L = array_filter($E['factures'], static fn ($f) => $d === '' || str_starts_with($f['invoiced_date'], $d));
        return [200, ['data' => array_values(array_map('bancFacListe', $L))]];
    }
    if ($m === 'GET' && preg_match('#^/shops/3/clients/(\d+)/unpaid-invoices$#', $chem, $mm)) {
        return [200, ['data' => array_values(array_map('bancFacListe', array_filter($E['factures'], static fn ($f) => $f['id_client'] === (int) $mm[1] && !$f['was_paid'])))]];
    }
    if (preg_match('#^/invoices/(\d+)(/[a-z/]+)?$#', $chem, $mm)) {
        $id = (int) $mm[1]; $f = $E['factures'][$id] ?? null; $suite = $mm[2] ?? '';
        if ($f === null) { return [404, ['status' => 'error', 'description' => 'INVOICE_NOT_FOUND', 'errors' => []]]; }
        if ($m === 'GET' && $suite === '') {
            if (($Q['target'] ?? '') === 'credit_note') {
                $lines = array_map(static fn ($p) => ['group_key' => $p['group_key'], 'id_product' => $p['id_product'], 'product_name' => $p['product_name'], 'vat_rate' => $p['item_tax_perc'],
                    'unit_gross_price' => $p['unit_gross_price'], 'quantity' => $p['quantity_after_corrections'], 'gross' => $p['total_gross_value_after_discount'],
                    'net' => round($p['total_gross_value_after_discount'] / 1.06, 2), 'vat' => round($p['total_gross_value_after_discount'] - $p['total_gross_value_after_discount'] / 1.06, 2)], bancFacApres($f));
                return [200, ['data' => ['invoice' => bancFacListe($f), 'lines' => $lines]]];
            }
            if (!empty($Q['with_corrections']) || !empty($Q['include'])) {
                return [200, ['data' => ['invoice' => bancFacListe($f), 'after_corrections' => ['grouped_products' => bancFacApres($f)], 'corrections' => bancFacListe($f)['corrections']]]];
            }
            return [200, ['data' => bancFacListe($f)]];
        }
        if ($m === 'GET' && $suite === '/transactions') { return [200, ['data' => $f['tickets']]]; }
        if ($m === 'PATCH' && $suite === '') {
            if (!empty($b['date_of_payment'])) { $f['was_paid'] = 1; $f['date_of_payment'] = $b['date_of_payment']; }
            $E['factures'][$id] = $f; bancFacEtat($E);
            return [200, ['status' => 'success']];
        }
        if ($m === 'POST' && $suite === '/email') { $E['factures'][$id]['date_last_emailed'] = date('Y-m-d'); bancFacEtat($E); return [200, ['status' => 'success', 'message' => 'sent']]; }
        if ($m === 'POST' && $suite === '/send/peppol') {
            if (!bancFacClient($f['id_client'])['peppol_identifier']) {
                $E['factures'][$id]['peppol_status'] = 'ERROR'; $E['factures'][$id]['peppol_error'] = 'Le destinataire n’est pas inscrit sur Peppol.'; bancFacEtat($E);
                return [422, ['status' => 'error', 'description' => 'PEPPOL_PARTICIPANT_NOT_FOUND', 'errors' => []]];
            }
            $E['factures'][$id]['was_sent_peppol'] = 1; $E['factures'][$id]['peppol_status'] = 'DELIVERED'; $E['factures'][$id]['peppol_error'] = null; bancFacEtat($E);
            return [200, ['status' => 'success']];
        }
        if ($m === 'POST' && $suite === '/corrections') {
            $avant = 0.0; foreach (bancFacApres($f) as $p) { $avant += $p['total_gross_value_after_discount']; }
            $apres = 0.0; $q = [];
            foreach ((array) ($b['desired_lines'] ?? []) as $l) { $apres += (float) $l['total_gross_value_after_discount']; $q[$l['group_key']] = $l['quantity']; }
            foreach ($f['products'] as $p) { if (!isset($q[$p['group_key']])) { $q[$p['group_key']] = 0; } }
            $E['nc']++;
            $E['factures'][$id]['corrections'][] = ['id' => 7000 + $E['nc'], 'correction_number' => 'NC-3-' . date('Y') . '-' . str_pad((string) $E['nc'], 4, '0', STR_PAD_LEFT),
                'invoiced_date' => date('Y-m-d'), 'total_gross' => round($apres - $avant, 2), 'was_sent_peppol' => 0, 'quantities' => $q];
            $E['factures'][$id]['invoice_value_after_corrections'] = round($apres, 2);
            bancFacEtat($E);
            return [200, ['status' => 'success', 'inserted_id' => 7000 + $E['nc']]];
        }
        return [404, ['status' => 'error', 'description' => 'NOT_FOUND', 'errors' => []]];
    }
    if ($m === 'POST' && preg_match('#^/corrections/(\d+)/send/peppol$#', $chem, $mm)) {
        foreach ($E['factures'] as $id => $f) {
            foreach ($f['corrections'] as $k => $c) { if ($c['id'] === (int) $mm[1]) { $E['factures'][$id]['corrections'][$k]['was_sent_peppol'] = 1; bancFacEtat($E); return [200, ['status' => 'success']]; } }
        }
        return [404, ['status' => 'error', 'description' => 'CORRECTION_NOT_FOUND', 'errors' => []]];
    }
    if ($m === 'POST' && preg_match('#^/client/(\d+)/invoices/reminders/(soft|hard)$#', $chem)) { return [200, ['status' => 'success']]; }
    return null;
}
