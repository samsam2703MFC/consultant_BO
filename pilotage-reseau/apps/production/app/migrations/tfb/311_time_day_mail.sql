-- Godziny dnia e-mailem do pracowników, po zatwierdzeniu dnia (Czas pracy › Dzień) ; karta miesiąca przy zamknięciu miesiąca.
-- n_time_day_mail : kto dostał jaki dzień ; content_hash = treść (godziny), więc ponowne zatwierdzenie wysyła tylko zmienione.
-- Parametry : czy pole « wyślij e-mailem » jest zaznaczone w oknie zatwierdzenia (kierownik zawsze może je odznaczyć).
-- Powtarzalna : CREATE IF NOT EXISTS, INSERT … WHERE NOT EXISTS.

CREATE TABLE IF NOT EXISTS n_time_day_mail (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    day          DATE NOT NULL,
    id_employee  INT NOT NULL COMMENT 'n_prod_employee.id',
    content_hash CHAR(64) NOT NULL,
    id_message   BIGINT UNSIGNED NULL COMMENT 'communication_message.id',
    sent_by      INT NULL COMMENT 'user.id',
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_n_time_day_mail (day, id_employee)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Karta miesiąca (164) : treść wysłanej karty — zamknięcie miesiąca nie wysyła drugi raz tej samej.
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_time_sheet_mail' AND COLUMN_NAME = 'content_hash');
SET @sql := IF(@has = 0, 'ALTER TABLE n_time_sheet_mail ADD COLUMN content_hash CHAR(64) NULL COMMENT ''SHA-256 treści karty''', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'time.mail_day', '1', '1', 'bool', NULL,
    'Zatwierdzenie dnia (Czas pracy) : pole « wyślij każdemu jego godziny e-mailem » zaznaczone z góry',
    'Validation du jour (Czas pracy) : case « envoyer à chacun ses heures par e-mail » cochée d''avance'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'time.mail_day');

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'time.mail_month', '1', '1', 'bool', NULL,
    'Zamknięcie miesiąca (Czas pracy) : pole « wyślij każdemu jego kartę (PDF) e-mailem » zaznaczone z góry',
    'Clôture du mois (Czas pracy) : case « envoyer à chacun sa fiche (PDF) par e-mail » cochée d''avance'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'time.mail_month');
