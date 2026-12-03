<?php
declare(strict_types=1);
/* Banc : les matières premières de TF Buddy simulées (03/12/2026), pour Achats › Matières, Commandes fournisseurs, Stock et
 * inventaires et Réclamations › Hors produit (panel/src/achats.php). Magasin 3, données fictives (celles de la maquette
 * panel/docs/maquettes/achats/, en plus court). L'état vit dans un fichier temporaire : chaque écriture s'y garde (et se
 * note dans banc-achats-ecrit.json) ; GET /banc/achats-raz le remet à zéro. Comme TF Buddy : le compte consultant lit les
 * matières, le stock et les fournisseurs ; les commandes, les conditions des fournisseurs, les demandes d'achat, les
 * inventaires et toutes les écritures ne répondent qu'au compte du magasin. Les formes suivent ce que lit achats.php
 * (champs du panel TF Buddy, dépôt ThaiZu/tfb-panel). */

function bancAchFichier(): string { return sys_get_temp_dir() . '/banc-achats.json'; }

function bancAchJour(int $d): string { return date('Y-m-d', strtotime(($d >= 0 ? '+' : '') . $d . ' days')); }

function bancAchDepart(): array
{
    // [id, nom, catégorie, unité, id_unit, prix unitaire HT, fournisseur, colis, stock, minimum par jour, recettes]
    $M = [
        [201, 'Farine de froment T55', 'Farines et céréales', 'kg', 1, 0.62, 12, 25, 18.5, 6, ['Pain de campagne', 'Baguette']],
        [202, 'Farine de seigle T130', 'Farines et céréales', 'kg', 1, 0.94, 12, 25, 0, 1.5, ['Pain de seigle']],
        [203, 'Flocons d’avoine', 'Farines et céréales', 'kg', 1, 1.85, 12, 10, 4.2, 0.4, ['Granola']],
        [204, 'Graines de sésame', 'Farines et céréales', 'kg', 1, 4.6, 12, 5, 1.1, 0.2, ['Pain sésame']],
        [205, 'Levure fraîche', 'Farines et céréales', 'kg', 1, 3.1, 12, 1, 0.3, 0.5, ['Pain de campagne', 'Croissant', 'Brioche']],
        [211, 'Beurre AOP 82 %', 'Produits laitiers', 'kg', 1, 8.9, 11, 10, 6, 3, ['Croissant', 'Pain au chocolat', 'Brioche']],
        [212, 'Crème 35 %', 'Produits laitiers', 'l', 2, 4.2, 11, 6, 0, 1.2, ['Tarte au riz', 'Éclair']],
        [213, 'Lait entier', 'Produits laitiers', 'l', 2, 1.05, 11, 12, 9, 4, ['Brioche', 'Crème pâtissière']],
        [214, 'Mascarpone', 'Produits laitiers', 'kg', 1, 6.8, 11, 2, 0.5, 0.3, ['Tiramisu']],
        [215, 'Fromage blanc', 'Produits laitiers', 'kg', 1, 2.9, 11, 5, 2, 999, ['Cheesecake']],
        [221, 'Œufs frais calibre M', 'Œufs', 'pièce', 5, 0.21, 11, 180, 240, 90, ['Brioche', 'Éclair', 'Tarte au riz']],
        [222, 'Jaunes d’œufs pasteurisés', 'Œufs', 'kg', 1, 7.4, 11, 1, 0, 0.4, ['Crème pâtissière']],
        [231, 'Chocolat noir 70 %', 'Chocolat et sucres', 'kg', 1, 12.5, 11, 5, 3.2, 0.8, ['Pain au chocolat', 'Éclair']],
        [232, 'Bâtons boulangers', 'Chocolat et sucres', 'kg', 1, 9.8, 11, 6, 1, 1.4, ['Pain au chocolat']],
        [233, 'Sucre semoule', 'Chocolat et sucres', 'kg', 1, 0.98, 12, 25, 30, 2, ['Brioche', 'Tarte au riz']],
        [234, 'Sucre glace', 'Chocolat et sucres', 'kg', 1, 1.4, 12, 10, 0, 0.3, ['Gaufre']],
        [235, 'Sucre perlé', 'Chocolat et sucres', 'kg', 1, 2.3, 12, 10, 3, 999, ['Gaufre de Liège']],
        [241, 'Pommes Jonagold', 'Fruits', 'kg', 1, 1.6, 14, 12, 5, 2, ['Tarte aux pommes']],
        [242, 'Fraises', 'Fruits', 'kg', 1, 7.9, 14, 2, 0, 0.6, ['Tarte aux fraises']],
        [243, 'Citrons', 'Fruits', 'kg', 1, 2.8, 14, 5, 1.5, 0.3, ['Tarte au citron']],
        [244, 'Framboises surgelées', 'Fruits', 'kg', 1, 9.4, 11, 2.5, 4, 0.5, ['Financier framboise']],
        [251, 'Boîte pâtisserie 20 cm', 'Emballages', 'pièce', 5, 0.38, 13, 50, 120, 25, []],
        [252, 'Sac kraft pain', 'Emballages', 'pièce', 5, 0.06, 13, 500, 300, 220, []],
        [253, 'Gobelet carton 25 cl', 'Emballages', 'pièce', 5, 0.11, 13, 100, 0, 40, []],
        [254, 'Ruban de la marque', 'Emballages', 'pièce', 5, 3.2, 13, 1, 2, 0, []],
    ];
    $F = [
        11 => ['id' => 11, 'name' => 'SLFood', 'type' => 'CENTRAL', 'integrated_supplier' => 1, 'email' => 'commandes@slfood.example', 'phone' => '+32 71 00 11 22', 'street' => 'Zoning de Fleurus', 'street_number' => '4', 'zip' => '6220', 'city' => 'Fleurus'],
        12 => ['id' => 12, 'name' => 'Moulins de Wallonie', 'type' => 'CENTRAL', 'integrated_supplier' => 1, 'email' => 'ventes@moulins.example', 'phone' => '', 'street' => 'rue du Moulin', 'street_number' => '12', 'zip' => '5030', 'city' => 'Gembloux'],
        13 => ['id' => 13, 'name' => 'Métro Charleroi', 'type' => 'OPEN', 'integrated_supplier' => 0, 'email' => '', 'phone' => '', 'street' => 'route de Mons', 'street_number' => '1', 'zip' => '6000', 'city' => 'Charleroi'],
        14 => ['id' => 14, 'name' => 'Primeurs Hennuyers', 'type' => 'OPEN', 'integrated_supplier' => 0, 'email' => '', 'phone' => '+32 475 00 12 34', 'street' => '', 'street_number' => '', 'zip' => '6041', 'city' => 'Gosselies'],
    ];
    $mat = []; $inv = [];
    foreach ($M as $x) {
        $libre = in_array($x[6], [13, 14], true);
        $mat[$x[0]] = ['id' => $x[0], 'name' => $x[1], 'category_name' => $x[2], 'unit_name' => $x[3], 'id_unit' => $x[4], 'source_type' => $libre ? 'OPEN' : 'CENTRAL',
            'base_unit_price_net' => $x[5], 'base_unit_price_gross' => round($x[5] * 1.06, 4), 'vat_rate' => $x[2] === 'Emballages' ? 21 : 6, 'recipe_names' => $x[10],
            'supplier' => $x[6], 'sku' => 'S' . $x[6] . '-' . $x[0], 'pack' => $x[7]];
        $inv[$x[0]] = ['id_material' => $x[0], 'material_name' => $x[1], 'category_name' => $x[2], 'id_category' => crc32($x[2]) % 1000, 'current_quantity' => $x[8],
            'minimum_quantity_per_day' => $x[9], 'unit_name' => $x[3], 'id_unit' => $x[4], 'last_modified' => bancAchJour(-3) . ' 06:33:00', 'exist_in_inventory' => 1];
    }
    $ligne = static function (int $id, float $cmd, ?float $route = null) use ($mat): array {
        $m = $mat[$id];
        return ['line_key' => 'L' . $id, 'id_material' => $id, 'material_name' => $m['name'], 'supplier_sku' => $m['sku'], 'unit_name' => $m['unit_name'], 'id_unit' => $m['id_unit'],
            'pack_size_in_base_unit' => $m['pack'], 'pack_price_net' => round($m['base_unit_price_net'] * $m['pack'], 2), 'ordered_qty' => $cmd, 'in_transit_qty' => $route ?? $cmd, 'pallet_id' => ''];
    };
    $cmd = static fn (int $id, int $f, string $cle, string $le, string $att, string $statut, string $prep, bool $change, string $email, array $lignes, ?string $livree = null) => [
        'id' => $id, 'id_shop' => 3, 'order_key' => $cle, 'id_supplier' => $f, 'supplier_name' => $F[$f]['name'], 'order_date' => $le . ' 09:12:00', 'planned_delivery_date' => $att,
        'delivered_on' => $livree, 'status' => $statut, 'supplier_fulfillment_status' => $prep, 'has_supplier_changes' => $change ? 1 : 0, 'integrated_supplier' => $F[$f]['integrated_supplier'],
        'sending_email_date' => $email, 'shipment_revision' => 2, 'products' => $lignes,
        'approximate_value_net' => round(array_sum(array_map(static fn ($l) => $l['ordered_qty'] * $l['pack_price_net'], $lignes)), 2)];
    $O = [];
    foreach ([
        $cmd(501, 11, 'SLF-2026-1203', bancAchJour(-2), bancAchJour(0), 'IN_TRANSIT', 'SHIPPED', false, '', [$ligne(211, 4), $ligne(212, 3, 2), $ligne(221, 2), $ligne(231, 2), $ligne(244, 1)]),
        $cmd(502, 12, 'MDW-2026-0412', bancAchJour(-1), bancAchJour(2), 'NEW', 'ACCEPTED', true, '', [$ligne(201, 6), $ligne(202, 2), $ligne(233, 2), $ligne(234, 1)]),
        $cmd(503, 14, 'PRH-2026-0088', bancAchJour(0), bancAchJour(1), 'NEW', '', false, '', [$ligne(241, 3), $ligne(242, 4), $ligne(243, 1)]),
        $cmd(486, 11, 'SLF-2026-1188', bancAchJour(-9), bancAchJour(-7), 'DELIVERED', 'SHIPPED', false, '', [$ligne(211, 4), $ligne(213, 3), $ligne(221, 2)], bancAchJour(-7)),
        $cmd(484, 12, 'MDW-2026-0398', bancAchJour(-12), bancAchJour(-10), 'DELIVERED', 'SHIPPED', false, '', [$ligne(201, 8), $ligne(205, 4), $ligne(233, 2)], bancAchJour(-10)),
        $cmd(481, 11, 'SLF-2026-1170', bancAchJour(-16), bancAchJour(-14), 'DELIVERED', 'SHIPPED', false, '', [$ligne(212, 4), $ligne(231, 3), $ligne(232, 2)], bancAchJour(-14)),
        $cmd(477, 14, 'PRH-2026-0079', bancAchJour(-20), bancAchJour(-19), 'DELIVERED', '', false, bancAchJour(-20) . ' 10:02:00', [$ligne(241, 2), $ligne(243, 1)], bancAchJour(-19)),
    ] as $o) { $O[$o['id']] = $o; }
    // Ce qui a été livré, pour Reçues (ordered_pack_qty, delivered_pack_qty) : deux écarts.
    $livre = [486 => ['L213' => 2], 481 => ['L232' => 0]];
    $D = [];
    foreach ($O as $o) {
        if ($o['status'] !== 'DELIVERED') { continue; }
        $D[$o['id']] = array_map(static fn ($l) => ['id_material' => $l['id_material'], 'material_name' => $l['material_name'], 'supplier_sku' => $l['supplier_sku'], 'id_unit' => $l['id_unit'],
            'unit_name' => $l['unit_name'], 'pack_size_in_base_unit' => $l['pack_size_in_base_unit'], 'ordered_pack_qty' => $l['ordered_qty'],
            'delivered_pack_qty' => $livre[$o['id']][$l['line_key']] ?? $l['ordered_qty'], 'pack_price' => $l['pack_price_net']], $o['products']);
    }
    $R = [];
    foreach ([[331, -66, 7, 100], [338, -52, 7, 110], [345, -38, 5, 100], [352, -24, 7, 90], [360, -9, 7, 100], [366, -2, 14, 120]] as [$id, $j, $per, $v]) {
        $R[$id] = ['id' => $id, 'id_shop' => 3, 'created_at' => bancAchJour($j) . ' 14:2' . ($id % 10) . ':00', 'employee' => ['name' => 'Max', 'surname' => 'D.'], 'beginning_of_period' => bancAchJour($j + 1),
            'requisition_period_days' => $per, 'sales_forecast' => $v, 'status' => 'PENDING', 'type_of_requisition' => 'standard', 'estimated_value' => 180 + ($id % 17) * 23,
            'materials' => [['id_material' => 211, 'qty_to_order' => 20], ['id_material' => 221, 'qty_to_order' => 360], ['id_material' => 212, 'qty_to_order' => 12]]];
    }
    $S = [];
    foreach ([[612, -3, 'MANUAL', 'Max D.'], [604, -10, 'SCANNER', 'Inès L.'], [597, -17, 'MANUAL', 'Max D.'], [590, -24, 'MANUAL', 'Max D.']] as [$id, $j, $t, $p]) {
        $S[$id] = ['id' => $id, 'id_shop' => 3, 'created_at' => bancAchJour($j) . ' 06:33:00', 'updated_at' => bancAchJour($j) . ' 06:33:00', 'employee' => $p, 'type' => $t, 'estimated_value_net' => 2140 + $id % 50 * 11,
            'items' => array_map(static fn ($i) => ['id_material' => $i['id_material'], 'material_name' => $i['material_name'], 'category_name' => $i['category_name'], 'unit_name' => $i['unit_name'],
                'previous_quantity' => $i['current_quantity'] + ($i['id_material'] % 3 === 0 ? 1 : 0), 'counted_quantity_in_base_unit' => $i['current_quantity']], array_values($inv))];
    }
    return ['n' => 700, 'materials' => $mat, 'suppliers' => $F, 'inventory' => $inv, 'orders' => $O, 'deliveries' => $D, 'requisitions' => $R, 'stocktakings' => $S, 'complaints' => []];
}

function bancAchEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancAchFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $E = json_decode((string) @file_get_contents(bancAchFichier()), true);
    return is_array($E) && isset($E['materials']) ? $E : bancAchEtat(bancAchDepart());
}

/** Une écriture notée pour le contrôle du banc (capturer-code.cjs, tests_achats.php). */
function bancAchNote(string $m, string $chem, $b): void
{
    $f = sys_get_temp_dir() . '/banc-achats-ecrit.json';
    $J = json_decode((string) @file_get_contents($f), true) ?: [];
    $J[] = [$m, $chem, $b];
    file_put_contents($f, json_encode($J, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/** Le code-barres (fictif) d'un colis : 541 + l'id de la matière. */
function bancAchCode(int $id): string { return '5410000000' . $id; }

/** Un PDF minimal, pour les documents. */
function bancAchPdf(string $titre): string
{
    $t = '%PDF-1.4' . "\n" . '1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj'
        . ' 4 0 obj<</Length ' . (strlen($titre) + 33) . '>>stream' . "\n" . 'BT /F1 18 Tf 60 780 Td (' . $titre . ') Tj ET' . "\n" . 'endstream endobj 5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj' . "\n" . 'trailer<</Root 1 0 R>>' . "\n" . '%%EOF';
    return $t;
}

/** Les documents de TF Buddy (PanelApi::binaire) : le compte du magasin seulement. → [code, octets, type] ou null. */
function bancAchBinaire(string $chem, bool $magasin): ?array
{
    if (!preg_match('#^/(orders/\d+/document|material-requisitions/\d+/document|materials/stocktakings/\d+/document|shops/3/material-suppliers/\d+/price-lists/pdf)$#', $chem)) { return null; }
    if (!$magasin) { return [403, '{"error":"FORBIDDEN"}', 'application/json']; }
    return [200, bancAchPdf('Banc TF Buddy : ' . $chem), 'application/pdf'];
}

/** Le TF Buddy simulé des matières premières : [code, corps] ou null si la route n'est pas la sienne. */
function bancAchats(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    $routes = '#^/(shops/3/(materials|material-inventory|material-suppliers|orders|material-requisitions|suppliers|manual-open-deliveries)|material-suppliers|orders|deliveries|material-requisitions|stocktakings|material-non-product-complaint-reasons|material-complaints)(/|$)#';
    if (!preg_match($routes, $chem)) { return null; }
    $E = bancAchEtat();
    $seulMagasin = static fn () => [403, ['status' => 403, 'error' => 'FORBIDDEN', 'description' => 'SHOP_TOKEN_REQUIRED']];
    $partage = preg_match('#^/shops/3/(materials|material-inventory|material-suppliers)$#', $chem) || preg_match('#^/material-suppliers/\d+/(connected-materials|catalog-mappings|price-lists/global/schedule)$#', $chem);
    if (!$magasin && !($m === 'GET' && $partage)) { return $seulMagasin(); }
    $mat = $E['materials']; $inv = $E['inventory'];
    $fid = static fn ($p) => (int) preg_replace('#\D.*$#', '', $p);
    if ($m !== 'GET') { bancAchNote($m, $chem, $b); }

    /* Les lectures. */
    if ($m === 'GET') {
        if ($chem === '/shops/3/materials') { return [200, array_values(array_map(static fn ($x) => array_diff_key($x, ['supplier' => 1, 'sku' => 1, 'pack' => 1]), $mat))]; }
        if ($chem === '/shops/3/material-inventory') { return [200, ['data' => array_values($inv)]]; }
        if ($chem === '/shops/3/material-suppliers') { return [200, array_values($E['suppliers'])]; }
        if (preg_match('#^/material-suppliers/(\d+)/connected-materials$#', $chem, $x)) {
            return [200, array_values(array_map(static fn ($y) => ['id' => $y['id'], 'name' => $y['name'], 'supplier_sku' => $y['sku']], array_filter($mat, static fn ($y) => $y['supplier'] === (int) $x[1])))];
        }
        if (preg_match('#^/material-suppliers/\d+/catalog-mappings$#', $chem)) { return [200, []]; }
        if (preg_match('#^/material-suppliers/(\d+)/order-config$#', $chem, $x)) {
            $c = [11 => ['min_order_value' => 250, 'tiers' => [['min_order_value' => 0, 'delivery_cost' => 25], ['min_order_value' => 500, 'delivery_cost' => 0]]],
                12 => ['min_order_value' => 150, 'tiers' => [['min_order_value' => 0, 'delivery_cost' => 15], ['min_order_value' => 300, 'delivery_cost' => 0]]]][(int) $x[1]] ?? [];
            return [200, ['data' => $c]];
        }
        if (preg_match('#^/shops/3/material-suppliers/(\d+)/delivery-terms$#', $chem, $x)) {
            $t = [11 => [[2], [4]], 12 => [[1], [3], [5]], 13 => [], 14 => [[2], [5]]][(int) $x[1]] ?? [];
            return [200, ['delivery_days' => array_map(static fn ($j) => ['id' => $j[0]], $t), 'lead_time_hours' => ['11' => 48, '12' => 24, '14' => 24][$x[1]] ?? 0]];
        }
        if (preg_match('#^/shops/3/material-suppliers/(\d+)/contacts$#', $chem, $x)) {
            $k = [11 => [['id' => 71, 'name' => 'Service commandes', 'email' => 'commandes@slfood.example', 'phone' => '', 'locale' => 'fr']],
                12 => [['id' => 72, 'name' => 'Nadia (ventes)', 'email' => 'ventes@moulins.example', 'phone' => '', 'locale' => 'fr']],
                14 => [['id' => 74, 'name' => 'Didier', 'email' => 'didier@primeurs.example', 'phone' => '+32 475 00 12 34', 'locale' => 'fr']]][(int) $x[1]] ?? [];
            return [200, $k];
        }
        if (preg_match('#^/material-suppliers/(\d+)/price-lists/global/schedule$#', $chem, $x)) {
            $L = [];
            foreach ($mat as $y) {
                if ($y['supplier'] !== (int) $x[1]) { continue; }
                $p = round($y['base_unit_price_net'] * $y['pack'], 2);
                $base = ['product_id' => 9000 + $y['id'], 'name' => $y['name'], 'sku' => $y['sku'], 'package_size' => $y['pack'], 'package_unit' => $y['unit_name'], 'vat_rate' => $y['vat_rate']];
                $L[] = $base + ['valid_from' => '2026-03-01', 'price_net' => round($p * 0.95, 2)];
                $L[] = $base + ['valid_from' => '2026-09-01', 'price_net' => $p];
                if ($y['id'] % 4 === 1) { $L[] = $base + ['valid_from' => bancAchJour(12), 'price_net' => round($p * ($y['id'] % 8 === 1 ? 0.97 : 1.06), 2)]; }
            }
            return [200, ['data' => $L]];
        }
        if ($chem === '/shops/3/orders') {
            $st = explode(',', (string) ($Q['status'] ?? ''));
            return [200, array_values(array_filter($E['orders'], static fn ($o) => in_array($o['status'], $st, true)))];
        }
        if (preg_match('#^/shops/3/orders/(\d+)/supplier-fulfillment$#', $chem, $x)) {
            $o = $E['orders'][$x[1]] ?? null;
            return $o ? [200, ['status' => $o['supplier_fulfillment_status'], 'updated_at' => $o['order_date']]] : [404, ['description' => 'ORDER_NOT_FOUND']];
        }
        if (preg_match('#^/orders/(\d+)$#', $chem, $x)) { $o = $E['orders'][$x[1]] ?? null; return $o ? [200, ['data' => $o]] : [404, ['description' => 'ORDER_NOT_FOUND']]; }
        if (preg_match('#^/deliveries/(\d+)$#', $chem, $x)) {
            $o = $E['orders'][$x[1]] ?? null;
            return $o && isset($E['deliveries'][$x[1]]) ? [200, ['data' => ['id' => $o['id'], 'id_shop' => 3] + $o + ['products' => $E['deliveries'][$x[1]]]]] : [404, ['description' => 'DELIVERY_NOT_FOUND']];
        }
        if ($chem === '/shops/3/material-requisitions') {
            return [200, array_values(array_filter($E['requisitions'], static fn ($r) => !isset($Q['status']) || $r['status'] === $Q['status']))];
        }
        if (preg_match('#^/material-requisitions/(\d+)$#', $chem, $x)) { $r = $E['requisitions'][$x[1]] ?? null; return $r ? [200, ['data' => $r]] : [404, ['description' => 'REQUISITION_NOT_FOUND']]; }
        if (preg_match('#^/shops/3/material-suppliers/(\d+)/stock-minimum-items$#', $chem, $x)) {
            $j = max(1, (int) ($Q['requisition_period_days'] ?? 7)); $v = (int) ($Q['sales_forecast'] ?? 100) / 100;
            $L = [];
            foreach ($mat as $y) {
                if ($y['supplier'] !== (int) $x[1]) { continue; }
                $i = $inv[$y['id']] ?? ['current_quantity' => 0, 'minimum_quantity_per_day' => 0];
                $mini = (float) $i['minimum_quantity_per_day'] * $j; $conso = round($mini * $v, 3);
                $L[] = ['id_material' => $y['id'], 'material_name' => $y['name'], 'category_name' => $y['category_name'], 'in_stock_quantity' => $i['current_quantity'], 'forecasted_usage' => $conso,
                    'minimum_quantity' => $mini, 'qty_to_order' => max(0, round($conso - (float) $i['current_quantity'], 3)), 'unit_name' => $y['unit_name'], 'id_unit' => $y['id_unit'],
                    'supplier_sku' => $y['sku'], 'catalog_position_id' => 7000 + $y['id'], 'base_unit_price_net' => $y['base_unit_price_net'], 'vat_rate' => $y['vat_rate'],
                    'default_pack' => ['package_size_in_base_unit' => $y['pack'], 'pack_price_net' => round($y['base_unit_price_net'] * $y['pack'], 2)]];
            }
            return [200, ['data' => $L]];
        }
        if ($chem === '/shops/3/materials/stocktakings') { return [200, array_values(array_map(static fn ($s) => array_diff_key($s, ['items' => 1]), $E['stocktakings']))]; }
        if (preg_match('#^/stocktakings/(\d+)$#', $chem, $x)) { $s = $E['stocktakings'][$x[1]] ?? null; return $s ? [200, ['data' => $s]] : [404, ['description' => 'STOCKTAKING_NOT_FOUND']]; }
        if ($chem === '/material-non-product-complaint-reasons') {
            return [200, [['code' => 'delivery_issue', 'name' => 'Livraison (déchargement, emballage)'], ['code' => 'late_delivery', 'name' => 'Retard de livraison'],
                ['code' => 'driver_behaviour', 'name' => 'Comportement du chauffeur'], ['code' => 'invoice_issue', 'name' => 'Facture ou bon de livraison']]];
        }
        return [404, ['description' => 'NOT_FOUND']];
    }

    /* Les écritures. */
    $emp = static fn () => is_array($b) && (int) ($b['id_employee'] ?? 0) > 0;
    if ($m === 'POST' && preg_match('#^/shops/3/suppliers/(\d+)/order$#', $chem, $x)) {
        if (!$emp() || !($b['items'] ?? [])) { return [200, ['success' => false, 'code' => 422, 'description' => 'MISSING_DATA']]; }
        $id = ++$E['n']; $f = (int) $x[1];
        $L = array_map(static fn ($i) => ['line_key' => 'L' . $i['id_material'], 'id_material' => $i['id_material'], 'material_name' => $i['material_name'], 'supplier_sku' => $i['supplier_sku'],
            'unit_name' => $mat[$i['id_material']]['unit_name'] ?? '', 'id_unit' => $i['id_unit'], 'pack_size_in_base_unit' => $i['pack_size_in_base_unit'], 'pack_price_net' => $i['pack_price_net'],
            'ordered_qty' => $i['pack_quantity'], 'in_transit_qty' => $i['pack_quantity'], 'pallet_id' => ''], $b['items']);
        $E['orders'][$id] = ['id' => $id, 'id_shop' => 3, 'order_key' => 'BANC-' . $id, 'id_supplier' => $f, 'supplier_name' => $E['suppliers'][$f]['name'] ?? '?', 'order_date' => date('Y-m-d H:i:s'),
            'planned_delivery_date' => $b['expected_date'], 'delivered_on' => null, 'status' => 'NEW', 'supplier_fulfillment_status' => '', 'has_supplier_changes' => 0,
            'integrated_supplier' => $E['suppliers'][$f]['integrated_supplier'] ?? 0, 'sending_email_date' => '', 'shipment_revision' => 1, 'products' => $L,
            'approximate_value_net' => round(array_sum(array_map(static fn ($l) => $l['ordered_qty'] * $l['pack_price_net'], $L)), 2)];
        bancAchEtat($E);
        return [200, ['success' => true, 'data' => ['id' => $id]]];
    }
    if ($m === 'POST' && $chem === '/shops/3/material-requisitions') {
        if (!$emp()) { return [422, ['description' => 'MISSING_DATA']]; }
        $id = ++$E['n'];
        $E['requisitions'][$id] = ['id' => $id, 'id_shop' => 3, 'created_at' => date('Y-m-d H:i:s'), 'employee' => ['name' => 'Banc', 'surname' => 'Magasin'], 'beginning_of_period' => $b['beginning_of_period'],
            'requisition_period_days' => $b['requisition_period_days'], 'sales_forecast' => $b['sales_forecast'], 'status' => 'PENDING', 'type_of_requisition' => $b['type_of_requisition'],
            'estimated_value' => round(array_sum(array_column($b['requisition_items'], 'total_value_gross')), 2),
            'materials' => array_map(static fn ($i) => ['id_material' => $i['id_material'], 'qty_to_order' => $i['qty_to_order']], $b['requisition_items'])];
        bancAchEtat($E);
        return [200, ['data' => ['inserted_id' => $id]]];
    }
    if (preg_match('#^/material-requisitions/(\d+)(/convert)?$#', $chem, $x) && isset($E['requisitions'][$x[1]])) {
        $E['requisitions'][$x[1]]['status'] = 'REALISED';
        bancAchEtat($E);
        return [200, ['success' => true]];
    }
    if ($m === 'POST' && preg_match('#^/orders/(\d+)/delivery$#', $chem, $x)) {
        $o = $E['orders'][$x[1]] ?? null;
        if (!$o) { return [404, ['description' => 'ORDER_NOT_FOUND']]; }
        if ((int) ($b['shipment_revision'] ?? -1) !== (int) $o['shipment_revision']) { return [409, ['description' => 'DELIVERY_SHIPMENT_UPDATED']]; }
        $E['orders'][$x[1]]['status'] = 'DELIVERED'; $E['orders'][$x[1]]['delivered_on'] = substr((string) $b['delivered_on'], 0, 10);
        $E['deliveries'][$x[1]] = array_map(static fn ($l) => ['id_material' => $l['id_material'], 'material_name' => $l['material_name'], 'supplier_sku' => $l['supplier_sku'], 'id_unit' => $l['id_unit'],
            'unit_name' => $mat[$l['id_material']]['unit_name'] ?? '', 'pack_size_in_base_unit' => $l['pack_size_in_base_unit'], 'ordered_pack_qty' => $l['ordered_pack_qty'],
            'delivered_pack_qty' => $l['delivered_pack_qty'], 'pack_price' => $l['pack_price']], $b['materials']);
        foreach ($b['materials'] as $l) { if (isset($E['inventory'][$l['id_material']])) { $E['inventory'][$l['id_material']]['current_quantity'] += $l['delivered_pack_qty'] * $l['pack_size_in_base_unit']; } }
        bancAchEtat($E);
        return [200, ['success' => true]];
    }
    if ($m === 'POST' && preg_match('#^/orders/(\d+)/email$#', $chem, $x) && isset($E['orders'][$x[1]])) {
        $E['orders'][$x[1]]['sending_email_date'] = date('Y-m-d H:i:s'); bancAchEtat($E); return [200, ['success' => true]];
    }
    if ($m === 'PATCH' && preg_match('#^/orders/(\d+)$#', $chem, $x) && isset($E['orders'][$x[1]])) {
        $E['orders'][$x[1]]['status'] = (string) ($b['status'] ?? 'ARCHIVED'); bancAchEtat($E); return [200, ['success' => true]];
    }
    if ($m === 'POST' && $chem === '/shops/3/manual-open-deliveries') {
        foreach ((array) ($b['items'] ?? []) as $i) { if (isset($E['inventory'][$i['id_material']])) { $E['inventory'][$i['id_material']]['current_quantity'] += $i['package_count'] * $i['package_size']; } }
        bancAchEtat($E);
        return [201, ['success' => true]];
    }
    if ($m === 'PATCH' && preg_match('#^/shops/3/material-inventory/(\d+)$#', $chem, $x) && isset($E['inventory'][$x[1]])) {
        $E['inventory'][$x[1]]['minimum_quantity_per_day'] = (float) ($b['minimum_quantity_per_day'] ?? 0); bancAchEtat($E); return [200, ['success' => true]];
    }
    if ($m === 'POST' && $chem === '/shops/3/materials/stocktakings/verify-codes') {
        $L = [];
        foreach ((array) $b as $c) {
            foreach ($mat as $y) {
                if (bancAchCode($y['id']) === (string) $c) { $L[] = ['group_key' => 'g' . $y['id'], 'code' => $c, 'id_material' => $y['id'], 'name' => $y['name'], 'package_size_in_base_unit' => $y['pack'], 'id_unit' => $y['id_unit'], 'quantity' => 1, 'total_quantity' => $y['pack']]; }
            }
        }
        return [200, ['data' => $L]];
    }
    if ($m === 'POST' && $chem === '/shops/3/materials/stocktakings') {
        $id = ++$E['n'];
        $items = [];
        foreach ((array) ($b['elements'] ?? []) as $el) {
            $i = $E['inventory'][$el['id_material']] ?? null;
            if (!$i) { continue; }
            $items[] = ['id_material' => $i['id_material'], 'material_name' => $i['material_name'], 'category_name' => $i['category_name'], 'unit_name' => $i['unit_name'],
                'previous_quantity' => $i['current_quantity'], 'counted_quantity_in_base_unit' => $el['counted_quantity_in_base_unit']];
            $E['inventory'][$el['id_material']]['current_quantity'] = $el['counted_quantity_in_base_unit'];
        }
        $E['stocktakings'] = [$id => ['id' => $id, 'id_shop' => 3, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'), 'employee' => 'Banc Magasin', 'type' => $b['type'] ?? 'MANUAL',
            'estimated_value_net' => 2200, 'items' => $items]] + $E['stocktakings'];
        bancAchEtat($E);
        return [201, ['success' => true, 'data' => ['id' => $id]]];
    }
    if ($m === 'POST' && $chem === '/shops/3/materials/stocktakings/revert-last') {
        $s = reset($E['stocktakings']);
        if (!$s) { return [422, ['description' => 'NO_STOCKTAKING']]; }
        foreach ($s['items'] as $i) { if (isset($E['inventory'][$i['id_material']])) { $E['inventory'][$i['id_material']]['current_quantity'] = $i['previous_quantity']; } }
        unset($E['stocktakings'][$s['id']]);
        bancAchEtat($E);
        return [200, ['success' => true]];
    }
    if ($m === 'POST' && $chem === '/material-complaints/non-product') {
        $id = ++$E['n'];
        $E['complaints'][$id] = ['id' => $id, 'supplier' => $E['suppliers'][(int) ($b['id_supplier'] ?? 0)]['name'] ?? '', 'code' => $b['complaint_reason_code'] ?? '', 'texte' => $b['description'] ?? '',
            'order' => isset($b['id_order']) ? ($E['orders'][$b['id_order']]['order_key'] ?? '') : '', 'le' => date('Y-m-d')];
        bancAchEtat($E);
        return [201, ['data' => ['inserted_id' => $id]]];
    }
    if ($m === 'POST' && preg_match('#^/material-complaints/\d+/(finalize-export|attachments)$#', $chem)) { return [200, ['success' => true]]; }
    return [404, ['description' => 'NOT_FOUND']];
}

/** GET /fournisseurs/reclamations du banc : les réclamations du magasin (deux hors produit, comme à Gosselies) et celles écrites. */
function bancAchReclamations(): array
{
    $E = bancAchEtat();
    $L = [
        ['id' => 9101, 'le' => '2026-09-12', 'fournisseur' => 'SLFood', 'reference' => '', 'sku' => '', 'commande' => 'SLF-2026-0911', 'qte' => null, 'unite' => '', 'motif' => 'delivery_issue', 'motifCode' => 'delivery_issue',
            'texte' => 'Palette déchargée au sol devant la porte, sous la pluie : cartons de beurre mouillés.', 'statut' => 'ACCEPTED', 'reponse' => 'Nous avons rappelé la consigne au chauffeur. Avoir de 18 € sur la prochaine facture.', 'reponseLe' => '2026-09-15', 'idMatiere' => 0, 'pj' => 2, 'photos' => []],
        ['id' => 9087, 'le' => '2026-08-21', 'fournisseur' => 'SLFood', 'reference' => '', 'sku' => '', 'commande' => 'SLF-2026-0820', 'qte' => null, 'unite' => '', 'motif' => 'delivery_issue', 'motifCode' => 'delivery_issue',
            'texte' => 'Livraison laissée sur le trottoir, personne n’a sonné.', 'statut' => 'ACCEPTED', 'reponse' => '', 'reponseLe' => null, 'idMatiere' => 0, 'pj' => 1, 'photos' => []],
        ['id' => 9122, 'le' => '2026-11-26', 'fournisseur' => 'SLFood', 'reference' => 'Crème 35 %', 'sku' => 'S11-212', 'commande' => 'SLF-2026-1170', 'qte' => 2, 'unite' => 'l', 'motif' => 'Emballage abîmé', 'motifCode' => 'broken_packaging',
            'texte' => 'Deux briques percées.', 'statut' => 'NEW', 'reponse' => '', 'reponseLe' => null, 'idMatiere' => 212, 'pj' => 1, 'photos' => []],
    ];
    foreach (array_reverse($E['complaints'], true) as $c) {
        array_unshift($L, ['id' => $c['id'], 'le' => $c['le'], 'fournisseur' => $c['supplier'], 'reference' => '', 'sku' => '', 'commande' => $c['order'], 'qte' => null, 'unite' => '', 'motif' => $c['code'], 'motifCode' => $c['code'],
            'texte' => $c['texte'], 'statut' => 'NEW', 'reponse' => '', 'reponseLe' => null, 'idMatiere' => 0, 'pj' => 0, 'photos' => []]);
    }
    return ['lignes' => array_map(static fn ($l) => $l + ['cle' => '', 'shopId' => '3', 'magasin' => 'Gosselies', 'age' => null, 'montant' => null, 'prixUnitaire' => null, 'action' => '', 'qteAcceptee' => null,
        'compensation' => '', 'nbPhotos' => $l['pj'], 'ouverte' => $l['statut'] === 'NEW'], $L), 'ouvertes' => 1, 'montantOuvert' => 0];
}
