<?php
declare(strict_types=1);
/* Vendre › Offres au banc (04/12/2026, reprise de l'audit B) : l'API « Client offers » de TF Buddy simulée derrière le compte
 * admin (ErpApi : GET /shops/3/offers?include=products,client, GET|PATCH|DELETE /offers/{id}, POST /offers), avec ses
 * écritures (banc-offres.json, sys_get_temp_dir ; GET /banc/offres-raz remet à zéro), et les trois lectures de la page
 * (produits du magasin, équipe, clients) en réponses toutes faites. La forme d'une offre est celle d'OfferRecord : une ligne
 * porte `discount_value`, `id_discount_type` (1 = %, 2 = € par pièce), `discount_amount` (la remise de la ligne, en €) et
 * `final_total_price` ; `event_day` porte le jour et l'heure (« 2026-12-12T11:30 ») ou le jour seul. Données FICTIVES. */

function bancOffFichier(): string { return sys_get_temp_dir() . '/banc-offres.json'; }
/** Le journal des écritures, à la suite (décision 19 : avant, seule la dernière restait). */
function bancOffNote(string $m, ?array $b): void
{
    $f = sys_get_temp_dir() . '/banc-offres-ecrit.json';
    $J = json_decode((string) @file_get_contents($f), true);
    $J = is_array($J) && array_is_list($J) && (!$J || is_array($J[0])) ? $J : [];
    $J[] = [$m, $b];
    file_put_contents($f, json_encode($J, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}
/** Une offre telle que TF Buddy la rend : son client relu depuis id_client (décision 19). */
function bancOffAvecClient(array $o): array
{
    $id = (int) ($o['id_client'] ?? 0);
    if ($id <= 0) { $o['client'] = null; return $o; }
    $c = function_exists('bancCliUn') ? bancCliUn(bancCliEtat(), bancDonnees(), $id) : null;
    if ($c === null && (int) ($o['client']['id'] ?? 0) === $id) { return $o; }   // un client que seul le banc des offres connaît (801)
    $o['client'] = $c === null ? null : array_intersect_key($c, array_flip(['id', 'is_b2b', 'company_name', 'name', 'surname', 'tax_number', 'street', 'street_number', 'zip', 'city', 'email', 'phone']));
    return $o;
}
function bancOffDepart(): array
{
    $cli = ['id' => 801, 'is_b2b' => 1, 'company_name' => 'Centre de formation Horizon', 'name' => 'Anne', 'surname' => 'Lambert', 'tax_number' => 'BE0789114256',
        'street' => 'rue de la Station', 'street_number' => '14', 'zip' => '6040', 'city' => 'Jumet', 'email' => 'accueil@exemple.be', 'phone' => '+32 71 00 00 02'];
    // Comme le panel TF Buddy : la remise d'une pièce au centime, × la quantité (audit fonctionnel du 04/12/2026).
    $l = static function (int $id, string $nom, float $q, float $pu, ?int $t = null, ?float $v = null): array {
        $piece = $t === 1 ? round($pu * $v / 100, 2) : ($t === 2 ? round($v, 2) : 0.0);
        return ['id_product' => $id, 'product_name' => $nom, 'quantity' => $q, 'unit_price' => $pu, 'tax_val_perc' => 6,
            'id_discount_type' => $t, 'discount_value' => $v, 'discount_amount' => round($piece * $q, 2), 'final_total_price' => round(($pu - $piece) * $q, 2)];
    };
    return ['n' => 413, 'offres' => [
        412 => ['id' => 412, 'id_shop' => 3, 'name' => 'Séminaire Horizon 12/12', 'description' => '30 personnes, lunch', 'id_client' => 801, 'client' => $cli, 'in_store_pickup' => 0,
            'delivery_street' => 'rue de la Station 14', 'delivery_zip' => '6040', 'delivery_city' => 'Jumet', 'delivery_cost' => 15, 'conditions' => 'acompte de 30 %',
            'event_day' => '2026-12-12T11:30', 'create_timestamp' => '2026-12-01 10:12:00', 'status' => 0, 'active' => 1,
            'products' => [$l(2300007, 'Boulette Liégoise', 15, 5.20, 1, 10), $l(2300016, 'Club', 15, 5.20, 2, 0.5), $l(2130001, 'Salade Campagnarde', 6, 10.90)]],
        411 => ['id' => 411, 'id_shop' => 3, 'name' => 'Anniversaire 21/11', 'description' => '', 'id_client' => 1003, 'client' => ['id' => 1003, 'is_b2b' => 0, 'name' => 'Laura', 'surname' => 'Martin', 'city' => 'Gosselies'],
            'in_store_pickup' => 1, 'conditions' => '', 'event_day' => '2026-12-20', 'create_timestamp' => '2026-11-18 16:40:00', 'status' => 0, 'active' => 1,
            'products' => [$l(1410015, 'Quiche aux champignons', 2, 24.90), $l(1610006, 'Croissant', 20, 1.70)]],
    ]];
}
function bancOffEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancOffFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $x = is_file(bancOffFichier()) ? json_decode((string) file_get_contents(bancOffFichier()), true) : null;
    return is_array($x) ? $x : bancOffDepart();
}
/** Le compte admin (ErpApi) sur l'API des offres : [code, corps] ou null (une autre route). */
function bancOffErp(string $m, string $p, ?array $b): ?array
{
    $chem = parse_url($p, PHP_URL_PATH);
    $E = bancOffEtat();
    if ($m === 'GET' && $chem === '/shops/3/offers') { return [200, ['data' => array_map('bancOffAvecClient', array_values($E['offres']))]]; }
    if ($m === 'POST' && $chem === '/offers') {
        $id = (int) $E['n']; $E['n']++;
        $E['offres'][(string) $id] = ['id' => $id, 'create_timestamp' => date('Y-m-d H:i:s')] + ($b ?? []);
        bancOffNote('POST', $b);
        bancOffEtat($E); return [201, ['id' => $id]];
    }
    // La conversion en commande (05/12/2026, audit complet, part 6, A7) : l'offre passe à « convertie » (status 1).
    if ($m === 'POST' && preg_match('#^/offers/(\d+)/convert-to-order$#', (string) $chem, $mm)) {
        if (!isset($E['offres'][$mm[1]])) { return [404, ['description' => 'OFFER_NOT_FOUND']]; }
        bancOffNote($m . ' ' . $chem, $b);
        $E['offres'][$mm[1]]['status'] = 1; bancOffEtat($E); return [201, ['id_order' => 9000 + (int) $mm[1]]];
    }
    if (preg_match('#^/offers/(\d+)$#', (string) $chem, $mm)) {
        $o = $E['offres'][$mm[1]] ?? null;
        if (!$o) { return [404, ['description' => 'OFFER_NOT_FOUND']]; }
        if ($m === 'GET') { return [200, bancOffAvecClient($o)]; }
        bancOffNote($m, $b);
        if ($m === 'DELETE') { unset($E['offres'][$mm[1]]); } else { $E['offres'][$mm[1]] = array_merge($o, $b ?? []); }
        bancOffEtat($E); return [200, ['success' => true]];
    }
    return null;
}
/** Les lectures de la page Offres qui ne sont pas l'API des offres (produits, équipe, clients). */
function bancOffPage(string $m, string $path): ?array
{
    if ($path === '/exploitation/promos-magasin/produits') {
        $P = json_decode((string) file_get_contents(__DIR__ . '/produits-gosselies.json'), true)['produits'] ?? [];
        return ['shop' => '3', 'produits' => array_map(static fn ($p) => ['id' => (int) $p['id'], 'nom' => (string) $p['name'], 'prixTtc' => (float) $p['portion_price_gross'],
            'tva' => (float) ($p['tax_val_perc'] ?? 6), 'cout' => isset($p['recipe_cost_gross']) ? round((float) $p['recipe_cost_gross'], 2) : null, 'source' => 'magasin'], $P)];
    }
    if ($path === '/exploitation/offres-client/employes') { return ['shop' => '3', 'employes' => [['id' => 57, 'nom' => 'Sandra M.'], ['id' => 58, 'nom' => 'Julie D.']]]; }
    if ($path === '/exploitation/promos-magasin/clients') { return ['clients' => [['id' => 801, 'nom' => 'Centre de formation Horizon', 'b2b' => true, 'ville' => 'Jumet', 'tva' => 'BE0789114256']]]; }
    if ($path === '/exploitation/offres-client') { return $m === 'POST' ? wr_offres_client() : ep_offres_client(); }
    return null;
}
