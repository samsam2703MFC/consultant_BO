-- WZ : poids d'une pièce au gramme (0,085 kg au lieu de 0,08). final_product.weight est en grammes entiers : trois décimales
-- suffisent. La colonne est seulement élargie, les lignes existantes gardent leur valeur. Rejouable.
SET @q = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'document_wz_product' AND column_name = 'weight_unit' AND numeric_scale < 3) = 1,
  'ALTER TABLE document_wz_product MODIFY weight_unit DECIMAL(10,3) NOT NULL', 'DO 0');
PREPARE stmt FROM @q; EXECUTE stmt; DEALLOCATE PREPARE stmt;
