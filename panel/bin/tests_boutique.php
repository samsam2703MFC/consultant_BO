#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des lectures, sans en-têtes déjà partis

/**
 * Tests de Marketing › Boutique en ligne, repris de TF Buddy (panel/src/boutique_tfb.php, 03/12/2026, module 9 du
 * transfert) — sans base, sans réseau.
 *
 *   php panel/bin/tests_boutique.php
 *
 * Les formes (heures, modes, créneaux, exceptions, réductions, restrictions, boîte e-mail, Stripe, demandes), contrôlées
 * comme au panel ; puis les routes avec un TF Buddy en doublure : tout avec le compte du magasin seul (sans lui, rien ne
 * part) ; le mot de passe SMTP part à TF Buddy et ne revient jamais ; l'adresse de Stripe n'est rendue que si elle est
 * chez Stripe.
 */

// --- doublures -----------------------------------------------------------------------
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { $GLOBALS['envois'][] = ['cockpit', 'GET', $p, null]; return ['code' => 403, 'corps' => null, 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { $GLOBALS['envois'][] = ['cockpit', $m, $p, $b]; return ['code' => 403, 'data' => null, 'erreur' => null]; }
}
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corps'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return ['id_owner' => 57, 'shop' => 3]; }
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

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function get(string $chemin, array $q = []): array { $_GET = $q + ['shop' => '3']; http_response_code(200); $GLOBALS['envois'] = []; return btqRoute('GET', $chemin) ?? ['nul' => true]; }
function post(string $chemin, array $b): array { $_GET = []; $GLOBALS['corps'] = $b + ['shop' => 3]; http_response_code(200); $GLOBALS['envois'] = []; return btqRoute('POST', $chemin) ?? ['nul' => true]; }
const P = '/panel/shops/3/';
$ok200 = static fn ($d) => [200, ['success' => true, 'data' => $d]];

echo "Les formes\n";
verifie('heure : HH:MM et HH:MM:SS', btqHeure('07:30') === '07:30' && btqHeure('07:30:00') === '07:30');
verifie('heure : refusées', btqHeure('24:00') === null && btqHeure('7:30') === null && btqHeure('') === null && btqHeure(['x']) === null);
verifie('entier : bornes, chaînes de chiffres', btqEntier('12', 0, 20) === 12 && btqEntier(21, 0, 20) === null && btqEntier('1.5', 0, 9) === null && btqEntier(-1, 0, 9) === null);
verifie('enveloppes ôtées, même doubles', btqDonnees(['success' => true, 'data' => ['success' => true, 'data' => ['a' => 1]]]) === ['a' => 1]);
verifie('créneaux : depuis les libellés « HH:MM – HH:MM », du bon mode, triés',
    btqCreneauxDe([['mode' => 'collect', 'label' => '10:00 – 11:00'], ['mode' => 'delivery', 'label' => '12:00 - 13:00'], ['mode' => 'collect', 'label' => '08:00 – 09:00']], 'collect')
    === [['debut' => '08:00', 'fin' => '09:00'], ['debut' => '10:00', 'fin' => '11:00']]);
$S = ['collect_enabled' => 1, 'collect_open_days' => [6, 2, 2, 9], 'collect_hours_start' => '07:00:00', 'collect_hours_end' => '18:00:00', 'collect_cutoff_hour' => 16, 'collect_cutoff_minute' => 5];
$m = btqModeDe($S, [], 'collect');
verifie('mode : jours triés et bornés, heures, limite « 16:05 »', $m['actif'] && $m['jours'] === [2, 6] && $m['debut'] === '07:00' && $m['limite'] === '16:05');
verifie('mode : les valeurs par défaut du panel (0 h, 10, 60 min)', $m['delai'] === 0 && $m['capacite'] === 10 && $m['duree'] === 60);
verifie('mode absent : coupé, sans limite', !btqModeDe([], [], 'delivery')['actif'] && btqModeDe([], [], 'delivery')['limite'] === null);

$B = ['actif' => true, 'jours' => [3, 1], 'debut' => '08:00', 'fin' => '12:00', 'limite' => '', 'delai' => '2', 'capacite' => 10, 'duree' => 60,
    'creneaux' => [['debut' => '10:00', 'fin' => '11:00'], ['debut' => '08:00', 'fin' => '09:00']]];
[$c, $e] = btqCorpsMode($B, 'collect');
verifie('corps du mode : la forme du panel', $c !== null && $c['scope'] === 'collect' && $c['settings']['collect_open_days'] === [1, 3] && $c['settings']['collect_cutoff'] === ''
    && $c['settings']['collect_lead_hours'] === 2 && $c['slots']['collect'] === [['start' => '08:00', 'end' => '09:00'], ['start' => '10:00', 'end' => '11:00']], (string) $e);
verifie('mode actif sans jour : refusé', btqCorpsMode(['jours' => []] + $B, 'collect')[0] === null);
verifie('mode actif sans horaires : refusé', btqCorpsMode(['debut' => '', 'fin' => ''] + $B, 'collect')[0] === null);
verifie('fin avant début : refusé', btqCorpsMode(['debut' => '12:00', 'fin' => '08:00'] + $B, 'collect')[0] === null);
verifie('créneaux qui se chevauchent : refusés', btqCorpsMode(['creneaux' => [['debut' => '08:00', 'fin' => '09:30'], ['debut' => '09:00', 'fin' => '10:00']]] + $B, 'collect')[0] === null);
verifie('créneaux bout à bout : acceptés', btqCorpsMode(['creneaux' => [['debut' => '08:00', 'fin' => '09:00'], ['debut' => '09:00', 'fin' => '10:00']]] + $B, 'collect')[0] !== null);
verifie('mode actif sans créneau : refusé', btqCorpsMode(['creneaux' => []] + $B, 'collect')[0] === null);
verifie('délai > 720 h, capacité 0 actif, durée < 5 : refusés', btqCorpsMode(['delai' => 721] + $B, 'collect')[0] === null
    && btqCorpsMode(['capacite' => 0] + $B, 'collect')[0] === null && btqCorpsMode(['duree' => 4] + $B, 'collect')[0] === null);
verifie('mode coupé : capacité 0, créneaux vides ignorés', btqCorpsMode(['actif' => false, 'capacite' => 0, 'creneaux' => [['debut' => '', 'fin' => '']], 'jours' => [], 'debut' => '', 'fin' => ''] + $B, 'delivery')[0] !== null);
verifie('mode inconnu : refusé', btqCorpsMode($B, 'drone')[0] === null);
verifie('créer selon les horaires : de 08:00 à 10:30 par 60 min', btqGenerer('08:00', '10:30', 60) === [['debut' => '08:00', 'fin' => '09:00'], ['debut' => '09:00', 'fin' => '10:00']]);
verifie('créer selon les horaires : horaires faux → rien', btqGenerer('10:00', '08:00', 60) === [] && btqGenerer('08:00', '10:00', 2) === []);

$X = [['date' => '2026-12-25', 'type' => 'closed', 'motif' => 'Noël', 'retrait' => true, 'retraitDebut' => '08:00', 'retraitFin' => '10:00'],
    ['date' => '2026-12-20', 'type' => 'custom', 'motif' => 'Dimanche ouvert', 'retrait' => true, 'retraitDebut' => '08:00', 'retraitFin' => '12:00', 'livraison' => null]];
[$c, $e] = btqCorpsExceptions($X);
verifie('exceptions : triées ; fermé vide ses horaires', $c !== null && $c['exceptions'][0]['exception_date'] === '2026-12-20' && $c['exceptions'][1]['collect_hours_start'] === '' && $c['exceptions'][1]['collect_enabled'] === '', (string) $e);
verifie('exceptions : personnalisée → « 1 », « selon la semaine » → « »', $c['exceptions'][0]['collect_enabled'] === '1' && $c['exceptions'][0]['delivery_enabled'] === '');
verifie('exceptions : le JSON porte des objets vides (settings, slots)', json_encode(['s' => $c['settings']]) === '{"s":{}}');
verifie('exceptions : doublon de date refusé', btqCorpsExceptions([$X[0], $X[0]])[0] === null);
verifie('exceptions : date fausse, plage à moitié remplie refusées', btqCorpsExceptions([['date' => '2026-02-30']])[0] === null
    && btqCorpsExceptions([['date' => '2026-12-20', 'type' => 'custom', 'retraitDebut' => '08:00', 'retraitFin' => '']])[0] === null);
verifie('exceptions : motif > 200 refusé ; liste vide acceptée', btqCorpsExceptions([['date' => '2026-12-20', 'motif' => str_repeat('a', 201)]])[0] === null && btqCorpsExceptions([])[0] !== null);
verifie('exception lue : mode « » = selon la semaine (null), « 0 » = fermé', btqExceptionDe(['exception_date' => '2026-12-20', 'type' => 'custom', 'collect_enabled' => '', 'delivery_enabled' => '0'])['retrait'] === null
    && btqExceptionDe(['delivery_enabled' => 0])['livraison'] === false);

$R = btqRemisesDe(['success' => true, 'data' => ['success' => true, 'data' => ['discounts' => [['weekday' => 2, 'discount_percent' => '10.00', 'minimum_cart_gross' => '25']]]]]);
verifie('réductions lues : sept jours, la nichée ouverte', count($R) === 7 && $R[1]['pourcent'] === 10.0 && $R[1]['minimum'] === 25.0 && $R[0]['pourcent'] === 0.0 && $R[6]['nom'] === 'dimanche');
$L7 = array_map(static fn ($j) => ['jour' => $j, 'pourcent' => $j === 6 ? '5' : 0, 'minimum' => ''], range(1, 7));
[$c] = btqCorpsRemises($L7);
verifie('réductions : sept jours, minimum vide = 0', $c !== null && count($c['discounts']) === 7 && $c['discounts'][5]['discount_percent'] === 5.0 && $c['discounts'][0]['minimum_cart_gross'] === 0.0);
verifie('réductions : 101 %, négatif, six jours refusés', btqCorpsRemises(array_replace($L7, [0 => ['jour' => 1, 'pourcent' => 101, 'minimum' => 0]]))[0] === null
    && btqCorpsRemises(array_replace($L7, [0 => ['jour' => 1, 'pourcent' => 1, 'minimum' => -1]]))[0] === null && btqCorpsRemises(array_slice($L7, 1))[0] === null);

$PC = ['restrictions' => [['id' => 5, 'target_type' => 'category', 'target_id' => 40, 'target_name' => 'Pâtisserie', 'cutoff_time' => '16:00:00', 'minimum_slot_id' => 2, 'minimum_slot_label' => '10:00 – 11:00']],
    'products' => [['id' => 7, 'name' => 'Tarte aux pommes']], 'categories' => [['id' => 40, 'name' => 'Pâtisserie']], 'category_groups' => [], 'slots' => [['id' => 2, 'label' => '10:00 – 11:00']]];
$K = btqRestrictionsDe($PC);
verifie('restrictions lues', $K['liste'][0]['typeNom'] === 'Catégorie' && $K['liste'][0]['heure'] === '16:00' && $K['creneaux'][0]['id'] === 2 && $K['produits'][0]['nom'] === 'Tarte aux pommes');
verifie('restriction : un produit → product_id', btqCorpsRestriction(['type' => 'product', 'cible' => 7, 'heure' => '15:30', 'creneau' => 2], $K)[0] === ['product_id' => 7, 'cutoff_time' => '15:30', 'minimum_slot_id' => 2]);
verifie('restriction : un groupe → category_group_id (inconnu ici : refusé)', btqCorpsRestriction(['type' => 'category_group', 'cible' => 7, 'heure' => '15:30', 'creneau' => 2], $K)[0] === null);
verifie('restriction : cible, créneau, heure inconnus refusés', btqCorpsRestriction(['type' => 'product', 'cible' => 8, 'heure' => '15:30', 'creneau' => 2], $K)[0] === null
    && btqCorpsRestriction(['type' => 'product', 'cible' => 7, 'heure' => '15:30', 'creneau' => 3], $K)[0] === null && btqCorpsRestriction(['type' => 'product', 'cible' => 7, 'heure' => '', 'creneau' => 2], $K)[0] === null);

$M = btqMailDe(['success' => true, 'data' => ['configured' => true, 'enabled' => 1, 'host' => 'smtp.exemple.be', 'port' => 587, 'encryption' => 'starttls', 'username' => 'boutique', 'password' => 'NE-DOIT-PAS-SORTIR', 'from_email' => 'boutique@exemple.be', 'updated_at' => '2026-12-01']]);
verifie('boîte lue : liste blanche, jamais le mot de passe', $M['configuree'] && $M['port'] === 587 && $M['chiffrement'] === 'starttls' && !str_contains(json_encode($M), 'NE-DOIT-PAS-SORTIR'));
verifie('boîte jamais réglée : active par défaut, port 465', btqMailDe([])['active'] === true && btqMailDe([])['port'] === 465);
$MB = ['active' => true, 'serveur' => 'smtp.exemple.be', 'port' => '465', 'chiffrement' => 'smtps', 'utilisateur' => 'u', 'expediteur' => 'boutique@exemple.be', 'motdepasse' => ''];
verifie('boîte : mot de passe exigé la première fois', btqCorpsMail($MB, false)[0] === null && btqCorpsMail($MB, true)[0]['password'] === '');
verifie('boîte : adresse, serveur, chiffrement faux refusés', btqCorpsMail(['expediteur' => 'pas une adresse'] + $MB, true)[0] === null
    && btqCorpsMail(['serveur' => 'smtp exemple'] + $MB, true)[0] === null && btqCorpsMail(['chiffrement' => 'ssl3'] + $MB, true)[0] === null);
verifie('boîte coupée : rien d’obligatoire', btqCorpsMail(['active' => false, 'serveur' => '', 'utilisateur' => '', 'expediteur' => ''], false)[0]['enabled'] === 0);

$ST = btqStripeDe(['success' => true, 'data' => ['seller' => ['name' => 'Société fictive SRL', 'tax_number' => 'BE0000000000', 'country' => 'BE', 'email' => 'vente@exemple.be'], 'environment' => 'test',
    'status' => 'pending', 'charges_enabled' => false, 'payouts_enabled' => false, 'requirements' => ['currently_due' => ['external_account']], 'can_onboard' => true, 'can_refresh' => true,
    'account_id' => 'acct_fictif', 'recovery' => ['kind' => 'seller', 'reason' => 'seller_data_missing', 'reference' => 'r-1']]]);
verifie('Stripe lu : statut, à compléter, reprise en français', $ST['statut'] === 'pending' && $ST['aCompleter'] && $ST['peutConnecter'] && $ST['environnement'] === 'test'
    && str_contains($ST['reprise']['raison'], 'vendeur') && !isset($ST['account_id']));
verifie('Stripe : statut inconnu → indisponible', btqStripeDe(['status' => 'bizarre'])['statut'] === 'unavailable');
verifie('adresse Stripe : https chez Stripe seulement', btqStripeUrl('https://connect.stripe.com/setup/e/acct_x/abc') !== null && btqStripeUrl('https://accounts.stripe.com/x') !== null
    && btqStripeUrl('http://connect.stripe.com/x') === null && btqStripeUrl('https://connect.stripe.com.exemple.be/x') === null && btqStripeUrl('https://evil@connect.stripe.com/') === null
    && btqStripeUrl('javascript:alert(1)') === null && btqStripeUrl(null) === null);
$_SERVER['HTTP_HOST'] = 'cockpit.exemple.be'; $_SERVER['HTTPS'] = 'on';
verifie('adresse de retour : le dashboard, onglet Paiements', btqRetour(3, 'retour') === 'https://cockpit.exemple.be/dashboard/?shop=3&vue=boutique&bo=paiements&stripe=retour');
$_SERVER['HTTP_HOST'] = 'evil.be/x?'; verifie('adresse de retour : hôte illisible → null', btqRetour(3, 'retour') === null); $_SERVER['HTTP_HOST'] = 'cockpit.exemple.be';

$D = btqDemandesDe(['success' => true, 'data' => ['data' => ['items' => [['id' => 1, 'postal_code' => '6041', 'city' => 'Gosselies', 'company' => 'Bureau fictif', 'headcount' => 30, 'email' => 'contact@exemple.be',
    'notification_status' => 'sent', 'management_status' => 'reviewing', 'created_at' => '2026-11-30 10:12:00'], ['id' => 2, 'postal_code' => '6000', 'management_status' => '???', 'created_at' => '2026-12-02 08:00:00']]]]]);
verifie('demandes lues : récentes d’abord, statut inconnu → nouvelle', count($D) === 2 && $D[0]['id'] === 2 && $D[0]['statut'] === 'new' && $D[1]['statut'] === 'reviewing' && $D[1]['personnes'] === 30);

echo "Les lectures\n";
$GLOBALS['rep'] = [
    'GET ' . P . 'webshop-settings' => $ok200(['settings' => ['timezone' => 'Europe/Brussels'] + $S, 'slots' => [['mode' => 'collect', 'label' => '08:00 – 09:00']], 'exceptions' => [['exception_date' => '2026-12-25', 'type' => 'closed', 'reason' => 'Noël']], 'pickup_cutoffs' => $PC]),
    'GET ' . P . 'webshop-weekday-discounts' => $ok200(['success' => true, 'data' => ['discounts' => []]]),
    'GET ' . P . 'webshop-mail-settings' => $ok200(['configured' => true, 'host' => 'smtp.exemple.be', 'password' => 'NE-DOIT-PAS-SORTIR', 'from_email' => 'b@exemple.be']),
];
$r = get('/dashboard/boutique/reglages');
verifie('réglages : tout lu avec le compte du magasin', ($r['ok'] ?? false) && $r['retrait']['creneaux'] === [['debut' => '08:00', 'fin' => '09:00']] && $r['exceptions'][0]['motif'] === 'Noël'
    && count($r['remises']) === 7 && $r['restrictions']['liste'][0]['id'] === 5 && $r['fuseau'] === 'Europe/Brussels', json_encode($r));
verifie('réglages : jamais le mot de passe vers le navigateur', !str_contains(json_encode($r), 'NE-DOIT-PAS-SORTIR'));
verifie('réglages : le compte du cockpit jamais essayé', array_filter($GLOBALS['envois'], static fn ($e) => $e[0] !== 'magasin') === []);
$GLOBALS['rep']['GET ' . P . 'webshop-weekday-discounts'] = [500, null];
verifie('réglages : un bloc illisible n’empêche pas les autres', (static fn ($r) => ($r['ok'] ?? false) && array_key_exists('remises', $r) && $r['remises'] === null)(get('/dashboard/boutique/reglages')));
$GLOBALS['rep']['GET ' . P . 'webshop-settings'] = [404, ['description' => 'ORDER_NOT_FOUND']];
$r = get('/dashboard/boutique/reglages');
verifie('réglages : le jeton d’un autre magasin (404 ORDER_NOT_FOUND) → connecter', !empty($r['refus']) && http_response_code() === 403);
$GLOBALS['jeton'] = null;
$r = get('/dashboard/boutique/paiements');
verifie('sans compte du magasin : refus, rien n’est parti', !empty($r['refus']) && $GLOBALS['envois'] === [] && http_response_code() === 403);
$GLOBALS['jeton'] = 'j';
$GLOBALS['rep']['GET ' . P . 'webshop-stripe/status'] = $ok200(['status' => 'ready', 'charges_enabled' => true, 'checkout_enabled' => true]);
$r = get('/dashboard/boutique/paiements');
verifie('paiements : prêt, encaissement', ($r['statut'] ?? '') === 'ready' && $r['encaissement'] === true && $r['caisseEnLigne']);
$GLOBALS['rep']['GET ' . P . 'webshop-delivery-interests'] = $ok200(['data' => ['items' => [['id' => 9, 'management_status' => 'contacted', 'created_at' => '2026-12-01 09:00:00']]]]);
$r = get('/dashboard/boutique/demandes');
verifie('demandes : la liste et le compte par statut', ($r['demandes'][0]['id'] ?? 0) === 9 && $r['parStatut']['contacted'] === 1 && $r['parStatut']['new'] === 0);

echo "Les écritures\n";
$GLOBALS['rep']['PUT ' . P . 'webshop-settings'] = $ok200(['settings' => []]);
$r = post('/dashboard/boutique/mode', ['mode' => 'collect'] + $B);
verifie('mode : un PUT webshop-settings, scope collect', ($r['ok'] ?? false) && $GLOBALS['envois'][0][1] === 'PUT' && $GLOBALS['envois'][0][3]['scope'] === 'collect', json_encode($r));
$r = post('/dashboard/boutique/mode', ['mode' => 'collect', 'jours' => []] + $B);
verifie('mode invalide : 400, rien n’est parti', isset($r['error']) && http_response_code() === 400 && $GLOBALS['envois'] === []);
$GLOBALS['rep']['PUT ' . P . 'webshop-settings'] = [409, ['description' => 'WEBSHOP_PICKUP_SLOT_IN_USE', 'errors' => ['slot_label' => '10:00 – 11:00', 'products' => ['Tarte aux pommes']]]];
$r = post('/dashboard/boutique/mode', ['mode' => 'collect'] + $B);
verifie('créneau utilisé par une restriction : 409 dit en clair', http_response_code() === 409 && str_contains($r['error'] ?? '', 'Tarte aux pommes') && str_contains($r['error'], '10:00 – 11:00'));
$GLOBALS['rep']['PUT ' . P . 'webshop-settings'] = $ok200([]);
verifie('fuseau : un fuseau connu seulement', isset(post('/dashboard/boutique/fuseau', ['fuseau' => 'Mars/Olympus'])['error']) && (post('/dashboard/boutique/fuseau', ['fuseau' => 'Europe/Paris'])['ok'] ?? false)
    && $GLOBALS['envois'][0][3]['settings'] === ['timezone' => 'Europe/Paris']);
verifie('exceptions : scope exceptions', (post('/dashboard/boutique/exceptions', ['exceptions' => $X])['ok'] ?? false) && $GLOBALS['envois'][0][3]['scope'] === 'exceptions');
$GLOBALS['rep']['PUT ' . P . 'webshop-weekday-discounts'] = $ok200(['discounts' => [['weekday' => 6, 'discount_percent' => 5, 'minimum_cart_gross' => 0]]]);
$r = post('/dashboard/boutique/remises', ['remises' => $L7]);
verifie('réductions : PUT, la réponse relue', ($r['ok'] ?? false) && $r['remises'][5]['pourcent'] === 5.0);

$GLOBALS['rep']['GET ' . P . 'webshop-pickup-cutoffs'] = $ok200($PC);
$GLOBALS['rep']['POST ' . P . 'webshop-pickup-cutoffs'] = [201, ['success' => true, 'data' => $PC]];
$r = post('/dashboard/boutique/restriction', ['type' => 'product', 'cible' => 7, 'heure' => '15:30', 'creneau' => 2]);
verifie('restriction : relue puis POST', ($r['ok'] ?? false) && $GLOBALS['envois'][1][1] === 'POST' && $GLOBALS['envois'][1][3]['product_id'] === 7);
$GLOBALS['rep']['PUT ' . P . 'webshop-pickup-cutoffs/5'] = $ok200($PC);
$r = post('/dashboard/boutique/restriction', ['id' => 5, 'type' => 'category', 'cible' => 40, 'heure' => '15:00', 'creneau' => 2]);
verifie('restriction : modifier → PUT /5', ($r['ok'] ?? false) && $GLOBALS['envois'][1][1] === 'PUT' && $GLOBALS['envois'][1][2] === P . 'webshop-pickup-cutoffs/5');
$r = post('/dashboard/boutique/restriction', ['id' => 99, 'type' => 'category', 'cible' => 40, 'heure' => '15:00', 'creneau' => 2]);
verifie('restriction : un id inconnu → 404, rien d’écrit', http_response_code() === 404 && count($GLOBALS['envois']) === 1);
$GLOBALS['rep']['DELETE ' . P . 'webshop-pickup-cutoffs/5'] = [200, ['deleted' => true, 'id' => 5]];
verifie('supprimer : la réponse directe {deleted: true} acceptée', (post('/dashboard/boutique/restriction/supprimer', ['id' => 5])['ok'] ?? false));
$GLOBALS['rep']['DELETE ' . P . 'webshop-pickup-cutoffs/6'] = [404, ['description' => 'PICKUP_RESTRICTION_NOT_FOUND']];
verifie('supprimer : n’existe plus, dit en clair', str_contains(post('/dashboard/boutique/restriction/supprimer', ['id' => 6])['error'] ?? '', 'n’existe plus'));

$GLOBALS['rep']['GET ' . P . 'webshop-mail-settings'] = $ok200(['configured' => false]);
$GLOBALS['rep']['PUT ' . P . 'webshop-mail-settings'] = $ok200(['configured' => true, 'enabled' => 1, 'host' => 'smtp.exemple.be', 'password' => 'mdp-SECRET-42']);
$r = post('/dashboard/boutique/mail', ['motdepasse' => 'mdp-SECRET-42'] + $MB);
verifie('boîte : le mot de passe part à TF Buddy', ($r['ok'] ?? false) && ($GLOBALS['envois'][1][3]['password'] ?? '') === 'mdp-SECRET-42');
verifie('boîte : il ne revient jamais (réponse)', !str_contains(json_encode($r), 'mdp-SECRET-42') && $r['mail']['configuree'] === true);
$GLOBALS['rep']['PUT ' . P . 'webshop-mail-settings'] = [422, ['description' => 'VALIDATION_ERROR', 'message' => 'bad']];
$r = post('/dashboard/boutique/mail', ['motdepasse' => 'mdp-SECRET-42'] + $MB);
verifie('boîte refusée : le mot de passe absent de l’erreur', isset($r['error']) && !str_contains(json_encode($r), 'mdp-SECRET-42') && http_response_code() === 422);
$r = post('/dashboard/boutique/mail', $MB);
verifie('boîte jamais configurée sans mot de passe : 400, rien d’écrit', http_response_code() === 400 && count($GLOBALS['envois']) === 1);
$GLOBALS['rep']['POST ' . P . 'webshop-mail-settings'] = [502, null];
verifie('e-mail de test en échec : dit quoi vérifier', str_contains(post('/dashboard/boutique/mail/test', [])['error'] ?? '', 'SMTP'));
$GLOBALS['rep']['POST ' . P . 'webshop-mail-settings'] = $ok200(['sent' => true]);
verifie('e-mail de test : envoyé', (post('/dashboard/boutique/mail/test', [])['ok'] ?? false));

verifie('Stripe : connecter sans confirmer le vendeur → 400, rien d’envoyé', isset(post('/dashboard/boutique/stripe', ['action' => 'connecter', 'confirme' => 'true'])['error']) && $GLOBALS['envois'] === []);
$GLOBALS['rep']['POST ' . P . 'webshop-stripe/onboarding'] = $ok200(['url' => 'https://connect.stripe.com/setup/e/acct_fictif/x']);
$r = post('/dashboard/boutique/stripe', ['action' => 'connecter', 'confirme' => true]);
$e = $GLOBALS['envois'][0][3] ?? [];
verifie('Stripe : onboarding, retour au dashboard', ($r['url'] ?? '') === 'https://connect.stripe.com/setup/e/acct_fictif/x' && $e['confirm_seller'] === true
    && str_starts_with($e['return_url'], 'https://cockpit.exemple.be/dashboard/') && !isset($e['retry_confirmed']));
post('/dashboard/boutique/stripe', ['action' => 'connecter', 'confirme' => true, 'relance' => true]);
verifie('Stripe : la relance confirmée passe', ($GLOBALS['envois'][0][3]['retry_confirmed'] ?? false) === true);
$GLOBALS['rep']['POST ' . P . 'webshop-stripe/onboarding'] = $ok200(['url' => 'https://stripe.evil.example/x']);
verifie('Stripe : une adresse hors de Stripe n’est pas rendue', !isset(post('/dashboard/boutique/stripe', ['action' => 'connecter', 'confirme' => true])['url']) && http_response_code() === 502);
$GLOBALS['rep']['POST ' . P . 'webshop-stripe/onboarding'] = [422, ['description' => 'stripe_return_url_invalid']];
verifie('Stripe : adresse de retour refusée, dit en clair', str_contains(post('/dashboard/boutique/stripe', ['action' => 'connecter', 'confirme' => true])['error'] ?? '', 'adresse de retour'));
$GLOBALS['rep']['POST ' . P . 'webshop-stripe/refresh'] = $ok200(['status' => 'restricted']);
verifie('Stripe : actualiser', (post('/dashboard/boutique/stripe', ['action' => 'actualiser'])['statut'] ?? '') === 'restricted');

$GLOBALS['rep']['PATCH ' . P . 'webshop-delivery-interests/9'] = $ok200(['id' => 9, 'management_status' => 'closed']);
$r = post('/dashboard/boutique/demande', ['id' => 9, 'statut' => 'closed']);
verifie('demande : PATCH management_status', ($r['ok'] ?? false) && $GLOBALS['envois'][0][3] === ['management_status' => 'closed']);
verifie('demande : statut inconnu → 400', isset(post('/dashboard/boutique/demande', ['id' => 9, 'statut' => 'perdu'])['error']) && http_response_code() === 400);
$GLOBALS['rep']['PATCH ' . P . 'webshop-delivery-interests/8'] = [503, null];
verifie('demande inconnue (le 503 de TF Buddy) → 404 dit en clair', isset(post('/dashboard/boutique/demande', ['id' => 8, 'statut' => 'closed'])['error']) && http_response_code() === 404);
$GLOBALS['jeton'] = null;
verifie('écrire sans compte du magasin : refus, rien n’est parti', !empty(post('/dashboard/boutique/demande', ['id' => 9, 'statut' => 'closed'])['refus']) && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = 'j';

echo "Le routeur\n";
verifie('hors du module : rien', btqRoute('GET', '/dashboard/marketing') === null);
verifie('sans magasin : refus', isset(get('/dashboard/boutique/reglages', ['shop' => '0'])['error']));
verifie('route inconnue : 404', isset(get('/dashboard/boutique/tout')['error']) && http_response_code() === 404);
verifie('PUT : 404', isset(btqRoute('PUT', '/dashboard/boutique/mode')['error']) && http_response_code() === 404);

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
