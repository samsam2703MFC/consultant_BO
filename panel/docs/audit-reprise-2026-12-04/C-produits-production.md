# Audit C — Produits, prix, périodes, pertes, production

Périmètre : `/products` (liste, fiche, recettes, sous-recettes, prix, portions, stock), `/products/sale-diagnostics`,
`/products/price-list`, `/product-availability-periods`, `/products/waste`, `/production` (ShopProductionRoutes,
WeeklyTemplateRoutes, ProductionReconciliationRoutes) et l'analyse de planification de la production.
Panel : `/home/user/TFB-Panel` (`core/Routes/Product/*`, `core/Routes/Production/*`). Dashboard : `panel/src/*.php`,
`panel/public/produits/produits.js`, `panel/public/production/*`, `dashboard.js`.
Lecture seule : aucun fichier des dépôts modifié, aucun appel réseau.

Au dashboard, Vendre › Produits a six onglets `?pr=` (dashboard.js:8130 `pdOnglets`) : Développement (dashboard.js:5817
`rendProduits`), Tarifs, En caisse, Périodes, Stock, Pertes. Au téléphone, seul Développement est montré, alors que
`/products` est `pwa:true` au panel. Les lectures passent par `achLire` / `achParallele`, les écritures par `achEcrire`,
avec le compte TF Buddy du magasin. Les prix ont un seul écrivain, `pxpEcrire` (`panel/src/prix_produit.php`).

Note venue de la mémoire (`feedback_tout_par_api_tfbuddy`) : toute donnée TF Buddy se lit et s'écrit par l'API, jamais en
SQL direct. Elle sert à juger `recette_produit.php` plus bas.

---

## 1. `/products` — liste du catalogue

Panel : `views/product/manage.twig`, `product-sale-diagnostics.js`, `product-stock/editor.twig`.
Lit `GET /shops/{s}/products/available?include=portions` et `GET /shops/{s}/products/sale-diagnostics`.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Recherche, filtre de catégorie, filtre de statut en caisse, pagination par 15 | lecture locale de `available?include=portions` | Développement (dashboard.js:5817) et Tarifs (produits.js:143) | présente | — |
| PDF des allergènes | `GET /products/allergens/document` | — | absente | bouton et passage par `DashDoc` |
| Liens vers `/recipes` et `/subrecipes` | — | — | absente | voir §3 |
| Badge de vente et modale de diagnostic | `GET /shops/{s}/products/{id}/sale-diagnostics` | En caisse (produits.js:194 ; produits_tfb.php:318) | partielle | le détail lit la mauvaise forme de réponse (erreur n° 1) |
| Modale des périodes du produit | `available?include=availability_periods` | Périodes (produits.js:208) | présente | — |
| Modale de prix : prix du produit | `PATCH /shops/{s}/products/{p}/price` {id_product, portion_price} | Tarifs, `pxpEcrire` (prix_produit.php) | présente | le dashboard en fait plus (arrondi aux 5 centimes, aperçu, refus au-dessus du maximum, trace `panel_prix_modif`) |
| Modale de prix : prix des portions | `PATCH /shops/{s}/product-portions/{id}/price` {price} | Tarifs, `pxpEcrire` | présente | — |
| Comptage du stock dans la modale | `POST /panel/shops/{s}/inventory/{p}` {in_stock, expected_in_stock, expected_initialized_at, expected_movement_id, idempotency_key} | Stock (produits.js:343 ; produits_tfb.php:604-650) | partielle | entiers seulement (le service accepte 4 décimales) ; pas de reprise d'une écriture en attente (le panel la garde en sessionStorage) |
| Lien « stock » vers les mouvements du produit | `GET /panel/shops/{s}/inventory/movements?product_id=` | Stock › Mouvements (produits.js:248) | absente | le serveur accepte `produit`, le JS ne l'envoie jamais |
| Détails de la recette (coût) | `GET /shops/{s}/products/{id}/cost-breakdown` | fenêtre du coût de Tarifs | partielle | recette et emballage en TTC seulement |
| Lien vers la fiche produit | — | Développement › « Fiche complète » (dashboard.js:9002) | présente | — |
| Accès au téléphone | — | seul Développement | partielle | Tarifs, En caisse, Stock, Pertes au téléphone |

## 2. `/products/{id}` — fiche produit

Panel : `views/product/details.twig`. Lit `GET /shops/{s}/products/{id}?include=manufacturing_cost`.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Coût de fabrication : entier et portions ; recette et emballage en net et brut ; statut ; contexte | `?include=manufacturing_cost` | `ficheOuvrir` (dashboard.js:9002) | partielle | net et brut, statut et contexte du coût |
| Attributs : TVA, poids, conservation, positionnement, en vente, végétarien, divisible, préparation avant vente, prix conseillé, prix, quantité par étiquette, durée de vie | même lecture | — | absente | bloc d'attributs en lecture |
| PDF de la fiche technique | `GET /products/{id}/technical-sheet` | — | absente | bouton (la formation a `/formation/ref/fiches` en `technical-sheet/raw`, mais pas dans `ACCES_FRANCHISE`, shared/src/acces.php:42) |
| Compétences requises | même lecture | — | absente | — |
| Calcul de la recette, allergènes par ingrédient, coût complet / partiel / référence | `GET /shops/{s}/recipes/{rid}/cost`, `GET /recipes/{rid}` | `ficheRecette` (dashboard.js:9282) via `recette_produit.php` | partielle | allergènes ; la recette est lue en SQL dans les tables de TF Buddy (`product`, `unit`, `material_category`…) avec repli sur l'API — écart à la note de mémoire |
| Emballage et son coût | `GET /packages/{id}`, `GET /shops/{s}/packages/{id}/cost` | fenêtre du coût de Tarifs | partielle | détail de l'emballage |
| Ratios FC et emballage | calculés | `ficheOuvrir` | présente | — |
| Photos (principale et 3 secondaires) | même lecture | — | absente | — |
| (en plus au dashboard) « Adapter mon prix de vente » | `pxpEcrire` | `ficheAdapter` (dashboard.js:9223) | — | demande au helpdesk si le prix dépasse le maximum |

## 3. `/recipes` et `/subrecipes`

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste des recettes avec coût net et brut | `GET /shops/{s}/recipes` | — (Achats › Matières ne montre que le nombre de recettes par matière) | absente | la liste |
| Bouton « recalculer » (avec confirmation) | `POST /shops/{s}/recipes/recalculate` | — | absente | — |
| Liste des sous-recettes | `GET /subrecipes` | — | absente | — |
| PDF de la fiche technique d'une sous-recette | `GET /subrecipes/{id}/technical-sheet` | — | absente | — |

## 4. Stock — `/products/stock` et `/products/stock/movements`

Panel : `StockController`, `product-stock/*`.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste : recherche (aussi par #id), filtre de suivi, physique / réservé / disponible | `GET /panel/shops/{s}/inventory` | Stock (produits.js:223 `pageStock` ; produits_tfb.php:371) | partielle | les produits avec `inventory_tracking_enabled` faux sont masqués au lieu d'être filtrables ; recherche par #id |
| Modification du stock | `POST /panel/shops/{s}/inventory/{p}` (champs au §1) | produits.js:343 `enregistrerCompte` | partielle | décimales |
| Mouvements : filtres from, to, direction, type (PRODUCTION / WASTE / SALE / RETURN / ADJUSTMENT) | `GET /panel/shops/{s}/inventory/movements` | produits.js:248 `pageMouvements` ; produits_tfb.php:383 | présente | — |
| Filtres q, reason, product_id | même appel | — | absente | recherche, raison, produit |
| Chiffres clés received / sold / waste / adjustment_count ; alerte `incomplete_count` | même appel | à vérifier dans `pageMouvements` | partielle | alerte des mouvements incomplets |
| Page suivante | `next_cursor` | — (« resserrez la période ») | absente | suivre `next_cursor` |
| Ligne de détail : source_reference, source, utilisateur, appareil | même appel | — | absente | — |
| Export CSV avec tous les filtres | `GET …/inventory/movements/export` | original seulement | partielle | n'envoie que from, to et direction=all |

## 5. `/products/sale-diagnostics`

Panel : `SaleDiagnosticController`. `GET /shops/{s}/products/sale-diagnostics` et `GET /shops/{s}/products/{id}/sale-diagnostics`.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste, recherche, filtre de statut, nombre de blocages | liste | En caisse (produits.js:173 ; produits_tfb.php:302) | présente | — |
| Modale : contrôles (code, passed, owner), stock, variantes (prix, prêt), périodes, generated_at | détail | produits.js:194 ; produits_tfb.php:318-343 | partielle | lecture à la mauvaise profondeur : `data.products[0]` au panel, `data` au dashboard (erreur n° 1) |
| Réessayer, raccourcis vers prix / stock / périodes | — | liens d'onglet | présente | — |

## 6. `/products/price-list` — tarifs

Panel : `PriceController`, `price/manage.twig`, `price-list-diagnostics.js`.
Lit `GET /shops/{s}/products/available?include=availability_periods,current_period,portions,economics&date`.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Recherche, statut en caisse, catégories repliables avec statistiques | lecture | Tarifs (produits.js:143 ; produits_tfb.php:258) | présente | — |
| Sélecteur de date | `?date=` | produits_tfb.php:258 l'accepte | absente | le JS n'envoie pas la date |
| Pastilles des périodes actives (filtre) | `include=current_period` | — | absente | — |
| Coût (recette, emballage, matières manquantes), TVA | `economics` | Tarifs | présente | — |
| Prix modifiable (produit et portions) | voir §1 | `pxpEcrire` | présente | le dashboard refuse au-dessus du maximum ; le panel ramène le prix du produit au maximum sans le dire |
| Prix conseillé × coefficient, maximum | `economics` | Tarifs | présente | — |
| Marge réelle contre marge attendue (`expectedMargin`) | `economics` | — | partielle | la marge attendue |
| Prix des concurrents (min / max / observations, 180 jours) | `GET /shops/{s}/benchmarks/analysis/my-products/competitors?date_from&date_to` (AnalyseRepository) | — | absente | colonne |
| Détail en caisse ; fenêtre du coût | voir §5 et §1 | présents | partielle | erreur n° 1 ; TTC seulement |
| PDF : type b2b / shop | `GET /shops/{s}/products/price-list/document?…&type` | produits.js | partielle | le JS n'envoie jamais `public=b2b` : pas de liste B2B |
| PDF : langues fr / nl / it / pl / en | `lang_code` | produits.js | partielle | it et pl |
| PDF : date ou liste générale sans date | `date` | — | partielle | liste générale |
| PDF : cases des catégories (toutes cochées) | `category_ids` | une catégorie ou toutes | partielle | choix de plusieurs catégories |
| (en plus) arrondi aux 5 centimes, aperçu, filtres hors maximum / sans prix / sous coefficient / marge négative / coût à compléter / pas en caisse | — | Tarifs | — | — |

## 7. `/product-availability-periods`

Lit `GET /product-availability-periods`.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste, filtre de statut | lecture | Périodes (produits.js:208 ; produits_tfb.php:346), en cours / toutes | présente | — |
| Recherche ; filtre récurrent / ponctuel | — | — | absente | — |
| Colonne photo du webshop | lecture | colonne Webshop | partielle | lit `webshop_active`, pas la photo |
| PDF d'une période | `GET /shops/{s}/product-availability-periods/{id}/products/document` | par ligne | présente | — |
| Cases à cocher et PDF groupé | `POST /shops/{s}/product-availability-periods/products/document` {ids} | — | absente | — |
| (en plus) nombre de produits du magasin par période | — | produits_tfb.php:346 | — | — |

## 8. `/products/waste` — pertes

Panel : `WasteController`, `overview.twig`. Lit `GET /shops/{s}/products/waste?date_from&date_to`.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Dates ; raccourcis aujourd'hui / semaine / mois | lecture | Pertes (produits.js:264 ; produits_tfb.php:211-245, 402) : ce mois / mois dernier / 7 jours / deux dates | partielle | « aujourd'hui » (défaut au panel) |
| Chiffres clés : total jeté, total vendu, raison principale, CA net, CA jeté HT, coût recette jeté, pct_window_ca_over_recipe | lecture | Pertes | partielle | total vendu, pct_window ; raison principale recalculée à partir des raisons par produit |
| Tableau (recherche, tri, pagination) | lecture | tableau simple | partielle | recherche et tri |
| Filtres tous / 0–2 % / 2–5 % / >5 % | — | tous / >5 % / 2–5 % | partielle | 0–2 % |
| PDF général et complet | `GET /shops/{s}/products/waste-evidence/{general|full}/pdf?date_from&date_to` | Pertes | présente | — |
| Aide « une perte se déclare à la production » | — | texte | partielle | la déclaration de rebut TF Buddy n'existe pas au cockpit (§9) |

## 9. `/production` — production du magasin (ShopProductionRoutes)

Panel : `ProductionController`, `ProductionRepository`, `shop-production.js`, `shop-production-workspace.js`.
`/production` redirige vers le modèle de la semaine ; pages `?page=` params, plan, tracking, closing, ovens.
Dashboard : l'application `/production` du cockpit (`panel/public/production/production.js:28`, pages params / plan /
cloture / fours ; `panel/src/production_flux.php` : params 597, plan 720, clôture 1078/1157, fours 1754-1800) a son propre
moteur, ses réglages dans `ceo_app_setting`, et « Rien ne s'écrit au panel ». Le seul lien avec TF Buddy : le plan lit le
modèle de la semaine (`pfModele`) et la clôture valide le rapprochement (`pfVersRetours`, production_flux.php:441-470).
Onglets `?pf=` : dashboard.js:8576 (`PF_PAGES` params, modele, plan, cloture, retours, fours).

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Paramètres : cycles, parts, règles par jour, catégories, marge de sécurité, plaques et stock minimaux, obligatoires, impression | `GET/PUT /panel/shops/{s}/production/settings` | params du cockpit (production_flux.php:597), dans `ceo_app_setting` | absente (côté TF Buddy) | lecture et écriture des réglages TF Buddy |
| Ressources : fours (6 au plus), opérateurs, étapes | `GET/PUT /panel/shops/{s}/production/resources` | fours du cockpit | absente (côté TF Buddy) | — |
| Plan du jour | `PUT …/production/plans?date` | plan du cockpit (production_flux.php:720) | absente (côté TF Buddy) | — |
| Recalcul et régénération du plan | `POST …/production/plans/{id}/recalculate` et `/regenerate` | — | absente | — |
| PDF du plan sur 7 jours | `GET …/production/weekly-plan.pdf?date` | — | absente | — |
| Suivi : réceptions, réceptions par cycle (id_cycle_line, quantité) | `POST …/production/receipts`, `POST …/production/receipts/cycle` | — | absente | mouvements PRODUCTION |
| Corrections et affectations des réceptions | `POST …/receipts/{id}/corrections`, `…/receipts/{id}/assignment` | — | absente | — |
| Nouvelle tentative des ventes | `POST …/production/sales/retry` {date, expected_day_revision} | — | absente | — |
| Retours physiques | `POST …/production/physical-returns`, `GET …/physical-returns/sales` | production-tfb.js:264-283 ; production_tfb.php:485-517 | présente | mêmes champs |
| Déclaration de rebut | `POST …/production/waste` {date, expected_day_revision, comment, lines} | — | absente | — |
| Journal des événements | `GET …/production/events` | — | absente | — |
| Clôture | `POST …/production/closing` {date, expected_day_revision, lines, comment, execution_exceptions, event_resolutions} | clôture du cockpit (production_flux.php:1078/1157), sans écriture TF Buddy | absente (côté TF Buddy) | — |
| Corrections de clôture | `POST …/production/closing/{id}/corrections` | — | absente | — |
| Fours : simulation et planning | `POST …/production/simulate`, `PUT …/production/schedule?date` | fours du cockpit (production_flux.php:1754-1800) | absente (côté TF Buddy) | — |
| Espaces de travail | `GET …/tracking/workspace`, `GET …/closing/workspace` | — | absente | — |

## 10. Modèle de la semaine (WeeklyTemplateRoutes)

Panel : `WeeklyTemplateController` / `Repository`, `production-weekly-template.js`.
Dashboard : production-tfb.js:95-200 ; production_tfb.php:113-160, 240-270, 302-330, 425-445.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Grille de la semaine | `GET /panel/shops/{s}/production/weekly-template?date` | navigation par semaine | présente | — |
| Propositions dans chaque case (chargées par lots) | `GET …/weekly-template/statistics?date&products&mode=product` | production_tfb.php:240-270 | partielle | propositions sur toutes les lignes au chargement |
| Enregistrement d'un produit | `PUT …/weekly-template/products/{id}` {expected_revision, weekdays, overrides[{date, quantity}]} | production_tfb.php:302-330 | partielle | un jour vide part à `null` ; le panel exige chaque jour ou prend la proposition (erreur n° 3) |
| « Utiliser la proposition » jour par jour | — | « Compléter les cases vides » | présente | — |
| Filtres durée de vie (plusieurs), groupe / catégorie / secteur, période ou « sans période », obligatoires all / mandatory / optional, recherche, tout effacer | — | tous / à compléter / obligatoires / saisonniers, une seule durée de vie, recherche | partielle | groupe, catégorie, secteur, période, « optional », plusieurs durées |
| Aperçu de la 1re fournée | `GET …/production/settings?scope=plan` | — | absente | — |
| Export PDF : choix des jours et des durées de vie | `GET …/weekly-template/pdf?days&shelf_lives&mandatory` | production_tfb.php:425-445 | partielle | choix des jours et de plusieurs durées |

## 11. Rapprochement (ProductionReconciliationRoutes)

Panel : `ProductionReconciliationController`, `production-reconciliation.js`.
Dashboard : production-tfb.js:204-262 ; production_tfb.php:181-227, 452-480.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Lecture du jour | `GET /shops/{s}/production-reconciliation?date` | production_tfb.php:181-227 | présente | sku et heure du comptage Kitchen non affichés |
| Validation | `POST …/production-reconciliation/approve` {date, version, request_id, lines[{product_id, confirmed_quantity, reason?, recounted_now?}]} | production_tfb.php:452-480 | présente | mêmes champs |
| Recherche ; plage activité / tout ; filtre de statut ; fenêtre de revue | — | filtre de statut | partielle | recherche, plage activité / tout |
| Bascule du pilote | `PATCH …/settings` (seulement si `show_settings`) | — | sans objet | pas montrée au franchisé au panel non plus |
| Ventes physiques | `GET …/physical-returns/sales` | production_tfb.php | partielle | s'arrête à 100, sans curseur |

## 12. Planification de la production (analyse, hors menu au panel)

Panel : `controllers/Analysis/ProductionPlanningController.php`, `views/analysis/production_planning.twig`.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Analyse par période, jours de semaine, tranches de la journée | `GET /shops/{s}/statistics/production-planning?date_from&date_to&week_days&use_dayparts` | — | absente | — |
| PDF | `GET /shops/{s}/reports/sales/production-planning/products/pdf` | — | absente | — |
| CSV du planogramme brut | `GET /shops/{s}/production/raw-planogram/csv?date_from&date_to` | — | absente | — |

---

## Absentes et partielles, par importance

### Bloquant (si le grand livre de production TF Buddy du magasin est actif)
- Réceptions de production par cycle : `POST /panel/shops/{s}/production/receipts/cycle` (et `/receipts`).
- Déclaration de rebut : `POST /panel/shops/{s}/production/waste` {date, expected_day_revision, comment, lines}.
- Clôture du jour : `POST /panel/shops/{s}/production/closing` {…, execution_exceptions, event_resolutions}.
- Détail En caisse à corriger : lire `data.products[0]` de `GET /shops/{s}/products/{id}/sale-diagnostics`.

### Gênant
- Date des tarifs : envoyer `date` à `GET /shops/{s}/products/available?…&date`.
- PDF des tarifs B2B, it, pl, sans date, plusieurs catégories : `GET /shops/{s}/products/price-list/document?type=b2b&lang_code&category_ids`.
- PDF des allergènes : `GET /products/allergens/document`.
- Fiche technique : `GET /products/{id}/technical-sheet`.
- Mouvements : `next_cursor`, `q`, `reason`, `product_id`, ligne de détail, CSV avec tous les filtres (`GET /panel/shops/{s}/inventory/movements[/export]`).
- Comptage du stock en décimales : `POST /panel/shops/{s}/inventory/{p}` {in_stock à 4 décimales}.
- PDF groupé des périodes : `POST /shops/{s}/product-availability-periods/products/document` {ids}.
- Modèle : jour vide jamais à `null` ; filtres groupe / catégorie / secteur / période / optional (`PUT …/weekly-template/products/{id}`).
- Paramètres, ressources et plan TF Buddy : `GET/PUT …/production/settings|resources`, `PUT …/plans?date`, `POST …/plans/{id}/recalculate|regenerate`, `GET …/weekly-plan.pdf`.
- Corrections de réception et de clôture, nouvelle tentative des ventes, journal : `POST …/receipts/{id}/corrections`, `…/closing/{id}/corrections`, `…/sales/retry`, `GET …/events`.
- Produits au téléphone (Tarifs, En caisse, Stock, Pertes).

### Confort
- Prix des concurrents : `GET /shops/{s}/benchmarks/analysis/my-products/competitors?date_from&date_to`.
- Marge attendue (`expectedMargin`) dans `economics`.
- Recettes et recalcul : `GET /shops/{s}/recipes`, `POST /shops/{s}/recipes/recalculate` ; sous-recettes : `GET /subrecipes`, `GET /subrecipes/{id}/technical-sheet`.
- Fiche produit : attributs, compétences, photos, allergènes, coût net et brut (`GET /shops/{s}/products/{id}?include=manufacturing_cost`).
- Pertes : filtre 0–2 %, « aujourd'hui », total vendu, pct_window, recherche et tri.
- Périodes : recherche, filtre récurrent, photo du webshop.
- Rapprochement : recherche, plage activité / tout, sku et heure Kitchen, ventes physiques au-delà de 100.
- Modèle : aperçu de la 1re fournée (`settings?scope=plan`), choix des jours et durées dans le PDF.
- Fours TF Buddy : `POST …/production/simulate`, `PUT …/production/schedule?date`.
- Analyse de planification et CSV du planogramme (§12).

## Erreurs de code vues

1. **Détail En caisse lu à la mauvaise profondeur** — `panel/src/produits_tfb.php:318-343` (`ep_produits_caisse_detail`)
   lit `checks`, `variants`, `periods`, `inventory` dans `data` ; le panel les lit dans `data.products[0]`
   (`product-sale-diagnostics.js`, `manage.twig loadPreviewFacts`). Avec la vraie réponse : aucun contrôle, stock
   « jamais compté ». Le banc `docs/maquettes/clients-panel/banc/produits_sim.php:131` simule la mauvaise forme, donc le
   test ne le voit pas.
2. **Type et signe des mouvements** — `pdtMouvement`, `panel/src/produits_tfb.php:200` : le type est pris dans
   `source ?? type`, alors que le panel affiche `source` comme origine ; le type est probablement `movement_type` (à
   vérifier sur une réponse réelle). Le signe vient de `stock_quantity_delta ?? quantity` sans tenir compte de
   `direction` : une sortie sans delta s'afficherait en positif.
3. **Modèle de la semaine** — un jour vide est envoyé à `null` dans `PUT …/weekly-template/products/{id}` ; le panel
   l'interdit (proposition ou erreur), risque de refus 422.
4. **PDF des tarifs** — `public=b2b` n'est jamais envoyé depuis `produits.js` : la liste B2B n'est jamais produite.
5. **Lecture SQL des tables TF Buddy** — `panel/src/recette_produit.php` lit `product`, `unit`, `material_category`… en
   SQL (repli sur l'API). Écart à la règle « tout par l'API TF Buddy » (note de mémoire `feedback_tout_par_api_tfbuddy`).
6. **Accès** — `/formation/ref/fiches` (fiches techniques) hors de `ACCES_FRANCHISE` (`shared/src/acces.php:42`) : le
   franchisé n'a aucune fiche technique.
7. Côté panel (hors dashboard) : `AvailabilityPeriodRepository::getById` utilise `$response` non défini.
