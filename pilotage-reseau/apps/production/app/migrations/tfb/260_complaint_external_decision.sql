-- Decyzja dla reklamacji spoza ERP (29.11.2026) : des réclamations « nouvelles » au panel n'arrivent jamais dans l'ERP
-- (prises par une autre copie de l'ERP qui ne les a pas importées, puis plus proposées par le panel). L'ERP envoie alors
-- la décision au panel par la seule clé de la réclamation (CMP-…). Une ligne par clé : la décision envoyée, qui, quand,
-- et ce que le panel a répondu. Table propre (n_), permise en cohabitation. Rejouable.

CREATE TABLE IF NOT EXISTS n_complaint_external_decision (
    complaint_key VARCHAR(64) NOT NULL PRIMARY KEY,
    id_customer INT NOT NULL,
    complaint_type VARCHAR(16) NOT NULL DEFAULT 'PRODUCT',
    status VARCHAR(16) NOT NULL,
    response TEXT NULL,
    compensation_method VARCHAR(16) NULL,
    accepted_qty DECIMAL(10,3) NULL,
    sent TINYINT(1) NOT NULL DEFAULT 0,
    http_code INT NULL,
    message VARCHAR(500) NULL,
    id_user INT NULL,
    decided_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
