# Audit fonctionnel · part 3 · Ventes, caisse, commandes, livraison (04/12/2026)

Le dashboard magasin face au panel TF Buddy, pour Caisse (Tickets, Corrections, Contrôle), Commandes (Liste, Tournées,
Préparation, fiches imprimées), Livraison, Paramètres de vente et la barre du haut.

Comment ça a été vérifié :

- **Au banc.** Serveur `127.0.0.1:8413` avec les simulateurs `caisse_sim`, `preparation_sim`, `livraison_sim`,
  `reglages_sim` et `barre_sim`. Données fictives.
  - Les écritures sont relues dans les fichiers `banc-*-ecrit.json`.
  - Les écrans ont été passés avec Playwright (`fr-BE`).
- **Sur les vraies données, en lecture seule.**
  - Le cockpit en ligne, en GET.
  - TF Buddy par le proxy, en GET.
- **Repères dans le rapport.**
  - « vu » : observé au banc ou sur les vraies données.
  - « déduit » : lu dans le code seulement.
- **Chemins abrégés.**
  - `p/` = `panel/`.
  - Côté panel TF Buddy, les chemins partent de la racine du dépôt TFB-Panel.

Un ticket réel est cité par son numéro et son magasin, avec ses montants. Aucun nom, adresse, e-mail ni téléphone n'est
cité.

---

## 1. Caisse › Tickets

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste du jour et filtres (pro / particulier, à facturer, différés, remises, corrigés) | `views/sale/transaction.view.php`, `GET /shops/{s}/transactions?date=` | `p/src/caisse.php` ep_caisse_tickets ; `p/public/dashboard/caisse.js:43-44` | pareil | **Vu au banc :** 158 tickets. **Vu en réel (magasin 3) :** 158 tickets le 02/12 (2 064,65 €) et 147 le 03/12 (3 137,30 €). |
| Recherche du n° | recherche dans la liste | `caisse.js` `#cai-q` (dans le jour chargé) | pareil | **Vu au banc :** « 479270 » donne 1 ticket, la clé complète aussi. |
| Détail (lignes, PU, quantité, remise) | `GET /transactions/{id}?include=products` | ep_caisse_ticket | pareil | **Vu au banc.** |
| Remarque (255 caractères) | `PATCH /ajax/transactions/{id} {id, remark}` (`transaction.view.php:561-567`) | `caisse.php:709-712` | pareil | **Vu au banc :** `PATCH /transactions/479252 {"remark":…}`, puis relu. |
| Rattacher un client | `PATCH {id_client}` (`transaction.view.php:351-354`), puis « facture » à part | `caisse.php:697-705` | différent | **Vu au banc :** un seul `PATCH {"id_client":804,"will_be_invoiced":1}`. Même résultat au banc. |
| Facture requise | `PATCH {id, will_be_invoiced}` (l.383-395), grisé sans client | `caisse.php:706-708` | pareil | **Vu au banc :** `{"will_be_invoiced":0}` part. Sans client, réponse 400 « rattachez d'abord le ticket à un client ». |
| Reçu PDF d'un ticket payé | `GET /transactions/{id}/receipt` | `caisse.php:582` (l'original de TF Buddy, servi tel quel) | pareil | **Vu en réel :** ticket 1030132612020003 (magasin 3, 02/12) : HT 21,15 €, TVA 1,35 €, total 22,50 €, « Carte bancaire ». |
| Reçu d'un ticket **différé non facturé** | aucun bouton (`transaction.view.php:495-498`) | « reçu PDF » dès que le ticket n'est pas facturé (`caisse.js:192`) | différent | **Vu en réel :** ticket 1030132612030120 (magasin 3, 03/12, différé, 90,80 €). Le dashboard propose le reçu, et TF Buddy rend un « Ticket de caisse » avec « Mode de paiement - ». |
| Facture PDF d'un ticket facturé (composée) | `/invoices/{id}/document` | `caisse.php:583-588` → `p/src/factures.php:946` facDocFacture | différent | **Vu en réel :** ticket 1030132612030113, facture 260455. Chiffres identiques : HT 209,20 €, TVA 6 % 12,11 €, TVA 21 % 1,54 €, total 222,85 €, 6 lignes. Le composé omet deux mentions que l'original porte : le **bon de commande (PO)** et le **n° du reçu lié**. L'original reste à un clic. |
| Saisie dans la recherche | — | `caisse.js:387` (rendre) et `:530` (`input` + `change` → saisie) | cassé (mineur) | **Vu au banc :** 3 erreurs de page « Failed to set the 'innerHTML'… in a 'blur' event handler » en tapant puis en vidant `#cai-q`. La recherche marche quand même. |

## 2. Caisse › Corrections

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Corriger : colonnes | `views/sale/sales_corrections/create.twig:68,83` (TVA % par ligne) et `:144` (TVA du résumé) | `caisse.js:220` : Produit, Prix payé, Vendu, Déjà rendu, À rendre, Valeur | différent | Pas de TVA à l'écran avant l'envoi. Capture `captures/ventes-caisse-corriger-colonnes.png`. |
| Quantité au 0,001 | `create.twig:88` (pas de 0,001) | `caisse.php:196-199` (3 décimales) ; `caisse.js:215` (pas de 1 si la quantité vendue est entière) | pareil | **Vu au banc :** 0,5 rendu donne `items[{quantity:0.5, return_allocation:{paid:0.5,gift:0}}]`, correction COR-3-2026-0014. |
| Unités offertes | `return_allocation {paid, gift}` (`create.twig:91-94`) | `caisse.php:203-213` ; `caisse.js:213` | pareil | **Vu au banc :** 1 unité offerte donne `{paid:0, gift:1}`, montant 0 €. |
| Mode de remboursement (1 / 2 / 15) | `id_refund_payment_type` | `caisse.php:722-723` | pareil | **Vu au banc :** la valeur 3 est refusée (400). |
| Ce que devient le produit | `disposition` | `caisse.php:724-725` | pareil | **Vu au banc :** `CUSTOMER_KEEPS_PRODUCT` envoyé. |
| Motif obligatoire | `reason` non vide | `caisse.php:720-721` (3 caractères au moins) ; bouton grisé | pareil | **Vu au banc :** 400 « le motif est obligatoire », bouton désactivé. |
| Plus que ce qui reste | refus TF Buddy | `caisse.php:199-200` | pareil | **Vu au banc :** 400 « on ne rend pas plus de … (2) ». |
| Refus nommés de TF Buddy | `create.twig:158-166` | `caisse.php:51-57` (CAI_ERREURS) | différent (déduit) | Absents : CORRECTION_QTY_EXCEEDED, CORRECTION_REASON_REQUIRED, CORRECTION_EMPTY, TRANSACTION_WILL_BE_INVOICED, DEFERRAL_PAYMENT_CORRECTION_NOT_SUPPORTED, LOYALTY_*. QUANTITY_EXCEEDS_AVAILABLE n'est pas un code du panel. |
| Valeur estimée | `create.twig:206-207` : valeur restante × qté / reste | `caisse.php:171` (prix par unité arrondi d'abord) et `:235` | différent (déduit) | Un centime d'écart possible sur une ligne remisée : 9,50 € pour 3 donne 3,17 × 3 = 9,51 €. Le montant rendu reste celui de TF Buddy. |
| Liste et filtres (mois ou période libre, selon la vente, statut, mode, ticket sur tous les mois) | SalesCorrectionService (created_*, sale_*, status, refund_payment_type, ticket_key) | ep_caisse_corrections ; `caisse.js` | pareil | **Vu au banc :** le filtre « annulée » donne 2 corrections ; la recherche d'un ticket se fait sur tous les mois. **Vu en réel :** novembre, 3 corrections, 61,10 € rendus. |
| Détail | `GET /sales-corrections/{id}` | `caisse.js:286-291` | différent | **Vu en réel :** RC/3/2026/5 affiche « payé en payonic, rendu en cash » : ce sont les noms bruts de TF Buddy (`caisse.php:294`), alors que la liste dit « espèces ». |
| Annuler (motif obligatoire) | `POST /sales-corrections/{id}/cancel {reason}` | `caisse.php:745-756` | pareil | **Vu au banc :** sans motif 400 ; puis 200 ; une deuxième fois 409. |
| PDF de la correction (composé) | `/sales-corrections/{id}/document` | `caisse.php:590-597` → caiDocCorrection `:620-632` | différent | **Vu en réel, RC/3/2026/5 (magasin 3, 30/11).** Brut 60,10 €, TVA 3,60 €, net 56,50 € et les 7 lignes sont identiques. Le composé n'a pas l'**employé**, **ce que devient le produit** (remis en stock), ni la **TVA et le net par ligne**. Il écrit « rendu en cash », « payée en payonic » et « Frangipane — 1/4 · 1/4 » (portion répétée, `caisse.php:274`). |
| PDF original (`original=1`) | idem | dmOriginal | pareil | **Vu en réel :** le PDF de TF Buddy de RC/3/2026/5 est servi. |

## 3. Caisse › Contrôle

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste et filtres (statut, type, vendeur, score) | `GET /panel/sales-anomalies?…` | ep_caisse_controle ; filtres dans `caisse.js` | pareil | **Vu au banc :** 20 paires, dont « Paiement différent 12 ». |
| Analyser | `POST …/detect {date_from, date_to, window_minutes, dry_run}` | `caisse.php:758-772` | pareil | **Vu au banc :** `{"window_minutes":5,"dry_run":false}` donne 10 paires trouvées. 0 minute ou 40 jours : 400. |
| Statuts (vérifiée, fausse alerte, confirmée, ignorée) | `PATCH /ajax/sales-anomalies/{id}/status` (`views/sale/sales_anomaly_details.twig:280-297`) | `caisse.php:773-781` | pareil | **Vu au banc :** `{"status":"IGNORED"}` passe ; « DONE » est refusé (400). |
| Notes | aucune au panel (statut seul, `sales_anomaly_details.twig:102-112`) | — | pareil | — |
| Rapport PDF | `report.pdf` avec les filtres du formulaire (`views/sale/sales_anomalies.twig:665-680`) | `caisse.js:463` (dates seules) ; `caisse.php:603` (original : dates seules), `:604-606` (composé : toutes les paires) | différent | **Vu au banc :** l'écran est sur « Paiement différent 12 », mais le rapport porte les 20 paires, lignes « pareil » comprises. Capture `captures/ventes-caisse-controle-rapport.png`. |
| Sans le compte du magasin | 401 | `caisse.php:601` | pareil | **Vu en réel :** 403 « le rapport du Contrôle ne répond qu'au compte TF Buddy du magasin ». |

## 4. Commandes › Liste et Tournées

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste du jour ou de la période | `/shops/{s}/client-orders?date_from&date_to` | `p/src/commandes_tournees.php` pcoLireCommandes ; `commandes.js:102-111` | pareil | **Vu en réel :** 27/11, 2 commandes remises (76,30 € et 135,00 €). 03/12, aucune : TF Buddy répond 404 NO_ORDERS_FOR_PICKUP_DATE, lu comme une liste vide. |
| Tournées du jour | `delivery-routes?date=` | `commandes.js` | pareil | **Vu au banc.** |
| Affecter à une tournée | `POST …/delivery-assignments {id_order, route_id, site_id, date}` | `commandes.js:536` → livAffecter (`p/src/livraison.php`) | pareil | **Vu au banc :** 200 (tournée 1, site 5) ; retirer, 200. |

## 5. Commandes › Préparation

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| États 1→5, 5→2, 2→5, 5→1 | `POST …/orders/{id}/preparation-status {expected_status, target_status}` | `p/src/preparation_tfb.php:517-528` | pareil | **Vu au banc :** `{1,5}` 200 ; 1→2 400 ; état changé entre-temps 409 « relisez ». |
| Nouvelle commande | `POST /client-orders` (`controllers/Client/OrderController.php:146-158`) | `preparation_tfb.php:529-549` | pareil | **Vu au banc :** `{id_shop:3, id_accepting_employee:57, id_client, pick_up_datetime:"2026-12-05 10:00:00", comment, po_hash, products[…]}`. Sans client, 400. Prix 0 accepté. |
| Quantité d'un produit à la pièce | `public/assets/js/customer-order-editor.js:72` (min 0,001, pas de 0,001) | `preparation_tfb.php:499-505` (nombre entier) | différent | **Vu au banc :** « 1,5 » donne « Abricot : un nombre entier de pièces ». Capture `captures/ventes-prepa-quantite-entiere.png`. |
| Modifier (retrait, commentaire, lignes) | `PATCH /client-orders/{id}` ; les produits ne partent que s'ils ont changé (`customer-order-editor.js:184`) | `preparation_tfb.php:572-585` ; `preparation.js:296-298` | différent (mineur) | **Vu au banc :** le PATCH garde `item_discount_value` et `product_portion_type` des lignes lues, mais les lignes partent à chaque enregistrement d'une commande non payée. |
| Changer de client | `PATCH {id_client}` | `preparation_tfb.php:566-569` | pareil | **Vu au banc :** `{"id_client":1034}`. |
| Bon de commande | `PATCH {po_hash}` | `:570-571` | pareil | **Vu au banc :** `{"po_hash":"PO-2"}`. |
| Supprimer (pas une commande payée ni du webshop) | `DELETE /client-orders/{id}` ; 409 | `:556-562` ; prpGarde | pareil | **Vu au banc :** DELETE 200 ; commande du webshop 409. |
| Heure limite | `POST …/preparation-settings {cutoff_time, timezone, version}` | `:589-599` | pareil | **Vu au banc :** version périmée 409 « relisez » ; bonne version 200. |

## 6. Fiches imprimées

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Fiche de production du jour (composée) | impression du hub ; la production de TF Buddy | `preparation_tfb.php:381` prpDocProduction ; `:168` prpAProduireDe | différent (voulu) | **Vu au banc :** « 5 commandes à préparer », contre 7 en « nouvelle » ou « en production » dans TF Buddy. Deux commandes payées dont l'heure est passée sont comptées comme remises (`p/src/commandes_etat.php:49`), d'où 4 produits de moins sur la fiche. La règle est voulue : `p/docs/maquettes/commandes-un-etat/LISEZMOI.md:25-26`. |
| Fiches de préparation (le lot) ; fiche d'une commande | impression du hub | types `fiches` et `fiche` | pareil | **Vu au banc :** 200, composées. |
| Fiche de tournée ; liste de production et commandes d'un bureau | `…/routes/{r}/production-sheet.pdf`, `…/production-list.pdf`, `…/production-sheet.pdf` | types `tournee`, `bureau`, `bureau-commandes` | pareil | **Vu au banc :** PDF de TF Buddy servis, 200. |

## 7. Livraison

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Lecture (tournées, sites, bureaux, clients des bureaux, fermetures) | `delivery-routes?date=`, `delivery-hub` | ep_livraison | pareil | **Vu au banc :** 3 tournées, 6 sites, 7 bureaux, 3 fermetures. |
| Modifier une tournée (nom obligatoire) | `delivery-routes/wizard {route, sites}` | `livraison.php:577-606` | pareil | **Vu au banc :** `wizard` part avec tous les arrêts ; nom vide, 400. |
| Créneaux (plusieurs par jour, 6 au plus) | `delivery-hub/schedule-save` et `schedule-delete` | `p/src/clients_panel.php:1503` pclTourneeHoraires | pareil | **Vu au banc :** 2 créneaux le lundi donnent 2 `schedule-save`, relus (12:00–13:30 et 18:00–19:00). Créneau inversé, 400. |
| Fermetures (raison obligatoire, 500 caractères au plus) | `closure-save {date, kind, reason, route_id}` | `livraison.php:645-663` | pareil | **Vu au banc :** sans raison 400 ; avec raison 200. |
| Arrêts (ordre, retirer, ajouter, optimiser) | `wizard` ; `preview` avec `optimize` | `livraison.php:760-780` (compte du magasin seul, et le bon) | pareil | **Vu au banc :** avec le jeton d'un autre magasin, 403. |
| Sites (nouveau, dans une tournée) | `delivery-sites/save` ; `wizard` | `:674-706` | pareil | **Vu au banc :** site créé au rang 5 de la tournée 1 ; sans adresse, 400. |
| Bureaux (site d'un bureau) | `delivery-hub/office-site` | `:563-576` | pareil | **Vu au banc :** lecture. **Déduit :** l'écriture. |
| Clients des bureaux | `member-save`, `member-status`, `membership`, `office-delivery` | `:717-759` | pareil | **Vu au banc :** e-mail invalide, 400. |
| Nouvelle tournée (assistant) | `delivery-routes/save`, puis horaires et fermetures | `clients_panel.php:1642-1662` | pareil | **Vu au banc :** `save {name, start_time, weekdays, …}` puis `schedule-save {route_id:201, …}` ; nom vide, 400. |
| Feuille de route imprimée | `views/franchise_delivery/print.twig:7-10` : véhicule, dépôt, jours ; « #commande — heure de retrait » ; « périmée » | `livraison.js:382-391` | différent | **Vu au banc :** seulement les n° de commande, sans heure de retrait, sans « périmée » (pourtant lue, `perime`), sans dépôt. Capture `captures/ventes-livraison-feuille-route.png`. |
| Plan imprimé | `print.twig:7` : toutes les tournées, archivées comprises | `livraison.js:736-739` : seulement celles qui roulent ce jour | différent (déduit) | La fenêtre d'impression n'a pas pu être capturée au banc. |

## 8. Paramètres de vente

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Jours des menus | `PUT /shops/{s}/product-menu-availability {menu_available_days}` (`shop-menu-availability.js:17-21`) | `p/src/reglages_tfb.php:356-404` | pareil | **Vu au banc :** `[1,2,3]` ; `[]` donne « les menus sont désactivés ». |
| Prix L / XL / XXL | `PUT /shops/{s}/combined-product-settings {prices}` | idem | pareil | **Vu au banc :** « 10,50 » envoyé comme `"10.50"` ; 0 et 10,555 refusés. |

## 9. La barre (Rechercher, Notifications, alertes)

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Rechercher | `/search?q&types` (`controllers/Search/SearchController.php:15-58`) ; 2 lettres au moins (`views/page_components/navbar.twig:719`) | `p/src/barre_tfb.php:131-147` | pareil | **Vu au banc :** « ma » donne des clients ; « m » donne 422. |
| Notifications à lire | `/shops/{s}/notifications?status=published` | `:149-160` | pareil | **Vu au banc.** |
| Historique | `/notifications/read?limit&offset` | `:162-170` | pareil | **Vu au banc.** |
| Marquer lue | `POST /notifications/{id}/read {id_employee, id_shop, id_notification, date_read}` (`services/Communication/NotificationService.php:21-29`) | `:171-187` | pareil | **Vu au banc :** 200 et liste relue ; numéro inconnu, 404. |
| Alertes licence et redevances | `/panel/billing/status`, `/panel/royalties/billing-status` | `:227-236` | pareil | **Vu au banc :** les deux alertes affichées (données fictives). |
| Jeton d'un autre magasin | — | btqBonMagasin | pareil | **Vu au banc :** 403. |

## 10. Le compte qui écrit

Les règles :

- Au panel, chaque écriture est faite par l'employé connecté.
- `p/CLAUDE.md:340-343` : « une écriture nouvelle : le compte du magasin seul, et le bon ».

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Écritures de Caisse et de Préparation | l'employé connecté | Voir le détail sous ce tableau. | différent | Voir le détail sous ce tableau. |
| Écritures de Livraison (sauf arrêts et client / bureau d'un site) et de l'assistant Nouvelle tournée | l'employé connecté | `livraison.php:502-506` livEcrire → pclTf ; `clients_panel.php:1647-1662` | différent | **Vu au banc :** une fermeture envoyée avec un jeton du magasin refusé répond « ok ». |

Le détail des écritures de Caisse et de Préparation :

- **Où, dans le code.**
  - Les écritures : `caisse.php:712, 737, 753, 765, 778` et `preparation_tfb.php:523, 543, 559, 585, 597`.
  - Elles passent par achEcrire (`p/src/achats.php:829`), puis tfaEcrire (`p/src/tfb_appel.php:128`), puis tfaAppel (`:59-67`).
  - Quand TF Buddy refuse le compte du magasin (401 ou 403), l'écriture est renvoyée avec le compte consultant, puis avec le compte admin.
  - btqBonMagasin n'est pas appelé.
- **Vu au banc, jeton du magasin refusé (401).**
  - Une remarque sur le ticket 479252 et le passage 1→5 de la commande 120406 répondent « ok » : le compte admin du banc a pris l'écriture.
  - Relus ensuite, le ticket et la commande n'ont pas changé.
- **Vu au banc, jeton du magasin 4 sur le magasin 3.** La remarque et le changement d'état sont acceptés et envoyés.

---

## À corriger

### 1. Bloquant

1. **Caisse et Préparation : écrire avec le compte du magasin seul, et le bon.**
   - Où : `p/src/caisse.php:712/737/753/765/778` et `p/src/preparation_tfb.php:523/543/559/585/597`.
   - Pourquoi c'est bloquant : quand la session TF Buddy du magasin a expiré, une correction (de l'argent rendu), une
     remarque ou un changement d'état est renvoyé avec le compte consultant ou admin. L'écran dit « enregistré », et
     l'auteur inscrit dans TF Buddy n'est pas l'employé.
   - Correction : remplacer achEcrire par tfaEcrireMagasin, et appeler `btqBonMagasin($shop, …)` en tête de wr_caisse
     et de wr_preparation.
2. **Livraison : même règle.**
   - Où : `p/src/livraison.php:502-506` (livEcrire) et `p/src/clients_panel.php:1647-1662` (Nouvelle tournée).
   - Correction : écrire par tfaEcrireMagasin, sans repli, et appeler btqBonMagasin dans wr_livraison et
     wr_clients_tournees, comme le fait déjà l'action `arrets`.

### 2. Différent du panel

1. **Reçu d'un différé.**
   - Où : `p/public/dashboard/caisse.js:192`.
   - Correction : ne pas proposer « reçu PDF » quand `t.differe && !t.facturee`, et refuser aussi ce cas côté serveur
     (`caisse.php:582`).
2. **Rapport du Contrôle.**
   - Où : `caisse.js:463`.
   - Correction : envoyer avec le rapport le segment et les filtres affichés (statut, type, vendeur, score).
     - Pour l'original (`caisse.php:603`), les passer à `report.pdf` : status, match_type, payment_mismatch,
       id_employee, min_severity_score.
     - Pour le composé (`caisse.php:604-606`), filtrer les paires de la même façon.
3. **PDF de correction composé.**
   - Où : `caisse.php:620-632` (caiDocCorrection) et `caisse.php:294`.
   - Correction :
     - Ajouter au document l'employé, ce que devient le produit, et la TVA et le net par ligne.
     - Nommer le paiement et le remboursement par caiPaiement(id), et non par `name` (« CASH », « PAYONIC »).
4. **Feuille de route.**
   - Où : `p/public/dashboard/livraison.js:382-391`.
   - Correction : ajouter à chaque commande son heure de retrait (`retrait` des affectations) et « périmée »
     (`perime`), et ajouter le dépôt en tête.
5. **Quantité d'un produit à la pièce.**
   - Où : `preparation_tfb.php:502`.
   - Correction : accepter 3 décimales comme le panel (`customer-order-editor.js:72`), ou noter ce choix comme voulu
     dans le `LISEZMOI.md`.
6. **Facture composée ouverte depuis Caisse.**
   - Où : `p/src/factures.php:946` (facDocFacture).
   - Correction : ajouter le bon de commande (PO) et le n° du reçu lié. À recouper avec la part Factures.
7. **Refus nommés.**
   - Où : `caisse.php:51-57`.
   - Correction : ajouter les codes du panel : CORRECTION_QTY_EXCEEDED, CORRECTION_REASON_REQUIRED, CORRECTION_EMPTY,
     TRANSACTION_WILL_BE_INVOICED, DEFERRAL_PAYMENT_CORRECTION_NOT_SUPPORTED, LOYALTY_INVALID_SNAPSHOT et
     LOYALTY_CORRECTION_ALLOCATION_REQUIRED.
8. **Corriger, la TVA.**
   - Où : `caisse.js:220`.
   - Correction : ajouter la colonne « TVA % » (`l.tva` est déjà lu).

### 3. Confort

1. **Erreur de page dans la recherche.**
   - Où : `caisse.js:387` et `:530`.
   - Correction : ne pas relancer le rendu sur le `change` qui suit le `blur` de `#cai-q` (le rendu de l'`input`
     suffit).
2. **Portion répétée.**
   - Où : `caisse.php:137`, `:166` et `:274`.
   - Correction : ne pas ajouter « · portion » quand le nom du produit la porte déjà (« — 1/4 »).
3. **Valeur estimée d'une correction.**
   - Où : `caisse.php:171` et `:235`.
   - Correction : calculer valeur restante × qté / reste, comme le panel, sans arrondir le prix unitaire d'abord.
4. **Rattacher un client.**
   - Où : `caisse.php:697-705`.
   - Correction : envoyer `id_client` seul, puis `will_be_invoiced`, comme le panel.
5. **Modifier une commande.**
   - Où : `p/public/dashboard/preparation.js:296-298`.
   - Correction : n'envoyer les lignes que si elles ont changé (`customer-order-editor.js:184`).
6. **Plan imprimé.**
   - Où : `livraison.js:736-739`.
   - Correction : écrire « tournées qui roulent ce jour » dans le titre, ou proposer toutes les tournées comme le panel.
7. **Message de refus de la Préparation.**
   - Où : `preparation_tfb.php:355`.
   - Correction : sur un refus de droit, dire « connectez le compte TF Buddy du magasin » au lieu de « TF Buddy ne rend
     pas les commandes du jour (HTTP 404 : ORDER_NOT_FOUND) ».
8. **Fiche de production.**
   - Où : `preparation_tfb.php:394`.
   - Correction : dire sur la fiche que les commandes payées dont l'heure est passée sont comptées comme remises. La
     règle est voulue, mais la fiche diffère de TF Buddy.

## Non vérifié

- **Correction réelle des 02–03/12.** Le magasin 3 n'en a aucune en décembre. La comparaison porte sur RC/3/2026/5, du 30/11.
- **Fiches du jour sur les vraies données.**
  - Aucune commande les 02 et 03/12 : TF Buddy répond `NO_ORDERS_FOR_PICKUP_DATE`, et il n'y a que 6 commandes en
    novembre.
  - La Préparation et ses fiches exigent le compte du magasin. Le cockpit répond 403, avec « consultant (404) puis
    admin (404) ».
- **Contrôle, tournées, paramètres de vente et barre sur les vraies données.** Ils exigent le compte du magasin :
  - Le cockpit répond 403, ou « Les comptes du cockpit n'ont pas accès ».
  - TF Buddy par le proxy répond 401 INVALID_TOKEN sur `/panel/sales-anomalies`, `/shops/3/transactions`,
    `/shops/3/sales-corrections` et `/panel/shops/3/franchise/dashboard`.
- **Les écritures.** Elles n'ont été faites qu'au banc. Pas vu : ce que le vrai TF Buddy fait d'une écriture du compte
  admin, ou d'un jeton d'un autre magasin.
- **Le reçu d'un différé au banc.** Le banc n'a pas de ticket différé non facturé. Le cas a été vu sur les vraies
  données, en lecture.
- **Le plan imprimé de Livraison.** La fenêtre d'impression n'a pas pu être capturée au banc. Ce point est déduit du
  code.
- **La clé d'idempotence rejouée par le navigateur.** Non testée. Le serveur en crée une nouvelle quand celle reçue
  n'est pas un UUID.
