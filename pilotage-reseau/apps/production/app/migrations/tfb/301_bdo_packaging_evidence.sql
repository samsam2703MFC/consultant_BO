-- BDO : données complétées après l'expédition et numéro BDO de l'entreprise.
--  - shipment_packaging_item.recalculated_at : ligne de l'évidence BDO complétée après l'expédition (saisie dans la fenêtre
--    « Uzupełnij » ou recalcul depuis les données actuelles) ; NULL = calculée le jour de l'expédition. Affichée sur le PDF.
--    Les lignes existantes ne sont pas modifiées ;
--  - n_prod_param company.bdo_number : numéro BDO imprimé sur la facture WDT et sur le relevé d'emballages, jusqu'ici écrit
--    dans le code. Valeur par défaut : le même numéro. Rejouable.
-- shipment_packaging_item est une table de l'ERP d'origine : ajout d'une colonne NULL seulement.

SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shipment_packaging_item');
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shipment_packaging_item' AND COLUMN_NAME = 'recalculated_at');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE shipment_packaging_item ADD COLUMN recalculated_at DATETIME NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Réglage : Ustawienia › Parametry (9 chiffres, contrôlé dans ParamRules).
INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'company.bdo_number', '000507840', '000507840', 'string', NULL,
    'Numer BDO firmy (9 cyfr) : drukowany na fakturze WDT i na zestawieniu opakowań BDO wysyłki',
    'Numéro BDO de l''entreprise (9 chiffres) : imprimé sur la facture WDT et sur le relevé d''emballages BDO de l''expédition'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'company.bdo_number');
