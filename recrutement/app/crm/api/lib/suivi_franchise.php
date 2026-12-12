<?php
/**
 * Suivi franchisé : routes d'intégration lues et écrites par le cockpit (12 déc. 2026).
 * Toutes sous /v1/integration/recrutement/…, jeton de service exigé par index.php (avant l'authentification).
 * Les tables du CRM relient la fiche par le NOM : le candidat est donc lu par son id, puis tout passe par son nom.
 */

/**
 * Date « AAAA-MM-JJ » d'une valeur de date lisible ; '' sinon. Les dates du dossier DIP sont du TEXTE français
 * (« 5 novembre 2026 », « 1er décembre 2025 », « 26/12/2025 ») : lues par legal_date_lue (jour / mois / année), comme
 * le registre légal ; strtotime seulement en dernier (il lirait 01/02 comme le 2 janvier).
 */
function sf_jour(?string $v): string
{
    $v = trim((string) $v);
    if ($v === '') return '';
    if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $v, $m)) return $m[1];
    if (!function_exists('legal_date_lue')) require_once __DIR__ . '/legal.php';
    if (($l = legal_date_lue($v)) !== '' && preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $l, $m)) {
        return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? "$m[3]-$m[2]-$m[1]" : '';
    }
    $t = strtotime($v);
    return $t ? date('Y-m-d', $t) : '';
}

function sf_candidat(int $id): ?array
{
    if ($id <= 0) return null;
    $st = db()->prepare('SELECT id, name, email, stage_idx, stage_dates, closed, closure_reason FROM crm_candidates WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Plusieurs fiches portent ce nom : tout ce qui s'y rattache (documents, fil, messages) serait ambigu. */
function sf_homonyme(array $c): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM crm_candidates WHERE name = ?');
    $st->execute([(string) $c['name']]);
    return (int) $st->fetchColumn() > 1;
}

/** GET equipe */
function sf_equipe(): array
{
    $eq = [];
    foreach (db()->query("SELECT name, email FROM crm_users WHERE active = 1 ORDER BY name") as $u) {
        $eq[] = ['nom' => (string) $u['name'], 'email' => (string) $u['email'], 'telephone' => ''];
    }
    $rep = null; $form = [];
    try {
        foreach (db()->query("SELECT var_key, valeur FROM crm_doc_termes WHERE portee = 'reseau' AND (var_key = 'franchiseur_representant' OR var_key REGEXP '^formateur_[0-9]+$')") as $r) {
            $v = trim((string) $r['valeur']);
            if ($r['var_key'] === 'franchiseur_representant') { if ($v !== '') $rep = $v; }
            elseif ($v !== '') $form[substr((string) $r['var_key'], 10)] = $v;
        }
    } catch (Throwable $e) { /* table absente : valeurs par défaut */ }
    if ($rep === null) {
        // Défaut du modèle (pacte d'actionnaires), jamais une valeur écrite deux fois.
        $rep = 'Monsieur Sam Verheyden';
        try {
            $st = db()->query("SELECT default_value FROM crm_doc_variables WHERE var_key = 'franchiseur_representant' AND TRIM(COALESCE(default_value, '')) <> '' ORDER BY template_id LIMIT 1");
            $d = trim((string) ($st ? $st->fetchColumn() : ''));
            if ($d !== '') $rep = $d;
        } catch (Throwable $e) { /* table absente : défaut ci-dessus */ }
    }
    ksort($form, SORT_NATURAL);
    return ['crmUrl' => trim((string) setting('crm_public_url')), 'equipe' => $eq,
            'reglages' => ['leadMailTo' => (string) (setting('lead_mail_to') ?? ''), 'franchiseurRepresentant' => $rep, 'formateursReseau' => (object) $form]];
}

/** Dossier légal d'une fiche : même forme pour ?cand= et ?cands=. */
function sf_dossier(array $c, array $suivi, array $dates): array
{
    $nom = (string) $c['name'];
    $docs = (array) ($suivi['docs'] ?? []);
    $docs = (array) ($docs[$nom] ?? []);
    $pieces = (array) (((array) ($suivi['pieces'] ?? []))[$nom] ?? []);
    $remise = trim((string) (((array) ($suivi['remise'] ?? []))[$nom] ?? ''));
    $dipValide = ''; $sigValide = '';
    $stages = $dates['stages'];
    $sd = json_decode((string) ($c['stage_dates'] ?? ''), true);
    $sd = is_array($sd) ? $sd : [];
    foreach ($stages as $pos => $sn) {
        if ($dipValide === '' && preg_match('/\bdip\b/i', $sn) && isset($sd[$pos])) $dipValide = sf_jour((string) $sd[$pos]);
        if ($sigValide === '' && preg_match('/signature/i', $sn) && isset($sd[$pos])) $sigValide = sf_jour((string) $sd[$pos]);
    }
    $contratSigne = isset($pieces['contrat-docusign']['le']) ? sf_jour((string) $pieces['contrat-docusign']['le']) : $sigValide;
    $pk = db()->prepare("SELECT MAX(created_at) FROM crm_messages WHERE prospect = ? AND tags LIKE '%Pack signature%'");
    $pk->execute([$nom]);
    $pack = (string) ($pk->fetchColumn() ?: '');
    $pcs = [];
    foreach ($pieces as $k => $p) $pcs[(string) $k] = ['id' => (int) $p['id'], 'le' => (string) $p['le'], 'nom' => (string) $p['nom']];
    $liste = [];
    $q = db()->prepare("SELECT d.id, t.code, d.name, d.created_at FROM crm_documents d LEFT JOIN crm_doc_templates t ON t.id = d.template_id WHERE d.prospect = ? AND d.piece IS NULL ORDER BY d.created_at, d.id");
    $q->execute([$nom]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $d) $liste[] = ['id' => (int) $d['id'], 'code' => (string) ($d['code'] ?? ''), 'nom' => (string) $d['name'], 'le' => (string) $d['created_at']];
    return ['contratSigneLe' => $contratSigne, 'dipValide' => $dipValide, 'remise' => sf_jour($remise), 'packLe' => $pack,
            'docs' => (object) $docs, 'pieces' => (object) $pcs, 'documents' => $liste];
}

/** GET dossier-documents?cand= | ?cands= */
function sf_dossier_documents(array $q): array
{
    require_once __DIR__ . '/legal.php';
    $suivi = legal_suivi();
    $stages = [];
    foreach (db()->query('SELECT position, name FROM crm_stages ORDER BY position') as $s) $stages[(int) $s['position']] = (string) $s['name'];
    $ctx = ['stages' => $stages];
    if (isset($q['cands'])) {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $q['cands'])), fn ($i) => $i > 0))), 0, 200);
        $out = [];
        foreach ($ids as $id) { $c = sf_candidat($id); $out[(string) $id] = !$c ? (object) [] : (sf_homonyme($c) ? ['homonyme' => true] : sf_dossier($c, $suivi, $ctx)); }
        return $out;
    }
    $c = sf_candidat((int) ($q['cand'] ?? 0));
    if (!$c) out(['error' => 'introuvable'], 404);
    if (sf_homonyme($c)) out(['error' => 'homonyme'], 409);
    return sf_dossier($c, $suivi, $ctx);
}

/** GET messages?cand=&depuis= */
function sf_messages(array $q): array
{
    $c = sf_candidat((int) ($q['cand'] ?? 0));
    if (!$c) out(['error' => 'introuvable'], 404);
    if (sf_homonyme($c)) out(['error' => 'homonyme'], 409);
    $depuis = sf_jour((string) ($q['depuis'] ?? '')) ?: '1970-01-01';
    $email = mb_strtolower(trim((string) $c['email']));
    $st = db()->prepare("SELECT id, channel, from_addr, to_addr, subject, body, created_at, sms_statut, sms_statut_at FROM crm_messages
                          WHERE direction = 'entrant' AND hidden = 0 AND channel IN ('email','sms') AND created_at >= ? AND COALESCE(tags, '') NOT LIKE '%Rebond%' AND COALESCE(tags, '') NOT LIKE '%Retard%'
                            AND (prospect = ?" . ($email !== '' ? ' OR from_addr = ?' : '') . ') ORDER BY created_at, id');
    $st->execute($email !== '' ? [$depuis . ' 00:00:00', (string) $c['name'], $email] : [$depuis . ' 00:00:00', (string) $c['name']]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $out[] = ['id' => (int) $m['id'], 'canal' => (string) $m['channel'], 'de' => (string) $m['from_addr'], 'a' => (string) $m['to_addr'],
                  'objet' => (string) $m['subject'], 'texte' => (string) $m['body'], 'le' => (string) $m['created_at'],
                  'smsStatut' => $m['sms_statut'] !== null ? (string) $m['sms_statut'] : null, 'smsStatutLe' => $m['sms_statut_at'] !== null ? (string) $m['sms_statut_at'] : null];
    }
    return ['messages' => $out];
}

/** POST fil */
function sf_fil(array $b): array
{
    $c = sf_candidat((int) ($b['cand'] ?? 0));
    if (!$c) out(['error' => 'introuvable'], 404);
    if (sf_homonyme($c)) out(['error' => 'homonyme'], 409);
    $canal = (string) ($b['canal'] ?? '');
    if (!in_array($canal, ['email', 'sms', 'note'], true)) out(['error' => 'canal'], 422);
    $texte = (string) ($b['texte'] ?? '');
    if (trim($texte) === '') out(['error' => 'texte'], 422);
    $tags = ['Suivi franchisé'];
    foreach ((array) ($b['tags'] ?? []) as $t) { $t = trim(str_replace(',', ' ', (string) $t)); if ($t !== '' && !in_array($t, $tags, true)) $tags[] = $t; }
    $a = mb_substr(trim((string) ($b['a'] ?? '')), 0, 255);
    $par = mb_substr(trim((string) ($b['par'] ?? '')) ?: 'Suivi franchisé', 0, 160);
    // L'issue réelle de l'envoi (le cockpit la dit) : un échec n'est jamais montré comme parti. Absent = « envoye ».
    $statut = (string) ($b['statut'] ?? 'envoye');
    if (!in_array($statut, ['envoye', 'echec', 'brouillon'], true)) out(['error' => 'statut'], 422);
    db()->prepare("INSERT INTO crm_messages (prospect, direction, channel, to_addr, subject, body, status, tags, created_by) VALUES (?, 'sortant', ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$c['name'], $canal, $canal === 'note' ? null : ($a ?: null), mb_substr((string) ($b['objet'] ?? ''), 0, 255) ?: null, $texte, $statut, mb_substr(implode(',', $tags), 0, 255), $par]);
    $id = (int) db()->lastInsertId();
    // Un SMS parti avec son id SMSAPI : l'accusé de réception (/sms/statut) se rattache à cette ligne.
    $smsId = trim((string) ($b['smsId'] ?? ''));
    if ($canal === 'sms' && $smsId !== '' && $statut === 'envoye') {
        if (!function_exists('sms_suivi_poser')) require_once __DIR__ . '/sms.php';
        sms_suivi_poser(db(), $id, ['sid' => $smsId, 'suivi' => true]);
    }
    db()->exec("INSERT INTO crm_settings (skey, svalue) VALUES ('state_seen', '1') ON DUPLICATE KEY UPDATE svalue = CAST(svalue AS UNSIGNED) + 1");
    return ['ok' => true, 'id' => $id];
}

/** POST dossier-statut */
function sf_dossier_statut(array $b): array
{
    $c = sf_candidat((int) ($b['cand'] ?? 0));
    if (!$c) out(['error' => 'introuvable'], 404);
    if (sf_homonyme($c)) out(['error' => 'homonyme'], 409);
    $statut = (string) ($b['statut'] ?? '');
    if (!in_array($statut, ['arrete', 'ouvert', 'abouti'], true)) out(['error' => 'statut'], 422);
    $par = mb_substr(trim((string) ($b['par'] ?? '')) ?: 'Suivi franchisé', 0, 160);
    $motif = trim((string) ($b['motif'] ?? ''));
    $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $date = (int) date('j') . ' ' . $mois[(int) date('n') - 1] . ' ' . date('Y');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ? FOR UPDATE')->execute(['state_rev']);
        $st = $pdo->prepare('SELECT closed, stage_idx, closed_stage_idx FROM crm_candidates WHERE id = ? FOR UPDATE');
        $st->execute([(int) $c['id']]);
        $cur = $st->fetch(PDO::FETCH_ASSOC);
        if (!$cur) { $pdo->rollBack(); out(['error' => 'introuvable'], 404); }
        $note = null;
        if ($statut === 'ouvert') {
            if ((int) $cur['closed'] === 1) {
                $back = $cur['closed_stage_idx'] !== null ? (int) $cur['closed_stage_idx'] : (int) $cur['stage_idx'];
                $pdo->prepare("UPDATE crm_candidates SET closed = 0, auto_archived = 0, closure_reason = NULL, closure_note = '', closed_date = '', closed_by = '', stage_idx = ?, stage_changed_at = NOW(), last_activity_at = NOW() WHERE id = ?")
                    ->execute([$back, (int) $c['id']]);
                $note = ['Parcours rouvert', $motif !== '' ? $motif : 'Rouvert depuis le Suivi franchisé.', 'Réouverture'];
            }
        } else {
            $raison = $statut === 'abouti' ? 'Parcours abouti — boutique ouverte' : ($motif !== '' ? $motif : 'Arrêt demandé depuis le Suivi franchisé');
            $texte = $motif !== '' ? $motif : 'Sans commentaire.';
            if ((int) $cur['closed'] === 0) {
                $pdo->prepare('UPDATE crm_candidates SET closed = 1, closure_reason = ?, closure_note = ?, closed_date = ?, closed_stage_idx = stage_idx, closed_by = ?, waiting = 0 WHERE id = ?')
                    ->execute([mb_substr($raison, 0, 255), $texte, $date, $par, (int) $c['id']]);
                $note = [$statut === 'abouti' ? "Dossier clôturé — $raison" : "Parcours arrêté — $raison", $texte, 'Arrêt parcours'];
            }
        }
        if ($note) {
            $pdo->prepare("INSERT INTO crm_messages (prospect, direction, channel, subject, body, status, tags, created_by) VALUES (?, 'sortant', 'note', ?, ?, 'envoye', ?, ?)")
                ->execute([$c['name'], $note[0], $note[1], $note[2], $par]);
            $pdo->exec("INSERT INTO crm_settings (skey, svalue) VALUES ('state_rev', '1') ON DUPLICATE KEY UPDATE svalue = CAST(svalue AS UNSIGNED) + 1");
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    return ['ok' => true, 'change' => $note !== null, 'statut' => $statut];
}
