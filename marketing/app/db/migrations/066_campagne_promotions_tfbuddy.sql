-- Charset explicite : le client mysql par défaut est souvent en latin1.
SET NAMES utf8mb4;

-- =============================================================================
-- 066 — Les promotions de TF Buddy reliées à une campagne (16/12/2026)
--
-- Sam : « relier les promotions dans les commandes marketing (rajouter dans le module (api tfbuddy promotions)) »,
-- puis « Relier les existantes » et « Coder la maquette » (docs/maquettes/campagne-promotions-tfbuddy). Une campagne
-- relie des promotions qui existent déjà dans TF Buddy (bundles, « X achetés = Y », quantité, remises programmées,
-- bons) : la route `…/erp-promotions` les lit, l'étape Offre de l'assistant les relie.
--
-- Un lien, rien de plus : relier n'écrit rien dans TF Buddy, délier ne supprime rien chez lui. Le nom et le résumé
-- (mécanique, bon, créneau, dates, boutiques) sont COPIÉS au moment de relier, et recopiés à chaque enregistrement :
-- la fiche de la campagne, le Social et Trooper les lisent sans rappeler TF Buddy.
--
-- Rejouable : la table n'est créée qu'une fois.
-- =============================================================================

CREATE TABLE IF NOT EXISTS mar_campaign_erp_promotion (
  campaign_id      BIGINT UNSIGNED  NOT NULL COMMENT 'mar_campaign.id',
  family           VARCHAR(20)      NOT NULL COMMENT 'bundle | buyXGetY | quantity | scheduledDiscount | voucher',
  erp_promotion_id BIGINT UNSIGNED  NOT NULL COMMENT 'Numéro de la promotion dans TF Buddy (dans sa famille)',
  name             VARCHAR(190)     NOT NULL COMMENT 'Nom dans TF Buddy, copié au moment de relier',
  summary          VARCHAR(400)         NULL COMMENT 'Mécanique, bon, créneau, dates, boutiques, en mots, copiés au moment de relier',
  sort_order       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  linked_at        DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (campaign_id, family, erp_promotion_id),
  CONSTRAINT fk_mar_cep_campaign FOREIGN KEY (campaign_id) REFERENCES mar_campaign (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
