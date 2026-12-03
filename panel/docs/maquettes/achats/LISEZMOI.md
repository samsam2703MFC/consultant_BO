# Achats : module 1 du transfert de TF Buddy

**Statut : validée et codée** (maquette du 03/12/2026 ; Sam : « 1 oui 2 oui 3 oui 4 oui, code-le »). Le code, son banc et
ses captures : la section « Le code » en bas. Les décisions : « Tranché », juste au-dessus.

Le plan validé le 03/12/2026 (`../rail-transfert-tfb/LISEZMOI.md`, « B, reprendre, 3 ok 4 ok ») commence par Achats.
Le groupe a aujourd'hui **une seule entrée**, Réclamations (étape 1). La maquette lui donne les **quatre entrées** du plan,
qui reprennent le menu « Matières premières » du panel TF Buddy (dépôt ThaiZu/tfb-panel) :

| Entrée | Onglets | Repris de TF Buddy |
|---|---|---|
| **Matières** | Matières · Tarifs · Fournisseurs | Matières premières (`/materials`), Tarifs (`/materials/price-list`), les fournisseurs et leurs conditions |
| **Commandes fournisseurs** | En cours · Nouvelle commande · Reçues · Demandes d'achat | Commandes de matières premières (`/material-orders/pending`), l'assistant de commande, la réception, les demandes d'achat |
| **Stock et inventaires** | Stock · Inventaire · Historique | Stock (`/materials/inventory`), Inventaires (manuel, scanner, historique) |
| Réclamations | Produits · **Hors produit** | Réclamations matières (`/material-complaints`), produit et hors produit |

Ce qui est nouveau est écrit en bordeaux dans le rail, sans pastille. Les écrans sont sobres : des tableaux serrés, la
couleur du texte dit l'état (vert : bon ; ocre : à surveiller ; rouge : à traiter ; bleu : en trop).

## Les captures

| Capture | Ce qu'elle montre |
|---|---|
| `0-avant-apres.png` | avant / après, côte à côte |
| `1-avant.png` | aujourd'hui : Achats › Réclamations, la seule entrée (03/12/2026) |
| `2-apres-matieres.png` | Matières : les 402 matières, rangées par catégorie de stock, fournisseur, source (centrale / libre), unité, prix unitaire HT, stock, recettes |
| `3-apres-tarifs.png` | Tarifs : le prix en vigueur, depuis quand, ce qui change (hausse en rouge, baisse en vert), l'évolution |
| `4-apres-fournisseurs.png` | Fournisseurs : source, nombre de matières, jours de livraison et délai, minimum, frais de port, contacts, tarif PDF |
| `5-apres-commandes-en-cours.png` | En cours : chaque commande, sa date, sa livraison, ce qu'en dit le fournisseur ; « préparation », PDF, Réceptionner ou Envoyer l'e-mail ; la livraison libre |
| `6-apres-nouvelle-commande.png` | Nouvelle commande, **sur une seule page** : fournisseur, jour de livraison, période, ventes prévues ; le besoin calculé, arrondi au colis, modifiable ; le total ; commander ou garder en demande d'achat |
| `7-apres-reception.png` | Réception d'une commande : commandé, livré (modifiable), l'écart, la valeur reçue |
| `8-apres-recues.png` | Reçues : les commandes réceptionnées, leur détail déplié, « réclamer » sur chaque ligne |
| `9-apres-demandes-d-achat.png` | Demandes d'achat : les 42 demandes en attente du magasin, commander, PDF, clôturer |
| `10-apres-stock.png` | Stock : sous le minimum / à zéro / tout, par catégorie ; le minimum par jour se règle d'ici |
| `11-apres-inventaire.png` | Inventaire : saisir ou scanner, catégorie par catégorie, l'écart à chaque ligne, le résumé avant de valider |
| `12-apres-historique.png` | Historique : chaque inventaire validé ; le dernier se modifie ou s'annule |
| `13-apres-reclamations-produits.png` | Réclamations › Produits : la page d'aujourd'hui, sous ses deux onglets |
| `14-apres-reclamations-hors-produit.png` | Réclamations › Hors produit : le formulaire (fournisseur, commande, motif, texte, photos) et les réclamations du magasin |

Les captures sont le vrai dashboard : le site assemblé, servi en local, avec les lectures relayées vers la production et
aucune écriture. Magasin 3 (Gosselies). Les pages proposées sont dessinées par-dessus (`maquette.js`, `maquette.css`).
Pour refaire les captures : `capturer.cjs` (en tête du fichier, la commande qui sert le site).

## Réel et fictif

**Réel** (lu le 03/12/2026) :
- les 402 matières, leurs 7 fournisseurs, SKU, unité, prix unitaire et catégorie ;
- le stock et les minimums des 523 références, le dernier inventaire (30/11/2026 à 06:33) ;
- les 42 demandes d'achat (`demandes-gosselies.json`, lues dans TF Buddy) ;
- les commandes SLFood (numéros, dates), dont celle en route ;
- les 33 réclamations de produits et les 2 hors produit.

**Fictif** :
- les emballages (« par 6 ») ;
- les dates des prix et les changements à venir ;
- les conditions et contacts des fournisseurs ;
- les deux commandes en cours autres que SLFood ;
- les lignes et quantités des commandes ;
- les valeurs des commandes reçues ;
- les quantités de l'inventaire ;
- l'historique des inventaires, sauf le dernier ;
- les motifs hors produit et le texte du formulaire.

Ces données ne répondent qu'au compte du magasin (voir plus bas).

## Ce que les vraies données montrent déjà

- **42 demandes d'achat en attente** depuis le 28/09/2025, toutes de Max D. Aucune n'a été convertie en commande ni
  clôturée dans TF Buddy.
- **Le stock de TF Buddy n'est presque pas tenu** : 522 références sur 523 sont à zéro, 169 sont sous leur minimum. Le
  calcul de « Nouvelle commande » part donc du minimum seul.
- **4 références ont un minimum de 999 par jour**, un chiffre posé pour remplir. La maquette les écarte du calcul et les
  signale : avec elles, une seule ligne montait à 26 000 €.
- **Les 2 réclamations hors produit** (des livraisons déchargées au sol, août et septembre 2026, acceptées) sont
  aujourd'hui mêlées aux réclamations de produits, sous le motif brut « delivery_issue ». Elles passent dans Hors produit.

## Ce que chaque écran lit et écrit dans TF Buddy

Tout passe par l'API de TF Buddy, jamais par la base. Les routes viennent du panel TF Buddy (dépôt ThaiZu/tfb-panel).

| Écran | Lectures | Écritures |
|---|---|---|
| Matières | `GET /shops/{s}/materials` | — |
| Tarifs | `GET /material-suppliers/{id}/price-lists/global/schedule?include_history=1` | lire un avis de prix : `POST /price-change-batches/{id}/read` |
| Fournisseurs | `GET /shops/{s}/material-suppliers`, `…/{id}/order-config`, les contacts | les contacts (ajouter, modifier, retirer) |
| En cours | `GET /shops/{s}/orders?status=NEW,IN_TRANSIT`, `…/orders/{id}/supplier-fulfillment`, `GET /orders/{id}/document` | `POST /orders/{id}/email`, `PATCH /orders/{id}` (archiver) |
| Nouvelle commande | `GET /shops/{s}/material-suppliers/{id}/stock-minimum-items?requisition_period_days&beginning_of_period&sales_forecast` | `POST /shops/{s}/suppliers/{id}/order` ; ou la demande d'achat |
| Réception | `GET /orders/{id}?include=products,in_transit` | `POST /orders/{id}/delivery` ; livraison libre : `POST /shops/{s}/manual-open-deliveries` |
| Reçues | `GET /shops/{s}/orders?status=DELIVERED`, `GET /deliveries/{id}?include=products` | — |
| Demandes d'achat | `GET /shops/{s}/material-requisitions` | `POST …/material-requisitions/{id}/convert`, `PATCH {status: REALISED}` |
| Stock | `GET /shops/{s}/material-inventory` | `PATCH /shops/{s}/material-inventory/{id}` (minimum par jour) |
| Inventaire | `GET /shops/{s}/material-inventory` | `POST /shops/{s}/materials/stocktakings` (MANUAL ou SCANNER), `verify-codes` |
| Historique | `GET` des inventaires, `GET /materials/stocktakings/{id}/document` | `PATCH /stocktakings/{id}`, `revert-last` |
| Hors produit | `GET /shops/{s}/material-complaints`, `GET /material-non-product-complaint-reasons` | `POST /material-complaints/non-product`, ses pièces jointes, `finalize-export` |

**Le compte du magasin doit être connecté.** Avec le compte consultant, le cockpit ne lit que le stock, les matières,
les fournisseurs, les livraisons et les réclamations. L'historique des commandes et les conditions des fournisseurs ne
répondent qu'au compte du magasin, et les autres routes du tableau sont celles que le panel TF Buddy appelle avec ce
compte. Il se connecte depuis le dashboard
(`tfb-magasin.js`), comme pour Clients et Livraison. Sans lui, Achats affiche ce qu'il peut lire et invite à se
connecter. Le code sera fait sur le banc (TF Buddy simulé, avec ses écritures), comme Livraison.

## Tranché (03/12/2026)

Les quatre premières, validées par Sam (« 1 oui 2 oui 3 oui 4 oui ») ; les quatre suivantes, sans réponse, prises
comme la maquette les proposait (elles se changent sans toucher au reste).


1. **Nouvelle commande sur une page.** TF Buddy la fait en quatre étapes : fournisseur, période, lignes, résumé. La
   maquette met tout sur une page : les réglages en haut, le besoin calculé et modifiable, le total et les boutons en
   bas. Une page, ou les quatre étapes ?
2. **Les 42 demandes d'achat.** Faut-il un bouton « Clôturer celles de plus d'un mois », ou les laisser telles quelles ?
   (Clôturer, c'est `REALISED` dans TF Buddy.)
3. **La livraison libre**, une livraison sans commande : un fournisseur libre, un achat au magasin. La garder, sous
   En cours ?
4. **« Supprimer le stock »** (`erase` dans TF Buddy, qui remet une matière à zéro) : proposé **hors du dashboard**. Un
   inventaire fait la même chose, et on sait par qui et quand.
5. **Les minimums à 999** : les signaler aussi dans Stock (un filtre « à corriger »), en plus de les écarter de la
   commande ?
6. **Ce qui va ailleurs** :
   - le modèle de l'e-mail de commande passe à la roue (module 13, Messages de TF Buddy) ;
   - les avis de changement de prix passent dans les notifications (module 14) ;
   - Tarifs montre seulement les changements à venir.
7. **L'Opérationnel** : la ligne « N références sous le minimum » de « À corriger » mène à Achats › Stock ?
8. **Au téléphone** : seulement Réclamations et Inventaire (saisir ou scanner, en chambre froide) ; le reste au bureau ?

Réponses : 1 une page ; 2 le bouton « Clôturer celles de plus d'un mois » (`REALISED`) ; 3 la livraison libre reste sous
En cours ; 4 `erase` reste hors du dashboard ; 5 les minimums de 500 et plus par jour sont écartés de la commande et
signalés dans Stock (filtre « à corriger », le minimum se corrige sur la ligne) ; 6 le modèle d'e-mail attend le module 13,
les avis de prix le module 14, et Tarifs a un choix « À venir · Tout » ; 7 la ligne de l'Opérationnel mène à Achats ›
Stock ; 8 au téléphone, seulement Réclamations et Inventaire (Contrôle › Inventaire).

## Le code (03/12/2026)

- **Serveur** : `panel/src/achats.php` (routes `/dashboard/achats/*`, relayées par `shared/public/api/index.php`). Tout
  est lu et écrit dans TF Buddy, avec le compte du magasin d'abord ; rien n'est gardé au cockpit. Une écriture porte
  l'employé du jeton du magasin (`id_owner`) : sans ce compte, elle n'est pas envoyée et l'écran dit de le connecter.
  L'écran n'envoie que des numéros et des quantités : le serveur relit dans TF Buddy le colis, le prix, le SKU, la
  position du catalogue, les lignes en route, le stock.
- **Écran** : `panel/public/dashboard/achats.js` et `achats.css` (`window.DashAchats`), monté par `dashboard.js` pour
  les trois entrées du rail (`?vue=matieres|cmdfour|stock`, onglet `&ong=`) et l'onglet Hors produit de Réclamations. Le
  rail compte les commandes attendues aujourd'hui ou avant (Commandes fournisseurs) et les minimums à corriger (Stock).
  L'inventaire en cours se garde dans le navigateur (`ach.inv.{shop}`) jusqu'à la validation ; le mode Scanner lit les
  codes-barres à la caméra (zxing) ou au lecteur, et TF Buddy les reconnaît (`verify-codes`).
- **Pas encore codé** : modifier les contacts d'un fournisseur, créer un fournisseur libre, modifier un inventaire validé
  (seule l'annulation du dernier l'est, `revert-last`), marquer un avis de prix comme lu (module 14).
- **Banc** : `panel/docs/maquettes/clients-panel/banc/achats_sim.php` (TF Buddy simulé, données fictives, écritures
  comprises, notées dans `banc-achats-ecrit.json` du dossier temporaire ; `GET /banc/achats-raz` remet à zéro).
- **Captures** : `capturer-code.cjs` → `code-1-matieres.png` … `code-19-telephone-inventaire.png` (le vrai dashboard,
  Achats branché sur le banc avec le compte du magasin, le reste lu en production, en lecture seule) : les dix onglets,
  une réception avec un écart, une commande passée, la clôture des vieilles demandes, le filtre « à corriger »,
  l'inventaire et son résumé, Hors produit, l'inventaire au téléphone.
- **Tests** : `php panel/bin/tests_achats.php`.
