<?php
declare(strict_types=1);

require_once __DIR__ . '/tfb_appel.php';   // la famille d'appel à TF Buddy (03/12/2026)

/**
 * Dashboard magasin › LIVRAISON (03/12/2026 ; maquette panel/docs/maquettes/rail-livraison/, validée par Sam : « ok valide,
 * 1 oui, 2 lire TF Buddy, code-le ») : les quatre onglets de la page Tournées du panel TF Buddy
 * (`panel/client-orders/delivery-routes` : 1 Tournées · horaires, 2 Sites de livraison, 3 Bureaux, 4 Clients des bureaux)
 * deviennent un groupe du rail. Tout est lu et écrit dans TF Buddy, par le compte du magasin d'abord (pclTf : les routes
 * /panel/shops/{s}/… n'ouvrent qu'à lui) ; rien n'est gardé ici. Une écriture part avec le compte du magasin seul, et le
 * bon (04/12/2026, audit fonctionnel : livEcrire, tfaBonMagasin puis tfaEcrireMagasin) : jamais le consultant ni l'admin à
 * sa place, jamais le jeton d'un autre magasin.
 *
 * Les champs des lignes, que le swagger laisse libres, sont ceux que lit le panel TF Buddy lui-même (dépôt ThaiZu/tfb-panel :
 * public/assets/js/delivery-hub.js et delivery-route-builder.js, tests/contract/DeliveryHubRenderTest.php ; Sam, 03/12/2026 :
 * « une partie de la réponse est dans le TFB-Panel »).
 *
 *   GET  /dashboard/livraison?shop=3&date=2026-12-03              tout : tournées (et leurs horaires), sites, bureaux, personnes,
 *                                                                 fermetures, affectations et commandes à livrer du jour
 *                                                                 (`delivery-routes?date=` puis `delivery-hub`)
 *   POST /dashboard/livraison/site-tournee {shop, site, tournee}   un site change de tournée (0 : plus aucune) — `delivery-routes/wizard`
 *   POST /dashboard/livraison/bureau-site {shop, bureau, site}     le site d'un bureau (0 : détaché) — `delivery-hub/office-site`
 *   POST /dashboard/livraison/tournee {shop, id, tournee, horaires?} « Modifier » : la tournée (ses arrêts gardés) et ses horaires
 *   POST /dashboard/livraison/tournee-effacer {shop, id}
 *   POST /dashboard/livraison/itineraire {shop, tournee, date, optimiser?}  l'itinéraire du jour (`preview` avec ses horaires,
 *                                                                 Google) ; `optimiser` : l'ordre proposé (`ordre`), rien d'enregistré
 *   POST /dashboard/livraison/arrets {shop, tournee, date, avant, ordre}  les arrêts réordonnés, retirés, ajoutés (`wizard`, 04/12/2026)
 *   POST /dashboard/livraison/fermeture {shop, id?, tournee?, date, type, raison}
 *   POST /dashboard/livraison/fermeture-effacer {shop, id}
 *   POST /dashboard/livraison/site {shop, id?, nom, adresse, cp, ville, acces, placeId, lat, lng, bureau?, client?}
 *   POST /dashboard/livraison/site-effacer {shop, id}
 *   POST /dashboard/livraison/membre {shop, client, champs}        les coordonnées d'une personne (`member-save`)
 *   POST /dashboard/livraison/membre-statut {shop, client, bloque?, b2b?}
 *   POST /dashboard/livraison/membre-bureau {shop, client, bureau, departement?, retirer?}
 *   POST /dashboard/livraison/membre-livraison {shop, client, actif, lien?}
 *   POST /dashboard/livraison/affecter {shop, commande, tournee, date}   une commande dans une tournée (la page Commandes)
 *
 * Chaque écriture relit d'abord ce qu'elle change (le numéro de version que TF Buddy exige, l'ordre des arrêts) : l'écran
 * n'envoie que des numéros. TF Buddy répond 409 à une version dépassée ou à une limite franchie (bureaux, commandes).
 */

const LIV_TYPES_FERMETURE = ['holiday', 'driver', 'maintenance', 'other'];
const LIV_CHAMPS_MEMBRE = ['name' => 150, 'surname' => 150, 'company_name' => 190, 'tax_number' => 40, 'email' => 190, 'phone' => 40,
    'street' => 190, 'street_number' => 20, 'zip' => 15, 'city' => 150, 'comment' => 500];
/** Les refus de TF Buddy qui ont un nom (DeliveryRouteRepository du panel), dits au magasin. */
const LIV_ERREURS = [
    'DELIVERY_ROUTE_NOT_FOUND' => 'cette tournée n’existe plus dans TF Buddy',
    'DELIVERY_SITE_HAS_ORDERS' => 'ce site a des commandes affectées : retirez-les d’abord',
    'DELIVERY_HUB_MIGRATION_REQUIRED' => 'TF Buddy n’a pas encore ouvert les horaires et les bureaux de ce magasin',
    'DELIVERY_CLOSURE_HAS_ORDERS' => 'des commandes sont déjà affectées à cette tournée ce jour-là',
    'DELIVERY_ROUTE_CLOSED' => 'la tournée est fermée ce jour-là',
];

/* ── Ce qui ne dépend de rien (testé : panel/bin/tests_livraison.php) ─────────────────────────────────────────── */

function livShop(?array $b = null): int { return (int) (($b ?? $_GET)['shop'] ?? 0); }

function livDate($v): ?string
{
    $t = pclTexte($v);
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $t);
    return $d && $d->format('Y-m-d') === $t ? $t : null;
}

/** Les jours d'une tournée : « 1,2,3 », [1, 2, 3] ou « 123 » → [1, 2, 3]. */
function livJours($v): array
{
    $L = is_array($v) ? $v : preg_split('/[^1-7]+|(?<=[1-7])(?=[1-7])/', (string) $v);
    $out = array_values(array_unique(array_filter(array_map('intval', array_filter((array) $L, 'is_scalar')), static fn ($j) => $j >= 1 && $j <= 7)));
    sort($out);
    return $out;
}

function livEntier($v, int $min = 0): ?int { return is_numeric($v) && (int) $v >= $min ? (int) $v : null; }
function livNombre($v): ?float { return is_numeric($v) ? (float) $v : null; }
function livIds($v): array { return array_values(array_unique(array_filter(array_map('intval', array_filter((array) $v, 'is_scalar')), static fn ($i) => $i > 0))); }

/** Les lignes d'une liste de TF Buddy, sans celles d'un autre magasin (le panel les refuse de même). */
function livLignes($L, int $shop): array
{
    return array_values(array_filter(is_array($L) ? $L : [], static fn ($x) => is_array($x) && (!isset($x['id_shop']) || (int) $x['id_shop'] === $shop)));
}

/** Une tournée de TF Buddy, pour l'écran. */
function livTournee(array $r): array
{
    $c = pclTexte($r['color'] ?? '');
    return ['id' => (int) ($r['id'] ?? 0), 'version' => (int) ($r['version'] ?? 0), 'nom' => pclTexte($r['name'] ?? '') ?: 'Tournée ' . (int) ($r['id'] ?? 0),
        'court' => pclTexte($r['short_name'] ?? ''), 'couleur' => preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtolower($c) : '#8d1d2c',
        'actif' => !isset($r['active']) || (int) $r['active'] === 1, 'depart' => pclHeure($r['start_time'] ?? '') ?? '', 'jours' => livJours($r['weekdays'] ?? []),
        'vehicule' => pclTexte($r['vehicle'] ?? ''), 'livreur' => pclTexte($r['driver'] ?? ''), 'retour' => !empty($r['return_to_depot']),
        'maxCommandes' => livEntier($r['max_orders'] ?? null, 1), 'maxBureaux' => livEntier($r['max_offices'] ?? null, 1),
        'coutFixe' => livNombre($r['base_cost'] ?? null), 'coutKm' => livNombre($r['cost_per_km'] ?? null),
        'codes' => pclTexte($r['postcodes'] ?? ''), 'depot' => pclTexte($r['depot_address'] ?? ''), 'sites' => livIds($r['site_ids'] ?? [])];
}

/** Un site de livraison (un point d'arrêt). `bureaux` : ses bureaux, réunis de la ligne et des liens bureau ↔ site. */
function livSite(array $s, array $liens = []): array
{
    $b = livIds(array_merge((array) ($s['office_ids'] ?? []), isset($s['office_id']) ? [$s['office_id']] : [],
        array_map(static fn ($l) => $l['office_id'] ?? 0, array_filter($liens, static fn ($l) => (int) ($l['delivery_site_id'] ?? 0) === (int) ($s['id'] ?? -1) && (!isset($l['active']) || (int) $l['active'] === 1)))));
    return ['id' => (int) ($s['id'] ?? 0), 'version' => (int) ($s['version'] ?? 0), 'nom' => pclTexte($s['name'] ?? '') ?: 'Site ' . (int) ($s['id'] ?? 0),
        'adresse' => pclTexte($s['address'] ?? ''), 'cp' => pclTexte($s['postal_code'] ?? ''), 'ville' => pclTexte($s['city'] ?? ''),
        'acces' => livEntier($s['access_minutes'] ?? null), 'actif' => !isset($s['active']) || (int) $s['active'] !== 0, 'bureaux' => $b,
        'lat' => livNombre($s['latitude'] ?? null), 'lng' => livNombre($s['longitude'] ?? null),
        // Le client du site (`id_client`) et son bureau propre (`office_id`, celui que `delivery-sites/save` porte), pour
        // la fiche d'un site existant (04/12/2026, audit A, gênant 9) ; le bureau ne se change pas une fois posé (comme au panel).
        'client' => livEntier($s['id_client'] ?? null, 1), 'bureauPropre' => livEntier($s['office_id'] ?? null, 1) ?? (livIds($s['office_ids'] ?? [])[0] ?? null)];
}

/** Un horaire (`delivery-hub` › schedules) : le jour, le créneau, l'heure limite, les jours avant, le maximum de commandes. */
function livHoraire(array $h): array
{
    return ['id' => (int) ($h['id'] ?? 0), 'tournee' => (int) ($h['route_id'] ?? 0), 'jour' => (int) ($h['weekday'] ?? 0),
        'de' => pclHeure($h['start_time'] ?? '') ?? '', 'a' => pclHeure($h['end_time'] ?? '') ?? '', 'limite' => pclHeure($h['cutoff_time'] ?? '') ?? '',
        'avant' => (int) ($h['cutoff_days_before'] ?? 0), 'max' => livEntier($h['capacity'] ?? null, 1)];
}

function livFermeture(array $f): array
{
    $k = pclTexte($f['kind'] ?? 'other');
    return ['id' => (int) ($f['id'] ?? 0), 'tournee' => livEntier($f['route_id'] ?? null, 1), 'date' => livDate($f['date'] ?? '') ?? pclTexte($f['date'] ?? ''),
        'type' => in_array($k, LIV_TYPES_FERMETURE, true) ? $k : 'other', 'raison' => pclTexte($f['reason'] ?? '')];
}

/** Une personne d'un bureau (`delivery-hub` › members). Ses bureaux : `memberships` [{office_id, department_id}], ou `office_ids`. */
function livMembre(array $m): array
{
    $liens = is_array($m['memberships'] ?? null) ? $m['memberships'] : array_map(static fn ($id) => ['office_id' => $id], (array) ($m['office_ids'] ?? []));
    $B = [];
    foreach ($liens as $l) { if (is_array($l) && (int) ($l['office_id'] ?? 0) > 0) { $B[] = ['bureau' => (int) $l['office_id'], 'dep' => livEntier($l['department_id'] ?? null, 1)]; } }
    return ['id' => (int) ($m['client_id'] ?? $m['id'] ?? 0), 'prenom' => pclTexte($m['name'] ?? ''), 'nom' => pclTexte($m['surname'] ?? ''),
        'email' => pclTexte($m['email'] ?? ''), 'tel' => pclTexte($m['phone'] ?? ''), 'societe' => pclTexte($m['company_name'] ?? ''), 'tva' => pclTexte($m['tax_number'] ?? ''),
        'rue' => pclTexte($m['street'] ?? ''), 'num' => pclTexte($m['street_number'] ?? ''), 'cp' => pclTexte($m['zip'] ?? ''), 'ville' => pclTexte($m['city'] ?? ''),
        'bureaux' => $B, 'livre' => !empty($m['office_delivery']), 'bloque' => !empty($m['blocked']), 'b2b' => !empty($m['is_b2b']),
        'actif' => !isset($m['active']) || (int) $m['active'] !== 0, 'commandes' => (int) ($m['orders_count'] ?? 0), 'total' => round((float) ($m['orders_total'] ?? 0), 2),
        'derniere' => pclTexte($m['last_order'] ?? '') ?: null];
}

/** Une commande à livrer du jour (`delivery-routes` › orders) : rien de son contact, son nom, son bureau, ses sites possibles. */
function livCommande(array $o): array
{
    $nom = pclTexte($o['client_name'] ?? '') ?: trim(implode(' ', array_filter([pclTexte($o['company_name'] ?? ''), pclTexte($o['client_first_name'] ?? ''), pclTexte($o['client_surname'] ?? '')])));
    return ['id' => (int) ($o['id'] ?? $o['id_order'] ?? 0), 'client' => $nom !== '' ? $nom : 'Client ' . (int) ($o['id_client'] ?? 0), 'retrait' => pclTexte($o['pick_up_datetime'] ?? ''),
        'bureau' => livEntier($o['office_id'] ?? null, 1), 'bureauNom' => pclTexte($o['office_name'] ?? ''),
        'sites' => is_array($o['eligible_site_ids'] ?? null) ? livIds($o['eligible_site_ids']) : null,
        'candidats' => array_values(array_map(static fn ($c) => ['id' => (int) ($c['id'] ?? 0), 'nom' => pclTexte($c['name'] ?? ''), 'sites' => livIds($c['site_ids'] ?? (isset($c['delivery_site_id']) ? [$c['delivery_site_id']] : []))],
            array_filter((array) ($o['office_candidates'] ?? []), 'is_array')))];
}

/**
 * Tout ce que montrent les quatre pages, assemblé (fonction pure) depuis `delivery-routes?date=` (`$ov`) et `delivery-hub`
 * (`$hub`, null s'il ne se lit pas : les tournées et les sites restent, sans horaires, fermetures, personnes ni départements).
 */
function livAssembler(array $ov, ?array $hub, int $shop, string $date): array
{
    $routes = livLignes($ov['routes'] ?? [], $shop);
    $sitesB = livLignes($ov['sites'] ?? [], $shop);
    $liens = $hub !== null ? livLignes($hub['office_sites'] ?? [], $shop) : [];
    // Un bureau que le hub ne relie à aucun site, mais que les tournées du jour livrent (`delivery_site_id`) : ce lien compte aussi.
    $relies = array_map(static fn ($l) => (int) ($l['office_id'] ?? 0), $liens);
    $liensSites = $liens;
    foreach (livLignes($ov['offices'] ?? [], $shop) as $o) {
        if (livEntier($o['delivery_site_id'] ?? null, 1) && !in_array((int) ($o['id'] ?? 0), $relies, true)) { $liensSites[] = ['office_id' => (int) $o['id'], 'delivery_site_id' => (int) $o['delivery_site_id'], 'active' => 1]; }
    }
    $T = array_map('livTournee', $routes);
    $S = array_values(array_filter(array_map(static fn ($s) => livSite($s, $liensSites), $sitesB), static fn ($s) => $s['id'] > 0));
    $H = $hub !== null ? array_values(array_filter(array_map('livHoraire', livLignes($hub['schedules'] ?? [], $shop)), static fn ($h) => $h['jour'] >= 1 && $h['jour'] <= 7)) : [];
    usort($H, static fn ($a, $b) => [$a['tournee'], $a['jour'], $a['de']] <=> [$b['tournee'], $b['jour'], $b['de']]);
    $F = $hub !== null ? array_map('livFermeture', livLignes($hub['closures'] ?? [], $shop)) : [];
    usort($F, static fn ($a, $b) => strcmp($a['date'], $b['date']));
    $M = $hub !== null ? array_values(array_filter(array_map('livMembre', livLignes($hub['members'] ?? [], $shop)), static fn ($m) => $m['id'] > 0)) : [];
    $Dp = $hub !== null ? array_values(array_map(static fn ($d) => ['id' => (int) ($d['id'] ?? 0), 'nom' => pclTexte($d['name'] ?? ''), 'bureau' => (int) ($d['office_id'] ?? 0)], livLignes($hub['departments'] ?? [], $shop))) : [];
    $A = array_values(array_map(static fn ($a) => ['id' => (int) ($a['id'] ?? 0), 'commande' => (int) ($a['id_order'] ?? 0), 'tournee' => (int) ($a['route_id'] ?? 0),
        'site' => livEntier($a['site_id'] ?? null, 1), 'retrait' => pclTexte($a['pick_up_datetime'] ?? ''), 'perime' => !empty($a['stale'])], livLignes($ov['assignments'] ?? [], $shop)));
    $C = array_values(array_filter(array_map('livCommande', array_filter((array) ($ov['orders'] ?? []), 'is_array')), static fn ($c) => $c['id'] > 0));

    // Les bureaux : ceux du hub (statut, ville, TVA), complétés de ceux des tournées du jour (société, site).
    $ovB = [];
    foreach (livLignes($ov['offices'] ?? [], $shop) as $o) { $ovB[(int) ($o['id'] ?? 0)] = $o; }
    $societes = [];
    foreach ((array) ($ov['clients'] ?? []) as $c) { if (is_array($c) && pclTexte($c['company_name'] ?? '') !== '') { $societes[(int) ($c['id'] ?? 0)] = pclTexte($c['company_name']); } }
    $hubB = $hub !== null ? livLignes($hub['offices'] ?? [], $shop) : [];
    $ids = array_values(array_unique(array_merge(array_map(static fn ($o) => (int) ($o['id'] ?? 0), $hubB), array_keys($ovB))));
    $parId = [];
    foreach ($hubB as $o) { $parId[(int) ($o['id'] ?? 0)] = $o; }
    $B = [];
    foreach ($ids as $id) {
        if ($id <= 0) { continue; }
        $h = $parId[$id] ?? []; $o = $ovB[$id] ?? [];
        $L = [];
        foreach ($liens as $l) { if ((int) ($l['office_id'] ?? 0) === $id) { $L[] = ['id' => (int) ($l['id'] ?? 0), 'site' => livEntier($l['delivery_site_id'] ?? null, 1), 'actif' => !isset($l['active']) || (int) $l['active'] === 1]; } }
        if (!$L && livEntier($o['delivery_site_id'] ?? null, 1)) { $L[] = ['id' => (int) ($o['office_site_id'] ?? 0), 'site' => (int) $o['delivery_site_id'], 'actif' => true]; }
        $lien = null;
        foreach ($L as $l) { if ($l['actif'] && $l['site']) { $lien = $l; break; } }
        $B[] = ['id' => $id, 'nom' => pclTexte($h['name'] ?? $o['name'] ?? '') ?: 'Bureau ' . $id,
            'societe' => $societes[(int) ($o['id_company_client'] ?? $h['id_company_client'] ?? 0)] ?? pclTexte($h['company_name'] ?? ''),
            'statut' => pclTexte($h['status'] ?? '') ?: 'active', 'ville' => pclTexte($h['primary_city'] ?? $h['city'] ?? ''), 'cp' => pclTexte($h['primary_postal_code'] ?? $h['postal_code'] ?? ''),
            'tva' => pclTexte($h['tax_number'] ?? ''), 'site' => $lien['site'] ?? null, 'lien' => $lien['id'] ?? null, 'liens' => $L,
            'personnes' => count(array_filter($M, static fn ($m) => (bool) array_filter($m['bureaux'], static fn ($x) => $x['bureau'] === $id)))];
    }
    usort($B, static fn ($a, $b) => strcasecmp($a['nom'], $b['nom']));
    $clients = $hub !== null ? array_slice(array_values(array_filter(array_map(static fn ($c) => ['id' => (int) ($c['id'] ?? $c['client_id'] ?? 0),
        'nom' => pclTexte($c['company_name'] ?? '') ?: trim(pclTexte($c['name'] ?? '') . ' ' . pclTexte($c['surname'] ?? '')), 'email' => pclTexte($c['email'] ?? ''), 'tel' => pclTexte($c['phone'] ?? '')],
        array_filter((array) ($hub['clients'] ?? []), 'is_array')), static fn ($c) => $c['id'] > 0 && $c['nom'] !== '')), 0, 3000) : [];

    // Chaque tournée : ses horaires, ce jour (roule-t-elle ? fermée ?), ses commandes affectées et son maximum du jour.
    $jour = (int) date('N', strtotime($date . ' 12:00:00'));
    foreach ($T as &$t) {
        $t['horaires'] = array_values(array_filter($H, static fn ($h) => $h['tournee'] === $t['id']));
        // Un jour peut avoir plusieurs créneaux (04/12/2026) : le maximum du jour est leur somme, si chacun en a un.
        $HJ = array_values(array_filter($t['horaires'], static fn ($h) => $h['jour'] === $jour));
        $hj = $HJ && !array_filter($HJ, static fn ($h) => $h['max'] === null) ? ['max' => array_sum(array_column($HJ, 'max'))] : null;
        $t['ferme'] = (bool) array_filter($F, static fn ($f) => $f['date'] === $date && ($f['tournee'] === null || $f['tournee'] === $t['id']));
        $t['roule'] = $t['actif'] && in_array($jour, $t['jours'], true) && !$t['ferme'];
        $t['commandes'] = count(array_filter($A, static fn ($a) => $a['tournee'] === $t['id']));
        $t['max'] = $hj['max'] ?? $t['maxCommandes'];
    }
    unset($t);
    usort($T, static fn ($a, $b) => [!$a['actif'], $a['depart'], $a['nom']] <=> [!$b['actif'], $b['depart'], $b['nom']]);
    return ['date' => $date, 'depot' => pclTexte($ov['depot_address'] ?? '') ?: null, 'tournees' => $T, 'sites' => $S, 'bureaux' => $B, 'membres' => $M,
        'departements' => $Dp, 'fermetures' => $F, 'affectations' => $A, 'commandes' => $C, 'clients' => $clients];
}

/** La tournée telle que `delivery-routes/wizard` la reçoit, depuis la ligne de TF Buddy (ses arrêts partent à côté). */
function livRouteCorps(array $r): array
{
    $c = ['id' => (int) ($r['id'] ?? 0), 'version' => (int) ($r['version'] ?? 0), 'name' => pclTexte($r['name'] ?? ''), 'start_time' => pclHeure($r['start_time'] ?? '') ?? '',
        'weekdays' => livJours($r['weekdays'] ?? []), 'active' => !isset($r['active']) || (int) $r['active'] === 1 ? 1 : 0, 'return_to_depot' => empty($r['return_to_depot']) ? 0 : 1];
    foreach (['short_name', 'vehicle', 'driver', 'depot_address', 'postcodes'] as $k) { $c[$k] = pclTexte($r[$k] ?? ''); }
    foreach (['max_orders', 'max_offices'] as $k) { $c[$k] = livEntier($r[$k] ?? null, 1); }
    foreach (['base_cost', 'cost_per_km'] as $k) { if (is_numeric($r[$k] ?? null)) { $c[$k] = (float) $r[$k]; } }
    $coul = pclTexte($r['color'] ?? '');
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $coul)) { $c['color'] = $coul; }
    return $c;
}

/** Un arrêt tel que `delivery-routes/wizard` le reçoit, depuis la ligne du site (le panel fait de même : copySite). */
function livSiteCorps(array $s): array
{
    $c = ['id' => (int) ($s['id'] ?? 0), 'version' => (int) ($s['version'] ?? 0), 'name' => pclTexte($s['name'] ?? ''), 'address' => pclTexte($s['address'] ?? '')];
    foreach (['postal_code', 'city', 'place_id'] as $k) { $c[$k] = pclTexte($s[$k] ?? ''); }
    $a = livEntier($s['access_minutes'] ?? null);
    if ($a !== null) { $c['access_minutes'] = min(1440, $a); }
    foreach (['latitude', 'longitude'] as $k) { $c[$k] = livNombre($s[$k] ?? null); }
    $c['id_client'] = livEntier($s['id_client'] ?? null, 1);
    $c['office_id'] = livEntier($s['office_id'] ?? null, 1) ?? (livIds($s['office_ids'] ?? [])[0] ?? null);
    return $c;
}

/**
 * Ce qu'il faut envoyer à `delivery-routes/wizard` pour qu'un site passe dans la tournée `$cible` (0 : qu'il n'en ait plus
 * aucune), fonction pure. La nouvelle tournée garde ses arrêts et prend le site en dernier ; s'il était sur une autre
 * tournée, TF Buddy l'en retire dans le même geste (`move_from_route_id`). → [[{route, sites, nom}…], null] ou [null, erreur].
 */
function livDeplacer(array $routes, array $sites, int $site, int $cible): array
{
    $parSite = livParId($sites);
    if (!isset($parSite[$site])) { return [null, 'Ce site n’est plus dans TF Buddy : la page se relit.']; }
    $sur = array_values(array_filter($routes, static fn ($r) => is_array($r) && in_array($site, livIds($r['site_ids'] ?? []), true)));
    usort($sur, static fn ($a, $b) => (int) empty($a['active']) <=> (int) empty($b['active']));   // une tournée active d'abord
    if ($cible <= 0) {
        $plans = [];
        foreach ($sur as $r) {
            $L = livArrets($r, $parSite, $site);
            if ($L === null) { return [null, livArretIllisible($r)]; }
            $plans[] = ['route' => livRouteCorps($r), 'sites' => $L, 'nom' => pclTexte($r['name'] ?? '')];
        }
        return [$plans, null];
    }
    $R = array_values(array_filter($routes, static fn ($r) => is_array($r) && (int) ($r['id'] ?? 0) === $cible))[0] ?? null;
    if ($R === null) { return [null, 'Cette tournée n’est plus dans TF Buddy : la page se relit.']; }
    if (in_array($site, livIds($R['site_ids'] ?? []), true)) { return [[], null]; }
    $s = livSiteCorps($parSite[$site]);
    $de = $sur[0] ?? null;
    if ($de !== null && (int) ($de['id'] ?? 0) > 0 && (int) ($de['version'] ?? 0) >= 1) { $s['move_from_route_id'] = (int) $de['id']; $s['move_from_route_version'] = (int) $de['version']; }
    $L = livArrets($R, $parSite);
    if ($L === null) { return [null, livArretIllisible($R)]; }
    $L[] = $s;
    return [[['route' => livRouteCorps($R), 'sites' => $L, 'nom' => pclTexte($R['name'] ?? ''), 'depuis' => $de !== null ? pclTexte($de['name'] ?? '') : null]], null];
}

/**
 * Ce qu'il faut envoyer à `delivery-routes/wizard` pour créer un site directement dans la tournée active `$cible`, fonction
 * pure (Livraison › Sites de livraison › « Nouveau site », validé le 03/12/2026). La tournée garde ses arrêts dans l'ordre ;
 * le nouveau site vient en dernier, sans `id` : TF Buddy le crée (le swagger donne aux arrêts de `wizard` les champs de
 * `delivery-sites/save`). Une tournée inactive est refusée : l'assistant ne la propose pas.
 * → [{route, sites, nom, rang}, null] ou [null, erreur].
 */
function livNouveauSite(array $routes, array $sites, int $cible, array $site): array
{
    $R = array_values(array_filter($routes, static fn ($r) => is_array($r) && (int) ($r['id'] ?? 0) === $cible))[0] ?? null;
    if ($R === null) { return [null, 'Cette tournée n’est plus dans TF Buddy : la page se relit.']; }
    if (isset($R['active']) && (int) $R['active'] !== 1) { return [null, 'Cette tournée n’est plus active : la page se relit.']; }
    $L = livArrets($R, livParId($sites));
    if ($L === null) { return [null, livArretIllisible($R)]; }
    unset($site['id'], $site['version']);
    $L[] = $site;
    return [['route' => livRouteCorps($R), 'sites' => $L, 'nom' => pclTexte($R['name'] ?? ''), 'rang' => count($L)], null];
}

/** Les lignes de sites, par id. */
function livParId(array $sites): array
{
    $P = [];
    foreach ($sites as $s) { if (is_array($s) && (int) ($s['id'] ?? 0) > 0) { $P[(int) $s['id']] = $s; } }
    return $P;
}

/**
 * Les arrêts d'une tournée, dans l'ordre, tels que `wizard` les reçoit (sans `$sauf`). Null si l'un d'eux ne se lit pas :
 * `wizard` remplace tous les arrêts de la tournée, il ne faut donc pas l'appeler avec une liste incomplète.
 */
function livArrets(array $r, array $parSite, int $sauf = 0): ?array
{
    $L = [];
    foreach (livIds($r['site_ids'] ?? []) as $id) {
        if ($id === $sauf) { continue; }
        if (!isset($parSite[$id])) { return null; }
        $L[] = livSiteCorps($parSite[$id]);
    }
    return $L;
}
function livArretIllisible(array $r): string
{
    return 'Un arrêt de la tournée « ' . pclTexte($r['name'] ?? '') . ' » ne se lit pas dans TF Buddy : rien n’est changé, la page se relit.';
}

/**
 * Les horaires à enregistrer et à effacer pour qu'une tournée ait exactement `$nouveaux` (validés par pclTourneeHoraires),
 * fonction pure. Un jour peut avoir plusieurs créneaux (04/12/2026, audit A, bloquant 3) : un créneau envoyé avec son
 * numéro garde ce créneau (s'il est bien de cette tournée) ; les autres reprennent, dans l'ordre, un créneau libre du même
 * jour ; les créneaux qui restent s'effacent. → [enregistrer, effacer].
 */
function livHorairesPlan(array $existants, array $nouveaux, int $route): array
{
    $libres = [];
    foreach ($existants as $h) { if (is_array($h) && (int) ($h['route_id'] ?? 0) === $route && (int) ($h['id'] ?? 0) > 0) { $libres[(int) $h['id']] = $h; } }
    $pris = [];
    foreach ($nouveaux as $i => $n) {
        $id = (int) ($n['id'] ?? 0);
        if ($id > 0 && isset($libres[$id])) { $pris[$i] = $libres[$id]; unset($libres[$id]); }
    }
    foreach ($nouveaux as $i => $n) {
        if (isset($pris[$i])) { continue; }
        foreach ($libres as $id => $h) {
            if ((int) ($h['weekday'] ?? 0) === (int) $n['weekday']) { $pris[$i] = $h; unset($libres[$id]); break; }
        }
    }
    $save = []; $del = [];
    foreach ($nouveaux as $i => $n) {
        unset($n['id']);
        $h = $pris[$i] ?? null;
        $save[] = ['route_id' => $route] + ($h ? ['id' => (int) $h['id'], 'version' => (int) ($h['version'] ?? 0)] : []) + $n;   // capacity null : plus de maximum
    }
    foreach ($libres as $h) { $del[] = ['id' => (int) $h['id'], 'version' => (int) ($h['version'] ?? 0), 'route_id' => $route]; }
    return [$save, $del];
}

/** Ce que la fenêtre « Modifier » envoie, posé sur la tournée de TF Buddy, puis vérifié (pclTourneeRoute). → [corps, null] ou [null, erreur]. */
function livTourneeModifiee(array $r, array $champs): array
{
    $base = livRouteCorps($r);
    $f = array_merge($base, array_intersect_key($champs, array_flip(['name', 'short_name', 'start_time', 'weekdays', 'color', 'vehicle', 'driver', 'depot_address',
        'return_to_depot', 'active', 'postcodes', 'max_orders', 'max_offices', 'base_cost', 'cost_per_km'])));
    // Les codes postaux : inchangés, ils restent tels que TF Buddy les a ; changés, découpés comme au panel (pclCodesPostaux),
    // sans écarter un code d'un autre format (04/12/2026, audit A, erreur 4).
    if (isset($f['postcodes']) && pclTexte($f['postcodes']) !== $base['postcodes']) { $f['postcodes'] = pclCodesPostaux($f['postcodes']); }
    [$c, $err] = pclTourneeRoute($f);
    if ($err !== null) { return [null, $err]; }
    // Un champ vidé se vide dans TF Buddy (pclTourneeRoute ne l'envoie pas, pour garder les valeurs par défaut d'une création).
    foreach (PCL_TOURNEE_TEXTES as $k => $max) { $c[$k] ??= ''; }
    foreach (['max_orders', 'max_offices'] as $k) { $c[$k] ??= null; }
    foreach (['base_cost', 'cost_per_km'] as $k) { $c[$k] ??= 0; }
    unset($c['site_ids']);
    return [['id' => (int) $r['id'], 'version' => (int) ($r['version'] ?? 0)] + $c, null];
}

/**
 * Le corps de `delivery-sites/save` pour un site existant (fonction pure ; 04/12/2026, audit A, gênant 9) : son numéro, sa
 * version, son client (`client` envoyé : 0 l'enlève ; absent : celui de TF Buddy gardé), son bureau (posé s'il n'en a pas ;
 * gardé sinon, un autre est refusé). `$clients`, `$bureaux` : les numéros du magasin (null : pas encore lus).
 * → [corps, null, ['client' => bool, 'bureau' => bool]] ou [null, erreur, null].
 */
function livSiteModifie(array $S, array $corps, array $b, ?array $clients = null, ?array $bureaux = null): array
{
    $bureauAvant = livEntier($S['office_id'] ?? null, 1) ?? (livIds($S['office_ids'] ?? [])[0] ?? null);
    $bureau = (int) ($b['bureau'] ?? 0);
    unset($corps['office_id']);
    if ($bureauAvant !== null && $bureau > 0 && $bureau !== $bureauAvant) { return [null, 'Le bureau de ce site ne se change pas : créez un autre site pour l’autre bureau, ou changez le site du bureau dans Livraison › Bureaux.', null]; }
    if ($bureauAvant === null && $bureau > 0 && $bureaux !== null && !in_array($bureau, $bureaux, true)) { return [null, 'Ce bureau n’est pas un bureau du magasin dans TF Buddy : la page se relit.', null]; }
    $clientAvant = livEntier($S['id_client'] ?? null, 1);
    $client = array_key_exists('client', $b) ? ((int) $b['client'] > 0 ? (int) $b['client'] : null) : $clientAvant;
    if ($client !== null && $client !== $clientAvant && $clients !== null && !in_array($client, $clients, true)) { return [null, 'Ce client n’est pas un client du magasin dans TF Buddy.', null]; }
    $office = $bureauAvant ?? ($bureau > 0 ? $bureau : null);
    return [['id' => (int) $S['id'], 'version' => (int) ($S['version'] ?? 0), 'id_client' => $client] + $corps + ($office !== null ? ['office_id' => $office] : []), null,
        ['client' => $client !== $clientAvant, 'bureau' => $bureauAvant === null && $bureau > 0]];
}

/** livSiteModifie avec ce qu'il faut lire : le client ou le bureau qui changent sont vérifiés dans TF Buddy, et le compte du
 *  magasin est exigé (une écriture nouvelle : le compte TF Buddy du magasin seul, et le bon). → [corps, null] ou [null, réponse]. */
function livSiteExistant(int $shop, array $S, array $corps, array $b, array $ov): array
{
    [$c, $err, $ch] = livSiteModifie($S, $corps, $b);
    if ($err !== null) { http_response_code(422); return [null, ['error' => $err]]; }
    if (!$ch['client'] && !$ch['bureau']) { return [$c, null]; }
    if (($x = btqBonMagasin($shop, 'le client ou le bureau d’un site')) !== null) { return [null, $x]; }
    [$hub] = livLireHub($shop);
    $ids = static fn ($L) => array_values(array_filter(array_map(static fn ($x) => (int) ($x['id'] ?? $x['client_id'] ?? 0), livLignes($L, $shop)), static fn ($i) => $i > 0));
    $clients = array_values(array_unique(array_merge($ids($hub['clients'] ?? []), $ids($ov['clients'] ?? []))));
    $bureaux = array_values(array_unique(array_merge($ids($hub['offices'] ?? []), $ids($ov['offices'] ?? []))));
    [$c, $err] = livSiteModifie($S, $corps, $b, $clients, $bureaux);
    if ($err !== null) { http_response_code(422); return [null, ['error' => $err, 'relire' => str_contains($err, 'relit')]]; }
    return [$c, null];
}

/**
 * Les arrêts d'une tournée dans un nouvel ordre, tels que `wizard` les reçoit (fonction pure ; 04/12/2026, audit A,
 * gênant 4 : monter, descendre, retirer d'une seule tournée, ajouter un site existant à une position, appliquer l'ordre
 * optimisé). `$avant` : les arrêts que l'écran a lus (s'ils ont changé dans TF Buddy, rien n'est fait) ; `$ordre` : les
 * sites voulus, dans l'ordre (un site absent est retiré de cette tournée seulement ; un site d'une autre tournée y reste
 * aussi, comme au panel). → [{route, sites, nom, retires, ajoutes}, null] ou [null, erreur].
 */
function livArretsOrdonnes(array $R, array $sites, array $avant, array $ordre): array
{
    $actuels = livIds($R['site_ids'] ?? []);
    if (livIds($avant) !== $actuels) { return [null, 'Les arrêts de cette tournée ont changé dans TF Buddy entre-temps : la page se relit.']; }
    $O = livIds($ordre);
    if (count($O) !== count(array_filter((array) $ordre, 'is_scalar'))) { return [null, 'Un arrêt en double, ou illisible.']; }
    if (count($O) > 100) { return [null, 'Cent arrêts au plus.']; }
    if ($O === $actuels) { return [null, 'Rien n’a changé.']; }
    if (isset($R['active']) && (int) $R['active'] !== 1 && array_diff($O, $actuels)) { return [null, 'Cette tournée n’est pas active : on n’y ajoute pas de site.']; }
    $P = livParId($sites);
    $L = [];
    foreach ($O as $id) {
        if (!isset($P[$id])) { return [null, 'Un de ces sites n’est plus dans TF Buddy : la page se relit.']; }
        $L[] = livSiteCorps($P[$id]);
    }
    return [['route' => livRouteCorps($R), 'sites' => $L, 'nom' => pclTexte($R['name'] ?? ''),
        'retires' => array_values(array_diff($actuels, $O)), 'ajoutes' => array_values(array_diff($O, $actuels))], null];
}

/** L'itinéraire calculé (`preview`), pour l'écran. */
function livItineraire($d): array
{
    $d = pclDonnee($d);
    $n = static fn ($k) => is_numeric($d[$k] ?? null) ? (float) $d[$k] : null;
    return ['km' => $n('km'), 'minutes' => $n('minutes'), 'total' => $n('total_minutes'), 'attente' => $n('wait_minutes'), 'cout' => $n('cost'),
        'coutFixe' => $n('base_cost'), 'coutDistance' => $n('distance_cost'), 'depart' => pclHeure($d['start_time'] ?? ''), 'complet' => isset($d['schedule_complete']) ? (bool) $d['schedule_complete'] : null,
        'optimise' => !empty($d['optimized']),
        'arrets' => array_values(array_map(static fn ($s) => ['id' => livEntier($s['id'] ?? null, 1), 'index' => livEntier($s['client_index'] ?? null), 'nom' => pclTexte($s['name'] ?? ''), 'arrivee' => pclHeure($s['arrival'] ?? '') ?? (pclTexte($s['arrival'] ?? '') ?: null),
            'trajet' => livNombre($s['travel_minutes'] ?? null), 'attente' => livNombre($s['wait_minutes'] ?? null), 'retard' => ($s['late'] ?? null) === true],
            array_filter((array) ($d['stops'] ?? []), 'is_array')))];
}

/** Le site d'une commande dans une tournée : celui de son bureau sur cette tournée, sinon le seul site possible qui y est ; sinon 0. */
function livSiteCommande(array $commande, array $route): int
{
    $sur = livIds($route['site_ids'] ?? []);
    foreach ((array) ($commande['office_candidates'] ?? []) as $c) {
        foreach (livIds($c['site_ids'] ?? (isset($c['delivery_site_id']) ? [$c['delivery_site_id']] : [])) as $s) { if (in_array($s, $sur, true)) { return $s; } }
    }
    if (is_array($commande['eligible_site_ids'] ?? null)) {
        $L = array_values(array_intersect(livIds($commande['eligible_site_ids']), $sur));
        if (count($L) === 1) { return $L[0]; }
    }
    return 0;
}

/* ── Les appels à TF Buddy ──────────────────────────────────────────────────────────────────────────────────── */

function livChemin(int $shop, string $p): string { return '/panel/shops/' . $shop . '/franchise/' . $p; }

/** `delivery-routes?date=` : [données, réponse] ; données null si TF Buddy ne les donne pas. */
function livLireJour(int $shop, string $date): array
{
    $r = pclTf('GET', livChemin($shop, 'delivery-routes?' . http_build_query(['date' => $date])), null, 25);
    $d = $r['code'] >= 200 && $r['code'] < 300 ? pclDonnee($r['corps']) : null;
    return [is_array($d) && is_array($d['routes'] ?? null) ? $d : null, $r];
}

function livLireHub(int $shop): array
{
    $r = pclTf('GET', livChemin($shop, 'delivery-hub'), null, 25);
    $d = $r['code'] >= 200 && $r['code'] < 300 ? pclDonnee($r['corps']) : null;
    return [is_array($d) ? $d : null, $r];
}

/** Un refus ou une erreur de TF Buddy sur une écriture, dit au magasin (le texte va dans `error`, que l'écran montre). */
function livEchec(array $r, string $quoi): array
{
    // Le refus de livEcrire avant tout envoi (sans compte du magasin, ou celui d'un autre magasin) : tel quel, avec son code.
    if (isset($r['bonMagasin'])) { http_response_code((int) $r['code']); return $r['bonMagasin']; }
    // Sans réponse, l'écriture a pu passer : elle n'est pas rejouée, l'écran relit avant de recommencer.
    if (!empty($r['incertain'])) {
        http_response_code(504);
        return ['error' => 'TF Buddy n’a pas répondu pour ' . $quoi . ' : issue incertaine, relisez avant de recommencer.', 'incertain' => true, 'relire' => true];
    }
    if (!empty($r['magasinExpire'])) { return tfaRefusMagasin('La session TF Buddy du magasin a expiré : reconnectez-vous, puis recommencez.') + ['magasinExpire' => true]; }
    if (!empty($r['refus'])) { http_response_code(403); $x = pclRefusDit($r, $quoi); return $x + ['error' => $x['texte']]; }
    $c = $r['corps'] ?? null;
    $nom = is_array($c) ? strtoupper(pclTexte($c['description'] ?? $c['error'] ?? $c['code'] ?? '')) : '';
    $code = (int) ($r['code'] ?? 0);
    http_response_code($code === 409 ? 409 : ($code >= 400 && $code < 500 ? 422 : 502));
    if (isset(LIV_ERREURS[$nom])) { return ['error' => 'TF Buddy refuse : ' . LIV_ERREURS[$nom] . '.', 'relire' => true]; }
    if ($code === 409) { return ['error' => 'TF Buddy refuse ' . $quoi . ' (' . pclMotif($r) . ') : quelqu’un l’a peut-être modifié entre-temps, ou une limite de la tournée est atteinte. La page se relit.', 'relire' => true]; }
    return ['error' => 'TF Buddy refuse ' . $quoi . ' (' . pclMotif($r) . ').'];
}

/**
 * Une écriture dans TF Buddy : [ok, réponse]. Le compte du magasin seul, et le bon (04/12/2026, audit fonctionnel) : sans
 * lui ou avec celui d'un autre magasin, rien ne part et la réponse porte le refus (`bonMagasin`, que livEchec rend tel
 * quel) ; refusé (une session expirée), le cockpit n'est pas essayé à sa place ; sans réponse, `incertain`, jamais rejouée.
 */
function livEcrire(int $shop, string $chemin, array $corps, int $timeout = 25): array
{
    if (($x = tfaBonMagasin($shop, 'les écritures des tournées')) !== null) { return [false, ['code' => (int) http_response_code(), 'corps' => null, 'refus' => true, 'bonMagasin' => $x]]; }
    return tfaEcrireMagasin('POST', livChemin($shop, $chemin), $corps, $timeout);
}

/* ── Les routes ─────────────────────────────────────────────────────────────────────────────────────────────── */

/** GET /dashboard/livraison?shop=&date= — les quatre pages. */
function ep_livraison(): array
{
    $shop = livShop();
    if ($shop <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    $date = livDate($_GET['date'] ?? '') ?? date('Y-m-d');
    @set_time_limit(60);
    [$ov, $r] = livLireJour($shop, $date);
    if ($ov === null) {
        if ($r['refus']) { return pclRefusDit($r, 'les tournées du magasin'); }
        return ['ok' => false, 'refus' => false, 'motif' => pclMotif($r)];
    }
    [$hub, $rh] = livLireHub($shop);
    $out = ['ok' => true, 'compte' => $r['compte'] ?? null] + livAssembler($ov, $hub, $shop, $date);
    $out['hub'] = $hub !== null ? ['ok' => true] : ['ok' => false, 'motif' => isset(LIV_ERREURS[strtoupper(pclTexte(($rh['corps'] ?? [])['description'] ?? ''))])
        ? ucfirst(LIV_ERREURS[strtoupper(pclTexte($rh['corps']['description']))]) . '.' : 'Les horaires, les fermetures et les personnes ne se lisent pas (' . pclMotif($rh) . ').'];
    return $out;
}

/** La ligne brute d'une liste de TF Buddy, par son numéro. */
function livTrouver(array $L, int $id): ?array
{
    foreach ($L as $x) { if (is_array($x) && (int) ($x['id'] ?? 0) === $id) { return $x; } }
    return null;
}

/** POST /dashboard/livraison/{action}. */
function wr_livraison(string $action): array
{
    $b = body();
    $shop = livShop($b);
    if ($shop <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    $num = static fn (string $k) => (int) ($b[$k] ?? 0);
    $mal = static function (string $m): array { http_response_code(400); return ['error' => $m]; };
    $jour = static function () use ($shop, $b): array {
        [$ov, $r] = livLireJour($shop, livDate($b['date'] ?? '') ?? date('Y-m-d'));
        return [$ov, $r];
    };
    @set_time_limit(90);
    switch ($action) {
        case 'site-tournee': {
            [$ov, $r] = $jour();
            if ($ov === null) { return livEchec($r, 'la lecture des tournées'); }
            [$plans, $err] = livDeplacer(livLignes($ov['routes'], $shop), livLignes($ov['sites'] ?? [], $shop), $num('site'), $num('tournee'));
            if ($err !== null) { http_response_code(409); return ['error' => $err, 'relire' => true]; }
            foreach ($plans as $p) {
                [$ok, $x] = livEcrire($shop, 'delivery-routes/wizard', ['route' => $p['route'], 'sites' => $p['sites']]);
                if (!$ok) { return livEchec($x, 'le changement de tournée'); }
            }
            $s = livTrouver($ov['sites'] ?? [], $num('site'));
            tfaJournal('livraison', $shop, 'site « ' . pclTexte($s['name'] ?? '') . ' » ' . ($num('tournee') > 0 ? 'passé dans la tournée « ' . ($plans[0]['nom'] ?? '') . ' »' : 'retiré de ses tournées') . ' (TF Buddy)');
            return ['ok' => true, 'changements' => count($plans)];
        }
        case 'bureau-site': {
            [$hub, $rh] = livLireHub($shop);
            if ($hub === null) { return livEchec($rh, 'la lecture des bureaux'); }
            $bureau = $num('bureau'); $site = $num('site');
            if ($bureau <= 0) { return $mal('bureau manquant'); }
            $lien = null;
            foreach (livLignes($hub['office_sites'] ?? [], $shop) as $l) { if ((int) ($l['office_id'] ?? 0) === $bureau && (!isset($l['active']) || (int) $l['active'] === 1)) { $lien = $l; break; } }
            if ($site <= 0 && $lien === null) { return ['ok' => true, 'changements' => 0]; }
            $corps = ['office_id' => $bureau, 'site_id' => $site > 0 ? $site : null] + ($lien !== null ? ['office_site_id' => (int) $lien['id']] : []);
            [$ok, $x] = livEcrire($shop, 'delivery-hub/office-site', $corps);
            if (!$ok) { return livEchec($x, 'le site de ce bureau'); }
            tfaJournal('livraison', $shop, 'bureau ' . $bureau . ($site > 0 ? ' livré au site ' . $site : ' détaché de son site') . ' (TF Buddy)');
            return ['ok' => true, 'changements' => 1];
        }
        case 'tournee': {
            [$ov, $r] = $jour();
            if ($ov === null) { return livEchec($r, 'la lecture des tournées'); }
            $R = livTrouver(livLignes($ov['routes'], $shop), $num('id'));
            if ($R === null) { http_response_code(409); return ['error' => 'Cette tournée n’est plus dans TF Buddy : la page se relit.', 'relire' => true]; }
            [$route, $err] = livTourneeModifiee($R, is_array($b['tournee'] ?? null) ? $b['tournee'] : []);
            if ($err !== null) { return $mal($err); }
            $hor = null;
            if (is_array($b['horaires'] ?? null)) {
                [$hor, $errH] = pclTourneeHoraires($b['horaires'], $route['weekdays']);
                if ($errH !== null) { return $mal($errH); }
            }
            // `wizard` remplace tous les arrêts : un arrêt qui ne se lit pas arrête tout (04/12/2026, audit A, erreur 6).
            $arrets = livArrets($R, livParId(livLignes($ov['sites'] ?? [], $shop)));
            if ($arrets === null) { http_response_code(409); return ['error' => livArretIllisible($R), 'relire' => true]; }
            [$ok, $x] = livEcrire($shop, 'delivery-routes/wizard', ['route' => $route, 'sites' => $arrets]);
            if (!$ok) { return livEchec($x, 'la tournée'); }
            $notes = [];
            if ($hor !== null) {
                [$hub, $rh] = livLireHub($shop);
                if ($hub === null) { $notes[] = 'les horaires (' . pclMotif($rh) . ')'; }
                else {
                    [$save, $del] = livHorairesPlan(livLignes($hub['schedules'] ?? [], $shop), $hor, (int) $R['id']);
                    foreach ($save as $h) { [$okH, $xh] = livEcrire($shop, 'delivery-hub/schedule-save', $h); if (!$okH) { $notes[] = 'l’horaire du ' . PCL_JOURS[$h['weekday']] . ' (' . pclMotif($xh) . ')'; } }
                    foreach ($del as $h) { [$okH, $xh] = livEcrire($shop, 'delivery-hub/schedule-delete', $h); if (!$okH) { $notes[] = 'l’effacement d’un horaire (' . pclMotif($xh) . ')'; } }
                }
            }
            tfaJournal('livraison', $shop, 'tournée « ' . $route['name'] . ' » modifiée (TF Buddy)');
            return ['ok' => true, 'avertissement' => $notes ? 'La tournée est enregistrée, mais TF Buddy n’a pas pris ' . implode(' ; ', $notes) . '.' : null];
        }
        case 'tournee-effacer': {
            [$ov, $r] = $jour();
            if ($ov === null) { return livEchec($r, 'la lecture des tournées'); }
            $R = livTrouver(livLignes($ov['routes'], $shop), $num('id'));
            if ($R === null) { return ['ok' => true]; }
            [$ok, $x] = livEcrire($shop, 'delivery-routes/delete', ['id' => (int) $R['id'], 'version' => (int) ($R['version'] ?? 0)]);
            if (!$ok) { return livEchec($x, 'le retrait de la tournée'); }
            tfaJournal('livraison', $shop, 'tournée « ' . pclTexte($R['name'] ?? '') . ' » retirée (TF Buddy)');
            return ['ok' => true];
        }
        case 'itineraire': {
            $date = livDate($b['date'] ?? '') ?? date('Y-m-d');
            [$ov, $r] = livLireJour($shop, $date);
            if ($ov === null) { return livEchec($r, 'la lecture des tournées'); }
            $R = livTrouver(livLignes($ov['routes'], $shop), $num('tournee'));
            if ($R === null) { http_response_code(409); return ['error' => 'Cette tournée n’est plus dans TF Buddy : la page se relit.', 'relire' => true]; }
            // Un arrêt illisible : l'itinéraire serait celui d'une autre tournée, il ne se calcule pas (04/12/2026, audit A, erreur 6).
            $arrets = livArrets($R, livParId(livLignes($ov['sites'] ?? [], $shop)));
            if ($arrets === null) { return ['ok' => false, 'motif' => livArretIllisible($R), 'relire' => true]; }
            if (!$arrets) { return ['ok' => false, 'motif' => 'La tournée n’a pas encore d’arrêt.']; }
            // « Optimiser l'ordre » (gênant 4) : TF Buddy propose un ordre (`client_index`), rien n'est enregistré tant que le
            // magasin ne l'applique pas (l'action `arrets`, avec l'ordre lu ici).
            $opt = !empty($b['optimiser']) && count($arrets) > 2;
            $x = pclTf('POST', livChemin($shop, 'delivery-routes/preview'), ['date' => $date, 'use_schedule' => true, 'route' => livRouteCorps($R), 'sites' => $arrets, 'optimize' => $opt ? 1 : 0], 40);
            if ($x['code'] >= 200 && $x['code'] < 300) {
                $I = livItineraire($x['corps']);
                $ordre = null;
                if ($opt && $I['optimise']) {
                    $idx = pclTourneeOrdre(pclDonnee($x['corps'])['stops'] ?? null, count($arrets));
                    $ids = array_column($arrets, 'id');
                    $ordre = $idx !== null ? array_map(static fn ($i) => $ids[$i], $idx) : null;
                    if ($ordre === $ids) { $ordre = null; }   // déjà le meilleur ordre : rien à appliquer
                }
                return ['ok' => true, 'date' => $date, 'itineraire' => $I, 'optimiser' => $opt, 'avant' => array_column($arrets, 'id'), 'ordre' => $ordre];
            }
            if ($x['refus']) { return pclRefusDit($x, 'le calcul des itinéraires'); }
            return ['ok' => false, 'motif' => $x['code'] === 503 ? 'Le calcul d’itinéraire de TF Buddy (Google) n’est pas disponible pour ce magasin.' : 'L’itinéraire ne se calcule pas (' . pclMotif($x) . ').'];
        }
        case 'fermeture': {
            $d = livDate($b['date'] ?? '');
            if ($d === null) { return $mal('La date de la fermeture est attendue.'); }
            $t = pclTexte($b['type'] ?? 'other'); $raison = pclTexte($b['raison'] ?? '');
            // La raison est obligatoire, comme au panel TF Buddy (04/12/2026, audit A, erreur 7).
            if ($raison === '') { return $mal('La raison de la fermeture est attendue.'); }
            if (mb_strlen($raison) > 500) { return $mal('500 caractères au plus pour la raison.'); }
            $corps = ['date' => $d, 'kind' => in_array($t, LIV_TYPES_FERMETURE, true) ? $t : 'other', 'reason' => $raison, 'route_id' => $num('tournee') > 0 ? $num('tournee') : null];
            if ($num('id') > 0) {
                [$hub, $rh] = livLireHub($shop);
                $F = $hub !== null ? livTrouver(livLignes($hub['closures'] ?? [], $shop), $num('id')) : null;
                if ($F === null) { http_response_code(409); return ['error' => 'Cette fermeture n’est plus dans TF Buddy : la page se relit.', 'relire' => true]; }
                $corps = ['id' => (int) $F['id'], 'version' => (int) ($F['version'] ?? 0)] + $corps;
            }
            [$ok, $x] = livEcrire($shop, 'delivery-hub/closure-save', $corps);
            if (!$ok) { return livEchec($x, 'la fermeture'); }
            tfaJournal('livraison', $shop, 'fermeture du ' . $d . ' enregistrée (TF Buddy)');
            return ['ok' => true];
        }
        case 'fermeture-effacer': {
            [$hub, $rh] = livLireHub($shop);
            if ($hub === null) { return livEchec($rh, 'la lecture des fermetures'); }
            $F = livTrouver(livLignes($hub['closures'] ?? [], $shop), $num('id'));
            if ($F === null) { return ['ok' => true]; }
            [$ok, $x] = livEcrire($shop, 'delivery-hub/closure-delete', ['id' => (int) $F['id'], 'version' => (int) ($F['version'] ?? 0), 'route_id' => livEntier($F['route_id'] ?? null, 1)]);
            if (!$ok) { return livEchec($x, 'le retrait de la fermeture'); }
            tfaJournal('livraison', $shop, 'fermeture du ' . pclTexte($F['date'] ?? '') . ' retirée (TF Buddy)');
            return ['ok' => true];
        }
        case 'site': {
            $nom = pclTexte($b['nom'] ?? ''); $adr = pclTexte($b['adresse'] ?? '');
            if ($nom === '' || mb_strlen($nom) > 160) { return $mal('Le nom du site est attendu (160 caractères au plus).'); }
            if ($adr === '' || mb_strlen($adr) > 500) { return $mal('L’adresse du site est attendue.'); }
            $acces = pclTexte($b['acces'] ?? '');
            if ($acces !== '' && (!ctype_digit($acces) || (int) $acces > 1440)) { return $mal('Le temps sur place : un nombre de minutes.'); }
            $corps = ['name' => $nom, 'address' => $adr, 'postal_code' => mb_substr(pclTexte($b['cp'] ?? ''), 0, 20), 'city' => mb_substr(pclTexte($b['ville'] ?? ''), 0, 200),
                'place_id' => mb_substr(pclTexte($b['placeId'] ?? ''), 0, 200), 'latitude' => is_numeric($b['lat'] ?? null) ? (float) $b['lat'] : null, 'longitude' => is_numeric($b['lng'] ?? null) ? (float) $b['lng'] : null]
                + ($acces !== '' ? ['access_minutes' => (int) $acces] : []) + ($num('bureau') > 0 ? ['office_id' => $num('bureau')] : []);
            if ($num('id') > 0) {
                [$ov, $r] = $jour();
                $S = $ov !== null ? livTrouver(livLignes($ov['sites'] ?? [], $shop), $num('id')) : null;
                if ($S === null) { http_response_code(409); return ['error' => 'Ce site n’est plus dans TF Buddy : la page se relit.', 'relire' => true]; }
                // Le client et le bureau d'un site existant (04/12/2026, audit A, gênant 9) : le client se choisit parmi ceux du
                // magasin ; le bureau se pose s'il n'y en a pas, il ne se change pas ensuite (comme au panel TF Buddy).
                [$corps, $err] = livSiteExistant($shop, $S, $corps, $b, $ov);
                if ($err !== null) { return $err; }
            } elseif ($num('tournee') > 0) {
                // Un nouveau site dans sa tournée : un seul envoi à `wizard` ; si TF Buddy refuse, rien n'est créé.
                [$ov, $r] = $jour();
                if ($ov === null) { return livEchec($r, 'la lecture des tournées'); }
                [$plan, $err] = livNouveauSite(livLignes($ov['routes'], $shop), livLignes($ov['sites'] ?? [], $shop), $num('tournee'), $corps);
                if ($err !== null) { http_response_code(409); return ['error' => $err, 'relire' => true]; }
                [$ok, $x] = livEcrire($shop, 'delivery-routes/wizard', ['route' => $plan['route'], 'sites' => $plan['sites']]);
                if (!$ok) { return livEchec($x, 'le site et sa tournée'); }
                tfaJournal('livraison', $shop, 'site « ' . $nom . ' » créé dans la tournée « ' . $plan['nom'] . ' » (TF Buddy)');
                return ['ok' => true, 'tournee' => $plan['nom'], 'rang' => $plan['rang']];
            }
            [$ok, $x] = livEcrire($shop, 'delivery-sites/save', $corps);
            if (!$ok) { return livEchec($x, 'le site'); }
            tfaJournal('livraison', $shop, 'site « ' . $nom . ' » enregistré (TF Buddy)');
            return ['ok' => true, 'id' => (int) (pclDonnee($x['corps'])['id'] ?? $num('id'))];
        }
        case 'site-effacer': {
            [$ov, $r] = $jour();
            if ($ov === null) { return livEchec($r, 'la lecture des sites'); }
            $S = livTrouver(livLignes($ov['sites'] ?? [], $shop), $num('id'));
            if ($S === null) { return ['ok' => true]; }
            [$ok, $x] = livEcrire($shop, 'delivery-sites/delete', ['id' => (int) $S['id'], 'version' => (int) ($S['version'] ?? 0)]);
            if (!$ok) { return livEchec($x, 'le retrait du site'); }
            tfaJournal('livraison', $shop, 'site « ' . pclTexte($S['name'] ?? '') . ' » retiré (TF Buddy)');
            return ['ok' => true];
        }
        case 'membre': {
            if ($num('client') <= 0) { return $mal('client manquant'); }
            $corps = ['client_id' => $num('client')];
            foreach (LIV_CHAMPS_MEMBRE as $k => $max) {
                if (!array_key_exists($k, (array) ($b['champs'] ?? []))) { continue; }
                $v = pclTexte($b['champs'][$k]);
                if (mb_strlen($v) > $max) { return $mal('Trop long : ' . $k . ' (' . $max . ' caractères au plus).'); }
                $corps[$k] = $v;
            }
            if (($corps['email'] ?? '') !== '' && !filter_var($corps['email'], FILTER_VALIDATE_EMAIL)) { return $mal('Cet e-mail ne semble pas valide.'); }
            if (array_key_exists('name', $corps) && $corps['name'] === '') { return $mal('Le prénom est attendu.'); }
            [$ok, $x] = livEcrire($shop, 'delivery-hub/member-save', $corps);
            if (!$ok) { return livEchec($x, 'la fiche de cette personne'); }
            tfaJournal('livraison', $shop, 'personne ' . $num('client') . ' modifiée (TF Buddy)');
            return ['ok' => true];
        }
        case 'membre-statut': {
            if ($num('client') <= 0) { return $mal('client manquant'); }
            $corps = ['client_id' => $num('client')] + (array_key_exists('bloque', $b) ? ['blocked' => empty($b['bloque']) ? 0 : 1] : []) + (array_key_exists('b2b', $b) ? ['is_b2b' => empty($b['b2b']) ? 0 : 1] : []);
            if (count($corps) === 1) { return $mal('rien à changer'); }
            [$ok, $x] = livEcrire($shop, 'delivery-hub/member-status', $corps);
            if (!$ok) { return livEchec($x, 'le compte de cette personne'); }
            tfaJournal('livraison', $shop, 'personne ' . $num('client') . ($corps['blocked'] ?? null ? ' bloquée' : (isset($corps['blocked']) ? ' débloquée' : '')) . (isset($corps['is_b2b']) ? ($corps['is_b2b'] ? ' en compte B2B' : ' en compte particulier') : '') . ' (TF Buddy)');
            return ['ok' => true];
        }
        case 'membre-bureau': {
            if ($num('client') <= 0 || $num('bureau') <= 0) { return $mal('la personne et le bureau sont attendus'); }
            $retirer = !empty($b['retirer']);
            [$ok, $x] = livEcrire($shop, 'delivery-hub/membership', ['office_id' => $num('bureau'), 'client_id' => $num('client'),
                'department_id' => $num('departement') > 0 ? $num('departement') : null, 'action' => $retirer ? 'remove' : 'add']);
            if (!$ok) { return livEchec($x, $retirer ? 'le retrait de ce bureau' : 'l’ajout à ce bureau'); }
            tfaJournal('livraison', $shop, 'personne ' . $num('client') . ($retirer ? ' retirée du' : ' ajoutée au') . ' bureau ' . $num('bureau') . ' (TF Buddy)');
            return ['ok' => true];
        }
        case 'membre-livraison': {
            if ($num('client') <= 0) { return $mal('client manquant'); }
            $actif = !empty($b['actif']);
            if ($actif && $num('lien') <= 0) { return $mal('Choisissez le site du bureau où la livrer.'); }
            [$ok, $x] = livEcrire($shop, 'delivery-hub/office-delivery', ['client_id' => $num('client'), 'enabled' => $actif ? 1 : 0] + ($actif ? ['office_site_id' => $num('lien')] : []));
            if (!$ok) { return livEchec($x, 'la livraison au bureau'); }
            tfaJournal('livraison', $shop, 'personne ' . $num('client') . ($actif ? ' livrée au bureau' : ' plus livrée au bureau') . ' (TF Buddy)');
            return ['ok' => true];
        }
        case 'arrets': {
            // Les arrêts d'une tournée réordonnés, retirés ou ajoutés (04/12/2026, audit A, gênant 4) : une écriture nouvelle,
            // avec le compte TF Buddy du magasin seul, et le bon ; un seul `wizard`, avec les arrêts lus juste avant.
            if (($x = btqBonMagasin($shop, 'les arrêts d’une tournée')) !== null) { return $x; }
            if (!is_array($b['avant'] ?? null) || !is_array($b['ordre'] ?? null)) { return $mal('les arrêts lus et les arrêts voulus sont attendus'); }
            [$ov, $r] = $jour();
            if ($ov === null) { return livEchec($r, 'la lecture des tournées'); }
            $R = livTrouver(livLignes($ov['routes'], $shop), $num('tournee'));
            if ($R === null) { http_response_code(409); return ['error' => 'Cette tournée n’est plus dans TF Buddy : la page se relit.', 'relire' => true]; }
            [$plan, $err] = livArretsOrdonnes($R, livLignes($ov['sites'] ?? [], $shop), $b['avant'], $b['ordre']);
            if ($err !== null) { http_response_code(409); return ['error' => $err, 'relire' => str_contains($err, 'relit')]; }
            [$ok, $x] = livEcrire($shop, 'delivery-routes/wizard', ['route' => $plan['route'], 'sites' => $plan['sites']]);
            if (!$ok) {
                // Pas de réponse : l'écriture est peut-être passée ; elle n'est jamais rejouée, l'écran le dit et relit.
                if (!empty($x['incertain']) || (int) ($x['code'] ?? 0) === 0) { http_response_code(504); return ['error' => 'Issue incertaine : TF Buddy n’a pas répondu. Relisez la tournée avant de recommencer.', 'incertain' => true, 'relire' => true]; }
                return livEchec($x, 'les arrêts de la tournée');
            }
            tfaJournal('livraison', $shop, 'arrêts de la tournée « ' . $plan['nom'] . ' » : ' . count($plan['sites']) . ' arrêt(s)'
                . ($plan['ajoutes'] ? ', ' . count($plan['ajoutes']) . ' ajouté(s)' : '') . ($plan['retires'] ? ', ' . count($plan['retires']) . ' retiré(s)' : '') . ' (TF Buddy)');
            return ['ok' => true, 'arrets' => count($plan['sites'])];
        }
        case 'affecter':
            return livAffecter($shop, $num('commande'), $num('tournee'), livDate($b['date'] ?? ''), $num('site'));
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}

/**
 * Une commande dans une tournée de TF Buddy (`delivery-assignments`), le jour de sa livraison ; `$tournee` 0 la retire de sa
 * tournée. Le site : celui demandé s'il est sur la tournée, sinon celui de son bureau sur cette tournée (livSiteCommande).
 */
function livAffecter(int $shop, int $commande, int $tournee, ?string $date, int $site = 0): array
{
    if ($date === null || $commande <= 0) { http_response_code(400); return ['error' => 'la commande et le jour sont attendus']; }
    $s = 0;
    if ($tournee > 0) {
        [$ov, $r] = livLireJour($shop, $date);
        if ($ov === null) { return livEchec($r, 'la lecture des tournées'); }
        $R = livTrouver(livLignes($ov['routes'], $shop), $tournee);
        if ($R === null) { http_response_code(409); return ['error' => 'Cette tournée n’est plus dans TF Buddy : la page se relit.', 'relire' => true]; }
        $C = livTrouver((array) ($ov['orders'] ?? []), $commande);
        $s = $site > 0 && in_array($site, livIds($R['site_ids'] ?? []), true) ? $site : ($C !== null ? livSiteCommande($C, $R) : 0);
    }
    [$ok, $x] = livEcrire($shop, 'delivery-assignments', ['id_order' => $commande, 'route_id' => max(0, $tournee), 'site_id' => $s, 'date' => $date]);
    if (!$ok) { return livEchec($x, 'l’affectation de cette commande'); }
    tfaJournal('livraison', $shop, 'commande ' . $commande . ($tournee > 0 ? ' dans la tournée ' . $tournee : ' retirée de sa tournée') . ' (TF Buddy)');
    return ['ok' => true, 'tournee' => max(0, $tournee), 'site' => $s];
}

/* ── Pour la page Commandes (décision du 03/12/2026 : « lire TF Buddy ») ──────────────────────────────────────── */

/**
 * Les tournées de TF Buddy au format de la page Commandes (pcoJournee, pcoPeriode : id, nom, depart, retour, livreur,
 * vehicule, jours « 12345 », bureaux dans l'ordre des arrêts), fonction pure. Un arrêt, c'est un site : chacun de ses
 * bureaux (`bureau`, et le client pro du bureau s'il est connu), ou le site lui-même s'il n'a pas de bureau. `retour` : la
 * fin du créneau du jour + 30 min, sinon le départ + 2 h (TF Buddy ne donne pas d'heure de retour sans calcul d'itinéraire).
 * Une tournée inactive ou fermée ce jour-là n'y est pas. Avec : `manuels` [commande => tournée] (les affectations de
 * TF Buddy), `siteDe` [commande => site], `bureauDe` [commande => bureau], `aLivrer` [commande => true] (les commandes que
 * TF Buddy compte à livrer ce jour-là).
 */
function livTourneesPourCommandes(array $ov, ?array $hub, int $shop, string $date): array
{
    $A = livAssembler($ov, $hub, $shop, $date);
    $sites = []; foreach ($A['sites'] as $s) { $sites[$s['id']] = $s; }
    $bur = []; foreach ($A['bureaux'] as $b) { $bur[$b['id']] = $b; }
    $clientDe = [];
    foreach (livLignes($ov['offices'] ?? [], $shop) as $o) { $clientDe[(int) ($o['id'] ?? 0)] = (int) ($o['id_company_client'] ?? 0); }
    $jour = (int) date('N', strtotime($date . ' 12:00:00'));
    $plus = static fn (string $h, int $min) => $h === '' ? '' : sprintf('%02d:%02d', intdiv((((int) substr($h, 0, 2)) * 60 + (int) substr($h, 3, 2) + $min) % 1440, 60), (((int) substr($h, 0, 2)) * 60 + (int) substr($h, 3, 2) + $min) % 60);
    $out = [];
    foreach ($A['tournees'] as $t) {
        if (!$t['actif'] || $t['ferme']) { continue; }
        $HJ = array_values(array_filter($t['horaires'], static fn ($h) => $h['jour'] === $jour));
        $hj = $HJ ? end($HJ) : null;   // le dernier créneau du jour (triés par début) : l'heure de retour
        $B = []; $o = 0;
        foreach ($t['sites'] as $sid) {
            $s = $sites[$sid] ?? null;
            if ($s === null) { continue; }
            $o++;
            if (!$s['bureaux']) { $B[] = ['client' => 0, 'bureau' => null, 'site' => $sid, 'nom' => $s['nom'], 'consigne' => $s['adresse'], 'ordre' => $o]; continue; }
            foreach ($s['bureaux'] as $bid) { $B[] = ['client' => $clientDe[$bid] ?? 0, 'bureau' => $bid, 'site' => $sid, 'nom' => $bur[$bid]['nom'] ?? 'Bureau ' . $bid, 'consigne' => $s['nom'], 'ordre' => $o]; }
        }
        $out[] = ['id' => $t['id'], 'nom' => $t['nom'], 'depart' => $t['depart'] ?: '08:00', 'retour' => $hj && $hj['a'] !== '' ? $plus($hj['a'], 30) : $plus($t['depart'] ?: '08:00', 120),
            'livreur' => $t['livreur'], 'vehicule' => $t['vehicule'], 'jours' => implode('', $t['jours']), 'couleur' => $t['couleur'], 'bureaux' => $B];
    }
    $manuels = []; $siteDe = []; $bureauDe = []; $aLivrer = []; $candidatsDe = [];
    foreach ($A['affectations'] as $a) {
        if ($a['tournee'] > 0 && $a['commande'] > 0) { $manuels[$a['commande']] = $a['tournee']; if ($a['site']) { $siteDe[$a['commande']] = $a['site']; } }
    }
    foreach ($A['commandes'] as $c) {
        $aLivrer[$c['id']] = true;
        $b = $c['bureau'] ?? (count($c['candidats']) === 1 ? $c['candidats'][0]['id'] : null);
        if ($b) { $bureauDe[$c['id']] = $b; }
        // Plusieurs bureaux possibles (`office_candidates`, 04/12/2026, lot 4, audit A gênant 5) : le magasin choisit le site.
        elseif (count($c['candidats']) > 1) { $candidatsDe[$c['id']] = array_values(array_filter($c['candidats'], static fn ($x) => $x['id'] > 0)); }
    }
    return ['tournees' => $out, 'manuels' => $manuels, 'siteDe' => $siteDe, 'bureauDe' => $bureauDe, 'aLivrer' => $aLivrer, 'candidatsDe' => $candidatsDe];
}

/**
 * Les tournées et les affectations de TF Buddy pour la page Commandes : un jour (et le lendemain, pour « demain »), ou chaque
 * jour d'une période (un appel par jour). → ['ok', 'refus', 'motif', 'parJour' => [date => livTourneesPourCommandes()]] ; un jour
 * qui ne se lit pas manque (ses commandes restent sans tournée).
 */
function livPourCommandes(int $shop, array $jours): array
{
    [$hub] = livLireHub($shop);
    $out = ['ok' => true, 'refus' => false, 'motif' => null, 'parJour' => []];
    foreach ($jours as $d) {
        [$ov, $r] = livLireJour($shop, $d);
        if ($ov === null) {
            if ($out['parJour'] === []) { return ['ok' => false, 'refus' => (bool) $r['refus'], 'motif' => $r['refus'] ? pclRefusDit($r, 'les tournées du magasin')['texte'] : 'Les tournées de TF Buddy ne se lisent pas (' . pclMotif($r) . ').', 'parJour' => []]; }
            continue;
        }
        $out['parJour'][$d] = livTourneesPourCommandes($ov, $hub, $shop, $d);
    }
    return $out;
}

function livRoute(string $method, string $path): ?array
{
    if ($path !== '/dashboard/livraison' && !str_starts_with($path, '/dashboard/livraison/')) { return null; }
    if ($method === 'GET' && $path === '/dashboard/livraison') { return ep_livraison(); }
    if ($method === 'POST' && preg_match('#^/dashboard/livraison/(site-tournee|bureau-site|tournee|tournee-effacer|itineraire|fermeture|fermeture-effacer|site|site-effacer|membre|membre-statut|membre-bureau|membre-livraison|affecter|arrets)$#', $path, $m)) {
        return wr_livraison($m[1]);
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
