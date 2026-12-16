<?php
declare(strict_types=1);

/**
 * Suivi franchisé — les tables NOUVELLES du domaine (préfixe for_sf_*, for_fmt_designations). Les tables reprises du CRM
 * (countdown, formation, examens, guides) sont créées par le code porté lui-même (Task 2), sous leur nouveau nom.
 *
 * Règle : tant que les vues de compatibilité de la migration 008 existent (anciens noms crm_… du groupe SF, jusqu'au plan 4),
 * une colonne ajoutée à une table for_* renommée doit être NULL ou avoir un DEFAULT — les vues sont « SELECT * » figées à
 * leur création et le CRM insère par elles sans connaître la nouvelle colonne.
 */

/** Crée les six tables ; sans effet les fois suivantes (`$refaire` : les tests, après avoir retiré les tables). */
function ensureSuiviFranchise(bool $refaire = false): void
{
    static $fait = false;
    if ($fait && !$refaire) { return; }
    $fait = true;
    $moteur = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    // Un dossier = un candidat devenu franchisé (cand_id = la fiche du CRM, jamais deux dossiers pour elle).
    Db::exec('CREATE TABLE IF NOT EXISTS for_sf_dossiers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cand_id INT NOT NULL,
        nom VARCHAR(160) NOT NULL,
        email VARCHAR(190) NULL,
        telephone VARCHAR(60) NULL,
        lang CHAR(2) NOT NULL DEFAULT \'fr\',
        opp_id INT NULL,
        ville VARCHAR(120) NULL,
        consultant VARCHAR(160) NULL,
        signe_le DATE NULL,
        etape_idx INT NOT NULL DEFAULT 0,
        etape_dates JSON NULL,
        jalons_etat JSON NULL,
        statut ENUM(\'ouvert\',\'arrete\',\'abouti\') NOT NULL DEFAULT \'ouvert\',
        motif VARCHAR(255) NULL,
        recu_le DATETIME NULL,     /* reçu par le passage de relais du CRM (NULL : repris par la reprise unique) */
        cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        maj_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY u_cand (cand_id),
        KEY k_nom (nom)
    )' . $moteur);
    // Plan 4 (16/12/2026) : `recu_le`, posé à la réception d'un dossier par le passage de relais (le premier e-mail du suivi
    // n'est proposé qu'à ces dossiers-là). Une base d'avant la reçoit ici.
    if (Db::rows("SHOW COLUMNS FROM for_sf_dossiers LIKE 'recu_le'") === []) {
        try { Db::exec('ALTER TABLE for_sf_dossiers ADD COLUMN recu_le DATETIME NULL AFTER motif'); } catch (\Throwable $e) { /* posée entre-temps */ }
    }
    // Le fil du dossier : e-mails, SMS et notes.
    Db::exec('CREATE TABLE IF NOT EXISTS for_sf_fil (
        id INT AUTO_INCREMENT PRIMARY KEY,
        dossier_id INT NOT NULL,
        sens ENUM(\'sortant\',\'entrant\',\'note\') NOT NULL DEFAULT \'note\',
        canal ENUM(\'email\',\'sms\',\'note\') NOT NULL DEFAULT \'note\',
        objet VARCHAR(255) NULL,
        texte MEDIUMTEXT NULL,
        a VARCHAR(190) NULL,
        statut VARCHAR(30) NULL,
        par VARCHAR(160) NULL,
        cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        ext_id VARCHAR(190) NULL,
        etape_idx INT NULL,        /* étape du parcours que la ligne concerne (e-mail : étape annoncée ; résumé : étape de sa case) */
        tags VARCHAR(255) NULL,    /* étiquettes jointes par des virgules (resume:<k> = le résumé de la case k) */
        KEY k_dossier (dossier_id, cree_le),
        UNIQUE KEY u_ext (ext_id)
    )' . $moteur);
    // Les étapes du parcours après la signature (le moteur d'étapes du dossier).
    Db::exec('CREATE TABLE IF NOT EXISTS for_sf_etapes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        position INT NOT NULL DEFAULT 0,
        nom VARCHAR(160) NOT NULL,
        couleur_phase VARCHAR(20) NULL,
        jalons JSON NULL,
        delai_min INT NULL,
        delai_unite VARCHAR(10) NULL,
        delai_depuis INT NULL, /* index d une étape précédente ; NULL = étape précédente (à partir de l index 1) ; -1 = depuis signe_le du dossier (signature du contrat) */
        owner_noms JSON NULL,
        mail_objet VARCHAR(255) NULL,
        mail_corps MEDIUMTEXT NULL,
        sms_corps TEXT NULL,
        actif TINYINT(1) NOT NULL DEFAULT 1,
        KEY k_position (position)
    )' . $moteur);
    // Le formateur désigné pour chaque bloc de formation d'un dossier.
    Db::exec('CREATE TABLE IF NOT EXISTS for_fmt_designations (
        dossier_id INT NOT NULL,
        bloc INT NOT NULL,
        nom VARCHAR(160) NOT NULL,
        email VARCHAR(190) NULL,
        PRIMARY KEY (dossier_id, bloc)
    )' . $moteur);
    // Les traductions du suivi : clé = l'empreinte du français (comme au CRM), sans copie de la table du CRM.
    Db::exec('CREATE TABLE IF NOT EXISTS for_sf_traductions (
        h CHAR(64) NOT NULL,
        lang CHAR(2) NOT NULL,
        txt MEDIUMTEXT NOT NULL,
        origine VARCHAR(10) NOT NULL DEFAULT \'ia\',
        src MEDIUMTEXT NULL,
        par VARCHAR(160) NULL,
        maj_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (h, lang)
    )' . $moteur);
    // Les fichiers joints à l'e-mail d'une étape (lang NULL = toutes les langues ; sinon fr · nl · en).
    Db::exec('CREATE TABLE IF NOT EXISTS for_sf_etape_fichiers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        etape_id INT NOT NULL,
        nom VARCHAR(200) NOT NULL,
        mime VARCHAR(100) NOT NULL,
        lang CHAR(2) NULL,
        data LONGBLOB NOT NULL,
        cree_le DATETIME DEFAULT CURRENT_TIMESTAMP,
        KEY k_etape (etape_id)
    )' . $moteur);
}
