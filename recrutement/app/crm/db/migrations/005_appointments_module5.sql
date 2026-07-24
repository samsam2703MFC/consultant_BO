-- Module 5 — Rendez-vous & Google Calendar.
-- Table des rendez-vous (créneaux liés à un prospect) + colonnes de synchro
-- Google Calendar. Additif & idempotent (CREATE TABLE IF NOT EXISTS).
USE atelierby_db;

CREATE TABLE IF NOT EXISTS crm_appointments (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  prospect      VARCHAR(200) NULL,                 -- nom du prospect (dénormalisé)
  title         VARCHAR(200) NOT NULL,
  starts_at     DATETIME NOT NULL,
  ends_at       DATETIME NULL,
  location      VARCHAR(200) NULL,
  notes         TEXT NULL,
  status        ENUM('prevu','confirme','annule','termine') NOT NULL DEFAULT 'prevu',
  gcal_event_id VARCHAR(255) NULL,                 -- id de l'événement Google Calendar
  gcal_link     VARCHAR(500) NULL,                 -- lien (htmlLink) vers l'événement
  created_by    VARCHAR(160) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_crm_appts_start (starts_at),
  INDEX idx_crm_appts_prospect (prospect)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Les identifiants Google Calendar (service account JSON + id de l'agenda) sont
-- stockés dans crm_settings (déjà créée au Module 3) — rien à migrer ici.
