-- 015 — Modèles de documents v2 : code (slug), description, format de sortie,
-- statut actif/archivé, et rattachement MULTI-étapes (pivot avec « obligatoire »
-- et déclencheur). Équivalent phpMyAdmin de ensure_doc_templates_v2() —
-- l'API applique ces changements toute seule au premier appel.

ALTER TABLE crm_doc_templates
  ADD COLUMN code        VARCHAR(80)  NULL AFTER name,
  ADD COLUMN description VARCHAR(255) NULL AFTER code,
  ADD COLUMN fmt         VARCHAR(10)  NOT NULL DEFAULT 'pdf' AFTER description,
  ADD COLUMN active      TINYINT(1)   NOT NULL DEFAULT 1 AFTER fmt;

CREATE TABLE IF NOT EXISTS crm_doc_template_stages (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  template_id INT UNSIGNED NOT NULL,
  stage_label VARCHAR(160) NOT NULL,
  required    TINYINT(1) NOT NULL DEFAULT 0,        -- document obligatoire à cette étape
  trig        VARCHAR(20) NOT NULL DEFAULT 'manuel', -- 'manuel' | 'entree_etape'
  position    INT UNSIGNED NOT NULL DEFAULT 0,
  INDEX idx_crm_tpl_stages_tpl (template_id),
  INDEX idx_crm_tpl_stages_stage (stage_label)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Migration douce : l'ancien rattachement 1-étape rejoint le pivot.
INSERT INTO crm_doc_template_stages (template_id, stage_label, required, trig, position)
SELECT t.id, t.stage_label, 0, 'manuel', 0 FROM crm_doc_templates t
WHERE t.stage_label IS NOT NULL AND t.stage_label <> ''
  AND NOT EXISTS (SELECT 1 FROM crm_doc_template_stages s WHERE s.template_id = t.id);
