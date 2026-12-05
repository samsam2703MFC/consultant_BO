<?php
declare(strict_types=1);
/* Les clients et les bureaux de TF Buddy, simulés avec leurs écritures (04/12/2026, reprise de l'audit B : particuliers,
 * entreprises B2B, bureaux). Les formes sont celles que lit le panel TF Buddy (dépôt ThaiZu/tfb-panel) :
 *   - `/panel/shops/3/b2b/clients/{id}/orders` → {orders_12m, ca_12m, avg_ticket, last_order_at, recurrence, recent: [{id,
 *     date, amount, id_order_status, id_transaction, ticket_key}]} (views/b2b/clients/details.twig:9, index.twig:1512) ;
 *   - `/panel/shops/3/b2b/dashboard` : `kpi.b2b_invoices.inv_sum`, `b2b_share_pct.total_sales` ;
 *   - `/panel/shops/3/offices/{id}` → {office, company, catalog: {product_ids}, offers: [{id, name, billing_mode, status,
 *     valid_from, valid_to, conditions, items: [{id_product, id_product_portion, discount_amount}]}], sites, departments,
 *     contacts, staff, vouchers, company_loyalty} (public/assets/js/offices.js, tests/contract/panel-offices-ui.cjs) ;
 *     `assortment_mode` vaut `full` ou `custom` ; `/options` porte les produits {id, id_product, id_product_portion, name,
 *     category_name, base_price} ; `/assortment` → {office, categories: [{name, products: [{id, name, selected}]}]}.
 * Le confort (lot 4, 04/12/2026) : `/panel/shops/3/b2b/dictionaries` et `…/b2b/clients/{id}/attributes` (le classement,
 * ClientAttributesController), `…/b2b/clients/vies-fetch`, `/admin/global-params/b2b_min_transaction_value` ({data: {key,
 * value}}), `/client-orders/{id}?include=products` des commandes d'une entreprise (bancCliCommande, appelé avant la
 * préparation), la note du profil (`profile.notes`), les seuils de récurrence, la fidélité de la société d'un bureau.
 * Données FICTIVES. Les écritures sont gardées dans banc-clients.json (sys_get_temp_dir) ; GET /banc/clients-raz remet à zéro.
 * Le corps de chaque écriture est noté dans banc-clients-ecrit.json (pour les tests de capture). */

function bancCliFichier(): string { return sys_get_temp_dir() . '/banc-clients.json'; }
function bancCliDepart(): array
{
    $P = json_decode((string) file_get_contents(__DIR__ . '/produits-gosselies.json'), true)['produits'] ?? [];
    $prod = [];
    foreach (array_slice($P, 0, 24) as $p) {
        $prod[] = ['id' => (int) $p['id'], 'id_product' => (int) $p['id'], 'id_product_portion' => null, 'name' => (string) $p['name'], 'category_name' => (string) $p['category_name'],
            'base_price' => number_format((float) ($p['portion_price_gross'] ?? 0) ?: 4.5, 2, '.', '')];
    }
    $ids = array_column($prod, 'id');
    $bureau = static fn (int $id, string $mode, array $cat, array $offres, array $sites, array $deps, array $contacts, array $staff, array $bons) => compact('id', 'mode', 'cat', 'offres', 'sites', 'deps', 'contacts', 'staff', 'bons');
    return [
        'clients' => [],      // id => champs écrits (PATCH /clients/{id})
        'attributs' => ['800' => ['id_b2b_client_type' => 2, 'id_b2b_client_sector' => 3, 'interest_ids' => [1, 4], 'department_ids' => [2]]],   // le classement (lot 4)
        'supprimes' => [],    // ids
        'produits' => $prod,
        'bureaux' => [
            40 => $bureau(40, 'custom', array_slice($ids, 0, 9), [
                ['id' => 1, 'name' => 'Lunch du vendredi', 'billing_mode' => 'company', 'status' => 'active', 'valid_from' => '2026-11-01', 'valid_to' => '2026-12-31', 'conditions' => '',
                    'items' => [['id_product' => $ids[0], 'id_product_portion' => null, 'discount_amount' => '0.70'], ['id_product' => $ids[2], 'id_product_portion' => null, 'discount_amount' => '0.50']]],
                ['id' => 2, 'name' => 'Petit-déjeuner d’équipe', 'billing_mode' => 'person', 'status' => 'draft', 'valid_from' => null, 'valid_to' => null, 'conditions' => '', 'items' => []]],
                [['id' => 5, 'name' => 'Lunchroom', 'address' => 'bd Tirou 45', 'postal_code' => '6000', 'city' => 'Charleroi', 'country' => 'BE', 'building' => '', 'floor' => '2', 'access_minutes' => 5, 'route_id' => 1, 'notes' => 'badge à l’accueil', 'is_default' => 1, 'active' => 1, 'delivery_site_id' => 5]],
                [['id' => 11, 'name' => 'Direction', 'headcount' => 6, 'active' => 1], ['id' => 12, 'name' => 'Sinistres', 'headcount' => 24, 'active' => 1], ['id' => 13, 'name' => 'Comptabilité', 'headcount' => 8, 'active' => 1]],
                [['id' => 21, 'name' => 'Office manager', 'email' => 'accueil@exemple.be', 'phone' => '+32 71 00 00 01', 'function' => 'Accueil', 'role' => 'contact', 'active' => 1]],
                [['id' => 31, 'name' => 'Marie Dupont', 'email' => 'marie.dupont@exemple.be']],
                [['id' => 3, 'code' => 'BIENVENUE5', 'status' => 'active', 'usage_count' => 4, 'usage_limit' => 50, 'valid_from' => '2026-11-01', 'valid_to' => '2027-01-31']]),
        ],
        'lots' => [],          // lots de cartes imprimés (print-batches)
        'crees' => [],         // id => client créé (POST /shops/3/clients, POST /panel/shops/3/b2b/clients) ; décision 19 de l'audit complet
        'profils' => [],       // id => profil écrit (PATCH /shops/3/clients/{id}, POST /panel/shops/3/b2b/clients/{id}/profile)
        'n' => 3000,           // le prochain numéro de client créé
    ];
}
function bancCliEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancCliFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $x = is_file(bancCliFichier()) ? json_decode((string) file_get_contents(bancCliFichier()), true) : null;
    // Un état écrit avant la décision 19 n'a pas ces trois clés : elles prennent leur valeur de départ.
    return is_array($x) ? $x + ['crees' => [], 'profils' => [], 'n' => 3000] : bancCliDepart();
}
function bancCliNote(string $m, string $chem, ?array $b): void
{
    $f = sys_get_temp_dir() . '/banc-clients-ecrit.json';
    $J = json_decode((string) @file_get_contents($f), true) ?: [];
    $J[] = [$m, $chem, $b];
    file_put_contents($f, json_encode($J, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}
/** Un client connu du banc (départ ou créé), avec ses écritures ; null s'il n'existe pas ou a été supprimé (décision 19). */
function bancCliUn(array $E, array $D, int $id): ?array
{
    if (in_array($id, $E['supprimes'], true)) { return null; }
    $c = $D['b2b'][$id] ?? $D['b2c'][$id] ?? ($E['crees'][(string) $id] ?? null);
    return $c === null ? null : array_merge($c, $E['clients'][(string) $id] ?? []);
}
/** Le profil d'un client (départ, puis écrit). */
function bancCliProfil(array $E, array $D, int $id): ?array
{
    $p = $D['profil'][$id] ?? null;
    $x = $E['profils'][(string) $id] ?? null;
    return $x === null ? $p : array_merge($p ?? ['status' => 'active', 'joined_at' => date('Y-m-d')], $x);
}
/** Tous les clients d'un type (b2b, b2c), écritures comprises. */
function bancCliListe(array $E, array $D, string $t): array
{
    $L = [];
    foreach (array_merge(array_keys($D['b2b']), array_keys($D['b2c']), array_map('intval', array_keys($E['crees']))) as $id) {
        $c = bancCliUn($E, $D, (int) $id);
        if ($c !== null && !empty($c['is_b2b']) === ($t === 'b2b')) { $L[] = $c; }
    }
    return $L;
}
/** Un client existant par sa TVA (b2b) ou son téléphone (b2c), comme POST /shops/{s}/clients le cherche. */
function bancCliCherche(array $E, array $D, array $b): ?array
{
    $tva = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($b['vat_number'] ?? '')));
    $tel = preg_replace('/\D/', '', (string) ($b['phone'] ?? ''));
    foreach (bancCliListe($E, $D, $tva !== '' ? 'b2b' : 'b2c') as $c) {
        if ($tva !== '' && strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($c['tax_number'] ?? ''))) === $tva) { return $c; }
        if ($tva === '' && $tel !== '' && substr(preg_replace('/\D/', '', (string) ($c['phone'] ?? '')), -9) === substr($tel, -9)) { return $c; }
    }
    return null;
}
/** Un client créé au banc : gardé, relu ensuite par la liste et la fiche. */
function bancCliCree(array &$E, array $b, bool $b2b): array
{
    $id = (int) $E['n']; $E['n']++;
    $c = ['id' => $id, 'id_main_shop' => 3, 'is_b2b' => $b2b ? 1 : 0, 'can_deferral' => 0, 'personal_discount_percent' => 0, 'create_timestamp' => date('Y-m-d H:i:s'), 'last_login_at' => null]
        + array_intersect_key($b, array_flip(['name', 'surname', 'company_name', 'street', 'street_number', 'zip', 'city', 'phone', 'email', 'comment']));
    if ($b2b) { $c['tax_number'] = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($b['vat_number'] ?? ''))); $c += ['company_name' => 'Société ' . $c['tax_number']]; }
    $E['crees'][(string) $id] = $c;
    return $c;
}
/** Un bureau de l'état (créé à la demande à partir de la liste : chaque bureau a un détail). */
function bancCliBureau(array &$E, int $id, array $o): array
{
    if (!isset($E['bureaux'][$id])) {
        $ids = array_column($E['produits'], 'id');
        $E['bureaux'][$id] = ['id' => $id, 'mode' => $o['assortment_mode'] ?? 'full', 'cat' => ($o['assortment_mode'] ?? 'full') === 'custom' ? array_slice($ids, 3, 6) : [], 'offres' => [],
            'sites' => (int) ($o['site_count'] ?? 0) > 0 ? [['id' => 100 + $id, 'name' => 'Accueil', 'address' => (string) ($o['primary_address'] ?? ''), 'postal_code' => '6041', 'city' => (string) ($o['primary_city'] ?? ''), 'country' => 'BE', 'building' => '', 'floor' => '', 'access_minutes' => 5, 'route_id' => 1, 'notes' => '', 'is_default' => 1, 'active' => 1, 'delivery_site_id' => null]] : [],
            'deps' => [], 'contacts' => [['id' => 200 + $id, 'name' => (string) ($o['contact_person'] ?? 'Contact'), 'email' => 'contact' . $id . '@exemple.be', 'phone' => '', 'function' => '', 'role' => 'contact', 'active' => 1]], 'staff' => [], 'bons' => []];
    }
    return $E['bureaux'][$id];
}
/** Un PDF minuscule et valide, pour les documents des bureaux. */
function bancCliPdf(string $t): string
{
    $s = "BT /F1 18 Tf 40 760 Td (" . preg_replace('/[()\\\\]/', '', $t) . ") Tj ET";
    return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj 4 0 obj<</Length " . strlen($s) . ">>stream\n$s\nendstream endobj 5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
}
/** Les documents des bureaux (affiche, cartes, brochure, réimpression) : le serveur les demande en HTTP (ep_clients_bureaux_pdf). */
function bancCliDocument(string $chemin): bool
{
    if (!preg_match('#^/tfb-sim/panel/shops/3/offices/(\d+)/(poster|cards|brochure|print-batches/(\d+)/pdf)$#', $chemin, $mm)) { return false; }
    $b = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
    if (!str_starts_with($mm[2], 'print-batches')) { bancCliNote('POST', '/offices/' . $mm[1] . '/' . $mm[2], $b); }
    if ($mm[2] === 'cards') {
        $ok = in_array($b['mode'] ?? '', ['personalized', 'blank'], true) && (int) ($b['product_id'] ?? 0) > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($b['valid_to'] ?? ''))
            && is_array($b['cards'] ?? null) && $b['cards'] && !array_filter($b['cards'], static fn ($c) => !preg_match('/^[A-Z0-9]{6}$/', (string) ($c['code'] ?? '')));
        if (!$ok) { http_response_code(422); header('Content-Type: application/json'); echo '{"success":false,"reason":"PRINT_INVALID"}'; return true; }
        $E = bancCliEtat();
        $E['lots'][] = ['id' => 9000 + count($E['lots']) + 1, 'office' => (int) $mm[1], 'mode' => $b['mode'], 'product_id' => (int) $b['product_id'], 'card_count' => count($b['cards']), 'valid_to' => $b['valid_to'], 'created_at' => date('Y-m-d H:i:s')];
        bancCliEtat($E);
    }
    header('Content-Type: application/pdf');
    echo bancCliPdf('Bureau ' . $mm[1] . ' - ' . $mm[2]);
    return true;
}

function bancClients(string $m, string $chem, array $Q, ?array $b, array $D): ?array
{
    $E = bancCliEtat(); $b = $b ?? [];
    $fusion = static function (array $c) use ($E): array { return array_merge($c, $E['clients'][(string) $c['id']] ?? $E['clients'][$c['id']] ?? []); };
    // Les clients : la liste, la fiche, les écritures.
    // Décision 19 (audit complet du 05/12/2026, part 6, A8) : les créations et le profil se relisent.
    if ($m === 'POST' && $chem === '/shops/3/clients') {
        bancCliNote($m, $chem, $b);
        $b2b = trim((string) ($b['vat_number'] ?? '')) !== '';
        if (!$b2b && (trim((string) ($b['surname'] ?? '')) === '' || trim((string) ($b['phone'] ?? '')) === '')) { return [422, ['success' => false, 'description' => 'SURNAME_AND_PHONE_REQUIRED']]; }
        $x = bancCliCherche($E, $D, $b);
        if ($x !== null) { return [200, ['success' => true, 'type' => $b2b ? 'b2b' : 'b2c', 'client_created' => false, 'shop_assignment_created' => false, 'data' => $x]]; }
        $c = bancCliCree($E, $b, $b2b); bancCliEtat($E);
        return [201, ['success' => true, 'type' => $b2b ? 'b2b' : 'b2c', 'client_created' => true, 'shop_assignment_created' => true, 'data' => $c]];
    }
    if ($m === 'POST' && $chem === '/shops/3/clients/vat-lookup') {
        $x = bancCliCherche($E, $D, $b);
        if ($x !== null) { return [200, ['found' => true, 'source' => 'database', 'client_exists' => true, 'assigned_to_shop' => true, 'data' => $x]]; }
        return null;   // VIES : la réponse toute faite de banc.php
    }
    if (preg_match('#^/shops/3/clients/(\d+)$#', $chem, $mm) && $m === 'PATCH') {
        bancCliNote($m, $chem, $b);
        if (bancCliUn($E, $D, (int) $mm[1]) === null) { return [404, ['description' => 'CLIENT_NOT_FOUND']]; }
        $E['profils'][$mm[1]] = array_merge($E['profils'][$mm[1]] ?? [], array_intersect_key($b, array_flip(['client_type', 'service_mode', 'credit_enabled', 'credit_limit', 'score', 'id_b2b_client_type', 'id_b2b_client_sector', 'status'])));
        bancCliEtat($E);
        return [200, ['success' => true]];
    }
    // Les routes B2B du panel, au compte du magasin seul (TFB-Panel, B2BClientRepository::vatLookup, createFromVat, upsertProfile).
    if ($m === 'POST' && preg_match('#^/panel/shops/3/b2b/clients(/vat-lookup|/(\d+)/profile)?$#', $chem, $mm)) {
        if (PanelApi::$jetonImpose === null || !str_ends_with(PanelApi::$jetonImpose, '.banc-magasin')) { return [404, ['status' => 'error', 'description' => 'ORDER_NOT_FOUND', 'errors' => []]]; }
        $sous = $mm[1] ?? '';
        if ($sous === '/vat-lookup') {
            $x = bancCliCherche($E, $D, $b);
            return [200, ['success' => true, 'data' => $x !== null ? $x + ['already_added' => true] : ['tax_number' => $b['vat_number'] ?? '', 'company_name' => 'Traiteur Exemple SRL', 'street' => 'rue de Namur', 'street_number' => '8', 'zip' => '6041', 'city' => 'Gosselies', 'already_added' => false]]];
        }
        bancCliNote($m, $chem, $b);
        if ($sous === '') {
            $x = bancCliCherche($E, $D, $b);
            if ($x !== null) { return [200, ['success' => true, 'data' => $x + ['already_added' => true]]]; }
            $c = bancCliCree($E, ['vat_number' => $b['vat_number'] ?? '', 'company_name' => 'Traiteur Exemple SRL', 'street' => 'rue de Namur', 'street_number' => '8', 'zip' => '6041', 'city' => 'Gosselies'], true); bancCliEtat($E);
            return [201, ['success' => true, 'data' => $c]];
        }
        $E['profils'][$mm[2]] = array_merge($E['profils'][$mm[2]] ?? [], array_intersect_key($b, array_flip(['client_type', 'service_mode', 'credit_enabled', 'credit_limit', 'score', 'status']))); bancCliEtat($E);
        return [200, ['success' => true]];
    }
    if ($m === 'GET' && $chem === '/shops/3/clients') {
        return [200, bancCliListe($E, $D, ($Q['type'] ?? '') === 'b2b' ? 'b2b' : 'b2c')];
    }
    if (preg_match('#^/shops/3/clients/(\d+)$#', $chem, $mm) && $m === 'GET') {
        $c = bancCliUn($E, $D, (int) $mm[1]);
        if ($c === null) { return [404, ['description' => 'CLIENT_NOT_FOUND']]; }
        return [200, ['client' => $c, 'profile' => bancCliProfil($E, $D, (int) $mm[1])]];
    }
    if (preg_match('#^/clients/(\d+)$#', $chem, $mm) && in_array($m, ['PATCH', 'DELETE'], true)) {
        bancCliNote($m, $chem, $b);
        $id = (int) $mm[1];
        if ($m === 'DELETE') { $E['supprimes'][] = $id; bancCliEtat($E); return [200, ['success' => true]]; }
        $E['clients'][(string) $id] = array_merge($E['clients'][(string) $id] ?? [], $b);
        bancCliEtat($E);
        return [200, ['success' => true]];
    }
    // Les données de base d'une entreprise, par la route du panel (B2BClientRepository::updateBasicData) : différé et
    // remise personnelle (audit fonctionnel du 04/12/2026, Clients, point 5).
    if (preg_match('#^/panel/shops/3/b2b/clients/(\d+)$#', $chem, $mm) && $m === 'PATCH') {
        bancCliNote($m, $chem, $b);
        $E['clients'][$mm[1]] = array_merge($E['clients'][$mm[1]] ?? [], $b);
        bancCliEtat($E);
        return [200, ['success' => true]];
    }
    if ($chem === '/panel/shops/3/b2b/clients' && $m === 'GET') {
        $L = [];
        $riche = $D['riche'];
        foreach ($E['crees'] as $c) { if (!empty($c['is_b2b'])) { $riche[] = $c + ['orders_12m' => 0, 'ca_12m' => 0, 'avg_ticket' => null, 'last_order_at' => null, 'profile' => null, 'recurrence' => null, 'credit' => ['enabled' => false]]; } }
        foreach ($riche as $c) {
            if (in_array($c['id'], $E['supprimes'], true)) { continue; }
            $x = $E['clients'][(string) $c['id']] ?? [];
            $c = array_merge($c, array_intersect_key($x, array_flip(['company_name', 'tax_number', 'street', 'street_number', 'zip', 'city', 'phone', 'email', 'can_deferral', 'personal_discount_percent'])));
            if (isset($E['profils'][(string) $c['id']])) { $c['profile'] = array_merge((array) ($c['profile'] ?? []), $E['profils'][(string) $c['id']]); }
            $L[] = $c;
        }
        return [200, $L];
    }
    // Les commandes d'une entreprise : la forme du panel ({…, recent: […]}).
    if (preg_match('#^/panel/shops/3/b2b/clients/(\d+)/orders$#', $chem, $mm)) {
        $id = (int) $mm[1];
        $r = array_values(array_filter($D['riche'], static fn ($c) => $c['id'] === $id))[0] ?? null;
        if (!$r) { return [404, ['description' => 'CLIENT_NOT_FOUND']]; }
        $recent = [];
        for ($i = 0; $i < min(12, (int) $r['orders_12m']); $i++) {
            $recent[] = ['id' => 5400 - 3 * $i - $id % 7, 'date' => date('Y-m-d H:i:s', strtotime('2026-12-03 11:30 -' . (3 * $i + $id % 3) . ' day')), 'amount' => round(80 + ($id * 7 + $i * 13) % 90 + 0.4, 2),
                'id_order_status' => $i === 0 ? 1 : ($i === 4 ? 4 : 3), 'id_transaction' => $i === 0 ? null : 88000 + $i, 'ticket_key' => $i === 0 ? null : 'T-3-' . (2611 - $i)];
        }
        return [200, ['orders_12m' => $r['orders_12m'], 'ca_12m' => $r['ca_12m'], 'avg_ticket' => $r['avg_ticket'], 'last_order_at' => $r['last_order_at'], 'recurrence' => $r['recurrence'], 'recent' => $recent]];
    }
    // Le classement d'une entreprise (lot 4) : les dictionnaires de la marque et les choix de l'entreprise.
    if ($m === 'GET' && $chem === '/panel/shops/3/b2b/dictionaries') {
        return [200, ['types' => [['id' => 1, 'name' => 'PME'], ['id' => 2, 'name' => 'Grande entreprise'], ['id' => 3, 'name' => 'Administration'], ['id' => 4, 'name' => 'Indépendant']],
            'sectors' => [['id' => 1, 'name' => 'Horeca'], ['id' => 2, 'name' => 'Industrie'], ['id' => 3, 'name' => 'Assurances et finance'], ['id' => 4, 'name' => 'Santé'], ['id' => 5, 'name' => 'Enseignement']],
            'interests' => [['id' => 1, 'name' => 'Lunch d’équipe'], ['id' => 2, 'name' => 'Petit-déjeuner'], ['id' => 3, 'name' => 'Événements'], ['id' => 4, 'name' => 'Cadeaux de fin d’année'], ['id' => 5, 'name' => 'Réunions']],
            'departments' => [['id' => 1, 'name' => 'Direction'], ['id' => 2, 'name' => 'Ressources humaines'], ['id' => 3, 'name' => 'Comptabilité'], ['id' => 4, 'name' => 'Commercial']]]];
    }
    if (preg_match('#^/panel/shops/3/b2b/clients/(\d+)/attributes$#', $chem, $mm)) {
        if ($m === 'POST') { bancCliNote($m, $chem, $b); $E['attributs'][$mm[1]] = array_intersect_key($b, array_flip(['id_b2b_client_type', 'id_b2b_client_sector', 'interest_ids', 'department_ids'])); bancCliEtat($E); return [200, ['success' => true]]; }
        return [200, ['data' => $E['attributs'][$mm[1]] ?? ['id_b2b_client_type' => null, 'id_b2b_client_sector' => null, 'interest_ids' => [], 'department_ids' => []]]];
    }
    if ($m === 'POST' && $chem === '/panel/shops/3/b2b/clients/vies-fetch') {
        return [200, ['success' => true, 'data' => ['tax_number' => $b['vat_number'] ?? '', 'company_name' => 'HAINAUT ASSURANCES SA', 'street' => 'Boulevard Pierre Mayence', 'street_number' => '1', 'zip' => '6000', 'city' => 'Charleroi']]];
    }
    if ($m === 'GET' && $chem === '/admin/global-params/b2b_min_transaction_value') { return [200, ['data' => ['key' => 'b2b_min_transaction_value', 'value' => '25.00']]]; }
    // TF Buddy qui ne répond pas aux comptes du cockpit sur le tableau de bord B2B, comme en ligne (audit fonctionnel du
    // 04/12/2026, Analyse B2B : 45 s, « Operation timed out », code 0) : le fichier `banc-b2b-muet` du dossier temporaire
    // du banc l'allume. Le compte du magasin, lui, est servi.
    if ($chem === '/panel/shops/3/b2b/dashboard' && PanelApi::$jetonImpose === null && is_file(sys_get_temp_dir() . '/banc-b2b-muet')) { return [0, null]; }
    if ($chem === '/panel/shops/3/b2b/dashboard') {
        // L'année suit `year` (lot 4, l'année du graphique à part) : l'année en cours a son mois commencé ; l'année d'avant
        // est la courbe « prev » (décembre complet) ; deux ans avant, un cran plus bas.
        $cur = [6.2, 6.8, 7.4, 7.1, 7.9, 6.4, 4.8, 5.2, 8.1, 8.6, 9.4, 0]; $prev = [5.1, 5.4, 6.0, 6.3, 6.6, 5.9, 4.1, 4.6, 6.9, 7.2, 8.0, 7.6];
        $ecart = (int) date('Y') - (int) ($Q['year'] ?? date('Y'));
        if ($ecart >= 1) { $cur = $prev; $prev = array_map(static fn ($v) => round($v * 0.88, 1), $prev); }
        if ($ecart >= 2) { $cur = $prev; $prev = array_map(static fn ($v) => round($v * 0.9, 1), $prev); }
        return [200, ['period' => '2026-11', 'kpi' => ['b2b_sales' => ['value' => 7012, 'mom_pct' => 9, 'yoy_pct' => 14], 'b2b_transactions' => ['value' => 212, 'mom_pct' => 6, 'yoy_pct' => 11], 'b2b_avg_ticket' => ['value' => 33.08, 'mom_pct' => 3, 'yoy_pct' => 2],
            'b2b_unique_clients' => ['value' => 58, 'mom_pct' => 4, 'yoy_pct' => 18], 'b2b_share_pct' => ['value' => 21.4, 'mom_pct' => 1.2, 'yoy_pct' => 3.1, 'total_sales' => 32766], 'b2b_invoices' => ['value' => 31, 'mom_pct' => -5, 'yoy_pct' => 7, 'inv_sum' => 4180.5]],
            'chart' => ['months' => array_map(static fn ($i) => ['month' => $i + 1, 'curr_sales' => $cur[$i] * 1000, 'prev_sales' => $prev[$i] * 1000, 'curr_txn' => $cur[$i] * 30, 'prev_txn' => $prev[$i] * 30, 'curr_uniq' => $cur[$i] * 7, 'prev_uniq' => $prev[$i] * 7, 'curr_share' => $cur[$i] * 2.3, 'prev_share' => $prev[$i] * 2.3], range(0, 11))]]];
    }
    // Les bureaux.
    $base = '/panel/shops/3/offices';
    if (!str_starts_with($chem, $base)) { return null; }
    $q = substr($chem, strlen($base));
    $liste = static function () use ($D, $E): array {
        $L = [];
        foreach ($D['bureaux'] as $o) {
            $x = $E['bureaux'][$o['id']] ?? null;
            if ($x && !empty($x['supprime'])) { continue; }
            if ($x) { $o = array_merge($o, $x['office'] ?? []); $o['assortment_mode'] = $x['mode']; $o['offer_count'] = count($x['offres']); $o['site_count'] = count(array_filter($x['sites'], static fn ($s) => (int) ($s['active'] ?? 1) === 1)); $o['department_count'] = count($x['deps']); $o['catalog_count'] = $x['mode'] === 'full' ? count($E['produits']) : count($x['cat']); }
            $L[] = $o;
        }
        return $L;
    };
    $trouve = static function (int $id) use ($liste): ?array { foreach ($liste() as $o) { if ((int) $o['id'] === $id) { return $o; } } return null; };
    if ($m === 'GET' && $q === '') { return [200, ['offices' => $liste()]]; }
    if ($m === 'GET' && $q === '/options') {
        return [200, ['companies' => array_map(static fn ($c) => ['id' => $c['id'], 'name' => $c['company_name'], 'tax_number' => $c['tax_number']], array_values($D['b2b'])),
            'routes' => [['id' => 1, 'name' => 'Midi · Gosselies – Charleroi', 'start_time' => '11:15:00'], ['id' => 2, 'name' => 'Matin · Jumet', 'start_time' => '08:30:00']],
            'delivery_sites' => [['id' => 5, 'name' => 'Lunchroom', 'address' => 'bd Tirou 45, Charleroi', 'route_id' => 1], ['id' => 6, 'name' => 'Accueil', 'address' => 'rue du Prince 3, 6041 Gosselies', 'route_id' => null]],
            'vouchers' => [['id' => 3, 'code' => 'BIENVENUE5', 'name' => '5 % la première commande'], ['id' => 4, 'code' => 'LUNCH10', 'name' => '10 % le lunch du vendredi']],
            'department_presets' => ['Direction', 'Comptabilité', 'Ressources humaines', 'Commercial', 'Informatique'], 'products' => $E['produits']]];
    }
    if (!preg_match('#^/(\d+)(/.*)?$#', $q, $mm)) { return null; }
    $id = (int) $mm[1]; $reste = $mm[2] ?? '';
    $o = $trouve($id);
    if (!$o) { return [404, ['success' => false, 'reason' => 'OFFICE_NOT_FOUND']]; }
    $x = bancCliBureau($E, $id, $o);
    $sauver = static function (array $x) use (&$E, $id): void { $E['bureaux'][$id] = $x; bancCliEtat($E); };
    $detail = static function (array $o, array $x) use ($D, $E): array {
        $soc = $D['b2b'][$o['id_company_client']] ?? null;
        return ['office' => array_merge($o, ['assortment_mode' => $x['mode'], 'show_prices' => $x['office']['show_prices'] ?? $o['show_prices'] ?? 1, 'conditions' => $x['office']['conditions'] ?? '',
                'segment' => $x['office']['segment'] ?? 'corporate', 'payment_terms' => $x['office']['payment_terms'] ?? '30 jours', 'credit_limit' => $x['office']['credit_limit'] ?? null,
                'webshop_discount_percent' => $x['office']['webshop_discount_percent'] ?? 0, 'free_shipping_terms' => $x['office']['free_shipping_terms'] ?? '', 'contact_email' => $x['contacts'][0]['email'] ?? '']),
            'company' => $soc ? ['id' => $soc['id'], 'name' => $soc['company_name'], 'tax_number' => $soc['tax_number']] : null,
            'catalog' => ['product_ids' => $x['mode'] === 'full' ? array_column($E['produits'], 'id') : $x['cat']], 'offers' => $x['offres'], 'sites' => $x['sites'],
            'departments' => $x['deps'], 'contacts' => $x['contacts'], 'staff' => $x['staff'], 'vouchers' => $x['bons'],
            // La fidélité de la société (lot 4) : le bureau 40 (Hainaut Assurances) en a une ; les autres, non.
            'company_loyalty' => (int) $o['id'] === 40 ? ['balance' => 1240, 'history' => [['id_office' => 40, 'office_name' => 'Lunchroom Hainaut Assurances', 'id_client_order' => 5398, 'earned_at' => '2026-12-03 11:30:00', 'points' => 96],
                ['id_office' => 40, 'office_name' => 'Lunchroom Hainaut Assurances', 'id_client_order' => 5395, 'earned_at' => '2026-11-30 11:30:00', 'points' => 112], ['id_office' => 41, 'office_name' => 'Horizon · Jumet', 'id_client_order' => 5390, 'earned_at' => '2026-11-27 12:10:00', 'points' => 64]]] : null];
    };
    if ($m !== 'GET') { bancCliNote($m, $q, $b); }
    if ($reste === '') {
        if ($m === 'GET') { return [200, $detail($o, $x)]; }
        if ($m === 'DELETE') { $x['supprime'] = true; $sauver($x); return [200, ['success' => true]]; }
    }
    if ($reste === '/editor' && $m === 'PATCH') {
        $of = (array) ($b['office'] ?? []);
        $x['office'] = array_merge($x['office'] ?? [], array_intersect_key($of, array_flip(['name', 'tax_number', 'delivery_days', 'billing_mode'])));
        if (!empty($b['contact']) && $x['contacts']) { $x['contacts'][0] = array_merge($x['contacts'][0], array_intersect_key((array) $b['contact'], array_flip(['name', 'email', 'phone']))); $x['office']['contact_person'] = $x['contacts'][0]['name']; }
        $sauver($x); return [200, $detail($trouve($id) ?? $o, $x)];
    }
    if ($reste === '/settings' && $m === 'PUT') {
        $x['office'] = array_merge($x['office'] ?? [], array_intersect_key($b, array_flip(['billing_mode', 'show_prices', 'conditions', 'segment', 'payment_terms', 'credit_limit', 'webshop_discount_percent', 'free_shipping_terms', 'delivery_days'])));
        $sauver($x); return [200, ['success' => true]];
    }
    if ($reste === '/assortment') {
        if ($m === 'PUT') { $x['mode'] = ($b['assortment_mode'] ?? '') === 'full' ? 'full' : 'custom'; $x['cat'] = array_values(array_map('intval', (array) ($b['product_ids'] ?? []))); $x['office']['show_prices'] = !empty($b['show_prices']) ? 1 : 0; $sauver($x); }
        $sel = array_flip($x['mode'] === 'full' ? array_column($E['produits'], 'id') : $x['cat']);
        $cats = [];
        foreach ($E['produits'] as $p) { $cats[$p['category_name']][] = ['id' => $p['id'], 'name' => $p['name'], 'selected' => isset($sel[$p['id']])]; }
        return [200, ['office' => ['id' => $id, 'name' => $o['name'], 'assortment_mode' => $x['mode'], 'show_prices' => (bool) ($x['office']['show_prices'] ?? $o['show_prices'] ?? 1), 'billing_mode' => $x['office']['billing_mode'] ?? $o['billing_mode']],
            'categories' => array_map(static fn ($n, $L) => ['name' => $n, 'products' => $L], array_keys($cats), array_values($cats))]];
    }
    if ($reste === '/print-batches' && $m === 'GET') {
        $L = array_values(array_filter($E['lots'], static fn ($l) => $l['office'] === $id));
        $noms = array_column($E['produits'], 'name', 'id');
        return [200, ['batches' => array_map(static fn ($l) => $l + ['product_name' => $noms[$l['product_id']] ?? ''], array_reverse($L)), 'next_before' => null]];
    }
    if ($reste === '/offers' && $m === 'POST') {
        $n = max(array_merge([0], array_column($x['offres'], 'id'))) + 1;
        $x['offres'][] = ['id' => $n, 'items' => []] + array_intersect_key($b, array_flip(['name', 'billing_mode', 'status', 'valid_from', 'valid_to', 'conditions']));
        $sauver($x); return [201, ['id' => $n]];
    }
    if (preg_match('#^/offers/(\d+)(/products)?$#', $reste, $mo)) {
        $k = array_search((int) $mo[1], array_column($x['offres'], 'id'), true);
        if ($k === false) { return [404, ['success' => false, 'reason' => 'OFFER_NOT_FOUND']]; }
        if (!empty($mo[2]) && $m === 'PUT') { $x['offres'][$k]['items'] = array_values((array) ($b['items'] ?? [])); }
        elseif ($m === 'PATCH') { $x['offres'][$k] = array_merge($x['offres'][$k], array_intersect_key($b, array_flip(['name', 'billing_mode', 'status', 'valid_from', 'valid_to', 'conditions']))); }
        elseif ($m === 'DELETE') { array_splice($x['offres'], $k, 1); }
        $sauver($x); return [200, ['success' => true]];
    }
    $res = ['sites' => 'sites', 'departments' => 'deps', 'contacts' => 'contacts', 'staff' => 'staff', 'vouchers' => 'bons'];
    if (preg_match('#^/(sites|departments|contacts|staff|vouchers)(?:/(\d+))?$#', $reste, $mr) && $m !== 'GET') {
        $cle = $res[$mr[1]]; $rid = isset($mr[2]) ? (int) $mr[2] : 0;
        if ($m === 'POST' && $mr[1] === 'contacts') { file_put_contents(sys_get_temp_dir() . '/banc-contact.json', json_encode($b, JSON_UNESCAPED_UNICODE)); }
        if ($m === 'POST') {
            $n = max(array_merge([300], array_column($x[$cle], 'id'))) + 1;
            $ligne = $mr[1] === 'vouchers' ? (['id' => $n, 'status' => 'active', 'usage_count' => 0, 'usage_limit' => null] + ['code' => (['3' => 'BIENVENUE5', '4' => 'LUNCH10'][(string) ($b['id_voucher_code'] ?? '')] ?? 'BON')]) : ['id' => $n] + $b + ['active' => 1];
            $x[$cle][] = $ligne;
        } else {
            $k = array_search($rid, array_column($x[$cle], 'id'), true);
            if ($k === false) { return [404, ['success' => false, 'reason' => 'NOT_FOUND']]; }
            if ($m === 'PATCH') { $x[$cle][$k] = array_merge($x[$cle][$k], $b); } else { array_splice($x[$cle], $k, 1); }
        }
        $sauver($x);
        return [200, $mr[1] === 'sites' ? ['sites' => $x['sites']] : ['success' => true]];
    }
    if ($m === 'GET' && preg_match('#^/(sites|departments|contacts|staff|vouchers)$#', $reste, $mr)) { return [200, $x[$res[$mr[1]]]]; }
    return null;
}

/**
 * Une commande d'une entreprise (lot 4), dans la forme de `GET /client-orders/{id}?include=products` (tfb-panel :
 * details.twig, renderOrderDetails) : les numéros des commandes `recent[]` de clients_sim.php. Null pour les autres (la
 * préparation les simule). Appelé par banc.php avant bancPreparation.
 */
function bancCliCommande(string $m, string $chem): ?array
{
    if ($m !== 'GET' || !preg_match('#^/client-orders/(\d+)$#', $chem, $mm)) { return null; }
    $id = (int) $mm[1];
    foreach (bancDonnees()['riche'] as $c) {
        for ($i = 0; $i < min(12, (int) $c['orders_12m']); $i++) {
            if (5400 - 3 * $i - $c['id'] % 7 !== $id) { continue; }
            $P = json_decode((string) file_get_contents(__DIR__ . '/produits-gosselies.json'), true)['produits'] ?? [];
            $L = [];
            // Le montant de `recent[]` (plus haut) : deux produits, le reste en plateaux, pour que la commande ouverte et la
            // ligne de la fiche disent le même total.
            $cible = round(80 + ($c['id'] * 7 + $i * 13) % 90 + 0.4, 2);
            foreach ([0, 3] as $k => $j) {
                $p = $P[($j + $i) % max(1, count($P))] ?? ['name' => 'Produit', 'portion_price_gross' => 4.5];
                $pu = round((float) ($p['portion_price_gross'] ?? 0) ?: 4.5, 2); $q = [4, 3][$k];
                $L[] = ['product_name' => (string) $p['name'], 'quantity' => $q, 'unit_gross_price' => $pu, 'item_discount_value' => 0, 'total_gross_value_after_discount' => round($pu * $q, 2)];
            }
            $reste = round($cible - array_sum(array_column($L, 'total_gross_value_after_discount')), 2);
            if ($reste > 0) { $L[] = ['product_name' => 'Plateau lunch', 'quantity' => 1, 'unit_gross_price' => $reste, 'item_discount_value' => 0, 'total_gross_value_after_discount' => $reste]; }
            return [200, ['data' => ['id' => $id, 'id_shop' => 3, 'id_client' => $c['id'], 'client' => ['id' => $c['id'], 'company_name' => $c['company_name'], 'phone' => $c['phone']],
                'pick_up_datetime' => date('Y-m-d 11:30:00', strtotime('2026-12-03 -' . (3 * $i + $c['id'] % 3) . ' day')), 'total_order_value' => round(array_sum(array_column($L, 'total_gross_value_after_discount')), 2),
                'comment' => $i === 1 ? 'Livrer à l’accueil, badge au nom de la société.' : '', 'id_order_status' => $i === 0 ? 1 : 3, 'id_transaction' => $i === 0 ? null : 88000 + $i, 'products' => $L]]];
        }
    }
    return null;
}
