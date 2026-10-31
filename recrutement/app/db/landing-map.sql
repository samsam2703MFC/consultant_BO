-- Carte OpenStreetMap de la section « Implantations » : chaque emplacement
-- (crm_cd_opportunities) peut porter des coordonnées, éditées dans l'écran
-- Emplacements du CRM. Sans coordonnées, il n'apparaît pas sur la carte.
--
-- Compatible MySQL et MariaDB, rejouable sans erreur.
-- phpMyAdmin : sélectionner atelierby_db → onglet Importer → ce fichier.

USE atelierby_db;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'crm_cd_opportunities' AND COLUMN_NAME = 'lat') = 0,
  'ALTER TABLE crm_cd_opportunities ADD COLUMN lat DECIMAL(9,6) NULL, ADD COLUMN lng DECIMAL(9,6) NULL',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Coordonnées des villes des emplacements livrés en démo — uniquement si vides.
UPDATE crm_cd_opportunities SET lat = 50.598130, lng = 4.328520 WHERE city = 'Nivelles'         AND lat IS NULL;
UPDATE crm_cd_opportunities SET lat = 50.668460, lng = 4.611620 WHERE city = 'Louvain-la-Neuve' AND lat IS NULL;
UPDATE crm_cd_opportunities SET lat = 50.715030, lng = 4.399870 WHERE city = 'Waterloo'         AND lat IS NULL;
UPDATE crm_cd_opportunities SET lat = 50.717710, lng = 4.611390 WHERE city = 'Wavre'            AND lat IS NULL;
UPDATE crm_cd_opportunities SET lat = 50.467000, lng = 4.866960 WHERE city = 'Namur'            AND lat IS NULL;
UPDATE crm_cd_opportunities SET lat = 50.665650, lng = 4.567480 WHERE city = 'Ottignies'        AND lat IS NULL;
UPDATE crm_cd_opportunities SET lat = 50.803060, lng = 4.338550 WHERE city = 'Bruxelles Sud'    AND lat IS NULL;
