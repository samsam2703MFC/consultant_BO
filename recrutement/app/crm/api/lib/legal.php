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
 *  - BILINGUE (client, 31 oct. 2026 : « tous les documents du Registre légal doivent
 *    être bilingues, un en FR et un en NL, selon la langue du candidat ») : chaque
 *    document du registre porte un fichier FR et, s'il existe, un fichier NL (colonnes
 *    `*_nl`, nom NL facultatif). « Joindre » pose alors DEUX pièces sur le modèle
 *    (lang 'fr' et 'nl') ; sans version NL, une seule, pour toutes les langues. Le
 *    candidat reçoit celle de sa langue (`tr_annexes_langue` sur les pièces de modèle),
 *    la française à défaut — et l'aperçu de l'e-mail le dit.
 */

const LEGAL_CATEGORIES = ['marque', 'societe', 'finances', 'marche', 'assurances', 'rgpd', 'contrats', 'autre'];
const LEGAL_MAX_OCTETS = 8 * 1024 * 1024;
const LEGAL_CONTRAT_MAX = 30;   // numéros d'annexe proposés pour le contrat

/**
 * UNE série d'annexes pour le DIP et le contrat (client, 1er nov. 2026 : « série unique de
 * document, choisis la plus complète ») : 0 à 13 = le DIP, 14 = l'étude certifiée, 15 = la
 * déclaration d'apport, 16 = le modèle de pratique comptable, 17 et 18 = annexes du DIP v29
 * (redevances, contrôles), 19 = créer sa société (DIP v66), 20 = communication et concept (DIP v67), puis 21 à 30 libres pour les autres pièces du contrat (le rétro-planning
 * et la fidélisation sont devenus les annexes 1 et 2 du Guide pré-ouverture, hors série). `true` = une pièce du registre peut porter ce numéro sur le contrat ;
 * `false` = c'est le CRM qui la produit (texte du modèle, carte, étude de l'emplacement…).
 */
const LEGAL_SERIE = [
    0 => ['Présentation du projet', false],
    1 => ['Territoire concédé (zone de chalandise)', false],
    2 => ['Certificats d’enregistrement de la marque', true],
    3 => ['État général du marché', true],
    4 => ['Pré-étude de marché (état du marché local)', false],
    5 => ['Bilans et comptes de résultat', true],
    6 => ['Entreprises du réseau', false],
    7 => ['Contrat de franchise', false],
    8 => ['Frais d’aménagement', false],
    9 => ['Programme de formation', false],
    10 => ['Cadre de bail commercial', false],
    11 => ['Budget indicatif sur cinq ans', false],
    12 => ['Subsides et aides publiques', false],
    13 => ['Accusé de réception du DIP', false],
    14 => ['Étude de marché certifiée', false],
    15 => ['Déclaration d’apport personnel', false],
    16 => ['Modèle de pratique comptable', true],
    17 => ['Ce que comprennent le droit d’entrée et les redevances', false],
    18 => ['Grille des contrôles du point de vente', false],
    19 => ['Créer sa société, les intervenants et leurs lettres de mission', false],
    20 => ['Communication et explication du concept', false],
];

/** Un numéro de la série qu'une pièce du registre peut porter sur le contrat. */
function legal_contrat_libre(int $n): bool
{
    if ($n < 1 || $n > LEGAL_CONTRAT_MAX) return false;
    return LEGAL_SERIE[$n][1] ?? true;
}

/** La série pour l'écran : [{n, nom, libre}]. */
function legal_serie(): array
{
    $out = [];
    for ($n = 0; $n <= LEGAL_CONTRAT_MAX; $n++) $out[] = ['n' => $n, 'nom' => LEGAL_SERIE[$n][0] ?? '', 'libre' => legal_contrat_libre($n)];
    return $out;
}

/** Les documents attendus, posés UNE fois (sans fichier : « à déposer »). */
const LEGAL_ATTENDUS = [
    ['marque', "Certificats d'enregistrement de la marque", 'dip-annexe-2'],
    ['marche', 'État général du marché', 'dip-annexe-3'],
    ['finances', 'Bilans et comptes de résultat — trois derniers exercices', 'dip-annexe-5'],
    ['societe', 'Extrait du registre des sociétés du franchiseur (KRS)', 'dip-annexe-5'],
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
    // v4 : la version NÉERLANDAISE du document (fichier, nom), et ses pièces jointes
    // de modèle (annexe du DIP, annexe du contrat) à côté des françaises.
    if (setting('legal_schema_v') === '3') {
        try {
            $cols = array_column(db()->query('SHOW COLUMNS FROM crm_legal_docs')->fetchAll(), 'Field');
            foreach (['nom_nl' => 'VARCHAR(190) NULL', 'fichier_nl_nom' => 'VARCHAR(190) NULL', 'mime_nl' => 'VARCHAR(100) NULL', 'taille_nl' => 'INT UNSIGNED NULL',
                      'data_nl' => 'LONGBLOB NULL', 'template_file_nl_id' => 'INT UNSIGNED NULL', 'contrat_tf_nl_id' => 'INT UNSIGNED NULL'] as $c => $ddl) {
                if (!in_array($c, $cols, true)) db()->exec("ALTER TABLE crm_legal_docs ADD COLUMN $c $ddl");
            }
            setting_put('legal_schema_v', '4');
        } catch (Throwable $e) { error_log('legal_schema v4 : ' . $e->getMessage()); }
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
    if (setting('legal_contrat_2026_10') === null && (int) setting('legal_schema_v') >= 2) {
        try {
            $q = db()->prepare('SELECT COUNT(*) FROM crm_legal_docs WHERE contrat_annexe = 16 OR nom LIKE ?');
            $q->execute(['%pratique comptable%']);
            if (!(int) $q->fetchColumn()) {
                db()->prepare('INSERT INTO crm_legal_docs (categorie, nom, contrat_annexe, par) VALUES (?,?,?,?)')
                    ->execute(['finances', 'Modèle de pratique comptable', 16, 'CRM']);
            }
            setting_put('legal_contrat_2026_10', date('c'));
        } catch (Throwable $e) { error_log('legal_contrat_2026_10 : ' . $e->getMessage()); }
    }
    if (setting('legal_serie_2026_11') === null) legal_serie_2026_11();
    if (setting('legal_serie_17_20_2026_11') === null) legal_serie_17_20_2026_11();
    if (setting('legal_serie_19_2026_12') === null) legal_serie_19_2026_12();
    if (setting('legal_serie_20_2026_12') === null) legal_serie_20_2026_12();
    if (setting('legal_annexe5_2026_11') === null && (int) setting('legal_schema_v') >= 4) legal_annexe5_2026_11();
    if (setting('legal_krs_2026_11') === null && (int) setting('legal_schema_v') >= 4) legal_krs_2026_11();
}

/**
 * Reprise UNE fois (client, 24 nov. 2026 : « rajouter l'annexe 5 dans le dossier général ») : les comptes
 * annuels d'Asima 2023, 2024 et 2025 (bilans et comptes de résultat), traduits en français, convertis en
 * euros au cours de la BCE, suivis des originaux polonais (`lib/legal/asima-comptes-annuels-2023-2025.pdf`,
 * 17 pages) deviennent LE fichier du document « Bilans et comptes de résultat — trois derniers exercices »
 * de l'annexe 5 du DIP — pour tous les DIP. Les autres documents financiers joints à l'annexe 5
 * (« … — exercice 2024 », ajoutés par « ＋ PDF ») en sont détachés : ils restent dans le registre, sans
 * annexe. L'extrait de registre n'est pas touché. Bilan : `legal_annexe5_2026_11_bilan`.
 */
function legal_annexe5_2026_11(): void
{
    $f = __DIR__ . '/legal/asima-comptes-annuels-2023-2025.pdf';
    $data = is_file($f) ? (string) file_get_contents($f) : '';
    if (!str_starts_with($data, '%PDF-')) { error_log('legal_annexe5_2026_11 : fichier absent'); return; }
    $bilan = ['detaches' => []];
    try {
        $pdo = db();
        $q = $pdo->prepare("SELECT id, nom FROM crm_legal_docs WHERE annexe_code = 'dip-annexe-5' AND nom LIKE ? ORDER BY id LIMIT 1");
        $q->execute(['%trois derniers exercices%']);
        $doc = $q->fetch();
        $nom = 'Comptes annuels 2023, 2024 et 2025 — bilans et comptes de résultat (traduction, euros, originaux)';
        $fichier = 'Asima - comptes annuels 2023-2025.pdf';
        if ($doc) {
            $id = (int) $doc['id'];
            $pdo->prepare("UPDATE crm_legal_docs SET nom = ?, fichier_nom = ?, mime = 'application/pdf', taille = ?, data = ?, date_doc = '2026-11-24', par = 'CRM', updated_at = NOW() WHERE id = ?")
                ->execute([$nom, $fichier, strlen($data), $data, $id]);
            $bilan['document'] = 'remplacé (' . $id . ')';
        } else {
            $pdo->prepare("INSERT INTO crm_legal_docs (categorie, nom, fichier_nom, mime, taille, data, date_doc, annexe_code, par) VALUES ('finances', ?, ?, 'application/pdf', ?, ?, '2026-11-24', 'dip-annexe-5', 'CRM')")
                ->execute([$nom, $fichier, strlen($data), $data]);
            $id = (int) $pdo->lastInsertId();
            $bilan['document'] = 'créé (' . $id . ')';
        }
        $e = legal_joindre($id);
        $bilan['joint'] = $e === '' ? 'oui' : $e;
        $q = $pdo->prepare("SELECT id, nom FROM crm_legal_docs WHERE annexe_code = 'dip-annexe-5' AND id <> ? AND (nom LIKE ? OR nom LIKE ? OR nom LIKE ?)");
        $q->execute([$id, '%exercice%', '%bilan%', '%comptes%']);
        foreach ($q->fetchAll() as $r) {
            legal_detacher((int) $r['id']);
            $pdo->prepare('UPDATE crm_legal_docs SET annexe_code = NULL WHERE id = ?')->execute([(int) $r['id']]);
            $bilan['detaches'][] = (string) $r['nom'];
        }
        audit_log('legal_doc', 'legal', $nom, 'annexe 5 du DIP : comptes annuels 2023-2025 (reprise)');
        setting_put('legal_annexe5_2026_11', date('c'));
        setting_put('legal_annexe5_2026_11_bilan', json_encode($bilan, JSON_UNESCAPED_UNICODE));
    } catch (Throwable $e) { error_log('legal_annexe5_2026_11 : ' . $e->getMessage()); }
}

/**
 * Reprise UNE fois (24 nov. 2026, client : « remplacer l'extrait BCE par l'extrait KRS ») : le
 * franchiseur est Asima sp. z o.o., société polonaise — son extrait de registre est celui du KRS
 * (Krajowy Rejestr Sądowy, 02/10/2026), PESEL de l'associé MASQUÉ (pages 2 et 3 redessinées en
 * image, le numéro n'est plus dans le texte du fichier). Il devient le fichier du document
 * « Extrait de la Banque-Carrefour des Entreprises » de l'annexe 5 (renommé), joint au modèle.
 * Bilan : `legal_krs_2026_11_bilan`.
 */
function legal_krs_2026_11(): void
{
    $f = __DIR__ . '/legal/asima-extrait-krs.pdf';
    $data = is_file($f) ? (string) file_get_contents($f) : '';
    if (!str_starts_with($data, '%PDF-')) { error_log('legal_krs_2026_11 : fichier absent'); return; }
    $bilan = [];
    try {
        $pdo = db();
        $q = $pdo->prepare("SELECT id FROM crm_legal_docs WHERE annexe_code = 'dip-annexe-5' AND (nom LIKE ? OR nom LIKE ? OR nom LIKE ?) ORDER BY id LIMIT 1");
        $q->execute(['%Banque-Carrefour%', '%BCE%', '%registre%']);
        $id = (int) ($q->fetchColumn() ?: 0);
        $nom = 'Extrait du registre des sociétés polonais (KRS 0000960478) — Asima sp. z o.o.';
        $fichier = 'Asima - extrait KRS 2026-10-02.pdf';
        if ($id) {
            $pdo->prepare("UPDATE crm_legal_docs SET nom = ?, fichier_nom = ?, mime = 'application/pdf', taille = ?, data = ?, date_doc = '2026-10-02', par = 'CRM', updated_at = NOW() WHERE id = ?")
                ->execute([$nom, $fichier, strlen($data), $data, $id]);
            $bilan['document'] = 'remplacé (' . $id . ')';
        } else {
            $pdo->prepare("INSERT INTO crm_legal_docs (categorie, nom, fichier_nom, mime, taille, data, date_doc, annexe_code, par) VALUES ('societe', ?, ?, 'application/pdf', ?, ?, '2026-10-02', 'dip-annexe-5', 'CRM')")
                ->execute([$nom, $fichier, strlen($data), $data]);
            $id = (int) $pdo->lastInsertId();
            $bilan['document'] = 'créé (' . $id . ')';
        }
        $e = legal_joindre($id);
        $bilan['joint'] = $e === '' ? 'oui' : $e;
        audit_log('legal_doc', 'legal', $nom, 'annexe 5 du DIP : extrait KRS (reprise)');
        setting_put('legal_krs_2026_11', date('c'));
        setting_put('legal_krs_2026_11_bilan', json_encode($bilan, JSON_UNESCAPED_UNICODE));
    } catch (Throwable $e) { error_log('legal_krs_2026_11 : ' . $e->getMessage()); }
}

/**
 * Reprise UNE fois (DIP v29, 2 nov. 2026) : les annexes 17 à 20 deviennent des annexes du DIP
 * produites par le CRM. Un document du registre qui portait l'un de ces numéros sur le contrat
 * passe au premier numéro libre à partir de 21 (sa pièce jointe au contrat est renommée) ;
 * plus de numéro libre : il est détaché (dit dans le bilan).
 */
function legal_serie_17_20_2026_11(): void
{
    try {
        $pris = [];
        foreach (db()->query('SELECT contrat_annexe FROM crm_legal_docs WHERE contrat_annexe IS NOT NULL')->fetchAll() as $r) $pris[(int) $r['contrat_annexe']] = true;
        $bilan = [];
        $suivant = 21;
        foreach (db()->query('SELECT id, nom, contrat_annexe, contrat_tf_id, taille FROM crm_legal_docs WHERE contrat_annexe BETWEEN 17 AND 18 ORDER BY contrat_annexe, id')->fetchAll() as $r) {
            while (isset($pris[$suivant]) && $suivant <= LEGAL_CONTRAT_MAX) $suivant++;
            $neuf = $suivant <= LEGAL_CONTRAT_MAX ? $suivant : 0;
            if ($neuf) $pris[$neuf] = true;
            db()->prepare('UPDATE crm_legal_docs SET contrat_annexe = ? WHERE id = ?')->execute([$neuf ?: null, (int) $r['id']]);
            if (!$neuf) legal_detacher_contrat((int) $r['id']);
            elseif (!empty($r['contrat_tf_id']) && (int) $r['taille'] > 0) legal_joindre_contrat((int) $r['id']);
            $bilan[] = $r['nom'] . ' : ' . $r['contrat_annexe'] . ' → ' . ($neuf ?: '—');
        }
        setting_put('legal_serie_17_20_2026_11', date('c'));
        setting_put('legal_serie_17_20_2026_11_bilan', json_encode($bilan, JSON_UNESCAPED_UNICODE));
    } catch (Throwable $e) { error_log('legal_serie_17_20_2026_11 : ' . $e->getMessage()); }
}

/**
 * Reprise UNE fois (DIP v67, 11 déc. 2026) : l'annexe 20 devient « Communication et explication du concept »
 * (produite par le CRM). Un document du registre qui portait 20 sur le contrat passe au premier numéro libre
 * à partir de 21 (sa pièce jointe au contrat est renommée) ; plus de numéro libre : détaché (dit dans le bilan).
 */
function legal_serie_20_2026_12(): void
{
    try {
        $pris = [];
        foreach (db()->query('SELECT contrat_annexe FROM crm_legal_docs WHERE contrat_annexe IS NOT NULL')->fetchAll() as $r) $pris[(int) $r['contrat_annexe']] = true;
        $bilan = [];
        $suivant = 21;
        foreach (db()->query('SELECT id, nom, contrat_annexe, contrat_tf_id, taille FROM crm_legal_docs WHERE contrat_annexe = 20 ORDER BY id')->fetchAll() as $r) {
            while (isset($pris[$suivant]) && $suivant <= LEGAL_CONTRAT_MAX) $suivant++;
            $neuf = $suivant <= LEGAL_CONTRAT_MAX ? $suivant : 0;
            if ($neuf) $pris[$neuf] = true;
            db()->prepare('UPDATE crm_legal_docs SET contrat_annexe = ? WHERE id = ?')->execute([$neuf ?: null, (int) $r['id']]);
            if (!$neuf) legal_detacher_contrat((int) $r['id']);
            elseif (!empty($r['contrat_tf_id']) && (int) $r['taille'] > 0) legal_joindre_contrat((int) $r['id']);
            $bilan[] = $r['nom'] . ' : 20 → ' . ($neuf ?: '—');
        }
        setting_put('legal_serie_20_2026_12', date('c'));
        setting_put('legal_serie_20_2026_12_bilan', json_encode($bilan, JSON_UNESCAPED_UNICODE));
    } catch (Throwable $e) { error_log('legal_serie_20_2026_12 : ' . $e->getMessage()); }
}

/**
 * Reprise UNE fois (DIP v66, 3 déc. 2026) : l'annexe 19 devient « Créer sa société » (produite par le
 * CRM). Un document du registre qui portait 19 sur le contrat passe au premier numéro libre à partir
 * de 20 (sa pièce jointe au contrat est renommée) ; plus de numéro libre : détaché (dit dans le bilan).
 */
function legal_serie_19_2026_12(): void
{
    try {
        $pris = [];
        foreach (db()->query('SELECT contrat_annexe FROM crm_legal_docs WHERE contrat_annexe IS NOT NULL')->fetchAll() as $r) $pris[(int) $r['contrat_annexe']] = true;
        $bilan = [];
        $suivant = 20;
        foreach (db()->query('SELECT id, nom, contrat_annexe, contrat_tf_id, taille FROM crm_legal_docs WHERE contrat_annexe = 19 ORDER BY id')->fetchAll() as $r) {
            while (isset($pris[$suivant]) && $suivant <= LEGAL_CONTRAT_MAX) $suivant++;
            $neuf = $suivant <= LEGAL_CONTRAT_MAX ? $suivant : 0;
            if ($neuf) $pris[$neuf] = true;
            db()->prepare('UPDATE crm_legal_docs SET contrat_annexe = ? WHERE id = ?')->execute([$neuf ?: null, (int) $r['id']]);
            if (!$neuf) legal_detacher_contrat((int) $r['id']);
            elseif (!empty($r['contrat_tf_id']) && (int) $r['taille'] > 0) legal_joindre_contrat((int) $r['id']);
            $bilan[] = $r['nom'] . ' : 19 → ' . ($neuf ?: '—');
        }
        setting_put('legal_serie_19_2026_12', date('c'));
        setting_put('legal_serie_19_2026_12_bilan', json_encode($bilan, JSON_UNESCAPED_UNICODE));
    } catch (Throwable $e) { error_log('legal_serie_19_2026_12 : ' . $e->getMessage()); }
}

/**
 * Reprise UNE fois des numéros d'annexe du contrat dans la série unique : le modèle de pratique
 * comptable (ancienne « annexe 5 du contrat ») → 16 ; un document qui porte le numéro de SON
 * annexe du DIP (certificats = 2…) le garde ; les autres prennent 17, 18… dans l'ordre de leur
 * ancien numéro. Les pièces déjà jointes au contrat sont renommées (« Annexe 16 — … »).
 */
function legal_serie_2026_11(): void
{
    try {
        $rows = db()->query('SELECT id, nom, annexe_code, contrat_annexe, contrat_tf_id, taille FROM crm_legal_docs WHERE contrat_annexe IS NOT NULL ORDER BY contrat_annexe, id')->fetchAll();
        $pris = [];
        $plan = [];
        foreach ($rows as $r) {
            $n = (int) $r['contrat_annexe'];
            if (preg_match('/pratique comptable/iu', (string) $r['nom'])) $neuf = 16;
            elseif (legal_contrat_libre($n) && $n <= 16 && (string) $r['annexe_code'] === 'dip-annexe-' . $n) $neuf = $n;
            else $neuf = 0;
            if ($neuf && !isset($pris[$neuf])) { $pris[$neuf] = true; $plan[(int) $r['id']] = [$n, $neuf, $r]; }
            else $plan[(int) $r['id']] = [$n, 0, $r];
        }
        $suivant = 17;
        foreach ($plan as $id => [$n, $neuf, $r]) {
            if ($neuf) continue;
            while (isset($pris[$suivant]) && $suivant <= LEGAL_CONTRAT_MAX) $suivant++;
            $neuf = $suivant <= LEGAL_CONTRAT_MAX ? $suivant : 0;
            if ($neuf) $pris[$neuf] = true;
            $plan[$id][1] = $neuf;
        }
        $bilan = [];
        foreach ($plan as $id => [$n, $neuf, $r]) {
            if ($neuf === $n) continue;
            db()->prepare('UPDATE crm_legal_docs SET contrat_annexe = ? WHERE id = ?')->execute([$neuf ?: null, $id]);
            if (!$neuf) legal_detacher_contrat($id);
            elseif (!empty($r['contrat_tf_id']) && (int) $r['taille'] > 0) legal_joindre_contrat($id);
            $bilan[] = $r['nom'] . ' : ' . $n . ' → ' . ($neuf ?: '—');
        }
        setting_put('legal_serie_2026_11', date('c'));
        setting_put('legal_serie_2026_11_bilan', json_encode($bilan, JSON_UNESCAPED_UNICODE));
    } catch (Throwable $e) { error_log('legal_serie_2026_11 : ' . $e->getMessage()); }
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
        'nomNl' => (string) ($r['nom_nl'] ?? ''), 'fichierNl' => (string) ($r['fichier_nl_nom'] ?? ''), 'mimeNl' => (string) ($r['mime_nl'] ?? ''), 'tailleNl' => (int) ($r['taille_nl'] ?? 0),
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

/**
 * Numéro de l'étude de marché certifiée : l'ANNEXE 14, dans la même série que celles du DIP (client,
 * 1er nov. 2026 : « rajouter une annexe 14 pour l'étude de marché certifiée, à cocher pour le
 * contrat » ; « territoire concédé et zone de chalandise sont la même annexe » — l'annexe 1). Le
 * texte (lib v24 : liste des annexes du DIP, accusé de réception, contrat) porte ce numéro.
 */
const LEGAL_ETUDE_CERT = 14;
function legal_etude_cert_no(): int { return LEGAL_ETUDE_CERT; }

function legal_docs(): array
{
    legal_schema();
    legal_reparer_pieces();
    $annexes = legal_annexes();
    // colonnes NL absentes (migration v4 refusée) : le registre se lit quand même, sans version NL
    $nl = (int) (setting('legal_schema_v') ?? 0) >= 4 ? 'nom_nl, fichier_nl_nom, mime_nl, taille_nl' : 'NULL AS nom_nl, NULL AS fichier_nl_nom, NULL AS mime_nl, NULL AS taille_nl';
    $rows = db()->query('SELECT id, categorie, nom, fichier_nom, mime, taille, ' . $nl . ', date_doc, expire_le, rappel_jours, annexe_code, template_file_id, contrat_annexe, contrat_tf_id, notes, par, updated_at FROM crm_legal_docs ORDER BY FIELD(categorie, ' . implode(',', array_map(fn ($c) => "'$c'", LEGAL_CATEGORIES)) . '), nom')->fetchAll();
    $docs = array_map(fn ($r) => legal_json($r, $annexes), $rows);
    return ['docs' => $docs, 'annexes' => array_values($annexes), 'contrat' => legal_contrat_modele(), 'contratMax' => LEGAL_CONTRAT_MAX, 'etudeCert' => legal_etude_cert_no(), 'serie' => legal_serie(),
        'aRenouveler' => count(array_filter($docs, fn ($d) => in_array($d['etat'], ['expire', 'bientot'], true)))];
}

/** POST /legal/docs (création) et PUT /legal/docs/{id} : les champs présents. */
function legal_doc_enregistrer(?int $id, array $b): array
{
    legal_schema();
    $set = [];
    if (array_key_exists('nom', $b)) $set['nom'] = mb_substr(trim((string) $b['nom']), 0, 190);
    if (array_key_exists('nomNl', $b)) $set['nom_nl'] = trim((string) $b['nomNl']) !== '' ? mb_substr(trim((string) $b['nomNl']), 0, 190) : null;
    if (array_key_exists('categorie', $b)) $set['categorie'] = in_array($b['categorie'], LEGAL_CATEGORIES, true) ? $b['categorie'] : 'autre';
    foreach (['dateDoc' => 'date_doc', 'expireLe' => 'expire_le'] as $k => $col) {
        if (array_key_exists($k, $b)) $set[$col] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $b[$k]) ? (string) $b[$k] : null;
    }
    if (array_key_exists('rappelJours', $b)) $set['rappel_jours'] = max(0, min(365, (int) $b['rappelJours']));
    if (array_key_exists('notes', $b)) $set['notes'] = trim((string) $b['notes']) !== '' ? mb_substr(trim((string) $b['notes']), 0, 4000) : null;
    if (array_key_exists('annexe', $b)) $set['annexe_code'] = preg_match('/^dip-annexe-\d{1,2}$/', (string) $b['annexe']) ? (string) $b['annexe'] : null;
    if (array_key_exists('contratAnnexe', $b)) {
        $n = (int) $b['contratAnnexe'];
        if ($n !== 0 && !legal_contrat_libre($n)) return ['error' => 'annexe', 'message' => 'L’annexe ' . $n . ' (' . (LEGAL_SERIE[$n][0] ?? '') . ') est produite par le CRM : choisissez un autre numéro.', 'code' => 422];
        $set['contrat_annexe'] = $n !== 0 ? $n : null;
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
        // une AUTRE annexe : la pièce jointe à l'ancienne lui est retirée (la même : rien —
        // la fiche du document renvoie son annexe à chaque enregistrement, et la détacher
        // laissait l'annexe du DIP sans fichier, « ⚠ Aucun fichier déposé »)
        if (array_key_exists('annexe_code', $set)) {
            $q = db()->prepare('SELECT annexe_code FROM crm_legal_docs WHERE id = ?'); $q->execute([$id]);
            if ((string) ($q->fetchColumn() ?: '') !== (string) ($set['annexe_code'] ?? '')) legal_detacher($id);
        }
        $val = array_values($set); $val[] = $id;
        db()->prepare('UPDATE crm_legal_docs SET ' . implode(', ', array_map(fn ($k) => "$k = ?", array_keys($set))) . ', updated_at = NOW() WHERE id = ?')->execute($val);
        // un nom (FR ou NL) changé : les pièces déjà jointes reprennent le nouveau libellé
        if (array_key_exists('nom', $set) || array_key_exists('nom_nl', $set)) {
            $q = db()->prepare('SELECT template_file_id, template_file_nl_id, contrat_tf_id, contrat_annexe FROM crm_legal_docs WHERE id = ?'); $q->execute([$id]);
            $r = $q->fetch();
            if ($r && (!empty($r['template_file_id']) || !empty($r['template_file_nl_id']))) legal_joindre($id);
            if ($r && !empty($r['contrat_tf_id']) && !array_key_exists('contrat_annexe', $set)) legal_joindre_contrat($id);
        }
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
    // une annexe du DIP choisie (à la création ou ensuite) et un fichier déposé : il y est joint
    $err = legal_joindre_si_annexe($id);
    if ($err !== '') return ['ok' => true, 'id' => $id, 'avertissement' => $err] + legal_docs();
    return ['ok' => true, 'id' => $id] + legal_docs();
}

/**
 * Règle : un document qui a une annexe du DIP ET un fichier y est JOINT. Pose la pièce
 * quand elle manque (jamais jointe, ou pièce retirée du modèle à la main). Rend '' ou l'erreur.
 */
function legal_joindre_si_annexe(int $id): string
{
    $q = db()->prepare('SELECT d.annexe_code, d.taille, d.template_file_id, tf.id AS tf FROM crm_legal_docs d LEFT JOIN crm_template_files tf ON tf.id = d.template_file_id WHERE d.id = ?');
    $q->execute([$id]);
    $r = $q->fetch();
    if (!$r || empty($r['annexe_code']) || empty($r['taille'])) return '';
    if (!empty($r['template_file_id']) && !empty($r['tf'])) return '';
    return legal_joindre($id);
}

/**
 * Réparation à la lecture : chaque document du registre qui a une annexe (DIP ou contrat) et
 * un fichier, mais dont la pièce manque sur le modèle, y est rejoint. Appelée par le registre
 * et par la liste des modèles (Générer) — une fois par requête.
 */
function legal_reparer_pieces(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    try {
        legal_schema();
        ensure_template_files_table();
        $dip = db()->query("SELECT d.id FROM crm_legal_docs d LEFT JOIN crm_template_files tf ON tf.id = d.template_file_id
            WHERE d.annexe_code IS NOT NULL AND d.annexe_code <> '' AND d.taille > 0 AND tf.id IS NULL")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($dip as $id) { $e = legal_joindre((int) $id); if ($e !== '') error_log('crm legal: pièce du DIP non jointe (doc ' . $id . ') : ' . $e); }
        $ctr = db()->query("SELECT d.id FROM crm_legal_docs d LEFT JOIN crm_template_files tf ON tf.id = d.contrat_tf_id
            WHERE d.contrat_annexe IS NOT NULL AND d.taille > 0 AND tf.id IS NULL")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ctr as $id) { $e = legal_joindre_contrat((int) $id); if ($e !== '') error_log('crm legal: pièce du contrat non jointe (doc ' . $id . ') : ' . $e); }
    } catch (Throwable $e) { error_log('crm legal: réparation des pièces : ' . $e->getMessage()); }
}

/** Retire la pièce que ce document avait posée sur une annexe du DIP. */
function legal_detacher(int $id): void
{
    $st = db()->prepare('SELECT template_file_id, template_file_nl_id FROM crm_legal_docs WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch() ?: [];
    foreach ([(int) ($r['template_file_id'] ?? 0), (int) ($r['template_file_nl_id'] ?? 0)] as $tf) {
        if ($tf) { try { db()->prepare("DELETE FROM crm_template_files WHERE id = ? AND file_path = ''")->execute([$tf]); } catch (Throwable $e) { /* déjà retirée */ } }
    }
    if (!empty($r['template_file_id']) || !empty($r['template_file_nl_id'])) {
        db()->prepare('UPDATE crm_legal_docs SET template_file_id = NULL, template_file_nl_id = NULL WHERE id = ?')->execute([$id]);
    }
}

/**
 * Pose (ou remplace) UNE pièce de modèle en base : la pièce `$tfActuel` si elle est bien
 * sur ce modèle, sinon une nouvelle. `$lang` : '' (toutes langues), 'fr' ou 'nl'. Rend l'id.
 */
function legal_poser_piece(int $tplId, int $tfActuel, string $label, ?string $mime, string $data, string $lang, ?int $pos = null): int
{
    $existe = false;
    if ($tfActuel) {
        $q = db()->prepare('SELECT template_id FROM crm_template_files WHERE id = ?');
        $q->execute([$tfActuel]);
        $existe = (int) $q->fetchColumn() === $tplId;
    }
    $colLang = template_files_lang_col();
    $lg = $lang !== '' && $colLang ? $lang : null;
    if ($existe) {
        if ($pos !== null) db()->prepare("UPDATE crm_template_files SET name = ?, file_path = '', mime = ?, data = ?, position = ?" . ($colLang ? ', lang = ?' : '') . ' WHERE id = ?')
            ->execute($colLang ? [$label, $mime, $data, $pos, $lg, $tfActuel] : [$label, $mime, $data, $pos, $tfActuel]);
        else db()->prepare("UPDATE crm_template_files SET name = ?, file_path = '', mime = ?, data = ?" . ($colLang ? ', lang = ?' : '') . ' WHERE id = ?')
            ->execute($colLang ? [$label, $mime, $data, $lg, $tfActuel] : [$label, $mime, $data, $tfActuel]);
        return $tfActuel;
    }
    if ($tfActuel) { try { db()->prepare("DELETE FROM crm_template_files WHERE id = ? AND file_path = ''")->execute([$tfActuel]); } catch (Throwable $e) {} }
    if ($pos === null) $pos = (int) (db()->query('SELECT COALESCE(MAX(position),-1)+1 FROM crm_template_files WHERE template_id = ' . $tplId)->fetchColumn() ?: 0);
    db()->prepare('INSERT INTO crm_template_files (template_id, name, file_path, mime, position, data' . ($colLang ? ', lang' : '') . ') VALUES (?,?,?,?,?,?' . ($colLang ? ',?' : '') . ')')
        ->execute($colLang ? [$tplId, $label, '', $mime, $pos, $data, $lg] : [$tplId, $label, '', $mime, $pos, $data]);
    return (int) db()->lastInsertId();
}

/** Le libellé d'une pièce jointe : « <nom>.<ext> » (le nom NL quand il existe, pour la version NL). */
function legal_label(array $d, bool $nl, string $prefixe = ''): string
{
    $nom = $nl && trim((string) ($d['nom_nl'] ?? '')) !== '' ? (string) $d['nom_nl'] : (string) $d['nom'];
    $ext = strtolower(pathinfo((string) ($nl ? $d['fichier_nl_nom'] : $d['fichier_nom']), PATHINFO_EXTENSION));
    return mb_substr($prefixe . $nom, 0, 190) . ($ext !== '' ? '.' . $ext : '');
}

/**
 * Pose (ou remplace) le fichier du document sur l'annexe du DIP qu'il
 * alimente : une pièce jointe du modèle, en base (`data`), au nom du
 * document. Rend '' ou l'erreur.
 */
function legal_joindre(int $id): string
{
    $st = db()->prepare('SELECT nom, nom_nl, fichier_nom, mime, data, fichier_nl_nom, mime_nl, data_nl, annexe_code, template_file_id, template_file_nl_id FROM crm_legal_docs WHERE id = ?');
    $st->execute([$id]);
    $d = $st->fetch();
    if (!$d) return 'Document introuvable.';
    if ($d['data'] === null || $d['data'] === '') return 'Déposez d’abord le fichier.';
    $annexes = legal_annexes();
    $a = $annexes[(string) ($d['annexe_code'] ?? '')] ?? null;
    if (!$a) return 'Choisissez l’annexe du DIP.';
    ensure_template_files_table();
    if (!upload_data_col('crm_template_files')) return 'Les pièces jointes des modèles ne peuvent pas être gardées en base (privilège ALTER manquant).';
    $aNl = $d['data_nl'] !== null && $d['data_nl'] !== '';
    $err = '';
    if ($aNl && !template_files_lang_col()) { $aNl = false; $err = 'La version NL n’a pas pu être jointe (colonne de langue impossible : privilège ALTER manquant) ; la française part à tous.'; }
    // Une pièce « toutes langues » sans version NL ; sinon une FR et une NL, chacune à sa langue.
    $tfFr = legal_poser_piece($a['id'], (int) ($d['template_file_id'] ?? 0), legal_label($d, false), $d['mime'], (string) $d['data'], $aNl ? 'fr' : '');
    $tfNl = (int) ($d['template_file_nl_id'] ?? 0);
    if ($aNl) $tfNl = legal_poser_piece($a['id'], $tfNl, legal_label($d, true), $d['mime_nl'], (string) $d['data_nl'], 'nl');
    elseif ($tfNl) { try { db()->prepare("DELETE FROM crm_template_files WHERE id = ? AND file_path = ''")->execute([$tfNl]); } catch (Throwable $e) {} $tfNl = 0; }
    db()->prepare('UPDATE crm_legal_docs SET template_file_id = ?, template_file_nl_id = ? WHERE id = ?')->execute([$tfFr, $tfNl ?: null, $id]);
    audit_log('legal_doc', 'legal', (string) $d['nom'], 'joint à ' . $a['nom'] . ($aNl ? ' (FR + NL)' : ''));
    return $err;
}

/** Retire la pièce que ce document avait posée sur le contrat. */
function legal_detacher_contrat(int $id): void
{
    $st = db()->prepare('SELECT contrat_tf_id, contrat_tf_nl_id FROM crm_legal_docs WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch() ?: [];
    foreach ([(int) ($r['contrat_tf_id'] ?? 0), (int) ($r['contrat_tf_nl_id'] ?? 0)] as $tf) {
        if ($tf) { try { db()->prepare("DELETE FROM crm_template_files WHERE id = ? AND file_path = ''")->execute([$tf]); } catch (Throwable $e) { /* déjà retirée */ } }
    }
    if (!empty($r['contrat_tf_id']) || !empty($r['contrat_tf_nl_id'])) {
        db()->prepare('UPDATE crm_legal_docs SET contrat_tf_id = NULL, contrat_tf_nl_id = NULL WHERE id = ?')->execute([$id]);
    }
}

/**
 * Pose (ou remplace) le fichier du document comme annexe N du contrat de
 * franchise : une pièce jointe du modèle `dip-annexe-7`, en base, nommée
 * « Annexe N — <document> », rangée à son numéro. Rend '' ou l'erreur.
 */
function legal_joindre_contrat(int $id): string
{
    $st = db()->prepare('SELECT nom, nom_nl, fichier_nom, mime, data, fichier_nl_nom, mime_nl, data_nl, contrat_annexe, contrat_tf_id, contrat_tf_nl_id FROM crm_legal_docs WHERE id = ?');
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
    $aNl = $d['data_nl'] !== null && $d['data_nl'] !== '';
    $err = '';
    if ($aNl && !template_files_lang_col()) { $aNl = false; $err = 'La version NL n’a pas pu être jointe (colonne de langue impossible : privilège ALTER manquant) ; la française part à tous.'; }
    // rangée à son numéro d'annexe (les pièces du modèle partent dans cet ordre) ; « Bijlage N » pour la NL
    $pos = 1000 + $n;
    $tfFr = legal_poser_piece($c['id'], (int) ($d['contrat_tf_id'] ?? 0), legal_label($d, false, 'Annexe ' . $n . ' — '), $d['mime'], (string) $d['data'], $aNl ? 'fr' : '', $pos);
    $tfNl = (int) ($d['contrat_tf_nl_id'] ?? 0);
    if ($aNl) $tfNl = legal_poser_piece($c['id'], $tfNl, legal_label($d, true, 'Bijlage ' . $n . ' : '), $d['mime_nl'], (string) $d['data_nl'], 'nl', $pos);
    elseif ($tfNl) { try { db()->prepare("DELETE FROM crm_template_files WHERE id = ? AND file_path = ''")->execute([$tfNl]); } catch (Throwable $e) {} $tfNl = 0; }
    db()->prepare('UPDATE crm_legal_docs SET contrat_tf_id = ?, contrat_tf_nl_id = ? WHERE id = ?')->execute([$tfFr, $tfNl ?: null, $id]);
    audit_log('legal_doc', 'legal', (string) $d['nom'], 'annexe ' . $n . ' du contrat' . ($aNl ? ' (FR + NL)' : ''));
    return $err;
}

/** POST /legal/docs/{id}/fichier[?lang=nl] (multipart `file`) : la nouvelle version du document, FR ou NL. */
function legal_deposer(int $id, string $lang = 'fr'): array
{
    legal_schema();
    $nl = $lang === 'nl';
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
    $st = $nl
        ? db()->prepare('UPDATE crm_legal_docs SET fichier_nl_nom = ?, mime_nl = ?, taille_nl = ?, data_nl = ?, par = ?, updated_at = NOW() WHERE id = ?')
        : db()->prepare('UPDATE crm_legal_docs SET fichier_nom = ?, mime = ?, taille = ?, data = ?, date_doc = COALESCE(date_doc, CURDATE()), par = ?, updated_at = NOW() WHERE id = ?');
    $st->execute([$nom, $mime, strlen($data), $data, (string) (crm_current_user()['name'] ?? ''), $id]);
    if (!$st->rowCount()) return ['error' => 'not_found', 'code' => 404];
    $q = db()->prepare('SELECT nom, taille, template_file_id, template_file_nl_id, contrat_annexe, contrat_tf_id FROM crm_legal_docs WHERE id = ?');
    $q->execute([$id]);
    $d = $q->fetch();
    audit_log('legal_doc', 'legal', (string) $d['nom'], $nl ? 'nouvelle version NL' : 'nouvelle version');
    // une pièce déjà jointe au DIP suit la nouvelle version (FR ou NL) ; l'annexe du
    // contrat aussi — et un numéro choisi avant le dépôt reçoit son fichier
    // jointe d'office si une annexe du DIP est choisie (même choisie avant le dépôt)
    $err = (!empty($d['template_file_id']) || !empty($d['template_file_nl_id'])) && !empty($d['taille']) ? legal_joindre($id) : legal_joindre_si_annexe($id);
    if (!empty($d['contrat_annexe']) && !empty($d['taille'])) {
        $e2 = legal_joindre_contrat($id);
        if ($e2 !== '') $err = trim($err . ' ' . $e2);
    }
    return ['ok' => true, 'avertissement' => $err] + legal_docs();
}

/** DELETE /legal/docs/{id}/fichier?lang=nl : retire la version NL (la française repart à tous). */
function legal_retirer_nl(int $id): array
{
    legal_schema();
    $st = db()->prepare('SELECT nom, taille, template_file_id, template_file_nl_id, contrat_annexe, contrat_tf_id FROM crm_legal_docs WHERE id = ?');
    $st->execute([$id]);
    $d = $st->fetch();
    if (!$d) return ['error' => 'not_found', 'code' => 404];
    db()->prepare('UPDATE crm_legal_docs SET fichier_nl_nom = NULL, mime_nl = NULL, taille_nl = NULL, data_nl = NULL, updated_at = NOW() WHERE id = ?')->execute([$id]);
    audit_log('legal_doc', 'legal', (string) $d['nom'], 'version NL retirée');
    $err = '';
    if (!empty($d['taille'])) {
        if (!empty($d['template_file_id']) || !empty($d['template_file_nl_id'])) $err = legal_joindre($id);
        if (!empty($d['contrat_annexe']) && !empty($d['contrat_tf_id'])) { $e2 = legal_joindre_contrat($id); if ($e2 !== '') $err = trim($err . ' ' . $e2); }
    }
    return ['ok' => true, 'avertissement' => $err] + legal_docs();
}

function legal_servir(int $id, bool $dl, string $lang = 'fr'): void
{
    legal_schema();
    $st = $lang === 'nl'
        ? db()->prepare('SELECT fichier_nl_nom AS fichier_nom, mime_nl AS mime, data_nl AS data FROM crm_legal_docs WHERE id = ?')
        : db()->prepare('SELECT fichier_nom, mime, data FROM crm_legal_docs WHERE id = ?');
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
        // La colonne `traduction` est créée par ensure_doc_templates_v2() (index.php) : sans elle, juste après un déploiement, la requête échouerait et le suivi sortirait vide.
        if (function_exists('ensure_doc_templates_v2')) ensure_doc_templates_v2();
        // DIP, contrat, contrat d'associé, convention de prêt, pacte d'actionnaires : date du
        // dernier généré ; avenants : leur nombre (un avenant régénéré garde son nom
        // « Avenant n° N — … » : compté une fois).
        // Une traduction (`traduction = 1`, le DIP NL ajouté au FR officiel) ne compte jamais : les dates sont celles du FR.
        // L'annexe 7 générée AVEC le DIP (le projet de contrat du dossier : un DIP classé à la
        // même étape dans les dix minutes) n'est pas le contrat : seule, elle l'est.
        $q = db()->query("SELECT d.prospect, t.code, MAX(d.created_at) le, COUNT(DISTINCT d.name) n FROM crm_documents d JOIN crm_doc_templates t ON t.id = d.template_id
                           WHERE t.code IN ('dip', 'dip-annexe-7', 'contrat-associe', 'avenant-contrat', 'convention-pret', 'pacte-actionnaires') AND d.prospect IS NOT NULL AND d.prospect <> '' AND d.traduction = 0
                             AND NOT (t.code = 'dip-annexe-7' AND EXISTS (SELECT 1 FROM crm_documents d2 JOIN crm_doc_templates t2 ON t2.id = d2.template_id
                                       WHERE t2.code = 'dip' AND d2.traduction = 0 AND d2.prospect = d.prospect AND d2.stage_label <=> d.stage_label AND ABS(TIMESTAMPDIFF(SECOND, d2.created_at, d.created_at)) <= 600))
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
    // Période 3 (relecture et adaptation du DIP, client, 25 nov. 2026) : le complément signé (avant / après, document à part : pas une annexe du DIP) qui formalise
    // les adaptations convenues. Il ne verrouille rien (dip_verrou ne lit que les deux pièces de la remise).
    'dip-complement'   => ['Complément au DIP (adaptations, signé)', 'Complément au DIP', '/\bdip\b/i', ['pdf']],
];

/**
 * POST /legal/piece — dépôt PAR MORCEAUX de 1,5 Mo (multipart : id, n, total, taille, nom,
 * prospect, piece, morceau) : la limite d'envoi de PHP en production est basse, un DIP signé
 * ou un scan la dépasse. Au dernier morceau le fichier rejoint les documents du candidat, à
 * son étape, renommé « <candidat> <n° du DIP> - DocuSign.pdf ».
 */
/**
 * La localisation du candidat dans le nom d'un fichier (client, 5 nov. 2026 : « le nom du fichier doit
 * intégrer la localisation ») : la ville de son emplacement, sinon son lieu saisi sans complément.
 */
function legal_lieu_candidat(string $nom): string
{
    try {
        $q = db()->prepare('SELECT c.zone, o.city FROM crm_candidates c LEFT JOIN crm_cd_opportunities o ON o.id = c.opp_id WHERE c.name = ? ORDER BY c.id DESC LIMIT 1');
        $q->execute([$nom]);
        $r = $q->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return ''; }
    $v = trim((string) ($r['city'] ?? ''));
    if ($v === '') $v = trim((string) (preg_split('/\s+[—–-]\s+/u', (string) ($r['zone'] ?? ''))[0] ?? ''));
    return mb_strtolower($v) === 'en attente' ? '' : $v;
}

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
    $lieu = legal_lieu_candidat($nom);
    $libNom = mb_substr("$nom $num - $suffixe" . ($lieu !== '' ? " - $lieu" : ''), 0, 200);
    $mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'][$vrai];
    db()->prepare("INSERT INTO crm_documents (name, prospect, stage_label, status, body, file_path, mime, source_kind, created_by, piece) VALUES (?,?,?,'signe','',?,?,'televerse',?,?)")
        ->execute([$libNom, $nom, $etape !== '' ? $etape : null, '/crm/uploads/documents/' . $fichier, $mime, $user !== null ? mb_substr($user, 0, 160) : null, $piece]);
    $docId = (int) db()->lastInsertId();
    audit_log('legal_piece', 'document', $libNom, ['piece' => $piece]);
    // Suivi franchisé basculé (plan 4) : le contrat signé fait passer le dossier au cockpit. Un échec ne fait pas
    // échouer le dépôt (le rattrapage horaire reprend la fiche) ; il est rendu dans `suivi`.
    $suivi = null;
    if ($piece === 'contrat-docusign') {
        require_once __DIR__ . '/sf_cockpit.php';
        $suivi = sf_passer_contrat_depose($nom, $user);
    }
    return ['ok' => true, 'id' => $docId, 'nom' => "$libNom.$vrai"] + ($suivi !== null ? ['suivi' => $suivi] : []);
}

/**
 * Variables d'une annexe à pièce (client, 1er nov. 2026 : « les variables de la marque ne sont
 * pas des variables de contrat : les mettre dans l'annexe, avec lecture du PDF qui reconnaît
 * les champs »). Annexe 2 « Certificats d'enregistrement de la marque » : office, titulaire,
 * date, numéro, classes — les MÊMES pour chaque DIP, rangées comme valeurs du réseau
 * (`crm_doc_termes`, portée « reseau » ; `<clé>.nl` pour l'office en néerlandais), jamais
 * demandées dans Générer. Ici : le texte du certificat (pdftotext) et ce qu'on y reconnaît.
 */
const LEGAL_VARS_ANNEXE = ['dip-annexe-2' => ['marque_description', 'marque_office', 'marque_titulaire', 'marque_date', 'marque_numero', 'marque_classes']];

/** Le texte d'un PDF (pdftotext de poppler, présent en production). '' si illisible. */
function legal_pdf_texte(string $pdf): string
{
    if (!str_starts_with($pdf, '%PDF-')) return '';
    $bin = trim((string) @shell_exec('command -v pdftotext 2>/dev/null'));
    if ($bin === '') return '';
    $f = tempnam(sys_get_temp_dir(), 'lgtxt') . '.pdf';
    file_put_contents($f, $pdf);
    $t = (string) @shell_exec('timeout 30 ' . escapeshellarg($bin) . ' -layout -enc UTF-8 ' . escapeshellarg($f) . ' - 2>/dev/null');
    @unlink($f);
    return trim($t);
}

/** Une date lue (« 12/03/2023 », « 2023-03-12 », « 12 mars 2023 », « 12 March 2023 », « 12 maart 2023 ») → jj/mm/aaaa. */
function legal_date_lue(string $s): string
{
    $s = trim($s);
    if (preg_match('#\b(\d{1,2})[./-](\d{1,2})[./-](\d{4})\b#', $s, $m)) return sprintf('%02d/%02d/%04d', $m[1], $m[2], $m[3]);
    if (preg_match('#\b(\d{4})-(\d{2})-(\d{2})\b#', $s, $m)) return "$m[3]/$m[2]/$m[1]";
    $mois = ['janv' => 1, 'jan' => 1, 'fév' => 2, 'fev' => 2, 'feb' => 2, 'mars' => 3, 'mar' => 3, 'maa' => 3, 'avr' => 4, 'apr' => 4, 'mai' => 5, 'may' => 5, 'mei' => 5,
        'juin' => 6, 'jun' => 6, 'juil' => 7, 'jul' => 7, 'aoû' => 8, 'aou' => 8, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'okt' => 10, 'nov' => 11, 'déc' => 12, 'dec' => 12];
    if (preg_match('#\b(\d{1,2})(?:er)?\s+([[:alpha:]éûè]{3,9})\.?\s+(\d{4})\b#u', $s, $m)) {
        $k = mb_strtolower($m[2]);
        foreach ($mois as $p => $n) if (str_starts_with($k, $p)) return sprintf('%02d/%02d/%04d', $m[1], $n, $m[3]);
    }
    return '';
}

/**
 * Les champs d'un certificat d'enregistrement de marque (EUIPO, OBPI/BOIP). Les certificats
 * portent les codes INID de l'OMPI — (111) n° d'enregistrement, (210) n° de dépôt, (151) date
 * d'enregistrement, (220) date de dépôt, (732) titulaire, (511) classes —, sinon les libellés
 * (FR, NL, EN). Rien n'est sûr : l'écran montre ce qui est lu, à vérifier avant d'enregistrer.
 */
function legal_lire_marque(string $t): array
{
    $champs = [];
    $tx = str_replace(["\r", "\f"], ["\n", "\n"], $t);
    $apres = static function (array $motifs) use ($tx): string {
        foreach ($motifs as $re) if (preg_match($re, $tx, $m)) return trim(preg_replace('/\s+/', ' ', $m[1]));
        return '';
    };
    $num = $apres(['#\(\s*111\s*\)\s*[:\-]?\s*(?:[^\n\d]{0,40})?([0-9][0-9 .]{4,14}[0-9])#u', '#\(\s*210\s*\)\s*[:\-]?\s*(?:[^\n\d]{0,40})?([0-9][0-9 .]{4,14}[0-9])#u',
        '#(?:num[ée]ro\s+(?:d[\'’]enregistrement|de\s+(?:la\s+)?marque|de\s+d[ée]p[ôo]t)|registration\s+(?:no\.?|number)|trade\s*mark\s+(?:no\.?|number)|inschrijvingsnummer|depotnummer)\s*[:.]?\s*([0-9][0-9 .]{4,14}[0-9])#iu']);
    if ($num !== '') $champs['marque_numero'] = preg_replace('/[ .]/', '', $num);
    $date = '';
    foreach (['#\(\s*151\s*\)[^\n]{0,60}#u', '#(?:date\s+d[\'’]enregistrement|registration\s+date|date\s+of\s+registration|inschrijvingsdatum|datum\s+van\s+inschrijving)[^\n]{0,60}#iu', '#\(\s*220\s*\)[^\n]{0,60}#u', '#(?:date\s+de\s+d[ée]p[ôo]t|filing\s+date|depotdatum)[^\n]{0,60}#iu'] as $re) {
        if (preg_match($re, $tx, $m) && ($date = legal_date_lue($m[0])) !== '') break;
    }
    if ($date !== '') $champs['marque_date'] = $date;
    $tit = $apres(['#\(\s*732\s*\)\s*[:\-]?\s*(?:[^\n]{0,30}(?:titulaire|proprietor|owner|houder)[^\n]*\n\s*)?([^\n]{3,120})#iu',
        '#(?:titulaire|proprietor|owner|houder)\s*[:\n]\s*([^\n]{3,120})#iu']);
    if ($tit !== '') $champs['marque_titulaire'] = trim(preg_replace('#\s{2,}.*$#', '', $tit), " ,;");
    $cl = [];
    if (preg_match_all('#(?:\(\s*511\s*\)|classes?|klassen?|nice)\s*[:\-]?\s*([0-9]{1,2}(?:\s*(?:,|;|et|and|en|-|/)\s*[0-9]{1,2})*)#iu', $tx, $mm)) {
        foreach ($mm[1] as $g) foreach (preg_split('#\D+#', $g) as $n) { $n = (int) $n; if ($n >= 1 && $n <= 45) $cl[$n] = true; }
    }
    if (preg_match_all('#^\s*(?:Classe|Class|Klasse)\s+([0-9]{1,2})\b#imu', $tx, $mm)) foreach ($mm[1] as $n) { $n = (int) $n; if ($n >= 1 && $n <= 45) $cl[$n] = true; }
    if ($cl) { ksort($cl); $champs['marque_classes'] = implode(', ', array_keys($cl)); }
    if (preg_match('#EUIPO|OHMI|European\s+Union\s+Intellectual|Union\s+europ[ée]enne\s+pour\s+la\s+propri[ée]t[ée]|Bureau\s+voor\s+Intellectuele\s+Eigendom\s+van\s+de\s+Europese#iu', $tx)) {
        $champs['marque_office'] = 'l’Office de l’Union européenne pour la propriété intellectuelle (EUIPO)';
        $champs['marque_office.nl'] = 'het Bureau voor Intellectuele Eigendom van de Europese Unie (EUIPO)';
    } elseif (preg_match('#BOIP|OBPI|BBIE|Benelux#iu', $tx)) {
        $champs['marque_office'] = 'l’Office Benelux de la Propriété intellectuelle (OBPI)';
        $champs['marque_office.nl'] = 'het Benelux-Bureau voor de Intellectuele Eigendom (BBIE)';
    }
    // DIP v50 : la marque décrite comme au certificat — (540) le signe, (550) le type (figurative, verbale…).
    $signe = $apres(['#\(\s*540\s*\)\s*[:\-]?\s*(?:[^\n]{0,30}(?:marque|mark|merk)[^\n]*\n\s*)?([^\n]{2,80})#iu']);
    if ($signe === '' || !preg_match('#atelier#iu', $signe)) $signe = 'L’ATELIER BY';
    $type = $apres(['#\(\s*550\s*\)\s*[:\-]?\s*(?:[^\n]{0,30}(?:type|nature|soort)[^\n]*\n\s*)?([^\n]{2,60})#iu']);
    $types = [['#figurati|beeld|image#iu', 'marque figurative', 'beeldmerk'], ['#verbal|word|woord|mot#iu', 'marque verbale', 'woordmerk'], ['#position|positie#iu', 'marque de position', 'positiemerk']];
    foreach ($types as [$re, $fr, $nl]) {
        if ($type !== '' && preg_match($re, $type)) {
            $ue = ($champs['marque_office.nl'] ?? '') !== '' && str_contains($champs['marque_office'] ?? '', 'Union');
            $champs['marque_description'] = ($ue ? 'de l’Union européenne ' : '') . '« ' . $signe . ' », ' . $fr;
            $champs['marque_description.nl'] = ($ue ? 'van de Europese Unie ' : '') . '“' . $signe . '”, ' . $nl;
            break;
        }
    }
    return $champs;
}

/** Les fichiers d'une annexe (son modèle par code) lus : texte et champs reconnus, fichier par fichier. */
function legal_annexe_lire(string $code): array
{
    if (!isset(LEGAL_VARS_ANNEXE[$code])) return ['code' => 404, 'error' => 'annexe'];
    $st = db()->prepare('SELECT id FROM crm_doc_templates WHERE code = ? ORDER BY active DESC, id LIMIT 1');
    $st->execute([$code]);
    $tpl = (int) ($st->fetchColumn() ?: 0);
    if ($tpl <= 0) return ['code' => 404, 'error' => 'modele'];
    $outil = trim((string) @shell_exec('command -v pdftotext 2>/dev/null')) !== '';
    $fichiers = [];
    $champs = [];
    foreach (template_annex_files($tpl) as $p) {
        $data = (string) ($p['data'] ?? '');
        $txt = legal_pdf_texte($data);
        $lu = $txt !== '' ? legal_lire_marque($txt) : [];
        foreach ($lu as $k => $v) $champs[$k] ??= $v;   // le premier fichier qui le dit
        $fichiers[] = ['nom' => (string) $p['filename'], 'key' => (string) $p['key'], 'lang' => (string) ($p['lang'] ?? ''),
            'lisible' => $txt !== '', 'champs' => $lu, 'extrait' => mb_substr($txt, 0, 1800)];
    }
    return ['ok' => true, 'code' => $code, 'cles' => LEGAL_VARS_ANNEXE[$code], 'champs' => $champs, 'fichiers' => $fichiers, 'outil' => $outil];
}

function legal_route(string $method, string $path): ?array
{
    $code = static function (array $r): array { if (isset($r['code']) && is_int($r['code'])) { http_response_code((int) $r['code']); unset($r['code']); } return $r; };
    if ($method === 'GET' && preg_match('#^/legal/annexe-lire/([a-z0-9-]+)$#', $path, $m)) return $code(legal_annexe_lire($m[1]));
    if ($method === 'GET' && $path === '/legal/suivi') return legal_suivi();
    if ($method === 'GET' && $path === '/legal/etude-cert') return ['ok' => true, 'annexe' => legal_etude_cert_no()];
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
        $lg = (($_GET['lang'] ?? '') === 'nl') ? 'nl' : 'fr';
        if ($method === 'POST') return $code(legal_deposer((int) $m[1], $lg));
        if ($method === 'GET') legal_servir((int) $m[1], !empty($_GET['dl']), $lg);
        if ($method === 'DELETE' && $lg === 'nl') return $code(legal_retirer_nl((int) $m[1]));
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
