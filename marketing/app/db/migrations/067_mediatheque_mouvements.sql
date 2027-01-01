-- Charset explicite : le client mysql par défaut est souvent en latin1.
SET NAMES utf8mb4;

-- =============================================================================
-- 067 — Les mouvements de la médiathèque (01/01/2027)
--
-- Sam : « récupérer des morceaux de film dans la médiathèque et des illustrations dynamiques dans la
-- médiathèque, pouvoir générer via la médiathèque des posts » et « générer dans le social des posts et
-- des animations et des mini-films en fonction des films de la médiathèque ». Spécification :
-- `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md` §9, lot 3.
--
-- Deux manques, et rien de plus :
--
-- 1. LA DURÉE ET LA TAILLE D'UNE VIDÉO. Jusqu'ici `width` et `height` ne se lisaient que d'une image
--    (« le serveur n'a pas de quoi lire une vidéo ») : la fiche d'une vidéo affichait « taille inconnue »
--    et rien ne disait sa durée. On ne peut pas choisir un instant dans un film dont on ignore la durée.
--    `MediaStore::videoInfo()` lit maintenant les boîtes ISO (MP4, MOV) du fichier reçu — `mvhd` pour la
--    durée, `tkhd` pour la taille et la rotation. Le WebM n'est pas lu : ses colonnes restent nulles.
--
-- 2. LE MOUVEMENT. Une nouvelle famille d'étiquettes, `mouvement`, dit ce qu'une vidéo est et ce qu'on a
--    le droit d'en faire : `mini-film` (un décor et un mouvement, 5 s au plus, jamais un produit),
--    `illustration-animee` (un dessin au trait de la marque animé par la régie : ni modèle, ni crédit),
--    `morceau` (un extrait d'un film déjà versé). Une quatrième valeur, `image-de-film`, se pose sur la
--    PHOTO tirée d'un instant : elle se range dans la même famille pour que la fiche le dise d'un mot.
--    Ce sont des valeurs de `mar_media_tag` : aucune table de plus.
--
-- D'où vient un morceau : `origin_media_id` et ses bornes (`clip_from_ms`, `clip_to_ms`). « On sait
-- toujours d'où vient une image, et on ne recoupe jamais deux fois la même seconde » (§9.1). La même
-- colonne sert à l'image tirée d'un instant : `clip_from_ms` est alors l'instant, `clip_to_ms` est nul.
-- =============================================================================

ALTER TABLE mar_media
  ADD COLUMN duration_ms    INT UNSIGNED    NULL COMMENT 'Durée d''une vidéo en millisecondes, lue dans le fichier ; nulle si illisible (WebM)' AFTER height,
  ADD COLUMN origin_media_id BIGINT UNSIGNED NULL COMMENT 'Le média dont ce morceau (ou cette image d''instant) est tiré' AFTER cutout,
  ADD COLUMN clip_from_ms   INT UNSIGNED    NULL COMMENT 'Début du morceau, ou l''instant de l''image, en millisecondes dans le média d''origine' AFTER origin_media_id,
  ADD COLUMN clip_to_ms     INT UNSIGNED    NULL COMMENT 'Fin du morceau ; nulle pour une image d''instant' AFTER clip_from_ms,
  ADD KEY ix_mar_media_origin (origin_media_id, clip_from_ms),
  ADD CONSTRAINT fk_mar_media_origin FOREIGN KEY (origin_media_id) REFERENCES mar_media (id) ON DELETE SET NULL;

-- La famille s'ajoute au commentaire : la table accepte déjà n'importe quelle famille.
ALTER TABLE mar_media_tag
  MODIFY COLUMN family VARCHAR(12) NOT NULL COMMENT 'moment | usage | produit | libre | mouvement',
  MODIFY COLUMN value  VARCHAR(60) NOT NULL COMMENT 'matin… ; ecrans… ; id du produit du webshop (ERP) ; étiquette libre ; mini-film…';
