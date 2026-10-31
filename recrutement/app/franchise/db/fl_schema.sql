-- Franchise Landing — lead capture table (loads into the existing atelierby_db).
-- phpMyAdmin : sélectionner atelierby_db → Importer. En ligne de commande,
-- préciser l'encodage (le client MariaDB utilise latin1 par défaut, ce qui
-- corromprait les accents ; MySQL est déjà en utf8mb4) :
--   mysql --default-character-set=utf8mb4 -u sam -p atelierby_db < fl_schema.sql
USE atelierby_db;

CREATE TABLE IF NOT EXISTS crm_fl_leads (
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

-- Carrousel « En images » de la page franchise (géré depuis le CRM).
CREATE TABLE IF NOT EXISTS crm_fl_photos (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position INT UNSIGNED NOT NULL DEFAULT 0,
  src      VARCHAR(255) NOT NULL,
  tint     VARCHAR(20)  NULL,
  img_w    VARCHAR(10)  NULL,
  title_fr VARCHAR(160) NOT NULL,
  sub_fr   VARCHAR(200) NULL,
  title_nl VARCHAR(160) NULL,
  sub_nl   VARCHAR(200) NULL,
  active   TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Carrousel « En vidéo » de la page franchise (géré depuis le CRM, 1 à 5 vidéos).
CREATE TABLE IF NOT EXISTS crm_fl_videos (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position INT UNSIGNED NOT NULL DEFAULT 0,
  url      VARCHAR(500) NULL,
  title_fr VARCHAR(160) NOT NULL,
  sub_fr   VARCHAR(200) NULL,
  title_nl VARCHAR(160) NULL,
  sub_nl   VARCHAR(200) NULL,
  portrait TINYINT(1)   NOT NULL DEFAULT 0,  -- vidéo verticale (9:16)
  active   TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
