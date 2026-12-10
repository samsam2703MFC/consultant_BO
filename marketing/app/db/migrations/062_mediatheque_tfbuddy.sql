-- Charset explicite : le client mysql par défaut est souvent en latin1.
SET NAMES utf8mb4;

-- =============================================================================
-- 062 — La médiathèque versée dans celle de TF Buddy (10/12/2026)
--
-- Demande de Sam : « fais un export de la médiathèque de consultant vers celle-ci [la
-- médiathèque de TF Buddy, tag « Mediateka »] et ensuite n'utilise que celle-ci ».
-- Étape 1 (celle-ci) : chaque fichier de `mar_media` est envoyé à TF Buddy
-- (`POST /api/v1/admin/media-library`, compte admin du module, portée réseau) par le
-- script `api/bin/export-mediatheque-tfbuddy.php` ; aucun écran ne change.
-- Étape 2 (plus tard, maquettes d'abord) : les écrans, la régie et Trooper lisent TF Buddy.
--
-- `mar_media_tfb` : ce que TF Buddy a répondu pour chaque fichier. Un fichier envoyé
-- (`status = sent`) ne repart pas : le script peut être relancé sans doublon. TF Buddy
-- dédoublonne aussi de son côté (`duplicate: true` quand il avait déjà le fichier).
--
-- `mar_media_tfb_link` : les liens signés de TF Buddy ne valent que 15 minutes. Le lien
-- stable du module (`GET /api/v1/public/marketing/media-files/{sha256}`) en demande un
-- et le garde ici jusqu'à peu avant son expiration, pour ne pas solliciter TF Buddy à
-- chaque image d'un catalogue ou d'un écran.
--
-- Rien n'est supprimé de `mar_media` ni des fichiers du serveur : ils restent le repli
-- tant que TF Buddy ne répond pas, et ce qui pointe déjà dessus continue de marcher.
-- =============================================================================

CREATE TABLE IF NOT EXISTS mar_media_tfb (
  media_id    BIGINT UNSIGNED  NOT NULL COMMENT 'mar_media.id',
  tfb_id      BIGINT UNSIGNED      NULL COMMENT 'Identifiant du média dans la médiathèque de TF Buddy',
  status      VARCHAR(10)      NOT NULL COMMENT 'sent | failed',
  duplicate   TINYINT(1)       NOT NULL DEFAULT 0 COMMENT '1 = TF Buddy avait déjà ce fichier',
  http_status SMALLINT UNSIGNED    NULL COMMENT 'Code HTTP de la dernière réponse de TF Buddy',
  error       VARCHAR(500)         NULL COMMENT 'Ce que TF Buddy a dit, ou pourquoi l''envoi n''est pas parti',
  attempts    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  sent_at     DATETIME             NULL COMMENT 'Premier envoi réussi',
  updated_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (media_id),
  KEY ix_mar_media_tfb_status (status),
  KEY ix_mar_media_tfb_tfb (tfb_id),
  CONSTRAINT fk_mar_media_tfb_media FOREIGN KEY (media_id) REFERENCES mar_media (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mar_media_tfb_link (
  media_id   BIGINT UNSIGNED NOT NULL COMMENT 'mar_media.id',
  variant    VARCHAR(10)     NOT NULL COMMENT 'original | web | thumbnail',
  url        TEXT            NOT NULL COMMENT 'Lien signé rendu par TF Buddy',
  expires_at DATETIME        NOT NULL COMMENT 'Heure du serveur au-delà de laquelle le lien n''est plus rendu',
  PRIMARY KEY (media_id, variant),
  CONSTRAINT fk_mar_media_tfb_link_media FOREIGN KEY (media_id) REFERENCES mar_media (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
