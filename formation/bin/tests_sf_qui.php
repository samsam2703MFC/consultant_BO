#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Qui signe dans le Suivi franchisé (portail Ouvertures, 16/12/2026) : la session de la connexion commune (erp_s) passe
 * AVANT l'identité gardée du CRM (cookie sf_qui) ; sans session, le cookie signe comme avant. SQLite en mémoire.
 *
 *   php formation/bin/tests_sf_qui.php
 */

final class Db
{
    public static function config(): array { return ['acces' => 'ouvert', 'cockpitUrl' => '/consulant_bo/']; }
    public static function pdo(): PDO { return $GLOBALS['connexion_pdo']; }
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function setting_put(string $k, string $v): void {}
$GLOBALS['cles'] = ['erp_jeton_service' => str_repeat('s', 40)];
function erpCle(string $nom): string { return $GLOBALS['cles'][$nom] ?? ''; }

require __DIR__ . '/../../shared/src/connexion.php';
require __DIR__ . '/../src/suivi_franchise/qui.php';

$GLOBALS['connexion_pdo'] = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo = $GLOBALS['connexion_pdo'];
erpc_schema($pdo);
$_SERVER['HTTP_HOST'] = 'cockpit.exemple.be';

$echecs = [];
function verifier(string $nom, $obtenu, $attendu): void
{
    global $echecs;
    if ($obtenu !== $attendu) { $echecs[] = $nom . ' — attendu ' . json_encode($attendu, JSON_UNESCAPED_UNICODE) . ', obtenu ' . json_encode($obtenu, JSON_UNESCAPED_UNICODE); }
}

$pdo->exec("INSERT INTO erp_comptes (nom, telephone, email, portails, admin, actif, cree_le) VALUES
    ('Olivia Martin', '+32479000222', '', 'ouvertures', 0, 1, '2026-12-16 08:00:00')");
$olivia = erpc_compte_par_tel($pdo, '+32479000222');
$crm = \SuiviFranchise\sf_jeton_faire('Pierre', 'Recrutement & développement', time() + 3600);

// Sans session : le cookie du CRM signe.
$_COOKIE = ['sf_qui' => $crm];
verifier('sans session : le cookie du CRM', \SuiviFranchise\sf_qui_verifie(), ['nom' => 'Pierre', 'fonction' => 'Recrutement & développement']);

// Avec une session erp_s : le compte connecté signe, même avec le cookie du CRM présent.
erpc_session_ouvrir($pdo, $olivia['id'], time() + 3600);
$_COOKIE['sf_qui'] = $crm;
verifier('session : le compte connecté', \SuiviFranchise\sf_qui_verifie(), ['nom' => 'Olivia Martin', 'fonction' => 'Ouvertures']);
verifier('session : la signature', \SuiviFranchise\sf_par(), 'Olivia Martin · Ouvertures');

// Une session fausse : le cookie reprend.
$_COOKIE['erp_s'] = '1.' . str_repeat('0', 48);
verifier('session fausse : le cookie', \SuiviFranchise\sf_qui_verifie(), ['nom' => 'Pierre', 'fonction' => 'Recrutement & développement']);

if ($echecs) { fwrite(STDERR, "ÉCHECS :\n- " . implode("\n- ", $echecs) . "\n"); exit(1); }
echo "OK — qui signe dans le suivi (4 vérifications)\n";
