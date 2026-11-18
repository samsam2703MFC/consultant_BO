<?php
/**
 * Recrutement → Commerciaux, depuis GitHub (client, 18 nov. 2026 : « crée le poste Brabant wallon et relie le
 * formulaire Meta »). Envoyé au serveur par le workflow « Commerciaux — poste et formulaire Meta » (stdin) :
 *   php /dev/stdin liste
 *   php /dev/stdin creer "<secteur>" "<id formulaire>[,<id>…]" ["<titre>"]
 *   php /dev/stdin deplacer-simulation|deplacer "" "<id formulaire>[,<id>…]"   (leads devenus fiches franchisées → candidatures)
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
if ($mode === 'deplacer' || $mode === 'deplacer-simulation') {
    // Les leads de formulaires de POSTE arrivés AVANT le lien comme fiches de candidats franchisés deviennent des
    // candidatures au poste du formulaire. La fiche franchisée est retirée quand elle n'appartient qu'à ce lead
    // (arrêtée, encore à la 1re étape, aucune autre demande — page franchise ou autre formulaire —, pas retenue) :
    // ses notes passent au fil de la candidature, puis l'effacement du CRM (candidat_effacement) SANS pierre
    // tombale (ce n'est pas une demande RGPD) ; sinon la fiche reste, la candidature est créée quand même.
    $appliquer = $mode === 'deplacer';
    $ids = array_values(array_unique(array_filter(array_map(fn ($x) => preg_replace('/\D/', '', $x), explode(',', (string) ($argv[3] ?? ''))))));
    if (!$ids) { echo "N° de formulaires requis.\n"; exit(1); }
    $cfg = meta_forms_cfg();
    echo 'Mode : ' . ($appliquer ? 'DÉPLACER' : 'simulation (rien n’est écrit)') . "\n\n";
    $masque = static function (string $e): string { [$u, $d] = array_pad(explode('@', strtolower($e), 2), 2, ''); return mb_substr($u, 0, 2) . '***@' . $d; };
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT * FROM crm_fl_meta_leads WHERE form_id IN ($in) AND status IN ('ok', 'existant') ORDER BY COALESCE(created_time, received_at)");
    $st->execute($ids);
    $leads = $st->fetchAll();
    echo count($leads) . " lead(s) devenus fiches franchisées.\n";
    $bilan = ['candidatures' => 0, 'fichesRetirees' => 0, 'fichesGardees' => 0, 'sansPoste' => 0];
    foreach ($leads as $l) {
        $posteId = (int) ($cfg[(string) $l['form_id']]['poste'] ?? 0);
        if ($posteId <= 0) { $bilan['sansPoste']++; echo "  lead {$l['leadgen_id']} : formulaire sans poste — ignoré\n"; continue; }
        $email = strtolower(trim((string) $l['email']));
        $rep = [];
        foreach ((array) json_decode((string) ($l['reponses'] ?? ''), true) as $r) {
            if (is_array($r) && trim((string) ($r['valeur'] ?? '')) !== '') $rep[] = trim((string) ($r['label'] ?? '')) . ' : ' . trim((string) $r['valeur']);
        }
        // La fiche franchisée de cette adresse, et peut-elle partir ?
        $fiches = [];
        if ($email !== '') { $f = $pdo->prepare('SELECT id, name, stage_idx, closed, lang FROM crm_candidates WHERE email = ?'); $f->execute([$email]); $fiches = $f->fetchAll(); }
        $raisons = [];
        if (count($fiches) !== 1) $raisons[] = count($fiches) . ' fiche(s)';
        $fi = $fiches[0] ?? null;
        if ($fi && (int) $fi['stage_idx'] > 0) $raisons[] = 'au-delà de l’étape 1';
        if ($fi && (int) $fi['closed'] !== 1) $raisons[] = 'dossier ouvert';
        if ($email !== '') {
            $o = $pdo->prepare("SELECT COUNT(*) FROM crm_fl_meta_leads WHERE email = ? AND status IN ('ok', 'existant') AND form_id NOT IN ($in)");
            $o->execute([$email, ...$ids]);
            if ((int) $o->fetchColumn() > 0) $raisons[] = 'autre formulaire Meta';
            try { $o = $pdo->prepare("SELECT COUNT(*) FROM crm_fl_leads WHERE email = ? AND source = 'franchise-landing'"); $o->execute([$email]); if ((int) $o->fetchColumn() > 0) $raisons[] = 'demande par la page franchise'; } catch (Throwable $e) { /* table absente */ }
        }
        if ($fi) { $o = $pdo->prepare('SELECT COUNT(*) FROM crm_cd_opportunities WHERE assigned_candidate_id = ?'); $o->execute([(int) $fi['id']]); if ((int) $o->fetchColumn() > 0) $raisons[] = 'retenu pour un emplacement'; }
        $retirer = $fi && !$raisons;
        printf("  lead %s · %s · %s → candidature ; fiche franchisée : %s\n", $l['leadgen_id'], $email !== '' ? $masque($email) : '(sans e-mail)', $l['form_name'] ?: '?',
            $retirer ? 'RETIRÉE' : 'gardée (' . implode(', ', $raisons ?: ['aucune']) . ')');
        if (!$appliquer) { $bilan['candidatures']++; $retirer ? $bilan['fichesRetirees']++ : $bilan['fichesGardees']++; continue; }

        $plateforme = strtolower((string) $l['platform']) === 'instagram' ? 'Instagram' : 'Facebook';
        $rc = rc_lead_enregistrer($pdo, $posteId, ['nom' => (string) ($l['name'] ?: ($fi['name'] ?? '')), 'email' => $email, 'telephone' => (string) ($l['phone'] ?? ''),
            'lang' => (string) ($fi['lang'] ?? 'fr'), 'source' => $plateforme, 'formName' => (string) $l['form_name'], 'leadgenId' => (string) $l['leadgen_id'],
            'reponses' => $rep, 'arrivee' => (string) ($l['created_time'] ?: $l['received_at']), 'par' => 'Reprise (GitHub)']);
        if (!in_array($rc['statut'], ['nouveau', 'existant', 'deja'], true)) { echo "    ⚠ candidature non créée ({$rc['statut']})\n"; continue; }
        $bilan['candidatures']++;
        if ($retirer) {
            $notes = $pdo->prepare('SELECT body, author, date_label FROM crm_notes WHERE candidate_id = ? ORDER BY position, id');
            try { $notes->execute([(int) $fi['id']]); $n = $notes->fetchAll(); } catch (Throwable $e) { $n = []; }
            $txt = "Reprise de la fiche de candidat franchisé (arrivé par ce formulaire avant qu’il soit relié au poste), retirée des candidats franchisés.";
            foreach ($n as $x) $txt .= "\n\n— " . trim((string) ($x['author'] ?? '')) . ' · ' . (string) ($x['date_label'] ?? '') . "\n" . trim((string) $x['body']);
            rc_fil($pdo, (int) $rc['id'], 'note', mb_substr($txt, 0, 60000), 'Reprise (GitHub)');
            $journal = $pdo->prepare('SELECT leadgen_id, name, email, phone, reponses FROM crm_fl_meta_leads WHERE email = ?');
            $journal->execute([$email]);
            $garde = $journal->fetchAll();
            $r = candidat_effacement($email, (string) $fi['name'], true);
            if (empty($r['applique'])) { echo '    ⚠ fiche non retirée : ' . ($r['message'] ?? implode(', ', (array) ($r['blocages'] ?? []))) . "\n"; $bilan['fichesGardees']++; }
            else {
                // Pas une demande RGPD : la pierre tombale part, le journal des leads retrouve ses coordonnées.
                $pdo->prepare('DELETE FROM crm_erased WHERE email_sha = ?')->execute([hash('sha256', $email)]);
                $u = $pdo->prepare('UPDATE crm_fl_meta_leads SET name = ?, email = ?, phone = ?, reponses = ? WHERE leadgen_id = ?');
                foreach ($garde as $g) $u->execute([$g['name'], $g['email'], $g['phone'], $g['reponses'], $g['leadgen_id']]);
                $bilan['fichesRetirees']++;
            }
        } else $bilan['fichesGardees']++;
        $pdo->prepare("UPDATE crm_fl_meta_leads SET status = 'poste', error = ? WHERE leadgen_id = ?")
            ->execute(['Candidature au poste « ' . $rc['poste'] . ' » — CRM → Commerciaux (reprise).', $l['leadgen_id']]);
    }
    echo "\nBilan : " . json_encode($bilan, JSON_UNESCAPED_UNICODE) . "\n\n";
    $postes();
    exit(0);
}
if ($mode !== 'creer') { echo "Mode inconnu : $mode (liste | creer | deplacer-simulation | deplacer).\n"; exit(1); }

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
