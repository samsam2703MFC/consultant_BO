-- 017 — Valeur par défaut d'une variable personnalisée de modèle de document.
-- Encodée dans Paramètres → Documents (bloc « Variables personnalisées »),
-- appliquée à la génération, ajustable au cas par cas dans le panneau d'étape.
-- L'API applique ce changement toute seule au premier appel (SHOW COLUMNS + ALTER).

ALTER TABLE crm_doc_variables
  ADD COLUMN default_value VARCHAR(500) NULL;
