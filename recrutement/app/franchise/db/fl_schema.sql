-- Franchise Landing — lead capture table (loads into the existing atelierby_db).
-- phpMyAdmin: select atelierby_db → Import; or, en ligne de commande (le client
-- MariaDB utilise latin1 par défaut, ce qui corromprait les accents) :
--   mysql --default-character-set=utf8mb4 -u sam -p atelierby_db < fl_schema.sql
USE atelierby_db;

CREATE TABLE IF NOT EXISTS fl_leads (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  first_name VARCHAR(120) NOT NULL,
  last_name  VARCHAR(120) NOT NULL,
  email      VARCHAR(190) NOT NULL,
  phone      VARCHAR(60)  NULL,
  message    TEXT NULL,
  zone       VARCHAR(160) NULL,               -- emplacement choisi, ou « En attente »
  zone_wish  VARCHAR(160) NULL,               -- commune souhaitée si « emplacement de mon choix »
  source     VARCHAR(60)  NOT NULL DEFAULT 'franchise-landing',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (email),
  INDEX (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
