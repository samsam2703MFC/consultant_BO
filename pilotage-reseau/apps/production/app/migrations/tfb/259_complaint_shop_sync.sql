-- Decyzja reklamacji → sklep : czy system franczyzy ją przyjął (29.11.2026). L'envoi de la décision au panel des
-- franchisés pouvait échouer sans que l'ERP le dise : « Reklamacja uznana » s'affichait, la réclamation restait
-- « en vérification » au panel (CMP-3-02C3439662F45F26, Soupe Potiron, 23.11). Une ligne par réclamation : le dernier
-- envoi de sa décision, accepté ou non, le code HTTP et le message du panel, la quantité envoyée.
-- Table propre (n_) : rien ne change dans les tables d'origine, permise en cohabitation. Rejouable.

CREATE TABLE IF NOT EXISTS n_complaint_shop_sync (
    id_complaint INT NOT NULL PRIMARY KEY,
    sent TINYINT(1) NOT NULL DEFAULT 0,
    http_code INT NULL,
    message VARCHAR(500) NULL,
    sent_status VARCHAR(16) NULL,
    sent_qty DECIMAL(10,3) NULL,
    attempted_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
