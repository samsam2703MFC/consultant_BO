<?php
/**
 * Modèles de documents — LECTURE SEULE.
 *
 * Types du Lexique, chaque modèle (code, type, actif, étapes reliées,
 * variables, annexes jointes, taille du corps) et le nom des étapes du
 * parcours : de quoi vérifier, avant une reprise, qu'un modèle (le DIP…)
 * n'existe pas déjà et sur quelle étape il se rattache. Aucun contenu de
 * document généré n'est lu.
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
$cfg = @include "$api/config.local.php";
if (!is_array($cfg) || empty($cfg['db'])) { echo "  config.local.php illisible.\n"; exit; }
$d = $cfg['db'];
try {
    $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Throwable $e) { echo '  connexion MySQL KO : ' . $e->getMessage() . "\n"; exit; }

try {
    foreach ($pdo->query('SELECT id, type_key, label FROM crm_doc_types ORDER BY position, id') as $t) {
        printf("  Type %d « %s » (%s)\n", $t['id'], $t['label'], $t['type_key']);
    }
} catch (Throwable $e) { echo '  crm_doc_types illisible : ' . $e->getMessage() . "\n"; }

$liens = [];
try {
    foreach ($pdo->query('SELECT template_id, stage_label, required, trig FROM crm_doc_template_stages ORDER BY position, id') as $l) {
        $liens[(int) $l['template_id']][] = $l['stage_label'] . ((int) $l['required'] ? ' (obligatoire' : ' (facultatif') . ', ' . $l['trig'] . ')';
    }
} catch (Throwable $e) { /* pivot absent */ }
$nv = []; $na = []; $nd = [];
try { foreach ($pdo->query('SELECT template_id, COUNT(*) n FROM crm_doc_variables GROUP BY template_id') as $r) $nv[(int) $r['template_id']] = (int) $r['n']; } catch (Throwable $e) {}
try { foreach ($pdo->query('SELECT template_id, COUNT(*) n, GROUP_CONCAT(name SEPARATOR " · ") noms FROM crm_template_files GROUP BY template_id') as $r) $na[(int) $r['template_id']] = $r['n'] . ' : ' . $r['noms']; } catch (Throwable $e) {}
try { foreach ($pdo->query('SELECT template_id, COUNT(*) n FROM crm_documents WHERE template_id IS NOT NULL GROUP BY template_id') as $r) $nd[(int) $r['template_id']] = (int) $r['n']; } catch (Throwable $e) {}
try {
    $cols = array_column($pdo->query('SHOW COLUMNS FROM crm_doc_templates')->fetchAll(PDO::FETCH_ASSOC), 'Field');
    $sel = 'id, name, type_id, LENGTH(body) lg, stage_label' . (in_array('code', $cols, true) ? ', code' : '') . (in_array('active', $cols, true) ? ', active' : '');
    foreach ($pdo->query("SELECT $sel FROM crm_doc_templates ORDER BY name") as $t) {
        $id = (int) $t['id'];
        printf("  Modèle %d « %s » · code %s · type %s · %s · corps %d car. · %d variables · annexes %s · %d documents générés\n",
            $id, $t['name'], ($t['code'] ?? '') ?: '—', $t['type_id'] ?? '—', ((int) ($t['active'] ?? 1)) ? 'actif' : 'archivé',
            (int) $t['lg'], $nv[$id] ?? 0, $na[$id] ?? '0', $nd[$id] ?? 0);
        echo '      étapes : ' . (isset($liens[$id]) ? implode(' · ', $liens[$id]) : (($t['stage_label'] ?? '') ?: 'aucune')) . "\n";
    }
} catch (Throwable $e) { echo '  crm_doc_templates illisible : ' . $e->getMessage() . "\n"; }

try {
    foreach ($pdo->query("SELECT skey, svalue FROM crm_settings WHERE skey IN ('dip_2026_10', 'dip_2026_10_bilan', 'dip_lib_version', 'dip_maj_bilan', 'pacte_associe_retire_2026_10_bilan')") as $r) {
        echo '  Reprise ' . $r['skey'] . ' : ' . $r['svalue'] . "\n";
    }
} catch (Throwable $e) { /* réglages illisibles */ }
// Mise en page des documents : celle du CRM (vide) ou une mise en page propre (sauts de page).
try {
    $l = (string) ($pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'doc_layout'")->fetchColumn() ?: '');
    echo '  Mise en page des documents : ' . ($l === '' ? 'celle du CRM (par défaut)' : 'propre, ' . strlen($l) . ' car.'
        . (str_contains($l, 'doc-page') ? ', classe doc-page' : ', SANS classe doc-page')
        . (preg_match('/@page\s*\{[^}]*\}/', $l, $m) ? ', ' . preg_replace('/\s+/', ' ', $m[0]) : '')) . "\n";
    // Règles de page (aucune donnée : la charte) — pour les sauts de page et les n° de page.
    if ($l !== '') {
        if (preg_match('/\.doc-page\s*\{[^}]*\}/', $l, $m)) echo '    .doc-page : ' . preg_replace('/\s+/', ' ', $m[0]) . "\n";
        if (preg_match('/@media\s+print\s*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/', $l, $m)) echo '    impression : ' . preg_replace('/\s+/', ' ', $m[0]) . "\n";
        echo '    variables --doc-pad : ' . (str_contains($l, 'var(--doc-pad-top)') ? 'oui' : 'non') . ' · identique au défaut du CRM : non vérifiable ici' . "\n";
    }
} catch (Throwable $e) { /* réglage illisible */ }
// Modèles du DIP : version du texte (empreinte), marqueurs de génération (carte de la zone, conditions).
try {
    foreach ($pdo->query("SELECT id, code, body FROM crm_doc_templates WHERE code LIKE 'dip%' OR code IN ('contrat-associe', 'avenant-contrat', 'convention-pret', 'pacte-actionnaires') ORDER BY id") as $t) {
        $b = (string) $t['body'];
        printf("  Texte %s : sha1 %s · carte %s · deuxième personne %s · paraphe %s\n", $t['code'], sha1($b),
            str_contains($b, 'data-carte="zone"') ? 'oui' : 'non', str_contains($b, 'deuxieme_personne') ? 'oui' : 'non', str_contains($b, 'doc-paraphe') ? 'oui' : 'non');
    }
} catch (Throwable $e) { /* colonne code absente */ }
// Zones de chalandise : nombre de codes par emplacement (aucune donnée personnelle).
try {
    foreach ($pdo->query('SELECT z.opp_id, COUNT(*) n, o.city FROM crm_opp_zone_cp z LEFT JOIN crm_cd_opportunities o ON o.id = z.opp_id GROUP BY z.opp_id, o.city ORDER BY z.opp_id') as $r) {
        printf("  Zone de l'emplacement %d « %s » : %d codes postaux\n", $r['opp_id'], $r['city'] ?? '?', $r['n']);
    }
} catch (Throwable $e) { echo '  zones illisibles : ' . $e->getMessage() . "\n"; }
try {
    $i = 0;
    foreach ($pdo->query('SELECT name FROM crm_stages ORDER BY position') as $s) echo '  Étape ' . (++$i) . ' « ' . $s['name'] . " »\n";
} catch (Throwable $e) { echo '  crm_stages illisible : ' . $e->getMessage() . "\n"; }
