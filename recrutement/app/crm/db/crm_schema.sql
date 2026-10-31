-- CRM Suivi Candidat — persistent schema (loads into the existing atelierby_db).
-- phpMyAdmin : sélectionner atelierby_db → Importer. En ligne de commande,
-- préciser l'encodage (le client MariaDB utilise latin1 par défaut, ce qui
-- corromprait les accents ; MySQL est déjà en utf8mb4) :
--   mysql --default-character-set=utf8mb4 -u sam -p atelierby_db < crm_schema.sql
USE atelierby_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS crm_stage_modules;
DROP TABLE IF EXISTS crm_audit_log;
DROP TABLE IF EXISTS crm_campaigns;
DROP TABLE IF EXISTS crm_messages;
DROP TABLE IF EXISTS crm_appointments;
DROP TABLE IF EXISTS crm_settings;
DROP TABLE IF EXISTS crm_documents;
DROP TABLE IF EXISTS crm_doc_variables;
DROP TABLE IF EXISTS crm_doc_template_stages;
DROP TABLE IF EXISTS crm_doc_templates;
DROP TABLE IF EXISTS crm_doc_types;
DROP TABLE IF EXISTS crm_login_log;
DROP TABLE IF EXISTS crm_users;
DROP TABLE IF EXISTS crm_candidate_docs;
DROP TABLE IF EXISTS crm_notes;
DROP TABLE IF EXISTS crm_candidates;
DROP TABLE IF EXISTS crm_stage_docs;
DROP TABLE IF EXISTS crm_stages;
DROP TABLE IF EXISTS crm_zones;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE crm_stages (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position          INT UNSIGNED NOT NULL,
  name              VARCHAR(160) NOT NULL,
  blocking          TINYINT(1) NOT NULL DEFAULT 0,
  email_subject     VARCHAR(200) NOT NULL DEFAULT '',
  email_body        TEXT NULL,
  needs_appointment TINYINT(1) NOT NULL DEFAULT 0,       -- l'étape déclenche un RDV
  appt_duration_min INT UNSIGNED NOT NULL DEFAULT 60,    -- durée par défaut (minutes)
  appt_location     VARCHAR(255) NULL                    -- lieu (localisation Google/adresse)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE crm_stage_docs (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  stage_id INT UNSIGNED NOT NULL,
  position INT UNSIGNED NOT NULL,
  name     VARCHAR(160) NOT NULL,
  required TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (stage_id) REFERENCES crm_stages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE crm_zones (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position INT UNSIGNED NOT NULL,
  name     VARCHAR(160) NOT NULL,
  type     VARCHAR(80) NOT NULL,
  kind     ENUM('available','shop','target') NOT NULL,
  meta     VARCHAR(120) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE crm_candidates (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position      INT UNSIGNED NOT NULL,
  name          VARCHAR(160) NOT NULL,
  email         VARCHAR(190) NULL,               -- links to the portal account + lead
  zone          VARCHAR(160) NOT NULL,
  stage_idx     INT UNSIGNED NOT NULL DEFAULT 0,   -- 0-based index into ordered stages
  waiting       TINYINT(1) NOT NULL DEFAULT 0,
  updated_label VARCHAR(60) NOT NULL DEFAULT '',
  closed        TINYINT(1) NOT NULL DEFAULT 0,
  closure_note  TEXT NULL,
  closure_reason VARCHAR(120) NULL,               -- motif d'abandon / de clôture
  closed_date   VARCHAR(60) NULL,
  closed_stage_idx INT NULL,                       -- étape exacte où le candidat a arrêté (audit)
  closed_by     VARCHAR(160) NOT NULL DEFAULT '',  -- utilisateur ayant clôturé/arrêté le parcours (audit)
  -- Saisie manuelle & rattachement marketing (module Analyse). Voir la
  -- migration 008 ; l'API les crée aussi automatiquement au besoin.
  first_name    VARCHAR(120) NOT NULL DEFAULT '',
  last_name     VARCHAR(120) NOT NULL DEFAULT '',
  phone         VARCHAR(60)  NOT NULL DEFAULT '',
  lead_status   VARCHAR(60)  NOT NULL DEFAULT '',  -- statut lead (Nouveau, Contacté, Qualifié, Converti, Perdu…)
  source        VARCHAR(120) NOT NULL DEFAULT '',  -- provenance (Facebook, Google, Référence…)
  campaign_id   INT UNSIGNED NULL,                 -- campagne marketing rattachée (crm_campaigns.id)
  is_manual     TINYINT(1) NOT NULL DEFAULT 0,     -- 1 = saisi à la main dans le CRM
  notes_text    TEXT NULL,                         -- notes libres saisies au formulaire manuel
  created_by    VARCHAR(160) NOT NULL DEFAULT '',  -- audit : consultant ayant créé la fiche
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_crm_candidates_email (email),
  INDEX idx_crm_candidates_campaign (campaign_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Campagnes marketing — entité propre (nom, type, plateforme, dates, dépense).
-- Indépendante du cycle /state : gérée par ses propres endpoints /campaigns.
CREATE TABLE crm_campaigns (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position    INT UNSIGNED NOT NULL DEFAULT 0,
  name        VARCHAR(160) NOT NULL,
  ctype       VARCHAR(80)  NOT NULL DEFAULT '',     -- type de campagne
  platform    VARCHAR(80)  NOT NULL DEFAULT '',     -- Facebook, Google, Instagram, Référence, Site web, Événement…
  start_date  DATE NULL,
  end_date    DATE NULL,
  spend       DECIMAL(12,2) NOT NULL DEFAULT 0,     -- coût publicitaire (dépense marketing)
  archived    TINYINT(1) NOT NULL DEFAULT 0,
  created_by  VARCHAR(160) NOT NULL DEFAULT '',
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_crm_campaigns_pos (position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE crm_notes (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  candidate_id INT UNSIGNED NOT NULL,
  position     INT UNSIGNED NOT NULL,
  body         TEXT NOT NULL,
  is_private   TINYINT(1) NOT NULL DEFAULT 0,
  author       VARCHAR(80) NOT NULL DEFAULT '',
  date_label   VARCHAR(60) NOT NULL DEFAULT '',
  FOREIGN KEY (candidate_id) REFERENCES crm_candidates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE crm_candidate_docs (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  candidate_id INT UNSIGNED NOT NULL,
  stage_idx    INT UNSIGNED NOT NULL,
  doc_name     VARCHAR(160) NOT NULL,
  file_name    VARCHAR(200) NOT NULL,
  received     TINYINT(1) NOT NULL DEFAULT 1,
  uploaded_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (candidate_id) REFERENCES crm_candidates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Consultant accounts — who may sign in to the CRM back-office.
CREATE TABLE crm_users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email         VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,          -- bcrypt (PHP password_hash)
  name          VARCHAR(160) NOT NULL,
  role          ENUM('admin','consultant') NOT NULL DEFAULT 'consultant',
  active        TINYINT(1) NOT NULL DEFAULT 1,  -- 0 = access revoked, keeps the row
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY uq_crm_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Access journal — one row per login attempt, logout, referencing crm_users.
CREATE TABLE crm_login_log (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NULL,                 -- NULL when the e-mail matched no account
  email      VARCHAR(190) NOT NULL,             -- the e-mail that was submitted
  event      ENUM('success','failure','logout','reset') NOT NULL,
  ip         VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_crm_login_log_user (user_id),
  INDEX idx_crm_login_log_created (created_at),
  FOREIGN KEY (user_id) REFERENCES crm_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Journal de traçabilité (Module #12) — chaque action associée au consultant
-- réellement connecté (auteur, e-mail, id), avec date/heure et session. Exploité
-- par le back office (onglet Consultants → Journal). L'API la crée aussi au besoin.
CREATE TABLE crm_audit_log (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NULL,                 -- consultant connecté (crm_users.id), NULL = système
  user_name   VARCHAR(160) NOT NULL DEFAULT '',
  user_email  VARCHAR(190) NOT NULL DEFAULT '',
  session_id  VARCHAR(64)  NOT NULL DEFAULT '',  -- identifiant de session (session utilisateur)
  action      VARCHAR(64)  NOT NULL,             -- verbe : login, email_sent, note_added, appointment_saved…
  entity_type VARCHAR(48)  NOT NULL DEFAULT '',  -- candidate, message, appointment, document, stage, user, module…
  entity_ref  VARCHAR(190) NOT NULL DEFAULT '',  -- nom du prospect / libellé / id
  detail      TEXT NULL,                         -- contexte (JSON)
  ip          VARCHAR(45)  NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,  -- date + heure
  INDEX idx_audit_user (user_id),
  INDEX idx_audit_created (created_at),
  INDEX idx_audit_entity (entity_type, entity_ref),
  INDEX idx_audit_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Micro-modules attachés aux étapes du parcours (Module #5) — socle.
-- Une étape peut porter des micro-modules (documents, questionnaire, validation,
-- tâches, investissement, formation…). Cette table stocke l'attache et la
-- configuration ; chaque micro-module fait l'objet d'un développement propre qui
-- lira sa `config` (JSON). Étape déclenchée → micro-module disponible.
CREATE TABLE crm_stage_modules (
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

-- ---- Publipostage & Lexique documentaire (Modules 1 & 4) ----
-- Tables indépendantes du cycle /state : un document référence le prospect par
-- son nom (dénormalisé), car les id de crm_candidates changent à chaque save.
CREATE TABLE crm_doc_types (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type_key  VARCHAR(40) NOT NULL,
  label     VARCHAR(120) NOT NULL,
  position  INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_crm_doc_types_key (type_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE crm_doc_templates (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type_id    INT UNSIGNED NULL,
  name       VARCHAR(160) NOT NULL,
  code       VARCHAR(80)  NULL,                  -- identifiant technique (slug)
  description VARCHAR(255) NULL,
  fmt        VARCHAR(10)  NOT NULL DEFAULT 'pdf', -- format de sortie : 'pdf' | 'html'
  active     TINYINT(1)   NOT NULL DEFAULT 1,     -- 0 = archivé
  body       MEDIUMTEXT NOT NULL,
  stage_label VARCHAR(160) NULL,                 -- 1er lien d'étape (compatibilité ; source de vérité : pivot)
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (type_id) REFERENCES crm_doc_types(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Rattachement multi-étapes d'un modèle (obligatoire + déclencheur par étape).
CREATE TABLE crm_doc_template_stages (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  template_id INT UNSIGNED NOT NULL,
  stage_label VARCHAR(160) NOT NULL,
  required    TINYINT(1) NOT NULL DEFAULT 0,
  trig        VARCHAR(20) NOT NULL DEFAULT 'manuel',
  position    INT UNSIGNED NOT NULL DEFAULT 0,
  INDEX idx_crm_tpl_stages_tpl (template_id),
  INDEX idx_crm_tpl_stages_stage (stage_label),
  FOREIGN KEY (template_id) REFERENCES crm_doc_templates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE crm_doc_variables (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  template_id INT UNSIGNED NOT NULL,
  var_key     VARCHAR(60) NOT NULL,
  label       VARCHAR(160) NOT NULL,
  source      VARCHAR(40) NOT NULL DEFAULT 'manual',
  required    TINYINT(1) NOT NULL DEFAULT 0,
  position    INT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (template_id) REFERENCES crm_doc_templates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE crm_documents (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type_id     INT UNSIGNED NULL,
  template_id INT UNSIGNED NULL,
  name        VARCHAR(200) NOT NULL,
  prospect    VARCHAR(200) NULL,
  stage_label VARCHAR(160) NULL,
  status      ENUM('brouillon','genere','envoye','signe') NOT NULL DEFAULT 'genere',
  body        MEDIUMTEXT NOT NULL,
  file_path   VARCHAR(255) NULL,                  -- chemin web d'un fichier téléversé
  mime        VARCHAR(100) NULL,
  source_kind ENUM('genere','televerse') NOT NULL DEFAULT 'genere',
  ai_summary  MEDIUMTEXT NULL,                    -- synthèse IA (Module 3)
  ai_fields   MEDIUMTEXT NULL,                    -- JSON [{libelle,valeur}]
  ai_alerts   MEDIUMTEXT NULL,                    -- JSON ["…"]
  ai_model    VARCHAR(80) NULL,
  ai_at       TIMESTAMP NULL DEFAULT NULL,
  created_by  VARCHAR(160) NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_crm_documents_type (type_id),
  INDEX idx_crm_documents_prospect (prospect),
  INDEX idx_crm_documents_created (created_at),
  FOREIGN KEY (type_id) REFERENCES crm_doc_types(id) ON DELETE SET NULL,
  FOREIGN KEY (template_id) REFERENCES crm_doc_templates(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Réglages CRM (clé/valeur) — clé API IA, modèle, identifiants Google Calendar, etc.
CREATE TABLE crm_settings (
  skey       VARCHAR(64) NOT NULL PRIMARY KEY,
  svalue     TEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Rendez-vous (Module 5) — créneaux liés à un prospect, synchronisés en option
-- vers Google Calendar (compte de service). Indépendant du cycle /state.
CREATE TABLE crm_appointments (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  prospect      VARCHAR(200) NULL,
  title         VARCHAR(200) NOT NULL,
  starts_at     DATETIME NOT NULL,
  ends_at       DATETIME NULL,
  location      VARCHAR(200) NULL,
  notes         TEXT NULL,
  status        ENUM('prevu','confirme','annule','termine') NOT NULL DEFAULT 'prevu',
  -- Type de rendez-vous (obligatoire) + modalités d'accueil (Modules #7/#8).
  appt_type     VARCHAR(20) NOT NULL DEFAULT 'physique',  -- telephone | visio | physique
  meet_url      VARCHAR(500) NULL,                        -- lien visioconférence
  host_name     VARCHAR(160) NULL,                        -- personne d'accueil
  host_email    VARCHAR(190) NULL,                        -- son e-mail (notification auto #9)
  host_phone    VARCHAR(60)  NULL,                        -- son numéro de téléphone
  host_notified_at DATETIME NULL,                         -- évite les renvois à l'accueil
  gcal_event_id VARCHAR(255) NULL,
  gcal_event_id_2 VARCHAR(255) NULL,
  gcal_link     VARCHAR(500) NULL,
  reminded_at   DATETIME NULL,
  created_by    VARCHAR(160) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_crm_appts_start (starts_at),
  INDEX idx_crm_appts_prospect (prospect)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Messagerie intégrée (Module 6) — journal des échanges par prospect ; envoi
-- e-mail via SMTP (identifiants dans crm_settings). Indépendant du cycle /state.
CREATE TABLE crm_messages (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  prospect    VARCHAR(200) NULL,
  direction   ENUM('sortant','entrant') NOT NULL DEFAULT 'sortant',
  channel     ENUM('email','note','sms') NOT NULL DEFAULT 'email',
  to_addr     VARCHAR(255) NULL,
  from_addr   VARCHAR(255) NULL,
  subject     VARCHAR(255) NULL,
  body        MEDIUMTEXT NOT NULL,
  status      ENUM('brouillon','envoye','echec','recu') NOT NULL DEFAULT 'brouillon',
  error       VARCHAR(255) NULL,
  tags        VARCHAR(255) NULL,                  -- étiquettes libres (séparées par des virgules)
  ext_uid     VARCHAR(255) NULL,                  -- identifiant IMAP (dédoublonnage réception)
  read_at     TIMESTAMP NULL DEFAULT NULL,        -- lecture d'un e-mail reçu (NULL = non lu)
  hidden      TINYINT(1) NOT NULL DEFAULT 0,      -- masqué (jamais supprimé)
  created_by  VARCHAR(160) NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_crm_messages_prospect (prospect),
  INDEX idx_crm_messages_created (created_at),
  INDEX idx_crm_messages_extuid (ext_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Abonnements Web Push (notifications navigateur même app fermée).
DROP TABLE IF EXISTS crm_push_subs;
CREATE TABLE crm_push_subs (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  endpoint   VARCHAR(512) NOT NULL,
  p256dh     VARCHAR(255) NULL,
  auth       VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_crm_push_endpoint (endpoint(255))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Annexes PDF fixes attachées à une étape (guides de préparation, contrats…),
-- envoyées avec l'e-mail de clôture d'étape. Indépendant du cycle /state.
DROP TABLE IF EXISTS crm_stage_files;
CREATE TABLE crm_stage_files (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  stage_idx  INT NOT NULL,
  name       VARCHAR(200) NOT NULL,
  file_path  VARCHAR(255) NOT NULL,
  mime       VARCHAR(100) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_crm_stage_files_idx (stage_idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Annexes fixes attachées à un modèle de document (ex. les annexes d'un DIP).
CREATE TABLE crm_template_files (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  template_id INT UNSIGNED NOT NULL,
  name        VARCHAR(200) NOT NULL,
  file_path   VARCHAR(255) NOT NULL,
  mime        VARCHAR(100) NULL,
  position    INT UNSIGNED NOT NULL DEFAULT 0,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_crm_template_files_tpl (template_id),
  FOREIGN KEY (template_id) REFERENCES crm_doc_templates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===================== SEED =====================
INSERT INTO crm_doc_types (type_key, label, position) VALUES
 ('officiel', 'Document officiel', 0),
 ('dip',      'DIP (information précontractuelle)', 1),
 ('contrat',  'Contrat', 2),
 ('location', 'Location', 3),
 ('bail',     'Bail', 4);

INSERT INTO crm_stages (position, name, blocking, email_subject, email_body) VALUES
 (0,'Dossier reçu',0,'Votre projet de boulangerie L’Atelier by…','Bonjour {prenom},\n\nNous vous remercions pour l’intérêt que vous portez à notre concept de boulangerie « L’Atelier by… ». Nous sommes ravis d’apprendre que vous envisagez d’ouvrir votre propre boulangerie avec notre concept.\n\nComme nous envisageons de partager votre projet, et avant de vous contacter, nous vous demandons de répondre aux questions suivantes qui nous permettront de cerner vos ambitions :\n1. Quel âge avez-vous ?\n2. Quelle est votre situation professionnelle actuelle ?\n3. Êtes-vous ou avez-vous été indépendant ?\n4. Envisagez-vous d’exploiter votre business en famille ?\n5. Avez-vous une expérience managériale ?\n6. Quels sont les fonds propres dont vous disposez pour investir dans votre business ?\n\nLors de notre entretien, nous aurons l’occasion de parler de toutes les étapes et de préparer la suite de votre projet.\n\nDès votre retour de mail, nous vous rappelons.\nNous serons ravis de vous rencontrer par la suite.\n\n👉 Découvrir notre concept : https://franchise.atelierby.be/\n\nBien cordialement\n\nPierre Boseret\nChercheur de Franchisés talentueux pour L’Atelier by…'),
 (1,'Analyse & validation du dossier',1,'Votre dossier est validé','Bonjour {prenom},\n\nBonne nouvelle : votre dossier est validé ! Nous aimerions vous rencontrer. Répondez à cet e-mail pour convenir d''un créneau d''entretien.\n\nPierre Boseret — L''Atelier By'),
 (2,'Entretien découverte',1,'Confirmation de votre entretien découverte','Bonjour {prenom},\n\nVotre entretien découverte est confirmé le {date}. Nous parlerons de votre projet, de votre zone ({zone}) et répondrons à toutes vos questions.\n\nÀ bientôt,\nL''équipe recrutement'),
 (3,'Immersion en boutique',0,'Votre programme d''immersion','Bonjour {prenom},\n\nVoici le programme de votre immersion en boutique. Merci de nous retourner la convention signée avant votre premier jour.\n\nL''équipe L''Atelier By'),
 (4,'Formation aux 3 métiers',0,'Votre planning de formation','Bonjour {prenom},\n\nVotre formation aux 3 métiers démarre bientôt. Vous trouverez le planning détaillé en pièce jointe.\n\nL''équipe formation'),
 (5,'DIP & signature du contrat',1,'Remise du DIP et du contrat de franchise','Bonjour {prenom},\n\nVeuillez trouver le Document d''Information Précontractuelle (DIP) et le contrat de franchise. Le délai légal de réflexion est de 1 mois avant la signature.\n\nL''équipe L''Atelier By'),
 (6,'Montage financier',1,'Validation de votre montage financier','Bonjour {prenom},\n\nFélicitations, votre montage financier est validé. Nous pouvons avancer vers la signature du bail et la préparation de l''ouverture.\n\nL''équipe L''Atelier By'),
 (7,'Ouverture de la boutique',0,'Félicitations — préparons l''ouverture','Bonjour {prenom},\n\nLe grand jour approche ! Voici la checklist finale avant l''ouverture de votre boutique ({zone}).\n\nToute l''équipe L''Atelier By');

INSERT INTO crm_stage_docs (stage_id, position, name, required) VALUES
 ((SELECT id FROM crm_stages WHERE position=0),0,'CV',1),
 ((SELECT id FROM crm_stages WHERE position=0),1,'Lettre de motivation',1),
 ((SELECT id FROM crm_stages WHERE position=1),0,'Pièce d''identité',1),
 ((SELECT id FROM crm_stages WHERE position=1),1,'Justificatif de capacité d''apport',1),
 ((SELECT id FROM crm_stages WHERE position=3),0,'Convention d''immersion signée',1),
 ((SELECT id FROM crm_stages WHERE position=4),0,'Attestation sur l''honneur',0),
 ((SELECT id FROM crm_stages WHERE position=5),0,'DIP signé',1),
 ((SELECT id FROM crm_stages WHERE position=5),1,'Contrat de franchise signé',1),
 ((SELECT id FROM crm_stages WHERE position=5),2,'Justificatif d''apport',1),
 ((SELECT id FROM crm_stages WHERE position=6),0,'Business plan',1),
 ((SELECT id FROM crm_stages WHERE position=6),1,'Accord de principe bancaire',1),
 ((SELECT id FROM crm_stages WHERE position=7),0,'Bail commercial',1),
 ((SELECT id FROM crm_stages WHERE position=7),1,'Attestations d''assurance',1),
 ((SELECT id FROM crm_stages WHERE position=7),2,'Enregistrement AFSCA',1);

-- Zones : aucun seed. Les emplacements réels sont créés depuis le CRM
-- (onglet « Emplacements », table crm_cd_opportunities).

-- No demo candidates / notes / documents — the CRM starts empty and is filled
-- with real candidates through the app.

-- Seed consultants. Both passwords are 'atelier-crm' (bcrypt) — CHANGE THEM in
-- production (UPDATE crm_users SET password_hash = ... , or create real accounts).
INSERT INTO crm_users (email, password_hash, name, role) VALUES
 ('admin@latelierby.be',          '$2y$12$gUWkNDHO9OUaYNAGZ80s9eP0n7Pe7IcCZ1Sp/UZPBhzGOtWRhOvoy', 'Administrateur', 'admin'),
 ('pierre.boseret@latelierby.be', '$2y$12$5JI8gCkg9zOja4IDBGIb2OYNB29A/2lWFZUm3PUCMyAoI8nJPkLNO', 'Pierre Boseret', 'consultant');
