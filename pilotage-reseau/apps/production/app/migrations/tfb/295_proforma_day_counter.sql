-- Numéro de proforma (FP-00001/JJ/MM/AAAA) : dernier numéro donné par jour. La ligne du jour est verrouillée jusqu'à la fin
-- de l'enregistrement : deux proformas créées en même temps n'ont plus le même numéro (le numéro est le titre du virement).
-- Vide au départ : le premier numéro du jour suit le plus grand déjà donné ce jour-là. Aucun numéro existant ne change.
-- Ajout seulement, rejouable.

CREATE TABLE IF NOT EXISTS n_proforma_day_counter (
  day DATE NOT NULL PRIMARY KEY,
  last_num INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='ostatni numer proformy z dnia';
