-- « Pobierz nowe z KSeF » (factures d'achat) : date jusqu'à laquelle tout ce que KSeF détient a été importé, par environnement.
-- stored_until (UTC) = date d'enregistrement permanent (PermanentStorage) : elle n'avance que lorsque tout ce qui précède est
-- importé, ainsi rien n'est perdu quand il y a plus de factures que l'import d'un clic. Sans ligne : premier passage = rattrapage
-- unique des 89 derniers jours. Rejouable.
CREATE TABLE IF NOT EXISTS n_ksef_purchase_sync (
    environment ENUM('test','production') NOT NULL PRIMARY KEY,
    stored_until DATETIME NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
