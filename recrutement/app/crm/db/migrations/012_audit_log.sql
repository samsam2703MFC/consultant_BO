-- Module #12 — Journal de traçabilité (crm_audit_log)
-- ---------------------------------------------------------------------------
-- Trace chaque action du CRM en l'associant au consultant réellement connecté
-- (auteur, e-mail, id crm_users), avec la date/heure et l'identifiant de
-- session. Permet à la marque d'utiliser une adresse d'envoi générique
-- (franchise@atelierby.be) tout en conservant QUI a agi. Exploité par le back
-- office (onglet Consultants → Journal d'activité).
--
-- Idempotent : à coller dans phpMyAdmin (base atelierby_db) sans risque de
-- doublon. L'API crée aussi cette table automatiquement au 1er appel (voir
-- ensure_audit_schema() dans api/index.php) — ce fichier n'est utile que pour
-- appliquer/tracer la migration à la main.
--
--   mysql --default-character-set=utf8mb4 -u sam -p atelierby_db < 012_audit_log.sql

USE atelierby_db;

CREATE TABLE IF NOT EXISTS crm_audit_log (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NULL,                 -- consultant connecté (crm_users.id), NULL = système
  user_name   VARCHAR(160) NOT NULL DEFAULT '',
  user_email  VARCHAR(190) NOT NULL DEFAULT '',
  session_id  VARCHAR(64)  NOT NULL DEFAULT '',  -- identifiant de session (session utilisateur)
  action      VARCHAR(64)  NOT NULL,             -- login, email_sent, note_added, appointment_saved, document_saved…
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
