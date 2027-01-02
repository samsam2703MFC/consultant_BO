-- Kontrola fakturowania palet : czy paleta zostala zafakturowana, komu i czy nie ma duplikatow.
--
-- Lancuch danych :
--   palets_delivery          jeden wiersz na palete w dostawie (id_palet, klient, data, status)
--   carton_pallet_connection kartony na palecie
--   document_wdt_product     pozycje WDT, powiazane z paleta przez id_palette
--   document_wdt             naglowek WDT (numer, klient, daty, waluta)
--   ksef_submission          wysylka WDT do KSeF (0 albo 1 na WDT)
--
-- Wiazaniem jest document_wdt_product.id_palette ; tekst document_wdt.palette_nums to tylko
-- opis drukowany na PDF. Wartosc netto liczymy jako SUM(quantity * price_carton), tak jak
-- analizy sprzedazy — document_wdt.total_net jest polem starym (legacy).
--
-- Zrodlo duplikatow : WDTRepository::insertSelectForStandardShipping wybiera palety po
-- id_customer i DATE(delivery_date), bez filtra statusu — druga wysylka tego samego dnia
-- fakturuje te same palety po raz drugi.
--
-- Statusy palets_delivery w kodzie : 1 = w toku, 2 = gotowa bez dokumentu,
-- 3 = dokument wystawiony (ShippingService::insertNewShipping).
--
-- Widoki (prefiks n_, jak pozostale obiekty dodane w rozwoju) sa warunkowe i rejouable.

-- ---------------------------------------------------------------------------
-- 1. Szczegol : jeden wiersz na pare (paleta, WDT)
-- ---------------------------------------------------------------------------
CREATE OR REPLACE VIEW `n_v_pallet_invoice_link` AS
SELECT
    wdt_lines.id_palet                                AS id_palet,
    wdt_lines.id_document_wdt                         AS id_document_wdt,
    dw.doc_num                                        AS doc_num,
    dw.id_customer                                    AS invoiced_customer_id,
    cust.company                                      AS invoiced_customer_name,
    dw.established_date                               AS established_date,
    dw.invoiced_date                                  AS invoiced_date,
    dw.shipping_date                                  AS shipping_date,
    dw.currency                                       AS currency,
    wdt_lines.line_count                              AS line_count,
    wdt_lines.invoiced_carton_quantity                AS invoiced_carton_quantity,
    wdt_lines.invoiced_value_net                      AS invoiced_value_net,
    ks.status                                         AS ksef_status,
    ks.ksef_number                                    AS ksef_number,
    (SELECT COUNT(*)
       FROM palets_delivery pd
      WHERE pd.id_palet = wdt_lines.id_palet)         AS pallet_row_count,
    EXISTS (SELECT 1
              FROM palets_delivery pd
             WHERE pd.id_palet = wdt_lines.id_palet
               AND pd.id_customer = dw.id_customer)   AS customer_matches_pallet
FROM (
    SELECT
        dwp.id_palette                        AS id_palet,
        dwp.id_document_wdt                   AS id_document_wdt,
        COUNT(*)                              AS line_count,
        SUM(dwp.quantity)                     AS invoiced_carton_quantity,
        SUM(dwp.quantity * dwp.price_carton)  AS invoiced_value_net
    FROM document_wdt_product dwp
    WHERE dwp.id_palette IS NOT NULL
    GROUP BY dwp.id_palette, dwp.id_document_wdt
) wdt_lines
INNER JOIN document_wdt dw    ON dw.id = wdt_lines.id_document_wdt
LEFT JOIN  customer cust      ON cust.id = dw.id_customer
LEFT JOIN  ksef_submission ks ON ks.id_document_wdt = dw.id;

-- ---------------------------------------------------------------------------
-- 2. Synteza : jeden wiersz na palete, zafakturowana albo nie
-- ---------------------------------------------------------------------------
CREATE OR REPLACE VIEW `n_v_pallet_invoicing` AS
SELECT
    pallet_keys.id_palet                                        AS id_palet,

    -- strona dostawy
    COALESCE(pal.pallet_row_count, 0)                           AS pallet_row_count,
    COALESCE(pal.pallet_customer_count, 0)                      AS pallet_customer_count,
    pal.pallet_customer_ids                                     AS pallet_customer_ids,
    pal.pallet_customer_names                                   AS pallet_customer_names,
    pal.first_delivery_date                                     AS first_delivery_date,
    pal.last_delivery_date                                      AS last_delivery_date,
    COALESCE(pal.delivery_date_count, 0)                        AS delivery_date_count,
    pal.pallet_statuses                                         AS pallet_statuses,
    (SELECT COUNT(*)
       FROM carton_pallet_connection cpc
      WHERE cpc.id_palet = pallet_keys.id_palet)                AS carton_count,

    -- strona fakturowania
    COALESCE(inv.invoice_count, 0)                              AS invoice_count,
    inv.invoice_ids                                             AS invoice_ids,
    inv.invoice_doc_nums                                        AS invoice_doc_nums,
    inv.invoiced_customer_ids                                   AS invoiced_customer_ids,
    inv.invoiced_customer_names                                 AS invoiced_customer_names,
    inv.currencies                                              AS currencies,
    inv.first_invoiced_date                                     AS first_invoiced_date,
    inv.last_invoiced_date                                      AS last_invoiced_date,
    COALESCE(inv.invoiced_carton_quantity, 0)                   AS invoiced_carton_quantity,
    COALESCE(inv.invoiced_value_net, 0)                         AS invoiced_value_net,
    inv.ksef_statuses                                           AS ksef_statuses,

    -- Roznica kartonow : tylko gdy paleta jest zafakturowana dokladnie raz. Informacyjna
    -- (kartony dodane albo zdjete pozniej ja zmieniaja) — nie ustawia has_anomaly.
    CASE WHEN COALESCE(inv.invoice_count, 0) = 1
         THEN (SELECT COUNT(*)
                 FROM carton_pallet_connection cpc
                WHERE cpc.id_palet = pallet_keys.id_palet) - inv.invoiced_carton_quantity
    END                                                         AS carton_quantity_diff,

    CASE WHEN COALESCE(inv.invoice_count, 0) > 0 THEN 1 ELSE 0 END AS is_invoiced,

    CASE
        WHEN COALESCE(inv.invoice_count, 0) = 0 THEN 'NOT_INVOICED'
        WHEN inv.invoice_count = 1               THEN 'INVOICED'
        ELSE 'DUPLICATE_INVOICE'
    END                                                         AS invoice_status,

    -- anomalie, lista po przecinku (NULL gdy wszystko sie zgadza)
    NULLIF(CONCAT_WS(',',
        CASE WHEN COALESCE(inv.invoice_count, 0) > 1
             THEN 'DUPLICATE_INVOICE' END,
        CASE WHEN COALESCE(pal.pallet_row_count, 0) > 1
             THEN 'DUPLICATE_PALLET_ROW' END,
        CASE WHEN COALESCE(pal.pallet_row_count, 0) = 0
             THEN 'UNKNOWN_PALLET' END,
        CASE WHEN COALESCE(pal.pallet_row_count, 0) > 0 AND COALESCE(inv.mismatched_invoice_count, 0) > 0
             THEN 'CUSTOMER_MISMATCH' END,
        CASE WHEN COALESCE(pal.pallet_customer_count, 0) > 1
             THEN 'MULTI_CUSTOMER' END,
        CASE WHEN COALESCE(pal.delivery_date_count, 0) > 1
             THEN 'MULTI_DATE' END,
        CASE WHEN COALESCE(pal.max_status, 0) >= 3 AND COALESCE(inv.invoice_count, 0) = 0
             THEN 'SHIPPED_NOT_INVOICED' END
    ), '')                                                      AS anomalies,

    CASE WHEN COALESCE(inv.invoice_count, 0) > 1
           OR COALESCE(pal.pallet_row_count, 0) <> 1
           OR (COALESCE(pal.pallet_row_count, 0) > 0 AND COALESCE(inv.mismatched_invoice_count, 0) > 0)
           OR COALESCE(pal.pallet_customer_count, 0) > 1
           OR COALESCE(pal.delivery_date_count, 0) > 1
           OR (COALESCE(pal.max_status, 0) >= 3 AND COALESCE(inv.invoice_count, 0) = 0)
         THEN 1 ELSE 0 END                                      AS has_anomaly

FROM (
    SELECT pd.id_palet AS id_palet FROM palets_delivery pd GROUP BY pd.id_palet
    UNION
    SELECT dwp.id_palette FROM document_wdt_product dwp
     WHERE dwp.id_palette IS NOT NULL GROUP BY dwp.id_palette
) pallet_keys

LEFT JOIN (
    SELECT
        pd.id_palet                                                AS id_palet,
        COUNT(*)                                                   AS pallet_row_count,
        COUNT(DISTINCT pd.id_customer)                             AS pallet_customer_count,
        GROUP_CONCAT(DISTINCT pd.id_customer ORDER BY pd.id_customer SEPARATOR ', ') AS pallet_customer_ids,
        GROUP_CONCAT(DISTINCT cust.company ORDER BY cust.company SEPARATOR ', ')     AS pallet_customer_names,
        MIN(DATE(pd.delivery_date))                                AS first_delivery_date,
        MAX(DATE(pd.delivery_date))                                AS last_delivery_date,
        COUNT(DISTINCT DATE(pd.delivery_date))                     AS delivery_date_count,
        GROUP_CONCAT(DISTINCT pd.status ORDER BY pd.status SEPARATOR ', ') AS pallet_statuses,
        MAX(pd.status)                                             AS max_status
    FROM palets_delivery pd
    LEFT JOIN customer cust ON cust.id = pd.id_customer
    GROUP BY pd.id_palet
) pal ON pal.id_palet = pallet_keys.id_palet

LEFT JOIN (
    SELECT
        pil.id_palet                                               AS id_palet,
        COUNT(*)                                                   AS invoice_count,
        GROUP_CONCAT(pil.id_document_wdt ORDER BY pil.id_document_wdt SEPARATOR ', ') AS invoice_ids,
        GROUP_CONCAT(pil.doc_num ORDER BY pil.id_document_wdt SEPARATOR ', ')         AS invoice_doc_nums,
        GROUP_CONCAT(DISTINCT pil.invoiced_customer_id ORDER BY pil.invoiced_customer_id SEPARATOR ', ') AS invoiced_customer_ids,
        GROUP_CONCAT(DISTINCT pil.invoiced_customer_name ORDER BY pil.invoiced_customer_name SEPARATOR ', ') AS invoiced_customer_names,
        GROUP_CONCAT(DISTINCT pil.currency SEPARATOR ', ')         AS currencies,
        MIN(pil.invoiced_date)                                     AS first_invoiced_date,
        MAX(pil.invoiced_date)                                     AS last_invoiced_date,
        SUM(pil.invoiced_carton_quantity)                          AS invoiced_carton_quantity,
        SUM(pil.invoiced_value_net)                                AS invoiced_value_net,
        GROUP_CONCAT(DISTINCT COALESCE(pil.ksef_status, 'none') SEPARATOR ', ') AS ksef_statuses,
        SUM(CASE WHEN pil.customer_matches_pallet = 0 THEN 1 ELSE 0 END) AS mismatched_invoice_count
    FROM n_v_pallet_invoice_link pil
    GROUP BY pil.id_palet
) inv ON inv.id_palet = pallet_keys.id_palet;

-- ---------------------------------------------------------------------------
-- 3. Kontrola : tylko palety do sprawdzenia
-- ---------------------------------------------------------------------------
CREATE OR REPLACE VIEW `n_v_pallet_invoicing_anomaly` AS
SELECT *
FROM n_v_pallet_invoicing
WHERE has_anomaly = 1;

-- ---------------------------------------------------------------------------
-- 4. Prawo do strony : Finanse (ADMINISTRACJA — wystawia i kontroluje faktury) oraz Logistyka
--    (stad biora sie duplikaty : druga wysylka tego samego dnia). Administrator widzi wszystko.
--    Rejouable : INSERT IGNORE na kluczu (id_position, page_key).
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO n_page_access (id_position, page_key)
SELECT p.id, 'pallet_invoicing' FROM n_position p WHERE p.code = 'ADMINISTRACJA';

INSERT IGNORE INTO n_page_access (id_position, page_key)
SELECT p.id, 'pallet_invoicing' FROM n_position p WHERE p.code = 'LOGISTYKA';

-- ---------------------------------------------------------------------------
-- Uzycie
-- ---------------------------------------------------------------------------
-- Jedna paleta (zafakturowana ? komu ? duplikat ?) :
--   SELECT * FROM n_v_pallet_invoicing WHERE id_palet = 12345;
-- Szczegol faktura po fakturze :
--   SELECT * FROM n_v_pallet_invoice_link WHERE id_palet = 12345;
-- Wszystkie palety do sprawdzenia :
--   SELECT * FROM n_v_pallet_invoicing_anomaly ORDER BY last_delivery_date DESC;
--
-- Kody kolumny anomalies :
--   DUPLICATE_INVOICE     paleta na kilku WDT
--   DUPLICATE_PALLET_ROW  kilka wierszy palets_delivery dla tego samego id_palet
--   UNKNOWN_PALLET        paleta zafakturowana, ale brak jej w palets_delivery
--   CUSTOMER_MISMATCH     zafakturowana innemu klientowi niz klient dostawy
--   MULTI_CUSTOMER        ten sam id_palet u kilku klientow
--   MULTI_DATE            ten sam id_palet na kilku datach dostawy
--   SHIPPED_NOT_INVOICED  status >= 3 (dokument wystawiony), a zadnej pozycji WDT
--
-- Indeksy warte sprawdzenia (SHOW INDEX) jesli widoki beda wolne na produkcji :
--   document_wdt_product (id_palette), palets_delivery (id_palet), carton_pallet_connection (id_palet)
