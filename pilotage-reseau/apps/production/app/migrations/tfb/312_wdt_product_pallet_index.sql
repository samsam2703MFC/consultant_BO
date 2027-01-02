-- Palety i faktury (/shipments/pallets) : szukanie faktur po numerze palety bez czytania całej tabeli. Tylko indeks. Rejouable.
SET @sql := IF(((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'document_wdt_product' AND COLUMN_NAME = 'id_palette') = 1 AND (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'document_wdt_product' AND COLUMN_NAME = 'id_palette' AND SEQ_IN_INDEX = 1) = 0),
    'ALTER TABLE `document_wdt_product` ADD INDEX `idx_document_wdt_product_palette` (`id_palette`)',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
