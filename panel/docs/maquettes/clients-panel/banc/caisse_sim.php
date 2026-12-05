<?php
declare(strict_types=1);
/* Banc : le menu Ventes de TF Buddy simulé (03/12/2026), pour Les chiffres › Caisse (panel/src/caisse.php). Magasin 3.
 * Les tickets sont ceux de la maquette (panel/docs/maquettes/caisse/tickets-gosselies.json : les vrais tickets de trois
 * jours, l'heure, le montant, la remise, chaque ligne), décalés pour que le dernier jour soit aujourd'hui. FICTIF, comme
 * dans la maquette : le numéro des tickets, le mode de paiement, la caisse et la personne, le client des tickets pro (un
 * client B2B du banc), les corrections de départ, le statut des paires. L'état vit dans un fichier temporaire : chaque
 * écriture s'y garde (et se note dans banc-caisse-ecrit.json) ; GET /banc/caisse-raz le remet à zéro. Comme TF Buddy : le
 * compte consultant lit les tickets et les corrections ; les routes /panel/… du Contrôle et toutes les écritures ne
 * répondent qu'au compte du magasin. Les formes suivent le panel TF Buddy (dépôt ThaiZu/tfb-panel). */

function bancCaiFichier(): string { return sys_get_temp_dir() . '/banc-caisse.json'; }

/** Les tickets de la maquette, le dernier jour ramené à aujourd'hui : [jour => [tickets]]. */
function bancCaiTickets(): array
{
    static $J = null;
    if ($J !== null) { return $J; }
    $src = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/caisse/tickets-gosselies.json'), true);
    $jours = array_keys($src['jours']); sort($jours);
    $decal = (int) ((strtotime(date('Y-m-d')) - strtotime(end($jours))) / 86400);
    $J = [];
    foreach ($src['jours'] as $d => $T) { $J[date('Y-m-d', strtotime($d . ' ' . ($decal >= 0 ? '+' : '') . $decal . ' days'))] = $T; }
    ksort($J);
    return $J;
}

/** La portion d'un produit dont le nom la porte (« Frangipane — 1/4 »), comme TF Buddy la rend à côté du nom. */
function bancCaiPortion(string $nom): ?string { return preg_match('#—\s*(\d/\d)\s*$#u', $nom, $m) ? $m[1] : null; }

/** Les paiements tels que TF Buddy les nomme dans ses instantanés : des codes (« CASH »), sans numéro (vu en réel, 04/12/2026). */
const BANC_CAI_CODES = [0 => 'DEFERRED', 1 => 'CASH', 2 => 'CARD', 15 => 'WEBSHOP'];

function bancCaiPersonne(string $h): array { return $h < '11:00' ? [57, 'Julie'] : ($h < '15:00' ? [58, 'Nadia'] : [59, 'Sarah']); }

/** Un ticket de la maquette, dans la forme de `/shops/{s}/transactions?date=`. */
function bancCaiTransaction(array $t, string $jour, array $E): array
{
    $id = (int) $t['id'];
    $x = $E['tickets'][$id] ?? [];
    $client = array_key_exists('id_client', $x) ? $x['id_client'] : (!empty($t['client']) ? 800 : null);
    $C = array_filter($E['corrections'], static fn ($c) => $c['id_transaction'] === $id && $c['status'] === 'SETTLED');
    $vendu = array_sum(array_map(static fn ($l) => $l[1], $t['l'])); $rendu = 0;
    foreach ($C as $c) { foreach ($c['items'] as $it) { $rendu += $it['quantity']; } }
    $nomCl = $client ? (bancDonnees()['b2b'][$client]['company_name'] ?? trim((bancDonnees()['b2c'][$client]['name'] ?? '') . ' ' . (bancDonnees()['b2c'][$client]['surname'] ?? ''))) : null;
    return ['id' => $id, 'id_shop' => 3, 'ticket_key' => '3' . str_replace('-', '', $jour) . str_pad((string) ($id % 10000000), 7, '0', STR_PAD_LEFT),
        'total_gross_amount_after_discount' => $t['total'], 'insert_time' => $jour . ' ' . $t['h'] . ':' . str_pad((string) ($id % 60), 2, '0', STR_PAD_LEFT),
        'id_payment_type' => !empty($t['differe']) ? 0 : ($id % 3 === 0 ? 1 : 2), 'deferral_payment' => !empty($t['differe']) ? 1 : 0,
        'id_client' => $client, 'client_name' => $nomCl, 'is_client_b2b' => $client && isset(bancDonnees()['b2b'][$client]) ? 1 : 0,
        // Un différé n'est pas encore facturé (le n° qui finit par 4) : son reçu ne se propose pas (04/12/2026, audit fonctionnel, part 3).
        'will_be_invoiced' => (int) ($x['will_be_invoiced'] ?? (!empty($t['facture']) ? 1 : 0)), 'id_invoice' => !empty($t['facture']) && $client === 800 && !(!empty($t['differe']) && $id % 10 === 4) ? 6010 : null, 'remark' => $x['remark'] ?? null,
        'correction_flags' => ['is_fully_corrected' => $rendu > 0 && $rendu >= $vendu], 'corrections_count' => count($C), 'active_corrections_count' => count($C),
        'id_serving_method' => (int) $t['svc'], 'discount_total_value' => $t['remise'], 'id_employee' => bancCaiPersonne($t['h'])[0], 'id_device' => $id % 2 ? 1 : 2];
}

/** Les paires de tickets semblables d'un jour (comme TF Buddy : 3 minutes au plus). */
function bancCaiPaires(string $jour, array $T, int $fen = 3): array
{
    $mn = static fn ($h) => (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2);
    $prod = static function ($t) { $c = []; foreach ($t['l'] as $i => $l) { $c[$l[0]] = ($c[$l[0]] ?? 0) + $l[1]; } return $c; };
    usort($T, static fn ($a, $b) => [$a['h'], $a['id']] <=> [$b['h'], $b['id']]);
    $P = [];
    foreach ($T as $i => $a) {
        for ($j = $i + 1; $j < count($T); $j++) {
            $b = $T[$j];
            if ($mn($b['h']) - $mn($a['h']) > $fen) { break; }
            $pa = $prod($a); $pb = $prod($b);
            if (!$pa || !$pb) { continue; }
            $communs = array_intersect_key($pa, $pb); $diff = count($pa) + count($pb) - 2 * count($communs);
            $type = null;
            if ($diff === 0) { $type = $pa == $pb ? 'EXACT_PRODUCTS_AND_QUANTITIES' : 'SAME_PRODUCTS_DIFFERENT_QUANTITIES'; } elseif ($diff === 1 && count($communs) >= 1) { $type = 'ONE_PRODUCT_DIFFERENCE'; }
            if ($type) { $P[] = [$a, $b, $type, $pa, $pb]; }
        }
    }
    return $P;
}

function bancCaiAlerte(int $id, string $jour, array $p, string $statut): array
{
    [$a, $b, $type, $pa, $pb] = $p;
    $pay = static fn ($t) => !empty($t['differe']) ? [0, 'Différé', 'DEFERRED'] : ((int) $t['id'] % 3 === 0 ? [1, 'Espèces', 'CASH'] : [2, 'Carte', 'CARD']);
    [$i1, $n1, $c1] = $pay($a); [$i2, $n2, $c2] = $pay($b);
    $communs = []; $qd = []; $dp = [];
    foreach (array_unique(array_merge(array_keys($pa), array_keys($pb))) as $k => $nom) {
        $r = ['id_product' => crc32($nom) % 100000, 'product_name' => $nom, 'transaction_1_quantity' => $pa[$nom] ?? 0, 'transaction_2_quantity' => $pb[$nom] ?? 0];
        if (isset($pa[$nom], $pb[$nom])) { if ($pa[$nom] == $pb[$nom]) { $communs[] = $r; } else { $qd[] = $r; } } else { $dp[] = $r; }
    }
    $sec = abs((strtotime('2000-01-01 ' . $b['h']) - strtotime('2000-01-01 ' . $a['h']))) + ((int) $b['id'] % 60) - ((int) $a['id'] % 60);
    $per = bancCaiPersonne($a['h']);
    return ['id' => $id, 'match_type' => $type, 'business_date' => $jour, 'transaction_id_1' => (int) $a['id'], 'transaction_id_2' => (int) $b['id'],
        'transaction_1_payment_name' => $n1, 'transaction_1_payment_code' => $c1, 'transaction_1_payment_type_id' => $i1,
        'transaction_2_payment_name' => $n2, 'transaction_2_payment_code' => $c2, 'transaction_2_payment_type_id' => $i2,
        // Comme le panel la reçoit parfois : l'explication en texte JSON.
        'explanation_json' => json_encode(['time_difference_seconds' => max(0, $sec), 'common_products' => $communs, 'quantity_differences' => $qd, 'different_products' => $dp,
            'payment' => ['transaction_1' => $c1, 'transaction_2' => $c2, 'mismatch' => $i1 !== $i2]]),
        'employee_display_name' => $per[1], 'id_employee' => $per[0], 'device_name' => 'Caisse ' . ((int) $a['id'] % 2 ? 1 : 2), 'status' => $statut,
        'severity_score' => $type === 'EXACT_PRODUCTS_AND_QUANTITIES' ? ($i1 !== $i2 ? 92 : 74) : 55, 'detected_at' => $jour . ' 23:30:00'];
}

function bancCaiDepart(): array
{
    $J = bancCaiTickets(); $jours = array_keys($J); $dernier = end($jours);
    $A = []; $n = 0;
    // Les deux premiers jours ont été analysés et vus ; le dernier attend « Analyser ».
    foreach ($J as $d => $T) {
        if ($d === $dernier) { continue; }
        foreach (bancCaiPaires($d, $T) as $p) { $n++; $A[] = bancCaiAlerte(700 + $n, $d, $p, $n % 4 === 1 ? 'REVIEWED' : 'FALSE_POSITIVE'); }
    }
    // Quatre corrections fictives, sur des tickets réels des jours lus.
    $pick = static function (string $d, string $h) use ($J) { foreach ($J[$d] as $t) { if ($t['h'] >= $h && count($t['l']) >= 2 && empty($t['client'])) { return $t; } } return $J[$d][0]; };
    $C = [];
    $mk = static function (int $id, string $num, array $t, string $jourT, string $le, int $emp, string $empNom, int $rb, string $statut, string $motif, int $ligne = 0) {
        $l = $t['l'][$ligne];
        return ['id' => $id, 'correction_number' => $num, 'id_transaction' => (int) $t['id'], 'jour' => $jourT, 'created_at' => $le, 'id_employee' => $emp, 'employee_name' => $empNom,
            'id_refund_payment_type' => $rb, 'status' => $statut, 'reason' => $motif, 'disposition' => 'WASTE', 'cancel_reason' => $statut === 'CANCELLED' ? 'Erreur de ticket : correction refaite' : null,
            'items' => [['id_transaction_product' => (int) $t['id'] * 10 + $ligne, 'quantity' => 1, 'gross' => round($l[1] ? $l[4] / $l[1] : $l[2], 2)]]];
    };
    $j0 = $jours[0]; $j1 = $jours[1];
    $C[] = $mk(91, 'COR-3-2026-0013', $pick($j1, '15:40'), $j1, $j1 . ' 16:05:00', 59, 'Sarah', 1, 'SETTLED', 'Cougnou compté deux fois');
    $C[] = $mk(90, 'COR-3-2026-0012', $pick($j0, '10:00'), $j0, $j1 . ' 09:12:00', 57, 'Julie', 2, 'CANCELLED', 'Erreur de ticket');
    $C[] = $mk(89, 'COR-3-2026-0011', $pick($j0, '11:30'), $j0, $j1 . ' 08:47:00', 57, 'Julie', 1, 'SETTLED', 'Pain doré rassis, remboursé');
    return ['n' => 800 + $n, 'nc' => 91, 'alertes' => $A, 'corrections' => $C, 'tickets' => []];
}

function bancCaiEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancCaiFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $E = json_decode((string) @file_get_contents(bancCaiFichier()), true);
    return is_array($E) && isset($E['alertes']) ? $E : bancCaiEtat(bancCaiDepart());
}

function bancCaiNote(string $m, string $chem, $b): void
{
    $f = sys_get_temp_dir() . '/banc-caisse-ecrit.json';
    $J = json_decode((string) @file_get_contents($f), true) ?: [];
    $J[] = [$m, $chem, $b];
    file_put_contents($f, json_encode($J, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/** Un ticket de la maquette par son id : [ticket, jour] ou null. */
function bancCaiTrouver(int $id): ?array
{
    foreach (bancCaiTickets() as $d => $T) { foreach ($T as $t) { if ((int) $t['id'] === $id) { return [$t, $d]; } } }
    return null;
}

/** Ce qui reste à rendre d'un ticket (correction-state). */
function bancCaiEtatTicket(array $t, string $jour, array $E): array
{
    $tr = bancCaiTransaction($t, $jour, $E);
    $rendu = []; $offRendu = [];
    foreach ($E['corrections'] as $c) { if ($c['id_transaction'] === (int) $t['id'] && $c['status'] === 'SETTLED') { foreach ($c['items'] as $it) {
        $rendu[$it['id_transaction_product']] = ($rendu[$it['id_transaction_product']] ?? 0) + $it['quantity'];
        $offRendu[$it['id_transaction_product']] = ($offRendu[$it['id_transaction_product']] ?? 0) + (float) ($it['gift'] ?? 0); } } }
    $I = [];
    foreach ($t['l'] as $k => $l) {
        $idp = (int) $t['id'] * 10 + $k; $r = $rendu[$idp] ?? 0; $pu = $l[1] ? $l[4] / $l[1] : $l[2];
        // Une unité offerte (lot 4, 04/12/2026) : la première ligne d'un ticket sur cinq, si elle a deux unités ou plus.
        $off = ((int) $t['id'] % 5 === 0 && $k === 0 && $l[1] >= 2) ? 1 : 0;
        $dispo = max(0, $l[1] - $r); $offD = max(0, $off - ($offRendu[$idp] ?? 0)); $payeD = max(0, $dispo - $offD);
        $I[] = ['id_transaction_product' => $idp, 'product_name_snapshot' => $l[0], 'product_portion_label' => bancCaiPortion($l[0]), 'unit_gross_price_snapshot' => $l[2], 'item_tax_perc_snapshot' => 6,
            'quantity_sold' => $l[1], 'quantity_corrected' => $r, 'quantity_available' => $dispo, 'gross_available' => round(($off ? $payeD * $l[2] : $dispo * $pu), 2)]
            + ($off ? ['return_allocation' => ['paid_available' => $payeD, 'gift_available' => $offD]] : []);
    }
    $per = bancCaiPersonne($t['h']);
    return ['transaction' => ['ticket_key' => $tr['ticket_key'], 'insert_timestamp' => $tr['insert_time'], 'employee' => ['name' => $per[1]],
            'payment' => ['name' => BANC_CAI_CODES[$tr['id_payment_type']]], 'totals' => ['gross' => $t['total'], 'tax' => round($t['total'] * 6 / 106, 2)]],
        'flags' => ['has_invoice' => false, 'will_be_invoiced' => (bool) $tr['will_be_invoiced'], 'is_deferred_payment' => (bool) $tr['deferral_payment'], 'is_fully_corrected' => $tr['correction_flags']['is_fully_corrected']],
        'items' => $I, 'corrections' => []];
}

/** Une correction, dans la forme de la liste ou du détail. */
function bancCaiCorrection(array $c, bool $detail)
{
    [$t, $jour] = bancCaiTrouver($c['id_transaction']);
    $tr = bancCaiTransaction($t, $jour, ['tickets' => [], 'corrections' => []]);
    $tot = round(array_sum(array_map(static fn ($i) => $i['quantity'] * $i['gross'], $c['items'])), 2);
    if (!$detail) {
        return ['id' => $c['id'], 'correction_number' => $c['correction_number'], 'created_at' => $c['created_at'], 'original_ticket_key' => $tr['ticket_key'], 'original_insert_timestamp' => $tr['insert_time'],
            'id_employee' => $c['id_employee'], 'employee_name' => $c['employee_name'], 'gross_delta' => -$tot, 'id_refund_payment_type' => $c['id_refund_payment_type'], 'status' => $c['status']];
    }
    $nom = []; foreach ($t['l'] as $k => $l) { $nom[(int) $t['id'] * 10 + $k] = $l; }
    $ev = [['created_at' => $c['created_at'], 'event_type' => 'CREATED', 'id_employee' => $c['id_employee'], 'gross_effect' => -$tot, 'reason' => $c['reason']]];
    if ($c['status'] === 'CANCELLED') { $ev[] = ['created_at' => $c['cancelled_at'] ?? $c['created_at'], 'event_type' => 'CANCELLED', 'id_employee' => $c['id_employee'], 'gross_effect' => $tot, 'reason' => $c['cancel_reason']]; }
    return ['header' => ['id' => $c['id'], 'correction_number' => $c['correction_number'], 'status' => $c['status'], 'created_at' => $c['created_at']],
        'original_sale_snapshot' => ['id_original_transaction' => $c['id_transaction'], 'ticket_key' => $tr['ticket_key'], 'insert_timestamp' => $tr['insert_time']],
        'payment_snapshot' => ['original' => ['name' => BANC_CAI_CODES[$tr['id_payment_type']]], 'refund' => ['name' => BANC_CAI_CODES[$c['id_refund_payment_type']]]],
        'items' => array_map(static fn ($i) => ['product_name_snapshot' => $nom[$i['id_transaction_product']][0] ?? '?', 'product_portion_label' => bancCaiPortion($nom[$i['id_transaction_product']][0] ?? ''), 'unit_gross_price_snapshot' => $nom[$i['id_transaction_product']][2] ?? 0,
            'original_quantity' => $nom[$i['id_transaction_product']][1] ?? 0, 'quantity_corrected' => $i['quantity'], 'gross_delta' => -round($i['quantity'] * $i['gross'], 2),
            'item_tax_perc_snapshot' => 6, 'net_delta' => -round($i['quantity'] * $i['gross'] * 100 / 106, 2), 'rounding_adjustment' => 0]
            + (isset($i['gift']) ? ['return_allocation' => ['paid' => $i['quantity'] - $i['gift'], 'gift' => $i['gift']]] : []), $c['items']),
        'totals' => ['gross_delta' => -$tot, 'tax_delta' => -round($tot * 6 / 106, 2), 'net_delta' => -round($tot * 100 / 106, 2), 'discount_delta' => 0], 'events' => $ev,
        // Lot 4 (04/12/2026) : l'auteur, ce que devient le produit, l'annulation, comme le détail de TF Buddy.
        'reason' => $c['reason'], 'disposition' => $c['disposition'] ?? 'WASTE', 'author' => ['id_employee' => $c['id_employee'], 'name' => $c['employee_name']],
        'cancellation' => $c['status'] === 'CANCELLED' ? ['cancelled_at' => $c['cancelled_at'] ?? $c['created_at'], 'cancelled_by_employee_name' => $c['cancelled_by'] ?? 'Sam', 'cancel_reason' => $c['cancel_reason']] : null];
}

/** Les PDF de la Caisse : le compte du magasin d'abord ; le reçu, aussi au consultant. → [code, octets, type] ou null. */
function bancCaiBinaire(string $chem, bool $magasin): ?array
{
    if (!preg_match('#^/(transactions/\d+/receipt|sales-corrections/\d+/document|panel/sales-anomalies/report\.pdf)$#', $chem)) { return null; }
    if (!$magasin && !str_starts_with($chem, '/transactions/')) { return [403, '{"error":"FORBIDDEN"}', 'application/json']; }
    return [200, bancAchPdf('Banc TF Buddy : ' . $chem), 'application/pdf'];
}

/** Le TF Buddy simulé de la Caisse : [code, corps] ou null si la route n'est pas la sienne. */
function bancCaisse(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    if (!preg_match('#^/(shops/3/transactions|transactions/|shops/3/sales-corrections|sales-corrections/|panel/sales-anomalies)#', $chem)) { return null; }
    $E = bancCaiEtat(); $J = bancCaiTickets();
    $refus = [403, ['status' => 'error', 'description' => 'SHOP_TOKEN_REQUIRED']];
    if ($m === 'GET' && $chem === '/shops/3/transactions') {
        $d = (string) ($Q['date'] ?? '');
        return [200, ['data' => array_map(static fn ($t) => bancCaiTransaction($t, $d, $E), $J[$d] ?? [])]];
    }
    if (preg_match('#^/transactions/(\d+)$#', $chem, $mm)) {
        $x = bancCaiTrouver((int) $mm[1]);
        if (!$x) { return [404, ['description' => 'TRANSACTION_NOT_FOUND']]; }
        if ($m === 'GET') {
            $tr = bancCaiTransaction($x[0], $x[1], $E);
            if (str_contains((string) ($Q['include'] ?? ''), 'products')) {
                // Le taux de chaque ligne (6 %, comme le correction-state du banc) et la TVA telle que TF Buddy l'écrit, TTC × taux
                // (B2, vu en réel) ; `id` est celui de la ligne au correction-state (05/12/2026, le reçu composé).
                $tr['products'] = array_map(static fn ($l, $k) => ['id' => (int) $x[0]['id'] * 10 + $k, 'product_name' => $l[0], 'product_portion_label' => bancCaiPortion($l[0]), 'unit_gross_price' => $l[2], 'quantity' => $l[1],
                    'item_tax_perc' => 6, 'item_discount_value' => $l[3], 'total_gross_value_after_discount' => $l[4], 'total_tax_value_after_discount' => round($l[4] * 6 / 100, 2)], $x[0]['l'], array_keys($x[0]['l']));
            }
            return [200, $tr];
        }
        if ($m === 'PATCH') {
            if (!$magasin) { return $refus; }
            $id = (int) $mm[1];
            foreach (['id_client', 'will_be_invoiced', 'remark'] as $k) { if (is_array($b) && array_key_exists($k, $b)) { $E['tickets'][$id][$k] = $b[$k]; } }
            bancCaiEtat($E); bancCaiNote($m, $chem, $b);
            return [200, ['success' => true]];
        }
    }
    if (preg_match('#^/transactions/(\d+)/correction-state$#', $chem, $mm)) {
        $x = bancCaiTrouver((int) $mm[1]);
        return $x ? [200, ['success' => true, 'data' => bancCaiEtatTicket($x[0], $x[1], $E)]] : [404, ['description' => 'TRANSACTION_NOT_FOUND']];
    }
    if ($m === 'POST' && preg_match('#^/transactions/(\d+)/corrections$#', $chem, $mm)) {
        if (!$magasin) { return $refus; }
        $x = bancCaiTrouver((int) $mm[1]);
        if (!$x) { return [404, ['description' => 'TRANSACTION_NOT_FOUND']]; }
        foreach ($E['corrections'] as $c) { if (($c['cle'] ?? '') === ($b['idempotency_key'] ?? '-')) { return [409, ['status' => 'error', 'description' => 'IDEMPOTENCY_KEY_REUSED']]; } }
        $etat = bancCaiEtatTicket($x[0], $x[1], $E); $dispo = [];
        foreach ($etat['items'] as $i) { $dispo[$i['id_transaction_product']] = $i; }
        $items = [];
        foreach ((array) ($b['items'] ?? []) as $it) {
            $i = $dispo[(int) ($it['id_transaction_product'] ?? 0)] ?? null;
            $q = (float) ($it['quantity'] ?? 0);
            if (!$i || $q > $i['quantity_available'] + 1e-9) { return [422, ['status' => 'error', 'description' => 'QUANTITY_EXCEEDS_AVAILABLE']]; }
            $ra = is_array($it['return_allocation'] ?? null) ? $it['return_allocation'] : null;
            if ($ra !== null && isset($i['return_allocation'])) {
                $pa = (float) ($ra['paid'] ?? 0); $gi = (float) ($ra['gift'] ?? 0);
                if (abs($pa + $gi - $q) > 1e-9 || $pa > $i['return_allocation']['paid_available'] + 1e-9 || $gi > $i['return_allocation']['gift_available'] + 1e-9) { return [422, ['status' => 'error', 'description' => 'INVALID_RETURN_ALLOCATION']]; }
                $items[] = ['id_transaction_product' => $i['id_transaction_product'], 'quantity' => $q, 'gift' => $gi, 'gross' => $q > 0 ? round($pa * $i['unit_gross_price_snapshot'] / $q, 4) : 0];
                continue;
            }
            $items[] = ['id_transaction_product' => $i['id_transaction_product'], 'quantity' => $q, 'gross' => round($i['gross_available'] / max(1, $i['quantity_available']), 2)];
        }
        $E['nc']++;
        $num = 'COR-3-2026-' . str_pad((string) ($E['nc'] - 78), 4, '0', STR_PAD_LEFT);
        $E['corrections'][] = ['id' => $E['nc'], 'correction_number' => $num, 'id_transaction' => (int) $mm[1], 'jour' => $x[1], 'created_at' => date('Y-m-d H:i:s'), 'id_employee' => 57, 'employee_name' => 'Julie',
            'id_refund_payment_type' => (int) $b['id_refund_payment_type'], 'status' => 'SETTLED', 'reason' => (string) $b['reason'], 'disposition' => (string) $b['disposition'], 'cle' => (string) $b['idempotency_key'], 'items' => $items];
        bancCaiEtat($E); bancCaiNote($m, $chem, $b);
        return [201, ['success' => true, 'data' => ['header' => ['id' => $E['nc'], 'correction_number' => $num, 'status' => 'SETTLED']]]];
    }
    if ($m === 'GET' && $chem === '/shops/3/sales-corrections') {
        $C = array_values(array_filter($E['corrections'], static function ($c) use ($Q) {
            $le = substr($c['created_at'], 0, 10); $vente = $c['jour'];
            return (!isset($Q['created_from']) || $le >= $Q['created_from']) && (!isset($Q['created_to']) || $le <= $Q['created_to']) && (!isset($Q['status']) || $c['status'] === $Q['status'])
                && (!isset($Q['sale_from']) || $vente >= $Q['sale_from']) && (!isset($Q['sale_to']) || $vente <= $Q['sale_to'])
                && (!isset($Q['refund_payment_type']) || (int) $c['id_refund_payment_type'] === (int) $Q['refund_payment_type']);
        }));
        return [200, ['success' => true, 'data' => ['items' => array_map(static fn ($c) => bancCaiCorrection($c, false), $C), 'pagination' => ['page' => 1, 'per_page' => 100, 'total' => count($C), 'total_pages' => 1]]]];
    }
    if (preg_match('#^/sales-corrections/(\d+)(/cancel)?$#', $chem, $mm)) {
        $k = null; foreach ($E['corrections'] as $i => $c) { if ($c['id'] === (int) $mm[1]) { $k = $i; } }
        if ($k === null) { return [404, ['description' => 'CORRECTION_NOT_FOUND']]; }
        if ($m === 'GET' && empty($mm[2])) { return [200, ['success' => true, 'data' => bancCaiCorrection($E['corrections'][$k], true)]]; }
        if ($m === 'POST' && !empty($mm[2])) {
            if (!$magasin) { return $refus; }
            if ($E['corrections'][$k]['status'] === 'CANCELLED') { return [409, ['status' => 'error', 'description' => 'CORRECTION_ALREADY_CANCELLED']]; }
            $E['corrections'][$k]['status'] = 'CANCELLED'; $E['corrections'][$k]['cancel_reason'] = (string) ($b['reason'] ?? ''); $E['corrections'][$k]['cancelled_at'] = date('Y-m-d H:i:s');
            bancCaiEtat($E); bancCaiNote($m, $chem, $b);
            return [200, ['success' => true]];
        }
    }
    if (str_starts_with($chem, '/panel/sales-anomalies')) {
        if (!$magasin) { return [401, ['status' => 401, 'error' => 'PANEL_SESSION_REQUIRED']]; }
        if ($m === 'GET' && $chem === '/panel/sales-anomalies') {
            $A = array_values(array_filter($E['alertes'], static fn ($a) => (!isset($Q['date_from']) || $a['business_date'] >= $Q['date_from']) && (!isset($Q['date_to']) || $a['business_date'] <= $Q['date_to'])
                && (!isset($Q['status']) || in_array($a['status'], explode(',', (string) $Q['status']), true))));
            // L'enveloppe que le panel lit (`response.data.data.alerts`).
            return [200, ['success' => true, 'data' => ['data' => ['alerts' => $A]]]];
        }
        if ($m === 'POST' && $chem === '/panel/sales-anomalies/detect') {
            $du = (string) ($b['date_from'] ?? ''); $au = (string) ($b['date_to'] ?? ''); $fen = (int) ($b['window_minutes'] ?? 3);
            $vu = []; foreach ($E['alertes'] as $a) { $vu[$a['transaction_id_1'] . '-' . $a['transaction_id_2']] = true; }
            $tr = 0; $nv = 0;
            foreach ($J as $d => $T) {
                if ($d < $du || $d > $au) { continue; }
                foreach (bancCaiPaires($d, $T, $fen) as $p) {
                    $tr++;
                    if (isset($vu[$p[0]['id'] . '-' . $p[1]['id']])) { continue; }
                    $nv++; $E['n']++; $E['alertes'][] = bancCaiAlerte($E['n'], $d, $p, 'NEW');
                }
            }
            bancCaiEtat($E); bancCaiNote($m, $chem, $b);
            return [200, ['success' => true, 'data' => ['data' => ['summary' => ['detected' => $tr, 'created' => $nv, 'duplicates_skipped' => $tr - $nv, 'pairs_evaluated' => 0]]]]];
        }
        if ($m === 'PATCH' && preg_match('#^/panel/sales-anomalies/(\d+)/status$#', $chem, $mm)) {
            foreach ($E['alertes'] as &$a) { if ($a['id'] === (int) $mm[1]) { $a['status'] = (string) ($b['status'] ?? 'NEW'); } }
            unset($a);
            bancCaiEtat($E); bancCaiNote($m, $chem, $b);
            return [200, ['success' => true]];
        }
    }
    return null;
}
