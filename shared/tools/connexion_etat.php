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

// Les derniers SMS de connexion demandés (12/12/2026 : « je n'ai pas reçu le SMS ») : code créé, essais, utilisé ou non.
echo "\nDerniers codes de connexion :\n";
foreach ($pdo->query('SELECT c.cree_le, c.essais, c.utilise_le, c.expire, a.nom FROM erp_connexion_codes c LEFT JOIN erp_comptes a ON a.id = c.compte_id ORDER BY c.id DESC LIMIT 8')->fetchAll() as $c) {
    echo sprintf("  %s · %s · essais %d · %s\n", $c['cree_le'] ?: '?', $c['nom'] ?: '(compte inconnu)', (int) $c['essais'],
        $c['utilise_le'] ? 'utilisé le ' . $c['utilise_le'] : (time() > (int) $c['expire'] ? 'expiré' : 'en cours'));
}
$n = $pdo->query('SELECT COUNT(*) FROM erp_connexion_essais WHERE quand > ' . (time() - 86400))->fetchColumn();
echo "Demandes comptées ces 24 h : $n\n";
// Ce que le serveur a écrit au journal sur la connexion et les SMS (chiffres longs masqués).
echo "\nJournal (connexion, SMS) :\n";
$vus = 0;
foreach (array_merge(glob('/var/log/apache2/*error*.log') ?: [], glob('/var/log/php*.log') ?: []) as $f) {
    $lignes = @file($f, FILE_IGNORE_NEW_LINES) ?: [];
    foreach (array_slice($lignes, -20000) as $l) {
        if (!preg_match('/connexion :|sms-connexion|SMSAPI|smsapi|sms_api/i', $l)) { continue; }
        echo '  ' . basename($f) . ' : ' . substr((string) preg_replace('/\d{6,}/', '••••', $l), 0, 300) . "\n";
        $vus++;
    }
}
if (!$vus) { echo "  (rien)\n"; }
// Les numéros demandés ces 24 h, masqués (l'indicatif et les deux derniers chiffres), comparés aux comptes.
$tels = array_column($pdo->query('SELECT telephone FROM erp_comptes')->fetchAll(), 'telephone');
foreach ($pdo->query("SELECT cle, COUNT(*) n, MAX(quand) q FROM erp_connexion_essais WHERE cle LIKE 't:%' AND quand > " . (time() - 86400) . ' GROUP BY cle')->fetchAll() as $e) {
    $t = substr(explode('|', (string) $e['cle'])[0], 2);
    echo sprintf("  numéro demandé %s · %d fois · dernière %s · %s\n", $masque($t), (int) $e['n'], date('H:i', (int) $e['q']),
        in_array($t, $tels, true) ? 'a un compte' : 'AUCUN compte à ce numéro');
}
// Un numéro demandé de même longueur qu'un compte : à quelles positions il diffère (rien d'autre n'est montré).
foreach ($pdo->query("SELECT DISTINCT SUBSTRING_INDEX(SUBSTRING(cle, 3), '|', 1) t FROM erp_connexion_essais WHERE cle LIKE 't:%' AND quand > " . (time() - 86400))->fetchAll() as $e) {
    foreach ($tels as $c) {
        if ($e['t'] === $c || strlen($e['t']) !== strlen($c)) { continue; }
        $pos = [];
        for ($i = 0; $i < strlen($c); $i++) { if ($e['t'][$i] !== $c[$i]) { $pos[] = ($i + 1) . ' (compte ' . $c[$i] . ', demandé ' . $e['t'][$i] . ')'; } }
        if (count($pos) <= 2) { echo '  écart avec le compte ' . $masque($c) . ' : caractère ' . implode(', ', $pos) . "\n"; }
    }
}
