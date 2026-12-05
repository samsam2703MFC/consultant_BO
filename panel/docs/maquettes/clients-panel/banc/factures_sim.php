<?php
declare(strict_types=1);
/* Banc : le menu Finances › Factures et Paiements différés de TF Buddy simulé (03/12/2026), pour Les chiffres › Factures
 * (panel/src/factures.php). Magasin 3. TOUT EST FICTIF : les clients sont les entreprises du banc (banc.php, 800 et
 * suivants), les tickets à facturer, les factures émises, leurs numéros, leurs montants, leurs paiements et leur état
 * Peppol. L'état vit dans un fichier temporaire : chaque écriture s'y garde (et se note dans banc-factures-ecrit.json) ;
 * GET /banc/factures-raz le remet à zéro. Comme TF Buddy : le compte consultant lit ; les écritures ne répondent qu'au
 * compte du magasin. Les formes suivent le panel TF Buddy (dépôt ThaiZu/tfb-panel, InvoiceRepository.php) et la
 * spécification test.tfbuddy.com/docs/openapi.json.
 * 04/12/2026 (audit de reprise, lot 1) : Peppol comme en ligne — les participants du magasin (aucun au départ ;
 * `POST /shops/3/peppol-participants` `[]` l'inscrit), la fiche des entreprises (`GET /shops/3/clients/{id}`, identifiant
 * Peppol, 808 sans rue), un envoi « PENDING » qui se règle ~8 s plus tard (remis, ou refusé avec le JSON du point d'accès :
 * R008 adresse vide, RECIPIENT_NOT_IN_PEPPOL), des refus de départ de la forme vue en ligne (R008, R120, destinataire),
 * un ancien refus suivi d'un envoi réussi ; le destinataire et la référence d'une facture (PATCH), le bon de commande, la
 * remarque et les remises d'un ticket (PATCH /transactions/{t}, …/products), les entreprises aux impayés, toutes les
 * factures d'un client, la note de crédit complète (prix, remise, ligne ajoutée).
 * 04/12/2026 (audit fonctionnel, les bloquants) : les formes vues en ligne (GET des factures réelles) —
 *   - `/invoices/{id}` ne porte ni `was_paid` ni `invoice_value` : `total_gross`, `total_net`, `total_tax`, `vat_groups`
 *     ({"6.00": {net, vat}}, la TVA arrondie ligne par ligne) ; la liste porte `was_paid` et `invoice_value`, pas les
 *     totaux HT et TVA ;
 *   - une facture non différée est payée à la caisse (`was_paid` 1, sans `date_of_payment`) ; une différée l'est à sa
 *     date de paiement ;
 *   - le `total_gross` d'une note de crédit est le total de la facture APRÈS elle ; ses lignes (`products`) sont ce
 *     qu'elle retire, en négatif ;
 *   - TF Buddy envoie par Peppol une entreprise sans identifiant (il la cherche par son numéro de TVA) ; sans TVA non
 *     plus : RECIPIENT_NOT_IN_PEPPOL ;
 *   - l'état s'écrit d'un coup (fichier temporaire puis renommé) : un worker ne lit jamais un fichier à moitié écrit.
 * 04/12/2026 (audit fonctionnel, part 2 « Différent » et « Confort ») : encore les formes vues en ligne —
 *   - chaque pièce porte son émetteur figé (`consignor_*` : le libellé du magasin, sa rue, « CP ville », sa TVA, son
 *     téléphone, son IBAN), et `po_hash` (le bon de commande d'un différé, que `generate-deferral` reçoit) ;
 *   - la liste du mois ne porte jamais les notes de crédit (`corrections`) ; `/invoices/{id}` non plus, sauf avec
 *     `with_corrections=1` (et alors `after_corrections`) ;
 *   - les tickets d'une facture (`/invoices/{id}/transactions`) portent leur moyen de paiement (`id_payment_type`) ;
 *   - une facture différée entièrement créditée (0 €), échue : ni à payer ni en retard (Confort 2). */

function bancFacFichier(): string { return sys_get_temp_dir() . '/banc-factures.json'; }

/** L'émetteur figé sur chaque pièce (`consignor_*`), comme en ligne : le libellé du magasin, pas la raison sociale. FICTIF. */
function bancFacEmetteur(): array
{
    return ['consignor_name' => 'Atelier by Max & Sandra - Gosselies', 'consignor_address_1' => 'rue de l’Exemple 12', 'consignor_address_2' => '6041 Gosselies',
        'consignor_tax_number' => 'BE0000000097', 'consignor_phone' => '+32 71 00 00 00', 'consignor_bank' => 'BE00000000000000'];
}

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

/** Les refus Peppol, dans la forme du point d'accès (le texte JSON que TF Buddy garde dans `peppol_error`). FICTIFS. */
function bancFacRefus(string $quoi): string
{
    $r008 = static fn ($el) => ['rule' => 'PEPPOL-EN16931-R008', 'flag' => 'fatal', 'message' => 'Document MUST not contain empty elements.',
        'location' => '/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/' . $el];
    return (string) json_encode(match ($quoi) {
        'adresse' => ['status' => 'ERROR', 'errors' => [$r008('cbc:StreetName'), $r008('cbc:CityName'), $r008('cbc:PostalZone')]],
        'ligne' => ['status' => 'ERROR', 'errors' => [['rule' => 'PEPPOL-EN16931-R120', 'flag' => 'fatal', 'message' => 'Invoice line net amount MUST equal (Invoiced quantity * (Item net price/item price base quantity) + Sum of invoice line charge amount - sum of invoice line allowance amount', 'location' => '/Invoice/cac:InvoiceLine[2]']]],
        default => ['status' => 'ERROR', 'code' => 'RECIPIENT_NOT_IN_PEPPOL', 'message' => 'Receiver not found in the Peppol network (SML lookup failed)'],
    }, JSON_UNESCAPED_SLASHES);
}

/** Les entreprises du banc qui ont un identifiant Peppol (0208 + leur numéro d'entreprise). 808 n'a pas de rue. */
const BANC_FAC_PEPPOL = [800, 802, 803, 804, 805, 808];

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
        // 04/12/2026 : les refus vus en ligne — l'adresse vide (Garage Dumont, 808), une ligne (R120) ; un envoi en cours.
        [808, -15, [[5, 10], [4, 10]], 0, null, 'adresse'], [803, -10, [[7, 2], [8, 2]], 0, null, 'ligne'], [802, -4, [[1, 4], [4, 4]], 0, null, 'encours'],
        // 04/12/2026 (Confort 2) : un différé de 806 entièrement crédité (0 €), son échéance passée.
        [806, -20, [[5, 10], [2, 4]], 1, null, null],
    ];
    $F = []; $n = 0; $P = bancFacProduits();
    foreach ($E as [$cl, $dec, $L, $diff, $paye, $pep]) {
        $n++; $id = 6000 + $n;
        // Comme en ligne : une facture non différée est payée à la caisse ; celles restées à payer sont des différés.
        if (!$diff && $paye === null) { $diff = 1; }
        $t = bancFacTicket(930000 + $n, $dec, '12:00', $L);
        $F[$id] = bancFacNouvelle($id, $cl, $t['insert_timestamp'] ? substr($t['insert_timestamp'], 0, 10) : date('Y-m-d'), [$t], (bool) $diff, $diff ? ($cl === 800 ? 30 : 14) : 14, 0.0, $n);
        if ($paye !== null && $diff) { $F[$id]['was_paid'] = 1; $F[$id]['date_of_payment'] = date('Y-m-d', strtotime($paye . ' days')); }
        if ($pep === 'envoyee') { $F[$id]['was_sent_peppol'] = 1; $F[$id]['peppol_status'] = 'DELIVERED'; }
        if ($pep === 'erreur') { $F[$id]['peppol_status'] = 'ERROR'; $F[$id]['peppol_error'] = bancFacRefus('destinataire'); }
        if ($pep === 'adresse' || $pep === 'ligne') { $F[$id]['peppol_status'] = 'ERROR'; $F[$id]['peppol_error'] = bancFacRefus($pep); }
        if ($pep === 'encours') { $F[$id]['peppol_status'] = 'PENDING'; $F[$id]['banc_envoi'] = time() + 3600; }
    }
    // Un ancien refus (R120), puis un envoi réussi : TF Buddy garde le texte du refus.
    $F[6005]['peppol_error'] = bancFacRefus('ligne');
    // Une note de crédit sur la facture 6002 (deux jus en moins).
    // Comme TF Buddy : `total_gross` = la facture après la note ; ses lignes, ce qu'elle retire (en négatif).
    $apres = round($F[6002]['invoice_value'] - 6.80, 2);
    $F[6002]['corrections'][] = ['id' => 7001, 'correction_number' => 'NC-3-2026-0004', 'invoice_type' => 'CORRECTION', 'invoiced_date' => date('Y-m-d', strtotime('-50 days')), 'total_gross' => $apres,
        'total_net' => round($apres - round($apres - $apres / 1.06, 2), 2), 'total_tax' => round($apres - $apres / 1.06, 2), 'was_sent_peppol' => 1, 'quantities' => ['8|3.40|6' => 8],
        'products' => [bancFacLigneNc('8|3.40|6', 8, 'Jus d’orange pressé', 3.40, 6, -2, -6.80)]] + bancFacEmetteur();
    $F[6002]['invoice_value_after_corrections'] = $apres;
    // Le différé de 806 (6019) entièrement crédité : la note retire tout, la facture vaut 0 € après elle.
    $F[6019]['corrections'][] = ['id' => 7005, 'correction_number' => 'NC-3-2026-0005', 'invoice_type' => 'CORRECTION', 'invoiced_date' => date('Y-m-d', strtotime('-10 days')), 'total_gross' => 0.0,
        'total_net' => 0.0, 'total_tax' => 0.0, 'was_sent_peppol' => 0, 'correction_reason' => 'commande annulée', 'quantities' => ['5|1.60|6' => 0, '2|3.10|6' => 0],
        'products' => [bancFacLigneNc('5|1.60|6', 5, 'Couque au beurre', 1.60, 6, -10, -16.00), bancFacLigneNc('2|3.10|6', 2, 'Pain Doré', 3.10, 6, -4, -12.40)]] + bancFacEmetteur();
    $F[6019]['invoice_value_after_corrections'] = 0.0;
    // Le bon de commande d'un différé (`po_hash`, imprimé « PO# » sur l'original).
    $F[6001]['po_hash'] = 'BC-2026-097'; $F[6010]['po_hash'] = 'BC-2026-118';
    return ['attente' => $A, 'differes' => $D, 'factures' => $F, 'n' => $n, 'nc' => 5, 'participants' => []];
}

/** Une facture fictive, dans la forme de TF Buddy. */
function bancFacNouvelle(int $id, int $cl, string $date, array $tickets, bool $differe, int $delai, float $remisePct, int $num): array
{
    $c = bancDonnees()['b2b'][$cl] ?? ['company_name' => 'client ' . $cl, 'tax_number' => '', 'city' => ''];
    $tot = 0.0; $tva = 0.0; $prods = []; $vg = [];
    foreach ($tickets as $t) {
        foreach ($t['products'] as $p) {
            $g = round($p['unit_gross_price'] * $p['quantity'] - $p['item_discount_value'] - ($remisePct > 0 ? $p['unit_gross_price'] * $p['quantity'] * $remisePct / 100 : 0), 2);
            $tl = round($g - $g / (1 + $p['item_tax_perc'] / 100), 2);
            $tot += $g; $tva += $tl;
            // La TVA par taux, comme TF Buddy : arrondie ligne par ligne (le recalcul depuis le TTC s'en écarte d'un cent).
            $kt = number_format((float) $p['item_tax_perc'], 2, '.', '');
            $vg[$kt] = ['net' => round(($vg[$kt]['net'] ?? 0) + $g - $tl, 2), 'vat' => round(($vg[$kt]['vat'] ?? 0) + $tl, 2)];
            $k = $p['id_product'] . '|' . number_format($p['unit_gross_price'], 2, '.', '') . '|' . $p['item_tax_perc'];
            if (!isset($prods[$k])) { $prods[$k] = ['group_key' => $k, 'id_product' => $p['id_product'], 'product_name' => $p['product_name'], 'unit_gross_price' => $p['unit_gross_price'], 'quantity' => 0, 'item_tax_perc' => $p['item_tax_perc'], 'item_discount_value' => 0.0, 'total_gross_value_after_discount' => 0.0]; }
            $prods[$k]['quantity'] += $p['quantity']; $prods[$k]['item_discount_value'] += round($p['unit_gross_price'] * $p['quantity'] - $g, 2); $prods[$k]['total_gross_value_after_discount'] += $g;
        }
    }
    $tot = round($tot, 2);
    return ['id' => $id, 'id_shop' => 3, 'id_client' => $cl, 'is_b2b_client' => 1, 'invoice_number' => 'F-3-' . substr($date, 0, 4) . '-' . str_pad((string) (100 + $num), 4, '0', STR_PAD_LEFT),
        'invoice_type' => 'INVOICE', 'consignee_name' => $c['company_name'], 'consignee_tax_number' => $c['tax_number'] ?? '', 'consignee_address_1' => trim(($c['street'] ?? '') . ' ' . ($c['street_number'] ?? '')), 'consignee_address_2' => $c['city'] ?? '',
        // Non différée : payée à la caisse (TF Buddy : `was_paid` 1, sans date de paiement ni échéance).
        'invoiced_date' => $date, 'due_date' => $differe ? date('Y-m-d', strtotime($date . ' +' . $delai . ' days')) : null, 'deferral_invoice' => $differe ? 1 : 0, 'was_paid' => $differe ? 0 : 1, 'date_of_payment' => null,
        'invoice_value' => $tot, 'invoice_value_after_corrections' => $tot, 'total_gross' => $tot, 'total_tax' => round($tva, 2), 'total_net' => round($tot - $tva, 2), 'vat_groups' => $vg,
        'was_sent_peppol' => 0, 'peppol_status' => null, 'peppol_error' => null, 'date_last_emailed' => null, 'po_hash' => null, 'corrections' => [],
        'products' => array_values(array_map(static fn ($p) => $p + ['total_gross_value_after_discount' => round($p['total_gross_value_after_discount'], 2)], $prods)),
        // Le moyen de paiement de chaque ticket (`id_payment_type`, CAI_PAIEMENTS) : 0 non payé (un différé), sinon espèces ou carte.
        'tickets' => array_map(static fn ($t) => ['id' => $t['id'], 'ticket_key' => $t['ticket_key'], 'insert_timestamp' => $t['insert_timestamp'], 'total_gross_amount_after_discount' => $t['total_gross_amount_after_discount'],
            'remark' => $t['remark'], 'po_hash' => $t['po_hash'] ?? null, 'id_payment_type' => $differe ? 0 : ($t['id'] % 2 ? 1 : 2)], $tickets)] + bancFacEmetteur();
}

/**
 * Les envois Peppol en attente (`banc_envoi` : l'heure où le point d'accès répond) : remis, ou refusés comme en ligne
 * (805 : pas inscrit ; une entreprise sans rue : R008).
 */
function bancFacResoudre(array $E): array
{
    $fin = static function (array $d, int $cl): array {
        if (empty($d['banc_envoi']) || $d['banc_envoi'] > time()) { return $d; }
        unset($d['banc_envoi']);
        $c = bancFacFiche($cl);
        // Sans identifiant Peppol, TF Buddy cherche l'entreprise par son numéro de TVA : sans TVA non plus, introuvable.
        $introuvable = $cl === 805 || (trim((string) ($c['peppol_identifier'] ?? '')) === '' && trim((string) ($c['tax_number'] ?? '')) === '');
        $refus = $introuvable ? 'destinataire' : (trim((string) ($c['street'] ?? '')) === '' ? 'adresse' : null);
        if ($refus !== null) { $d['peppol_status'] = 'ERROR'; $d['peppol_error'] = bancFacRefus($refus); $d['was_sent_peppol'] = 0; }
        else { $d['peppol_status'] = 'DELIVERED'; $d['was_sent_peppol'] = 1; }
        return $d;
    };
    $change = false;
    foreach ($E['factures'] as $id => $f) {
        $g = $fin($f, (int) $f['id_client']);
        foreach ($g['corrections'] as $k => $c) { $g['corrections'][$k] = $fin($c, (int) $f['id_client']); }
        if ($g !== $f) { $E['factures'][$id] = $g; $change = true; }
    }
    return $change ? bancFacEtat($E) : $E;
}

function bancFacEtat(?array $E = null): array
{
    if ($E !== null) {
        // D'un coup : écrit à côté puis renommé (atomique), pour qu'un autre worker ne lise jamais un fichier à moitié écrit
        // (un JSON tronqué remettait tout au départ : vu par l'audit du 04/12/2026).
        $tmp = bancFacFichier() . '.' . getmypid() . '.tmp';
        file_put_contents($tmp, json_encode($E, JSON_UNESCAPED_UNICODE), LOCK_EX);
        rename($tmp, bancFacFichier());
        return $E;
    }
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
    // La dernière note de crédit complète (04/12/2026 : prix, remise, ligne ajoutée) donne l'état final.
    $der = null;
    foreach ($f['corrections'] as $c) { if (isset($c['lignes'])) { $der = $c['lignes']; } }
    if ($der !== null) {
        $orig = array_column($f['products'], 'quantity', 'group_key');
        return array_map(static fn ($l) => $l + ['quantity_original' => $orig[$l['group_key']] ?? 0, 'quantity_after_corrections' => $l['quantity']], $der);
    }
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

/** Une facture telle que la liste la rend : `was_paid`, `invoice_value`, sans ses lignes ni ses totaux HT et TVA. */
function bancFacListe(array $f): array
{
    // Ni ses notes de crédit : la liste de TF Buddy ne les porte jamais (0 facture sur 1 239 en 2026, audit du 04/12/2026).
    $x = $f; unset($x['products'], $x['tickets'], $x['banc_envoi'], $x['total_net'], $x['total_tax'], $x['vat_groups'], $x['corrections']);
    return $x;
}

/**
 * Une facture telle que `/invoices/{id}` la rend : ni `was_paid` ni `invoice_value` ; ses totaux, sa TVA par taux ; ses
 * notes avec leurs lignes seulement avec `with_corrections=1` ($notes).
 */
function bancFacDetail(array $f, bool $notes = true, bool $lignes = false): array
{
    $x = $f; unset($x['products'], $x['tickets'], $x['banc_envoi'], $x['was_paid'], $x['invoice_value'], $x['invoice_value_after_corrections']);
    // Décision 11 (05/12/2026) : avec `include=products`, les lignes de la facture telle qu'elle a été émise
    // (`grouped_products`). Une HYPOTHÈSE : la forme réelle de cette lecture n'a pas été vue.
    if ($lignes) { $x['grouped_products'] = $f['products']; }
    if (!$notes) { unset($x['corrections']); return $x; }
    foreach ($x['corrections'] as &$c) { unset($c['quantities'], $c['lignes'], $c['banc_envoi']); }
    return $x;
}

/** Une ligne d'une note de crédit, comme TF Buddy : ce qu'elle retire, en négatif (quantité, TTC, HT, TVA). */
function bancFacLigneNc(string $cle, int $idp, string $nom, float $pu, float $taux, float $q, float $ttc): array
{
    $tva = round($ttc - $ttc / (1 + $taux / 100), 2);
    return ['group_key' => $cle, 'id_product' => $idp, 'product_name' => $nom, 'unit_gross_price' => $pu, 'quantity' => $q, 'item_tax_perc' => $taux, 'item_discount_value' => 0,
        'total_gross_value_after_discount' => round($ttc, 2), 'total_tax_value_after_discount' => $tva, 'total_net_value_after_discount' => round($ttc - $tva, 2)];
}

function bancFacClient(int $id): array
{
    $c = bancDonnees()['b2b'][$id] ?? ['id' => $id, 'company_name' => 'client ' . $id];
    $termes = [800 => 30, 804 => 14];
    return array_merge($c, ['is_b2b' => 1, 'can_deferral' => isset($termes[$id]) ? 1 : 0, 'payment_terms' => $termes[$id] ?? null, 'personal_discount_percent' => $id === 800 ? 5 : 0,
        'peppol_identifier' => in_array($id, BANC_FAC_PEPPOL, true) ? '0208:' . preg_replace('/\D/', '', (string) ($c['tax_number'] ?? '')) : null, 'email' => 'compta@exemple.test']);
}

/** La fiche d'une entreprise (`GET /shops/3/clients/{id}`), avec son identifiant Peppol (vérifié pour 800 et 802). */
function bancFacFiche(int $id): ?array
{
    $c = bancDonnees()['b2b'][$id] ?? null;
    if ($c === null) { return null; }
    unset($c['password_hash']);
    $p = in_array($id, BANC_FAC_PEPPOL, true);
    return array_merge($c, ['peppol_identifier' => $p ? '0208:' . preg_replace('/\D/', '', (string) $c['tax_number']) : null, 'peppol_verified' => $p ? (in_array($id, [800, 802], true) ? 1 : 0) : null]);
}

/** Un ticket encore à facturer ou en différé : [clé, client, index] ou null. */
function bancFacTrouveTicket(array $E, int $t): ?array
{
    foreach (['attente', 'differes'] as $k) {
        foreach ($E[$k] as $cl => $T) { foreach ($T as $i => $x) { if ((int) $x['id'] === $t) { return [$k, $cl, $i]; } } }
    }
    return null;
}

/** Les PDF des Factures (le chemin avec sa requête : `?lang=` est dit dans le PDF simulé). → [code, octets, type] ou null. */
function bancFacBinaire(string $chem, bool $magasin): ?array
{
    $p = (string) parse_url($chem, PHP_URL_PATH);
    if (!preg_match('#^/(invoices/\d+/document|corrections/\d+/document|shops/3/invoices/summary)$#', $p)) { return null; }
    parse_str((string) parse_url($chem, PHP_URL_QUERY), $q);
    return [200, bancAchPdf('Banc TF Buddy : ' . $p . (isset($q['lang']) ? ' (langue ' . $q['lang'] . ')' : '')), 'application/pdf'];
}

/**
 * Le ZIP des factures cochées (lot 4, 04/12/2026 ; `POST /invoices/zip`, corps = la liste des ids en texte, comme le panel
 * TF Buddy) : un vrai ZIP, un PDF simulé par facture, dans la langue d'`Accept-Language`. L'appel est noté (ids, langue).
 * → [code, octets, type] ou null si la route n'est pas la sienne.
 */
function bancFacZip(string $chem, mixed $corps, ?string $langue): ?array
{
    if ($chem !== '/invoices/zip') { return null; }
    bancFacNote('POST', $chem, ['ids' => $corps, 'Accept-Language' => $langue]);
    if (!is_array($corps) || $corps === [] || array_filter($corps, static fn ($x) => !is_string($x) || !ctype_digit($x)) !== []) {
        return [422, json_encode(['description' => 'INVALID_INVOICE_IDS']), 'application/json'];
    }
    $E = bancFacEtat();
    $f = (string) tempnam(sys_get_temp_dir(), 'banc-fac-zip');
    $z = new ZipArchive();
    $z->open($f, ZipArchive::OVERWRITE);
    foreach ($corps as $id) {
        $num = (string) ($E['factures'][(int) $id]['invoice_number'] ?? $id);
        $z->addFromString('Facture_' . $num . '.pdf', bancAchPdf('Banc TF Buddy : facture ' . $num . ' (langue ' . ($langue ?? '-') . ')'));
    }
    $z->close();
    $o = (string) file_get_contents($f);
    @unlink($f);
    return [200, $o, 'application/zip'];
}

/** Le TF Buddy simulé des Factures : [code, corps] ou null si la route n'est pas la sienne. */
function bancFactures(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    if (!preg_match('#^/(shops/3/clients/(invoice-pending|deferral-pending|\d+/transactions/(invoice|deferral)-pending|\d+/transactions/generate-(invoice|deferral)|\d+/unpaid-invoices|\d+/invoices$|\d+$)|shops/3/invoices|shops/3/peppol-participants|shops/3/unpaid-invoices/clients|invoices/|corrections/\d+|client/\d+/invoices/reminders/|transactions/\d+(/products)?$)#', $chem)) { return null; }
    $E = bancFacResoudre(bancFacEtat());
    // La fiche d'une entreprise : lue ici (son identifiant Peppol) ; ses écritures restent au banc des clients.
    if (preg_match('#^/shops/3/clients/(\d+)$#', $chem, $mm)) {
        if ($m !== 'GET' || ($c = bancFacFiche((int) $mm[1])) === null) { return null; }
        $X = bancCliEtat();   // décision 19 : la fiche relit les écritures du banc des clients
        if (in_array((int) $mm[1], $X['supprimes'], true)) { return null; }
        return [200, ['client' => array_merge($c, $X['clients'][$mm[1]] ?? []), 'profile' => bancCliProfil($X, bancDonnees(), (int) $mm[1])]];
    }
    // Le bon de commande, la remarque, les remises d'un ticket à facturer (les autres tickets : le banc de la caisse).
    if (preg_match('#^/transactions/(\d+)(/products)?$#', $chem, $mm)) {
        $o = bancFacTrouveTicket($E, (int) $mm[1]);
        if ($o === null || $m !== 'PATCH') { return null; }
        if (!$magasin) { return [403, ['status' => 'error', 'description' => 'FORBIDDEN', 'errors' => []]]; }
        bancFacNote($m, $chem, $b);
        [$k, $cl, $i] = $o; $t = &$E[$k][$cl][$i];
        if (!empty($mm[2])) {
            foreach ((array) $b as $x) { foreach ($t['products'] as &$p) { if ((int) $p['id_product'] === (int) ($x['id_product'] ?? 0)) { $p['item_discount_value'] = (float) $x['item_discount_value']; } } unset($p); }
            $tot = 0.0; foreach ($t['products'] as $p) { $tot += $p['unit_gross_price'] * $p['quantity'] - $p['item_discount_value']; }
            $t['total_gross_amount_after_discount'] = round($tot, 2);
        } else {
            if (array_key_exists('order_ref', (array) $b)) { $t['order_ref'] = $b['order_ref']; $t['po_hash'] = $b['order_ref'] !== '' ? $b['order_ref'] : null; }
            if (array_key_exists('remark', (array) $b)) { $t['remark'] = $b['remark']; }
        }
        unset($t);
        bancFacEtat($E);
        return [200, ['status' => 'success']];
    }
    $ecrit = $m !== 'GET';
    if ($ecrit && !$magasin) { return [403, ['status' => 'error', 'description' => 'FORBIDDEN', 'errors' => []]]; }
    if ($ecrit) { bancFacNote($m, $chem, $b); }

    if ($chem === '/shops/3/peppol-participants') {
        if ($m === 'POST') {
            if (array_filter($E['participants'], static fn ($p) => $p['is_active'])) { return [409, ['status' => 'error', 'description' => 'PEPPOL_PARTICIPANT_EXISTS', 'errors' => []]]; }
            $E['participants'][] = ['id' => 4, 'id_shop' => 3, 'identifier' => '0208:0000000097', 'is_active' => 1];
            bancFacEtat($E);
            return [201, ['status' => 'success', 'data' => $E['participants']]];
        }
        return [200, ['data' => $E['participants']]];
    }
    if ($m === 'GET' && $chem === '/shops/3/unpaid-invoices/clients') {
        $ids = array_values(array_unique(array_map(static fn ($f) => (int) $f['id_client'], array_filter($E['factures'], static fn ($f) => !$f['was_paid']))));
        return [200, ['data' => array_map(static fn ($id) => bancFacClient($id), $ids)]];
    }
    if ($m === 'GET' && preg_match('#^/shops/3/clients/(\d+)/invoices$#', $chem, $mm)) {
        return [200, ['data' => array_values(array_map('bancFacListe', array_filter($E['factures'], static fn ($f) => $f['id_client'] === (int) $mm[1])))]];
    }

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
        if (!empty($b['po_hash'])) { $E['factures'][$id]['po_hash'] = (string) $b['po_hash']; }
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
                return [200, ['data' => ['invoice' => bancFacDetail($f, false), 'lines' => $lines]]];
            }
            if (!empty($Q['with_corrections']) || !empty($Q['include'])) {
                $ac = bancFacApres($f);
                return [200, ['data' => ['invoice' => bancFacDetail($f, true, str_contains((string) ($Q['include'] ?? ''), 'products')), 'after_corrections' => ['grouped_products' => $ac, 'total_gross' => number_format(array_sum(array_column($ac, 'total_gross_value_after_discount')), 2, '.', '')],
                    'corrections' => bancFacDetail($f)['corrections']]]];
            }
            return [200, ['data' => bancFacDetail($f, false)]];
        }
        if ($m === 'GET' && $suite === '/transactions') { return [200, ['data' => $f['tickets']]]; }
        if ($m === 'PATCH' && $suite === '') {
            if (!empty($b['date_of_payment'])) { $f['was_paid'] = 1; $f['date_of_payment'] = $b['date_of_payment']; }
            foreach (['consignee_name', 'consignee_address_1', 'consignee_address_2', 'consignee_tax_number', 'reference_comment'] as $k) { if (array_key_exists($k, (array) $b)) { $f[$k] = $b[$k]; } }
            $E['factures'][$id] = $f; bancFacEtat($E);
            return [200, ['status' => 'success']];
        }
        if ($m === 'POST' && $suite === '/email') { $E['factures'][$id]['date_last_emailed'] = date('Y-m-d'); bancFacEtat($E); return [200, ['status' => 'success', 'message' => 'sent']]; }
        if ($m === 'POST' && $suite === '/send/peppol') {
            if (!array_filter($E['participants'], static fn ($p) => $p['is_active'])) { return [422, ['status' => 'error', 'description' => 'SHOP_NOT_PEPPOL_PARTICIPANT', 'errors' => []]]; }
            // Comme en ligne : accepté, en attente du point d'accès ; l'issue se lit en relisant la facture (~8 s).
            $E['factures'][$id]['peppol_status'] = 'PENDING'; $E['factures'][$id]['banc_envoi'] = time() + 8; bancFacEtat($E);
            return [200, ['status' => 'success', 'message' => 'queued']];
        }
        if ($m === 'POST' && $suite === '/corrections') {
            $avant = 0.0; $AV = [];
            foreach (bancFacApres($f) as $p) { $avant += $p['total_gross_value_after_discount']; $AV[$p['group_key']] = $p; }
            $apres = 0.0; $L = []; $AP = [];
            foreach ((array) ($b['desired_lines'] ?? []) as $l) { $apres += (float) $l['total_gross_value_after_discount']; $L[] = $l; $AP[(string) $l['group_key']] = $l; }
            if ($apres >= $avant) { return [422, ['status' => 'error', 'description' => 'CORRECTION_MUST_REDUCE', 'errors' => []]]; }
            // Les lignes de la note : ce qui change, ligne par ligne, en négatif (une ligne ajoutée, en positif).
            $NL = [];
            foreach (array_unique(array_merge(array_keys($AV), array_keys($AP))) as $k) {
                $x = $AP[$k] ?? null; $y = $AV[$k] ?? null; $r = $x ?? $y;
                $d = round((float) ($x['total_gross_value_after_discount'] ?? 0) - (float) ($y['total_gross_value_after_discount'] ?? 0), 2);
                $dq = (float) ($x['quantity'] ?? 0) - (float) ($y['quantity_after_corrections'] ?? 0);
                if (abs($d) < 0.005 && abs($dq) < 1e-9) { continue; }
                $NL[] = bancFacLigneNc((string) $k, (int) $r['id_product'], (string) $r['product_name'], (float) $r['unit_gross_price'], (float) ($r['item_tax_perc'] ?? 6), $dq, $d);
            }
            $E['nc']++;
            $tt = round($apres - $apres / 1.06, 2);
            $E['factures'][$id]['corrections'][] = ['id' => 7000 + $E['nc'], 'correction_number' => 'NC-3-' . date('Y') . '-' . str_pad((string) $E['nc'], 4, '0', STR_PAD_LEFT), 'invoice_type' => 'CORRECTION',
                'invoiced_date' => date('Y-m-d'), 'total_gross' => round($apres, 2), 'total_net' => round($apres - $tt, 2), 'total_tax' => $tt, 'was_sent_peppol' => 0, 'lignes' => $L, 'products' => $NL]
                + bancFacEmetteur();
            $E['factures'][$id]['invoice_value_after_corrections'] = round($apres, 2);
            bancFacEtat($E);
            return [200, ['status' => 'success', 'inserted_id' => 7000 + $E['nc']]];
        }
        return [404, ['status' => 'error', 'description' => 'NOT_FOUND', 'errors' => []]];
    }
    if ($m === 'POST' && preg_match('#^/corrections/(\d+)/send/peppol$#', $chem, $mm)) {
        foreach ($E['factures'] as $id => $f) {
            foreach ($f['corrections'] as $k => $c) {
                if ($c['id'] === (int) $mm[1]) { $E['factures'][$id]['corrections'][$k]['peppol_status'] = 'PENDING'; $E['factures'][$id]['corrections'][$k]['banc_envoi'] = time() + 8; bancFacEtat($E); return [200, ['status' => 'success', 'message' => 'queued']]; }
            }
        }
        return [404, ['status' => 'error', 'description' => 'CORRECTION_NOT_FOUND', 'errors' => []]];
    }
    if ($m === 'POST' && preg_match('#^/client/(\d+)/invoices/reminders/(soft|hard)$#', $chem)) { return [200, ['status' => 'success']]; }
    return null;
}
