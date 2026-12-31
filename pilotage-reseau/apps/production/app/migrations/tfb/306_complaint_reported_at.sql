-- complaint.reported_at : data zgłoszenia reklamacji przez sklep. Aplikacja (i pierwotny ERP) ją czyta i zapisuje, ale żaden plik
-- SQL jej nie tworzył. Tylko dodanie, tylko gdy brakuje : istniejąca kolumna i jej dane bez zmian, dawne reklamacje bez daty.
-- Dozwolone w cohabitation (pierwotny ERP używa tej samej kolumny). Rejouable.

SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint');
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint' AND COLUMN_NAME = 'reported_at');
SET @sql := IF(@t = 1 AND @has = 0, 'ALTER TABLE complaint ADD COLUMN reported_at DATETIME NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
