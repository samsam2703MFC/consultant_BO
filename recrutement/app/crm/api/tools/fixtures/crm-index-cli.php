<?php
/**
 * Pour tools/test-sf-bascule.php (CLI seulement, jamais sous Apache) : charge la VRAIE API du CRM (index.php) en
 * bibliothèque (CRM_CLI_LIB=1, base et cockpit donnés par DB_* et COCKPIT_BASE) et appelle UNE de ses fonctions.
 *   php crm-index-cli.php '{"fn":"candidat_effacement","args":["eva@test.be","",true]}'
 * Rend sur la sortie {"r": <ce que rend la fonction>}. Seules les fonctions de la liste sont permises (sf_dossier_statut :
 * la route POST dossier-statut que le cockpit appelle, lib/suivi_franchise.php).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
putenv('CRM_CLI_LIB=1');
require __DIR__ . '/../../index.php';

$c = json_decode((string) ($argv[1] ?? ''), true);
$permises = ['candidat_effacement', 'candidat_recommencer', 'candidat_remise_dip', 'candidat_renommer', 'sf_dossier_statut'];
if (!is_array($c) || !in_array($c['fn'] ?? '', $permises, true) || !is_array($c['args'] ?? null)) { fwrite(STDERR, "commande refusée\n"); exit(2); }
if ($c['fn'] === 'sf_dossier_statut') require_once __DIR__ . '/../../lib/suivi_franchise.php';   // la route POST dossier-statut du cockpit
echo json_encode(['r' => ($c['fn'])(...$c['args'])], JSON_UNESCAPED_UNICODE);
