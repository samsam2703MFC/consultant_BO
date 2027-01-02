<?php
declare(strict_types=1);
/**
 * Alerte « Apache est tombé » (02/01/2027) : une notification aux abonnés « admin » du cockpit et une
 * ligne au journal, au plus une fois par heure.
 *
 *   php bin/apache_alerte.php <état trouvé> <ce qui a été fait>
 *
 * Appelé par bin/apache_veille.sh --alerte. Le 02/01/2027, le disque plein a tué apache2 à 04:52 : le
 * site est resté mort 2 h 20 et personne n'a rien su. Une relance réussie se dit aussi — sans quoi une
 * panne qui se répare toute seule toutes les nuits resterait invisible.
 *
 * Une heure et non six (bin/disque_alerte.php) : le disque qui se remplit laisse du temps, un site à
 * terre n'en laisse pas.
 */
require __DIR__ . '/../src/Db.php';
require __DIR__ . '/../src/endpoints.php';
require __DIR__ . '/../src/writes.php';
require __DIR__ . '/../src/push.php';

$etat = trim((string) ($argv[1] ?? 'inconnu'));
$fait = trim((string) ($argv[2] ?? ''));
$dire = static function (string $m): void { fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] ' . $m . "\n"); };

try {
    $dernier = (int) setting('apacheAlerteLe', 0);
    if ($dernier > time() - 3600) { $dire('alerte déjà envoyée il y a moins d’une heure.'); exit(0); }
    $titre = $fait === 'relancé' ? 'Serveur : Apache était tombé, il est relancé' : 'Serveur : Apache est tombé';
    $corps = 'Le service était « ' . $etat . ' » : ' . ($fait !== '' ? $fait : 'aucune action') . '.'
        . ($fait === 'relancé' ? ' Le site répond de nouveau.' : ' Le site ne répond pas.')
        . ' Cause la plus fréquente : le disque plein (docs/DEPLOIEMENT.md › Disque plein).';
    $r = pushDiffuser('admin', ['titre' => $titre, 'corps' => $corps, 'url' => '#/resultat', 'tag' => 'apache-tombe']);
    journalAdd('Serveur', 'Apache', null, $titre . ' — ' . $corps);
    Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['apacheAlerteLe', json_encode(time())]);
    $dire('alerte envoyée : ' . $r['envoyes'] . ' / ' . $r['abonnements'] . ' abonnement(s) admin.');
} catch (Throwable $e) {
    $dire('alerte impossible : ' . $e->getMessage());
    exit(1);
}
