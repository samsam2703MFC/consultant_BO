-- Płatności dnia : une ligne par versement (avant : une seule ligne par proforma, le deuxième versement écrasait le premier).
--  - l'index unique sur la proforma devient un index simple ;
--  - cancelled_at / cancelled_by : « Cofnij wpłatę », la ligne reste et ne compte plus ;
--  - request_key : clé d'un envoi de l'écran, le même envoi reçu deux fois n'écrit qu'un versement.
-- Les lignes existantes ne changent pas. Une proforma déjà « paid » le reste. Ajouts seulement, rejouable.
-- (MySQL 8 ne connaît pas ADD COLUMN / INDEX IF NOT EXISTS : on regarde information_schema, comme en 298.)

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_proforma_payment' AND COLUMN_NAME = 'cancelled_at');
SET @sql := IF(@has = 0, 'ALTER TABLE n_proforma_payment ADD COLUMN cancelled_at DATETIME NULL COMMENT ''wpłata cofnięta : nie liczy się''', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_proforma_payment' AND COLUMN_NAME = 'cancelled_by');
SET @sql := IF(@has = 0, 'ALTER TABLE n_proforma_payment ADD COLUMN cancelled_by INT NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_proforma_payment' AND COLUMN_NAME = 'request_key');
SET @sql := IF(@has = 0, 'ALTER TABLE n_proforma_payment ADD COLUMN request_key VARCHAR(40) NULL COMMENT ''klucz wysłania ekranu (podwójne kliknięcie)''', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_proforma_payment' AND INDEX_NAME = 'idx_proforma_payment_proforma');
SET @sql := IF(@has = 0, 'ALTER TABLE n_proforma_payment ADD INDEX idx_proforma_payment_proforma (id_proforma)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_proforma_payment' AND INDEX_NAME = 'uq_proforma_payment');
SET @sql := IF(@has > 0, 'ALTER TABLE n_proforma_payment DROP INDEX uq_proforma_payment', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_proforma_payment' AND INDEX_NAME = 'uq_proforma_payment_request');
SET @sql := IF(@has = 0, 'ALTER TABLE n_proforma_payment ADD UNIQUE INDEX uq_proforma_payment_request (request_key, id_proforma)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
