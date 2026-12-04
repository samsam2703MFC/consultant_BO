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
            // Le prix géré par le réseau d'une matière libre (`suggested_base_unit_price_net`, par unité de base : le gramme, le
            // millilitre ou la pièce) : la réception et la livraison libre l'imposent (tfb-panel order/delivery.view.php).
            'suggested_base_unit_price_net' => [241 => 0.0015, 252 => 0.055][$x[0]] ?? null,
            'supplier' => $x[6], 'sku' => 'S' . $x[6] . '-' . $x[0], 'pack' => $x[7],
            // Lot 4 (§24) : les allergènes (`allergens`, le code en guise de nom, comme TF Buddy).
            'allergens' => array_map(static fn ($c) => ['id' => crc32($c) % 100, 'code' => $c, 'name' => $c], [201 => ['gluten'], 202 => ['gluten'], 203 => ['gluten'], 204 => ['sésame'],
                211 => ['lait'], 212 => ['lait'], 213 => ['lait'], 214 => ['lait'], 215 => ['lait'], 221 => ['œufs'], 222 => ['œufs'], 231 => ['lait', 'soja'], 232 => ['lait', 'soja']][$x[0]] ?? [])];
        $inv[$x[0]] = ['id_material' => $x[0], 'material_name' => $x[1], 'category_name' => $x[2], 'id_category' => crc32($x[2]) % 1000, 'current_quantity' => $x[8],
            'minimum_quantity_per_day' => $x[9], 'unit_name' => $x[3], 'id_unit' => $x[4], 'last_modified' => bancAchJour(-3) . ' 06:33:00', 'exist_in_inventory' => in_array($x[0], [204, 254], true) ? 0 : 1];
    }
    $ligne = static function (int $id, float $cmd, ?float $route = null) use ($mat): array {
        $m = $mat[$id];
        return ['line_key' => 'L' . $id, 'id_material' => $id, 'material_name' => $m['name'], 'supplier_sku' => $m['sku'], 'unit_name' => $m['unit_name'], 'id_unit' => $m['id_unit'],
            'pack_size_in_base_unit' => $m['pack'], 'pack_price_net' => round($m['base_unit_price_net'] * $m['pack'], 2), 'ordered_qty' => $cmd, 'in_transit_qty' => $route ?? $cmd, 'pallet_id' => ''];
    };
    $cmd = static fn (int $id, int $f, string $cle, string $le, string $att, string $statut, string $prep, bool $change, string $email, array $lignes, ?string $livree = null) => [
        'id' => $id, 'id_shop' => 3, 'order_key' => $cle, 'id_supplier' => $f, 'supplier_name' => $F[$f]['name'], 'order_date' => $le . ' 09:12:00', 'planned_delivery_date' => $att,
        'delivered_on' => $livree, 'status' => $statut, 'supplier_fulfillment_status' => $prep, 'has_supplier_changes' => $change ? 1 : 0, 'integrated_supplier' => $F[$f]['integrated_supplier'],
        'sending_email_date' => $email, 'shipment_revision' => $F[$f]['integrated_supplier'] ? 2 : 0, 'products' => $lignes,
        'approximate_value_net' => round(array_sum(array_map(static fn ($l) => $l['ordered_qty'] * $l['pack_price_net'], $lignes)), 2)];
    $O = [];
    foreach ([
        $cmd(501, 11, 'SLF-2026-1203', bancAchJour(-2), bancAchJour(0), 'IN_TRANSIT', 'SHIPPED', false, '', [$ligne(211, 4), $ligne(212, 3, 2), $ligne(221, 2), $ligne(231, 2), $ligne(244, 1)]),
        $cmd(502, 12, 'MDW-2026-0412', bancAchJour(-1), bancAchJour(2), 'NEW', 'ACCEPTED', true, '', [$ligne(201, 6), $ligne(202, 2), $ligne(233, 2), $ligne(234, 1)]),
        $cmd(503, 14, 'PRH-2026-0088', bancAchJour(0), bancAchJour(1), 'NEW', '', false, bancAchJour(0) . ' 09:20:00', [$ligne(241, 3), $ligne(242, 4), $ligne(243, 1)]),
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
    // Les inventaires, à la forme de `GET /stocktakings/{id}?include=items,summary` (Swagger de test, 04/12/2026) : `items`
    // (le code lu, les colis, la quantité en unité de base ; au scanner seulement), `summary_items` (le compté par matière).
    // TF Buddy ne rend pas le stock d'avant : pas de `previous_quantity`.
    // Audit fonctionnel du 04/12/2026, 6, « Différent » 1 : au scanner, des colis comptés deux ou trois fois (le nombre
    // d'emballages du PDF) ; la valeur du 612 tombe juste avec les prix du jour, celle des autres non (comme le n° 233 réel,
    // compté avant des changements de prix : TF Buddy garde les prix du jour du comptage).
    $S = [];
    foreach ([[612, -3, 'MANUAL', 'Max D.'], [604, -10, 'SCANNER', 'Inès L.'], [597, -17, 'MANUAL', 'Max D.'], [590, -24, 'MANUAL', 'Max D.']] as [$id, $j, $t, $p]) {
        $tenus = array_values(array_filter($inv, static fn ($i) => $i['exist_in_inventory'] === 1));
        $lus = $t === 'SCANNER' ? array_slice($tenus, 0, 6) : $tenus;
        $colis = static fn (int $k) => [2, 1, 3, 1, 1, 2][$k % 6];
        $items = $t === 'SCANNER' ? array_map(static fn ($i, $k) => ['id' => $id * 100 + $i['id_material'], 'id_material' => $i['id_material'], 'raw_code' => bancAchCode($i['id_material']),
            'pack_quantity' => $colis($k), 'total_quantity_in_base_unit' => $colis($k) * $mat[$i['id_material']]['pack']], $lus, array_keys($lus)) : [];
        $compte = $t === 'SCANNER' ? array_column($items, 'total_quantity_in_base_unit', 'id_material') : array_column($lus, 'current_quantity', 'id_material');
        $net = round(array_sum(array_map(static fn ($m) => $compte[$m] * $mat[$m]['base_unit_price_net'], array_keys($compte))), 2);
        $brut = round(array_sum(array_map(static fn ($m) => $compte[$m] * $mat[$m]['base_unit_price_gross'], array_keys($compte))), 2);
        $S[$id] = ['id' => $id, 'id_shop' => 3, 'created_at' => bancAchJour($j) . ' 06:33:00', 'updated_at' => bancAchJour($j) . ' 06:33:00', 'employee' => ['id' => 57, 'display_name' => $p], 'type' => $t,
            'estimated_value_net' => $id === 612 ? $net : round($net * 1.012, 2), 'estimated_value_gross' => $id === 612 ? $brut : round($brut * 1.012, 2), 'items' => $items,
            'summary_items' => array_map(static fn ($i) => ['id_material' => $i['id_material'], 'material_name' => $i['material_name'], 'counted_quantity_in_base_unit' => $compte[$i['id_material']],
                'vat_rate' => $mat[$i['id_material']]['vat_rate'], 'currency' => 'EUR'], $lus)];
    }
    // Les réclamations du magasin, à la forme de `/consultant/shops/material-complaints` et `/shops/{s}/material-complaints`.
    $rc = static fn (int $id, string $le, int $f, ?int $mid, ?int $cmd, ?float $q, string $code, string $motif, string $txt, string $statut, array $plus = []) => $plus + [
        'id' => $id, 'complaint_key' => 'RC-3-' . strtoupper(substr(md5((string) $id), 0, 10)), 'id_shop' => 3, 'id_supplier' => $f, 'supplier_name' => $F[$f]['name'],
        'complaint_type' => $mid ? 'PRODUCT' : 'NON_PRODUCT', 'id_material' => $mid, 'material_name' => $mid ? $mat[$mid]['name'] : null, 'supplier_sku' => $mid ? $mat[$mid]['sku'] : null,
        'id_order' => $cmd, 'order_key' => $cmd ? ($O[$cmd]['order_key'] ?? null) : null, 'qty' => $q, 'id_unit' => $mid ? $mat[$mid]['id_unit'] : null, 'unit_name' => $mid ? $mat[$mid]['unit_name'] : null,
        'reason_code' => $code, 'reason_name' => $motif, 'description' => $txt, 'requested_action' => $mid ? 'REPLACEMENT' : null, 'status' => $statut,
        'production_response' => $plus['production_response'] ?? null, 'resolution_summary' => $plus['resolution_summary'] ?? null, 'accepted_qty' => $plus['accepted_qty'] ?? 0,
        'compensation_method' => $plus['compensation_method'] ?? null, 'reported_at' => $le . ' 08:10:00', 'created_at' => $le . ' 08:10:00', 'updated_at' => $plus['updated_at'] ?? $le . ' 08:10:00',
        'attachments' => $plus['attachments'] ?? [], 'finalized' => 1];
    $pj = static fn (string $u, string $n) => ['uuid' => $u, 'original_name' => $n, 'mime_type' => 'image/jpeg', 'size_bytes' => 182044];
    $C = [];
    foreach ([
        $rc(9122, bancAchJour(-13), 11, 212, 481, 2, 'broken_packaging', 'Emballage abîmé', 'Deux briques percées.', 'NEW', ['attachments' => [$pj('7f3a9c1e-0b2d-4e5f-9a1b-3c4d5e6f7a81', 'briques.jpg')]]),
        $rc(9110, bancAchJour(-25), 11, 211, null, 2, 'product_quality', 'Problème de qualité du produit', 'Beurre rance à l’ouverture, odeur forte.', 'ACCEPTED',
            ['accepted_qty' => 2, 'compensation_method' => 'CREDIT_NOTE', 'production_response' => 'Lot retiré. Avoir de 2 kg sur la prochaine facture.', 'resolution_summary' => 'Avoir 17,80 € HT',
             'updated_at' => bancAchJour(-22) . ' 10:00:00', 'attachments' => [$pj('2b8e4d10-5c6a-4f7e-8d9c-0a1b2c3d4e5f', 'beurre.jpg'), $pj('9d0c1b2a-3e4f-4a5b-8c6d-7e8f9a0b1c2d', 'etiquette.jpg')]]),
        $rc(9101, '2026-09-12', 11, null, null, null, 'delivery_issue', 'Livraison (déchargement, emballage)', 'Palette déchargée au sol devant la porte, sous la pluie : cartons de beurre mouillés.', 'ACCEPTED',
            ['production_response' => 'Nous avons rappelé la consigne au chauffeur. Avoir de 18 € sur la prochaine facture.', 'updated_at' => '2026-09-15 09:00:00', 'attachments' => [$pj('11111111-2222-4333-8444-555555555555', 'palette.jpg')]]),
        $rc(9087, '2026-08-21', 11, null, null, null, 'delivery_issue', 'Livraison (déchargement, emballage)', 'Livraison laissée sur le trottoir, personne n’a sonné.', 'ACCEPTED'),
    ] as $c) { $C[$c['id']] = $c; }
    // Les commandes complémentaires du fournisseur (`/shops/{s}/supplement-orders` : les NEW seulement).
    $SUP = [880 => ['id' => 880, 'id_shop' => 3, 'id_supplier' => 11, 'order_key' => 'SUP-11-0880', 'reference' => 'CPL-2026-0042', 'supplier_name' => 'SLFood', 'order_date' => bancAchJour(-1) . ' 15:40:00',
        'expected_date' => bancAchJour(1), 'status' => 'NEW', 'created_at' => bancAchJour(-1) . ' 15:40:00',
        'products' => [['sku' => 'S11-231', 'name' => 'Chocolat noir 70 %', 'quantity' => 5, 'pack_quantity' => 1, 'pack_price_net' => 62.5], ['sku' => 'S11-244', 'name' => 'Framboises surgelées', 'quantity' => 2.5, 'pack_quantity' => 2, 'pack_price_net' => 23.5]]]];
    // Lot 4 (§20) : les contacts des fournisseurs, à la forme de `material-supplier-contacts` ; le 75 est d'un autre magasin (LEURRE).
    $K = [71 => ['id' => 71, 'id_shop' => 3, 'id_supplier' => 11, 'name' => 'Service commandes', 'email' => 'commandes@slfood.example', 'phone' => '+32 71 00 11 22', 'locale' => 'fr', 'note' => ''],
        72 => ['id' => 72, 'id_shop' => 3, 'id_supplier' => 12, 'name' => 'Nadia (ventes)', 'email' => 'ventes@moulins.example', 'phone' => '+32 81 00 33 44', 'locale' => 'fr', 'note' => ''],
        74 => ['id' => 74, 'id_shop' => 3, 'id_supplier' => 14, 'name' => 'Didier', 'email' => 'didier@primeurs.example', 'phone' => '+32 475 00 12 34', 'locale' => 'fr', 'note' => 'le matin avant 10 h'],
        75 => ['id' => 75, 'id_shop' => 5, 'id_supplier' => 14, 'name' => 'LEURRE autre magasin', 'email' => 'leurre@exemple.be', 'phone' => '+32 470 99 99 99', 'locale' => 'fr', 'note' => '']];
    // Lot 4 (§19) : un changement de prix de Moulins de Wallonie (le lot 12, annoncé par la notification 72 de barre_sim.php),
    // à la forme de `GET /price-change-batches/{b}/details` ; le lot 13 est d'un autre magasin (LEURRE).
    $it = static fn (int $id, int $mid, float $avant, float $apres, string $des) => ['id' => $id, 'batch_id' => 12, 'product_id' => 9000 + $mid, 'valid_from' => $des, 'new_price_net' => $apres, 'old_price_net' => $avant,
        'supplier_product_name' => $mat[$mid]['name'] . ' · sac', 'sku' => $mat[$mid]['sku'], 'vat_rate' => $mat[$mid]['vat_rate'], 'package_size' => $mat[$mid]['pack'], 'package_unit' => $mat[$mid]['unit_name'],
        'material_name' => $mat[$mid]['name'], 'material_id' => $mid];
    $LOTS = [12 => ['id' => 12, 'shop_id' => 3, 'supplier_id' => 12, 'notification_id' => 72, 'status' => 'open', 'first_price_change_at' => '2026-12-02 09:10:00', 'last_price_change_at' => '2026-12-02 09:25:00',
            'locked_at' => null, 'read_at' => null, 'title' => 'Nouveaux prix', 'message' => null, 'priority' => 'info',
            'items' => [$it(1201, 201, 15.5, 16.43, '2027-01-01'), $it(1202, 202, 23.5, 24.91, '2027-01-01'), $it(1203, 233, 24.5, 23.75, '2027-01-01'), $it(1204, 234, 14.0, 14.7, '2027-01-04')]],
        13 => ['id' => 13, 'shop_id' => 5, 'supplier_id' => 12, 'status' => 'open', 'first_price_change_at' => '2026-12-02 09:10:00', 'last_price_change_at' => '2026-12-02 09:10:00', 'read_at' => null,
            'items' => [['id' => 1301, 'batch_id' => 13, 'product_id' => 1, 'valid_from' => '2027-01-01', 'new_price_net' => 1, 'old_price_net' => 2, 'supplier_product_name' => 'LEURRE autre magasin']]]];
    return ['n' => 700, 'materials' => $mat, 'suppliers' => $F, 'inventory' => $inv, 'orders' => $O, 'deliveries' => $D, 'requisitions' => $R, 'stocktakings' => $S, 'complaints' => $C, 'supplements' => $SUP,
        'contacts' => $K, 'lots' => $LOTS];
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

/**
 * L'exécution d'une commande chez le fournisseur (`GET /shops/{s}/orders/{id}/supplier-fulfillment`, forme du Swagger de test
 * du 04/12/2026), ses documents et le CMR. FICTIF : la commande SLFood en route (un transporteur, une brique de crème en
 * moins), celle des Moulins acceptée avec une farine ajustée ; les autres, rien de changé.
 */
function bancAchExecution(array $o): array
{
    $id = (int) $o['id'];
    $items = array_map(static fn ($l) => ['supplier_sku' => $l['supplier_sku'], 'material_name' => $l['material_name'], 'pack_quantity' => $l['ordered_qty'], 'pack_price_net' => $l['pack_price_net']], $o['products']);
    $chg = [501 => ['L212' => [-1, 'Rupture partielle chez le fournisseur']], 502 => ['L201' => [-1, 'Quantité ajustée au palier']]][$id] ?? [];
    $comp = []; $final = []; $diffNet = 0.0;
    foreach ($o['products'] as $l) {
        $d = $chg[$l['line_key']] ?? null;
        $q = $l['ordered_qty'] + ($d[0] ?? 0);
        $final[] = ['supplier_sku' => $l['supplier_sku'], 'material_name' => $l['material_name'], 'pack_quantity' => $q, 'pack_price_net' => $l['pack_price_net']];
        if ($d) { $comp[] = ['supplier_sku' => $l['supplier_sku'], 'material_name' => $l['material_name'], 'final_pack_quantity' => $q, 'difference' => $d[0], 'change_type' => 'QUANTITY_CHANGED', 'reason' => $d[1]]; $diffNet += $d[0] * $l['pack_price_net']; }
    }
    $etat = ['IN_TRANSIT' => 'FINALIZED', 'NEW' => $id === 502 ? 'ACCEPTED' : 'NEW', 'DELIVERED' => 'FINALIZED'][$o['status']] ?? 'NEW';
    $net = (float) $o['approximate_value_net'];
    return ['order_id' => $id, 'order_key' => $o['order_key'], 'logistics_status' => $o['status'] === 'IN_TRANSIT' ? 'IN_TRANSIT' : 'PENDING', 'supplier_fulfillment_status' => $etat,
        'dates' => ['accepted_at' => $etat !== 'NEW' ? substr($o['order_date'], 0, 10) . ' 11:02:00' : null, 'rejected_at' => null, 'cancelled_at' => null, 'finalized_at' => $etat === 'FINALIZED' ? bancAchJour(-1) . ' 16:30:00' : null],
        'reason' => null, 'planned_delivery_date' => $o['planned_delivery_date'], 'original_items' => $items, 'final_items' => $final,
        'transport' => $id === 501 ? ['mode' => 'CARRIER', 'transport_type' => 'TRUCK', 'carrier' => 'TRX', 'carrier_name' => 'Transports Exemple', 'carrier_driver_name' => 'Marc D.',
            'vehicle_registration_number' => '1-ABC-234', 'loading_place' => 'Fleurus', 'loading_country' => 'BE', 'delivery_place' => 'Gosselies', 'delivery_country' => 'BE',
            'planned_pickup_date' => bancAchJour(-1), 'planned_delivery_date' => $o['planned_delivery_date'], 'contact_name' => 'Quai SLFood', 'contact_phone' => '+32 71 00 00 99', 'instructions' => 'Livraison par l’entrée arrière, avant 7 h.'] : null,
        'documents' => ['order_pdf' => true, 'proforma' => $id === 501], 'version' => 2,
        'comparison' => ['has_changes' => $comp !== [], 'summary' => $comp ? count($comp) . ' ligne modifiée' : 'Aucune modification', 'items' => $comp,
            'totals' => ['ordered_net' => $net, 'final_net' => round($net + $diffNet, 2), 'difference_net' => round($diffNet, 2)]],
        'docs' => $id === 501 ? [['id' => 9001, 'order_id' => $id, 'type' => 'DELIVERY_NOTE', 'number' => 'BL-2026-1203', 'status' => 'ISSUED', 'created_at' => bancAchJour(-1) . ' 16:31:00'],
            ['id' => 9002, 'order_id' => $id, 'type' => 'INVOICE_PROFORMA', 'number' => 'PF-2026-0877', 'status' => 'ISSUED', 'created_at' => bancAchJour(-1) . ' 16:32:00']] : [],
        'cmr' => $id === 501 ? ['status' => 'ELIGIBLE', 'reasons' => [], 'missing' => [], 'mass_kg' => 64.5] : ['status' => 'NOT_APPLICABLE', 'reasons' => ['Pas de transport par route'], 'missing' => [], 'mass_kg' => null]];
}

/** Les documents de TF Buddy (PanelApi::binaire) : le compte du magasin seulement. → [code, octets, type] ou null. */
function bancAchBinaire(string $chem, bool $magasin): ?array
{
    if (!preg_match('#^/(orders/\d+/document|material-requisitions/\d+/document|materials/stocktakings/\d+/document|shops/3/material-suppliers/\d+/price-lists/pdf|supplement-orders/\d+/document|shops/3/orders/\d+/supplier-fulfillment/documents/(\d+|cmr))$#', $chem)) { return null; }
    if (!$magasin) { return [403, '{"error":"FORBIDDEN"}', 'application/json']; }
    return [200, bancAchPdf('Banc TF Buddy : ' . $chem), 'application/pdf'];
}

/** Le TF Buddy simulé des matières premières : [code, corps] ou null si la route n'est pas la sienne. */
function bancAchats(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    $routes = '#^/(shops/3/(materials|material-inventory|material-suppliers|orders|material-requisitions|suppliers|manual-open-deliveries|manual-open-suppliers|supplement-orders|material-complaints)|material-suppliers|orders|deliveries|material-requisitions|stocktakings|material-non-product-complaint-reasons|material-complaint-reasons|material-complaints|supplement-orders|units|consultant/shops|price-change-batches|material-supplier-contacts|materials/pack-options)(/|$|\?)#';
    if (!preg_match($routes, $chem)) { return null; }
    $E = bancAchEtat();
    $seulMagasin = static fn () => [403, ['status' => 403, 'error' => 'FORBIDDEN', 'description' => 'SHOP_TOKEN_REQUIRED']];
    // Ce que le compte consultant lit aussi (comme en vrai) : les matières, le stock, les fournisseurs, les motifs, les unités, les
    // réclamations du réseau, une livraison (`/deliveries/{id}`, mesuré le 03/12/2026), les livraisons attendues d'un fournisseur ;
    // il dépose une réclamation de produit (`POST /material-complaints`), mais ses pièces jointes exigent le compte du magasin.
    $partage = ($m === 'GET' && (preg_match('#^/shops/3/(materials|material-inventory|material-suppliers)$#', $chem)
            || preg_match('#^/material-suppliers/\d+/(connected-materials|catalog-mappings|price-lists/global/schedule|upcoming-deliveries)$#', $chem)
            || preg_match('#^/(material-suppliers|material-complaint-reasons|material-non-product-complaint-reasons|units|consultant/shops|consultant/shops/material-complaints|deliveries/\d+|material-complaints/attachments/[\w-]+/presigned-url|price-change-batches/\d+/details|materials/pack-options|material-supplier-contacts/\d+)$#', $chem)))
        || ($m === 'POST' && preg_match('#^/material-complaints(/\d+/finalize-export)?$#', $chem));
    if (!$magasin && !$partage) { return $seulMagasin(); }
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
        // Les liaisons du catalogue du fournisseur à la forme du Swagger de test (`catalog_product_id`, `material_id`,
        // `material_name`, `catalog_product_sku`, `units_per_pack`) : chez SLFood, deux produits pour les œufs de la franchise
        // (le cas réel du fournisseur 700 : SPAGHETTI et CASARECCE reliés à « Casarecce »).
        if (preg_match('#^/material-suppliers/(\d+)/catalog-mappings$#', $chem, $x)) {
            if ((int) $x[1] !== 11) { return [200, []]; }
            $L = array_values(array_map(static fn ($y) => ['catalog_product_id' => 9000 + $y['id'], 'material_id' => $y['id'], 'material_name' => $y['name'], 'catalog_product_sku' => $y['sku'], 'units_per_pack' => $y['pack']],
                array_filter($mat, static fn ($y) => $y['supplier'] === 11)));
            $L[] = ['catalog_product_id' => 9300, 'material_id' => 221, 'material_name' => $mat[221]['name'], 'catalog_product_sku' => 'S11-300', 'units_per_pack' => 180];
            return [200, ['data' => $L]];
        }
        if (preg_match('#^/material-suppliers/(\d+)/order-config$#', $chem, $x)) {
            // La forme de TF Buddy (Swagger de test, 04/12/2026 ; tfb-panel new_by_supplier, convert_by_supplier) : les paliers
            // `tiers` portent `min_order_value`, `max_order_value` (null : sans limite) et `fee_amount` ; `delivery_terms` est
            // toujours celui du magasin 5 (à ignorer : les vrais sont dans delivery-terms du magasin).
            $p = static fn (int $o, float $de, ?float $a, float $f) => ['tier_order' => $o, 'min_order_value' => $de, 'max_order_value' => $a, 'fee_amount' => $f];
            $c = [11 => ['min_order_value' => 250, 'tiers' => [$p(1, 0, 400, 35), $p(2, 400, 700, 18), $p(3, 700, null, 0)]],
                12 => ['min_order_value' => 150, 'tiers' => [$p(1, 0, 300, 15), $p(2, 300, null, 0)]]][(int) $x[1]] ?? ['min_order_value' => 0, 'tiers' => []];
            return [200, ['data' => $c + ['currency_code' => 'EUR', 'delivery_terms' => ['id_shop' => 5, 'delivery_days' => [], 'lead_time_hours' => 0]]]];
        }
        if (preg_match('#^/shops/3/material-suppliers/(\d+)/delivery-terms$#', $chem, $x)) {
            $t = [11 => [2, 4], 12 => [1, 3, 5], 13 => [], 14 => [2, 5]][(int) $x[1]] ?? [];
            $noms = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];
            return [200, ['delivery_days' => array_map(static fn ($j) => ['id' => $j, 'name' => $noms[$j]], $t), 'lead_time_hours' => ['11' => 48, '12' => 24, '14' => 24][$x[1]] ?? 0]];
        }
        if (preg_match('#^/shops/3/material-suppliers/(\d+)/contacts$#', $chem, $x)) {
            return [200, array_values(array_filter($E['contacts'] ?? [], static fn ($k) => (int) $k['id_shop'] === 3 && (int) $k['id_supplier'] === (int) $x[1]))];
        }
        // Un contact par son numéro : TF Buddy ne contrôle ni le magasin ni le fournisseur (le leurre 75 se lit) ; [] s'il n'existe pas.
        if (preg_match('#^/material-supplier-contacts/(\d+)$#', $chem, $x)) { return [200, $E['contacts'][$x[1]] ?? []]; }
        // Un changement de prix : la lecture verrouille un lot ouvert (comme TF Buddy), publique.
        if (preg_match('#^/price-change-batches/(\d+)/details$#', $chem, $x)) {
            if (!isset($E['lots'][$x[1]])) { return [404, ['status' => 'error', 'description' => 'BATCH_NOT_FOUND']]; }
            if ($E['lots'][$x[1]]['status'] === 'open') { $E['lots'][$x[1]]['status'] = 'locked'; $E['lots'][$x[1]]['locked_at'] = date('Y-m-d H:i:s'); bancAchEtat($E); bancAchNote('VERROU', $chem, null); }
            return [200, $E['lots'][$x[1]]];
        }
        // Le colis de chaque matière (`/materials/pack-options` : un objet par numéro de matière).
        if ($chem === '/materials/pack-options') {
            $o = [];
            foreach ($mat as $y) { if ($y['pack'] > 1) { $o[(string) $y['id']] = ['material_id' => $y['id'], 'package_price' => round($y['base_unit_price_net'] * $y['pack'], 2), 'package_size' => $y['pack'], 'package_name' => 'colis de ' . $y['pack'] . ' ' . $y['unit_name'], 'package_sku' => $y['sku'], 'catalog_product_id' => 7000 + $y['id'], 'source' => in_array($y['supplier'], [13, 14], true) ? 'open' : 'catalog']; } }
            return [200, $o];
        }
        if (preg_match('#^/material-suppliers/(\d+)/price-lists/global/schedule$#', $chem, $x)) {
            $L = [];
            foreach ($mat as $y) {
                if ($y['supplier'] !== (int) $x[1]) { continue; }
                $p = round($y['base_unit_price_net'] * $y['pack'], 2);
                $base = ['product_id' => 9000 + $y['id'], 'name' => $y['name'], 'sku' => $y['sku'], 'package_size' => $y['pack'], 'package_unit' => $y['unit_name'], 'vat_rate' => $y['vat_rate']];
                // Le colis qui change (audit fonctionnel du 04/12/2026, 6, bloquant 3 ; le cas réel du fournisseur 700 : 16 pièces à
                // 44,13 €, puis 8 à 22,06 €) : les œufs passent de 360 à 180 pièces au même prix à la pièce ; le lait passera de
                // 12 à 6 l, 6 % plus cher au litre (le prix du colis baisse de 47 %).
                $avant = $y['id'] === 221 ? ['package_size' => 360, 'price_net' => round($y['base_unit_price_net'] * 360, 2)] : ['price_net' => round($p * 0.95, 2)];
                $L[] = array_merge($base, ['valid_from' => '2026-03-01'], $avant);
                $L[] = $base + ['valid_from' => '2026-09-01', 'price_net' => $p];
                if ($y['id'] === 213) { $L[] = array_merge($base, ['valid_from' => bancAchJour(12), 'package_size' => 6, 'price_net' => round($y['base_unit_price_net'] * 6 * 1.06, 2)]); }
                elseif ($y['id'] % 4 === 1) { $L[] = $base + ['valid_from' => bancAchJour(12), 'price_net' => round($p * ($y['id'] % 8 === 1 ? 0.97 : 1.06), 2)]; }
            }
            // Un second produit de SLFood relié aux mêmes œufs de la franchise (catalog-mappings ci-dessus).
            if ((int) $x[1] === 11) { $L[] = ['product_id' => 9300, 'name' => 'Œufs plein air calibre L', 'sku' => 'S11-300', 'package_size' => 180, 'package_unit' => 'pièce', 'vat_rate' => 6, 'valid_from' => '2026-09-01', 'price_net' => 46.8]; }
            return [200, ['data' => $L]];
        }
        if ($chem === '/shops/3/orders') {
            $st = explode(',', (string) ($Q['status'] ?? ''));
            $mid = (int) ($Q['id_material'] ?? 0);
            return [200, array_values(array_filter($E['orders'], static fn ($o) => in_array($o['status'], $st, true)
                && ($mid <= 0 || in_array($mid, array_map('intval', array_column($o['products'], 'id_material')), true))))];
        }
        // Les matières déjà commandées (le filtre de Reçues du panel : orders/materials).
        if ($chem === '/shops/3/orders/materials') {
            $L = [];
            foreach ($E['orders'] as $o) { foreach ($o['products'] as $l) { $L[$l['id_material']] ??= ['id_material' => $l['id_material'], 'material_name' => $l['material_name'], 'supplier_sku' => $l['supplier_sku'], 'pack_quantity' => $l['ordered_qty'], 'status' => $o['status']]; } }
            return [200, ['data' => array_values($L)]];
        }
        if (preg_match('#^/shops/3/orders/(\d+)/supplier-fulfillment(/documents(/cmr/status|/\d+)?)?$#', $chem, $x)) {
            $o = $E['orders'][$x[1]] ?? null;
            if (!$o) { return [404, ['description' => 'ORDER_NOT_FOUND']]; }
            $f = bancAchExecution($o);
            if (($x[3] ?? '') === '/cmr/status') { return [200, $f['cmr']]; }
            if (isset($x[2]) && $x[2] === '/documents') { return [200, $f['docs']]; }
            return [200, array_diff_key($f, ['cmr' => 1, 'docs' => 1])];
        }
        // Les commandes complémentaires : les NEW seulement.
        if ($chem === '/shops/3/supplement-orders') { return [200, array_values(array_filter($E['supplements'] ?? [], static fn ($x) => $x['status'] === 'NEW'))]; }
        if ($chem === '/units') {
            return [200, [['id' => 1, 'name' => 'kg'], ['id' => 2, 'name' => 'l'], ['id' => 3, 'name' => 'g'], ['id' => 4, 'name' => 'ml'], ['id' => 5, 'name' => 'pcs'], ['id' => 6, 'name' => 'szt']]];
        }
        if ($chem === '/consultant/shops') { return [200, [['id' => 3, 'name' => 'Gosselies', 'representative_name' => 'Gosselies'], ['id' => 5, 'name' => 'Magasin exemple']]]; }
        if ($chem === '/material-suppliers') { return [200, array_values(array_map(static fn ($f) => ['id' => $f['id'], 'name' => $f['name']], $E['suppliers']))]; }
        if (preg_match('#^/material-suppliers/(\d+)/upcoming-deliveries$#', $chem, $x)) {
            return [200, array_values(array_map(static fn ($o) => ['id' => $o['id'], 'id_shop' => 3, 'order_key' => $o['order_key'], 'order_date' => $o['order_date'], 'expected_date' => $o['planned_delivery_date'], 'status' => $o['status']],
                array_filter($E['orders'], static fn ($o) => $o['id_supplier'] === (int) $x[1] && in_array($o['status'], ['NEW', 'IN_TRANSIT'], true))))];
        }
        if ($chem === '/material-complaint-reasons') {
            return [200, [['code' => 'product_quality', 'name' => 'Problème de qualité du produit'], ['code' => 'broken_packaging', 'name' => 'Emballage abîmé'],
                ['code' => 'missing_product', 'name' => 'Produit manquant'], ['code' => 'expired_product', 'name' => 'Date dépassée']]];
        }
        $vue = static fn (array $c) => array_diff_key($c, ['finalized' => 1]);
        if ($chem === '/consultant/shops/material-complaints') { return [200, ['shops' => [['shop_id' => 3, 'complaints' => array_values(array_map($vue, $E['complaints']))], ['shop_id' => 5, 'complaints' => []]]]]; }
        if ($chem === '/shops/3/material-complaints') { return [200, ['data' => array_values(array_map($vue, $E['complaints']))]]; }
        if (preg_match('#^/material-complaints/attachments/([\w-]+)/presigned-url$#', $chem, $x)) {
            foreach ($E['complaints'] as $c) { foreach ($c['attachments'] as $a) { if ($a['uuid'] === $x[1]) { return [200, ['url' => 'https://stockage.exemple.be/banc/' . $x[1] . '/' . rawurlencode($a['original_name']) . '?signature=banc', 'expiresIn' => 600, 'inline' => true]]; } } }
            return [404, ['description' => 'ATTACHMENT_NOT_FOUND']];
        }
        if (preg_match('#^/orders/(\d+)$#', $chem, $x)) { $o = $E['orders'][$x[1]] ?? null; return $o ? [200, ['data' => $o]] : [404, ['description' => 'ORDER_NOT_FOUND']]; }
        if (preg_match('#^/deliveries/(\d+)$#', $chem, $x)) {
            $o = $E['orders'][$x[1]] ?? null;
            // Les lignes livrées (`ordered_pack_qty`, `delivered_pack_qty`), pas celles de la commande : array_merge les remplace
            // (l'union `+` gardait `products` de la commande ; audit fonctionnel du 04/12/2026, 6, confort 5).
            return $o && isset($E['deliveries'][$x[1]]) ? [200, ['data' => array_merge($o, ['id_shop' => 3, 'products' => $E['deliveries'][$x[1]]])]] : [404, ['description' => 'DELIVERY_NOT_FOUND']];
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
                // Les commandes des clients (`order_by_client`, 04/12/2026, décision 13 de l'audit) : comptées dans le besoin, comme TF Buddy.
                $clients = [211 => 3.0, 221 => 60.0][$y['id']] ?? 0.0;
                $L[] = ['id_material' => $y['id'], 'material_name' => $y['name'], 'category_name' => $y['category_name'], 'in_stock_quantity' => $i['current_quantity'], 'forecasted_usage' => $conso,
                    'minimum_quantity' => $mini, 'order_by_client' => $clients, 'qty_to_order' => max(0, round($conso + $clients - (float) $i['current_quantity'], 3)), 'unit_name' => $y['unit_name'], 'id_unit' => $y['id_unit'],
                    'supplier_sku' => $y['sku'], 'catalog_position_id' => 7000 + $y['id'], 'base_unit_price_net' => $y['base_unit_price_net'], 'vat_rate' => $y['vat_rate'],
                    'default_pack' => ['package_size_in_base_unit' => $y['pack'], 'pack_price_net' => round($y['base_unit_price_net'] * $y['pack'], 2)],
                    // Lot 4 (§22) : la crème en stock limité chez SLFood (2 colis), le mascarpone qu'il ne propose plus.
                    'supplier_product_active' => $y['id'] === 214 ? 0 : 1, 'supplier_stock_mode' => $y['id'] === 212 ? 'LIMITED' : 'UNLIMITED', 'supplier_available_packs' => $y['id'] === 212 ? 2 : null];
            }
            return [200, ['data' => $L]];
        }
        if ($chem === '/shops/3/materials/stocktakings') { return [200, array_values(array_map(static fn ($s) => array_diff_key($s, ['items' => 1, 'summary_items' => 1]), $E['stocktakings']))]; }
        if (preg_match('#^/stocktakings/(\d+)$#', $chem, $x)) { $s = $E['stocktakings'][$x[1]] ?? null; return $s ? [200, ['data' => $s]] : [404, ['description' => 'STOCKTAKING_NOT_FOUND']]; }
        if ($chem === '/material-non-product-complaint-reasons') {
            return [200, [['code' => 'delivery_issue', 'name' => 'Livraison (déchargement, emballage)'], ['code' => 'late_delivery', 'name' => 'Retard de livraison'],
                ['code' => 'driver_behaviour', 'name' => 'Comportement du chauffeur'], ['code' => 'invoice_issue', 'name' => 'Facture ou bon de livraison']]];
        }
        return [404, ['description' => 'NOT_FOUND']];
    }

    /* Les écritures. */
    $emp = static fn () => is_array($b) && (int) ($b['id_employee'] ?? 0) > 0;
    if ($m === 'POST' && preg_match('#^/price-change-batches/(\d+)/read$#', $chem, $x)) {
        if (!$emp() || (int) ($b['id_shop'] ?? 0) === 0) { return [400, ['status' => 'error', 'description' => 'MISSING_ID_SHOP_OR_ID_EMPLOYEE']]; }
        if (!isset($E['lots'][$x[1]])) { return [404, ['status' => 'error', 'description' => 'BATCH_NOT_FOUND']]; }
        $E['lots'][$x[1]]['status'] = 'read'; $E['lots'][$x[1]]['read_at'] = date('Y-m-d H:i:s'); bancAchEtat($E);
        return [204, null];
    }
    if ($m === 'POST' && preg_match('#^/shops/3/material-suppliers/(\d+)/contacts$#', $chem, $x)) {
        if (!is_array($b) || trim((string) ($b['name'] ?? '')) === '' || trim((string) ($b['phone'] ?? '')) === '' || trim((string) ($b['email'] ?? '')) === '') { return [404, ['status' => 'error', 'description' => 'MISSING_INSERT_DATA']]; }
        $id = ++$E['n'];
        $E['contacts'][$id] = ['id' => $id, 'id_shop' => 3, 'id_supplier' => (int) $x[1], 'name' => $b['name'], 'email' => $b['email'], 'phone' => $b['phone'], 'locale' => in_array($b['locale'] ?? '', ['fr', 'nl', 'en', 'pl'], true) ? $b['locale'] : 'fr', 'note' => (string) ($b['note'] ?? '')];
        bancAchEtat($E);
        return [200, ['status' => 'success', 'inserted_id' => $id]];
    }
    if (preg_match('#^/material-supplier-contacts/(\d+)$#', $chem, $x) && in_array($m, ['PATCH', 'DELETE'], true)) {
        if (!isset($E['contacts'][$x[1]])) { return [404, ['status' => 'error', 'description' => 'FAILED_INSERT']]; }
        if ($m === 'DELETE') { unset($E['contacts'][$x[1]]); bancAchEtat($E); return [200, ['status' => 'success', 'message' => '1']]; }
        // Comme TF Buddy : sans validation, id_shop et id_supplier compris (le dashboard ne les envoie jamais).
        foreach (['name', 'email', 'phone', 'locale', 'note', 'id_shop', 'id_supplier'] as $k) { if (is_array($b) && array_key_exists($k, $b)) { $E['contacts'][$x[1]][$k] = $b[$k]; } }
        bancAchEtat($E);
        return [204, null];
    }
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
        // La réponse de TF Buddy (Swagger de test) : le prix de revient se recalcule à part et peut échouer (FICTIF : la 501).
        return [201, ['data' => ['success_insert_delivery' => true, 'success_recalculate_costs' => (int) $x[1] !== 501,
            'excluded_unmapped_products' => (int) $x[1] === 501 ? [['supplier_sku' => 'S11-999', 'name' => 'Sachets de vanille (non relié)']] : []]]];
    }
    if ($m === 'POST' && preg_match('#^/orders/(\d+)/email$#', $chem, $x) && isset($E['orders'][$x[1]])) {
        $E['orders'][$x[1]]['sending_email_date'] = date('Y-m-d H:i:s'); bancAchEtat($E); return [200, ['success' => true]];
    }
    if ($m === 'PATCH' && preg_match('#^/orders/(\d+)$#', $chem, $x) && isset($E['orders'][$x[1]])) {
        $E['orders'][$x[1]]['status'] = (string) ($b['status'] ?? 'ARCHIVED'); bancAchEtat($E); return [200, ['success' => true]];
    }
    if ($m === 'POST' && $chem === '/shops/3/manual-open-deliveries') {
        // Chaque ligne porte sa matière, son fournisseur, sa date, son unité et son prix (tfb-panel, livraison libre).
        foreach ((array) ($b['items'] ?? []) as $i) {
            foreach (['id_material', 'id_supplier', 'package_count', 'package_size', 'id_unit', 'source_price', 'delivery_date'] as $k) { if (!isset($i[$k]) || $i[$k] === '') { return [422, ['description' => 'MISSING_DATA', 'errors' => [$k => 'required']]]; } }
        }
        foreach ((array) ($b['items'] ?? []) as $i) { if (isset($E['inventory'][$i['id_material']])) { $E['inventory'][$i['id_material']]['current_quantity'] += $i['package_count'] * $i['package_size']; } }
        bancAchEtat($E);
        return [201, ['success' => true]];
    }
    if ($m === 'POST' && $chem === '/shops/3/manual-open-suppliers') {
        $tva = strtoupper((string) preg_replace('/[\s.]+/', '', (string) ($b['tax_number'] ?? '')));
        if (trim((string) ($b['name'] ?? '')) === '' || $tva === '') { return [422, ['description' => 'MISSING_DATA']]; }
        if (!preg_match('/^[A-Z]{2}[0-9A-Z]{8,12}$/', $tva)) { return [422, ['description' => 'INVALID_VAT_NUMBER']]; }
        foreach ($E['suppliers'] as $f) { if (($f['tax_number'] ?? '') === $tva) { return [409, ['description' => 'SUPPLIER_VAT_ALREADY_EXISTS']]; } }
        $id = ++$E['n'];
        $E['suppliers'][$id] = ['id' => $id, 'name' => trim((string) $b['name']), 'type' => 'OPEN', 'integrated_supplier' => 0, 'email' => (string) ($b['email'] ?? ''), 'phone' => (string) ($b['phone'] ?? ''),
            'street' => (string) ($b['street'] ?? ''), 'street_number' => (string) ($b['street_number'] ?? ''), 'zip' => (string) ($b['zip'] ?? ''), 'city' => (string) ($b['city'] ?? ''), 'tax_number' => $tva];
        bancAchEtat($E);
        return [201, ['data' => ['id' => $id]]];
    }
    if ($m === 'PATCH' && preg_match('#^/supplement-orders/(\d+)/archive$#', $chem, $x)) {
        if ((int) ($Q['id_shop'] ?? 0) !== 3 || !isset($E['supplements'][$x[1]])) { return [404, ['description' => 'NOT_FOUND']]; }
        $E['supplements'][$x[1]]['status'] = 'ARCHIVED'; bancAchEtat($E);
        return [200, ['ok' => true]];
    }
    if ($m === 'PATCH' && preg_match('#^/shops/3/material-inventory/(\d+)$#', $chem, $x) && isset($E['inventory'][$x[1]])) {
        $E['inventory'][$x[1]]['minimum_quantity_per_day'] = (float) ($b['minimum_quantity_per_day'] ?? 0); bancAchEtat($E); return [200, ['success' => true]];
    }
    if ($m === 'POST' && $chem === '/shops/3/materials/stocktakings/verify-codes') {
        // La forme du Swagger de test : un code reconnu une fois (dédoublonné), `quantity` le nombre de fois qu'il est lu.
        $L = [];
        foreach ((array) $b as $c) {
            foreach ($mat as $y) {
                if (bancAchCode($y['id']) !== (string) $c) { continue; }
                $k = 'g' . $y['id'] . '-' . $c;
                $L[$k] ??= ['id_package' => 8000 + $y['id'], 'id_material' => $y['id'], 'package_size_in_base_unit' => $y['pack'], 'id_unit' => $y['id_unit'], 'quantity' => 0, 'code' => (string) $c, 'group_key' => $k, 'material_name' => $y['name'], 'total_quantity' => 0];
                $L[$k]['quantity']++;
                // `total_quantity`, que tfb-panel scanner.twig reprend tel quel (hors Swagger, `additionalProperties`).
                $L[$k]['total_quantity'] = $L[$k]['quantity'] * $y['pack'];
            }
        }
        return [200, ['data' => array_values($L)]];
    }
    if (($m === 'POST' && $chem === '/shops/3/materials/stocktakings') || ($m === 'PATCH' && preg_match('#^/stocktakings/(\d+)$#', $chem, $px))) {
        // Comme TF Buddy (Swagger de test) : un inventaire remplace tout le stock, une matière non comptée passe à 0. Au scanner,
        // une ligne par code (colis × taille) ; à la main, le compté en unité de base. Modifier un inventaire saisi à la main ne
        // fait rien (« no-op ») ; au scanner, ses lignes sont remplacées, et le stock seulement avec override_inventory.
        $type = strtoupper((string) ($b['type'] ?? ''));
        if (!in_array($type, ['SCANNER', 'MANUAL'], true) || !$emp()) { return [400, ['status' => 'error', 'description' => 'MISSING_DATA']]; }
        $edit = isset($px);
        if ($edit && !isset($E['stocktakings'][$px[1]])) { return [404, ['description' => 'STOCKTAKING_NOT_FOUND']]; }
        if ($edit && $type === 'MANUAL') { return [204, null]; }
        $compte = []; $items = [];
        foreach ((array) ($b['elements'] ?? []) as $el) {
            $mid = (int) ($el['id_material'] ?? 0);
            if ($type === 'SCANNER') {
                foreach (['code', 'id_package', 'package_size_in_base_unit', 'id_unit', 'quantity'] as $k) { if (!isset($el[$k])) { return [400, ['status' => 'error', 'description' => 'INVALID_ELEMENT', 'errors' => [$k => 'required']]]; } }
                $q = (float) $el['quantity'] * (float) $el['package_size_in_base_unit'];
                $items[] = ['id' => count($items) + 1, 'id_material' => $mid, 'raw_code' => (string) $el['code'], 'pack_quantity' => (float) $el['quantity'], 'total_quantity_in_base_unit' => $q];
            } else {
                if (!isset($el['counted_quantity_in_base_unit'])) { return [400, ['status' => 'error', 'description' => 'INVALID_ELEMENT']]; }
                $q = (float) $el['counted_quantity_in_base_unit'];
            }
            $compte[$mid] = ($compte[$mid] ?? 0) + $q;
        }
        $somme = array_map(static fn ($mid) => ['id_material' => $mid, 'material_name' => $mat[$mid]['name'] ?? '?', 'counted_quantity_in_base_unit' => $compte[$mid], 'vat_rate' => $mat[$mid]['vat_rate'] ?? 6, 'currency' => 'EUR'], array_keys($compte));
        if (!$edit || !empty($b['override_inventory'])) {
            foreach ($E['inventory'] as $mid => $i) { $E['inventory'][$mid]['current_quantity'] = $compte[$mid] ?? 0; if (isset($compte[$mid])) { $E['inventory'][$mid]['exist_in_inventory'] = 1; } }
        }
        $id = $edit ? (int) $px[1] : ++$E['n'];
        $S = ['id' => $id, 'id_shop' => 3, 'created_at' => $edit ? $E['stocktakings'][$id]['created_at'] : date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
            'employee' => ['id' => (int) $b['id_employee'], 'display_name' => 'Banc Magasin'], 'type' => $type,
            'estimated_value_net' => round(array_sum(array_map(static fn ($m) => $compte[$m] * ($mat[$m]['base_unit_price_net'] ?? 0), array_keys($compte))), 2),
            'estimated_value_gross' => round(array_sum(array_map(static fn ($m) => $compte[$m] * ($mat[$m]['base_unit_price_gross'] ?? 0), array_keys($compte))), 2), 'items' => $items, 'summary_items' => $somme];
        if ($edit) { $E['stocktakings'][$id] = $S; } else { $E['stocktakings'] = [$id => $S] + $E['stocktakings']; }
        bancAchEtat($E);
        return $edit ? [204, null] : [201, ['status' => 'success', 'message' => 'Stocktaking created', 'inserted_id' => $id]];
    }
    if ($m === 'POST' && $chem === '/shops/3/materials/stocktakings/revert-last') {
        $s = reset($E['stocktakings']);
        if (!$s) { return [422, ['description' => 'NO_STOCKTAKING']]; }
        unset($E['stocktakings'][$s['id']]);
        bancAchEtat($E);
        return [200, ['success' => true]];
    }
    $nouvelle = static function (array $c) use (&$E): int {
        $id = ++$E['n'];
        $f = (int) $c['id_supplier'];
        $E['complaints'] = [$id => $c + ['id' => $id, 'complaint_key' => 'RC-3-BANC' . $id, 'id_shop' => 3, 'supplier_name' => $E['suppliers'][$f]['name'] ?? '', 'status' => 'NEW', 'production_response' => null,
            'resolution_summary' => null, 'accepted_qty' => 0, 'compensation_method' => null, 'reported_at' => date('Y-m-d H:i:s'), 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'), 'attachments' => []]] + $E['complaints'];
        return $id;
    };
    if ($m === 'POST' && $chem === '/material-complaints/non-product') {
        // `contains_attachments` est exigé ; la commande liée doit être livrée, du magasin et du fournisseur (Swagger de test).
        $f = (int) ($b['id_supplier'] ?? 0); $o = isset($b['id_order']) ? ($E['orders'][(int) $b['id_order']] ?? null) : null;
        if ($f <= 0 || !array_key_exists('contains_attachments', (array) $b) || trim((string) ($b['complaint_reason_code'] ?? '')) === '') { return [400, ['status' => 'error', 'description' => 'MISSING_DATA']]; }
        if (isset($b['id_order']) && (!$o || $o['status'] !== 'DELIVERED' || (int) $o['id_supplier'] !== $f)) { return [400, ['status' => 'error', 'description' => 'ORDER_NOT_DELIVERED_FOR_SUPPLIER']]; }
        $id = $nouvelle(['id_supplier' => $f, 'complaint_type' => 'NON_PRODUCT', 'id_material' => null, 'material_name' => null, 'supplier_sku' => null, 'id_order' => $o['id'] ?? null, 'order_key' => $o['order_key'] ?? null,
            'qty' => null, 'id_unit' => null, 'unit_name' => null, 'reason_code' => (string) $b['complaint_reason_code'], 'reason_name' => (string) $b['complaint_reason_code'], 'description' => (string) ($b['description'] ?? ''),
            'requested_action' => null, 'finalized' => empty($b['contains_attachments']) ? 1 : 0]);
        bancAchEtat($E);
        return [201, ['status' => 'success', 'message' => 'Complaint created', 'inserted_id' => $id]];
    }
    if ($m === 'POST' && $chem === '/material-complaints') {
        // Les six champs exigés ; la commande donne le magasin et le fournisseur (TF Buddy ne contrôle pas le plafond : le panel, oui).
        foreach (['id_material', 'supplier_sku', 'product_quantity', 'id_order', 'id_unit', 'complaint_reason_code'] as $k) { if (!isset($b[$k]) || $b[$k] === '') { return [400, ['status' => 'error', 'description' => 'MISSING_DATA', 'errors' => [$k => 'required']]]; } }
        $o = $E['orders'][(int) $b['id_order']] ?? null;
        if (!$o) { return [404, ['status' => 'error', 'description' => 'ORDER_NOT_FOUND']]; }
        $mid = (int) $b['id_material'];
        $id = $nouvelle(['id_supplier' => (int) $o['id_supplier'], 'complaint_type' => 'PRODUCT', 'id_material' => $mid, 'material_name' => $mat[$mid]['name'] ?? '?', 'supplier_sku' => (string) $b['supplier_sku'],
            'id_order' => (int) $o['id'], 'order_key' => $o['order_key'], 'qty' => (float) $b['product_quantity'], 'id_unit' => (int) $b['id_unit'], 'unit_name' => $mat[$mid]['unit_name'] ?? '',
            'reason_code' => (string) $b['complaint_reason_code'], 'reason_name' => (string) $b['complaint_reason_code'], 'description' => (string) ($b['description'] ?? ''), 'requested_action' => 'REPLACEMENT', 'finalized' => 1]);
        bancAchEtat($E);
        return [201, ['status' => 'success', 'message' => 'Complaint created', 'inserted_id' => $id]];
    }
    if ($m === 'POST' && preg_match('#^/material-complaints/(\d+)/attachments$#', $chem, $x)) {
        // « Requires token shop and matching complaint » ; une hors produit déjà finalisée n'en prend plus.
        $c = $E['complaints'][$x[1]] ?? null;
        if (!$magasin) { return [403, ['status' => 'error', 'description' => 'SHOP_TOKEN_REQUIRED']]; }
        if (!$c) { return [404, ['status' => 'error', 'description' => 'COMPLAINT_NOT_FOUND']]; }
        if ($c['complaint_type'] === 'NON_PRODUCT' && !empty($c['finalized'])) { return [409, ['status' => 'error', 'description' => 'COMPLAINT_ALREADY_FINALIZED']]; }
        $n = (int) (is_array($b) ? ($b['fichiers'] ?? 0) : 0);
        $up = [];
        for ($i = 0; $i < $n; $i++) {
            $u = sprintf('%08x-0000-4000-8000-%012d', crc32($x[1] . '-' . $i . microtime()), $i);
            $up[] = ['id' => 100 + $i, 'name' => 'photo-' . ($i + 1) . '.jpg', 'uuid' => $u, 'object_key' => 'complaints/' . $x[1] . '/' . $u];
            $E['complaints'][$x[1]]['attachments'][] = ['uuid' => $u, 'original_name' => 'photo-' . ($i + 1) . '.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 120000];
        }
        bancAchEtat($E);
        return [201, ['inserted_id' => ['success' => $n > 0, 'uploaded' => $up, 'failed' => []]]];
    }
    if ($m === 'POST' && preg_match('#^/material-complaints/(\d+)/finalize-export$#', $chem, $x)) {
        if (!isset($E['complaints'][$x[1]])) { return [404, ['status' => 'error', 'description' => 'COMPLAINT_NOT_FOUND']]; }
        $E['complaints'][$x[1]]['finalized'] = 1; bancAchEtat($E);
        return [200, ['success' => true]];
    }
    return [404, ['description' => 'NOT_FOUND']];
}
