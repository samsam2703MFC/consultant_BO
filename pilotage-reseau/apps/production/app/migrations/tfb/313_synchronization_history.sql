-- Historique des synchronisations (repris de ProductionApp : migration_proposals/2026_11_05_synchronization_history.sql, même forme) :
--  - cron_runs.status : deux issues de plus, « partial_success » (une partie des magasins ou produits a échoué) et
--    « interrupted » (processus arrêté en route) ;
--  - scope_key : portée du passage (« global » ou « connection:<id> ») ; result_json : compteurs et codes d'erreur, jamais
--    de contenu, d'adresse ni de secret (CronRunService::track).
-- cron_runs est une table de l'ERP d'origine (sa migration 029) : créée ici, même forme, si la base ne l'a pas ; sinon ajouts
-- seulement, sans effet quand il les a déjà faits. Rejouable.

CREATE TABLE IF NOT EXISTS `cron_runs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `job_name` VARCHAR(191) NOT NULL,
    `status` ENUM('running', 'success', 'failed', 'skipped') NOT NULL DEFAULT 'running',
    `started_at` DATETIME NOT NULL,
    `finished_at` DATETIME NULL,
    `duration_ms` INT UNSIGNED NULL,
    `exit_code` SMALLINT NULL,
    `error_message` TEXT NULL,
    `context_json` JSON NULL,
    PRIMARY KEY (`id`),
    KEY `idx_cron_runs_job_started` (`job_name`, `started_at`),
    KEY `idx_cron_runs_status_started` (`status`, `started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET @sync_history_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cron_runs' AND COLUMN_NAME='status' AND COLUMN_TYPE LIKE '%partial_success%' AND COLUMN_TYPE LIKE '%interrupted%')=0,
 'ALTER TABLE cron_runs MODIFY COLUMN status ENUM(''running'',''success'',''failed'',''skipped'',''partial_success'',''interrupted'') NOT NULL DEFAULT ''running''', 'DO 0');
PREPARE sync_history_upgrade FROM @sync_history_sql;
EXECUTE sync_history_upgrade;
DEALLOCATE PREPARE sync_history_upgrade;

SET @sync_history_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cron_runs' AND COLUMN_NAME='scope_key')=0,
 'ALTER TABLE cron_runs ADD COLUMN scope_key VARCHAR(100) NOT NULL DEFAULT ''global''', 'DO 0');
PREPARE sync_history_upgrade FROM @sync_history_sql;
EXECUTE sync_history_upgrade;
DEALLOCATE PREPARE sync_history_upgrade;

SET @sync_history_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cron_runs' AND COLUMN_NAME='result_json')=0,
 'ALTER TABLE cron_runs ADD COLUMN result_json JSON NULL', 'DO 0');
PREPARE sync_history_upgrade FROM @sync_history_sql;
EXECUTE sync_history_upgrade;
DEALLOCATE PREPARE sync_history_upgrade;

SET @sync_history_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cron_runs' AND INDEX_NAME='idx_cron_runs_scope_started')=0,
 'ALTER TABLE cron_runs ADD INDEX idx_cron_runs_scope_started (job_name,scope_key,started_at,id)', 'DO 0');
PREPARE sync_history_upgrade FROM @sync_history_sql;
EXECUTE sync_history_upgrade;
DEALLOCATE PREPARE sync_history_upgrade;
