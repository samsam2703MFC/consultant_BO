-- Réclamations de livraison par palette (repris de ProductionApp : migration_proposals/2026_12_22_delivery_complaints.sql).
-- La boutique déclare, à la réception d'une livraison groupée (franchise_shipment, 280), une différence ou une palette
-- manquante : la réclamation NON_PRODUCT arrive par l'import existant des réclamations (ComplaintCollectorService, pull
-- toutes les 5 minutes) avec delivery = {shipment_key, pallet_id, wdt_number} ; « palette retrouvée » (PALLET_FOUND) la
-- ferme sans l'effacer.
--  - complaint_reason : codes de livraison (DELIVERY_DIFFERENCE, MISSING_PALLET) hors de l'ENUM des anciennes bases →
--    VARCHAR(64), seulement si la colonne est un ENUM ou un texte plus court. Les valeurs existantes restent (ENUM → texte,
--    aucune valeur ne dépasse 64) ; NULL / NOT NULL, jeu de caractères, collation, défaut et commentaire sont gardés
--    (l'ERP d'origine passe à NOT NULL : pas ici, des lignes anciennes peuvent être vides) ;
--  - requested_action : une réclamation de livraison ne demande pas de compensation → NULL autorisé, type gardé tel quel
--    (l'ERP d'origine réécrit l'ENUM : pas ici, une valeur absente de sa liste serait perdue) ;
--  - delivery_shipment_key (= franchise_shipment.shipment_key, même jeu de caractères et collation pour les jointures),
--    delivery_pallet_id (numéro de palette du WDT, ou « loose » pour une livraison sur facture), delivery_withdrawn_at
--    (palette retrouvée par la boutique : réclamation fermée, jamais supprimée) ;
--  - uq_delivery_claim (delivery_shipment_key, delivery_pallet_id, complaint_key) : une réclamation par palette et par clé,
--    même en cas d'imports simultanés (cron et bouton « Pobierz nowe »). Les réclamations ordinaires (colonnes NULL) n'y
--    entrent pas. Posée seulement si complaint_key est un texte indexable (VARCHAR / CHAR ≤ 255).
-- Cohabitation : appliquée (pas dans cohabitation_skip.txt) — colonnes ajoutées NULL, index, et deux élargissements sans
-- réécriture de données ; l'ERP d'origine fait la même migration et écrit toujours des valeurs acceptées.
-- Rejouable : chaque modification après contrôle dans information_schema ; rien n'est supprimé ni recalculé.

SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint');

-- complaint_reason : ENUM ou texte court → VARCHAR(64), le reste de la définition gardé.
SET @sql := COALESCE((SELECT IF(@t = 1 AND (DATA_TYPE = 'enum' OR (DATA_TYPE IN ('varchar', 'char') AND CHARACTER_MAXIMUM_LENGTH < 64))
        AND CHARACTER_MAXIMUM_LENGTH <= 64,
    CONCAT('ALTER TABLE complaint MODIFY complaint_reason VARCHAR(64)',
        IF(CHARACTER_SET_NAME IS NULL, '', CONCAT(' CHARACTER SET ', CHARACTER_SET_NAME, ' COLLATE ', COLLATION_NAME)),
        IF(IS_NULLABLE = 'YES', ' NULL', ' NOT NULL'),
        IF(COLUMN_DEFAULT IS NULL OR COLUMN_DEFAULT = 'NULL', '', CONCAT(' DEFAULT ', IF(LEFT(COLUMN_DEFAULT, 1) = '''', COLUMN_DEFAULT, QUOTE(COLUMN_DEFAULT)))),
        IF(COLUMN_COMMENT = '', '', CONCAT(' COMMENT ', QUOTE(COLUMN_COMMENT)))), 'DO 0')
    FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint' AND COLUMN_NAME = 'complaint_reason'), 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- requested_action : NULL autorisé, même type (ENUM ou texte) et même défaut.
SET @sql := COALESCE((SELECT IF(@t = 1 AND IS_NULLABLE = 'NO',
    CONCAT('ALTER TABLE complaint MODIFY requested_action ', COLUMN_TYPE,
        IF(CHARACTER_SET_NAME IS NULL, '', CONCAT(' CHARACTER SET ', CHARACTER_SET_NAME, ' COLLATE ', COLLATION_NAME)),
        ' NULL',
        IF(COLUMN_DEFAULT IS NULL OR COLUMN_DEFAULT = 'NULL', '', CONCAT(' DEFAULT ', IF(LEFT(COLUMN_DEFAULT, 1) = '''', COLUMN_DEFAULT, QUOTE(COLUMN_DEFAULT)))),
        IF(COLUMN_COMMENT = '', '', CONCAT(' COMMENT ', QUOTE(COLUMN_COMMENT)))), 'DO 0')
    FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint' AND COLUMN_NAME = 'requested_action'), 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Colonnes de la livraison : clé dans le jeu de caractères de franchise_shipment.shipment_key (sinon celui de la table).
SET @kcs := (SELECT CONCAT(' CHARACTER SET ', CHARACTER_SET_NAME, ' COLLATE ', COLLATION_NAME) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'franchise_shipment' AND COLUMN_NAME = 'shipment_key' AND CHARACTER_SET_NAME IS NOT NULL);

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint' AND COLUMN_NAME = 'delivery_shipment_key');
SET @sql := IF(@t = 1 AND @col = 0, CONCAT('ALTER TABLE complaint ADD COLUMN delivery_shipment_key VARCHAR(64)', COALESCE(@kcs, ''),
    ' NULL COMMENT ''franchise_shipment.shipment_key (réclamation de livraison)'''), 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint' AND COLUMN_NAME = 'delivery_pallet_id');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE complaint ADD COLUMN delivery_pallet_id VARCHAR(64) NULL COMMENT ''palette du WDT, ou loose (livraison sur facture)''', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint' AND COLUMN_NAME = 'delivery_withdrawn_at');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE complaint ADD COLUMN delivery_withdrawn_at DATETIME NULL COMMENT ''palette retrouvée par la boutique : réclamation fermée''', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Une réclamation par livraison, palette et clé (complaint_key indexable seulement).
SET @key := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint' AND COLUMN_NAME = 'complaint_key'
    AND DATA_TYPE IN ('varchar', 'char') AND CHARACTER_MAXIMUM_LENGTH <= 255);
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint' AND INDEX_NAME = 'uq_delivery_claim');
SET @sql := IF(@t = 1 AND @key = 1 AND @idx = 0, 'ALTER TABLE complaint ADD UNIQUE KEY uq_delivery_claim (delivery_shipment_key, delivery_pallet_id, complaint_key)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
