-- Échecs de la récupération des boutiques (n_order_collect_issue, migration 090) : les réclamations et les confirmations aussi.
-- Le passage automatique ne laissait une réclamation refusée que dans le journal du serveur. Natures ajoutées :
--  - ack : la boutique n'a pas confirmé les commandes prises ou refusées ;
--  - complaint_pull, complaint_import, complaint_ack : la même chose pour les réclamations (order_key = clé CMP-… ou uuid).
-- Table de cet ERP, ajout seulement, sans effet quand il est déjà fait. Rejouable (MySQL 8 / MariaDB).

SET @collect_issue_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_order_collect_issue' AND COLUMN_NAME = 'kind' AND COLUMN_TYPE NOT LIKE '%complaint_ack%') = 1,
 'ALTER TABLE n_order_collect_issue MODIFY COLUMN kind ENUM(''config'',''pull'',''import'',''unknown_product'',''ack'',''complaint_pull'',''complaint_import'',''complaint_ack'') NOT NULL', 'DO 0');
PREPARE collect_issue_upgrade FROM @collect_issue_sql;
EXECUTE collect_issue_upgrade;
DEALLOCATE PREPARE collect_issue_upgrade;
