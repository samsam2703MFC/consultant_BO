<?php

declare(strict_types=1);

/**
 * Mesure les vidéos déjà déposées : leur taille et leur durée (01/01/2027, lot 3).
 *
 * Jusqu'au 01/01/2027 le serveur ne lisait que les images (« le serveur n'a pas de quoi lire une
 * vidéo ») : la fiche d'une vidéo affichait « taille inconnue », et rien ne disait sa durée. On ne
 * choisit pas un instant dans un film dont on ignore la durée. `MediaStore::videoInfo()` lit
 * maintenant les boîtes ISO du fichier ; ce script les relit pour les vidéos d'avant.
 *
 * Il ne touche QUE `width`, `height` et `duration_ms`, et seulement là où elles manquent : ni
 * étiquette, ni nom, ni fichier. Une vidéo qu'il ne sait pas lire (WebM, fichier absent) est laissée
 * telle quelle et comptée à part — rien n'est deviné.
 *
 * Usage, depuis la racine du déploiement (`/var/www/html/marketing`) :
 *   php api/bin/mesurer-videos.php [--essai] [--limite=N]
 *
 * Codes de sortie : 0 tout s'est bien passé ; 1 configuration absente.
 */

use Marketing\Support\Database;
use Marketing\Support\ImageStore;
use Marketing\Support\MediaStore;

$racines = array_filter([
    getenv('MAR_API_DIR') ?: null,
    is_file(dirname(__DIR__) . '/src/autoload.php') ? dirname(__DIR__) : null,
    getcwd() . '/api',
    getcwd(),
]);
$api = null;
foreach ($racines as $r) {
    if (is_file($r . '/src/autoload.php')) {
        $api = $r;
        break;
    }
}
if ($api === null) {
    fwrite(STDOUT, "ÉCHEC : api/src/autoload.php introuvable (MAR_API_DIR, ou lancer depuis la racine du déploiement).\n");
    exit(1);
}
require $api . '/src/autoload.php';

$opts   = getopt('', ['essai', 'limite:']);
$essai  = isset($opts['essai']);
$limite = max(1, (int) ($opts['limite'] ?? 2000));

$pdo = Database::connection();
$lignes = $pdo->query(
    'SELECT id, name, file_path FROM mar_media
      WHERE kind = \'video\' AND (width IS NULL OR height IS NULL OR duration_ms IS NULL)
      ORDER BY id LIMIT ' . $limite
)->fetchAll();

if ($lignes === []) {
    fwrite(STDOUT, "Rien à mesurer : toutes les vidéos de la médiathèque portent déjà leur taille et leur durée.\n");
    exit(0);
}

$racine = rtrim(ImageStore::directory(), '/');
$dossier = ImageStore::folder();
$mesurees = $illisibles = $absentes = 0;

$ecrire = $pdo->prepare('UPDATE mar_media SET width = :w, height = :h, duration_ms = :d WHERE id = :id');

foreach ($lignes as $ligne) {
    $chemin = (string) $ligne['file_path'];
    // `file_path` est relatif au dossier public des envois ; `ImageStore::folder()` en est le préfixe.
    $relatif = str_starts_with($chemin, $dossier . '/') ? substr($chemin, strlen($dossier) + 1) : $chemin;
    $fichier = $racine . '/' . ltrim($relatif, '/');

    if (!is_file($fichier)) {
        // Une copie de TF Buddy n'a pas de fichier ici : c'est normal, ce n'est pas une erreur.
        $absentes++;
        fwrite(STDOUT, sprintf("  · %-5d %-40s fichier absent ici\n", (int) $ligne['id'], mb_substr((string) $ligne['name'], 0, 40)));
        continue;
    }

    $info = MediaStore::videoInfo((string) file_get_contents($fichier));
    if ($info['width'] === null && $info['duration_ms'] === null) {
        $illisibles++;
        fwrite(STDOUT, sprintf("  · %-5d %-40s conteneur non lu (WebM ?)\n", (int) $ligne['id'], mb_substr((string) $ligne['name'], 0, 40)));
        continue;
    }

    $mesurees++;
    fwrite(STDOUT, sprintf(
        "  ✓ %-5d %-40s %s × %s, %s\n",
        (int) $ligne['id'],
        mb_substr((string) $ligne['name'], 0, 40),
        $info['width'] ?? '?',
        $info['height'] ?? '?',
        $info['duration_ms'] !== null ? number_format($info['duration_ms'] / 1000, 1, ',', ' ') . ' s' : 'durée inconnue'
    ));
    if (!$essai) {
        $ecrire->execute(['w' => $info['width'], 'h' => $info['height'], 'd' => $info['duration_ms'], 'id' => (int) $ligne['id']]);
    }
}

fwrite(STDOUT, sprintf(
    "\n%d mesurée(s)%s, %d non lue(s), %d sans fichier ici.\n",
    $mesurees,
    $essai ? ' (essai : rien n\'est écrit)' : '',
    $illisibles,
    $absentes
));
exit(0);
