-- =====================================================================
--  L'Atelier By — Espace Candidat Franchisé
--  MySQL schema + demo seed (persona: Thomas Lambert)
--
--  Usage:
--    mysql -u root -p < schema.sql
--  Creates database `atelier_candidat`, all tables, and the demo data
--  that reproduces the Claude Design prototype.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS atelier_candidat
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE atelier_candidat;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS crm_cd_candidate_badges;
DROP TABLE IF EXISTS crm_cd_video_progress;
DROP TABLE IF EXISTS crm_cd_candidate_steps;
DROP TABLE IF EXISTS crm_cd_appointments;
DROP TABLE IF EXISTS crm_cd_applications;
DROP TABLE IF EXISTS crm_cd_agenda_slots;
DROP TABLE IF EXISTS crm_cd_opportunities;
DROP TABLE IF EXISTS crm_cd_locations;
DROP TABLE IF EXISTS crm_cd_investors;
DROP TABLE IF EXISTS crm_cd_documents;
DROP TABLE IF EXISTS crm_cd_videos;
DROP TABLE IF EXISTS crm_cd_badges;
DROP TABLE IF EXISTS crm_cd_journey_steps;
DROP TABLE IF EXISTS crm_cd_candidates;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
--  Candidates  (level 1 = "Découverte", level 2 = "Candidat validé")
-- ---------------------------------------------------------------------
CREATE TABLE crm_cd_candidates (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  first_name    VARCHAR(80)  NOT NULL,
  last_name     VARCHAR(80)  NOT NULL,
  email         VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  age           INT UNSIGNED NULL,
  zone          VARCHAR(120) NOT NULL DEFAULT 'Brabant wallon',
  level         TINYINT UNSIGNED NOT NULL DEFAULT 1,      -- 1 | 2
  current_step  TINYINT UNSIGNED NOT NULL DEFAULT 2,      -- 1..N (active step, 1-indexed)
  completion    TINYINT UNSIGNED NOT NULL DEFAULT 65,     -- profile completion %
  applied_on    DATE NULL,
  interlocutor  VARCHAR(120) NOT NULL DEFAULT 'Pierre Boseret',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  Journey — the 8 signature steps
-- ---------------------------------------------------------------------
CREATE TABLE crm_cd_journey_steps (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position   TINYINT UNSIGNED NOT NULL,     -- 1..N
  name       VARCHAR(80)  NOT NULL,
  subtitle   VARCHAR(80)  NOT NULL,
  is_final   TINYINT(1)   NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- Per-candidate override for a step subtitle (e.g. planned date once validated)
CREATE TABLE crm_cd_candidate_steps (
  candidate_id INT UNSIGNED NOT NULL,
  step_id      INT UNSIGNED NOT NULL,
  subtitle     VARCHAR(80) NULL,            -- overrides journey_steps.subtitle when set
  PRIMARY KEY (candidate_id, step_id),
  FOREIGN KEY (candidate_id) REFERENCES crm_cd_candidates(id) ON DELETE CASCADE,
  FOREIGN KEY (step_id)      REFERENCES crm_cd_journey_steps(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  Badges (9-piece collection)
-- ---------------------------------------------------------------------
CREATE TABLE crm_cd_badges (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code        VARCHAR(40)  NOT NULL UNIQUE,   -- premier-pas, curieux, ...
  name        VARCHAR(80)  NOT NULL,
  icon        VARCHAR(40)  NOT NULL,          -- svg key rendered by the frontend
  position    TINYINT UNSIGNED NOT NULL,
  locked_hint VARCHAR(160) NOT NULL,          -- unlock condition text
  requires_n2 TINYINT(1)   NOT NULL DEFAULT 0 -- only obtainable at level 2
) ENGINE=InnoDB;

CREATE TABLE crm_cd_candidate_badges (
  candidate_id INT UNSIGNED NOT NULL,
  badge_id     INT UNSIGNED NOT NULL,
  earned_label VARCHAR(80) NOT NULL,          -- "Débloqué · 14 juin" / "Quiz réussi · 88 %"
  earned_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (candidate_id, badge_id),
  FOREIGN KEY (candidate_id) REFERENCES crm_cd_candidates(id) ON DELETE CASCADE,
  FOREIGN KEY (badge_id)     REFERENCES crm_cd_badges(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  Vidéothèque
-- ---------------------------------------------------------------------
CREATE TABLE crm_cd_videos (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position    TINYINT UNSIGNED NOT NULL,
  title       VARCHAR(140) NOT NULL,
  duration    VARCHAR(12)  NOT NULL,          -- "2:45"
  thumb       VARCHAR(80)  NOT NULL,          -- img filename
  requires_n2 TINYINT(1)   NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE crm_cd_video_progress (
  candidate_id INT UNSIGNED NOT NULL,
  video_id     INT UNSIGNED NOT NULL,
  progress     TINYINT UNSIGNED NOT NULL DEFAULT 0,  -- 0..100
  PRIMARY KEY (candidate_id, video_id),
  FOREIGN KEY (candidate_id) REFERENCES crm_cd_candidates(id) ON DELETE CASCADE,
  FOREIGN KEY (video_id)     REFERENCES crm_cd_videos(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  Documents
-- ---------------------------------------------------------------------
CREATE TABLE crm_cd_documents (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position    TINYINT UNSIGNED NOT NULL,
  title       VARCHAR(160) NOT NULL,
  meta        VARCHAR(160) NOT NULL,          -- "PDF · 3,2 Mo"
  status      ENUM('lu','a_lire','signe') NOT NULL DEFAULT 'a_lire',
  icon        VARCHAR(40)  NOT NULL DEFAULT 'file',
  requires_n2 TINYINT(1)   NOT NULL DEFAULT 0,
  legal_note  VARCHAR(255) NULL               -- DIP reflection-period note
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  Carte des emplacements — pins
--  type: shop | available | target
-- ---------------------------------------------------------------------
CREATE TABLE crm_cd_locations (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name      VARCHAR(120) NOT NULL,
  type      ENUM('shop','available','target') NOT NULL,
  pos_x     DECIMAL(5,2) NOT NULL,            -- % on the map
  pos_y     DECIMAL(5,2) NOT NULL,
  open_year VARCHAR(8)  NULL,                 -- shops
  note      VARCHAR(200) NULL,               -- shops
  surface   VARCHAR(20)  NULL,               -- available
  dispo     VARCHAR(40)  NULL,
  rent      VARCHAR(40)  NULL,
  lease     VARCHAR(60)  NULL,
  catchment VARCHAR(120) NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  Opportunités d'ouverture (carrousel)
--  kind: avail | signed | works | prospect
-- ---------------------------------------------------------------------
CREATE TABLE crm_cd_opportunities (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position  TINYINT UNSIGNED NOT NULL,
  city      VARCHAR(80)  NOT NULL,
  spot      VARCHAR(120) NOT NULL,
  surface   VARCHAR(20)  NOT NULL,
  revenue   VARCHAR(20)  NOT NULL,            -- CA prévu an 2 (level 2 only)
  investment VARCHAR(20) NOT NULL,            -- level 2 only
  completion VARCHAR(20) NOT NULL,            -- fin des travaux
  status    VARCHAR(40)  NOT NULL,
  kind      ENUM('avail','dip','signed','works','prospect','open') NOT NULL,
  photo     VARCHAR(255) NULL,                -- web path, e.g. /crm/uploads/opportunities/x.jpg
  archived  TINYINT(1)   NOT NULL DEFAULT 0,  -- hidden from the candidate carousel
  on_landing TINYINT(1)  NOT NULL DEFAULT 0,  -- proposé dans la liste de la page franchise
  lat       DECIMAL(9,6) NULL,                -- coordonnées pour la carte de la page franchise
  lng       DECIMAL(9,6) NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  Investisseurs (anonymised partners)
-- ---------------------------------------------------------------------
CREATE TABLE crm_cd_investors (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position TINYINT UNSIGNED NOT NULL,
  letter   CHAR(1) NOT NULL,
  kind     VARCHAR(60) NOT NULL,              -- "Prêt subordonné"
  amount   VARCHAR(30) NOT NULL,              -- "50 – 100 k€"
  zones    VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  Agenda — bookable slots + booked appointments
-- ---------------------------------------------------------------------
CREATE TABLE crm_cd_agenda_slots (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  day_label VARCHAR(40) NOT NULL,             -- "Mardi 8 juillet"
  time_label VARCHAR(12) NOT NULL,            -- "10h00"
  day_order TINYINT UNSIGNED NOT NULL,
  is_booked TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE crm_cd_appointments (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  candidate_id INT UNSIGNED NOT NULL,
  slot_id      INT UNSIGNED NOT NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (candidate_id) REFERENCES crm_cd_candidates(id) ON DELETE CASCADE,
  FOREIGN KEY (slot_id)      REFERENCES crm_cd_agenda_slots(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  Candidature form submissions
-- ---------------------------------------------------------------------
CREATE TABLE crm_cd_applications (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  candidate_id INT UNSIGNED NOT NULL,
  parcours     VARCHAR(255) NULL,
  exp_boul     VARCHAR(40)  NULL,             -- Aucune | Quelques mois | Confirmée
  dispo        VARCHAR(120) NULL,
  zone         VARCHAR(120) NULL,
  apport       INT UNSIGNED NULL,             -- € personal contribution
  need_bank    ENUM('Oui','Non') NULL,
  need_subord  ENUM('Oui','Non') NULL,
  motivation   TEXT NULL,
  submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (candidate_id) REFERENCES crm_cd_candidates(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
--  SEED DATA — reproduces the prototype (Thomas Lambert)
-- =====================================================================

-- password is 'atelier' (bcrypt). Replace in production.
INSERT INTO crm_cd_candidates (id, first_name, last_name, email, password_hash, age, zone, level, current_step, completion, applied_on)
VALUES (1, 'Thomas', 'Lambert', 'thomas.lambert@example.be',
        '$2y$12$XDdDXCp/kg7I8amgxvcwSuYkQKP1uEe9hDeMhTaf6APVM1/Evrk/.',
        34, 'Brabant wallon', 1, 2, 65, '2026-06-14');

INSERT INTO crm_cd_journey_steps (position, name, subtitle, is_final) VALUES
  (1, 'Dossier envoyé',   '14 juin',      0),
  (2, 'Dossier validé',   'En analyse',   0),
  (3, 'Entretien',        'À planifier',  0),
  (4, 'Immersion',        '1 mois',       0),
  (5, '3 métiers',        '3 mois',       0),
  (6, 'DIP & signature',  'délai 1 mois', 0),
  (7, 'Manager',          '6 mois',       0),
  (8, 'Ouverture',        'boutique',     1);

-- Level-2 subtitles for the first three steps (revealed once validated)
INSERT INTO crm_cd_candidate_steps (candidate_id, step_id, subtitle) VALUES
  (1, 2, '28 juin'),
  (1, 3, '9 juil · 14h');

INSERT INTO crm_cd_badges (code, name, icon, position, locked_hint, requires_n2) VALUES
  ('premier-pas',   'Premier Pas',           'baguette', 1, 'Envoyez votre dossier',                 0),
  ('curieux',       'Curieux',               'eye',      2, 'Regardez 3 vidéos',                     0),
  ('connaisseur',   'Connaisseur',           'book',     3, 'Réussissez le quiz concept',            0),
  ('wroclaw',       'Wrocław Insider',       'mixer',    4, 'Regardez la vidéo Wrocław',             0),
  ('valide',        'Candidat Validé',       'seal',     5, 'À la validation de votre dossier',      1),
  ('immerge',       'Immergé',               'apron',    6, 'Après votre mois d''immersion',         0),
  ('trois-metiers', 'Trois Métiers',         'toque',    7, 'Après la formation aux 3 métiers',      0),
  ('signataire',    'Signataire',            'quill',    8, 'À la signature du contrat',             0),
  ('franchise',     'Franchisé L''Atelier By','key',     9, 'Le jour de l''ouverture',               0);

-- Thomas already holds the first three
INSERT INTO crm_cd_candidate_badges (candidate_id, badge_id, earned_label) VALUES
  (1, (SELECT id FROM crm_cd_badges WHERE code='premier-pas'), 'Débloqué · 14 juin'),
  (1, (SELECT id FROM crm_cd_badges WHERE code='curieux'),     'Débloqué · 20 juin'),
  (1, (SELECT id FROM crm_cd_badges WHERE code='connaisseur'), 'Quiz réussi · 88 %');

INSERT INTO crm_cd_videos (position, title, duration, thumb, requires_n2) VALUES
  (1, 'Le concept L''Atelier By',                    '2:45', 'croissant.png',   0),
  (2, 'La production centralisée à Wrocław',         '3:30', 'bread-1.png',     0),
  (3, 'Une journée en boutique',                     '3:10', 'savoury-tart.png',0),
  (4, 'Le modèle financier expliqué',                '4:00', 'cake.png',        1),
  (5, 'Témoignage : Harmonie, franchisée à Sombreffe','1:30','cupcake.png',     0),
  (6, 'Votre parcours de formation en 12 mois',      '2:50', 'bread-3.png',     0),
  (7, 'Franchise Buddy : vous n''êtes jamais seul',  '2:20', 'sandwiches.png',  0);

INSERT INTO crm_cd_video_progress (candidate_id, video_id, progress) VALUES
  (1, (SELECT id FROM crm_cd_videos WHERE position=1), 100),
  (1, (SELECT id FROM crm_cd_videos WHERE position=2), 60);

INSERT INTO crm_cd_documents (position, title, meta, status, icon, requires_n2, legal_note) VALUES
  (1, 'Brochure franchise',                                  'PDF · 3,2 Mo',                       'lu',     'file',    0, NULL),
  (2, 'FAQ candidat',                                        'Les 20 questions les plus fréquentes','a_lire', 'help',    0, NULL),
  (3, 'Document d''Information Précontractuelle (DIP)',      'À lire attentivement avant la signature','a_lire','file-lines',1,
      'Accusé de lecture horodaté — un délai de réflexion légal d''un mois s''ouvre à la signature de l''accusé.'),
  (4, 'Modèle de contrat de franchise',                      'Pour relecture avant signature',      'a_lire', 'file-lines',1, NULL),
  (5, 'Sommaire du parcours de formation',                  'Les 12 mois, étape par étape',        'lu',     'file-list',0, NULL);

INSERT INTO crm_cd_locations (name, type, pos_x, pos_y, open_year, note, surface, dispo, rent, lease, catchment) VALUES
  ('Halle',    'shop', 29, 44, '2019', 'Première boutique du réseau — Brabant flamand.', NULL,NULL,NULL,NULL,NULL),
  ('Wavre',    'shop', 52, 50, '2021', 'Cœur du Brabant wallon.',                        NULL,NULL,NULL,NULL,NULL),
  ('Corbais',  'shop', 55, 58, '2022', 'Mont-Saint-Guibert.',                            NULL,NULL,NULL,NULL,NULL),
  ('Gembloux', 'shop', 59, 66, '2023', 'Namur.',                                         NULL,NULL,NULL,NULL,NULL),
  ('Sombreffe','shop', 51, 70, '2023', 'Boutique d''Harmonie.',                          NULL,NULL,NULL,NULL,NULL),
  ('Gosselies','shop', 45, 78, '2024', 'Charleroi.',                                     NULL,NULL,NULL,NULL,NULL),
  ('Nivelles — Grand-Place',   'available', 42, 63, NULL,NULL, '95 m²', 'T4 2026', '≈ 3 200 €/mois', '9 ans · disponible', '42 000 habitants · 8 min à pied'),
  ('Louvain-la-Neuve — Agora', 'available', 61, 55, NULL,NULL, '78 m²', 'T1 2027', '≈ 2 700 €/mois', 'En négociation',      'Zone universitaire · fort passage'),
  ('Namur',        'target', 66, 72, NULL,NULL,NULL,NULL,NULL,NULL,NULL),
  ('Bruxelles Sud','target', 44, 40, NULL,NULL,NULL,NULL,NULL,NULL,NULL),
  ('Louvain',      'target', 64, 44, NULL,NULL,NULL,NULL,NULL,NULL,NULL);

INSERT INTO crm_cd_opportunities (position, city, spot, surface, revenue, investment, completion, status, kind) VALUES
  (1, 'Nivelles',         'Grand-Place',                '95 m²',  '640 k€', '220 k€', 'T4 2026', 'Disponible',           'avail'),
  (2, 'Louvain-la-Neuve', 'Place de l''Agora',          '78 m²',  '580 k€', '195 k€', 'T1 2027', 'Disponible',           'avail'),
  (3, 'Waterloo',         'Chaussée de Bruxelles',      '100 m²', '690 k€', '235 k€', 'T1 2027', 'Bail signé',           'signed'),
  (4, 'Wavre',            'Rue du Commerce',            '88 m²',  '610 k€', '210 k€', 'T3 2026', 'Travaux en cours',     'works'),
  (5, 'Namur',            'Rue de Fer',                 '110 m²', '720 k€', '250 k€', 'T2 2027', 'Prospection avancée',  'prospect'),
  (6, 'Ottignies',        'Quartier de la gare',        '72 m²',  '540 k€', '185 k€', 'T2 2027', 'Disponible',           'avail'),
  (7, 'Bruxelles Sud',    'Uccle — Ch. d''Alsemberg',   '120 m²', '760 k€', '265 k€', 'T3 2027', 'Prospection',          'prospect');

-- Les emplacements disponibles sont proposés sur la page franchise par défaut.
UPDATE crm_cd_opportunities SET on_landing = 1 WHERE kind = 'avail';
UPDATE crm_cd_opportunities SET lat = 50.598130, lng = 4.328520 WHERE city = 'Nivelles';
UPDATE crm_cd_opportunities SET lat = 50.668460, lng = 4.611620 WHERE city = 'Louvain-la-Neuve';
UPDATE crm_cd_opportunities SET lat = 50.715030, lng = 4.399870 WHERE city = 'Waterloo';
UPDATE crm_cd_opportunities SET lat = 50.717710, lng = 4.611390 WHERE city = 'Wavre';
UPDATE crm_cd_opportunities SET lat = 50.467000, lng = 4.866960 WHERE city = 'Namur';
UPDATE crm_cd_opportunities SET lat = 50.665650, lng = 4.567480 WHERE city = 'Ottignies';
UPDATE crm_cd_opportunities SET lat = 50.803060, lng = 4.338550 WHERE city = 'Bruxelles Sud';

INSERT INTO crm_cd_investors (position, letter, kind, amount, zones) VALUES
  (1, 'A', 'Prêt subordonné',          '50 – 100 k€', 'Brabant wallon · Namur'),
  (2, 'B', 'Participation minoritaire', '30 – 60 k€',  'toute la Wallonie'),
  (3, 'C', 'Prêt subordonné · réseau',  '40 – 80 k€',  'Brabant wallon · Bruxelles');

INSERT INTO crm_cd_agenda_slots (day_label, time_label, day_order) VALUES
  ('Mardi 8 juillet',    '10h00', 1),
  ('Mardi 8 juillet',    '14h30', 1),
  ('Mercredi 9 juillet', '14h00', 2),
  ('Mercredi 9 juillet', '16h30', 2),
  ('Jeudi 10 juillet',   '11h00', 3),
  ('Vendredi 11 juillet','09h30', 4),
  ('Vendredi 11 juillet','16h00', 4);
