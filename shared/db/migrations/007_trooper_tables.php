<?php
declare(strict_types=1);

// Le rangement de Trooper (29/11/2026, Sam : « toutes les tables de la suite sont ai_tro_ ») : ses 13 tables passent
// de troop_ à ai_tro_ (registre : shared/src/reorg_tables.php, groupe TRO). Un seul RENAME TABLE, données gardées,
// lignes comptées avant et après. Si Troop est passé avant (trooper/src/schema.php fait le même renommage), rien à faire.
// Course vue à la livraison du 29/11/2026 : le code est copié avant les migrations, une requête de Troop a renommé les
// tables PENDANT la migration (« troop_messages doesn't exist », rien de perdu). Alors on relit l'état et on recommence :
// au second passage, les tables sont « déjà » à leur nouveau nom.
require_once __DIR__ . '/../../src/reorg_tables.php';

return [
    'quoi' => 'Trooper : ses tables troop_ → ai_tro_',
    'up' => static function (): array {
        for ($essai = 1; ; $essai++) {
            try { return migrationRenommer(REORG_TABLES['TRO']); }
            catch (Throwable $e) {
                if ($essai >= 3 || !preg_match('/doesn.t exist|1146|already exists|1050/i', $e->getMessage())) throw $e;
                sleep(3);   // Troop finit son propre renommage
            }
        }
    },
    'down' => static fn (): array => migrationRendre(REORG_TABLES['TRO']),
];
