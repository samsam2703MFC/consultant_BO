-- Język klienta wybrany w oryginalnym ERP (customer.communication_language, dodana tam 16.12.2026) → nasza kolumna
-- communication_lang (060). Bez tego klient polski czy holenderski dostałby po przejściu dokumenty i e-maile po francusku.
--  - tylko nasza kolumna jest zapisywana, tylko wartości pl, fr, nl, en ; kolumna oryginału bez zmian ;
--  - język wybrany ręcznie u nas zostaje : przepisujemy tylko tam, gdzie jest jeszcze wartość początkowa (« fr » albo
--    ta wyliczona w migracji 060 ze starego języka dokumentów i kraju) ;
--  - bez kolumny oryginału (serwer online) : bez skutku. Można powtórzyć, np. w dniu przejścia (deploy/SERVEUR_LOCAL.md).

SET @client_lang_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customer' AND COLUMN_NAME='communication_language')=1,
 'UPDATE customer SET communication_lang = communication_language
  WHERE communication_language IN (''pl'',''fr'',''nl'',''en'')
    AND (communication_lang = ''fr'' OR communication_lang = CASE
        WHEN default_document_lang = 2 THEN ''fr''
        WHEN id_country = 2 OR fac_country LIKE ''Belg%'' THEN ''fr''
        ELSE ''pl'' END)', 'DO 0');
PREPARE client_lang FROM @client_lang_sql;
EXECUTE client_lang;
DEALLOCATE PREPARE client_lang;
