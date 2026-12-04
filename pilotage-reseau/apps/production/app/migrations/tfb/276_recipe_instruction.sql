-- [465] Instrukcje receptur (décisions du 04.12.2026, maquettes 1 à 5) : les étapes illustrées vivent sur la recette
-- (product_recipe.id), pour les półprodukty comme pour les produits finis (final_product.id_recipe).
--  - n_recipe_instruction : une instruction par recette ; version 0 = jamais approuvée, changed = modifiée depuis la
--    dernière approbation ; published_json = instantané de la version approuvée (étapes, références qualité, raisons) :
--    c'est ce que lit la tablette — une modification après approbation ne change pas ce qu'elle affiche ;
--  - n_recipe_instruction_step : étapes (titre, description, HACCP / BHP / jakość, durée, contrôle : aucun, coche,
--    valeur dans une plage, photo à l'exécution ; photo de l'étape) ;
--  - n_recipe_instruction_photo : photos en base (tablette en direct ou bureau : fichier, Ctrl+V) ; jamais supprimées
--    tant qu'un brouillon ou un instantané publié les référence ;
--  - n_recipe_quality_ref : références qualité « Dobry » / « Niedobry » (raison obligatoire pour « Niedobry »), 6 + 6 au plus ;
--  - n_quality_reason : liste commune des raisons (boutons du contrôle qualité sur tablette) ; n_recipe_instruction_reason :
--    raisons proposées pour ce produit ; n_qc_control.reason_code : raison choisie au contrôle (tablette jakości, lot B) ;
--  - droit « recipe_instructions » (assistant bureau, approbation, enregistrement sur tablette) : Kierownik produkcji, Jakość.
-- Rejouable : CREATE TABLE IF NOT EXISTS, colonne ajoutée après contrôle dans information_schema, INSERT … WHERE NOT EXISTS.
-- Aucune table d'un autre module n'est modifiée, sauf la colonne ajoutée à n_qc_control ; rien n'est supprimé.

CREATE TABLE IF NOT EXISTS n_recipe_instruction (
    id                  INT NOT NULL AUTO_INCREMENT,
    id_recipe           INT NOT NULL COMMENT 'product_recipe.id',
    version             INT NOT NULL DEFAULT 0 COMMENT 'wersja zatwierdzona (0 = nigdy)',
    changed             TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'zmiany od ostatniego zatwierdzenia',
    published_json      MEDIUMTEXT NULL COMMENT 'zatwierdzona wersja (etapy, wzorce jakości, powody) — czyta tablet',
    approved_by         INT NULL,
    approved_at         DATETIME NULL,
    updated_by          INT NULL COMMENT 'user.id (biuro)',
    updated_by_employee INT NULL COMMENT 'n_prod_employee.id (tablet)',
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_recipe_instruction_recipe (id_recipe)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Instrukcje receptur [465]';

CREATE TABLE IF NOT EXISTS n_recipe_instruction_photo (
    id                  INT NOT NULL AUTO_INCREMENT,
    mime                VARCHAR(20) NOT NULL,
    bytes               MEDIUMBLOB NOT NULL,
    source              ENUM('tablet','desk') NOT NULL DEFAULT 'desk',
    created_by_user     INT NULL COMMENT 'user.id (biuro)',
    created_by_employee INT NULL COMMENT 'n_prod_employee.id (osoba z PIN na tablecie)',
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Zdjęcia instrukcji receptur (etapy, wzorce jakości) [465]';

CREATE TABLE IF NOT EXISTS n_recipe_instruction_step (
    id             INT NOT NULL AUTO_INCREMENT,
    id_instruction INT NOT NULL,
    sort           SMALLINT NOT NULL DEFAULT 0,
    title          VARCHAR(200) NOT NULL,
    body           TEXT NULL,
    tag            ENUM('haccp','bhp','quality') NULL,
    minutes        SMALLINT NULL,
    control        ENUM('none','check','value','photo') NOT NULL DEFAULT 'none',
    value_min      DECIMAL(10,2) NULL,
    value_max      DECIMAL(10,2) NULL,
    value_unit     VARCHAR(16) NULL,
    id_photo       INT NULL COMMENT 'n_recipe_instruction_photo.id',
    PRIMARY KEY (id),
    KEY idx_recipe_instruction_step (id_instruction, sort),
    CONSTRAINT fk_recipe_instruction_step FOREIGN KEY (id_instruction) REFERENCES n_recipe_instruction (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Etapy instrukcji receptur [465]';

CREATE TABLE IF NOT EXISTS n_recipe_quality_ref (
    id             INT NOT NULL AUTO_INCREMENT,
    id_instruction INT NOT NULL,
    kind           ENUM('good','bad') NOT NULL,
    id_photo       INT NOT NULL COMMENT 'n_recipe_instruction_photo.id',
    caption        VARCHAR(300) NULL,
    reason_code    VARCHAR(24) NULL COMMENT 'n_quality_reason.code (obowiązkowy dla « Niedobry »)',
    sort           SMALLINT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_recipe_quality_ref (id_instruction, kind, sort),
    CONSTRAINT fk_recipe_quality_ref FOREIGN KEY (id_instruction) REFERENCES n_recipe_instruction (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Wzorce jakości « Dobry » / « Niedobry » [465]';

CREATE TABLE IF NOT EXISTS n_quality_reason (
    code     VARCHAR(24) NOT NULL,
    label_pl VARCHAR(80) NOT NULL,
    label_fr VARCHAR(80) NOT NULL,
    sort     SMALLINT NOT NULL DEFAULT 0,
    active   TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Powody « Niedobry » (lista wspólna) [465]';

CREATE TABLE IF NOT EXISTS n_recipe_instruction_reason (
    id_instruction INT NOT NULL,
    reason_code    VARCHAR(24) NOT NULL,
    PRIMARY KEY (id_instruction, reason_code),
    CONSTRAINT fk_recipe_instruction_reason FOREIGN KEY (id_instruction) REFERENCES n_recipe_instruction (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Powody « Niedobry » proponowane na tablecie dla receptury [465]';

-- Liste commune des raisons (maquette 2) : ajoutée une fois, les libellés modifiés ensuite ne sont pas écrasés.
INSERT INTO n_quality_reason (code, label_pl, label_fr, sort)
SELECT x.code, x.label_pl, x.label_fr, x.sort FROM (
          SELECT 'bake' AS code, 'Wypiek / kolor' AS label_pl, 'Cuisson / couleur' AS label_fr, 1 AS sort
    UNION ALL SELECT 'rise', 'Wyrośnięcie', 'Pousse', 2
    UNION ALL SELECT 'shape', 'Kształt', 'Forme', 3
    UNION ALL SELECT 'weight', 'Waga / wielkość', 'Poids / taille', 4
    UNION ALL SELECT 'filling', 'Nadzienie', 'Garniture', 5
    UNION ALL SELECT 'layers', 'Warstwy / przekrój', 'Feuilletage / coupe', 6
    UNION ALL SELECT 'decoration', 'Dekoracja', 'Décor', 7
    UNION ALL SELECT 'other', 'Inne', 'Autre', 8) x
WHERE NOT EXISTS (SELECT 1 FROM n_quality_reason r WHERE r.code = x.code);

-- Raison choisie au contrôle de la tablette jakości (lot B) : colonne ajoutée si la table existe et ne l'a pas.
SET @col_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_qc_control' AND COLUMN_NAME = 'reason_code');
SET @tbl_exists := (SELECT COUNT(*) FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_qc_control');
SET @sql := IF(@tbl_exists = 1 AND @col_exists = 0,
    'ALTER TABLE n_qc_control ADD COLUMN reason_code VARCHAR(24) NULL COMMENT ''n_quality_reason.code (wygląd « Niedobry ») [465]'' AFTER appearance',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Droit « recipe_instructions » (assistant, approbation, enregistrement sur tablette) : Kierownik produkcji et Jakość,
-- comme le droit « sop » (migration 210). Pas de position dans le rail : on y arrive depuis les recettes et la fiche produit.
INSERT IGNORE INTO n_page_access (id_position, page_key)
SELECT p.id, 'recipe_instructions' FROM n_position p WHERE p.code IN ('KIEROWNIK_PRODUKCJI', 'JAKOSC');
