-- 018 — Profil de la fiche candidat : sexe + tranche d'âge (badges).
-- gender : 'homme' | 'femme' | '' — age_bracket : '<25' | '25-35' | '35-45' | '45-55' | '55+' | ''.
-- L'API applique ces changements toute seule au premier appel (SHOW COLUMNS + ALTER).

ALTER TABLE crm_candidates
  ADD COLUMN gender      VARCHAR(10) NOT NULL DEFAULT '',
  ADD COLUMN age_bracket VARCHAR(10) NOT NULL DEFAULT '';
