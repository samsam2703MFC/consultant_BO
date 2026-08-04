-- Date de rendez-vous proposée par étape (crm_stages.appt_date).
-- ---------------------------------------------------------------------------
-- Le sélecteur de date des paramètres d'étape (« Prendre un rendez-vous »)
-- enregistre ici une date proposée par défaut, qui pré-remplit la prise de RDV.
--
-- L'API crée la colonne automatiquement au premier appel (voir
-- crm_ensure_stage_appt_date() dans api/index.php) — ce fichier n'est utile que
-- pour appliquer/tracer la migration à la main. Idempotent.

USE atelierby_db;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'crm_stages' AND COLUMN_NAME = 'appt_date');
SET @sql := IF(@has = 0, 'ALTER TABLE crm_stages ADD COLUMN appt_date DATE NULL', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
