-- Facture d'achat en devise et entrée en stock (lot « argent ») :
--   - fx_rate / fx_rate_date / fx_table_no : cours moyen NBP (table A, zł pour 1 unité) du dernier jour ouvré AVANT la date de la
--     facture, écrit par App\Services\Workshop\Supply\InvoiceFx. Les lignes restent dans la devise du document ; les prix des
--     matières, les entrées en stock et les comparaisons sont en zł (montant × fx_rate). NULL = PLN, ou cours inconnu (blocage).
--   - stock_at : moment où les quantités de CETTE facture sont entrées en stock. Une facture acceptée ou avec stock_at couvre ses
--     quantités sur la commande liée ; la suivante n'en déduit plus rien.
-- Factures déjà traitées en devise : cours repris de n_fx_rate quand il y est (colonnes nouvelles seulement — prix, statuts et
-- stocks déjà enregistrés ne changent pas).
-- Rejouable : ADD COLUMN IF NOT EXISTS, UPDATE limité aux cours encore vides.

ALTER TABLE n_inv
    ADD COLUMN IF NOT EXISTS fx_rate DECIMAL(14,8) NULL COMMENT 'kurs średni NBP : zł za 1 jednostkę waluty faktury ; NULL = PLN albo brak kursu',
    ADD COLUMN IF NOT EXISTS fx_rate_date DATE NULL COMMENT 'dzień tabeli NBP (ostatni roboczy przed datą faktury)',
    ADD COLUMN IF NOT EXISTS fx_table_no VARCHAR(32) NULL COMMENT 'numer tabeli NBP',
    ADD COLUMN IF NOT EXISTS stock_at DATETIME NULL COMMENT 'ilości z tej faktury przyjęte na stan';

UPDATE n_inv i
  JOIN n_fx_rate r ON r.currency = i.currency
   AND r.rate_date = (SELECT MAX(x.rate_date) FROM n_fx_rate x WHERE x.currency = i.currency AND x.rate_date < i.issue_date AND x.rate_date >= i.issue_date - INTERVAL 14 DAY)
   SET i.fx_rate = r.mid, i.fx_rate_date = r.rate_date, i.fx_table_no = r.table_no
 WHERE i.fx_rate IS NULL AND i.issue_date IS NOT NULL AND i.status <> 'open' AND i.currency <> 'PLN';
