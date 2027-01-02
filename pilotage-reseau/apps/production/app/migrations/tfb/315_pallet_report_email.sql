-- Raport roczny palet klienta (Palety i faktury → « Wyślij e-mailem ») : domyślne szablony fr / nl / pl / en, PDF w załączniku.
-- Szablony można zmienić w Komunikacja › Szablony. Migration rejouable.
-- Une première version, déjà livrée (285_pallet_report_email), promettait au client une note de crédit pour toute palette sur
-- plusieurs factures, avant toute vérification : ces deux phrases sont remplacées, le reste d'un modèle modifié ne change pas.

UPDATE communication_template SET body_template = REPLACE(REPLACE(body_template, 'Palettes facturées plusieurs fois :', 'Palettes en vérification :'),
    'Si une palette apparaît sur plusieurs factures, nous émettrons une note de crédit — répondez simplement à ce message.',
    'Pour les palettes « En vérification », nous contrôlons les factures. Pour toute question, répondez simplement à ce message.'), version = version + 1
WHERE template_type = 'pallet_report' AND language_code = 'fr' AND (body_template LIKE '%Palettes facturées plusieurs fois :%' OR body_template LIKE '%Si une palette apparaît sur plusieurs factures, nous émettrons une note de crédit — répondez simplement à ce message.%');

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'pallet_report', 'fr', 'Rapport annuel des palettes', 'Vos palettes {{ report.year }} : rapport et factures',
'Bonjour {{ client.contact_name }},\n\nVous trouverez en pièce jointe le rapport de vos palettes pour {{ report.year }} : pour chaque palette, la date de livraison, la facture WDT et le total net.\n\nPalettes de l''année : {{ report.pallet_count }}\nPalettes facturées : {{ report.invoiced_count }} ({{ report.value_net }})\nPalettes en vérification : {{ report.duplicate_count }}\n\nPour les palettes « En vérification », nous contrôlons les factures. Pour toute question, répondez simplement à ce message.\n\nBien cordialement,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'pallet_report' AND language_code = 'fr' AND is_default = 1);

UPDATE communication_template SET body_template = REPLACE(REPLACE(body_template, 'Meermaals gefactureerde pallets:', 'Pallets die wij nakijken:'),
    'Staat een pallet op meerdere facturen, dan maken wij een creditnota op — antwoord gerust op dit bericht.',
    'Van de pallets met « Wordt nagekeken » kijken wij de facturen na. Hebt u een vraag, antwoord dan gerust op dit bericht.'), version = version + 1
WHERE template_type = 'pallet_report' AND language_code = 'nl' AND (body_template LIKE '%Meermaals gefactureerde pallets:%' OR body_template LIKE '%Staat een pallet op meerdere facturen, dan maken wij een creditnota op — antwoord gerust op dit bericht.%');

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'pallet_report', 'nl', 'Jaarrapport pallets', 'Uw pallets {{ report.year }}: rapport en facturen',
'Beste {{ client.contact_name }},\n\nIn bijlage vindt u het rapport van uw pallets voor {{ report.year }}: per pallet de leveringsdatum, de WDT-factuur en het totaal netto.\n\nPallets van het jaar: {{ report.pallet_count }}\nGefactureerde pallets: {{ report.invoiced_count }} ({{ report.value_net }})\nPallets die wij nakijken: {{ report.duplicate_count }}\n\nVan de pallets met « Wordt nagekeken » kijken wij de facturen na. Hebt u een vraag, antwoord dan gerust op dit bericht.\n\nMet vriendelijke groeten,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'pallet_report' AND language_code = 'nl' AND is_default = 1);

UPDATE communication_template SET body_template = REPLACE(REPLACE(body_template, 'Palety na kilku fakturach :', 'Sprawdzane palety :'),
    'Jeśli paleta znalazła się na kilku fakturach, wystawimy korektę — wystarczy odpowiedzieć na tę wiadomość.',
    'Faktury palet ze statusem « Sprawdzamy » są przez nas weryfikowane. W razie pytań wystarczy odpowiedzieć na tę wiadomość.'), version = version + 1
WHERE template_type = 'pallet_report' AND language_code = 'pl' AND (body_template LIKE '%Palety na kilku fakturach :%' OR body_template LIKE '%Jeśli paleta znalazła się na kilku fakturach, wystawimy korektę — wystarczy odpowiedzieć na tę wiadomość.%');

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'pallet_report', 'pl', 'Roczny raport palet', 'Palety {{ report.year }} : raport i faktury',
'Dzień dobry {{ client.contact_name }},\n\nW załączeniu przesyłamy raport Państwa palet za {{ report.year }} : dla każdej palety data dostawy, faktura WDT i wartość netto.\n\nPalety w roku : {{ report.pallet_count }}\nPalety na fakturach : {{ report.invoiced_count }} ({{ report.value_net }})\nSprawdzane palety : {{ report.duplicate_count }}\n\nFaktury palet ze statusem « Sprawdzamy » są przez nas weryfikowane. W razie pytań wystarczy odpowiedzieć na tę wiadomość.\n\nZ poważaniem,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'pallet_report' AND language_code = 'pl' AND is_default = 1);

UPDATE communication_template SET body_template = REPLACE(REPLACE(body_template, 'Pallets invoiced more than once:', 'Pallets being checked:'),
    'If a pallet appears on several invoices, we will issue a credit note — simply reply to this message.',
    'We are checking the invoices of the pallets marked « Being checked ». If you have any questions, simply reply to this message.'), version = version + 1
WHERE template_type = 'pallet_report' AND language_code = 'en' AND (body_template LIKE '%Pallets invoiced more than once:%' OR body_template LIKE '%If a pallet appears on several invoices, we will issue a credit note — simply reply to this message.%');

INSERT INTO communication_template (template_type, language_code, name, subject_template, body_template, is_default, created_by)
SELECT 'pallet_report', 'en', 'Yearly pallet report', 'Your pallets {{ report.year }}: report and invoices',
'Dear {{ client.contact_name }},\n\nPlease find attached the report of your pallets for {{ report.year }}: for each pallet, the delivery date, the WDT invoice and the net total.\n\nPallets in the year: {{ report.pallet_count }}\nInvoiced pallets: {{ report.invoiced_count }} ({{ report.value_net }})\nPallets being checked: {{ report.duplicate_count }}\n\nWe are checking the invoices of the pallets marked « Being checked ». If you have any questions, simply reply to this message.\n\nKind regards,\n{{ company.name }}', 1, 'migration'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM communication_template WHERE template_type = 'pallet_report' AND language_code = 'en' AND is_default = 1);
