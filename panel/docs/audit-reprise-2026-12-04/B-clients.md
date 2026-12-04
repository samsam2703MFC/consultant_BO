# Audit B — menu « Klienci » du panel TF Buddy → dashboard du franchisé

Lecture seule, 04/12/2026. Panel : `/home/user/TFB-Panel`. Dashboard : `/home/user/consultant_BO/panel`.
Au dashboard, tout le module vit dans `panel/public/dashboard/clients.js` (Vendre › Clients : Particuliers, Entreprises
B2B, Analyse B2B ; et, monté par `livraison.js:598`, Livraison › Bureaux), serveur `panel/src/clients_panel.php`
(routes `GET /dashboard/clients/{particuliers,entreprises,fiche,analyse,bureaux}`, `POST /dashboard/clients/{client,tva,bureaux,bureaux/pdf}`).
Les offres : `panel/public/dashboard/offres.js` + `panel/src/offres_client.php` (Vendre › Offres, `/exploitation/offres-client*`).
Abréviations : `cj` = `clients.js`, `cp` = `clients_panel.php`, `oj` = `offres.js`, `oc` = `offres_client.php`, `lj` = `livraison.js`.
API = API TF Buddy (chemin après la base). `{s}` = magasin.

Les factures d'un client (impayés, relance, Peppol, paiements différés) : **voir l'audit Factures**.
Les commandes clients (`core/Routes/Client/OrderRoutes.php`, `/client-orders*`) relèvent de Commandes : ici seulement
quand la fiche B2B les montre.

---

## 1. `/clients/b2c` — Klienci indywidualni (particuliers)

Panel : `core/Routes/B2C/ClientRoutes.php`, `controllers/B2C/ClientController.php`, `views/client/b2c.view.php`
(liste + 2 modales), `views/client/b2c-create.twig` (création), anciennes actions `controllers/Client.php`
(`/Client/getClientById`, `updateClient`, `deleteClient`, `getClientByVatId`).

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste (prénom, nom, téléphone), recherche simple-datatables (nom), tri des colonnes, 25 par page | `GET /shops/{s}/clients?type=b2c` | `cj:419` vueParticuliers ; `cp:619` (même appel, gardé 15 min, pages `limit/offset`) | présente | Pas de tri par colonne ; 50 résultats montrés au plus (recherche serveur). En plus : filtres « Une remise », « Nom incomplet », « Compte en ligne », colonne Fidélité, résumé, « Nettoyer la base ». |
| Bouton « Préparer une offre » (`/Offer/manage/new/{id}`) | — (ouvre le formulaire d'offre) | `cj:1367` `p-offre` → Vendre › Offres pré-rempli | présente | — |
| Bouton « Ajouter » → `/clients/b2c/new` : prénom, nom* (required), téléphone* (`type=tel`, required), e-mail (`type=email`), rue, numéro, code postal, ville, commentaire ; jeton CSRF ; service : nom + téléphone obligatoires, valeurs chaînes | `POST /shops/{s}/clients` {name, surname, phone, email, street, street_number, city, zip, comment} | `cj:1234` p-form, `cj:1370` p-ok → `cp:836-847` | présente | Mêmes champs, mêmes obligatoires ; e-mail validé côté serveur (`cp:801`). |
| Modale « Modifier » (`#edit_b2c_modal`) : prénom, nom, rue, numéro, ville, CP, commentaire, téléphone, e-mail, **remise personnelle %** (`personal_discount_percent`, number) | lecture `GET /clients/{id}` ; écriture `PATCH /clients/{id}` {id, name, surname, street, street_number, city, zip, comment, phone, email, personal_discount_percent} | `cj:1369` p-modifier, `cj:1234` p-form, `cp:855-859` → `PATCH /clients/{id}` | **partielle** | **La remise personnelle n'est pas dans le formulaire** (`cj:1235`), et `PCL_CHAMPS_COORD` (`cp:62`) ne la laisse pas passer : impossible de donner ou changer la remise d'un particulier. La fiche l'affiche seulement (`cj:459`). |
| Bouton « X » supprimer (confirm) | `DELETE /clients/{id}` | `cj:1244`, `cj:1374` → `cp:879-882` | présente (autrement) | Le dashboard refuse la suppression d'un client créé par un autre magasin (`id_main_shop`), le panel non. |
| Bouton « Przenieś » (passer en B2B) → modale : TVA + recherche, société, paiement différé (switch), rue, numéro, ville, CP, commentaire, téléphone, e-mail, délai de paiement, remise %, **identifiant Peppol** ; envoie aussi `is_b2b=1, name=null, surname=null` | recherche `GET /clients?vat_id={tva}&vies_check=true` ; écriture `PATCH /clients/{id}` {tax_number, company_name, can_deferral, street, street_number, city, zip, comment, phone, email, payment_terms, personal_discount_percent, peppol_identifier, is_b2b, name, surname} | `cj:1239` p-entreprise, `cj:1306` verifierTva, `cj:1372` → `cp:866-878` ; TVA : `cp:895` (`POST /shops/{s}/clients/vat-lookup`, puis `POST /vies/lookup`) | **partielle** | Ni **identifiant Peppol**, ni commentaire, ni téléphone/e-mail dans la fenêtre (téléphone et e-mail restent ceux du particulier ; le Peppol se met ensuite dans « Données de base »). La recherche de TVA passe par une autre route (vat-lookup du magasin puis VIES). Contrôle en plus : société et TVA au format `^[A-Z]{2}[0-9A-Z]{6,14}$` obligatoires. |
| Redirections `/Client/b2c`, `/Client/b2c/new` | — | — | sans objet | — |

---

## 2. `/b2b/clients` — Firmy B2B (entreprises) + `/clients/{id}` (fiche)

Panel : `core/Routes/B2B/ClientRoutes.php`, `controllers/B2B/ClientController.php`, `ClientAttributesController.php`,
`services/B2B/*`, `repositories/B2B/*`, vues `views/b2b/clients/index.twig` (liste, 2 tiroirs, 1 modale) et
`details.twig` (fiche). L'ancienne page `/Client/b2b` (`controllers/Client.php::b2b`, `views/client/b2b.view.php`)
reste joignable par le raccourci de la barre du haut (`views/page_components/navbar.twig:175`) : elle est auditée en 2.c.

### 2.a Liste `/b2b/clients`

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Chargement de la liste (score, type, mode, commandes 12 m, CA 12 m, récurrence, crédit, profil) | `GET /panel/shops/{s}/b2b/clients?type=b2b&with_profile=1[&score&service_mode&client_type&search&limit&offset]` | `cp:639-648` (même route, `limit=1000`) ; repli `GET /shops/{s}/clients?type=b2b` + tickets pro si le compte du magasin n'est pas connecté | présente | En plus : repli sans compte du magasin. |
| Recherche (société, nom, TVA, téléphone, e-mail) | client | `cj:470` (société, TVA, ville) | partielle | Recherche par **téléphone et e-mail** absente (ville en plus). |
| Filtre Score A/B/C/D | client | `cj:509` | présente | — |
| Filtre CA 12 m (6 tranches : <1k, 1–2,5k, 2,5–5k, 5–7,5k, 7,5–10k, >10k) | client | `cj:510` (3 tranches : <1k, 1–5k, >5k) | partielle | Tranches moins fines. |
| Filtre fréquence (1–5, 6–10, 11–19, 20+) | client | `cj:511` (1–5, 6–19, 20+) | partielle | Tranches moins fines. |
| Bouton Réinitialiser | client | — | absente | (confort) |
| Bandeau « données incomplètes » + filtre (nom, adresse rue+ville, TVA, contact) | client | `cj:493-501` résumé « À corriger » + `e-incompl` `cj:1377`, `cp:138` | présente | Mêmes règles que le panel (le code postal et le Peppol ne comptent pas, voir erreurs). |
| Tri par colonne (société, TVA, score, type, mode, commandes, CA) | client | — | absente | Aucun tri au dashboard. |
| Pagination + taille de page | client | — (toute la liste) | absente | (confort) |
| Colonnes société, TVA, téléphone, score, type, mode, fréquence (avec médiane, « inactif »), CA, crédit (jauge + info-bulle) | — | `cj:513-519` | présente | Pas de téléphone en colonne ; pas d'info-bulle « inactif / raison ». |
| Ligne dépliée : KPI du profil (score, type, mode, commandes, cycle, CA, limite/utilisé), alerte crédit, notes du profil, explication du crédit | — | fiche à droite `cj:532-557` | partielle | **Notes du profil** (`profile.notes`) non affichées. |
| Ligne dépliée : historique des commandes (10 dernières, statut) | `GET /panel/shops/{s}/b2b/clients/{id}/orders?limit=20` | `cp:699-703`, `cj:550` | **partielle (erreur)** | La réponse `{…, recent:[…]}` est mal lue : liste toujours vide (voir erreurs). |
| Bouton « Préparer une offre » | — | `cj:1385` e-offre | présente | — |
| Lien œil → fiche `/clients/{id}` | — | clic sur la ligne → fiche à droite | présente | — |
| Modale « Ajouter un client B2B » : TVA (maxlength 20, format `^[A-Z]{2}[0-9A-Z]{6,12}$`), « Vérifier », carte société, avertissement « déjà ajouté », bouton Créer | `POST /panel/shops/{s}/b2b/clients/vat-lookup` {vat_number} ; `POST /panel/shops/{s}/b2b/clients` {vat_number} | `cj:1247` e-ajouter, `cj:1306`, `cj:1387` → `cp:836-847` | présente (autrement) | Autres routes : `POST /shops/{s}/clients/vat-lookup` puis `POST /vies/lookup`, et création `POST /shops/{s}/clients` {vat_number, company_name, street, street_number, city, zip, phone, email} (et non la route `/panel/…/b2b/clients`). En plus : adresse, téléphone, e-mail saisissables. À vérifier que la route du magasin crée bien un B2B rattaché (le panel ne l'utilise pas pour un B2B). |
| Tiroir « Données de base » (vue + édition) : TVA + **« Pobierz z VIES »** (remplit société, rue, n°, CP, ville en lecture seule), e-mail, téléphone, **remise %** (0–100, required, step 0,01), **paiement différé** (switch) ; n'envoie que les champs changés | `POST /panel/shops/{s}/b2b/clients/vies-fetch` {vat_number} ; `PATCH /panel/shops/{s}/b2b/clients/{id}` {email, phone, can_deferral, personal_discount_percent, + company_name, tax_number, street, street_number, city, zip si VIES} | `cj:1251` e-base, `cj:1392` → `cp:855-859` `PATCH /clients/{id}` | **partielle** | **Remise personnelle et paiement différé absents** de « Données de base » (`cj:1252`) et refusés par `PCL_CHAMPS_COORD` ; **délai de paiement** non plus. Pas de bouton VIES (l'adresse se saisit à la main). En plus : identifiant Peppol, note, adresse libre. |
| Tiroir « Profil commercial » : score, type (standard, vip, wholesale, restaurant, hotel, other), mode (pickup, delivery, both), crédit (case) + limite (min 0, obligatoire si crédit) | `POST /panel/shops/{s}/b2b/clients/{id}/profile` {score, client_type, service_mode, credit_enabled, credit_limit} | `cj:1255` e-profil, `cj:1394` → `cp:860-865` `PATCH /shops/{s}/clients/{id}` | partielle (autrement) | Autre route (`PATCH /shops/{s}/clients/{id}`). **Contrôle manquant** : crédit accordé sans limite accepté (le panel refuse). |
| Tiroir « Profil commercial », partie attributs : type B2B (dictionnaire), secteur, centres d'intérêt (multi), départements (multi) | `GET /panel/shops/{s}/b2b/dictionaries` ; `GET` / `POST /panel/shops/{s}/b2b/clients/{id}/attributes` {id_b2b_client_type, id_b2b_client_sector, interest_ids[], department_ids[]} | — (aucune trace de `attributes`/`dictionaries`) | **absente** | Tout `ClientAttributesController`. |

### 2.b Fiche `/clients/{id}` (`details.twig`)

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Aperçu : société, TVA, e-mail, téléphone, adresse, paiement différé, score, type, mode, commandes 12 m, CA 12 m, cycle, crédit (barre), notes | `GET /panel/shops/{s}/b2b/clients/{id}?type=b2b&with_profile=1` ; `GET …/profile` | `cp:668` (`GET /shops/{s}/clients/{id}`), `cj:532-557` | présente | Notes du profil absentes. En plus : impayés (voir audit Factures), bureaux de la société. |
| Formulaire « Données de base » : société, TVA, e-mail, téléphone, **rue, numéro, CP, ville** (libres), **paiement différé** | `PATCH /panel/shops/{s}/b2b/clients/{id}` {company_name, tax_number, street, street_number, city, zip, email, phone, can_deferral} | `cj:1251` e-base → `PATCH /clients/{id}` | **partielle** | **Paiement différé** absent. (Adresse et Peppol : présents, voir § Peppol.) |
| Formulaire « Profil » (score, type, mode, crédit, limite ≥ 0 obligatoire si crédit) | `POST …/profile` | `cj:1255` | partielle | Même contrôle manquant que 2.a. |
| Formulaire « Attributs » | `POST …/attributes` | — | **absente** | id. 2.a |
| Historique des commandes (10, n° cliquable, date, n° de ticket cliquable, montant, statut) | `GET …/b2b/clients/{id}/orders?limit=20` | `cj:550` | partielle (erreur) | Liste vide (erreur de lecture) ; pas de n° de ticket. |
| Modale « Aperçu de commande » (client, téléphone, retrait, valeur, commentaire, produits) | `GET /client-orders/{id}?include=products` | — | absente | (confort) |
| Modale « Détail du ticket » (produits, PU, qté, remise, montant) | `GET /transactions/{id}?include=products` | — | absente | (confort ; Caisse › Tickets existe ailleurs) |

### 2.c Ancienne page `/Client/b2b` (raccourci de la barre du haut)

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Liste (société, TVA, différé ✓/–, délai, téléphone), éditer, supprimer | `GET /shops/{s}/clients?type=b2b` ; `DELETE /clients/{id}` | `cj:482` ; suppression d'une entreprise : — | partielle | **Pas de suppression d'une entreprise** au dashboard (seulement un particulier, `cj:455`). |
| `/Client/b2b/new` : TVA* + recherche, société*, commentaire, délai de paiement* (number), remise %*, différé (`name="can_deferal"` : faute de frappe, jamais transmis), téléphone, e-mail*, rue, n°, ville, CP | `GET /clients?vat_id=…&vies_check=true` ; `POST /clients` {…, id_main_shop, is_b2b=1, name=null, surname=null, can_deferral=0} | `cj:1247` e-ajouter | partielle | Délai, remise, différé, commentaire non saisissables à la création (et pas ensuite, voir 2.a). |
| Modale d'édition : société, TVA, différé, rue, n°, ville, CP, commentaire, téléphone, e-mail, **délai de paiement**, **remise %**, **identifiant Peppol** | `PATCH /clients/{id}` {tous ces champs} | `cj:1251` e-base | partielle | Différé, délai, remise absents ; Peppol, adresse, commentaire présents. |

### Peppol et adresse (demande du chef)
- **Oui, le dashboard permet de compléter l'adresse d'une entreprise (rue, numéro, code postal, ville) et son
  identifiant Peppol** : fiche entreprise › « Données de base » (`cj:1251-1253`, ouverture `cj:1391`, envoi
  `cj:1392` → `cp:855-859`, `PATCH /clients/{id}` avec `street, street_number, zip, city, peppol_identifier` permis par
  `PCL_CHAMPS_COORD`, `cp:62`). Le panel moderne, lui, ne donne l'identifiant Peppol que dans l'ancienne modale
  `/Client/b2b` et dans « Przenieś » des particuliers ; son tiroir de la liste n'écrit l'adresse que depuis VIES.
- Limites : (1) l'identifiant Peppol n'est montré nulle part dans la fiche (seulement dans la fenêtre) ; (2) « à
  compléter » (`cp:138`, comme le panel) ne compte ni le **code postal**, ni le **numéro**, ni l'**identifiant Peppol** :
  une entreprise peut paraître complète et voir sa facture Peppol refusée pour une adresse incomplète ; (3)
  « Passer en entreprise » ne demande pas le Peppol (il faut rouvrir « Données de base »). Le refus Peppol lui-même :
  voir l'audit Factures.

---

## 3. `/offices` — Biura (bureaux)

Panel : `core/Routes/Office/OfficeRoutes.php`, `controllers/Office/OfficeController.php`, `services/Office/OfficeService.php`
(liste blanche), `OfficeDocumentService.php` (PDF), `repositories/Office/OfficeRepository.php` (tout sous
`/panel/shops/{s}/offices…`), vues `views/offices/*.twig`, JS `public/assets/js/offices.js`, `offices-onboarding.js`,
`offices-edit.js`, `offices-sites.js`, `office-catalog.js`, `office-offers.js`, `office-members.js`.
Au dashboard : Livraison › Bureaux (`lj:451` la liste ; `cj:577` vueBureauxLiv, `cj:849` tiroir d'un bureau,
`cj:925` assistant, `cj:999` création) ; relais `cp:760` (GET) et `cp:920` (écritures), liste blanche `cp:377`
(reprise de `OfficeService`).

| Élément du panel | Appel API (`/panel/shops/{s}/offices` + …) | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Liste : recherche (nom, société, TVA, ville, contact), filtre statut (active/pending), Actualiser | `GET ''`, `GET /options` | `lj:451-466` (colonnes bureau, site, tournée, personnes, statut) | partielle | Ni recherche ni filtre de statut dans la liste ; pas de colonnes catalogue (complet/réduit, nb), nb d'offres, prix affichés, nb de départements, mode de facturation. En plus : site de livraison changeable en ligne (`delivery-hub/office-site`, autre API). |
| Assistant « Nouveau bureau » (7 étapes) : société (choix ou création via `/vies`), nom, TVA, segment, paiement, limite de crédit, logo ; contact (nom, e-mail, tél., fonction) ; sites (point existant, adresse + autocomplétion geo, CP, ville, pays, bâtiment, étage, accès, tournée), créneau, validation, jours ; départements ; remise webshop, livraison offerte, prix affichés, bons ; personnel (+ CSV) ; facturation, envoyer le résumé, envoyer l'adhésion | `GET /geo/autocomplete|place|postcodes`, `POST /vies` {vat_number}, `POST /onboard` {office, contact, sites[], departments[], staff[], voucher_ids[], request_key, send_summary, send_membership, locale} | `cj:916-1037` ; société : `cj:1387` (création client B2B) ; geo `cj:593-638` | présente | En plus : « Créer une tournée » depuis l'étape Sites (`cj:1039…`), reprise des demandes hors zone. Contrôles : société, nom, TVA, contact + e-mail, au moins un site avec adresse, créneau début < fin (`cj:989`). |
| Ligne : « Modifier » (`offices-edit.js`) : nom, TVA, jours de livraison, facturation (person/company), logo, contact (nom, e-mail, tél.), site (adresse geo, CP, ville, pays, tournée, notes, accès 5/10/15 min) | `PATCH /{id}/editor` {office:{name, tax_number, delivery_days[], billing_mode, logo_data_url}, contact:{id, name, email, phone}, site} | — | **absente** | Aucune modification d'un bureau existant (nom, TVA, jours, facturation, logo, contact). |
| Ligne : « Supprimer » (case de confirmation) | `DELETE /{id}` | — | **absente** | — |
| Ligne : « Réglages de livraison » : tournée, créneau début/fin, heure limite, jours avant (0–3), dépôt 5/10/15 min | `GET` / `PUT /{id}/delivery-settings` {route_id, delivery_window_start, delivery_window_end, cutoff_time, cutoff_days_before, drop_minutes} | `cj:1277` b-livraison, `cj:1411` | présente | — |
| Ligne : « Sites » (`offices-sites.js`) : ajouter (nouveau ou point existant `delivery_site_id`), modifier, adresse geo | `POST /{id}/sites`, `PATCH /{id}/sites/{sid}` | `cj:1271` b-site, `cj:1403` (ajout seulement) | partielle | Modifier/retirer un site du bureau, rattacher un point existant (hors assistant) ; Livraison › Sites édite les sites par une autre API (`delivery-hub`). |
| Onglets du bureau : Départements / Contacts / Personnel (ajouter, modifier, supprimer ; nom*, effectif, actif / nom*, e-mail*, tél., fonction, actif / nom*, e-mail*) | `POST /{id}/{departments|contacts|staff}`, `PATCH …/{rid}`, `DELETE …/{rid}` | seulement dans l'assistant de création | **absente** après création | — |
| Onglet Bons : rattacher un bon (`id_voucher_code`), désactiver | `POST /{id}/vouchers` {id_voucher_code} ; `DELETE /{id}/vouchers/{vid}` | assistant seulement | **absente** après création | — |
| Onglet Réglages : facturation, prix affichés, conditions, champs de profil, jours de livraison | `PUT /{id}/settings` {billing_mode, show_prices, conditions, …, delivery_days[]} | — | **absente** | — |
| Page Catalogue `/offices/{id}/catalog` : mode complet/personnalisé, prix affichés, choix des produits (recherche), aperçu, enregistrer, brochure | `GET` / `PUT /{id}/assortment` {assortment_mode, show_prices, product_ids[]} ; aussi `PUT /{id}/catalog` {product_ids[]} | `cj:874` (lecture seule, avec l'aide « se règle dans TF Buddy ») | **absente** (écriture) | Lecture fausse, voir erreurs. |
| Page Offres du bureau `/offices/{id}/offers` : liste, nouvelle (nom, facturation, du/au), produits + remise par produit (≤ prix), activer, supprimer | `POST /{id}/offers` {name, billing_mode, status:'draft', valid_from, valid_to} ; `PUT /{id}/offers/{oid}/products` {items:[{id_product, id_product_portion, discount_amount}]} ; `PATCH /{id}/offers/{oid}` {status:'active'} ; `DELETE /{id}/offers/{oid}` | `cj:875` (lecture seule) | **absente** (écriture) | — |
| Page Personnes `/offices/{id}/members` : liste, recherche par e-mail, ajouter une personne existante, inviter par e-mail, lien d'invitation (générer, copier), retirer | `GET /{id}/members`, `GET /{id}/members/search?query=`, `POST /{id}/members` {client_id}, `POST /{id}/members/invite` {email, locale}, `GET`/`POST`/`DELETE /{id}/invite`, `DELETE /{id}/members/{mid}` ; `GET /webshop-url` | `cj:876-877` (liste, lien), `cj:1414` inviter, `cj:1416-1417` lien ; ajout/retrait : Livraison › Clients des bureaux `lj:657-664` | présente (autrement) | Ajout/retrait passent par `delivery-hub/membership` (autre API) ; pas de recherche par e-mail dans les bureaux ; pas de contrôle « URL du webshop configurée » avant le lien. |
| Affiche A2 : source = catalogue ou une offre | `POST /{id}/poster` {offer_id} → PDF | `cj:1316` (`corps: {}`) | partielle | Choix d'une offre comme source. |
| Cartes de bienvenue : personnalisées/vierges, produit*, valable jusqu'au*, lignes nom (≤100) + code (6, `[A-Z0-9]{6}`), ajouter, régénérer, historique | `POST /{id}/cards` {mode, product_id, valid_to, cards:[{name, code}], request_key} ; `GET /{id}/print-batches?before=` ; `GET /{id}/print-batches/{batch}/pdf` | `cj:1316-1323` (`corps: {request_key}` seul) | **partielle (erreur)** | Ni mode, ni produit, ni date, ni cartes envoyés : TF Buddy ne peut pas fabriquer les cartes. Historique des impressions et réimpression absents (`print-batches/{b}/pdf` hors liste blanche `cp:383`). |
| Brochure : catalogue oui/non, offres à joindre (cases) | `POST /{id}/brochure` {catalog, offer_ids[]} | `cj:1316` (`{catalog:true, offer_ids:[]}`) | partielle | Choix des offres jointes. |
| Fidélité de la société (solde, historique des points) | dans `GET /{id}` (`company_loyalty`) | — | absente | (confort) |
| Lien « Tournées » (`/client-orders/delivery-routes`) | — | Livraison › Tournées | présente | — |

---

## 4. `/Offer/manage` — Oferty (offres)

Panel : contrôleur MVC `controllers/Offer.php` (`manage/new|edit|delete`, `economics`, `sendOfferByEmail`), vue
`views/client/offer.view.php` ; routes `core/Routes/Client/OfferRoutes.php` (`/offers/{id}` → `views/client/offer/details.twig`,
`/client-offers/new` → `new.twig`, PDF, e-mail, conversion) ; service `services/Client/OfferService.php`, dépôt
`repositories/Client/OfferRepository.php` ; PDF : `public/assets/js/offer-pdf-language.js`.
Au dashboard : Vendre › Offres (`oj`, `oc`), par le compte admin ERP (`ErpApi`).

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Liste (nom, client, jour de l'événement, créée le, valeur), case « montrer les réalisées » | `GET /shops/{s}/offers?include=products,client` | `oc:115` (même appel), `oj:109-151` onglets En cours / Converties / Archivées / Toutes, recherche | présente | En plus : « À corriger » (événement passé, sans client/produit), compteurs. |
| Nouvelle offre : nom*, description, client (bascule B2B/B2C, deux listes ; ou client imposé depuis la fiche), retrait en magasin (case) sinon rue / CP / ville de livraison, frais de livraison (number, 0,01), conditions, **jour de l'événement (`datetime-local`)**, **active** (case, cochée) | `POST /offers` {name, description, id_client, in_store_pickup, delivery_street, delivery_zip, delivery_city, delivery_cost, conditions, event_day, active, products[], id_shop, realised=0, status=0} | `oj:285-345` formulaire, `oc:182-240` ocCorps, `oc:248` | **partielle** | **L'heure de l'événement** : champ `type=date` (`oj:325`) et le serveur n'accepte que `AAAA-MM-JJ` (`oc:195-197`) → l'heure saisie au panel est perdue, et réécrite à minuit à chaque modification. Case « active » : toujours 1 à la création (archivage ensuite). Contrôles en plus : frais 0–10 000, au moins un produit, produits du catalogue du magasin. |
| Lignes de l'offre : produit (liste), quantité (min 1), prix unitaire, **type de remise (1 = %, 2 = €)**, **valeur de remise**, remise calculée par pièce et totale, total ; retirer une ligne | dans `products[]` {product_name, id_product, quantity, unit_price, id_discount_type, discount_value, discount_amount, final_total_price} | `oj:300-345` (produit, quantité, prix, colonne Remise en lecture), `oc:205-232` | **partielle** | **Impossible de saisir une remise** par ligne (ni type, ni valeur) : la colonne n'affiche que la remise d'une offre existante ; une nouvelle ligne repart sans remise (`oj:439`, `oj:444`). |
| Marge par produit (prix → coût, marge) | `GET /shops/{s}/products/{id}?include=economics&sale_price_gross=…` | `oj:155-201` (coût de recette lu par `/exploitation/promos-magasin/produits`) | présente (autrement) | Calcul du cockpit, pas l'`economics` de TF Buddy. |
| Modifier (`/Offer/manage/edit/{id}`) : mêmes champs | `PATCH /offers/{id}` | `oc:259-265` | partielle | Mêmes manques (heure, remise). Refusée si convertie (contrôle en plus). |
| Supprimer (page de confirmation) | `DELETE /offers/{id}` | `oc:272-277`, `oj` supprForm | présente | Refusée si convertie (en plus). |
| PDF avec choix de langue (pl, fr, nl, en, it) | `GET /offers/{id}/document?lang=…` | `oj:253` (FR, NL, EN), `oc:142` (accepte fr, nl, en, it, pl) | partielle | IT et PL non proposés à l'écran. |
| E-mail de l'offre (par TF Buddy, son modèle) | `POST /offers/{id}/email` {id_shop, id_employee} | `oj:255`, `oj:402` → Boîte mail du cockpit, PDF joint | présente (autrement) | Envoyé par la boîte du cockpit, pas par TF Buddy (modèle « Offre » de TF Buddy non utilisé). |
| Convertir en commande : modale date + heure de retrait* | `POST /offers/{id}/convert-to-order` {pick_up_datetime, id_offer, id_employee = l'utilisateur} | `oj:410-422`, `oc:285-296` | présente | En plus : choix de l'employé qui prépare (obligatoire). |
| Fiche `/offers/{id}` (détail, produits, actions) | `GET /offers/{id}?include=products,client` | `oj:243-262` | présente | — |
| `/client-offers/new` (nouvelle page twig) | `POST /ajax/client-offers` (route du panel inexistante : `/ajax/client-offers/new`) | — | sans objet | Bug du panel, pas du dashboard. |
| Archiver / remettre en cours | — (absent du panel) | `oc:266-270` `PATCH /offers/{id}` {active} | en plus | — |

---

## 5. `/analysis/b2b` — Analiza klientów B2B

Panel : `controllers/Analysis/B2BController.php`, `repositories/B2BDashboardRepository.php`, `views/analysis/b2b_dashboard.twig`.
Au dashboard : Vendre › Clients › Analyse B2B (`cj:1193-1224`, `cp:717-758`).

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Filtre mois + année + « Appliquer » | `GET /panel/shops/{s}/b2b/dashboard?year=&month=` | `cj:1196` ‹ mois › (pas de mois futur), `cp:731` | présente | Repli « relevé des tickets » sans compte du magasin (en plus). |
| 6 KPI (ventes, transactions, panier moyen, clients uniques, part B2B, factures + **somme des factures**) avec écart mois précédent et année précédente | idem (`kpi.b2b_*` {value, mom_pct, yoy_pct, inv_sum}) | `cj:1211-1213`, `cp:351` | **partielle (erreur)** | **Somme des factures** (`inv_sum`) jamais lue en source panel. |
| Donut part B2B / détail (total des ventes) | idem (`b2b_share_pct.total_sales`) | `cj:1218-1219` | partielle | « Le reste du chiffre » absent en source panel (`d.ca` n'existe qu'en source relevé). |
| Note du seuil minimal d'une transaction B2B | paramètre global `b2b_min_transaction_value` | — | absente | (confort) |
| Graphique annuel : année choisie à part (N-2..N), métrique (ventes, transactions, clients uniques, part %), année vs année-1, courbe de tendance | idem (`chart.months[].curr_*/prev_*`) | `cj:1214-1216` (métrique ; l'année suit le mois choisi) | partielle | Courbe de tendance absente ; année du graphique liée au mois. |

---

## Absentes et partielles, par importance pour un franchisé au quotidien

**Bloquant**
1. Entreprise : donner/retirer le **paiement différé**, fixer le **délai de paiement** et la **remise personnelle** après la création — `PATCH /clients/{id}` {can_deferral, payment_terms, personal_discount_percent} (ou `PATCH /panel/shops/{s}/b2b/clients/{id}`), à ajouter à « Données de base » et à `PCL_CHAMPS_COORD`.

**Gênant**
2. Particulier : modifier la **remise personnelle** — `PATCH /clients/{id}` {personal_discount_percent}.
3. Offres : saisir une **remise par ligne** (type % / €, valeur) — `POST|PATCH /offers[/{id}]` products[] {id_discount_type, discount_value, discount_amount}.
4. Offres : **heure de l'événement** perdue — envoyer `event_day` « AAAA-MM-JJ HH:MM » (`datetime-local`).
5. Bureaux : **cartes de bienvenue** inutilisables (corps incomplet) — `POST /panel/shops/{s}/offices/{id}/cards` {mode, product_id, valid_to, cards[{name, code}], request_key}.
6. Bureaux : **modifier un bureau** (nom, TVA, jours, facturation, logo, contact) — `PATCH /panel/shops/{s}/offices/{id}/editor`.
7. Bureaux : **catalogue** du bureau — `PUT /panel/shops/{s}/offices/{id}/assortment` {assortment_mode, show_prices, product_ids[]}.
8. Bureaux : **offres du bureau** — `POST /{id}/offers`, `PUT /{id}/offers/{oid}/products`, `PATCH /{id}/offers/{oid}`, `DELETE /{id}/offers/{oid}`.
9. Bureaux : **réglages** (facturation, prix affichés, conditions, jours) — `PUT /panel/shops/{s}/offices/{id}/settings`.
10. Bureaux : **contacts, départements, personnel, bons** après la création — `POST|PATCH|DELETE /{id}/{contacts|departments|staff|vouchers}[/{rid}]`.
11. Entreprise : **dernières commandes** vides (erreur de lecture) — lire `recent[]` de `GET /panel/shops/{s}/b2b/clients/{id}/orders`.
12. Entreprise : profil commercial, **contrôle** « limite obligatoire si crédit accordé ».
13. Bureaux : **modifier / retirer un site** du bureau — `PATCH|DELETE /{id}/sites/{sid}`.
14. Bureaux : **supprimer un bureau** — `DELETE /panel/shops/{s}/offices/{id}`.
15. Entreprise : **supprimer** une entreprise — `DELETE /clients/{id}` (le dashboard ne le fait que pour un particulier).

**Confort**
16. Entreprise : attributs (type B2B, secteur, intérêts, départements) — `GET /panel/shops/{s}/b2b/dictionaries`, `GET|POST …/b2b/clients/{id}/attributes`.
17. Entreprise : rafraîchir société et adresse depuis VIES — `POST /panel/shops/{s}/b2b/clients/vies-fetch`.
18. « Passer en entreprise » : identifiant Peppol, note, téléphone, e-mail — dans le même `PATCH /clients/{id}`.
19. Liste B2B : tri par colonne, recherche téléphone/e-mail, tranches CA/fréquence du panel, pagination, réinitialiser ; notes du profil.
20. Fiche entreprise : aperçu d'une commande et d'un ticket — `GET /client-orders/{id}?include=products`, `GET /transactions/{id}?include=products`.
21. Offres : PDF en IT et PL — `GET /offers/{id}/document?lang=it|pl` (déjà permis par `oc:142`).
22. Bureaux : affiche depuis une offre (`{offer_id}`), brochure avec offres choisies (`{catalog, offer_ids}`), historique et réimpression (`GET /{id}/print-batches`, `GET /{id}/print-batches/{b}/pdf`), fidélité de la société, recherche + filtre de statut de la liste.
23. Analyse B2B : somme des factures (`inv_sum`), reste du chiffre (`total_sales`), courbe de tendance, année du graphique à part, note du seuil minimal.

## Erreurs vues dans le code du dashboard
- `cp:699-703` : les commandes d'une entreprise — TF Buddy rend `{orders_12m, ca_12m, avg_ticket, last_order_at, recurrence, recent:[{id, date, amount, id_order_status, id_transaction, ticket_key}]}` (lu ainsi par le panel, `details.twig:9`, `index.twig:1511`) ; `pclItems` (`cp:104`) ne cherche que `data|items|clients|offices|results` → toujours `[]`, et les champs lus (`pick_up_datetime`, `total_value`, `order_status`) ne sont pas ceux de `recent[]`.
- `cp:351-360` `pclKpisPanel` : ni `inv_sum` (→ `K.factures.ca` toujours vide, `cj:1213`) ni `total_sales` (→ pas de « reste du chiffre », `cj:1219`) en source panel.
- `cj:874` : le catalogue d'un bureau est dit « Réduit » si le mode vaut `restricted`, or TF Buddy dit `full | custom` (`office-catalog.js`, `offices.js`) → un catalogue personnalisé s'affiche « Complet ».
- `cj:875` : les offres d'un bureau lisent `discount_percent`, absent des offres de bureau (remise par produit `discount_amount`) → seule la date de fin s'affiche.
- `cj:1316-1319` : cartes de bienvenue envoyées avec `{request_key}` seul (le relais `cp:954` attend `mode, product_id, valid_to, cards`).
- `cp:804-817` / `cj:1255` : profil commercial accepté avec crédit accordé et limite vide ; la limite tapée part même crédit décoché (le panel envoie `null`).
- `cp:138` `pclManques` (règle du panel) : ni code postal, ni numéro, ni identifiant Peppol → « à compléter » ne signale pas les fiches que Peppol refusera.

## En plus / autrement au dashboard (sans jugement)
- Trois comptes (magasin, consultant, admin) et replis sans compte du magasin (liste de base + tickets pro, analyse par le relevé).
- Particuliers : compte en ligne, fidélité et son radar, « Nettoyer la base », noms incomplets signalés.
- Entreprises : impayés et relance (audit Factures), bureaux de la société, « À corriger ».
- Créations et profil passent par d'autres routes que le panel moderne (`POST /shops/{s}/clients`, `PATCH /shops/{s}/clients/{id}`, `/shops/{s}/clients/vat-lookup`, `/vies/lookup`).
- Bureaux : bureaux en développement, questionnaire public, demandes hors zone, « Créer une tournée » ; membres par `delivery-hub`.
- Offres : marge calculée par le cockpit, archivage, création depuis un e-mail, envoi par la boîte du cockpit, choix du préparateur.

Note sur le panel lui-même (hors dashboard) : `views/client/b2b.view.php:85` envoie `can_deferal` (faute) — le différé n'est jamais posé à la création par l'ancienne page ; `views/client/offer/new.twig:301` poste sur `/ajax/client-offers`, route inexistante.
