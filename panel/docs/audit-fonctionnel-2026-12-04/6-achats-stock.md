# Audit fonctionnel 6 — Achats, matières, stock, inventaires, réclamations (04/12/2026)

Le périmètre : `panel/src/achats.php`, `panel/public/dashboard/achats.js` (Matières, Commandes fournisseurs, Stock et
inventaires, Réclamations › Hors produit), la réclamation produit (`dashboard.js` `rc*`, `panel/src/reclamations_magasin.php`)
et les pièces imprimées (`achats.php` `ep_achats_document`, `doc_magasin.php`). Le panel de référence est `/home/user/TFB-Panel`.
Le point de départ était `audit-reprise-2026-12-04/D-matieres-achats.md` : ses lots 0 à 4 sont codés, et cet audit vérifie
qu'ils marchent.

**Comment c'est vérifié :**
- **Vu au banc** : TF Buddy simulé, données fictives, serveur `127.0.0.1:8416`, Chromium par Playwright à
  `deviceScaleFactor: 1`, compte du magasin 3 (employé 57). Chaque formulaire est rempli et envoyé. Pour chacun, on a relevé
  la requête au cockpit, ce que TF Buddy a reçu (`banc-achats-ecrit.json`), le message et la relecture.
  `php panel/bin/tests_achats.php` passe : 152 ok, 0 KO.
- **Vu sur données réelles** : cockpit en ligne, GET seulement. Ont été lus l'inventaire n° 233 (magasin 3) et le n° 232
  (magasin 2), tous deux du 29/11/2026 au scanner, ainsi que le tarif du fournisseur 700 (magasin 3), chacun en composé, en
  `original=1` et en `format=html`.
- **Déduit** : lu dans le code, sans l'avoir vu marcher.

Un défaut du banc lui-même, et non du dashboard, a dû être contourné. `achats_sim.php:341` rend, pour
`/deliveries/{id}`, les lignes de la *commande* : l'opérateur `+` garde `$o['products']`. Au banc, le détail de Reçues et le
plafond de la réclamation valaient donc 0. Les lignes livrées ont été recopiées dans l'état du banc (dossier temporaire) avant
de vérifier ces deux écrans.

Les photos que les envois de réclamation ont déposées dans `public/uploads/reclamations/` (dossier ignoré par git) ont été
effacées.

## 1. Matières › Matières

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste par catégorie (repli), n°, SKU, allergènes, unité, prix unitaire HT, stock, recettes | `views/material/material/manage.twig`, `GET /shops/{s}/materials` | achats.js:205 `pageMatieres`, achats.php:883 | **pareil** | Vu au banc : 25 matières, catégories repliables, allergènes, « n recettes » |
| Filtres fournisseur et source | manage.twig (côté client) | achats.js:208 | **pareil** | Vu : 16 lignes, puis 11 pour SLFood et 15 pour la source centrale |
| Recherche (nom, n°, SKU) | manage.twig (côté client) | achats.js:189, 907 | **cassé** | Vu : en tapant « sucre », le champ ne garde que « s » et perd la main dès la 1re lettre ; une erreur JS « Failed to set the 'innerHTML'… blur » apparaît. Même défaut dans Tarifs et Stock (même champ `#ach-q`). Capture `achats-recherche-perd-le-focus.png` |

## 2. Matières › Tarifs

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Prix HT de l'emballage, « depuis », prix à venir | `views/material/material/price_list.twig`, `GET /material-suppliers/{f}/price-lists/global/schedule` | achats.js:233 `pageTarifs`, achats.php:928, 244 | **pareil** | Vu au banc : Moulins de Wallonie, 3 changements à venir |
| Prix unitaire et TVA | price_list.twig:257-263 (prix ÷ taille) | achats.js:245 | **pareil** | Vu : « TVA 6 % · 15,50 € · 0,6200 € / kg » |
| Variation par rapport au prix précédent (écran et PDF) | — (le panel ne la calcule pas sur l'historique ; son tableau compare les prix du colis du calendrier, price_list.twig:218-231) | achats.php:244-264 (`colis` unique par produit, historique sans taille), achats.php:1427-1428 (PDF), achats.js:246 | **cassé** (faux chiffre) | Vu sur données réelles, fournisseur 700, magasin 3. Écran (`GET /dashboard/achats/tarifs`) et PDF affichent −50,0 % pour 3 produits et −62,5 % pour 1. Le colis est passé de 16 à 8 ou à 6 pièces, et le prix à la pièce n'a pas bougé : 44,13 € / 16 = 22,06 € / 8 = 16,55 € / 6 = 2,758 €. Capture `achats-tarif-variation-colis.png` |
| Évolution (historique) | price_list.twig:242-263 : date, prix du colis, prix unitaire calculé sur la taille de *chaque* ligne | achats.js:251 : date et prix du colis | **différent** | Vu (réel) : l'historique de l'écran ne porte pas la taille de chaque ligne |
| Changement de prix annoncé, « J'ai pris connaissance » | `views/material/price/price_change_batch.twig:260`, `POST /price-change-batches/{b}/read` | achats.js:258 `blocLot`, 819 ; achats.php:1224, 1796 | **pareil** | Vu : `POST /price-change-batches/12/read {"id_shop":3,"id_employee":57}`, message « pris connaissance ». Le lot d'un autre magasin est refusé (404) |

## 3. Matières › Fournisseurs et contacts

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Fournisseurs : jours, délai, minimum, paliers de port | `GET /shops/{s}/material-suppliers/{f}/delivery-terms`, `/material-suppliers/{f}/order-config` | achats.js:280, achats.php:193 `achConditions`, 903 | **pareil** | Vu : « moins de 400 € : 35,00 € · 400 € à 700 € : 18,00 € · dès 700 € : offerts » (données du banc) |
| Ajouter un contact (nom, téléphone, e-mail obligatoires ; langue fr/nl/en/pl ; note) | `views/material/supplier/contact.view.php:26-39, 134`, `POST /shops/{s}/material-suppliers/{f}/contacts` | achats.js:648, 809 ; achats.php:669, 1809 | **pareil** | Vu : sans téléphone, l'écran refuse (« Il faut le nom, le téléphone et l'e-mail ») ; ensuite `POST …/14/contacts {name, phone, email, locale, note}`, puis relecture |
| Modifier un contact | contact.view.php:176, `PATCH /material-supplier-contacts/{id}` | idem | **pareil** | Vu : `PATCH /material-supplier-contacts/74` |
| Retirer un contact (avec confirmation) | contact.view.php:194, `DELETE /material-supplier-contacts/{id}` | idem | **pareil** | Vu : `DELETE /material-supplier-contacts/74`, liste relue |
| Contrôle du téléphone | `^[0-9\-\+\s\(\)]{5,20}$` (contact.view.php) | achats.php:674 `^[0-9 +().\/-]{6,40}$` | **différent** | Déduit : le dashboard accepte jusqu'à 40 caractères, avec « . » et « / » |

## 4. Commandes fournisseurs › En cours

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste, valeur, état chez le fournisseur | `views/order/pending.view.php` | achats.js:303 `pageCours`, achats.php:939 | **pareil** | Vu : 3 commandes, 993,50 € HT |
| Archiver (fournisseur intégré seulement, avec confirmation) | pending.view.php:168, `PATCH /orders/{id}` {status:ARCHIVED} | achats.js:824 ; achats.php:1589 | **pareil** | Vu : `PATCH /orders/502 {"status":"ARCHIVED"}`. La 503 (fournisseur libre) est refusée en 422 : « seule une commande à un fournisseur intégré s'archive » |
| E-mail au fournisseur (choix du contact, téléphone affiché) | `POST /orders/{id}/email` | achats.js:802, 820 ; achats.php:1596 | **pareil** | Vu : `POST /orders/503/email {"id_contact":74,"id_order":503,"id_shop":3,"id_employee":57}` |
| Suivi chez le fournisseur (statut, dates, comparaison, transport) | `GET /shops/{s}/orders/{id}/supplier-fulfillment` | achats.js:329 `detailSuivi`, achats.php:1005 | **pareil** | Vu (501) : finalisée, écart Crème −1 « rupture partielle », transport |
| Documents du fournisseur, proforma, CMR | pending.view.php:144-147, `…/supplier-fulfillment/documents/{d}`, `…/cmr` | achats.php:1247 (`type=fournisseur`) | **pareil** | Vu : BL, proforma et CMR servis en PDF (200). Le document d'une autre commande est refusé (404) |
| Commandes complémentaires : liste, PDF, archiver | pending.view.php:190-229, `PATCH /supplement-orders/{id}/archive?id_shop=` | achats.js:822 ; achats.php:1611-1619 | **pareil** | Vu : `PATCH /supplement-orders/880/archive?id_shop=3`, corps `[]` |

## 5. Réception

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Date et heure (max = maintenant) | `views/order/delivery.view.php:100-104` | achats.js:346 `pageReception` | **pareil** | Vu : `datetime-local`, `max=2026-12-04T15:04` |
| Quantités livrées (−/+ et saisie) | delivery.view.php | achats.js:787, 916 | **pareil** | Vu : beurre livré 3 sur 4 |
| Prix du colis modifiable tant que l'envoi n'est pas révisé ; prix du réseau imposé | delivery.view.php:156-161 | achats.php:1572 `achLignesPrix` | **pareil** | Vu : aucun prix modifiable pour la 501 (révision 2). Pour la 503, Fraises et Citrons sont modifiables, Pommes à 18,00 € « prix du réseau » (0,0015 × 12 × 1000) |
| Corps `POST /orders/{id}/delivery` | delivery.view.php:546-577 | achats.php:440 `achReceptionCorps`, 1563 | **pareil** | Vu : `id_order, shipment_revision, delivered_on, materials[line_key … id_unit], confirm_exclude_unmapped_products, id_shop, id_employee` |
| Résultat : prix de revient non recalculé, produits laissés de côté | delivery.view.php:602-611 | achats.js:790-797 | **pareil** | Vu : « 2 écarts… TF Buddy n'a pas recalculé le prix de revient… Laissés de côté : Sachets de vanille (non relié) » |

## 6. Livraison libre et fournisseur libre

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Lignes : matière libre, fournisseur et date par ligne, unité compatible, colis, quantité, prix HT du colis, commentaire | `views/order/manual_open_delivery.view.php:14-20, 155`, `POST /shops/{s}/manual-open-deliveries` | achats.js:694 `fenLibre`, 833 ; achats.php:564, 1624 | **pareil** | Vu : `{creation_batch_uuid, items[{id_material, material_name, id_supplier, supplier_name, package_count, package_size, id_unit, unit_name, source_price, comment, delivery_date}], id_employee}` |
| Refus ligne par ligne | — | achats.php:564-591 | **pareil** | Vu : 422 « ligne 1 : seules les matières libres… ; ligne 2 : la date de livraison est à venir ; ligne 3 : l'unité ne va pas… » |
| Bouton « Enregistrer la livraison » juste après la dernière saisie | — | achats.js:725, 942-944 (l'écran ne se redessine qu'au `change`) | **différent** | Vu : le prix tapé, un clic sur le bouton encore éteint ne fait que l'allumer, et rien ne part. Il faut un second clic |
| Chercher la société par sa TVA (VIES) | manual_open_delivery.view.php:177, `POST /vies/lookup` {vat_number} | achats.js:728 `nfAppel` ; achats.php:1646 | **pareil** | Vu : une TVA courte est refusée (« numéro de TVA illisible ») ; BE0477123456 remplit le nom et l'adresse |
| Créer le fournisseur libre | manual_open_delivery.view.php:186, `POST /shops/{s}/manual-open-suppliers` (+ iban, website_url, labor_*) | achats.php:1657 | **différent** | Vu : `{name, tax_number, street, street_number, zip, city, country_code}`, puis le fournisseur est choisi dans la liste. IBAN, site et main-d'œuvre ne sont pas proposés |
| Fenêtre de confirmation (commandes créées par fournisseur et date) | manual_open_delivery.view.php:148 | — | **manquant** | Vu : l'envoi part directement (confort, déjà noté dans l'audit D §7) |

## 7. Nouvelle commande

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Période 1-90 jours ; ventes 50-300 %, pas de 5 | `views/order/new_by_supplier.twig:99-100` | achats.js:62, 951-953 ; achats.php `achParametres` | **pareil** | Vu : 120 devient 90, 333 devient 300 (`min/max/step` présents) |
| Date de livraison : les jours du fournisseur (pas de date libre, décision du 04/12) | flatpickr (new_by_supplier.twig) | achats.js:949 | **pareil** | Vu : 6 dates de livraison proposées |
| Paliers de frais de port | new_by_supplier.twig:234-236, 1108-1114 | achats.php:193, 214 | **pareil** | Vu : 216,40 € → 35 € de port ; 646,10 € → 18 € (réponse `port: 18`) |
| Minimum de commande | bloqué seulement à la conversion (convert_by_supplier.view.php:1132-1499) | achats.js:449, achats.php:1481 | **différent** (voulu, audit D §15) | Vu : bouton éteint ; un POST forcé est refusé en 422 (« il manque 134,50 € »). Capture `achats-nouvelle-sous-minimum.png` |
| Stock du fournisseur limité ; produit qu'il ne propose plus | orderable-items | achats.js:948 (`plafond`) | **pareil** | Vu : 5 colis de crème deviennent 2 (`max=2`, « 2 colis disponibles ») ; « le fournisseur ne le propose plus » |
| Envoi `POST /shops/{s}/suppliers/{f}/order` | services/Order/MaterialOrderService.php:94-99, 117-150 | achats.php:350 `achCommandeItems`, 1481 | **pareil** | Vu : `{id_employee, expected_date, items[{id_material, supplier_sku, catalog_product_id, material_name, pack_quantity, pack_size_in_base_unit, id_unit, pack_price_net}]}`, puis message et retour à En cours |

## 8. Reçues

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste et filtre par matière | `views/order/realised.twig:36, 257` | achats.js:369, achats.php:939 | **pareil** | Vu : filtre « Lait entier » → 1 commande |
| Détail commandé / livré / écart / total | realised.twig | achats.js:387, achats.php:1019 | **pareil** | Vu (avec l'état du banc corrigé) : Lait entier 3 / 2 / −1, 25,20 € |
| « réclamer » sur chaque ligne | seulement si livré > 0 (realised.twig:346) | achats.js:837 | **différent** (voulu, décision du 04/12 : une ligne pas livrée se réclame, plafonnée au commandé) | Code |

## 9. Demandes d'achat

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste et PDF | `views/material/requisiton/overview.view.php:60-90` | achats.js:393 | **pareil** | Vu : 7 demandes en attente |
| Enregistrer une demande (depuis Nouvelle commande) | new.view.php, `POST /shops/{s}/material-requisitions` | achats.php:378 `achDemandeItems`, 1482 | **différent** | Vu : `requisition_items[…, markup_qty: 0, order_by_client: 0 …], type_of_requisition: "standard"` ; le panel calcule le supplément et la commande client (audit D §21) |
| Commander une demande (convert) | convert_by_supplier.view.php:1517-1530, `POST /material-requisitions/{id}/convert` | achats.php:367, 1481 | **pareil** | Vu : `{id_requisition, id_employee, id_shop, id_supplier, supplier_name, expected_date, items[…, vat_rate]}` |
| Clôturer | overview.view.php:122-126, `PATCH /material-requisitions/{id}` {status:REALISED} | achats.js:840 ; achats.php:1539 | **pareil** | Vu : `PATCH /material-requisitions/360 {"status":"REALISED"}` |
| « Clôturer celles de plus d'un mois » (n'existe pas au panel) | — | achats.js:841 ; achats.php:1540 | **pareil** (marche) | Vu : 3 PATCH, « 3 demandes clôturées » |

## 10. Stock

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Stock par catégorie ; filtres sous le minimum, à zéro, à corriger, tout | `views/inventory/inventory.twig` | achats.js:467, achats.php:1092 | **pareil** | Vu : 8 / 6 / 2 / 23 |
| Minimum par jour (avec `id_material`, E7 réglé) | `PATCH /shops/{s}/material-inventory/{m}` | achats.js:857-858 ; achats.php:1677 | **pareil** | Vu : `PATCH /shops/3/material-inventory/215 {"id_material":215,"minimum_quantity_per_day":1.5}` |
| « À corriger » (999 par jour) | — | idem | **pareil** (marche) | Vu : 2 matières, la fenêtre explique le chiffre de remplissage |

## 11. Inventaire saisi

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Catégories, précédente / suivante, « Hors stock » | `views/material/stocktaking/manual.twig` | achats.js:498 | **pareil** | Vu : 7 catégories, dont « Hors stock » |
| « + colis » | `GET /materials/pack-options` | achats.js:860 | **pareil** | Vu : 17 + 1 colis de 10 kg = 27 |
| Non compté = 0 | manual.twig:317, 336 | achats.php:474 | **pareil** | Vu : 23 éléments envoyés, dont 22 à 0 |
| Résumé avant validation, puis envoi `POST /shops/{s}/materials/stocktakings` | manual.twig:777-830 | achats.js:539, 865 ; achats.php:1697-1740 | **pareil** | Vu : `{elements[{id_material, counted_quantity_in_base_unit, currency}], id_employee, type:"MANUAL"}`. Le résumé dit « 17 passent à 0 » (ceux qui changent), le message final « 22 à zéro » (confort) |
| PDF ouvert après validation | manual.twig:777-830 | — (le PDF est dans Historique) | **manquant** | Vu (confort, audit D §11) |

## 12. Inventaire au scanner

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Code tapé + Entrée, retirer un code | `views/material/stocktaking/scanner.twig` | achats.js:532, 881 | **pareil** | Vu : 4 codes, un retiré |
| `verify-codes` | scanner.twig:406-470, `POST /shops/{s}/materials/stocktakings/verify-codes` | achats.js:960 ; achats.php:1686 | **pareil** | Vu : `["5410000000211","5410000000211","5410000000233"]` → Beurre 2 colis (20 kg) et Sucre 1 colis (25 kg) |
| « Photo du code » (lecture zxing) | — (en plus) | achats.js:929, 990, 1013 | **cassé** | Vu : une photo d'un code EAN-13 donne « 2 colis scannés », car le code est ajouté deux fois. `saisie` reçoit `input` puis `change` sur le même fichier. Le compté du colis est doublé. Capture `achats-photo-code-compte-deux-fois.png` |
| Éléments SCANNER envoyés | scanner.twig:550-580 : `total_quantity_in_base_unit` = `total_quantity` de `verify-codes`, code « - » en vue agrégée | achats.php:501-512 : une ligne par code, total = colis × taille | **différent** | Vu (banc) : `{code, id_package, id_material, name, package_size_in_base_unit, id_unit, quantity, total_quantity_in_base_unit}`. Déduit : pour un poids variable, le total de TF Buddy est ignoré |
| Résumé du scanner et message final | — | achats.js:547, 869 ; achats.php:1740 | **différent** | Vu : le résumé dit « 1 matière non comptée passe à 0 », le message final n'en dit rien (`aZero` vaut 0 au scanner) |

## 13. Historique des inventaires

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste, détail, PDF | `views/material/stocktaking/history.twig` | achats.js:552, 565 ; achats.php:1113 | **pareil** | Vu |
| Annuler le dernier | history.twig:37-39, `POST …/stocktakings/revert-last` (corps `[]`) | achats.js:891 ; achats.php:1742-1744 | **pareil** | Vu : `{"id_employee":57,"id_shop":3}` (deux champs de plus, sans effet), message, liste relue |
| Modifier le dernier (scanné) | scanner_edit.twig:180-183, 464-480 : case « override_inventory » cochée par défaut, décochable | achats.js:872 ; achats.php:1734 | **différent** | Vu : `PATCH /stocktakings/702 {elements, id_employee, type, override_inventory: true}`. Le stock est toujours remplacé, sans le choix du panel |

## 14. Réclamation produit

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Depuis Reçues : livraison et matière choisies | `views/order/complaint/from_order.twig`, ComplaintController.php:20-64 | achats.js:837 → dashboard.js:10982 | **pareil** | Vu : livraison 486, Lait entier |
| Plafond : livré × taille du colis (ligne pas livrée : le commandé, décision du 04/12) | from_order.twig:64-67, 130-140 | reclamations_magasin.php:492-505, 568-569 | **pareil** | Vu : 30 l → 422 « au plus 24 » (2 colis × 12 l) ; 12 l → envoyée, n° 701 |
| Maximum affiché dans le formulaire | from_order.twig:64 « (max. X l) », `max` HTML | dashboard.js:11035 `rcFormulaire` | **différent** | Vu : aucun maximum à l'écran ; on ne l'apprend qu'au refus |
| Unité et SKU de la ligne livrée | from_order.twig:68 | reclamations_magasin.php:583-592 | **pareil** | Vu : `id_unit: 2`, `supplier_sku: "S11-213"` |
| Photo obligatoire | facultative au panel | dashboard.js:11014 | **différent** (voulu, 21/11/2026) | Code |
| Pièces jointes, puis `finalize-export` | MaterialComplaintRepository.php:55-80 (pas de finalisation pour un produit) | reclamations_magasin.php:627, 661 | **différent** (voulu, à confirmer avec TF Buddy) | Vu : `POST /material-complaints/701/attachments`, puis `POST …/701/finalize-export` |
| Livraisons proposées | commandes livrées seulement | dashboard.js:10976 `rcLivraisons` | **différent** | Vu : la liste propose aussi « à venir le 10/12 » (une commande pas encore livrée), que le serveur refusera |

## 15. Réclamation hors produit

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Fournisseur obligatoire, commande liée (livrées du fournisseur), motif, texte facultatif | `views/order/complaint/non_product.twig:14-23` | achats.js:581 `pageHors` | **pareil** | Vu : bouton éteint sans motif ; commandes 486 et 481 pour SLFood |
| Envoi | MaterialComplaintRepository.php:83-107, `POST /material-complaints/non-product` | achats.php:1749 | **pareil** | Vu : `{id_supplier, complaint_reason_code, description, contains_attachments, id_shop, id_employee, id_order}`, n° 701 et 702 |
| Pièces jointes (deux au plus), puis finalisation | non_product.twig:21-22 ; MaterialComplaintRepository.php:98-106 | achats.php:1792 | **pareil** | Vu : `POST /material-complaints/702/attachments`, puis `…/finalize-export` |
| Choisir une photo | une pièce par champ | achats.js:948, 1013 | **cassé** | Vu : une photo choisie donne deux vignettes identiques, et deux pièces jointes partent (`photos: 2`, deux fichiers de 10 579 octets). La limite « deux au plus » est alors atteinte. Capture `achats-hors-produit-une-photo-deux-vignettes.png` |
| Renvoyer les photos (nouvel essai) | ComplaintController.php:25-53 (`retry_complaint_id`) | achats.js:885 ; achats.php:1771 | **pareil** | Déduit, couvert par tests_achats.php |

## 16. Pièces imprimées

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Inventaire : quantités ligne à ligne, totaux | `GET /materials/stocktakings/{id}/document` | achats.php:1377 `achDocInventaire` | **pareil** | Vu (réel) : n° 233 (magasin 3), 80 lignes identiques, 7 378,83 € HT = « Montant moyen total » ; n° 232 (magasin 2), 94 lignes identiques, 12 010,04 € |
| Inventaire : nombre d'emballages et valeur par ligne | colonnes « Emballages », « Valeur », « Valeur totale » ; « Quantité d'emballages » (185 et 225) | achats.php:1403 (colonnes Matière, Unité, Compté) | **manquant** | Vu (réel) : le composé n'a ni le nombre d'emballages ni la valeur par ligne |
| En-tête des documents : le nom du magasin | nom commercial « Atelier by … » | doc_magasin.php:93 (`name` de la fiche) | **différent** | Vu (réel) : le composé porte le nom de la fiche TF Buddy, qui donne des prénoms et un nom de famille, au lieu du nom commercial |
| Tarif fournisseur : prix, colis, TVA | `GET /shops/{s}/material-suppliers/{f}/price-lists/pdf` | achats.php:1419 `achDocTarif` | **pareil** | Vu (réel, fournisseur 700) : 14 prix identiques |
| Tarif : colonne « matière (franchise) » | présente (produits mappés) | achats.php:1435 | **manquant** | Vu (réel) : un même produit de la franchise relié à deux articles du fournisseur ne se voit pas |
| Adresse du magasin | une ligne | doc_magasin.php:97-98 | **différent** | Vu (réel) : la ligne « code postal ville » est ajoutée alors que l'adresse a déjà le code postal avec une autre commune ; deux villes s'affichent |
| L'original TF Buddy à un clic (`original=1`) | — | achats.php:1247 | **pareil** | Vu : 200 PDF au banc (commande, demande, inventaire, tarif, complément) ; vu en réel pour les inventaires et le tarif |

## 17. Sans le compte du magasin

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Toute écriture sans le compte du magasin : refusée, rien ne part | — | achats.php:766, 781 | **pareil** | Vu : archiver, commander, inventaire, réceptionner, contact, lot-lu et hors-produit sans jeton donnent « connectez le compte TF Buddy du magasin » ; rien n'est écrit au banc |

## Bilan des verdicts

79 points : **56 pareil**, **15 différent** (dont 4 voulus), **4 manquant**, **4 cassé**.

## À corriger

### 1. Bloquant (ne marche pas, ou faux chiffre)

1. **« Photo du code » de l'inventaire : le colis compte deux fois.** achats.js:929, avec les écouteurs `input` et `change` de
   achats.js:1013. Correction : `case 'photoCode': if (change && t.files && t.files[0]) …`.
2. **Hors produit : une photo devient deux pièces jointes.** achats.js:948. Correction : même garde,
   `if (change && t.files && t.files[0])`.
3. **Tarifs : la variation est fausse quand la taille du colis change** (écran et PDF). Concerne achats.php:244-264,
   achats.php:1427-1428 et achats.js:246. Correction : garder `package_size` dans chaque entrée d'`histoire`, et comparer les
   prix à l'unité (prix ÷ taille), pas les prix du colis.
4. **Recherche de Matières, Tarifs et Stock : seule la 1re lettre est prise.** achats.js:907. Correction :
   `if (t.id === 'ach-q') { if (ev.type === 'input') { st.q = t.value; rendre(); } return; }`, comme pour `#ach-iq`
   (achats.js:909).

### 2. Différent du panel

1. PDF d'inventaire sans nombre d'emballages ni valeur par ligne (achats.php:1377-1416). Correction : sommer `pack_quantity`
   des `items` par matière (colonne et total) ; valeur = prix moyen de la matière × compté.
2. PDF de tarif sans la colonne « matière (franchise) » (achats.php:1419-1445). Correction : lire les liaisons
   (`/material-suppliers/{f}/catalog-mappings`) et ajouter la colonne.
3. En-tête des documents (doc_magasin.php:93). Correction : le nom commercial du magasin, pas le `name` de la fiche.
4. Ville en double dans l'adresse (doc_magasin.php:97-98). Correction : ne pas ajouter « CP ville » quand l'adresse contient
   déjà le code postal.
5. Scanner : total recalculé (achats.php:501-512). Correction : reprendre `total_quantity` de `verify-codes` quand il est
   rendu.
6. Modifier le dernier inventaire (achats.php:1734). Correction : une case « mettre aussi le stock à jour », cochée par
   défaut, comme `override_inventory` du panel.
7. Réclamation produit : maximum invisible (dashboard.js:11035). Correction : afficher « au plus N » (livré × taille) dès que
   la livraison est choisie.
8. Réclamation produit : livraisons à venir proposées (dashboard.js:10976-10981). Correction : ne garder que les livraisons
   reçues.
9. Historique des tarifs sans taille ni prix unitaire par ligne (achats.js:251). Correction : avec le point 1.3, la taille et
   le prix unitaire de chaque ligne.
10. Téléphone du contact (achats.php:674). Correction : le motif du panel, 5 à 20 caractères.
11. Demande d'achat : `markup_qty` et `order_by_client` à 0 (achats.php:378). Point déjà connu (audit D §21).
12. Fournisseur libre sans IBAN, site ni main-d'œuvre (achats.php:1657). Correction : les champs facultatifs du panel.
13. Réclamation produit, `finalize-export` toujours appelé (reclamations_magasin.php:627) : c'est voulu, mais à confirmer
    avec TF Buddy, car le panel ne l'appelle pas pour un produit.

### 3. Confort

1. Livraison libre : le premier clic sur « Enregistrer » se perd (achats.js:725, 942-944). Correction : calculer l'état du
   bouton à l'`input`, sans redessiner la fenêtre.
2. Les comptes « à zéro » ne s'accordent pas entre le résumé et le message final, à la saisie comme au scanner
   (achats.js:547, 869 ; achats.php:1740). Correction : un seul compte, celui des matières qui changent.
3. PDF ouvert après un inventaire (achats.js:865-871). Correction : ouvrir `document?type=inventaire&id=` après validation.
4. Fenêtre de confirmation de la livraison libre (achats.js:833).
5. Banc : `achats_sim.php:341` rend les lignes de la commande pour `/deliveries/{id}`. Correction :
   `array_merge($o, ['products' => $E['deliveries'][$id]])`.

## Non vérifié

- **Un vrai bon de commande et une vraie demande d'achat (magasins 2, 3, 4)** : le cockpit en ligne répond
  `consultant (404) puis admin (404)`, `ORDER_NOT_FOUND`. Le document de la commande 325 du magasin 2 rend
  `HTTP 404 : ORDER_NOT_FOUND`. Ces lectures demandent le compte TF Buddy du magasin. Seul le composé du banc a été vu :
  lignes, colis, prix et total HT estimé.
- **L'API TF Buddy par le proxy** : 401 `INVALID_TOKEN` sur `/shops/3/materials/stocktakings`,
  `/stocktakings/233?include=items,summary`, `/materials/stocktakings/233/document`, `/shops/3/material-inventory` et
  `/shops/3/orders?status=DELIVERED`. Ces routes n'ont pas été contournées.
- **Toutes les écritures** : vues au banc seulement. Les vraies réponses de `verify-codes` (`total_quantity`), de
  `/deliveries/{id}?include=products` et de la réception n'ont pas été vues.
- **Le sort des matières non scannées dans un inventaire SCANNER réel** : le banc suit le Swagger de test (elles passent
  à 0), mais ce n'est pas vu sur TF Buddy.
- **Les pièces jointes réelles d'une réclamation** (l'hypothèse `contains_attachments`) et l'effet de `finalize-export` sur
  une réclamation produit.
- **Les autres navigateurs** : la recherche cassée est vue sous Chromium, où le champ remplacé déclenche `change`. Elle n'a
  pas été essayée sous Safari ou Firefox.

Source mémoire (dépôt consultant_bo) : l'écart d'unité des réclamations entre le panel et l'ERP, l'hypothèse
`contains_attachments` des pièces jointes et la liste des routes qui rendent 401. Ces trois points sont repris de l'audit D
et de sa note de mémoire.
