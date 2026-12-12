<?php
/**
 * Schéma de la base — LECTURE SEULE, aucune donnée de personne : moteur, collation des
 * tables et des colonnes d'adresse, index des tables les plus lues, adresses mal formées
 * (comptées seulement : espaces autour, majuscules), doublons de jetons de questionnaire.
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
require_once "$api/db.php";
$pdo = db();
echo '  Moteur : ' . $pdo->query('SELECT VERSION()')->fetchColumn() . ' · collation par défaut de la base : '
    . $pdo->query('SELECT @@collation_database')->fetchColumn() . "\n";
echo "  Collations des tables crm_ (nombre de tables) :\n";
foreach ($pdo->query("SELECT table_collation c, COUNT(*) n FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'crm\\_%' AND table_type = 'BASE TABLE' GROUP BY c") as $r) echo "    {$r['c']} : {$r['n']}\n";
echo "  Colonnes d'adresse (email, to_addr, chat_email) :\n";
foreach ($pdo->query("SELECT table_name t, column_name c, collation_name k FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name LIKE 'crm\\_%' AND column_name IN ('email','to_addr','chat_email','name','prospect') ORDER BY t, c") as $r) {
    $n = '?';
    try {
        $col = $r['c'];
        if (in_array($col, ['email', 'to_addr', 'chat_email'], true)) {
            $n = implode("/", $pdo->query("SELECT COALESCE(SUM(BINARY `$col` <> BINARY TRIM(`$col`)),0), COALESCE(SUM(BINARY `$col` <> BINARY LOWER(`$col`)),0), COUNT(*) FROM `{$r['t']}`")->fetch(PDO::FETCH_NUM));
        } else { $n = '-'; }
    } catch (Throwable $e) { $n = 'illisible'; }
    echo sprintf("    %-30s %-11s %-22s espaces/majuscules/lignes=%s\n", $r['t'], $r['c'], $r['k'], $n);
}
echo "  Index des tables les plus lues :\n";
foreach (['crm_candidates', 'crm_messages', 'crm_notes', 'crm_fl_meta_leads', 'crm_audit_log', 'crm_documents', 'crm_form_tokens', 'crm_appointments', 'crm_form_answers', 'crm_fl_leads', 'crm_cd_candidates'] as $t) {
    try {
        $l = [];
        foreach ($pdo->query("SELECT index_name i, GROUP_CONCAT(column_name ORDER BY seq_in_index) c, MAX(non_unique) u FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = " . $pdo->quote($t) . ' GROUP BY index_name') as $r) $l[] = $r['i'] . '(' . $r['c'] . ')' . ($r['u'] ? '' : '!');
        $n = $pdo->query("SELECT table_rows FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = " . $pdo->quote($t))->fetchColumn();
        echo "    $t (~" . ($n === false ? 'absente' : $n) . ' lignes) : ' . implode(' ', $l) . "\n";
    } catch (Throwable $e) { echo "    $t : illisible\n"; }
}
try { echo '  Jetons de questionnaire en double : ' . $pdo->query('SELECT COUNT(*) FROM (SELECT token_hash FROM crm_form_tokens GROUP BY token_hash HAVING COUNT(*) > 1) x')->fetchColumn() . "\n"; } catch (Throwable $e) { echo "  Jetons : illisible\n"; }
try { echo '  Fiches de même nom (groupes) : ' . $pdo->query("SELECT COUNT(*) FROM (SELECT name FROM crm_candidates GROUP BY name HAVING COUNT(*) > 1) x")->fetchColumn() . "\n"; } catch (Throwable $e) {}
// Indépendance des portails (7 nov. 2026) : la table des clés commune, les reprises, les vues de compatibilité.
echo "  Table des clés commune (erp_cles) :\n";
try {
    foreach ($pdo->query('SELECT portail, SUM(secret = 1) s, SUM(secret = 0) n FROM erp_cles GROUP BY portail ORDER BY portail') as $r) echo "    portail {$r['portail']} : {$r['s']} secret(s), {$r['n']} identifiant(s)\n";
    $noms = $pdo->query("SELECT GROUP_CONCAT(cle ORDER BY cle) FROM erp_cles WHERE portail = 'commun'")->fetchColumn();
    echo '    noms communs : ' . ($noms ?: '—') . "\n";
} catch (Throwable $e) { echo '    illisible : ' . $e->getMessage() . "\n"; }
foreach (['cles_erp_2026_11', 'scouting_reprise_2026_11b', 'tfbuddy_reprise_2026_11', 'vues_retirer_2026_11', 'meta_forms_social'] as $k) {
    try {
        $v = $pdo->query('SELECT svalue FROM crm_settings WHERE skey = ' . $pdo->quote($k))->fetchColumn();
        echo "  $k : " . ($v === false ? 'absent' : mb_substr((string) $v, 0, 400)) . "\n";
    } catch (Throwable $e) {}
}
try {
    echo '  Tables restées chez les autres (jamais lues par le CRM après reprise) : ';
    echo $pdo->query("SELECT GROUP_CONCAT(CONCAT(table_name, '=', table_type) ORDER BY table_name) FROM information_schema.tables WHERE table_schema = DATABASE() AND (table_name IN ('crm_keys', 'crm_meta_connexion', 'mar_keys') OR table_name LIKE 'crm\\_scouting\\_%' OR table_name LIKE 'ceo\\_scouting\\_%')")->fetchColumn() . "\n";
    echo '  Vues de compatibilité : ' . ($pdo->query("SELECT GROUP_CONCAT(table_name ORDER BY table_name) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'VIEW'")->fetchColumn() ?: 'aucune') . "\n";
    $ps = $pdo->query("SELECT COUNT(*) FROM performance_schema.events_statements_summary_by_digest WHERE SCHEMA_NAME = DATABASE()")->fetchColumn();
    echo "  performance_schema (requêtes mesurées pour cette base) : $ps\n";
} catch (Throwable $e) { echo 'illisible : ' . $e->getMessage() . "\n"; }
