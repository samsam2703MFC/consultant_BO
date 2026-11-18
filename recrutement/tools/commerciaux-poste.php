<?php
/**
 * Recrutement → Commerciaux, depuis GitHub (client, 18 nov. 2026 : « crée le poste Brabant wallon et relie le
 * formulaire Meta »). Envoyé au serveur par le workflow « Commerciaux — poste et formulaire Meta » (stdin) :
 *   php /dev/stdin liste
 *   php /dev/stdin creer "<secteur>" "<id formulaire>[,<id>…]" ["<titre>"]
 * « liste » (lecture seule) : les postes, les formulaires de la Page (lus chez Meta, sinon tirés du journal des
 * leads) avec leur réglage et le nombre de leads par statut — jamais un nom ni une adresse.
 * « creer » : le poste (repris s'il existe déjà, même titre et même secteur), puis chaque formulaire relié à ce poste
 * dans meta_forms (la même écriture que Leads → Formulaires à valider), puis les leads EN ATTENTE de ces formulaires
 * deviennent des candidatures (meta_traiter_attente, comme le bouton « Valider »). Les leads déjà devenus des fiches
 * de candidats franchisés ne sont PAS déplacés : ils sont comptés.
 */
$mode = strtolower(trim((string) ($argv[1] ?? 'liste')));
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
if (!is_file("$api/index.php")) { echo "API du CRM introuvable ($api).\n"; exit(1); }
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
if (!is_file("$api/lib/commerciaux.php")) { echo "Module Commerciaux absent (CRM pas encore déployé ?).\n"; exit(1); }
require_once "$api/lib/commerciaux.php";
$pdo = db();
rc_schema($pdo);

$postes = function () use ($pdo): void {
    echo "Postes :\n";
    $n = 0;
    foreach ($pdo->query('SELECT p.id, p.titre, p.secteur, p.langues, p.statut, (SELECT COUNT(*) FROM crm_rc_candidats c WHERE c.poste_id = p.id) n FROM crm_rc_postes p ORDER BY p.id') as $p) {
        printf("  #%d  %s — %s  [%s · %s]  %d candidature(s)\n", $p['id'], $p['titre'], $p['secteur'] ?: '(sans secteur)', $p['langues'], $p['statut'], $p['n']);
        $n++;
    }
    if (!$n) echo "  (aucun)\n";
};
$formulaires = function () use ($pdo): void {
    $cfg = meta_forms_cfg();
    $stats = [];
    try {
        foreach ($pdo->query("SELECT form_id, status, COUNT(*) n FROM crm_fl_meta_leads WHERE form_id IS NOT NULL AND form_id <> '' GROUP BY form_id, status") as $r) $stats[(string) $r['form_id']][$r['status']] = (int) $r['n'];
    } catch (Throwable $e) { /* journal absent */ }
    $l = meta_forms_liste();
    if (empty($l['ok'])) { echo 'Formulaires : Meta ne répond pas — ' . ($l['error'] ?? '?') . "\n"; return; }
    if (!empty($l['avertissement'])) echo '⚠ ' . $l['avertissement'] . "\n";
    echo "\nFormulaires de la Page (« ★ » = le nom parle de recrutement / commercial) :\n";
    foreach ($l['forms'] as $f) {
        $r = $cfg[$f['id']] ?? null;
        $reg = $r === null ? 'NON VALIDÉ' : (($r['poste'] ?? null) ? 'poste #' . $r['poste'] : (($r['oppId'] ?? null) ? 'emplacement #' . $r['oppId'] : 'validé, sans emplacement') . ($r['lang'] !== '' ? ' · ' . $r['lang'] : ''));
        $st = $stats[$f['id']] ?? [];
        $s = $st ? implode(', ', array_map(fn ($k, $v) => "$k $v", array_keys($st), $st)) : 'aucun lead';
        $star = preg_match('/recrut|commerc|vente|vendeu|sales|verkoop|werving|b2b|bureau|kantoor|job|emploi|vacature/i', (string) $f['name']) ? '★' : ' ';
        printf("  %s %s  « %s »  [%s · %s]  réglage : %s  ·  leads : %s\n", $star, $f['id'], $f['name'] ?: '(sans nom)', $f['status'] ?: '?', $f['locale'] ?: '?', $reg, $s);
    }
};

if ($mode === 'liste') {
    echo "Mode : liste (rien n'est écrit)\n\n";
    $postes();
    $formulaires();
    exit(0);
}
if ($mode !== 'creer') { echo "Mode inconnu : $mode (liste | creer).\n"; exit(1); }

$secteur = mb_substr(trim((string) ($argv[2] ?? '')), 0, 200);
$ids = array_values(array_unique(array_filter(array_map(fn ($x) => preg_replace('/\D/', '', $x), explode(',', (string) ($argv[3] ?? ''))))));
$titre = mb_substr(trim((string) ($argv[4] ?? '')), 0, 160) ?: 'Commercial B2B & bureaux';
if ($secteur === '') { echo "Secteur requis.\n"; exit(1); }
if (!$ids) { echo "Au moins un n° de formulaire Meta requis (mode « liste » pour les voir).\n"; exit(1); }
echo "Mode : CRÉER — poste « $titre » · $secteur · formulaire(s) " . implode(', ', $ids) . "\n\n";

// 1. Le poste (repris s'il existe déjà).
$st = $pdo->prepare('SELECT id FROM crm_rc_postes WHERE titre = ? AND secteur = ? ORDER BY id LIMIT 1');
$st->execute([$titre, $secteur]);
$posteId = (int) $st->fetchColumn();
if ($posteId) echo "Poste existant repris : #$posteId\n";
else {
    $annonce = 'Nous cherchons un commercial francophone et néerlandophone qui développe les clients B2B et les bureaux, et les engage à commander sur notre site web.';
    $mt = rc_mission_defaut(['secteur' => $secteur, 'langues' => 'fr,nl']);
    $pdo->prepare('INSERT INTO crm_rc_postes (titre, secteur, langues, annonce, statut, mission_type, par) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$titre, $secteur, 'fr,nl', $annonce, 'ouvert', json_encode($mt, JSON_UNESCAPED_UNICODE), 'GitHub']);
    $posteId = (int) $pdo->lastInsertId();
    audit_log('commercial_poste', 'crm_rc_postes', (string) $posteId, ['titre' => $titre, 'secteur' => $secteur, 'via' => 'github'], ['id' => null, 'name' => 'GitHub', 'email' => '', 'role' => 'admin']);
    echo "Poste créé : #$posteId\n";
}

// 2. Les formulaires reliés au poste (même écriture que Leads → Formulaires à valider : lecture-fusion-écriture sous verrou).
$verrou = (int) $pdo->query("SELECT GET_LOCK('crm_meta_forms', 10)")->fetchColumn() === 1;
$forms = meta_forms_cfg();
foreach ($ids as $fid) {
    $avant = $forms[$fid] ?? null;
    $forms[$fid] = ['lang' => $avant['lang'] ?? '', 'oppId' => null, 'poste' => $posteId];
    echo "Formulaire $fid relié au poste #$posteId" . ($avant === null ? ' (il n’était pas validé)' : (($avant['oppId'] ?? null) ? " (il visait l’emplacement #{$avant['oppId']})" : '')) . "\n";
}
setting_put('meta_forms', json_encode((object) $forms, JSON_UNESCAPED_UNICODE));
if ($verrou) $pdo->query("SELECT RELEASE_LOCK('crm_meta_forms')");

// 3. Les leads en attente de ces formulaires deviennent des candidatures.
$in = implode(',', array_fill(0, count($ids), '?'));
for ($i = 0; $i < 6; $i++) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM crm_fl_meta_leads WHERE status = 'attente' AND form_id IN ($in)");
    $st->execute($ids);
    if ((int) $st->fetchColumn() === 0) break;
    $r = meta_traiter_attente();
    echo 'Leads en attente traités : ' . json_encode(array_intersect_key($r, array_flip(['ok', 'crees', 'existants', 'sansEmail', 'restants', 'error'])), JSON_UNESCAPED_UNICODE) . "\n";
    if (empty($r['ok'])) break;
}
$st = $pdo->prepare("SELECT status, COUNT(*) n FROM crm_fl_meta_leads WHERE form_id IN ($in) GROUP BY status");
$st->execute($ids);
echo "\nLeads de ces formulaires par statut : " . (implode(', ', array_map(fn ($r) => "{$r['status']} {$r['n']}", $st->fetchAll())) ?: 'aucun') . "\n";
$st = $pdo->prepare('SELECT COUNT(*) FROM crm_rc_candidats WHERE poste_id = ?');
$st->execute([$posteId]);
echo 'Candidatures au poste : ' . (int) $st->fetchColumn() . "\n";
$st = $pdo->prepare("SELECT COUNT(*) FROM crm_fl_meta_leads WHERE form_id IN ($in) AND status IN ('ok', 'existant')");
$st->execute($ids);
$deja = (int) $st->fetchColumn();
if ($deja) echo "⚠ $deja lead(s) de ces formulaires étaient déjà devenus des fiches de candidats franchisés avant : ils n’ont pas été déplacés.\n";
echo "\n";
$postes();
