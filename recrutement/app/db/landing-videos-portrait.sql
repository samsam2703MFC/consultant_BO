-- Carrousel « En vidéo » : vidéos verticales (9:16). Ajoute une colonne
-- « portrait » sur crm_fl_videos — cochable vidéo par vidéo dans le CRM.
-- Les liens YouTube Shorts passent en portrait automatiquement, même sans
-- cocher la case.
--
-- Compatible MySQL et MariaDB, rejouable sans erreur.
-- phpMyAdmin : sélectionner atelierby_db → onglet Importer → ce fichier.

USE atelierby_db;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'crm_fl_videos' AND COLUMN_NAME = 'portrait') = 0,
  'ALTER TABLE crm_fl_videos ADD COLUMN portrait TINYINT(1) NOT NULL DEFAULT 0',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
