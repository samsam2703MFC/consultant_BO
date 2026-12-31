-- Envoi des WDT à KSeF : issue inconnue, une tentative par ligne d'archive, environnements séparés, expiration du token.
--  - ksef_submission.status : valeur « uncertain » (« do sprawdzenia ») : la connexion a été coupée après l'envoi, on ne sait
--    pas si KSeF a la facture. Prix bloqués, jamais renvoyée à l'aveugle, résolue par lecture de la session KSeF ;
--  - attempt : numéro de la tentative en cours ; check_count / last_check_at : relectures (arrêt après N, note à l'écran) ;
--    original_session_reference : session de la facture d'origine quand KSeF répond 440 (UPO à lire là) ;
--    remote_invoice_hash : empreinte (SHA-256, base64) de la facture que KSeF détient, quand ce n'est pas notre XML ;
--  - n_ksef_attempt : la tentative précédente telle qu'elle était (rejet corrigé, ou envoi dans l'autre environnement)
--    avant que la ligne de ksef_submission soit réutilisée. Lecture seule, rien n'y est modifié ;
--  - ksef_integration_settings.token_expires_at : date de fin du token recopiée du portail KSeF (avertissement 30 jours avant).
-- ksef_submission et ksef_integration_settings sont des tables de l'ERP d'origine : ajouts seulement. Rejouable.

SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ksef_submission');

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ksef_submission' AND COLUMN_NAME = 'status' AND COLUMN_TYPE LIKE '%''uncertain''%');
SET @sql := IF(@t = 1 AND @has = 0, 'ALTER TABLE ksef_submission MODIFY COLUMN status ENUM(''ready'',''submitted'',''processing'',''accepted'',''rejected'',''failed'',''uncertain'') NOT NULL DEFAULT ''ready''', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ksef_submission' AND COLUMN_NAME = 'attempt');
SET @sql := IF(@t = 1 AND @has = 0, 'ALTER TABLE ksef_submission ADD COLUMN attempt SMALLINT UNSIGNED NOT NULL DEFAULT 1', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ksef_submission' AND COLUMN_NAME = 'check_count');
SET @sql := IF(@t = 1 AND @has = 0, 'ALTER TABLE ksef_submission ADD COLUMN check_count SMALLINT UNSIGNED NOT NULL DEFAULT 0', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ksef_submission' AND COLUMN_NAME = 'last_check_at');
SET @sql := IF(@t = 1 AND @has = 0, 'ALTER TABLE ksef_submission ADD COLUMN last_check_at DATETIME NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ksef_submission' AND COLUMN_NAME = 'original_session_reference');
SET @sql := IF(@t = 1 AND @has = 0, 'ALTER TABLE ksef_submission ADD COLUMN original_session_reference VARCHAR(64) NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ksef_submission' AND COLUMN_NAME = 'remote_invoice_hash');
SET @sql := IF(@t = 1 AND @has = 0, 'ALTER TABLE ksef_submission ADD COLUMN remote_invoice_hash VARCHAR(64) NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ksef_integration_settings');
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ksef_integration_settings' AND COLUMN_NAME = 'token_expires_at');
SET @sql := IF(@t = 1 AND @has = 0, 'ALTER TABLE ksef_integration_settings ADD COLUMN token_expires_at DATE NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS n_ksef_attempt (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_ksef_submission BIGINT UNSIGNED NOT NULL,
    id_shipment_log INT NOT NULL,
    id_document_wdt INT NOT NULL,
    attempt SMALLINT UNSIGNED NOT NULL,
    environment ENUM('test','production') NOT NULL,
    status VARCHAR(20) NOT NULL,
    invoice_xml MEDIUMTEXT NULL,
    invoice_hash CHAR(64) NULL,
    session_reference_number VARCHAR(64) NULL,
    invoice_reference_number VARCHAR(64) NULL,
    ksef_number VARCHAR(64) NULL,
    upo_xml MEDIUMTEXT NULL,
    error_code VARCHAR(64) NULL,
    error_message TEXT NULL,
    submitted_at DATETIME NULL,
    resolved_at DATETIME NULL,
    archived_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_n_ksef_attempt (id_ksef_submission, attempt),
    KEY ix_n_ksef_attempt_shipment (id_shipment_log)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
