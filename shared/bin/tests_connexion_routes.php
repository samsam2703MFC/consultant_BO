#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Les routes de la connexion commune (shared/src/connexion.php) et la garde (shared/src/acces.php), sur SQLite en mémoire,
 * SMS capturés (aucun envoi), mode « ouvert » comme en ligne.
 *
 *   php shared/bin/tests_connexion_routes.php
 */

$GLOBALS['corps'] = [];
$GLOBALS['sms'] = [];
$GLOBALS['mode'] = 'ouvert';
final class Db
{
    public static function config(): array { return ['acces' => $GLOBALS['mode'], 'cockpitUrl' => '/consulant_bo/']; }
    public static function exec(string $q, array $p = []): int { return 0; }
    public static function row(string $q, array $p = []): ?array { return null; }
    public static function rows(string $q, array $p = []): array { return []; }
}
function body(): array { return $GLOBALS['corps']; }
function setting(string $k, mixed $d = null): mixed { return $d; }
$GLOBALS['cles'] = ['rec_api_url' => 'https://crm.exemple.be/crm/api', 'pil_api_url' => 'https://cockpit.exemple.be/consulant_bo/api/cockpit'];
function erpCle(string $nom): string { return $GLOBALS['cles'][$nom] ?? ''; }
// Comme shared/src/erp_cles.php (non chargé ici).
function erpJetonServiceOk(): bool
{
    $h = (string) ($_SERVER['HTTP_X_SERVICE_TOKEN'] ?? '');
    $v = erpCle('erp_jeton_service');
    return $h !== '' && $v !== '' && hash_equals($v, $h);
}
function authOk(): bool { return !empty($GLOBALS['ancien']); }
function authEnabled(): bool { return false; }
function authIsSetup(): bool { return true; }
function ep_stores(): array { return []; }

require __DIR__ . '/../src/acces.php';
require __DIR__ . '/../src/connexion.php';

$GLOBALS['connexion_pdo'] = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$GLOBALS['connexion_sms_test'] = static function (string $tel, string $texte): bool { $GLOBALS['sms'][] = [$tel, $texte]; return true; };
$_SERVER['HTTP_HOST'] = 'cockpit.exemple.be';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['CONTENT_TYPE'] = 'application/json';

$echecs = [];
function verifier(string $nom, $obtenu, $attendu): void
{
    global $echecs;
    if ($obtenu !== $attendu) { $echecs[] = $nom . ' — attendu ' . json_encode($attendu, JSON_UNESCAPED_UNICODE) . ', obtenu ' . json_encode($obtenu, JSON_UNESCAPED_UNICODE); }
}
function appel(string $m, string $p, array $corps = []): array
{
    $GLOBALS['corps'] = $corps;
    http_response_code(200);
    $r = accesRoute($m, $p) ?? ['__null' => true];
    return [http_response_code(), $r];
}
function sansIdentite(): void { $_COOKIE = []; }   // un nouvel appareil
function memoRaz(): void { /* accesIdentite garde son résultat : chaque test qui le lit recharge le processus ? non — voir garde() */ }

$pdo = $GLOBALS['connexion_pdo'];
erpc_schema($pdo);

/* --- avant tout compte : rien ne change (ouvert) --- */
verifier('ouvert sans admin : route du siège passe', accesRefus('GET', '/settings'), null);

$pdo->exec("INSERT INTO erp_comptes (nom, telephone, email, portails, admin, actif, cree_le) VALUES
    ('Pierre Boseret', '+32471234567', 'pierre@exemple.be', 'recrutement,formation', 0, 1, '2026-12-12 08:00:00'),
    ('Sam Admin', '+32470111222', '', 'marketing,recrutement,formation,pilotage,agents,commercial', 1, 1, '2026-12-12 08:00:00')");

/* --- l'envoi : même réponse, compte ou non --- */
[$c1, $r1] = appel('POST', '/acces/telephone', ['telephone' => '0499 99 99 99']);
[$c2, $r2] = appel('POST', '/acces/telephone', ['telephone' => '0471 23 45 67', 'retour' => '/formation/']);
verifier('inconnu : 200', $c1, 200);
verifier('même réponse', $r1, $r2);
verifier('un seul SMS (le connu)', count($GLOBALS['sms']), 1);
verifier('SMS au bon numéro', $GLOBALS['sms'][0][0] ?? null, '+32471234567');
verifier('texte fixe', preg_match("/^L'Atelier By : votre code de connexion est \\d{3} \\d{3}\\. Ou ouvrez : https:\\/\\/cockpit\\.exemple\\.be\\/consulant_bo\\/connexion\\/\\?l=[A-Za-z0-9_-]+ — valable 15 min, ne le partagez pas\\.$/u", $GLOBALS['sms'][0][1] ?? ''), 1);
verifier('numéro illisible : 422', appel('POST', '/acces/telephone', ['telephone' => 'x'])[0], 422);
preg_match('/est (\d{3}) (\d{3})/', $GLOBALS['sms'][0][1], $m);
$code = $m[1] . $m[2];
preg_match('/\?l=([A-Za-z0-9_-]+)/', $GLOBALS['sms'][0][1], $m);
$lien = $m[1];

/* --- les freins : 3 SMS / 15 min par numéro --- */
appel('POST', '/acces/telephone', ['telephone' => '+32471234567']);
appel('POST', '/acces/telephone', ['telephone' => '+32471234567']);
$avant = count($GLOBALS['sms']);
[$c, $r] = appel('POST', '/acces/telephone', ['telephone' => '+32471234567']);
verifier('4e envoi : même réponse', $r, $r2);
verifier('4e envoi : aucun SMS', count($GLOBALS['sms']), $avant);
// le dernier SMS est le bon code (les précédents sont morts)
preg_match('/est (\d{3}) (\d{3})/', end($GLOBALS['sms'])[1], $m);
$code = $m[1] . $m[2];
verifier('un SMS précédent reste valable (trois codes vivants)', appel('POST', '/acces/lien', ['l' => $lien])[0], 200);

/* --- le code : 5 faux, puis le juste est refusé --- */
$faux = $code === '000000' ? '111111' : '000000';
for ($i = 0; $i < 4; $i++) { appel('POST', '/acces/code', ['telephone' => '0471234567', 'code' => $faux]); }
[$c, $r] = appel('POST', '/acces/code', ['telephone' => '0471234567', 'code' => $faux]);
verifier('5e faux : même réponse qu’un code faux (rien sur l’existence du compte)', $r, ['error' => 'Code incorrect ou expiré.']);
verifier('le juste après 5 faux : refusé', appel('POST', '/acces/code', ['telephone' => '0471234567', 'code' => $code])[0], 401);

/* --- un nouveau code, juste : la session --- */
$pdo->exec('DELETE FROM erp_connexion_essais');
appel('POST', '/acces/telephone', ['telephone' => '+32471234567', 'retour' => '/formation/']);
preg_match('/est (\d{3}) (\d{3})/', end($GLOBALS['sms'])[1], $m);
sansIdentite();
[$c, $r] = appel('POST', '/acces/code', ['telephone' => '+32 471 23 45 67', 'code' => $m[1] . ' ' . $m[2]]);
verifier('code juste : 200', $c, 200);
verifier('prénom', $r['prenom'] ?? null, 'Pierre');
verifier('portails permis', array_column($r['portails'] ?? [], 'cle'), ['recrutement', 'formation']);
verifier('retour gardé', $r['retour'] ?? null, '/formation/');
verifier('cookie erp_s posé', isset($_COOKIE['erp_s']), true);
verifier('code déjà servi', appel('POST', '/acces/code', ['telephone' => '+32471234567', 'code' => $m[1] . $m[2]])[0], 401);

/* --- le lien : une seule fois --- */
appel('POST', '/acces/telephone', ['telephone' => '+32470111222']);
preg_match('/\?l=([A-Za-z0-9_-]+)/', end($GLOBALS['sms'])[1], $m);
$cookiePierre = $_COOKIE['erp_s'];
sansIdentite();
verifier('lien : 200', appel('POST', '/acces/lien', ['l' => $m[1]])[0], 200);
$cookieSam = $_COOKIE['erp_s'];
verifier('lien deux fois : refusé', appel('POST', '/acces/lien', ['l' => $m[1]])[0], 401);

/* --- les portails des routes --- */
verifier('portail formation', connexionPortailDe('/formation/ref'), 'formation');
verifier('portail commercial', connexionPortailDe('/commercial/rdv'), 'commercial');
verifier('portail prospection', connexionPortailDe('/prospection/liste'), 'commercial');
verifier('portail démarchage', connexionPortailDe('/scouting/demarchage'), 'commercial');
verifier('portail pilotage', connexionPortailDe('/settings'), 'pilotage');
verifier('portail des compteurs : commun', connexionPortailDe('/ecrans/vue'), 'commun');
verifier('portail des rails déclarés : commun', connexionPortailDe('/ecrans/rail'), 'commun');
verifier('portail de la lecture des compteurs : pilotage', connexionPortailDe('/ecrans/vues'), 'pilotage');
verifier('portail commun : chemin exact seulement', connexionPortailDe('/ecrans/vue/x'), 'pilotage');

/* --- la garde, mode ouvert + un administrateur : siège seulement --- */
$_COOKIE = ['erp_s' => $cookiePierre];
verifier('Pierre : Formation ouverte', accesRefusPortail(connexionIdentite(), '/formation/ref'), null);
verifier('Pierre : Pilotage refusé (403)', accesRefusPortail(connexionIdentite(), '/settings')[0] ?? null, 403);
$_COOKIE = ['erp_s' => $cookieSam];
verifier('Sam : Pilotage ouvert', accesRefusPortail(connexionIdentite(), '/settings'), null);
verifier('fermeture active', connexionFermeture(), true);

/* --- aller vers un portail : ticket pour un autre hôte, jamais une adresse reçue --- */
$_COOKIE = ['erp_s' => $cookiePierre];
$u = connexionAllerCible('recrutement');
verifier('aller : vers le CRM avec ticket', preg_match('#^https://crm\.exemple\.be/crm/\?erp_ticket=[A-Za-z0-9_-]+$#', $u), 1);
verifier('aller : portail non permis → choix', connexionAllerCible('pilotage'), 'https://cockpit.exemple.be/consulant_bo/connexion/?choix=1');
verifier('aller : même hôte sans ticket', connexionAllerCible('formation'), '/formation/');
verifier('aller : portail inconnu → choix', connexionAllerCible('https://mal.example'), 'https://cockpit.exemple.be/consulant_bo/connexion/?choix=1');
$_COOKIE = [];
verifier('aller sans session → connexion', str_starts_with(connexionAllerCible('formation'), 'https://cockpit.exemple.be/consulant_bo/connexion/?retour='), true);

/* --- la matrice --- */
$_COOKIE = ['erp_s' => $cookiePierre];
verifier('matrice : Pierre (pas admin) refusé', appel('GET', '/acces/comptes')[0], 403);
$_COOKIE = [];
verifier('matrice : personne refusé', appel('GET', '/acces/comptes')[0], 401);
$GLOBALS['ancien'] = true;
verifier('matrice : ancien mot de passe accepté', appel('GET', '/acces/comptes')[0], 200);
$GLOBALS['ancien'] = false;
$_COOKIE = ['erp_s' => $cookieSam];
[$c, $r] = appel('GET', '/acces/comptes');
verifier('matrice : Sam', $c, 200);
verifier('matrice : 2 comptes', count($r['comptes'] ?? []), 2);
verifier('matrice : huit colonnes', array_column($r['portails'] ?? [], 'cle'), ERPC_PORTAILS);
$sam = array_values(array_filter($r['comptes'], fn ($x) => $x['nom'] === 'Sam Admin'))[0];
$pierre = array_values(array_filter($r['comptes'], fn ($x) => $x['nom'] === 'Pierre Boseret'))[0];
verifier('dernier admin : se retirer refusé', appel('PUT', '/acces/comptes/' . $sam['id'], ['admin' => false])[0], 409);
verifier('dernier admin : se désactiver refusé', appel('PUT', '/acces/comptes/' . $sam['id'], ['actif' => false])[0], 409);
verifier('numéro en double refusé', appel('POST', '/acces/comptes', ['nom' => 'X', 'telephone' => '0471234567'])[0], 409);
[$c, $r] = appel('POST', '/acces/comptes', ['nom' => 'Loïc', 'telephone' => '0475 55 66 77', 'portails' => ['commercial', 'rien']]);
verifier('ajout', $c, 200);
verifier('ajout : portails filtrés', erpc_compte($pdo, (int) $r['id'])['portails'], ['commercial']);
verifier('case cochée', appel('PUT', '/acces/comptes/' . $pierre['id'], ['portails' => ['recrutement', 'formation', 'pilotage']])[0], 200);
verifier('case : relue', erpc_compte($pdo, $pierre['id'])['portails'], ['recrutement', 'formation', 'pilotage']);
// désactiver Pierre : ses sessions meurent
appel('PUT', '/acces/comptes/' . $pierre['id'], ['actif' => false]);
$_COOKIE = ['erp_s' => $cookiePierre];
verifier('désactivé : plus de session', connexionIdentite(), null);
$_COOKIE = ['erp_s' => $cookieSam];
// interrupteur : Sam s'est connecté par SMS (lien) → permis
verifier('téléphone seul : permis', appel('PUT', '/acces/reglages', ['telephoneSeule' => true])[1]['telephoneSeule'] ?? null, true);
$GLOBALS['ancien'] = true;
$_COOKIE = [];
verifier('téléphone seul : ancien mot de passe refusé à la matrice', appel('GET', '/acces/comptes')[0], 401);
$GLOBALS['ancien'] = false;

/* --- l'interrupteur refusé sans administrateur connecté par SMS --- */
$pdo->exec("UPDATE erp_comptes SET derniere_connexion = NULL");
erpc_reglage_ecrire($pdo, 'telephone_seule', '0', 'test');
$_COOKIE = ['erp_s' => $cookieSam];
verifier('téléphone seul sans SMS : 409', appel('PUT', '/acces/reglages', ['telephoneSeule' => true])[0], 409);

/* --- relecture 1 : le lien du SMS ne suit jamais l'en-tête Host --- */
$pdo->exec('DELETE FROM erp_connexion_essais');
$_SERVER['HTTP_HOST'] = 'evil.example';
$n = count($GLOBALS['sms']);
appel('POST', '/acces/telephone', ['telephone' => '+32470111222']);
verifier('Host forgé : lien vers le vrai cockpit', str_contains(end($GLOBALS['sms'])[1] ?? '', 'https://cockpit.exemple.be/consulant_bo/connexion/?l='), true);
$GLOBALS['cles']['pil_api_url'] = '';
$n = count($GLOBALS['sms']);
$pdo->exec('DELETE FROM erp_connexion_essais');
appel('POST', '/acces/telephone', ['telephone' => '+32470111222']);
verifier('Host forgé, adresse inconnue : aucun SMS', count($GLOBALS['sms']), $n);
$GLOBALS['cles']['pil_api_url'] = 'https://cockpit.exemple.be/consulant_bo/api/cockpit';
$_SERVER['HTTP_HOST'] = 'cockpit.exemple.be';

/* --- le retour après la connexion (18/12/2026) : une page https du même domaine (crm, www…) est gardée ; jamais un
 * autre site, ni du http vers un autre hôte --- */
$_SERVER['HTTP_HOST'] = 'atelierby.be';
verifier('retour : chemin', connexionRetour('/formation/'), '/formation/');
verifier('retour : même hôte', connexionRetour('https://atelierby.be/commercial/'), 'https://atelierby.be/commercial/');
verifier('retour : sous-domaine en https', connexionRetour('https://crm.atelierby.be/#/candidats'), 'https://crm.atelierby.be/#/candidats');
verifier('retour : www en https', connexionRetour('https://www.atelierby.be/consulant_bo/'), 'https://www.atelierby.be/consulant_bo/');
verifier('retour : sous-domaine en http, refusé', connexionRetour('http://crm.atelierby.be/'), '');
verifier('retour : faux voisin', connexionRetour('https://evilatelierby.be/'), '');
verifier('retour : autre site', connexionRetour('https://atelierby.be.evil.com/'), '');
verifier('retour : identifiants dans l’adresse', connexionRetour('https://x@crm.atelierby.be/'), '');
verifier('retour : //', connexionRetour('//evil.com/'), '');
$_SERVER['HTTP_HOST'] = '185.180.206.46';
verifier('retour : IP, seulement elle-même', [connexionRetour('http://185.180.206.46/trooper/admin/'), connexionRetour('https://crm.atelierby.be/')], ['http://185.180.206.46/trooper/admin/', '']);
$_SERVER['HTTP_HOST'] = 'cockpit.exemple.be';

/* --- l'adresse absolue du cockpit (l'« aller » donné au Marketing) : la configuration, sinon pil_api_url --- */
verifier('cockpit absolu : pil_api_url', connexionCockpitAbsolu(), 'https://cockpit.exemple.be/consulant_bo/');
$GLOBALS['cles']['pil_api_url'] = '';
verifier('cockpit absolu : inconnu', connexionCockpitAbsolu(), '');
$GLOBALS['cles']['pil_api_url'] = 'https://cockpit.exemple.be/consulant_bo/api/cockpit';

/* --- relecture 2 : un code arrivé à 5 essais est mort, même s'il est juste --- */
$pdo->exec('DELETE FROM erp_connexion_essais');
appel('POST', '/acces/telephone', ['telephone' => '+32470111222']);
preg_match('/est (\d{3}) (\d{3})/', end($GLOBALS['sms'])[1], $m);
$pdo->exec('UPDATE erp_connexion_codes SET essais = 5 WHERE utilise_le IS NULL');
verifier('5 essais déjà comptés : le code juste est refusé', appel('POST', '/acces/code', ['telephone' => '+32470111222', 'code' => $m[1] . $m[2]])[0], 401);

/* --- relecture 4 : un inconnu ne bloque pas les SMS d'un consultant depuis une autre adresse --- */
$pdo->exec('DELETE FROM erp_connexion_essais');
$_SERVER['REMOTE_ADDR'] = '10.9.9.9';
for ($i = 0; $i < 3; $i++) { appel('POST', '/acces/telephone', ['telephone' => '+32470111222']); }
preg_match('/est (\d{3}) (\d{3})/', end($GLOBALS['sms'])[1], $m);
$codeAvant = $m[1] . $m[2];
$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
$n = count($GLOBALS['sms']);
appel('POST', '/acces/telephone', ['telephone' => '+32470111222']);
verifier('autre adresse : le SMS du consultant part', count($GLOBALS['sms']), $n + 1);
$_COOKIE = [];
verifier('le code d’avant reste valable', appel('POST', '/acces/code', ['telephone' => '+32470111222', 'code' => $codeAvant])[0], 200);

/* --- relecture 5 : les codes des magasins demandaient le Pilotage ; retirés le 18/12/2026 (connexion par TF Buddy) --- */
$pdo->exec("INSERT INTO erp_comptes (nom, telephone, portails, admin, actif, cree_le) VALUES ('Formatrice', '+32479000111', 'formation', 0, 1, '2026-12-12 08:00:00')");
erpc_session_ouvrir($pdo, (int) erpc_compte_par_tel($pdo, '+32479000111')['id'], time() + 3600);
verifier('codes des magasins : retirés (410)', appel('GET', '/acces/codes')[0], 410);
verifier('ancien code du magasin : retiré (410)', appel('POST', '/acces/magasin', ['shop' => '3', 'code' => 'ABCD-EFGH'])[0], 410);

/* --- relecture 8 : une écriture sans corps JSON est refusée (CSRF par formulaire) --- */
$_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
verifier('écriture sans JSON : 415', appel('POST', '/acces/telephone', ['telephone' => '+32470111222'])[0], 415);
$_SERVER['CONTENT_TYPE'] = 'application/json';

/* --- le Marketing échange le ticket du cockpit (serveur à serveur, jeton de service), 12/12/2026 --- */
$GLOBALS['cles']['erp_jeton_service'] = str_repeat('j', 40);
$samCompte = erpc_compte_par_tel($pdo, '+32470111222');
$formatrice = erpc_compte_par_tel($pdo, '+32479000111');
$fin = time() + 3600;
$t = erpc_ticket_creer($pdo, $samCompte['id'], $fin, 0);
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
verifier('ticket : sans jeton de service, 401', appel('POST', '/acces/ticket', ['ticket' => $t, 'portail' => 'marketing'])[0], 401);
$_SERVER['HTTP_X_SERVICE_TOKEN'] = str_repeat('x', 40);
verifier('ticket : jeton de service faux, 401', appel('POST', '/acces/ticket', ['ticket' => $t, 'portail' => 'marketing'])[0], 401);
$_SERVER['HTTP_X_SERVICE_TOKEN'] = str_repeat('j', 40);
verifier('ticket : portail inconnu, 422', appel('POST', '/acces/ticket', ['ticket' => $t, 'portail' => 'rien'])[0], 422);
[$c, $r] = appel('POST', '/acces/ticket', ['ticket' => $t, 'portail' => 'marketing']);
verifier('ticket : échangé (ni le jeton faux ni le portail inconnu ne l’ont consommé)', $c, 200);
verifier('ticket : le compte, sans son téléphone, ses portails et l’« aller » du cockpit', $r, ['ok' => true, 'compteId' => $samCompte['id'], 'nom' => 'Sam Admin', 'sessionExpire' => $fin,
    'portails' => array_values(array_filter(ERPC_PORTAILS, static fn ($k) => erpc_permis($samCompte, $k))), 'aller' => 'https://cockpit.exemple.be/consulant_bo/api/cockpit/acces/aller']);
verifier('ticket : un seul usage', appel('POST', '/acces/ticket', ['ticket' => $t, 'portail' => 'marketing'])[0], 401);
$t = erpc_ticket_creer($pdo, $formatrice['id'], $fin, 0);
verifier('ticket : Marketing non permis, 403', appel('POST', '/acces/ticket', ['ticket' => $t, 'portail' => 'marketing'])[0], 403);
$pdo->exec("UPDATE erp_comptes SET portails = 'marketing,formation' WHERE telephone = '+32479000111'");
$t = erpc_ticket_creer($pdo, $formatrice['id'], $fin, 0);
verifier('ticket : seulement les portails cochés', appel('POST', '/acces/ticket', ['ticket' => $t, 'portail' => 'marketing'])[1]['portails'] ?? null, ['marketing', 'formation']);
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);

/* --- huit portails dans accesPortailsDe (16/12/2026 : Ouvertures ; 02/01/2027 : Investisseurs) --- */
verifier('huit portails', array_column(accesPortailsDe('/c/', '', ''), 'cle'), ERPC_PORTAILS);
verifier('huit portails : le compte', count(ERPC_PORTAILS), 8);
verifier('Ouvertures : son adresse', array_column(accesPortailsDe('/c/', '', ''), 'url', 'cle')['ouvertures'] ?? null, '/ouvertures/');
verifier('Investisseurs : son adresse', array_column(accesPortailsDe('/c/', '', ''), 'url', 'cle')['invest'] ?? null, '/invest/');
verifier('Investisseurs : son nom dans la matrice', CONNEXION_NOMS['invest'] ?? null, 'Investisseurs');
// La gestion du siège compte pour le portail Investisseurs ; l'espace de l'investisseur a sa propre session.
verifier('Investisseurs : la gestion est à eux', connexionPortailDe('/invest/gestion/comptes'), 'invest');

/* --- la page d'accueil (02/01/2027) : GET /acces/portails, ouverte, sans session --- */
[$code, $r] = appel('GET', '/acces/portails');
verifier('page d’accueil : elle répond sans session', $code, 200);
verifier('page d’accueil : les portes ont une adresse', array_filter(array_column($r['portails'] ?? [], 'url')) === array_column($r['portails'] ?? [], 'url'), true);
verifier('page d’accueil : elle ne dit pas qui a accès à quoi', array_diff(array_keys(($r['portails'] ?? [[]])[0]), ['cle', 'nom', 'role', 'url']), []);

/* --- le portail Ouvertures : la route du suivi lui appartient, les lectures de Formation lui restent ouvertes --- */
verifier('portail du suivi : ouvertures', connexionPortailDe('/formation/suivi-franchise/dossiers'), 'ouvertures');
verifier('portail du suivi (racine) : ouvertures', connexionPortailDe('/formation/suivi-franchise'), 'ouvertures');
verifier('portail formation (référentiel)', connexionPortailDe('/formation/ref'), 'formation');
$finO = time() + 3600;
$pdo->exec("INSERT INTO erp_comptes (nom, telephone, email, portails, admin, actif, cree_le) VALUES
    ('Olivia Ouvertures', '+32479000222', '', 'ouvertures', 0, 1, '2026-12-16 08:00:00'),
    ('Fanny Formation', '+32479000333', '', 'formation', 0, 1, '2026-12-16 08:00:00')");
$olivia = erpc_compte_par_tel($pdo, '+32479000222');
$fanny = erpc_compte_par_tel($pdo, '+32479000333');
$_COOKIE = [];
erpc_session_ouvrir($pdo, $olivia['id'], $finO);
verifier('Ouvertures seul : lit le référentiel de Formation', accesRefusPortail(connexionIdentite(), '/formation/ref'), null);
verifier('Ouvertures seul : lit les examens', accesRefusPortail(connexionIdentite(), '/formation/examens/banque'), null);
verifier('Ouvertures seul : le suivi', accesRefusPortail(connexionIdentite(), '/formation/suivi-franchise/dossiers'), null);
verifier('Ouvertures seul : Pilotage refusé', accesRefusPortail(connexionIdentite(), '/settings')[0] ?? null, 403);
// Les écritures : seulement celles des écrans pré-ouverture (référentiel, examens, compétences), jamais le manuel ni les tablettes.
verifier('Ouvertures seul : lit les SOP', accesRefusPortail(connexionIdentite(), '/formation/sop/liste', 'GET'), null);
verifier('Ouvertures seul : écrit la phase d’une formation', accesRefusPortail(connexionIdentite(), '/formation/ref/formations/FO-01', 'PUT'), null);
verifier('Ouvertures seul : écrit une question d’examen', accesRefusPortail(connexionIdentite(), '/formation/examens/questions/3', 'PATCH'), null);
verifier('Ouvertures seul : écrit une compétence', accesRefusPortail(connexionIdentite(), '/formation/competences/12', 'POST'), null);
verifier('Ouvertures seul : n’écrit pas une SOP', accesRefusPortail(connexionIdentite(), '/formation/sop/fiche/7', 'PUT')[0] ?? null, 403);
verifier('Ouvertures seul : n’écrit pas les tablettes', accesRefusPortail(connexionIdentite(), '/formation/tablettes/2', 'DELETE')[0] ?? null, 403);
verifier('Ouvertures seul : n’importe pas le référentiel', accesRefusPortail(connexionIdentite(), '/formation/ref/importer-panel', 'POST')[0] ?? null, 403);
verifier('Ouvertures seul : le suivi, en écriture', accesRefusPortail(connexionIdentite(), '/formation/suivi-franchise/dossiers/3', 'PUT'), null);
$_COOKIE = [];
erpc_session_ouvrir($pdo, $fanny['id'], $finO);
$r = accesRefusPortail(connexionIdentite(), '/formation/suivi-franchise/dossiers');
verifier('Formation seul : le suivi refusé (403)', $r[0] ?? null, 403);
verifier('Formation seul : le portail nommé', $r[1]['portail'] ?? null, 'ouvertures');
verifier('Formation seul : le référentiel', accesRefusPortail(connexionIdentite(), '/formation/ref'), null);
$_COOKIE = [];

/* --- le semis : une fois, chaque compte de Formation reçoit Ouvertures --- */
$pdo->exec("DELETE FROM erp_connexion_reglages WHERE cle = 'ouvertures_seme'");
$avantSemis = (int) $pdo->query("SELECT COUNT(*) FROM erp_comptes WHERE portails LIKE '%formation%' AND portails NOT LIKE '%ouvertures%'")->fetchColumn();
verifier('semis : des comptes à compléter', $avantSemis > 0, true);
verifier('semis : comptes complétés', connexionOuverturesSemer($pdo), $avantSemis);
verifier('semis : Fanny a Ouvertures', erpc_permis(erpc_compte($pdo, $fanny['id']), 'ouvertures'), true);
verifier('semis : Formation gardée', erpc_permis(erpc_compte($pdo, $fanny['id']), 'formation'), true);
verifier('semis : réglage écrit', erpc_reglage($pdo, 'ouvertures_seme'), '1');
verifier('semis : second appel, rien', connexionOuverturesSemer($pdo), 0);
$pdo->prepare("UPDATE erp_comptes SET portails = 'formation' WHERE id = ?")->execute([$fanny['id']]);
verifier('semis : un retrait tient', connexionOuverturesSemer($pdo), 0);
verifier('semis : Fanny sans Ouvertures', erpc_permis(erpc_compte($pdo, $fanny['id']), 'ouvertures'), false);
// Le réglage est écrit AVANT les comptes : un semis qui échoue en route ne recommence pas à chaque requête (il rendrait
// Ouvertures à un compte à qui on l'a retiré).
$pdo->exec("DELETE FROM erp_connexion_reglages WHERE cle = 'ouvertures_seme'");
$pdo->exec("CREATE TRIGGER semis_casse BEFORE UPDATE ON erp_comptes BEGIN SELECT RAISE(ABORT, 'base en panne'); END");
try { connexionOuverturesSemer($pdo); } catch (Throwable $e) { /* l'échec attendu */ }
$pdo->exec('DROP TRIGGER semis_casse');
verifier('semis en panne : réglage déjà écrit', erpc_reglage($pdo, 'ouvertures_seme'), '1');
verifier('semis en panne : pas de second passage', connexionOuverturesSemer($pdo), 0);
verifier('semis en panne : Fanny toujours sans Ouvertures', erpc_permis(erpc_compte($pdo, $fanny['id']), 'ouvertures'), false);

/* --- les compteurs des sept portails (17/12/2026, src/usage_portails.php) : tout le siège compte, un magasin jamais --- */
// Fanny n'a plus que Formation (le retrait ci-dessus).
$_COOKIE = [];
erpc_session_ouvrir($pdo, $fanny['id'], $finO);
verifier('compteurs : Formation seule, le compte', connexionIdentite()['portails'] ?? null, ['formation']);
verifier('compteurs : Formation seule compte un écran', accesRefusPortail(connexionIdentite(), '/ecrans/vue', 'POST'), null);
verifier('compteurs : Formation seule déclare son rail', accesRefusPortail(connexionIdentite(), '/ecrans/rail', 'POST'), null);
$r = accesRefusPortail(connexionIdentite(), '/ecrans/vues', 'GET');
verifier('compteurs : Formation seule ne lit pas l’usage (403)', $r[0] ?? null, 403);
verifier('compteurs : refus du portail Pilotage', [$r[1]['error'] ?? null, $r[1]['portail'] ?? null], ['portail', 'pilotage']);
$_COOKIE = [];
erpc_session_ouvrir($pdo, $olivia['id'], $finO);
verifier('compteurs : Ouvertures seul compte un écran', accesRefusPortail(connexionIdentite(), '/ecrans/vue', 'POST'), null);
$_COOKIE = [];
// Le jeton des portails, sans identité : la vraie erpRouteIntegration (shared/src/erp_cles.php, processus à part : ses
// dépendances sont ici des doublures) ouvre les deux écritures, jamais la lecture ; la garde laisse alors passer.
$code = 'require ' . var_export(dirname(__DIR__) . '/src/erp_cles.php', true) . '; foreach ([["POST", "/ecrans/vue"], ["POST", "/ecrans/rail"], ["GET", "/ecrans/vues"], ["POST", "/ecrans/vues"], ["GET", "/ecrans/vue"]] as [$m, $p]) echo erpRouteIntegration($m, $p) ? 1 : 0;';
$eo = [];
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $eo);
verifier('compteurs : jeton des portails, routes d’intégration', implode('', $eo), '11000');
$_SERVER['HTTP_X_SERVICE_TOKEN'] = str_repeat('j', 40);
$service = str_starts_with(implode('', $eo), '1') && erpJetonServiceOk();
verifier('compteurs : jeton valide sans identité, la garde passe', accesRefus('POST', '/ecrans/vue', $service), null);
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
// Une session de magasin (cookie cockpit_m signé, mode console) : processus à part, accesIdentite se souvient de la
// première identité lue. POST /ecrans/vue et /ecrans/rail : 403, réservés au siège.
$code = <<<'PHP'
final class Db { public static function config(): array { return ['acces' => 'console']; }
    public static function row(string $q, array $p = []): ?array { return str_contains($q, 'panel_acces_connexion') && $p === [5, 12] ? ['id' => 5] : null; } }
$GLOBALS['r'] = ['authSecret' => str_repeat('s', 40)];
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['r'][$k] ?? $d; }
function authSecret(): string { return $GLOBALS['r']['authSecret']; }
function authOk(): bool { return false; }
function authEnabled(): bool { return true; }
function authIsSetup(): bool { return true; }
PHP;
$code .= 'require ' . var_export(dirname(__DIR__) . '/src/acces.php', true) . ';'
    . '$exp = time() + 3600; $_COOKIE["cockpit_m"] = accesCookieMagasin("12", 5, $exp);'
    . 'echo json_encode([accesIdentite()["role"] ?? null, accesRefus("POST", "/ecrans/vue")[0] ?? null, accesRefus("POST", "/ecrans/rail")[0] ?? null]);';
$eo = [];
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $eo);
verifier('compteurs : une session de magasin est refusée', implode('', $eo), '["franchise",403,403]');

verifier('ERP_ALIAS_PORTAILS : ouvertures', str_contains((string) file_get_contents(dirname(__DIR__) . '/src/erp_cles.php'), "'ouvertures'"), true);

if ($echecs) { fwrite(STDERR, "ÉCHECS :\n- " . implode("\n- ", $echecs) . "\n"); exit(1); }
echo "OK — connexion commune (routes et garde)\n";
