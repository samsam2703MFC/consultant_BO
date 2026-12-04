# Factures : inventaire tfb-panel → dashboard, et diagnostic Peppol

Lecture seule, 04/12/2026. Aucun appel réseau, aucun fichier des dépôts modifié. Dépôts lus : `/home/user/TFB-Panel`
(le panel TF Buddy) et `/home/user/consultant_BO` (`panel/src`, `panel/public/dashboard`, `shared/src`). Un audit voisin
existe déjà : `consultant_BO/panel/docs/audit-envois-tfb-panel-2026-12-03.md` (les envois) ; ce rapport le complète
(fonctions manquantes, cause Peppol). Rien de ce qui suit n'a pu être vérifié contre l'API réelle de TF Buddy : ce qui
dépend de sa réponse est marqué « à vérifier ».

---

## 1. Diagnostic Peppol (le plus important)

### 1.1 L'envoi, côte à côte

| | tfb-panel | dashboard |
|---|---|---|
| Déclencheur | clic « Envoyer par Peppol » : Émises (modale « Documents émis », `generated.twig:1082-1139`), page Statut Peppol (`peppol_status.twig:275-300`) | clic « envoyer » / « renvoyer » (détail d'une facture, onglet Peppol), « Envoyer les n » en lot (`factures.js:405-414, 455-456`) |
| Route interne | `POST /ajax/invoices/{id}/send-by-peppol`, `POST /ajax/corrections/{id}/send-by-peppol` (`core/Routes/Shop/PeppolRoutes.php`) ; le JS envoie `{id_invoice}`, ignoré | `POST /dashboard/factures/peppol` `{shop, id, correction?}` (`factures.php:729-750`) |
| Appel API | `POST /invoices/{id}/send/peppol` et `POST /corrections/{id}/send/peppol` (`InvoiceRepository.php:281-289`) | les mêmes chemins (`factures.php:739-744`) |
| Corps | `[]` (JSON `[]`, `Content-Type: application/json`) : ni `id_shop`, ni `id_employee` | `[]` (`achEcrire('POST', $chemin, [], 60)`, `factures.php:746`) : identique |
| Paramètre `shop_id` | non : `ApiClient::appendShopIdQueryParam` ne l'ajoute qu'aux GET (`ApiClient.php:55-66`) | non : identique |
| En-têtes | `Authorization: Bearer <jeton du panel>`, `Accept-Language: <langue de l'utilisateur>` (`ApiClient.php:36-53`) | `Authorization: Bearer <jeton du magasin>` (X-TFB-Jeton imposé à `PanelApi`), `Accept: application/json`, pas d'`Accept-Language` (`shared/src/panel_api.php:101-125`) |
| Compte | le jeton de la session du panel (celle de l'employé, avec son contexte de magasin) | le jeton du magasin connecté au dashboard **d'abord** ; s'il est refusé (401, 403, 404 « SHOP/ACCESS… »), repli sur le consultant puis l'admin (`tfb_appel.php:57-66` → `pclTf`, `clients_panel.php:438-470`) |
| Délai | aucun (cURL sans `CURLOPT_TIMEOUT`) | 60 s (`factures.php:746`), `set_time_limit(90)` |
| Contrôles avant | aucun : pas de magasin, pas de B2B (la modale propose Peppol à tout document non envoyé), pas de participant, « déjà envoyé » seulement à l'affichage | le compte du jeton est de ce magasin (`factures.php:638-645`), un employé dans le jeton (`:647, :732`), la facture est du magasin (`achAMoi`), B2B (`:736`), pas déjà envoyée (`:741, :744`) ; la note de crédit est de cette facture |
| Lecture de la réponse | **HTTP seulement** : `ApiClient::post` met `success = true` sur 200/201/204, sans regarder le corps (`ApiClient.php:243-257`) ; le contrôleur rend `json($resp)` toujours en HTTP 200 (`InvoiceController.php:246-258`) ; le JS ne regarde que `res.success` (`generated.twig:1088-1119`) | `tfaEcrire` : 2xx **et** pas de `success:false` (`tfb_appel.php:108-116`) ; rien d'autre n'est lu (ni `status`, ni `data.status`, ni `peppol_status`, ni `peppol_error`, ni `errors`) |
| Après l'envoi | le JS pose `was_sent_peppol = 1` dans son cache, sans relire ; `peppol_status`/`peppol_error` lus par `InvoiceModel` mais jamais affichés | message « Facture N envoyée par Peppol », puis relecture des listes (`factureChange`) ; l'état de la ligne vient de `facFacture` (`factures.php:87-101`) |
| `PeppolService` | ne sert **qu'aux participants du magasin** (lecture, génération) ; il ne regarde aucune réponse d'envoi (`services/Peppol/PeppolService.php`) | — |

Conclusion de la comparaison : **la requête Peppol du dashboard est identique à celle du panel** (même méthode, même
chemin, même corps vide). La cause n'est donc pas dans l'appel lui-même, mais dans ce qui l'entoure : le compte qui
l'autorise, les préalables (participants du magasin, identifiant du client) que le dashboard ne voit pas, et la lecture
de l'état après coup. Ni le panel ni le dashboard ne traitent une réponse 200 qui signale un échec dans son corps
autrement que par `success:false` ; le dashboard fait un peu mieux (il relit la facture et montre `peppol_error`).

### 1.2 Les participants Peppol du magasin

- Panel : Infos du magasin (`views/shop/current_information.twig:189-316`) lit `GET /shops/{s}?include=peppol_identifiers,employees`
  et affiche les identifiants (actif / inactif). S'il n'y en a aucun, un bouton « Générer les identifiants Peppol » appelle
  `POST /ajax/peppol-participants/generate` → `POST /shops/{s}/peppol-participants` corps `[]` (`PeppolRepository.php:28-31`,
  le magasin vient du jeton), puis relit `GET /shops/{s}/peppol-participants` (liste `{id, idShop, identifier, is_active}`,
  `PeppolParticipantModel`).
- Dashboard : **rien**. Aucun appel à `/peppol-participants` ni à `include=peppol_identifiers`. `doc_magasin.php:103` lit un
  champ `peppol_id` de la fiche du magasin, que le panel ne connaît pas (il lit `peppol_identifiers`) : il est sans doute
  toujours vide.
- Que TF Buddy exige un participant actif du magasin pour **envoyer** n'est pas écrit dans le panel (à vérifier dans
  l'API) ; c'est cependant l'usage Peppol (l'expéditeur doit être inscrit chez le point d'accès) et le panel le place
  comme préalable dans sa page.

### 1.3 L'identifiant Peppol du client

- Panel : `peppol_identifier` se saisit dans la fiche client B2B et B2C (`views/client/b2b.view.php:348-349`,
  `b2c.view.php:275-276` → `PATCH /clients/{id}`, `ClientRepository.php:23-25`) ; `ClientModel` lit aussi
  `peppol_verified`. Aucun contrôle de forme, aucun contrôle avant l'envoi.
- Dashboard : saisissable dans Clients › fiche entreprise › « Données de base » (`clients.js:1252`, `PATCH /clients/{id}`,
  `clients_panel.php:62, 791-801`, sans contrôle de forme). **Factures ne le lit pas, ne l'affiche pas, ne le vérifie pas** :
  `facClient` calcule un drapeau `peppol` (`factures.php:62`) que rien n'utilise ; `peppol_verified` n'est jamais lu.
  Un envoi vers une entreprise sans identifiant part quand même, et l'erreur revient de TF Buddy (si elle revient).

### 1.4 `peppol_status` / `peppol_error` après l'envoi (dashboard)

`facFacture` (`factures.php:88-90`, et `:98-100` pour les notes de crédit) :
`envoyee` si `was_sent_peppol = 1` et pas de `peppol_error` ; sinon `erreur` si `peppol_error` ou `peppol_status` ∈
{ERROR, FAILED, REJECTED} ; sinon `non` (B2B) ou rien. Défauts :
- `was_sent_peppol = 1` avec `peppol_status = ERROR` mais sans texte d'erreur → affiché **envoyée** ;
- un état intermédiaire (`PENDING`, `QUEUED`, `SENT`, `PROCESSING`… — valeurs réelles inconnues) avec `was_sent_peppol = 0`
  → affiché **pas envoyée**, avec le bouton « envoyer » : juste après le message « envoyée par Peppol », la ligne dit le
  contraire, et un second clic renvoie (double envoi) ;
- un `peppol_error` resté d'un ancien refus après un envoi réussi → **refusée** pour toujours, bouton « renvoyer » ;
- aucun état « en cours » ; les statuts finaux réels de TF Buddy ne sont pas connus (`DELIVERED` vient du banc,
  `docs/maquettes/clients-panel/banc/factures_sim.php:66`, une supposition) ;
- les noms d'erreur de `FAC_ERREURS` (`PEPPOL_PARTICIPANT_NOT_FOUND`, `PEPPOL_ALREADY_SENT`… `factures.php:44-53`) ne
  figurent nulle part dans tfb-panel : non vérifiés ; s'ils sont faux, le motif brut s'affiche (`pclMotif`).

### 1.5 Les causes plausibles de « Peppol ne fonctionne pas » depuis le dashboard (la plus probable d'abord)

1. **L'employé n'est pas trouvé dans le jeton du magasin : toute écriture des Factures est refusée, Peppol compris.**
   `achEmploye()` cherche `id_owner`, `id_employee`, `employee_id` (`panel/src/achats.php:469`). Or le jeton du panel
   TF Buddy porte l'employé dans `sub` : le panel exige `sub` et en **déduit** `id_owner` (`TFB-Panel/core/JwtService.php:13-14`),
   et le module Réglages du dashboard le lit déjà ainsi (`rglEmploye`, `panel/src/reglages_tfb.php:217` : « le `sub` du
   jeton du panel »). Les doublures de tests posent `id_owner` (`panel/bin/tests_factures.php:39`, et les autres
   `tests_*.php`), et les captures des Factures ont été prises sur le banc : aucune écriture n'a été faite en production.
   Si le jeton n'a pas `id_owner`, `factures.php:732` rend 403 « Pour envoyer par Peppol, connectez le compte TF Buddy du
   magasin… » alors que le compte **est** connecté (même chose pour établir, payée, e-mail, note de crédit, relance,
   `:647`). À vérifier en une minute (décoder la partie centrale du jeton dans le navigateur ; ne rien copier d'autre).
   Correction : `achEmploye()` = `tfaDuJeton(['sub', 'id_owner', 'id_employee', 'employee_id'])`, et des doublures de
   tests à la forme réelle (`sub`, `id_shop`, `panel_session_id`). Cela touche aussi Achats, Caisse, Produits, Production,
   Préparation (`grep achEmploye`).
2. **Le magasin n'est pas inscrit comme participant Peppol, et le dashboard ne le voit ni ne le corrige.** Voir 1.2.
   Correction : dans l'onglet Peppol, lire `GET /shops/{s}/peppol-participants` (identifiants, actif) ; s'il n'y en a pas
   d'actif, l'écrire en clair et proposer « Inscrire le magasin sur Peppol » → `POST /shops/{s}/peppol-participants`
   corps `[]` (compte du magasin seul, comme le panel), puis relire ; bloquer « envoyer » tant qu'aucun n'est actif.
   Remplacer `peppol_id` de `dmMagasinDe` par l'identifiant actif.
3. **L'entreprise destinataire n'a pas d'identifiant Peppol (ou il est faux).** Voir 1.3. Correction : lire
   `peppol_identifier` et `peppol_verified` du client (dans `facNoms`/`pclListe` ou `GET /shops/{s}/clients/{c}`) ; dans
   l'onglet Peppol et le détail, afficher « identifiant Peppol manquant » avec un lien vers la fiche Client ; refuser
   l'envoi avant l'appel avec ce texte ; contrôler la forme `schéma:valeur` (ex. `0208:…`) à la saisie.
4. **Le repli sur les comptes du cockpit.** Si le jeton du magasin est refusé (401 jeton expiré, 403, 404 dont le texte
   contient SHOP/ACCESS…), `tfaAppel` rejoue le POST avec le consultant puis l'admin (`tfb_appel.php:60-65`). Selon ce
   que l'API fait de ces comptes : l'envoi est refusé avec un texte trompeur (« Le compte TF Buddy connecté n'a pas
   accès… »), ou il part au nom de l'admin (contraire à « toute écriture exige le compte du magasin »). `achEmploye()` lit
   un jeton sans vérifier son échéance. Correction : pour Peppol (et e-mail, relance), `tfaMagasin` seul, sans repli ; un
   401 dit « session TF Buddy expirée, reconnectez-vous ».
5. **La lecture de l'état après l'envoi** (1.4) : le dashboard peut dire « envoyée » puis montrer « pas envoyée »
   (état asynchrone), ou l'inverse. Correction : après le POST, relire `GET /invoices/{id}` (ou la facture de la note) et
   décider sur `was_sent_peppol` / `peppol_status` / `peppol_error` ; lire aussi le corps de la réponse (`status`,
   `data.status`, `peppol_status`, `errors` non vide = échec) ; un état « en cours » sans bouton ; « envoyée » seulement
   si `was_sent_peppol = 1` **et** statut non en échec.
6. **Un propriétaire de plusieurs magasins.** Le jeton du panel porte un contexte de magasin (`id_shop`,
   `panel_session_id` ; le panel change de magasin par `POST /panel/auth/switch-shop` `{refresh_token, shop_id,
   context_version}`, `TFB-Panel/services/AuthService.php:71-80`). Le dashboard se connecte sans choisir de magasin
   (`/panel/auth/login {phone, pin}`) et ne sait pas changer de contexte : sur un autre magasin, `factures.php:642-645`
   refuse (« compte d'un autre magasin »), ou l'API répond 409 `PANEL_CONTEXT_CHANGED` (non reconnu, dit comme un refus
   générique). Correction : appeler `switch-shop` pour le magasin affiché, ou une connexion par magasin.
7. **La référence de l'acheteur.** Peppol BIS 3 exige une référence d'acheteur ou de bon de commande
   (règle PEPPOL-EN16931-R003). Le panel permet de poser `reference_comment` sur la facture (ancienne page d'édition,
   `PATCH /invoices/{id}`) et le n° de bon de commande sur les tickets (`PATCH /transactions/{id} {order_ref}`,
   `deferral.view.php:1739`) ; le dashboard ne permet ni l'un ni l'autre. Si TF Buddy ne met pas de valeur par défaut, le
   point d'accès refuse. À vérifier dans l'API (les refus en donneront le texte). Correction : champ « Référence » dans le
   détail d'une facture (`PATCH /invoices/{id} {reference_comment}`) et le bon de commande d'un ticket.
8. **Le délai de 60 s** (`factures.php:746`) : le panel n'en a pas. Un envoi lent (UBL, PDF, point d'accès) revient en
   code 0 : `tfaAppel` marque `incertain` mais `achEchec` dit « TF Buddy refuse l'envoi par Peppol (TF Buddy injoignable) »
   alors que le document a pu partir. Correction : 120 s, et sur `incertain` dire « issue incertaine » et relire l'état.
9. **Les données du destinataire sur la facture** (TVA, nom, adresse) : un B2B est reconnu par `is_b2b_client` ou
   `consignee_tax_number` (`factures.php:87`) ; une facture sans TVA du destinataire n'est ni listée dans Peppol ni
   envoyable (`:736`), et le dashboard ne permet pas de corriger le destinataire (le panel : `PATCH /invoices/{id}`
   `{consignee_name, consignee_address_1, consignee_address_2, consignee_tax_number}` avec la recherche VIES).
10. Mineur : pas d'`Accept-Language` (le panel l'envoie) ; une langue de document pourrait en dépendre côté API.

---

## 2. Inventaire de tfb-panel (tout ce qui touche aux factures)

Routes du panel : `core/Routes/Document/InvoiceRoutes.php`, `core/Routes/Shop/PeppolRoutes.php`,
`core/Routes/Document/InvoicePeriodTransferReportRoutes.php`, plus l'ancien routeur `/{Controller}/{méthode}`
(`controllers/Document.php`, `controllers/Sales.php`, `controllers/Client.php`). Menu (`navigation_items.twig:70-75`) :
À établir (`/Document/invoice/pending`), Factures émises (`/invoices/generated`), Aperçu des transactions et documents
(`/Document/invoice/overview`), Statut Peppol (`/invoices/peppol-status`), Paiements différés (`/Document/deferral/pending`) ;
Modèles › Facture (`/email-templates/invoice`).

### A. Établir

| # | Fonction (ce que voit/fait l'utilisateur) | Route du panel | Appel API TF Buddy | Contrôles |
|---|---|---|---|---|
| A1 | Clients ayant des tickets « facture requise » (B2B / particuliers) | page `/Document/invoice/pending` | `GET /shops/{s}/clients/invoice-pending` | — |
| A2 | Tickets à facturer d'un client (clé, montant, date, « Webshop ») | `getJSON Document/getNonGeneratedInvoiceTicketByClient/{c}` | `GET /shops/{s}/clients/{c}/transactions/invoice-pending` | — |
| A3 | Établir la facture des tickets cochés, à une date | `getJSON Document/generateInvoiceFromTicket` (`invoice.view.php:237`) | `POST /shops/{s}/clients/{c}/transactions/generate-invoice` `{id_client, transactions:[ids], invoiced_date, id_shop}` | client choisi, ≥1 ticket, une demande webshop seule, ticket d'un autre mois → avertissement + case à cocher ; puis rechargement (pas de PDF) |
| A4 | Clients en paiement différé | `/Document/deferral/pending` | `GET /shops/{s}/clients/deferral-pending` | — |
| A5 | Tickets non payés d'un client (produits, remises, PO#, remarque, commande) | `getJSON Document/getDeferralForB2BClient/{c}` | `GET /shops/{s}/clients/{c}/transactions/deferral-pending` | — |
| A6 | Établir la facture différée | `POST /ajax/invoices/deferrals` | `POST /shops/{s}/clients/{c}/transactions/generate-deferral` `{id_client, term_payment, transactions, invoiced_date, include_personal_discount, po_hash?, id_shop}` | client, délai non vide, ≥1 ticket, un seul PO# commun, mois ; puis téléchargement du PDF de `inserted_id` |
| A7 | Remise par produit d'un ticket différé | `getJSON Sales/updateTransactionProducts/{t}` | `PATCH /transactions/{t}/products` `[{id_product, item_discount_value}]` | — |
| A8 | N° de bon de commande (PO#) d'un ticket | `PATCH /ajax/transactions/{t}` | `PATCH /transactions/{t}` `{order_ref}` | — |
| A9 | Remarque d'un ticket (différés, et modale « Tickets » d'une facture) | `PATCH /ajax/transactions/{t}` | `PATCH /transactions/{t}` `{id, remark}` | — |
| A10 | Détail d'un ticket ; profil de l'entreprise (modale) | `GET /ajax/transactions/{t}`, `GET /ajax/b2b/clients/{c}` | `GET /transactions/{t}` ; route B2B du panel | — |
| A11 | Rattacher un client à un ticket, « facture requise » | `getJSON Sales/assignTransaction`, `Sales/changeTransactionInvoicingStatus` | `PATCH /transactions/{t}` `{id, id_client}` / `{id, will_be_invoiced}` | — |
| A12 | Facture manuelle, depuis une commande ou une offre | — | **n'existe pas dans le panel** (seul le drapeau `webshop_invoice_request` d'un ticket) | — |

### B. Consulter

| # | Fonction | Route du panel | Appel API | Contrôles |
|---|---|---|---|---|
| B1 | Factures émises, mode « par client » (B2B, payées masquables) | `GET /ajax/clients/{c}/invoices` | `GET /shops/{s}/clients/{c}/invoices` | — |
| B2 | Mode « par date » (jour ou mois) | `GET /ajax/invoices/by-date?date=|month=` | `GET /shops/{s}/invoices?date=AAAA-MM-JJ|AAAA-MM&client_type=b2b` | format de date |
| B3 | Mode « dernière année » | `GET /ajax/invoices?date_from&date_to` | `GET /shops/{s}/invoices?date_from=&date_to=` | format |
| B4 | Listes de choix : clients ayant des factures, dates | page `/invoices/generated` | `GET /shops/{s}/invoices/clients`, `GET /shops/{s}/invoices/dates` | — |
| B5 | Tuiles : total, impayées, payées, Peppol envoyées / non envoyées (filtres) | JS | — (calcul sur `was_paid`, `was_sent_peppol`, `is_b2b_client`) | — |
| B6 | Documents émis : facture + notes de crédit (PDF, Peppol, modifier le client) | `GET /ajax/invoices/{id}/issued-documents` | `GET /invoices/{id}?with_corrections=1` | — |
| B7 | Tickets d'une facture (et leur remarque) | `GET /ajax/invoices/{id}/transactions` | `GET /invoices/{id}/transactions` | — |
| B8 | Données d'une facture | `GET /ajax/invoices/{id}` | `GET /invoices/{id}` | — |

### C. Modifier

| # | Fonction | Route du panel | Appel API | Contrôles |
|---|---|---|---|---|
| C1 | Marquer payée (date) | `PATCH /ajax/invoices/{id}` | `PATCH /invoices/{id}` `{id, date_of_payment}` | date choisie et valide |
| C2 | Modifier le destinataire d'une facture (+ recherche VIES) | `PATCH /ajax/invoices/{id}` ; `POST /ajax/b2b/clients/vies-fetch` | `PATCH /invoices/{id}` `{consignee_name, consignee_address_1, consignee_address_2, consignee_tax_number}` ; `POST /panel/shops/{s}/b2b/clients/vies-fetch` `{vat_number}` | aucun |
| C3 | Même chose sur une note de crédit | `PATCH /ajax/corrections/{id}` | **route absente du panel** (bug : rien n'est envoyé) | — |
| C4 | Ancienne page d'édition (`/Document/invoice/edit/{id}`, formulaire) | POST du formulaire | `PATCH /invoices/{id}` `{consignor_name, consignor_tax_number, consignor_address_1, consignor_address_2, consignor_phone, consignor_bank, consignee_name, consignee_tax_number, consignee_address_1, consignee_address_2, reference_comment, id}` | aucun |
| C5 | Paiement différé payé (ancienne page) | `getJSON Document/paidDeferral` | `PATCH /deferral/{id}/paid` `{id, date_of_payment}` | date |

Champs de `PATCH /invoices/{id}` vus dans le panel : `date_of_payment` ; `consignee_name`, `consignee_address_1`,
`consignee_address_2`, `consignee_tax_number` ; `consignor_name`, `consignor_tax_number`, `consignor_address_1`,
`consignor_address_2`, `consignor_phone`, `consignor_bank` ; `reference_comment` ; `id`.

### D. Notes de crédit

| # | Fonction | Route du panel | Appel API | Contrôles |
|---|---|---|---|---|
| D1 | Éditeur de note de crédit : en-têtes (émetteur, destinataire, n°), lignes après corrections, totaux, TVA | `GET /invoices/{id}/credit-note` | `GET /invoices/{id}?target=credit_note` (`invoice`, `lines[{group_key, id_product, product_name, product_portion_label, vat_rate, unit_gross_price, quantity, net, vat, gross}]`, `vat_summary`) ; produits vendables (ajout d'une ligne) | — |
| D2 | Enregistrer : changer **quantité, prix unitaire, remise**, retirer une ligne, **ajouter un produit**, motif | `POST /ajax/invoices/{id}/corrections` | `POST /invoices/{id}/corrections` `{id_invoice, correction_reason, desired_lines:[{group_key, id_product, product_name, unit_gross_price, quantity, item_tax_perc, item_discount_value, total_gross_value_after_discount}]}` (l'état final complet) | « aucun changement » refusé ; puis PDF de la facture dans une langue |
| D3 | PDF de la note | `GET /ajax/corrections/{id}/pdf?lang=` | `GET /corrections/{id}/document?lang=pl|fr|nl|en|it` | langue dans la liste |
| D4 | Peppol de la note | `POST /ajax/corrections/{id}/send-by-peppol` | `POST /corrections/{id}/send/peppol` `[]` | aucun |

### E. Envoyer

| # | Fonction | Route du panel | Appel API | Contrôles |
|---|---|---|---|---|
| E1 | PDF d'une facture, langue au choix | `GET /ajax/invoices/{id}/pdf?lang=` | `GET /invoices/{id}/document?lang=pl|fr|nl|en|it` (une seule variante, celle de TF Buddy) | langue |
| E2 | E-mail de la facture | `getJSON Document/sendInvoiceByEmail` | `POST /invoices/{id}/email` `{id_shop, id_employee}` | aucun (renvoi sans confirmation) |
| E3 | Peppol de la facture | `POST /ajax/invoices/{id}/send-by-peppol` | `POST /invoices/{id}/send/peppol` `[]` | aucun |
| E4 | Page Statut Peppol : factures d'une année, envoyée ou non, « Envoyer » | `/invoices/peppol-status` ; `getJSON Document/getInvoicesByDate/{année}` | `GET /shops/{s}/invoices?date=AAAA` | — |
| E5 | Participants Peppol du magasin : lire, générer | `GET /ajax/peppol-participants`, `POST /ajax/peppol-participants/generate` ; page Infos magasin | `GET /shops/{s}/peppol-participants` ; `GET /shops/{s}?include=peppol_identifiers,employees` ; `POST /shops/{s}/peppol-participants` `[]` | génération proposée seulement s'il n'y en a aucun |
| E6 | Identifiant Peppol d'un client | `getJSON Client/updateClient/{c}` | `PATCH /clients/{c}` `{…, peppol_identifier}` ; lecture `peppol_identifier`, `peppol_verified` | aucun |
| E7 | Téléchargement groupé (ZIP) des factures cochées | `getPDF Document/getGroupedInvoices` | `POST /invoices/zip` corps = liste d'ids | — |
| E8 | Modèle d'e-mail de facture | `/email-templates/invoice` | `/shops/{s}/email-templates…`, `PATCH /email-templates/{id}` | — |

### F. Se faire payer

| # | Fonction | Route du panel | Appel API | Contrôles |
|---|---|---|---|---|
| F1 | Modale « Relances » : toutes les entreprises ayant des impayés, avec leur nombre (groupées « plusieurs » / « une ») | `GET /ajax/clients/unpaid` | `GET /shops/{s}/unpaid-invoices/clients`, puis `GET /shops/{s}/clients/{c}/unpaid-invoices` par client | B2B seulement |
| F2 | Impayés d'un client (échéance en rouge si dépassée) | `GET /ajax/clients/{c}/invoices` filtré `was_paid = 0` | `GET /shops/{s}/clients/{c}/invoices` | — |
| F3 | Relance aimable / ferme des factures cochées | `POST /ajax/client/{c}/invoices/reminders/soft|hard` | `POST /client/{c}/invoices/reminders/soft|hard` `{id_client, invoice_ids, id_shop, id_employee}` | ≥1 facture, client choisi |
| F4 | Ancienne page Impayés (B2B/B2C) | `/Document/invoice/unpaid` | `GET /shops/{s}/unpaid-invoices/clients`, `…/clients/{c}/unpaid-invoices` | — |

### G. Récapitulatifs, exports

| # | Fonction | Route du panel | Appel API |
|---|---|---|---|
| G1 | Récapitulatif PDF d'un mois | `/Document/invoice/monthly/{AAAA-MM}` | `GET /shops/{s}/invoices/summary?period=AAAA-MM` |
| G2 | Rapport des factures reportées sur un autre mois (+ document) | `GET /ajax/reports/sales/monthly/invoice-period-transfers(/document)` | `GET /shops/{s}/reports/sales/monthly/invoice-period-transfers?…` (+ `/document`) |
| G3 | Documents Z (jour, mois) | `/Document/docx/…` | hors Factures (caisse) |

---

## 3. Ce que le dashboard a

- `panel/src/factures.php` : lectures `GET /dashboard/factures/{a-facturer, tickets, emises, facture, avoir, impayees, compte, document}`,
  écritures `POST /dashboard/factures/{etablir, payee, email, peppol, avoir, relance}` ; il relit avant d'écrire
  (client et tickets encore à facturer, facture du magasin, pas déjà payée / envoyée, B2B pour Peppol, impayées pour la
  relance, note pas au-delà de la facture) ; exige le compte du magasin (`achEmploye`) et le bon magasin du jeton.
- `panel/public/dashboard/factures.js` : onglets À facturer, Émises (mois ou année ; détail ; PDF FR/NL/EN ; Marquer
  payée ; e-mail ; Peppol ; note de crédit ; relance), Paiements différés (délai, remise personnelle, bon commun),
  Documents (récapitulatif), Peppol (à envoyer / refusés / envoyés, envoi en lot).
- `panel/src/doc_magasin.php` + `facDocFacture/facDocAvoir/facDocRecap` : PDF recomposés au gabarit (FR/NL/EN), l'original
  TF Buddy si une mention manque ou si les totaux ne retombent pas ; `original=1`.
- `panel/src/clients_panel.php` : fiche entreprise avec ses impayés (`facImpayees`, `facImpayesResume`), « Relancer… »,
  « Ouvrir dans Factures » ; `peppol_identifier` saisissable (« Données de base »), non affiché ailleurs.
- `panel/src/caisse.php` : rattacher un client, « facture requise » (`PATCH /transactions/{id}` `{id_client, will_be_invoiced}`),
  remarque, PDF du ticket ou de sa facture.
- `panel/src/tfb_appel.php` / `achats.php` : `tfaAppel` (magasin d'abord, puis consultant, admin), `tfaEcrire`
  (2xx et pas `success:false`), `achEmploye` (`id_owner|id_employee|employee_id`).
- Pas codé (dit par `docs/maquettes/factures/LISEZMOI.md`) : le ZIP groupé ; la remise ligne par ligne d'un différé.

---

## 4. Correspondance, fonction par fonction

| Panel | Dashboard | État | Ce qui manque / appel à faire |
|---|---|---|---|
| A1-A2 clients et tickets à facturer | À facturer | présent | — |
| A3 établir depuis tickets | `etablir` type facture | présent | (ouvrir le PDF après, comme le différé du panel : à ajouter) |
| A4-A5 différés | Paiements différés | présent | — |
| A6 établir un différé | `etablir` type differe | présent | le PDF n'est pas ouvert après (le panel le télécharge) |
| A7 remise par produit d'un ticket différé | — | **absent** | `PATCH /transactions/{t}/products` `[{id_product, item_discount_value}]` |
| A8 PO# d'un ticket | lu (`po`), pas modifiable | **partiel** | `PATCH /transactions/{t}` `{order_ref}` |
| A9 remarque d'un ticket | Caisse › Tickets ; lecture seule dans Factures | partiel | `PATCH /transactions/{t}` `{id, remark}` depuis le détail de facture |
| A10-A11 détail, rattacher, facture requise | Caisse, Clients | présent | — |
| A12 facture manuelle / depuis commande ou offre | — | absent (absent du panel aussi) | pas d'appel connu dans le panel |
| B1 toutes les factures d'un client (payées comprises) | non (`/clients/{id}/invoices` n'est plus lu ; seulement les impayées) | **partiel** | `GET /shops/{s}/clients/{c}/invoices` |
| B2-B3 par date, dernière année | Émises par mois ou année | présent | (pas de jour précis ; sans gravité) |
| B4 listes de choix | sélecteurs mois / année | présent (autrement) | — |
| B5 tuiles | résumé | présent | — |
| B6-B8 documents émis, tickets, données | détail de facture | présent | — |
| C1 marquer payée | `payee` | présent | — |
| C2 corriger le destinataire (+ VIES) | — | **absent** | `PATCH /invoices/{id}` `{consignee_name, consignee_address_1, consignee_address_2, consignee_tax_number}` ; `POST /panel/shops/{s}/b2b/clients/vies-fetch` `{vat_number}` |
| C3 destinataire d'une note | — | absent (cassé dans le panel) | route API à confirmer |
| C4 édition complète (émetteur, `reference_comment`) | — | **absent** | `PATCH /invoices/{id}` `{reference_comment}` (et `consignor_*` si voulu) |
| C5 différé payé (ancien) | `payee` via `PATCH /invoices/{id}` | présent (autre route) | vérifier qu'une facture différée se solde bien par `PATCH /invoices/{id}` (le panel ancien utilisait `PATCH /deferral/{id}/paid`) |
| D1-D2 note de crédit | `avoir` : baisser une quantité seulement, motif ≥ 3 car. | **partiel** | même `POST /invoices/{id}/corrections` : permettre prix unitaire, remise, ajout d'un produit (liste des produits vendables) |
| D3 PDF de la note | FR/NL/EN, recomposé ou original | présent | pl, it absents (sans gravité ici) |
| D4 Peppol de la note | `peppol` + `correction` | présent | voir diagnostic |
| E1 PDF facture | FR/NL/EN | présent | — |
| E2 e-mail | `email` | présent | — |
| E3 Peppol facture | `peppol` | présent mais **ne fonctionne pas** | voir §1.5 |
| E4 statut Peppol | onglet Peppol (+ lot) | présent | états intermédiaires mal lus (§1.4) |
| E5 participants Peppol du magasin | — | **absent** | `GET /shops/{s}/peppol-participants` ; `POST /shops/{s}/peppol-participants` `[]` |
| E6 identifiant Peppol du client | saisi dans Clients ; ni lu ni contrôlé dans Factures | **partiel** | lire `peppol_identifier`, `peppol_verified` (`GET /shops/{s}/clients/{c}`) ; `PATCH /clients/{c}` `{peppol_identifier}` |
| E7 ZIP groupé | — | **absent** | `POST /invoices/zip` (liste d'ids) : le relais du cockpit ne sert de fichier qu'en GET |
| E8 modèle d'e-mail | Réglages › Modèles | présent | — |
| F1 toutes les entreprises avec impayés | — (relance client par client) | **partiel** | `GET /shops/{s}/unpaid-invoices/clients` |
| F2 impayés d'un client | `impayees` | présent | — |
| F3 relances | `relance` aimable / ferme | présent | — |
| G1 récapitulatif du mois | Documents | présent | — |
| G2 factures reportées | Rapports (`rapports_tfb.php`) | présent | — |

### Absentes et partielles, classées par importance (franchisé qui facture des entreprises)

| Rang | Fonction | Pourquoi | Appel API |
|---|---|---|---|
| 1 | Envoyer par Peppol, réellement (compte : `sub` du jeton ; pas de repli ; lecture de l'état) | envoyer | `POST /invoices/{id}/send/peppol` `[]`, `POST /corrections/{id}/send/peppol` `[]`, puis `GET /invoices/{id}?with_corrections=1` |
| 2 | Participants Peppol du magasin (lire, inscrire) | envoyer | `GET /shops/{s}/peppol-participants` ; `POST /shops/{s}/peppol-participants` `[]` |
| 3 | Identifiant Peppol de l'entreprise visible et contrôlé dans Factures | envoyer | `GET /shops/{s}/clients/{c}` (`peppol_identifier`, `peppol_verified`) ; `PATCH /clients/{c}` |
| 4 | Corriger le destinataire d'une facture (nom, adresses, TVA, VIES) | corriger | `PATCH /invoices/{id}` `{consignee_name, consignee_address_1, consignee_address_2, consignee_tax_number}` ; `POST /panel/shops/{s}/b2b/clients/vies-fetch` `{vat_number}` |
| 5 | Référence / bon de commande de la facture | corriger, envoyer (Peppol) | `PATCH /invoices/{id}` `{reference_comment}` ; `PATCH /transactions/{t}` `{order_ref}` |
| 6 | Note de crédit complète (prix, remise, produit ajouté) | corriger | `POST /invoices/{id}/corrections` `{id_invoice, correction_reason, desired_lines[…]}` |
| 7 | Toutes les entreprises ayant des impayés (liste de relance) | se faire payer | `GET /shops/{s}/unpaid-invoices/clients` (+ `/shops/{s}/clients/{c}/unpaid-invoices`) |
| 8 | Toutes les factures d'un client, payées comprises | se faire payer, répondre au client | `GET /shops/{s}/clients/{c}/invoices` |
| 9 | Remise par produit d'un ticket différé | générer | `PATCH /transactions/{t}/products` `[{id_product, item_discount_value}]` |
| 10 | Remarque des tickets depuis la facture | générer, corriger | `PATCH /transactions/{t}` `{id, remark}` |
| 11 | Le PDF ouvert après l'établissement | générer | `GET /invoices/{inserted_id}/document?lang=` |
| 12 | ZIP des factures cochées | comptable | `POST /invoices/zip` `[ids]` |
| 13 | PDF en polonais, italien | rare | `GET /invoices/{id}/document?lang=pl|it` |

---

## 5. Notes diverses

- Les noms d'erreur nommés de `FAC_ERREURS` sont des suppositions (aucun dans tfb-panel) ; le banc
  (`factures_sim.php:209-214`) invente aussi un refus 422 `PEPPOL_PARTICIPANT_NOT_FOUND` et un statut `DELIVERED`.
- Le panel n'affiche jamais `peppol_status` ni `peppol_error` ; il ne filtre pas le B2B dans la modale des documents émis ;
  son ancienne page appelle `SendByPeppol`, qui n'existe pas (`invoice.view.php:1101, 1226`).
- `doc_magasin.php:103` lit `peppol_id` de la fiche du magasin : champ inconnu du panel (qui lit `peppol_identifiers`).
- Les doublures de tests (`panel/bin/tests_*.php`) donnent au jeton `id_owner` et `shop` ; le jeton réel du panel porte
  `sub`, `id_shop`, `panel_session_id`, `exp`, `owner_name`, `owner_role`, `owner_lang_code`, `permissions`
  (`TFB-Panel/core/JwtService.php:13-15`, `services/AuthService.php:45-57`).
