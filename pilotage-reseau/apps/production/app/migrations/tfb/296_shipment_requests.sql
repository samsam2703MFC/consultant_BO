-- Wyślij dzień : une expédition ne se crée qu'une fois, et un numéro de WDT ne sert qu'une fois.
--  - n_shipment_request : une ligne par expédition créée depuis cette migration (kind = shipment : WZ, CMR, WDT ; return :
--    WZ et CMR d'une réclamation). request_key vient de l'écran : la même clé rend les documents déjà créés. pallet_ids =
--    palettes parties. price_source : card (fiche du client), shop (cennik de la boutique) ou stored (prix de la fiche
--    confirmés par la personne, la boutique n'ayant pas donné les siens : raison et produits à côté) ;
--  - n_wdt_number : numéros de WDT donnés depuis cette migration, uniques. document_wdt n'est pas touché : les doublons
--    anciens restent tels quels.
-- Pas de clé étrangère vers les tables de l'ERP d'origine. Ajouts seulement, rejouable.

CREATE TABLE IF NOT EXISTS n_shipment_request (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  request_key VARCHAR(64) NOT NULL,
  kind VARCHAR(10) NOT NULL DEFAULT 'shipment',
  id_shipment INT NOT NULL,
  id_customer INT NOT NULL,
  shipping_date DATE NOT NULL,
  pallet_ids TEXT NULL,
  price_source VARCHAR(10) NULL,
  price_reason VARCHAR(40) NULL,
  stored_price_products TEXT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_n_shipment_request_key (request_key),
  UNIQUE KEY uq_n_shipment_request_shipment (kind, id_shipment),
  KEY idx_n_shipment_request_day (id_customer, shipping_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS n_wdt_number (
  doc_num VARCHAR(64) NOT NULL PRIMARY KEY,
  id_document_wdt INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_n_wdt_number_document (id_document_wdt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
