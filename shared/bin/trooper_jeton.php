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

if (($refus = trooperJetonRemplacementRefuse(erpCle('trooper_jeton_service'), array_slice($argv, 1))) !== null) {
    fwrite(STDERR, $refus . "\n");
    exit(1);
}
$jeton = bin2hex(random_bytes(24));
erpCleEcrire('trooper_jeton_service', $jeton, true, 'Trooper');
// erpCleEcrire ne lève rien : le jeton n'est affiché que s'il se relit tel quel dans erp_cles.
if (!hash_equals($jeton, erpCle('trooper_jeton_service'))) {
    fwrite(STDERR, "Le jeton n'a pas pu être rangé dans erp_cles : l'ancien reste, rien n'est affiché.\n");
    exit(1);
}
echo "Jeton de service de Trooper (à reporter maintenant, il ne sera plus affiché) :\n$jeton\n";
exit(0);
