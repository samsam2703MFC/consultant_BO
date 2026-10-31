<?php
declare(strict_types=1);

/**
 * Relecture OpenStreetMap de l'Étude de faisabilité (Scouting) : le cache
 * partagé `ceo_scouting_tile`, neuf secteurs de commerces (0 à 8) et leur
 * zoning d'activité (100 à 108).
 *
 * C'est le cron hebdomadaire du BO consultant (bin/scouting_refresh.php,
 * /etc/cron.d/cockpit-scouting), venu avec l'écran le 31/10/2026. Envoyé au
 * serveur par le workflow « Scouting — relecture OpenStreetMap » (stdin, aucun
 * fichier déposé) : chaque dimanche, et à la main (Actions → Run workflow).
 *
 *   php -f /dev/stdin                  commerces : secteurs absents ou relus il y a plus de six jours
 *   php -f /dev/stdin -- --zoning      le zoning d'activité, même règle
 *   php -f /dev/stdin -- --tout        les commerces, puis le zoning
 *   php -f /dev/stdin -- --force       quel que soit leur âge (avec --zoning ou --tout au besoin)
 *   php -f /dev/stdin -- 2 5           seulement ces secteurs (0 à 8), quel que soit leur âge
 *
 * Interroger Overpass prend une à trois minutes par secteur : personne ne doit
 * l'attendre à l'ouverture de l'écran. Le zoning a sa propre requête et ses
 * propres secteurs : il passe après les commerces, et son échec ne touche à
 * rien d'autre. Le code est celui du CRM tel que déployé (lib/scouting/osm.php,
 * la connexion de db.php) : la même écriture que POST /scouting/refresh/{n}.
 * Un verrou MySQL empêche deux relectures simultanées.
 */

$api = getenv('CRM_API') ?: '/var/www/crm/public/api';
if (!is_file($api . '/db.php') || !is_file($api . '/lib/scouting/socle.php')) {
    fwrite(STDERR, "CRM introuvable dans $api (db.php, lib/scouting/socle.php)\n");
    exit(1);
}
require $api . '/db.php';
require $api . '/lib/scouting/socle.php';

// db() du CRM sort par un simple `exit` (code 0) quand la base ne répond pas :
// le workflow passerait au vert sans avoir rien relu. Toute sortie avant la
// fin prévue est donc un échec.
$fini = false;
register_shutdown_function(static function () use (&$fini): void { if (!$fini) { exit(1); } });

@ini_set('memory_limit', '512M');
set_time_limit(0);

$args   = array_slice($argv ?? [], 1);
$force  = in_array('--force', $args, true);
$tout   = in_array('--tout', $args, true);
$zoning = in_array('--zoning', $args, true);
$only   = array_values(array_map('intval', array_filter($args, static fn ($a) => ctype_digit((string) $a))));
foreach ($only as $i) {
    if (!isset(ScoutingOsm::SECTEURS[$i])) { fwrite(STDERR, "secteur inconnu : $i (0 à 8)\n"); exit(1); }
}

$dire = static function (string $m): void { fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] ' . $m . "\n"); };

// Le verrou vit dans MySQL : il tient quelle que soit la machine qui relit,
// et tombe tout seul si la connexion se ferme.
$verrou = Db::row("SELECT GET_LOCK('crm_scouting_relecture', 0) AS ok");
if ((int) ($verrou['ok'] ?? 0) !== 1) {
    $dire('une relecture est déjà en cours — rien à faire');
    $fini = true;
    exit(0);
}

$ages = ScoutingOsm::ages();
$maintenant = time();

/** Les secteurs à relire d'une passe : absents ou vieux de six jours, sauf --force ou liste explicite. */
$cibles = static function (int $base) use ($ages, $maintenant, $force, $only): array {
    $out = [];
    foreach (ScoutingOsm::SECTEURS as $i => [$bbox, $label]) {
        if ($only !== [] && !in_array($i, $only, true)) { continue; }
        $age = $ages[$base + $i] ?? 0;
        if (!$force && $only === [] && $age > 0 && ($maintenant - $age) < ScoutingOsm::FRAICHEUR_S) { continue; }
        $out[] = $i;
    }
    return $out;
};

/** Une passe : les commerces (base 0) ou le zoning (base 100). Rend le nombre d'échecs. */
$passe = static function (bool $estZoning) use ($cibles, $dire, $force): int {
    $nom = $estZoning ? 'zoning' : 'commerces';
    $liste = $cibles($estZoning ? ScoutingOsm::ZONING_BASE : 0);
    if ($liste === []) {
        $dire($nom . ' : cache complet et récent, aucun secteur de plus de six jours — rien à relire');
        return 0;
    }
    $dire($nom . ' : relecture de ' . count($liste) . ' secteur(s) : ' . implode(', ', $liste) . ($force ? ' (forcée)' : ''));
    $echecs = 0;
    foreach ($liste as $i) {
        $label = ScoutingOsm::SECTEURS[$i][1];
        $t0 = microtime(true);
        $d = $estZoning ? ScoutingOsm::rafraichirZoning($i) : ScoutingOsm::rafraichir($i);
        $duree = round(microtime(true) - $t0);
        if ($d === null) {
            $echecs++;
            $dire(sprintf('  %s %d (%s) : ÉCHEC après %d s — %s', $estZoning ? 'zoning' : 'secteur', $i, $label, $duree, ScoutingOsm::$lastError ?? 'sans détail'));
            continue;
        }
        $dire($estZoning
            ? sprintf('  zoning %d (%s) : %d zones d\'activité — %d s', $i, $label, count($d['z']), $duree)
            : sprintf('  secteur %d (%s) : %d communes, %d commerces, %d lieux — %d s', $i, $label, count($d['c']), count($d['b']), count($d['p']), $duree));
        unset($d);
    }
    $dire($echecs === 0 ? $nom . ' : terminé, tout est en cache' : $nom . ' : terminé avec ' . $echecs . ' échec(s) — le prochain passage réessaiera');
    return $echecs;
};

$echecs = 0;
if ($tout || !$zoning) { $echecs += $passe(false); }
if ($tout || $zoning)  { $echecs += $passe(true); }
Db::row("SELECT RELEASE_LOCK('crm_scouting_relecture')");
$fini = true;
exit($echecs === 0 ? 0 : 1);
