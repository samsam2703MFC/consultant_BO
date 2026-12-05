#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des lectures, sans en-têtes déjà partis

/**
 * Tests des Réglages TF Buddy de la roue (panel/src/reglages_tfb.php, 03/12/2026, module 13 du transfert) — sans base,
 * sans réseau.
 *
 *   php panel/bin/tests_reglages.php
 *
 * Les formes (appareil, jours, prix, copies, texte ↔ HTML, profil, licence, factures) ; puis les routes avec un TF Buddy
 * en doublure : le compte du magasin, et le bon ; listes blanches (ni identifiant ni clé d'un appareil, ni PIN ni taux
 * horaire d'une personne, ni le mot de passe de la fiche du magasin) ; la caisse choisie relue ; le modèle relu, patché
 * par son identifiant et seulement sur les champs du magasin ; Stripe chez Stripe seulement.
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

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function get(string $chemin, array $q = []): array { $_GET = $q + ['shop' => '3']; http_response_code(200); $GLOBALS['envois'] = []; return rglRoute('GET', $chemin) ?? ['nul' => true]; }
function post(string $chemin, array $b): array { $_GET = []; $GLOBALS['corps'] = $b + ['shop' => 3]; http_response_code(200); $GLOBALS['envois'] = []; return rglRoute('POST', $chemin) ?? ['nul' => true]; }
function envoyes(string $m = ''): array { return array_values(array_filter($GLOBALS['envois'], static fn ($e) => $e[0] === 'magasin' && ($m === '' || $e[1] === $m))); }
function propre($x): bool { return !preg_match('/LEURRE|4321|cus_|money_per_hour|refresh_token|device_connection_key|admin_pin/', (string) json_encode($x)); }
$ok200 = static fn ($d) => [200, ['success' => true, 'data' => $d]];
$_SERVER['HTTP_HOST'] = 'cockpit.exemple.be'; $_SERVER['HTTPS'] = 'on';

$app = static fn (int $id, string $nom, string $type) => ['id' => $id, 'name' => $nom, 'type' => $type, 'login' => 'LEURRE', 'password' => 'LEURRE',
    'device_connection_key' => 'LEURRE', 'admin_pin' => '4321', 'refresh_token' => 'LEURRE', 'id_shop' => 3];
$APP = [$app(12, 'Caisse comptoir', 'pos'), $app(14, 'Caisse terrasse', 'pos'), $app(21, 'Tablette cuisine', 'kitchen_tablet'), 'pas un appareil', ['id' => 'x']];

echo "Les formes\n";
$a = rglAppareilDe($APP[0]);
verifie('appareil : id, nom, Caisse', $a === ['id' => 12, 'nom' => 'Caisse comptoir', 'type' => 'Caisse', 'caisse' => true]);
verifie('appareil : tablette de cuisine, pas une caisse', rglAppareilDe($APP[2])['type'] === 'Tablette de cuisine' && !rglAppareilDe($APP[2])['caisse']);
verifie('appareils : les illisibles écartés, rien de secret', count(rglAppareils($APP)) === 3 && propre(rglAppareils($APP)));
verifie('appareil choisi : entier positif seulement', rglIdAppareil('12') === 12 && rglIdAppareil(0) === null && rglIdAppareil('1x') === null && rglIdAppareil(1.5) === null);
verifie('jours : triés, sans doublon', rglJours([5, '1', 3, 1]) === [1, 3, 5] && rglJours([]) === []);
verifie('jours : hors 1–7 ou illisibles → null', rglJours([0]) === null && rglJours([8]) === null && rglJours(['lundi']) === null && rglJours('1,2') === null);
verifie('prix : virgule, deux décimales', rglPrix('12,5') === '12.50' && rglPrix(9.9) === '9.90' && rglPrix('15') === '15.00');
verifie('prix : nul, négatif, trois décimales, texte → null', rglPrix('0') === null && rglPrix('-1') === null && rglPrix('1.234') === null && rglPrix('dix') === null && rglPrix([]) === null);
verifie('HTML → texte : paragraphes, retours, entités', rglTexteDe('<p>Bonjour&nbsp;<b>[[ client_name ]]</b>,</p><p>ligne 1<br>ligne 2</p>') === "Bonjour\u{00A0}[[ client_name ]],\n\nligne 1\nligne 2");
verifie('HTML → texte : un script ne passe pas en balise', !str_contains(rglTexteDe('<script>alert(1)</script>ok'), '<'));
verifie('texte → HTML : échappé, paragraphes, retours', rglHtmlDe("Merci <b>!\nÀ bientôt\n\nFin") === '<p>Merci &lt;b&gt;!<br>' . "\n" . 'À bientôt</p><p>Fin</p>' && rglHtmlDe("  \n ") === '');
verifie('variables d’un texte', rglVariables('[[ due_date ]] et [[total_ttc]] puis [[ due_date ]]') === ['due_date', 'total_ttc']);
verifie('copies : virgules, points-virgules, espaces ; sans doublon', rglCopies('a@exemple.be; b@exemple.be, a@exemple.be') === ['a@exemple.be, b@exemple.be', null] && rglCopies('') === ['', null]);
verifie('copies : adresse fausse refusée', rglCopies('a@exemple.be, pas-une-adresse')[0] === null);
verifie('copies : six adresses refusées', rglCopies(implode(',', array_map(static fn ($i) => "p$i@exemple.be", range(1, 6))))[0] === null);
$M = rglModeleDe(['id' => 301, 'locale' => 'fr', 'subject' => 'Facture [[ invoice_number ]]', 'body' => '<p>Bonjour</p>', 'franchisor_additional_body' => '<p>Réseau</p>',
    'franchisee_additional_body' => '<p>Merci</p>', 'email_bc' => 'a@exemple.be', 'email_bcc' => '', 'smtp_password' => 'LEURRE'], 'invoice');
verifie('modèle : en liste blanche, en texte', $M['objet'] === 'Facture [[ invoice_number ]]' && $M['complement'] === 'Merci' && $M['franchiseur'] === 'Réseau' && $M['cc'] === 'a@exemple.be' && propre($M));
$P = rglProfilDe(['id' => 57, 'name' => 'Sandra', 'surname' => 'Exemple', 'display_name' => '', 'lang_code' => 'NL', 'pin' => '4321', 'password' => 'LEURRE', 'refresh_token' => 'LEURRE',
    'money_per_hour' => 'LEURRE', 'create_timestamp' => '2025-03-01 08:00:00', 'positions' => [['name' => 'Vendeuse', 'level_name' => 'B', 'salary' => 'LEURRE'], 'x'],
    'competencies' => [['name' => 'Caisse', 'category_name' => 'Vente', 'created_at' => '2025-04-02 10:00:00', 'secret' => 'LEURRE']]]);
verifie('profil : nom, langue, depuis, postes, compétences', $P['nom'] === 'Sandra Exemple' && $P['langue'] === 'nl' && $P['depuis'] === '2025-03-01' && count($P['postes']) === 1 && $P['competences'][0]['le'] === '2025-04-02');
verifie('profil : ni PIN, ni mot de passe, ni jeton, ni taux horaire', propre($P));
verifie('profil : langue inconnue → vide', rglProfilDe(['lang_code' => 'de'])['langue'] === '');
$L = rglLicenceDe(['license_status' => 'past_due', 'valid_until' => '2026-11-30T00:00:00Z', 'grace_period_until' => '2026-12-14']);
verifie('licence en retard : portail, dates', $L['statutNom'] === 'Paiement en retard' && !$L['active'] && $L['action'] === 'portail' && $L['jusquau'] === '2026-11-30' && $L['grace'] === '2026-12-14');
verifie('licence d’essai : fin de l’essai, active', rglLicenceDe(['license_status' => 'trialing', 'trial_end' => '2026-12-20', 'valid_until' => '2027-01-01'])['jusquau'] === '2026-12-20' && rglLicenceDe(['license_status' => 'trialing'])['active']);
verifie('licence expirée ou inconnue : souscrire', rglLicenceDe(['license_status' => 'expired'])['action'] === 'souscrire' && rglLicenceDe(null)['statut'] === 'inconnu' && rglLicenceDe(null)['action'] === 'souscrire');
$fa = static fn (string $id, string $le, $shop = '3', string $pk = 'sklep', array $plus = []) => $plus + ['stripe_invoice_id' => $id, 'created_at' => $le, 'package_code' => $pk, 'external_id' => $shop,
    'amount_due' => 4900, 'currency' => 'eur', 'status' => 'paid', 'customer_id' => 'cus_LEURRE', 'invoice_pdf_url' => 'https://pay.stripe.com/invoice/x/pdf', 'hosted_invoice_url' => 'https://invoice.stripe.com/i/x'];
$F = rglFacturesDe([$fa('in_1AAA1111', '2026-10-01'), $fa('in_1BBB2222', '2026-11-01'), $fa('in_autre', '2026-11-02', '5'), $fa('in_pack', '2026-11-03', '3', 'consultant'),
    $fa('in_1CCC3333', '2026-09-01', '3', 'sklep', ['invoice_pdf_url' => 'https://evil.example/x.pdf', 'hosted_invoice_url' => 'http://invoice.stripe.com/i/x']), 'x'], 3);
verifie('factures : celles du magasin et de l’abonnement seules, plus récentes d’abord', array_column($F, 'numero') === ['1BBB2222', '1AAA1111', '1CCC3333'], json_encode(array_column($F, 'numero')));
verifie('factures : liens chez Stripe seulement, en https', $F[0]['pdf'] === 'https://pay.stripe.com/invoice/x/pdf' && $F[0]['page'] === 'https://invoice.stripe.com/i/x' && $F[2]['pdf'] === null && $F[2]['page'] === null);
verifie('factures : sans identifiant du client Stripe', propre($F) && $F[0]['statutNom'] === 'Payée');

echo "\nLe compte du magasin\n";
$GLOBALS['jeton'] = null;
foreach (['appareils', 'etiquettes', 'vente', 'modeles', 'profil', 'abonnement'] as $o) {
    $x = get('/dashboard/reglages/' . $o);
    verifie("sans le compte du magasin : $o refusé, rien envoyé", ($x['refus'] ?? false) && http_response_code() === 403 && $GLOBALS['envois'] === []);
}
$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 5;
foreach (['appareils' => ['appareil' => 12], 'modeles' => ['type' => 'invoice', 'langue' => 'fr'], 'profil/langue' => ['langue' => 'fr'], 'abonnement/stripe' => []] as $o => $b) {
    $x = post('/dashboard/reglages/' . $o, $b);
    verifie("jeton d’un autre magasin : $o refusé, rien envoyé", ($x['refus'] ?? false) && str_contains($x['texte'], 'autre magasin') && $GLOBALS['envois'] === []);
}
// Un jeton qui ne dit pas son magasin est refusé avant tout envoi (05/12/2026, audit complet, part 9, B9).
$GLOBALS['shopJeton'] = null;
foreach (['appareils' => ['appareil' => 12], 'profil/langue' => ['langue' => 'fr']] as $o => $b) {
    $x = post('/dashboard/reglages/' . $o, $b);
    verifie("jeton sans magasin : $o refusé, rien envoyé", ($x['refus'] ?? false) && str_contains($x['texte'], 'ne dit pas son magasin') && http_response_code() === 403 && $GLOBALS['envois'] === [], json_encode($x, JSON_UNESCAPED_UNICODE));
}
$GLOBALS['shopJeton'] = 3;
verifie('route inconnue : 404', isset(get('/dashboard/reglages/pirate')['error']) && http_response_code() === 404);
verifie('hors des réglages : pas pour ce module', rglRoute('GET', '/dashboard/redevances/liste') === null);

echo "\nAppareils et imprimante d’étiquettes\n";
$GLOBALS['rep']['GET /panel/shops/3/order-printer'] = $ok200(['device_id' => 12, 'devices' => $APP]);
$x = get('/dashboard/reglages/appareils');
verifie('appareils : trois, la caisse qui imprime', $x['ok'] && count($x['appareils']) === 3 && $x['imprimante'] === 12);
verifie('appareils : ni identifiant, ni mot de passe, ni clé, ni PIN, ni jeton', propre($x));
$GLOBALS['rep']['GET /panel/shops/3/order-printer'] = $ok200(['device_id' => 21, 'devices' => $APP]);
verifie('imprimante lue sur une tablette : aucune', get('/dashboard/reglages/appareils')['imprimante'] === null);
$GLOBALS['rep']['GET /panel/shops/3/order-printer'] = $ok200(['device_id' => 12, 'devices' => $APP]);
$GLOBALS['rep']['PUT /panel/shops/3/order-printer'] = $ok200(['device_id' => 14]);
$x = post('/dashboard/reglages/appareils', ['appareil' => 14]);
$e = envoyes('PUT');
verifie('choisir la caisse terrasse : relue puis écrite', $x['ok'] && count($e) === 1 && $e[0][3] === ['device_id' => 14] && str_contains($x['texte'], 'Caisse terrasse'));
$x = post('/dashboard/reglages/appareils', ['appareil' => 21]);
verifie('une tablette n’imprime pas les commandes : 409, rien écrit', !$x['ok'] && http_response_code() === 409 && envoyes('PUT') === []);
$x = post('/dashboard/reglages/appareils', ['appareil' => 99]);
verifie('un appareil d’ailleurs : 409, rien écrit', !$x['ok'] && http_response_code() === 409 && envoyes('PUT') === []);
verifie('appareil illisible : 422', !(post('/dashboard/reglages/appareils', ['appareil' => 'x'])['ok'] ?? true) && http_response_code() === 422 && $GLOBALS['envois'] === []);

$GLOBALS['rep']['GET /shops/3/product-label-printing/settings'] = $ok200(['device_id' => null, 'auto_receipts' => false, 'devices' => $APP]);
$x = get('/dashboard/reglages/etiquettes');
verifie('étiquettes : aucune imprimante, pas de réception automatique', $x['ok'] && $x['appareil'] === null && $x['reception'] === false && propre($x));
$GLOBALS['rep']['PUT /shops/3/product-label-printing/settings'] = $ok200([]);
$x = post('/dashboard/reglages/etiquettes', ['appareil' => 21, 'reception' => true]);
verifie('étiquettes : la tablette, réception automatique', $x['ok'] && envoyes('PUT')[0][3] === ['device_id' => 21, 'auto_receipts' => true]);
$x = post('/dashboard/reglages/etiquettes', ['appareil' => null, 'reception' => false]);
verifie('étiquettes : aucune → en pause', $x['ok'] && envoyes('PUT')[0][3] === ['device_id' => null, 'auto_receipts' => false] && str_contains($x['texte'], 'pause'));
verifie('étiquettes : réception non booléenne → 422', !(post('/dashboard/reglages/etiquettes', ['appareil' => 21, 'reception' => 'oui'])['ok'] ?? true) && http_response_code() === 422 && $GLOBALS['envois'] === []);
verifie('étiquettes : appareil d’ailleurs → 409', !(post('/dashboard/reglages/etiquettes', ['appareil' => 99, 'reception' => true])['ok'] ?? true) && http_response_code() === 409 && envoyes('PUT') === []);

echo "\nParamètres de vente\n";
$GLOBALS['rep']['GET /shops/3/product-menu-availability'] = $ok200(['menu_available_days' => [5, 1, 2, 3, 4]]);
$GLOBALS['rep']['GET /shops/3/combined-product-settings'] = $ok200(['can_manage' => true, 'inventory_ready' => false, 'prices' => ['L' => '9.90', 'XL' => 12.9, 'XXL' => '15.90']]);
$x = get('/dashboard/reglages/vente');
verifie('vente : jours triés, prix lus, droit de les changer', $x['ok'] && $x['menus']['jours'] === [1, 2, 3, 4, 5] && $x['composes']['prix'] === ['L' => '9.90', 'XL' => '12.90', 'XXL' => '15.90'] && $x['composes']['peut'] && !$x['composes']['stockPret']);
$GLOBALS['rep']['GET /shops/3/combined-product-settings'] = [500, null];
$x = get('/dashboard/reglages/vente');
verifie('vente : une carte illisible, l’autre quand même', $x['ok'] && $x['menus'] !== null && $x['composes'] === null && isset($x['erreurs']['composes']) && http_response_code() === 200);
$GLOBALS['rep']['GET /shops/3/combined-product-settings'] = $ok200(['can_manage' => true, 'prices' => ['L' => '9.90', 'XL' => '12.90', 'XXL' => '15.90']]);
$GLOBALS['rep']['PUT /shops/3/product-menu-availability'] = $ok200([]);
$x = post('/dashboard/reglages/vente/menus', ['jours' => [6, 7, 6]]);
verifie('menus : le week-end, sans doublon', $x['ok'] && envoyes('PUT')[0][3] === ['menu_available_days' => [6, 7]]);
$x = post('/dashboard/reglages/vente/menus', ['jours' => []]);
verifie('menus : aucun jour → désactivés', $x['ok'] && str_contains($x['texte'], 'désactivés'));
verifie('menus : jour 8 → 422', !(post('/dashboard/reglages/vente/menus', ['jours' => [8]])['ok'] ?? true) && http_response_code() === 422 && $GLOBALS['envois'] === []);
$GLOBALS['rep']['PUT /shops/3/combined-product-settings'] = $ok200([]);
$x = post('/dashboard/reglages/vente/composes', ['prix' => ['L' => '10', 'XL' => '13,5', 'XXL' => '16.90']]);
verifie('composés : relus, puis les trois prix', $x['ok'] && envoyes('PUT')[0][3] === ['prices' => ['L' => '10.00', 'XL' => '13.50', 'XXL' => '16.90']] && envoyes('GET')[0][2] === '/shops/3/combined-product-settings');
verifie('composés : un prix nul → 422, rien lu', !(post('/dashboard/reglages/vente/composes', ['prix' => ['L' => '0', 'XL' => '1', 'XXL' => '2']])['ok'] ?? true) && http_response_code() === 422 && $GLOBALS['envois'] === []);
$GLOBALS['rep']['GET /shops/3/combined-product-settings'] = $ok200(['can_manage' => false, 'prices' => []]);
$x = post('/dashboard/reglages/vente/composes', ['prix' => ['L' => '10', 'XL' => '13', 'XXL' => '16']]);
verifie('composés : sans le droit (lu chez TF Buddy) → 403, rien écrit', !$x['ok'] && http_response_code() === 403 && envoyes('PUT') === []);

echo "\nModèles de messages\n";
$mod = static fn (int $id, string $type, string $lg, array $plus = []) => $plus + ['id' => $id, 'email_type' => $type, 'locale' => $lg, 'subject' => 'Objet', 'body' => '<p>Corps</p>',
    'franchisee_additional_body' => '<p>Merci</p>', 'email_bc' => '', 'email_bcc' => '', 'smtp_password' => 'LEURRE'];
$GLOBALS['rep']['GET /shops/3/email-templates?type=invoice&locale=fr'] = $ok200($mod(301, 'invoice', 'fr'));
$GLOBALS['rep']['GET /shops/3/email-templates?type=offer&locale=nl'] = $ok200($mod(305, 'invoice', 'nl'));
$GLOBALS['rep']['GET /shops/3/email-templates?type=hard_payment_reminder&locale=nl'] = $ok200(['template' => $mod(314, 'hard_payment_reminder', 'nl')]);
$x = get('/dashboard/reglages/modeles');
verifie('modèle : facture en français par défaut, sans identifiant', $x['ok'] && $x['modele']['type'] === 'invoice' && $x['modele']['langue'] === 'fr' && !isset($x['modele']['id']) && $x['modele']['complement'] === 'Merci');
verifie('modèle : ni mot de passe, types et langues (polonais compris, lot 4)', propre($x) && count($x['types']) === 5 && array_keys($x['langues']) === ['fr', 'nl', 'en', 'pl']);
verifie('modèle enveloppé : relance ferme en néerlandais', get('/dashboard/reglages/modeles', ['type' => 'hard_payment_reminder', 'langue' => 'nl'])['modele']['type'] === 'hard_payment_reminder');
verifie('TF Buddy rend un autre type : 502', !(get('/dashboard/reglages/modeles', ['type' => 'offer', 'langue' => 'nl'])['ok'] ?? true) && http_response_code() === 502);
verifie('type ou langue inconnus : 422 sans appel', !(get('/dashboard/reglages/modeles', ['type' => 'pirate'])['ok'] ?? true) && http_response_code() === 422 && $GLOBALS['envois'] === []
    && !(get('/dashboard/reglages/modeles', ['langue' => 'de'])['ok'] ?? true) && $GLOBALS['envois'] === []);
// TF Buddy rend le type en MAJUSCULES (vu le 04/12/2026 en GET réel ; audit fonctionnel 7, bloquant 1 : chaque modèle
// donnait 502) : le type et la langue se comparent sans la casse, et restent en minuscules dans la demande et la réponse.
$GLOBALS['rep']['GET /shops/3/email-templates?type=soft_payment_reminder&locale=nl'] = $ok200($mod(331, 'SOFT_PAYMENT_REMINDER', 'nl'));
$x = get('/dashboard/reglages/modeles', ['type' => 'soft_payment_reminder', 'langue' => 'nl']);
verifie('type rendu en majuscules (SOFT_PAYMENT_REMINDER) : le modèle s’ouvre', ($x['ok'] ?? false) && $x['modele']['type'] === 'soft_payment_reminder' && $x['modele']['langue'] === 'nl' && http_response_code() === 200, json_encode($x));
$GLOBALS['rep']['GET /shops/3/email-templates?type=invoice&locale=en'] = $ok200(['template' => $mod(332, 'INVOICE', 'EN')]);
$x = get('/dashboard/reglages/modeles', ['type' => 'INVOICE', 'langue' => 'En']);
verifie('type et langue en majuscules des deux côtés : demandés en minuscules, la langue rendue en minuscules', ($x['ok'] ?? false) && $x['modele']['type'] === 'invoice' && $x['modele']['langue'] === 'en'
    && envoyes('GET')[0][2] === '/shops/3/email-templates?type=invoice&locale=en', json_encode([$x, envoyes('GET')]));
$GLOBALS['rep']['GET /shops/3/email-templates?type=offer&locale=fr'] = $ok200($mod(333, 'INVOICE', 'fr'));
verifie('un autre type, même en majuscules : toujours 502', !(get('/dashboard/reglages/modeles', ['type' => 'offer', 'langue' => 'fr'])['ok'] ?? true) && http_response_code() === 502);
$GLOBALS['rep']['GET /shops/3/email-templates?type=offer&locale=fr'] = $ok200($mod(334, 'OFFER', 'NL'));
verifie('une autre langue, même en majuscules : toujours 502', !(get('/dashboard/reglages/modeles', ['type' => 'offer', 'langue' => 'fr'])['ok'] ?? true) && http_response_code() === 502);
$GLOBALS['rep']['PATCH /email-templates/332'] = [204, null];
$x = post('/dashboard/reglages/modeles', ['type' => 'invoice', 'langue' => 'en', 'cc' => 'compta@exemple.be', 'cci' => '', 'complementHtml' => '<p>Thank you</p>']);
$p = envoyes('PATCH');
verifie('enregistrer un modèle rendu en majuscules : relu, patché par son identifiant', ($x['ok'] ?? false) && count($p) === 1 && $p[0][2] === '/email-templates/332' && $p[0][3]['franchisee_additional_body'] === '<p>Thank you</p>', json_encode([$x, $p]));
// Lot 4 (04/12/2026, confort 15) : le modèle en polonais, lu comme les autres (`locale=pl`).
$GLOBALS['rep']['GET /shops/3/email-templates?type=invoice&locale=pl'] = $ok200($mod(320, 'invoice', 'pl'));
$x = get('/dashboard/reglages/modeles', ['type' => 'invoice', 'langue' => 'pl']);
verifie('modèle en polonais : lu par locale=pl', $x['ok'] && $x['modele']['langue'] === 'pl' && envoyes('GET')[0][2] === '/shops/3/email-templates?type=invoice&locale=pl');
$GLOBALS['rep']['PATCH /email-templates/301'] = [204, null];
$x = post('/dashboard/reglages/modeles', ['type' => 'invoice', 'langue' => 'fr', 'id' => 999, 'cc' => 'compta@exemple.be', 'cci' => '', 'complement' => "Merci <b>!\nÉchéance : [[ due_date ]]",
    'objet' => 'PIRATE', 'franchisor_additional_body' => 'PIRATE', 'email_type' => 'offer']);
$p = envoyes('PATCH');
verifie('enregistrer : le modèle relu, patché par son identifiant', $x['ok'] && count($p) === 1 && $p[0][2] === '/email-templates/301');
verifie('enregistrer : seuls les champs du magasin partent', array_keys($p[0][3]) === ['email_bc', 'email_bcc', 'franchisee_additional_body'] && !str_contains(json_encode($p[0][3]), 'PIRATE'));
verifie('enregistrer : le complément en HTML échappé', $p[0][3]['franchisee_additional_body'] === "<p>Merci &lt;b&gt;!<br>\nÉchéance : [[ due_date ]]</p>" && $p[0][3]['email_bc'] === 'compta@exemple.be');
$x = post('/dashboard/reglages/modeles', ['type' => 'invoice', 'langue' => 'fr', 'complement' => 'Bonjour [[ offer_number ]]']);
verifie('variable d’un autre modèle : 422, rien écrit', !$x['ok'] && http_response_code() === 422 && str_contains($x['error'], 'offer_number') && envoyes('PATCH') === []);
verifie('copie fausse : 422, rien écrit', !(post('/dashboard/reglages/modeles', ['type' => 'invoice', 'langue' => 'fr', 'cci' => 'pas@'])['ok'] ?? true) && http_response_code() === 422 && envoyes('PATCH') === []);
verifie('complément trop long : 422', !(post('/dashboard/reglages/modeles', ['type' => 'invoice', 'langue' => 'fr', 'complement' => str_repeat('a', 4001)])['ok'] ?? true) && http_response_code() === 422 && envoyes('PATCH') === []);

echo "\nLe complément mis en forme (04/12/2026, audit de reprise F, E4)\n";
// La forme d'un complément écrit au panel (Summernote) : gras, couleur, police, liste, lien — et des leurres.
$PANEL = '<p>Merci pour votre <b>confiance</b> ! <span style="color: rgb(156, 0, 0); font-family: Arial;">Paiement à 14 jours.</span></p>'
    . '<ul><li>Virement : voir ci-dessus</li><li>En magasin : <a href="https://exemple.be/paiement" target="_blank">notre page</a></li></ul>'
    . '<p><img src="x" onerror="alert(\'LEURRE\')"><a href="javascript:alert(1)">Contact</a><script>alert("LEURRE")</script></p>';
$S = rglHtmlSur($PANEL);
verifie('sûr : gras, couleur, liste et lien https gardés', $S === '<p>Merci pour votre <b>confiance</b> ! <span style="color: rgb(156, 0, 0)">Paiement à 14 jours.</span></p><ul><li>Virement : voir ci-dessus</li><li>En magasin : <a href="https://exemple.be/paiement">notre page</a></li></ul><p>Contact</p>', $S);
verifie('sûr : ni script, ni image, ni on*, ni javascript:, ni police, ni target', !preg_match('/script|img|onerror|javascript|font-family|target|LEURRE/i', $S));
verifie('sûr : <font color> → span, div → p, commentaire ôté, mailto gardé, http refusé',
    rglHtmlSur('<div>a<font color="#8D1D2C">b</font><!-- c --><a href="mailto:compta@exemple.be">m</a><a href="http://exemple.be">h</a></div>') === '<p>a<span style="color: #8d1d2c">b</span><a href="mailto:compta@exemple.be">m</a>h</p>');
verifie('sûr : un style sans couleur valable ou un attribut libre → déplié', rglHtmlSur('<span style="background:url(javascript:1)" class="x" onclick="y()">d</span><span style="color: expression(alert(1))">e</span><p style="color:red" onclick="x()">f</p>') === 'de<p>f</p>');
verifie('sûr : svg, iframe, style et formulaire ôtés avec leur contenu', rglHtmlSur('<svg><script>1</script>s</svg><iframe>i</iframe><style>p{}</style><form><input value="v">f</form>ok') === 'ok');
verifie('sûr : texte échappé, entités gardées', rglHtmlSur('é &amp; &lt;x&gt; "q"') === 'é &amp; &lt;x&gt; &quot;q&quot;');
verifie('sûr : rien que du vide → ""', rglHtmlSur('<p><br></p>') === '' && rglHtmlSur('') === '' && rglHtmlSur(['x']) === '');
verifie('couleur : #rgb, rgb(), nom ; le reste refusé', rglCouleur('#ABC') === '#abc' && rglCouleur('rgb(1,2,3)') === 'rgb(1, 2, 3)' && rglCouleur('red') === 'red'
    && rglCouleur('rgb(300,0,0)') === null && rglCouleur('url(x)') === null && rglCouleur('#12') === null);
verifie('lien : https et mailto seulement', rglLien('https://exemple.be/a?b=1') !== null && rglLien('mailto:a@exemple.be') !== null
    && rglLien('http://exemple.be') === null && rglLien('javascript:alert(1)') === null && rglLien('https://exemple.be/"onmouseover') === null && rglLien('//exemple.be') === null);
$GLOBALS['rep']['GET /shops/3/email-templates?type=invoice&locale=fr'] = $ok200($mod(301, 'invoice', 'fr', ['franchisee_additional_body' => $PANEL]));
$x = get('/dashboard/reglages/modeles');
verifie('lecture : le complément en HTML sûr, et en texte', $x['modele']['complementHtml'] === $S && str_starts_with($x['modele']['complement'], 'Merci pour votre confiance') && propre($x));
verifie('lecture : le texte de TF Buddy reste du texte', $x['modele']['corps'] === 'Corps' && !str_contains(json_encode($x['modele']['corps']), '<'));
$x = post('/dashboard/reglages/modeles', ['type' => 'invoice', 'langue' => 'fr', 'cc' => '', 'cci' => '',
    'complementHtml' => '<p>Merci <b>beaucoup</b> <span style="color:#8D1D2C" onmouseover="x()">[[ due_date ]]</span><script>alert(1)</script><img src=x onerror=y></p>']);
$p = envoyes('PATCH');
verifie('enregistrer : la mise en forme part, nettoyée', $x['ok'] && count($p) === 1 && $p[0][3]['franchisee_additional_body'] === '<p>Merci <b>beaucoup</b> <span style="color: #8d1d2c">[[ due_date ]]</span></p>', json_encode($p[0][3] ?? null));
$x = post('/dashboard/reglages/modeles', ['type' => 'invoice', 'langue' => 'fr', 'cc' => 'compta@exemple.be', 'cci' => '', 'complementHtml' => $S]);
$p = envoyes('PATCH');
verifie('enregistrer : complément inchangé → l’original de TF Buddy repart tel quel', $x['ok'] && ($p[0][3]['franchisee_additional_body'] ?? '') === $PANEL);
verifie('enregistrer : variable inconnue dans le HTML → 422', !(post('/dashboard/reglages/modeles', ['type' => 'invoice', 'langue' => 'fr', 'complementHtml' => '<p><b>[[ offer_number ]]</b></p>'])['ok'] ?? true) && http_response_code() === 422 && envoyes('PATCH') === []);
verifie('enregistrer : plus de 4000 caractères de texte → 422', !(post('/dashboard/reglages/modeles', ['type' => 'invoice', 'langue' => 'fr', 'complementHtml' => '<p>' . str_repeat('a', 4001) . '</p>'])['ok'] ?? true) && http_response_code() === 422 && envoyes('PATCH') === []);
verifie('enregistrer : un complément qui n’est pas un texte → 422', !(post('/dashboard/reglages/modeles', ['type' => 'invoice', 'langue' => 'fr', 'complementHtml' => ['<p>x</p>']])['ok'] ?? true) && http_response_code() === 422 && envoyes('PATCH') === []);
$GLOBALS['rep']['PATCH /email-templates/301'] = [0, null];
$x = post('/dashboard/reglages/modeles', ['type' => 'invoice', 'langue' => 'fr', 'complementHtml' => '<p>Autre</p>']);
verifie('enregistrer sans réponse : incertain, une seule fois', !$x['ok'] && !empty($x['incertain']) && str_contains($x['error'], 'incertaine') && count(envoyes('PATCH')) === 1);
$GLOBALS['rep']['PATCH /email-templates/301'] = [204, null];
$GLOBALS['rep']['GET /shops/3/email-templates?type=invoice&locale=fr'] = $ok200($mod(0, 'invoice', 'fr'));
verifie('modèle relu sans identifiant : 502, rien écrit', !(post('/dashboard/reglages/modeles', ['type' => 'invoice', 'langue' => 'fr'])['ok'] ?? true) && http_response_code() === 502 && envoyes('PATCH') === []);

echo "\nMon profil\n";
$moi = ['id' => 57, 'id_shop' => 3, 'name' => 'Sandra', 'surname' => 'Exemple', 'login' => 'connexion.leurre', 'lang_code' => 'fr', 'pin' => '4321', 'password' => 'LEURRE', 'refresh_token' => 'LEURRE', 'money_per_hour' => 'LEURRE'];
$GLOBALS['rep']['GET /employees/57?include=positions,competencies'] = $ok200($moi);
// La fiche du magasin (lot 4, confort 11) : lue avec ses identifiants Peppol, par la liste blanche des documents, sans la banque.
$GLOBALS['rep']['GET /shops/3?include=peppol_identifiers'] = $ok200(['shop' => ['id' => 3, 'name' => 'Atelier Exemple', 'billing_name' => 'SRL Exemple', 'street' => 'rue de l’Exemple', 'street_num' => '12',
    'zip' => '6041', 'city' => 'Gosselies', 'full_tax_number' => 'BE0000000097', 'phone' => '+32 71 00 00 00', 'email_password' => 'LEURRE', 'bank_iban' => 'BE00 0000 0000 0000', 'bank_swift' => 'GEBABEBB',
    'peppol_identifiers' => [['identifier' => '0208:0000000097', 'is_active' => 1]]]]);
$x = get('/dashboard/reglages/profil');
verifie('profil : la personne connectée et son magasin', $x['ok'] && $x['profil']['id'] === 57 && $x['profil']['magasin'] === 'Atelier Exemple');
verifie('profil : ni PIN, ni mot de passe, ni jeton, ni taux, ni banque', propre($x) && !str_contains(json_encode($x), '0000 0000') && !str_contains(json_encode($x), 'GEBA') && !str_contains(json_encode($x), 'LEURRE'));
// Le `login` ne sort jamais au navigateur (audit fonctionnel du 04/12/2026, 7 : il sortait sous `identifiant`).
verifie('profil : ni identifiant de connexion, ni sa clé', !isset($x['profil']['identifiant']) && !str_contains(json_encode($x), 'connexion.leurre') && !array_key_exists('identifiant', rglProfilDe($moi)), json_encode($x['profil'] ?? null));
verifie('fiche du magasin : nom, raison sociale, adresse, TVA, téléphone, Peppol', ($x['fiche'] ?? null) === ['nom' => 'Atelier Exemple', 'raison' => 'SRL Exemple', 'adresse' => 'rue de l’Exemple 12',
    'cpVille' => '6041 Gosselies', 'tva' => 'BE0000000097', 'tel' => '+32 71 00 00 00', 'peppol' => '0208:0000000097']);
verifie('fiche d’un autre magasin : pas montrée', rglFicheMagasin(['id' => 5, 'name' => 'Autre'], 3) === null && rglFicheMagasin(['bank_iban' => 'BE00', 'email_password' => 'x'], 3) === null);
$GLOBALS['rep']['GET /employees/57?include=positions,competencies'] = $ok200($moi + ['id_shop' => 5]);
$GLOBALS['rep']['GET /employees/57?include=positions,competencies'][1]['data']['id_shop'] = 5;
verifie('personne d’un autre magasin : 403', !(get('/dashboard/reglages/profil')['ok'] ?? true) && http_response_code() === 403);
$GLOBALS['rep']['GET /employees/57?include=positions,competencies'][1]['data']['id_shop'] = 3;
$GLOBALS['rep']['PATCH /employees/57'] = $ok200([]);
$x = post('/dashboard/reglages/profil/langue', ['langue' => 'pl']);
verifie('langue : la personne relue, seule la langue part', $x['ok'] && envoyes('PATCH')[0][2] === '/employees/57' && envoyes('PATCH')[0][3] === ['lang_code' => 'pl']);
verifie('langue inconnue : 422 sans appel', !(post('/dashboard/reglages/profil/langue', ['langue' => 'de'])['ok'] ?? true) && http_response_code() === 422 && $GLOBALS['envois'] === []);

echo "\nAbonnement\n";
$GLOBALS['rep']['GET /panel/billing/status'] = $ok200(['license_status' => 'past_due', 'valid_until' => '2026-11-30', 'grace_period_until' => '2026-12-14', 'stripe_customer_id' => 'cus_LEURRE']);
$GLOBALS['rep']['GET /panel/billing/invoices'] = $ok200(['data' => [$fa('in_1AAA1111', '2026-10-01'), $fa('in_autre', '2026-11-02', '5')]]);
$x = get('/dashboard/reglages/abonnement');
verifie('abonnement : licence en retard, une facture (celle du magasin)', $x['ok'] && $x['licence']['statut'] === 'past_due' && count($x['factures']) === 1 && propre($x));
$GLOBALS['rep']['GET /panel/billing/invoices'] = [500, null];
$x = get('/dashboard/reglages/abonnement');
verifie('factures illisibles : la licence quand même', $x['ok'] && $x['factures'] === [] && $x['erreurFactures'] !== null && http_response_code() === 200);
$GLOBALS['rep']['POST /panel/billing/portal-session'] = $ok200(['url' => 'https://billing.stripe.com/p/session/x']);
$x = post('/dashboard/reglages/abonnement/stripe', []);
$e = envoyes('POST');
verifie('en retard : le portail de Stripe, retour au dashboard', $x['ok'] && $x['url'] === 'https://billing.stripe.com/p/session/x' && $x['action'] === 'portail' && $e[0][3]['return_url'] === 'https://cockpit.exemple.be/dashboard/?shop=3&vue=reglages&rg=abonnement&abo=retour');
foreach (['https://checkout.stripe.com/x', 'http://billing.stripe.com/x', 'https://billing.stripe.com.evil.example/x', 'https://u@billing.stripe.com/x', null] as $u) {
    $GLOBALS['rep']['POST /panel/billing/portal-session'] = $ok200(['url' => $u]);
    $x = post('/dashboard/reglages/abonnement/stripe', []);
    verifie('portail : adresse refusée ' . var_export($u, true), !$x['ok'] && http_response_code() === 502 && !isset($x['url']));
}
$GLOBALS['rep']['GET /panel/billing/status'] = $ok200(['license_status' => 'expired']);
$GLOBALS['rep']['POST /panel/billing/checkout-session'] = $ok200(['url' => 'https://checkout.stripe.com/c/pay/cs_1']);
$x = post('/dashboard/reglages/abonnement/stripe', []);
$e = envoyes('POST');
verifie('expirée : le paiement de Stripe, avec la session au retour', $x['ok'] && $x['action'] === 'souscrire' && str_ends_with($e[0][3]['success_url'], '&abo=retour&session_id={CHECKOUT_SESSION_ID}') && str_ends_with($e[0][3]['cancel_url'], '&abo=annule'));
$GLOBALS['rep']['POST /panel/billing/checkout-session'] = $ok200(['url' => 'https://billing.stripe.com/x']);
verifie('paiement : adresse du portail refusée', !(post('/dashboard/reglages/abonnement/stripe', [])['ok'] ?? true) && http_response_code() === 502);
$GLOBALS['rep']['POST /panel/billing/checkout-session'] = [422, ['error' => 'stripe_return_url_invalid']];
$x = post('/dashboard/reglages/abonnement/stripe', []);
verifie('Stripe refusé par TF Buddy : 503, la raison', !$x['ok'] && http_response_code() === 503 && str_contains($x['error'], 'stripe_return_url_invalid'));
$_SERVER['HTTP_HOST'] = 'evil.example/x?';
verifie('hôte illisible : 400 sans appel à Stripe', !(post('/dashboard/reglages/abonnement/stripe', [])['ok'] ?? true) && http_response_code() === 400 && envoyes('POST') === []);
$_SERVER['HTTP_HOST'] = 'cockpit.exemple.be';
$GLOBALS['rep']['POST /panel/billing/reconcile'] = $ok200([]);
$GLOBALS['rep']['GET /panel/billing/status'] = $ok200(['license_status' => 'active', 'valid_until' => '2026-12-31']);
$x = post('/dashboard/reglages/abonnement/verifier', ['session' => 'cs_test_abc123']);
verifie('vérifier : la session de Stripe, puis relue, active', $x['ok'] && envoyes('POST')[0][3] === ['checkout_session_id' => 'cs_test_abc123'] && $x['licence']['active'] && str_contains($x['texte'], 'actif'));
post('/dashboard/reglages/abonnement/verifier', ['session' => 'cs_<script>']);
verifie('vérifier : session illisible → sans session', envoyes('POST')[0][3] === ['checkout_session_id' => null]);

echo "\nLe PIN (tfb_magasin.php, sans réseau)\n";
// Les fonctions du PIN, prises telles quelles dans tfb_magasin.php ; tfbmPost en doublure.
$src = (string) file_get_contents(__DIR__ . '/../src/tfb_magasin.php');
foreach (['wr_tfb_pin', 'tfbmPinSimple', 'tfbmJetons', 'tfbmExpiration', 'tfbmCodeErreur', 'tfbmMotif', 'wr_tfb_connexion', 'wr_tfb_confirmer', 'tfbmAutreMagasin'] as $fn) {
    if (!preg_match('/^function ' . $fn . '\(.*?^\}$/ms', $src, $m)) { verifie("fonction $fn trouvée", false); continue; }
    eval($m[0]);
}
function tfbmPost(string $chemin, array $corps): array { $GLOBALS['pinEnvois'][] = [$chemin, $corps]; return $GLOBALS['pinRep']; }
verifie('PIN trop simple : 1111, 1234, 4321, 7890 ; 2580 non', tfbmPinSimple('1111') && tfbmPinSimple('1234') && tfbmPinSimple('4321') && !tfbmPinSimple('7890') && !tfbmPinSimple('2580') && !tfbmPinSimple('1235'));
$pin = static function (array $b) { $GLOBALS['corps'] = $b; $GLOBALS['pinEnvois'] = []; http_response_code(200); return wr_tfb_pin(); };
$x = $pin(['actuel' => '4321', 'nouveau' => '2580', 'confirmation' => '2580']);
verifie('sans renouvellement : 401 expiré, rien envoyé', ($x['expire'] ?? false) && http_response_code() === 401 && $GLOBALS['pinEnvois'] === []);
foreach ([['123', '2580', '2580'], ['4321', '25800', '25800'], ['4321', '25a0', '25a0'], ['4321', '2580', '2581'], ['2580', '2580', '2580'], ['4321', '1234', '1234'], ['4321', 2580, 2580]] as [$a, $n, $c]) {
    $x = $pin(['renouvellement' => 'r0', 'actuel' => $a, 'nouveau' => $n, 'confirmation' => $c]);
    verifie('PIN refusé au cockpit (' . json_encode([$a, $n, $c]) . ') : 422, rien envoyé', isset($x['error']) && http_response_code() === 422 && $GLOBALS['pinEnvois'] === []);
}
$acc = 'e.' . rtrim(strtr(base64_encode(json_encode(['exp' => time() + 600, 'shop' => 3])), '+/', '-_'), '=') . '.s';
$GLOBALS['pinRep'] = [200, ['token' => $acc, 'refresh_token' => 'r1']];
$x = $pin(['renouvellement' => 'r0', 'actuel' => '4321', 'nouveau' => '2580', 'confirmation' => '2580']);
verifie('PIN changé : le corps de TF Buddy, de nouveaux jetons', ($x['ok'] ?? false) && $x['jetons']['renouvellement'] === 'r1' && $GLOBALS['pinEnvois'][0] === ['/panel/auth/change-pin', ['refresh_token' => 'r0', 'current_pin' => '4321', 'new_pin' => '2580', 'pin_confirm' => '2580']]);
verifie('PIN changé : aucun PIN dans la réponse', !preg_match('/4321|2580/', json_encode($x)));
$GLOBALS['pinRep'] = [422, ['error' => 'PANEL_PIN_CURRENT_INVALID']];
$x = $pin(['renouvellement' => 'r0', 'actuel' => '1357', 'nouveau' => '2580', 'confirmation' => '2580']);
verifie('PIN actuel faux : dit en clair, sans PIN', $x['error'] === 'Le PIN actuel est incorrect.' && http_response_code() === 422 && !preg_match('/1357|2580/', json_encode($x)));
$GLOBALS['pinRep'] = [401, ['error' => 'PANEL_SESSION_EXPIRED']];
$x = $pin(['renouvellement' => 'r0', 'actuel' => '1357', 'nouveau' => '2580', 'confirmation' => '2580']);
verifie('session expirée : 401 expiré', ($x['expire'] ?? false) && http_response_code() === 401);
$GLOBALS['pinRep'] = [0, null];
// Sans réponse, le PIN a pu changer (05/12/2026, audit complet, part 9, B4) : 504 « issue incertaine », la session reste.
$x = $pin(['renouvellement' => 'r0', 'actuel' => '1357', 'nouveau' => '2580', 'confirmation' => '2580']);
verifie('TF Buddy sans réponse : 504 incertain, « le PIN a peut-être changé », un seul envoi', ($x['incertain'] ?? false) && http_response_code() === 504 && !$x['expire']
    && $x['error'] === 'TF Buddy n’a pas répondu : le PIN a peut-être changé. Essayez le nouveau à la prochaine connexion.' && count($GLOBALS['pinEnvois']) === 1, json_encode($x, JSON_UNESCAPED_UNICODE));
verifie('le PIN n’est jamais journalisé', !preg_match('/1357|2580|4321/', json_encode($GLOBALS['journal'] ?? [])));

echo "\nL'écran des réglages (05/12/2026, audit complet, part 9, D2, D3, D11, A3, A4 ; lecture du code)\n";
$rjs = (string) file_get_contents(__DIR__ . '/../public/dashboard/reglages.js');
$rcss = (string) file_get_contents(__DIR__ . '/../public/dashboard/reglages.css');
$tjs = (string) file_get_contents(__DIR__ . '/../public/dashboard/tfb-magasin.js');
$djs = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');
verifie('D2 : une action principale par écran (menus et langue en bouton secondaire)', str_contains($rjs, 'class="btn${occupe(\'menus\')}"') && str_contains($rjs, 'class="btn${occupe(\'langue\')}"')
    && str_contains($rjs, 'btn btn--primary${occupe(\'composes\')}') && str_contains($rjs, '>Changer le PIN</button>'));
verifie('D3 : graisses 400 et 700, plus de bleu en dur', !preg_match('/font-weight:\s*[56]00/', $rcss) && !str_contains(strtolower($rcss), '#1f5f8b'));
verifie('D11 : plus de window.prompt pour le lien ; la fenêtre du design system', !preg_match('/=\s*lienOk\(window\.prompt/', $rjs) && str_contains($rjs, 'window.DashTfb.demander({ titre: \'Ajouter un lien\'')
    && str_contains($tjs, "confirmer: o => fenetre(o || {}, false)") && str_contains($tjs, "el.className = 'confirm dash-fen'"));
verifie('A3 : l’ordre des tailles averti pendant la saisie, sans redessiner', str_contains($rjs, "L coûte plus que XL") && str_contains($rjs, "const o = avertir(st.f.prix), x = st.el.querySelector('[data-ordre]'); if (x) { x.textContent = o; x.hidden = !o; }"));

echo "\nUn produit composé au-delà de 100 € : avertir, sans refuser (05/12/2026, décision 25 de l'audit complet, variante A)\n";
// La règle est prise telle quelle dans reglages.js (la constante et la fonction) et jouée par node.
$okR = preg_match('/^  const COMPOSE_PLAFOND = (\d+);$/m', $rjs, $pl) === 1 && preg_match('/^  function avertir\(P\) \{\n.*?\n  \}\n/ms', $rjs, $fa) === 1;
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
verifie('reglages.js : le plafond (100), la règle avertir(P) et node trouvés', $okR && (int) ($pl[1] ?? 0) === 100 && $node !== '');
verifie('plus d’ordreTailles : une seule règle, à l’ouverture (pageVente) et pendant la frappe', !str_contains($rjs, 'ordreTailles') && str_contains($rjs, 'ro = !C.peut, ordre = avertir(P);')
    && str_contains($rjs, '<p class="cai-att rgl-p" data-ordre aria-live="polite"${ordre ? \'\' : \' hidden\'}>${esc(ordre)}</p>') && substr_count($rjs, 'avertir(') === 3);
if ($okR && $node !== '') {
    $f = tempnam(sys_get_temp_dir(), 'rgljs') . '.cjs';
    file_put_contents($f, $pl[0] . "\n" . $fa[0] . <<<'JS'
const CAS = {
  cent: { L: '100', XL: '100,00', XXL: 100 },
  centUn: { L: '9,90', XL: '12,90', XXL: '100,01' },
  xxl: { L: '9,90', XL: '12,90', XXL: '129,90' },
  point: { L: 9.9, XL: 12.9, XXL: 129.9 },
  deux: { L: '9,90', XL: '120', XXL: '150' },
  trois: { L: '100,01', XL: '120', XXL: '150' },
  ordre: { L: '19,90', XL: '12,90', XXL: '14,90' },
  ordreEtPlafond: { L: '19,90', XL: '12,90', XXL: '129,90' },
  deuxOrdres: { L: '30', XL: '20', XXL: '10' },
  toutALEnvers: { L: '150', XL: '120', XXL: '110' },
  videEtLettres: { L: '', XL: 'abc', XXL: '12,90' },
  million: { L: '', XL: 'abc', XXL: '1000000' },
  rien: null,
  normal: { L: '9,90', XL: '12,90', XXL: '14,90' },
};
const out = {}; for (const k in CAS) { out[k] = avertir(CAS[k]); }
console.log(JSON.stringify(out));
JS);
    $o = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($f) . ' 2>&1'), true) ?: [];
    @unlink($f);
    $fin1 = ' : vérifiez le prix avant d’enregistrer.'; $finN = ' : vérifiez les prix avant d’enregistrer.';
    verifie('100 €, 100,00 € : rien', ($o['cent'] ?? null) === '', json_encode($o, JSON_UNESCAPED_UNICODE));
    verifie('100,01 € : « XXL dépasse 100 € »', ($o['centUn'] ?? null) === 'XXL dépasse 100 €' . $fin1);
    verifie('XXL dépasse 100 € (129,90 saisi, 129.9 lu de TF Buddy à l’ouverture)', ($o['xxl'] ?? null) === 'XXL dépasse 100 €' . $fin1 && ($o['point'] ?? null) === 'XXL dépasse 100 €' . $fin1);
    verifie('deux tailles : « XL et XXL dépassent 100 € »', ($o['deux'] ?? null) === 'XL et XXL dépassent 100 €' . $finN);
    verifie('trois tailles : « L, XL et XXL dépassent 100 € »', ($o['trois'] ?? null) === 'L, XL et XXL dépassent 100 €' . $finN);
    verifie('l’ordre des tailles seul : la phrase d’avant, mot pour mot', ($o['ordre'] ?? null) === 'L coûte plus que XL' . $finN && ($o['deuxOrdres'] ?? null) === 'L coûte plus que XL, XL coûte plus que XXL' . $finN);
    verifie('l’ordre et le plafond : une seule phrase', ($o['ordreEtPlafond'] ?? null) === 'L coûte plus que XL, XXL dépasse 100 €' . $finN
        && ($o['toutALEnvers'] ?? null) === 'L coûte plus que XL, XL coûte plus que XXL, L, XL et XXL dépassent 100 €' . $finN);
    verifie('un champ vide ou « abc » ne déclenche rien ; 1 000 000 € avertit', ($o['videEtLettres'] ?? null) === '' && ($o['million'] ?? null) === 'XXL dépasse 100 €' . $fin1);
    verifie('rien à dire : chaîne vide (le paragraphe reste caché)', ($o['rien'] ?? null) === '' && ($o['normal'] ?? null) === '');
}
$rphp = (string) file_get_contents(__DIR__ . '/../src/reglages_tfb.php');
verifie('rien au serveur : aucun plafond dans rglPrix', preg_match('/function rglPrix\(\$v\): \?string\n\{\n(.*?)\n\}/s', $rphp, $rp) === 1 && !preg_match('/\b100\b|plafond/i', $rp[1])
    && rglPrix('129,90') === '129.90' && rglPrix('100.01') === '100.01' && rglPrix('1000000') === '1000000.00');
verifie('A4 : au téléphone, « Les réglages se font à l’ordinateur. »', str_contains($djs, "if (S.vue === 'reglages') { \$.innerHTML = mbEntete({ boutons: 'aucun', sous: 'Réglages TF Buddy' })") && str_contains($djs, 'Les réglages se font à l’ordinateur.'));

echo "\nLa fenêtre de connexion (05/12/2026, audit complet, part 9, D12, A1, A2)\n";
$cx = static function (string $fn, array $b) { $GLOBALS['corps'] = $b; $GLOBALS['pinEnvois'] = []; http_response_code(200); return $fn(); };
verifie('D12 : les motifs de TF Buddy commencent par une majuscule et finissent par un point', tfbmMotif(401, ['error' => 'PANEL_INVALID_CREDENTIALS']) === 'Téléphone ou PIN incorrect, ou accès inactif (TF Buddy : PANEL_INVALID_CREDENTIALS).'
    && tfbmMotif(0, null) === 'TF Buddy injoignable.' && tfbmMotif(500, ['error' => 'X']) === 'TF Buddy refuse (HTTP 500 : X).');
$x = $cx('wr_tfb_connexion', ['shop' => '3', 'phone' => '', 'pin' => '']);
verifie('D12 : champs vides, une phrase', $x['error'] === 'Le téléphone et le PIN sont attendus.' && http_response_code() === 422 && $GLOBALS['pinEnvois'] === []);
$GLOBALS['pinRep'] = [202, ['challenge' => 'ch1']];
$x = $cx('wr_tfb_connexion', ['shop' => '3', 'phone' => '0470 12 34 56', 'pin' => '4321']);
verifie('A2 : un numéro belge sans indicatif part en +32', ($x['etape'] ?? '') === 'sms' && $GLOBALS['pinEnvois'][0][1]['phone'] === '+32470123456', json_encode($GLOBALS['pinEnvois']));
$x = $cx('wr_tfb_connexion', ['shop' => '3', 'phone' => '0048 725 000 000', 'pin' => '4321']);
verifie('A2 : 00… devient +…', $GLOBALS['pinEnvois'][0][1]['phone'] === '+48725000000');
$x = $cx('wr_tfb_connexion', ['shop' => '3', 'phone' => '+0470123456', 'pin' => '4321']);
verifie('A2 : un numéro illisible : 422 avec la phrase du format, rien envoyé', http_response_code() === 422 && str_starts_with($x['error'], 'Numéro de téléphone invalide : au format international') && $GLOBALS['pinEnvois'] === []);
$GLOBALS['pinRep'] = [400, ['error' => 'PANEL_AUTH_INPUT']];
$x = $cx('wr_tfb_connexion', ['shop' => '3', 'phone' => '+32470123456', 'pin' => '4321']);
verifie('A2 : PANEL_AUTH_INPUT de TF Buddy rendu en 422', http_response_code() === 422 && str_starts_with($x['error'], 'Numéro de téléphone invalide'));
$acc3 = 'e.' . rtrim(strtr(base64_encode(json_encode(['exp' => time() + 600, 'id_shop' => 3])), '+/', '-_'), '=') . '.s';
$GLOBALS['pinRep'] = [200, ['token' => $acc3, 'refresh_token' => 'r9']];
$GLOBALS['shopJeton'] = 3;
$x = $cx('wr_tfb_confirmer', ['shop' => '3', 'challenge' => 'ch1', 'code' => '000000']);
verifie('A1 : le compte de ce magasin : la session est rendue', ($x['ok'] ?? false) && $x['jetons']['renouvellement'] === 'r9' && count($GLOBALS['pinEnvois']) === 1);
$GLOBALS['shopJeton'] = 4;
$x = $cx('wr_tfb_confirmer', ['shop' => '3', 'challenge' => 'ch1', 'code' => '000000']);
verifie('A1 : le compte d’un autre magasin : 409, aucune session rendue, fermée chez TF Buddy', http_response_code() === 409 && ($x['autreMagasin'] ?? false) && !isset($x['jetons'])
    && str_contains($x['error'], 'autre magasin') && ($GLOBALS['pinEnvois'][1] ?? null) === ['/panel/auth/logout', ['refresh_token' => 'r9']], json_encode([$x, $GLOBALS['pinEnvois']], JSON_UNESCAPED_UNICODE));
$GLOBALS['shopJeton'] = null;
$x = $cx('wr_tfb_confirmer', ['shop' => '3', 'challenge' => 'ch1', 'code' => '000000']);
verifie('A1 : un jeton qui ne dit pas son magasin : 409 aussi', http_response_code() === 409 && !isset($x['jetons']) && str_contains($x['error'], 'ne dit pas son magasin'));
$GLOBALS['shopJeton'] = 4;
$x = $cx('wr_tfb_connexion', ['shop' => '3', 'phone' => '+32470123456', 'pin' => '4321']);
verifie('A1 : connexion directe (sans SMS) d’un autre magasin : 409 aussi', http_response_code() === 409 && !isset($x['jetons']));
$GLOBALS['shopJeton'] = 3;
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/tfb-magasin.js');
verifie('A1 : la fenêtre revient au téléphone sur un 409, sans garder la session', str_contains($js, "if (e.code === 409) { chEcrire(shop, null); st.etape = 'tel';"));

echo "\n" . ($ko === 0 ? "Tout passe ($ok)." : "$ko échec(s), $ok réussite(s).") . "\n";
exit($ko === 0 ? 0 : 1);
