<?php
declare(strict_types=1);
/* Banc : la livraison de TF Buddy simulée (03/12/2026), pour Livraison › Tournées, Sites de livraison, Bureaux, Clients des
 * bureaux (panel/src/livraison.php) et « Créer une tournée » (clients_panel.php). Magasin 3, données fictives (celles de la
 * maquette panel/docs/maquettes/rail-livraison/). L'état vit dans un fichier temporaire : chaque écriture s'y garde ;
 * GET /banc/livraison-raz le remet à zéro. Les formes suivent ce que lit livraison.php (champs du panel TF Buddy). */

function bancLivFichier(): string { return sys_get_temp_dir() . '/banc-livraison.json'; }

function bancLivDepart(): array
{
    $route = static fn (int $id, string $nom, string $c, string $veh, string $liv, string $dep, array $j, bool $on, array $s, ?int $max, string $cp) => ['id' => $id, 'version' => 3, 'id_shop' => 3,
        'name' => $nom, 'short_name' => '', 'color' => $c, 'vehicle' => $veh, 'driver' => $liv, 'start_time' => $dep . ':00', 'weekdays' => $j, 'active' => $on ? 1 : 0, 'site_ids' => $s,
        'return_to_depot' => 1, 'depot_address' => '', 'postcodes' => $cp, 'max_orders' => $max, 'max_offices' => $max ? 12 : null, 'base_cost' => $max ? 5 : 0, 'cost_per_km' => $max ? 0.5 : 0];
    $site = static fn (int $id, string $nom, string $adr, string $cp, string $ville, ?int $acc, ?int $bureau) => ['id' => $id, 'version' => 2, 'id_shop' => 3, 'name' => $nom, 'address' => $adr,
        'postal_code' => $cp, 'city' => $ville, 'access_minutes' => $acc, 'active' => 1, 'office_id' => $bureau, 'latitude' => 50.4 + $id / 100, 'longitude' => 4.4 + $id / 100];
    $hor = static fn (int $id, int $r, int $j, string $de, string $a, int $cap) => ['id' => $id, 'version' => 1, 'id_shop' => 3, 'route_id' => $r, 'weekday' => $j, 'start_time' => $de . ':00',
        'end_time' => $a . ':00', 'cutoff_time' => '16:00:00', 'cutoff_days_before' => 1, 'capacity' => $cap];
    $H = [];
    foreach ([1, 2, 3, 4] as $j) { $H[] = $hor(100 + $j, 1, $j, '12:00', '13:30', 40); }
    $H[] = $hor(105, 1, 5, '12:00', '13:00', 30);
    $H[] = $hor(106, 1, 5, '18:00', '19:00', 15); // deux créneaux le vendredi (04/12/2026, audit A, bloquant 3)
    foreach ([1, 2, 4] as $j) { $H[] = $hor(110 + $j, 2, $j, '09:00', '10:00', 20); }
    $an = (int) date('Y');
    // Les personnes : [client, prénom, nom, e-mail ou téléphone, bureau, département, livrée au bureau, b2b, bloquée]
    $P = [[1001, 'Marie', 'Dupont', 'marie.dupont@hainaut-assurances.be', 40, 1, 1, 1, 0], [1002, 'Jean', 'Lambert', '+32 471 22 18 40', 40, 2, 1, 0, 0],
        [1003, 'Sophie', 'Renard', 'sophie.renard@hainaut-assurances.be', 40, 3, 0, 0, 0], [1004, 'Thomas', 'Peeters', '+32 478 90 12 33', 41, 4, 1, 0, 0],
        [1005, 'Julie', 'Simon', 'julie.simon@horizon-formation.be', 41, 5, 1, 0, 0], [1006, 'Nicolas', 'Claes', '+32 495 61 07 28', 43, 6, 1, 0, 0],
        [1007, 'Camille', 'Leroy', 'c.leroy@delvaux.be', 42, 7, 1, 1, 0], [1008, 'Pierre', 'Hermans', '+32 486 33 51 02', 46, 8, 1, 0, 1],
        [1009, 'Sarah', 'Mertens', 'sarah@atelier-numerique.be', 44, null, 0, 0, 0], [1010, 'Antoine', 'Jacobs', '+32 472 18 66 90', 45, 9, 0, 0, 0]];
    $pre = ['Emma', 'Lucas', 'Chloé', 'Hugo', 'Léa', 'Louis', 'Manon', 'Isabelle', 'Marc', 'Laura', 'Céline', 'Anne'];
    $nom = ['Wouters', 'Maes', 'Goossens', 'Lemaire', 'Willems', 'Bertrand', 'Gilles', 'Martin', 'Dubois', 'Vandenberghe'];
    $bur = [40, 40, 41, 42, 43, 46, 40, 41];
    for ($i = 0; $i < 40; $i++) { $P[] = [1011 + $i, $pre[$i % 12], $nom[($i * 3) % 10], strtolower($pre[$i % 12]) . '.' . strtolower($nom[($i * 3) % 10]) . '@exemple.be', $bur[$i % 8], null, $i % 9 ? 1 : 0, 0, 0]; }
    $dep = [[1, 'Direction', 40], [2, 'Comptabilité', 40], [3, 'Sinistres', 40], [4, 'Formateurs', 41], [5, 'Accueil', 41], [6, 'Atelier', 43], [7, 'Comptabilité', 42], [8, 'Labo 2', 46], [9, 'Direction', 45]];
    $offices = [[40, 'Lunchroom Hainaut Assurances', 800, 'Charleroi', '6000', 'active'], [41, 'Horizon · Jumet', 801, 'Jumet', '6040', 'active'], [42, 'Fiduciaire Delvaux', 802, 'Gosselies', '6041', 'active'],
        [43, 'Techni-Sol · atelier', 803, 'Jumet', '6040', 'active'], [44, 'Atelier numérique', 804, 'Charleroi', '6000', 'active'], [45, 'Bureau Lambot', 805, 'Courcelles', '6180', 'pending'], [46, 'Biolab · labo 2', 807, 'Gosselies', '6041', 'active']];
    $societes = [800 => 'Hainaut Assurances', 801 => 'Centre de formation Horizon', 802 => 'Fiduciaire Delvaux & associés', 803 => 'Techni-Sol SRL', 804 => 'Atelier numérique Charleroi', 805 => 'Bureau d’études Lambot', 807 => 'Biolab Hainaut'];
    $liens = [[70, 40, 5], [71, 41, 6], [72, 42, 8], [73, 43, 9], [74, 44, 10], [75, 46, 7]];
    return [
        'n' => 200, 'depot' => 'Chaussée de Bruxelles 120, 6041 Gosselies',
        'routes' => [['depot_address' => 'Chaussée de Bruxelles 120, 6041 Gosselies'] + $route(1, 'Midi · Gosselies – Charleroi', '#2f6690', 'Camionnette 1', 'Kevin', '11:15', [1, 2, 3, 4, 5], true, [5, 6, 7, 8], 40, '6000, 6001, 6040, 6041'),
            $route(2, 'Matin · Jumet', '#3f7d4e', 'Camionnette 2', '', '08:30', [1, 2, 4], true, [9], 20, '6040'),
            $route(3, 'Vendredi · Courcelles', '#c8692b', '', '', '11:00', [5], false, [], null, '6180')],
        'sites' => [$site(5, 'Lunchroom', 'bd Tirou 45', '6000', 'Charleroi', 5, 40), $site(6, 'Zoning, salle 2', 'rue de la Station 14', '6040', 'Jumet', 5, 41),
            $site(7, 'Accueil Biolab', 'rue Clément Ader 8', '6041', 'Gosselies', 3, 46), $site(8, 'Fiduciaire Delvaux', 'chaussée de Bruxelles 210', '6041', 'Gosselies', 2, 42),
            $site(9, 'Techni-Sol, atelier', 'rue de l’Industrie 22', '6040', 'Jumet', 4, 43), $site(10, 'Atelier numérique', 'rue de Marcinelle 30', '6000', 'Charleroi', null, 44)],
        'schedules' => $H,
        'closures' => [['id' => 120, 'version' => 1, 'id_shop' => 3, 'route_id' => 2, 'date' => date('Y-m-d', strtotime('+5 days')), 'kind' => 'driver', 'reason' => ''],
            ['id' => 121, 'version' => 1, 'id_shop' => 3, 'route_id' => null, 'date' => $an . '-12-25', 'kind' => 'holiday', 'reason' => 'Noël'],
            ['id' => 122, 'version' => 1, 'id_shop' => 3, 'route_id' => null, 'date' => ($an + 1) . '-01-01', 'kind' => 'holiday', 'reason' => '']],
        'offices' => array_map(static fn ($o) => ['id' => $o[0], 'id_shop' => 3, 'name' => $o[1], 'id_company_client' => $o[2], 'company_name' => $societes[$o[2]], 'primary_city' => $o[3], 'primary_postal_code' => $o[4], 'status' => $o[5], 'tax_number' => ''], $offices),
        'office_sites' => array_map(static fn ($l) => ['id' => $l[0], 'id_shop' => 3, 'office_id' => $l[1], 'delivery_site_id' => $l[2], 'active' => 1], $liens),
        'departments' => array_map(static fn ($d) => ['id' => $d[0], 'id_shop' => 3, 'name' => $d[1], 'office_id' => $d[2]], $dep),
        'members' => array_map(static fn ($p) => ['client_id' => $p[0], 'name' => $p[1], 'surname' => $p[2], 'email' => str_contains($p[3], '@') ? $p[3] : '', 'phone' => str_contains($p[3], '@') ? '' : $p[3],
            'memberships' => [['office_id' => $p[4], 'department_id' => $p[5]]], 'office_delivery' => $p[6], 'is_b2b' => $p[7], 'blocked' => $p[8], 'active' => 1,
            'orders_count' => ($p[0] * 7) % 23, 'orders_total' => (($p[0] * 7) % 23) * 11.4, 'last_order' => ($p[0] * 7) % 23 ? date('Y-m-d', strtotime('-' . ($p[0] % 9) . ' days')) : null], $P),
        'clients' => array_merge(array_map(static fn ($p) => ['id' => $p[0], 'name' => $p[1], 'surname' => $p[2], 'email' => str_contains($p[3], '@') ? $p[3] : '', 'phone' => str_contains($p[3], '@') ? '' : $p[3]], $P),
            [['id' => 1090, 'name' => 'Hélène', 'surname' => 'Collard', 'email' => 'helene.collard@exemple.be', 'phone' => ''], ['id' => 1091, 'name' => 'Benoît', 'surname' => 'Fontaine', 'email' => '', 'phone' => '+32 475 10 20 30']]),
        'affect' => [],
    ];
}

function bancLivEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancLivFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $E = json_decode((string) @file_get_contents(bancLivFichier()), true);
    return is_array($E) ? $E : bancLivEtat(bancLivDepart());
}

/** Les commandes d'un jour : chaque tournée qui roule a ses commandes sur ses arrêts ; deux attendent une tournée. */
function bancLivJour(array $E, string $date): array
{
    $j = (int) date('N', strtotime($date . ' 12:00:00')); $A = []; $O = []; $n = (int) date('z', strtotime($date)) * 100;
    $ferme = static fn (int $r) => (bool) array_filter($E['closures'], static fn ($f) => $f['date'] === $date && ($f['route_id'] === null || (int) $f['route_id'] === $r));
    foreach ($E['routes'] as $r) {
        if (!$r['active'] || !in_array($j, $r['weekdays'], true) || $ferme((int) $r['id'])) { continue; }
        foreach ($r['site_ids'] as $k => $s) {
            $nb = max(1, (9 - 2 * $k + $j) % 10);
            // L'heure de retrait varie d'une commande à l'autre ; la première du deuxième arrêt a changé de date depuis son
            // affectation (`stale`, « date de commande modifiée » au panel) : la feuille de route le dit (04/12/2026, audit fonctionnel, part 3).
            for ($i = 0; $i < $nb; $i++) { $id = 70000 + $n + (int) $r['id'] * 40 + $k * 10 + $i; $A[] = ['id' => $id, 'id_shop' => 3, 'id_order' => $id, 'route_id' => (int) $r['id'], 'site_id' => $s,
                'pick_up_datetime' => $date . ' ' . ['12:00', '11:45', '12:30'][$i % 3] . ':00'] + ($k === 1 && $i === 0 ? ['stale' => true] : []); }
        }
    }
    foreach ([[40, 5], [41, 6]] as $k => [$bureau, $site]) {
        $id = 79000 + $n + $k;
        $O[] = ['id' => $id, 'id_client' => 1001 + $k, 'client_name' => ['Marie Dupont', 'Thomas Peeters'][$k], 'pick_up_datetime' => $date . ' 12:00:00', 'office_id' => $bureau, 'eligible_site_ids' => [$site],
            'office_candidates' => [['id' => $bureau, 'name' => '', 'site_ids' => [$site]]]];
    }
    // Une commande que TF Buddy ne sait pas placer seul : deux bureaux possibles (lot 4, 04/12/2026, office_candidates).
    // La commande de 10:00 de preparation_sim.php (même id), pour qu'elle se voie dans Commandes.
    $O[] = ['id' => ((int) substr($date, 5, 2) * 100 + (int) substr($date, 8, 2)) * 100 + 3, 'id_client' => 1003, 'client_name' => 'Bureau d’études Lambot', 'pick_up_datetime' => $date . ' 12:00:00', 'office_id' => null, 'eligible_site_ids' => [5, 6],
        'office_candidates' => [['id' => 40, 'name' => 'Lunchroom HA', 'site_ids' => [5]], ['id' => 41, 'name' => 'Bureau d’études', 'site_ids' => [6]]]];
    // Les affectations écrites au banc (delivery-assignments) remplacent celles du calcul.
    foreach ($E['affect'][$date] ?? [] as $cmd => [$route, $site]) {
        $A = array_values(array_filter($A, static fn ($a) => (int) $a['id_order'] !== (int) $cmd));
        if ($route > 0) { $A[] = ['id' => (int) $cmd, 'id_shop' => 3, 'id_order' => (int) $cmd, 'route_id' => $route, 'site_id' => $site ?: null, 'pick_up_datetime' => $date . ' 12:00:00']; }
    }
    return [$A, $O];
}

/** [code, corps] pour une route de la livraison de TF Buddy, ou null si ce n'en est pas une. */
function bancLivraison(string $m, string $chem, array $Q, ?array $b): ?array
{
    $base = '/panel/shops/3/franchise/';
    if (!str_starts_with($chem, $base . 'delivery-')) { return null; }
    $q = substr($chem, strlen($base));
    $E = bancLivEtat(); $b = $b ?? [];
    $trouver = static function (array $L, int $id): ?int { foreach ($L as $k => $x) { if ((int) ($x['id'] ?? 0) === $id) { return $k; } } return null; };
    $version = static function (array $L, ?int $k, array $b): ?array { return $k !== null && isset($b['version']) && (int) $b['version'] !== (int) ($L[$k]['version'] ?? 0) ? [409, ['status' => 'error', 'description' => 'VERSION_CONFLICT']] : null; };
    $nouveau = static function () use (&$E): int { return ++$E['n']; };
    if ($m === 'GET' && $q === 'delivery-routes') {
        $date = (string) ($Q['date'] ?? date('Y-m-d'));
        [$A, $O] = bancLivJour($E, $date);
        return [200, ['date' => $date, 'depot_address' => $E['depot'], 'routes' => $E['routes'], 'sites' => $E['sites'], 'assignments' => $A, 'orders' => $O, 'offices' => $E['offices'],
            'clients' => array_map(static fn ($o) => ['id' => $o['id_company_client'], 'company_name' => $o['company_name']], $E['offices'])]];
    }
    if ($m === 'GET' && $q === 'delivery-hub') {
        return [200, ['schedules' => $E['schedules'], 'closures' => $E['closures'], 'offices' => $E['offices'], 'office_sites' => $E['office_sites'], 'members' => $E['members'], 'clients' => $E['clients'], 'departments' => $E['departments']]];
    }
    if ($m !== 'POST') { return [404, ['description' => 'NOT_FOUND']]; }
    file_put_contents(sys_get_temp_dir() . '/banc-livraison-ecrit.json', json_encode([$q, $b], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n", FILE_APPEND);
    switch ($q) {
        case 'delivery-routes/postcodes': return null;
        case 'delivery-routes/preview': {
            $S = (array) ($b['sites'] ?? []); $n = count($S); $km = 9.6 + 4.6 * $n; $dep = substr((string) ($b['route']['start_time'] ?? '11:00'), 0, 5); $t = (int) substr($dep, 0, 2) * 60 + (int) substr($dep, 3, 2);
            // « Optimiser » (04/12/2026, audit A) : le banc propose le premier arrêt, puis les autres à rebours ; chaque arrêt porte
            // `client_index`, l'indice de l'arrêt envoyé, comme le panel TF Buddy.
            $ordre = range(0, max(0, $n - 1)); if ($n > 2 && !empty($b['optimize'])) { $ordre = array_merge([0], range($n - 1, 1)); } if ($n === 0) { $ordre = []; }
            $stops = []; foreach ($ordre as $i => $ix) { $s = $S[$ix]; $t += 12 + 2 * $i; $stops[] = ['id' => $s['id'] ?? null, 'client_index' => $ix, 'name' => $s['name'] ?? '', 'arrival' => sprintf('%02d:%02d', intdiv($t, 60) % 24, $t % 60), 'travel_minutes' => 12 + 2 * $i, 'wait_minutes' => 0, 'late' => false]; $t += (int) ($s['access_minutes'] ?? 5); }
            if (!empty($b['optimize']) && $n > 2) { $km -= 3.2; }
            return [200, ['km' => round($km, 1), 'minutes' => 19 + 12 * $n, 'service_minutes' => 5 * $n, 'wait_minutes' => 0, 'total_minutes' => 24 + 17 * $n, 'start_time' => $dep,
                'cost' => round((float) str_replace(',', '.', (string) ($b['route']['base_cost'] ?? 0)) + $km * (float) str_replace(',', '.', (string) ($b['route']['cost_per_km'] ?? 0)), 2), 'schedule_complete' => true, 'optimized' => !empty($b['optimize']), 'stops' => $stops]];
        }
        case 'delivery-routes/save':
        case 'delivery-routes/wizard': {
            $r = $q === 'delivery-routes/save' ? $b : (array) ($b['route'] ?? []);
            $k = (int) ($r['id'] ?? 0) > 0 ? $trouver($E['routes'], (int) $r['id']) : null;
            if ((int) ($r['id'] ?? 0) > 0 && $k === null) { return [404, ['status' => 'error', 'description' => 'DELIVERY_ROUTE_NOT_FOUND']]; }
            if ($x = $version($E['routes'], $k, $r)) { return $x; }
            $ids = $q === 'delivery-routes/save' ? array_map('intval', (array) ($r['site_ids'] ?? [])) : [];
            if ($q === 'delivery-routes/wizard') {
                foreach ((array) ($b['sites'] ?? []) as $s) {
                    $sk = (int) ($s['id'] ?? 0) > 0 ? $trouver($E['sites'], (int) $s['id']) : null;
                    // Un arrêt sans id : un site créé, comme par delivery-sites/save (son bureau compris).
                    if ($sk === null) {
                        $E['sites'][] = ['id' => $nouveau(), 'version' => 1, 'id_shop' => 3, 'active' => 1, 'name' => $s['name'] ?? 'Site', 'address' => $s['address'] ?? '']
                            + array_intersect_key($s, array_flip(['postal_code', 'city', 'access_minutes', 'latitude', 'longitude', 'place_id', 'office_id']));
                        $sid = $E['n'];
                        if (!empty($s['office_id'])) { $E['office_sites'][] = ['id' => $nouveau(), 'id_shop' => 3, 'office_id' => (int) $s['office_id'], 'delivery_site_id' => $sid, 'active' => 1]; }
                    }
                    else { $sid = (int) $s['id']; }
                    if (!empty($s['move_from_route_id'])) { foreach ($E['routes'] as &$rr) { if ((int) $rr['id'] === (int) $s['move_from_route_id']) { $rr['site_ids'] = array_values(array_diff($rr['site_ids'], [$sid])); $rr['version']++; } } unset($rr); }
                    $ids[] = $sid;
                }
            }
            $champs = array_intersect_key($r, array_flip(['name', 'short_name', 'color', 'vehicle', 'driver', 'start_time', 'weekdays', 'active', 'return_to_depot', 'depot_address', 'postcodes', 'max_orders', 'max_offices', 'base_cost', 'cost_per_km']));
            if (isset($champs['weekdays'])) { $champs['weekdays'] = array_map('intval', (array) $champs['weekdays']); }
            if ($k === null) { $E['routes'][] = ['id' => $nouveau(), 'version' => 1, 'id_shop' => 3, 'site_ids' => $ids] + $champs + ['active' => 1, 'weekdays' => []]; $id = $E['n']; }
            else { $E['routes'][$k] = array_merge($E['routes'][$k], $champs, ['site_ids' => array_values(array_unique($ids)), 'version' => $E['routes'][$k]['version'] + 1]); $id = (int) $E['routes'][$k]['id']; }
            bancLivEtat($E);
            return [200, ['id' => $id, 'name' => $r['name'] ?? '']];
        }
        case 'delivery-routes/delete': {
            $k = $trouver($E['routes'], (int) ($b['id'] ?? 0));
            if ($k === null) { return [404, ['status' => 'error', 'description' => 'DELIVERY_ROUTE_NOT_FOUND']]; }
            if ($x = $version($E['routes'], $k, $b)) { return $x; }
            array_splice($E['routes'], $k, 1); $E['schedules'] = array_values(array_filter($E['schedules'], static fn ($h) => (int) $h['route_id'] !== (int) $b['id']));
            bancLivEtat($E); return [200, ['ok' => true]];
        }
        case 'delivery-sites/save': {
            $k = (int) ($b['id'] ?? 0) > 0 ? $trouver($E['sites'], (int) $b['id']) : null;
            if ($x = $version($E['sites'], $k, $b)) { return $x; }
            $champs = array_intersect_key($b, array_flip(['name', 'address', 'postal_code', 'city', 'access_minutes', 'latitude', 'longitude', 'place_id', 'office_id', 'id_client']));
            if ($k === null) { $E['sites'][] = ['id' => $nouveau(), 'version' => 1, 'id_shop' => 3, 'active' => 1] + $champs; $id = $E['n']; }
            else { $E['sites'][$k] = array_merge($E['sites'][$k], $champs, ['version' => $E['sites'][$k]['version'] + 1]); $id = (int) $E['sites'][$k]['id']; }
            if (!empty($b['office_id']) && $k === null) { $E['office_sites'][] = ['id' => $nouveau(), 'id_shop' => 3, 'office_id' => (int) $b['office_id'], 'delivery_site_id' => $id, 'active' => 1]; }
            bancLivEtat($E); return [200, ['data' => ['id' => $id]]];
        }
        case 'delivery-sites/delete': {
            $k = $trouver($E['sites'], (int) ($b['id'] ?? 0));
            if ($k === null) { return [200, ['ok' => true]]; }
            $id = (int) $b['id']; array_splice($E['sites'], $k, 1);
            foreach ($E['routes'] as &$rr) { $rr['site_ids'] = array_values(array_diff($rr['site_ids'], [$id])); } unset($rr);
            $E['office_sites'] = array_values(array_filter($E['office_sites'], static fn ($l) => (int) $l['delivery_site_id'] !== $id));
            bancLivEtat($E); return [200, ['ok' => true]];
        }
        case 'delivery-hub/schedule-save': {
            $k = (int) ($b['id'] ?? 0) > 0 ? $trouver($E['schedules'], (int) $b['id']) : null;
            $h = array_intersect_key($b, array_flip(['route_id', 'weekday', 'start_time', 'end_time', 'cutoff_time', 'cutoff_days_before', 'capacity']));
            if ($k === null) { $E['schedules'][] = ['id' => $nouveau(), 'version' => 1, 'id_shop' => 3] + $h; } else { $E['schedules'][$k] = array_merge($E['schedules'][$k], $h, ['version' => $E['schedules'][$k]['version'] + 1]); }
            bancLivEtat($E); return [200, ['ok' => true]];
        }
        case 'delivery-hub/schedule-delete': {
            $E['schedules'] = array_values(array_filter($E['schedules'], static fn ($h) => (int) $h['id'] !== (int) ($b['id'] ?? 0)));
            bancLivEtat($E); return [200, ['ok' => true]];
        }
        case 'delivery-hub/closure-save': {
            $k = (int) ($b['id'] ?? 0) > 0 ? $trouver($E['closures'], (int) $b['id']) : null;
            $f = ['route_id' => isset($b['route_id']) && $b['route_id'] ? (int) $b['route_id'] : null, 'date' => (string) ($b['date'] ?? ''), 'kind' => (string) ($b['kind'] ?? 'other'), 'reason' => (string) ($b['reason'] ?? '')];
            if ($k === null) { $E['closures'][] = ['id' => $nouveau(), 'version' => 1, 'id_shop' => 3] + $f; } else { $E['closures'][$k] = array_merge($E['closures'][$k], $f, ['version' => $E['closures'][$k]['version'] + 1]); }
            bancLivEtat($E); return [200, ['ok' => true]];
        }
        case 'delivery-hub/closure-delete': {
            $E['closures'] = array_values(array_filter($E['closures'], static fn ($f) => (int) $f['id'] !== (int) ($b['id'] ?? 0)));
            bancLivEtat($E); return [200, ['ok' => true]];
        }
        case 'delivery-hub/office-site': {
            $o = (int) ($b['office_id'] ?? 0); $s = (int) ($b['site_id'] ?? 0); $l = (int) ($b['office_site_id'] ?? 0);
            if ($l > 0) { foreach ($E['office_sites'] as &$x) { if ((int) $x['id'] === $l) { if ($s > 0) { $x['delivery_site_id'] = $s; } else { $x['active'] = 0; } } } unset($x); }
            elseif ($s > 0) { $E['office_sites'][] = ['id' => $nouveau(), 'id_shop' => 3, 'office_id' => $o, 'delivery_site_id' => $s, 'active' => 1]; }
            bancLivEtat($E); return [200, ['ok' => true]];
        }
        case 'delivery-hub/membership': {
            $c = (int) ($b['client_id'] ?? 0); $o = (int) ($b['office_id'] ?? 0); $k = null;
            foreach ($E['members'] as $i => $x) { if ((int) $x['client_id'] === $c) { $k = $i; } }
            if (($b['action'] ?? 'add') === 'remove') {
                if ($k !== null) { $E['members'][$k]['memberships'] = array_values(array_filter($E['members'][$k]['memberships'], static fn ($y) => (int) $y['office_id'] !== $o)); if (!$E['members'][$k]['memberships']) { array_splice($E['members'], $k, 1); } }
            } else {
                $lien = ['office_id' => $o, 'department_id' => $b['department_id'] ?? null];
                if ($k === null) { $cl = array_values(array_filter($E['clients'], static fn ($x) => (int) $x['id'] === $c))[0] ?? ['name' => 'Client', 'surname' => (string) $c, 'email' => '', 'phone' => ''];
                    $E['members'][] = ['client_id' => $c, 'name' => $cl['name'], 'surname' => $cl['surname'], 'email' => $cl['email'], 'phone' => $cl['phone'], 'memberships' => [$lien], 'office_delivery' => 0, 'is_b2b' => 0, 'blocked' => 0, 'active' => 1, 'orders_count' => 0, 'orders_total' => 0]; }
                else { $E['members'][$k]['memberships'] = array_values(array_filter($E['members'][$k]['memberships'], static fn ($y) => (int) $y['office_id'] !== $o)); $E['members'][$k]['memberships'][] = $lien; }
            }
            bancLivEtat($E); return [200, ['ok' => true]];
        }
        case 'delivery-hub/member-save':
        case 'delivery-hub/member-status':
        case 'delivery-hub/office-delivery': {
            $c = (int) ($b['client_id'] ?? 0); $ok = false;
            foreach ($E['members'] as &$x) {
                if ((int) $x['client_id'] !== $c) { continue; }
                $ok = true;
                if ($q === 'delivery-hub/office-delivery') { $x['office_delivery'] = (int) ($b['enabled'] ?? 0); }
                else { foreach ($b as $kk => $v) { if ($kk !== 'client_id') { $x[$kk] = $v; } } }
            }
            unset($x);
            if (!$ok) { return [404, ['status' => 'error', 'description' => 'CLIENT_NOT_FOUND']]; }
            bancLivEtat($E); return [200, ['ok' => true]];
        }
        case 'delivery-assignments': {
            $E['affect'][(string) ($b['date'] ?? '')][(string) (int) ($b['id_order'] ?? 0)] = [(int) ($b['route_id'] ?? 0), (int) ($b['site_id'] ?? 0)];
            bancLivEtat($E); return [200, ['ok' => true]];
        }
    }
    return [404, ['status' => 'error', 'description' => 'NOT_FOUND']];
}
