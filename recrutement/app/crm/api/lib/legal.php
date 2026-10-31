<?php
declare(strict_types=1);

/*
 * Légal (client, oct. 2026 : « une section légal, contrat et autres » ;
 * proposition validée : suivi DIP → signature par candidat, documents de la
 * marque à tenir à jour avec leur expiration, Conditions du contrat rangées
 * là).
 *
 *  - GET /legal/suivi : ce que le serveur sait des contrats de chaque
 *    candidat — DIP et contrat GÉNÉRÉS (crm_documents des modèles `dip` et
 *    `dip-annexe-7`) et envois DocuSign (notes « Signature demandée — … » du
 *    fil). Les dates d'étape (DIP remis, signé) et le délai légal se lisent
 *    dans l'état du CRM, côté écran.
 *  - crm_legal_docs : le registre des documents de la marque (catégorie, nom,
 *    fichier EN BASE, date du document, expiration, rappel N jours avant,
 *    annexe du DIP qu'il alimente). « Joindre à l'annexe N » COPIE le fichier
 *    dans les pièces jointes du modèle de l'annexe (crm_template_files) et le
 *    remplace à chaque nouvelle version déposée : le registre reste la seule
 *    source des pièces de la marque.
 *  - Annexe du CONTRAT (client : « mettre aussi annexe du contrat, de la même
 *    façon que celui du DIP ») : un numéro d'annexe du contrat de franchise
 *    (le modèle `dip-annexe-7`) ; le fichier devient une pièce jointe de ce
 *    modèle, nommée « Annexe N — <document> », et part avec le contrat
 *    (étape Signature, et dans le dossier du DIP comme projet de contrat).
 *    Un même document peut être annexe du DIP ET du contrat.
 */

const LEGAL_CATEGORIES = ['marque', 'societe', 'finances', 'marche', 'assurances', 'rgpd', 'contrats', 'autre'];
const LEGAL_MAX_OCTETS = 8 * 1024 * 1024;
const LEGAL_CONTRAT_MAX = 20;   // numéros d'annexe du contrat proposés

/** Les documents attendus, posés UNE fois (sans fichier : « à déposer »). */
const LEGAL_ATTENDUS = [
    ['marque', "Certificats d'enregistrement de la marque", 'dip-annexe-2'],
    ['marche', 'État général du marché', 'dip-annexe-3'],
    ['finances', 'Bilans et comptes de résultat — trois derniers exercices', 'dip-annexe-5'],
    ['societe', 'Extrait de la Banque-Carrefour des Entreprises', 'dip-annexe-5'],
    ['societe', 'Statuts de la société', ''],
    ['assurances', 'Assurance responsabilité civile professionnelle', ''],
    ['rgpd', 'Politique de confidentialité et registre des traitements', ''],
];

function legal_schema(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    if (setting('legal_schema_v') !== '1') {
        db()->exec("CREATE TABLE IF NOT EXISTS crm_legal_docs (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            categorie VARCHAR(16) NOT NULL DEFAULT 'autre',
            nom VARCHAR(190) NOT NULL,
            fichier_nom VARCHAR(190) NULL, mime VARCHAR(100) NULL, taille INT UNSIGNED NULL,
            data LONGBLOB NULL,
            date_doc DATE NULL, expire_le DATE NULL,
            rappel_jours SMALLINT UNSIGNED NOT NULL DEFAULT 30,
            annexe_code VARCHAR(40) NULL, template_file_id INT UNSIGNED NULL,
            notes TEXT NULL,
            par VARCHAR(160) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        setting_put('legal_schema_v', '1');
    }
    if (setting('legal_schema_v') === '1') {
        try {
            $cols = array_column(db()->query('SHOW COLUMNS FROM crm_legal_docs')->fetchAll(), 'Field');
            if (!in_array('contrat_annexe', $cols, true)) db()->exec('ALTER TABLE crm_legal_docs ADD COLUMN contrat_annexe TINYINT UNSIGNED NULL AFTER template_file_id');
            if (!in_array('contrat_tf_id', $cols, true)) db()->exec('ALTER TABLE crm_legal_docs ADD COLUMN contrat_tf_id INT UNSIGNED NULL AFTER contrat_annexe');
            setting_put('legal_schema_v', '2');
        } catch (Throwable $e) { error_log('legal_schema v2 : ' . $e->getMessage()); }
    }
    // v3 : crm_documents.piece — ce qu'est un fichier déposé du parcours légal (DIP signé
    // par DocuSign, scan de la confirmation de remise, contrat signé), lu par le suivi.
    if (setting('legal_schema_v') === '2') {
        try {
            $cols = array_column(db()->query('SHOW COLUMNS FROM crm_documents')->fetchAll(), 'Field');
            if (!in_array('piece', $cols, true)) db()->exec('ALTER TABLE crm_documents ADD COLUMN piece VARCHAR(40) NULL');
            setting_put('legal_schema_v', '3');
        } catch (Throwable $e) { error_log('legal_schema v3 : ' . $e->getMessage()); }
    }
    if (setting('legal_docs_2026_10') === null) {
        try {
            if (!(int) db()->query('SELECT COUNT(*) FROM crm_legal_docs')->fetchColumn()) {
                $st = db()->prepare('INSERT INTO crm_legal_docs (categorie, nom, annexe_code, par) VALUES (?,?,?,?)');
                foreach (LEGAL_ATTENDUS as [$cat, $nom, $code]) $st->execute([$cat, $nom, $code !== '' ? $code : null, 'CRM']);
            }
            setting_put('legal_docs_2026_10', date('c'));
        } catch (Throwable $e) { error_log('legal_docs_2026_10 : ' . $e->getMessage()); }
    }
    // L'annexe 5 du contrat (art. « modèle de pratique comptable présenté en
    // Annexe 5 ») : attendue elle aussi, posée UNE fois.
    if (setting('legal_contrat_2026_10') === null && setting('legal_schema_v') === '2') {
        try {
            $q = db()->prepare('SELECT COUNT(*) FROM crm_legal_docs WHERE contrat_annexe = 5 OR nom LIKE ?');
            $q->execute(['%pratique comptable%']);
            if (!(int) $q->fetchColumn()) {
                db()->prepare('INSERT INTO crm_legal_docs (categorie, nom, contrat_annexe, par) VALUES (?,?,?,?)')
                    ->execute(['finances', 'Modèle de pratique comptable', 5, 'CRM']);
            }
            setting_put('legal_contrat_2026_10', date('c'));
        } catch (Throwable $e) { error_log('legal_contrat_2026_10 : ' . $e->getMessage()); }
    }
}

/** Le modèle du contrat de franchise (l'annexe 7 du DIP), ou null. */
function legal_contrat_modele(): ?array
{
    try {
        $t = db()->query("SELECT id, name FROM crm_doc_templates WHERE code = 'dip-annexe-7' ORDER BY id LIMIT 1")->fetch();
        return $t ? ['id' => (int) $t['id'], 'nom' => (string) $t['name']] : null;
    } catch (Throwable $e) { return null; }
}

/** L'état d'un document : a_deposer · expire · bientot · ok. */
function legal_etat(array $r): string
{
    if (empty($r['taille'])) return 'a_deposer';
    if (!empty($r['expire_le'])) {
        $j = (int) floor((strtotime((string) $r['expire_le']) - strtotime(date('Y-m-d'))) / 86400);
        if ($j < 0) return 'expire';
        if ($j <= (int) $r['rappel_jours']) return 'bientot';
    }
    return 'ok';
}

function legal_json(array $r, array $annexes): array
{
    $code = (string) ($r['annexe_code'] ?? '');
    return ['id' => (int) $r['id'], 'categorie' => (string) $r['categorie'], 'nom' => (string) $r['nom'],
        'fichier' => (string) ($r['fichier_nom'] ?? ''), 'mime' => (string) ($r['mime'] ?? ''), 'taille' => (int) ($r['taille'] ?? 0),
        'dateDoc' => (string) ($r['date_doc'] ?? ''), 'expireLe' => (string) ($r['expire_le'] ?? ''), 'rappelJours' => (int) $r['rappel_jours'],
        'annexe' => $code, 'annexeNom' => $annexes[$code]['nom'] ?? '', 'jointAuDip' => !empty($r['template_file_id']),
        'contratAnnexe' => isset($r['contrat_annexe']) && $r['contrat_annexe'] !== null ? (int) $r['contrat_annexe'] : null,
        'jointAuContrat' => !empty($r['contrat_tf_id']),
        'notes' => (string) ($r['notes'] ?? ''), 'par' => (string) ($r['par'] ?? ''), 'majLe' => (string) $r['updated_at'],
        'etat' => legal_etat($r)];
}

/** Les annexes du DIP qui exigent une pièce jointe (modèles `dip-annexe-N`). */
function legal_annexes(): array
{
    $out = [];
    try {
        foreach (db()->query("SELECT id, code, name, piece_exigee FROM crm_doc_templates WHERE code LIKE 'dip-annexe-%' ORDER BY id")->fetchAll() as $t) {
            $out[(string) $t['code']] = ['id' => (int) $t['id'], 'code' => (string) $t['code'], 'nom' => (string) $t['name'], 'piece' => !empty($t['piece_exigee'])];
        }
    } catch (Throwable $e) { /* modèles absents ou colonne piece_exigee manquante */
        try {
            foreach (db()->query("SELECT id, code, name FROM crm_doc_templates WHERE code LIKE 'dip-annexe-%' ORDER BY id")->fetchAll() as $t) {
                $out[(string) $t['code']] = ['id' => (int) $t['id'], 'code' => (string) $t['code'], 'nom' => (string) $t['name'], 'piece' => false];
            }
        } catch (Throwable $e2) { /* pas de modèles */ }
    }
    return $out;
}

function legal_docs(): array
{
    legal_schema();
    $annexes = legal_annexes();
    $rows = db()->query('SELECT id, categorie, nom, fichier_nom, mime, taille, date_doc, expire_le, rappel_jours, annexe_code, template_file_id, contrat_annexe, contrat_tf_id, notes, par, updated_at FROM crm_legal_docs ORDER BY FIELD(categorie, ' . implode(',', array_map(fn ($c) => "'$c'", LEGAL_CATEGORIES)) . '), nom')->fetchAll();
    $docs = array_map(fn ($r) => legal_json($r, $annexes), $rows);
    return ['docs' => $docs, 'annexes' => array_values($annexes), 'contrat' => legal_contrat_modele(), 'contratMax' => LEGAL_CONTRAT_MAX,
        'aRenouveler' => count(array_filter($docs, fn ($d) => in_array($d['etat'], ['expire', 'bientot'], true)))];
}

/** POST /legal/docs (création) et PUT /legal/docs/{id} : les champs présents. */
function legal_doc_enregistrer(?int $id, array $b): array
{
    legal_schema();
    $set = [];
    if (array_key_exists('nom', $b)) $set['nom'] = mb_substr(trim((string) $b['nom']), 0, 190);
    if (array_key_exists('categorie', $b)) $set['categorie'] = in_array($b['categorie'], LEGAL_CATEGORIES, true) ? $b['categorie'] : 'autre';
    foreach (['dateDoc' => 'date_doc', 'expireLe' => 'expire_le'] as $k => $col) {
        if (array_key_exists($k, $b)) $set[$col] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $b[$k]) ? (string) $b[$k] : null;
    }
    if (array_key_exists('rappelJours', $b)) $set['rappel_jours'] = max(0, min(365, (int) $b['rappelJours']));
    if (array_key_exists('notes', $b)) $set['notes'] = trim((string) $b['notes']) !== '' ? mb_substr(trim((string) $b['notes']), 0, 4000) : null;
    if (array_key_exists('annexe', $b)) $set['annexe_code'] = preg_match('/^dip-annexe-\d{1,2}$/', (string) $b['annexe']) ? (string) $b['annexe'] : null;
    if (array_key_exists('contratAnnexe', $b)) {
        $n = (int) $b['contratAnnexe'];
        $set['contrat_annexe'] = $n >= 1 && $n <= LEGAL_CONTRAT_MAX ? $n : null;
    }
    if (isset($set['nom']) && $set['nom'] === '') return ['error' => 'nom', 'message' => 'Le nom du document est requis.', 'code' => 422];
    if ($id === null) {
        if (!isset($set['nom'])) return ['error' => 'nom', 'message' => 'Le nom du document est requis.', 'code' => 422];
        $set['par'] = (string) (crm_current_user()['name'] ?? '');
        $cols = array_keys($set);
        db()->prepare('INSERT INTO crm_legal_docs (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($set));
        $id = (int) db()->lastInsertId();
        audit_log('legal_doc', 'legal', (string) $set['nom'], 'ajouté');
    } elseif ($set) {
        // une autre annexe : la pièce jointe à l'ancienne lui est retirée
        if (array_key_exists('annexe_code', $set)) legal_detacher($id);
        $val = array_values($set); $val[] = $id;
        db()->prepare('UPDATE crm_legal_docs SET ' . implode(', ', array_map(fn ($k) => "$k = ?", array_keys($set))) . ', updated_at = NOW() WHERE id = ?')->execute($val);
        // annexe du contrat : la pièce suit son numéro (renommée), ou part s'il est retiré
        if (array_key_exists('contrat_annexe', $set)) {
            if ($set['contrat_annexe'] === null) legal_detacher_contrat($id);
            else {
                $q = db()->prepare('SELECT contrat_tf_id, taille FROM crm_legal_docs WHERE id = ?'); $q->execute([$id]);
                $r = $q->fetch();
                if ($r && (!empty($r['contrat_tf_id']) || !empty($r['taille']))) {
                    $err = legal_joindre_contrat($id);
                    if ($err !== '') return ['ok' => true, 'avertissement' => $err] + legal_docs();
                }
            }
        }
    }
    return ['ok' => true] + legal_docs();
}

/** Retire la pièce que ce document avait posée sur une annexe du DIP. */
function legal_detacher(int $id): void
{
    $st = db()->prepare('SELECT template_file_id FROM crm_legal_docs WHERE id = ?');
    $st->execute([$id]);
    $tf = (int) ($st->fetchColumn() ?: 0);
    if ($tf) {
        try { db()->prepare("DELETE FROM crm_template_files WHERE id = ? AND file_path = ''")->execute([$tf]); } catch (Throwable $e) { /* déjà retirée */ }
        db()->prepare('UPDATE crm_legal_docs SET template_file_id = NULL WHERE id = ?')->execute([$id]);
    }
}

/**
 * Pose (ou remplace) le fichier du document sur l'annexe du DIP qu'il
 * alimente : une pièce jointe du modèle, en base (`data`), au nom du
 * document. Rend '' ou l'erreur.
 */
function legal_joindre(int $id): string
{
    $st = db()->prepare('SELECT nom, fichier_nom, mime, data, annexe_code, template_file_id FROM crm_legal_docs WHERE id = ?');
    $st->execute([$id]);
    $d = $st->fetch();
    if (!$d) return 'Document introuvable.';
    if ($d['data'] === null || $d['data'] === '') return 'Déposez d’abord le fichier.';
    $annexes = legal_annexes();
    $a = $annexes[(string) ($d['annexe_code'] ?? '')] ?? null;
    if (!$a) return 'Choisissez l’annexe du DIP.';
    ensure_template_files_table();
    if (!upload_data_col('crm_template_files')) return 'Les pièces jointes des modèles ne peuvent pas être gardées en base (privilège ALTER manquant).';
    $ext = strtolower(pathinfo((string) $d['fichier_nom'], PATHINFO_EXTENSION));
    $label = mb_substr((string) $d['nom'], 0, 190) . ($ext !== '' ? '.' . $ext : '');
    $tf = (int) ($d['template_file_id'] ?? 0);
    $existe = false;
    if ($tf) {
        $q = db()->prepare('SELECT template_id FROM crm_template_files WHERE id = ?');
        $q->execute([$tf]);
        $existe = (int) $q->fetchColumn() === $a['id'];
    }
    if ($existe) {
        db()->prepare("UPDATE crm_template_files SET name = ?, file_path = '', mime = ?, data = ? WHERE id = ?")->execute([$label, $d['mime'], $d['data'], $tf]);
    } else {
        if ($tf) legal_detacher($id);
        $pos = (int) (db()->query('SELECT COALESCE(MAX(position),-1)+1 FROM crm_template_files WHERE template_id = ' . $a['id'])->fetchColumn() ?: 0);
        db()->prepare('INSERT INTO crm_template_files (template_id, name, file_path, mime, position, data) VALUES (?,?,?,?,?,?)')
            ->execute([$a['id'], $label, '', $d['mime'], $pos, $d['data']]);
        db()->prepare('UPDATE crm_legal_docs SET template_file_id = ? WHERE id = ?')->execute([(int) db()->lastInsertId(), $id]);
    }
    audit_log('legal_doc', 'legal', (string) $d['nom'], 'joint à ' . $a['nom']);
    return '';
}

/** Retire la pièce que ce document avait posée sur le contrat. */
function legal_detacher_contrat(int $id): void
{
    $st = db()->prepare('SELECT contrat_tf_id FROM crm_legal_docs WHERE id = ?');
    $st->execute([$id]);
    $tf = (int) ($st->fetchColumn() ?: 0);
    if ($tf) {
        try { db()->prepare("DELETE FROM crm_template_files WHERE id = ? AND file_path = ''")->execute([$tf]); } catch (Throwable $e) { /* déjà retirée */ }
        db()->prepare('UPDATE crm_legal_docs SET contrat_tf_id = NULL WHERE id = ?')->execute([$id]);
    }
}

/**
 * Pose (ou remplace) le fichier du document comme annexe N du contrat de
 * franchise : une pièce jointe du modèle `dip-annexe-7`, en base, nommée
 * « Annexe N — <document> », rangée à son numéro. Rend '' ou l'erreur.
 */
function legal_joindre_contrat(int $id): string
{
    $st = db()->prepare('SELECT nom, fichier_nom, mime, data, contrat_annexe, contrat_tf_id FROM crm_legal_docs WHERE id = ?');
    $st->execute([$id]);
    $d = $st->fetch();
    if (!$d) return 'Document introuvable.';
    if ($d['data'] === null || $d['data'] === '') return 'Déposez d’abord le fichier.';
    $n = (int) ($d['contrat_annexe'] ?? 0);
    if ($n < 1) return 'Choisissez le numéro d’annexe du contrat.';
    $c = legal_contrat_modele();
    if (!$c) return 'Le modèle du contrat de franchise est introuvable (Paramètres → Documents).';
    ensure_template_files_table();
    if (!upload_data_col('crm_template_files')) return 'Les pièces jointes des modèles ne peuvent pas être gardées en base (privilège ALTER manquant).';
    $ext = strtolower(pathinfo((string) $d['fichier_nom'], PATHINFO_EXTENSION));
    $label = mb_substr('Annexe ' . $n . ' — ' . (string) $d['nom'], 0, 190) . ($ext !== '' ? '.' . $ext : '');
    $tf = (int) ($d['contrat_tf_id'] ?? 0);
    $existe = false;
    if ($tf) {
        $q = db()->prepare('SELECT template_id FROM crm_template_files WHERE id = ?');
        $q->execute([$tf]);
        $existe = (int) $q->fetchColumn() === $c['id'];
    }
    // rangée à son numéro d'annexe (les pièces du modèle partent dans cet ordre)
    $pos = 1000 + $n;
    if ($existe) {
        db()->prepare("UPDATE crm_template_files SET name = ?, file_path = '', mime = ?, data = ?, position = ? WHERE id = ?")->execute([$label, $d['mime'], $d['data'], $pos, $tf]);
    } else {
        if ($tf) legal_detacher_contrat($id);
        db()->prepare('INSERT INTO crm_template_files (template_id, name, file_path, mime, position, data) VALUES (?,?,?,?,?,?)')
            ->execute([$c['id'], $label, '', $d['mime'], $pos, $d['data']]);
        db()->prepare('UPDATE crm_legal_docs SET contrat_tf_id = ? WHERE id = ?')->execute([(int) db()->lastInsertId(), $id]);
    }
    audit_log('legal_doc', 'legal', (string) $d['nom'], 'annexe ' . $n . ' du contrat');
    return '';
}

/** POST /legal/docs/{id}/fichier (multipart `file`) : la nouvelle version du document. */
function legal_deposer(int $id): array
{
    legal_schema();
    $f = $_FILES['file'] ?? null;
    if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
        return ['error' => 'upload', 'message' => 'Fichier non reçu (8 Mo au plus).', 'code' => 422];
    }
    if ((int) $f['size'] > LEGAL_MAX_OCTETS) return ['error' => 'trop_lourd', 'message' => 'Fichier trop lourd (8 Mo au plus).', 'code' => 422];
    $data = (string) file_get_contents((string) $f['tmp_name']);
    $mime = str_starts_with($data, '%PDF-') ? 'application/pdf' : (str_starts_with($data, "\xFF\xD8\xFF") ? 'image/jpeg'
        : (str_starts_with($data, "\x89PNG") ? 'image/png' : (str_starts_with($data, "PK\x03\x04") && preg_match('/\.docx$/i', (string) $f['name']) ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' : '')));
    if ($mime === '') return ['error' => 'type', 'message' => 'PDF, JPEG, PNG ou DOCX seulement.', 'code' => 422];
    $nom = mb_substr(trim((string) ($f['name'] ?? 'document')), 0, 190) ?: 'document';
    $st = db()->prepare('UPDATE crm_legal_docs SET fichier_nom = ?, mime = ?, taille = ?, data = ?, date_doc = COALESCE(date_doc, CURDATE()), par = ?, updated_at = NOW() WHERE id = ?');
    $st->execute([$nom, $mime, strlen($data), $data, (string) (crm_current_user()['name'] ?? ''), $id]);
    if (!$st->rowCount()) return ['error' => 'not_found', 'code' => 404];
    $q = db()->prepare('SELECT nom, template_file_id, contrat_annexe, contrat_tf_id FROM crm_legal_docs WHERE id = ?');
    $q->execute([$id]);
    $d = $q->fetch();
    audit_log('legal_doc', 'legal', (string) $d['nom'], 'nouvelle version');
    // une pièce déjà jointe au DIP suit la nouvelle version ; l'annexe du
    // contrat aussi — et un numéro choisi avant le dépôt reçoit son fichier
    $err = !empty($d['template_file_id']) ? legal_joindre($id) : '';
    if (!empty($d['contrat_annexe'])) {
        $e2 = legal_joindre_contrat($id);
        if ($e2 !== '') $err = trim($err . ' ' . $e2);
    }
    return ['ok' => true, 'avertissement' => $err] + legal_docs();
}

function legal_servir(int $id, bool $dl): void
{
    legal_schema();
    $st = db()->prepare('SELECT fichier_nom, mime, data FROM crm_legal_docs WHERE id = ?');
    $st->execute([$id]);
    $d = $st->fetch();
    if (!$d || $d['data'] === null) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo 'Fichier absent.'; exit; }
    header('Content-Type: ' . ($d['mime'] ?: 'application/octet-stream'));
    header('Content-Length: ' . strlen((string) $d['data']));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . ($dl ? 'attachment' : 'inline') . '; filename="' . rawurlencode((string) $d['fichier_nom']) . '"');
    echo $d['data'];
    exit;
}

/** GET /legal/suivi : DIP et contrat générés, envois DocuSign, par candidat (nom). */
function legal_suivi(): array
{
    $docs = [];
    try {
        // DIP, contrat, contrat d'associé, convention de prêt, pacte d'actionnaires : date du
        // dernier généré ; avenants : leur nombre (un avenant régénéré garde son nom
        // « Avenant n° N — … » : compté une fois).
        // L'annexe 7 générée AVEC le DIP (le projet de contrat du dossier : un DIP classé à la
        // même étape dans les dix minutes) n'est pas le contrat : seule, elle l'est.
        $q = db()->query("SELECT d.prospect, t.code, MAX(d.created_at) le, COUNT(DISTINCT d.name) n FROM crm_documents d JOIN crm_doc_templates t ON t.id = d.template_id
                           WHERE t.code IN ('dip', 'dip-annexe-7', 'contrat-associe', 'avenant-contrat', 'convention-pret', 'pacte-actionnaires') AND d.prospect IS NOT NULL AND d.prospect <> ''
                             AND NOT (t.code = 'dip-annexe-7' AND EXISTS (SELECT 1 FROM crm_documents d2 JOIN crm_doc_templates t2 ON t2.id = d2.template_id
                                       WHERE t2.code = 'dip' AND d2.prospect = d.prospect AND d2.stage_label <=> d.stage_label AND ABS(TIMESTAMPDIFF(SECOND, d2.created_at, d.created_at)) <= 600))
                           GROUP BY d.prospect, t.code");
        $cle = ['dip' => 'dip', 'dip-annexe-7' => 'contrat', 'contrat-associe' => 'associe', 'avenant-contrat' => 'avenantLe', 'convention-pret' => 'pret', 'pacte-actionnaires' => 'pacte'];
        foreach ($q->fetchAll() as $r) {
            $p = (string) $r['prospect'];
            $docs[$p][$cle[(string) $r['code']]] = (string) $r['le'];
            if ($r['code'] === 'avenant-contrat') $docs[$p]['avenants'] = (int) $r['n'];
        }
    } catch (Throwable $e) { /* pas de modèles DIP */ }
    $signatures = [];
    try {
        $q = db()->query("SELECT prospect, subject, created_at FROM crm_messages WHERE tags LIKE '%DocuSign%' AND prospect IS NOT NULL ORDER BY created_at");
        foreach ($q->fetchAll() as $r) {
            $signatures[(string) $r['prospect']][] = ['le' => (string) $r['created_at'], 'doc' => preg_replace('/^Signature demandée — /u', '', (string) $r['subject'])];
        }
    } catch (Throwable $e) { /* pas de messages */ }
    // Date de remise du DIP retenue pour le candidat (assistant DIP → contrat, Générer) : les 31 jours en partent.
    // « Prêt de la marque » (pacte_pret, posé après les 31 jours dans l'assistant, étape
    // Contrat, ou à la génération du pacte) : avec lui, la convention de prêt et le pacte d'actionnaires
    // accompagnent le contrat.
    $remise = [];
    $pret = [];
    try {
        $q = db()->query("SELECT prospect, var_key, valeur FROM crm_doc_valeurs WHERE var_key IN ('date_signature_dip', 'pacte_pret') AND valeur NOT IN ('', '[-]')");
        foreach ($q->fetchAll() as $r) {
            if ($r['var_key'] === 'pacte_pret') $pret[(string) $r['prospect']] = mb_strtolower(trim((string) $r['valeur'])) === 'oui';
            else $remise[(string) $r['prospect']] = (string) $r['valeur'];
        }
    } catch (Throwable $e) { /* table absente */ }
    // Pièces signées déposées (DocuSign se fait à la main) : la dernière de chaque sorte, avec
    // son fichier. Un DIP / contrat signé déposé compte aussi comme son « DocuSign » (les écrans
    // lisent `docusign` : le DIP signé, puis le contrat signé, y figurent).
    $pieces = [];
    try {
        legal_schema();
        $q = db()->query("SELECT id, prospect, piece, name, file_path, created_at FROM crm_documents WHERE piece IS NOT NULL AND prospect IS NOT NULL ORDER BY created_at, id");
        foreach ($q->fetchAll() as $r) {
            $p = (string) $r['prospect'];
            $pieces[$p][(string) $r['piece']] = ['id' => (int) $r['id'], 'le' => (string) $r['created_at'], 'nom' => (string) $r['name'], 'url' => (string) $r['file_path']];
            if ($r['piece'] === 'dip-docusign') $signatures[$p][] = ['le' => (string) $r['created_at'], 'doc' => 'DIP signé (DocuSign)', 'signe' => true];
            if ($r['piece'] === 'contrat-docusign') $signatures[$p][] = ['le' => (string) $r['created_at'], 'doc' => 'Contrat signé (DocuSign)', 'signe' => true];
        }
    } catch (Throwable $e) { /* colonne absente */ }
    return ['docs' => (object) $docs, 'docusign' => (object) $signatures, 'remise' => (object) $remise, 'pretMarque' => (object) $pret, 'pieces' => (object) $pieces];
}

/**
 * Les pièces SIGNÉES du parcours légal, déposées à la main (client, 31 oct. 2026 :
 * « l'envoi par DocuSign ne se fait pas par API ; une fois signé par DocuSign j'upload le
 * fichier, renommé automatiquement « xxxx numéro DIP - DocuSign.pdf » ; rajouter aussi le
 * scan de la confirmation de remise du DIP »). Clé => [libellé, suffixe du nom, étape
 * (motif du nom), types acceptés].
 */
const LEGAL_PIECES = [
    'dip-docusign'     => ['DIP signé (DocuSign)', 'DocuSign', '/\bdip\b/i', ['pdf']],
    'dip-remise'       => ['Confirmation de remise du DIP (scan)', 'Confirmation de remise', '/\bdip\b/i', ['pdf', 'jpg', 'jpeg', 'png']],
    'contrat-docusign' => ['Contrat signé (DocuSign)', 'Contrat - DocuSign', '/signature/i', ['pdf']],
];

/**
 * POST /legal/piece — dépôt PAR MORCEAUX de 1,5 Mo (multipart : id, n, total, taille, nom,
 * prospect, piece, morceau) : la limite d'envoi de PHP en production est basse, un DIP signé
 * ou un scan la dépasse. Au dernier morceau le fichier rejoint les documents du candidat, à
 * son étape, renommé « <candidat> <n° du DIP> - DocuSign.pdf ».
 */
function legal_piece_deposer(?string $user): array
{
    legal_schema();
    $nom = trim((string) ($_POST['prospect'] ?? ''));
    $piece = (string) ($_POST['piece'] ?? '');
    $id = (string) ($_POST['id'] ?? '');
    $n = (int) ($_POST['n'] ?? -1);
    $total = (int) ($_POST['total'] ?? 0);
    $taille = (int) ($_POST['taille'] ?? 0);
    if (!isset(LEGAL_PIECES[$piece])) return ['code' => 422, 'error' => 'piece', 'message' => 'Pièce inconnue.'];
    [$libelle, $suffixe, $motif, $types] = LEGAL_PIECES[$piece];
    if (!preg_match('/^[a-f0-9]{32}$/', $id) || $n < 0 || $total < 1 || $n >= $total || $total > 40 || $taille < 1) return ['code' => 422, 'error' => 'morceau', 'message' => 'Envoi incomplet.'];
    if ($taille > 40 * 1024 * 1024) return ['code' => 422, 'error' => 'taille', 'message' => 'Fichier trop lourd (40 Mo au plus).'];
    $st = db()->prepare('SELECT COUNT(*) FROM crm_candidates WHERE name = ?');
    $st->execute([$nom]);
    if ($nom === '' || !(int) $st->fetchColumn()) return ['code' => 404, 'error' => 'introuvable', 'message' => 'Candidat introuvable.'];
    $m = $_FILES['morceau'] ?? null;
    if (!$m || ($m['error'] ?? 1) !== UPLOAD_ERR_OK) {
        $trop = $m && in_array($m['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        return ['code' => 422, 'error' => 'fichier', 'message' => $trop ? 'Morceau refusé par le serveur (limite ' . ini_get('upload_max_filesize') . ').' : 'Aucun fichier reçu.'];
    }
    $tmp = sys_get_temp_dir() . '/legal-piece-' . $id . '.part';
    $bout = (string) file_get_contents((string) $m['tmp_name']);
    if ($n === 0) file_put_contents($tmp, $bout);
    elseif (is_file($tmp)) file_put_contents($tmp, $bout, FILE_APPEND);
    else return ['code' => 422, 'error' => 'morceau', 'message' => 'Envoi interrompu : recommencez.'];
    if ($n < $total - 1) return ['ok' => true, 'suite' => true];
    // Dernier morceau : le fichier complet, vérifié.
    $data = (string) @file_get_contents($tmp);
    @unlink($tmp);
    if (strlen($data) !== $taille) return ['code' => 422, 'error' => 'taille', 'message' => 'Fichier incomplet : recommencez.'];
    $vrai = str_starts_with($data, '%PDF-') ? 'pdf' : (str_starts_with($data, "\xFF\xD8\xFF") ? 'jpg' : (str_starts_with($data, "\x89PNG") ? 'png' : ''));
    if ($vrai === '' || !in_array($vrai, $types, true)) {
        return ['code' => 422, 'error' => 'type', 'message' => $libelle . ' : ' . (count($types) > 1 ? 'un PDF, un JPG ou un PNG' : 'un PDF') . ' est attendu.'];
    }
    // Le nom : « <candidat> <n° du DIP> - DocuSign » (n° retenu à la génération du DIP).
    $num = '';
    try {
        $q = db()->prepare("SELECT valeur FROM crm_doc_valeurs WHERE prospect = ? AND var_key = 'dip_numero'");
        $q->execute([$nom]);
        $num = trim((string) ($q->fetchColumn() ?: ''));
    } catch (Throwable $e) { /* pas de valeurs retenues */ }
    if ($num === '' || preg_match('/^\[.*\]$/', $num)) $num = 'DIP';
    $etape = '';
    foreach (db()->query('SELECT name FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_COLUMN) as $e) {
        if (preg_match($motif, (string) $e)) { $etape = (string) $e; break; }
    }
    $dir = __DIR__ . '/../../uploads/documents';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return ['code' => 500, 'error' => 'dossier', 'message' => 'Dossier des documents inaccessible.'];
    $fichier = bin2hex(random_bytes(6)) . '.' . $vrai;
    if (@file_put_contents("$dir/$fichier", $data) === false) return ['code' => 500, 'error' => 'ecriture', 'message' => 'Fichier non enregistré (dossier des documents en lecture seule).'];
    $libNom = mb_substr("$nom $num - $suffixe", 0, 200);
    $mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'][$vrai];
    db()->prepare("INSERT INTO crm_documents (name, prospect, stage_label, status, body, file_path, mime, source_kind, created_by, piece) VALUES (?,?,?,'signe','',?,?,'televerse',?,?)")
        ->execute([$libNom, $nom, $etape !== '' ? $etape : null, '/crm/uploads/documents/' . $fichier, $mime, $user !== null ? mb_substr($user, 0, 160) : null, $piece]);
    $docId = (int) db()->lastInsertId();
    audit_log('legal_piece', 'document', $libNom, ['piece' => $piece]);
    return ['ok' => true, 'id' => $docId, 'nom' => "$libNom.$vrai"];
}

function legal_route(string $method, string $path): ?array
{
    $code = static function (array $r): array { if (isset($r['code'])) { http_response_code((int) $r['code']); unset($r['code']); } return $r; };
    if ($method === 'GET' && $path === '/legal/suivi') return legal_suivi();
    if ($method === 'POST' && $path === '/legal/piece') { $u = crm_current_user(); return $code(legal_piece_deposer($u['name'] ?? null)); }
    if ($path === '/legal/docs') {
        if ($method === 'GET') return legal_docs();
        if ($method === 'POST') return $code(legal_doc_enregistrer(null, body()));
        return null;
    }
    if (preg_match('#^/legal/docs/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        if ($method === 'PUT') return $code(legal_doc_enregistrer($id, body()));
        if ($method === 'DELETE') {
            legal_schema();
            legal_detacher($id);
            legal_detacher_contrat($id);
            $st = db()->prepare('SELECT nom FROM crm_legal_docs WHERE id = ?'); $st->execute([$id]);
            $nom = (string) ($st->fetchColumn() ?: '');
            db()->prepare('DELETE FROM crm_legal_docs WHERE id = ?')->execute([$id]);
            if ($nom !== '') audit_log('legal_doc', 'legal', $nom, 'retiré');
            return ['ok' => true] + legal_docs();
        }
        return null;
    }
    if (preg_match('#^/legal/docs/(\d+)/fichier$#', $path, $m)) {
        if ($method === 'POST') return $code(legal_deposer((int) $m[1]));
        if ($method === 'GET') legal_servir((int) $m[1], !empty($_GET['dl']));
        return null;
    }
    if ($method === 'POST' && preg_match('#^/legal/docs/(\d+)/annexe$#', $path, $m)) {
        legal_schema();
        $b = body();
        if (array_key_exists('annexe', $b)) legal_doc_enregistrer((int) $m[1], ['annexe' => $b['annexe']]);
        $err = legal_joindre((int) $m[1]);
        if ($err !== '') { http_response_code(422); return ['error' => 'annexe', 'message' => $err]; }
        return ['ok' => true] + legal_docs();
    }
    if ($method === 'POST' && preg_match('#^/legal/docs/(\d+)/detacher$#', $path, $m)) {
        legal_schema();
        legal_detacher((int) $m[1]);
        return ['ok' => true] + legal_docs();
    }
    return null;
}
