-- Migration 004 — bibliothèque de formulaires du parcours candidat.
--
-- Les questions posées au candidat étaient écrites en dur dans le code du
-- portail : en changer une seule demandait un déploiement. Elles vivent
-- désormais en base, groupées en formulaires composés depuis le CRM
-- (Paramètres → Formulaires) et rattachés à une étape via le micro-module
-- « Questionnaire » (crm_stage_modules.config → {"formId": N}).
--
-- L'application crée ces tables toute seule au premier appel des routes
-- /forms. Ce fichier sert à passer la migration à la main et à garder une
-- trace du schéma.
--
-- Lancer :  mysql -u <user> -p atelierby_db < app/crm/db/migrations/004_forms.sql

USE atelierby_db;

-- Un formulaire = un ensemble de questions présenté d'un bloc au candidat.
CREATE TABLE IF NOT EXISTS crm_forms (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  position   INT UNSIGNED NOT NULL DEFAULT 0,
  name       VARCHAR(160) NOT NULL,               -- « Questions préalables à l'entretien »
  intro      VARCHAR(500) NOT NULL DEFAULT '',    -- texte d'accueil affiché au candidat
  archived   TINYINT(1)   NOT NULL DEFAULT 0,
  created_by VARCHAR(160) NOT NULL DEFAULT '',
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Les questions, dans l'ordre d'affichage. Réécrites en bloc à chaque
-- enregistrement du formulaire, comme les documents d'une étape.
CREATE TABLE IF NOT EXISTS crm_form_fields (
  id       INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  form_id  INT UNSIGNED NOT NULL,
  position INT UNSIGNED NOT NULL DEFAULT 0,
  label    VARCHAR(255) NOT NULL,                 -- l'intitulé de la question
  ftype    VARCHAR(20)  NOT NULL DEFAULT 'text',  -- text | textarea | choice | multi | bool | number | date
  options  TEXT         NULL,                     -- JSON : réponses proposées (choice / multi)
  required TINYINT(1)   NOT NULL DEFAULT 0,
  help     VARCHAR(255) NOT NULL DEFAULT '',      -- précision affichée sous la question
  KEY idx_form_fields_form (form_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Les réponses du candidat : une ligne par question, remplacée s'il corrige.
-- Reliées au candidat par son e-mail, la clé qui relie déjà les deux espaces.
CREATE TABLE IF NOT EXISTS crm_form_answers (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  form_id      INT UNSIGNED NOT NULL,
  field_id     INT UNSIGNED NOT NULL,
  email        VARCHAR(190) NOT NULL,
  value        TEXT         NULL,                 -- choix multiples joints par « · »
  submitted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_answer (form_id, field_id, email),
  KEY idx_answers_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
