# Audit fonctionnel — 5 · Produits et production (04/12/2026)

Le dashboard magasin face au panel TF Buddy : Produits (Tarifs, fiche, En caisse, Périodes, Stock, Pertes), Production
(Modèle de la semaine, Retours) et l'application `/production` (Clôture vers TF Buddy).

Comment c'est vérifié :
- **Vu au banc** : serveur `127.0.0.1:8415`, TF Buddy simulé (`produits_sim.php`, `production_sim.php`), Playwright sur
  `dashboard/index.html?shop=3&vue=produits|production`. Chaque formulaire a été rempli et envoyé, et la requête lue
  dans `banc-*-ecrit.json`. Les scripts sont dans le scratchpad, pas dans le dépôt.
- **Vu sur les vraies données** : le cockpit en ligne, en GET seulement, magasins 2, 3 et 4 :
  - la liste des prix du 03/12/2026 ;
  - les pertes de novembre 2026 ;
  - les périodes ;
  - le planning et le planogramme ;
  - le rapprochement.

  Chaque fois, face à l'original TF Buddy (`original=1`, ou l'API par le proxy). Les PDF sont lus avec `pdftotext`.
- **Déduit du code** : c'est dit chaque fois.

Aucune donnée personnelle n'est reprise ici. Les en-têtes des documents composés montrent des noms de gérants, et les
pertes détaillées montrent des noms d'employés : ils sont décrits, pas recopiés.

## Tarifs

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste : prix TTC, maximum, coût, TVA, prix des portions | `views/product/price/manage.twig:540-630` ; `GET /shops/{s}/products/available?include=…economics` | `produits_tfb.php:433` ; `produits.js:202` | **pareil** | **Vu**, magasin 3 au 03/12, face à `products/available` (proxy). Produits : 377/377. Prix : 377/377. Maximum : 377/377. TVA : 377/377. Prix des portions : 85/85. Coût = `manufacturing_cost.gross` : 372/377, comme le panel pour un produit non divisible. |
| Marge attendue | `manage.twig:601-630` (`expected_margin`) | `produits_tfb.php:144` | **pareil** | **Vu** : 377/377 égales. |
| Marge réelle | `ProductModel.php:270` (`calcMarge` : `economics.margin_percent`, et une formule à part pour les produits divisibles) | `produits_tfb.php:142` | **différent** | **Vu** : 373/377 égales. 4 sont cachées au dashboard : 3 produits divisibles (le panel calcule (prix − coût recette) / prix), et 1 au coût sous 0,005 €. Le panel affiche 2 décimales, le dashboard 1. |
| Changer le prix d'un produit | `manage.twig:1282-1330` → `PATCH /shops/{s}/products/{p}/price` (`ProductRepository.php:51-58`) | `produits.js:526-531, 479-492` ; `prix_produit.php:240-262` | **pareil** | **Vu au banc**. L'aperçu affiche « 4,90 € → 5,10 € TTC (5,12 € arrondi aux 5 centimes), soit 4,81 € hors TVA · maximum du réseau 9,90 € ». Le `PATCH` part avec `{id_product, portion_price:"5.10"}`, le message s'affiche, le prix relu est 5,10 €. L'arrondi aux 5 centimes est voulu (`panel/CLAUDE.md`, « un seul écrivain du prix »). |
| Prix au-dessus du maximum | Le produit est ramené au maximum sans le dire ; la portion est refusée (`manage.twig:1282-1325`) | `prix_produit.php` (422) ; `produits.js:177-183` | **différent (voulu)** | **Vu au banc** : « Au-dessus du prix maximum du réseau : 10,50 € TTC demandé, 9,90 € TTC au plus. », sans bouton Confirmer. Le refus est la règle décidée. |
| Prix mal tapé | `input type=number` | `prix_produit.php` | **pareil** | **Vu au banc** : « abc » donne « un prix en euros, deux décimales au plus ». |
| Prix d'une portion | `manage.twig:1336` → `PATCH /shops/{s}/product-portions/{id}/price` | idem | **pareil** | **Vu au banc** : `{price:"14.00"}`, avec le message. |
| Compte qui écrit le prix | L'utilisateur connecté | `prix_produit.php:259` `achEcrire` → `tfaAppel` (`tfb_appel.php:59-66`) | **différent** | **Déduit du code**. `btqBonMagasin` est vérifié avant l'écriture, mais si le compte du magasin reçoit un 401 ou un 403, `tfaAppel` réessaie avec les comptes du cockpit (consultant, puis admin). Cela contredit `panel/CLAUDE.md:167` (« le compte TF Buddy du magasin seul »). |
| Recalculer les coûts | `views/product/recipe/manage.twig:85` → `POST /shops/{s}/recipes/recalculate` (`RecipeRepository.php:16`) | `produits.js:535-537` ; `produits_tfb.php:1001` | **pareil** | **Vu au banc** : confirmation, puis « Coûts des recettes recalculés dans TF Buddy (45 recettes) ; les tarifs sont relus. » |
| Liste des prix : la fenêtre | `manage.twig:806-884` : type b2b / shop (b2b en premier, par défaut `ProductRepository.php:81`), langues fr / nl / it / pl / en, avec ou sans date, catégories | `produits.js:410-420, 541` | **différent** | **Vu au banc** : la fenêtre s'ouvre sur « Magasin (TTC) », alors que le panel s'ouvre sur les entreprises. Capture `captures/produits-tarifs-fenetre-defaut.png`. |
| Liste des prix : « Original TF Buddy », toutes catégories cochées (le défaut) | `ProductRepository.php:88` : `category_ids=` + les identifiants cochés | `produits.js:543-545` (`categories: toutes ? ''`) ; `produits_tfb.php:797-799` | **cassé** | **Vu en ligne**. `…/produits/document?type=tarifs&categories=&original=1` répond **404** « TF Buddy ne rend pas ce PDF (HTTP 404) » pour les magasins 2, 3 et 4. Avec les identifiants explicites : 200 (15 / 14 / 14 pages). Capture `captures/produits-tarifs-original-404.png` (la réponse en ligne, rejouée au banc). |
| Liste des prix IT, PL, ou « liste générale, sans date » | Idem | `produits_tfb.php:700` : ces cas vont toujours à l'original | **cassé** | **Vu en ligne**, même cause, avec toutes les catégories cochées : `lang=it` (magasin 3), `lang=pl` (magasin 2) et `sansdate=1` répondent 404. PL avec une seule catégorie : 200. |
| Liste composée FR : produits sans portion | — | `produits_tfb.php:822-840` | **pareil** | **Vu**, chiffre par chiffre face à l'original : 322/322 (magasin 2), 300/300 (3), 269/269 (4). |
| Liste composée B2B (HT, TVA, TTC) | — | idem | **pareil** | **Vu**, magasin 3 : 300/300 lignes identiques. |
| Liste composée : produits à portions | L'original ne donne que le prix entier (« Quiche Lorraine 24,90 € ») | `produits_tfb.php:833` : le prix entier n'est écrit que s'il n'y a pas de portion | **cassé** | **Vu** : le prix entier manque pour 39 produits (magasin 2), 39 (magasin 3) et 41 (magasin 4). Toutes les quiches n'ont que 1/2 13,90 € et 1/4 7,10 €. Captures `captures/produits-tarifs-compose-quiches.png` et `captures/produits-tarifs-original-quiches.png`. |
| Liste composée : produits listés | Le PDF de TF Buddy | `products/available` seul | **différent** | **Vu** : l'original a en plus 1 produit (magasin 2), 10 (magasin 3 : boisson, plats chauds…) et 14 (magasin 4 : plateaux, Saint-Honoré, sandwiches…), absents de `products/available` avec ou sans date. Pages : original 15 / 14 / 14, composé 11 / 11 / 10. |
| Liste composée : mentions | « Date de génération … / pour la date … », colonne « Prix brut », pied « Liste de prix valide au … susceptibles de changer sans préavis » | `doc_magasin.php` (gabarit) | **différent** | **Vu** : le composé dit « Prix au 03/12/2026 ». Sa case « Magasin » montre les noms des gérants au lieu du nom du magasin. L'adresse de l'émetteur répète le code postal sur deux lignes. Il n'y a pas de mention de validité. |
| Allergènes (PDF) | `/products/allergens/document` | `produits_tfb.php:783` (original tel quel) | **pareil** | **Vu en ligne** : 200, 7 pages. Au banc : 404, parce que le simulateur n'a pas cette route. |
| Prix à une autre date | `?date=` | `produits.js:600` | **pareil** | **Vu au banc** : `tarifs?date=2026-12-24`, puis le résumé « en vente le 24/12/2026 ». |

## Fiche produit

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Coût HT / TTC (recette, emballage, portions), détail élément par élément | `manage.twig:543-560` (le détail du coût) | `produits.js:424-445` ; `produits_tfb.php:460, 475` | **pareil** | **Vu en ligne**, 3 produits du magasin 3. Total de la fiche = `manufacturing_cost` de TF Buddy (3,99 €, 27,19 €, 9,61 €). La somme des lignes est égale au total. |
| Allergènes dans la fiche | Icônes et noms (`views/page_components/allergen_icon.twig`) | `produits_tfb.php:271` (`name` tel quel) ; `produits.js:435` | **différent** | **Vu en ligne** : TF Buddy rend des codes, et la fiche les affiche bruts (« cereals_gluten, eggs, milk »). Au banc, le simulateur donne des noms. |
| Fiche technique (PDF) | `/products/{id}/technical-sheet` | `produits_tfb.php:785-788` | **pareil** | **Vu en ligne** : 200, 2 pages. Au banc : 404 (route absente du simulateur). |
| Fiche technique d'une sous-recette | `/subrecipes/{id}/technical-sheet` | `produits_tfb.php:789-793` | **pareil** | **Vu au banc** : 200. |

## En caisse

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Vendables / pas en caisse, et ce qui manque | `GET /shops/{s}/products/sale-diagnostics` (`ProductRepository.php:44`) | `produits_tfb.php:498` ; `produits.js:236` | **pareil** | **Vu au banc** : « 23 vendables sur 45 · 22 pas en caisse : pas de prix (11), pas de période (11), plus de stock (10) », avec les filtres. En ligne, sans le compte du magasin, le refus est dit (« Les comptes du cockpit n'ont pas accès… »). |
| Détail d'un produit | idem | `produits_tfb.php:514` (lit `products[0]`, l'erreur E2 de l'audit de reprise est corrigée) | **pareil** | **Vu au banc** : prix, stock, périodes, et les liens « Changer le prix » / « Compter le stock ». |

## Périodes

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste des périodes | `AvailabilityPeriodRepository.php` | `produits_tfb.php:561` ; `produits.js:277` | **pareil** | **Vu en ligne**, magasin 3 : 15 périodes, 7 en cours. « Gamme Glace » (du 104 au 103 dans TF Buddy) s'affiche « toute l'année » : c'est une donnée de TF Buddy. |
| PDF d'une période | `…/product-availability-periods/{id}/products/document` (`AvailabilityPeriodRepository.php:37`) | `produits_tfb.php` (composé) + original | **pareil** / **différent** | **Vu**. Période 9 : 4 produits, prix égaux à l'original (l'original porte lui-même l'erreur « du 18/10/2026 do 10/12/2025 »). Période 8 : l'original a 15 produits, le composé 21, dont 6 « sans prix » en plus ; les 15 prix sont égaux. |
| PDF de plusieurs périodes | `POST …/product-availability-periods/products/document` (`AvailabilityPeriodRepository.php:41`) | `produits.js:558` (composé seul) | **différent** | **Vu au banc** : 200, composé, sans bouton « Original TF Buddy ». |

## Stock

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Comptage | `StockService.php:24-35` → `POST /panel/shops/{s}/inventory/{id}` `{in_stock, expected_in_stock, expected_initialized_at, expected_movement_id, idempotency_key}` | `produits.js:493, 562-565` ; `produits_tfb.php:1010-1033` | **pareil** | **Vu au banc**. Le corps part avec les mêmes clés, `in_stock:"12"`. Le bouton reste éteint sans la case « c'est le nombre compté » et pour −2 ; il s'allume pour 7,5. Message : « Stock de … : 12 (avant jamais compté) ». |
| Mouvements : sens, type, raison, dates, pages | `/panel/shops/{s}/inventory/movements` | `produits_tfb.php:598` ; `produits.js:327` | **pareil** | **Vu au banc** : `mouvements?du&au&sens=out`, les types (Production, Ventes, Pertes, Retours, Comptages) et les raisons. |
| Export CSV | `…/inventory/movements/export` (`StockRepository.php:18`) | `produits_tfb.php:750-765` ; `doc.js:93` (téléchargé directement) | **pareil** | **Vu au banc** : le fichier est téléchargé sous « Mouvements-de-stock_…_2026-11-28_2026-12-04.csv », 14 colonnes, séparateur `;`. |

## Pertes

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Chiffres de l'écran (totaux, catégories, produits) | `views/product/evidence/waste/overview.twig:135-260` ; `GET /shops/{s}/products/waste` (`WasteRepository.php:17-23`) | `produits_tfb.php:391, 636` ; `produits.js:372` | **pareil** | **Vu**, novembre 2026, face au PDF « general » de TF Buddy (détail sous ce tableau). Catégories : 19/19, 19/19, 13/13. Produits : 100/100, 90/90, 51/51. Raison principale égale. |
| Périodes rapides | Aujourd'hui / semaine / mois ; s'ouvre sur aujourd'hui (`overview.twig:101-112, 439-461`) | Aujourd'hui / 7 jours / Ce mois / Mois dernier ; s'ouvre sur « Ce mois » | **différent** | **Vu au banc** : premier appel `pertes?du=2026-12-01&au=2026-12-04`. |
| Filtres 0–2 %, 2–5 %, plus de 5 % | `overview.twig:211-214` | `produits.js:575` | **pareil** | **Vu au banc**. |
| Déclarer une perte | `shop-production-workspace.js:994-1016` → `POST /panel/shops/{s}/production/waste` (`ProductionService.php:93`) | `produits.js:501, 578-580` ; `produits_tfb.php:964-996` | **pareil** | **Vu au banc**. Corps : `{request_id, date, expected_day_revision, comment, lines:[{id_product, quantity:"2", reason:"expiration", expected_stock:"3", expected_last_movement_id}]}`. Mêmes raisons (expiration, damage, quality, tasting, other_waste) ; « autre » demande un commentaire ; seuls les produits comptés sont proposés. Message : « Perte enregistrée dans TF Buddy : 2 × … (date dépassée) ». Écart mineur : le panel présélectionne « abîmé », le dashboard ne présélectionne rien. |
| PDF synthèse (« general ») | `/products/waste-evidence/general/pdf` (`WasteRepository.php:25-29`) | `produits_tfb.php:885-906` | **différent** | **Vu**. Le composé titre « Part du chiffre d'affaires » 6,4 % / 5,5 % / 3,7 % (ventes perdues ÷ CA). TF Buddy, sous le même titre, donne 26,66 % / 1,69 % / 1,17 % (coût de production ÷ CA). Dans le composé, la colonne « Part » des catégories est la part des pertes, alors que chez TF Buddy c'est la part du CA. Le composé n'a pas de case « Chiffre d'affaires net ». Captures `captures/produits-pertes-compose-tuiles.png` et `captures/produits-pertes-original-tuiles.png`. Pages : 2 contre 4. |
| PDF détail (« full ») | `/products/waste-evidence/full/pdf` (`WasteRepository.php:31-35`) | `produits_tfb.php` (`pertes-detail`) | **différent** | **Vu**. Le composé tient en 3 pages, par produit. L'original fait 9 pages : la liste des incidents (employé, heure, raison) ; les raisons (magasin 3 : 314 incidents / 1 008 pièces « date dépassée », 4 / 38 « abîmé », 2 / 14 « qualité ») ; le top 5 ; les employés ; les heures. Le composé n'en a rien. TF Buddy n'est pas cohérent avec lui-même : 1 060 au total du « full », 1 061 au « general ». |
| Les deux originaux | idem | « Original TF Buddy » | **pareil** | **Vu en ligne** : 200, rendus tels quels. |

Les totaux de novembre 2026 sont identiques au dashboard et dans le PDF « general » de TF Buddy :

| Magasin | CA net | Pièces jetées | Ventes perdues HT | Coût de production | « Part » de TF Buddy | « Part » du composé |
|---|---|---|---|---|---|---|
| 2 | 149 745,92 € | 914 | 9 632,94 € | 39 928,51 € | 26,66 % | 6,4 % |
| 3 | 59 973,69 € | 1 061 | 3 271,72 € | 1 015,88 € | 1,69 % | 5,5 % |
| 4 | 56 418,54 € | 1 116 | 2 114,30 € | 662,46 € | 1,17 % | 3,7 % |

## Production › Modèle de la semaine

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Le modèle : semaine, jours, événement et sa date de référence | `GET /panel/shops/{s}/production/weekly-template?date` (`WeeklyTemplateRepository.php`) | `production_tfb.php:287` ; `production-tfb.js:134` | **pareil** | **Vu au banc** : 40 produits, 7 à compléter, 4 obligatoires, Saint-Nicolas le 06/12 (réf. 06/12/2025) ; semaine suivante `date=2026-12-11`. En ligne, les comptes du cockpit reçoivent 403 `PRODUCTION_ACTOR_FORBIDDEN`. |
| Six dernières semaines, proposition | `…/statistics?mode=product` | `production_tfb.php:297` ; `production-tfb.js:179-191` | **pareil** | **Vu au banc** : moyenne, jours vus / attendus, proposition par jour et pour l'événement. |
| Compléter les cases vides | `applySuggestions` (`production-weekly-template.js:228-234`) | `production-tfb.js:202` | **pareil** | **Vu au banc** : les cases vides prennent la proposition, la case tapée (3) reste ; un obligatoire a au moins 1. |
| Enregistrer | `save` (`production-weekly-template.js:242-272`) → `PUT …/weekly-template/products/{id}` | `production-tfb.js:210` ; `production_tfb.php:686` | **pareil** | **Vu au banc** : `{expected_revision:6, weekdays:[11,7,3,4,6,10,11], overrides:[{date:"2026-12-06", quantity:22}]}`. Une case laissée vide prend la proposition (7), comme au panel. « 2,5 » est refusé : « jeudi : un nombre entier de pièces, 0 ou plus ». |
| Liste de production (jours, durées de vie, obligatoires) | `production-weekly-template.js:33-55` → `…/weekly-template/pdf?days&shelf_lives&mandatory` (sans date) | `production-tfb.js:497-500` ; `production_tfb.php:505-530` | **pareil** | **Vu au banc**. Les paramètres partent (`jours=1..6&durees=MSL,LSL&obligatoire=mandatory`). Le composé et l'original répondent 200, et l'original part sans date, comme au panel. En ligne : **non vérifiable** (403, plus bas). |
| Analyse de planification (PDF) | `/shops/{s}/reports/sales/production-planning/products/pdf` | `production_tfb.php:541-560` | **pareil** | **Vu en ligne**, magasin 3 : le texte est identique entre le cockpit et le proxy (seul l'horodatage diffère). |
| Planogramme (CSV) | `/shops/{s}/production/raw-planogram/csv` (`ProductionPlanningRepository.php:28-31`) | `production_tfb.php:550-554` ; `production-tfb.js:84-86` | **pareil** (contenu) / **différent** (ouverture) | **Vu en ligne** : le fichier est identique (md5 égal). **Vu au banc** : le CSV s'ouvre dans la visionneuse des PDF, qui reste vide, et Chrome télécharge en même temps un fichier au nom aléatoire (`cc404616-….csv`). Capture `captures/produits-planogramme-visionneuse.png`. |

## Production › Retours

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Rapprochement du jour (lecture) | `ProductionReconciliationController.php` | `production_tfb.php:448` ; `production-tfb.js:246` | **pareil** | **Vu au banc** : 15 produits, 2 écarts, 1 à recompter, les filtres « avec activité / tout ». **Vu en ligne** : magasins 2 et 3 « hors pilote » (127 et 87 lignes) ; magasin 4 ouvert, pilote (84 lignes), avec l'alerte « aucune journée enregistrée dans Kitchen ». |
| Valider (recompté, raison, revue) | `production-reconciliation.js:478-502` → `POST /shops/{s}/production-reconciliation/approve` | `production-tfb.js:292-310` ; `production_tfb.php:723` | **pareil** | **Vu au banc**. « Recompté » sans raison est refusé (« dites pourquoi il a été recompté »), −5 aussi. La revue affiche « 3 produits verront leur stock ajusté ». Corps : `{date, version, request_id, lines:[{product_id, confirmed_quantity:"2.5"}, {…, reason, recounted_now:true}]}`. |
| Retour physique d'une vente | `ProductionService.php:91` → `POST /panel/shops/{s}/production/physical-returns` | `production-tfb.js:336-360` ; `production_tfb.php:767` | **pareil** | **Vu au banc**. Le bouton reste éteint sans « revendable / jeté ». La raison est obligatoire. 99 est refusé (« Au plus 2 »). Corps : `{request_id, date, expected_day_revision, sale_movement_id, quantity:"1", disposition:"resalable", reason, expected_stock:"30.0000", expected_last_movement_id}`. Message : « remis en stock (stock 31) ». |
| Ventes au-delà des cent premières | Curseur de TF Buddy | `production-tfb.js:327` | **pareil** | **Vu au banc** : `ventes?curseur=page-2`. |
| Registre : relancer les ventes | `sale-retry` (`ProductionService.php:90`) → `…/production/sales/retry` | `production_tfb.php:882` | **pareil** | **Vu au banc** : `{request_id, date, expected_day_revision}`, puis « 1 vente appliquée ». |

## Application `/production` : Plan et Clôture vers TF Buddy

L'application n'est **pas servie au banc** : `banc.php` ne charge pas `production_flux.php`. Tout ce qui suit est
**déduit du code**, avec `php panel/bin/tests_production.php` (150 ok, doublures de `pfVersCloture` et `pfVersRetours`).

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Clôture du jour dans TF Buddy | `shop-production-workspace.js:1170-1195` ; `ProductionService.php:94, 100` (`closing`, plus `execution_exceptions` et `event_resolutions` en option) | `production_flux.php:531-590` (`ptfEcrire`, compte du magasin seul) | **pareil** (déduit) | Mêmes clés, au jour ouvert : `request_id, date, expected_day_revision, lines[{id_product, expected_stock, expected_last_movement_id, counted_quantity, keep_quantity, new_waste_quantity, reason}], comment, execution_exceptions, event_resolutions`. Même chose pour la correction : `corrected_*`, `waste_reason`, `later_count_resolution`, `expected_closing_revision`. |
| Rapprochement validé depuis la Clôture | Utilisateur connecté | `production_flux.php:467` `achEcrire` | **différent** (déduit) | Comme pour le prix : un refus du compte du magasin est rejoué avec les comptes du cockpit. Ailleurs (`production_tfb.php:723`), la même validation passe par `ptfEcrire`, le compte du magasin seul. |
| Plan | Le plan de TF Buddy est écarté | `production_flux.php:381` (lit le modèle de TF Buddy) | — | Non comparé : écarté exprès. |

## À corriger

**1. Bloquant (ne marche pas, ou chiffre faux)**
1. Liste des prix « Original TF Buddy », IT, PL et « sans date » : 404 dès que toutes les catégories sont cochées, ce
   qui est le défaut. Fichiers : `produits.js:543-545` et `produits_tfb.php:797`. Correction : envoyer tous les
   identifiants cochés, comme le panel. Côté serveur, si `categories` est vide, remplir `category_ids` avec les
   catégories des produits du jour.
2. Liste des prix composée : le prix entier d'un produit à portions n'est pas écrit (39 à 41 produits par magasin,
   toutes les quiches et les tartes). Fichier : `produits_tfb.php:833`. Correction : écrire la ligne `['', $prix]` dès
   que `$prix > 0`, puis les portions.

**2. Différent du panel**
1. Le prix et le rapprochement validé depuis la Clôture s'écrivent avec repli sur le compte du cockpit. Fichiers :
   `prix_produit.php:259` et `production_flux.php:467`. Correction : `tfaEcrireMagasin` (ou `ptfEcrire`), sans repli,
   comme les autres écritures du lot 4.
2. PDF synthèse des pertes : la case « Part du chiffre d'affaires » ne donne pas le chiffre de TF Buddy, et la
   colonne « Part » des catégories non plus. Fichier : `produits_tfb.php:888, 906`. Correction : renommer la case en
   « Ventes perdues / CA » ; ajouter « Chiffre d'affaires net » et « Coût de production / CA » (= `pct_window`) ; donner
   la part du CA par catégorie.
3. PDF détail des pertes : rien de la liste des incidents, des raisons, du top 5, des employés ni des heures de TF
   Buddy. Fichier : `produits_tfb.php` (`pertes-detail`, `pdtDocPertes`). Correction : ajouter au moins le tableau des
   raisons (incidents et pièces) et le top 5. Sinon, ouvrir l'original par défaut pour ce document.
4. Liste des prix composée : 1, 10 et 14 produits de l'original manquent (magasins 2, 3, 4). Fichier :
   `produits_tfb.php:704-713`. Correction : prendre la même sélection que le PDF de TF Buddy. Sinon, écrire dans le
   document « produits en vente ce jour seulement ».
5. Fiche produit : les allergènes s'affichent en codes bruts (`cereals_gluten`, `eggs`). Fichier :
   `produits_tfb.php:271`. Correction : les traduire par une table (gluten, œufs, lait…), comme
   `TB_ALLERGENES_PANEL` (`tablette.php:74`).
6. Liste des prix : la fenêtre s'ouvre sur « Magasin (TTC) », le panel sur les entreprises. Fichier : `produits.js:541`.
   Correction : `public: 'b2b'` par défaut, ou garder « Magasin » si c'est décidé, et le noter.
7. Liste des prix composée : la case « Magasin » montre les noms des gérants au lieu du nom du magasin ; le code postal
   est répété dans l'adresse de l'émetteur ; il manque « Liste de prix valide au … susceptibles de changer sans
   préavis ». Fichiers : `doc_magasin.php` (`dmMagasin`) et `pdtDocTarifs`. Correction : le nom du magasin, une seule
   ligne de ville, la mention de validité.

**3. Confort**
1. Le planogramme (CSV) s'ouvre dans la visionneuse des PDF (cadre vide, et un téléchargement au nom aléatoire).
   Fichier : `doc.js:93`. Correction : traiter `type=planogramme` (ou tout `text/csv`) comme `type=mouvements`, en
   téléchargement direct.
2. La marge est cachée pour 4 produits que le panel montre : les divisibles, avec la formule du panel. Fichier :
   `produits_tfb.php:142`. Correction : reprendre `calcMarge` pour `is_divisible`.
3. Le PDF d'une période liste les produits « sans prix » (période 8 : 21 produits, contre 15 à l'original). Fichier :
   `produits_tfb.php` (`periode`). Correction : n'y mettre que les produits qui ont un prix, comme l'original.
4. Pertes : l'écran s'ouvre sur « Ce mois », le panel sur « Aujourd'hui ». Fichier : `produits.js` (`st.w`).
   Correction : aligner sur le panel, ou garder si c'est voulu.
5. Le PDF de plusieurs périodes n'a pas d'original. Fichier : `produits.js:558`. Correction : proposer l'original
   (`POST …/product-availability-periods/products/document`, une lecture) si on le veut.

## Non vérifié

- **La liste de production d'un jour, sur les vraies données.** Le composé répond 403 `PRODUCTION_ACTOR_FORBIDDEN` (le
  modèle ne s'ouvre qu'au compte du magasin). L'original répond 502 (« TF Buddy ne rend pas ce PDF (HTTP 403) »). Le
  proxy répond 401. Seul le banc est vu.
- **Stock, mouvements, CSV, En caisse, le détail d'En caisse, le modèle, le registre, la liste des produits à
  déclarer, sur les vraies données.** Les comptes du cockpit sont refusés (404 `ORDER_NOT_FOUND` ou 403
  `PRODUCTION_ACTOR_FORBIDDEN`), et le refus est dit proprement à l'écran. Il faut le compte du magasin.
- **L'original du rapprochement** : le proxy répond 401 sur `production-reconciliation`, `weekly-template`,
  `sale-diagnostics` et `/panel/shops/3/inventory`.
- **Toutes les écritures sur les vraies données** : interdit ; elles ne sont vues qu'au banc.
- **L'application `/production`** (Plan, Clôture, et la clôture vers TF Buddy) : non servie au banc, donc déduite du
  code et des tests. Le code lance aussi `pfVersRetours` avant `pfVersCloture` (`production_flux.php:1302-1304`). Si
  TF Buddy n'ouvre le rapprochement qu'une fois la journée close, la validation restera « en attente » à la Clôture, et
  se fera dans Production › Retours. Ce n'est pas vérifiable sans écrire.
- **Le repli sur le compte du cockpit** (prix, rapprochement depuis la Clôture) : déduit du code. Le banc ne refuse pas
  le compte du magasin sur ces routes.
- **NL et EN de la liste des prix** : au banc, les paramètres partent (`lang=nl&public=b2b&categories=…`). Sur les
  vraies données, seul le FR a été comparé chiffre par chiffre.
