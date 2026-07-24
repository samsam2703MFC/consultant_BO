-- Étapes : paramètres de rendez-vous (Module 5 intégré au workflow).
-- Une étape peut « nécessiter un rendez-vous », avec une durée (minutes) et un
-- lieu (localisation Google/adresse). Additif & idempotent.
USE atelierby_db;

ALTER TABLE crm_stages ADD COLUMN needs_appointment TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE crm_stages ADD COLUMN appt_duration_min INT UNSIGNED NOT NULL DEFAULT 60;
ALTER TABLE crm_stages ADD COLUMN appt_location VARCHAR(255) NULL;
