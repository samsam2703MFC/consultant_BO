-- Charset explicite : le client mysql par défaut est souvent en latin1.
SET NAMES utf8mb4;

-- =============================================================================
-- 062 — Les choix de la carte de visite d'une boutique (10/12/2026)
--
-- Sam : « rajouter comme dans les catalogues, choix des couleurs et type de typo, rajouter une illustration de la
-- médiathèque », puis « un toggle sur les lignes non obligatoires » ; maquette 2 de la carte de visite du dashboard
-- magasin (consultant_BO, panel/docs/maquettes/cartes-de-visite), « Coder la maquette 2 ». Les choix sont gardés pour
-- la boutique, à côté de son logo (mar_catalogue_shop_contact) : la couleur de la charte publiée, la police du nom,
-- l'illustration (une image de la médiathèque, du réseau ou de la boutique) et sa place, les lignes imprimées.
-- Un JSON, écrit et validé par CatalogueService::saveBusinessCard ; NULL : les choix par défaut.
--
-- Rejouable : une colonne déjà là n'est pas ajoutée une seconde fois.
-- =============================================================================

SET @manque = (SELECT COUNT(*) = 0 FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'mar_catalogue_shop_contact' AND column_name = 'card_options');
SET @ordre = IF(@manque,
  'ALTER TABLE mar_catalogue_shop_contact ADD COLUMN card_options JSON NULL COMMENT ''Carte de visite : couleur, police, illustration et sa place, lignes imprimées ; NULL : par défaut'' AFTER delivery_hours_nl',
  'DO 0');
PREPARE ajout FROM @ordre;
EXECUTE ajout;
DEALLOCATE PREPARE ajout;
