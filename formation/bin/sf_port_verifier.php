#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Suivi franchisé : le code porté ne lit aucune table du CRM. Seule la reprise unique (reprise.php) les cite.
 *
 *   php formation/bin/sf_port_verifier.php      (0 : rien ; 1 : chaque fichier et ligne qui en cite une)
 */

const SF_TABLES_CRM = ['crm_candidates', 'crm_users', 'crm_stages', 'crm_doc_valeurs', 'crm_messages', 'crm_documents', 'crm_settings', 'crm_translations', 'crm_cd_opportunities', 'crm_nl_cache'];

$dossier = dirname(__DIR__) . '/src/suivi_franchise';
$ko = 0;
foreach (glob($dossier . '/*.php') ?: [] as $f) {
    if (basename($f) === 'reprise.php') { continue; }
    foreach (file($f) ?: [] as $i => $ligne) {
        foreach (SF_TABLES_CRM as $t) {
            if (preg_match('/\b' . $t . '\b/', $ligne)) { echo '  KO  ' . basename($f) . ':' . ($i + 1) . " cite $t\n"; $ko++; }
        }
    }
}
echo $ko === 0 ? "  ok  aucune table du CRM hors de reprise.php\n" : "\n$ko citation(s)\n";
exit($ko === 0 ? 0 : 1);
