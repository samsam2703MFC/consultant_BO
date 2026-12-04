-- [460] C-15 (maquette 2) : nouveaux produits dont seul l'ancien « Status » (test_product.id_status) est renseigné.
-- L'écran « Statusy → etapy » (Nowe produkty, droit « products ») écrit l'étape (n_dev_product.stage, comme « Zmień
-- etap ») et garde ici, dans l'historique du produit, l'ancien statut (id et nom au moment du choix) et l'étape affichée
-- avant. Le statut lui-même reste dans test_product : aucune donnée effacée. Rejouable (CREATE TABLE IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS n_dev_stage_history (
    id                 INT NOT NULL AUTO_INCREMENT,
    id_test_product    INT NOT NULL,
    stage              ENUM('idea','test1','test2','recipe','launch','launched','stopped') NOT NULL,
    previous_stage     VARCHAR(16) NULL COMMENT 'etap pokazywany przed zatwierdzeniem (wyliczony z dawnego statusu)',
    legacy_status_id   INT NULL COMMENT 'test_product.id_status w chwili zatwierdzenia',
    legacy_status_name VARCHAR(100) NULL,
    source             ENUM('status') NOT NULL DEFAULT 'status',
    id_user            INT NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_n_dev_stage_history_product (id_test_product, created_at),
    CONSTRAINT fk_n_dev_stage_history_tp FOREIGN KEY (id_test_product) REFERENCES test_product (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
