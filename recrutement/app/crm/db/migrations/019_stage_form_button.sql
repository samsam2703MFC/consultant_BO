-- 019 — Oui/non par étape : bouton « Remplir le questionnaire » ajouté
-- automatiquement à l'e-mail d'étape quand l'étape a un micro-module
-- Questionnaire (case dans Paramètres → Étapes du parcours → engrenage).
-- L'API applique ce changement toute seule au premier appel (SHOW COLUMNS + ALTER).

ALTER TABLE crm_stages
  ADD COLUMN form_button TINYINT(1) NOT NULL DEFAULT 1;
