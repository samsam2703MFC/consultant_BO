<?php
/**
 * Halle passe en magasin ACTIF (Sam, 16/12/2026 : « retirer Halle » de la liste des emplacements de la page franchise,
 * « put in active »). Envoyé par le workflow « Halle — magasin actif » (stdin) :
 *   php /dev/stdin simulation|appliquer
 * Emplacement (crm_cd_opportunities, ville « Halle ») → Type « Ouvert » (kind open), plus proposé sur la page franchise
 * (on_landing 0). Dossier d'implantation (crm_loc, ville « Halle ») au statut « prospect » → « ouvert ».
 * La page franchise ne liste que les emplacements « Disponible » publiés et les dossiers « prospect » : Halle en sort.
 */
$mode = strtolower(trim((string) ($argv[1] ?? 'simulation'))) === 'appliquer' ? 'appliquer' : 'simulation';
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
if (!is_file("$api/index.php")) { echo "API du CRM introuvable ($api).\n"; exit(1); }
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
$pdo = db();
echo "Mode : $mode\n";

$opps = $pdo->query("SELECT id, city, spot, kind, on_landing, archived FROM crm_cd_opportunities WHERE LOWER(TRIM(city)) = 'halle'")->fetchAll();
echo "Emplacements « Halle » : " . count($opps) . "\n";
foreach ($opps as $o) printf("  #%d  %s — %s  kind=%s  page franchise=%d  archivé=%d\n", $o['id'], $o['city'], $o['spot'], $o['kind'], $o['on_landing'], $o['archived']);
$locs = $pdo->query("SELECT crm_loc_id id, crm_loc_ville ville, crm_loc_nom nom, crm_loc_statut statut, crm_loc_opp_id opp FROM crm_loc WHERE LOWER(TRIM(crm_loc_ville)) = 'halle' OR LOWER(crm_loc_nom) LIKE '%— halle' OR LOWER(TRIM(crm_loc_nom)) = 'halle'")->fetchAll();
echo "Dossiers d'implantation « Halle » : " . count($locs) . "\n";
foreach ($locs as $l) printf("  #%s  %s — %s  statut=%s  emplacement=%s\n", $l['id'], $l['ville'], $l['nom'], $l['statut'], $l['opp'] ?? '—');

if ($mode !== 'appliquer') { echo "Simulation : rien n'est écrit.\n"; exit(0); }
$n1 = $pdo->exec("UPDATE crm_cd_opportunities SET kind = 'open', on_landing = 0 WHERE LOWER(TRIM(city)) = 'halle'");
$n2 = $pdo->exec("UPDATE crm_loc SET crm_loc_statut = 'ouvert' WHERE LOWER(crm_loc_statut) = 'prospect' AND (LOWER(TRIM(crm_loc_ville)) = 'halle' OR LOWER(crm_loc_nom) LIKE '%— halle' OR LOWER(TRIM(crm_loc_nom)) = 'halle')");
try { $pdo->exec("UPDATE crm_settings SET svalue = CAST(svalue AS UNSIGNED) + 1 WHERE skey = 'state_rev'"); } catch (Throwable $e) {}
echo "Écrit : $n1 emplacement(s) en « Ouvert », $n2 dossier(s) d'implantation en « ouvert ».\n";
