<?php
declare(strict_types=1);

/*
 * Tables regroupées sous le préfixe crm_ (client, 31 oct. 2026 : « grouper
 * toutes les tables qui ne travaillent pas avec l'API atelierby.tfbuddy.com
 * sous un même préfixe » — choix : « tout sous crm_ »).
 *
 * cd_* (espace candidat, emplacements) → crm_cd_*, fl_* (page franchise) →
 * crm_fl_*, meta_connexion → crm_meta_connexion. Les ceo_* (BO consultant,
 * côté TF Buddy) ne bougent pas.
 *
 * Fait UNE fois, par la première requête qui ouvre la base (db()), sous un
 * verrou : RENAME TABLE (atomique, toutes ensemble), puis une VUE au nom de
 * chaque ancienne table — le BO consultant / Social & Ads (meta_connexion) et
 * un code pas encore déployé continuent de lire ET d'écrire par l'ancien nom.
 * Si une ancienne table reste une vraie table sans que la nouvelle existe
 * (renommage impossible), on S'ARRÊTE : sinon le code créerait des tables
 * neuves vides à côté des anciennes et les données se sépareraient.
 *
 * Copie IDENTIQUE dans app/crm/api, app/api, app/franchise/api et
 * app/pwa_rec_own/api (tools/check-traduction.sh le vérifie).
 */

const PREFIXE_CRM_TABLES = [
    'cd_agenda_slots', 'cd_applications', 'cd_appointments', 'cd_badges', 'cd_candidate_badges',
    'cd_candidate_steps', 'cd_candidates', 'cd_documents', 'cd_investors', 'cd_journey_steps',
    'cd_locations', 'cd_opportunities', 'cd_password_resets', 'cd_video_progress', 'cd_videos',
    'fl_geo_cache', 'fl_leads', 'fl_meta_leads', 'fl_photos', 'fl_videos',
    'meta_connexion',
];

function prefixe_crm_2026_10(PDO $pdo): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    try { $base = (string) $pdo->query('SELECT DATABASE()')->fetchColumn(); } catch (Throwable $e) { return; }
    $marque = rtrim(sys_get_temp_dir(), '/') . '/atelierby-prefixe-crm-2026-10-' . md5($base) . '.ok';
    if (is_file($marque)) return;

    $etat = static function () use ($pdo): array {
        $noms = array_merge(PREFIXE_CRM_TABLES, array_map(fn ($t) => 'crm_' . $t, PREFIXE_CRM_TABLES));
        $st = $pdo->prepare('SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . implode(',', array_fill(0, count($noms), '?')) . ')');
        $st->execute($noms);
        $type = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $type[(string) $r['TABLE_NAME']] = (string) $r['TABLE_TYPE'];
        return $type;
    };
    $aRenommer = static function (array $type): array {
        return array_values(array_filter(PREFIXE_CRM_TABLES, fn ($t) => ($type[$t] ?? '') === 'BASE TABLE' && !isset($type['crm_' . $t])));
    };

    $type = $etat();
    if ($aRenommer($type)) {
        if ((int) $pdo->query("SELECT GET_LOCK('prefixe_crm_2026_10', 30)")->fetchColumn() !== 1) {
            throw new RuntimeException('prefixe_crm_2026_10 : verrou non obtenu (un autre processus renomme les tables).');
        }
        try {
            $type = $etat();                       // relu sous le verrou
            $liste = $aRenommer($type);
            if ($liste) {
                // RENAME attend la fin des requêtes en cours sur ces tables : attente BRÈVE
                // (sinon une connexion restée ouverte figerait toutes les applications).
                // Délai dépassé = exception → 503 pour cette requête, la suivante réessaie.
                try { $pdo->exec('SET SESSION lock_wait_timeout = 10'); } catch (Throwable $e) { /* MySQL ancien */ }
                $pdo->exec('RENAME TABLE ' . implode(', ', array_map(fn ($t) => "`$t` TO `crm_$t`", $liste)));
                error_log('prefixe_crm_2026_10 : ' . count($liste) . ' tables renommées (' . implode(', ', $liste) . ')');
                $type = $etat();
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('prefixe_crm_2026_10')");
        }
    }
    // Une vue à l'ancien nom de chaque table renommée (lecture et écriture) — sauf celles retirées depuis,
    // une fois prouvé que plus rien ne les lisait (crm_vues_retirer_2026_11 du CRM, 7 nov. 2026).
    $retirees = [];
    try {
        $r = json_decode((string) $pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'vues_retirer_2026_11'")->fetchColumn(), true);
        $retirees = is_array($r) && is_array($r['retirees'] ?? null) ? $r['retirees'] : [];
    } catch (Throwable $e) { /* base neuve */ }
    $vues = 0; $erreurs = [];
    foreach (PREFIXE_CRM_TABLES as $t) {
        if (in_array($t, $retirees, true)) continue;
        if (!isset($type[$t]) && ($type['crm_' . $t] ?? '') === 'BASE TABLE') {
            try { $pdo->exec("CREATE VIEW `$t` AS SELECT * FROM `crm_$t`"); $vues++; }
            catch (Throwable $e) { $erreurs[] = $t . ' : ' . $e->getMessage(); }
        }
    }
    if ($erreurs) error_log('prefixe_crm_2026_10 : vues non créées — ' . implode(' | ', $erreurs));
    // Une ancienne table encore « vraie » sans sa nouvelle = renommage impossible : on s'arrête.
    if ($aRenommer($etat())) throw new RuntimeException('prefixe_crm_2026_10 : tables non renommées — vérifiez les droits RENAME / ALTER / DROP de la base.');
    try {
        $pdo->prepare("INSERT INTO crm_settings (skey, svalue) VALUES ('prefixe_crm_2026_10', ?) ON DUPLICATE KEY UPDATE svalue = IF(svalue IS NULL OR svalue = '', VALUES(svalue), svalue)")
            ->execute([json_encode(['le' => date('c'), 'vues' => $vues, 'erreurs' => $erreurs], JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) { /* crm_settings absente (base neuve) : sans importance */ }
    // marqué même si une vue manque (droit CREATE VIEW absent) : c'est dit au journal et en réglage, sans retenter à chaque requête
    @file_put_contents($marque, date('c'));
}
