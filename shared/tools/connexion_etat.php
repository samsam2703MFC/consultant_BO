<?php
// État de la connexion commune sur le serveur (12/12/2026), en LECTURE seule : envoyé par l'action « Connexion commune —
// administrateur » (stdin, depuis le dossier du cockpit déployé). Aucun numéro complet, aucun secret n'est affiché.
declare(strict_types=1);
require 'shared/src/Db.php';
require 'shared/src/erp_cles.php';
require 'shared/src/erp_connexion.php';
$pdo = Db::pdo();
erpc_schema($pdo);
$masque = static fn (string $t): string => strlen($t) > 6 ? substr($t, 0, 4) . str_repeat('•', strlen($t) - 6) . substr($t, -2) : '••';
$rows = $pdo->query('SELECT nom, telephone, portails, admin, actif, derniere_connexion FROM erp_comptes ORDER BY admin DESC, nom')->fetchAll();
echo 'Comptes : ' . count($rows) . "\n";
foreach ($rows as $r) {
    echo sprintf("  %s %s · %s · %s%s · dernière connexion : %s\n", $r['admin'] ? '[admin]' : '       ', $r['nom'], $masque((string) $r['telephone']),
        $r['portails'] ?: '(aucun portail)', $r['actif'] ? '' : ' · DÉSACTIVÉ', $r['derniere_connexion'] ?: 'jamais');
}
echo 'Fermeture du siège : ' . (erpc_fermeture($pdo) ? 'active (un administrateur existe)' : 'inactive (aucun administrateur)') . "\n";
echo 'Anciennes connexions : ' . (erpc_telephone_seule($pdo) ? 'retirées' : 'encore acceptées') . "\n";
$pil = erpCle('pil_api_url');
echo 'Adresse du cockpit pour le lien du SMS (pil_api_url) : ' . (preg_match('#^https://#', $pil) ? $pil : 'ABSENTE — aucun SMS ne partira') . "\n";
$rec = erpCle('rec_api_url');
echo 'Adresse du CRM (rec_api_url) : ' . ($rec !== '' ? $rec : 'ABSENTE') . "\n";
echo 'Jeton de service : ' . (erpCle('erp_jeton_service') !== '' ? 'présent' : 'ABSENT — aucun SMS ne partira') . "\n";
