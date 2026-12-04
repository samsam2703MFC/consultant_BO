<?php
declare(strict_types=1);
/* Banc : le hub des commandes clients de TF Buddy simulé (03/12/2026), pour Commandes › Préparation et Nouvelle commande
 * (panel/src/preparation_tfb.php). Magasin 3. Les NOMS des produits et leurs prix sont ceux du réseau
 * (produits-gosselies.json) ; les clients sont ceux, FICTIFS, du banc (bancDonnees) ; TOUT LE RESTE EST FICTIF : les
 * commandes du jour, leurs états, les bureaux et les tournées. L'état (états changés, commandes créées, modifiées,
 * supprimées, heure limite) vit dans un fichier temporaire ; GET /banc/preparation-raz le remet à zéro. Les mêmes commandes
 * se lisent aussi par `/shops/3/client-orders` (la Liste de Commandes, audit des doublons du 03/12/2026). Comme TF Buddy :
 * les routes /panel/shops/3/franchise/… ne répondent qu'au compte du magasin. Ce que le cockpit écrit est noté dans
 * banc-preparation-ecrit.json. */

function bancPrpFichier(): string { return sys_get_temp_dir() . '/banc-preparation.json'; }

function bancPrpDepart(): array { return ['statuts' => [], 'crees' => [], 'patch' => [], 'supprimees' => [], 'reglages' => ['heure' => '16:00:00', 'fuseau' => 'Europe/Brussels', 'version' => 3], 'n' => 7000, 'ligne' => 90000]; }

function bancPrpEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancPrpFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $E = json_decode((string) @file_get_contents(bancPrpFichier()), true);
    return is_array($E) && isset($E['statuts']) ? $E : bancPrpEtat(bancPrpDepart());
}

function bancPrpNote(string $m, string $chem, $b): void
{
    $f = sys_get_temp_dir() . '/banc-preparation-ecrit.json';
    $J = json_decode((string) @file_get_contents($f), true) ?: [];
    $J[] = [$m, $chem, $b];
    file_put_contents($f, json_encode($J, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/** Les produits du réseau, par id ; une portion pour les tartes. */
function bancPrpProduits(): array
{
    static $P = null;
    if ($P !== null) { return $P; }
    $P = [];
    foreach (bancPdtSource()['produits'] as $p) { if ((float) $p['portion_price'] > 0 || $p['portions']) { $P[(int) $p['id']] = $p; } }
    return $P;
}

/** Une ligne de commande : [id produit, quantité, id portion | null]. */
function bancPrpLigne(int $lid, array $x): ?array
{
    $p = bancPrpProduits()[$x[0]] ?? null;
    if ($p === null) { return null; }
    $por = null;
    foreach ($p['portions'] ?? [] as $o) { if ((int) $o['id'] === ($x[2] ?? 0)) { $por = $o; } }
    $prix = (float) ($por['shop_price_gross'] ?? $p['portion_price']);
    return ['id' => $lid, 'id_product' => (int) $p['id'], 'name' => trim($p['name']), 'quantity' => number_format((float) $x[1], 4, '.', ''), 'unit_gross_price' => number_format($prix, 2, '.', ''),
        'item_tax_perc' => (string) $p['tax_val_perc'], 'item_discount_value' => '0.00', 'total_gross_value_after_discount' => number_format($prix * $x[1], 2, '.', ''),
        'total_tax_value_after_discount' => number_format($prix * $x[1] * (float) $p['tax_val_perc'] / (100 + (float) $p['tax_val_perc']), 2, '.', ''),
        'id_product_portion' => $por ? (int) $por['id'] : null, 'product_portion_type' => $por['portion_type'] ?? null, 'weight_grams' => null, 'is_piece_based' => true,
        'options' => $x[3] ?? [], 'note' => $x[4] ?? null];
}

/** Les commandes FICTIVES d'un jour : douze, aux ids tirés de la date. */
function bancPrpJour(string $date): array
{
    $D = bancDonnees();
    $b2c = array_values($D['b2c']); $b2b = array_values($D['b2b']);
    $P = array_keys(bancPrpProduits());
    $md = (int) substr($date, 5, 2) * 100 + (int) substr($date, 8, 2);
    // [heure, état, canal, b2b?, lignes, paiement, bureau?, commentaire]
    $plan = [
        ['08:30', 3, 'internal', false, [[0, 6], [3, 2]], 'shop', null, null],
        ['09:15', 2, 'webshop', false, [[1, 4], [5, 1]], 'stripe', null, null],
        ['10:00', 5, 'internal', true, [[2, 12], [4, 12], [7, 6]], 'company_invoice', 'Bureau d’études Lambot', 'Réunion du matin : sandwiches coupés en deux'],
        ['10:30', 5, 'internal', false, [[8, 1, 1], [6, 2]], 'shop', null, null],
        ['11:00', 1, 'webshop', false, [[3, 3], [9, 2]], 'stripe', null, null],
        ['11:30', 1, 'internal', true, [[2, 8], [10, 8]], 'company_invoice', 'Biolab Hainaut', null],
        ['12:00', 1, 'internal', false, [[11, 1, 1], [0, 4]], 'shop', null, 'Sans sésame'],
        ['12:15', 2, 'internal', false, [[12, 2]], 'shop', null, null],
        ['13:00', 1, 'webshop', false, [[5, 2], [13, 1]], 'stripe', null, null],
        ['15:30', 5, 'internal', false, [[14, 6], [1, 6]], 'shop', null, null],
        ['16:00', 1, 'internal', false, [[8, 1], [6, 4]], 'shop', null, null],
        ['17:30', 4, 'internal', false, [[0, 2]], 'shop', null, null],
    ];
    $O = [];
    // Les tickets des commandes payées : ceux de la Caisse simulée (lot 4 : le reçu s'ouvre au banc).
    $TK = function_exists('bancCaiTickets') ? (static function () { $J = bancCaiTickets(); $T = end($J); return array_map(static fn ($t) => (int) $t['id'], $T ?: []); })() : [];
    foreach ($plan as $k => $x) {
        $id = $md * 100 + $k + 1;
        $cl = $x[3] ? $b2b[$k % count($b2b)] : $b2c[($k * 7) % count($b2c)];
        $L = [];
        foreach ($x[4] as $j => $l) {
            $pid = $P[($l[0] * 3 + 1) % count($P)];
            $por = isset($l[2]) && (bancPrpProduits()[$pid]['portions'] ?? []) ? (int) bancPrpProduits()[$pid]['portions'][0]['id'] : null;
            if (isset($l[2]) && $por === null) { foreach (bancPrpProduits() as $q) { if ($q['portions']) { $pid = (int) $q['id']; $por = (int) $q['portions'][0]['id']; break; } } }
            $li = bancPrpLigne($id * 10 + $j, [$pid, $l[1], $por, $k === 2 && $j === 0 ? [['name' => 'Pain', 'value' => 'gris']] : [], $k === 6 && $j === 0 ? 'bien cuit' : null]);
            if ($li !== null) { $L[] = $li; }
        }
        $nom = $x[3] ? $cl['company_name'] : trim(ucfirst(mb_strtolower((string) $cl['name'])) . ' ' . ucfirst(mb_strtolower((string) $cl['surname'])));
        $O[$id] = ['id' => $id, 'id_shop' => 3, 'id_client' => (int) $cl['id'], 'client_name' => $nom, 'pick_up_datetime' => $date . ' ' . $x[0] . ':00',
            'id_order_status' => $x[1], 'channel' => $x[2], 'webshop_reference' => $x[2] === 'webshop' ? 'WS-' . $md . '-' . ($k + 11) : null,
            'webshop_payment_method' => $x[2] === 'webshop' ? $x[5] : null, 'webshop_payment_status' => $x[2] === 'webshop' ? ($k === 8 ? 'pending' : 'paid') : null,
            'id_transaction' => $x[1] === 3 || $k === 1 || $k === 4 || $k === 9 ? ($TK[$k * 3] ?? 500000 + $k) : null, 'comment' => $x[7], 'po_hash' => $k === 2 ? 'BC-2026-118' : null,
            'products' => $L, 'order_details' => ['customer' => ['name' => $nom, 'email' => $cl['email'] ?? null, 'phone' => $cl['phone'] ?? null]
                    + ($x[3] || $k === 6 ? ['address' => ['street' => 'Rue des Fictifs', 'street_number' => (string) (10 + $k), 'postal_code' => '6041', 'city' => 'Gosselies']] : []),
                // Lot 4 : le payeur (e-mail, adresse), le ticket, les totaux et la remise, comme le détail de TF Buddy.
                'payer' => $x[3] ? ['mode' => 'company', 'name' => $cl['company_name'], 'tax_number' => $cl['tax_number'], 'email' => 'factures@exemple.test',
                    'address' => ['street' => 'Avenue Fictive', 'street_number' => '3', 'postal_code' => '6041', 'city' => 'Gosselies']] : ['mode' => 'person'],
                'transaction' => $x[1] === 3 || $k === 1 || $k === 4 || $k === 9 ? ['id' => $TK[$k * 3] ?? 500000 + $k, 'ticket_key' => '3' . $md . sprintf('%04d', $k + 1)] : null,
                'totals' => ['gross' => number_format(array_sum(array_map(static fn ($l) => (float) $l['total_gross_value_after_discount'], $L)), 2, '.', ''),
                    'net' => number_format(array_sum(array_map(static fn ($l) => (float) $l['total_gross_value_after_discount'] - (float) $l['total_tax_value_after_discount'], $L)), 2, '.', ''),
                    'tax' => number_format(array_sum(array_map(static fn ($l) => (float) $l['total_tax_value_after_discount'], $L)), 2, '.', ''), 'discount' => $x[6] ? '4.20' : '0.00'],
                'discount' => $x[6] ? ['source' => 'OFFICE_OFFER', 'amount' => '4.20', 'voucher_code' => null] : ($k === 1 ? ['source' => 'VOUCHER', 'amount' => '0.00', 'voucher_code' => 'NOEL-FICTIF'] : []),
                'shopping_context' => $x[6] ? ['mode' => 'office_catalog', 'office_id' => 40 + $k, 'office_name' => $x[6]] : ['mode' => 'standard'],
                'payment' => ['method' => $x[5], 'status' => $x[2] === 'webshop' ? ($k === 8 ? 'pending' : 'paid') : null], 'po_number' => $k === 2 ? 'BC-2026-118' : null,
                'fulfilment' => $x[6] ? ['mode' => 'delivery', 'slot_label' => 'entre 9:45 et 10:15'] : ['mode' => 'collect'], 'created_at' => date('Y-m-d H:i:s', strtotime($date . ' -1 day 15:' . (10 + $k)))]];
    }
    return $O;
}

/** Une commande, avec ce que le cockpit a écrit (son état, ses changements). */
function bancPrpApplique(array $o, array $E): array
{
    $id = (int) $o['id'];
    if (isset($E['statuts'][$id])) { $o['id_order_status'] = $E['statuts'][$id]; }
    if (isset($E['patch'][$id])) { $o = array_replace($o, $E['patch'][$id]); }
    $o['total_value'] = round(array_sum(array_map(static fn ($l) => (float) $l['total_gross_value_after_discount'], $o['products'])), 2);
    return $o;
}

/** Les commandes d'un jour : les fictives, les créées ; sans les supprimées. */
function bancPrpCommandes(string $date, array $E): array
{
    $O = [];
    foreach (bancPrpJour($date) + array_column($E['crees'], null, 'id') as $id => $o) {
        if (in_array($id, $E['supprimees'], true)) { continue; }
        $o = bancPrpApplique($o, $E);
        if (substr($o['pick_up_datetime'], 0, 10) === $date) { $O[$id] = $o; }
    }
    return $O;
}

/** Une commande par son id : une créée, ou une fictive (son jour se lit dans son id). */
function bancPrpUne(int $id, array $E): ?array
{
    if (in_array($id, $E['supprimees'], true)) { return null; }
    foreach ($E['crees'] as $c) { if ((int) $c['id'] === $id) { return bancPrpApplique($c, $E); } }
    $md = intdiv($id, 100);
    $d = date('Y') . '-' . str_pad((string) intdiv($md, 100), 2, '0', STR_PAD_LEFT) . '-' . str_pad((string) ($md % 100), 2, '0', STR_PAD_LEFT);
    if (achDate($d) === null) { return null; }
    $O = bancPrpJour($d);
    return isset($O[$id]) ? bancPrpApplique($O[$id], $E) : null;
}

function bancPrpBinaire(string $chem, bool $magasin): ?array
{
    // La fiche de production d'un bureau sur un site (04/12/2026, audit A, gênant 6) : `offices/{o}/sites/{s}/production-sheet.pdf`.
    if (!preg_match('#^/panel/shops/3/franchise/routes/\d+/(production-sheet\.pdf|offices/\d+/sites/\d+/production-(list|sheet)\.pdf)$#', $chem)) { return null; }
    if (!$magasin) { return [401, '', 'text/plain']; }
    return [200, bancAchPdf('Banc TF Buddy : fiche de la tournée'), 'application/pdf'];
}

/**
 * Les mêmes commandes, telles que la Liste de Commandes les lit (`/shops/3/client-orders?date_from=&date_to=`, tout jeton ;
 * 03/12/2026, audit des doublons, point 5) : les champs de cette route, le nom du client à part, le bureau en offre.
 */
function bancPrpClientOrders(string $du, string $au, array $E): array
{
    $D = bancDonnees(); $L = [];
    for ($d = $du; $d <= $au; $d = date('Y-m-d', strtotime($d . ' 12:00:00 +1 day'))) {
        foreach (bancPrpCommandes($d, $E) as $o) {
            $cl = $D['b2c'][(int) $o['id_client']] ?? $D['b2b'][(int) $o['id_client']] ?? [];
            $st = (int) $o['id_order_status'];
            $bur = $o['order_details']['shopping_context']['office_id'] ?? null;
            $L[] = ['id' => $o['id'], 'id_shop' => 3, 'id_client' => (int) $o['id_client'], 'pick_up_datetime' => $o['pick_up_datetime'], 'id_order_status' => $st,
                'order_status' => [1 => 'new', 5 => 'in_production', 2 => 'completed', 3 => 'picked_up', 4 => 'unpicked'][$st] ?? 'new',
                'is_webshop' => $o['channel'] === 'webshop', 'fulfilment_mode' => $o['order_details']['fulfilment']['mode'] ?? 'collect', 'office_offer_id' => $bur,
                'total_value' => $o['total_value'], 'id_transaction' => $o['id_transaction'], 'payment_status' => $o['webshop_payment_status'],
                'issuing_timestamp' => null, 'completion_timestamp' => null, 'non_collection_id_reason' => null, 'comment' => $o['comment'] ?? '', 'products' => [],
                'client' => ['id' => (int) ($cl['id'] ?? 0), 'name' => $cl['name'] ?? null, 'surname' => $cl['surname'] ?? null, 'company_name' => $cl['company_name'] ?? null,
                    'is_b2b' => (int) ($cl['is_b2b'] ?? 0), 'can_deferral' => (int) ($cl['can_deferral'] ?? 0), 'payment_terms' => 0]];
        }
    }
    return $L;
}

/** Le TF Buddy simulé du hub des commandes : [code, corps] ou null si la route n'est pas la sienne. */
function bancPreparation(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    if ($m === 'GET' && $chem === '/shops/3/client-orders') {
        $du = achDate($Q['date_from'] ?? '') ?? date('Y-m-d'); $au = achDate($Q['date_to'] ?? '') ?? $du;
        $L = bancPrpClientOrders($du, $au, bancPrpEtat());
        return $L ? [200, $L] : [404, ['status' => 'error', 'description' => 'NO_ORDERS_FOR_PICKUP_DATE']];
    }
    if (!preg_match('#^/(panel/shops/3/franchise/(dashboard|orders|preparation-settings)|client-orders(/|$))#', $chem)) { return null; }
    if (str_starts_with($chem, '/panel/') && !$magasin) { return [401, ['status' => 401, 'error' => 'INVALID_TOKEN']]; }
    if ($m !== 'GET' && !$magasin) { return [403, ['status' => 'error', 'description' => 'FORBIDDEN', 'errors' => []]]; }
    $E = bancPrpEtat();
    if ($m !== 'GET') { bancPrpNote($m, $chem, $b); }
    $reg = static fn (array $E): array => ['configured' => true, 'cutoff_time' => $E['reglages']['heure'], 'timezone' => $E['reglages']['fuseau'], 'version' => $E['reglages']['version'], 'cutoff_passed' => date('H:i') > substr($E['reglages']['heure'], 0, 5)];
    if ($m === 'GET' && $chem === '/panel/shops/3/franchise/dashboard') {
        $date = (string) ($Q['date'] ?? date('Y-m-d'));
        $O = bancPrpCommandes($date, $E);
        uasort($O, static fn ($a, $b) => strcmp($a['pick_up_datetime'], $b['pick_up_datetime']));
        $prep = array_filter($O, static fn ($o) => in_array((int) $o['id_order_status'], [1, 5], true) && !($o['webshop_payment_status'] === 'pending' && $o['webshop_payment_method'] === 'stripe'));
        $agg = [];
        foreach ($prep as $o) {
            foreach ($o['products'] as $l) {
                $k = $l['id_product'] . ':' . ($l['id_product_portion'] ?? 0) . ':' . json_encode($l['options'] ?? []);
                $agg[$k] = $agg[$k] ?? ['id_product' => $l['id_product'], 'name' => $l['name'], 'quantity' => 0, 'id_product_portion' => $l['id_product_portion'], 'product_portion_type' => $l['product_portion_type'], 'weight_grams' => null, 'options' => $l['options'] ?? [], 'is_piece_based' => true];
                $agg[$k]['quantity'] += (float) $l['quantity'];
            }
        }
        foreach ($agg as &$a) { $a['quantity'] = number_format($a['quantity'], 4, '.', ''); }
        unset($a);
        $liv = array_values(array_filter($O, static fn ($o) => ($o['order_details']['fulfilment']['mode'] ?? '') === 'delivery'));
        $route = ['id' => 7, 'name' => 'Tournée Gosselies – matin', 'start_time' => '09:30:00', 'order_count' => count($liv), 'sites' => [['id' => 71, 'offices' => array_map(static fn ($o) => [
            'id' => $o['order_details']['shopping_context']['office_id'], 'site_id' => 71, 'name' => $o['order_details']['shopping_context']['office_name'], 'address' => 'Aéropole, Gosselies',
            'orders' => [['id' => $o['id'], 'client_name' => $o['client_name'], 'id_order_status' => $o['id_order_status']]]], $liv)]]];
        $sum = ['orders' => count($O), 'new' => 0, 'in_production' => 0, 'completed' => 0, 'picked_up' => 0, 'unpicked' => 0, 'unknown' => 0];
        foreach ($O as $o) { $sum[[1 => 'new', 5 => 'in_production', 2 => 'completed', 3 => 'picked_up', 4 => 'unpicked'][(int) $o['id_order_status']] ?? 'unknown']++; }
        return [200, ['success' => true, 'data' => ['date' => $date, 'orders' => array_values($O), 'preparation_orders' => array_values(array_map(static fn ($o) => ['id' => $o['id']], $prep)),
            'summary' => $sum, 'production' => array_values($agg), 'settings' => $reg($E), 'delivery' => ['routes' => $liv ? [$route] : [], 'unassigned' => [], 'invalid_assignments' => 0]]]];
    }
    if ($chem === '/panel/shops/3/franchise/preparation-settings') {
        if ($m === 'GET') { return [200, ['success' => true, 'data' => $reg($E)]]; }
        if ((int) ($b['version'] ?? -1) !== $E['reglages']['version']) { return [409, ['success' => false, 'description' => 'SETTINGS_VERSION_CONFLICT']]; }
        $E['reglages'] = ['heure' => $b['cutoff_time'] . ':00', 'fuseau' => $b['timezone'], 'version' => $E['reglages']['version'] + 1];
        bancPrpEtat($E);
        return [200, ['success' => true, 'data' => $reg($E)]];
    }
    if (preg_match('#^/panel/shops/3/franchise/orders/(\d+)(/preparation-status)?$#', $chem, $mm)) {
        $id = (int) $mm[1]; $o = bancPrpUne($id, $E);
        if ($o === null) { return [404, ['success' => false, 'description' => 'ORDER_NOT_FOUND']]; }
        if (empty($mm[2])) {
            if (!in_array((int) $o['id_order_status'], [1, 2, 5], true)) { return [409, ['success' => false, 'description' => 'ORDER_NOT_ELIGIBLE']]; }
            return [200, ['success' => true, 'data' => $o]];
        }
        if ((int) ($b['expected_status'] ?? 0) !== (int) $o['id_order_status']) { return [409, ['success' => false, 'description' => 'PREPARATION_STATUS_CONFLICT']]; }
        $E['statuts'][$id] = (int) $b['target_status'];
        bancPrpEtat($E);
        return [200, ['success' => true, 'data' => ['id' => $id, 'id_order_status' => (int) $b['target_status']]]];
    }
    if ($m === 'POST' && $chem === '/client-orders') {
        $id = ++$E['n'];
        $L = [];
        foreach ((array) ($b['products'] ?? []) as $l) { $L[] = ['id' => ++$E['ligne'], 'is_piece_based' => true, 'options' => []] + $l; }
        $nom = '';
        $D = bancDonnees(); $cl = $D['b2c'][(int) $b['id_client']] ?? $D['b2b'][(int) $b['id_client']] ?? [];
        $nom = !empty($cl['is_b2b']) ? $cl['company_name'] : trim(ucfirst(mb_strtolower((string) ($cl['name'] ?? ''))) . ' ' . ucfirst(mb_strtolower((string) ($cl['surname'] ?? ''))));
        $E['crees'][] = ['id' => $id, 'id_shop' => 3, 'id_client' => (int) $b['id_client'], 'client_name' => $nom, 'pick_up_datetime' => $b['pick_up_datetime'], 'id_order_status' => 1,
            'channel' => 'internal', 'webshop_reference' => null, 'webshop_payment_method' => null, 'webshop_payment_status' => null, 'id_transaction' => null,
            'comment' => $b['comment'] ?? null, 'po_hash' => $b['po_hash'] ?? null, 'products' => $L,
            'order_details' => ['customer' => ['name' => $nom], 'payer' => ['mode' => 'person'], 'shopping_context' => ['mode' => 'standard'], 'payment' => ['method' => 'shop'], 'fulfilment' => ['mode' => 'collect'], 'created_at' => date('Y-m-d H:i:s')]];
        bancPrpEtat($E);
        return [201, ['success' => true, 'data' => ['id' => $id]]];
    }
    if (preg_match('#^/client-orders/(\d+)$#', $chem, $mm)) {
        $id = (int) $mm[1]; $o = bancPrpUne($id, $E);
        if ($o === null) { return [404, ['success' => false, 'description' => 'ORDER_NOT_FOUND']]; }
        if ($m === 'GET') { return [200, ['data' => $o]]; }
        if ($m === 'DELETE') { $E['supprimees'][] = $id; bancPrpEtat($E); return [200, ['success' => true]]; }
        $p = $E['patch'][$id] ?? [];
        foreach (['pick_up_datetime', 'comment', 'po_hash', 'id_client'] as $k) { if (array_key_exists($k, (array) $b)) { $p[$k] = $b[$k]; } }
        if (isset($b['id_client'])) {
            $D = bancDonnees(); $cl = $D['b2c'][(int) $b['id_client']] ?? $D['b2b'][(int) $b['id_client']] ?? [];
            $p['client_name'] = !empty($cl['is_b2b']) ? $cl['company_name'] : trim(ucfirst(mb_strtolower((string) ($cl['name'] ?? ''))) . ' ' . ucfirst(mb_strtolower((string) ($cl['surname'] ?? ''))));
            $p['order_details'] = array_replace($o['order_details'], ['customer' => ['name' => $p['client_name']]]);
        }
        if (isset($b['po_hash'])) { $p['order_details'] = array_replace($p['order_details'] ?? $o['order_details'], ['po_number' => $b['po_hash']]); }
        if (isset($b['products'])) {
            $avant = [];
            foreach ($o['products'] as $l) { $avant[$l['id']] = $l; }
            $L = [];
            foreach ($b['products'] as $l) { $L[] = isset($l['id']) && isset($avant[$l['id']]) ? array_replace($avant[$l['id']], $l) : ['id' => ++$E['ligne'], 'is_piece_based' => true, 'options' => []] + $l; }
            $p['products'] = $L;
        }
        $E['patch'][$id] = $p;
        bancPrpEtat($E);
        return [200, ['success' => true]];
    }
    return [404, ['success' => false, 'description' => 'NOT_FOUND']];
}
