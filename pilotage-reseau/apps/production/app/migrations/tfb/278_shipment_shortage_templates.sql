-- Przeprosiny za braki w dostawie (Wyślij dzień, krok 2 : « E-mail z przeprosinami ») : domyślne szablony fr / nl / pl / en.
-- Lista braków w języku szablonu : {{ shortage.lines_fr }} … ; wysyłka z konta Logistyka, bez załącznika, tylko po kliknięciu.
-- Szablony można potem zmienić w Komunikacja › Szablony. Migracja do ponownego uruchomienia (WHERE NOT EXISTS).

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'shipment_shortage', 'fr', 'Excuses : produits manquants', 'Votre livraison du {{ shipping.date }} — produits manquants',
'Bonjour {{ client.contact_name }},\n\nNous vous prions de nous excuser : votre livraison du {{ shipping.date }} est incomplète. Les produits suivants n''ont pas pu être chargés :\n\n{{ shortage.lines_fr }}\n\nNous revenons vers vous rapidement pour convenir de la suite (livraison avec votre prochaine commande ou avoir).\n\nAvec toutes nos excuses pour ce désagrément,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'shipment_shortage' AND language_code = 'fr' AND is_default = 1);

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'shipment_shortage', 'nl', 'Excuses: ontbrekende producten', 'Uw levering van {{ shipping.date }} — ontbrekende producten',
'Beste {{ client.contact_name }},\n\nOnze excuses: uw levering van {{ shipping.date }} is onvolledig. De volgende producten konden niet worden geladen:\n\n{{ shortage.lines_nl }}\n\nWij nemen spoedig contact met u op om het vervolg af te spreken (levering met uw volgende bestelling of een creditnota).\n\nOnze excuses voor het ongemak.\n\nMet vriendelijke groeten,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'shipment_shortage' AND language_code = 'nl' AND is_default = 1);

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'shipment_shortage', 'pl', 'Przeprosiny: brakujące produkty', 'Dostawa z dnia {{ shipping.date }} — brakujące produkty',
'Dzień dobry {{ client.contact_name }},\n\nPrzepraszamy – dostawa z dnia {{ shipping.date }} jest niekompletna. Następujące produkty nie zostały załadowane:\n\n{{ shortage.lines_pl }}\n\nWkrótce skontaktujemy się z Państwem w celu ustalenia dalszych kroków (dostawa z następnym zamówieniem lub korekta faktury).\n\nPrzepraszamy za niedogodności.\n\nZ poważaniem,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'shipment_shortage' AND language_code = 'pl' AND is_default = 1);

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'shipment_shortage', 'en', 'Apologies: missing products', 'Your delivery of {{ shipping.date }} — missing products',
'Dear {{ client.contact_name }},\n\nPlease accept our apologies: your delivery of {{ shipping.date }} is incomplete. The following products could not be loaded:\n\n{{ shortage.lines_en }}\n\nWe will contact you shortly to agree on the next step (delivery with your next order or a credit note).\n\nWe apologise for the inconvenience.\n\nKind regards,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'shipment_shortage' AND language_code = 'en' AND is_default = 1);
