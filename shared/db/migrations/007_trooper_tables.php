<?php
declare(strict_types=1);

// Le rangement de Trooper (29/11/2026, Sam : « toutes les tables de la suite sont ai_tro_ ») : ses 13 tables passent
// de troop_ à ai_tro_ (registre : shared/src/reorg_tables.php, groupe TRO). Un seul RENAME TABLE, données gardées,
// lignes comptées avant et après. Si Troop est passé avant (trooper/src/schema.php fait le même renommage), rien à faire.
require_once __DIR__ . '/../../src/reorg_tables.php';

return [
    'quoi' => 'Trooper : ses tables troop_ → ai_tro_',
    'up' => static fn (): array => migrationRenommer(REORG_TABLES['TRO']),
    'down' => static fn (): array => migrationRendre(REORG_TABLES['TRO']),
];
