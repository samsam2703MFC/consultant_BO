-- Connexion à l'application franchise, une par réseau (repris de ProductionApp : migration_proposals/2026_10_30_franchise_
-- application_connection.sql et 2026_12_17_franchise_catalog_verification.sql), pour comparer et envoyer le catalogue produits :
--  - n_franchise_connection : adresse de l'API, identifiant d'intégration, langue. INACTIVE par défaut : rien ne part avant
--    l'activation par l'administrateur (Ustawienia › Aplikacja franczyzy) ;
--  - n_franchise_catalog_state : état de chaque produit dans le catalogue d'un réseau (envoi, dernière erreur, comparaison) ;
--  - paramètre franchise.auto_push : envoi après l'enregistrement d'un produit, coupé par défaut (0).
-- Noms propres à notre ERP, et non ceux de l'ERP d'origine : en cohabitation ou après l'import de sa base, sa table existe
-- déjà avec des connexions actives, que cet ERP ne doit pas utiliser.
-- Le secret n'est pas ici : table commune erp_cles (clé « franchise_app_<id> »), sinon n_app_secret, chiffré.
-- Pas de clé étrangère vers final_product (table de l'ERP d'origine, même raison que 280). Ajouts seulement, rejouable.

CREATE TABLE IF NOT EXISTS n_franchise_connection (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  base_url VARCHAR(500) NOT NULL,
  integration_uid CHAR(32) NOT NULL,
  language VARCHAR(10) NOT NULL DEFAULT 'pl',
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  last_checked_at DATETIME NULL,
  last_check_ok TINYINT(1) NULL,
  updated_by INT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_n_franchise_connection_uid (integration_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS n_franchise_catalog_state (
  connection_id INT UNSIGNED NOT NULL,
  product_id INT NOT NULL,
  content_hash CHAR(64) NULL,
  synced_at DATETIME NULL,
  last_error VARCHAR(100) NULL,
  check_status VARCHAR(16) NULL,
  checked_at DATETIME NULL,
  PRIMARY KEY (connection_id, product_id),
  KEY idx_n_franchise_catalog_state_product (product_id),
  CONSTRAINT fk_n_franchise_catalog_state_connection FOREIGN KEY (connection_id) REFERENCES n_franchise_connection (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'franchise.auto_push', '0', '0', 'bool', NULL,
    'Katalog sieci franczyzowych : wyślij produkt po zapisie w ERP do każdej aktywnej sieci (0 = tylko ręcznie z listy produktów ; działa tylko przy włączonych wysyłkach automatycznych)',
    'Catalogue des réseaux franchisés : envoyer le produit après son enregistrement dans l''ERP à chaque réseau actif (0 = seulement à la main depuis la liste des produits ; suppose les envois automatiques activés)'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'franchise.auto_push');
