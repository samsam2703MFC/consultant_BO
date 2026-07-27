-- Emplacements proposés sur la page franchise (liste déroulante du formulaire).
-- Run AFTER crm_* and fl_leads exist (le client MariaDB utilise latin1 par
-- défaut, ce qui corromprait les accents) :
--   mysql --default-character-set=utf8mb4 -u sam -p atelierby_db < landing-zones.sql

USE atelierby_db;

-- Le CRM décide quels emplacements disponibles sont proposés aux visiteurs.
ALTER TABLE crm_zones
  ADD COLUMN IF NOT EXISTS on_landing TINYINT(1) NOT NULL DEFAULT 0 AFTER meta;

-- Par défaut, les emplacements disponibles déjà en base sont publiés.
UPDATE crm_zones SET on_landing = 1 WHERE kind = 'available';

-- Le lead garde l'emplacement choisi et, le cas échéant, la commune souhaitée.
ALTER TABLE fl_leads
  ADD COLUMN IF NOT EXISTS zone VARCHAR(160) NULL AFTER message,
  ADD COLUMN IF NOT EXISTS zone_wish VARCHAR(160) NULL AFTER zone;

-- Les candidats sans emplacement défini sont marqués « En attente » côté CRM.
UPDATE crm_candidates SET zone = 'En attente' WHERE zone IS NULL OR zone = '' OR zone = 'À préciser';
UPDATE cd_candidates  SET zone = 'En attente' WHERE zone = 'À préciser';
