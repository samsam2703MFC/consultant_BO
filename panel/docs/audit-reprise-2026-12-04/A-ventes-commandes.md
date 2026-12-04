# Audit de reprise — part A (panel TF Buddy → dashboard du franchisé)

Lecture seule, le 04/12/2026. Panel : `/home/user/TFB-Panel`. Dashboard : `/home/user/consultant_BO/panel`
(abrégé `p/` ci-dessous : `p/src/…`, `p/js/…` = `panel/public/dashboard/…`).
Pages : Podsumowanie dnia, /client-orders (hub, éditeur, préparation, bons, états), /client-orders/delivery-routes,
/transactions, /sales-corrections, /sales-anomalies, /sales/settings, recherche, notifications (+ historique), barre du haut,
rappel des tâches. Aucun secret ni donnée personnelle n'est recopié.

Légende de la colonne État : **P** présente · **Pa** partielle · **A** absente · **≠** présente autrement.

---

## 1. Podsumowanie dnia — `/statistics/sales`

Panel : `controllers/Statistics/SalesStatisticsController.php`, `views/statistic/sales.twig`,
`public/assets/js/statistic/sales-dashboard.js`, `repositories/SalesStatisticsRepository.php`.
Dashboard : la vue « Opérationnel » (`?vue=ops`) de `p/js/dashboard.js` (rendOps l.3929, opCharger l.2622) et le P&L
court (jourPieces l.8882, cascade()).

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Choix du jour + Actualiser | (relit tout) | dashboard.js:2622 (opCharger), sélecteur de date du dashboard | P | — |
| Onglets Vue d'ensemble / Produits / Opérations (`?tab=`) | — | vue ops (blocs) | ≠ | un seul écran, pas d'onglets |
| KPI ventes brutes, profit net, transactions, ticket moyen + % vs S-1 | GET /shops/{s}/statistics/daily-summary?date= (jour et jour−7) | dashboard.js:3167 opDuelSplit, 3601 opDuelTable (CA, clients, panier vs J-7) | P | — |
| Graphe horaire | GET /shops/{s}/statistics/sales/hourly-distribution/{date} | dashboard.js:3447 opDuelHeures ; p/src/stats_ventes.php | P | — |
| Fenêtre « heure » (transactions, revenu, qté à emporter / sur place / livraison, matière, coût personnel, effectif, ratio de productivité, marge) | hourly-distribution | — | A | la fenêtre ; `employee_productivity_ratio`, `employee_qty` par heure |
| Bloc économique (revenu, TVA, net, matière, personnel, coût magasin, profit) + lien /Shop/maintenance | daily-summary | dashboard.js:8882 jourPieces / cascade() | Pa | le lien vers les coûts du magasin (shop_cost) |
| Classement top-8 des catégories | GET /shops/{s}/statistics/sales/product-category-groups?date_from&date_to&grouping= | catégories liste / treemap / promo / portion (vue ops) | P | — |
| Donut type de service (à emporter / sur place / livraison) | daily-summary / hourly-distribution | — (grep take_away/eat_in : rien) | A | la répartition par mode de service |
| Tableau comparatif vs S-1 avec parts | GET /shops/{s}/statistics/sales/compare-to-last-week/{date} | dashboard.js:3601 (duel vs J-7, calculé sur daily-summary) | Pa | compare-to-last-week n'est jamais appelé ; `avg_products_per_receipt` absent |
| Fenêtre d'alertes de coût (INCOMPLETE_SNAPSHOT, RECIPE_NOT_CONFIGURED…) | product-category-groups (warnings) | — | A | les raisons d'un coût incomplet |
| Onglet Produits : recherche, filtres groupe / catégorie, colonnes portions, équivalent, ventes, coût brut, part du coût ; bascule portion/produit | product-category-groups grouping=portion\|product | catégories (vue ops) | Pa | `full_product_equivalent`, `sold_portion_quantity`, filtre groupe, recherche produit |
| Onglet Opérations : tableau horaire | hourly-distribution | dashboard.js:3447 | P | — |
| Onglet Opérations : employés (ventes, tickets, panier, 1re / dernière vente) | GET /shops/{s}/statistics/sales/employees/{date} | shared/src/endpoints.php:1927 exVendeurs (nom, CA, tickets, articles) | Pa | `first_sale_time`, `last_sale_time` |
| Onglet Opérations : comparaison (transactions, panier, produits par ticket) | compare-to-last-week | dashboard.js:3601 | Pa | produits par ticket |

En plus au dashboard : P&L avec invendus et frais généraux, classement réseau, treemap, vues semaine / mois / année.

---

## 2. /client-orders — hub, préparation, éditeur, bons, états

Panel : `PreparationController::dashboard`, `views/franchise/dashboard.twig`, `order-details.twig`,
`customer-order-editor.js` + `OrderController`.
Dashboard : `p/src/preparation_tfb.php` (routes GET /dashboard/preparation/{jour, clients, produits, commande, document},
POST /dashboard/preparation/{statut, creer, modifier, client, bon, supprimer, reglages}) et `p/js/preparation.js` ; la
« Liste » de `p/js/commandes.js` + `p/src/commandes_tournees.php`.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Lecture du jour | GET /panel/shops/{s}/franchise/dashboard?date= | preparation_tfb.php:170 prpJourLu | P | — |
| Plage de dates + préréglages jour / semaine / mois | GET /panel/shops/{s}/franchise/orders?date_from&date_to | commandes.js (Liste : semaine / mois via /shops/{s}/client-orders?date_from&date_to) | Pa | pas de plage en Préparation (jour seul) |
| Bascule source webshop / interne | — | preparation.js:45 (Tous / Magasin / Webshop) | P | — |
| Cartes de statut (commandes, nouvelles, en production, terminées, retirées, non retirées, inconnues, non payées) | même lecture | preparation.js:45 FILTRES (À préparer / Prêtes / Remises / Toutes) | Pa | filtres « inconnues » et « non payées » |
| Recherche (id, client, payeur, n° TVA, bureau, offre, réf. webshop, PO) | — | preparation.js (recherche) | P | — |
| Plan des tournées (tournée → bureaux → commandes) | même lecture | preparation.js:~199 (volet production + tournées) | P | — |
| Fiche de production de tournée HTML / PDF | GET /panel/shops/{s}/franchise/routes/{r}/production-sheet(.pdf)?date= | preparation_tfb.php:316 type `tournee` | P | — |
| Liste des commandes d'un bureau | GET …/routes/{r}/offices/{o}/sites/{s}/production-sheet(.pdf) | — | A | ce document |
| Liste de production d'un bureau | GET …/routes/{r}/offices/{o}/sites/{s}/production-list(.pdf) | preparation_tfb.php:316 type `bureau` | P | — |
| Liste « non affectées » + lien vers delivery-routes | — | commandes.js « à placer » / Livraison | P | — |
| Fiche de production, lot de fiches de préparation, fiche d'une commande (impression) | /panel/shops/{s}/franchise/orders/{id} | preparation_tfb.php:316 types `production`, `fiches`, `fiche` (recomposés) | ≠ | recomposées au gabarit du cockpit, pas l'impression du panel |
| Transitions d'état 1→5, 5→2, 2→5, 5→1 | POST /panel/shops/{s}/franchise/orders/{id}/preparation-status {expected_status, target_status} | wr_preparation (~477) `statut`, gestes preparation.js:~170 | P | — |
| Reçu de la commande | GET /transactions/{id}/receipt (/ajax/transactions/{id}/receipt) | — (seul « ticket n° » est affiché) | A | le bouton de reçu (existe dans Caisse › Tickets) |
| Détail : client (nom, mail, tél, adresse) | GET /client-orders/{id}?include=products | preparation.js:~161 | Pa | l'adresse (lue, pas affichée) |
| Détail : payeur (n° TVA, mail, adresse) | idem | idem | Pa | mail et adresse du payeur |
| Détail : mode, créneau, adresse, source (standard / office_catalog / office_offer), bureau, offre | idem | idem | Pa | la source d'achat |
| Détail : réf., créée le, statut, paiement, PO, transaction, ticket_key, facture | idem | idem | Pa | ticket_key ; facture → voir l'audit Factures |
| Détail : lignes (PU, qté, remise de ligne, valeur, TVA %, TVA, portion, poids g, note, options) | idem | idem | Pa | TVA % et montant, poids |
| Détail : totaux (source de la remise, bon d'achat, remise, net, taxe, brut) | idem | idem | Pa | remise, net, taxe, bon d'achat, source de la remise |
| Éditeur : options (clients B2B / B2C, catalogue du jour) | GET /shops/{s}/clients?type=b2b\|b2c ; /shops/{s}/products/available?include=portions&date= | preparation_tfb.php:205 prpCatalogue, GET /dashboard/preparation/{clients, produits} | Pa | produits à prix 0 exclus (l.220 et 228 : `prix <= 0`) ; le panel les accepte |
| Éditeur : créer | POST /client-orders {id_client, pick_up_datetime, comment, po_hash, products[{id_product, name, quantity, unit_gross_price, item_tax_perc, item_discount_value, total_gross_value_after_discount, id_product_portion, product_portion_type, weight, weight_grams}]} | preparation_tfb.php:433 prpLignesSaisies, `creer` ; saisie preparation.js:215-300 | P | — |
| Éditeur : modifier (créneau, commentaire, produits si non payée) | PATCH /client-orders/{id} | `modifier` | Pa | remises de ligne remises à 0 et `product_portion_type` null sur les lignes existantes (voir les erreurs) |
| Changer de client | PATCH /client-orders/{id} {id_client} | `client` | P | — |
| PO | PATCH /client-orders/{id} {po_hash} | `bon` | P | — |
| Supprimer (non payée) | DELETE /client-orders/{id} | `supprimer` | P | — |
| Contrôles : retrait ≥ maintenant, qté > 0 (pas 0,001), prix ≥ 0, remise ≤ sous-total | — | prpGarde l.237, saisie | Pa | prix 0 refusé (voir plus haut) |
| Heure limite (cutoff) + fuseau + version | GET/POST /panel/shops/{s}/franchise/preparation-settings {cutoff_time, timezone, version} | preparation_tfb.php:199-200, `reglages` | Pa | le fuseau ne se choisit pas (la valeur lue est renvoyée, Europe/Brussels par défaut) |
| Affecter une commande à une tournée | POST /panel/shops/{s}/franchise/delivery-assignments {id_order, route_id, site_id, date} | commandes_tournees.php → livraison.php:664 livAffecter | Pa | le site est choisi automatiquement (livSiteCommande l.369) |

Autrement au dashboard : les lectures de commandes peuvent passer par les comptes cockpit / admin (pcoTfGet) ; les
écritures passent par le compte du magasin.

---

## 3. /client-orders/delivery-routes — tournées, sites, bureaux, clients des bureaux

Panel : `DeliveryRouteController`, `repositories/Franchise/DeliveryRouteRepository.php`, `views/franchise_delivery/index.twig`
et `print.twig`, `delivery-route-builder.js`, `delivery-hub.js` (POST sous /panel/shops/{s}/franchise/).
Dashboard : `p/src/livraison.php` (routes l.17-33, wr_livraison l.450), `p/js/livraison.js` (pageTournees l.126,
ouvrirModifier l.216, enregistrerTournee l.270, feuilleHtml l.309, pageSites l.323, geoChercher l.426, pageBureaux l.451,
pageMembres l.474, fenMembre l.498-540) ; création par l'assistant « nouvelleTournee » de `p/js/clients.js` →
`p/src/clients_panel.php:1186` wr_clients_tournees.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Lecture du jour | GET delivery-routes?date= | livraison.php:387 livLireJour | P | — |
| Lecture du hub (horaires, fermetures, office_sites, bureaux, membres, départements) | GET delivery-hub | livraison.php:394 livLireHub | P | — |
| Stats + tuiles de tournée | — | livraison.js:126 | P | — |
| Activer / désactiver depuis la tuile | delivery-routes/wizard | « Modifier » › actif | ≠ | pas depuis la tuile |
| Supprimer une tournée | POST delivery-routes/delete {id, version} | `tournee-effacer` | P | — |
| Arrêts : monter / descendre, retirer un arrêt, ajouter un site existant | POST delivery-routes/wizard {route, sites} | `site-tournee` (ajoute en dernier, ou retire de toutes) | Pa | réordonner ; retirer d'une seule tournée ; insérer à une position |
| Sites non affectés + « ajouter à la tournée choisie » | wizard | livraison.js pageSites (affecter à une tournée) | P | — |
| Carte (Leaflet) et frise du jour, curseur de taille | — | — | A | la carte, la frise |
| « Calculer » (aperçu avec horaires) | POST delivery-routes/preview {route, sites, optimize, date, use_schedule} | `itineraire` | P | — |
| Optimiser + « appliquer l'ordre » (client_index) | preview optimize=1 puis wizard | clients_panel.php:1162 aperçu (optimiser) | Pa | l'ordre optimisé n'est jamais appliqué |
| Affectations de la tournée + « désaffecter » | delivery-assignments | Commandes (commandes.js) | ≠ | pas dans Livraison |
| Imprimer le plan (/client-orders/delivery-routes/print) | delivery-routes?date= | livraison.js:617 `plan` (imprimer, feuilleHtml l.309) | ≠ | composé côté écran ; commandes « périmées » (stale) non signalées |
| Clé Google (réglages) | GET/POST delivery-routes/google-settings {api_key, remove} | — | A | le formulaire de la clé |
| Codes postaux : suggestions | GET delivery-routes/postcodes?query= | — | Pa | pas de suggestions ; filtre 4 chiffres (voir les erreurs) |
| Formulaire tournée : name (obl., 160), short_name (50), start_time (obl.), vehicle, driver, color, max_offices, max_orders (≥1), base_cost (0,01), cost_per_km (0,0001), depot_address (500), active, return_to_depot, weekdays (obl.), postcodes | POST delivery-routes/wizard {route{…}, sites} | clients_panel.php:1026 pclTourneeRoute ; livraison.php:340 livTourneeModifiee | Pa | cost_per_km arrondi à 0,01 |
| Arrêts du formulaire : nom, adresse (Google), CP, ville, temps sur place, bureau, client | wizard sites[] | assistant clients.js ; livraison.js tirSite | Pa | le client (id_client) d'un site |
| Avertissement « site partagé » | — | — | A | — |
| Horaires : tournée (obl.), jour, début, fin, heure limite (obl.), jours avant 0-30, capacité ; plusieurs fenêtres par jour | POST delivery-hub/schedule-save / schedule-delete | clients_panel.php:1068 pclTourneeHoraires ; livraison.php:325 livHorairesPlan | Pa | une seule fenêtre par jour ; pas de liste propre |
| Fermetures : tournée ou toutes, date (obl.), type, raison (obl., 500) | POST delivery-hub/closure-save / closure-delete | livraison.php:544-556 ; livraison.js:632-633 | Pa | la raison n'est pas obligatoire |
| Sites : enregistrer / supprimer | POST delivery-sites/save, delivery-sites/delete | livraison.js:645-651, `site`, `site-effacer` | Pa | lien client (id_client) ; bureau seulement à la création |
| « Gérer les sites » (recherche, modifier, supprimer) | idem | pageSites l.323 | ≠ | — |
| Fenêtre « affecter » (recherche, bureau seulement, détail, bureaux candidats, choix tournée + site) | POST delivery-assignments {date, id_order, route_id, site_id} | commandes.js « placer » → livAffecter | Pa | recherche, candidats, choix du site |
| Tournée rapide / nouvelle tournée / nouveau site | wizard, delivery-sites/save | clients.js assistant ; tirSite (3 étapes) | P | — |
| Bureaux : en attente sans site + armer ; cartes de site avec puces de bureaux (détacher) ; recherche / rattacher | POST delivery-hub/office-site {office_id, site_id\|null, office_site_id} | livraison.js:451 pageBureaux (un choix de site par bureau), `bureau-site` | ≠ | — ; l'espace Biura est couvert par un autre agent |
| Clients des bureaux : filtres texte, tournée, site, bureau, département, livraison au bureau, téléphone oui/non, mail oui/non, réinitialiser ; compteurs ; « plus » | delivery-hub (members) | livraison.js:474 pageMembres (recherche + bureau) | Pa | filtres tournée, site, département, tél, mail, livraison ; compteurs |
| Contrôle VIES (tous / par ligne) | /ajax/offices/vies | — | A | — |
| Rattacher à un bureau (département) / retirer | POST delivery-hub/membership | `membre-bureau` | P | — |
| Livraison au bureau oui / non (office_site_id) | POST delivery-hub/office-delivery | `membre-livraison` | P | — |
| Détail : commandes, total, dernière, récurrence ; CP | delivery-hub | fenMembre l.498 | Pa | les statistiques du membre |
| Bloquer / débloquer | POST delivery-hub/member-status {blocked} | `membre-statut` | P | — |
| Facturation entreprise (tax_number puis is_b2b=1) | member-save puis member-status | fenMembre (n° TVA et B2B séparés) | ≠ | pas d'enchaînement |
| Modifier : nom, prénom (obl.), mail, tél, rue, n°, CP, ville | POST delivery-hub/member-save | livraison.js:498-540 `membre` | P | — |
| Carte de l'app chauffeur, Publier (désactivés au panel) | — | — | — | sans objet |

---

## 4. /transactions — tickets

Panel : `controllers/Sale/TransactionController.php`, `views/sale/transaction.view.php`, `transaction_details.twig`.
Dashboard : Caisse › Tickets, `p/src/caisse.php` (ep_caisse_tickets l.367, ep_caisse_ticket l.376, wr_caisse l.620),
`p/js/caisse.js` (pageTickets l.143, ligneTicket l.162, detailTicket l.171).

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Choix du jour | GET /shops/{s}/transactions?date= | caisse.php:350 ; caisse.js:144 (‹ date ›) | P | — |
| Filtres cochés différé / B2B / B2C | — | caisse.js:40 FILTRES (tous, clients, à facturer, différés, remises, corrigés) | Pa | B2B et B2C séparés |
| Colonnes : payé, ticket_key, montant, heure, type de client, client | idem | caisse.js:162 (heure, n°, montant, paiement, service, client, facture) | P | — |
| Interrupteur « facture » (will_be_invoiced), grisé sans client | PATCH /transactions/{id} {id, will_be_invoiced} | caisse.php:640-647 `facture` ; caisse.js:185 | P | — |
| Rattacher / changer le client (radio B2B / B2C + liste) tant que non facturé | PATCH /transactions/{id} {id_client} | caisse.php:640 `rattacher` ; caisse.js:376-380 | P | liste limitée à 12 résultats (caisse.php:402-412), recherche nécessaire |
| Détail (lignes : produit, PU, qté, remise, montant) | GET /transactions/{id}?include=products | caisse.php:376 ; caisse.js:171 | P | — |
| Facture PDF (ticket facturé) | /invoices/{id}/document | caisse.php:525-531 | P | voir l'audit Factures |
| Reçu PDF | GET /transactions/{id}/receipt | caisse.php:525 (dmOriginal) ; caisse.js:374 | P | — |
| Remarque (lire / enregistrer) | PATCH /transactions/{id} {remark} | caisse.php `remarque` (255 car.) ; caisse.js:375, 382 | P | — |
| Corriger (correction-state puis /transactions/{id}/corrections/new) | GET /transactions/{id}/correction-state | caisse.js:183 (bouton), page Corriger l.189 | P | — |
| Page détail /transactions/{id} (clé, montant, heure, type, client, notes, rappel facture, n° facture) | GET /transactions/{id}?include=products + correction-state | detailTicket l.171 | P | — |

En plus : retirer le client, résumé du jour par mode de paiement, mode de service, recherche, filtres « remises » et
« corrigés ».

---

## 5. /sales-corrections

Panel : `SalesCorrectionController`, `services/Sale/SalesCorrectionService.php`, `views/sale/sales_corrections/{index,create,details}.twig`.
Dashboard : Caisse › Corrections et page Corriger (caisse.php:414 ep_caisse_corrections, 436 caiCorrectionLue,
183 caiCorrectionItems, wr_caisse `corriger` / `annuler` l.660-700 ; caisse.js:189 pageCorriger, 217 pageCorrections,
239 detailCorrection).

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste + filtres created_from / created_to | GET /shops/{s}/sales-corrections?created_from&created_to&… | caisse.php:414 (le mois) | Pa | période libre (mois seulement) |
| Filtres sale_from / sale_to | idem | — | A | — |
| Filtre statut SETTLED / CANCELLED | idem status= | caisse.js:221 | P | — |
| Filtre ticket_key | idem ticket_key= | caisse.js:226 (recherche dans le mois chargé) | Pa | pas envoyé à TF Buddy : hors du mois, introuvable |
| Filtres employé, mode de remboursement | idem employee=, refund_payment_type= | — | A | — |
| Pagination (per_page ≤ 100) | page, per_page | caisse.php:423 (5 pages × 100) | ≠ | — |
| Colonnes n°, date, ticket, date de vente, employé, montant, remboursé en, statut | — | caisse.js:229-234 | P | — |
| PDF | GET /sales-corrections/{id}/document | caisse.php:537 (recomposé ; `original=1` → TF Buddy) | ≠ | — |
| Créer : lignes (prix historique, TVA, vendu, corrigé, disponible, qté à corriger en pas de 0,001) | GET /transactions/{id}/correction-state | caisse.js:189-215 | Pa | quantités entières seulement (caisse.php:197) ; TVA non affichée |
| Créer : répartition payé / offert (return_allocation {paid, gift}) | POST /transactions/{id}/corrections items[].return_allocation | caisse.php:200-203 (payé d'abord, automatique) | Pa | le choix de la répartition |
| Créer : reason (obl.), id_refund_payment_type (1/2/15), disposition (WASTE / CUSTOMER_KEEPS_PRODUCT / RETURN_TO_STOCK), idempotency_key | POST /transactions/{id}/corrections | caisse.php:679 | P | — |
| Blocages (facturé, à facturer, différé, tout corrigé) | correction-state flags | caisse.php:139 caiBloque | P | — |
| Détail : résumé (n°, statut, dates, ticket lié, auteur, raison, disposition) | GET /sales-corrections/{id} | caisse.js:239 | Pa | auteur, disposition |
| Détail : paiement (initial, remboursement, brut, TVA, net, remise) | idem | caisse.js:248 | Pa | net, remise (TVA lue l.266, non affichée) |
| Détail : bloc annulation (quand, par qui, raison) | idem | historique (événement CANCELLED) | Pa | le nom de qui a annulé |
| Détail : lignes (prix, TVA, vendu, corrigé, brut, net, arrondi) | idem | caisse.js:244 | Pa | TVA, net, arrondi |
| Historique des événements | idem events | caisse.js:245 | P | — |
| Annuler (raison obligatoire) | POST /sales-corrections/{id}/cancel {reason} | caisse.php:696 ; caisse.js:404-405 | P | — |

---

## 6. /sales-anomalies — Contrôle

Panel : `SalesAnomalyService.php`, `SalesAnomalyRepository.php`, `views/sale/sales_anomalies.twig`, `sales_anomaly_details.twig`.
Dashboard : Caisse › Contrôle (caisse.php:460 caiControleLu, 468 ep_caisse_controle, 291 caiAlerte, 707 `analyser`,
720 `statut` ; caisse.js:253 pageControle, 276 detailPaire).

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Analyse : date_from, date_to, window_minutes (≥ 1) | POST /panel/sales-anomalies/detect {date_from, date_to, window_minutes, dry_run:false} | caisse.php:707 ; caisse.js:255 | Pa | fenêtre limitée à 1-15 min (choix 1, 2, 3, 5, 10) ; période de 31 jours au plus |
| Filtres date_from / date_to | GET /panel/sales-anomalies?… | caisse.js:254 | P | — |
| Filtre statut (5 statuts) | status= | caisse.js:272 (À vérifier / Toutes) | Pa | REVIEWED, FALSE_POSITIVE, CONFIRMED, IGNORED en filtre |
| Filtre match_type | match_type= | — | A | — |
| Filtre paiement (même produits, paiement différent / même paiement) | payment_mismatch= | caisse.js:272 « Paiement différent » | Pa | « même paiement » |
| Filtres id_employee, min_severity_score, nom d'employé | id_employee=, min_severity_score= | — | A | — |
| Rapport PDF | GET /panel/sales-anomalies/report.pdf?date_from&date_to | caisse.php:546 (recomposé ; `original=1` → TF Buddy) | ≠ | les filtres du panel ne passent pas au rapport |
| Colonnes type, ticket 1, ticket 2, écart, employé, appareil, statut | — | caisse.js:266-268 | P | — |
| Aperçu d'un ticket (fenêtre) | GET /transactions/{id}?include=products | caisse.js:418 « voir les tickets » (va dans Tickets) | ≠ | — |
| Changer le statut (liste + enregistrer) | PATCH /panel/sales-anomalies/{id}/status {status} | caisse.php:720 ; caisse.js:280-283 | Pa | IGNORED ne se pose pas (pas de bouton) |
| Détail : sévérité, type, date métier, détecté le, paiements, « deux en espèces », explication, lignes comparées | GET /panel/sales-anomalies/{id} | caisse.js:276 (comparaison, résumé, écart, caisse) | Pa | score (lu l.308, non affiché), date de détection, « deux en espèces » |

En plus : compteur des paires à vérifier sur le rail (caisse.php:498).

---

## 7. /sales/settings — paramètres de vente

Panel : `ShopController::salesSettings`, `views/shop/sales_settings.twig`, `combined_product_settings.twig`,
`shop-menu-availability.js`, `shop-combined-products.js`.
Dashboard : Réglages › Paramètres de vente (`p/src/reglages_tfb.php:282-327`, `p/js/reglages.js:108-129, 254-255`).

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Jours des menus (7 cases) | GET / PUT /shops/{s}/product-menu-availability {menu_available_days} | reglages_tfb.php:286, 309 ; reglages.js:115 | P | — |
| Prix L / XL / XXL des produits composés (> 0, deux décimales au plus) | GET / PUT /shops/{s}/combined-product-settings {prices{L,XL,XXL}} | reglages_tfb.php:294, 325 ; reglages.js:122 | P | — |
| Avis « stock pas prêt » (inventory_ready), lecture seule (can_manage) | idem | reglages.js:123-126 ; reglages_tfb.php:323 | P | — |

---

## 8. Recherche — `GET /ajax/search`

Panel : `controllers/Search/SearchController.php`, `views/page_components/navbar.twig:279-740`.
Dashboard : `p/src/barre_tfb.php:127` ep_barre_recherche, `p/js/barre.js`.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Champ (≥ 2 car., délai de frappe, Échap) | GET /search?q=&types= | barre_tfb.php:129-136 ; barre.js:86 | P | — |
| Onglets Tous / Clients / Offres / Tickets avec compteurs | groups | barre.js:125 | P | — |
| Résultat → aperçu (ouvrir, nouvel onglet, copier l'adresse) | url des résultats | barre.js:135 allerA (client, offre, ticket du dashboard) | ≠ | nouvel onglet / copier l'adresse |
| Navigation clavier | — | barre.js (↑ ↓ Entrée) | P | — |

En plus : les résultats d'un autre magasin sont écartés (barre_tfb.php:57-59).

---

## 9. Notifications et historique

Panel : `core/Routes/Communication/NotificationRoutes.php`, `NotificationController.php`,
`repositories/Communication/NotificationRepository.php`, `views/layouts/base.twig:470-660`,
`views/communication/notification_history.twig`.
Dashboard : `p/src/barre_tfb.php:145-180`, `p/js/barre.js:143-195`.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Cloche + compteur, relue toutes les 60 s | GET /shops/{s}/notifications?status=published | barre_tfb.php:147 ; barre.js (toutes les 2 min) | P | — |
| Liste déroulante (titre, message HTML, lien d'action) | idem | barre.js:167 carte() (texte seul, lien vers une page du dashboard) | ≠ | les liens hors table BAR_DESTINATIONS ne mènent nulle part |
| Bandeaux d'alerte par priorité en haut des pages | idem | — | A | les bandeaux |
| Marquer lue (fermer, ou cliquer le lien) | POST /notifications/{id}/read {id_employee, id_shop, id_notification, date_read} | barre_tfb.php:177 {id_employee, id_shop} | Pa | `id_notification` et `date_read` ne sont pas envoyés |
| Historique /notifications/history (+ « charger plus ») | GET /shops/{s}/notifications/read?limit&offset | barre_tfb.php:162 ; barre.js:153, 187-194 | P | — |

---

## 10. Barre du haut

Panel : `views/page_components/navbar.twig`, `shop_context_selector.twig`, `views/layouts/base.twig:770-900`.

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Raccourcis (magasin, factures, clients B2B, nouvelle offre) | — | entrées du rail | ≠ | — |
| Pastille licence (active / essai / paiement échoué / action requise) → /billing | GET /panel/billing/status | reglages_tfb.php:406 (Réglages › Abonnement) | Pa | pas d'alerte permanente (ni barre ni rail) |
| Pastille redevances (en retard / à échoir / à jour, is_blocked) → /royalties | GET /panel/royalties/billing-status | redevances_tfb.php:143 (page Redevances) | Pa | pas d'alerte permanente (rail : aucun compteur redevances) |
| Cloche | voir §9 | barre.js | P | — |
| Choix du magasin (superviseur) | GET /shop-context, POST /shop-context/switch {shop_id} | `?shop=` du dashboard (dashboard.js:31) | ≠ | — |
| Profil /me, déconnexion | — | Réglages › Mon profil | ≠ | déconnexion : sans objet |
| Mode d'application (cookie app_mode) | POST /app-context/mode | — | — | sans objet (PWA du panel) |

---

## 11. Rappel des tâches — `views/page_components/task_reminder.twig`

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Fenêtre bloquante à chaque page : tâches en retard (nom, échéance), nombre, « J'ai compris » ; valid_until | GET /shops/{s}/task-reminders (via /ajax/shops/task-reminders) | p/src/personnel_tfb.php:252 ep_taches_retard (GET /dashboard/taches/retard) ; dashboard.js:7183-7205, 7305, 7925 | ≠ | pas de fenêtre bloquante : les tâches sont dans la vue Tâches et comptées sur le rail |

---

## Absentes et partielles, par importance

### Bloquant
1. Corriger un produit vendu au poids ou en quantité décimale : le dashboard n'accepte que des entiers. Appel : POST /transactions/{id}/corrections `items[].quantity` décimal (pas de 0,001).
2. Modifier une commande client garde ses remises de ligne : elles sont aujourd'hui remises à 0. Appel : PATCH /client-orders/{id} `products[].item_discount_value`, `total_gross_value_after_discount`, `product_portion_type` relus de la ligne.
3. Plusieurs fenêtres horaires par jour pour une tournée : « Modifier » efface la seconde. Appel : POST delivery-hub/schedule-save / schedule-delete, une par fenêtre.

### Gênant
4. Arrêts d'une tournée : réordonner, retirer d'une tournée, insérer à une position, appliquer l'ordre optimisé. Appel : POST delivery-routes/wizard {route, sites ordonnés} (après preview optimize=1).
5. Affecter une commande en choisissant le site, avec recherche et bureaux candidats. Appel : POST delivery-assignments {date, id_order, route_id, site_id}.
6. Liste des commandes d'un bureau. Appel : GET …/routes/{r}/offices/{o}/sites/{s}/production-sheet(.pdf).
7. Filtres « non payées » et « inconnues » en Préparation. Appel : GET /panel/shops/{s}/franchise/orders?date_from&date_to (statut de paiement).
8. Produits à prix 0 dans l'éditeur. Appel : /shops/{s}/products/available, sans le filtre `prix <= 0`.
9. Lien client (id_client) d'un site, et bureau d'un site existant. Appel : POST delivery-sites/save.
10. Raison obligatoire d'une fermeture : contrôle à ajouter avant POST delivery-hub/closure-save {reason}.
11. Alertes licence et redevances visibles partout. Appels : GET /panel/billing/status ; GET /panel/royalties/billing-status.
12. Marquer une notification lue avec tout le corps du panel. Appel : POST /notifications/{id}/read {id_notification, date_read}.
13. Raisons des coûts incomplets (alertes de coût). Appel : GET /shops/{s}/statistics/sales/product-category-groups (warnings).
14. Répartition à emporter / sur place / livraison du jour. Appel : GET /shops/{s}/statistics/daily-summary, hourly-distribution.

### Confort
15. Corrections : choix payé / offert. Appel : POST /transactions/{id}/corrections `return_allocation{paid,gift}`.
16. Corrections : filtres date de vente, employé, mode de remboursement, période libre, n° de ticket côté TF Buddy. Appel : GET /shops/{s}/sales-corrections?sale_from&sale_to&employee&refund_payment_type&ticket_key.
17. Détail d'une correction : auteur, disposition, net, remise, arrondi, TVA, qui a annulé. Appel : GET /sales-corrections/{id}.
18. Contrôle : filtres match_type, min_severity_score, id_employee, autres statuts, « même paiement » ; statut IGNORED ; score affiché ; fenêtre > 15 min. Appels : GET /panel/sales-anomalies?… ; PATCH …/{id}/status {status:"IGNORED"}.
19. Tickets : filtre B2B / B2C séparé ; plus de 12 clients dans « rattacher ». Appel : GET /shops/{s}/transactions?date= ; /shops/{s}/clients?type=.
20. Préparation : plage de dates. Appel : GET /panel/shops/{s}/franchise/orders?date_from&date_to.
21. Préparation : reçu d'une commande. Appel : GET /transactions/{id}/receipt.
22. Détail d'une commande : adresse client, mail et adresse du payeur, source d'achat, ticket_key, TVA des lignes, poids, totaux (remise, net, taxe, bon d'achat). Appel : GET /client-orders/{id}?include=products.
23. Fuseau de l'heure limite. Appel : POST …/preparation-settings {timezone}.
24. Livraison : carte, frise, clé Google, suggestions de codes postaux. Appels : GET/POST delivery-routes/google-settings ; GET delivery-routes/postcodes?query=.
25. Clients des bureaux : filtres tournée / site / département / tél / mail / livraison, compteurs, VIES, statistiques du membre, facturation entreprise en un geste. Appels : GET delivery-hub ; /ajax/offices/vies (TF Buddy) ; member-save puis member-status.
26. Podsumowanie : fenêtre « heure » (productivité), 1re / dernière vente par employé, produits par ticket, équivalents produits, lien coûts du magasin. Appels : hourly-distribution ; statistics/sales/employees/{date} ; compare-to-last-week/{date} ; product-category-groups grouping=portion.
27. Bandeaux de notification en haut des pages. Appel : GET /shops/{s}/notifications?status=published.

## Erreurs de code vues

1. `p/src/preparation_tfb.php:433-452` prpLignesSaisies : une ligne existante repart avec `item_discount_value` 0, un total `q × prix` et `product_portion_type` null. Modifier une commande efface ses remises de ligne.
2. `p/src/livraison.php:340-345` + `p/src/clients_panel.php:1007` (pclMontant) : « Modifier » réécrit `cost_per_km` arrondi à 2 décimales (0,345 devient 0,35).
3. `p/src/clients_panel.php:1068` pclTourneeHoraires et `p/src/livraison.php:325` livHorairesPlan : une fenêtre par jour seulement. La seconde fenêtre d'un même jour est supprimée.
4. `p/src/livraison.php:345` : `postcodes` filtré par `\b\d{4}\b`, ce qui supprime tout code d'un autre format.
5. `p/src/clients_panel.php:1162-1177` (aperçu) : « optimiser » est coché par défaut dans l'assistant, mais l'ordre rendu (`stops`) n'est pas appliqué à la création. Le km et le coût affichés peuvent ne pas correspondre à l'ordre enregistré.
6. `p/src/livraison.php` actions `tournee` et `itineraire` : les arrêts sont reconstruits par array_filter sur livTrouver. Un site introuvable est retiré sans message avant wizard, qui remplace tous les arrêts. livArrets (l.306) refuse pourtant une liste incomplète.
7. `p/src/livraison.php:546` : la raison d'une fermeture peut être vide (le panel l'exige).
8. `p/src/caisse.php:197` : une quantité rendue doit être entière, alors que le panel envoie des décimales (pas de 0,001).
9. `p/src/barre_tfb.php:177` : POST /notifications/{id}/read sans `id_notification` ni `date_read` (le panel les envoie).
10. `p/src/caisse.php:414-424` / `p/js/caisse.js:72` : le filtre `ticket_key` existe côté serveur, mais l'écran ne l'envoie jamais. La recherche se fait seulement dans le mois chargé.

## Mémoire

- Lu dans la mémoire du dépôt, en contexte seulement : tout passe par l'API TF Buddy, jamais en SQL ; les routes
  /panel/shops/{s}/franchise/… ne répondent qu'au compte du magasin. Le code observé le confirme.
- Rien de nouveau à proposer.
