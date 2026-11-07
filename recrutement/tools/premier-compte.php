<?php
declare(strict_types=1);

/*
 * Premier compte administrateur d'une base NEUVE (audit du 7 nov. 2026, lot 3) : les anciens fichiers
 * SQL semaient un compte avec un mot de passe connu ; le schéma de référence (app/db/schema-reference.sql)
 * ne sème rien. Ce script crée UN administrateur et affiche son mot de passe tiré au hasard — seulement
 * si la table crm_users est VIDE (refus sinon : une base en service ne se touche pas ici).
 *
 *   php tools/premier-compte.php <e-mail> "<Prénom Nom>"
 * Base : config.local.php du CRM (CRM_CONFIG pour un autre chemin), sinon DB_HOST / DB_PORT / DB_NAME /
 * DB_USER / DB_PASS (le conteneur docker-compose).
 */

[$email, $nom] = [strtolower(trim((string) ($argv[1] ?? ''))), trim((string) ($argv[2] ?? ''))];
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $nom === '') { fwrite(STDERR, "Usage : php tools/premier-compte.php <e-mail> \"<Prénom Nom>\"\n"); exit(2); }

$cfg = @include (getenv('CRM_CONFIG') ?: '/var/www/crm/public/api/config.local.php');
$d = is_array($cfg) ? ($cfg['db'] ?? $cfg) : [];
$d = [
    'host' => $d['host'] ?? (getenv('DB_HOST') ?: '127.0.0.1'), 'port' => $d['port'] ?? (getenv('DB_PORT') ?: '3306'),
    'name' => $d['name'] ?? (getenv('DB_NAME') ?: ''), 'user' => $d['user'] ?? (getenv('DB_USER') ?: 'root'), 'pass' => $d['pass'] ?? (getenv('DB_PASS') ?: ''),
];
if ($d['name'] === '') { fwrite(STDERR, "Base inconnue : config.local.php ou DB_NAME.\n"); exit(1); }
$pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $d['host'], $d['port'], $d['name']), (string) $d['user'], (string) $d['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ((int) $pdo->query('SELECT COUNT(*) FROM crm_users')->fetchColumn() > 0) { fwrite(STDERR, "crm_users n'est pas vide : rien n'est créé (les comptes se gèrent dans Paramètres › Équipe).\n"); exit(1); }
$mdp = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'kM'), '=');
$pdo->prepare("INSERT INTO crm_users (email, password_hash, name, role, active) VALUES (?, ?, ?, 'admin', 1)")
    ->execute([$email, password_hash($mdp, PASSWORD_BCRYPT), mb_substr($nom, 0, 160)]);
echo "Administrateur créé : $email\nMot de passe (à changer à la première connexion) : $mdp\n";
