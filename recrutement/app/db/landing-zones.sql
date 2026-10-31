-- Emplacements proposés sur la page franchise (liste déroulante du formulaire).
-- Aucune table créée : une colonne sur crm_cd_opportunities, deux sur crm_fl_leads.
--
-- Compatible MySQL et MariaDB, et rejouable sans erreur : chaque colonne n'est
-- ajoutée que si elle manque (« ADD COLUMN IF NOT EXISTS » n'existe que sur
-- MariaDB — MySQL le refuse avec une erreur #1064).
--
-- phpMyAdmin : sélectionner atelierby_db → onglet Importer → ce fichier.
-- En ligne de commande :
--   mysql --default-character-set=utf8mb4 -u sam -p atelierby_db < landing-zones.sql

USE atelierby_db;

-- ---------------------------------------------------------------------
--  Le CRM décide quelles opportunités sont proposées aux visiteurs.
-- ---------------------------------------------------------------------
SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME   = 'crm_cd_opportunities'
       AND COLUMN_NAME  = 'on_landing') = 0,
  'ALTER TABLE crm_cd_opportunities ADD COLUMN on_landing TINYINT(1) NOT NULL DEFAULT 0 AFTER kind',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Par défaut, les emplacements déjà marqués « disponible » sont publiés.
UPDATE crm_cd_opportunities SET on_landing = 1 WHERE kind = 'avail';

-- ---------------------------------------------------------------------
--  Le lead garde l'emplacement choisi et, le cas échéant, la commune souhaitée.
-- ---------------------------------------------------------------------
SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME   = 'crm_fl_leads'
       AND COLUMN_NAME  = 'zone') = 0,
  'ALTER TABLE crm_fl_leads ADD COLUMN zone VARCHAR(160) NULL AFTER message',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME   = 'crm_fl_leads'
       AND COLUMN_NAME  = 'zone_wish') = 0,
  'ALTER TABLE crm_fl_leads ADD COLUMN zone_wish VARCHAR(160) NULL AFTER zone',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------
--  Les candidats sans emplacement défini sont marqués « En attente ».
-- ---------------------------------------------------------------------
UPDATE crm_candidates SET zone = 'En attente' WHERE zone IS NULL OR zone = '' OR zone = 'À préciser';
UPDATE crm_cd_candidates  SET zone = 'En attente' WHERE zone = 'À préciser';
