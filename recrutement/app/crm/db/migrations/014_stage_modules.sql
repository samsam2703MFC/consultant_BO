-- Module #5 — Micro-modules attachés aux étapes du parcours (socle)
-- ---------------------------------------------------------------------------
-- Une étape du parcours candidat peut porter des micro-modules : documents,
-- questionnaire, validation, tâches, investissement, formation… Cette table
-- stocke l'ATTACHE (quel module, sur quelle étape) et sa CONFIGURATION (JSON).
-- Chaque micro-module fera l'objet d'un développement spécifique qui lira sa
-- propre `config` — le socle ici est commun à tous.
--
-- Principe d'accès : étape déclenchée (active ou terminée) → micro-module
-- disponible ; étape non atteinte → micro-module verrouillé (gris) côté portail.
--
-- Idempotent : à coller dans phpMyAdmin (base atelierby_db) sans risque de
-- doublon. L'API crée aussi la table automatiquement au 1er appel (voir
-- ensure_stage_modules_schema() dans app/crm/api/index.php) — ce fichier n'est
-- utile que pour appliquer/tracer la migration à la main.
--
--   mysql --default-character-set=utf8mb4 -u sam -p atelierby_db < 014_stage_modules.sql

USE atelierby_db;

CREATE TABLE IF NOT EXISTS crm_stage_modules (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  stage_idx  INT UNSIGNED NOT NULL,          -- étape ciblée (index 0-based, comme crm_stage_files)
  position   INT UNSIGNED NOT NULL DEFAULT 0,
  module_key VARCHAR(48)  NOT NULL,          -- documents | questionnaire | validation | taches | investissement | formation | autre
  title      VARCHAR(160) NOT NULL,
  subtitle   VARCHAR(255) NULL,
  config     TEXT NULL,                      -- JSON propre au micro-module (dev spécifique)
  required   TINYINT(1) NOT NULL DEFAULT 0,
  enabled    TINYINT(1) NOT NULL DEFAULT 1,
  created_by VARCHAR(160) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_crm_stage_modules_stage (stage_idx, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
