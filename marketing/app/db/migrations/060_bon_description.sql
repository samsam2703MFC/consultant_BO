-- Charset explicite : le client mysql par défaut est souvent en latin1.
SET NAMES utf8mb4;

-- =============================================================================
-- 060 — Le bon de la boutique : avec ou sans la description (04/12/2026)
--
-- Sam, après la v1.30 (la description des fiches du webshop, information_1 / information_2, sous le nom de chaque
-- produit) : « dans la génération du bon de commande (ils ont l'option toggle) avec ou sans informations » ; maquette
-- consultant_BO `panel/docs/maquettes/bon-description-option`, validée le même jour. Le choix se garde avec le bon de la
-- boutique ; par défaut : avec (le bon tel qu'il est depuis la v1.30).
--
-- Rejouable : la colonne est ajoutée si elle manque.
-- =============================================================================

SET @manque = (SELECT COUNT(*) = 0 FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'mar_shop_order_form' AND column_name = 'descriptions');
SET @ordre = IF(@manque,
  'ALTER TABLE mar_shop_order_form ADD COLUMN descriptions TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''1 : la description du webshop sous le nom de chaque produit ; 0 : sans'' AFTER products',
  'DO 0');
PREPARE ajout FROM @ordre;
EXECUTE ajout;
DEALLOCATE PREPARE ajout;
