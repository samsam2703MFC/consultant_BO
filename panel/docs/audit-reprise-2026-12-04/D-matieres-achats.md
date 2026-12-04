# Audit D — Magazyn i surowce (Matières, commandes matières, tarifs, stock, inventaires, réclamations)

Panel : `/home/user/TFB-Panel` (menu `views/page_components/navigation_items.twig:28-40`).
Dashboard : `panel/src/achats.php`, `panel/public/dashboard/achats.js` (`window.DashAchats`), réclamations produit dans
`panel/public/dashboard/dashboard.js` (~10820-11400) + `panel/src/reclamations_magasin.php`.
Les appels du dashboard passent par `tfa*` (compte magasin d'abord, `achEmploye()` = `id_owner` du jeton magasin ;
écritures refusées sans compte magasin), sauf les réclamations produit (compte consultant, `PanelApi`).
Chemins API : `{s}` = id_shop, `{f}` = id_supplier, `{m}` = id_material.

États : **présente** / **partielle** / **absente** / *en plus* (le dashboard fait plus ou autrement).

---

## 1. `/materials` — Surowce (views/material/material/manage.twig)

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste des matières | `GET /shops/{s}/materials` | achats.js:172-187 (Matières › Matières), achats.php `matieres` | présente | — |
| Recherche par nom | côté client | achats.js:172 (nom + SKU) | présente | — |
| Filtre source (OPEN / central) | côté client (`source`) | — (filtre fournisseur à la place) | partielle | filtre par source |
| Regroupement par catégorie (repli) | côté client | — (liste plate) | partielle | regroupement catégorie |
| Colonnes nom + ID, catégorie, unité, source | — | achats.js:180-186 : matière + SKU, fournisseur, source, unité | partielle | ID matière, catégorie |
| Colonne allergènes | — (`allergens` de la matière) | — | absente | afficher `allergens` |
| Fenêtre « recettes » de la matière | `GET /shops/{s}/materials` (recipes inclus) | achats.js:186 (dépliage en ligne) | présente | — |
| Lien vers la grille tarifaire | — | onglet Tarifs | présente | — |
| Code mort du panel (fenêtres pack, insertion pack `POST /shops/{s}/material-packs`, recalcul prix moyen `PATCH /shops/{s}/materials/avg-price`, `assignPack` qui fait `return;`) | — | — | sans objet | aucun bouton ne les ouvre dans le panel |
| *en plus* : prix unitaire HT, stock, fournisseur | — | achats.js:183-185 | en plus | — |

## 2. `/materials/price-list` — Cennik (views/material/price/price_list.twig) et pages tarifs liées

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Tous les fournisseurs en une table | `GET /material-suppliers/{f}/price-lists/global/schedule?include_history=1` (par fournisseur) | achats.js:199-220, achats.php:603 `ep_achats_tarifs` (un fournisseur à la fois, `selFour`) | partielle | vue tous fournisseurs |
| Recherche matière / fournisseur / SKU | côté client | achats.js:205 | présente | — |
| Filtre fournisseur | côté client | sélecteur fournisseur | présente | — |
| Colonnes matière+SKU, fournisseur, emballage, prix pack + valid_from | — | achats.js:210-218 (produit+SKU, emballage, prix HT + variation, depuis) | présente | — |
| Colonne TVA de l'emballage | — | — | absente | `vat_rate` |
| Colonne prix unitaire net (par unité de base) | — | — | absente | prix unitaire |
| Prochain changement + fenêtre « harmonogram » (deltas ±%) | idem schedule | achats.js:216-219 (« à venir », table « évolution ») | présente | — |
| Fenêtre tendance (graphique Chart.js) | idem `include_history=1` | — (table seulement) | partielle | graphique |
| Liste fournisseurs `/material-suppliers` + PDF tarif | `GET /shops/{s}/material-suppliers/{f}/price-lists/pdf` | achats.js:232 (Fournisseurs, document `type=tarif`, composé + original) | présente | — |
| `/material-suppliers/{id}/price-schedule` (planning du magasin, filtre recherche + statut de vente, colonnes prix actuel / disponibilité / harmonogram) | `GET /material-suppliers/{f}/shops/{s}/price-lists/schedule` | Tarifs, seg « À venir / Tout » | partielle | filtre statut de vente (`sale_status`) |
| `/material-suppliers/{id}/price-list` (emballages d'une matière, modifier le prix pack net → brut recalculé) | `GET /material-suppliers/{f}/materials/{m}/packagings?include=price`, `PATCH /material-packagings/{p}/price` {pack_price_net} | — | absente | édition du prix d'emballage |
| `/price-change-batches/{id}` (notification de hausse : table ancien/nouveau prix, %, valid_from ; bouton « j'ai lu ») | `GET /price-change-batches/{b}/details`, `POST /price-change-batches/{b}/read` {id_shop,id_employee} | — | absente | lecture + accusé de lecture des lots de changement de prix |

## 3. Fournisseurs — `/material-suppliers`, `/material-suppliers/{id}/contacts`

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste des fournisseurs | `GET /shops/{s}/material-suppliers` | achats.js:223-236, achats.php:577 | présente | — |
| Conditions de livraison | `GET /shops/{s}/material-suppliers/{f}/delivery-terms` | achats.js:226-230 | partielle | paliers de frais mal lus (voir erreurs §E1) |
| Liste des contacts | `GET /shops/{s}/material-suppliers/{f}/contacts` | achats.js:233-235 (lecture) | présente | — |
| Ajouter un contact (name obligatoire, phone obligatoire motif `^[0-9\-\+\s\(\)]{5,20}$`, email obligatoire, locale, note) | `POST /shops/{s}/material-suppliers/{f}/contacts` | — | absente | création de contact |
| Modifier un contact (mêmes champs) | `PATCH /material-supplier-contacts/{id}` | — | absente | édition |
| Supprimer un contact | `DELETE /material-supplier-contacts/{id}` | — | absente | suppression |

## 4. `/material-orders/pending` — Zamówienia oczekujące (views/material/order/pending.view.php)

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste des commandes en cours | `GET /shops/{s}/orders?status=…` | achats.js:246-261 (Commandes › En cours) | présente | — |
| Icône « en transit » (in_transit) | `GET /orders/{id}?include=products,in_transit` | « chez le fournisseur » (achats.js:252) | partielle | indicateur in_transit propre |
| Badge commande scindée (split) | — | — | absente | badge split |
| Dates commande / attendue | — | achats.js:250-251 (retard en rouge) | présente | — |
| Statut d'exécution fournisseur (badge + date de changement) | `GET /shops/{s}/orders/{id}/supplier-fulfillment` | seulement l'en-tête de réception (achats.php:649) | partielle | colonne statut + date |
| Livraison planifiée (colonne séparée) | idem | — | absente | `planned_delivery` |
| Valeur | — | achats.js:253 | présente | — |
| Télécharger la proforma (si `proforma_received_at`) | `GET /material-orders/{id}/proforma/presigned-url` | — | absente | proforma |
| Fenêtre « détails d'exécution fournisseur » (statut, logistique, version, dates acceptée/refusée/annulée/finalisée, transport : mode, transporteur, chauffeur, véhicule, lieux, pays ; motif si REJECTED/CANCELLED ; comparaison SKU commandé/final/écart/type/raison) | `GET /shops/{s}/orders/{id}/supplier-fulfillment` | — | absente | fenêtre détail |
| Documents fournisseur (liste, télécharger, rafraîchir) + statut CMR | `GET …/supplier-fulfillment/documents`, `GET …/documents/{doc}`, `GET …/documents/cmr/status` | — | absente | documents + CMR |
| PDF de la commande | `GET /orders/{id}/document` | achats.js:254, `document?type=commande` | présente | — |
| E-mail au fournisseur : fenêtre contacts (nom, téléphone, e-mail) puis envoi | `POST /orders/{id}/email` {id_order,id_contact,id_shop,id_employee} | achats.js:516-523, achats.php `email` | présente | téléphone non affiché (confort) |
| Lien réception | — | achats.js:258 « Réceptionner » | présente | — |
| Archiver (commandes intégrées seulement, avec confirmation) | `PATCH /orders/{id}` {status:ARCHIVED} | achats.js:256 (toutes les commandes) | partielle / autrement | restreindre aux intégrées comme le panel (voir §E6) |
| Commandes complémentaires (supplement orders) : table fournisseur, référence, dates, nb produits, PDF, archiver | `GET /shops/{s}/supplement-orders`, `GET /supplement-orders/{id}/document?id_shop=`, `PATCH /supplement-orders/{id}/archive?id_shop=` | — | absente | toute la table |
| Carte « livraison libre » | — | lien livraison libre (achats.js:247) | présente | — |
| Bouton « Nouvelle commande » → choix fournisseur | `GET /shops/{s}/material-suppliers` | onglet Nouvelle commande | présente | — |

## 5. Nouvelle commande — `/material-suppliers/{id}/orders/new` (views/material/order/new_by_supplier.twig)

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Articles commandables | `GET /shops/{s}/suppliers/{f}/orderable-items?delivery_date=` | achats.js:327-364, achats.php `besoin` | présente | — |
| Paramètres : jours 1-90 | (calcul) | jours 1-60 | partielle | 61-90 |
| Prévision des ventes 50-300 % pas 5 | (calcul) | sélecteur 70-150 (serveur borne 50-200) | partielle | plage 50-300 |
| Date de livraison libre (flatpickr limité par `delivery_terms` jours + délai) | delivery-terms | 6 prochaines dates (`achDatesLivraison`) | partielle | choix libre dans le calendrier |
| Filtres périodes de disponibilité (matière + fournisseur) | champs des orderable-items | — | absente | filtres |
| Afficher / masquer les quantités nulles, vue table/cartes | côté client | — | absente (confort) | — |
| Plafond stock fournisseur LIMITED (`supplier_available_packs`) | orderable-items | — | absente | borne max par ligne |
| Indicateur produit fournisseur inactif | orderable-items | — | absente | badge |
| Mode de livraison (bouton split caché `display:none`) | — | — | sans objet | — |
| Carte paliers de frais de port (`label`, `max_order_value`, `freight_cost`) | delivery-terms | « frais de port » achats.js:359 | partielle / erreur | clés mal lues (§E1) |
| Ajouter / retirer une matière | — | « + ajouter une matière », stepper | présente | — |
| Confirmation et envoi | `POST /shops/{s}/suppliers/{f}/order` {id_employee, expected_date, items[{id_material,supplier_sku,catalog_product_id,material_name,pack_quantity,pack_size_in_base_unit,id_unit,pack_price_net}]} | achats.php:965-1013 `commander` | présente | — |
| *en plus* : « Enregistrer comme demande d'achat », avertissement sous-minimum | — | achats.js:359-362 | en plus | — |

## 6. Réception — `/material-orders/{id}/delivery` (views/material/order/delivery.view.php)

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Lecture commande + produits | `GET /orders/{id}?include=products,in_transit`, `GET /deliveries/{id}?include=products` | achats.js:262-281, achats.php:354-367 `achReceptionCorps` | présente | — |
| Date/heure de réception (max = maintenant) | — | achats.js (datetime) | présente | — |
| Quantité par ligne −/+/crayon (fenêtre) | — | stepper | présente | — |
| Modifier le prix d'un pack (si `shipment_revision===0` et pas prix géré OPEN) | champ `pack_price` du corps | — | absente | édition du prix |
| Prix géré OPEN forcé (`suggested_base_unit_price_net` × taille pack ×1000 kg/l) | — | envoie `pack_price_net` TF Buddy | partielle | règle du prix géré |
| Filtre aperçu palettes | — | — | absente (confort) | — |
| Totaux et écart | — | présent | présente | — |
| Produits non reliés : « Przyjmij bez tych produktów » | `confirm_exclude_unmapped_products` | confirmation `nonRelies` | présente | — |
| Message DELIVERY_SHIPMENT_UPDATED (révision changée) | — | message d'erreur générique | partielle | message dédié + rechargement |
| Envoi | `POST /orders/{id}/delivery` {id_order,shipment_revision,delivered_on,materials[{line_key,supplier_sku,id_material,material_name,ordered_pack_qty,delivered_pack_qty,pack_diff_qty,pack_size_in_base_unit,pack_price,id_unit}],confirm_exclude_unmapped_products,id_shop,id_employee} | achats.php:1038-1056 `receptionner` | présente | — |
| Résultat : `success_recalculate_costs`, nombre `excluded_unmapped_products` | réponse | — | partielle | afficher le recalcul des coûts et les exclus |

## 7. Livraison libre — `/material-orders/manual-open-delivery` (manual_open_delivery.view.php)

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Lignes : matière, colis (entier ≥1), taille + unité | — | achats.js:527-540, achats.php:429-443 | partielle | choix d'unité compatible (masse/volume/pièce) ; l'unité vient de la matière |
| Fournisseur par ligne / bascule global | — | un seul fournisseur | partielle | fournisseur par ligne |
| Date par ligne / bascule global | — | une seule date | partielle | date par ligne |
| Prix source (verrouillé si prix central géré, ×1000 kg/l) | — | prix libre | partielle | verrou prix géré |
| Commentaire par ligne | `comment` | serveur accepte `commentaire` (achats.php:1074-1096) mais l'UI ne l'envoie pas (achats.js:600) | partielle / erreur | envoyer le commentaire (§E5) |
| Doublons, garde avant de quitter | côté client | — | absente (confort) | — |
| Fenêtre de confirmation (commandes créées par fournisseur/date) | — | — | absente (confort) | — |
| Ajouter un fournisseur : recherche VIES | `POST /vies/lookup` {vat_number} | — | absente | — |
| Créer le fournisseur (name, tax_number, street, street_number, zip, city, country_code, phone, email, iban, website_url, notes, labor_time_default, labor_rate_default) | `POST /shops/{s}/manual-open-suppliers` | — | absente | — |
| Envoi | `POST /shops/{s}/manual-open-deliveries` {creation_batch_uuid, items[{id_material,material_name,id_supplier,supplier_name,package_count,package_size,id_unit,unit_name,source_price,comment,delivery_date}]} | achats.php:1074-1096 `livraison-libre` | partielle | `comment` jamais rempli |
| Message MANUAL_DELIVERY_UNIT_NOT_SUPPORTED | réponse | erreur générique | partielle (confort) | — |

## 8. Commandes reçues — `/material-orders/realised` (views/material/order/realised.twig)

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste livrées | `GET /shops/{s}/orders?status=DELIVERED` | achats.js:282-303 (Reçues), achats.php:628 | partielle | limitée à 120 (`array_slice`) : pas d'historique complet |
| Filtre par matière (+ effacer) | `GET /shops/{s}/orders/materials`, `GET /shops/{s}/orders?status=DELIVERED&id_material=` | recherche fournisseur / clé seulement | absente | filtre `id_material` |
| Colonnes fournisseur, clé, date commande, date acceptation, valeur, PDF | `GET /orders/{id}/document` | présentes | présente | — |
| Fenêtre détail : commandé / livré / écart avec quantités en unité de base, prix pack, total | `GET /orders/{id}?include=products` | détail en ligne | partielle | quantités en unité de base |
| Lien réclamation (seulement si `delivered_quantity_in_base_unit>0`) | — | « réclamer » sur chaque ligne (achats.js:603) | partielle / erreur | voir §E2 |
| Lien vers la liste des réclamations | — | onglet Réclamations | présente | — |

## 9. Demandes d'achat — `/materials/requisitions/*` (overview, new, convert_by_supplier)

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste : date, employé, début, jours, type, prévision, statut, valeur | `GET /shops/{s}/material-requisitions?status=PENDING&include=materials` | achats.js:304-316 | présente | — |
| Dépliage fournisseurs de la demande → « convertir » par fournisseur | `GET /material-requisitions/{id}/suppliers/{f}?include=materials` | « commander » ouvre Nouvelle commande avec le fournisseur par défaut | partielle | liste des fournisseurs de la demande |
| PDF | `GET /material-requisitions/{id}/document` | achats.js:312 | présente | — |
| Marquer réalisée | `PATCH /material-requisitions/{id}` {status:REALISED} | clôturer (+ « clôturer > 1 mois », en plus) | présente | — |
| Nouvelle demande : jours, début, type (`stock_minimum` / `standard`), prévision 70-150 | `GET /shops/{s}/material-requisitions/list?...` (toutes matières, colonnes min, utilisé, +prévision, commande client, stock, à commander, prix) | demande créée par fournisseur depuis `stock-minimum-items`, type toujours `standard` (achats.php:321-338) | partielle | type `stock_minimum`, demande globale multi-fournisseurs |
| Modifier une quantité (fenêtre) puis enregistrer (markup_qty, order_by_client calculés) | `POST /shops/{s}/material-requisitions` | `markup_qty` 0, `order_by_client` 0 | partielle | calcul markup / commande client |
| Conversion : blocage sous `min_order_value` (Swal) | `POST /material-requisitions/{id}/convert` | avertissement seulement (achats.js:359) | partielle | blocage |
| Historique (`/materials/requisitions/history`) | — | — | sans objet | route du panel cassée (§E8) |

## 10. `/materials/inventory` — Stany surowców (views/material/inventory/inventory.twig)

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Stock par catégorie (repli), quantité actuelle | `GET /shops/{s}/material-inventory` | achats.js:378-392 (Stock) | partielle | regroupement catégorie |
| Minimum / jour en ligne (≥0) | `PATCH /shops/{s}/material-inventory/{m}` {id_material, minimum_quantity_per_day} | fenêtre achats.js:511-515, achats.php:1097-1103 | présente | `id_material` absent du corps (§E7) |
| Remise à zéro du stock | `PATCH /shops/{s}/material-inventory/erase` {id_employee} | — | absente (exclue volontairement, décision 4) | — |
| *en plus* : filtres sous/zéro/à corriger/tout, colonne minimum 7 j, date modifiée | — | achats.js:380-390 | en plus | — |

## 11. `/stocktakings/manual` — Inventaire manuel (manual.twig)

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Choix catégorie dont « toutes les matières » (ajoute les matières hors stock, `manually_added`) | `GET /shops/{s}/materials` | — | absente | ajout des matières hors stock |
| Recherche, précédent/suivant, tri nom/quantité | côté client | — | absente (confort) | — |
| Badge statut système/manuel, quantité système | — | achats.js:407-432 | présente | — |
| −/+ et saisie | — | stepper | présente | — |
| Boutons taille de pack (+taille) | `GET /materials/pack-options` | — | absente (confort) | — |
| Barre de progression, réinitialiser la catégorie | — | partiel (compteurs, localStorage) | partielle (confort) | — |
| Résumé (recherche, « remplis seulement ») | — | `invResumeFen` achats.js:443-450 (écarts) | présente | — |
| Sémantique : tout part de 0 et tout est envoyé (non compté = 0) | `POST /shops/{s}/materials/stocktakings` {elements,id_employee,type} | non compté = stock actuel (achats.php:374-388) | autrement | le commentaire du code dit « comme le panel » : faux (§E4) |
| PDF automatique après enregistrement | `GET /materials/stocktakings/{id}/document` | PDF depuis l'historique | partielle (confort) | téléchargement auto |

## 12. `/stocktakings/scanner` — Inventaire scanner (scanner.twig)

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Démarrer / arrêter, saisie code + Entrée | — | achats.js:434-442 (+ photo du code via zxing, en plus) | présente | — |
| Vérifier les codes | `POST /shops/{s}/materials/stocktakings/verify-codes` [codes] | achats.js:688-695, achats.php:1105-1116 `codes` | présente | — |
| Table par code avec suppression d'un code | — | — | absente | retirer un code scanné |
| Vue agrégée / détail, réinitialiser | — | agrégée | partielle (confort) | — |
| Valider : éléments par code {code,id_package,id_material,name,package_size_in_base_unit,id_unit,quantity,total_quantity_in_base_unit}, type SCANNER, puis PDF | `POST /shops/{s}/materials/stocktakings` | envoie le format manuel {id_material,counted_quantity_in_base_unit,currency} pour tout le stock + type SCANNER | partielle / erreur | format des éléments (§E3) |

## 13. `/stocktakings/history` — Historique (history.twig)

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste : date, employé, valeur, PDF | `GET /shops/{s}/materials/stocktakings`, `GET /materials/stocktakings/{id}/document` | achats.js:451-470 | présente | — |
| Annuler le dernier (confirmation) | `POST /shops/{s}/materials/stocktakings/revert-last` | achats.php `inventaire-annuler` {id_employee,id_shop} | présente | — |
| Modifier le dernier via le scanner | `PATCH /stocktakings/{id}` {elements/items,id_employee,type} | — | absente | édition du dernier inventaire |
| *en plus* : détail avec écarts, mode | `GET /stocktakings/{id}?include=items,summary` | achats.js:455-468 | en plus | — |

## 14. `/material-complaints` — Reklamacje (order/complaint/overview.twig, from_order.twig, non_product.twig)

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste | `GET /shops/{s}/material-complaints` | dashboard.js:11001-11014 `rcHistorique`, cartes 10826-10848 (lu via `/consultant/shops/material-complaints`) | présente | — |
| Filtre statut NEW/IN_REVIEW/ACCEPTED/REJECTED | côté client | filtres toutes / en attente / sans suite / réglées / refusées | présente | — |
| Filtre fournisseur, compteur | côté client | — | absente | filtre fournisseur |
| Colonnes clé réclamation + date, fournisseur+produit+SKU, clé commande + motif, qté+unité, statut + mise à jour, nb pièces jointes | — | cartes (produit, motif, statut, photos) | partielle | `complaint_key`, `order_key`, SKU |
| Fenêtre détail : `accepted_qty`, `compensation_method`, `requested_action`, `production_response`, `resolution_summary`, `description` | — | réponse partielle sur la carte | partielle | quantité acceptée, mode de compensation, action demandée |
| Voir les pièces jointes du panel | `GET /material-complaints/attachments/{uuid}/presigned-url` | photos stockées par le cockpit seulement | partielle | pièces jointes déposées depuis le panel |
| Nouvelle réclamation depuis une commande : fournisseur, `order_key`, `id_order`, livrée, matière, SKU, `product_quantity` (1 à la qté livrée en unité de base), `id_unit`, motif, description, pièces jointes ×2 (.jpg .jpeg .png .pdf .doc .docx) | `GET /material-complaint-reasons`, `POST /material-complaints` (+`contains_attachments`), `POST /material-complaints/{id}/attachments` (multipart) | dashboard.js:10921-10998 `rcFormulaire`, reclamations_magasin.php:451-550 `wr_reclamation_creer` (photo obligatoire ≤4 images, scan code-barres, requested_action REPLACEMENT, complaint_type PRODUCT) | partielle / erreur | plafond de quantité, PDF/DOC ; liste des livraisons (§E2) |
| Réclamation hors produit : fournisseur (obligatoire), commande liée (DELIVERED du fournisseur), motif, description (facultative), 2 pièces jointes jpeg/png, nouvel essai d'envoi (`retry_complaint_id`), finalisation | `GET /material-non-product-complaint-reasons`, `POST /material-complaints/non-product`, `POST /material-complaints/{id}/attachments`, `POST /material-complaints/{id}/finalize-export` | achats.js:475-496 `pageHors`, achats.php:1137-1159 (commandes NEW/IN_TRANSIT + DELIVERED, 60 ; texte ≥5 car. obligatoire ; libellé « deux au plus » mais serveur garde 4) | partielle | nouvel essai d'envoi des pièces jointes ; texte obligatoire en plus |
| Lien vers commandes reçues | — | — | présente (onglet) | — |

## 15. Routes `core/Routes/Material*` sans page de menu

| Route du panel | Appel API | Au dashboard | État |
|---|---|---|---|
| Packs (`/ajax/packs`, assignPack) | `POST /shops/{s}/material-packs`, `PATCH /shops/{s}/material-suppliers/{f}/packs/{p}`, `GET /shops/{s}/materials/{m}/packs` | — | code mort au panel |
| Fournisseurs d'une matière | `GET /shops/{s}/material-suppliers/materials/{m}` | filtre fournisseur (Matières) | présente |
| Config de commande fournisseur | `GET /material-suppliers/{f}/order-config` | — | absente (lue par le panel dans la nouvelle commande) |
| `PATCH /ajax/material-suppliers/${idSupplier}/connection-token` | — | — | route cassée au panel (§E8) |
| Factures / notes de crédit fournisseur | — | — | voir l'audit Factures |

---

## Absentes et partielles, par importance

### Bloquant
1. Réclamation produit : livraisons proposées = seulement `/material-suppliers/{f}/upcoming-deliveries` + déjà réclamées ; « réclamer » depuis Reçues retombe sur une autre livraison → lire `GET /shops/{s}/orders?status=DELIVERED` (compte magasin) et refuser si l'id n'est pas trouvé.
2. Frais de port faux (toujours offerts) dans Fournisseurs et Nouvelle commande → lire `freight_cost` / `fee_amount` et `max_order_value` de `GET /shops/{s}/material-suppliers/{f}/delivery-terms`.
3. Inventaire scanner envoyé au format manuel → `POST /shops/{s}/materials/stocktakings` avec `elements` par code {code,id_package,id_material,name,package_size_in_base_unit,id_unit,quantity,total_quantity_in_base_unit}, `type:SCANNER`.

### Gênant
4. Commandes complémentaires absentes → `GET /shops/{s}/supplement-orders`, `GET /supplement-orders/{id}/document?id_shop=`, `PATCH /supplement-orders/{id}/archive?id_shop=`.
5. Détail d'exécution fournisseur (transport, comparaison, motif de refus) → `GET /shops/{s}/orders/{id}/supplier-fulfillment`.
6. Documents fournisseur et CMR → `GET …/supplier-fulfillment/documents`, `…/documents/{doc}`, `…/documents/cmr/status`.
7. Réception : édition du prix pack et prix OPEN géré → champ `pack_price` de `POST /orders/{id}/delivery` (règle `suggested_base_unit_price_net`).
8. Réception : résultat recalcul des coûts / produits exclus non affiché → lire `success_recalculate_costs`, `excluded_unmapped_products` de la réponse.
9. Livraison libre : commentaire, fournisseur et date par ligne, unité → `comment`, `id_supplier`, `delivery_date`, `id_unit` par item de `POST /shops/{s}/manual-open-deliveries`.
10. Livraison libre : créer un fournisseur OPEN → `POST /vies/lookup`, `POST /shops/{s}/manual-open-suppliers`.
11. Reçues : filtre par matière et historique > 120 → `GET /shops/{s}/orders/materials`, `GET /shops/{s}/orders?status=DELIVERED&id_material=` ; retirer le `array_slice`.
12. Inventaire manuel : non compté = stock actuel (panel : 0) et pas d'ajout des matières hors stock → aligner `elements` de `POST /shops/{s}/materials/stocktakings` ; `GET /shops/{s}/materials`.
13. Modifier le dernier inventaire → `PATCH /stocktakings/{id}` {elements,id_employee,type}.
14. Retirer un code scanné → côté client avant `verify-codes`.
15. Commande sous le minimum non bloquée → bloquer sous `min_order_value` comme `POST /material-requisitions/{id}/convert`.
16. Détail réclamation (quantité acceptée, compensation, action, clés) et filtre fournisseur → champs de `GET /shops/{s}/material-complaints` ; pièces jointes panel → `GET /material-complaints/attachments/{uuid}/presigned-url`.
17. Réclamation produit : quantité non plafonnée, PDF/DOC refusés → borne `delivered_quantity_in_base_unit`, `POST /material-complaints/{id}/attachments`.
18. Hors produit : pas de nouvel essai d'envoi des pièces jointes → `POST /material-complaints/{id}/attachments` puis `finalize-export`.
19. Lots de changement de prix (lecture + accusé) → `GET /price-change-batches/{b}/details`, `POST /price-change-batches/{b}/read`.
20. Contacts fournisseur (ajout, modification, suppression) → `POST /shops/{s}/material-suppliers/{f}/contacts`, `PATCH`/`DELETE /material-supplier-contacts/{id}`.
21. Demandes d'achat : type `stock_minimum`, demande globale, fournisseurs de la demande, markup → `GET /shops/{s}/material-requisitions/list`, `GET /material-requisitions/{id}/suppliers/{f}?include=materials`, `POST /material-requisitions/{id}/convert`.
22. Nouvelle commande : plafond stock fournisseur LIMITED, produit inactif → `supplier_available_packs` des orderable-items.
23. Édition du prix d'emballage → `PATCH /material-packagings/{p}/price`.

### Confort
24. Colonne allergènes, ID, catégorie, filtre source (Matières) → `GET /shops/{s}/materials`.
25. Tarifs : vue tous fournisseurs, prix unitaire, TVA, graphique, filtre statut de vente → `…/price-lists/global/schedule?include_history=1`, `…/shops/{s}/price-lists/schedule`.
26. Proforma → `GET /material-orders/{id}/proforma/presigned-url`.
27. Badge split, colonne livraison planifiée, in_transit → supplier-fulfillment / `include=in_transit`.
28. Nouvelle commande : jours 61-90, prévision 50-300, date libre, filtres périodes de disponibilité, quantités nulles.
29. Inventaire manuel : recherche, tri, boutons taille de pack (`GET /materials/pack-options`), PDF auto.
30. Aperçu palettes, téléphone du contact dans la fenêtre e-mail, messages dédiés (DELIVERY_SHIPMENT_UPDATED, MANUAL_DELIVERY_UNIT_NOT_SUPPORTED), confirmation livraison libre.

## Erreurs de code vues

- **E1** `achConditions` (panel/src/achats.php:166-177) lit les paliers `min_order_value|from|threshold` et `delivery_cost|cost|fee` ; le panel utilise `max_order_value` + `freight_cost` (new_by_supplier) et `fee_amount` (convert_by_supplier). Ni `freight_cost` ni `fee_amount` ne sont lus → frais toujours 0, totaux faux.
- **E2** `rcRefsMagasin` (panel/src/reclamations_magasin.php:227-313) ne liste pas les livraisons livrées non encore réclamées ; « réclamer » depuis Reçues (achats.js:603 → dashboard.js:331-334) puis `rcLivraison` (dashboard.js:10870-10873 : `L.find(...) || L[0]`) rattache en silence la réclamation à une autre commande.
- **E3** Inventaire scanner (achats.php:1105-1116 + `achInventaireElements` 374-388) : éléments au format manuel pour tout le stock avec `type:'SCANNER'`, au lieu des lignes par code du panel.
- **E4** `achInventaireElements` (achats.php:374-388) : non compté = stock actuel alors que le commentaire dit « comme material/stocktaking/manual » (le panel envoie 0).
- **E5** Livraison libre : le serveur accepte `commentaire` (achats.php:429-443) mais achats.js:600 n'envoie que matière, colis, taille, prix.
- **E6** Archiver proposé pour toutes les commandes en cours (achats.js:256), le panel seulement pour les commandes intégrées.
- **E7** Minimum/jour : corps sans `id_material` (achats.php:1097-1103), le panel l'envoie (mineur).
- **E8** Panel (hors dashboard) : route `/materials/requisitions/history` → méthode `history` absente de `RequisitionController` ; route `MaterialSupplier` `PATCH /ajax/material-suppliers/${idSupplier}/connection-token` : chemin littéral `${idSupplier}` et méthode `reloadConnectionToken` absente du `SupplierController` ; `assignPack` commence par `return;`.
- Mineur : `ep_fournisseurs_reclamations` lit encore la table `shops` en SQL direct (`Db::rows`) pour les noms (écart à la règle « tout par l'API TF Buddy »).

## Source mémoire
Lu en mémoire (dépôt consultant_bo) : `project_reclamations_unite_panel_erp.md` (pièces jointes `POST /material-complaints/{id}/attachments` répondaient 200/null sans rien garder, hypothèse `contains_attachments=1`, PR #456/#459/#460 ; écart d'unité panel/ERP → INVALID_COMPLAINT_ACCEPTED_QUANTITY) et `feedback_tout_par_api_tfbuddy.md` (règle « tout par l'API TF Buddy »). Tout le reste est vérifié dans le code.
