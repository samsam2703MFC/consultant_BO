-- 020 — Relances & inactivité par étape.
-- La configuration vit sur l'ÉTAPE (crm_stages.fu_config, JSON — clés absentes
-- = héritées des défauts globaux crm_settings.followup_defaults) ; l'état de
-- relance se déduit du journal crm_followup_logs (unicité anti double-relance).
-- L'API applique ces changements toute seule au premier appel.

ALTER TABLE crm_stages     ADD COLUMN fu_config TEXT NULL;
ALTER TABLE crm_candidates ADD COLUMN last_activity_at DATETIME NULL,
                           ADD COLUMN auto_archived TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS crm_followup_logs (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  candidate   VARCHAR(160) NOT NULL,
  stage_idx   SMALLINT NOT NULL,
  stage_label VARCHAR(160) NOT NULL DEFAULT '',
  event       VARCHAR(30) NOT NULL,          -- relance | archivage | reactivation | annulation
  reminder_no SMALLINT NOT NULL DEFAULT 0,
  trigger_by  VARCHAR(20) NOT NULL DEFAULT 'auto',
  entered_at  DATETIME NULL,
  payload     TEXT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_fu_cand (candidate),
  UNIQUE KEY uq_fu_once (candidate, stage_idx, event, reminder_no, entered_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Initialisation de l'existant : dernière activité connue = dernier e-mail
-- entrant du candidat, sinon sa dernière validation d'étape, sinon sa création.
UPDATE crm_candidates c SET c.last_activity_at = COALESCE(
  (SELECT MAX(m.created_at) FROM crm_messages m WHERE m.prospect = c.name AND m.direction = 'entrant'),
  c.stage_changed_at, c.created_at
) WHERE c.last_activity_at IS NULL;
