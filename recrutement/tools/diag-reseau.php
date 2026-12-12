<?php
/**
 * Développement → Réseau — LECTURE SEULE. Charge l'API du CRM déployée en bibliothèque
 * (CRM_CLI_LIB=1) et appelle reseau_vue() : pour chaque boutique ouverte du Cockpit, sa ville,
 * l'emplacement qu'on lui associe, le lien et la validation ; puis les validations enregistrées
 * (crm_reseau_valid) et les emplacements de même ville. Aucun nom de personne n'est affiché.
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
require_once "$api/lib/reseau.php";
$v = reseau_vue();
echo '  Cockpit lu : ' . ($v['cockpit'] ? 'oui' : 'non') . ($v['erreur'] ? ' · ' . $v['erreur'] : '') . ' · franchise lue : ' . ($v['franchiseLue'] ? 'oui' : 'non') . "\n";
foreach ($v['ouverts'] as $o) {
    echo sprintf("  OUVERT %-36s ville=%-14s opp=%-4s lié=%s cp=%-5s pot=%-9s validé=%s depuis=%s fr=%s\n", $o['nom'], json_encode($o['ville'], JSON_UNESCAPED_UNICODE),
        $o['oppId'] ?? '-', $o['lie'] ? 'oui' : 'non', $o['cp'], $o['potentiel'] ?? '-', $o['valide'] ? ('oui ' . $o['valide']['le']) : 'non', $o['depuis'] ?? '-', var_export($o['franchise'], true));
}
echo "  Validations enregistrées :\n";
foreach (db()->query('SELECT cle, cp, potentiel, opp_id, le FROM crm_reseau_valid ORDER BY le') as $r) echo "    {$r['cle']} cp={$r['cp']} pot={$r['potentiel']} opp={$r['opp_id']} le={$r['le']}\n";
echo "  Emplacements :\n";
foreach (db()->query('SELECT id, city, spot, postal_code, revenue, archived, assigned_candidate_id FROM crm_cd_opportunities ORDER BY id') as $r)
    echo sprintf("    #%-4d %-28s cp=%-5s ca=%-12s arch=%s retenu=%s clé=%s\n", $r['id'], $r['city'], $r['postal_code'], json_encode($r['revenue'], JSON_UNESCAPED_UNICODE), $r['archived'], $r['assigned_candidate_id'] ? 'oui' : 'non', reseau_ville((string) $r['city']));
echo "  Journal reseau_valider (10 derniers) :\n";
foreach (db()->query("SELECT created_at, entity_ref, detail FROM crm_audit_log WHERE action = 'reseau_valider' ORDER BY id DESC LIMIT 10") as $r) echo "    {$r['created_at']} {$r['entity_ref']} {$r['detail']}\n";
echo "  Boutiques du Cockpit (tous statuts) :\n";
$err = null;
foreach ((array) nl_cockpit_get('/stores', $err, true, 8) as $s) {
    if (!is_array($s)) continue;
    echo sprintf("    store=%-5s statut=%-14s zone=%-16s nom=%-34s ouvert=%s\n", $s['id'] ?? '?', json_encode($s['status'] ?? null, JSON_UNESCAPED_UNICODE),
        json_encode($s['zone'] ?? null, JSON_UNESCAPED_UNICODE), json_encode($s['nom'] ?? null, JSON_UNESCAPED_UNICODE), $s['opened'] ?? '-');
}
if ($err) echo "    (Cockpit : $err)\n";
echo "  Type des emplacements et countdowns :\n";
$cd = [];
try { foreach (db()->query('SELECT opp_id, archive, ouverture FROM crm_cdn_projets') as $r) $cd[(int) $r['opp_id']][] = ($r['archive'] ? 'archivé' : 'actif') . ' ' . ($r['ouverture'] ?? '-'); } catch (Throwable $e) {}
foreach (db()->query('SELECT id, city, kind, nature, archived FROM crm_cd_opportunities ORDER BY id') as $r)
    echo sprintf("    #%-4d %-28s kind=%-9s nature=%-12s arch=%s countdown=%s\n", $r['id'], $r['city'], $r['kind'], $r['nature'] ?? '-', $r['archived'], implode(' | ', $cd[(int) $r['id']] ?? ['-']));
echo '  Sections : ouverts=' . count($v['ouverts']) . ' travaux=' . count($v['travaux']) . ' signés=' . count($v['signes']) . ' prospection=' . count($v['prospection']) . ' hors=' . count($v['hors']) . "\n";
foreach (['travaux', 'signes', 'prospection'] as $sec) foreach ($v[$sec] as $l) echo "    $sec : #{$l['oppId']} {$l['nom']} kind={$l['kind']}\n";
