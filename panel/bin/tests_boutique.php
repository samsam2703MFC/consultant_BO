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
function tfbmCharge(string $j): ?array { return ['sub' => 57, 'id_shop' => $GLOBALS['jetonShop'] ?? 3]; }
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
/** Les copies du cockpit des demandes hors zone (bureaux_dev.php, doublon 2) : une base simulée, lecture seule. */
final class Db
{
    public static array $copies = [];
    public static function exec(string $s, array $a = []): int { return 0; }
    public static function row(string $s, array $a = []): ?array { return null; }
    public static function rows(string $s, array $a = []): array { return str_contains($s, 'FROM panel_bureau_dev') && ($a[0] ?? '') === '3' ? self::$copies : []; }
}
require __DIR__ . '/../src/bureaux_dev.php';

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
// Lot 4 (04/12/2026, confort 13) : le dernier créneau s'arrête à l'heure de fin, comme le panel (Math.min).
verifie('créer selon les horaires : de 08:00 à 10:30 par 60 min, le dernier tronqué', btqGenerer('08:00', '10:30', 60) === [['debut' => '08:00', 'fin' => '09:00'], ['debut' => '09:00', 'fin' => '10:00'], ['debut' => '10:00', 'fin' => '10:30']]);
verifie('créer selon les horaires : pile à l’heure de fin, pas de créneau vide', btqGenerer('08:00', '10:00', 60) === [['debut' => '08:00', 'fin' => '09:00'], ['debut' => '09:00', 'fin' => '10:00']]);
verifie('créer selon les horaires : au plus 288', count(btqGenerer('00:00', '23:59', 5)) === 288);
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
// La borne du panel (audit fonctionnel du 04/12/2026, 7, Différent 3) : 9 999 999 999,99 €, plus 100 000.
verifie('réductions : un minimum de 150 000 € accepté, au-delà de 9 999 999 999,99 refusé',
    (btqCorpsRemises(array_replace($L7, [0 => ['jour' => 1, 'pourcent' => 5, 'minimum' => '150000']]))[0]['discounts'][0]['minimum_cart_gross'] ?? null) === 150000.0
    && btqCorpsRemises(array_replace($L7, [0 => ['jour' => 1, 'pourcent' => 5, 'minimum' => 9999999999.99]]))[0] !== null
    && btqCorpsRemises(array_replace($L7, [0 => ['jour' => 1, 'pourcent' => 5, 'minimum' => 10000000000]]))[0] === null);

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
// « Copier les détails pour le support » (lot 4, confort 14) : le résumé limité du panel, jamais le compte ni un lien.
$SU = btqStripeSupport(btqDonnees(['success' => true, 'data' => ['environment' => 'test', 'status' => 'pending', 'account_id' => 'acct_fictif', 'onboarding_url' => 'https://connect.stripe.com/x',
    'recovery' => ['kind' => 'seller', 'reason' => 'seller_data_missing', 'reference' => 'r-1']]]) ?? [], 3);
verifie('support Stripe : magasin, environnement, référence, état, raison', $SU === "Magasin : 3\nEnvironnement : test\nRéférence : r-1\nÉtat : seller\nRaison : seller_data_missing");
verifie('support Stripe : ni compte ni adresse', !str_contains((string) $SU, 'acct_') && !str_contains((string) $SU, 'https'));
verifie('support Stripe : une valeur qui n’est pas un code → « - »', str_contains((string) btqStripeSupport(['environment' => 'test', 'disabled_reason' => 'stripe_not_configured', 'recovery' => ['reference' => "<b>x</b>\nY"]], 3), 'Référence : -'));
verifie('support Stripe : rien à reprendre → rien', btqStripeSupport(['status' => 'ready', 'account_id' => 'acct_x'], 3) === null && btqStripeSupport([], 3) === null);
verifie('support Stripe : un compte en cours sans raison → « account »', str_contains((string) btqStripeSupport(['status' => 'restricted', 'account_id' => 'acct_x'], 3), 'État : account'));
// Les fuseaux (lot 4, confort 12) : toutes les zones, Europe d'abord.
$FZ = btqFuseaux();
verifie('fuseaux : toutes les zones IANA, Europe d’abord', count($FZ) === count(DateTimeZone::listIdentifiers()) && str_starts_with($FZ[0], 'Europe/') && in_array('America/Toronto', $FZ, true)
    && in_array('Africa/Casablanca', $FZ, true) && array_search('Europe/Zurich', $FZ, true) < array_search('Africa/Abidjan', $FZ, true));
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
verifie('réglages : tous les fuseaux proposés (lot 4)', in_array('America/Toronto', $r['fuseaux'] ?? [], true) && ($r['fuseaux'][0] ?? '') === 'Europe/Amsterdam');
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
verifie('paiements : prêt, encaissement', ($r['statut'] ?? '') === 'ready' && $r['encaissement'] === true && $r['caisseEnLigne'] && $r['support'] === null);
$GLOBALS['rep']['GET ' . P . 'webshop-stripe/status'] = $ok200(['status' => 'restricted', 'environment' => 'live', 'account_id' => 'acct_NE_SORT_PAS', 'recovery' => ['kind' => 'account', 'reason' => 'stripe_requirements_due', 'reference' => 'rec_1']]);
$r = get('/dashboard/boutique/paiements');
verifie('paiements à reprendre : les détails pour le support, sans le compte', str_contains((string) ($r['support'] ?? ''), 'Référence : rec_1') && !str_contains(json_encode($r), 'acct_NE_SORT_PAS'));
$GLOBALS['rep']['GET ' . P . 'webshop-delivery-interests'] = $ok200(['data' => ['items' => [['id' => 9, 'management_status' => 'contacted', 'created_at' => '2026-12-01 09:00:00']]]]);
$r = get('/dashboard/boutique/demandes');
verifie('demandes : plus d’onglet à la Boutique (doublon 2 : Livraison › Bureaux) → 404', isset($r['error']) && http_response_code() === 404);
$L = btqDemandesDe(['data' => ['items' => [['id' => 9, 'management_status' => 'contacted', 'created_at' => '2026-12-01 09:00:00']]]]);
verifie('demandes : la liste lue (btqDemandesDe, pour Livraison › Bureaux)', ($L[0]['id'] ?? 0) === 9 && $L[0]['statut'] === 'contacted');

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
verifie('fuseau hors d’Europe : enregistré (lot 4)', (post('/dashboard/boutique/fuseau', ['fuseau' => 'America/Toronto'])['ok'] ?? false) && $GLOBALS['envois'][0][3]['settings'] === ['timezone' => 'America/Toronto']);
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

echo "Audit complet du 05/12/2026, part 8\n";
// B9 : « Enregistré dans TF Buddy : … », le même accord pour chaque bloc.
$GLOBALS['rep']['PUT ' . P . 'webshop-settings'] = $ok200(['settings' => []]);
$r = post('/dashboard/boutique/mode', ['mode' => 'delivery'] + $B);
verifie('B9 : « Enregistré dans TF Buddy : la livraison. »', ($r['texte'] ?? '') === 'Enregistré dans TF Buddy : la livraison.', json_encode($r, JSON_UNESCAPED_UNICODE));
$r = post('/dashboard/boutique/exceptions', ['exceptions' => $X]);
verifie('B9 : « Enregistré dans TF Buddy : les exceptions par date. »', ($r['texte'] ?? '') === 'Enregistré dans TF Buddy : les exceptions par date.');
// B11 : l'e-mail de test sans réponse : issue incertaine, pas « n'est pas parti ».
$GLOBALS['rep']['POST ' . P . 'webshop-mail-settings'] = [0, null];
$r = post('/dashboard/boutique/mail/test', []);
verifie('B11 : e-mail de test sans réponse : « issue incertaine, relisez », 504, un seul envoi', !empty($r['incertain']) && str_contains($r['error'] ?? '', 'issue incertaine') && !str_contains($r['error'], 'n’est pas parti') && http_response_code() === 504
    && count(array_filter($GLOBALS['envois'], static fn ($e) => $e[1] === 'POST')) === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
$GLOBALS['rep']['POST ' . P . 'webshop-mail-settings'] = [502, null];
verifie('B11 : e-mail de test refusé (502) : toujours « quoi vérifier »', str_contains(post('/dashboard/boutique/mail/test', [])['error'] ?? '', 'SMTP'));
// B21 : un pourcentage vide vaut 0, comme le minimum.
[$c21, $e21] = btqCorpsRemises(array_map(static fn ($j) => ['jour' => $j, 'pourcent' => $j === 1 ? '' : ($j === 2 ? null : '5'), 'minimum' => ''], range(1, 7)));
verifie('B21 : pourcentage vide ou absent → 0 (pas de réduction ce jour)', $e21 === null && is_array($c21), (string) $e21);
$par = is_array($c21) ? array_column($c21['discounts'] ?? $c21, null, 'weekday') : [];
verifie('B21 : lundi et mardi à 0 %, les autres à 5 %', ($par[1]['discount_percent'] ?? null) === 0.0 && ($par[2]['discount_percent'] ?? null) === 0.0 && ($par[3]['discount_percent'] ?? null) === 5.0, json_encode($c21));
[, $e21] = btqCorpsRemises([['jour' => 1, 'pourcent' => 'abc', 'minimum' => '']]);
verifie('B21 : un pourcentage illisible reste refusé', $e21 !== null);
// B7, B8, B14, B16, D1, A5, A8 (le navigateur) : lus dans le source.
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/boutique.js');
verifie('B7 : un rendu venu du dashboard reporte d’abord la saisie (rendre(!neuf))', str_contains($js, 'rendre(!neuf); charger(false);'));
verifie('B8 : le brouillon gardé passe le refus du compte et la reconnexion', str_contains($js, 'st.Bgarde = st.B; st.B = null;') && str_contains($js, 'st.B = d && d.ok && st.Bgarde ? st.Bgarde : brouillon(d)'));
verifie('B14 : aujourd’hui compté à Bruxelles, plus en UTC', str_contains($js, "timeZone: 'Europe/Brussels'") && !str_contains($js, 'new Date().toISOString().slice(0, 10)'));
verifie('B16 : plus de « part chiffré » (cockpit en http)', !str_contains($js, 'part chiffré') && str_contains($js, 'Le mot de passe est envoyé à TF Buddy'));
verifie('D1 : les enregistrements de bloc en bouton secondaire', !str_contains($js, 'btn btn--primary btn--sm${occ'));
verifie('A5 : « Relire » demande d’abord quand la saisie diffère', str_contains($js, 'function demanderRelire()') && str_contains($js, 'data-act="relire-oui"'));
verifie('A8 : pas de date passée proposée aux exceptions', str_contains($js, 'min="${esc(e.date && e.date < aujBxl() ? e.date : aujBxl())}"'));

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
verifie('demande : plus de route à la Boutique → 404', isset(post('/dashboard/boutique/demande', ['id' => 9, 'statut' => 'closed'])['error']) && http_response_code() === 404 && $GLOBALS['envois'] === []);
$r = wr_boutique_demande(['id' => 9, 'statut' => 'closed'], 3);
verifie('demande : PATCH management_status', ($r['ok'] ?? false) && $GLOBALS['envois'][0][3] === ['management_status' => 'closed']);
verifie('demande : statut inconnu → 400', isset(wr_boutique_demande(['id' => 9, 'statut' => 'perdu'], 3)['error']) && http_response_code() === 400);
$GLOBALS['rep']['PATCH ' . P . 'webshop-delivery-interests/8'] = [503, null];
verifie('demande inconnue (le 503 de TF Buddy) → 404 dit en clair', isset(wr_boutique_demande(['id' => 8, 'statut' => 'closed'], 3)['error']) && http_response_code() === 404);
$GLOBALS['jeton'] = null; $GLOBALS['envois'] = [];
verifie('écrire sans compte du magasin : refus, rien n’est parti', !empty(wr_boutique_demande(['id' => 9, 'statut' => 'closed'], 3)['refus']) && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = 'j';

echo "Les demandes hors zone, un seul endroit (doublon 2 : Livraison › Bureaux)\n";
Db::$copies = [['id' => 501, 'shop_id' => '3', 'source' => 'hors_zone', 'statut' => 'hors_zone', 'cree_le' => '2026-12-01 09:00:00', 'traite_le' => null, 'client_id' => null, 'societe_id' => null,
    'bon_code' => null, 'bon_texte' => null, 'office_id' => null, 'erreurs' => null,
    'donnees' => json_encode(['cp' => '6040', 'ville' => 'Jumet', 'email' => 'a@exemple.be', 'societe' => 'Exemple', 'personnes' => 9, 'origine' => 'webshop', 'distance' => 4.2, '_tfbuddy' => 'ok', 'request_key' => 'CLEPRIVEE999'])]];
$GLOBALS['rep']['GET ' . P . 'webshop-delivery-interests'] = $ok200(['items' => [['id' => 9, 'postal_code' => '6040', 'city' => 'Jumet', 'email' => 'a@exemple.be', 'management_status' => 'contacted', 'created_at' => '2026-12-01 09:00:00'],
    ['id' => 7, 'postal_code' => '6000', 'email' => 'b@exemple.be', 'management_status' => 'closed', 'created_at' => '2026-11-01 09:00:00']]]);
$hz = static function (string $m, array $b = []) { $_GET = ['shop' => '3']; $GLOBALS['corps'] = $b + ['shop' => '3']; http_response_code(200); $GLOBALS['envois'] = []; return bdvRoute($m, $m === 'GET' ? '/dashboard/bureaux-dev/hors-zone' : '/dashboard/bureaux-dev/hors-zone/statut'); };
$r = $hz('GET');
verifie('l’original et la copie réunis, avec le compte du magasin', ($r['tfbuddy'] ?? '') === 'ok' && count($r['lignes']) === 2 && $r['lignes'][0]['tfb']['id'] === 9 && $r['lignes'][0]['copie']['id'] === 501 && $r['nombre']['ouvertes'] === 1, json_encode($r));
verifie('lu avec le compte du magasin, jamais celui du cockpit', $GLOBALS['envois'] === [['magasin', 'GET', P . 'webshop-delivery-interests', null]]);
verifie('ni la clé d’envoi ni les données brutes', !str_contains(json_encode($r), 'CLEPRIVEE'));
$GLOBALS['jetonShop'] = 5;
$r = $hz('GET');
verifie('le compte d’un autre magasin : rien lu de TF Buddy, la copie seule, dit en clair, réponse 200', $r['tfbuddy'] === 'refus' && $GLOBALS['envois'] === [] && count($r['lignes']) === 1 && $r['lignes'][0]['tfb'] === null && str_contains($r['texte'], 'autre magasin') && http_response_code() === 200);
$r = $hz('POST', ['id' => 9, 'statut' => 'closed']);
verifie('le statut avec le compte d’un autre magasin : refusé, rien n’est parti', !empty($r['refus']) && $GLOBALS['envois'] === [] && http_response_code() === 403);
$GLOBALS['jetonShop'] = 3; $GLOBALS['jeton'] = null;
$r = $hz('GET');
verifie('sans compte du magasin : la copie seule, « sans »', $r['tfbuddy'] === 'sans' && $GLOBALS['envois'] === [] && count($r['lignes']) === 1);
$r = $hz('POST', ['id' => 9, 'statut' => 'closed']);
verifie('le statut sans compte du magasin : refusé, rien n’est parti', !empty($r['refus']) && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = 'j';
$r = $hz('POST', ['id' => 9, 'statut' => 'closed']);
verifie('le statut : PATCH management_status de l’original, avec le compte du magasin', ($r['ok'] ?? false) && $GLOBALS['envois'] === [['magasin', 'PATCH', P . 'webshop-delivery-interests/9', ['management_status' => 'closed']]]);
verifie('un statut inconnu : 400, rien n’est parti', isset($hz('POST', ['id' => 9, 'statut' => 'perdu'])['error']) && http_response_code() === 400 && $GLOBALS['envois'] === []);
$GLOBALS['rep']['GET ' . P . 'webshop-delivery-interests'] = [500, null];
$r = $hz('GET');
verifie('TF Buddy en panne : la copie seule, dit', $r['tfbuddy'] === 'erreur' && str_contains($r['texte'], 'HTTP 500') && count($r['lignes']) === 1);

echo "Le compte d’un autre magasin (04/12/2026, audit de reprise F, E17)\n";
$GLOBALS['rep'] = []; $GLOBALS['jetonShop'] = 5;
foreach (['reglages', 'paiements'] as $o) {
    $r = get('/dashboard/boutique/' . $o);
    verifie("lecture « $o » avec le jeton du magasin 5 : refusée, rien n’est lu", !empty($r['refus']) && str_contains($r['error'], 'autre magasin') && http_response_code() === 403 && $GLOBALS['envois'] === []);
}
foreach (['mode' => ['mode' => 'collect'], 'fuseau' => ['fuseau' => 'Europe/Brussels'], 'exceptions' => ['exceptions' => []], 'remises' => ['remises' => []],
    'restriction' => [], 'restriction/supprimer' => ['id' => 4], 'mail' => [], 'mail/test' => [], 'stripe' => ['etape' => 'connecter']] as $o => $b) {
    $r = post('/dashboard/boutique/' . $o, $b);
    verifie("écriture « $o » avec le jeton du magasin 5 : refusée avant l’appel", !empty($r['refus']) && http_response_code() === 403 && $GLOBALS['envois'] === []);
}
$GLOBALS['envois'] = [];
$r = wr_boutique_demande(['id' => 9, 'statut' => 'closed'], 3);
verifie('le statut d’une demande (appel direct) avec le jeton du magasin 5 : refusé', !empty($r['refus']) && $GLOBALS['envois'] === []);
$GLOBALS['jetonShop'] = 3;
$GLOBALS['rep']['PUT ' . P . 'webshop-settings'] = [0, null];
$r = post('/dashboard/boutique/fuseau', ['fuseau' => 'Europe/Brussels']);
verifie('une écriture sans réponse : « issue incertaine, relisez », envoyée une seule fois', !($r['ok'] ?? true) && !empty($r['incertain']) && str_contains($r['error'], 'issue incertaine') && http_response_code() === 504 && count($GLOBALS['envois']) === 1);
$GLOBALS['rep']['GET ' . P . 'webshop-settings'] = [0, null];
$r = get('/dashboard/boutique/reglages');
verifie('une lecture sans réponse n’est pas « incertaine »', empty($r['incertain']) && str_contains($r['error'] ?? '', 'ne répond pas'));

echo "Le routeur\n";
verifie('hors du module : rien', btqRoute('GET', '/dashboard/marketing') === null);
verifie('sans magasin : refus', isset(get('/dashboard/boutique/reglages', ['shop' => '0'])['error']));
verifie('route inconnue : 404', isset(get('/dashboard/boutique/tout')['error']) && http_response_code() === 404);
verifie('PUT : 404', isset(btqRoute('PUT', '/dashboard/boutique/mode')['error']) && http_response_code() === 404);

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
