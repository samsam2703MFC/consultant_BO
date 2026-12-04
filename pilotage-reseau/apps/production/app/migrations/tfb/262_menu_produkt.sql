-- [452] Menu « Produkt » (audit UX du 04.12.2026, maquette validée) : nouvelles entrées du rail Receptury (recipes),
-- Nowe produkty (new_products), Skład i etykiety (composition), BDO i PPWR (bdo_ppwr) ; Procedury (SOP) passe sous
-- Produkt (même clé « sop »). Un poste à menu propre (n_position_menu) garde tout ce qu'il voyait :
--  - « products » → aussi recipes et new_products (recettes et nouveaux produits étaient des onglets de Produkty) ;
--  - « materials » ou « products » → aussi composition (valeurs nutritionnelles, dans Surowce i ceny jusqu'ici) ;
--  - « packaging » → aussi bdo_ppwr (BDO et PPWR étaient des onglets d'Opakowania) ;
--  - la page ouverte depuis le rail suit sa nouvelle entrée (ex. products ouvert sur /recipes → recipes).
-- Les droits ne changent pas (n_page_access suit l'adresse). Rejouable (INSERT IGNORE, UPDATE ciblés).

INSERT IGNORE INTO n_position_menu (id_position, item, open_path)
SELECT m.id_position, n.item, NULL FROM n_position_menu m
JOIN (SELECT 'recipes' AS item UNION ALL SELECT 'new_products') n
WHERE m.item = 'products';

INSERT IGNORE INTO n_position_menu (id_position, item, open_path)
SELECT DISTINCT m.id_position, 'composition', NULL FROM n_position_menu m WHERE m.item IN ('products', 'materials');

INSERT IGNORE INTO n_position_menu (id_position, item, open_path)
SELECT m.id_position, 'bdo_ppwr', NULL FROM n_position_menu m WHERE m.item = 'packaging';

-- Page d'ouverture déplacée avec son entrée.
UPDATE n_position_menu r JOIN n_position_menu p ON p.id_position = r.id_position AND p.item = 'products'
SET r.open_path = p.open_path
WHERE r.item = 'recipes' AND r.open_path IS NULL AND (p.open_path LIKE '/recipes%' OR p.open_path LIKE '/semi-products%' OR p.open_path LIKE '/compositions%');
UPDATE n_position_menu r JOIN n_position_menu p ON p.id_position = r.id_position AND p.item = 'products'
SET r.open_path = p.open_path
WHERE r.item = 'new_products' AND r.open_path IS NULL AND p.open_path LIKE '/test-products%';
UPDATE n_position_menu SET open_path = NULL
WHERE item = 'products' AND (open_path LIKE '/recipes%' OR open_path LIKE '/semi-products%' OR open_path LIKE '/compositions%' OR open_path LIKE '/test-products%');
UPDATE n_position_menu r JOIN n_position_menu p ON p.id_position = r.id_position AND p.item = 'packaging'
SET r.open_path = p.open_path
WHERE r.item = 'bdo_ppwr' AND r.open_path IS NULL AND (p.open_path LIKE '/ppwr%' OR p.open_path LIKE '/audits/packaging%');
UPDATE n_position_menu SET open_path = NULL
WHERE item = 'packaging' AND (open_path LIKE '/ppwr%' OR open_path LIKE '/audits/packaging%');
UPDATE n_position_menu r JOIN n_position_menu p ON p.id_position = r.id_position AND p.item = 'materials'
SET r.open_path = p.open_path
WHERE r.item = 'composition' AND r.open_path IS NULL AND p.open_path LIKE '/materials/nutritional-values%';
UPDATE n_position_menu SET open_path = NULL WHERE item = 'materials' AND open_path LIKE '/materials/nutritional-values%';
