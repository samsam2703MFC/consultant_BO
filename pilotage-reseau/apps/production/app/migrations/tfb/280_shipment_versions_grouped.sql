-- Wysyłka → sklep, contrat versionné et groupé (repris de ProductionApp : migration_proposals/2026_11_02_shipment_versions.sql,
-- 2026_12_16_shipment_progress.sql, 2026_12_22_grouped_shipments.sql), même forme de schéma que l'ERP d'origine :
--  - customer_order : shipment_revision (version du dernier message WDT mis en file), franchise_delivered_at (réception
--    par la boutique), shipment_stage / shipment_changed_at (étape d'expédition), franchise_status / franchise_status_at /
--    franchise_checked_at (dernier statut lu chez la franchise), shipment_key (clé de la livraison groupée : texte de
--    shipment_log.id, ou « 9 » + facture sur 20 chiffres), franchise_receipt_locked (réception commencée : plus de nouvelle
--    version, plus de modification) ; index (id_wdt, id_customer, status) ;
--  - franchise_shipment : une ligne par livraison groupée (WDT ou facture), commande « tête » dont le message porte le groupe ;
--  - customer_order_status_type 6 « Przyjęte przez sklep » (CustomerOrderStatus::DELIVERED).
-- Pas de colonnes e-mail (communication_language) ni réclamations : étapes suivantes.
--
-- Clés étrangères : aucune, volontairement (l'ERP d'origine en pose quatre et une sur customer_order.shipment_key).
--  * customer_order est une table de l'ERP d'origine, qui travaille sur la même base en cohabitation : une clé y
--    refuserait ses suppressions et mises à jour (même raison que 076, sauté en cohabitation) ;
--  * shipment_log reste un historique sans clé (076) ; document_wdt et document_invoice ne sont jamais supprimés ;
--  * les types exacts des colonnes cibles (INT signé ou non) ne sont pas connus ici : une clé incompatible arrêterait
--    toute la chaîne des migrations.
-- L'intégrité vient du code : franchise_shipment est écrite dans la même transaction que les commandes du groupe, sous
-- verrou (ShipmentOutboxRepository::queueSnapshot), et chaque source (journal, WDT, facture, commande tête) est UNIQUE.
-- La contrainte CHECK (WDT xor facture) est gardée : elle ne vise que la nouvelle table (ignorée sans erreur par MySQL < 8.0.16).
--
-- Jeu de caractères : celui de customer_order, pour que franchise_shipment.shipment_key = customer_order.shipment_key
-- se compare sans mélange de collations.
-- Rejouable : chaque colonne, index et table après contrôle dans information_schema ; rien n'est supprimé ni recalculé.
-- Les commandes et messages déjà en file gardent leur format (shipment_key NULL, révision 0).

-- customer_order : colonnes d'expédition.
SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order');

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order' AND COLUMN_NAME = 'shipment_revision');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE customer_order ADD COLUMN shipment_revision INT NOT NULL DEFAULT 0', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order' AND COLUMN_NAME = 'franchise_delivered_at');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE customer_order ADD COLUMN franchise_delivered_at DATETIME NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order' AND COLUMN_NAME = 'shipment_stage');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE customer_order ADD COLUMN shipment_stage VARCHAR(20) NOT NULL DEFAULT ''NEW''', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order' AND COLUMN_NAME = 'shipment_changed_at');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE customer_order ADD COLUMN shipment_changed_at DATETIME NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order' AND COLUMN_NAME = 'franchise_status');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE customer_order ADD COLUMN franchise_status VARCHAR(20) NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order' AND COLUMN_NAME = 'franchise_status_at');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE customer_order ADD COLUMN franchise_status_at DATETIME NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order' AND COLUMN_NAME = 'franchise_checked_at');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE customer_order ADD COLUMN franchise_checked_at DATETIME NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order' AND COLUMN_NAME = 'shipment_key');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE customer_order ADD COLUMN shipment_key VARCHAR(21) NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order' AND COLUMN_NAME = 'franchise_receipt_locked');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE customer_order ADD COLUMN franchise_receipt_locked TINYINT(1) NOT NULL DEFAULT 0', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Index : membres d'un WDT par client et statut (nom de l'ERP d'origine) ; livraison groupée par clé.
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order' AND INDEX_NAME = 'idx_order_shipment_wdt');
SET @sql := IF(@t = 1 AND @idx = 0, 'ALTER TABLE customer_order ADD INDEX idx_order_shipment_wdt (id_wdt, id_customer, status)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order' AND COLUMN_NAME = 'shipment_key' AND SEQ_IN_INDEX = 1);
SET @sql := IF(@t = 1 AND @idx = 0, 'ALTER TABLE customer_order ADD INDEX idx_order_shipment_key (shipment_key)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- franchise_shipment, dans le jeu de caractères de customer_order (utf8mb4_general_ci si la table manque).
SET @coll := COALESCE((SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order'), 'utf8mb4_general_ci');
SET @cs := COALESCE((SELECT CHARACTER_SET_NAME FROM information_schema.COLLATIONS WHERE COLLATION_NAME = @coll LIMIT 1), 'utf8mb4');
SET @sql := CONCAT('CREATE TABLE IF NOT EXISTS franchise_shipment (',
    'shipment_key VARCHAR(21) NOT NULL PRIMARY KEY COMMENT ''shipment_log.id (WDT) ou 9 + facture sur 20 chiffres'', ',
    'id_shipment_log INT NULL UNIQUE, ',
    'id_wdt INT NULL UNIQUE, ',
    'id_invoice INT NULL UNIQUE, ',
    'id_lead_order INT NOT NULL UNIQUE COMMENT ''customer_order.id du message webhook_outbox_shipments'', ',
    'shop_uid VARCHAR(64) NOT NULL, ',
    'delivery_json JSON NULL COMMENT ''réception par palette lue chez la franchise (étape suivante)'', ',
    'missing_open TINYINT(1) NOT NULL DEFAULT 0, ',
    'CONSTRAINT chk_franchise_shipment_source CHECK ((id_shipment_log IS NOT NULL AND id_wdt IS NOT NULL AND id_invoice IS NULL) ',
    'OR (id_shipment_log IS NULL AND id_wdt IS NULL AND id_invoice IS NOT NULL))',
    ') ENGINE=InnoDB DEFAULT CHARSET=', @cs, ' COLLATE=', @coll);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- webhook_outbox_shipments : dernier message d'une commande (archive, hasShipment) sans parcourir la file.
SET @w := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'webhook_outbox_shipments');
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'webhook_outbox_shipments' AND COLUMN_NAME = 'id_order' AND SEQ_IN_INDEX = 1);
SET @sql := IF(@w = 1 AND @idx = 0, 'ALTER TABLE webhook_outbox_shipments ADD INDEX idx_wos_order (id_order)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Statut 6 : nouveau, aucun code existant n'est réaffecté (un 6 déjà présent est laissé tel quel).
SET @st := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order_status_type');
SET @sql := IF(@st = 1, 'INSERT IGNORE INTO customer_order_status_type (id, name) VALUES (6, ''Przyjęte przez sklep'')', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
