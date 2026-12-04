<?php
declare(strict_types=1);

/*
 * Le banc : le module Benchmark de TF Buddy simulé pour Vendre › Concurrence › « Gérer les concurrents » (04/12/2026,
 * reprise de l'audit E ; panel/src/concurrents_tfb.php). Les COMMERCES SONT FICTIFS. La forme est celle des modèles du
 * panel TF Buddy (`CompetitorModel`, `CompetitorObservationModel`, `CompetitorObservationItemModel`). Il garde ses
 * écritures (banc-concurrents.json) ; GET /banc/concurrents-raz le remet à zéro. Lire : tout jeton ; modifier, supprimer :
 * le compte du magasin. Le concurrent 90 est d'un autre magasin (shop_id 4) : il ne doit jamais sortir.
 */

function bancCnqFichier(): string { return sys_get_temp_dir() . '/banc-concurrents.json'; }
function bancCnqDepart(): array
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
        804 => ['id' => 804, 'shop_id' => 3, 'competitor_id' => 73, 'observed_at' => $j(15), 'source' => 'visit', 'notes' => '[cockpit:terrain:3]'],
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
    if (!$magasin) { return [403, ['status' => 'error', 'description' => 'FORBIDDEN']]; }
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
        else { foreach (['name_raw', 'price', 'is_promo', 'promo_price'] as $k) { if (is_array($b) && array_key_exists($k, $b)) { $E['i'][$id][$k] = $b[$k]; } } }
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
            'last_seen' => $vu, 'competitor_price_used' => $x[2], 'my_price' => $x[3], 'gap_amount' => round($x[3] - $x[2], 2), 'gap_percent' => round(($x[3] - $x[2]) / $x[2] * 100, 1)], $L)]]];
    }
    return [404, ['status' => 'error', 'description' => 'NOT_FOUND']];
}
