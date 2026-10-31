-- Carrousel « En images » de la page franchise : les diapositives vivent en
-- base (crm_fl_photos), gérées depuis les paramètres du CRM — rien en dur.
--
-- Compatible MySQL et MariaDB, rejouable sans erreur.
-- phpMyAdmin : sélectionner atelierby_db → onglet Importer → ce fichier.

USE atelierby_db;

CREATE TABLE IF NOT EXISTS crm_fl_photos (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position INT UNSIGNED NOT NULL DEFAULT 0,
  src      VARCHAR(255) NOT NULL,            -- 'img/…' (visuel livré) ou '/crm/uploads/site/…' (photo téléversée)
  tint     VARCHAR(20)  NULL,                -- fond de la carte pour les visuels détourés
  img_w    VARCHAR(10)  NULL,                -- largeur du visuel détouré (ex. '54%') ; vide = photo plein cadre
  title_fr VARCHAR(160) NOT NULL,
  sub_fr   VARCHAR(200) NULL,
  title_nl VARCHAR(160) NULL,
  sub_nl   VARCHAR(200) NULL,
  active   TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Diapositives de départ — uniquement si la table est vide.
INSERT INTO crm_fl_photos (position, src, tint, img_w, title_fr, sub_fr, title_nl, sub_nl, active)
SELECT * FROM (
  SELECT 0, 'img/sandwiches.png',   '#F1E3D0', '72%', 'La boutique de Wavre', 'Cœur du Brabant wallon · depuis 2022', 'De winkel in Waver', 'hart van Waals-Brabant · sinds 2022', 1 UNION ALL
  SELECT 1, 'img/croissant.png',    '#F6E7D6', '54%', 'Viennoiseries ProdAtelier', 'livrées chaque matin', 'Viennoiserie van ProdAtelier', 'elke ochtend geleverd', 1 UNION ALL
  SELECT 2, 'img/cake.png',         '#EFE7DA', '50%', 'Pâtisserie fine', '100 % maison', 'Fijne patisserie', '100 % huisgemaakt', 1 UNION ALL
  SELECT 3, 'img/savoury-tart.png', '#F5E9DC', '56%', 'Le salé du midi', 'préparé sur place', 'Hartig voor de middag', 'ter plaatse bereid', 1 UNION ALL
  SELECT 4, 'img/cupcake.png',      '#F6E7D6', '46%', 'Créations de saison', 'éditions limitées', 'Seizoenscreaties', 'limited editions', 1 UNION ALL
  SELECT 5, 'img/bread-1.png',      '#F1E3D0', '58%', 'Boulangerie au levain', 'cuite du jour', 'Zuurdesembrood', 'vers gebakken', 1
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM crm_fl_photos);
