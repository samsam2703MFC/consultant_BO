-- Module Analyse — Candidats manuels & campagnes marketing
-- ---------------------------------------------------------------------------
-- Ajoute (1) une table de campagnes marketing à part entière et (2) les
-- colonnes nécessaires pour saisir un candidat à la main, le rattacher à une
-- campagne et lui attribuer un coût publicitaire, avec les champs d'audit.
--
-- Idempotent : à coller dans phpMyAdmin (base atelierby_db) sans risque de
-- doublon. L'API applique de toute façon ces changements automatiquement au
-- premier appel (voir ensure_crm_marketing_schema() dans api/index.php) — ce
-- fichier n'est utile que pour appliquer la migration à la main / la tracer.
--
--   mysql --default-character-set=utf8mb4 -u sam -p atelierby_db < 008_manual_candidates_campaigns.sql

USE atelierby_db;

-- 1) Campagnes marketing (entité propre, indépendante du cycle /state).
CREATE TABLE IF NOT EXISTS crm_campaigns (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position    INT UNSIGNED NOT NULL DEFAULT 0,
  name        VARCHAR(160) NOT NULL,                 -- Nom de la campagne
  ctype       VARCHAR(80)  NOT NULL DEFAULT '',      -- Type (Acquisition, Notoriété, Retargeting…)
  platform    VARCHAR(80)  NOT NULL DEFAULT '',      -- Facebook, Google, Instagram, Référencement, Site web, Événement…
  start_date  DATE NULL,                             -- Date de début
  end_date    DATE NULL,                             -- Date de fin
  spend       DECIMAL(12,2) NOT NULL DEFAULT 0,      -- Coût publicitaire (dépense marketing)
  archived    TINYINT(1) NOT NULL DEFAULT 0,
  created_by  VARCHAR(160) NOT NULL DEFAULT '',      -- audit : qui l'a créée
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_crm_campaigns_pos (position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2) Colonnes candidat pour la saisie manuelle + rattachement campagne + audit.
--    MySQL 8 ne supporte pas « ADD COLUMN IF NOT EXISTS » ; on passe par une
--    procédure qui teste information_schema avant chaque ALTER (compatible
--    MySQL 8 et MariaDB).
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

CALL crm_add_col('crm_candidates', 'first_name',  "first_name  VARCHAR(120) NOT NULL DEFAULT ''");
CALL crm_add_col('crm_candidates', 'last_name',   "last_name   VARCHAR(120) NOT NULL DEFAULT ''");
CALL crm_add_col('crm_candidates', 'phone',       "phone       VARCHAR(60)  NOT NULL DEFAULT ''");
CALL crm_add_col('crm_candidates', 'lead_status', "lead_status VARCHAR(60)  NOT NULL DEFAULT ''");
CALL crm_add_col('crm_candidates', 'source',      "source      VARCHAR(120) NOT NULL DEFAULT ''");
CALL crm_add_col('crm_candidates', 'campaign_id', 'campaign_id INT UNSIGNED NULL');
CALL crm_add_col('crm_candidates', 'is_manual',   'is_manual   TINYINT(1) NOT NULL DEFAULT 0');
CALL crm_add_col('crm_candidates', 'notes_text',  'notes_text  TEXT NULL');
CALL crm_add_col('crm_candidates', 'created_by',  "created_by  VARCHAR(160) NOT NULL DEFAULT ''");

DROP PROCEDURE IF EXISTS crm_add_col;

-- Index de rattachement campagne (ignore l'erreur si déjà présent).
-- Sur MySQL 8 / MariaDB récents « CREATE INDEX IF NOT EXISTS » n'existe pas ;
-- on l'entoure donc d'un test information_schema équivalent côté API.
