-- Rozliczenie dokumentu różnic : wpłaty, których tabela nie liczy (część nieopłaconej proformy, nadpłata), i drugi odjazd
-- tego samego dnia rozliczony w dokumencie pierwszego. Brak wiersza = jak dotąd (stare dokumenty się nie zmieniają).
-- Tylko tabela n_ : dozwolone w cohabitation. Rejouable.

CREATE TABLE IF NOT EXISTS n_shipping_difference_settlement (
  id_difference INT NOT NULL,
  received DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'wpłacone poza kwotami z tabeli (waluta WDT)',
  id_settled_in INT NULL COMMENT 'dokument różnic pierwszego odjazdu, w którym liczą się te produkty',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id_difference),
  KEY idx_n_shipping_difference_settled (id_settled_in),
  CONSTRAINT fk_n_shipping_difference_settlement FOREIGN KEY (id_difference) REFERENCES document_order_shipping_difference (id) ON DELETE CASCADE,
  CONSTRAINT fk_n_shipping_difference_settled_in FOREIGN KEY (id_settled_in) REFERENCES document_order_shipping_difference (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
