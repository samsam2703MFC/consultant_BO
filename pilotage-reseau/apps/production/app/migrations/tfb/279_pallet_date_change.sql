-- Stany i palety › Daty palet : zmiana dnia wysyłki palety gotowej (nigdy w budowie — skaner magazynu jeszcze ją wypełnia —
-- ani wysłanej). Każda zmiana zostaje w dzienniku : paleta, klient, stary i nowy dzień, kto, powód.
CREATE TABLE IF NOT EXISTS n_pallet_date_change (
    id            INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_palet      INT NOT NULL COMMENT 'palets_delivery.id_palet',
    id_customer   INT NULL,
    old_date      DATE NULL,
    new_date      DATE NOT NULL,
    reason        VARCHAR(255) NULL,
    created_by    INT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pallet_date_change_pallet (id_palet),
    KEY idx_pallet_date_change_date (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
