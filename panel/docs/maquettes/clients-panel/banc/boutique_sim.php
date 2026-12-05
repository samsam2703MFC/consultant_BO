<?php
declare(strict_types=1);

/*
 * Le banc : TF Buddy simulé pour Marketing › Boutique en ligne (03/12/2026, module 9 du transfert ; panel/src/boutique_tfb.php).
 * Les routes `/panel/shops/3/webshop-*` du panel : réglages (horaires, créneaux, exceptions), restrictions de retrait,
 * réductions par jour, boîte e-mail, Stripe, demandes de zone de livraison. Les SOCIÉTÉS, ADRESSES ET PERSONNES SONT
 * FICTIVES (exemple.be). Il garde ses écritures (banc-boutique.json) ; GET /banc/boutique-raz le remet à zéro.
 * Comme TF Buddy : le compte du magasin seul (sans lui, 404 ORDER_NOT_FOUND) ; le mot de passe SMTP n'est jamais noté
 * (le banc retient seulement qu'il en a reçu un) ; la lecture de la boîte porte un leurre `password` qui ne doit jamais
 * arriver au navigateur.
 */

function bancBtqFichier(): string { return sys_get_temp_dir() . '/banc-boutique.json'; }
function bancBtqDepart(): array
{
    $cr = static fn (string $m, array $L) => array_map(static fn ($x) => ['mode' => $m, 'label' => $x[0] . ' – ' . $x[1]], $L);
    $a = (new DateTimeImmutable('today'))->format('Y');
    return [
        'settings' => ['timezone' => 'Europe/Brussels',
            'collect_enabled' => 1, 'collect_open_days' => [2, 3, 4, 5, 6, 7], 'collect_hours_start' => '07:30:00', 'collect_hours_end' => '18:30:00', 'collect_cutoff_hour' => 17, 'collect_cutoff_minute' => 0,
            'collect_lead_hours' => 2, 'collect_capacity_per_slot' => 12, 'collect_slot_duration_min' => 60,
            'delivery_enabled' => 0, 'delivery_open_days' => [2, 3, 4, 5], 'delivery_hours_start' => '11:00:00', 'delivery_hours_end' => '13:30:00', 'delivery_cutoff_hour' => 10, 'delivery_cutoff_minute' => 30,
            'delivery_lead_hours' => 12, 'delivery_capacity_per_slot' => 6, 'delivery_slot_duration_min' => 30],
        'slots' => array_merge($cr('collect', [['08:00', '09:00'], ['09:00', '10:00'], ['10:00', '11:00'], ['11:00', '12:00'], ['12:00', '13:00'], ['16:00', '17:00'], ['17:00', '18:00']]),
            $cr('delivery', [['11:30', '12:00'], ['12:00', '12:30'], ['12:30', '13:00']])),
        'slot_ids' => ['08:00 – 09:00' => 101, '09:00 – 10:00' => 102, '10:00 – 11:00' => 103, '11:00 – 12:00' => 104, '12:00 – 13:00' => 105, '16:00 – 17:00' => 106, '17:00 – 18:00' => 107],
        'exceptions' => [
            ['exception_date' => $a . '-12-25', 'type' => 'closed', 'reason' => 'Noël', 'collect_enabled' => '', 'collect_hours_start' => '', 'collect_hours_end' => '', 'delivery_enabled' => '', 'delivery_hours_start' => '', 'delivery_hours_end' => ''],
            ['exception_date' => $a . '-12-24', 'type' => 'custom', 'reason' => 'Veille de Noël : fermeture à 16 h', 'collect_enabled' => '1', 'collect_hours_start' => '07:30:00', 'collect_hours_end' => '16:00:00', 'delivery_enabled' => '0', 'delivery_hours_start' => '', 'delivery_hours_end' => ''],
            ['exception_date' => ((int) $a + 1) . '-01-01', 'type' => 'closed', 'reason' => 'Nouvel an', 'collect_enabled' => '', 'collect_hours_start' => '', 'collect_hours_end' => '', 'delivery_enabled' => '', 'delivery_hours_start' => '', 'delivery_hours_end' => ''],
        ],
        'produits' => [['id' => 501, 'name' => 'Bûche pâtissière 6 parts'], ['id' => 502, 'name' => 'Couronne des rois'], ['id' => 503, 'name' => 'Pain de campagne 800 g'], ['id' => 504, 'name' => 'Plateau sandwichs 12 pièces'], ['id' => 505, 'name' => 'Tarte aux pommes 8 parts'],
            // Lot 4 (04/12/2026) : une liste longue, comme un vrai magasin, pour la recherche dans les restrictions de retrait.
            ['id' => 506, 'name' => 'Baguette tradition'], ['id' => 507, 'name' => 'Pain au levain 1 kg'], ['id' => 508, 'name' => 'Pain gris 800 g'], ['id' => 509, 'name' => 'Pistolets x 6'], ['id' => 510, 'name' => 'Croissant beurre'], ['id' => 511, 'name' => 'Pain au chocolat'], ['id' => 512, 'name' => 'Cramique raisins'], ['id' => 513, 'name' => 'Craquelin'], ['id' => 514, 'name' => 'Éclair au café'], ['id' => 515, 'name' => 'Éclair au chocolat'], ['id' => 516, 'name' => 'Tarte au riz 8 parts'], ['id' => 517, 'name' => 'Tarte au sucre 6 parts'], ['id' => 518, 'name' => 'Merveilleux x 4'], ['id' => 519, 'name' => 'Quiche lorraine'], ['id' => 520, 'name' => 'Wrap poulet curry'], ['id' => 521, 'name' => 'Sandwich jambon fromage'], ['id' => 522, 'name' => 'Sandwich thon crudités'], ['id' => 523, 'name' => 'Salade César'], ['id' => 524, 'name' => 'Cake citron'], ['id' => 525, 'name' => 'Speculoos maison 250 g'], ['id' => 526, 'name' => 'Bûche praliné 8 parts'], ['id' => 527, 'name' => 'Cougnou 500 g'], ['id' => 528, 'name' => 'Galette frangipane 6 parts'], ['id' => 529, 'name' => 'Plateau mini-viennoiseries 24 pièces'], ['id' => 530, 'name' => 'Plateau mignardises 30 pièces']],
        'categories' => [['id' => 41, 'name' => 'Pâtisserie'], ['id' => 42, 'name' => 'Traiteur'], ['id' => 43, 'name' => 'Pains spéciaux']],
        'groupes' => [['id' => 61, 'name' => 'Commandes de fête']],
        'restrictions' => [
            ['id' => 1, 'target_type' => 'product', 'target_id' => 501, 'cutoff_time' => '14:00:00', 'minimum_slot_id' => 103],
            ['id' => 2, 'target_type' => 'category', 'target_id' => 42, 'cutoff_time' => '16:00:00', 'minimum_slot_id' => 105],
        ],
        'suivant' => 3,
        'remises' => [['weekday' => 2, 'discount_percent' => 10, 'minimum_cart_gross' => 25], ['weekday' => 3, 'discount_percent' => 5, 'minimum_cart_gross' => 0]],
        'mail' => ['enabled' => 1, 'host' => 'smtp.exemple.be', 'port' => 465, 'encryption' => 'smtps', 'username' => 'boutique-gosselies@exemple.be', 'from_email' => 'boutique-gosselies@exemple.be',
            'from_name' => 'L’Atelier By Gosselies', 'reply_to_email' => '', 'configured' => true, 'updated_at' => '2026-11-18 09:42:00', 'mdp' => true],
        'stripe' => ['seller' => ['name' => 'SRL Boulangerie Exemple', 'tax_number' => 'BE0000000097', 'country' => 'BE', 'email' => 'magasin@exemple.be'], 'environment' => 'test', 'status' => 'pending',
            'charges_enabled' => false, 'payouts_enabled' => false, 'requirements' => ['currently_due' => ['external_account', 'representative.verification.document']], 'can_onboard' => true, 'can_refresh' => true,
            'account_id' => 'acct_banc_fictif', 'checkout_enabled' => false, 'disabled_reason' => null, 'recovery' => null],
        'demandes' => [
            ['id' => 31, 'postal_code' => '6040', 'city' => 'Jumet', 'company' => 'Atelier Mécanique Exemple', 'headcount' => 45, 'email' => 'accueil@exemple.be', 'notification_status' => 'sent', 'management_status' => 'new', 'created_at' => '2026-12-02 10:14:00'],
            ['id' => 30, 'postal_code' => '6220', 'city' => 'Fleurus', 'company' => 'Cabinet Exemple & Associés', 'headcount' => 12, 'email' => 'secretariat@exemple.be', 'notification_status' => 'failed', 'management_status' => 'new', 'created_at' => '2026-12-01 16:02:00'],
            ['id' => 29, 'postal_code' => '6041', 'city' => 'Gosselies', 'company' => 'Parc Exemple — bâtiment C', 'headcount' => 120, 'email' => 'facility@exemple.be', 'notification_status' => 'sent', 'management_status' => 'reviewing', 'created_at' => '2026-11-27 08:51:00'],
            ['id' => 27, 'postal_code' => '6200', 'city' => 'Châtelet', 'company' => '', 'headcount' => 1, 'email' => 'client.particulier@exemple.be', 'notification_status' => 'pending', 'management_status' => 'new', 'created_at' => '2026-11-25 19:30:00'],
            ['id' => 24, 'postal_code' => '6001', 'city' => 'Marcinelle', 'company' => 'École Exemple', 'headcount' => 30, 'email' => 'direction@exemple.be', 'notification_status' => 'sent', 'management_status' => 'contacted', 'created_at' => '2026-11-19 11:05:00'],
            ['id' => 19, 'postal_code' => '5060', 'city' => 'Sambreville', 'company' => 'Exemple Logistique', 'headcount' => 60, 'email' => 'rh@exemple.be', 'notification_status' => 'sent', 'management_status' => 'closed', 'created_at' => '2026-11-08 14:40:00'],
        ],
        'ecrit' => [],
    ];
}
function bancBtqEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancBtqFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $x = is_file(bancBtqFichier()) ? json_decode((string) file_get_contents(bancBtqFichier()), true) : null;
    return is_array($x) && isset($x['settings']) ? $x : bancBtqEtat(bancBtqDepart());
}
/** Les identifiants des créneaux de retrait (le panel les numérote ; le banc les tient par libellé). */
function bancBtqSlotsId(array &$E): array
{
    $o = [];
    foreach ($E['slots'] as $s) {
        if ($s['mode'] !== 'collect') { continue; }
        if (!isset($E['slot_ids'][$s['label']])) { $E['slot_ids'][$s['label']] = max(array_merge([100], array_values($E['slot_ids']))) + 1; }
        $o[] = ['id' => $E['slot_ids'][$s['label']], 'label' => $s['label']];
    }
    return $o;
}
function bancBtqCutoffs(array &$E): array
{
    $slots = bancBtqSlotsId($E);
    $nom = static function (string $t, int $id) use ($E): string {
        $L = $t === 'category' ? $E['categories'] : ($t === 'category_group' ? $E['groupes'] : $E['produits']);
        foreach ($L as $x) { if ($x['id'] === $id) { return $x['name']; } }
        return '#' . $id;
    };
    $lab = array_column($slots, 'label', 'id');
    return ['restrictions' => array_map(static fn ($r) => $r + ['target_name' => $nom($r['target_type'], $r['target_id']), 'minimum_slot_label' => $lab[$r['minimum_slot_id']] ?? ''], $E['restrictions']),
        'products' => $E['produits'], 'categories' => $E['categories'], 'category_groups' => $E['groupes'], 'slots' => $slots];
}
function bancBtqReglages(array &$E): array
{
    return ['settings' => $E['settings'], 'slots' => $E['slots'], 'exceptions' => $E['exceptions'], 'pickup_cutoffs' => bancBtqCutoffs($E)];
}

/** Le TF Buddy simulé de la boutique en ligne : [code, corps] ou null si la route n'est pas la sienne. */
function bancBoutique(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    if (!preg_match('#^/panel/shops/3/webshop-(settings|pickup-cutoffs(/\d+)?|weekday-discounts|mail-settings|stripe/(status|refresh|onboarding)|delivery-interests(/\d+)?)$#', $chem, $x)) { return null; }
    if (!$magasin) { return [404, ['status' => 'error', 'description' => 'ORDER_NOT_FOUND', 'errors' => []]]; }
    $E = bancBtqEtat();
    $ok = static fn ($d, int $c = 200) => [$c, ['success' => true, 'data' => $d]];
    $b = is_array($b) ? $b : [];
    $ecrit = static function (array &$E, string $m, string $chem, array $b): void { unset($b['password']); $E['ecrit'][] = [$m, $chem, $b]; bancBtqEtat($E); };
    $s = $x[1];
    if ($s === 'settings') {
        if ($m === 'GET') { return $ok(bancBtqReglages($E)); }
        if ($m !== 'PUT') { return null; }
        $scope = (string) ($b['scope'] ?? '');
        if ($scope === 'timezone') { $E['settings']['timezone'] = (string) ($b['settings']['timezone'] ?? 'Europe/Brussels'); }
        elseif ($scope === 'collect' || $scope === 'delivery') {
            $st = (array) ($b['settings'] ?? []);
            foreach (['enabled', 'open_days', 'lead_hours', 'capacity_per_slot', 'slot_duration_min'] as $k) { $E['settings'][$scope . '_' . $k] = $st[$scope . '_' . $k] ?? null; }
            foreach (['hours_start', 'hours_end'] as $k) { $v = (string) ($st[$scope . '_' . $k] ?? ''); $E['settings'][$scope . '_' . $k] = $v === '' ? null : $v . ':00'; }
            $c = (string) ($st[$scope . '_cutoff'] ?? '');
            $E['settings'][$scope . '_cutoff_hour'] = $c === '' ? null : (int) substr($c, 0, 2); $E['settings'][$scope . '_cutoff_minute'] = $c === '' ? null : (int) substr($c, 3, 2);
            $nouv = array_map(static fn ($r) => ['mode' => $scope, 'label' => $r['start'] . ' – ' . $r['end']], (array) ($b['slots'][$scope] ?? []));
            if ($scope === 'collect') {
                // Comme TF Buddy : un créneau qui sert à une restriction ne se retire pas (409).
                $garde = array_column($nouv, 'label');
                foreach (bancBtqCutoffs($E)['restrictions'] as $r) {
                    if (!in_array($r['minimum_slot_label'], $garde, true)) {
                        return [409, ['status' => 'error', 'description' => 'WEBSHOP_PICKUP_SLOT_IN_USE', 'errors' => ['slot_label' => $r['minimum_slot_label'], 'products' => [$r['target_name']]]]];
                    }
                }
            }
            $E['slots'] = array_merge(array_values(array_filter($E['slots'], static fn ($r) => $r['mode'] !== $scope)), $nouv);
        } elseif ($scope === 'exceptions') {
            $E['exceptions'] = array_map(static function ($e) { foreach (['collect_hours_start', 'collect_hours_end', 'delivery_hours_start', 'delivery_hours_end'] as $k) { if (($e[$k] ?? '') !== '') { $e[$k] .= ':00'; } } return $e; }, (array) ($b['exceptions'] ?? []));
        } else { return [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR', 'errors' => ['field' => 'scope']]]; }
        $ecrit($E, $m, $chem, $b);
        return $ok(bancBtqReglages($E));
    }
    if (str_starts_with($s, 'pickup-cutoffs')) {
        if ($m === 'GET' && $s === 'pickup-cutoffs') { return $ok(bancBtqCutoffs($E)); }
        $id = isset($x[2]) && $x[2] !== '' ? (int) substr($x[2], 1) : null;
        if ($m === 'DELETE' && $id) {
            $n = count($E['restrictions']);
            $E['restrictions'] = array_values(array_filter($E['restrictions'], static fn ($r) => $r['id'] !== $id));
            if (count($E['restrictions']) === $n) { return [404, ['status' => 'error', 'description' => 'PICKUP_RESTRICTION_NOT_FOUND']]; }
            $ecrit($E, $m, $chem, []);
            return [200, ['deleted' => true, 'id' => $id]];
        }
        if ($m !== 'POST' && $m !== 'PUT') { return null; }
        $t = isset($b['category_group_id']) ? 'category_group' : (isset($b['category_id']) ? 'category' : 'product');
        $cible = (int) ($b[$t . '_id'] ?? 0);
        foreach ($E['restrictions'] as $r) { if ($r['target_type'] === $t && $r['target_id'] === $cible && $r['id'] !== $id) { return [409, ['status' => 'error', 'description' => 'PICKUP_RESTRICTION_EXISTS']]; } }
        $r = ['id' => $id ?: $E['suivant']++, 'target_type' => $t, 'target_id' => $cible, 'cutoff_time' => ((string) ($b['cutoff_time'] ?? '')) . ':00', 'minimum_slot_id' => (int) ($b['minimum_slot_id'] ?? 0)];
        if ($id) {
            $i = array_search($id, array_column($E['restrictions'], 'id'), true);
            if ($i === false) { return [404, ['status' => 'error', 'description' => 'PICKUP_RESTRICTION_NOT_FOUND']]; }
            $E['restrictions'][$i] = $r;
        } else { $E['restrictions'][] = $r; }
        $ecrit($E, $m, $chem, $b);
        return $ok(bancBtqCutoffs($E), $id ? 200 : 201);
    }
    if ($s === 'weekday-discounts') {
        if ($m === 'PUT') { $E['remises'] = (array) ($b['discounts'] ?? []); $ecrit($E, $m, $chem, $b); return $ok(['discounts' => $E['remises']]); }
        return $ok(['success' => true, 'data' => ['discounts' => $E['remises']]]);   // la lecture garde l'enveloppe de l'API (comme au panel)
    }
    if ($s === 'mail-settings') {
        $vue = static fn (array $M) => array_diff_key($M, ['mdp' => 1]) + ['password' => 'LEURRE-SMTP-NE-DOIT-PAS-SORTIR'];
        if ($m === 'GET') { return $ok($vue($E['mail'])); }
        if ($m === 'POST') { return $E['mail']['configured'] && $E['mail']['enabled'] ? $ok(['sent' => true]) : [422, ['status' => 'error', 'description' => 'MAIL_NOT_CONFIGURED']]; }
        if ($m !== 'PUT') { return null; }
        $mdp = (string) ($b['password'] ?? '') !== '' || !empty($E['mail']['mdp']);
        $E['mail'] = ['enabled' => (int) ($b['enabled'] ?? 0), 'host' => (string) ($b['host'] ?? ''), 'port' => (int) ($b['port'] ?? 465), 'encryption' => (string) ($b['encryption'] ?? 'smtps'),
            'username' => (string) ($b['username'] ?? ''), 'from_email' => (string) ($b['from_email'] ?? ''), 'from_name' => (string) ($b['from_name'] ?? ''), 'reply_to_email' => (string) ($b['reply_to_email'] ?? ''),
            'configured' => $mdp && (string) ($b['host'] ?? '') !== '', 'updated_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s'), 'mdp' => $mdp];
        $ecrit($E, $m, $chem, $b + ['password_recu' => (string) ($b['password'] ?? '') !== '']);
        return $ok($vue($E['mail']));
    }
    if (str_starts_with($s, 'stripe/')) {
        if ($s === 'stripe/status' && $m === 'GET') { return $ok($E['stripe']); }
        if ($s === 'stripe/refresh' && $m === 'POST') { return $ok($E['stripe']); }
        if ($s === 'stripe/onboarding' && $m === 'POST') {
            if (($b['confirm_seller'] ?? false) !== true) { return [422, ['status' => 'error', 'description' => 'seller_confirmation_required']]; }
            if (!preg_match('#^https?://[^/]+/dashboard/\?#', (string) ($b['return_url'] ?? ''))) { return [422, ['status' => 'error', 'description' => 'stripe_return_url_invalid']]; }
            $ecrit($E, $m, $chem, $b);
            return $ok(['url' => 'https://connect.stripe.com/setup/e/acct_banc_fictif/banc']);
        }
        return null;
    }
    if (str_starts_with($s, 'delivery-interests')) {
        if ($m === 'GET' && $s === 'delivery-interests') { return $ok(['data' => ['items' => $E['demandes'], 'total' => count($E['demandes'])]]); }
        if ($m === 'PATCH' && isset($x[4])) {
            $id = (int) substr($x[4], 1);
            $i = array_search($id, array_column($E['demandes'], 'id'), true);
            if ($i === false) { return [503, ['status' => 'error', 'description' => 'SERVICE_UNAVAILABLE']]; }   // le « CURRENT BUG » de l'OpenAPI
            $E['demandes'][$i]['management_status'] = (string) ($b['management_status'] ?? 'new');
            $ecrit($E, $m, $chem, $b);
            return $ok($E['demandes'][$i]);
        }
    }
    return null;
}

/*
 * Boutique en ligne › Produits (05/12/2026, panel/src/boutique_produits.php) : « En vente ici », magasin par magasin.
 * Les produits sont ceux du banc (produits-gosselies.json) ; FICTIFS : leurs trois réglages du réseau (webshop, retrait,
 * bureau), calculés sur leur numéro, et l'état des trois autres magasins. Comme TF Buddy : la liste d'un magasin ne rend
 * que ce qu'il vend ; `PATCH /shops/3/products/{id}` ne coupe que le magasin 3 — et, comme le dit son contrat, un
 * `max_portion_price` non nul dans le corps part chez TOUS les magasins (le cockpit ne l'envoie jamais : le banc le
 * vérifierait). GET /banc/vente-raz remet tout en vente ; GET /banc/vente-etat rend l'état des quatre magasins.
 */
function bancBqpFichier(): string { return sys_get_temp_dir() . '/banc-vente.json'; }
function bancBqpEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancBqpFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $x = is_file(bancBqpFichier()) ? json_decode((string) file_get_contents(bancBqpFichier()), true) : null;
    return is_array($x) && isset($x['hors']) ? $x : bancBqpEtat(['hors' => [], 'table' => [], 'ecrit' => []]);
}
const BANC_BQP_MAGASINS = [2 => ['Atelier by - Corbais', 'Exemple Corbais SRL'], 3 => ['Atelier by - Gosselies', 'SRL Boulangerie Exemple'], 4 => ['Atelier by - Halle', 'Exemple Halle SRL'], 5 => ['Atelier by - Sombreffe', 'Exemple Sombreffe SRL']];
function bancVente(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    if ($m === 'GET' && $chem === '/shops/3/products/available' && str_contains((string) ($Q['include'] ?? ''), 'webshop') && function_exists('bancProduits')) {
        $r = bancProduits($m, $chem, $Q, $b, $magasin);
        if (!is_array($r) || !is_array($r[1] ?? null)) { return $r; }
        $hors = bancBqpEtat()['hors'];
        $L = [];
        foreach ($r[1] as $x) {
            $id = (int) ($x['id'] ?? 0);
            if (isset($hors['3:' . $id])) { continue; }
            $w = $id % 5 !== 0;
            $L[] = $x + ['webshop_active' => $w ? 1 : 0, 'click_and_collect' => $w && $id % 7 !== 0 ? 1 : 0, 'office_delivery' => $w && $id % 3 === 0 ? 1 : 0];
        }
        return [200, $L];
    }
    if ($m === 'GET' && preg_match('#^/products/(\d+)/sale-availability$#', $chem, $x)) {
        $hors = bancBqpEtat()['hors'];
        $L = [];
        foreach (BANC_BQP_MAGASINS as $s => $n) { $L[] = ['id' => $s, 'representative_name' => $n[0], 'name' => $n[1], 'sale_enabled' => isset($hors[$s . ':' . $x[1]]) ? 0 : 1]; }
        return [200, $L];
    }
    if ($m === 'PATCH' && preg_match('#^/shops/(\d+)/products/(\d+)$#', $chem, $x) && is_array($b) && array_key_exists('sale_enabled', $b)) {
        if (!$magasin && !bancPanel()) { return [403, ['status' => 'error', 'description' => 'FORBIDDEN', 'errors' => []]]; }
        $E = bancBqpEtat();
        $partout = ($b['max_portion_price'] ?? null) !== null;
        foreach ($partout ? array_keys(BANC_BQP_MAGASINS) : [(int) $x[1]] as $s) {
            if ((int) $b['sale_enabled'] === 1) { unset($E['hors'][$s . ':' . $x[2]]); } else { $E['hors'][$s . ':' . $x[2]] = 1; }
        }
        $E['ecrit'][] = [$m, $chem, $b];
        bancBqpEtat($E);
        return [204, null];
    }
    return null;
}
/** La table panel_vente_coupee du cockpit (la doublure de Db du banc). */
function bancBqpSql(string $s, array $a): array|int
{
    $E = bancBqpEtat();
    if (str_starts_with($s, 'SELECT')) { return array_values(array_filter($E['table'], static fn ($r) => (string) $r['shop_id'] === (string) ($a[0] ?? ''))); }
    if (str_starts_with($s, 'DELETE')) { $E['table'] = array_values(array_filter($E['table'], static fn ($r) => !((string) $r['shop_id'] === (string) $a[0] && (int) $r['produit_id'] === (int) $a[1]))); bancBqpEtat($E); return 1; }
    if (str_starts_with($s, 'INSERT')) {
        $E['table'] = array_values(array_filter($E['table'], static fn ($r) => !((string) $r['shop_id'] === (string) $a[0] && (int) $r['produit_id'] === (int) $a[1])));
        $E['table'][] = array_combine(['shop_id', 'produit_id', 'produit', 'categorie', 'categorie_id', 'prix', 'coupe_le', 'coupe_par'], array_slice($a, 0, 8));
        bancBqpEtat($E); return 1;
    }
    return 0;
}
