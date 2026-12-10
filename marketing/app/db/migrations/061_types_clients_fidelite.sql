-- Charset explicite : le client mysql par défaut est souvent en latin1.
SET NAMES utf8mb4;

-- =============================================================================
-- 061 — La cible « Particuliers » = les types de clients de la fidélité (10/12/2026)
--
-- Sam : « il faut régulariser les types de client (avec la fidélité) », sur l'étape « Cible » du créateur de
-- campagne (« Particuliers — segments du CRM »). Choix du 10/12/2026 : « Profils clients + dernier passage » — la
-- liste de référence est celle du Cockpit (Fidélité › Profils clients : Fanbase, Fidèle, Hebdo, Régulier,
-- Occasionnel, Découverte, réglables) plus « À risque » et « Endormis ». Le module la LIT par l'API du Cockpit
-- (GET /fidelite/types-clients, jeton de service) et n'en garde pas de liste à lui.
--
-- Ce qu'une campagne vise s'écrit ici, par la CLÉ du type (« fidele », « a-risque »), avec son nom et sa couleur au
-- moment du choix : une campagne passée reste lisible si un profil est renommé ou retiré au Cockpit.
--
-- Les cinq anciens segments (mar_crm_segment, jamais calculés) s'éteignent ; ni la table ni ses lignes ne sont
-- retirées. Les campagnes qui les visaient sont reprises une fois selon la correspondance de la maquette 2
-- (docs : consultant_BO marketing/app, maquettes « types-clients ») :
--   Nouveaux clients → Découverte · Clients réguliers → Régulier + Occasionnel · VIP → Fanbase + Fidèle + Hebdo ·
--   Dormants → À risque · Perdus → Endormis.
--
-- Rejouable : CREATE IF NOT EXISTS, INSERT IGNORE sur la clé (campagne, type).
-- =============================================================================

CREATE TABLE IF NOT EXISTS mar_campaign_client_type (
  campaign_id BIGINT UNSIGNED NOT NULL,
  type_key    VARCHAR(40)     NOT NULL COMMENT 'clé du type au Cockpit (/fidelite/types-clients : « fidele », « a-risque »)',
  label       VARCHAR(80)     NOT NULL COMMENT 'nom du type au moment du choix',
  color_hex   CHAR(7)             NULL,
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (campaign_id, type_key),
  CONSTRAINT fk_mar_cctype_campaign FOREIGN KEY (campaign_id) REFERENCES mar_campaign (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- La reprise des campagnes qui visaient un ancien segment.
INSERT IGNORE INTO mar_campaign_client_type (campaign_id, type_key, label, color_hex)
SELECT t.campaign_id, m.type_key, m.label, m.color_hex
  FROM mar_crm_campaign_target t
  JOIN mar_crm_segment s ON s.id = t.segment_id
  JOIN (
              SELECT 'nouveaux'  AS code, 'decouverte'  AS type_key, 'Découverte'  AS label, '#9a948b' AS color_hex
    UNION ALL SELECT 'reguliers',         'regulier',                'Régulier',             '#3f7a52'
    UNION ALL SELECT 'reguliers',         'occasionnel',             'Occasionnel',          '#1B6FA8'
    UNION ALL SELECT 'vip',               'fanbase',                 'Fanbase',              '#8D1D2C'
    UNION ALL SELECT 'vip',               'fidele',                  'Fidèle',               '#B03048'
    UNION ALL SELECT 'vip',               'hebdo',                   'Hebdo',                '#B0792A'
    UNION ALL SELECT 'dormants',          'a-risque',                'À risque',             '#A32014'
    UNION ALL SELECT 'perdus',            'endormis',                'Endormis',             '#5c5852'
  ) m ON m.code COLLATE utf8mb4_unicode_ci = s.code COLLATE utf8mb4_unicode_ci;

-- Les anciens segments ne sont plus proposés.
UPDATE mar_crm_segment SET is_active = 0
 WHERE code IN ('nouveaux', 'reguliers', 'vip', 'dormants', 'perdus') AND is_active = 1;
