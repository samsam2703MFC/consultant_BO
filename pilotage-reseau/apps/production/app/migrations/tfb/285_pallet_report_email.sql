-- Raport roczny palet dla klienta (Kontrola fakturowania palet → « Raport roczny ») : domyslne szablony fr / nl / pl / en.
-- Wiadomosc jest wysylana recznie, z konta Finanse, z PDF raportu w zalaczniku (liczby w tresci pochodza z tego
-- samego raportu co zalacznik). Szablony mozna potem zmienic w Komunikacja › Szablony.
-- Migracja do ponownego uruchomienia (WHERE NOT EXISTS).

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'pallet_report', 'fr', 'Rapport annuel des palettes', 'Vos palettes {{ report.year }} — rapport et factures',
'Bonjour {{ client.contact_name }},\n\nVous trouverez en pièce jointe le rapport de vos palettes pour {{ report.year }} : pour chaque palette, la date de livraison, la facture WDT correspondante et la valeur nette.\n\nPalettes de l''année : {{ report.pallet_count }}\nPalettes facturées : {{ report.invoiced_count }} ({{ report.value_net }})\nPalettes facturées plusieurs fois : {{ report.duplicate_count }}\n\nSi une palette apparaît sur plusieurs factures, nous émettrons une note de crédit — répondez simplement à ce message.\n\nBien cordialement,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'pallet_report' AND language_code = 'fr' AND is_default = 1);

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'pallet_report', 'nl', 'Jaarrapport pallets', 'Uw pallets {{ report.year }} — rapport en facturen',
'Beste {{ client.contact_name }},\n\nIn bijlage vindt u het rapport van uw pallets voor {{ report.year }}: per pallet de leverdatum, de bijbehorende WDT-factuur en de nettowaarde.\n\nPallets van het jaar: {{ report.pallet_count }}\nGefactureerde pallets: {{ report.invoiced_count }} ({{ report.value_net }})\nMeermaals gefactureerde pallets: {{ report.duplicate_count }}\n\nStaat een pallet op meerdere facturen, dan maken wij een creditnota op — antwoord gerust op dit bericht.\n\nMet vriendelijke groeten,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'pallet_report' AND language_code = 'nl' AND is_default = 1);

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'pallet_report', 'pl', 'Roczny raport palet', 'Palety {{ report.year }} — raport i faktury',
'Dzień dobry {{ client.contact_name }},\n\nW załączeniu przesyłamy raport Państwa palet za {{ report.year }} : dla każdej palety data dostawy, odpowiadająca faktura WDT i wartość netto.\n\nPalety w roku : {{ report.pallet_count }}\nPalety zafakturowane : {{ report.invoiced_count }} ({{ report.value_net }})\nPalety na kilku fakturach : {{ report.duplicate_count }}\n\nJeśli paleta znalazła się na kilku fakturach, wystawimy korektę — wystarczy odpowiedzieć na tę wiadomość.\n\nZ poważaniem,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'pallet_report' AND language_code = 'pl' AND is_default = 1);

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'pallet_report', 'en', 'Yearly pallet report', 'Your pallets {{ report.year }} — report and invoices',
'Dear {{ client.contact_name }},\n\nPlease find attached the report of your pallets for {{ report.year }}: for each pallet, the delivery date, the matching WDT invoice and the net value.\n\nPallets in the year: {{ report.pallet_count }}\nInvoiced pallets: {{ report.invoiced_count }} ({{ report.value_net }})\nPallets invoiced more than once: {{ report.duplicate_count }}\n\nIf a pallet appears on several invoices, we will issue a credit note — simply reply to this message.\n\nKind regards,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'pallet_report' AND language_code = 'en' AND is_default = 1);
