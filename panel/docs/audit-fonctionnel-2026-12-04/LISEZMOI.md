# Audit fonctionnel du dashboard magasin — 04/12/2026

Demande de Sam (04/12/2026) : « un audit complet de tout le site, formulaires et sous-formulaires, voir si tout
fonctionne comme dans TF Buddy panel (impression des relevés mensuels, journaliers…) », puis « corrige les bloquants ».

Chaque écran a été comparé au panel TF Buddy (dépôt ThaiZu/tfb-panel) :
- au banc, où TF Buddy est simulé : les formulaires, et le corps de chaque requête envoyée ;
- sur les vraies données, en lecture seule (GET) : les chiffres et les documents.

Aucune écriture réelle n'a été faite, et aucune donnée personnelle n'est reprise dans les rapports.

## Les sept parts

| Part | Rapport | Points | Bloquants |
|---|---|---|---|
| 1. Rapports et relevés | `1-rapports-releves.md` | relevés jour et mois identiques à TF Buddy (PDF au texte près, CSV à l'octet) | 3 |
| 2. Factures et Peppol | `2-factures-peppol.md` | 69 : 38 pareil, 16 différent, 8 manquant, 7 cassé | 5 |
| 3. Ventes, caisse, commandes | `3-ventes-caisse-commandes.md` | 65 : 48 pareil, 16 différent, 1 cassé | 2 |
| 4. Clients, bureaux, offres | `4-clients-bureaux-offres.md` | 53 : 43 pareil, 9 différent, 1 cassé | 1 |
| 5. Produits et production | `5-produits-production.md` | 53 | 3 |
| 6. Achats et stock | `6-achats-stock.md` | 79 : 56 pareil, 15 différent, 4 manquant, 4 cassé | 4 |
| 7. Équipe, marketing, réglages | `7-equipe-marketing-reglages.md` | 68 : 55 pareil, 10 différent, 3 cassé | 2 |

Les captures des constats sont dans `captures/`. Celles des correctifs sont dans `correctifs/`, en deux temps : `-avant`
puis `-apres`, prises au banc.

## Les bloquants corrigés (04/12/2026)

**Écritures faites avec le compte du cockpit** (parts 3, 5, 7)
- Caisse, Préparation, Livraison, Nouvelle tournée, Mon équipe, le prix d'un produit et le rapprochement de la Clôture
  reprenaient le compte du consultant ou de l'admin quand TF Buddy refusait le magasin.
- Ils écrivent maintenant avec le compte du magasin seul, et le bon : `tfaBonMagasin` puis `tfaEcrireMagasin`.
- Le compte d'un autre magasin est refusé avant tout envoi. Une session expirée le dit en clair.
- Sans réponse de TF Buddy : « issue incertaine, relisez », jamais renvoyée.

**Rapports** (part 1)
- L'Analyse produits gardait pour toujours une journée finie : au magasin 3, le 03/12, 3 137,30 € contre 2 938,16 €
  chez TF Buddy. Une période finie ne se garde plus qu'une fois lue au moins 7 jours après sa fin ; avant, elle se
  relit au plus toutes les heures.
- La même règle vaut pour les ventes gardées du panel et du N-1 (`shared/src/ventes_garde.php`, `ventesGardeValable` :
  `pvMois`, `pvE`, `pvCa`, `vsP`, `vsA`, `vsPro`), et, depuis les autres points, aux statistiques de ventes
  (`svH`). Les lignes de tickets (`pvL`) restent gravées : une correction est un
  document à part, le ticket garde ses lignes.
- Le CSV du mois a maintenant 120 s pour arriver, au lieu de 30.
- Jour : la TVA et le net viennent du résumé du CSV du jour, au centime du PDF officiel (15 cas sur 15).
- Mois : l'écran ne donne plus que le brut, et renvoie au PDF du mois pour la TVA et le net.

**Factures et Peppol** (part 2)
- L'envoi Peppol, et son renvoi, ne demandent plus d'identifiant Peppol : TF Buddy cherche l'entreprise par son numéro
  de TVA. Un avertissement discret le dit.
- Une facture non différée est payée, même quand `/invoices/{id}` ne porte pas `was_paid`.
- Le PDF composé imprime le HT et la TVA de TF Buddy (`vat_groups`).
- Le récapitulatif du mois n'a plus de colonnes HT et TVA vides, et son total est juste.
- Une note de crédit montre ce qu'elle retire.

**Offres** (part 4)
- La remise en % s'arrondit par pièce, comme le panel. Le serveur refait le calcul avant d'écrire (`ocRemiseLigne`).

**Produits** (part 5)
- La liste des prix originale de TF Buddy part avec les catégories cochées. Avant, elle rendait 404.
- Notre liste écrit le prix entier d'un produit à portions, avant ses portions.

**Achats** (part 6)
- Une photo de code-barres ne compte plus deux fois, et une photo « hors produit » ne fait plus deux pièces jointes.
- La recherche garde ce qui est tapé.
- La variation d'un tarif se compte au prix unitaire, chaque prix avec la taille de son colis.

**Réglages** (part 7)
- Les modèles d'e-mail s'ouvrent : TF Buddy écrit le type en majuscules.
- Le `login` n'est plus renvoyé à l'écran (Mon profil).

## Les autres points (04/12/2026)

Les sections « Différent » et « Confort » des sept rapports. Une ligne par point, avec le fichier et la capture, dans
`autres/<n°>-<part>.md` ; les captures `autres/<n°>-<sujet>-avant.png` / `-apres.png` sont prises au banc.

| Part | Fait | Pas fait | À décider |
|---|---|---|---|
| 1. Rapports et relevés | 10 | 1 | 4 |
| 2. Factures et Peppol | 15 | 0 | 1 |
| 3. Ventes, caisse, commandes | 14 | 1 | 1 |
| 4. Clients, bureaux, offres | 9 | 0 | 2 |
| 5. Produits et production | 7 | 0 | 4 |
| 6. Achats et stock | 13 | 3 | 2 |
| 7. Équipe, marketing, réglages | 6 | 1 | 3 |

Les « pas fait » des parts 1 (point 8), 3 (D6) et 6 (D3, D4) sont faits par la part 2 : l'en-tête commun des
documents (`doc_magasin.php`) et la pièce composée complète (`facDocFacture`). Il reste :
- **Assistance, un fichier par envoi** (part 7, C2) : gardé. L'écran prend plusieurs fichiers et les envoie l'un après
  l'autre ; une seule requête porterait jusqu'à 60 Mo.

**Mon équipe écrit avec le compte du magasin seul** (part 7). Un magasin sans compte TF Buddy connecté ne peut plus
modifier son planning depuis le cockpit.

## Les points à décider (04/12/2026)

Sam : « ok fais tous les points à décider ». Chacun a sa maquette avant / après, l'option retenue et, s'il est codé, la
capture du code : `panel/docs/maquettes/decisions-audit/<NN>-<sujet>/` (`planche.png`, `NOTE.md`, `code.png`). Les
points 18 à 20 sont les restes ci-dessus.

| N° | Part | Point | Retenu |
|---|---|---|---|
| 01 | 1 | Ventes du mois corrigées plus tard | Lien au Mois, s'il y en a ; Caisse filtrée sur ces corrections |
| 02 | 1 | Langue des messages de TF Buddy | `Accept-Language: fr` sur les lectures (GET) seules : « Token nieprawidłowy » devient « Token invalide » |
| 03 | 1 | Lien du Jour vers les Corrections | Gardé : seulement s'il y en a |
| 04 | 1 | Jour et mois au rechargement | Dans l'adresse (`rj`, `rm`), seulement s'ils diffèrent d'aujourd'hui |
| 05 | 2 | Émises et particuliers | Les entreprises seules, comme le panel ; une ligne grise compte les particuliers |
| 06 | 3 | Quantité d'un produit à la pièce | Gardé : un entier (479 produits sur 488 non divisibles au magasin 3) |
| 07 | 4 | Délai de paiement d'une entreprise | Montré, plus écrit : il se choisit à chaque facture différée, aucune route ne le prend |
| 08 | 4 | Offre en retrait modifiée | Gardé : `''` et 0 (ni le panel ni la spécification n'envoient `null`) |
| 09 | 5 | Détail des pertes | L'original de TF Buddy par défaut, « Notre version » à côté |
| 10 | 5 | Planogramme (CSV) | Téléchargé sous son nom ; tout CSV se télécharge |
| 11 | 5 | Pertes à l'ouverture | Gardé : « Ce mois » (TF Buddy ne compte pas les ventes du dernier jour d'une période) |
| 12 | 5 | Original du PDF de plusieurs périodes | Pas ajouté : TF Buddy le fait sans le magasin, donc sans prix. Le prix entier des quiches corrigé dans le nôtre |
| 13 | 6 | Demande d'achat globale | Les commandes clients (`order_by_client`) dans le besoin ; la demande globale reste en maquette |
| 14 | 6 | `finalize-export` | Plus appelé pour une réclamation produit (le panel et la spécification le réservent au hors produit) |
| 15 | 7 | Relevé de concurrent vide | Gardé : la recopie seule |
| 16 | 7 | Nom du PDF des redevances | `Redevances_<n°>.pdf`, comme nos autres pièces |
| 17 | 7 | Date d'un frais | Bornée à l'an prochain, le refus dit la date limite |
| 18 | 6 | Maximum d'une réclamation | « au plus N » sous « Combien » (lecture `GET /fournisseurs/reclamation/plafond`) |
| 19 | 6 | « Livrer à » du bon de commande | La rue du magasin ; l'adresse de facturation dans son encadré |
| 20 | 3 | Payonic | Nommé, avec son total au résumé du jour |

À dire à TF Buddy :
- `/products/waste` ne compte pas les ventes du dernier jour de la période (un jour seul : 0 vendu).
- Le PDF groupé de plusieurs périodes ignore le magasin : « Pas de prix » partout.
- `/shops/{s}/products/{p}/waste` répond 500.
- Leurs messages arrivent en polonais sans `Accept-Language` ; les erreurs de validation restent en polonais avec `fr`.

## À vérifier après la mise en ligne

- **Achats, variation des tarifs (fournisseur 700, magasin 3)** : vérifié le 04/12/2026, TF Buddy ne garde que la
  taille actuelle du colis sur chaque prix. L'écran dit encore −50 %. Il faudrait que TF Buddy garde la taille du colis
  de chaque prix.
- **Liste des prix** : 1, 10 et 14 produits de l'original (magasins 2, 3, 4) ne sont pas dans `products/available`.
  Aucune route JSON ne donne la sélection du PDF : ce n'est pas corrigé.
