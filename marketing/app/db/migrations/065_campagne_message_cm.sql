-- Charset explicite : le client mysql par défaut est souvent en latin1.
SET NAMES utf8mb4;

-- =============================================================================
-- 065 — Le message de la campagne pour le community manager des magasins (16/12/2026)
--
-- Sam : « l'agent doit pouvoir de façon cadrée transmettre le message dans le post, ou encore ceci doit être repris dans
-- les data de la campagne commerciale », puis « Coder la voie 4 » (maquette consultant_BO
-- panel/docs/maquettes/cm-message-cadre, écran 5). Deux textes du réseau sur la campagne : ce qu'il faut dire, ce qu'il
-- ne faut pas dire. Le community manager de l'Assistant IA d'un magasin de la campagne les prend comme cadre du message
-- (Social › agentannonce, Trooper › op annonce) ; ils ne s'impriment sur aucun support (le message des supports reste
-- mar_campaign_message). En français : Trooper écrit le post dans la langue de la Page.
--
-- Rejouable : une colonne déjà là n'est pas ajoutée une seconde fois.
-- =============================================================================

SET @manque = (SELECT COUNT(*) = 0 FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'mar_campaign' AND column_name = 'cm_say');
SET @ordre = IF(@manque,
  'ALTER TABLE mar_campaign ADD COLUMN cm_say VARCHAR(400) NULL COMMENT ''Community manager des magasins : ce qu’il faut dire'' AFTER agency_note',
  'DO 0');
PREPARE ajout FROM @ordre;
EXECUTE ajout;
DEALLOCATE PREPARE ajout;

SET @manque = (SELECT COUNT(*) = 0 FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'mar_campaign' AND column_name = 'cm_avoid');
SET @ordre = IF(@manque,
  'ALTER TABLE mar_campaign ADD COLUMN cm_avoid VARCHAR(400) NULL COMMENT ''Community manager des magasins : ce qu’il ne faut pas dire'' AFTER cm_say',
  'DO 0');
PREPARE ajout FROM @ordre;
EXECUTE ajout;
DEALLOCATE PREPARE ajout;
