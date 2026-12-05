<?php
declare(strict_types=1);

/*
 * Le banc : le module Benchmark de TF Buddy simulé pour Vendre › Concurrence › « Gérer les concurrents » (04/12/2026,
 * reprise de l'audit E ; panel/src/concurrents_tfb.php). Les COMMERCES SONT FICTIFS. La forme est celle des modèles du
 * panel TF Buddy (`CompetitorModel`, `CompetitorObservationModel`, `CompetitorObservationItemModel`). Il garde ses
 * écritures (banc-concurrents.json) ; GET /banc/concurrents-raz le remet à zéro. Lire : tout jeton ; modifier, supprimer :
 * le compte du magasin. Le concurrent 90 est d'un autre magasin (shop_id 4) : il ne doit jamais sortir. Corriger un prix
 * reprend aussi ma catégorie, mon produit, l'unité et la taille (04/12/2026, audit fonctionnel, 7, Différent 4).
 * L'écart de la comparaison des prix est rendu dans le SENS RÉEL de TF Buddy (lu le 05/12/2026, décision 16 de l'audit
 * complet) : (le prix du concurrent − mon prix), en % de MON prix ; positif = le magasin est moins cher (bancCnqGap).
 * GET /banc/concurrents-raz?tarte=1 ajoute un relevé dans une autre unité (la part de « Tarte au riz » à 3,00 € face
 * à la tarte du magasin à 17,40 €) ; ?tarte=2, aussi la tarte entière d'un second concurrent (16,50 €).
 */

function bancCnqFichier(): string { return sys_get_temp_dir() . '/banc-concurrents.json'; }
/** L'écart comme TF Buddy le rend : [concurrent − mon prix, en % de mon prix] (positif = le magasin est moins cher). */
function bancCnqGap(float $mien, float $autre): array { return [round($autre - $mien, 2), $mien > 0 ? round(($autre - $mien) / $mien * 100, 1) : null]; }

function bancCnqDepart(int $tarte = 0): array
{
    $j = static fn (int $n) => date('Y-m-d', strtotime('-' . $n . ' days')) . ' 10:30:00';
    $C = [
        71 => ['id' => 71, 'shop_id' => 3, 'name' => 'Boulangerie du Centre (fictive)', 'type' => 'bakery', 'distance_km' => 0.4, 'city' => 'Gosselies', 'notes' => 'Ouvert le dimanche · CP 6041 [cp:6041]', 'is_active' => 1],
        72 => ['id' => 72, 'shop_id' => 3, 'name' => 'Supermarché Exemple', 'type' => 'market', 'distance_km' => 1.2, 'city' => 'Gosselies', 'notes' => null, 'is_active' => 1],
        73 => ['id' => 73, 'shop_id' => 3, 'name' => 'Pâtisserie Imaginaire', 'type' => 'Artisan', 'distance_km' => 2.5, 'city' => 'Jumet', 'notes' => 'Relevé du cockpit [cockpit:terrain:3]', 'is_active' => 1],
        74 => ['id' => 74, 'shop_id' => 3, 'name' => 'Chaîne Fictive Express', 'type' => 'other', 'distance_km' => 3.1, 'city' => 'Charleroi', 'notes' => null, 'is_active' => 0],
        90 => ['id' => 90, 'shop_id' => 4, 'name' => 'AUTRE MAGASIN — ne doit pas sortir', 'type' => 'bakery', 'distance_km' => 0.1, 'city' => 'Ailleurs', 'notes' => null, 'is_active' => 1],
    ];
    $O = [
        801 => ['id' => 801, 'shop_id' => 3, 'competitor_id' => 71, 'observed_at' => $j(3), 'source' => 'visit', 'notes' => 'Visite du samedi'],
        802 => ['id' => 802, 'shop_id' => 3, 'competitor_id' => 71, 'observed_at' => $j(40), 'source' => 'visit', 'notes' => null],
        803 => ['id' => 803, 'shop_id' => 3, 'competitor_id' => 72, 'observed_at' => $j(8), 'source' => 'visit', 'notes' => null],
        804 => ['id' => 804, 'shop_id' => 3, 'competitor_id' => 73, 'observed_at' => $j(120), 'source' => 'visit', 'notes' => '[cockpit:terrain:3]'],
        890 => ['id' => 890, 'shop_id' => 4, 'competitor_id' => 90, 'observed_at' => $j(2), 'source' => 'visit', 'notes' => null],
    ];
    $i = static fn (int $id, int $o, string $n, float $p, ?float $promo = null, string $u = 'piece', ?float $t = null) => ['id' => $id, 'observation_id' => $o, 'shop_id' => 3, 'name_raw' => $n,
        'my_category_id' => null, 'unit_type' => $u, 'unit_size' => $t, 'price' => $p, 'promo_price' => $promo, 'is_promo' => $promo !== null ? 1 : 0, 'quality_score' => null, 'notes' => null,
        'my_product_id' => null, 'my_product_name' => null];
    $I = [
        $i(9001, 801, 'Croissant au beurre', 1.25), $i(9002, 801, 'Pain gris 800 g', 32.0, null, 'g', 800.0), $i(9003, 801, 'Éclair au chocolat', 2.9, 2.5),
        $i(9004, 802, 'Croissant au beurre', 1.2), $i(9005, 803, 'Baguette', 1.15), $i(9006, 803, 'Pain au chocolat', 0.99, 0.79), $i(9007, 804, 'Tarte au riz (part)', 3.4),
        $i(9090, 890, 'Autre magasin', 9.99),
    ];
    $lies = [];
    if ($tarte >= 1) { $I[] = $i(9008, 801, 'Tarte au riz (la part)', 3.0); $lies[9008] = [506, 'Tarte au riz', null]; }
    if ($tarte >= 2) { $I[] = $i(9009, 803, 'Tarte au riz 6 personnes', 16.5); $lies[9009] = [506, 'Tarte au riz', null]; }
    // Les produits du magasin auxquels les prix sont rattachés (la comparaison de TF Buddy, lot 4) ; la qualité de quelques-uns.
    foreach ([9001 => [501, 'Croissant au beurre', 7], 9002 => [502, 'Pain gris 800 g', null], 9003 => [503, 'Éclair au chocolat', 8], 9004 => [501, 'Croissant au beurre', null],
        9005 => [504, 'Baguette', 5], 9006 => [505, 'Pain au chocolat', 6]] + $lies as $k => [$pid, $pn, $q]) {
        foreach ($I as &$x) { if ($x['id'] === $k) { $x['my_product_id'] = $pid; $x['my_product_name'] = $pn; $x['quality_score'] = $q; } }
        unset($x);
    }
    $Ii = []; foreach ($I as $x) { $Ii[$x['id']] = $x; }
    return ['c' => $C, 'o' => $O, 'i' => $Ii, 'ecrit' => []];
}
function bancCnqEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancCnqFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $x = is_file(bancCnqFichier()) ? json_decode((string) file_get_contents(bancCnqFichier()), true) : null;
    return is_array($x) && isset($x['c']) ? $x : bancCnqEtat(bancCnqDepart());
}

/** Le Benchmark simulé : [code, corps] ou null si la route n'est pas la sienne. */
function bancConcurrents(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    if (!str_starts_with($chem, '/shops/3/benchmarks/')) { return null; }
    $E = bancCnqEtat();
    $avecObs = static function (array $c) use ($E): array {
        $c['observations'] = array_values(array_filter($E['o'], static fn ($o) => (int) $o['competitor_id'] === (int) $c['id']));
        return $c;
    };
    if ($m === 'GET' && $chem === '/shops/3/benchmarks/competitors') {
        // Comme le vrai, qui filtre mal : le concurrent d'un autre magasin sort aussi (le cockpit doit l'écarter).
        $L = array_values($E['c']);
        if (str_contains((string) ($Q['include'] ?? ''), 'observations')) { $L = array_map($avecObs, $L); }
        return [200, ['data' => $L]];
    }
    if ($m === 'GET' && preg_match('#^/shops/3/benchmarks/observations/(\d+)$#', $chem, $x)) {
        $o = $E['o'][(int) $x[1]] ?? null;
        if ($o === null) { return [404, ['status' => 'error', 'description' => 'OBSERVATION_NOT_FOUND']]; }
        $o['items'] = array_values(array_filter($E['i'], static fn ($i) => (int) $i['observation_id'] === (int) $o['id']));
        return [200, ['data' => $o]];
    }
    // La comparaison des prix (04/12/2026, lot 4) : calculée ici comme TF Buddy, sur les relevés de la période (le dernier prix
    // de chaque concurrent par produit rattaché ; promo comprise) ; mes prix FICTIFS.
    if ($m === 'GET' && in_array($chem, ['/shops/3/benchmarks/analysis/my-products', '/shops/3/benchmarks/analysis/my-products/competitors'], true)) {
        $du = (string) ($Q['date_from'] ?? '0000-00-00'); $au = (string) ($Q['date_to'] ?? '9999-12-31');
        $mes = [501 => ['Croissant au beurre', 1.30], 502 => ['Pain gris 800 g', 3.10], 503 => ['Éclair au chocolat', 2.60], 504 => ['Baguette', 1.40], 505 => ['Pain au chocolat', 1.45], 506 => ['Tarte au riz', 17.40]];
        $der = [];
        foreach ($E['i'] as $i) {
            $o = $E['o'][(int) $i['observation_id']] ?? null; $pid = (int) ($i['my_product_id'] ?? 0);
            if ($o === null || (int) $o['shop_id'] !== 3 || !isset($mes[$pid])) { continue; }
            $d = substr((string) $o['observed_at'], 0, 10);
            if ($d < $du || $d > $au) { continue; }
            $cid = (int) $o['competitor_id']; $prix = !empty($i['is_promo']) && $i['promo_price'] !== null ? (float) $i['promo_price'] : (float) $i['price'];
            if (!isset($der[$pid][$cid]) || $der[$pid][$cid]['d'] < $d) { $der[$pid][$cid] = ['d' => $d, 'p' => $prix, 'promo' => !empty($i['is_promo']), 'n' => ($der[$pid][$cid]['n'] ?? 0) + 1]; }
            else { $der[$pid][$cid]['n']++; }
        }
        if (str_ends_with($chem, '/competitors')) {
            $B = [];
            foreach ($der as $pid => $C) { foreach ($C as $cid => $x) { [$ga, $gp] = bancCnqGap($mes[$pid][1], $x['p']);
                $B[] = ['my_product_id' => $pid, 'competitor_id' => $cid, 'competitor_name' => $E['c'][$cid]['name'] ?? '?', 'last_seen' => $x['d'],
                    'competitor_price_used' => $x['p'], 'my_price' => $mes[$pid][1], 'gap_amount' => $ga, 'gap_percent' => $gp]; } }
            return [200, ['success' => true, 'data' => ['breakdown' => $B]]];
        }
        $P = []; $tous = []; $dern = null;
        foreach ($der as $pid => $C) {
            $px = array_column($C, 'p'); $min = min($px); $tous += array_flip(array_keys($C)); $d = max(array_column($C, 'd')); $dern = max($dern ?? $d, $d);
            [$ga, $gp] = bancCnqGap($mes[$pid][1], $min);
            $P[] = ['my_product_id' => $pid, 'my_product_name' => $mes[$pid][0], 'my_price' => $mes[$pid][1], 'comparisons_count' => array_sum(array_column($C, 'n')), 'competitors_count' => count($C),
                'competitor_min_price' => $min, 'competitor_avg_price' => round(array_sum($px) / count($px), 2), 'competitor_max_price' => max($px), 'promo_hits' => count(array_filter(array_column($C, 'promo'))),
                'last_seen' => $d, 'gap_vs_min_amount' => $ga, 'gap_vs_min_percent' => $gp];
        }
        $gaps = array_column($P, 'gap_vs_min_percent');
        return [200, ['success' => true, 'data' => ['kpi' => ['tracked_products' => count($P), 'covered_competitors' => count($tous), 'comparisons_count' => array_sum(array_column($P, 'comparisons_count')),
            'last_observation_date' => $dern, 'freshness_days' => $dern ? (int) ((strtotime(date('Y-m-d')) - strtotime($dern)) / 86400) : null, 'avg_gap_percent' => $gaps ? round(array_sum($gaps) / count($gaps), 1) : null], 'products' => $P]]];
    }
    if (!$magasin) { return [403, ['status' => 'error', 'description' => 'FORBIDDEN']]; }
    // Un nouveau concurrent (05/12/2026, audit complet, part 5, B2 : « + Relevé terrain » avec le compte du magasin) : le
    // compte du magasin, comme le panel TF Buddy.
    if ($m === 'POST' && $chem === '/shops/3/benchmarks/competitors') {
        if (!is_array($b) || trim((string) ($b['name'] ?? '')) === '') { return [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR']]; }
        $id = max(array_keys($E['c'])) + 1;
        $E['c'][$id] = ['id' => $id, 'shop_id' => 3, 'name' => $b['name'], 'type' => $b['type'] ?? 'bakery', 'distance_km' => $b['distance_km'] ?? null, 'city' => $b['city'] ?? null,
            'notes' => $b['notes'] ?? null, 'is_active' => (int) ($b['is_active'] ?? 1)];
        $E['ecrit'][] = [$m, $chem, $b];
        bancCnqEtat($E);
        return [201, ['success' => true, 'inserted_id' => $id]];
    }
    // Un nouveau relevé et ses prix (04/12/2026, lot 4) : le compte du magasin.
    if ($m === 'POST' && preg_match('#^/shops/3/benchmarks/competitors/(\d+)/observations$#', $chem, $x)) {
        if (!isset($E['c'][(int) $x[1]]) || (int) $E['c'][(int) $x[1]]['shop_id'] !== 3) { return [404, ['status' => 'error', 'description' => 'COMPETITOR_NOT_FOUND']]; }
        $id = max(array_keys($E['o'])) + 1;
        $E['o'][$id] = ['id' => $id, 'shop_id' => 3, 'competitor_id' => (int) $x[1], 'observed_at' => substr((string) ($b['observed_at'] ?? date('Y-m-d')), 0, 10) . ' 00:00:00', 'source' => 'visit', 'notes' => $b['notes'] ?? null];
        $E['ecrit'][] = [$m, $chem, $b];
        bancCnqEtat($E);
        return [201, ['success' => true, 'inserted_id' => $id]];
    }
    if ($m === 'POST' && preg_match('#^/shops/3/benchmarks/competitors/(\d+)/observations/(\d+)/items$#', $chem, $x)) {
        if (!isset($E['o'][(int) $x[2]]) || (int) $E['o'][(int) $x[2]]['competitor_id'] !== (int) $x[1]) { return [404, ['status' => 'error', 'description' => 'OBSERVATION_NOT_FOUND']]; }
        if (!is_array($b) || trim((string) ($b['name_raw'] ?? '')) === '' || !is_numeric($b['price'] ?? null)) { return [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR']]; }
        $id = max(array_keys($E['i'])) + 1;
        $E['i'][$id] = ['id' => $id, 'observation_id' => (int) $x[2], 'shop_id' => 3, 'name_raw' => $b['name_raw'], 'my_category_id' => $b['my_category_id'] ?? null, 'unit_type' => $b['unit_type'] ?? null,
            'unit_size' => $b['unit_size'] ?? null, 'price' => (float) $b['price'], 'promo_price' => $b['promo_price'] ?? null, 'is_promo' => (int) ($b['is_promo'] ?? 0), 'quality_score' => $b['quality_score'] ?? null,
            'notes' => $b['notes'] ?? null, 'my_product_id' => $b['my_product_id'] ?? null, 'my_product_name' => null];
        $E['ecrit'][] = [$m, $chem, $b];
        bancCnqEtat($E);
        return [201, ['success' => true, 'inserted_id' => $id]];
    }
    if (preg_match('#^/shops/3/benchmarks/competitors/(\d+)$#', $chem, $x) && in_array($m, ['PATCH', 'DELETE'], true)) {
        $id = (int) $x[1];
        if (!isset($E['c'][$id])) { return [404, ['status' => 'error', 'description' => 'COMPETITOR_NOT_FOUND']]; }
        if ($m === 'DELETE') {
            unset($E['c'][$id]);
            foreach ($E['o'] as $k => $o) { if ((int) $o['competitor_id'] === $id) { unset($E['o'][$k]); } }
        } else {
            $b = is_array($b) ? $b : [];
            if (array_key_exists('type', $b) && $b['type'] !== null && !in_array($b['type'], ['bakery', 'confectionery', 'market', 'other'], true)) { return [422, ['status' => 'error', 'description' => 'INVALID_TYPE']]; }
            foreach (['name', 'type', 'city', 'distance_km', 'is_active', 'notes'] as $k) { if (array_key_exists($k, $b)) { $E['c'][$id][$k] = $b[$k]; } }
        }
        $E['ecrit'][] = [$m, $chem, $b];
        bancCnqEtat($E);
        return [200, ['success' => true, 'data' => $E['c'][$id] ?? null]];
    }
    if ($m === 'DELETE' && preg_match('#^/shops/3/benchmarks/observations/(\d+)$#', $chem, $x)) {
        $id = (int) $x[1];
        if (!isset($E['o'][$id])) { return [404, ['status' => 'error', 'description' => 'OBSERVATION_NOT_FOUND']]; }
        unset($E['o'][$id]);
        foreach ($E['i'] as $k => $i) { if ((int) $i['observation_id'] === $id) { unset($E['i'][$k]); } }
        $E['ecrit'][] = [$m, $chem, null];
        bancCnqEtat($E);
        return [200, ['success' => true]];
    }
    if (preg_match('#^/shops/3/benchmarks/observations/(\d+)/items/(\d+)$#', $chem, $x) && in_array($m, ['PATCH', 'DELETE'], true)) {
        $id = (int) $x[2];
        if (!isset($E['i'][$id]) || (int) $E['i'][$id]['observation_id'] !== (int) $x[1]) { return [404, ['status' => 'error', 'description' => 'ITEM_NOT_FOUND']]; }
        if ($m === 'DELETE') { unset($E['i'][$id]); }
        else {
            // Aussi ma catégorie, mon produit, l'unité et la taille (04/12/2026, audit fonctionnel, 7) ; le nom du produit
            // relu dans les produits du banc, comme TF Buddy le rend (`my_product_name`).
            foreach (['name_raw', 'price', 'is_promo', 'promo_price', 'quality_score', 'notes', 'my_category_id', 'unit_type', 'unit_size', 'my_product_id'] as $k) { if (is_array($b) && array_key_exists($k, $b)) { $E['i'][$id][$k] = $b[$k]; } }
            if (is_array($b) && array_key_exists('my_product_id', $b)) {
                $nom = null;
                if ($b['my_product_id'] !== null && function_exists('bancProduits')) { foreach ((array) (bancProduits('GET', '/shops/3/products/available', [], null, true)[1] ?? []) as $p) { if ((int) ($p['id'] ?? 0) === (int) $b['my_product_id']) { $nom = $p['name'] ?? null; } } }
                $E['i'][$id]['my_product_name'] = $nom;
            }
        }
        $E['ecrit'][] = [$m, $chem, $b];
        bancCnqEtat($E);
        return [200, ['success' => true]];
    }
    // Lot 4 (04/12/2026) : l'analyse « mes produits face aux concurrents », FICTIVE, à la forme de TF Buddy
    // (data.breakdown[] : un relevé par produit et concurrent), pour la colonne Concurrents de Vendre › Produits › Tarifs.
    if ($m === 'GET' && $chem === '/shops/3/benchmarks/analysis/my-products/competitors') {
        $vu = date('Y-m-d', strtotime('-12 days')) . ' 10:20:00';
        $L = [[1610006, 71, 1.25, 1.70], [1610006, 72, 0.89, 1.70], [1610006, 73, 1.90, 1.70], [1300003, 72, 1.15, 2.50], [1300003, 71, 2.30, 2.50],
            [1610001, 71, 2.40, 2.60], [1410004, 73, 26.50, 24.90]];
        $noms = [71 => 'Boulangerie du Centre', 72 => 'Supermarché Exemple', 73 => 'Pâtisserie Imaginaire'];
        return [200, ['success' => true, 'data' => ['breakdown' => array_map(static fn ($x) => ['my_product_id' => $x[0], 'competitor_id' => $x[1], 'competitor_name' => $noms[$x[1]],
            'last_seen' => $vu, 'competitor_price_used' => $x[2], 'my_price' => $x[3], 'gap_amount' => bancCnqGap($x[3], $x[2])[0], 'gap_percent' => bancCnqGap($x[3], $x[2])[1]], $L)]]];
    }
    return [404, ['status' => 'error', 'description' => 'NOT_FOUND']];
}
