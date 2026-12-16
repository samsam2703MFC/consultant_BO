#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tire le jeton de service de Trooper (04/12/2026, lot 1 du socle Trooper) : 48 caractères (bin2hex(random_bytes(24))),
 * rangés dans erp_cles sous `trooper_jeton_service` (clé commune, secrète, intégration « Trooper ») par erpCleEcrire,
 * puis affichés UNE fois sur le terminal du serveur, à reporter dans la configuration de Trooper (il les présente dans
 * l'en-tête X-Trooper-Jeton, shared/src/trooper_service.php). Jamais journalisé, jamais réaffiché.
 *
 *   php shared/bin/trooper_jeton.php                 le premier jeton (refusé si un jeton est déjà rangé)
 *   php shared/bin/trooper_jeton.php --remplacer     un nouveau jeton à la place de l'ancien
 *   php shared/bin/trooper_jeton.php --bureaux       le jeton Bureaux (12/12/2026, clé `trooper_jeton_bureaux`, intégration
 *                                                    « Trooper Bureaux ») ; avec --remplacer s'il en existe un. Jamais égal
 *                                                    au jeton de Trooper : tiré au hasard, et refusé s'il l'égalait.
 *
 * Un jeton déjà rangé n'est remplacé qu'avec --remplacer (R32) : le remplacer coupe Trooper du cockpit, du Marketing et
 * du Social d'un coup (les trois API lisent cette clé), jusqu'à ce que le nouveau soit dans sa configuration ; l'ancien
 * ne vaut plus rien. Utilise la connexion de l'application (shared/config/config.php, sinon COCKPIT_DB_*). Sortie 0 si
 * le jeton est rangé (relu dans erp_cles) ; 1 sinon (refusé sans --remplacer, ou pas rangé), et alors rien n'est
 * affiché : l'ancien jeton reste.
 */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/erp_cles.php';
require_once __DIR__ . '/../src/trooper_service.php';

$args = array_slice($argv, 1);
if (trooperJetonArgs($args) === null) {   // un argument inconnu ou répété (--bureau…) : rien n'est touché, erp_cles pas lue
    fwrite(STDERR, "Usage : php shared/bin/trooper_jeton.php [--bureaux] [--remplacer]   (chaque option au plus une fois, aucun autre argument)\n");
    exit(2);
}
$bureaux = in_array('--bureaux', $args, true);
$cle = $bureaux ? 'trooper_jeton_bureaux' : 'trooper_jeton_service';
if (($refus = trooperJetonRemplacementRefuse(erpCle($cle), $args, $cle)) !== null) {
    fwrite(STDERR, $refus . "\n");
    exit(1);
}
$jeton = bin2hex(random_bytes(24));
if ($bureaux && hash_equals(erpCle('trooper_jeton_service'), $jeton)) {   // improbable, mais deux jetons égaux n'ouvriraient rien de plus
    fwrite(STDERR, "Le jeton tiré égale celui de Trooper : refusé, rien n'est changé. Relancer la commande.\n");
    exit(1);
}
erpCleEcrire($cle, $jeton, true, $bureaux ? 'Trooper Bureaux' : 'Trooper');
// erpCleEcrire ne lève rien : le jeton n'est affiché que s'il se relit tel quel dans erp_cles.
if (!hash_equals($jeton, erpCle($cle))) {
    fwrite(STDERR, "Le jeton n'a pas pu être rangé dans erp_cles : l'ancien reste, rien n'est affiché.\n");
    exit(1);
}
echo ($bureaux ? "Jeton Bureaux de Trooper" : "Jeton de service de Trooper") . " (à reporter maintenant, il ne sera plus affiché) :\n$jeton\n";
exit(0);
