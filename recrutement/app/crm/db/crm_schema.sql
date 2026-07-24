-- CRM Suivi Candidat — persistent schema (loads into the existing atelierby_db).
-- phpMyAdmin: select atelierby_db → Import; or: mysql -u sam -p atelierby_db < crm_schema.sql
USE atelierby_db;

SET FOREIGN_KEY_CHECKS = 0;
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
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position      INT UNSIGNED NOT NULL,
  name          VARCHAR(160) NOT NULL,
  blocking      TINYINT(1) NOT NULL DEFAULT 0,
  email_subject VARCHAR(200) NOT NULL DEFAULT '',
  email_body    TEXT NULL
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
  closed_date   VARCHAR(60) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_crm_candidates_email (email)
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

-- ===================== SEED =====================
INSERT INTO crm_stages (position, name, blocking, email_subject, email_body) VALUES
 (0,'Dossier reçu',0,'Bonne réception de votre candidature','Bonjour {prenom},\n\nNous avons bien reçu votre candidature pour L''Atelier By et vous en remercions. Notre équipe l''étudie et revient vers vous sous 5 jours ouvrés.\n\nÀ très vite,\nL''équipe recrutement'),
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

INSERT INTO crm_zones (position, name, type, kind, meta) VALUES
 (0,'Nivelles — Grand-Place','Emplacement disponible','available','95 m² · T4 2026'),
 (1,'Louvain-la-Neuve — Agora','Emplacement disponible','available','78 m² · T1 2027'),
 (2,'Namur','Zone ciblée','target','En prospection'),
 (3,'Wavre','Boutique existante','shop','depuis 2021'),
 (4,'Charleroi','Zone ciblée','target','En prospection');

INSERT INTO crm_candidates (position, name, email, zone, stage_idx, waiting, updated_label) VALUES
 (0,'Thomas Lemaire','thomas.lemaire@example.be','Nivelles — Grand-Place',5,1,'aujourd''hui'),
 (1,'Sophie Marchal','sophie.marchal@example.be','Louvain-la-Neuve — Agora',2,0,'hier'),
 (2,'Karim Haddad','karim.haddad@example.be','Namur',1,1,'il y a 2 j'),
 (3,'Élise Dubois','elise.dubois@example.be','Nivelles — Grand-Place',3,0,'il y a 3 j'),
 (4,'Marc Ferolli','marc.ferolli@example.be','Wavre',6,1,'hier'),
 (5,'Nadia Ben Salah','nadia.bensalah@example.be','Charleroi',0,0,'aujourd''hui'),
 (6,'Julien Piret','julien.piret@example.be','Louvain-la-Neuve — Agora',4,0,'il y a 5 j'),
 (7,'Amélie Renard','amelie.renard@example.be','Namur',7,0,'il y a 1 j');

INSERT INTO crm_notes (candidate_id, position, body, is_private, author, date_label) VALUES
 ((SELECT id FROM crm_candidates WHERE position=0),0,'Très motivé, apport confirmé. Relancer pour le contrat signé.',0,'Pierre B.','hier'),
 ((SELECT id FROM crm_candidates WHERE position=0),1,'Note interne : négocie encore le loyer avec le bailleur.',1,'Pierre B.','il y a 3 j');

INSERT INTO crm_candidate_docs (candidate_id, stage_idx, doc_name, file_name, received) VALUES
 ((SELECT id FROM crm_candidates WHERE position=0),5,'DIP signé','DIP-lemaire-signe.pdf',1);

-- Seed consultants. Both passwords are 'atelier-crm' (bcrypt) — CHANGE THEM in
-- production (UPDATE crm_users SET password_hash = ... , or create real accounts).
INSERT INTO crm_users (email, password_hash, name, role) VALUES
 ('admin@latelierby.be',          '$2y$12$gUWkNDHO9OUaYNAGZ80s9eP0n7Pe7IcCZ1Sp/UZPBhzGOtWRhOvoy', 'Administrateur', 'admin'),
 ('pierre.boseret@latelierby.be', '$2y$12$5JI8gCkg9zOja4IDBGIb2OYNB29A/2lWFZUm3PUCMyAoI8nJPkLNO', 'Pierre Boseret', 'consultant');
