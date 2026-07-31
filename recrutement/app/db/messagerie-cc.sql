-- Messagerie CRM : copies carbone (Cc) des e-mails envoyés.
-- Ajoute la colonne cc_addr à crm_messages — le journal retient ainsi les
-- adresses en copie (l'envoi Cc fonctionne même sans cette colonne).
--
-- Compatible MySQL et MariaDB, rejouable sans erreur.
-- phpMyAdmin : sélectionner atelierby_db → onglet Importer → ce fichier.

USE atelierby_db;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'crm_messages' AND COLUMN_NAME = 'cc_addr') = 0,
  'ALTER TABLE crm_messages ADD COLUMN cc_addr VARCHAR(255) NULL AFTER to_addr',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
