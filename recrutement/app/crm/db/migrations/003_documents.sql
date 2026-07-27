-- Migration 003 — Publipostage & Lexique documentaire (Modules 1 & 4).
--
-- Ajoute quatre tables INDÉPENDANTES du cycle /state (qui, lui, réécrit
-- entièrement crm_stages/crm_candidates à chaque sauvegarde). Les documents
-- référencent donc le prospect par son NOM (dénormalisé), pas par un id
-- instable. Additif et ré-exécutable (CREATE ... IF NOT EXISTS + INSERT IGNORE).
--
-- Run:  mysql -u <user> -p atelierby_db < app/crm/db/migrations/003_documents.sql
--   ou : phpMyAdmin (atelierby_db → SQL).

USE atelierby_db;

-- Taxonomie du Lexique (Module 4) — types de documents, administrable.
CREATE TABLE IF NOT EXISTS crm_doc_types (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type_key  VARCHAR(40) NOT NULL,           -- clé stable (officiel, dip, contrat…)
  label     VARCHAR(120) NOT NULL,
  position  INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_crm_doc_types_key (type_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Modèles de publipostage (Module 1) — corps HTML avec des {{variables}}.
CREATE TABLE IF NOT EXISTS crm_doc_templates (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type_id    INT UNSIGNED NULL,
  name       VARCHAR(160) NOT NULL,
  body       MEDIUMTEXT NOT NULL,           -- HTML avec placeholders {{cle}}
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (type_id) REFERENCES crm_doc_types(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Variables de fusion d'un modèle (add variable).
CREATE TABLE IF NOT EXISTS crm_doc_variables (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  template_id INT UNSIGNED NOT NULL,
  var_key     VARCHAR(60) NOT NULL,         -- ex. nom_prospect
  label       VARCHAR(160) NOT NULL,
  source      VARCHAR(40) NOT NULL DEFAULT 'manual', -- candidate.name | system.today | manual …
  required    TINYINT(1) NOT NULL DEFAULT 0,
  position    INT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (template_id) REFERENCES crm_doc_templates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Documents générés / classés (le Lexique).
CREATE TABLE IF NOT EXISTS crm_documents (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type_id     INT UNSIGNED NULL,
  template_id INT UNSIGNED NULL,
  name        VARCHAR(200) NOT NULL,
  prospect    VARCHAR(200) NULL,            -- nom du prospect (dénormalisé)
  stage_label VARCHAR(160) NULL,            -- étape d'origine (dénormalisée)
  status      ENUM('brouillon','genere','envoye','signe') NOT NULL DEFAULT 'genere',
  body        MEDIUMTEXT NOT NULL,          -- HTML fusionné
  created_by  VARCHAR(160) NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_crm_documents_type (type_id),
  INDEX idx_crm_documents_prospect (prospect),
  INDEX idx_crm_documents_created (created_at),
  FOREIGN KEY (type_id) REFERENCES crm_doc_types(id) ON DELETE SET NULL,
  FOREIGN KEY (template_id) REFERENCES crm_doc_templates(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Types de départ (extensibles depuis l'UI).
INSERT IGNORE INTO crm_doc_types (type_key, label, position) VALUES
 ('officiel', 'Document officiel', 0),
 ('dip',      'DIP (information précontractuelle)', 1),
 ('contrat',  'Contrat', 2),
 ('location', 'Location', 3),
 ('bail',     'Bail', 4);
