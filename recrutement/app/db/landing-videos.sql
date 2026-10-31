-- Carrousel « En vidéo » de la page franchise : les vidéos vivent en base
-- (crm_fl_videos), gérées depuis les paramètres du CRM — entre 1 et 5 vidéos.
--
-- Compatible MySQL et MariaDB, rejouable sans erreur.
-- phpMyAdmin : sélectionner atelierby_db → onglet Importer → ce fichier.

USE atelierby_db;

CREATE TABLE IF NOT EXISTS crm_fl_videos (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position INT UNSIGNED NOT NULL DEFAULT 0,
  url      VARCHAR(500) NULL,                -- YouTube, Vimeo ou fichier .mp4 ; vide = « à venir »
  title_fr VARCHAR(160) NOT NULL,
  sub_fr   VARCHAR(200) NULL,
  title_nl VARCHAR(160) NULL,
  sub_nl   VARCHAR(200) NULL,
  active   TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vidéos de départ (les cartes actuelles) — uniquement si la table est vide.
INSERT INTO crm_fl_videos (position, url, title_fr, sub_fr, title_nl, sub_nl, active)
SELECT * FROM (
  SELECT 0, NULL, 'Bienvenue chez L''Atelier By', 'Présentation de l''enseigne', 'Welkom bij L''Atelier By', 'Voorstelling van het merk', 1 UNION ALL
  SELECT 1, NULL, 'Paroles de franchisés', 'Ils ont ouvert leur boutique', 'Woord van franchisenemers', 'Zij openden hun winkel', 1 UNION ALL
  SELECT 2, NULL, 'Dans les coulisses de nos ateliers de production', 'Notre production maîtrisée en interne', 'Achter de schermen van onze productieateliers', 'Onze productie in eigen beheer', 1
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM crm_fl_videos);
