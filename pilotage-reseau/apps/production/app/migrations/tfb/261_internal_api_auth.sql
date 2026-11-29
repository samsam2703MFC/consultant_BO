-- [447] API interne (/api/internal/v1 : commandes, picking lists, listes de production), utilisée par l'application
-- Windows de production avec un Device ID et une clé (Ustawienia › Urządzenia API). Le contrôle était coupé depuis le code
-- d'origine. Décision du 29.11.2026 : journal d'abord — chaque appel sans clé valable est noté (n_api_unauth_call, affiché
-- dans Urządzenia API) mais accepté tant que api.internal_auth_enforce = 0 ; à 1, il est refusé (401 / 403).
-- Rejouable.

INSERT IGNORE INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr) VALUES
('api.internal_auth_enforce', '0', '0', 'bool', NULL,
 'Wewnętrzne API (aplikacja produkcyjna Windows) : wymagaj Device ID i klucza z « Urządzenia API » (0 = tylko zapis wywołań bez klucza, 1 = odrzucenie)',
 'API interne (application Windows de production) : exiger le Device ID et la clé de « Urządzenia API » (0 = appels sans clé seulement notés, 1 = refusés)');

CREATE TABLE IF NOT EXISTS n_api_unauth_call (
    id        BIGINT NOT NULL AUTO_INCREMENT,
    day       DATE NOT NULL,
    path      VARCHAR(120) NOT NULL,
    ip        VARCHAR(45) NOT NULL DEFAULT '',
    reason    VARCHAR(40) NOT NULL,
    calls     INT NOT NULL DEFAULT 1,
    refused   TINYINT(1) NOT NULL DEFAULT 0,
    first_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_n_api_unauth_call (day, path, ip, reason, refused),
    KEY idx_n_api_unauth_call_last (last_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
