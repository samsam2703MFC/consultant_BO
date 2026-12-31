-- final_product.soft_delete garanti (repris de ProductionApp : migration_proposals/2026_12_16_final_product_soft_delete.sql) :
-- les anciennes bases n'ont pas cette colonne, lue par le catalogue des réseaux franchisés (produit supprimé = envoyé
-- inactif) et déjà déclarée dans FinalProductRepository. Colonne présente : rien ne change, les valeurs restent.
SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'final_product');
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'final_product' AND COLUMN_NAME = 'soft_delete');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE final_product ADD COLUMN soft_delete TINYINT(1) NOT NULL DEFAULT 0', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
