-- [464] Premie zespołów, décision du 04.12.2026 : minimum et paliers fixés par la part du coût du personnel dans la vente.
-- Minimum = coût brut moyen d'un employé de production (bonus.avg_gross_cost_pln, réglage saisi, 8 000 zł) × 100
-- ÷ bonus.min_cost_pct (17,5 %), arrondi au 1 000 zł ; chaque palier a son pourcentage (n_bonus_tier.cost_pct), seuil
-- calculé de la même façon. Les seuils calculés restent dans bonus.min_per_person_pln et n_bonus_tier.from_per_person_pln
-- (tablette et calcul des primes inchangés). Rien n'est recalculé ici : seulement à l'enregistrement de la page. Rejouable.

SET @col_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_bonus_tier' AND COLUMN_NAME = 'cost_pct');
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE n_bonus_tier ADD COLUMN cost_pct DECIMAL(5,2) NULL COMMENT ''Udział kosztu pracownika w sprzedaży na osobę (%) — próg = koszt × 100 ÷ %'' AFTER amount_pln',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'bonus.avg_gross_cost_pln', '8000', '8000', 'decimal', 'PLN',
    'Premie zespołów : średni koszt brutto pracownika produkcji w miesiącu (podstawa minimum i progów)',
    'Primes d''équipe : coût brut moyen d''un employé de production par mois (base du minimum et des paliers)'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'bonus.avg_gross_cost_pln');

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'bonus.min_cost_pct', '17.5', '17.5', 'decimal', '%',
    'Premie zespołów : minimum — udział kosztu pracownika w sprzedaży na osobę (%)',
    'Primes d''équipe : minimum — part du coût de l''employé dans les ventes par personne (%)'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'bonus.min_cost_pct');
