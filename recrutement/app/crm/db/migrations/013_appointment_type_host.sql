-- Modules #7/#8/#9 — Type de rendez-vous + modalités d'accueil
-- ---------------------------------------------------------------------------
-- Ajoute à crm_appointments :
--   - appt_type        : type de rendez-vous OBLIGATOIRE (telephone | visio | physique)
--   - meet_url         : lien de visioconférence
--   - host_name        : personne d'accueil
--   - host_email       : son e-mail (déclenche l'e-mail automatique #9)
--   - host_phone       : son numéro de téléphone
--   - host_notified_at : garde-fou anti-renvoi de la notification d'accueil
--
-- Ces informations alimentent aussi les variables des modèles de documents et
-- d'e-mails ({rdv_date}, {rdv_heure}, {rdv_type}, {rdv_lieu}, {rdv_lien},
-- {rdv_accueil}, {rdv_telephone}).
--
-- Idempotent : à coller dans phpMyAdmin (base atelierby_db) sans risque de
-- doublon. L'API applique de toute façon ces changements automatiquement au
-- premier appel (voir ensure_appt_meeting_schema() dans api/index.php) — ce
-- fichier n'est utile que pour appliquer/tracer la migration à la main.
--
--   mysql --default-character-set=utf8mb4 -u sam -p atelierby_db < 013_appointment_type_host.sql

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

CALL crm_add_col('crm_appointments', 'appt_type',        "appt_type VARCHAR(20) NOT NULL DEFAULT 'physique'");
CALL crm_add_col('crm_appointments', 'meet_url',         'meet_url VARCHAR(500) NULL');
CALL crm_add_col('crm_appointments', 'host_name',        'host_name VARCHAR(160) NULL');
CALL crm_add_col('crm_appointments', 'host_email',       'host_email VARCHAR(190) NULL');
CALL crm_add_col('crm_appointments', 'host_phone',       'host_phone VARCHAR(60) NULL');
CALL crm_add_col('crm_appointments', 'host_notified_at', 'host_notified_at DATETIME NULL');

DROP PROCEDURE IF EXISTS crm_add_col;
