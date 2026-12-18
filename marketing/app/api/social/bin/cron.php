<?php
declare(strict_types=1);

/**
 * Le cron du module (posé par bin/deploy.sh dans /etc/cron.d/social) :
 *
 *   * * * * *   php bin/cron.php queue      la file de publication (posts échus)
 *   0-59/5 * * * * php bin/cron.php repost  repost automatique : nouvelles publications de la Page de la marque, validations échues
 *   7 * * * *   php bin/cron.php sync       pubs (statut, dépense, dark posts), leads, résultats, grille Instagram, commentaires des dark posts et des Pages, messages privés Instagram, avis Google (tables du BO ; synchro Google 1×/jour)
 *   40 6 * * *  php bin/cron.php conn       contrôle des connexions Meta
 *   37 * * * *  php bin/cron.php ids        identifiants Meta par boutique relus dans le portefeuille (selon la fréquence choisie)
 *   20 5 * * *  php bin/cron.php audit      audit des routes de l'API TFBuddy
 *   12 * * * *  php bin/cron.php hors       posts publiés hors module sur les Pages des boutiques : guet, retraits échus (si allumé), fil et e-mail
 *   * * * *     php bin/cron.php verif      vérification des posts par le community manager : missions en attente, passe de la semaine à son heure
 *   * * * * *   php bin/cron.php cm         publications du community manager : validations expirées, relevés J+1 / J+7 (src/cmpublication.php) ;
 *                                             vidéos des posts animés (src/anime.php)
 *
 * Un verrou par tâche : une exécution longue n'en chevauche pas une autre.
 */
require __DIR__ . '/../src/api.php';

$tache = $argv[1] ?? 'queue';
$verrou = fopen(sys_get_temp_dir() . '/social-cron-' . preg_replace('/\W/', '', $tache) . '.lock', 'c');
if ($verrou === false || !flock($verrou, LOCK_EX | LOCK_NB)) { exit(0); }

try {
    socInstall();
    $r = match ($tache) {
        // La file de publication, puis les pubs des posts de « Avec Trooper » (src/pubposts.php) : lancées à la publication, ou rendues.
        'queue' => ['publies' => count(socRunQueue())] + socPubPostsSuivre(),
        'repost' => socRepostGuet(),
        'sync'  => ['campagnes' => Meta::configured() ? socCampagnesMetaImporter(false)['total'] : 0, 'ads' => socAdsSync(), 'leads' => socLeadsSync(), 'results' => socResultsSync(), 'instagram' => socIgMediaSync(), 'commentaires' => socDarkCommentsSync(), 'pages' => socCommentairesSync()['lus'], 'messages' => socMessagesSync()['lus'], 'googleAuto' => socGoogleSynchroAuto(), 'google' => socGoogleAvisSync()['lus'], 'googleFiches' => socGbpAvisSync()['lus'], 'classes' => socCommentairesAnalyser()['classes'], 'bilan' => count(socBilan(true)['lignes']),
            // Le mois, le trimestre et l'année : recalculés seulement quand leur garde est passée.
            'bilans' => array_map(static fn ($p) => count(socBilan(false, $p)['lignes']), ['mois' => 'mois', 'trimestre' => 'trimestre', 'annee' => 'annee'])],
        'conn'  => ['boutiques' => count(socTestConnexions())],
        'ids'   => socIdsAuto(),
        'audit' => socAuditRun(),
        'hors'  => socHmCron(),
        'verif' => socVerifTraiter() + ['passe' => socVerifPasseSiDue()],
        'cm'    => ['expirees' => socCmPubExpirer(), 'releves' => socCmPubReleves(), 'animations' => socAnimeCron()],
        default => throw new InvalidArgumentException('tâche inconnue : ' . $tache . ' (queue | repost | sync | conn | ids | audit | hors | verif | cm)'),
    };
    if (!in_array($tache, ['queue', 'repost', 'verif', 'cm'], true) || ($r['expirees'] ?? 0) > 0 || ($r['releves'] ?? 0) > 0 || ($r['animations']['pretes'] ?? 0) > 0 || ($r['publies'] ?? 0) > 0 || ($r['faites'] ?? 0) > 0 || ($r['passe'] ?? null) !== null || ($r['lancees'] ?? 0) > 0 || ($r['rendues'] ?? 0) > 0 || ($r['nouveaux'] ?? 0) > 0 || !empty($r['erreur'])) {
        echo date('Y-m-d H:i:s') . ' ' . $tache . ' ' . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, date('Y-m-d H:i:s') . ' ' . $tache . ' ERREUR ' . $e->getMessage() . "\n");
    exit(1);
}
