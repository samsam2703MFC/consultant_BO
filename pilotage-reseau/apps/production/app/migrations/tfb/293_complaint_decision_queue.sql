-- File durable des décisions de réclamation vers les boutiques (repris de ProductionApp :
-- migration_proposals/2026_10_27_complaint_delivery.sql, contrat 3) :
--  - complaint_delivery_control : une ligne par réclamation dont les décisions passent par la file (outbox, complaint.update).
--    latest_job_id = envoi de la décision en cours, delivered_job_id = dernier envoi confirmé par la boutique ; mode « queued »
--    ou « paused ». Même nom et mêmes colonnes que l'ERP d'origine exprès : la base du serveur peut déjà en contenir, et une
--    réclamation entrée dans la file ne doit plus jamais repartir en envoi direct. Aucune ligne n'est ajoutée ici ;
--  - n_prod_param complaints.shop_queue (0) : à 1, chaque nouvelle décision est enregistrée avec son envoi et part toute
--    seule, avec reprises. À 0 : envoi direct, comme avant. À activer seulement quand l'API des boutiques accepte le contrat 3.
-- Ajout seulement, sans effet au second passage.

CREATE TABLE IF NOT EXISTS complaint_delivery_control (
    complaint_id INT NOT NULL PRIMARY KEY,
    mode VARCHAR(16) NOT NULL DEFAULT 'paused',
    latest_job_id BIGINT NULL,
    delivered_job_id BIGINT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_complaint_delivery_mode (mode, latest_job_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Réglage : Ustawienia › Parametry (bornes dans ParamRules).
INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'complaints.shop_queue', '0', '0', 'bool', NULL,
    'Decyzje reklamacji → sklep : 1 = decyzja czeka w kolejce i wysyła się sama, z ponowieniami, gdy sklep nie odpowiada ; 0 = wysyłka od razu, jak dotąd (włącz dopiero, gdy sklepy obsługują kolejkę, kontrakt 3)',
    'Décisions de réclamation → boutique : 1 = la décision attend en file et part seule, avec reprises, si la boutique ne répond pas ; 0 = envoi immédiat, comme avant (à activer seulement quand les boutiques gèrent la file, contrat 3)'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'complaints.shop_queue');
