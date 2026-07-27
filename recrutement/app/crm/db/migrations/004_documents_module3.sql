-- Migration 004 — Module 3 (lecture & interprétation IA) + téléversement.
--
-- Étend crm_documents pour porter un fichier téléversé (PDF/image) et le
-- résultat de l'analyse IA, et ajoute une table crm_settings (clé/valeur) pour
-- stocker la clé API Anthropic et le modèle depuis l'interface — sans SSH.
-- Additif et ré-exécutable (les ADD COLUMN en double sont ignorés à l'exécution).

USE atelierby_db;

ALTER TABLE crm_documents ADD COLUMN file_path   VARCHAR(255) NULL;
ALTER TABLE crm_documents ADD COLUMN mime        VARCHAR(100) NULL;
ALTER TABLE crm_documents ADD COLUMN source_kind ENUM('genere','televerse') NOT NULL DEFAULT 'genere';
ALTER TABLE crm_documents ADD COLUMN ai_summary  MEDIUMTEXT NULL;
ALTER TABLE crm_documents ADD COLUMN ai_fields   MEDIUMTEXT NULL;   -- JSON [{libelle,valeur}]
ALTER TABLE crm_documents ADD COLUMN ai_alerts   MEDIUMTEXT NULL;   -- JSON ["…"]
ALTER TABLE crm_documents ADD COLUMN ai_model    VARCHAR(80) NULL;
ALTER TABLE crm_documents ADD COLUMN ai_at       TIMESTAMP NULL DEFAULT NULL;

-- Réglages CRM (clé/valeur) — dont la clé API IA et le modèle.
CREATE TABLE IF NOT EXISTS crm_settings (
  skey       VARCHAR(64) NOT NULL PRIMARY KEY,
  svalue     TEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
