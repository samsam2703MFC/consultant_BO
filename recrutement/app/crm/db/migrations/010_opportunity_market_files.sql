-- Études de marché (PDF) attachées à un emplacement (crm_cd_opportunities).
-- ---------------------------------------------------------------------------
-- Ajoute deux colonnes : market_pre_file (pré-étude de marché) et
-- market_full_file (étude de marché complète), stockant le chemin web du PDF.
--
-- L'API les crée automatiquement au premier appel (voir opp_ensure_market_columns()
-- dans api/index.php) — ce fichier n'est utile que pour appliquer/tracer la
-- migration à la main dans phpMyAdmin (base atelierby_db). Idempotent.

USE atelierby_db;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'crm_cd_opportunities' AND COLUMN_NAME = 'market_pre_file');
SET @sql := IF(@has = 0,
  'ALTER TABLE crm_cd_opportunities ADD COLUMN market_pre_file VARCHAR(255) NULL, ADD COLUMN market_full_file VARCHAR(255) NULL',
  'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
