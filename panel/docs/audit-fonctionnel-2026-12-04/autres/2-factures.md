# Part 2, Factures et Peppol : « Différent du panel » et « Confort », et l'en-tête des documents

Le 04/12/2026. Source : `2-factures-peppol.md`, « À corriger › 2 » et « 3 ». S'y ajoute l'en-tête des documents composés
(`doc_magasin.php`), commun à tous les rapports : part 1, point 8 ; part 6, « Différent » 3 et 4.
Bilan : 15 faits, 1 à décider, 0 pas fait.

Les captures ont été prises au banc (port 8432, `deviceScaleFactor: 1`, données fictives), dans ce dossier :
`2-<sujet>-avant.png` / `-apres.png`. Les pièces composées sont rendues en HTML (`format=html`).

| N° | Point | Statut | Où, ou pourquoi | Capture |
|---|---|---|---|---|
| D1 | Notes de crédit absentes de Documents, Peppol et du récapitulatif | **fait** | factures.php:636-675 (`facNotesDe`). La liste ne porte jamais `corrections`. On lit donc `/invoices/{id}?with_corrections=1`, mais seulement pour les factures dont le montant après notes diffère du montant. On en lit 60 au plus, en parallèle. Une note d'un autre magasin est écartée (`achAMoi`). Les notes illisibles sont comptées (`notesNonLues`). Documents et Peppol l'écrivent alors en une ligne grise : « … ne se lisent pas : relisez » (factures.js:449). | `2-documents`, `2-recapitulatif` |
| D2 | Pièce composée incomplète | **fait** | factures.php:1152-1210. Chaque taux affiche sa base (« TVA 6 % sur 103,78 € »). Le bon de commande (`po_hash`) est dans les références. Les tickets sont imprimés en tête, avec leur numéro, leur date et leur heure. Ils viennent de `/invoices/{id}/transactions`, sinon des lignes. Une facture payée imprime le type de paiement de ses tickets (`id_payment_type` : espèces, carte, webshop). | `2-facture-differee`, `2-facture-payee` |
| D3 | Émetteur pris dans la fiche actuelle | **fait** | factures.php:1080-1092 (`facDocEmetteur`). L'émetteur vient des `consignor_*` de la facture : nom, adresse, TVA, téléphone, IBAN (`consignor_bank`). Le BIC, absent de la facture, vient de la fiche. Une note de crédit prend ses propres `consignor_*`. Sans eux, l'émetteur vient de la fiche, par la liste blanche. Le champ `name` n'apparaît plus. | `2-facture-differee`, `2-facture-payee` |
| D4 | Communication inventée | **fait** | factures.php:1193-1199. « Communication » ne s'imprime que si TF Buddy en donne une (`payment_reference`, `structured_communication`). Le numéro de facture n'y est plus mis. | `2-facture-differee` |
| D5 | NL : noms des produits en français | **fait** | factures.php:95 (`FAC_LANGUES_COMPOSEES` = fr, en) et :885. En lecture, TF Buddy ne traduit pas les noms des produits. En néerlandais (et en polonais, en italien), on sert donc l'original de TF Buddy. | avant seulement : `2-facture-nl-avant` (après : le PDF original) |
| D6 | Émises liste les particuliers | **à décider** | factures.php:638. Le panel filtre en `client_type=b2b`. Mais le récapitulatif, le composé comme l'original de TF Buddy, compte aussi les particuliers. Deux corrections sont proposées, un filtre ou une liste réduite : c'est un choix de produit. | — |
| D7 | Remise du reçu en % absente | **fait** | factures.js:551 et 821-826 ; factures.css:43. Un champ « Sur tout le ticket … % » remplit la remise de chaque produit (ligne × % / 100, au cent, comme `applyBulkDiscount`). L'écriture ne change pas (`PATCH …/products`). | `2-remise-ticket` |
| D8 | Note de crédit : pas de PDF après | **fait** | factures.php:1534-1537 ; factures.js:717. Après une note sûre, son PDF s'ouvre (`inserted_id`). Sans id rendu, c'est le PDF de la facture. Rien ne s'ouvre si l'issue est incertaine. | `2-note-suite` |
| D9 | Récapitulatif : en-tête avec `name` | **fait** | doc_magasin.php:98-102, repris par factures.php:1284. L'en-tête porte le libellé du magasin (`representative_name`, égal au `consignor_name` des factures). | `2-recapitulatif` |
| C1 | Sélecteur de langue à côté du récapitulatif | **fait** | factures.js:439-444. La langue sort de la barre du récapitulatif, qui n'existe qu'en français. Elle passe au-dessus du tableau des documents, qu'elle concerne. | `2-documents` |
| C2 | Facture créditée (0 €) « à payer, en retard » | **fait** | factures.php:369-405, 415, 786, 827, 841, 1262 ; factures.js:202, 266, 371. Une facture à 0 € après ses notes n'est ni à payer ni en retard. Elle sort des comptes et des impayés. Son état s'écrit en gris : « créditée », ou « à 0 € » si elle n'a jamais rien valu. « Relancer le client » est caché ; « Marquer payée » reste. | `2-emises-creditee`, `2-recapitulatif` |
| C3 | Montant d'en-tête de l'éditeur de note | **fait** | factures.php:813-816. L'éditeur lit la facture avec ses notes. L'en-tête montre le montant d'après elles (96,00 € devient 89,20 €). | `2-note-entete` |
| C4 | Délai de paiement plafonné à 120 j | **fait** | factures.php:1416 ; factures.js:251, 262, 801. La limite reste 120 jours. Elle monte jusqu'au délai du client quand ses conditions sont plus longues. | pas de capture : aucun client du banc n'a plus de 120 jours (vérifié par les tests) |
| P1-8 | Documents composés : la raison sociale au lieu du libellé | **fait** | doc_magasin.php:98-102. Le nom vient de `representative_name`, sinon de `name`. Objectifs (PDF, CSV) et l'export Analyse le reprennent sans changement de leur code. Le pied légal garde la raison sociale (`billing_name`). | `2-entete-objectifs` |
| P6-D3 | En-tête : le nom commercial, pas `name` | **fait** | doc_magasin.php:98-102 ; l'émetteur (doc_magasin.php:142) imprime le libellé en gras, puis la raison sociale si elle diffère. | `2-entete-tarif`, `2-entete-inventaire` |
| P6-D4 | Ville en double dans l'adresse | **fait** | doc_magasin.php:107-111. « CP ville » n'est plus ajouté quand l'adresse a déjà un code postal ou la ville. | `2-entete-tarif` |

## Sécurité

La liste blanche `dmMagasinDe` n'a reçu qu'un champ, `representative_name`. `email_password` et les données bancaires de
la fiche ne sont ni lus ni écrits. Un test vérifie qu'un leurre placé dans ces champs ne sort pas
(`tests_documents.php`, section de la ligne 66). Le script de capture échouait si le leurre sortait.

## Remarques

- **Le « Livrer à » des demandes d'achat** (achats.php:1398, hors de mes fichiers) imprime l'adresse de facturation.
  Pour un magasin dont la société a son siège ailleurs, ce n'est pas l'adresse du magasin.
- **Le banc commun** (`banc/banc.php`, hors de mes fichiers) n'a pas `representative_name` dans ses fiches. Les captures
  ont été prises sur une copie du banc qui l'a, avec une adresse de facturation fictive dans une autre commune.
- **Non vérifié sur les vraies données :**
  - `id_payment_type` des tickets : `/invoices/{id}/transactions` répond 401 par le proxy ;
  - l'`inserted_id` rendu par la création d'une note de crédit (écriture, banc seulement) ;
  - `invoice_value_after_corrections` dans la liste : on ne l'a que par l'audit.

## Tests

- `panel/bin/tests_factures.php` : 211 ok, 0 KO. Section « Différent du panel et confort », ligne 567.
- `panel/bin/tests_documents.php` : 67 ok, 0 KO.
- Sans régression : `tests_rapports` (123), `tests_achats` (185), `tests_caisse` (149), `tests_produits` (160),
  `tests_preparation` (112), `tests_production` (159), `tests_reglages` (129), `tests_clients_reprise` (81).
- `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php` : OK.
- `node --check panel/public/dashboard/factures.js` : OK.
