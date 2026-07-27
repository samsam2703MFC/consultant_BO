-- Emplacements proposés sur la page franchise (liste déroulante du formulaire).
-- Aucune table créée : une colonne sur cd_opportunities, deux sur fl_leads.
-- Run AFTER cd_* and fl_leads exist (le client MariaDB utilise latin1 par
-- défaut, ce qui corromprait les accents) :
--   mysql --default-character-set=utf8mb4 -u sam -p atelierby_db < landing-zones.sql

USE atelierby_db;

-- Le CRM décide quelles opportunités sont proposées aux visiteurs.
ALTER TABLE cd_opportunities
  ADD COLUMN IF NOT EXISTS on_landing TINYINT(1) NOT NULL DEFAULT 0 AFTER kind;

-- Par défaut, les emplacements déjà marqués « disponible » sont publiés.
UPDATE cd_opportunities SET on_landing = 1 WHERE kind = 'avail';

-- Le lead garde l'emplacement choisi et, le cas échéant, la commune souhaitée.
ALTER TABLE fl_leads
  ADD COLUMN IF NOT EXISTS zone VARCHAR(160) NULL AFTER message,
  ADD COLUMN IF NOT EXISTS zone_wish VARCHAR(160) NULL AFTER zone;

-- Les candidats sans emplacement défini sont marqués « En attente » côté CRM.
UPDATE crm_candidates SET zone = 'En attente' WHERE zone IS NULL OR zone = '' OR zone = 'À préciser';
UPDATE cd_candidates  SET zone = 'En attente' WHERE zone = 'À préciser';
