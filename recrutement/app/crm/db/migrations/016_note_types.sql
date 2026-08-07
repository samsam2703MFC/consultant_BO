-- 016 — Notes typées : colonnes type + sous-type sur crm_notes (non destructif).
-- Utilisé par le bloc « Appel au candidat » de la modale d'étape :
-- note_type = 'appel', note_subtype = 'repondu' | 'sans_reponse'.
-- L'API applique ces changements toute seule au premier appel (SHOW COLUMNS + ALTER).

ALTER TABLE crm_notes
  ADD COLUMN note_type    VARCHAR(30) NULL,
  ADD COLUMN note_subtype VARCHAR(30) NULL;
