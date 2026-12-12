<?php
// Changer le numéro d'un compte de la matrice (12/12/2026, Sam : son compte portait +48 728…, son mobile est +48 725…),
// envoyé par l'action « Connexion commune — administrateur » (action numero, stdin, depuis le dossier du cockpit déployé) :
//   php -- <ancien mobile> <nouveau mobile> < shared/tools/connexion_numero.php
// Le compte de l'ancien numéro prend le nouveau ; refus si aucun compte n'a l'ancien ou si un autre a déjà le nouveau. Ses
// codes de connexion en cours sont retirés. Aucun numéro complet n'est affiché.
declare(strict_types=1);
require 'shared/src/Db.php';
require 'shared/src/erp_connexion.php';
$pdo = Db::pdo();
erpc_schema($pdo);
$masque = static fn (string $t): string => strlen($t) > 6 ? substr($t, 0, 4) . str_repeat('•', strlen($t) - 6) . substr($t, -2) : '••';
[$ancien, $nouveau] = [erpc_telephone((string) ($argv[1] ?? '')), erpc_telephone((string) ($argv[2] ?? ''))];
if ($ancien === '' || $nouveau === '') { fwrite(STDERR, "Numéros illisibles.\n"); exit(2); }
$c = erpc_compte_par_tel($pdo, $ancien);
if (!$c) { fwrite(STDERR, 'Aucun compte au numéro ' . $masque($ancien) . ".\n"); exit(1); }
if (erpc_compte_par_tel($pdo, $nouveau)) { fwrite(STDERR, 'Un compte porte déjà le numéro ' . $masque($nouveau) . ".\n"); exit(1); }
$pdo->prepare('UPDATE erp_comptes SET telephone = ?, maj_le = ?, maj_par = ? WHERE id = ?')
    ->execute([$nouveau, erpc_maintenant(), 'connexion_numero.php', $c['id']]);
$pdo->prepare('DELETE FROM erp_connexion_codes WHERE compte_id = ? AND utilise_le IS NULL')->execute([$c['id']]);
echo 'Numéro changé : ' . $c['nom'] . ' · ' . $masque($ancien) . ' → ' . $masque($nouveau) . "\n";
