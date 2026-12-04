<?php
declare(strict_types=1);

/**
 * La barre du haut : Rechercher et Notifications (03/12/2026, module 14 du transfert de TF Buddy ; Sam : « fais tout »).
 *
 * Repris de la barre du panel TF Buddy (dépôt ThaiZu/tfb-panel : `views/page_components/navbar.twig`, la recherche globale ;
 * `views/layouts/base.twig` et `controllers/Communication/NotificationController.php`, la cloche, et
 * `views/communication/notification_history.twig`, l'historique ; `core/NotificationRouteMap.php`, où mène une
 * notification). Au dashboard : deux boutons à droite du titre de chaque page (maquette `rail-transfert-tfb`, variante
 * validée), `panel/public/dashboard/barre.js`.
 *
 *   GET  /dashboard/barre/recherche?q=&type=       la recherche de TF Buddy (`GET /search?q&types`) : clients, offres, tickets
 *   GET  /dashboard/barre/notifications             celles du magasin à lire (`GET /shops/{s}/notifications?status=published`)
 *   GET  /dashboard/barre/notifications/lues?page=  l'historique (`GET /shops/{s}/notifications/read?limit&offset`)
 *   GET  /dashboard/barre/alertes                   la licence et les redevances, s'il y a quelque chose à faire (04/12/2026)
 *   POST /dashboard/barre/notifications/lue {id}    marquer lue (`POST /notifications/{id}/read`), si elle est relue parmi
 *                                                   celles du magasin
 *
 * Le compte TF Buddy du magasin seul, et le bon (`btqBonMagasin` : TF Buddy ne compare ni la recherche ni les
 * notifications au magasin du jeton). Rien n'est gardé au cockpit.
 *  - Une ligne de résultat mène à une page du dashboard (la fiche du client, l'offre, le ticket), jamais à une adresse du
 *    panel TF Buddy ; un résultat qui dit appartenir à un autre magasin est écarté.
 *  - Une notification est montrée en texte (TF Buddy l'insère en HTML dans le panel) ; elle mène à une page du dashboard
 *    par sa clé (`action_url` symbolique, ou `source_type`) ou par le début de son adresse ; sinon nulle part.
 *  - Marquer lue : la notification est relue parmi celles du magasin, l'employé est celui du jeton.
 */

const BAR_TYPES = ['client' => 'Clients', 'offer' => 'Offres', 'transaction' => 'Tickets'];
const BAR_PRIORITES = ['info', 'warning', 'urgent', 'success'];
const BAR_PAR_PAGE = 20;
/** Où mène une notification : sa clé (celle de `NotificationRouteMap` du panel) → [page du dashboard, onglet]. */
const BAR_DESTINATIONS = [
    'suppliers_list' => ['matieres', 'fournisseurs'], 'supplier_details' => ['matieres', 'fournisseurs'],
    'orders_list' => ['cmdfour', null], 'order_details' => ['cmdfour', null],
    'catalog_products' => ['produits', 'tarifs'], 'catalog_product_details' => ['produits', 'tarifs'],
    'price_change_batch' => ['matieres', 'tarifs'], 'price_change_batch_details' => ['matieres', 'tarifs'],
    'complaints_list' => ['reclamation', null], 'complaint_reviewed' => ['reclamation', null],
    'dashboard' => ['ops', null], 'settings' => ['reglages', null],
    'case_requests' => ['assistance', 'demandes'],
    'royalty_invoice_details' => ['redevances', null], 'royalties_list' => ['redevances', null],
];
/** Une adresse du panel (« /royalties/… ») : son premier segment → la clé. */
const BAR_CHEMINS = [
    'suppliers' => 'suppliers_list', 'orders' => 'orders_list', 'catalog' => 'catalog_products', 'price-change-batches' => 'price_change_batch',
    'material-complaints' => 'complaints_list', 'dashboard' => 'dashboard', 'settings' => 'settings', 'cases' => 'case_requests', 'royalties' => 'royalties_list',
];
const BAR_PAGES = ['matieres' => 'Matières', 'cmdfour' => 'Commandes fournisseurs', 'produits' => 'Produits', 'reclamation' => 'Réclamations', 'ops' => 'Opérationnel',
    'reglages' => 'Réglages TF Buddy', 'assistance' => 'Assistance', 'redevances' => 'Redevances'];

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────── */

/** Une ligne de résultat, en liste blanche, avec sa page du dashboard ; null si illisible ou d'un autre magasin. */
function barResultatDe($r, int $shop): ?array
{
    if (!is_array($r)) { return null; }
    $type = strtolower(pclTexte($r['type'] ?? ''));
    if (!isset(BAR_TYPES[$type]) || !is_numeric($r['id'] ?? null) || (int) $r['id'] <= 0) { return null; }
    foreach (['id_shop', 'shop_id', 'shop'] as $k) {
        if (isset($r[$k]) && is_numeric($r[$k]) && (int) $r[$k] !== $shop) { return null; }
    }
    $id = (int) $r['id'];
    $aller = match ($type) { 'client' => ['vue' => 'clients', 'client' => $id], 'offer' => ['vue' => 'offres', 'voir' => $id], default => ['vue' => 'caisse', 'onglet' => 'tickets', 'ticket' => $id] };
    $titre = mb_substr(pclTexte($r['title'] ?? ''), 0, 120);
    return ['type' => $type, 'id' => $id, 'titre' => $titre !== '' ? $titre : '#' . $id, 'sousTitre' => mb_substr(pclTexte($r['subtitle'] ?? ''), 0, 160),
        'par' => mb_substr(pclTexte($r['matched_by'] ?? ''), 0, 60), 'aller' => $aller];
}
/** Les résultats d'une recherche : la liste à plat (`results`) ou par groupe (`groups.{type}.results`). */
function barResultats($d, int $shop): array
{
    $d = is_array($d) ? $d : [];
    $L = is_array($d['results'] ?? null) ? $d['results'] : [];
    if ($L === [] && is_array($d['groups'] ?? null)) {
        foreach ($d['groups'] as $t => $g) {
            foreach (is_array($g['results'] ?? null) ? $g['results'] : [] as $r) { $L[] = is_array($r) && !isset($r['type']) ? $r + ['type' => $t] : $r; }
        }
    }
    $o = []; $vus = [];
    foreach ($L as $r) {
        $x = barResultatDe($r, $shop);
        if ($x === null || isset($vus[$x['type'] . ':' . $x['id']])) { continue; }
        $vus[$x['type'] . ':' . $x['id']] = true;
        $o[] = $x;
    }
    return array_slice($o, 0, 60);
}

/** Où mène une notification : sa clé symbolique, le début de son adresse, ou sa source ; null sinon. */
function barDestination($url, $source): ?array
{
    $cle = null;
    $u = pclTexte($url);
    if ($u !== '' && $u[0] !== '/' && isset(BAR_DESTINATIONS[$u])) { $cle = $u; }
    elseif ($u !== '' && $u[0] === '/') {
        $seg = strtolower(explode('/', ltrim(preg_replace('#^/(panel|api/v1)/#', '/', $u) ?? $u, '/'))[0] ?? '');
        $cle = BAR_CHEMINS[$seg] ?? null;
    }
    if ($cle === null && isset(BAR_DESTINATIONS[pclTexte($source)])) { $cle = pclTexte($source); }
    if ($cle === null) { return null; }
    [$vue, $onglet] = BAR_DESTINATIONS[$cle];
    return ['vue' => $vue, 'page' => BAR_PAGES[$vue]] + ($onglet !== null ? ['onglet' => $onglet] : []);
}
/** Une notification, en liste blanche : le message en texte, sa priorité, sa page. */
function barNotifDe($n): ?array
{
    if (!is_array($n) || !is_numeric($n['id'] ?? null) || (int) $n['id'] <= 0) { return null; }
    $p = strtolower(pclTexte($n['priority'] ?? ''));
    $date = static fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2})?/', pclTexte($v), $m) ? $m[0] : null;
    $aller = barDestination($n['action_url'] ?? null, $n['source_type'] ?? null);
    if ($aller === null && is_numeric($n['batch_id'] ?? null)) { $aller = barDestination('price_change_batch', null); }
    // Achats, lot 4 (04/12/2026) : un changement de prix s'ouvre sur son lot, dans Matières › Tarifs (relu au serveur des Achats).
    $lot = is_numeric($n['batch_id'] ?? null) ? (int) $n['batch_id'] : (in_array(strtolower(pclTexte($n['source_type'] ?? '')), ['price_change_batch', 'price_change_batch_details'], true) && is_numeric($n['source_id'] ?? null) ? (int) $n['source_id'] : 0);
    if ($aller !== null && ($aller['onglet'] ?? null) === 'tarifs' && $lot > 0) { $aller['lot'] = $lot; }
    $lib = mb_substr(pclTexte($n['action_label'] ?? ''), 0, 40);
    $o = ['id' => (int) $n['id'], 'titre' => mb_substr(rglTexteDe($n['title'] ?? ''), 0, 160) ?: 'Notification', 'texte' => mb_substr(rglTexteDe($n['message'] ?? ''), 0, 800),
        'priorite' => in_array($p, BAR_PRIORITES, true) ? $p : 'info', 'le' => $date($n['visible_from'] ?? null) ?? $date($n['created_at'] ?? null),
        'aller' => $aller, 'libelle' => $aller !== null ? ($lib !== '' ? $lib : 'Ouvrir ' . $aller['page']) : null];
    if (array_key_exists('last_read_at', $n) || array_key_exists('read_count', $n)) {
        $o['lueLe'] = $date($n['last_read_at'] ?? null);
        $o['fois'] = is_numeric($n['read_count'] ?? null) ? max(0, (int) $n['read_count']) : null;
    }
    return $o;
}
function barNotifs($L): array
{
    return array_values(array_filter(array_map('barNotifDe', is_array($L) ? (array_is_list($L) ? $L : ($L['notifications'] ?? [])) : [])));
}

/* ── Les routes ─────────────────────────────────────────────────────────────────────────────── */

function ep_barre_recherche(int $shop): array
{
    $q = trim(preg_replace('/\s+/u', ' ', pclTexte($_GET['q'] ?? '')) ?? '');
    $type = pclTexte($_GET['type'] ?? '');
    if (mb_strlen($q) < 2) { return astErreur(422, 'Tapez deux lettres au moins.'); }
    if (mb_strlen($q) > 80) { return astErreur(422, 'Recherche trop longue (80 caractères au plus).'); }
    if ($type !== '' && $type !== 'tous' && !isset(BAR_TYPES[$type])) { return astErreur(422, 'Type inconnu.'); }
    if (($x = btqBonMagasin($shop, 'la recherche')) !== null) { return $x; }
    $types = isset(BAR_TYPES[$type]) ? $type : implode(',', array_keys(BAR_TYPES));
    $r = btqMagasin('GET', '/search?' . http_build_query(['q' => $q, 'types' => $types]));
    if (!btqOk($r)) { return btqEchec($r ?? ['code' => 0], 'la recherche', 'la recherche'); }
    $R = barResultats(cpgDonnees($r['corps']) ?? [], $shop);
    $n = array_fill_keys(array_keys(BAR_TYPES), 0);
    foreach ($R as $x) { $n[$x['type']]++; }
    return ['ok' => true, 'q' => $q, 'resultats' => $R, 'nombres' => $n, 'types' => BAR_TYPES];
}

/** Les notifications à lire du magasin, lues dans TF Buddy : [liste, null] ou [null, échec]. */
function barALire(int $shop): array
{
    $r = btqMagasin('GET', '/shops/' . $shop . '/notifications?status=published');
    if (!btqOk($r)) { return [null, btqEchec($r ?? ['code' => 0], 'les notifications', 'les notifications')]; }
    return [barNotifs(cpgDonnees($r['corps']) ?? []), null];
}
function ep_barre_notifications(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les notifications')) !== null) { return $x; }
    [$L, $e] = barALire($shop);
    if ($L === null) { return $e; }
    return ['ok' => true, 'notifications' => $L, 'n' => count($L)];
}
function ep_barre_notifications_lues(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les notifications')) !== null) { return $x; }
    $page = max(0, min(50, (int) (is_numeric($_GET['page'] ?? null) ? $_GET['page'] : 0)));
    $r = btqMagasin('GET', '/shops/' . $shop . '/notifications/read?' . http_build_query(['limit' => BAR_PAR_PAGE + 1, 'offset' => $page * BAR_PAR_PAGE]));
    if (!btqOk($r)) { return btqEchec($r ?? ['code' => 0], 'l’historique des notifications', 'l’historique des notifications'); }
    $L = barNotifs(cpgDonnees($r['corps']) ?? []);
    return ['ok' => true, 'notifications' => array_slice($L, 0, BAR_PAR_PAGE), 'page' => $page, 'suite' => count($L) > BAR_PAR_PAGE];
}
function wr_barre_notification_lue(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les notifications')) !== null) { return $x; }
    $id = is_int($b['id'] ?? null) || (is_string($b['id'] ?? null) && ctype_digit($b['id'])) ? (int) $b['id'] : 0;
    if ($id <= 0) { return astErreur(422, 'Notification illisible.'); }
    $emp = rglEmploye();
    if ($emp === null) { return astErreur(409, 'Le compte TF Buddy connecté ne dit pas qui il est : reconnectez-le.'); }
    [$L, $e] = barALire($shop);
    if ($L === null) { return $e; }
    if (!in_array($id, array_column($L, 'id'), true)) { return astErreur(404, 'Cette notification n’est plus à lire pour ce magasin ; la liste est relue.') + ['notifications' => $L, 'n' => count($L)]; }
    // Le corps du panel TF Buddy (NotificationService::markAsRead) : l'employé, le magasin, la notification, l'instant de la
    // lecture (04/12/2026, E14 : `id_notification` et `date_read` manquaient).
    $r = btqMagasin('POST', '/notifications/' . $id . '/read', ['id_employee' => $emp, 'id_shop' => $shop, 'id_notification' => $id, 'date_read' => barMaintenant()]);
    if (!btqOk($r)) { return btqEchec($r ?? ['code' => 0], 'la notification', 'les notifications'); }
    return ep_barre_notifications($shop);
}

/** L'instant du magasin (« AAAA-MM-JJ HH:MM:SS », Bruxelles), comme `date('Y-m-d H:i:s')` du panel. */
function barMaintenant(): string { return (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s'); }

/* ── Les alertes licence et redevances (04/12/2026, audit A § 10, gênant 11) ───────────────────────────────────
 * Le panel TF Buddy montre deux pastilles en haut de chaque page (`/panel/billing/status`, `/panel/royalties/billing-status`).
 * Ici, un seul endroit discret : une ligne de texte devant Rechercher, seulement quand il y a quelque chose à faire, sans
 * badge ; un clic mène à Réglages › Abonnement ou à Trésorerie › Redevances. Rien n'est gardé. */

/** La licence, ce qu'il faut en dire en haut ; null si elle est active (rien à dire). */
function barAlerteLicence($d): ?array
{
    if (!is_array($d) || !isset($d['license_status'])) { return null; }
    $L = rglLicenceDe($d);
    $date = static fn (?string $j) => $j !== null ? substr($j, 8, 2) . '/' . substr($j, 5, 2) : null;
    $aller = ['vue' => 'reglages', 'onglet' => 'abonnement'];
    return match ($L['statut']) {
        'active' => null,
        'trialing' => ['ton' => 'faible', 'texte' => 'Licence TF Buddy en essai' . ($L['jusquau'] !== null ? ' jusqu’au ' . $date($L['jusquau']) : ''), 'aller' => $aller],
        'past_due' => ['ton' => 'ko', 'texte' => 'Licence TF Buddy : paiement échoué' . ($L['grace'] !== null ? ', à régler avant le ' . $date($L['grace']) : ''), 'aller' => $aller],
        default => ['ton' => 'ko', 'texte' => 'Licence TF Buddy ' . mb_strtolower($L['statutNom']) . ' : action requise', 'aller' => $aller],
    };
}
/** Les redevances, ce qu'il faut en dire en haut ; null si le compte est à jour (ou l'échéance à plus de 7 jours). */
function barAlerteRedevances($d): ?array
{
    if (!is_array($d) || $d === []) { return null; }
    $E = redEtatDe($d);
    $aller = ['vue' => 'redevances'];
    $eur = static fn ($m) => number_format((float) $m, 2, ',', ' ') . ' €';
    if ($E['bloque']) { return ['ton' => 'ko', 'texte' => 'Redevances en retard : compte bloqué', 'aller' => $aller]; }
    if ($E['etat'] === 'retard') { return ['ton' => 'ko', 'texte' => 'Redevances en retard' . ($E['du'] > 0 ? ' : ' . $eur($E['du']) : ''), 'aller' => $aller]; }
    if ($E['etat'] === 'bientot' && $E['jours'] !== null && $E['jours'] <= 7) {
        return ['ton' => 'faible', 'texte' => 'Redevances : échéance ' . ($E['prochaineLe'] !== null ? 'le ' . substr($E['prochaineLe'], 8, 2) . '/' . substr($E['prochaineLe'], 5, 2) : 'proche')
            . ($E['prochaineMontant'] !== null ? ' (' . $eur($E['prochaineMontant']) . ')' : ''), 'aller' => $aller];
    }
    return null;
}
/** GET /dashboard/barre/alertes — la licence et les redevances, s'il y a quelque chose à faire. Sans le compte du magasin
 *  (ou avec celui d'un autre magasin) : rien, en silence (la barre ne réclame pas de connexion pour cela). */
function ep_barre_alertes(int $shop): array
{
    if (btqBonMagasin($shop, 'les alertes') !== null) { http_response_code(200); return ['ok' => true, 'alertes' => []]; }
    $A = [];
    $l = btqMagasin('GET', '/panel/billing/status');
    if (btqOk($l) && ($x = barAlerteLicence(cpgDonnees($l['corps']))) !== null) { $A[] = ['quoi' => 'licence'] + $x; }
    $r = btqMagasin('GET', '/panel/royalties/billing-status');
    if (btqOk($r) && ($x = barAlerteRedevances(cpgDonnees($r['corps']))) !== null) { $A[] = ['quoi' => 'redevances'] + $x; }
    return ['ok' => true, 'alertes' => $A];
}

function barRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/barre/')) { return null; }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { http_response_code(503); return ['ok' => false, 'error' => 'TF Buddy n’est pas configuré au cockpit']; }
    $inconnue = static function (): array { http_response_code(404); return ['error' => 'route inconnue']; };
    if ($method === 'GET') {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($path) {
            '/dashboard/barre/recherche' => ep_barre_recherche($shop),
            '/dashboard/barre/notifications' => ep_barre_notifications($shop),
            '/dashboard/barre/notifications/lues' => ep_barre_notifications_lues($shop),
            '/dashboard/barre/alertes' => ep_barre_alertes($shop),
            default => $inconnue(),
        };
    }
    if ($method === 'POST') {
        $b = body();
        $shop = achShop($b);
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($path) {
            '/dashboard/barre/notifications/lue' => wr_barre_notification_lue($b, $shop),
            default => $inconnue(),
        };
    }
    return $inconnue();
}
