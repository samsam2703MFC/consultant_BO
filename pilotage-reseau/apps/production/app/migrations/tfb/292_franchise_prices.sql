-- Prix des réseaux franchisés (repris de ProductionApp : migration_proposals/2026_10_30_franchise_price_schedule.sql et
-- 2026_12_16_franchise_price_snapshot.sql), page « Cennik franczyzowy » :
--  - n_franchise_price_schedule : un prix d'un produit pour tous les magasins d'un réseau, à partir d'un jour ; chaque
--    changement augmente « revision », le réseau l'a confirmé quand sent_revision = revision ;
--  - n_franchise_price_snapshot : dernière lecture réussie des prix des magasins, une ligne par connexion. Elle ne sert qu'à
--    comparer, jamais à écrire. problems = produits à corriger lors de cette lecture (la cloche ne sonne que s'il augmente) ;
--  - n_franchise_connection.network_id : réseau de clients de l'ERP (customer_franchise_network). Une connexion active et
--    reliée fixe seule les prix de ces magasins ; l'assistant prix ne leur envoie plus de tarif. Vide par défaut.
-- Noms propres à notre ERP, même raison que 287. Pas de clé étrangère vers les tables de l'ERP d'origine. Ajouts seulement,
-- rejouable.

CREATE TABLE IF NOT EXISTS n_franchise_price_schedule (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  connection_id INT UNSIGNED NOT NULL,
  schedule_uid CHAR(32) NOT NULL,
  product_id INT NOT NULL,
  valid_from DATE NOT NULL,
  price_net DECIMAL(12,2) NOT NULL,
  revision INT UNSIGNED NOT NULL,
  cancelled TINYINT(1) NOT NULL DEFAULT 0,
  payload_json TEXT NOT NULL,
  sent_revision INT UNSIGNED NOT NULL DEFAULT 0,
  last_error VARCHAR(100) NULL,
  synced_at DATETIME NULL,
  updated_by INT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_n_franchise_price_schedule_uid (schedule_uid),
  KEY idx_n_franchise_price_schedule_product (connection_id, product_id, valid_from),
  CONSTRAINT fk_n_franchise_price_schedule_connection FOREIGN KEY (connection_id) REFERENCES n_franchise_connection (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS n_franchise_price_snapshot (
  connection_id INT UNSIGNED NOT NULL PRIMARY KEY,
  source_hash CHAR(64) NOT NULL,
  checked_at DATETIME NOT NULL,
  snapshot_json LONGTEXT NOT NULL,
  failed_at DATETIME NULL,
  problems INT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_n_franchise_price_snapshot_connection FOREIGN KEY (connection_id) REFERENCES n_franchise_connection (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET @q = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'n_franchise_connection' AND column_name = 'network_id') = 0,
  'ALTER TABLE n_franchise_connection ADD COLUMN network_id INT NULL AFTER language', 'DO 0');
PREPARE stmt FROM @q; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- Un réseau de clients = une seule connexion, sinon deux adresses fixeraient les prix des mêmes magasins.
SET @q = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'n_franchise_connection' AND index_name = 'uq_n_franchise_connection_network') = 0,
  'ALTER TABLE n_franchise_connection ADD UNIQUE KEY uq_n_franchise_connection_network (network_id)', 'DO 0');
PREPARE stmt FROM @q; EXECUTE stmt; DEALLOCATE PREPARE stmt;
