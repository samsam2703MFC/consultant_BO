# 4 · Clients, bureaux, offres : audit fonctionnel du 04/12/2026

Ce rapport compare au panel TF Buddy :

- Vendre › Clients : Particuliers, Entreprises B2B, Analyse B2B ;
- Livraison › Bureaux : la fiche d'un bureau, « Ajouter un bureau », les bureaux en développement, les demandes hors zone ;
- Vendre › Offres.

Point de départ : `audit-reprise-2026-12-04/B-clients.md`, puis les lots 0 à 4 codés depuis.

## Méthode et repères

- **Vu au banc.**
  - Port 8414, magasin 3, données fictives des simulateurs.
  - Compte TF Buddy du magasin connecté.
  - Chaque écriture est vérifiée trois fois : la requête du navigateur, le corps reçu par le simulateur
    (`banc-clients-ecrit.json`, `banc-offres-ecrit.json`, `banc-onboard.json`), puis le message et la relecture.
- **Vu sur les données réelles.**
  - GET seulement, sur le cockpit en ligne et sur TF Buddy par le proxy.
  - Magasins 2, 3 et 4.
  - Aucun nom, e-mail ni téléphone n'est recopié ici.
- **Déduit.** Le code du dashboard et celui du panel (`TFB-Panel`). La colonne « panel » cite son code.
- **Abréviations des fichiers :**
  - `cj` = `panel/public/dashboard/clients.js` ;
  - `cp` = `panel/src/clients_panel.php` ;
  - `oj` = `panel/public/dashboard/offres.js` ;
  - `oc` = `panel/src/offres_client.php` ;
  - `TFB:` = un fichier du dépôt `TFB-Panel`.
- **Verdicts :**
  - **pareil** : comme le panel. « (dashboard seul) » : le panel n'a pas l'écran, et l'écran du dashboard marche ;
  - **différent** : pas comme le panel ;
  - **manquant** : le panel l'a, le dashboard non ;
  - **cassé** : ne marche pas, ou donne un faux chiffre.

## En bref

53 points vérifiés :

| Verdict | Nombre |
|---|---|
| pareil | 43 |
| différent | 9 |
| manquant | 0 |
| cassé | 1 |

Le point cassé est la remise en pourcentage d'une offre : le dashboard ne l'arrondit pas comme le panel.

- **Ce qui a été vu.** Le dashboard calcule la remise sur la ligne entière, le panel sur une pièce.
- **Sur les vraies offres :**
  - 55 lignes remisées en tout ;
  - le calcul du panel retrouve les 55 montants enregistrés dans TF Buddy ;
  - celui du dashboard n'en retrouve que 35 ;
  - écart jusqu'à 1,33 € par ligne.
- **Quand l'écart apparaît.** Le formulaire « Modifier » affiche ces montants recalculés. Ils partent dans TF Buddy :
  - dès qu'une seule ligne de l'offre change, puisque toutes les lignes sont alors renvoyées ;
  - à chaque nouvelle offre.

---

## 1. Particuliers (Vendre › Clients › Particuliers)

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste, recherche (nom, téléphone) | `GET /shops/{s}/clients?type=b2c` (B-clients.md:25) | `cp:773` ep_clients_particuliers, `cj:433` | **pareil** | Banc : 120 fiches, « bertrand » → 6. Réel, magasin 3 : 1 173 fiches, lues en 1,4 s. |
| Filtres remise / nom incomplet / compte en ligne | — | `cj:433-450` | **pareil** (dashboard seul) | Banc : remise 22, incomplet 12, en ligne 30 ; les filtres se croisent (incomplet ∩ en ligne = 0). |
| Fiche : remise, différé, « créé par un autre magasin » | modale du client | `cj:461-484` | **pareil** | Banc : fiche n° 1000, « remise 5 % · pas de paiement différé ». |
| Modifier : coordonnées et remise personnelle (0–100) | `PATCH /clients/{id}` {…, personal_discount_percent} (B-clients.md:28) | `cp:1172-1184`, `cj:1852` | **pareil** | Banc : corps reçu `PATCH /clients/1000 {"personal_discount_percent":7.5}`, fiche relue « 7,5 % ». Remise 150 : refusée. E-mail invalide : refusé par le serveur, rien n'est écrit. |
| Ajouter un client (nom et téléphone obligatoires) | `POST /shops/{s}/clients` (B2CClientService) | `cp:1153-1170` | **pareil** | Banc : sans téléphone, refusé (« le nom et le téléphone sont obligatoires »). Avec téléphone : 200 `{cree, rattache}`. |
| Supprimer | `DELETE /clients/{id}` | `cp:1214`, `cj:1856` | **pareil** | Banc : pas de bouton sur un client créé par un autre magasin (voulu). Une entreprise est supprimée par `DELETE /clients/808`. |
| Passer en entreprise : TVA, société, Peppol, conditions | `PATCH /clients/{id}` {is_b2b:1, name:null, …} (B-clients.md:30) | `cp:1200-1213`, `cj:1855` | **pareil** | Banc : formulaire vide → « la société et son numéro de TVA sont attendus » ; Peppol `0208:12` refusé. Corps reçu : `{is_b2b:1, name:null, surname:null, tax_number, company_name, street, street_number, city, zip, phone, peppol_identifier, can_deferral:0, personal_discount_percent:5}`. |
| Préparer une offre | — | `cj:1849` | **pareil** | Banc : ouvre `vue=offres`. |
| Compte en ligne | — | `cj:447` | **pareil** (dashboard seul) | Réel, magasin 3 : 3 comptes en ligne sur 1 173. |
| Nettoyer la base | — | `cj:378-402`, `/dashboard/clients/nettoyage` | **pareil** (dashboard seul) | Banc : 40 propositions ; 39 appliquées en deux lots (25 + 14), chacune par `PATCH /clients/{id} {name, surname}`, notées au journal. Réel, magasin 3 : 1 162 fiches à mettre en forme. |

## 2. Entreprises B2B (Vendre › Clients › Entreprises B2B)

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste : tri, score, CA 12M, commandes, recherche (téléphone, e-mail) | `TFB:views/b2b/clients/index.twig` | `cj:514-556` | **pareil** | Banc : tri CA ↑ puis ↓, « 071 » → 1, score A → 3, score D → 1, « à compléter » → 2. |
| « À compléter » : la liste et la fiche | — | `cp:163` pclManques, `cp:793` | **différent** | **Réel**, magasin 3 : la liste compte 57 entreprises à compléter sur 163, sans regarder Peppol. 7 fiches sur 7 ouvertes disent « manque : Peppol », que la liste ne signale pas. |
| Fiche : Peppol vérifié, crédit, impayés, bureaux, dernières commandes | `details.twig` (B-clients.md) | `cj:578-640`, `cp:822-871` | **pareil** | Banc, n° 800 : « Peppol vérifié », 3 impayés pour 409,20 €, 8 commandes. Réel : fiches lues en 1,9 s, commandes et classement lus. |
| Commande ouverte sur place | — | `cj:1887`, `cp:936` `GET /client-orders/{id}?include=products` | **pareil** | Banc : n° 5398, retrait le 01/12 à 11:30, 3 lignes, 100,40 €. |
| Données de base : coordonnées, Peppol, différé, délai, remise | `PATCH /panel/shops/{s}/b2b/clients/{id}` (`TFB:repositories/B2B/B2BClientRepository.php:177-179`, `index.twig:2114-2136`) | `cp:1172-1180` → `PATCH /clients/{id}`, compte du magasin seul ; `cj:1882` | **différent** | Banc : corps reçu `{peppol_identifier, can_deferral:0, payment_terms:45, personal_discount_percent:3.5}`. Contrôles vus : Peppol `0208` trop court refusé, délai 400 refusé. **La route diffère** du panel : voir « Non vérifié ». |
| Reprendre de VIES | `POST /panel/…/b2b/clients/vies-fetch` | `cp:1230`, `cj:1886` | **pareil** | Banc : `POST /dashboard/clients/tva {vies:1}`, champs remplis, « vérifiez, puis Enregistrer ». |
| Profil commercial : score, type, mode, crédit et sa limite | `POST /panel/…/clients/{id}/profile` | `cp:1008` → `PATCH /shops/{s}/clients/{id}` | **différent** (route) | Les champs sont les mêmes ; la route est documentée dans la spécification de TF Buddy. Banc : crédit sans limite refusé ; score B et limite 3 000 envoyés. |
| Classement : type, secteur, intérêts, départements | `POST /panel/…/attributes` | `cp:1192-1199` | **pareil** | Banc : corps `{id_b2b_client_type:2, id_b2b_client_sector:3, interest_ids:[1,4,2], department_ids:[2]}`, fiche relue. |
| Ajouter une entreprise | `POST /panel/shops/{s}/b2b/clients {vat_number}` | `cp:1155-1158` → `POST /shops/{s}/clients {vat_number, …}` | **différent** (route) | Route documentée : elle crée ou rattache l'entreprise par la TVA. Banc : sans TVA, refusé ; « Vérifier » remplit la société et l'adresse ; création 200. |
| Supprimer une entreprise | `DELETE /clients/{id}` | `cj:1858`, `cp:1214` | **pareil** | Banc : confirmation (« ses bureaux ne se suppriment pas »), puis `DELETE /clients/808`. |

## 3. Analyse B2B

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Mois ‹ › | `GET /panel/shops/{s}/b2b/dashboard?year=&month=` | `cp:873-883`, `cj` a-pas | **pareil** | Banc : `annee=2026&mois=11`, puis `mois=12`. |
| 6 indicateurs avec leurs écarts, et la somme des factures | `kpi.b2b_*` (`inv_sum`) | `cp:503` pclKpisPanel | **pareil** | Banc : « Factures 31 · 4 181 € » (`inv_sum` 4 180,5), panier 33,08 €, part 21,4 %. |
| Le reste du chiffre | `b2b_share_pct.total_sales` | `cp:873-935` | **pareil** | Banc : 25 754 € = 32 766 − 7 012. |
| Graphique, année choisie à part, tendance | `chart.months` | `cj` a-an, a-metrique | **pareil** | Banc : 2024 → `annee=2024`, « tendance 2024 ». |
| Seuil minimal d'une transaction B2B | `/admin/global-params/b2b_min_transaction_value` | `cp:873-935` | **pareil** | Banc : « 25,00 € ». |
| Sans le compte du magasin (données réelles) | — | `cp:592` pclTf (délai 25 s), `cp:643-651` pclRefusDit | **différent** | **Réel**, magasin 3, octobre 2026 : réponse en **45,5 s**. Les comptes consultant puis admin attendent chacun la fin de leur délai, puis le cockpit passe au relevé des tickets. Le texte dit « n'ont pas accès » alors que la cause est « Operation timed out ». |

Chiffres réels de novembre 2026, tirés du relevé des tickets (non comparables au panel : 401, voir « Non vérifié ») :

| Magasin | Ventes B2B | Tickets | Clients | Part B2B |
|---|---|---|---|---|
| 2 | 18 604,43 € | 179 | 66 | 11,4 % |
| 3 | 9 816,17 € | 80 | 18 | 14,9 % |
| 4 | 577,78 € | 5 | 3 | 1,0 % |

## 4. Bureaux (Livraison › Bureaux : la fiche d'un bureau)

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Modifier (l'éditeur) | `TFB:offices-edit.js:6,19-21,38` : `PATCH /{id}/editor`. TVA, nom et e-mail du contact obligatoires. Le contact est celui qui est actif avec le rôle « contact ». Logo. Site principal. Facturation par défaut « person ». | `cj:1170-1175` | **différent** | Banc : TVA et e-mail du contact vidés, la requête part quand même. Corps reçu : `{office:{name, tax_number:"", delivery_days:[1,2,3,4,5], billing_mode:"company"}, contact:{id:21, …, email:""}, site:null}`. Le contact pris est `contacts[0]`, sans regarder son rôle ni s'il est actif. Pas de logo. Capture `captures/clients-bureau-editeur-tva-vide.png`. |
| Réglages | `PUT /{id}/settings` (`TFB:offices.js:174-267` envoie `delivery_days:[]`, un défaut du panel) | `cj:1176-1180` | **pareil** | Banc : `{billing_mode, show_prices, conditions, segment, payment_terms, credit_limit:null, webshop_discount_percent:0, free_shipping_terms, delivery_days:[1..5]}`. |
| Catalogue (complet ou choisi) | `PUT /{id}/assortment` | `cj:1181-1186` | **pareil** | Banc : `{assortment_mode:"custom", show_prices:true, product_ids:[8 produits]}`. |
| Offres du bureau | `TFB:offices.js:221-230` : POST en brouillon, puis PUT des produits, puis PATCH de l'état | `cj:1187-1205` | **pareil** | Banc, même suite : `POST /40/offers {status:"draft"}` → `PUT …/3/products {items:[{id_product, id_product_portion:null, discount_amount:"0.50"}]}` → `PATCH …/3 {status:"active"}`. |
| Sites : ajouter, modifier, retirer | `TFB:offices.js:217` | `cj:1896-1905`, `cj:1223` | **pareil** | Banc : POST (pays BE), PATCH du seul champ changé (`{floor:"3"}`), `DELETE /40/sites/5`. |
| Départements | POST, PATCH, DELETE | `cj:965-966`, `cj:1206-1213` | **pareil** | Banc : nom vide refusé ; `POST /40/departments`, `PATCH /40/departments/11`. |
| Contacts | `TFB:offices.js:217` : e-mail **obligatoire** | `cj:967` | **différent** | Banc : `POST /40/contacts {name, email:"", …}`, envoyé sans e-mail. |
| Personnel | nom et e-mail obligatoires | `cj:968` | **pareil** | Banc : champs vides refusés ; POST et PATCH partent. |
| Bons | `POST /{id}/vouchers {id_voucher_code}` | `cj:969`, `cj:1211` | **pareil** | Banc : `{id_voucher_code:4}`. |
| Affiche | `POST …/poster {offer_id}` | `cj:1226-1227`, `cp:1302` | **pareil** | Banc : `{offer_id:null}` (le catalogue), PDF téléchargé. |
| Brochure | catalogue coché, offres derrière un interrupteur (`TFB:offices.js:60`) | `cj:1228-1231` | **pareil** | Par défaut, le catalogue seul, comme le panel. Banc : `{catalog:true, offer_ids:[]}`, PDF. |
| Cartes de bienvenue | `{mode, product_id, valid_to, cards, request_key}` | `cj:1232-1240` | **pareil** | Banc : formulaire vide refusé ; une carte nominative → PDF, avec `request_key`. |
| Réimprimer un lot | `GET …/print-batches/{b}/pdf` | `cj` b-lot | **pareil** | Banc : lot 9001 → PDF. |
| Fidélité de la société | `company_loyalty` | `cj:988` | **pareil** | Banc : 1 240 points et l'historique. |
| Supprimer le bureau | `DELETE /{id}` (case de confirmation) | `cj:1215-1219` | **pareil** | Banc : confirmation, puis `DELETE /40`. |
| Ajouter un bureau (assistant en 7 étapes) | `TFB:offices-onboarding.js:205-208` `POST /onboard` ; « résumé » non coché (`:39`) | `cj:1335-1365`, `cj:1267` | **différent** (confort) | Banc : contrôles vus (société, nom, TVA ; responsable et e-mail valide ; une adresse). Corps `/onboard` de même forme que le panel (office, contact role « contact », sites, departments, staff, voucher_ids, request_key, locale). Seule différence : `send_summary:true` par défaut. |

## 5. Bureaux en développement, questionnaire, demandes hors zone

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Statut d'une demande hors zone (new / reviewing / contacted / closed) | `PATCH /panel/shops/{s}/webshop-delivery-interests/{id} {management_status}` (`TFB:repositories/Webshop/DeliveryInterestRepository.php:16`) | `panel/src/boutique_tfb.php:627-640` | **pareil** | Banc : `POST /dashboard/bureaux-dev/hors-zone/statut {id:31, statut:"reviewing"}`. |

Le questionnaire, le formulaire public, « créer un bureau » depuis une demande et « effacer » n'ont pas pu être
vérifiés : voir « Non vérifié ».

## 6. Offres (Vendre › Offres)

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste et états : en cours, convertie, archivée | `GET /shops/{s}/offers` | `oc` ep_offres_client | **pareil** | Réel : 20 offres au magasin 2, 141 au magasin 3, 14 au magasin 4 ; heures lues (ex. 07:30). |
| Création : nom, client particulier ou B2B, jour et heure, retrait ou livraison, frais, conditions | `TFB:views/client/offer.view.php:183` (`datetime-local`) | `oj:305-345`, `oc:183-245` | **pareil** | Banc : `event_day:"2026-12-18T11:45"`, `id_client:801`, `active:1, status:0, realised:0`. |
| **Remise en %** | `TFB:offer.view.php:459-468`, `:595` : remise d'une pièce arrondie à 2 décimales, puis multipliée par la quantité | `oj:301` : `Math.round(q × pu × v) / 100`, sur la ligne | **cassé** | **Banc** : 35 × 5,50 € à 5 % → −9,63 €, ligne 182,87 €. Le panel donne −9,80 €, soit 35 × 5,22 € = 182,70 € (c'est ce qu'imprime le PDF réel de l'offre n° 212, magasin 3). **Réel** : le calcul du dashboard diffère sur 20 des 55 lignes remisées (offres n° 31, 32, 92, 155 et 212 au magasin 3 ; n° 172, 173 et 178 au magasin 4). Exemple : n° 31, 266 × 1,70 € à 5 % → 22,61 € au lieu de 23,94 €. Capture `captures/clients-offre-remise-arrondi.png` (ignorer sa colonne « Marge » : prix forcé au banc). |
| Remise en € par pièce | `TFB:offer.view.php:462` | `oj:301` | **pareil** | Banc : 7 × 0,15 € → 1,05 €. |
| Détails du corps envoyé | `TFB:services/Client/OfferService.php:29-39` : retrait → adresse et frais `null` ; case « active » ; `id_discount_type` et `discount_value` toujours envoyés (`offer.view.php:584-588`) | `oc:207-214`, `oc:233-237` | **différent** (confort) | Banc : retrait → `""` et `0` ; une ligne sans remise part sans `discount_value` ni `id_discount_type` ; pas de case « active » (toujours 1). |
| Modifier | `PATCH /offers/{id}` | `oj:369-391`, `oc:274` | **pareil** | Banc : seuls les champs changés partent (`event_day:"2026-12-12T12:15"`), les lignes ne partent pas si elles n'ont pas changé ; message « Offre enregistrée ». |
| PDF FR / NL / EN / IT / PL | `TFB:offer-pdf-language.js`, `GET /offers/{id}/document?lang=` | `oc:156-170` (tel quel) | **pareil** | **Réel**, offre n° 212, magasin 3 : le PDF du cockpit et l'original de TF Buddy ont la même taille (77 591 o) et le même texte ; 131 octets diffèrent (l'horodatage). NL, EN, IT et PL : 200, mêmes montants. Une langue inconnue retombe sur FR. |
| Convertir en commande | `TFB:offer.view.php:1561-1571` `{pick_up_datetime, id_offer}` + employé connecté | `oj:419-424`, `oc:291-301` | **pareil** | Banc : retrait vide refusé ; corps `{retrait:"2026-12-12T11:00", employe:57}` → `pick_up_datetime "… 11:00:00"`. L'employé est choisi à la main (voulu : le cockpit n'est pas un utilisateur TF Buddy). |
| Archiver / remettre en cours | `PATCH {active}` | `oj:409-417` | **pareil** | Banc : `{active:0}` puis `{active:1}`. |
| Supprimer | `DELETE /offers/{id}` | `oj:418`, `oc:285-290` | **pareil** | Banc : `DELETE`, puis « Offre n° 411 supprimée ». |

---

## À corriger

### 1. Bloquant

1. **La remise en % d'une offre** (`panel/public/dashboard/offres.js:301`).
   - Le dashboard calcule la remise sur la ligne entière. Le panel arrondit la remise d'une pièce, puis la multiplie par
     la quantité.
   - Les montants partent dans TF Buddy par `oc:227-237`. Sur les vraies offres, 20 lignes sur 55 changeraient, jusqu'à
     1,33 € par ligne.
   - Correction : `per = type 1 ? +(pu*v/100).toFixed(2) : +(+v).toFixed(2); rm = +(per * parseInt(q)).toFixed(2)`. Le
     total de la ligne devient alors `(pu − per) × q`, comme `offer.view.php:474`.

### 2. Différent du panel

2. **Le temps de l'Analyse B2B** (`cp:883` et `cp:592`).
   - Sans le compte du magasin, chaque mois attend environ 45 s avant de passer au relevé.
   - Correction : un délai court (5 à 8 s) pour les GET `/panel/*` avec les comptes du cockpit, ou garder l'échec en
     mémoire pendant la session.
3. **Le message d'échec de l'Analyse B2B** (`cp:643-651`, pclRefusDit).
   - Il dit « n'ont pas accès » même quand TF Buddy n'a pas répondu (code 0).
   - Correction : dire « TF Buddy ne répond pas » quand `code === 0`.
4. **« À compléter » sans Peppol dans la liste** (`cp:793`, `cp:163`).
   - La liste ignore l'identifiant Peppol, que la fiche compte.
   - Correction : prendre `peppol_identifier` dans `GET /shops/{s}/clients?type=b2b`, déjà gardé par pclListe, pour la
     liste.
5. **Les conditions d'une entreprise : la route** (`cp:1172-1180`).
   - Elles partent par `PATCH /clients/{id}`. La spécification de TF Buddy dit que cette route « rejette les champs
     commerciaux du magasin ».
   - Correction : envoyer `can_deferral` et `personal_discount_percent` d'une entreprise par
     `PATCH /panel/shops/{s}/b2b/clients/{id}`, comme le panel. Le confirmer d'abord avec le compte du magasin.
6. **L'éditeur du bureau** (`cj:1170-1175`).
   - TVA et e-mail du contact ne sont pas obligatoires.
   - Le contact pris est `contacts[0]`.
   - Correction : rendre la TVA et l'e-mail obligatoires, et prendre le contact actif dont `role === 'contact'`, comme
     `offices-edit.js:6,19-21`.
7. **Les contacts d'un bureau** (`cj:967`, RES.contacts).
   - L'e-mail n'y est pas obligatoire.
   - Correction : `requis: true` sur `email`, comme `TFB:offices.js:217`.

### 3. Confort

8. **Le corps de l'offre** (`oc:207-214`, `oc:233-237`).
   - Correction : `null` pour l'adresse et les frais d'un retrait.
   - Correction : `id_discount_type` et `discount_value` (`0.00`) sur chaque ligne, comme le panel.
9. **Le résumé envoyé par l'assistant « Ajouter un bureau »** (`cj:1267`).
   - `send_summary` est coché par défaut, alors que le panel le laisse décoché.
   - Correction : aligner le défaut, ou garder ce choix et le dire.

## Non vérifié

- **Les conditions d'une entreprise sont-elles acceptées par TF Buddy ?**
  - La spécification (`ClientGlobalUpdateInput`, prod et test) ne liste ni `can_deferral`, ni `payment_terms`, ni
    `personal_discount_percent`, ni `is_b2b` pour `PATCH /clients/{id}`.
  - Le panel, dans son ancien écran (« Przenieś », modale du particulier), les envoie pourtant par la même route.
  - Seule une écriture réelle avec le compte du magasin le dirait. Elle est interdite ici.
- **Relectures que le banc ne permet pas :**
  - la fiche d'une entreprise après une écriture : elle est servie par le simulateur des factures, qui ignore ces
    écritures ;
  - le profil (`PATCH /shops/3/clients/{id}`, non noté par le banc) ;
  - un client créé (identifiant fixe du simulateur) ;
  - une offre convertie (la conversion n'est pas simulée) ;
  - un bureau supprimé (la liste vient du simulateur de Livraison).
- **Fidélité des particuliers** (colonne et bloc de la fiche) : lue dans la base du cockpit (`/fidelite/profils/clients`),
  vide au banc.
- **Questionnaire, formulaire public `panel/public/bureau/` (`?m=3` et `?j=`), créer un bureau depuis une demande hors
  zone, effacer une copie.**
  - Ils demandent la base du cockpit (`panel_bureau_questionnaire`, `panel_bureau_dev`), absente du banc.
  - Au banc, le formulaire public rend « Questionnaire introuvable ».
  - Je ne l'ai pas ouvert en ligne : un simple GET du lien court crée le questionnaire en base (`bureaux_dev.php:443-444`).
- **L'Analyse B2B du panel sur un vrai mois** : `GET /panel/shops/3/b2b/dashboard?year=2026&month=11` rend 401
  `INVALID_TOKEN` par le proxy. Seuls les chiffres du relevé du cockpit sont donnés plus haut.
- **« Envoyer par e-mail » une offre** : il passe par la Boîte mail du cockpit. Non testé.
- **Personnes (membres) d'un bureau** : Livraison › Membres, hors de cette part.
