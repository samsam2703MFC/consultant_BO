-- Module Parcours candidat — Arrêt / abandon du parcours
-- ---------------------------------------------------------------------------
-- Ajoute les colonnes d'audit de l'arrêt du parcours candidat :
--   - closed_stage_idx : l'étape exacte où le candidat s'est arrêté
--   - closed_by        : l'utilisateur (consultant) ayant effectué l'arrêt
-- Le statut « arrêté/abandonné » réutilise les colonnes existantes closed /
-- closure_reason / closure_note / closed_date. Les motifs d'arrêt sont, eux,
-- paramétrables par l'administrateur et stockés en JSON dans crm_settings
-- (clé « closure_reasons ») — aucune table dédiée n'est nécessaire.
--
-- Idempotent : à coller dans phpMyAdmin (base atelierby_db) sans risque de
-- doublon. L'API applique de toute façon ces changements automatiquement au
-- premier appel (voir ensure_crm_marketing_schema() dans api/index.php) — ce
-- fichier n'est utile que pour appliquer la migration à la main / la tracer.
--
--   mysql --default-character-set=utf8mb4 -u sam -p atelierby_db < 009_candidate_abandon.sql

USE atelierby_db;

DROP PROCEDURE IF EXISTS crm_add_col;
DELIMITER //
CREATE PROCEDURE crm_add_col(IN tbl VARCHAR(64), IN col VARCHAR(64), IN ddl VARCHAR(255))
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tbl AND COLUMN_NAME = col
  ) THEN
    SET @s = CONCAT('ALTER TABLE `', tbl, '` ADD COLUMN ', ddl);
    PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
  END IF;
END //
DELIMITER ;

CALL crm_add_col('crm_candidates', 'closed_stage_idx', 'closed_stage_idx INT NULL');
CALL crm_add_col('crm_candidates', 'closed_by',        "closed_by VARCHAR(160) NOT NULL DEFAULT ''");

DROP PROCEDURE IF EXISTS crm_add_col;

-- Motifs d'arrêt paramétrables (facultatif : l'admin peut aussi les gérer
-- depuis Paramètres → Motifs d'arrêt du parcours). Exemple d'initialisation :
-- INSERT INTO crm_settings (skey, svalue) VALUES
--   ('closure_reasons', JSON_ARRAY(
--     'Parcours abouti — boutique ouverte', 'Financement refusé',
--     'Apport insuffisant', 'Candidat non retenu', 'Désistement du candidat',
--     'Injoignable / sans réponse', 'Projet reporté', 'Zone indisponible', 'Autre'))
--   ON DUPLICATE KEY UPDATE svalue = VALUES(svalue);
