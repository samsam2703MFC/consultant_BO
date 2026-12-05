#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des lectures, sans en-têtes déjà partis

/**
 * Tests de la barre du haut, Rechercher et Notifications (panel/src/barre_tfb.php, 03/12/2026, module 14 du transfert) —
 * sans base, sans réseau.
 *
 *   php panel/bin/tests_barre.php
 *
 * Les formes (un résultat, sa page du dashboard ; une notification en texte, sa page) ; puis les routes avec un TF Buddy
 * en doublure : le compte du magasin, et le bon ; un résultat d'un autre magasin écarté ; marquer lue seulement une
 * notification relue parmi celles du magasin, par l'employé du jeton.
 */

// --- doublures -----------------------------------------------------------------------
final class PanelApi
{
    public static function configured(): bool { return true; }
}
$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 3; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corps'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return $GLOBALS['shopJeton'] === null ? ['sub' => 57] : ['sub' => 57, 'id_shop' => $GLOBALS['shopJeton']]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    $GLOBALS['envois'][] = ['magasin', $m, $p, $b];
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? [404, ['description' => 'NOT_FOUND_TEST']];
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corps']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void { $GLOBALS['journal'][] = $m; }

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/boutique_tfb.php';
require __DIR__ . '/../src/campagnes_tfb.php';
require __DIR__ . '/../src/assistance_tfb.php';
require __DIR__ . '/../src/redevances_tfb.php';
require_once __DIR__ . '/../src/doc_magasin.php';
require __DIR__ . '/../src/reglages_tfb.php';
require __DIR__ . '/../src/barre_tfb.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function get(string $chemin, array $q = []): array { $_GET = $q + ['shop' => '3']; http_response_code(200); $GLOBALS['envois'] = []; return barRoute('GET', $chemin) ?? ['nul' => true]; }
function post(string $chemin, array $b): array { $_GET = []; $GLOBALS['corps'] = $b + ['shop' => 3]; http_response_code(200); $GLOBALS['envois'] = []; return barRoute('POST', $chemin) ?? ['nul' => true]; }
function envoyes(string $m = ''): array { return array_values(array_filter($GLOBALS['envois'], static fn ($e) => $e[0] === 'magasin' && ($m === '' || $e[1] === $m))); }
function propre($x): bool { return !preg_match('/LEURRE|<script|alert\\(|\\/Clients\\//', (string) json_encode($x)); }
$ok200 = static fn ($d) => [200, ['success' => true, 'data' => $d]];
$_SERVER['HTTP_HOST'] = 'cockpit.exemple.be'; $_SERVER['HTTPS'] = 'on';


echo "Les formes\n";
$r = barResultatDe(['type' => 'client', 'id' => 1018, 'title' => 'Louis Lambert', 'subtitle' => '+32 488 · Gosselies', 'matched_by' => 'nom', 'url' => '/Clients/1018?LEURRE', 'email' => 'LEURRE'], 3);
verifie('client : titre, sous-titre, trouvé par, sa fiche', $r === ['type' => 'client', 'id' => 1018, 'titre' => 'Louis Lambert', 'sousTitre' => '+32 488 · Gosselies', 'par' => 'nom', 'aller' => ['vue' => 'clients', 'client' => 1018]]);
verifie('client : ni adresse du panel ni e-mail', propre($r));
verifie('offre : Vendre › Offres, ouverte', barResultatDe(['type' => 'offer', 'id' => 5101, 'title' => 'Offre'], 3)['aller'] === ['vue' => 'offres', 'voir' => 5101]);
verifie('ticket : la Caisse, Tickets, ouvert', barResultatDe(['type' => 'transaction', 'id' => 9, 'title' => ''], 3)['aller'] === ['vue' => 'caisse', 'onglet' => 'tickets', 'ticket' => 9]);
verifie('ticket sans titre : #id', barResultatDe(['type' => 'transaction', 'id' => 9], 3)['titre'] === '#9');
verifie('type inconnu, id illisible : écartés', barResultatDe(['type' => 'invoice', 'id' => 7], 3) === null && barResultatDe(['type' => 'client', 'id' => 0], 3) === null && barResultatDe('x', 3) === null);
verifie('un autre magasin (id_shop, shop_id, shop) : écarté', barResultatDe(['type' => 'client', 'id' => 1, 'id_shop' => 5], 3) === null && barResultatDe(['type' => 'client', 'id' => 1, 'shop_id' => '5'], 3) === null
    && barResultatDe(['type' => 'client', 'id' => 1, 'shop' => 5], 3) === null && barResultatDe(['type' => 'client', 'id' => 1, 'id_shop' => 3], 3) !== null);
$G = barResultats(['groups' => ['client' => ['results' => [['id' => 1, 'title' => 'A'], ['id' => 1, 'title' => 'A']]], 'offer' => ['results' => [['id' => 2, 'title' => 'B']]]]], 3);
verifie('résultats par groupe : le type du groupe, sans doublon', array_map(static fn ($x) => $x['type'] . $x['id'], $G) === ['client1', 'offer2']);
verifie('résultats : soixante au plus', count(barResultats(['results' => array_map(static fn ($i) => ['type' => 'client', 'id' => $i], range(1, 80))], 3)) === 60);

verifie('destination : clé symbolique', barDestination('royalty_invoice_details', null) === ['vue' => 'redevances', 'page' => 'Redevances']);
verifie('destination : onglet', barDestination('price_change_batch', null) === ['vue' => 'matieres', 'page' => 'Matières', 'onglet' => 'tarifs']);
verifie('destination : adresse du panel (/cases/…, /panel/royalties/…)', barDestination('/cases/requests', null)['vue'] === 'assistance' && barDestination('/panel/royalties/invoices/4', null)['vue'] === 'redevances');
verifie('destination : la source quand la clé manque', barDestination(null, 'complaint_reviewed')['vue'] === 'reclamation' && barDestination('', 'suppliers_list')['onglet'] === 'fournisseurs');
verifie('destination inconnue ou externe : aucune', barDestination('https://evil.example/x', null) === null && barDestination('/inconnu/1', null) === null && barDestination('pirate', 'pirate') === null && barDestination(null, null) === null);
$N = barNotifDe(['id' => 72, 'title' => 'Prix &amp; <b>matières</b>', 'message' => '<p>Les prix changent.</p><script>alert("LEURRE")</script><img src=x onerror=alert(1)>', 'priority' => 'URGENT',
    'visible_from' => '2026-12-02 09:30:00', 'created_at' => '2026-12-01 08:00:00', 'source_type' => 'price_change_batch', 'source_id' => 12, 'action_label' => '']);
verifie('notification : titre et message en texte, sans script', $N['titre'] === 'Prix & matières' && $N['texte'] === 'Les prix changent.' && propre($N));
verifie('notification : priorité, date de visibilité, page et libellé par défaut', $N['priorite'] === 'urgent' && $N['le'] === '2026-12-02 09:30' && $N['aller']['vue'] === 'matieres' && $N['libelle'] === 'Ouvrir Matières');
verifie('notification : priorité inconnue → info ; sans page, sans libellé', barNotifDe(['id' => 1, 'priority' => 'pirate', 'action_label' => 'Aller'])['priorite'] === 'info' && barNotifDe(['id' => 1, 'action_label' => 'Aller'])['libelle'] === null);
verifie('notification lue : lue le, combien de fois', ($l = barNotifDe(['id' => 1, 'last_read_at' => '2026-11-30 10:00:00', 'read_count' => '3']))['lueLe'] === '2026-11-30 10:00' && $l['fois'] === 3);
verifie('notification d’un lot de prix sans clé : Matières › Tarifs', barNotifDe(['id' => 1, 'batch_id' => 4])['aller']['onglet'] === 'tarifs');
// Achats, lot 4 (04/12/2026) : la notification mène au lot (relu et contrôlé au serveur des Achats).
verifie('changement de prix : le lot suit (source_id, batch_id) ; pas pour une autre page', ($N['aller']['lot'] ?? 0) === 12 && barNotifDe(['id' => 1, 'batch_id' => 4])['aller']['lot'] === 4
    && !isset(barNotifDe(['id' => 1, 'action_url' => 'royalty_invoice_details', 'source_id' => 41])['aller']['lot']));
verifie('notifications illisibles écartées', count(barNotifs([['id' => 1], ['id' => 0], 'x', null])) === 1 && barNotifs(['notifications' => [['id' => 2]]])[0]['id'] === 2);

echo "\nLe compte du magasin\n";
$GLOBALS['jeton'] = null;
foreach (['notifications' => [], 'notifications/lues' => [], 'recherche' => ['q' => 'lam']] as $o => $q) {
    $x = get('/dashboard/barre/' . $o, $q);
    verifie("sans le compte du magasin : $o refusé, rien envoyé", ($x['refus'] ?? false) && http_response_code() === 403 && $GLOBALS['envois'] === []);
}
$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 5;
verifie('jeton d’un autre magasin : recherche refusée, rien envoyé', (get('/dashboard/barre/recherche', ['q' => 'lam'])['refus'] ?? false) && $GLOBALS['envois'] === []);
verifie('jeton d’un autre magasin : notifications refusées, rien envoyé', (get('/dashboard/barre/notifications')['refus'] ?? false) && $GLOBALS['envois'] === []);
verifie('jeton d’un autre magasin : marquer lue refusé, rien envoyé', (post('/dashboard/barre/notifications/lue', ['id' => 71])['refus'] ?? false) && $GLOBALS['envois'] === []);
$GLOBALS['shopJeton'] = 3;
verifie('route inconnue : 404', isset(get('/dashboard/barre/pirate')['error']) && http_response_code() === 404);
verifie('hors de la barre : pas pour ce module', barRoute('GET', '/dashboard/reglages/profil') === null);

echo "\nRechercher\n";
$GLOBALS['rep']['GET /search?q=lam&types=client%2Coffer%2Ctransaction'] = $ok200(['query' => 'lam', 'count' => 4, 'results' => [
    ['type' => 'client', 'id' => 1018, 'title' => 'Louis Lambert', 'url' => '/Clients/1018'], ['type' => 'client', 'id' => 99001, 'id_shop' => 5, 'title' => 'LEURRE'],
    ['type' => 'offer', 'id' => 5101, 'title' => 'Offre 5101'], ['type' => 'invoice', 'id' => 7, 'title' => 'LEURRE']]]);
$x = get('/dashboard/barre/recherche', ['q' => '  lam ']);
verifie('recherche : les trois types demandés, la phrase nettoyée', $x['ok'] && envoyes()[0][2] === '/search?q=lam&types=client%2Coffer%2Ctransaction' && $x['q'] === 'lam');
verifie('recherche : le client d’un autre magasin et le type inconnu écartés', array_column($x['resultats'], 'id') === [1018, 5101] && $x['nombres'] === ['client' => 1, 'offer' => 1, 'transaction' => 0] && propre($x));
$GLOBALS['rep']['GET /search?q=3202&types=transaction'] = $ok200(['results' => [['type' => 'transaction', 'id' => 9, 'title' => 'Ticket']]]);
verifie('recherche d’un seul type', get('/dashboard/barre/recherche', ['q' => '3202', 'type' => 'transaction'])['resultats'][0]['type'] === 'transaction');
verifie('une lettre : 422 sans appel', !(get('/dashboard/barre/recherche', ['q' => 'l'])['ok'] ?? true) && http_response_code() === 422 && $GLOBALS['envois'] === []);
verifie('81 caractères : 422 sans appel', !(get('/dashboard/barre/recherche', ['q' => str_repeat('a', 81)])['ok'] ?? true) && http_response_code() === 422 && $GLOBALS['envois'] === []);
verifie('type inconnu : 422 sans appel', !(get('/dashboard/barre/recherche', ['q' => 'lam', 'type' => 'invoice'])['ok'] ?? true) && http_response_code() === 422 && $GLOBALS['envois'] === []);
$GLOBALS['rep']['GET /search?q=zzz&types=client%2Coffer%2Ctransaction'] = [502, ['error' => 'search_failed']];
verifie('TF Buddy en panne : refus dit, pas de résultat', !(get('/dashboard/barre/recherche', ['q' => 'zzz'])['ok'] ?? true));

echo "\nNotifications\n";
$n = static fn (int $id, array $plus = []) => $plus + ['id' => $id, 'title' => 'N' . $id, 'message' => 'm', 'priority' => 'info', 'status' => 'published'];
$GLOBALS['rep']['GET /shops/3/notifications?status=published'] = $ok200([$n(71, ['action_url' => 'royalty_invoice_details']), $n(73)]);
$x = get('/dashboard/barre/notifications');
verifie('à lire : deux, le nombre', $x['ok'] && $x['n'] === 2 && $x['notifications'][0]['aller']['vue'] === 'redevances');
$GLOBALS['rep']['GET /shops/3/notifications/read?limit=21&offset=20'] = $ok200(array_map(static fn ($i) => $n($i, ['last_read_at' => '2026-11-01 10:00:00', 'read_count' => 1]), range(1, 21)));
$x = get('/dashboard/barre/notifications/lues', ['page' => '1']);
verifie('lues : page 2, vingt, une suite', $x['ok'] && count($x['notifications']) === 20 && $x['suite'] && $x['page'] === 1 && envoyes()[0][2] === '/shops/3/notifications/read?limit=21&offset=20');
get('/dashboard/barre/notifications/lues', ['page' => '-4']);
verifie('lues : page illisible → la première', envoyes()[0][2] === '/shops/3/notifications/read?limit=21&offset=0');
$GLOBALS['rep']['POST /notifications/73/read'] = [204, null];
$x = post('/dashboard/barre/notifications/lue', ['id' => 73]);
$p = envoyes('POST');
verifie('marquer lue : relue, puis l’employé du jeton et le magasin', $x['ok'] && count($p) === 1 && $p[0][2] === '/notifications/73/read' && $p[0][3]['id_employee'] === 57 && $p[0][3]['id_shop'] === 3);
// Le corps complet du panel (NotificationService::markAsRead ; 04/12/2026, E14, audit A gênant 12 / erreur 9).
verifie('marquer lue : avec id_notification et date_read (AAAA-MM-JJ HH:MM:SS)', ($p[0][3]['id_notification'] ?? null) === 73 && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) ($p[0][3]['date_read'] ?? '')) === 1, json_encode($p[0][3]));
$x = post('/dashboard/barre/notifications/lue', ['id' => 999]);
verifie('marquer lue une notification d’ailleurs : 404, rien envoyé, la liste rendue', !$x['ok'] && http_response_code() === 404 && envoyes('POST') === [] && count($x['notifications']) === 2);
verifie('marquer lue sans id : 422 sans appel', !(post('/dashboard/barre/notifications/lue', ['id' => 'x'])['ok'] ?? true) && http_response_code() === 422 && $GLOBALS['envois'] === []);
$GLOBALS['rep']['GET /shops/3/notifications?status=published'] = [401, ['description' => 'EXPIRED']];
$x = get('/dashboard/barre/notifications');
verifie('session expirée : refus du compte du magasin', !$x['ok'] && ($x['refus'] ?? false) && ($x['magasinExpire'] ?? false));

echo "Les alertes licence et redevances (04/12/2026, audit A, gênant 11)\n";
verifie('licence active : rien à dire', barAlerteLicence(['license_status' => 'active', 'valid_until' => '2027-01-01']) === null);
$a = barAlerteLicence(['license_status' => 'trialing', 'trial_end' => '2026-12-20T00:00:00Z']);
verifie('licence en essai : en gris, la date, vers Réglages › Abonnement', $a['ton'] === 'faible' && str_contains($a['texte'], '20/12') && $a['aller'] === ['vue' => 'reglages', 'onglet' => 'abonnement'], json_encode($a));
$a = barAlerteLicence(['license_status' => 'past_due', 'grace_period_until' => '2026-12-10']);
verifie('licence impayée : en bordeaux, avant la fin du délai', $a['ton'] === 'ko' && str_contains($a['texte'], 'paiement échoué') && str_contains($a['texte'], '10/12'));
verifie('licence annulée : action requise', barAlerteLicence(['license_status' => 'canceled'])['ton'] === 'ko' && barAlerteLicence(['x' => 1]) === null && barAlerteLicence(null) === null);
verifie('redevances à jour : rien', barAlerteRedevances(['payment_state' => 'ok']) === null && barAlerteRedevances([]) === null);
$a = barAlerteRedevances(['overdue_invoice_ids' => [4], 'amount_due' => '312.5', 'currency' => 'EUR']);
verifie('redevances en retard : en bordeaux, le montant, vers Trésorerie › Redevances', $a['ton'] === 'ko' && str_contains($a['texte'], '312,50') && $a['aller'] === ['vue' => 'redevances'], json_encode($a));
verifie('compte bloqué : dit', str_contains(barAlerteRedevances(['is_blocked' => true])['texte'], 'bloqué'));
$a = barAlerteRedevances(['upcoming_invoice_id' => 9, 'upcoming_amount_due' => 280, 'upcoming_due_date' => '2026-12-08', 'days_until_due' => 4]);
verifie('échéance dans 4 jours : en gris, la date et le montant', $a['ton'] === 'faible' && str_contains($a['texte'], '08/12') && str_contains($a['texte'], '280,00'), json_encode($a));
verifie('échéance dans 12 jours : rien encore', barAlerteRedevances(['upcoming_invoice_id' => 9, 'upcoming_amount_due' => 280, 'days_until_due' => 12]) === null);
$GLOBALS['rep']['GET /panel/billing/status'] = $ok200(['license_status' => 'past_due', 'grace_period_until' => '2026-12-10', 'stripe_customer_id' => 'LEURRE']);
$GLOBALS['rep']['GET /panel/royalties/billing-status'] = $ok200(['overdue_invoice_ids' => [4], 'amount_due' => 100]);
$x = get('/dashboard/barre/alertes');
verifie('les deux alertes, lues avec le compte du magasin, rien d’autre', $x['ok'] && array_column($x['alertes'], 'quoi') === ['licence', 'redevances'] && count(envoyes()) === 3 && envoyes('POST') === [] && propre($x), json_encode($x));
$GLOBALS['rep']['GET /panel/royalties/billing-status'] = [500, null];
verifie('redevances muettes : la licence seule, sans erreur', array_column(get('/dashboard/barre/alertes')['alertes'], 'quoi') === ['licence']);
$GLOBALS['shopJeton'] = 5;
$x = get('/dashboard/barre/alertes');
verifie('le compte d’un autre magasin : rien, en silence, sans appel', $x === ['ok' => true, 'alertes' => [], 'etats' => []] && http_response_code() === 200 && envoyes() === []);
$GLOBALS['shopJeton'] = 3; $GLOBALS['jeton'] = null;
$x = get('/dashboard/barre/alertes');
verifie('sans compte du magasin : rien, en silence', $x === ['ok' => true, 'alertes' => [], 'etats' => []] && http_response_code() === 200);
$GLOBALS['jeton'] = 'j';

echo "\nLes trois micro-icônes : l'état toujours dit (05/12/2026, maquette barre-micro-icones)\n";
$e = barEtatLicence(['license_status' => 'active', 'valid_until' => '2026-12-31']);
verifie('licence active : vert, la date, vers Réglages › Abonnement', $e['quoi'] === 'licence' && $e['ton'] === 'ok' && $e['titre'] === 'Système de caisse' && str_contains($e['detail'], 'active') && str_contains($e['detail'], '31/12')
    && $e['aller'] === ['vue' => 'reglages', 'onglet' => 'abonnement'], json_encode($e));
verifie('licence en essai : or', barEtatLicence(['license_status' => 'trialing', 'trial_end' => '2026-12-20'])['ton'] === 'att' && str_contains(barEtatLicence(['license_status' => 'trialing', 'trial_end' => '2026-12-20'])['detail'], '20/12'));
verifie('licence impayée ou annulée : bordeaux', barEtatLicence(['license_status' => 'past_due', 'grace_period_until' => '2026-12-10'])['ton'] === 'ko' && barEtatLicence(['license_status' => 'canceled'])['ton'] === 'ko');
verifie('licence illisible : gris, « pas lu », jamais « active »', barEtatLicence(null)['ton'] === 'faible' && barEtatLicence(['x' => 1])['ton'] === 'faible' && str_contains(barEtatLicence(null)['detail'], 'as lu'));
$e = barEtatRedevances(['payment_state' => 'ok', 'upcoming_invoice_id' => 9, 'upcoming_amount_due' => 280, 'upcoming_due_date' => '2026-12-20', 'days_until_due' => 15]);
verifie('redevances à jour : vert, la prochaine échéance, vers Trésorerie › Redevances', $e['quoi'] === 'redevances' && $e['ton'] === 'ok' && str_contains($e['detail'], 'jour') && str_contains($e['detail'], '20/12') && $e['aller'] === ['vue' => 'redevances'], json_encode($e));
$e = barEtatRedevances(['upcoming_invoice_id' => 9, 'upcoming_amount_due' => 280, 'upcoming_due_date' => '2026-12-08', 'days_until_due' => 4]);
verifie('échéance dans 4 jours : or, la date et le montant, sans redire « Redevances »', $e['ton'] === 'att' && str_contains($e['detail'], '08/12') && str_contains($e['detail'], '280,00') && !str_contains($e['detail'], 'Redevances'), json_encode($e));
$e = barEtatRedevances(['overdue_invoice_ids' => [4], 'amount_due' => '312.5']);
verifie('redevances en retard : bordeaux, le montant', $e['ton'] === 'ko' && str_contains($e['detail'], '312,50') && barEtatRedevances(['is_blocked' => true])['ton'] === 'ko');
verifie('redevances illisibles ou vides : gris, « pas lu », jamais « à jour »', barEtatRedevances(null)['ton'] === 'faible' && barEtatRedevances([])['ton'] === 'faible');
$stripe = static fn (array $x) => barEtatStripe(['data' => $x]);
$e = $stripe(['status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'account_id' => 'acct_LEURRE']);
verifie('Stripe prêt : vert, vers Boutique en ligne › Paiements, sans identifiant', $e['quoi'] === 'stripe' && $e['ton'] === 'ok' && $e['titre'] === 'Paiements en ligne' && $e['aller'] === ['vue' => 'boutique', 'onglet' => 'paiements'] && propre($e), json_encode($e));
verifie('Stripe à compléter, en cours ou pas connecté : or', $stripe(['status' => 'ready', 'charges_enabled' => true, 'requirements' => ['currently_due' => ['external_account']]])['ton'] === 'att'
    && $stripe(['status' => 'pending'])['ton'] === 'att' && $stripe(['status' => 'not_started'])['ton'] === 'att' && $stripe(['status' => 'ready', 'charges_enabled' => false])['ton'] === 'att');
$e = $stripe(['status' => 'restricted', 'disabled_reason' => 'stripe_requirements_due']);
verifie('Stripe limité : bordeaux, sans le code brut de Stripe', $e['ton'] === 'ko' && !str_contains($e['detail'], 'stripe_') && !str_contains($e['detail'], '_'), json_encode($e));
verifie('Stripe illisible : gris, « pas lu »', barEtatStripe(null)['ton'] === 'faible' && $stripe(['status' => 'x'])['ton'] === 'faible');
$GLOBALS['envois'] = [];
$GLOBALS['rep']['GET /panel/billing/status'] = $ok200(['license_status' => 'active', 'valid_until' => '2026-12-31', 'stripe_customer_id' => 'LEURRE']);
$GLOBALS['rep']['GET /panel/royalties/billing-status'] = $ok200(['payment_state' => 'ok', 'upcoming_invoice_id' => 9, 'upcoming_amount_due' => 280, 'upcoming_due_date' => '2026-12-20', 'days_until_due' => 15]);
$GLOBALS['rep']['GET /panel/shops/3/webshop-stripe/status'] = $ok200(['status' => 'ready', 'charges_enabled' => true, 'account_id' => 'acct_LEURRE']);
$x = get('/dashboard/barre/alertes');
verifie('tout à jour : aucune alerte en texte, trois états verts, trois lectures, rien d’écrit', $x['ok'] && $x['alertes'] === [] && array_column($x['etats'], 'quoi') === ['licence', 'redevances', 'stripe']
    && array_column($x['etats'], 'ton') === ['ok', 'ok', 'ok'] && count(envoyes()) === 3 && envoyes('POST') === [] && propre($x), json_encode($x));
verifie('un état ne porte que quoi, ton, titre, detail, aller', array_keys($x['etats'][0]) === ['quoi', 'ton', 'titre', 'detail', 'aller']);
$GLOBALS['rep']['GET /panel/shops/3/webshop-stripe/status'] = [500, null];
$GLOBALS['rep']['GET /panel/royalties/billing-status'] = $ok200(['overdue_invoice_ids' => [4], 'amount_due' => 100]);
$x = get('/dashboard/barre/alertes');
verifie('Stripe muet : son icône en gris, les autres dites ; le retard reste aussi en texte', array_column($x['etats'], 'ton') === ['ok', 'ko', 'faible'] && array_column($x['alertes'], 'quoi') === ['redevances'] && http_response_code() === 200, json_encode($x));

echo "\nL'écran de la barre (05/12/2026, audit complet, part 9, B5, B6, B10, D1, D7 ; lecture du code)\n";
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/barre.js');
$css = (string) file_get_contents(__DIR__ . '/../public/dashboard/barre.css');
verifie('B10 : « aujourd’hui » à Bruxelles, plus en UTC', str_contains($js, "timeZone: 'Europe/Brussels'") && !str_contains($js, 'toISOString().slice(0, 10)'));
verifie('B5 : Échap ferme le panneau depuis le document', (bool) preg_match("/ev\.key === 'Escape' && st\.ouvert && !ev\.defaultPrevented/", $js));
verifie('B6 : les alertes dans leur rangée, qui passe à la ligne ; la barre ne dépasse pas sa ligne', str_contains($js, '<span class="bar-als">')
    && str_contains($css, '.bar-als { display: flex; flex-wrap: wrap;') && str_contains($css, '.bar { max-width: 100%; min-width: 0; }'));
verifie('D1 : graisses 400 et 700 seulement, contour bordeaux, pas d’ombre, pas de gris en dur', !preg_match('/font-weight:\s*[56]00/', $css)
    && !str_contains($css, 'prize-ink); outline') && !str_contains($css, 'box-shadow') && !preg_match('/#(5c5852|cfc6ba|3b3631)\b(?!\))/i', str_replace('var(--muted-2, #5c5852)', '', $css)));
verifie('micro-icônes : trois boutons devant Rechercher, la bulle au survol et au focus, en gris sans compte', str_contains($js, 'data-bar="etat"') && str_contains($js, 'class="bar-ets"')
    && str_contains($css, '.bar-e:hover .bar-e-b, .bar-e:focus-visible .bar-e-b { display: block; }') && str_contains($js, 'connectez le compte TF Buddy du magasin'));
verifie('micro-icônes : seul ce qui est à traiter reste écrit en texte', (bool) preg_match("/a\.ton === 'ko'/", $js));
verifie('D7 : le × du champ, gris', str_contains($css, '.bar-champ input::-webkit-search-cancel-button { filter: grayscale(1) opacity(.6); }'));

echo "\n" . ($ko === 0 ? "Tout passe ($ok)." : "$ko échec(s), $ok réussite(s).") . "\n";
exit($ko === 0 ? 0 : 1);
