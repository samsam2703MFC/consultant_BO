-- Płatności dnia : une ligne par versement (avant : une seule ligne par proforma, le deuxième versement écrasait le premier).
--  - l'index unique sur la proforma devient un index simple ;
--  - cancelled_at / cancelled_by : « Cofnij wpłatę », la ligne reste et ne compte plus ;
--  - request_key : clé d'un envoi de l'écran, le même envoi reçu deux fois n'écrit qu'un versement.
-- Les lignes existantes ne changent pas. Une proforma déjà « paid » le reste. Ajouts seulement, rejouable.

ALTER TABLE n_proforma_payment
  ADD COLUMN IF NOT EXISTS cancelled_at DATETIME NULL COMMENT 'wpłata cofnięta : nie liczy się',
  ADD COLUMN IF NOT EXISTS cancelled_by INT NULL,
  ADD COLUMN IF NOT EXISTS request_key VARCHAR(40) NULL COMMENT 'klucz wysłania ekranu (podwójne kliknięcie)';

ALTER TABLE n_proforma_payment ADD INDEX IF NOT EXISTS idx_proforma_payment_proforma (id_proforma);
ALTER TABLE n_proforma_payment DROP INDEX IF EXISTS uq_proforma_payment;
ALTER TABLE n_proforma_payment ADD UNIQUE INDEX IF NOT EXISTS uq_proforma_payment_request (request_key, id_proforma);
