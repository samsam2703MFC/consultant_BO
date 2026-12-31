-- Prawa stanowisk przy wywołaniach w tle (/ajax/…) : parametr (na start tylko zapis) i dziennik wywołań bez prawa.
-- Tylko tabele n_ : dozwolone w cohabitation. Rejouable. Nie zmienia nikomu dostępu.

CREATE TABLE IF NOT EXISTS n_access_refusal (
  id BIGINT NOT NULL AUTO_INCREMENT,
  id_user INT NOT NULL,
  method VARCHAR(8) NOT NULL,
  address VARCHAR(160) NOT NULL COMMENT 'adres bez numerów, np. /ajax/client-orders/{id}/stage',
  needed_right VARCHAR(160) NOT NULL COMMENT 'prawo, które by wystarczyło',
  blocked TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = ostatnie wywołanie odrzucone (block), 0 = tylko zapisane (log)',
  hits INT NOT NULL DEFAULT 1,
  first_at DATETIME NOT NULL,
  last_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_n_access_refusal (id_user, method, address),
  KEY idx_n_access_refusal_last (last_at),
  CONSTRAINT fk_n_access_refusal_user FOREIGN KEY (id_user) REFERENCES user (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'access.ajax_check', 'log', 'log', 'string', NULL,
    'Czynności na stronach bez prawa do strony : off = bez sprawdzania, log = działają, a brak prawa jest zapisany (Uprawnienia i menu › Wywołania bez prawa), block = odmowa. Najpierw sprawdź listę, potem ustaw block',
    'Actions des pages sans droit à la page : off = pas de contrôle, log = elles passent et le droit manquant est noté (Uprawnienia i menu), block = refus. Lire la liste avant de passer à block'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'access.ajax_check');
