-- Zadania w tle : ostatni przebieg każdego zadania cron (Bin/cron.php) i ostatni błąd każdej skrzynki pobierającej odpowiedzi —
-- « Dzisiaj » ostrzega administratorów, gdy zadanie od dawna nie przeszło. Ustawienie « ten ERP obsługuje sklepy ».
-- Decyzje reklamacji nieprzyjęte przez sklep : ponawiane automatycznie (Bin/mail_dispatch.php).
-- Tylko tabele n_ : dozwolone w cohabitation. Rejouable.

CREATE TABLE IF NOT EXISTS n_job_state (
  code VARCHAR(80) NOT NULL COMMENT 'nazwa skryptu z App\\Services\\Cron\\CronSchedule, albo mailbox:<id konta>',
  last_start DATETIME NULL,
  last_end DATETIME NULL,
  last_success DATETIME NULL,
  last_exit SMALLINT NULL,
  failures INT NOT NULL DEFAULT 0 COMMENT 'błędy z rzędu, 0 po udanym przebiegu',
  last_error VARCHAR(500) NULL,
  PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Punkt odniesienia dla zadań, które jeszcze nigdy nie przeszły.
INSERT INTO n_job_state (code, last_start)
SELECT '_since', NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_job_state WHERE code = '_since');

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'shops.collector', 'auto', 'auto', 'string', NULL,
    'Ten ERP obsługuje sklepy (pobiera zamówienia i reklamacje, wysyła proformy, czyta statusy dostaw) : tak / nie / auto (auto = tak, chyba że działa obok pierwotnego ERP). Tylko JEDEN ERP : sklep oddaje zamówienie raz',
    'Cet ERP s''occupe des boutiques (commandes, réclamations, proformas, statuts des livraisons) : tak (oui) / nie (non) / auto (oui, sauf à côté de l''ERP d''origine). UN SEUL ERP : la boutique donne une commande une fois'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'shops.collector');

-- Decyzja → sklep : liczba prób z rzędu, termin następnej (NULL = bez automatycznej próby), ilość uznana w ERP w chwili próby.
SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_complaint_shop_sync');
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_complaint_shop_sync' AND COLUMN_NAME = 'next_try_at');
SET @sql := IF(@t = 1 AND @c = 0, 'ALTER TABLE n_complaint_shop_sync ADD COLUMN attempts INT NOT NULL DEFAULT 0, ADD COLUMN next_try_at DATETIME NULL, ADD COLUMN decided_qty INT NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Stan wysyłek : dziennik działań dla decyzji reklamacji (wartość dodana na końcu, istniejące bez zmian).
ALTER TABLE n_send_issue_action
    MODIFY source ENUM('email','franchise','shipment','monitoring','automation','shops','supplement','complaint') NOT NULL;

-- MySQL 8 : 259 i 260 utworzyły tabele bez COLLATE (utf8mb4_0900_ai_ci) ; porównanie z tabelą complaint (« Ponów » w « Stan
-- wysyłek ») kończyło się błędem 1267. Kolacja jak w pozostałych tabelach ; na MariaDB już jest taka, nic się nie zmienia.
SET @c := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_complaint_shop_sync' AND TABLE_COLLATION <> 'utf8mb4_general_ci');
SET @sql := IF(@c = 1, 'ALTER TABLE n_complaint_shop_sync CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_complaint_external_decision' AND TABLE_COLLATION <> 'utf8mb4_general_ci');
SET @sql := IF(@c = 1, 'ALTER TABLE n_complaint_external_decision CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
