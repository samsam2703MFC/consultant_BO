-- E-mail « Wysyłka zamówienia » avec le WZ pour les clients hors réseau (repris de ProductionApp :
-- migration_proposals/2026_12_16_shipment_email.sql, ShipmentMailService) : un message par WDT et client, mis en file
-- (communication_message, type shipment_notice) par Wyślij dzień et envoyé par le worker existant.
--  - Langue du client : la colonne existante customer.communication_lang (migration 060, pl / fr / nl / en, défaut fr).
--    La colonne communication_language de l'ERP d'origine n'est donc PAS ajoutée ; le formulaire client la propose déjà.
--  - Modèles par défaut pl / en / fr / nl, ajoutés seulement s'il n'y a pas déjà un modèle par défaut du même type et
--    de la même langue (comme 278) : un modèle modifié dans Komunikacja › Szablony n'est jamais écrasé.
--    Variables : document.number (numéro du WZ), shipment.date (jour de l'expédition, jj.mm.aaaa), client.contact_name
--    (contact, sinon nom du client), client.company, company.name (expéditeur du WZ), today.date.
--  - Index (id_wdt, message_type) : recherche du message d'un WDT (un seul par WDT et client), contrôlé dans
--    information_schema avant création.
-- Rejouable : rien n'est supprimé ni modifié.

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'shipment_notice', 'pl', 'Wysyłka zamówienia (WZ) — PL', 'Państwa zamówienie zostało wysłane – {{ document.number }}',
'Dzień dobry {{ client.contact_name }},\n\nInformujemy, że Państwa zamówienie wyjechało z naszej pracowni w dniu {{ shipment.date }}.\n\nW załączniku przesyłamy dokument WZ {{ document.number }} z wykazem wysłanych produktów. Prosimy o sprawdzenie towaru przy odbiorze i niezwłoczne zgłoszenie ewentualnych rozbieżności z podaniem numeru tego dokumentu.\n\nDziękujemy za zaufanie.\n\nZ poważaniem,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'shipment_notice' AND language_code = 'pl' AND is_default = 1);

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'shipment_notice', 'en', 'Wysyłka zamówienia (WZ) — EN', 'Your order has been shipped – {{ document.number }}',
'Dear {{ client.contact_name }},\n\nWe are pleased to inform you that your order left our workshop on {{ shipment.date }}.\n\nPlease find attached delivery note {{ document.number }}, listing the products shipped. We kindly ask you to check the goods on receipt and to let us know of any discrepancy as soon as possible, quoting this document number.\n\nThank you for your trust.\n\nKind regards,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'shipment_notice' AND language_code = 'en' AND is_default = 1);

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'shipment_notice', 'fr', 'Wysyłka zamówienia (WZ) — FR', 'Votre commande a été expédiée – {{ document.number }}',
'Bonjour {{ client.contact_name }},\n\nNous vous informons que votre commande a quitté notre atelier le {{ shipment.date }}.\n\nVous trouverez en pièce jointe le bon de livraison {{ document.number }}, qui détaille les produits expédiés. Nous vous remercions de vérifier la marchandise à réception et de nous signaler toute différence dans les meilleurs délais, en rappelant le numéro de ce document.\n\nNous vous remercions de votre confiance.\n\nCordialement,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'shipment_notice' AND language_code = 'fr' AND is_default = 1);

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'shipment_notice', 'nl', 'Wysyłka zamówienia (WZ) — NL', 'Uw bestelling is verzonden – {{ document.number }}',
'Beste {{ client.contact_name }},\n\nWij laten u weten dat uw bestelling op {{ shipment.date }} ons atelier heeft verlaten.\n\nIn de bijlage vindt u de leveringsbon {{ document.number }} met de verzonden producten. Wij vragen u de goederen bij ontvangst te controleren en eventuele verschillen zo spoedig mogelijk te melden, met vermelding van het nummer van dit document.\n\nHartelijk dank voor uw vertrouwen.\n\nMet vriendelijke groeten,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'shipment_notice' AND language_code = 'nl' AND is_default = 1);

-- communication_message : message « shipment_notice » d'un WDT (index de l'ERP d'origine, même nom).
SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'communication_message');
SET @cols := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'communication_message' AND COLUMN_NAME IN ('id_wdt', 'message_type'));
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'communication_message' AND INDEX_NAME = 'idx_shipment_notice');
SET @sql := IF(@t = 1 AND @cols = 2 AND @idx = 0, 'ALTER TABLE communication_message ADD INDEX idx_shipment_notice (id_wdt, message_type)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
