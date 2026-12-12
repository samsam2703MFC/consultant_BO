<?php
declare(strict_types=1);

// Le suivi franchisé (countdown, formation, examen, guides) quitte le CRM (12/12/2026) : ses tables crm_cdn_*, crm_fmt_*,
// crm_exam_*, crm_gd_* prennent le préfixe for_ (registre : shared/src/reorg_tables.php, groupe SF). Le CRM tourne encore
// dessus jusqu'à sa bascule : chaque ancien nom redevient donc une VUE sur la nouvelle table (lecture, INSERT … ON DUPLICATE
// KEY UPDATE, CREATE TABLE IF NOT EXISTS, SHOW COLUMNS passent à travers). Rejouable : rien de neuf au second passage.
// Une table absente (base sans CRM) est passée et dite dans le bilan.
//
// Règle tant que ces vues existent (jusqu'au plan 4) : une colonne ajoutée à une table for_* renommée doit être NULL ou avoir
// un DEFAULT (les vues sont « SELECT * » figées à leur création ; le CRM insère par elles sans connaître la colonne), et le CRM
// ne fait jamais d'ALTER sur les anciens noms.
//
// Garde-fous : (1) le droit CREATE VIEW est sondé AVANT de renommer — refusé, rien n'est renommé (le CRM ne reste jamais
// sans ses tables) ; (2) le CRM fait CREATE TABLE IF NOT EXISTS sur les anciens noms : s'il recrée une table VIDE à un ancien
// nom (entre le renommage et la vue, ou avant un rejeu), elle est retirée et la vue posée ; une telle table AVEC des lignes
// arrête tout et est nommée (jamais une donnée effacée) ; (3) à la fin, chaque paire est relue : ancien = VUE, nouveau = TABLE.
require_once __DIR__ . '/../../src/reorg_tables.php';

/** Les noms de la base : [nom => 'BASE TABLE' | 'VIEW']. */
$lire = static function (): array {
    $o = [];
    foreach (Db::rows('SELECT table_name AS t, table_type AS y FROM information_schema.tables WHERE table_schema = DATABASE()') as $r) { $o[$r['t']] = $r['y']; }
    return $o;
};

/** Le droit CREATE VIEW : null s'il est là, sinon la raison. Une vue d'essai est créée puis retirée. */
$sonde = static function (): ?string {
    if (defined('SF_TESTS') && isset($GLOBALS['SF_M008_SONDE']) && is_callable($GLOBALS['SF_M008_SONDE'])) { return ($GLOBALS['SF_M008_SONDE'])(); }
    $v = 'sf_sonde_vue_008';
    try {
        Db::exec("DROP VIEW IF EXISTS `$v`");
        Db::exec("CREATE VIEW `$v` AS SELECT 1 AS x");
        Db::exec("DROP VIEW `$v`");
        return null;
    } catch (Throwable $e) { return $e->getMessage(); }
};

/** Une table VIDE à un ancien nom, à côté de sa nouvelle : retirée (sa vue la remplace). Avec des lignes : on s'arrête. */
$retirerVide = static function (string $a, string $n, array &$bilan): void {
    $lignes = migrationLignes($a);
    if ($lignes > 0) { throw new RuntimeException("$a est une vraie table ($lignes lignes) à côté de $n : rien n’est effacé — à trancher à la main"); }
    Db::exec("DROP TABLE `$a`");
    $bilan['vides_retirees'][] = $a;
};

/** Pose les vues manquantes (deux tours : le CRM peut recréer une table entre-temps), puis relit chaque paire. */
$poserVues = static function (array &$bilan) use ($lire, $retirerVide): void {
    $erreurs = [];
    for ($tour = 0; $tour < 2; $tour++) {
        $o = $lire();
        $erreurs = [];
        foreach (REORG_TABLES['SF'] as $a => $n) {
            if (($o[$n] ?? '') !== 'BASE TABLE' || ($o[$a] ?? '') === 'VIEW') { continue; }
            if (($o[$a] ?? '') === 'BASE TABLE') { $retirerVide($a, $n, $bilan); }
            try { Db::exec("CREATE VIEW `$a` AS SELECT * FROM `$n`"); $bilan['vues'][] = $a; }
            catch (Throwable $e) { $erreurs[$a] = $e->getMessage(); }
        }
        if ($erreurs === []) { break; }
    }
    $o = $lire();
    $faux = [];
    foreach (REORG_TABLES['SF'] as $a => $n) {
        if (($o[$n] ?? '') === 'BASE TABLE' && ($o[$a] ?? '') !== 'VIEW') { $faux[] = "$a n’est pas une vue sur $n" . (isset($erreurs[$a]) ? ' (' . $erreurs[$a] . ')' : ''); }
    }
    if ($faux) { throw new RuntimeException('vues de compatibilité incomplètes : ' . implode(' ; ', $faux)); }
};

return [
    'quoi' => 'Suivi franchisé : tables crm_ → for_, vues de compatibilité sous les anciens noms',
    'up' => static function () use ($lire, $sonde, $retirerVide, $poserVues): array {
        $o = $lire();
        $besoin = false;
        foreach (REORG_TABLES['SF'] as $a => $n) {
            if (($o[$a] ?? '') === 'BASE TABLE' || (($o[$n] ?? '') === 'BASE TABLE' && ($o[$a] ?? '') !== 'VIEW')) { $besoin = true; }
        }
        if ($besoin && ($raison = $sonde()) !== null) {
            throw new RuntimeException('rien n’est renommé : la base refuse CREATE VIEW (' . $raison . ') — accordez ce droit à l’utilisateur du cockpit, puis relancez');
        }
        // Rejeu après une course : une table vide recréée à un ancien nom à côté de la nouvelle est retirée avant de renommer.
        $vides = [];
        foreach (REORG_TABLES['SF'] as $a => $n) {
            if (($o[$a] ?? '') === 'BASE TABLE' && ($o[$n] ?? '') === 'BASE TABLE') { $retirerVide($a, $n, $vides); }
        }
        $bilan = migrationRenommer(REORG_TABLES['SF']);
        $bilan['vues'] = [];
        $bilan['vides_retirees'] = $vides['vides_retirees'] ?? [];
        if (defined('SF_TESTS') && isset($GLOBALS['SF_M008_APRES']) && is_callable($GLOBALS['SF_M008_APRES'])) { ($GLOBALS['SF_M008_APRES'])(); }
        $poserVues($bilan);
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
