# 2 · Factures, notes de crédit, différés, Peppol : audit fonctionnel du 04/12/2026

Ce rapport compare Dashboard › Factures (`panel/public/dashboard/factures.js`, `panel/src/factures.php`, et
`panel/src/doc_magasin.php` pour les pièces) au menu « Finanse » du panel TF Buddy
(`views/page_components/navigation_items.twig:68-79`). Le point de départ est l'inventaire de la reprise
(`panel/docs/audit-reprise-2026-12-04/factures-peppol.md`, cité « reprise A1… G2 »).

| Menu du panel | Dashboard |
|---|---|
| Faktury › Do wystawienia (`/Document/invoice/pending`) | Factures › À facturer |
| Faktury › Wystawione faktury (`/invoices/generated`) | Factures › Émises |
| Faktury › Przegląd transakcji i dokumentów (`/Document/invoice/overview` : le récapitulatif du mois, `invoice.view.php:1806-1862`) | Factures › Documents › Récapitulatif PDF |
| Faktury › Status Peppol (`/invoices/peppol-status`) | Factures › Peppol |
| Odroczone płatności (`/Document/deferral/pending`) | Factures › Paiements différés |
| Koszty sklepu, Opłaty franczyzowe | hors de cette part |

## Méthode et repères

- **Vu, données réelles (GET seulement).**
  - Le cockpit en ligne : `/dashboard/factures/{emises,facture,peppol,document}` pour les magasins 2, 3 et 4.
  - Les originaux de TF Buddy : `original=1` du cockpit, et le proxy (`/invoices/{id}?include=products&with_corrections=1`,
    `/invoices/{id}?target=credit_note`, `/corrections/{id}/document`).
  - Échantillon de novembre 2026 :
    - magasin 2 : 68 factures ;
    - magasin 3 : 81 factures ;
    - magasin 4 : aucune facture en novembre. J'ai pris à la place 260061 (octobre, id 2652) et 260062 (décembre, id 2915).
  - Pièces comparées, composé du dashboard face à l'original :
    - factures simples (payées en caisse) : 2848 (magasin 3, n° 260443) et 2887 (magasin 2, n° 260693) ;
    - factures différées : 2846 (magasin 3, n° 260441), 2903 et 2914 (magasin 2), 2652 et 2915 (magasin 4) ;
    - factures avec note de crédit : 2787 (magasin 3, n° 260407, entièrement créditée par la note 260009, id 2802),
      1899 (magasin 2, n° 260216, note 260003, id 1900) et 1765 (magasin 3, note 2026-0006, id 1767).
  - Langues : FR, NL et EN pour 2848, 2846, 2787 et 2802 ; FR pour les autres.
  - HT et TVA : contrôlés sur 67 factures de novembre (magasins 2 et 3). La formule du composé est reproduite sur les
    lignes que rend le cockpit, et l'écart est confirmé sur les PDF composés de 2887 et 2915.
- **Vu au banc.** Port 8412, magasin 3, données fictives du simulateur (`factures_sim.php`). Toutes les écritures ont été
  faites là. J'ai fait trois passages ; les requêtes citées sont celles que le simulateur a reçues.
- **Déduit.** Le code du dashboard et celui du panel (`/home/user/TFB-Panel`). Je n'ai pas ouvert le panel lui-même : les
  colonnes « panel » citent son code.
- **Verdicts :**
  - **pareil** : comme le panel ;
  - **différent** : pas comme le panel ;
  - **manquant** : le panel l'a, le dashboard non ;
  - **cassé** : ne marche pas ou donne un faux chiffre.
- **Pas de données personnelles.** Les clients réels ne sont pas nommés. Les captures sur données réelles masquent
  l'émetteur, le client, l'IBAN et le BIC.

## En bref

- **Au banc, les formulaires marchent.** Établir une facture ou un différé, le bon de commande, la remarque, les
  remises par produit, le destinataire avec VIES, la référence, l'e-mail, l'envoi et le renvoi Peppol, Marquer payée,
  la note de crédit (quantité, prix, remise, produit ajouté), la relance aimable ou ferme, le ZIP et la recherche
  envoient tous la même requête que le panel, à quelques contrôles près, plus stricts dans le dashboard.
- **Sur les vraies données, cinq défauts bloquants :**
  1. **Peppol bloqué.** Le dashboard refuse d'envoyer quand l'entreprise n'a pas d'identifiant Peppol dans sa fiche. Or
     presque aucune n'en a, et TF Buddy les envoie quand même :
     - magasin 2 : 66 entreprises sur 66 sans identifiant, et 49 factures de novembre envoyées par TF Buddy ;
     - magasin 3 : 19 sur 21 sans identifiant, et 52 factures envoyées.

     Ni l'envoi ni le renvoi ajouté le 04/12 ne peuvent partir pour ces entreprises.
  2. **Les factures payées en caisse paraissent impayées.**
     - Le détail les montre non payées, avec « Marquer payée » et « Relancer le client ».
     - Le PDF composé imprime « À payer », l'IBAN et une communication, là où l'original dit « Échéance : Payée ».
  3. **La TVA du PDF composé est fausse au centime.** HT et TVA diffèrent de TF Buddy sur 35 factures sur 67, de 1 à
     5 cents.
  4. **Le récapitulatif du mois imprime HT et TVA vides** (« — »), avec un total « 0,00 € ».
  5. **Le montant des notes de crédit est faux.** Le dashboard affiche le total de la facture après la note, pas le
     montant crédité. Exemple : 147 € au lieu de 87 €.
- **Les notes de crédit réelles n'apparaissent jamais** dans Documents, Peppol et le récapitulatif : la liste de
  TF Buddy ne les porte pas.

## 1. À facturer

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Clients et tickets à facturer | `invoice.view.php:330-345` ; `GET /shops/{s}/clients/invoice-pending`, `…/clients/{c}/transactions/invoice-pending` (reprise A1-A2) | `factures.php:496`, `:519` ; `factures.js:203-252` | **pareil** | Banc : liste des clients, tickets cochables, montant. |
| Date de la facture | `invoice.view.php:74-75` : aujourd'hui par défaut, sans borne | `factures.php:357` (date du dernier ticket si tous du même mois, sinon aujourd'hui), max aujourd'hui | **différent** | Banc A1 : `2026-12-04` proposé, max `2026-12-04` ; serveur : 400 pour une date future. Plus strict que le panel ; rien à corriger. |
| Tickets d'un autre mois : confirmation | `invoice.view.php:88-100`, `:223` (case à cocher) | `factures.php:351`, `:1137` | **pareil** | Banc A1 : « 2 tickets ne sont pas de décembre 2026 », bouton éteint jusqu'à la case ; serveur 409 sans la case (A10). |
| Demande du webshop facturée seule | `invoice.view.php:163`, `:198-199` | `factures.js:203-252` ; serveur `factures.php:1137` | **pareil** | Banc A6 : ticket webshop décoché et grisé dès qu'un autre est coché ; A7 : 400 pour un mélange. |
| Remarque d'un ticket | `deferral.view.php:1031` ; `PATCH /transactions/{t}` `{id, remark}` | `factures.php:1330` | **pareil** | Banc A3 : `PATCH /transactions/910002 {"id":910002,"remark":"Livré au 2e étage"}`. |
| Établir | `invoice.view.php:202-237` ; `POST /shops/{s}/clients/{c}/transactions/generate-invoice` `{id_client, transactions, invoiced_date}` + `id_shop` (`InvoiceService.php:18-37`) | `factures.php:1137-1185` | **pareil** | Banc A5 : `{id_client:802, id_shop:3, transactions:[…], invoiced_date}`. Les ids partent en nombres (en texte dans le panel). |
| Après Établir | `invoice.view.php:243` : rechargement, pas de PDF | le PDF s'ouvre | **différent** | Banc A5 : PDF ouvert. Voulu (reprise A3) ; rien à corriger. |
| Contrôles du serveur | `invoice.view.php:190-230` (≥ 1 ticket, webshop seul, mois) | `factures.php:1137-1185` | **pareil** | Banc A8-A11 : 400 date future, 400 sans ticket, 409 autre mois, 409 ticket déjà facturé. |

## 2. Paiements différés

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Clients, tickets, tickets du même bon cochés | `deferral.view.php` (reprise A4-A5) | `factures.js:217-252`, `factures.php:369` | **pareil** | Banc B1 : les tickets du bon `BC-2026-118` cochés. |
| Délai de paiement | `deferral.view.php:142` : 14 j, min 1, pas de max ; délai du client repris (`:997`) | `factures.js:773`, `factures.php:75-76` : 14 j, délai du client, 1 à 120 j | **différent** | Banc B1 : 30 j (le délai du client) ; B5 : 0 et 150 refusés (400). Le panel accepte plus de 120 j. |
| Remise personnelle | `deferral.view.php:243` : cochée par défaut | cochée par défaut | **pareil** | Banc B1, B7 : `include_personal_discount:1`. |
| Bon de commande d'un ticket | `deferral.view.php:1741` ; `PATCH /transactions/{t}` `{order_ref}` | `factures.php:1330` | **pareil** | Banc B2 : `PATCH /transactions/920003 {"order_ref":"BC-2026-200"}`. |
| Un seul bon par facture | `deferral.view.php:1060-1160` | `factures.php:369` | **pareil** | Banc B5c : 400 pour deux bons différents. |
| Remise par produit d'un ticket | `deferral.view.php:1251` ; `PATCH /transactions/{t}/products` `[{id_product, item_discount_value}]` | `factures.php:1356-1385` | **pareil** | Banc B4 : `PATCH /transactions/920004/products [{"id_product":6,"item_discount_value":3.5}]` ; B4b : 400 si la remise dépasse la ligne. |
| Remise du reçu en % (tous les produits d'un ticket d'un coup) | `deferral.view.php:319-352`, `applyBulkDiscount` `:1648` (même `PATCH …/products` avec tous les produits) | — | **manquant** | Code : seule la remise produit par produit existe (`factures.js`, fenêtre `tkremise`). |
| Établir le différé | `deferral.view.php:1060-1160` ; `POST …/transactions/generate-deferral` `{id_client, term_payment, transactions, invoiced_date, include_personal_discount, po_hash?}` puis téléchargement du PDF | `factures.php:1137-1185` | **pareil** | Banc B7 : `{id_client:800, id_shop:3, transactions, invoiced_date, term_payment:21, include_personal_discount:1, po_hash:"BC-2026-118"}`, PDF ouvert. |

## 3. Émises

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Factures du mois ou de l'année | `GET /shops/{s}/invoices?date=…&client_type=b2b` (reprise B2) | `factures.php:548-559` : `?date=` sans `client_type` | **différent** | Réel : le dashboard liste aussi les factures aux particuliers (magasin 2 : 25 en 2026). Le récapitulatif de TF Buddy les compte aussi ; la liste « par date » du panel, non. |
| Résumé et filtres (à payer, en retard, payées, différées) | `generated.twig` (reprise B5) | `factures.js:308-324`, `factures.php:325` | **pareil** | Banc E1 : « 20 factures… 13 à payer… 4 en retard » ; filtres justes. |
| Recherche (numéro, client, montant, date) | filtre JS de `generated.twig` | `factures.js:755-757` (`fac-q`) | **pareil** | Banc E2 : 1, 3, 1, 1 résultats, 0 pour « zzz ». |
| État payé dans la liste | `was_paid` de la liste | `factures.php:294` sur la liste | **pareil** | Réel : 43 payées sur 68 (magasin 2), 3 sur 81 (magasin 3), comme l'original. |
| État payé dans le détail : boutons « Marquer payée », « Relancer » | le panel lit `was_paid` dans sa liste | `factures.php:583` lit `/invoices/{id}`, sans `was_paid` ; `:294` le prend pour impayé ; `factures.js:360-361` | **cassé** | Réel : 2848, 2887 et 1899 (payées en caisse) rendent `payee: false` dans le détail. Le contrôle « déjà payée » (`factures.php:1192`) ne joue donc jamais (déduit). |
| Montant des notes de crédit (détail) | le panel affiche le PDF de la note | `factures.php:308` : `total_gross` de la note | **cassé** | Réel : `total_gross` est le total de la facture après la note. Exemples : note 260003 affichée 147 € (créditée : 87 €) ; 260004 : 4 899 € (255,60 €) ; 2026-0006 : 80,35 € (4,00 €) ; 260009 : 0 € (78 €). |
| HT et TVA du détail | — | `factures.php:318` (`total_net`, `total_tax`) | **pareil** | Réel 2848 : HT 96,70 €, TVA 5,80 €, comme l'original. |
| Destinataire, avec VIES | `PATCH /invoices/{id}` `{consignee_name, consignee_address_1, consignee_address_2, consignee_tax_number}` ; `…/vies-fetch` (reprise C2) | `factures.php:1300-1316` ; `/dashboard/clients/tva` | **pareil** | Banc E4-E5 : VIES remplit les champs ; `PATCH /invoices/6011` avec les quatre champs. |
| Référence | `PATCH /invoices/{id}` `{reference_comment}` (reprise C4) | `factures.php:1317-1329` | **pareil** | Banc E6 : `PATCH /invoices/6011 {"id":6011,"reference_comment":"PO-4471"}`. |
| Marquer payée | `generated.twig:924-937`, `modals/payment_modal.twig:17` (date sans borne) ; `PATCH /invoices/{id}` `{id, date_of_payment}` | `factures.js:659-660`, `factures.php:1186-1198` | **pareil** | Banc M1-M4 : date entre la date de la facture et aujourd'hui (400 avant, 400 futur) ; `PATCH /invoices/6014 {"id":6014,"date_of_payment":"2026-12-04"}` ; ligne « payée le 04/12 » ; 409 à la seconde fois. |
| E-mail | `POST /invoices/{id}/email` `{id_shop, id_employee}` (reprise E2) | `factures.php:1199-1207` | **pareil** | Banc E8 : `{"id_shop":3,"id_employee":57}`. |
| Envoyer par Peppol | `POST /invoices/{id}/send/peppol` `[]`, sans contrôle préalable (reprise E3) | `factures.php:1225` → `facPeppolAvant` `:1092-1115` → `facClientPeppol` `:229` ; bouton masqué `factures.js:360`, `:448` | **cassé** | Banc Q2-Q4 : entreprise avec identifiant, `POST /invoices/6011/send/peppol []`, PENDING puis DELIVERED en 9 s, ligne « envoyée ». Réel : voir § 5. Le dashboard refuse (422) ce que TF Buddy envoie. Capture `factures-peppol-sans-identifiant.png`. |
| Renvoyer par Peppol (ajout du 04/12) | — (ajout voulu) | `factures.php:1221-1225` ; `factures.js` (`prenvoi`) | **cassé** | Banc E10b : bouton éteint sans la case, puis `{"confirme":true}` et `POST …/send/peppol []`. Réel : le même contrôle (`:1225`) bloque le renvoi des entreprises sans identifiant, soit presque toutes (2787, 2846, 2848 : `manques: ["peppol"]`). |
| Note de crédit : quantité, prix, remise, produit ajouté | `credit_note_creator.twig:718-752` ; `POST /invoices/{id}/corrections` `{id_invoice, correction_reason, desired_lines}` | `factures.php:1262-1284`, `:421-472` ; `factures.js:374-415` | **pareil** | Banc N5 : `desired_lines` avec Club 4 au lieu de 6, Jus à 3,00 € et 1,00 € de remise, un Croissant ajouté ; « À créditer − 14,10 € » ; message juste. |
| Note de crédit : motif obligatoire, ne fait que réduire | `:274` (motif facultatif), peut augmenter | motif ≥ 3 caractères ; hausse refusée | **différent** | Banc N6-N7 : 400 « le motif est obligatoire », 400 « réduit la facture ». Voulu (`panel/CLAUDE.md`, Lot 4) ; rien à corriger. |
| Note de crédit : suite | `:787-830` : télécharge le PDF de la facture, langue au choix | message seulement | **différent** | Banc N5b : aucun PDF ouvert. |
| Note de crédit : clé d'une ligne dont le prix change | `:600-612` : la clé est refaite (`id\|prix\|tva`, `:354`) | la clé d'origine est gardée | **différent** | Banc N5 : `group_key "8\|3.40\|6"` avec `unit_gross_price 3`. Ce que TF Buddy en fait : non vérifié. |
| Relance aimable ou ferme | `EmailRepository.php:59-63` ; `POST /client/{c}/invoices/reminders/soft\|hard` `{id_client, invoice_ids, id_shop, id_employee}` (reprise F3) | `factures.php:1285-1299` ; `factures.js:557` | **pareil** | Banc R2-R3 : ton « Ferme » proposé (facture échue) ; `POST /client/801/invoices/reminders/hard {"id_client":801,"invoice_ids":[6008],"id_shop":3,"id_employee":57}`. |
| Impayés des entreprises | `GET /shops/{s}/unpaid-invoices/clients` (reprise F1) | `factures.php:655-680` ; `factures.js:292` | **pareil** | Banc R1 : 7 entreprises avec nombre, montant, échu. |
| Toutes les factures d'un client | `GET /shops/{s}/clients/{c}/invoices` (reprise B1) | `factures.php:681-692` ; `factures.js:272` | **pareil** | Banc Z1 : « 4 factures · 569,20 € · 3 à payer ». |
| ZIP des factures cochées | `generated.twig:1275-1290` ; `POST /invoices/zip`, corps = ids en texte | `factures.php:810-839` ; `factures.js:602` | **pareil** | Banc Z3 : corps `["6005","6010"]`, `Accept-Language: nl`, fichier `Factures_client-800_2-factures.zip`. |

## 4. Documents (onglet)

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Documents du mois : factures | documents émis par facture (reprise B6) | `factures.js:417-433` | **pareil** | Banc D1. |
| Documents du mois : notes de crédit | `GET /invoices/{id}?with_corrections=1` par facture (reprise B6) | `factures.js:424` les prend dans `f.corrections` de la liste | **manquant** | Réel : la liste de TF Buddy ne porte jamais `corrections` (0 facture sur 1 239 en 2026). La note 260009 (magasin 3, id 2802) n'apparaît pas. Au banc, le simulateur les met dans la liste : elles s'y voient. |
| Ouvrir le récapitulatif | `invoice.view.php:1806-1862` → `InvoiceRepository.php:276-278` `GET /shops/{s}/invoices/summary?period=AAAA-MM` | `factures.php:760-795` → `facDocRecap` `:1010-1039` | **pareil** | Banc D2 : `type=recap&periode=2026-11`, PDF ouvert. Contenu comparé au § 7. |
| Langue du récapitulatif | une seule langue | sélecteur FR/NL/EN/PL/IT à côté du bouton (`factures.js:428`), ignoré | **différent** | Banc D2 : `lang=fr` envoyé ; réel : PDF en français quelle que soit la langue (l'original aussi). |

## 5. Peppol (onglet)

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Inscription du magasin | `POST /shops/{s}/peppol-participants` `[]` (reprise E5) | `factures.php:1251-1261` | **pareil** | Banc Q1 : `POST /shops/3/peppol-participants []`, « inscrit (0208:0000000097) » ; avant, 422 « pas inscrit » sans appel. |
| Ce qui manque à l'entreprise | rien n'est contrôlé, l'envoi part | `factures.php:224-242`, `:626-642` | **différent** | Réel : magasin 2, 66 entreprises sur 66 « pas d'identifiant Peppol » ; magasin 3, 19 sur 21. Pourtant TF Buddy a envoyé 49 et 52 factures de novembre (`SENT`). Exemple : client 8521, `peppol_identifier` vide et `peppol_verified` 0, facture 260407 `SENT`. Effet : voir Émises › Envoyer par Peppol (cassé). |
| Envoyer une facture, « Envoyer les n » | `peppol_status.twig` : « Envoyer » ligne par ligne (reprise E4) | `factures.js:451-485`, `:582` | **pareil** | Banc : « Envoyer les 5 » et « envoyer » par ligne, une fois le magasin inscrit. Réel : magasin 2, 17 factures « pas envoyée » et 2 « refusée » en novembre, aucune envoyable (identifiant). |
| Refus en clair | `peppol_error` brut | `factures.php:150-196` | **pareil** | Banc P4 : refus traduits (arrondi de ligne R120, adresse vide R008, destinataire pas inscrit). |
| Notes de crédit à envoyer | une ligne par note (reprise D4) | `factures.js:436-442` les prend dans la liste | **manquant** | Réel : jamais listées (même cause qu'au § 4) ; la note 260009 (Peppol « non ») n'apparaît pas. |

## 6. Les pièces imprimées, données réelles (FR, NL, EN)

Le composé est servi pour 2848, 2846, 2887, 2914, 2652, 2915, 2903 et 1899 (en-tête `X-Document: compose`).

| Élément | Original TF Buddy | Composé du dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Lignes : désignation, quantité, prix TTC, total TTC | oui | `factures.php:872-890`, `:921-930` | **pareil** | Les 8 factures : mêmes lignes, mêmes totaux de ligne. |
| Total TTC | oui | `factures.php:950` | **pareil** | Les 8 factures. |
| HT et TVA par taux | les montants de TF Buddy (`total_net`, `total_tax`, `vat_groups`) | recalculés depuis le TTC par taux (`factures.php:891-902`, `:956`) | **cassé** | 35 factures sur 67 différentes. Exemples : magasin 2, 260714 : HT 1 666,93 € au lieu de 1 666,89 €, TVA 100,02 € au lieu de 100,06 € ; magasin 3, 260432 : HT 141,07 € au lieu de 141,12 € ; 2887 : 156,29 € au lieu de 156,32 € ; 2915 : 1 215,11 € au lieu de 1 215,09 €. |
| Base HT par taux (mention légale) | tableau Base, Taux, Taxe | « Total HT », puis une ligne « TVA x % » par taux, sans base | **manquant** | 2848 : capture `factures-2848-composee-a-payer.png`. Gênant dès deux taux (260702, 260432). |
| Prix HT, remise, total HT par ligne | colonnes Net, Rém., Total net | TTC seulement | **différent** | Les 8 factures. |
| Échéance d'une facture différée | oui | oui (`factures.php:953`) | **pareil** | 2846 : 14/12/2026 dans les deux. |
| Facture payée en caisse | « Échéance : Payée », « Type de paiement : Card Payment » | « À payer 102,50 € », l'IBAN, le BIC, une communication (`factures.php:954`, `:960`, `:961-965`) | **cassé** | 2848, 2887 ; capture `factures-2848-composee-a-payer.png`. |
| Type de paiement, banque | oui | non | **manquant** | 2848, 2887. |
| IBAN, BIC du magasin | oui | oui | **pareil** | Présent et identique sur les 6 paires où il figure (16 caractères ; non recopié). |
| Communication | aucune | le numéro de facture, étiqueté « Communication » (`factures.php:961`) | **différent** | 2846, 2848. Ni communication structurée dans l'original, ni champ dans `/invoices/{id}`. |
| PO# (bon de commande) | « PO# : … » | absent ; seul `reference_comment` s'imprime | **manquant** | 2652, 2915, 2903, 1899. |
| Reçus : numéro, date et heure de vente | page 1, en tête (la date de la livraison) | absent | **manquant** | 2848, 2846 (un différé regroupe des ventes de plusieurs jours). |
| Émetteur | les champs `consignor_*` figés sur la facture | la fiche actuelle du magasin (`doc_magasin.php:89-107`) | **différent** | Magasin 3 : le composé ajoute une ligne avec le champ `name` de la fiche (un nom de personne) ; l'adresse de facturation (« … 6041 Charleroi ») et la ville de la fiche (« 6041 Gosselies ») donnent deux localités. |
| Langue NL | libellés et noms des produits en néerlandais | libellés traduits, noms des produits en français | **différent** | 2846, 2848. |
| Langue EN | libellés anglais, noms en français | pareil | **pareil** | 2846, 2848. |
| Note de crédit | PDF de TF Buddy | jamais composée : le montant attendu (`factures.php:985`, `total_gross`) ne retombe pas sur les lignes, l'original est servi | **différent** | 1900, 1767, 2802 : pas d'en-tête `X-Document`. Les chiffres servis sont donc ceux de TF Buddy. 2787 (entièrement créditée) : original servi aussi. |

![Composé et original de la facture 260443](captures/factures-2848-composee-a-payer.png)

## 7. Récapitulatif du mois, données réelles (novembre 2026)

Composé `type=recap&periode=2026-11` face à l'original (`original=1`, le `invoices/summary` de TF Buddy).

| Élément | Original TF Buddy | Composé du dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Factures et total TTC | une ligne par facture | une ligne par facture (`factures.php:1010-1025`) | **pareil** | Magasin 3 : 81 factures, 15 104,88 € dans les deux. Magasin 2 : 68, 18 423,60 €. |
| Payées | ✓ par ligne | état par ligne, tuile « Payées » | **pareil** | Magasin 3 : 3 ; magasin 2 : 43. |
| HT, TVA | pas de colonne | colonnes HT et TVA à « — », total « 0,00 € » (`factures.php:1019-1024` : la liste n'a pas `total_net`, `total_tax`) | **cassé** | Capture `factures-recap-novembre-ht-tva-vides.png`. |
| Notes de crédit | 4 lignes de notes (magasin 3), imprimées à 0.00 € et sans numéro | section absente (`factures.php:1022`, `:1032-1034` : la liste n'a pas `corrections`) | **manquant** | Magasin 3. Le composé donne en revanche « Après NC » : 14 821,58 €. |
| En-tête | le nom et l'adresse du magasin | le mois, puis le champ `name` de la fiche (un nom de personne, `factures.php:1037`) | **différent** | Magasin 3. |
| Langue | français (titre non traduit « invoice_summary ») | français | **pareil** | NL et EN demandés : mêmes PDF. |
| Pagination | 3 pages (magasin 3) | 5 pages, en paysage | **différent** | Plus long, sans gravité. |

![Récapitulatif composé de novembre, magasin 3 (clients masqués, lignes 6 à 80 masquées)](captures/factures-recap-novembre-ht-tva-vides.png)

![Onglet Peppol au banc : les entreprises sans identifiant ne peuvent pas partir](captures/factures-peppol-sans-identifiant.png)

## Décompte

Points vérifiés : 69.

| Verdict | Points |
|---|---|
| **pareil** | 38 |
| **différent** | 16 |
| **manquant** | 8 |
| **cassé** | 7 |

La remarque d'un ticket de facture n'est pas comptée (non vérifiée). Les verdicts **cassé** viennent tous des données
réelles ; au banc, aucune fonction n'est cassée.

## À corriger

### 1. Bloquant

1. **Peppol refusé faute d'identifiant**, alors que TF Buddy envoie.
   - Où : `factures.php:229` (`facClientPeppol`) et `:1103-1107` (`facPeppolAvant`), pour l'envoi comme pour le renvoi
     (`:1225`) ; boutons masqués `factures.js:360`, `:448`.
   - Correction : ne plus exiger `peppol_identifier`. Avertir seulement (« TF Buddy cherchera l'entreprise par son
     numéro de TVA »), et ne bloquer que sans numéro de TVA ou sans adresse.
2. **Facture payée en caisse vue impayée** (détail, boutons, PDF composé).
   - Où : `factures.php:294`, `:954`, sur `/invoices/{id}` qui n'a pas `was_paid`.
   - Correction : sans `was_paid`, une facture est payée si elle n'est pas différée (`deferral_invoice` 0) ou si
     `date_of_payment` est rempli.
   - Fondement : c'est le cas des 1 239 factures de 2026 de la liste (magasins 2, 3, 4).
3. **HT et TVA du composé faux au centime.**
   - Où : `factures.php:891-902`, `:956`.
   - Correction : imprimer `vat_groups`, `total_net` et `total_tax` de TF Buddy, sans recalcul.
4. **Récapitulatif : HT et TVA vides et total « 0,00 € ».**
   - Où : `factures.php:1019-1024`.
   - Correction : retirer les deux colonnes (l'original ne les a pas), ou les remplir par facture depuis
     `/invoices/{id}`.
5. **Montant des notes de crédit faux.**
   - Où : `factures.php:308` (détail), `:985` (pièce).
   - Correction : montant crédité = `invoice_value` de la facture − `total_gross` de la note (ou la somme des lignes de
     la note), en négatif.

### 2. Différent du panel

1. **Notes de crédit absentes** de Documents, Peppol et du récapitulatif.
   - Où : `factures.js:424`, `:440`, `factures.php:1022`.
   - Correction : les lire par facture (`/invoices/{id}?with_corrections=1`), ou au moins pour les factures dont
     `invoice_value_after_corrections` ≠ `invoice_value`.
2. **Pièce composée incomplète.**
   - Où : `factures.php:946-972`.
   - Correction : ajouter la base HT par taux, le PO#, le type de paiement et les reçus (numéro, date et heure).
3. **Émetteur pris dans la fiche actuelle.**
   - Où : `doc_magasin.php:89-107`.
   - Correction : imprimer les `consignor_*` de la facture, sans le champ `name`.
4. **Communication inventée.**
   - Où : `factures.php:961`.
   - Correction : ne pas imprimer de « Communication » quand TF Buddy n'en donne pas, ou l'intituler « Référence ».
5. **NL : noms des produits en français.**
   - Où : `factures.php:872-890`.
   - Correction : prendre le nom traduit que rend TF Buddy en `Accept-Language: nl`, sinon servir l'original en NL.
6. **Émises liste les particuliers.**
   - Où : `factures.php:550`.
   - Correction : `&client_type=b2b` comme le panel, ou un filtre « entreprises / particuliers ».
7. **Remise du reçu en % absente.**
   - Où : `factures.js`, fenêtre `tkremise`.
   - Correction : un champ « % sur tout le ticket » qui remplit les remises de chaque produit (même `PATCH …/products`).
8. **Note de crédit : pas de PDF après.**
   - Où : `factures.js`, `avoir-ok`.
   - Correction : ouvrir le PDF de la note (ou de la facture), comme après Établir.
9. **Récapitulatif : en-tête avec le champ `name`.**
   - Où : `factures.php:1037`.
   - Correction : le nom du magasin (`raison` ou `consignor_name`).

### 3. Confort

1. **Sélecteur de langue inutile** à côté de « Récapitulatif PDF ».
   - Où : `factures.js:428`.
   - Correction : le cacher pour le récapitulatif.
2. **Facture entièrement créditée (montant 0) comptée « à payer, en retard ».**
   - Exemples : 260407 ; 2740 et 2739.
   - Où : `factures.php:291-322`.
   - Correction : une facture à 0 € n'est ni à payer ni en retard.
3. **Montant d'en-tête de l'éditeur de note de crédit** (avant les notes précédentes).
   - Où : `factures.php:316` via `ep_factures_avoir` `:702`.
   - Correction : `after_corrections.total_gross` quand il existe.
4. **Délai de paiement plafonné à 120 j.** Le panel n'a pas de plafond.
   - Où : `factures.php:76`.
   - Correction : à garder, ou à relever si un client a des conditions plus longues.

## Non vérifié

- **Remarque d'un ticket déjà facturé** (Émises › détail › remarque). Au banc, 404 `TRANSACTION_NOT_FOUND` : le
  simulateur ne connaît que les tickets à facturer. La requête partie est la bonne
  (`POST /dashboard/factures/ticket {ticket:930011, champ:"remarque", facture:6011}`).
- **Ce que TF Buddy fait de trois écritures**, faute d'écriture réelle :
  - un renvoi Peppol d'un document déjà remis ;
  - une ligne de note de crédit dont le prix change sans que sa `group_key` change ;
  - les clés à trois parties des produits ajoutés, alors que les factures récentes ont des clés à quatre parties
    (`id|portion|prix|tva`) ; le panel fait de même (`credit_note_creator.twig:354`).
- **Routes en 401 par le proxy** : `/shops/{s}/invoices?date=`, `/shops/{s}/invoices/summary`,
  `/invoices/{id}/document`, `/shops/{s}/peppol-participants`, `/invoices/{id}/transactions`. Je ne les ai pas
  contournées. Les originaux viennent du cockpit (`original=1`) et de `/corrections/{id}/document`.
- **Magasin 4** : aucune facture en novembre ; l'échantillon pris en octobre et en décembre.
- **La colonne « facture » de l'original du récapitulatif** (valeurs `202/6000/…`) : je n'ai pas établi son sens.
  Elle est absente du composé.
- **L'inscription réelle des magasins sur Peppol** : la route est en 401, et le dashboard ne bloque pas quand elle est
  illisible.
- **Au banc, un passage a vu l'état du simulateur revenir au départ** pendant l'envoi Peppol (inscription perdue,
  destinataire d'origine). Cause : le fichier d'état est réécrit sans verrou par les quatre workers
  (`factures_sim.php:151-158`), et un fichier lu à moitié repart de zéro. C'est un défaut du banc, pas du dashboard.
  Refait sans incident : PENDING, puis DELIVERED en 9 s, puis « envoyée ».
- **Une erreur de page** (« Failed to set the 'innerHTML'… blur ») n'apparaît qu'avec un événement `change` synthétique
  envoyé à un champ encore actif. Au clavier (Tab, Entrée, clic ailleurs), elle n'apparaît pas et la saisie tient. Ce
  point n'est pas retenu.
