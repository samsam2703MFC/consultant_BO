-- Module 6 — Messagerie intégrée au CRM.
-- Journal des échanges (e-mails sortants/entrants + notes) par prospect.
-- Les identifiants SMTP sont stockés dans crm_settings. Idempotent.
USE atelierby_db;

CREATE TABLE IF NOT EXISTS crm_messages (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  prospect    VARCHAR(200) NULL,                  -- nom du prospect (dénormalisé)
  direction   ENUM('sortant','entrant') NOT NULL DEFAULT 'sortant',
  channel     ENUM('email','note') NOT NULL DEFAULT 'email',
  to_addr     VARCHAR(255) NULL,
  from_addr   VARCHAR(255) NULL,
  subject     VARCHAR(255) NULL,
  body        MEDIUMTEXT NOT NULL,
  status      ENUM('brouillon','envoye','echec','recu') NOT NULL DEFAULT 'brouillon',
  error       VARCHAR(255) NULL,
  created_by  VARCHAR(160) NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_crm_messages_prospect (prospect),
  INDEX idx_crm_messages_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
