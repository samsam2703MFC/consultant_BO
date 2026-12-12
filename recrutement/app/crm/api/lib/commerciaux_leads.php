<?php
declare(strict_types=1);

/*
 * Recrutement des commerciaux (client, 18 nov. 2026 : « adapter le CRM pour le recrutement des consultants
 * commerciaux : un poste lié à un formulaire Meta »). COPIE IDENTIQUE dans app/crm/api/lib/ et app/franchise/api/
 * (tools/check-traduction.sh) : le schéma des tables et l'arrivée d'une candidature venue d'un formulaire Meta
 * relié à un poste (réglage meta_forms[formId].poste) — l'API franchise l'appelle depuis fl_meta_traiter, le CRM
 * depuis « Ajouter un candidat ». Le reste (écran, étapes, entrevues, feuille de mission) vit dans
 * app/crm/api/lib/commerciaux.php.
 */

/** Les quatre tables du recrutement des commerciaux (créées par le premier qui en a besoin). */
function rc_schema(PDO $pdo): void
{
    static $ok = false;
    if ($ok) return;
    $ok = true;
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_rc_postes (
        id INT AUTO_INCREMENT PRIMARY KEY, titre VARCHAR(160) NOT NULL, secteur VARCHAR(200) NOT NULL DEFAULT '',
        langues VARCHAR(20) NOT NULL DEFAULT 'fr,nl', annonce TEXT NULL, statut VARCHAR(12) NOT NULL DEFAULT 'ouvert',
        mission_type MEDIUMTEXT NULL, par VARCHAR(160) NULL, cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        maj_le DATETIME NULL) DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_rc_candidats (
        id INT AUTO_INCREMENT PRIMARY KEY, poste_id INT NULL, nom VARCHAR(200) NOT NULL DEFAULT '',
        email VARCHAR(190) NOT NULL DEFAULT '', telephone VARCHAR(40) NOT NULL DEFAULT '', lang CHAR(2) NOT NULL DEFAULT 'fr',
        etape VARCHAR(12) NOT NULL DEFAULT 'recu', motif VARCHAR(200) NULL, source VARCHAR(40) NOT NULL DEFAULT '',
        form_name VARCHAR(255) NULL, leadgen_id VARCHAR(40) NULL, reponses MEDIUMTEXT NULL, mission MEDIUMTEXT NULL,
        mission_envoye_le DATETIME NULL, signe_le DATE NULL, cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        maj_le DATETIME NULL, UNIQUE KEY uq_rc_lead (leadgen_id), INDEX idx_rc_poste (poste_id, etape),
        INDEX idx_rc_email (email)) DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_rc_fil (
        id INT AUTO_INCREMENT PRIMARY KEY, cand_id INT NOT NULL, type VARCHAR(16) NOT NULL DEFAULT 'note',
        texte TEXT NOT NULL, par VARCHAR(160) NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_rc_fil (cand_id, le)) DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_rc_entrevues (
        id INT AUTO_INCREMENT PRIMARY KEY, cand_id INT NOT NULL, quand DATETIME NOT NULL, lieu VARCHAR(200) NOT NULL DEFAULT '',
        avec VARCHAR(200) NOT NULL DEFAULT '', statut VARCHAR(10) NOT NULL DEFAULT 'prevue', avis VARCHAR(12) NOT NULL DEFAULT '',
        notes TEXT NULL, par VARCHAR(160) NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_rc_entrevue (cand_id, quand)) DEFAULT CHARSET=utf8mb4");
}

/** Une ligne au fil d'une candidature. */
function rc_fil(PDO $pdo, int $candId, string $type, string $texte, string $par = ''): void
{
    $pdo->prepare('INSERT INTO crm_rc_fil (cand_id, type, texte, par) VALUES (?, ?, ?, ?)')
        ->execute([$candId, mb_substr($type, 0, 16), $texte, $par !== '' ? mb_substr($par, 0, 160) : null]);
}

/**
 * Une candidature arrive pour un poste (formulaire Meta relié, ou saisie à la main).
 * $d : nom, email, telephone, lang, source, formName, leadgenId, reponses (liste de « Question : réponse »),
 *      arrivee (Y-m-d H:i:s ou null), par.
 * Rend ['statut' => nouveau | existant | poste_absent | deja, 'id' => int, 'poste' => titre].
 * Une même adresse déjà candidate au même poste n'est pas recréée : une ligne au fil le dit.
 */
function rc_lead_enregistrer(PDO $pdo, int $posteId, array $d): array
{
    rc_schema($pdo);
    $st = $pdo->prepare('SELECT id, titre FROM crm_rc_postes WHERE id = ?');
    $st->execute([$posteId]);
    $poste = $st->fetch(PDO::FETCH_ASSOC);
    if (!$poste) return ['statut' => 'poste_absent', 'id' => 0, 'poste' => ''];
    $lead = preg_replace('/[^0-9]/', '', (string) ($d['leadgenId'] ?? ''));
    if ($lead !== '') {
        $st = $pdo->prepare('SELECT id FROM crm_rc_candidats WHERE leadgen_id = ?');
        $st->execute([$lead]);
        if ($id = (int) $st->fetchColumn()) return ['statut' => 'deja', 'id' => $id, 'poste' => (string) $poste['titre']];
    }
    $email = strtolower(trim((string) ($d['email'] ?? '')));
    $nom = mb_substr(trim((string) ($d['nom'] ?? '')), 0, 200);
    $source = mb_substr(trim((string) ($d['source'] ?? '')), 0, 40);
    $form = trim((string) ($d['formName'] ?? ''));
    $rep = array_values(array_filter(array_map(fn ($x) => trim((string) $x), (array) ($d['reponses'] ?? [])), fn ($x) => $x !== ''));
    $par = (string) ($d['par'] ?? '');
    $origine = $source !== '' ? $source . ($form !== '' ? " — formulaire « $form »" : '') : 'Saisie à la main';
    if ($email !== '') {
        $st = $pdo->prepare('SELECT id FROM crm_rc_candidats WHERE email = ? AND poste_id = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$email, $posteId]);
        if ($id = (int) $st->fetchColumn()) {
            rc_fil($pdo, $id, 'candidature', "Nouvelle candidature au même poste ($origine)." . ($rep ? "\n" . implode("\n", $rep) : ''), $par);
            $pdo->prepare('UPDATE crm_rc_candidats SET maj_le = NOW() WHERE id = ?')->execute([$id]);
            return ['statut' => 'existant', 'id' => $id, 'poste' => (string) $poste['titre']];
        }
    }
    $lang = in_array($d['lang'] ?? '', ['fr', 'nl', 'en'], true) ? (string) $d['lang'] : 'fr';
    $arrivee = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) ($d['arrivee'] ?? '')) ? (string) $d['arrivee'] : date('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO crm_rc_candidats (poste_id, nom, email, telephone, lang, source, form_name, leadgen_id, reponses, cree_le, maj_le)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')
        ->execute([$posteId, $nom, mb_substr($email, 0, 190), mb_substr(trim((string) ($d['telephone'] ?? '')), 0, 40), $lang,
            $source !== '' ? $source : 'Saisie', $form !== '' ? mb_substr($form, 0, 255) : null, $lead !== '' ? $lead : null,
            json_encode($rep, JSON_UNESCAPED_UNICODE), $arrivee]);
    $id = (int) $pdo->lastInsertId();
    rc_fil($pdo, $id, 'candidature', "Candidature reçue ($origine).", $par);
    return ['statut' => 'nouveau', 'id' => $id, 'poste' => (string) $poste['titre']];
}
