-- [465] « Nowy produkt » de A à Z sur la tablette du kierownik (décisions 5 à 7 du 04.12.2026, maquettes 6, 7 et 8) :
-- Receptura → Produkt → Kontrola jakości → Pakowanie, reprenable, qui remplit un produit de test du circuit « Nowe
-- produkty » ; le bureau vérifie, fixe prix et TVA, puis lance avec le bouton existant.
--  - n_recipe_instruction : une instruction peut appartenir à un produit de test (id_test_product) tant qu'il n'a pas de
--    recette ERP ; au lancement elle est rattachée à la recette du produit créé (id_recipe). id_recipe devient NULL-able ;
--  - n_recipe_instruction_step : température (°C), humidité (%) et phase (prep = recette, finish = wykończenie, étapes de
--    finition de l'écran « Produkt ») ;
--  - n_store_tray : plaques de cuisson des magasins (réglage du bureau, 60 × 40 cm et 40 × 30 cm au départ) ;
--  - n_dev_draft : ce que la tablette a saisi pour le produit de test (nom FR, rendement, poids, livré en magasin comme,
--    photos principale et coupe, poids cible ± tolérance, plaque, pièce cuite, écart, pièces par plaque, par sachet, sachets
--    par carton, type d'emballage) ; n_dev_draft_line : ingrédients du brouillon de recette (surowiec ou półprodukt,
--    quantité pour un zarób) — la recette ERP naît au lancement (assistant « Nowy produkt z recepturą »).
-- Rejouable : CREATE TABLE IF NOT EXISTS, colonnes et index après contrôle dans information_schema, INSERT … WHERE NOT EXISTS.
-- Aucune table d'un autre module n'est modifiée ; rien n'est supprimé.

-- Instruction d'un produit de test (sans recette ERP) : id_recipe NULL-able, id_test_product unique.
SET @nullable := (SELECT IS_NULLABLE FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_recipe_instruction' AND COLUMN_NAME = 'id_recipe');
SET @sql := IF(@nullable = 'NO', 'ALTER TABLE n_recipe_instruction MODIFY id_recipe INT NULL COMMENT ''product_recipe.id (NULL : instrukcja produktu testowego)''', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_recipe_instruction' AND COLUMN_NAME = 'id_test_product');
SET @sql := IF(@col = 0, 'ALTER TABLE n_recipe_instruction ADD COLUMN id_test_product INT NULL COMMENT ''test_product.id (Nowy produkt z tabletu, przed wprowadzeniem)'' AFTER id_recipe, ADD UNIQUE KEY uq_recipe_instruction_test (id_test_product)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Étapes : température, humidité, phase.
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_recipe_instruction_step' AND COLUMN_NAME = 'temp_c');
SET @sql := IF(@col = 0, 'ALTER TABLE n_recipe_instruction_step ADD COLUMN temp_c DECIMAL(5,1) NULL COMMENT ''temperatura °C (garowanie, pieczenie…)'' AFTER minutes', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_recipe_instruction_step' AND COLUMN_NAME = 'humidity_pct');
SET @sql := IF(@col = 0, 'ALTER TABLE n_recipe_instruction_step ADD COLUMN humidity_pct TINYINT UNSIGNED NULL COMMENT ''wilgotność % (garownia)'' AFTER temp_c', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_recipe_instruction_step' AND COLUMN_NAME = 'phase');
SET @sql := IF(@col = 0, 'ALTER TABLE n_recipe_instruction_step ADD COLUMN phase ENUM(''prep'',''finish'') NOT NULL DEFAULT ''prep'' COMMENT ''prep = receptura, finish = wykończenie'' AFTER humidity_pct', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS n_store_tray (
    id         INT NOT NULL AUTO_INCREMENT,
    name       VARCHAR(60) NOT NULL,
    width_mm   SMALLINT UNSIGNED NOT NULL COMMENT 'dłuższy bok',
    depth_mm   SMALLINT UNSIGNED NOT NULL COMMENT 'krótszy bok',
    active     TINYINT(1) NOT NULL DEFAULT 1,
    sort       SMALLINT NOT NULL DEFAULT 0,
    updated_by INT NULL COMMENT 'user.id',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Blachy w sklepach (pakowanie nowego produktu) [465]';

-- Plaques de départ : ajoutées une fois (une plaque supprimée ou renommée ensuite n'est pas recréée).
INSERT INTO n_store_tray (name, width_mm, depth_mm, sort)
SELECT x.name, x.w, x.d, x.s FROM (
          SELECT 'Blacha 60 × 40 cm' AS name, 600 AS w, 400 AS d, 1 AS s
    UNION ALL SELECT 'Blacha 40 × 30 cm', 400, 300, 2) x
WHERE NOT EXISTS (SELECT 1 FROM n_store_tray);

CREATE TABLE IF NOT EXISTS n_dev_draft (
    id_test_product     INT NOT NULL COMMENT 'test_product.id',
    status              ENUM('draft','sent') NOT NULL DEFAULT 'draft' COMMENT 'sent = « Wyślij do biura »',
    step                TINYINT NOT NULL DEFAULT 1 COMMENT 'ostatni ekran tabletu (1 Receptura … 4 Pakowanie)',
    name_fr             VARCHAR(255) NULL,
    yield_pcs           DECIMAL(10,2) NULL COMMENT 'wydajność zarobu (szt.)',
    weight_g            DECIMAL(8,1) NULL COMMENT 'waga sztuki po upieczeniu',
    weight_raw_g        DECIMAL(8,1) NULL COMMENT 'waga sztuki przed pieczeniem',
    bake_state          ENUM('none','par_baked','baked') NULL COMMENT 'do sklepu jako : surowy mrożony, podpieczony, upieczony (jak tfb_prod_product_settings.bake_state)',
    id_main_photo       INT NULL COMMENT 'n_recipe_instruction_photo.id — zdjęcie główne (winieta)',
    id_cut_photo        INT NULL COMMENT 'n_recipe_instruction_photo.id — przekrój',
    qc_target_g         DECIMAL(8,1) NULL,
    qc_tolerance_g      DECIMAL(8,1) NULL,
    id_tray             INT NULL COMMENT 'n_store_tray.id',
    piece_w_mm          SMALLINT UNSIGNED NULL COMMENT 'sztuka po upieczeniu : długość',
    piece_d_mm          SMALLINT UNSIGNED NULL COMMENT 'sztuka po upieczeniu : szerokość',
    gap_mm              SMALLINT UNSIGNED NULL COMMENT 'odstęp między sztukami',
    per_tray            SMALLINT UNSIGNED NULL COMMENT 'sztuk na blachę (obliczone)',
    ppb                 SMALLINT UNSIGNED NULL COMMENT 'sztuk w opakowaniu',
    bpc                 SMALLINT UNSIGNED NULL COMMENT 'opakowań w kartonie',
    pack_type           VARCHAR(16) NULL COMMENT 'bag_pe = worek PE, carton = karton, tray = tacka',
    created_by_employee INT NULL COMMENT 'n_prod_employee.id',
    updated_by_employee INT NULL COMMENT 'n_prod_employee.id',
    sent_at             DATETIME NULL,
    sent_by_employee    INT NULL COMMENT 'n_prod_employee.id',
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_test_product)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Nowy produkt z tabletu : dane produktu testowego [465]';

CREATE TABLE IF NOT EXISTS n_dev_draft_line (
    id              INT NOT NULL AUTO_INCREMENT,
    id_test_product INT NOT NULL COMMENT 'test_product.id',
    id_raw_material INT NULL COMMENT 'raw_material.id (surowiec)',
    id_recipe       INT NULL COMMENT 'product_recipe.id (półprodukt)',
    quantity        DECIMAL(12,3) NOT NULL COMMENT 'na 1 zarób, jednostka bazowa',
    sort            SMALLINT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_dev_draft_line (id_test_product, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Nowy produkt z tabletu : składniki szkicu receptury [465]';
