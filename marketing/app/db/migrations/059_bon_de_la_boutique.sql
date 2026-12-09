-- Charset explicite : le client mysql par défaut est souvent en latin1.
SET NAMES utf8mb4;

-- =============================================================================
-- 059 — Le bon de commande de la boutique (29/11/2026)
--
-- Sam : « pour le bon de commande, faire une entrée dans le rail, spécifique pour le franchisé : il choisit lui-même une
-- ou deux langues, quels produits (du webshop), et toutes les données variables nécessaires (heure de retrait…) », puis
-- « avec le logo de la boutique, code QR vers son webshop obligatoire ».
--
-- 1. Les conditions du bon (057) gagnent, pour tous les bons de la boutique : ses jours de retrait et leurs heures, le
--    téléphone et l'e-mail pour commander, l'adresse de son webshop (le QR du bon ; vide : celle de la charte).
-- 2. Le bon de la boutique, hors de tout catalogue : son titre, ses langues, les produits de son webshop qu'il montre.
--
-- Rejouable : colonnes ajoutées si elles manquent, CREATE TABLE IF NOT EXISTS.
-- =============================================================================

SET @manque = (SELECT COUNT(*) = 0 FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'mar_catalogue_order_conditions' AND column_name = 'pickup_slots');
SET @ordre = IF(@manque,
  'ALTER TABLE mar_catalogue_order_conditions ADD COLUMN pickup_slots TEXT NULL COMMENT ''Jours de retrait : [["AAAA-MM-JJ", "HH:MM", "HH:MM"], …]'' AFTER note_nl',
  'DO 0');
PREPARE ajout FROM @ordre;
EXECUTE ajout;
DEALLOCATE PREPARE ajout;

SET @manque = (SELECT COUNT(*) = 0 FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'mar_catalogue_order_conditions' AND column_name = 'order_phone');
SET @ordre = IF(@manque,
  'ALTER TABLE mar_catalogue_order_conditions ADD COLUMN order_phone VARCHAR(40) NULL COMMENT ''Téléphone pour commander ; vide : celui de la boutique'' AFTER pickup_slots',
  'DO 0');
PREPARE ajout FROM @ordre;
EXECUTE ajout;
DEALLOCATE PREPARE ajout;

SET @manque = (SELECT COUNT(*) = 0 FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'mar_catalogue_order_conditions' AND column_name = 'order_email');
SET @ordre = IF(@manque,
  'ALTER TABLE mar_catalogue_order_conditions ADD COLUMN order_email VARCHAR(160) NULL COMMENT ''E-mail pour commander'' AFTER order_phone',
  'DO 0');
PREPARE ajout FROM @ordre;
EXECUTE ajout;
DEALLOCATE PREPARE ajout;

SET @manque = (SELECT COUNT(*) = 0 FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'mar_catalogue_order_conditions' AND column_name = 'webshop_url');
SET @ordre = IF(@manque,
  'ALTER TABLE mar_catalogue_order_conditions ADD COLUMN webshop_url VARCHAR(300) NULL COMMENT ''Le webshop de la boutique (le QR du bon) ; vide : celui de la charte'' AFTER order_email',
  'DO 0');
PREPARE ajout FROM @ordre;
EXECUTE ajout;
DEALLOCATE PREPARE ajout;

CREATE TABLE IF NOT EXISTS mar_shop_order_form (
  shop_id     BIGINT UNSIGNED NOT NULL COMMENT 'mar_shop.id',
  title       VARCHAR(120)        NULL COMMENT 'Le titre du bon ; vide : « Bon de commande »',
  langs       VARCHAR(5)      NOT NULL DEFAULT 'fr' COMMENT 'fr, nl ou fr,nl',
  products    TEXT                NULL COMMENT 'Les produits du webshop sur le bon, dans l''ordre : [id, …]',
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (shop_id),
  CONSTRAINT fk_mar_shop_order_form_shop FOREIGN KEY (shop_id) REFERENCES mar_shop (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
