<?php
declare(strict_types=1);
/* Banc d'essai de Vendre › Clients (25/11/2026) : le vrai module serveur (pclRoute) et le vrai écran (clients.js), devant
 * un TF Buddy simulé — magasin 3, Gosselies, données fictives (les entreprises et les bureaux des maquettes). Sans base.
 *   BANC_ACCES=panel : les routes /panel/shops/{s}/… répondent (ce que l'accès de service R1 ouvrira) ;
 *   sinon elles refusent les comptes du cockpit (404 ORDER_NOT_FOUND, mesuré le 24/11/2026) et l'écran se rabat.
 *   Le compte TF Buddy du magasin se connecte au banc avec le PIN 4321 et le code SMS 000000 (panel simulé, /tfb-sim/).
 *   La livraison (03/12/2026, Livraison › Tournées, Sites, Bureaux, Clients des bureaux ; livRoute) : livraison_sim.php,
 *   un TF Buddy qui garde ses écritures ; GET /banc/livraison-raz le remet à zéro.
 *   Les matières premières (03/12/2026, Achats › Matières, Commandes fournisseurs, Stock et inventaires, Réclamations ›
 *   Hors produit ; achRoute) : achats_sim.php, même principe ; GET /banc/achats-raz le remet à zéro.
 *   La frappe dans Achats (05/12/2026, décision 21 de l'audit complet) : `node panel/bin/frappe_banc.cjs http://127.0.0.1:<port>`,
 *   à lancer à la main quand achats.js change (ce banc démarré avec BANC_ACCES=panel) ; il n'est pas dans les tests du déploiement.
 *   Les factures (03/12/2026, Les chiffres › Factures ; facRoute) : factures_sim.php, même principe ; GET /banc/factures-raz.
 *   Les produits (03/12/2026, Vendre › Produits ; pdtRoute) : produits_sim.php, même principe ; GET /banc/produits-raz.
 *   La fiche technique de la modale produit (12/12/2026, pdtRoute) : produits_sim.php, `/products/{id}/technical-sheet/raw` et
 *   `/subrecipes/{901|902}/technical-sheet/raw`, FICTIVES.
 *   Le prix de vente, un seul écrivain (03/12/2026, doublon 4) : Tarifs et « Adapter mon prix de vente » (POST /analyse/produits/prix).
 *   La production (03/12/2026, Production › Modèle de la semaine, Retours ; ptfRoute) : production_sim.php ; GET /banc/production-raz.
 *   La préparation (03/12/2026, Commandes › Préparation, Nouvelle commande ; prpRoute) : preparation_sim.php ; GET /banc/preparation-raz.
 *   La Liste de Commandes (03/12/2026, pcoRoute ; les mêmes commandes par `/shops/3/client-orders`) : preparation_sim.php.
 *   Les rapports (03/12/2026, Les chiffres › Rapports et objectifs ; rptRoute) : rapports_sim.php (lecture seule).
 *   L'équipe (03/12/2026, Mon équipe › Nouvelle personne, désactiver, réactiver ; Tâches › en retard ; eqpRoute, pstRoute) :
 *   personnel_sim.php, personnes FICTIVES ; GET /banc/personnel-raz le remet à zéro. Les notes par service, le téléphone et
 *   le PIN (04/12/2026, audit E) : personnel_sim.php aussi.
 *   Les concurrents (04/12/2026, Vendre › Concurrence › Gérer les concurrents ; cnqRoute) : concurrents_sim.php, commerces
 *   FICTIFS ; GET /banc/concurrents-raz les remet à zéro.
 *   La boutique en ligne (03/12/2026, Marketing › Boutique en ligne : réglages, Stripe, demandes de livraison ; btqRoute) :
 *   boutique_sim.php, sociétés et adresses FICTIVES ; GET /banc/boutique-raz la remet à zéro.
 *   « En vente ici » de son onglet Produits (05/12/2026, boutique_produits.php) : l'état des quatre magasins, FICTIF ;
 *   GET /banc/vente-raz remet tout en vente, GET /banc/vente-etat le rend.
 *   Les campagnes et les supports marketing (03/12/2026, Mon marketing · Campagnes locales, Mon catalogue · Supports
 *   marketing ; cpgRoute) : campagnes_sim.php, sociétés FICTIVES ; GET /banc/campagnes-raz les remet à zéro.
 *   L'Assistance (03/12/2026, Se former et aide › Assistance ; astRoute) : assistance_sim.php, personnes FICTIVES ;
 *   GET /banc/assistance-raz la remet à zéro.
 *   Les redevances (03/12/2026, Trésorerie › Redevances ; redRoute) : redevances_sim.php, sociétés FICTIVES ;
 *   GET /banc/redevances-raz les remet à zéro.
 *   Les réglages de la roue (03/12/2026, appareils, étiquettes, vente, modèles, profil, abonnement ; rglRoute) :
 *   reglages_sim.php, données FICTIVES ; GET /banc/reglages-raz les remet à zéro. Le PIN se change avec le PIN 4321.
 *   La barre du haut (03/12/2026, Rechercher et Notifications ; barRoute) : barre_sim.php, données FICTIVES ;
 *   GET /banc/barre-raz la remet à zéro.
 *   La caisse (03/12/2026, Les chiffres › Caisse : Tickets, Corrections, Contrôle ; caiRoute) : caisse_sim.php, même
 *   principe ; GET /banc/caisse-raz la remet à zéro.
 *   Les frais du magasin (04/12/2026, Trésorerie › Frais : lire, ajouter, modifier, supprimer, copier du mois précédent ;
 *   /exploitation/frais*, panel/src/frais.php) : frais_sim.php, données FICTIVES ; GET /banc/frais-raz les remet à zéro.
 *   Les appels d'offres (04/12/2026, Achats › Matières › Appels d'offres ; achRoute) : appels_sim.php, la table sans base,
 *   la boîte du magasin FICTIVE, aucun e-mail ne part ; GET /banc/appels-raz les remet à zéro.
 *   La vraie boîte du magasin (09/12/2026, le Directeur financier de Troop dans Factures, src/rappels_agent.php) : avec
 *   BANC_IMAP, BANC_SMTP (sur 127.0.0.1), BANC_USER, BANC_PASS et une base de TEST, boite_banc.php remplace la boîte
 *   FICTIVE d'appels_sim.php par src/boite_mail.php (bmRoute) ; GET /api/cockpit/banc/rappels-horloge fait un passage de
 *   l'horloge pour le magasin 3, …/banc/rappels-semer joue l'histoire des rappels (rappels-paiement-financier/semer_rappels.php). Rien ne sort de la machine (le SMTP local garde les e-mails ; les SMS : banc-rappels-sms.json).
 *     PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8098 panel/docs/maquettes/clients-panel/banc/banc.php   (depuis la racine du dépôt)
 *   puis http://127.0.0.1:8098/banc/ */
define('RACINE', dirname(__DIR__, 5));
require __DIR__ . '/livraison_sim.php';
require __DIR__ . '/achats_sim.php';
require __DIR__ . '/appels_sim.php';
require __DIR__ . '/caisse_sim.php';
require __DIR__ . '/factures_sim.php';
require __DIR__ . '/produits_sim.php';
require __DIR__ . '/production_sim.php';
require __DIR__ . '/preparation_sim.php';
require __DIR__ . '/rapports_sim.php';
require __DIR__ . '/personnel_sim.php';
require __DIR__ . '/concurrents_sim.php';
require __DIR__ . '/boutique_sim.php';
require __DIR__ . '/campagnes_sim.php';
require __DIR__ . '/assistance_sim.php';
require __DIR__ . '/redevances_sim.php';
require __DIR__ . '/reglages_sim.php';
require __DIR__ . '/barre_sim.php';
require __DIR__ . '/clients_sim.php';
require __DIR__ . '/offres_sim.php';
require __DIR__ . '/frais_sim.php';
$u = parse_url($_SERVER['REQUEST_URI']);
$chemin = $u['path'];
// Le webshop simulé (26/11/2026) : l'inscription d'un client (un e-mail qui contient « deja » existe déjà), sa session
// (client_id 4567), l'e-mail « choisir son mot de passe » (noté dans /tmp/banc-reset.json, jamais un mot de passe).
if (str_starts_with($chemin, '/tfb-sim/clients/auth/')) {
    header('Content-Type: application/json');
    $b = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
    $q = substr($chemin, strlen('/tfb-sim/clients/auth/'));
    if ($q === 'register') {
        if (str_contains((string) ($b['email'] ?? ''), 'deja')) { http_response_code(409); echo '{"ok":false,"error":"CLIENT_EXISTS"}'; return true; }
        $ok = ($b['password'] ?? '') !== '' && ($b['password'] ?? '') === ($b['password_confirm'] ?? '') && (int) ($b['id_main_shop'] ?? 0) > 0 && str_starts_with((string) ($b['phone'] ?? ''), '+');
        http_response_code($ok ? 201 : 422); echo $ok ? '{"ok":true,"registered":true,"activation_required":false,"activation_email_sent":false}' : '{"ok":false,"error":"AUTH_INPUT"}'; return true;
    }
    if ($q === 'login') { $pl = rtrim(strtr(base64_encode(json_encode(['app' => 'CLIENT', 'client_id' => 4567])), '+/', '-_'), '='); echo json_encode(['access_token' => 'h.' . $pl . '.banc-client', 'refresh_token' => 'r', 'token_type' => 'Bearer', 'session_id' => 1, 'expires_in' => 1800]); return true; }
    if ($q === 'password/reset/request') { file_put_contents('/tmp/banc-reset.json', json_encode(['email' => $b['email'] ?? null, 'le' => date('c')])); http_response_code(202); echo '{"ok":true}'; return true; }
    http_response_code(404); echo '{}'; return true;
}
// Le panel simulé : la connexion d'un employé du magasin (téléphone, PIN 4321, code SMS 000000 : valeurs fictives du banc).
if (str_starts_with($chemin, '/tfb-sim/panel/auth/')) {
    header('Content-Type: application/json');
    $b = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
    $jwt = static fn () => 'eyJhbGciOiJub25lIn0.' . rtrim(strtr(base64_encode(json_encode(['exp' => time() + 300, 'shop' => 3, 'id_owner' => 57])), '+/', '-_'), '=') . '.banc-magasin';
    $r = match (basename($chemin)) {
        // 60 s entre deux SMS, comme TF Buddy (PANEL_AUTH_RESEND_WAIT) ; le PIN 9999 simule le blocage (PANEL_AUTH_LIMIT).
        'login' => ($b['pin'] ?? '') === '9999' ? [429, ['status' => 429, 'error' => 'PANEL_AUTH_LIMIT']]
            : (($b['pin'] ?? '') !== '4321' ? [401, ['status' => 401, 'error' => 'PANEL_INVALID_CREDENTIALS']]
            : ((int) @file_get_contents(sys_get_temp_dir() . '/banc-tfb-sms') > time() - 60 ? [429, ['status' => 429, 'error' => 'PANEL_AUTH_RESEND_WAIT']]
            : (file_put_contents(sys_get_temp_dir() . '/banc-tfb-sms', (string) time()) !== false ? [202, ['status' => 202, 'challenge' => 'banc-challenge']] : [503, []]))),
        'confirm' => ($b['code'] ?? '') === '000000' ? [200, ['status' => 200, 'token' => $jwt(), 'refresh_token' => 'banc-r' . time(), 'expires_at' => time() + 43200]] : [401, ['status' => 401, 'error' => 'PANEL_SMS_CODE_INVALID']],
        // Le PIN (03/12/2026, Mon profil) : le PIN actuel est 4321 ; ni gardé ni écrit par le banc.
        'change-pin' => ($b['current_pin'] ?? '') !== '4321' ? [422, ['status' => 422, 'error' => 'PANEL_PIN_CURRENT_INVALID']]
            : (($b['refresh_token'] ?? '') === '' || ($b['new_pin'] ?? '') !== ($b['pin_confirm'] ?? '') ? [422, ['status' => 422, 'error' => 'PANEL_PIN_INVALID']]
            : [200, ['status' => 200, 'token' => $jwt(), 'refresh_token' => 'banc-r' . time(), 'expires_at' => time() + 43200]]),
        'refresh' => [200, ['status' => 200, 'token' => $jwt(), 'refresh_token' => 'banc-r' . time(), 'expires_at' => time() + 43200]],
        default => [200, ['status' => 200]],
    };
    http_response_code($r[0]); echo json_encode($r[1]); return true;
}
// La livraison simulée remise à son état de départ (livraison_sim.php).
if ($chemin === '/banc/livraison-raz') { bancLivEtat(bancLivDepart()); @unlink(sys_get_temp_dir() . '/banc-livraison-ecrit.json'); header('Content-Type: text/plain'); echo 'ok'; return true; }
// Les matières premières simulées remises à leur état de départ (achats_sim.php).
// Les factures simulées remises à leur état de départ (factures_sim.php).
if ($chemin === '/banc/produits-raz') { bancPdtEtat(bancPdtDepart()); @unlink(sys_get_temp_dir() . '/banc-produits-ecrit.json'); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/preparation-raz') { bancPrpEtat(bancPrpDepart()); @unlink(sys_get_temp_dir() . '/banc-preparation-ecrit.json'); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/production-raz') { bancPrdEtat(bancPrdDepart()); @unlink(sys_get_temp_dir() . '/banc-production-ecrit.json'); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/factures-raz') { bancFacEtat(bancFacDepart()); @unlink(sys_get_temp_dir() . '/banc-factures-ecrit.json'); header('Content-Type: text/plain'); echo 'ok'; return true; }
// La caisse simulée remise à son état de départ (caisse_sim.php).
if ($chemin === '/banc/caisse-raz') { bancCaiEtat(bancCaiDepart()); @unlink(sys_get_temp_dir() . '/banc-caisse-ecrit.json'); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/personnel-raz') { bancPstEtat(bancPstDepart()); header('Content-Type: text/plain'); echo 'ok'; return true; }
// Le taux horaire refusé par le TF Buddy simulé (décision 06 du 05/12/2026 : la capture de l'échec) ; personnel-raz l'annule.
if ($chemin === '/banc/personnel-refus-taux') { bancPstEtat(['refusTaux' => true] + bancPstEtat()); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/concurrents-raz') { bancCnqEtat(bancCnqDepart((int) ($_GET['tarte'] ?? 0))); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/reglages-raz') { bancRglEtat(bancRglDepart()); @unlink(sys_get_temp_dir() . '/banc-reglages-ecrit.json'); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/frais-raz') { bancFraisEtat(bancFraisDepart()); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/barre-raz') { bancBarEtat(bancBarDepart()); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/redevances-raz') { bancRedEtat(bancRedDepart()); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/assistance-raz') { bancAstEtat(bancAstDepart()); @unlink(sys_get_temp_dir() . '/banc-hdk.json'); @unlink(sys_get_temp_dir() . '/banc-aia.json'); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/question' && $_SERVER['REQUEST_METHOD'] === 'POST') {   // une question gardée de l'Assistant IA, FICTIVE
    $q = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
    $E = bancAiaEtat(); $id = (string) (int) ($q['id'] ?? 0);
    $E[$id] = ['id' => (int) $id, 'shop_id' => (int) ($q['shop'] ?? 3), 'coach' => (string) ($q['coach'] ?? ''), 'question' => (string) ($q['question'] ?? ''),
        'reponse' => isset($q['reponse']) ? json_encode($q['reponse'], JSON_UNESCAPED_UNICODE) : null, 'erreur' => $q['erreur'] ?? null, 'transmis_ref' => null];
    bancAiaEtat($E); header('Content-Type: text/plain'); echo 'ok'; return true;
}
if ($chemin === '/banc/campagnes-raz') { bancCpgEtat(bancCpgDepart()); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/hors-zone-raz') { bancHzEtat(bancHzDepart()); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/vente-raz') { bancBqpEtat(['hors' => [], 'table' => [], 'ecrit' => []]); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/vente-etat') { header('Content-Type: application/json'); echo json_encode(bancBqpEtat(), JSON_UNESCAPED_UNICODE); return true; }
if ($chemin === '/banc/boutique-raz') { bancBtqEtat(bancBtqDepart()); header('Content-Type: text/plain'); echo 'ok'; return true; }
// Stripe à reprendre (04/12/2026, lot 4, « Copier les détails pour le support ») : le compte demande des informations, avec une référence FICTIVE.
if ($chemin === '/banc/boutique-stripe-reprise') { $E = bancBtqEtat(); $E['stripe']['status'] = 'restricted'; $E['stripe']['recovery'] = ['kind' => 'account', 'reason' => 'stripe_requirements_due', 'reference' => 'rec_banc_0042']; bancBtqEtat($E); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/offres-raz') { bancOffEtat(bancOffDepart()); @unlink(sys_get_temp_dir() . '/banc-offres-ecrit.json'); header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/clients-raz') { bancCliEtat(bancCliDepart()); @unlink(sys_get_temp_dir() . '/banc-clients-ecrit.json'); header('Content-Type: text/plain'); echo 'ok'; return true; }
// Les documents des bureaux (affiche, cartes, brochure, réimpression ; 04/12/2026) : clients_sim.php.
if (bancCliDocument($chemin)) { return true; }
if ($chemin === '/banc/appels-raz') { @unlink(bancApoFichier()); @unlink(sys_get_temp_dir() . '/banc-apo-envois.json'); header('Content-Type: text/plain'); echo 'ok'; return true; }
// Rapports › Efficacité au cas de Halle (rapports_sim.php, 05/12/2026) : ?on=1 le met, ?on=0 l'ôte.
if ($chemin === '/banc/rapports-halle') { $f = sys_get_temp_dir() . '/banc-rapports-halle'; if (($_GET['on'] ?? '1') === '1') { touch($f); } else { @unlink($f); } header('Content-Type: text/plain'); echo 'ok'; return true; }
if ($chemin === '/banc/achats-raz') { bancAchEtat(bancAchDepart()); @unlink(sys_get_temp_dir() . '/banc-achats-ecrit.json'); header('Content-Type: text/plain'); echo 'ok'; return true; }
// Les fichiers : le banc, l'écran du dashboard, le design system.
if (!str_contains($chemin, '/api/cockpit')) {
    $f = match (true) {
        $chemin === '/banc/' || $chemin === '/banc' => __DIR__ . '/index.html',
        str_starts_with($chemin, '/banc/') => __DIR__ . '/' . basename($chemin),
        str_starts_with($chemin, '/dashboard/') => RACINE . '/panel/public/dashboard/' . basename($chemin),
        $chemin === '/bureau/' || $chemin === '/bureau' => RACINE . '/panel/public/bureau/index.html',
        str_starts_with($chemin, '/bureau/') => RACINE . '/panel/public/bureau/' . basename($chemin),
        str_starts_with($chemin, '/assets/') => RACINE . '/shared/public' . $chemin,
        default => '',
    };
    if ($f === '' || !is_file($f) || str_contains($chemin, '..')) { http_response_code(404); echo 'introuvable'; return true; }
    $types = ['html' => 'text/html', 'css' => 'text/css', 'js' => 'application/javascript', 'otf' => 'font/otf', 'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf', 'png' => 'image/png', 'svg' => 'image/svg+xml'];
    header('Content-Type: ' . ($types[pathinfo($f, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($f); return true;
}

// Une vraie base si COCKPIT_DB_NAME est donnée (les bureaux en développement gardent leurs demandes), sinon une doublure.
if (getenv('COCKPIT_DB_NAME')) { require RACINE . '/shared/src/Db.php'; }
else { eval('final class Db { public static function exec(string $s, array $a = []): int { if (str_contains($s, "panel_aia_question")) { return bancAiaEcrit($s, $a); } if (str_contains($s, "panel_vente_coupee")) { return (int) bancBqpSql($s, $a); } if (str_contains($s, "panel_appel_offre")) { return bancApoEcrit($s, $a); } bancHdkEcrit($s, $a); return bancHzEcrit($s, $a); } public static function row(string $s, array $a = []): ?array { if (str_contains($s, "FROM panel_aia_question")) { return bancAiaLigne($a); } return str_contains($s, "panel_appel_offre") ? bancApoLigne($s, $a) : bancHzLigne($s, $a); } public static function rows(string $s, array $a = []): array { if (str_contains($s, "panel_aia_question")) { return [["Field" => "transmis_ref"]]; } if (str_contains($s, "panel_vente_coupee")) { return (array) bancBqpSql($s, $a); } return str_contains($s, "panel_appel_offre") ? bancApoLignes($s, $a) : (str_contains($s, "FROM panel_bureau_dev") ? bancHzCopies($s) : bancHdkLit($s)); } public static function pdo() { return new class { public function lastInsertId() { return "1"; } }; } }'); }
/* Les copies du cockpit des demandes hors zone (bureaux_dev.php ; 03/12/2026, doublon 2 : Livraison › Bureaux les réunit à
 * l'original de TF Buddy, boutique_sim.php) sans base, FICTIVES : 501 et 502 vont aux originaux 31 et 30, 504 à l'original
 * 24 (reprise en bureau n° 41), 503 n'est pas arrivée dans TF Buddy. Gardées dans banc-hz.json ; GET /banc/hors-zone-raz. */
function bancHzFichier(): string { return sys_get_temp_dir() . '/banc-hz.json'; }
function bancHzDepart(): array
{
    $c = static fn (int $id, string $le, array $d, string $statut = 'hors_zone', ?int $office = null, ?string $err = null) => ['id' => $id, 'shop_id' => '3', 'source' => 'hors_zone', 'statut' => $statut,
        'donnees' => json_encode($d + ['request_key' => 'banc' . $id . 'cle0000', 'langue' => 'fr'], JSON_UNESCAPED_UNICODE), 'erreurs' => $err, 'client_id' => null, 'societe_id' => null,
        'bon_code' => null, 'bon_texte' => null, 'office_id' => $office, 'cree_le' => $le . ':00', 'traite_le' => $le . ':00', 'ip_hash' => ''];
    return [
        $c(503, '2026-12-03 08:20', ['cp' => '6060', 'ville' => 'Gilly', 'societe' => 'Imprimerie Exemple', 'personnes' => 14, 'email' => 'contact@imprimerie-exemple.be', 'origine' => 'landing', 'distance' => 6.1, '_tfbuddy' => 'refus'], 'hors_zone', null, 'TF Buddy ne répond pas'),
        $c(501, '2026-12-02 10:14', ['cp' => '6040', 'ville' => 'Jumet', 'societe' => 'Atelier Mécanique Exemple', 'personnes' => 45, 'email' => 'accueil@exemple.be', 'origine' => 'landing', 'distance' => 3.8, '_tfbuddy' => 'ok']),
        $c(502, '2026-12-01 16:02', ['cp' => '6220', 'ville' => 'Fleurus', 'societe' => 'Cabinet Exemple & Associés', 'personnes' => 12, 'email' => 'secretariat@exemple.be', 'origine' => 'webshop', 'distance' => 9.4, '_tfbuddy' => 'ok']),
        $c(504, '2026-11-19 11:05', ['cp' => '6001', 'ville' => 'Marcinelle', 'societe' => 'École Exemple', 'personnes' => 30, 'email' => 'direction@exemple.be', 'origine' => 'webshop', 'distance' => 7.2, '_tfbuddy' => 'ok'], 'reprise', 41),
    ];
}
function bancHzEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancHzFichier(), json_encode($E)); return $E; }
    $x = is_file(bancHzFichier()) ? json_decode((string) file_get_contents(bancHzFichier()), true) : null;
    return is_array($x) ? $x : bancHzDepart();
}
function bancHzCopies(string $s): array { return array_values(array_filter(bancHzEtat(), static fn ($r) => !str_contains($s, 'source = "hors_zone"') || $r['source'] === 'hors_zone')); }
function bancHzLigne(string $s, array $a): ?array
{
    if (!str_contains($s, 'FROM panel_bureau_dev WHERE id = ?')) { return null; }
    foreach (bancHzEtat() as $r) { if ((int) $r['id'] === (int) $a[0]) { return $r; } }
    return null;
}
function bancHzEcrit(string $s, array $a): int
{
    if (!str_contains($s, 'panel_bureau_dev') || str_starts_with($s, 'CREATE')) { return 1; }
    $E = bancHzEtat();
    if (str_starts_with($s, 'DELETE FROM panel_bureau_dev WHERE id = ?')) { $E = array_values(array_filter($E, static fn ($r) => (int) $r['id'] !== (int) $a[0])); }
    elseif (str_starts_with($s, 'UPDATE panel_bureau_dev SET statut = "reprise"')) { foreach ($E as &$r) { if ((int) $r['id'] === (int) $a[1]) { $r['statut'] = 'reprise'; $r['office_id'] = (int) $a[0]; } } unset($r); }
    elseif (str_starts_with($s, 'UPDATE panel_bureau_dev SET donnees = ?, erreurs = ?')) { foreach ($E as &$r) { if ((int) $r['id'] === (int) $a[2]) { $r['donnees'] = $a[0]; $r['erreurs'] = $a[1]; } } unset($r); }
    bancHzEtat($E);
    return 1;
}
/* Le suivi du consultant du helpdesk (03/12/2026, une seule voie vers le bureau) sans base : les demandes envoyées
 * (urgente) gardées dans banc-hdk.json ; une date de réponse prévue (demande 41) et une visite qui reprend la demande 38,
 * FICTIVES. GET /banc/assistance-raz les remet à zéro. */
function bancHdkFichier(): string { return sys_get_temp_dir() . '/banc-hdk.json'; }
function bancHdkEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancHdkFichier(), json_encode($E)); return $E; }
    $x = is_file(bancHdkFichier()) ? json_decode((string) file_get_contents(bancHdkFichier()), true) : null;
    return is_array($x) ? $x : ['urgentes' => [], 'passages' => []];
}
function bancHdkEcrit(string $s, array $a): void
{
    if (str_starts_with($s, 'INSERT INTO con_hdk_demande (case_id, shop_id, passage')) { $E = bancHdkEtat(); $E['passages'][(string) $a[0]] = (int) $a[2]; bancHdkEtat($E); }
    if (str_starts_with($s, 'UPDATE con_hdk_demande SET urgent = 1')) { $E = bancHdkEtat(); $E['urgentes'][] = (int) $a[0]; bancHdkEtat($E); }
}
function bancHdkLit(string $s): array
{
    if (str_contains($s, 'FROM con_hdk_demande WHERE urgent = 1')) { return array_map(static fn ($i) => ['case_id' => $i], bancHdkEtat()['urgentes']); }
    if (str_contains($s, 'FROM con_hdk_demande WHERE echeance IS NOT NULL')) { return [['case_id' => 41, 'delai_jours' => 10, 'echeance' => '2026-12-12', 'echeance_par' => 'Claire Fontaine', 'echeance_le' => '2026-12-02 11:00:00']]; }
    if (str_contains($s, 'FROM con_hdk_mission')) { return [['id' => 1, 'case_id' => 38, 'case_ref' => 'CASE-20261126-1C2B7', 'titre' => 'Cuisson du dimanche', 'shop_id' => '3', 'visite_id' => 501, 'quand' => 'visite', 'points' => '[]', 'cloture_le' => null, 'reponse' => null, 'cree_le' => '2026-11-27 09:00:00']]; }
    if (str_contains($s, 'FROM con_visite')) { return [['id' => 501, 'shop_id' => '3', 'prevu_le' => '2026-12-10', 'statut' => 'prevue', 'consultant_nom' => 'Claire Fontaine', 'motif' => '']]; }
    return [];
}
function accesNomMagasin(string $s): string { return 'Gosselies'; }
function accesMagasins(): array { return ['2' => 'Corbais', '3' => 'Gosselies', '4' => 'Halle', '5' => 'Sombreffe']; }
function accesMode(): string { return 'ouvert'; }
/* Les bons (module Promotions, marketing/src/promos_*.php) : une promotion du magasin avec un bon à codes personnels. */
function pmMiennes(int $shop): array { return [[['panelId' => 321, 'nom' => '−20 % sur le premier lunch', 'description' => 'une fois, sur le webshop ou en caisse', 'statut' => 'en_caisse', 'bon' => ['campagne' => 900]]], null]; }
function pmMienne(int $shop, int $id): ?array { return $id === 321 ? pmMiennes($shop)[0][0] : null; }
function pbLire(int $camp, array $c = []): ?array { return ['campagne' => $camp, 'cible' => 'clients', 'code' => null]; }
function pbGenerer(int $n = 8, string $p = ''): string { $c = ''; for ($i = 0; $i < $n; $i++) { $c .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)]; } return $p . $c; }
// Le compte admin : l'API des offres de TF Buddy (offres_sim.php, 04/12/2026), sinon rien.
// Une route que le banc ne connaît pas répond 404 (05/12/2026, audit complet, part 6, A7) : elle répondait 200 {id: 5}, et une
// écriture « réussissait » au banc sans preuve. Le banc connaît l'API des offres (offres_sim.php) et les codes de bon.
final class ErpApi { public static function disponible(): bool { return true; } public static function ecrire(string $m, string $p, ?array $b = null): array { $x = bancOffErp($m, $p, $b) ?? ($m === 'POST' && preg_match('#^/admin/voucher-campaigns/(\d+)/codes$#', $p, $mm) ? [201, ['id' => (int) $mm[1]]] : [404, ['description' => 'banc : route inconnue (' . $m . ' ' . $p . ')']]); return ['code' => $x[0], 'corps' => $x[1], 'erreur' => $x[0] >= 300 ? 'HTTP ' . $x[0] : null]; } public static function sondeGet(string $p): array { $x = bancOffErp('GET', $p, null); return $x !== null ? ['code' => $x[0], 'corps' => $x[1], 'erreur' => $x[0] >= 300 ? 'HTTP ' . $x[0] : null] : ['code' => 404, 'corps' => null, 'erreur' => 'banc']; } public static function brut(string $p): array { return ['code' => 200, 'corps' => bancCliPdf('Offre ' . $p), 'erreur' => null]; } public static ?string $lastError = null; public static function getParallele(array $c, int $n = 4): array { return array_map(static fn () => null, $c); } }
// Avec la vraie boîte (BANC_IMAP, boite_banc.php), les réglages sont ceux de la base de TEST (le secret des sessions de la boîte).
function setting(string $k, mixed $d = null): mixed { if (getenv('BANC_IMAP') && getenv('COCKPIT_DB_NAME')) { $r = Db::row('SELECT value FROM ceo_app_setting WHERE `key` = ?', [$k]); return $r ? json_decode((string) $r['value'], true) : $d; } return $d; }
// L'équipe du magasin, comme offres_sim.php la donne (05/12/2026, audit complet, part 6, B7 : sans elle, la conversion attend).
if (!function_exists('invOperateurs')) { function invOperateurs(int $sid): array { return $sid === 3 ? ['57' => 'Sandra M.', '58' => 'Julie D.'] : []; } }
function body(): array { static $b = null; if ($b === null) { $b = json_decode(file_get_contents('php://input') ?: '[]', true) ?: []; } return $b; }
function journalAdd(string $a, string $k, ?string $p, string $m): void { error_log('journal : ' . $m); }
/* Les questions gardées de l'Assistant IA (panel_aia_question) sans base, pour « une question sans réponse part au bureau »
 * (src/assistant_bureau.php, 05/12/2026) : banc-aia.json. POST /banc/question {id, shop, coach, question, reponse, erreur}
 * en pose une, FICTIVE ; GET /banc/assistance-raz les efface. */
function bancAiaFichier(): string { return sys_get_temp_dir() . '/banc-aia.json'; }
function bancAiaEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancAiaFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $x = is_file(bancAiaFichier()) ? json_decode((string) file_get_contents(bancAiaFichier()), true) : null;
    return is_array($x) ? $x : [];
}
function bancAiaLigne(array $a): ?array { $l = bancAiaEtat()[(string) ($a[0] ?? '')] ?? null; return is_array($l) && (int) $l['shop_id'] === (int) ($a[1] ?? 0) ? $l : null; }
function bancAiaEcrit(string $s, array $a): int
{
    $E = bancAiaEtat();
    if (str_contains($s, 'AND transmis_ref IS NULL')) { $k = (string) $a[1]; if (!isset($E[$k]) || (int) $E[$k]['shop_id'] !== (int) $a[2] || $E[$k]['transmis_ref'] !== null) { return 0; } $E[$k]['transmis_ref'] = $a[0]; bancAiaEtat($E); return 1; }
    if (str_contains($s, 'SET transmis_ref = NULL')) { $k = (string) $a[0]; if (($E[$k]['transmis_ref'] ?? null) !== $a[2]) { return 0; } $E[$k]['transmis_ref'] = null; bancAiaEtat($E); return 1; }
    if (str_contains($s, 'SET transmis_ref = ?')) { $k = (string) $a[1]; if (!isset($E[$k])) { return 0; } $E[$k]['transmis_ref'] = $a[0]; bancAiaEtat($E); return 1; }
    return 0;
}
if (!function_exists('aiaSchema')) { function aiaSchema(): void {} }

/* Le TF Buddy simulé. */
function bancDonnees(): array
{
    static $D = null;
    if ($D !== null) { return $D; }
    mt_srand(3);
    $ent = [
        ['Hainaut Assurances', 'BE0412338901', 'A', 'standard', 'delivery', 46, 5040, [2500, 1550], 'Charleroi', 'bd Tirou', '45'],
        ['Centre de formation Horizon', 'BE0789114256', 'A', 'standard', 'delivery', 61, 7980, null, 'Jumet', 'rue de la Station', '14'],
        ['Fiduciaire Delvaux & associés', 'BE0455902117', 'A', 'vip', 'both', 52, 6120, [3000, 820], 'Gosselies', 'rue Circulaire', '2'],
        ['Techni-Sol SRL', 'BE0634551090', 'B', 'standard', 'delivery', 34, 2410, null, 'Jumet', 'chaussée de Bruxelles', '210'],
        ['Atelier numérique Charleroi', 'BE0711004663', 'B', 'standard', 'delivery', 29, 2215, [1500, 1260], 'Charleroi', 'quai de Brabant', '8'],
        ['Bureau d’études Lambot', 'BE0567203448', 'B', 'standard', 'delivery', 22, 1940, null, 'Courcelles', 'rue du Temple', '33'],
        ['Brasserie du Centre', 'BE0598771205', 'B', 'restaurant', 'pickup', 18, 3360, null, 'Gosselies', 'place Albert Ier', '5'],
        ['Biolab Hainaut', 'BE0822660391', 'C', 'standard', 'delivery', 9, 420, null, 'Gosselies', 'avenue Jean Mermoz', '18'],
        ['Garage Dumont', 'BE0477318552', 'C', 'standard', 'delivery', 6, 312, [500, 520], 'Courcelles', '', ''],
        ['Hôtel du Parc', '', 'D', 'hotel', 'pickup', 2, 96, null, 'Charleroi', 'boulevard Audent', '1'],
    ];
    $D = ['b2b' => [], 'b2c' => [], 'riche' => [], 'bureaux' => []];
    foreach ($ent as $i => $e) {
        $id = 800 + $i;
        $c = ['id' => $id, 'id_main_shop' => 3, 'is_b2b' => 1, 'name' => null, 'surname' => null, 'company_name' => $e[0], 'tax_number' => $e[1], 'can_deferral' => $e[7] ? 1 : 0,
            'street' => $e[9], 'street_number' => $e[10], 'city' => $e[8], 'zip' => '60' . (40 + $i), 'phone' => $i === 9 ? '' : '+32 71 ' . (20 + $i) . ' 11 ' . (30 + $i), 'email' => $i === 8 ? '' : 'compta@' . strtolower(preg_replace('/\W+/', '', $e[0])) . '.be',
            'payment_terms' => $e[7] ? 14 : 0, 'personal_discount_percent' => $i < 3 ? 5 : 0, 'create_timestamp' => '2025-0' . (1 + $i % 9) . '-12 10:00:00', 'password_hash' => '$2y$10$secret', 'peppol_identifier' => null];
        $D['b2b'][$id] = $c;
        $D['riche'][] = ['id' => $id, 'company_name' => $e[0], 'absolute_name' => $e[0], 'tax_number' => $e[1], 'phone' => $c['phone'], 'email' => $c['email'], 'street' => $e[9], 'street_number' => $e[10], 'city' => $e[8], 'zip' => $c['zip'],
            'orders_12m' => $e[5], 'ca_12m' => $e[6], 'avg_ticket' => round($e[6] / $e[5], 2), 'last_order_at' => '2026-11-' . str_pad((string) (24 - $i), 2, '0', STR_PAD_LEFT), 'can_deferral' => (bool) $e[7],
            'profile' => ['score' => $e[2], 'client_type' => $e[3], 'service_mode' => $e[4], 'credit_enabled' => (bool) $e[7], 'credit_limit' => $e[7][0] ?? 0, 'notes' => $i === 0 ? 'Commande groupée le vendredi ; facture au nom du siège.' : null],
            'recurrence' => ['status' => $e[5] > 5 ? 'regulier' : 'inactif', 'median_days' => max(3, intdiv(300, $e[5])), 'days_since_last' => 10 + $i, 'inactif_threshold_days' => 180, 'min_orders_for_score' => 3],
            'credit' => $e[7] ? ['enabled' => true, 'limit' => $e[7][0], 'used' => $e[7][1], 'percent_used' => round(100 * $e[7][1] / $e[7][0], 1)] : ['enabled' => false]];
        $D['profil'][$id] = ['score' => $e[2], 'client_type' => $e[3], 'service_mode' => $e[4], 'credit_enabled' => $e[7] ? 1 : 0, 'credit_limit' => $e[7][0] ?? null, 'status' => 'active', 'joined_at' => '2025-03-01',
            'notes' => $i === 0 ? 'Commande groupée le vendredi ; facture au nom du siège.' : null];
    }
    $pre = ['Isabelle', 'Marc', 'Sophie', 'Laura', 'Céline', 'Anne', 'Thomas', 'Julie', 'Nicolas', 'Camille', 'Pierre', 'Sarah', 'Antoine', 'Emma', 'Lucas', 'Chloé', 'Hugo', 'Léa', 'Louis', 'Manon'];
    $nom = ['Bertrand', 'Gilles', 'Vandenberghe', 'Martin', 'Dubois', 'Peeters', 'Lambert', 'Dupont', 'Renard', 'Simon', 'Claes', 'Leroy', 'Hermans', 'Mertens', 'Jacobs', 'Wouters', 'Goossens', 'Lemaire', 'Maes', 'Willems'];
    for ($i = 0; $i < 120; $i++) {
        $id = 1000 + $i;
        // Comme à la caisse (28/11/2026) : un client sur trois en MAJUSCULES, un sur dix sans prénom (« ... »).
        $D['b2c'][$id] = ['id' => $id, 'id_main_shop' => $i % 7 === 0 ? 2 : 3, 'is_b2b' => 0, 'name' => $i % 10 === 4 ? '...' : ($i % 3 === 0 ? mb_strtoupper($pre[$i % 20]) : $pre[$i % 20]),
            'surname' => $i % 3 === 0 ? mb_strtoupper($nom[($i * 7) % 20]) : $nom[($i * 7) % 20], 'phone' => '+32 4' . (70 + $i % 29) . ' ' . str_pad((string) (10 + $i), 2, '0') . ' ' . (20 + $i % 70) . ' ' . str_pad((string) ($i % 97), 2, '0', STR_PAD_LEFT),
            'email' => $i % 3 ? strtolower($pre[$i % 20]) . '.' . strtolower($nom[($i * 7) % 20]) . '@exemple.be' : '', 'street' => 'rue de Namur', 'street_number' => (string) (1 + $i), 'zip' => '6041', 'city' => 'Gosselies',
            'personal_discount_percent' => $i % 9 === 0 ? 5 : ($i % 13 === 0 ? 10 : 0), 'can_deferral' => 0, 'create_timestamp' => date('Y-m-d H:i:s', strtotime('2026-11-24 -' . ($i * 5) . ' day')), 'password_hash' => 'x', 'api_key' => 'k',
            // Le compte en ligne (28/11/2026) : un client sur quatre s'est déjà connecté au webshop.
            'last_login_at' => $i % 4 === 1 ? date('Y-m-d H:i:s', strtotime('2026-11-27 18:00 -' . ($i * 2) . ' day')) : null];
    }
    $bur = [['Lunchroom Hainaut Assurances', 800, 'Charleroi', 3, 'active'], ['Horizon · Jumet', 801, 'Jumet', 2, 'active'], ['Fiduciaire Delvaux', 802, 'Gosselies', 1, 'active'], ['Techni-Sol · atelier', 803, 'Jumet', 0, 'active'],
        ['Atelier numérique', 804, 'Charleroi', 1, 'active'], ['Bureau Lambot', 805, 'Courcelles', 0, 'pending'], ['Biolab · labo 2', 807, 'Gosselies', 2, 'active']];
    foreach ($bur as $i => $b) {
        $D['bureaux'][] = ['id' => 40 + $i, 'id_shop' => 3, 'id_company_client' => $b[1], 'name' => $b[0], 'company_name' => $ent[$b[1] - 800][0], 'tax_number' => $ent[$b[1] - 800][1], 'status' => $b[4], 'assortment_mode' => $i % 3 ? 'full' : 'custom',
            'show_prices' => 1, 'delivery_days' => [1, 2, 3, 4, 5], 'site_count' => $b[4] === 'pending' ? 0 : 1, 'department_count' => $b[3] + 1, 'offer_count' => $b[3], 'catalog_count' => 1, 'primary_city' => $b[2], 'primary_address' => 'adresse ' . ($i + 1), 'contact_person' => 'Office manager', 'billing_mode' => $i % 2 ? 'person' : 'company'];
    }
    return $D;
}
/** Le relevé des tickets pro (consultant/src/ventes_pro.php) : des jours fictifs, les clients B2B qui reviennent. */
function vpLu(int $sid, string $j): ?array
{
    if ($j < '2025-01-01') { return null; }
    $s = crc32($j); $dow = (int) date('N', strtotime($j));
    if ($dow === 7) { return ['ca' => 0.0, 'n' => 0, 't' => []]; }
    $ca = 900 + $s % 700; $t = [];
    $poids = [800 => 4, 801 => 5, 802 => 4, 803 => 3, 804 => 3, 805 => 2, 806 => 2, 807 => 1, 808 => 1, 809 => 0];
    foreach ($poids as $id => $p) {
        if ((($s >> ($id % 13)) % 11) < $p * (str_starts_with($j, '2026') ? 1.25 : 1)) { $t[] = ['10:' . ($id % 60), 'c' . $id, round(40 + (($s >> 3) % 120) + $p * 8, 2), $p > 2 ? 1 : 0, $p > 3 ? 1 : 0]; }
    }
    return ['ca' => (float) $ca, 'n' => 70 + $s % 40, 't' => $t];
}
function bancPanel(): bool { return getenv('BANC_ACCES') === 'panel'; }
function bancRep(string $m, string $p, ?array $b): array
{
    $D = bancDonnees();
    $q = parse_url($p); $chem = $q['path']; parse_str($q['query'] ?? '', $Q);
    // Le jeton d'un employé du magasin connecté (tfb_magasin.php) ouvre les routes du panel, comme en vrai.
    // La session d'un client du webshop (bureaux_dev.php) : chercher un bureau par sa TVA, le rejoindre.
    if (PanelApi::$jetonImpose !== null && str_ends_with(PanelApi::$jetonImpose, '.banc-client')) {
        if ($m === 'POST' && $chem === '/webshop/offices/search') { return [200, ['offices' => ($b['tax_number'] ?? '') === 'BE0412338901' ? [['id' => 7, 'name' => 'Horizon · Jumet', 'tax_number' => 'BE0412338901', 'id_shop' => 3]] : []]]; }
        if ($m === 'POST' && $chem === '/webshop/offices/7/join') { file_put_contents('/tmp/banc-join.json', json_encode($b)); return [200, ['memberships' => [['office_id' => 7]]]]; }
        return [401, ['error' => 'CLIENT_ONLY']];
    }
    if ($m === 'POST' && $chem === '/vies/lookup') { return [200, ['valid' => true, 'data' => ['name' => 'Techni-Sol SRL', 'street' => 'Rue de l’Industrie', 'street_number' => '22', 'zip' => '6041', 'city' => 'Gosselies']]]; }
    $magasin = PanelApi::$jetonImpose !== null && str_ends_with(PanelApi::$jetonImpose, '.banc-magasin');
    if (PanelApi::$jetonImpose !== null && !$magasin) { return [401, ['status' => 401, 'error' => 'PANEL_SESSION_EXPIRED']]; }
    // La fiche du magasin (03/12/2026, l'émetteur des documents, doc_magasin.php) : société et banque FICTIVES ; le leurre
    // `email_password` vérifie que le cockpit ne lit que sa liste blanche.
    if ($m === 'GET' && $chem === '/shops/3') { return [200, ['data' => ['id' => 3, 'name' => 'Atelier By Max & Sandra - Gosselies', 'billing_name' => 'SRL Boulangerie Exemple',
        'street' => 'rue de l’Exemple', 'street_num' => '12', 'zip' => '6041', 'city' => 'Gosselies', 'country_code' => 'BE', 'full_tax_number' => 'BE0000000097', 'tax_number' => '0000000097',
        'tax_number_prefixe' => 'BE', 'bank_iban' => 'BE00000000000000', 'bank_swift' => 'GEBABEBB', 'phone' => '+32 71 00 00 00', 'email' => 'magasin@exemple.be', 'email_password' => 'LEURRE-NE-DOIT-PAS-SORTIR']]]; }
    // Les campagnes et les supports marketing de TF Buddy (03/12/2026) : campagnes_sim.php (supports : tout jeton).
    if (($x = bancCampagnes($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // L'Assistance de TF Buddy (03/12/2026) : assistance_sim.php (consultants et réunions : tout jeton).
    if (($x = bancAssistance($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // Les redevances de TF Buddy (03/12/2026) : redevances_sim.php (le compte du magasin seul).
    if (($x = bancRedevances($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // Les réglages de la roue (03/12/2026) : reglages_sim.php.
    if (($x = bancReglages($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // La barre du haut (03/12/2026) : barre_sim.php (recherche, notifications).
    if (($x = bancBarre($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // Les frais du magasin (04/12/2026) : frais_sim.php (tout jeton valide, comme TF Buddy).
    if (($x = bancFrais($m, $chem, $Q, $b)) !== null) { return $x; }
    // Le menu Finances › Factures de TF Buddy (Factures, 03/12/2026) : factures_sim.php, avant les clients (ses routes /shops/3/clients/…).
    if (($x = bancFactures($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // « En vente ici » de la Boutique en ligne › Produits (05/12/2026) : boutique_sim.php, avant l'équipe et les produits
    // (elle prend la liste des produits demandée avec leurs réglages du webshop, et l'écriture de la vente d'un magasin).
    if (($x = bancVente($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // L'équipe de TF Buddy (Mon équipe, Tâches en retard ; 03/12/2026) : personnel_sim.php, avant les produits (il donne
    // leur secteur aux produits disponibles, pour la carte de Mon équipe).
    if (($x = bancPersonnel($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // Le Benchmark de TF Buddy (Vendre › Concurrence › Gérer les concurrents ; 04/12/2026) : concurrents_sim.php.
    if (($x = bancConcurrents($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // La boutique en ligne de TF Buddy (03/12/2026) : boutique_sim.php, avant le refus des routes /panel/.
    if (($x = bancBoutique($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // Le menu Produits de TF Buddy (Produits, 03/12/2026) : produits_sim.php, avant le refus des routes /panel/ (son stock).
    if (($x = bancProduits($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // Le menu Production de TF Buddy (modèle de la semaine, rapprochement, retours ; 03/12/2026) : production_sim.php.
    if (($x = bancProduction($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // Le hub des commandes clients de TF Buddy (préparation, nouvelle commande ; 03/12/2026) : preparation_sim.php.
    if (($x = bancCliCommande($m, $chem)) !== null) { return $x; }   // une commande d'une entreprise (clients_sim.php, lot 4 de la reprise B)
    if (($x = bancPreparation($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // Les rapports de ventes et les objectifs de TF Buddy (03/12/2026) : rapports_sim.php.
    if (($x = bancRapports($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    if (str_starts_with($chem, '/panel/') && !bancPanel() && !$magasin) { return [404, ['status' => 'error', 'description' => 'ORDER_NOT_FOUND', 'errors' => []]]; }
    // Les clients, leurs commandes, l'analyse B2B et les bureaux, avec leurs écritures (04/12/2026, reprise B) : clients_sim.php.
    if (($x = bancClients($m, $chem, $Q, $b, $D)) !== null) { return $x; }
    if ($m === 'GET' && $chem === '/shops/3/clients') { $t = ($Q['type'] ?? '') === 'b2b' ? 'b2b' : 'b2c'; return [200, array_values($D[$t])]; }
    // Décision 19 (audit complet du 05/12/2026) : les écritures des clients (créer, profil, PATCH et DELETE /clients/{id})
    // sont gardées par clients_sim.php ; plus de réponse « fait » toute prête ici (les ids 1999 et 2999 d'avant).
    if (preg_match('#^/shops/3/clients/(\d+)$#', $chem, $mm)) {
        $c = $D['b2b'][(int) $mm[1]] ?? $D['b2c'][(int) $mm[1]] ?? null;
        if (!$c) { return [404, ['description' => 'CLIENT_NOT_FOUND']]; }
        if ($m === 'GET') { return [200, ['client' => $c, 'profile' => $D['profil'][$c['id']] ?? null]]; }
    }
    if ($chem === '/shops/3/clients/vat-lookup') { return [200, ['found' => true, 'source' => 'vies', 'client_exists' => false, 'assigned_to_shop' => false, 'data' => ['company_name' => 'Imprimerie Lefèvre SRL', 'tax_number' => $b['vat_number'] ?? '', 'street' => 'rue de Gosselies', 'street_number' => '12', 'zip' => '6040', 'city' => 'Jumet']]]; }
    if ($chem === '/panel/shops/3/b2b/clients') { return [200, $D['riche']]; }
    if (preg_match('#^/panel/shops/3/b2b/clients/(\d+)/orders$#', $chem)) { return [200, [['id' => 91, 'pick_up_datetime' => '2026-11-24 12:00:00', 'total_value' => 118.3, 'description' => '14 lunchs'], ['id' => 88, 'pick_up_datetime' => '2026-11-19 12:00:00', 'total_value' => 101.4, 'description' => '12 lunchs'], ['id' => 85, 'pick_up_datetime' => '2026-11-17 12:00:00', 'total_value' => 164.0, 'description' => 'Réunion · 20 pers.']]]; }
    if ($chem === '/panel/shops/3/b2b/dashboard') {
        $cur = [6.2, 6.8, 7.4, 7.1, 7.9, 6.4, 4.8, 5.2, 8.1, 8.6, 9.4, 0]; $prev = [5.1, 5.4, 6.0, 6.3, 6.6, 5.9, 4.1, 4.6, 6.9, 7.2, 8.0, 7.6];
        return [200, ['period' => '2026-11', 'kpi' => ['b2b_sales' => ['value' => 7012, 'mom_pct' => 9, 'yoy_pct' => 14], 'b2b_transactions' => ['value' => 212, 'mom_pct' => 6, 'yoy_pct' => 11], 'b2b_avg_ticket' => ['value' => 33.08, 'mom_pct' => 3, 'yoy_pct' => 2],
            'b2b_unique_clients' => ['value' => 58, 'mom_pct' => 4, 'yoy_pct' => 18], 'b2b_share_pct' => ['value' => 21.4, 'mom_pct' => 1.2, 'yoy_pct' => 3.1], 'b2b_invoices' => ['value' => 31, 'mom_pct' => -5, 'yoy_pct' => 7]],
            'chart' => ['months' => array_map(static fn ($i) => ['month' => $i + 1, 'curr_sales' => $cur[$i] * 1000, 'prev_sales' => $prev[$i] * 1000, 'curr_txn' => $cur[$i] * 30, 'prev_txn' => $prev[$i] * 30, 'curr_uniq' => $cur[$i] * 7, 'prev_uniq' => $prev[$i] * 7, 'curr_share' => $cur[$i] * 2.3, 'prev_share' => $prev[$i] * 2.3], range(0, 11))]]];
    }
    if ($chem === '/panel/shops/3/offices') { return $m === 'GET' ? [200, ['offices' => $D['bureaux']]] : [200, ['id' => 99]]; }
    if ($chem === '/panel/shops/3/offices/options') { return [200, ['companies' => array_map(static fn ($c) => ['id' => $c['id'], 'name' => $c['company_name'], 'tax_number' => $c['tax_number']], array_values($D['b2b'])), 'routes' => [['id' => 1, 'name' => 'Midi · Gosselies – Charleroi', 'start_time' => '11:15:00'], ['id' => 2, 'name' => 'Matin · Jumet', 'start_time' => '08:30:00']],
        'delivery_sites' => [['id' => 5, 'name' => 'Lunchroom', 'address' => 'bd Tirou 45, Charleroi', 'route_id' => 1], ['id' => 6, 'name' => 'Accueil', 'address' => 'rue du Prince 3, 6041 Gosselies', 'route_id' => null]], 'vouchers' => [['id' => 3, 'code' => 'BIENVENUE5', 'name' => '5 % la première commande']], 'department_presets' => ['Direction', 'Comptabilité', 'Ressources humaines', 'Commercial', 'Informatique']]]; }
    // Les tournées (« Créer une tournée », 03/12/2026) : le dépôt, les codes postaux, l'aperçu, l'enregistrement (fictifs).
    if ($chem === '/panel/shops/3/franchise/delivery-routes/postcodes') {
        $T = [['6040', 'Jumet'], ['6041', 'Gosselies'], ['6042', 'Lodelinsart'], ['6043', 'Ransart'], ['6044', 'Roux'], ['6000', 'Charleroi'], ['6001', 'Marcinelle'], ['6010', 'Couillet']];
        $qq = mb_strtolower((string) ($Q['query'] ?? ''));
        return [200, ['postcodes' => array_values(array_map(static fn ($x) => ['postal_code' => $x[0], 'city' => $x[1]], array_filter($T, static fn ($x) => str_starts_with($x[0], $qq) || str_starts_with(mb_strtolower($x[1]), $qq))))]];
    }
    // Gardés pour capturer-code.cjs de « Créer une tournée » : ce que l'assistant envoie ; la suite passe au TF Buddy simulé.
    if ($m === 'POST' && $chem === '/panel/shops/3/franchise/delivery-routes/preview') {
        file_put_contents(sys_get_temp_dir() . '/banc-tournee-apercu.json', json_encode($b, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
    if ($m === 'POST' && preg_match('#^/panel/shops/3/franchise/(delivery-routes/save|delivery-hub/schedule-save|delivery-hub/closure-save)$#', $chem, $mm)) {
        $f = sys_get_temp_dir() . '/banc-tournee.json'; $J = $mm[1] === 'delivery-routes/save' ? [] : (json_decode((string) @file_get_contents($f), true) ?: []);
        $J[] = [$mm[1], $b]; file_put_contents($f, json_encode($J, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
    // La livraison de TF Buddy (Livraison › Tournées, Sites, Bureaux, Clients des bureaux ; 03/12/2026) : livraison_sim.php.
    if (($x = bancLivraison($m, $chem, $Q, $b)) !== null) { return $x; }
    // Les matières premières de TF Buddy (Achats, 03/12/2026 ; les réclamations à leur forme réelle le 04/12/2026) : achats_sim.php.
    if (($x = bancAchats($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    // Le menu Ventes de TF Buddy (Caisse, 03/12/2026) : caisse_sim.php.
    if (($x = bancCaisse($m, $chem, $Q, $b, $magasin)) !== null) { return $x; }
    if ($chem === '/panel/shops/3/offices/geo/autocomplete') {
        $qq = (string) ($Q['query'] ?? '');
        return [200, ['available' => true, 'suggestions' => [['id' => 'banc-1', 'label' => 'Rue de la Station 14, 6040 Jumet, Belgique'], ['id' => 'banc-2', 'label' => 'Rue de la Station 14, 6041 Gosselies, Belgique'], ['id' => 'banc-3', 'label' => $qq . ' (autre)']]]];
    }
    if ($chem === '/panel/shops/3/offices/geo/place') {
        return [200, ['place' => ['verified' => true, 'place_id' => (string) ($Q['id'] ?? ''), 'street' => 'Rue de la Station', 'street_number' => '14', 'postal_code' => ($Q['id'] ?? '') === 'banc-2' ? '6041' : '6040',
            'city' => ($Q['id'] ?? '') === 'banc-2' ? 'Gosselies' : 'Jumet', 'country' => 'BE', 'lat' => 50.43, 'lng' => 4.43, 'formatted_address' => 'Rue de la Station 14, 6040 Jumet']]];
    }
    if ($chem === '/panel/shops/3/offices/geo/postcodes') {
        $cp = (string) ($Q['postal_code'] ?? '');
        return [200, ['localities' => $cp === '6000' ? [['city' => 'Charleroi']] : [['city' => 'Gosselies'], ['city' => 'Thiméon']]]];
    }
    if ($chem === '/panel/shops/3/offices/onboard') {
        // Ce que l'assistant envoie, gardé pour le contrôle du banc (le logo réduit à sa longueur).
        $bb = $b ?? []; if (isset($bb['office']['logo_data_url'])) { $bb['office']['logo_data_url'] = 'data-url ' . strlen((string) $bb['office']['logo_data_url']) . ' car.'; }
        file_put_contents(sys_get_temp_dir() . '/banc-onboard.json', json_encode($bb, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        return [200, ['office' => ['id' => 40], 'onboarding' => ['notifications' => ['status' => 'queued', 'membership' => 0]]]];
    }
    if ($m === 'POST' && preg_match('#^/panel/shops/3/offices/\d+/contacts$#', $chem)) { file_put_contents(sys_get_temp_dir() . '/banc-contact.json', json_encode($b, JSON_UNESCAPED_UNICODE)); return [201, ['id' => 91]]; }
    // Un bureau sans site : TF Buddy refuse sa livraison (422 OFFICE_DELIVERY_SITE_REQUIRED, vu à Corbais le 26/11/2026).
    if (preg_match('#^/panel/shops/3/offices/(\d+)/(delivery-settings|sites)$#', $chem, $mm) && $m === 'GET') {
        $o = array_values(array_filter($D['bureaux'], static fn ($x) => (int) $x['id'] === (int) $mm[1]))[0] ?? null;
        if ($o && (int) $o['site_count'] === 0) { return $mm[2] === 'sites' ? [200, []] : [422, ['status' => 'error', 'description' => 'OFFICE_DELIVERY_SITE_REQUIRED']]; }
    }
    if (preg_match('#^/panel/shops/3/offices/(\d+)/sites$#', $chem) && $m === 'POST') { return [200, ['id' => 77]]; }
    if (preg_match('#^/panel/shops/3/offices/(\d+)/delivery-settings$#', $chem)) { return [200, ['route' => ['id' => 1, 'name' => 'Midi · Gosselies – Charleroi'], 'delivery_window_start' => '12:00:00', 'delivery_window_end' => '12:30:00', 'cutoff_time' => '16:00:00', 'cutoff_days_before' => 1, 'drop_minutes' => 5]]; }
    if (preg_match('#^/panel/shops/3/offices/(\d+)/sites$#', $chem)) { return [200, [['id' => 5, 'name' => 'Lunchroom', 'address' => 'bd Tirou 45', 'postal_code' => '6000', 'city' => 'Charleroi', 'access_minutes' => 5]]]; }
    if (preg_match('#^/panel/shops/3/offices/(\d+)/members$#', $chem)) {
        $P = ['Marie Dupont', 'Jean Lambert', 'Sophie Renard', 'Thomas Peeters', 'Julie Simon', 'Nicolas Claes', 'Camille Leroy', 'Pierre Hermans', 'Sarah Mertens', 'Antoine Jacobs', 'Emma Wouters', 'Lucas Maes'];
        $Dp = ['Direction', 'Comptabilité', 'Ressources humaines', 'Sinistres'];
        return [200, array_map(static fn ($i) => ['id' => $i + 1, 'name' => explode(' ', $P[$i])[0], 'surname' => explode(' ', $P[$i])[1], 'department_name' => $Dp[$i % 4]], array_keys($P))];
    }
    if (preg_match('#^/panel/shops/3/offices/(\d+)/members/invite$#', $chem)) { return [200, ['invite' => ['status' => 'queued']]]; }
    if (preg_match('#^/panel/shops/3/offices/(\d+)/invite$#', $chem)) { return [200, ['invite' => ['expires_at' => '2026-12-31', 'uses' => 23, 'url' => 'https://webshop.exemple/rejoindre/abc123']]]; }
    if (preg_match('#^/panel/shops/3/offices/(\d+)/assortment$#', $chem)) { return [200, ['mode' => 'restricted', 'products' => array_fill(0, 38, ['id' => 1])]]; }
    if (preg_match('#^/panel/shops/3/offices/(\d+)$#', $chem)) { return [200, ['offers' => [['id' => 1, 'name' => 'Lunch du vendredi', 'discount_percent' => 10, 'valid_to' => '2026-12-31']]]]; }
    return [404, ['description' => 'NOT_FOUND']];
}
/** Décision 20 de l'audit complet (05/12/2026) : chaque appel à TF Buddy et son compte, une ligne chacun dans banc-trace.jsonl
 * (TMPDIR). La trace ne s'écrit que si le fichier existe : un script de capture le pose vide, puis l'efface. */
function bancTrace(string $m, string $p, ?array $b, int $c): void
{
    if (!is_file(sys_get_temp_dir() . '/banc-trace.jsonl')) { return; }
    $j = PanelApi::$jetonImpose;
    $compte = $j === null ? 'cockpit (consultant)' : (str_ends_with($j, '.banc-magasin') ? 'magasin' : (str_ends_with($j, '.banc-client') ? 'client du webshop' : 'autre'));
    file_put_contents(sys_get_temp_dir() . '/banc-trace.jsonl', json_encode(['compte' => $compte, 'm' => $m, 'p' => $p, 'corps' => $b, 'code' => $c], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static ?string $lastError = null;
    public static function configured(): bool { return true; }
    /** Le helpdesk du cockpit (consultant/src/helpdesk.php) : lire et écrire avec le compte du cockpit. */
    public static function get(string $p): mixed { [$c, $b] = bancRep('GET', $p, null); self::$lastError = $c >= 300 ? 'HTTP ' . $c : null; return $c >= 200 && $c < 300 ? $b : null; }
    public static function liste(mixed $r): array { return is_array($r) && is_array($r['data'] ?? null) ? $r['data'] : []; }
    public static function envoi(string $m, string $p, array $b): array { [$c, $r] = bancRep($m, $p, $b); self::$lastError = $c >= 300 ? 'HTTP ' . $c : null; return [$c >= 200 && $c < 300, $r]; }
    public static function sondeGet(string $p, int $t = 12): array { [$c, $b] = bancRep('GET', $p, null); bancTrace('GET', $p, null, $c); return ['code' => $c, 'corps' => $b, 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { [$c, $r] = bancRep($m, $p, $b); bancTrace($m, $p, $b, $c); return ['code' => $c, 'data' => $r, 'erreur' => null]; }
    public static function jetonSonde(): ?string { return null; }
    // photoBase (lot 4, 04/12/2026) : l'hôte https des photos de TF Buddy, FICTIF ; les captures y répondent par une image.
    public static function config(): array { return ['base' => 'http://127.0.0.1:' . $_SERVER['SERVER_PORT'] . '/tfb-sim', 'photoBase' => 'https://photos.banc.test']; }
    /** Des lectures de front (achats.php) : les données d'une réponse 2xx, sinon null. */
    public static function getParallele(array $paths, int $front = 4, int $timeout = 25, bool $texte = false, bool $reessai = true): array
    {
        $r = [];
        foreach ($paths as $k => $p) { [$c, $d] = bancRep('GET', $p, null); $r[$k] = $c >= 200 && $c < 300 ? $d : null; }
        return $r;
    }
    /** Un document (PDF) : [code, octets, type]. */
    public static function binaire(string $path, int $timeout = 30): array
    {
        $magasin = self::$jetonImpose !== null && str_ends_with(self::$jetonImpose, '.banc-magasin');
        return bancAchBinaire(parse_url($path, PHP_URL_PATH), $magasin) ?? bancCaiBinaire(parse_url($path, PHP_URL_PATH), $magasin) ?? bancFacBinaire($path, $magasin) ?? bancPdtBinaire(parse_url($path, PHP_URL_PATH), $magasin) ?? bancPrdBinaire(parse_url($path, PHP_URL_PATH), $magasin) ?? bancPrpBinaire(parse_url($path, PHP_URL_PATH), $magasin) ?? bancRptBinaire(parse_url($path, PHP_URL_PATH), $magasin) ?? bancRedBinaire(parse_url($path, PHP_URL_PATH), $magasin) ?? [404, null, null];
    }
    /** Un fichier demandé en POST (le ZIP des factures, lot 4) : [code, octets, type]. */
    public static function binairePost(string $path, mixed $corps, int $timeout = 60, ?string $langue = null): array
    {
        return bancFacZip((string) parse_url($path, PHP_URL_PATH), $corps, $langue) ?? [404, null, null];
    }
    public static function fichiers(string $path, array $fichiers, string $champ = 'attachments', bool $liste = true, int $timeout = 60): array
    {
        $magasin = self::$jetonImpose !== null && str_ends_with(self::$jetonImpose, '.banc-magasin');
        if (($x = bancAstFichiers($path, $fichiers, $magasin)) !== null) { return ['code' => $x[0], 'data' => $x[1], 'erreur' => $x[0] >= 300 ? 'HTTP ' . $x[0] : null]; }
        // Les pièces d'une réclamation (achats_sim.php : le compte du magasin seul, la forme `inserted_id.uploaded` de TF Buddy).
        if (($x = bancAchats('POST', (string) parse_url($path, PHP_URL_PATH), [], ['fichiers' => count($fichiers)], $magasin)) !== null) { return ['code' => $x[0], 'data' => $x[1], 'erreur' => $x[0] >= 300 ? 'HTTP ' . $x[0] : null]; }
        bancAchNote('POST', $path, ['fichiers' => count($fichiers)]);
        return ['code' => 200, 'data' => ['success' => true], 'erreur' => null];
    }
    public static function post(string $p, array $b): array { return self::envoi('POST', $p, $b); }
}
// Le moteur PDF du cockpit (rapPdfRendu : wkhtmltopdf, sinon Chromium), pour les documents au design system.
require_once RACINE . '/consultant/src/rapports.php';
require RACINE . '/panel/src/tfb_magasin.php';
require RACINE . '/panel/src/clients_panel.php';
require RACINE . '/panel/src/clients_nettoyage.php';
require RACINE . '/panel/src/bureaux_dev.php';
require RACINE . '/panel/src/livraison.php';
require RACINE . '/panel/src/achats.php';
require RACINE . '/panel/src/appels_offres.php';   // Achats › Appels d'offres : la table et la boîte du magasin sont celles d'appels_sim.php (04/12/2026)
require RACINE . '/panel/src/reclamations_magasin.php';   // Réclamations : la vraie lecture et le vrai dépôt, devant achats_sim.php (04/12/2026)
if (!function_exists('magasinNom')) { function magasinNom(string $id): ?string { return $id === '3' ? 'Gosselies' : null; } }
require RACINE . '/panel/src/caisse.php';
require RACINE . '/panel/src/factures.php';
require RACINE . '/panel/src/produits_tfb.php';
require RACINE . '/panel/src/prix_produit.php';   // l'unique écrivain du prix de vente (03/12/2026, doublon 4) : Tarifs et fiche produit
require RACINE . '/panel/src/production_tfb.php';
require RACINE . '/panel/src/preparation_tfb.php';
require RACINE . '/panel/src/commandes_tournees.php';   // la Liste de Commandes (03/12/2026, audit des doublons, point 5)
require RACINE . '/panel/src/rapports_tfb.php';
if (!function_exists('analyseListe')) { function analyseListe($r): array { return is_array($r) && array_is_list($r) ? $r : (is_array($r['data'] ?? null) ? $r['data'] : []); } }
require RACINE . '/panel/src/equipe.php';
require RACINE . '/panel/src/equipe_fiche.php';
require RACINE . '/panel/src/personnel_tfb.php';
require RACINE . '/panel/src/concurrents_tfb.php';
require_once RACINE . '/panel/src/coach_objectifs.php';   // les règles de rapprochement (coNorm, CO_REGLES)
require RACINE . '/panel/src/concurrence_tfb.php';
require RACINE . '/consultant/src/benchmark.php';   // « + Relevé terrain » (POST /benchmarks/releve) au banc, avec le compte du magasin (05/12/2026, audit complet, part 5, B2)
require RACINE . '/panel/src/boutique_tfb.php';
require RACINE . '/panel/src/boutique_produits.php';
require RACINE . '/panel/src/campagnes_tfb.php';
require RACINE . '/panel/src/assistance_tfb.php';
require RACINE . '/panel/src/redevances_tfb.php';
require RACINE . '/panel/src/reglages_tfb.php';
require RACINE . '/panel/src/barre_tfb.php';
require RACINE . '/consultant/src/helpdesk.php';   // une seule voie vers le bureau (03/12/2026) : l'Assistance part par le helpdesk
// L'Assistant IA : une question sans réponse part au bureau (05/12/2026) — la vraie route, la vraie écriture de l'Assistance.
require_once RACINE . '/panel/src/assistant_agents.php';
require RACINE . '/panel/src/assistant_bureau.php';
require RACINE . '/panel/src/offres_client.php';   // Vendre › Offres au banc (04/12/2026, offres_sim.php)
// Les frais du magasin (04/12/2026) : le P&L hors TVA partagé et l'onglet Frais, sur le TF Buddy simulé (frais_sim.php).
if (!function_exists('nombreOuNull')) { function nombreOuNull(array $d, array $cles): ?float { foreach ($cles as $c) { if (isset($d[$c]) && is_numeric($d[$c])) { return (float) $d[$c]; } } return null; } }
require RACINE . '/shared/src/pnl_ht.php';
require RACINE . '/panel/src/frais.php';
// La vraie boîte du magasin et le Directeur financier dans Factures (09/12/2026) : seulement avec BANC_IMAP (boite_banc.php).
if (getenv('BANC_IMAP') && str_ends_with($chemin, '/banc/rappels-rapport')) {
    // Le Directeur financier dans l'Assistant IA (09/12/2026) : son rapport et ses à-faire pour le magasin 3, sans la boîte.
    require __DIR__ . '/boite_banc.php'; require_once RACINE . '/panel/src/assistant_rapports.php';
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['rapport' => agrRapport('directeur-financier', 3, true), 'aFaire' => rpAFaire(3)], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); return true;
}
if (getenv('BANC_IMAP')) { require __DIR__ . '/boite_banc.php'; if (str_ends_with($chemin, '/banc/rappels-horloge') || str_ends_with($chemin, '/banc/rappels-semer')) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(str_ends_with($chemin, 'semer') ? bancRappelsSemer() : bancRappelsHorloge(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); return true; } }
header('Content-Type: application/json; charset=utf-8');
$path = preg_replace('#^.*/api/cockpit#', '', $chemin);
parse_str($u['query'] ?? '', $_GET);
if ($path === '/dashboard/clients/bureaux/pdf') { ep_clients_bureaux_pdf(); }
if ($path === '/exploitation/offres-client/pdf') { ep_offres_client_pdf(); }
if (($x = bancOffPage($_SERVER['REQUEST_METHOD'], $path)) !== null) { echo json_encode($x, JSON_UNESCAPED_UNICODE); return true; }   // comme shared/public/api/index.php : sort le PDF, puis exit
if ($path === '/dashboard/achats/document') { ep_achats_document(); }
if ($path === '/dashboard/caisse/document') { ep_caisse_document(); }
if ($path === '/dashboard/factures/document') { ep_factures_document(); }
if ($path === '/dashboard/produits/document') { ep_produits_document(); }
if ($path === '/dashboard/production/document') { ep_production_document(); }
if ($path === '/dashboard/preparation/document') { ep_preparation_document(); }
if ($path === '/dashboard/rapports/document') { ep_rapports_document(); }
if ($path === '/dashboard/concurrents/document') { ep_concurrents_document(); }
if ($path === '/dashboard/concurrents/photo') { ep_concurrents_photo(); }
if ($path === '/helpdesk/magasin' && $_SERVER['REQUEST_METHOD'] === 'GET') { echo json_encode(ep_helpdesk_magasin(), JSON_UNESCAPED_UNICODE); return true; }   // le nombre de demandes ouvertes
if ($path === '/benchmarks/releve' && $_SERVER['REQUEST_METHOD'] === 'POST') { echo json_encode(wr_benchmark_releve(), JSON_UNESCAPED_UNICODE); return true; }   // « + Relevé terrain » (05/12/2026, part 5, B2)
if ($path === '/analyse/produits/prix' && $_SERVER['REQUEST_METHOD'] === 'POST') { echo json_encode(wr_analyse_produit_prix(), JSON_UNESCAPED_UNICODE); return true; }   // « Adapter mon prix de vente »
if (str_starts_with($path, '/exploitation/frais')) {
    $fn = $_SERVER['REQUEST_METHOD'] === 'GET' ? 'ep_exploitation_frais' : 'wr_exploitation_frais_' . basename($path);
    try { $r = function_exists($fn) ? $fn() : ['error' => 'route inconnue']; } catch (Throwable $e) { http_response_code(500); $r = ['error' => get_class($e) . ' : ' . $e->getMessage() . ' @' . $e->getLine()]; }
    echo json_encode($r, JSON_UNESCAPED_UNICODE); return true;
}
if ($path === '/fournisseurs/reclamations') { echo json_encode(ep_fournisseurs_reclamations(), JSON_UNESCAPED_UNICODE); return true; }
if ($path === '/fournisseurs/reclamation-refs') { echo json_encode(ep_reclamation_refs(), JSON_UNESCAPED_UNICODE); return true; }
if ($path === '/fournisseurs/reclamation/plafond') { echo json_encode(ep_reclamation_plafond(), JSON_UNESCAPED_UNICODE); return true; }   // le plafond, avant l'envoi (04/12/2026)
if ($path === '/fournisseurs/reclamation' && $_SERVER['REQUEST_METHOD'] === 'POST') { $r = wr_reclamation_creer(); echo json_encode($r, JSON_UNESCAPED_UNICODE); return true; }
if (preg_match('#^/bureau-questionnaire/m/(\d{1,6})(/tva)?$#', $path, $mq)) { echo json_encode(bdvPublicMagasin($_SERVER['REQUEST_METHOD'], $mq[1], isset($mq[2]) ? 'tva' : ''), JSON_UNESCAPED_UNICODE); return true; }
if (preg_match('#^/bureau-questionnaire/([a-f0-9]{32})(/tva)?$#', $path, $mq)) { echo json_encode(bdvPublic($_SERVER['REQUEST_METHOD'], $mq[1], isset($mq[2]) ? 'tva' : ''), JSON_UNESCAPED_UNICODE); return true; }
if ($path === '/assistant/magasin/transmettre' && $_SERVER['REQUEST_METHOD'] === 'POST') { echo json_encode(wr_assistant_transmettre(), JSON_UNESCAPED_UNICODE); return true; }
try { $r = pclRoute($_SERVER['REQUEST_METHOD'], $path) ?? tfbmRoute($_SERVER['REQUEST_METHOD'], $path) ?? bdvRoute($_SERVER['REQUEST_METHOD'], $path) ?? livRoute($_SERVER['REQUEST_METHOD'], $path) ?? achRoute($_SERVER['REQUEST_METHOD'], $path) ?? caiRoute($_SERVER['REQUEST_METHOD'], $path) ?? facRoute($_SERVER['REQUEST_METHOD'], $path) ?? pdtRoute($_SERVER['REQUEST_METHOD'], $path) ?? ptfRoute($_SERVER['REQUEST_METHOD'], $path) ?? prpRoute($_SERVER['REQUEST_METHOD'], $path) ?? pcoRoute($_SERVER['REQUEST_METHOD'], $path) ?? rptRoute($_SERVER['REQUEST_METHOD'], $path) ?? pstRoute($_SERVER['REQUEST_METHOD'], $path) ?? cnqRoute($_SERVER['REQUEST_METHOD'], $path) ?? btqRoute($_SERVER['REQUEST_METHOD'], $path) ?? cpgRoute($_SERVER['REQUEST_METHOD'], $path) ?? astRoute($_SERVER['REQUEST_METHOD'], $path) ?? redRoute($_SERVER['REQUEST_METHOD'], $path) ?? rglRoute($_SERVER['REQUEST_METHOD'], $path) ?? barRoute($_SERVER['REQUEST_METHOD'], $path) ?? eqpRoute($_SERVER['REQUEST_METHOD'], $path) ?? (function_exists('bmRoute') ? bmRoute($_SERVER['REQUEST_METHOD'], $path) : null); }
catch (Throwable $e) { http_response_code(500); $r = ['error' => get_class($e) . ' : ' . $e->getMessage() . ' @' . $e->getLine()]; }
echo json_encode($r ?? ['error' => 'route inconnue'], JSON_UNESCAPED_UNICODE);
return true;
