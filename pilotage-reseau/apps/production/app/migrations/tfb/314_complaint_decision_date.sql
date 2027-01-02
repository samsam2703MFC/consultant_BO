-- Décision d'une réclamation (repris de ProductionApp : migration_proposals/2026_11_30_complaint_accepted_at.sql, même colonne) :
--  - complaint.accepted_at : date réelle de l'acceptation, écrite une fois dans la transaction de la décision
--    (ComplaintService::update). acceptance_timestamp n'est que la date d'arrivée dans l'ERP (DEFAULT CURRENT_TIMESTAMP) ;
--    pour un refus, la date de décision est closed_on, déjà écrite. Les réclamations acceptées avant restent NULL : ni
--    closed_on, ni notified_at, ni la date d'arrivée ne disent quand elles l'ont été (l'écran affiche « nieznana ») ;
--  - n_prod_param complaints.shop_strict (0) : nouvelle forme du message de décision vers la boutique — clé de la boutique
--    absente du corps, et succès seulement quand elle confirme l'enregistrement. À 0 : comme aujourd'hui. À activer quand la
--    réponse réelle de l'API des boutiques aura été vérifiée.
-- complaint est une table de l'ERP d'origine : ajout d'une colonne NULL seulement, sans effet quand il l'a déjà. Rejouable.

SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint');
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint' AND COLUMN_NAME = 'accepted_at');
SET @sql := IF(@t = 1 AND @col = 0, 'ALTER TABLE complaint ADD COLUMN accepted_at DATETIME NULL', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Réglage : Ustawienia › Parametry (bornes dans ParamRules).
INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'complaints.shop_strict', '0', '0', 'bool', NULL,
    'Decyzje reklamacji → sklep : 1 = klucz sklepu nie jest wysyłany w treści, a decyzja jest « przyjęta » tylko po wyraźnym potwierdzeniu sklepu ; 0 = jak dotąd (włącz dopiero po sprawdzeniu odpowiedzi sklepu)',
    'Décisions de réclamation → boutique : 1 = la clé de la boutique n''est plus dans le corps du message et la décision n''est « acceptée » que si la boutique la confirme ; 0 = comme avant (à activer après vérification de la réponse de la boutique)'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'complaints.shop_strict');
