# Audit complet · part 4 · Caisse et Factures (05/12/2026)

Caisse (Tickets, Corriger, Corrections, Contrôle), Factures (À facturer, Paiements différés, Émises, note de crédit,
Documents, Peppol), la visionneuse commune (`doc.js`, `doc.css`) et les 23 documents composés, essayés dans le vrai
dashboard (site assemblé, port 8640) piloté par Playwright à 1440×940 et 390×844. Caisse, Factures, Clients et le compte du
magasin vont au banc (port 8540, `caisse_sim.php`, `factures_sim.php`, base de test `cockpit_test_p4`, données fictives,
PIN 4321). Le réel est lu en GET seulement : environ 25 ouvertures du dashboard (14 à 16 GET de démarrage chacune) et une
quinzaine de GET ciblés (factures 2847 et 2848, Émises des magasins 2 et 3, tickets du 04/12 au magasin 3) ; aucune
écriture n'est partie (0 bloquée). Les 23 documents sont rendus par `rapPdfRendu` (wkhtmltopdf patché), puis lus avec
`pdftotext` et `pdffonts`. Captures du dépôt : banc seulement, le réel rend 404, libellé du magasin remplacé.

## Le compte

| Fonctions essayées | ok | bug | design | amélioration | pas testé |
|---|---|---|---|---|---|
| 174 | 132 | 20 | 12 | 7 | 3 |

Bugs : bloquants 1 (B1) · majeurs 4 (B2 à B5) · mineurs 8 (B6 à B13). Ce sont 13 bugs distincts, cités sur 20
lignes. Design : 5 écarts (D1 à D5), cités sur 12 lignes. Améliorations : 9 propositions (A1 à A9), dont 7 citées sur 7
lignes.

## 1. Caisse › Tickets

Capture : `captures/4-caisse-recherche-numero.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Résumé du jour | Ouvrir l'onglet, 05/12 | 158 tickets, 2 064,65 € ; 411,50 + 1 376,75 + 276,40 = 2 064,65 | ok | vu au banc |
| Résumé, Payonic nommé (décision 20) | GET réel, 04/12, magasin 3 | 150 tickets, 5 834,25 € = espèces 369,30 + carte 1 527,85 + payonic 5,40 + différé 3 931,70 | ok | vu en réel |
| Segments Tous, Entreprises, À facturer, Différés, Remises | Clic sur chacun | 158, 3, 1, 3, 9 lignes ; le compte du segment suit | ok | vu au banc |
| « N de plus » | Liste de 158 | 80 lignes, puis « 78 de plus » : 158 | ok | vu au banc |
| Recherche par n° | « n° 12 », « n° 47 » | 158 et 148 lignes sur 158 ; la même règle sur les 150 tickets réels du 04/12 : « 12 », « 4 », « 103 » en rendent 150 | bug | B2 ; vu au banc, vu en réel |
| Recherche par montant | « 11,60 » | les 3 tickets à 11,60 € | ok | vu au banc |
| Recherche par client | « hainaut » | 3 tickets | ok | vu au banc |
| Recherche sans résultat | « zzz » | « Aucun ticket pour cette recherche. » | ok | vu au banc |
| Jour d'avant, jour d'après | ‹ puis › | 04/12 : 161 tickets ; › désactivé aujourd'hui | ok | vu au banc |
| Jour sans ticket | 01/10 | « Aucun ticket le jeu. 01/10 » | ok | vu au banc |
| Date future | 01/01/2027 | ignorée, la page reste au 05/12 | ok | vu au banc |
| Détail d'un ticket | n° 479270 | lignes, caisse, vendeuse, clé ; reçu PDF, remarque, rattacher, Corriger | ok | vu au banc |
| Reçu PDF | « reçu PDF » | original TF Buddy `Ticket_3202612050479270.pdf`, bascule vers « Notre version » | ok | vu au banc |
| Remarque | `Client habituel <b>gras</b> « test » & co` | enregistrée, affichée échappée | ok | vu au banc |
| Fenêtre : clic sur le fond | Fenêtre Remarque | fermée | ok | vu au banc |
| Fenêtre : Échap | Échap dans Remarque | la fenêtre reste ouverte (la visionneuse, elle, se ferme) | amélioration | A1 ; vu au banc |
| Rattacher à une entreprise | « Fidu », choisir | bouton désactivé avant le choix ; corps `{id, client:802, facture:true}` | ok | vu au banc |
| Rattacher un particulier | Onglet Particulier, « zzzz » | case facture non cochée ; « Aucun client particulier pour « zzzz » » | ok | vu au banc |
| Facture requise, pas de facture | Bascule | « Le ticket ne demande plus de facture. » | ok | vu au banc |
| Retirer le client | « retirer » | corps `{client:0, facture:false}` | ok | vu au banc |
| Ticket différé non facturé | Détail | pas de reçu ; la route rend 409 « sa pièce sera la facture » | ok | vu au banc |
| Ticket facturé › facture PDF | n° 479829 | `Facture_F-3-2026-0110.pdf`, sous le titre « Ticket » | bug | B7 ; vu au banc |
| Ticket facturé › la pièce elle-même | Comparer avec Factures › PDF | sans la ligne « Tickets : … » ni le mode de paiement | bug | B6 ; vu au banc |
| Ticket facturé : « À facturer… une fois facturé » | Détail | le banc pose `has_invoice` à faux | pas testé | limite du banc |
| N° d'un ticket d'un autre jour | Recherche `ticket_key` | le banc ne filtre pas sur `ticket_key` | pas testé | code `p/src/caisse.php:571-574` |

## 2. Caisse › Tickets › Corriger

Capture : `captures/4-caisse-corriger-geste-perdu.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | Ticket n° 8 | écran Corriger ; bouton désactivé sans saisie | ok | vu au banc |
| ± | +1, +1, −1 | − 2,90 €, − 5,80 € (+ désactivé au vendu), − 2,90 € | ok | vu au banc |
| Saisie au-delà du vendu | 99 | ramenée à 2 | ok | vu au banc |
| Décimale sur un produit à la pièce | 0.5 | acceptée : − 1,45 € | amélioration | A7 ; vu au banc |
| Motif trop court | 2 caractères | bouton désactivé | ok | vu au banc |
| Remboursement par défaut | Ouvrir | Espèces, le mode du ticket | ok | vu au banc |
| Enregistrer | Webshop, Remis en stock | corps `{id, motif, rembourse:15, produit:"RETURN_TO_STOCK", lignes, offerts, cle}` ; « COR-3-2026-0014 enregistrée » | ok | vu au banc |
| Retour | ‹ Tickets | le jour du ticket | ok | vu au banc |
| Quantité saisie, puis clic dans le motif | Clavier, puis souris | le focus tombe sur la page, le motif tapé est perdu | bug | B3 ; vu au banc |
| Quantité saisie, puis clic sur Enregistrer | Souris | rien ne part (0 écriture) : il faut cliquer deux fois | bug | B3 ; vu au banc |
| Ticket facturé, à facturer ou différé | Détail | pas de Corriger ; « il se corrige par une note de crédit » | ok | vu au banc |

## 3. Caisse › Corrections

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Mois courant | Ouvrir | 3 corrections, − 11,50 € (webshop 2,90 + espèces 8,60), 1 annulée | ok | vu au banc |
| Détail | COR-3-2026-0014 | lignes, HT − 2,74 €, TVA − 0,16 €, motif, produit, historique | ok | vu au banc |
| PDF | « PDF » | composé `Correction_COR-3-2026-0014.pdf`, original à côté | ok | vu au banc |
| Annulées | Filtre | la ligne COR-3-2026-0012 | ok | vu au banc |
| Rendu en espèces | Filtre | 2 corrections, − 8,60 € | ok | vu au banc |
| Selon la vente (`selon=vente`, correctif du 04/12) | Choix | « ventes de la période », 3 corrections | ok | vu au banc |
| Période libre | 01/12 → 05/12 | 3 corrections | ok | vu au banc |
| « au » avant « du » | 01/01 | ramené au même jour | ok | vu au banc |
| Plus de 365 jours | 2024 entière | bornée à 365 jours | ok | vu au banc |
| Par | Sarah | 1 ligne | ok | vu au banc |
| Recherche d'un n° COR | COR-3-2026-0013 | 1 ligne | ok | vu au banc |
| Mois sans correction | Juin | état vide | ok | vu au banc |
| Annuler une correction | Sans motif, puis avec | bouton désactivé sans motif ; corps `{id, motif}` ; « le ticket est revenu comme avant » | ok | vu au banc |
| Plus de 500 corrections | Lecture | 5 pages de 100 au plus, la suite tombe sans le dire | bug | B12 ; code `p/src/caisse.php:576-583` |

## 4. Caisse › Contrôle

Capture : `captures/4-caisse-controle.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture | Onglet | « Paiement différent » ; À vérifier 0, Toutes 13, différent 8, même 5 | ok | vu au banc |
| Segments | Clic sur chacun | 0, 13, 8, 5 lignes | ok | vu au banc |
| Filtres statut, ressemblance, score, vendeur | Cumulés | 4, 3, 1, 0 lignes | ok | vu au banc |
| Rapport PDF | « rapport PDF » | composé `Controle_2026-12-03_2026-12-05.pdf`, original à côté | ok | vu au banc |
| Période de plus de 31 jours | 41 jours | bornée à 31 ; la route rend 400 « 31 jours au plus » | ok | vu au banc |
| Période sans paire | 01/09 → 01/10 | état vide, renvoi à « Analyser » | ok | vu au banc |
| Comparer | Paire n° 40 / 41 | produits côte à côte, écart 2 min, explication | ok | vu au banc |
| Classer | Confirmer | corps `{id:710, statut:"CONFIRMED"}` ; « classée confirmée » | ok | vu au banc |
| Analyser | 7 jours, 5 min | corps `{du, au, fenetre:5}` ; « 28 paires trouvées, dont 15 nouvelles » | ok | vu au banc |
| Voir les tickets | Lien d'une paire | Tickets au jour de la paire, ticket ouvert | ok | vu au banc |
| Plus de 14 jours portant des paires | Lecture | ni heure, ni n°, ni montant des tickets, sans le dire | bug | B13 ; code `p/src/caisse.php:636` |

## 5. Factures › À facturer

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture | Onglet | 3 clients, 7 tickets, 376,40 € | ok | vu au banc |
| Client 802 | Choisir | tickets cochés ; un ticket d'octobre demande la confirmation, bouton désactivé sans elle | ok | vu au banc |
| Décocher le ticket d'un autre mois | 910001 | la confirmation reste pour 2 tickets de novembre (26/11, 29/11) | ok | vu au banc |
| Tout décocher, tout cocher | Case du haut | 0 ticket, bouton désactivé ; puis tous | ok | vu au banc |
| Date future | 01/02/2027 | ignorée (max aujourd'hui) | ok | vu au banc |
| Remarque d'un ticket | 910002 | corps `{ticket:910002, champ:"remarque", …}` | ok | vu au banc |
| Demande du webshop | Client 801 | non cochée ; cochée, l'autre ticket se grise | ok | vu au banc |
| Revenir sur un client déjà ouvert | 802, 801, 802 | 0 ticket coché, date du client d'avant | bug | B1 ; vu au banc |
| Établir | 802, 4 tickets | « F-3-2026-0120 établie … 162,50 € », le PDF s'ouvre | ok | vu au banc |
| Voir dans Émises | Lien du message | Émises au mois de la facture, la facture ouverte | ok | vu au banc |
| Plus de 60 clients | Lecture | les suivants tombent sans le dire | amélioration | A4 ; code `p/src/factures.php:602` |

## 6. Factures › Paiements différés

Captures : `captures/4-factures-differes-800.png` (premier choix), `captures/4-factures-differes-retour-800.png` (retour).

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture | Onglet | 2 clients, 7 tickets, 538,80 € | ok | vu au banc |
| Client 800 | Choisir | délai 30 jours, remise personnelle 5 %, cochée, Peppol | ok | vu au banc |
| Un bon de commande par facture | Tickets du bon BC-2026-118 pris | le ticket sans bon est désactivé | ok | vu au banc |
| Bon d'un ticket | 920003 | corps `{champ:"bon", valeur:"BC-2026-118"}` | ok | vu au banc |
| Remises par produit | 10 % | corps `{remises:{"3":3.52,"8":2.04}}` ; « remise de 2 produits changée » | ok | vu au banc |
| Remise hors bornes | 150 % | rien n'est appliqué | ok | vu au banc |
| Délai de paiement | « 0 », « 7.5 », « 500 » | 14, 8, 120 ; 5 erreurs de page | bug | B10, B3 ; vu au banc |
| Établir avec la remise personnelle | 800, 3 tickets | « F-3-2026-0121 … 184,24 € avant la remise personnelle » ; corps `delai:30, remisePerso:1` | ok | vu au banc |
| Échéance | Date + délai | « à payer le 04/01/2027 » (05/12 + 30) | ok | vu au banc |
| Établir sans remise | 804 | corps `delai:14, remisePerso:0` ; F-3-2026-0122 ; PDF ouvert | ok | vu au banc |
| Revenir sur 800 après 804 | 800, 804, 800 | délai 14, remise décochée, date du 04/12, 0 ticket ; établie ainsi : `delai:14, remisePerso:0` | bug | B1 ; vu au banc |

## 7. Factures › Émises

Capture : `captures/4-factures-emises-creditee.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture | Décembre | 4 factures, 237,00 €, 3 à payer (185,20 €), 1 en cours d'envoi | ok | vu au banc |
| Mois passé | Novembre | 10 factures, 823,40 € ; 7 à payer (641,80 €), dont 3 en retard (238,40 €) ; 3 refusées | ok | vu au banc |
| Filtres À payer, En retard, Payées, Différées, Toutes | Clic | 7, 3, 2, 8, 10 lignes | ok | vu au banc |
| Recherche n°, client, montant, date, échéance | « 0107 », « hainaut », « 110 », « 27/11 », « 27/12 » | 1, 3, 1, 1, 1 lignes | ok | vu au banc |
| Recherche sans résultat | « zzz » | « Aucune facture ne correspond. » | ok | vu au banc |
| Année | 2026 | 19 factures, 1 556,40 € | ok | vu au banc |
| Entreprises seules, ligne des particuliers (décision 05) | GET réel, magasin 2, 2026 | 695 entreprises listées ; 25 particuliers, 3 077,30 €, comptés à part | ok | vu en réel, code `p/public/dashboard/factures.js:334` |
| ZIP | Tout cocher, télécharger | `Factures_2026-11_10-factures.zip` (PK), les 10 factures | ok | vu au banc |
| Détail payée avec note | 6002 | lignes, NC-3-2026-0004 − 6,80 €, destinataire, HT 90,57 €, TVA 5,43 € | ok | vu au banc |
| Payée sans `was_paid` (correctif du 04/12) | F-3-2026-0120, payée à la caisse | « payée » | ok | vu au banc |
| Montant d'une note : ce qu'elle retire (correctif du 04/12) | 6019 | note − 28,40 € ; facture 0,00 €, « avant note : 28,40 € » | ok | vu au banc |
| Renvoyer une note par Peppol | NC-3-2026-0004 | confirmation exigée, corps `confirme:true` ; magasin pas inscrit : 422 dit en clair, lien « Inscrire » | ok | vu au banc |
| Relancer | 6015 | aimable ou ferme, l'échue cochée ; corps `{client:800, ton:"aimable", factures:[6015]}` | ok | vu au banc |
| Envoyer par e-mail | 6015 | part sans confirmation, comme le panel (reprise E2) | ok | vu au banc |
| Marquer payée | 6015 | date entre la facture et aujourd'hui ; corps `{id:6015, date:"2026-12-05"}` | ok | vu au banc |
| Destinataire et VIES | 6016 | VIES remplit nom et adresse ; corps destinataire ; la fiche ne change pas | ok | vu au banc |
| Référence | 6016 | « PO 4711 / service achats » enregistrée et affichée | ok | vu au banc |
| Envoyer par Peppol | 6017, 6011, 6009 | magasin pas inscrit : 422 et lien ; 6009 sans identifiant : avertissement seul (correctif du 04/12) | ok | vu au banc |
| Bouton Peppol, magasin pas inscrit | Détail | offert ; le refus ne vient qu'au clic | amélioration | A5 ; vu au banc |
| Détail en cours d'envoi, créditée | 6018, 6019 | « en cours d'envoi » ; quantités 10 → 0 | ok | vu au banc |
| Ligne remisée dans le détail | 6014 après note | « Café 2,30 € · 24 · 50,20 € » : la remise ne se voit pas | bug | B4 ; vu au banc |
| Impayés des entreprises | Bouton | 7 entreprises, 10 factures, 827,00 €, échu 238,40 € | ok | vu au banc |
| Page d'un client | « voir » | À payer, Toutes ses factures, Relancer le client, retour | ok | vu au banc |

## 8. Factures › Émises › Note de crédit

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | 6014 | lignes facturées, bouton désactivé | ok | vu au banc |
| −1 | Couque | « À créditer − 1,60 € » | ok | vu au banc |
| Retirer, remettre une ligne | Café | − 56,80 €, puis − 1,60 € | ok | vu au banc |
| Prix plus haut | 9,99 € | « Une note de crédit réduit la facture… », bouton désactivé | ok | vu au banc |
| Remise en € | 5 € | − 6,60 € | ok | vu au banc |
| Ajouter un produit | Abricot, 21,90 € | hausse refusée ; l'ajout se retire | ok | vu au banc |
| Établir | Motif « Deux couques rendues » | corps `lignes:{"5\|1.60\|6":{"q":23},"4\|2.30\|6":{"pu":2.3,"remise":5}}` ; NC-3-2026-0006, − 6,60 € ; PDF ouvert | ok | vu au banc |
| Prix saisi, puis clic dans le motif | Clavier, puis souris | le clic et la frappe perdus ; 2 à 3 erreurs de page | bug | B3 ; vu au banc |
| PDF d'une note qui baisse un prix | NC-3-2026-0006 | l'original de TF Buddy (repli voulu) | ok | vu au banc, code `p/src/factures.php:1246-1251` |
| Sans compte du magasin | Jeton retiré | bouton désactivé, « connectez le compte » | ok | vu au banc |

## 9. Factures › Documents

Capture : `captures/4-visionneuse-nl.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture | Novembre | « Récapitulatif de novembre 2026 : 10 factures · 823,40 € » | ok | vu au banc |
| Récapitulatif PDF | Bouton | composé `Factures_Gosselies_2026-11.pdf` ; original `Factures_2026-11.pdf` | ok | vu au banc |
| PDF FR, EN | Langue, puis PDF | composé | ok | vu au banc |
| PDF NL, PL | Langue, puis PDF | l'original (`FAC_LANGUES_COMPOSEES`) ; la visionneuse offre quand même « Original TF Buddy » | bug | B8 ; vu au banc |
| Mois sans facture | Janvier 2025 | « Aucun document » ; récapitulatif désactivé | ok | vu au banc |

## 10. Factures › Peppol

Capture : `captures/4-factures-peppol.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture | 2026 | magasin pas inscrit : bandeau et « Inscrire » ; 21 documents : 7 envoyés, 1 en cours, 10 à envoyer, 3 refusés | ok | vu au banc |
| Segments | Refusés, Envoyés, Tous, À envoyer | 3, 7, 21, 10 lignes | ok | vu au banc |
| Raison d'un refus | 6016, 6017, 6006 | dite sur la ligne, avec « compléter la fiche » quand c'est la fiche | ok | vu au banc |
| Sans identifiant Peppol (correctif du 04/12) | Bandeau | « 3 entreprises… TF Buddy les cherchera par leur numéro de TVA » | ok | vu au banc |
| Inscrire le magasin | Bouton, confirmer | corps `{shop}` ; « inscrit sur Peppol (0208:…) » | ok | vu au banc |
| Envoyer tout | Bouton, confirmer | « 9 documents » (fiche incomplète non comptée) ; 9 envois l'un après l'autre | ok | vu au banc |
| Compléter la fiche | Lien | Clients, l'entreprise ouverte sur « Données de base » | ok | vu au banc |
| Montant d'une facture créditée | F-3-2026-0119 | 0,00 € ici, 28,40 € dans Documents ; c'est 28,40 € qui part | bug | B11 ; vu au banc, code `p/public/dashboard/factures.js:461` |

## 11. Visionneuse commune

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | Tout PDF | titre, nom du fichier, cadre | ok | vu au banc |
| Original TF Buddy, Notre version | Bascule | l'autre version, le nom suit | ok | vu au banc |
| Échap | Clavier | fermée | ok | vu au banc |
| × | Clic sur `.doc-x` | fermée | ok | vu au banc |
| Repli du composé sur l'original | NL, PL, note qui baisse un prix | `X-Document` ignoré : « Original TF Buddy » reste offert | bug | B8 ; code `p/public/dashboard/doc.js:61` |
| Focus | Tab | pas de piège à focus | amélioration | A8 ; code `p/public/dashboard/doc.js` |
| Imprimer, Télécharger | — | non cliqués (boîte d'impression) | pas testé | — |
| Styles | `doc.css` | graisse 700, voile, erreur en bordeaux, ×, gris hors jeton | design | D4 ; code `p/public/dashboard/doc.css:4, 8, 11, 13, 16` |

## 12. Sans compte du magasin, autre magasin, téléphone

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Caisse, lecture | Jeton retiré | tickets et corrections lus | ok | vu au banc |
| Contrôle | Jeton retiré | « Le Contrôle ne répond qu'au compte TF Buddy du magasin » et le bouton | ok | vu au banc |
| Factures, lecture | Jeton retiré | les cinq onglets lus ; « se connecter » sous le détail | ok | vu au banc |
| Marquer payée, Relancer, Référence | Jeton retiré | message « connectez… », mais bouton actif ; le serveur refuse | amélioration | A3 ; vu au banc |
| Envoyer par e-mail | Jeton retiré | 403 « connectez le compte TF Buddy du magasin » et le bouton | ok | vu au banc |
| Écriture avec le compte d'un autre magasin | Jeton `shop:2`, `payee` sur le 3 | 403 « celui d'un autre magasin » | ok | vu au banc |
| Facture d'un autre magasin | `shop=2`, id 6002 | 404 « pas celle du magasin » | ok | vu au banc |
| Contrôle avec le compte d'un autre magasin | Jeton `shop:2`, `controle` sur le 3 | 200, les paires sont rendues | bug | B5 ; vu au banc, code `p/src/caisse.php:628` |
| Téléphone | `vue=caisse`, `vue=factures` à 390×844 | le résultat du jour s'ouvre (« pas au téléphone », voulu) | ok | vu au banc |

## 13. Documents composés

Banc, magasin 3. Chaque pièce est rendue composée, en original (`original=1`) et en HTML (`format=html`). Polices : Gotham
Light et Medium partout ; les autres sont des polices de secours (D2). Facture 6014 en anglais, liste B2B en néerlandais ;
la facture et la note en néerlandais, polonais ou italien sont l'original (voulu, `p/src/factures.php:91-95`).
Captures : `captures/4-doc-facture-remise.png`, `captures/4-doc-note-motif-reference.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| 01 Facture | 6002 | 62,00 + 34,00 = 96,00 ; HT 90,57 + TVA 5,43 ; `Facture_F-3-2026-0102.pdf`, comme l'original ; pas de PU hors TVA ni de remise | bug | B4 ; vu au banc, vu en réel (2848) |
| 01 b Facture remisée | 6020 (remise 10 % + 5 %) | « 16 × 2,20 € = 29,92 € » : la ligne ne retombe pas à l'œil ; total 141,31 = HT 133,31 + TVA 8,00 juste | bug | B4 ; vu au banc |
| 02 Facture en anglais | 6014, `lang=en` | 93,60 ; HT 88,31 + TVA 5,29 (arrondi de TF Buddy, voulu) ; « Receipts : » | design | D3 ; vu au banc |
| 03 Note de crédit | 7001, 7005 | 6,80 = 6,42 + 0,38 ; 28,40 = 26,79 + 1,61 ; motif sous « Référence » | bug | B9 ; vu au banc |
| 04 Factures du mois | Novembre | à payer 641,80 (7), en retard 238,40, total 851,80, 823,40 après notes ; paysage ; sans HT ni TVA vides (correctif du 04/12) | ok | vu au banc |
| 05 Correction de vente | COR-3-2026-0013 | 3,10 = 2,92 + 0,18 ; `Correction_COR-3-2026-0013.pdf` | ok | vu au banc |
| 06 Contrôle de la caisse | 7 jours | 13 paires ; paysage ; « → » en Inter, « différent » en Ruby | design | D1, D2 ; vu au banc |
| 07 Bon de commande | MDW-2026-0412 | 93,00 + 47,00 + 49,00 + 14,00 = 203,00 € HT | ok | vu au banc |
| 08 Demande d'achat | 366 | quantités justes ; « Œ », « › », « → » en Inter | design | D2 ; vu au banc |
| 09 Inventaire | 612 | valeurs au prix HT ; Gotham seule | ok | vu au banc |
| 10 Tarif fournisseur | SLFood | 11 produits, 2 changements annoncés | ok | vu au banc |
| 11 Liste des prix | FR | 2 pages ; `Liste-des-prix_Gosselies_…_FR.pdf`, original `Tarifs_…_FR.pdf` | ok | vu au banc |
| 12 Liste des prix B2B, NL | `public=b2b`, `lang=nl` | composée en néerlandais ; `Bedrijfsprijzen_…_NL.pdf` | ok | vu au banc |
| 13 Période de vente | 14 | 2 pages ; Unifont en secours | design | D2 ; vu au banc |
| 14 Périodes de vente | 14, 15 | composée seule (décision 12 : original 400) ; DejaVu Sans, Unifont | design | D2 ; vu au banc |
| 15 Pertes | 30 jours | Inter en secours | design | D2 ; vu au banc |
| 16 Pertes · détail | 30 jours | 4 pages ; « ⌀ » en DejaVu Sans ; original par défaut (décision 09) | design | D2 ; vu au banc |
| 17 Liste de production | Aujourd'hui | paysage, 3 pages ; `…_semaine-du-2026-11-30.pdf` | ok | vu au banc |
| 18 Fiche de production | Aujourd'hui | pas d'original : le composé est servi | ok | vu au banc |
| 19 Fiches de préparation | Aujourd'hui | 6 pages ; « ☐ » en DejaVu Sans | design | D2 ; vu au banc |
| 20 Objectifs du mois | Novembre | pas d'original : le composé ; Inter en secours | design | D2 ; vu au banc |
| 21 Ventes par produit | `extras.php` | paysage ; « − » (U+2212) en Inter | design | D2 ; vu au banc |
| 22 Rapport du mois, page refaite | `extras.php` | Helvetica et Liberation Sans (pages de TF Buddy autour) | ok | vu au banc |
| 23 Factures reportées | `extras.php` | Liberation Sans en secours | design | D2 ; vu au banc |
| Mentions légales belges | 01 à 03 | numéro, dates, TVA des deux parties, taux et base ; manquent PU hors TVA et remises (B4) ; forme juridique et RPM ni ici ni dans l'original | bug | B4 ; vu au banc, vu en réel |
| Pièce incomplète | `facDocComplet` | l'original est servi | ok | code `p/src/factures.php:1151-1155` |
| Reçu d'un différé, note d'une autre facture, Contrôle de 41 jours | Route | 409, 404, 400 avec le motif | ok | vu au banc |
| Noms composé et original | 04, 11, 12, 13, 16, 17 | deux noms pour la même pièce | amélioration | A2 ; vu au banc |

## Bugs

### B1 · Revenir sur un client déjà ouvert perd ses tickets, son délai et sa remise personnelle — bloquant
- Où : `p/public/dashboard/factures.js:667` (`at.coches = null`, puis `R.tickets`), `:76-77` (`lire` rend la lecture gardée sans
  `apresLecture`), `:104-113`.
- Reproduire : Paiements différés, choisir Hainaut Assurances (800), puis Atelier numérique (804), puis revenir sur 800.
  Recocher ses tickets, établir.
- Constaté : au retour, délai 14 au lieu de 30, remise personnelle décochée, date du 04/12 (celle de 804), 0 ticket coché.
  Établie ainsi : `{"client":800, …, "delai":14, "remisePerso":0}`. Même chose dans À facturer (802, 801, 802 : 0 ticket,
  date d'avant). Vu au banc, captures `4-factures-differes-800.png` et `4-factures-differes-retour-800.png`.
- Attendu : le client retrouve ses tickets cochés, son délai et sa remise, comme au premier choix.
- Correction proposée : dans `case 'client'`, si `st.D['tk|' + type + '|' + id]` existe, appeler `apresLecture` sur elle ; ou
  faire appeler `apresLecture` par `lire` quand il rend la lecture gardée.

### B2 · Recherche par n° de ticket : presque tous les tickets sortent — majeur
- Où : `p/public/dashboard/caisse.js:150` (`t.cle.includes(q)`).
- Reproduire : Caisse › Tickets, chercher « n° 12 ».
- Constaté : 158 lignes sur 158 ; « n° 47 » : 148. La clé porte le magasin et la date (`3202612050479270`). En réel, magasin
  3, 04/12 : « 12 », « 4 », « 26 », « 40 », « 103 » rendent 150 tickets sur 150. Vu au banc, vu en réel, capture
  `4-caisse-recherche-numero.png`.
- Attendu : « n° 12 » rend le ticket n° 12.
- Correction proposée : un nombre court cherche le n° du jour (`String(t.n) === q`) ; la clé ne se compare qu'en entier ou par
  sa fin (`t.cle.endsWith(q)`), à partir de 6 chiffres.

### B3 · Une saisie suivie d'un clic : le clic et la frappe sont perdus — majeur
- Où : `p/public/dashboard/caisse.js:528` (`cq`) ; `p/public/dashboard/factures.js:807` (`delai`), `:813-817` (`aq`, `apu`,
  `arem`), `:818` (`xpu`, `xq`) : `rendre()` au `change`, qui remplace tout le module pendant le clic.
- Reproduire : Corriger un ticket, taper une quantité, cliquer dans le motif et écrire. Ou taper une quantité, puis cliquer
  « Enregistrer la correction ». Même geste dans la note de crédit (prix, remise) et le délai des différés.
- Constaté : le focus tombe sur la page, le motif reste vide ; le clic sur Enregistrer ne part pas (0 écriture). 2 à 5
  erreurs de page « Failed to set the 'innerHTML' … removed in a 'blur' event handler? ». Vu au banc, capture
  `4-caisse-corriger-geste-perdu.png`. `rendre()` rend le focus au champ actif (`caisse.js:392-401`), pas au clic qui suit.
- Attendu : le motif reçoit le clic et la frappe ; Enregistrer part au premier clic.
- Correction proposée : au `change` d'un nombre, mettre à jour l'état et seulement les cellules qui en dépendent (valeur,
  total, bouton), sans `innerHTML` du module ; ou différer `rendre()` (`requestAnimationFrame`) et le sauter si le clic a
  visé un autre champ.

### B4 · Facture composée sans prix unitaire hors TVA ni remise — majeur
- Où : `p/src/factures.php:1157-1166` (`facDocTable` : désignation, qté, PU TTC, TVA, total) ; `:1012-1028` (le PU est le prix
  brut, le total est après remise).
- Reproduire : établir une facture différée avec remises (800, 10 % sur deux produits, remise personnelle 5 %), ouvrir son
  PDF.
- Constaté : « Mini sandwich garni · 16 · 2,20 € · 29,92 € » : 16 × 2,20 = 35,20, la remise de 15 % n'est dite nulle part.
  Pas de prix unitaire hors TVA, alors que l'original de TF Buddy l'a (colonnes « Net », « Total net », vu en réel sur la
  facture 260443, magasin 3) et que le gabarit du §13.4 porte « PU HT ». Le détail d'Émises montre aussi « 24 · 50,20 € »
  sans la remise. Vu au banc, vu en réel, capture `4-doc-facture-remise.png`.
- Attendu : le prix unitaire hors TVA et la remise de chaque ligne (AR n° 1 TVA, art. 5) ; chaque ligne retombe à l'œil.
- Correction proposée : colonnes PU HT et Remise (`item_discount_value`, en % s'il est connu) dans `facDocTable` ; la remise
  personnelle sur sa ligne sous le tableau.

### B5 · Contrôle : le compte d'un autre magasin n'est pas refusé — majeur
- Où : `p/src/caisse.php:628` (`caiMagasin()` : un jeton, n'importe lequel) ; `:616` (`/panel/sales-anomalies` sans magasin :
  TF Buddy prend celui du jeton).
- Reproduire : jeton du magasin 2, `GET /dashboard/caisse/controle?shop=3&du=2026-11-29&au=2026-12-05`.
- Constaté : 200 et des paires. Les écritures du même module refusent ce jeton (`tfaBonMagasin`, `:807, 858, 882, 898, 912` :
  403 « celui d'un autre magasin », vu au banc). En réel, la lecture rendrait les paires du magasin du jeton sous le nom du
  magasin ouvert, avec l'heure et le montant des tickets de ce dernier (`:636-640`). Vu au banc (200), démontré par le code.
- Attendu : le refus « le compte connecté est celui d'un autre magasin », comme les écritures.
- Correction proposée : `tfaBonMagasin($shop, 'le Contrôle')` en tête de `ep_caisse_controle` et du rapport PDF.

### B6 · Facture ouverte depuis la Caisse sans ses tickets ni son paiement — mineur
- Où : `p/src/caisse.php:686` (`facDocFacture($f, dmMagasin($shop), 'fr')`, sans `$tickets`).
- Reproduire : Caisse, ticket facturé (n° 479829), « facture PDF » ; comparer avec Factures › Émises › PDF de F-3-2026-0110.
- Constaté : la pièce de la Caisse n'a ni la ligne « Tickets : … » ni le mode de paiement. Vu au banc.
- Attendu : la même pièce des deux côtés.
- Correction proposée : lire `/invoices/{id}/transactions` comme `ep_factures_document` (`p/src/factures.php:931`), ou
  appeler cette route.

### B7 · Visionneuse : « Ticket » pour une facture — mineur
- Où : `p/public/dashboard/caisse.js:116` (titre selon `type` : `recu` donne « Ticket »).
- Reproduire : Caisse, ticket facturé, « facture PDF ».
- Constaté : titre « Ticket », fichier `Facture_F-3-2026-0110.pdf`. Vu au banc.
- Attendu : « Facture ».
- Correction proposée : passer `titre: 'Facture'` quand le ticket est facturé.

### B8 · Visionneuse : « Original TF Buddy » offert quand l'original est déjà montré — mineur
- Où : `p/public/dashboard/factures.js:155-156` (`original: true` toujours) ; `p/public/dashboard/doc.js:61` (`X-Document`
  ignoré).
- Reproduire : Documents, langue NL, PDF d'une facture ; ou le PDF d'une note qui baisse un prix.
- Constaté : la route sert l'original (pas d'en-tête `X-Document: compose`), la visionneuse propose « Original TF Buddy » :
  le même fichier. Vu au banc, capture `4-visionneuse-nl.png`.
- Attendu : « Original de TF Buddy » dit sous le titre, pas de bascule.
- Correction proposée : lire `X-Document` dans `doc.js` ; sans lui, cacher la bascule et le dire.

### B9 · Note de crédit : le motif imprimé sous « Référence » — mineur
- Où : `p/src/factures.php:1264` (`dmEncadre($T['note'], [[$T['reference'], $motif]])`).
- Reproduire : PDF de NC-3-2026-0005 (motif « commande annulée »).
- Constaté : encadré « Note de crédit · Référence : commande annulée ». « Référence » est le champ de l'acheteur (`reference_comment`)
  sur la facture. Vu au banc, capture `4-doc-note-motif-reference.png`.
- Attendu : « Motif : commande annulée ».
- Correction proposée : un libellé `motif` dans `dmT` (FR, NL, EN).

### B10 · Délai de paiement « 0 » devient 14 sans le dire — mineur
- Où : `p/public/dashboard/factures.js:807` (`Math.round(+val) || 14`).
- Reproduire : Paiements différés, délai « 0 ».
- Constaté : 14 jours (et « 7.5 » : 8 ; « 500 » : 120). Vu au banc.
- Attendu : 1 (le minimum du champ), ou le délai du client.
- Correction proposée : `Math.max(1, …)` avant le repli, le repli seulement pour un champ vide.

### B11 · Peppol : une facture créditée affichée à 0,00 € — mineur
- Où : `p/public/dashboard/factures.js:461` (`montant: f.montant`) ; Documents prend `f.avant` (`:440`).
- Reproduire : Peppol, Tous, F-3-2026-0119.
- Constaté : 0,00 € ; Documents dit 28,40 €, le montant qui part. Vu au banc, capture `4-factures-peppol.png`.
- Attendu : 28,40 €, le montant de la pièce envoyée.
- Correction proposée : `montant: f.avant`.

### B12 · Corrections : au-delà de 500, la liste s'arrête sans le dire — mineur
- Où : `p/src/caisse.php:576-583` (5 pages de 100).
- Reproduire : une période de plus de 500 corrections.
- Constaté : démontré par le code ; le résumé compte ce qui est lu.
- Attendu : « 500 premières corrections : resserrez la période ».
- Correction proposée : rendre `tronque: true` quand `total_pages > 5`, et le dire au résumé.

### B13 · Contrôle : au-delà de 14 jours portant des paires, ni heure, ni n°, ni montant — mineur
- Où : `p/src/caisse.php:636` (`count($jours) <= 14`).
- Reproduire : Contrôle sur 31 jours avec des paires sur plus de 14 jours.
- Constaté : démontré par le code ; les tickets des paires restent sans heure, n° ni montant, et le tri en souffre.
- Attendu : les tickets lus, ou le manque dit.
- Correction proposée : lire les 31 jours par lots, ou dire « détail des tickets sur 14 jours au plus ».

## Design system

### D1 · Documents : le Ruby pour « différent » et « en retard » — §13.1, §13.7
- Où : `p/src/doc_magasin.php:289` (`.c-ko{color:$ruby}`), employé par `p/src/caisse.php:771` (« différent ») et
  `p/src/factures.php:1283` (« en retard »).
- Constaté : le Ruby marque un écart ou un retard dans le Contrôle et le récapitulatif.
- Attendu : le Ruby au filet d'en-tête, au total dû et à l'encadré seulement, « jamais pour une erreur ». L'état en encre ou
  en ocre (`.c-att`).

### D2 · Documents : glyphes hors Gotham, rendus dans une police de secours — §13.2, §13.7
- Où : 06 « → » (Inter Light), 08 « Œ », « › », « → » (Inter Medium), 16 « ⌀ » et 19 « ☐ » (DejaVu Sans), 21 « − » U+2212
  (Inter) ; 13 Unifont, 14 DejaVu Sans et Unifont, 15 et 20 Inter, 23 Liberation Sans (`pdffonts`).
- Constaté : ces caractères sortent dans une autre police, d'un autre dessin et d'une autre graisse.
- Attendu : Gotham, ou le repli Helvetica/Arial prévu. Remplacer par des caractères de Gotham (« à », « - », « Oe » si besoin,
  une case dessinée en CSS).

### D3 · Documents en anglais : « : » à la française et « Date invoice » — §13.1 (libellés traduits)
- Où : `p/src/factures.php:1210` (`$T['tickets'] . ' : '`), `:1223`, `:1265` ; `:1261` (`$T['date'] . ' ' . $T['facture']`).
- Constaté : « Receipts : … », « Credit note on invoice F-… : to deduct, 28,40 € », « DATE INVOICE ».
- Attendu : « Receipts: », « Invoice date » ; la ponctuation dans `dmT`.

### D4 · Visionneuse : graisse, voile, couleur d'erreur, fermeture — §4.3, §7.11, §2, §7.12
- Où : `p/public/dashboard/doc.css:8` (`.doc-t b{font-weight:700}`), `:4` (voile `rgba(34,30,26,.48)`), `:16` (`.doc-ko` en
  `--color-primary`), `:11` (× en caractère), `:13-14` (`#f2efea`).
- Constaté : titre en 700, hors de la liste du §4.3 ; voile différent de `.confirm` (`rgba(24,18,20,.42)`, §7.11) ; erreur en
  bordeaux ; × typographique ; gris hors jeton. Capture `4-visionneuse-nl.png`.
- Attendu : titre en 400, le voile du §7.11, erreur en `--stop`, l'icône X du §7.12, `--surface` ou `--line`.

### D5 · Caisse et Factures : un bleu hors palette — §2, §3
- Où : `p/public/dashboard/caisse.css:29` (`.cai-bleu { color: #1f5f8b; }`), employé pour les montants corrigés et les notes
  de crédit (`p/public/dashboard/factures.js:343, 358, 448, 498`).
- Constaté : « − 28,40 € » en bleu dans Émises et Peppol. Captures `4-factures-emises-creditee.png`, `4-factures-peppol.png`.
- Attendu : un jeton du §3 (encre ou gris) ; un négatif n'a pas de couleur à lui.

## Améliorations

### A1 · Échap ferme les fenêtres de la Caisse et des Factures — effort petit
- Pourquoi : la visionneuse se ferme à Échap, les fenêtres des modules (`.cai-fen`) non.
- Quoi : un écouteur `keydown` Échap qui fait `fermer` (`caisse.js`, `factures.js`).

### A2 · Un seul nom de fichier pour le composé et l'original — effort petit
- Pourquoi : 04 `Factures_Gosselies_2026-11.pdf` et `Factures_2026-11.pdf` ; 11, 12 `Liste-des-prix_…` et `Tarifs_…` ; 13
  `Periode_Gamme-Standard_…` et `Periode_14.pdf` ; 16 et 17 aussi. Deux téléchargements de la même pièce ne se
  reconnaissent pas.
- Quoi : le nom du composé pour les deux, l'original suffixé `_TF-Buddy` comme 17 le fait déjà.

### A3 · Sans compte du magasin, désactiver le bouton des fenêtres — effort petit
- Pourquoi : Marquer payée, Relancer, Référence disent « connectez… » mais gardent le bouton actif ; la note de crédit le
  désactive.
- Quoi : passer `magasinConnecte()` au `pied()` de ces fenêtres.

### A4 · Dire quand la liste À facturer s'arrête à 60 clients — effort petit
- Pourquoi : `p/src/factures.php:602` coupe à 60 sans le dire.
- Quoi : `tronque: true` et une ligne « 60 premiers clients ».

### A5 · Dire avant le clic que le magasin n'est pas inscrit sur Peppol — effort petit
- Pourquoi : dans Émises, « Envoyer par Peppol » est offert ; le refus 422 vient après.
- Quoi : lire l'inscription (déjà lue pour l'onglet Peppol) et remplacer le bouton par « Inscrire le magasin ».

### A6 · Note de crédit composée aussi pour un prix ou une remise — effort moyen
- Pourquoi : `facDocAvoir` ne compose que les quantités baissées (`p/src/factures.php:1246-1251`) ; une note qui baisse un prix,
  et la facture qui la porte, cèdent la place à l'original.
- Quoi : une ligne par écart de total (`total - totalApres`), quantité ou prix.

### A7 · Correction de caisse : un entier pour une pièce non divisible — effort petit
- Pourquoi : « 0.5 » est accepté sur une baguette (`p/public/dashboard/caisse.js:528`) ; la décision 06 garde l'entier pour
  une pièce non divisible dans les commandes.
- Quoi : la même règle (`is_piece_based` sans `is_divisible`) ; à vérifier : ce que TF Buddy accepte pour une correction.

### A8 · Visionneuse : garder le focus dans la fenêtre — effort petit
- Pourquoi : Tab sort de la visionneuse vers la page dessous ; le focus ne revient pas au bouton à la fermeture.
- Quoi : focus sur × à l'ouverture, boucle de Tab, retour au bouton d'origine.

### A9 · Langue de la facture selon la fiche du client — effort moyen
- Pourquoi : §13.1, « langue du destinataire (FR ou NL selon sa fiche) » ; le choix FR, NL, EN est global et part en FR.
- Quoi : la langue de la fiche par défaut, le choix gardé pour forcer.

## Pas testé

- N° d'un ticket d'un autre jour (`ticket_key`, `p/src/caisse.php:571-574`) : le banc ne filtre pas sur ce champ.
- Le message d'un ticket facturé (« À facturer… une fois facturé ») : le banc pose `has_invoice` à faux.
- Imprimer et Télécharger de la visionneuse : boîte d'impression ; le téléchargement n'a pas été cliqué.
- La visionneuse au téléphone (`window.open`) : Caisse et Factures ne sont pas au téléphone.
- Envois Peppol, e-mails et relances réels : règle 2, banc seulement.
- B5 en réel : il faudrait le compte d'un autre magasin ; le banc rend des paires fixes.
- La facture réelle après une note qui baisse un prix : le banc garde son total d'origine ; aucune facture réelle de ce
  genre trouvée en GET.
- La ligne grise des particuliers à l'écran : le banc n'en a pas ; le serveur est vu en réel (magasin 2).

## Tests existants

| Commande | Résultat |
|---|---|
| `php shared/bin/tests_noms_globaux.php` | 340 fichiers, 5430 fonctions, aucune en double |
| `php shared/bin/test_chargement.php` | tous les points d'entrée se chargent |
| `php panel/bin/tests_caisse.php` | 156 ok, 0 KO |
| `php panel/bin/tests_factures.php` | 214 ok, 0 KO |
| `php panel/bin/tests_documents.php` | 76 ok, 0 KO |
| `php panel/bin/tests_documents_police.php` | 3 ok, 0 KO |
| `php panel/bin/tests_rapport_transferts.php` | 33 ok, 0 KO |

Aucun ne couvre les gestes du navigateur (B1, B2, B3, B8, B11) ni les colonnes de la facture (B4).
