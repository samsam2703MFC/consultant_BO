<?php
declare(strict_types=1);

// Le suivi franchisé (countdown, formation, examen, guides) quitte le CRM (12/12/2026) : ses tables crm_cdn_*, crm_fmt_*,
// crm_exam_*, crm_gd_* prennent le préfixe for_ (registre : shared/src/reorg_tables.php, groupe SF). Le CRM tourne encore
// dessus jusqu'à sa bascule : chaque ancien nom redevient donc une VUE sur la nouvelle table (lecture, INSERT … ON DUPLICATE
// KEY UPDATE, CREATE TABLE IF NOT EXISTS, SHOW COLUMNS passent à travers). Rejouable : rien de neuf au second passage.
// Une table absente (base sans CRM) est passée et dite dans le bilan.
require_once __DIR__ . '/../../src/reorg_tables.php';

/** Les noms de la base : [nom => 'BASE TABLE' | 'VIEW']. */
$lire = static function (): array {
    $o = [];
    foreach (Db::rows('SELECT table_name AS t, table_type AS y FROM information_schema.tables WHERE table_schema = DATABASE()') as $r) { $o[$r['t']] = $r['y']; }
    return $o;
};

return [
    'quoi' => 'Suivi franchisé : tables crm_ → for_, vues de compatibilité sous les anciens noms',
    'up' => static function () use ($lire): array {
        $bilan = migrationRenommer(REORG_TABLES['SF']);
        $objets = $lire();
        $bilan['vues'] = [];
        foreach (REORG_TABLES['SF'] as $a => $n) {
            if (($objets[$n] ?? '') !== 'BASE TABLE' || isset($objets[$a])) { continue; }   // rien à lire / déjà une vue
            Db::exec("CREATE VIEW `$a` AS SELECT * FROM `$n`");
            $bilan['vues'][] = $a;
        }
        return $bilan;
    },
    'down' => static function () use ($lire): array {
        $objets = $lire();
        // Un ancien nom tenu par une VRAIE table alors que le nouveau existe : le retour arrière échouerait. On le dit AVANT
        // de retirer la moindre vue, pour que le CRM ne reste jamais sans elles.
        $conflits = [];
        foreach (REORG_TABLES['SF'] as $a => $n) {
            if (($objets[$a] ?? '') === 'BASE TABLE' && ($objets[$n] ?? '') === 'BASE TABLE') { $conflits[] = "$a et $n existent tous les deux"; }
        }
        if ($conflits) { return ['conflits' => $conflits, 'vues_retirees' => [], 'renommees' => []]; }
        $retirees = [];
        foreach (array_keys(REORG_TABLES['SF']) as $a) {
            if (($objets[$a] ?? '') === 'VIEW') { Db::exec("DROP VIEW `$a`"); $retirees[] = $a; }
        }
        $bilan = migrationRendre(REORG_TABLES['SF']);
        $bilan['vues_retirees'] = $retirees;
        return $bilan;
    },
];
