-- Charset explicite : le client mysql par défaut est souvent en latin1.
SET NAMES utf8mb4;

-- =============================================================================
-- 064 — La médiathèque lue dans celle de TF Buddy (11/12/2026, étape 2, lot 1)
--
-- Maquettes validées par Sam le 11/12/2026 (docs/maquettes/mediatheque-tfbuddy/).
--
-- 1. Les médias que TF Buddy porte et que le Marketing n'y a pas versés (déposés
--    directement chez lui) sont recopiés dans `mar_media` (source `tfbuddy`, sans fichier
--    sur ce serveur, empreinte = SHA-256 de « tfbuddy:{id} ») et reliés par `mar_media_tfb`
--    (`status = sent`). Leur fichier se lit par le lien stable, qui redirige vers un lien
--    signé de TF Buddy. Ils se modifient chez TF Buddy, pas ici : la recopie les réécrit.
--    `mar_media_tfb_sync` garde la dernière recopie (une ligne) : la médiathèque ne
--    redemande la liste à TF Buddy que toutes les dix minutes.
--
-- 2. Les saisons sont celles de TF Buddy (`spring … easter`, références de son studio).
--    Épiphanie, Saint-Valentin, Fête des mères et Saint-Nicolas n'y ont pas de code :
--    sur chaque fichier qui les porte, elles deviennent une étiquette libre (leur libellé
--    en minuscules, comme `MediaService::freeTag`), puis la saison est retirée.
-- =============================================================================

CREATE TABLE IF NOT EXISTS mar_media_tfb_sync (
  id          TINYINT UNSIGNED NOT NULL COMMENT 'Toujours 1',
  checked_at  DATETIME             NULL COMMENT 'Dernière demande de la liste à TF Buddy (réussie ou non)',
  synced_at   DATETIME             NULL COMMENT 'Dernière recopie réussie',
  items       INT UNSIGNED     NOT NULL DEFAULT 0 COMMENT 'Médias lus chez TF Buddy à la dernière recopie réussie',
  error       VARCHAR(500)         NULL COMMENT 'Pourquoi la dernière demande a échoué',
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO mar_media_tag (media_id, family, value, label)
SELECT m.id, 'libre', LOWER(s.label), NULL
  FROM mar_media m
  JOIN mar_media_season s ON s.code = m.season_code
 WHERE s.code IN ('epiphanie', 'saint-valentin', 'fete-des-meres', 'saint-nicolas');

UPDATE mar_media SET season_code = NULL
 WHERE season_code IN ('epiphanie', 'saint-valentin', 'fete-des-meres', 'saint-nicolas');

DELETE FROM mar_media_tag_proposal
 WHERE family = 'saison' AND value IN ('epiphanie', 'saint-valentin', 'fete-des-meres', 'saint-nicolas');

DELETE FROM mar_media_season
 WHERE code IN ('epiphanie', 'saint-valentin', 'fete-des-meres', 'saint-nicolas');
