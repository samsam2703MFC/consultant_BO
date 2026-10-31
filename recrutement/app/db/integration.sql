-- Links the 3 apps by a shared candidate identity (email).
-- Run AFTER cd_* and crm_* exist:
--   mysql -u sam -p atelierby_db < integration.sql

USE atelierby_db;

-- CRM candidate gets an email so a landing lead / portal account map to it.
-- Compatible MySQL et MariaDB : « ADD COLUMN IF NOT EXISTS » n'existe que sur
-- MariaDB et fait échouer MySQL avec #1064.
SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'crm_candidates' AND COLUMN_NAME = 'email') = 0,
  'ALTER TABLE crm_candidates ADD COLUMN email VARCHAR(190) NULL AFTER name',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'crm_candidates' AND INDEX_NAME = 'idx_crm_candidates_email') = 0,
  'CREATE INDEX idx_crm_candidates_email ON crm_candidates (email)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Portal accounts are matched by email (already UNIQUE on crm_cd_candidates.email).
-- Landing leads already carry email. Nothing else to change.

-- Give the demo CRM candidates plausible e-mails (so they, too, could link).
UPDATE crm_candidates SET email = 'thomas.lemaire@example.be'   WHERE name = 'Thomas Lemaire'   AND (email IS NULL OR email='');
UPDATE crm_candidates SET email = 'sophie.marchal@example.be'   WHERE name = 'Sophie Marchal'   AND (email IS NULL OR email='');
UPDATE crm_candidates SET email = 'karim.haddad@example.be'     WHERE name = 'Karim Haddad'     AND (email IS NULL OR email='');
UPDATE crm_candidates SET email = 'elise.dubois@example.be'     WHERE name = 'Élise Dubois'     AND (email IS NULL OR email='');
UPDATE crm_candidates SET email = 'marc.ferolli@example.be'     WHERE name = 'Marc Ferolli'     AND (email IS NULL OR email='');
UPDATE crm_candidates SET email = 'nadia.bensalah@example.be'   WHERE name = 'Nadia Ben Salah'  AND (email IS NULL OR email='');
UPDATE crm_candidates SET email = 'julien.piret@example.be'     WHERE name = 'Julien Piret'     AND (email IS NULL OR email='');
UPDATE crm_candidates SET email = 'amelie.renard@example.be'    WHERE name = 'Amélie Renard'    AND (email IS NULL OR email='');
