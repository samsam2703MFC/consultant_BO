#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Le premier administrateur de la connexion commune (12/12/2026, src/connexion.php) : un compte de la matrice des accès,
 * tous les portails cochés, administrateur — seulement si aucun administrateur actif n'existe encore. Ensuite, tout se
 * règle dans la matrice (/connexion/comptes/). Autre voie : l'ancien mot de passe du siège ouvre aussi la matrice.
 *
 *   php shared/bin/connexion_admin.php "+32 470 12 34 56" "Prénom Nom"
 *   … --force        même si un administrateur existe déjà (secours : plus personne ne peut entrer)
 *   php shared/bin/connexion_admin.php --debloquer   rétablit les anciennes connexions (telephone_seule = 0) : le mot de
 *                    passe du siège et celui du CRM marchent de nouveau, par exemple quand les SMS ne partent plus.
 */

require __DIR__ . '/../src/Db.php';
require __DIR__ . '/../src/erp_connexion.php';

$args = array_values(array_filter(array_slice($argv, 1), static fn ($a) => !str_starts_with($a, '--')));
$force = in_array('--force', $argv, true);
if (in_array('--debloquer', $argv, true)) {
    $pdo = Db::pdo();
    erpc_reglage_ecrire($pdo, 'telephone_seule', '0', 'connexion_admin.php');
    echo "Anciennes connexions rétablies (mot de passe du siège, e-mail du CRM).\n";
    exit(0);
}
[$tel, $nom] = [erpc_telephone((string) ($args[0] ?? '')), trim((string) ($args[1] ?? ''))];
if ($tel === '' || $nom === '') { fwrite(STDERR, "Usage : php shared/bin/connexion_admin.php <mobile> \"<Prénom Nom>\"\n"); exit(2); }
$pdo = Db::pdo();
erpc_schema($pdo);
if (erpc_fermeture($pdo) && !$force) { fwrite(STDERR, "Un administrateur actif existe déjà : ajoutez les comptes dans la matrice (/connexion/comptes/), ou --force.\n"); exit(1); }
$c = erpc_compte_par_tel($pdo, $tel);
$tous = implode(',', ERPC_PORTAILS);
if ($c) {
    $pdo->prepare('UPDATE erp_comptes SET nom = ?, portails = ?, admin = 1, actif = 1, maj_le = ?, maj_par = ? WHERE id = ?')
        ->execute([$nom, $tous, erpc_maintenant(), 'connexion_admin.php', $c['id']]);
} else {
    $pdo->prepare('INSERT INTO erp_comptes (nom, telephone, email, portails, admin, actif, cree_le, cree_par, maj_le, maj_par) VALUES (?, ?, \'\', ?, 1, 1, ?, ?, ?, ?)')
        ->execute([$nom, $tel, $tous, erpc_maintenant(), 'connexion_admin.php', erpc_maintenant(), 'connexion_admin.php']);
}
echo "Administrateur : $nom ($tel), tous les portails. Connexion : /connexion/ (SMS).\n";
