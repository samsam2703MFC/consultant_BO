#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * La connexion commune des consultants (12/12/2026, docs/superpowers/specs/2026-12-12-connexion-commune-design.md) :
 * la bibliothèque erp_connexion.php sur une base SQLite en mémoire (aucun serveur, aucun SMS).
 *
 *   php shared/bin/tests_connexion.php   (0 : tout passe ; 1 : la liste des échecs)
 */

require __DIR__ . '/../src/erp_connexion.php';

$echecs = [];
function verifier(string $nom, $obtenu, $attendu): void
{
    global $echecs;
    if ($obtenu !== $attendu) {
        $echecs[] = $nom . ' — attendu ' . json_encode($attendu, JSON_UNESCAPED_UNICODE) . ', obtenu ' . json_encode($obtenu, JSON_UNESCAPED_UNICODE);
    }
}

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
erpc_schema($pdo);
erpc_schema($pdo);   // deux fois : sans erreur

/* --- le téléphone --- */
verifier('tél. national', erpc_telephone('0471 23 45 67'), '+32471234567');
verifier('tél. international', erpc_telephone('+32 471/23.45.67'), '+32471234567');
verifier('tél. 0032', erpc_telephone('0032471234567'), '+32471234567');
verifier('tél. trop court', erpc_telephone('12'), '');
verifier('tél. lettres', erpc_telephone('abc'), '');

/* --- les comptes --- */
$pdo->exec("INSERT INTO erp_comptes (nom, telephone, email, portails, admin, actif, cree_le) VALUES
    ('Pierre Boseret', '+32471234567', 'pierre@exemple.be', 'recrutement,pilotage', 0, 1, '2026-12-12 08:00:00'),
    ('Ancien', '+32470000000', '', 'pilotage', 0, 0, '2026-12-12 08:00:00')");
$p = erpc_compte_par_tel($pdo, '+32471234567');
verifier('compte lu', $p['nom'] ?? null, 'Pierre Boseret');
verifier('portails en liste', $p['portails'] ?? null, ['recrutement', 'pilotage']);
verifier('admin booléen', $p['admin'] ?? null, false);
verifier('permis recrutement', erpc_permis($p, 'recrutement'), true);
verifier('pas permis formation', erpc_permis($p, 'formation'), false);
verifier('inactif jamais permis', erpc_permis(erpc_compte_par_tel($pdo, '+32470000000'), 'pilotage'), false);
verifier('permis sans compte', erpc_permis(null, 'pilotage'), false);

/* --- la fermeture : un administrateur actif --- */
verifier('fermeture sans admin', erpc_fermeture($pdo), false);
$pdo->exec("UPDATE erp_comptes SET admin = 1 WHERE telephone = '+32470000000'");
verifier('admin inactif ne ferme pas', erpc_fermeture($pdo), false);
$pdo->exec("UPDATE erp_comptes SET admin = 1 WHERE telephone = '+32471234567'");
verifier('fermeture avec admin actif', erpc_fermeture($pdo), true);

/* --- la session --- */
$_COOKIE = [];
erpc_session_ouvrir($pdo, (int) $p['id'], time() + 86400);
verifier('cookie posé', isset($_COOKIE[ERPC_COOKIE]), true);
$s = erpc_session($pdo);
verifier('session lue', $s['id'] ?? null, $p['id']);
verifier('session : fin', ($s['session_expire'] ?? 0) > time() + 86000, true);
$bon = $_COOKIE[ERPC_COOKIE];
$_COOKIE[ERPC_COOKIE] = preg_replace('/\.[a-f0-9]+$/', '.' . str_repeat('0', 48), $bon);
verifier('secret faux', erpc_session($pdo), null);
$_COOKIE[ERPC_COOKIE] = $bon;
$pdo->exec("UPDATE erp_comptes SET actif = 0 WHERE id = " . (int) $p['id']);
verifier('compte désactivé : plus de session', erpc_session($pdo), null);
$pdo->exec("UPDATE erp_comptes SET actif = 1 WHERE id = " . (int) $p['id']);
erpc_session_ouvrir($pdo, (int) $p['id'], time() - 5);
verifier('session expirée', erpc_session($pdo), null);
erpc_session_ouvrir($pdo, (int) $p['id'], time() + 3600);
erpc_sortir($pdo);
verifier('sortir', erpc_session($pdo), null);

/* --- le ticket --- */
$t = erpc_ticket_creer($pdo, (int) $p['id'], time() + 3600);
verifier('ticket : forme', preg_match('/^[A-Za-z0-9_-]{32,}$/', $t), 1);
$e = erpc_ticket_echanger($pdo, $t);
verifier('ticket échangé', $e['compte']['id'] ?? null, $p['id']);
verifier('ticket : fin de session gardée', ($e['session_expire'] ?? 0) > time() + 3500, true);
verifier('ticket : un seul usage', erpc_ticket_echanger($pdo, $t), null);
verifier('ticket inconnu', erpc_ticket_echanger($pdo, 'x'), null);
$t2 = erpc_ticket_creer($pdo, (int) $p['id'], time() + 3600);
$pdo->exec('UPDATE erp_tickets SET expire = 946684800');
verifier('ticket périmé', erpc_ticket_echanger($pdo, $t2), null);

/* --- relecture : le ticket porte la session d'origine ; « déconnecter partout » la fait tomber --- */
erpc_session_ouvrir($pdo, (int) $p['id'], time() + 3600);
$so = erpc_session($pdo);
$t3 = erpc_ticket_creer($pdo, (int) $p['id'], (int) $so['session_expire'], (int) $so['session_id']);
$e3 = erpc_ticket_echanger($pdo, $t3);
verifier('ticket : session d’origine', $e3['session_id'] ?? null, $so['session_id']);
verifier('session d’origine vivante', erpc_session_existe($pdo, (int) $so['session_id']), true);
erpc_sorties($pdo, (int) $p['id']);
verifier('déconnecté partout : session d’origine morte', erpc_session_existe($pdo, (int) $so['session_id']), false);

/* --- relecture : les fins ne dépendent pas du fuseau de PHP (cockpit, CRM et Troop peuvent différer) --- */
$fuseau = date_default_timezone_get();
date_default_timezone_set('UTC');
$t4 = erpc_ticket_creer($pdo, (int) $p['id'], time() + 3600);
erpc_session_ouvrir($pdo, (int) $p['id'], time() + 3600);
date_default_timezone_set('Pacific/Kiritimati');   // +14 h
verifier('ticket valable dans un autre fuseau', erpc_ticket_echanger($pdo, $t4)['compte']['id'] ?? null, $p['id']);
verifier('session valable dans un autre fuseau', erpc_session($pdo)['id'] ?? null, $p['id']);
date_default_timezone_set($fuseau);

/* --- les réglages --- */
verifier('téléphone seul : non par défaut', erpc_telephone_seule($pdo), false);
erpc_reglage_ecrire($pdo, 'telephone_seule', '1', 'test');
verifier('téléphone seul : oui', erpc_telephone_seule($pdo), true);

/* --- une connexion pour tout atelierby.be (18/12/2026, Sam : « sauter d'un portail à l'autre sans jamais me
 * reloguer ») : le cookie vaut pour le domaine parent ; jamais pour une adresse IP ni en local --- */
$hote = $_SERVER['HTTP_HOST'] ?? null;
foreach (['atelierby.be' => 'atelierby.be', 'crm.atelierby.be' => 'atelierby.be', 'WWW.AtelierBy.be:443' => 'atelierby.be',
    'a.b.atelierby.be' => 'atelierby.be', '185.180.206.46' => '', '185.180.206.46:80' => '', 'localhost' => '', 'localhost:8080' => '',
    '[::1]:8080' => '', 'serveur' => '', '' => '', 'atelierby.be.' => '', '-x.be' => ''] as $h => $attendu) {
    $_SERVER['HTTP_HOST'] = $h;
    verifier('domaine du cookie : ' . $h, erpc_domaine_cookie(), $attendu);
}
$_SERVER['HTTP_HOST'] = 'crm.atelierby.be';
verifier('même domaine : atelierby.be', erpc_meme_domaine('atelierby.be'), true);
verifier('même domaine : www', erpc_meme_domaine('www.atelierby.be'), true);
verifier('même domaine : faux voisin', erpc_meme_domaine('evilatelierby.be'), false);
verifier('même domaine : ailleurs', erpc_meme_domaine('atelierby.be.evil.com'), false);
$_SERVER['HTTP_HOST'] = '185.180.206.46';
verifier('même domaine : IP, seulement elle-même', [erpc_meme_domaine('185.180.206.46'), erpc_meme_domaine('atelierby.be')], [true, false]);

// Deux cookies erp_s (l'ancien, propre à l'hôte, et le nouveau, du domaine) : le navigateur envoie les deux, PHP ne
// garde que le premier. La session lit chacun : un ancien périmé ne cache pas le bon.
$_SERVER['HTTP_HOST'] = 'atelierby.be';
erpc_session_ouvrir($pdo, (int) $p['id'], time() + 3600);
$neuf = $_COOKIE[ERPC_COOKIE];
$vieux = '1.' . str_repeat('a', 48);
$_COOKIE[ERPC_COOKIE] = $vieux;
$_SERVER['HTTP_COOKIE'] = 'autre=1; ' . ERPC_COOKIE . '=' . $vieux . '; ' . ERPC_COOKIE . '=' . $neuf;
verifier('deux cookies : le bon est lu', erpc_session($pdo)['id'] ?? null, $p['id']);
verifier('cookies lus', erpc_cookies(), [$vieux, $neuf]);
erpc_sortir($pdo);
$_COOKIE[ERPC_COOKIE] = $neuf;
verifier('deux cookies : sortir ferme la bonne session', erpc_session($pdo), null);
unset($_SERVER['HTTP_COOKIE']);
if ($hote === null) { unset($_SERVER['HTTP_HOST']); } else { $_SERVER['HTTP_HOST'] = $hote; }

/* --- la copie du CRM (recrutement/, dans ce dépôt depuis le 12/12/2026) : identique --- */
$crm = getenv('CRM_DEPOT') ?: __DIR__ . '/../../recrutement';
$copie = $crm . '/app/crm/api/lib/erp_connexion.php';
if (is_file($copie)) { verifier('copie du CRM identique', hash_file('sha256', $copie), hash_file('sha256', __DIR__ . '/../src/erp_connexion.php')); }

if ($echecs) { fwrite(STDERR, "ÉCHECS :\n- " . implode("\n- ", $echecs) . "\n"); exit(1); }
echo "OK — connexion commune (bibliothèque)\n";
