-- Intrastat : ce qui a été déclaré et pays d'origine ; CMR : masse nette et nombre de palettes.
--  - n_intrastat_review.declared_value_pln / declared_mass_kg / declared_lines : valeur, masse nette et nombre de lignes au
--    moment de la décision sur la déclaration (« Zgłoszone w PUESC », « Poniżej progu »). L'assistant les compare aux chiffres
--    actuels et signale « Korekta do złożenia ». NULL = décision prise avant cette migration, rien à comparer ;
--  - n_intrastat_code.origin_country : pays d'origine (2 lettres) d'une marchandise achetée ou vendue, saisi dans l'assistant ;
--  - document_cmr_packages.net_weight : masse nette (kg) quand gross_weight contient la vraie masse brute (nette + emballages
--    de l'évidence BDO, sans palettes). NULL = gross_weight contient la masse nette, imprimée comme telle ;
--  - document_cmr_packages.pallet_count : nombre de palettes de l'expédition, NULL = inconnu.
-- Aucune ligne existante n'est modifiée. document_cmr_packages est une table de l'ERP d'origine : colonnes NULL seulement.
-- Rejouable.

SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_intrastat_review');
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_intrastat_review' AND COLUMN_NAME = 'declared_value_pln');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE n_intrastat_review ADD COLUMN declared_value_pln DECIMAL(16,2) NULL, ADD COLUMN declared_mass_kg DECIMAL(16,3) NULL, ADD COLUMN declared_lines INT NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_intrastat_code');
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_intrastat_code' AND COLUMN_NAME = 'origin_country');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE n_intrastat_code ADD COLUMN origin_country CHAR(2) NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'document_cmr_packages');
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'document_cmr_packages' AND COLUMN_NAME = 'net_weight');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE document_cmr_packages ADD COLUMN net_weight DECIMAL(12,2) NULL, ADD COLUMN pallet_count INT NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
