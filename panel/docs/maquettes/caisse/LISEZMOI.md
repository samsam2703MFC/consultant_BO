# Caisse : module 2 du transfert de TF Buddy

**Statut : validée et codée** (maquette du 03/12/2026 ; « ok fait tout » le même jour). Le code et ses captures : la
section « Le code » en bas. Les décisions : « Tranché », juste au-dessus.

Le plan validé le 03/12/2026 (`../rail-transfert-tfb/LISEZMOI.md`) donne au groupe **Les chiffres** une entrée nouvelle,
**Caisse**, rangée après Année, avant Trésorerie. Ses trois onglets reprennent trois écrans du panel TF Buddy (dépôt
ThaiZu/tfb-panel, menu Ventes) :

| Onglet | Repris de TF Buddy | Ce qu'on y fait |
|---|---|---|
| **Tickets** | Transactions (`/transactions`) | les tickets d'un jour ; le détail d'un ticket ; le rattacher à un client ; « facture requise » ; la remarque ; le reçu PDF ; le corriger |
| **Corrections** | Corrections des ventes (`/sales-corrections`) | rendre une partie d'un ticket (remboursement) ; la liste des corrections, leur PDF, les annuler |
| **Contrôle** | Anomalies de vente (`/sales-anomalies`) | les paires de tickets semblables encaissés à quelques minutes d'écart, à vérifier |

Le rail compte en bordeaux les paires du Contrôle à vérifier (7 dans la maquette). Écrans sobres : la couleur du texte
dit l'état, sans pastille.

## Les captures

| Capture | Ce qu'elle montre |
|---|---|
| `0-avant-apres.png` | avant / après, côte à côte |
| `1-avant.png` | aujourd'hui : Les chiffres › Semaine ; pas de Caisse (03/12/2026) |
| `2-apres-tickets.png` | Tickets du 02/12 : le résumé du jour (158 tickets, 2 064,65 €, panier, paiements), le coup de feu de midi, les filtres Clients · À facturer · Différés · Remises |
| `3-apres-ticket-detail.png` | un ticket ouvert : ses lignes, la caisse et la personne, reçu PDF, remarque, rattacher, Corriger |
| `4-apres-rattacher-client.png` | Rattacher le ticket à un client : entreprise ou particulier, la recherche, « Facture requise » |
| `5-apres-corriger-un-ticket.png` | Corriger le ticket : ce qu'on rend, ligne par ligne ; le motif ; rembourser en espèces, carte ou webshop ; le produit (mis au rebut, le client le garde, remis en stock) |
| `6-apres-corrections.png` | Corrections : celles du mois, le ticket d'origine, qui, combien, rendu en quoi, réglée ou annulée ; PDF, annuler |
| `7-apres-controle.png` | Contrôle : la période et la fenêtre, « Analyser », les paires (ressemblance, les deux tickets, l'écart, qui, le statut) |
| `8-apres-controle-comparer.png` | une paire ouverte : les produits des deux tickets côte à côte ; Fausse alerte · Vérifiée · Confirmer |

Les captures sont le vrai dashboard : le site assemblé, servi en local, avec les lectures relayées vers la production et
aucune écriture. Magasin 3 (Gosselies). Les pages proposées sont dessinées par-dessus (`maquette.js`, `maquette.css`).
Pour refaire les captures : `capturer.cjs` (en tête du fichier, la commande qui sert le site).

## Réel et fictif

**Réel** (lu le 03/12/2026, `tickets-gosselies.json`, par `GET /ventes/tickets` du cockpit qui lit
`/shops/3/transactions` de TF Buddy) :
- les 461 tickets des 30/11, 01/12 et 02/12 : l'heure, le montant, la remise, sur place ou à emporter, chaque ligne ;
- les 3 tickets pro du 02/12 (13:03 à 13:06, différés, à facturer) ;
- les 20 paires du Contrôle, calculées sur ces tickets comme TF Buddy les cherche (3 minutes au plus ; mêmes produits
  et quantités, mêmes produits et autres quantités, un produit de différence).

**Fictif** :
- le numéro des tickets (le rang dans la journée ; TF Buddy a une clé de 16 chiffres) ;
- le mode de paiement (espèces, carte), la caisse et la personne (le cockpit ne les lit pas) ;
- le nom des clients et leur numéro de TVA ;
- les quatre corrections ;
- le statut des paires (à vérifier pour le 02/12, vu pour les jours d'avant).

## Ce que les vraies données montrent déjà

- **Le Contrôle est bavard dans une boulangerie** : 20 paires sur 461 tickets en trois jours. Presque toutes sont des
  sandwichs, du pain doré ou un Club, au coup de feu de midi : deux clients qui prennent la même chose. Sans filtre, le
  franchisé passera son temps à cocher « fausse alerte ».
- **Le plus parlant est le paiement** : les mêmes produits, encaissés à une minute d'écart, l'un en espèces, l'autre en
  carte (ou un ticket refait). TF Buddy le filtre (`payment_mismatch`). Les modes de paiement de la maquette sont
  fictifs : le nombre réel de ces paires n'est pas connu.
- **Les tickets pro du 02/12** (3, de 35 € à 136 €, à 3 minutes d'écart) ressortent aussi comme une paire : un même
  client qui commande en plusieurs fois.

## Ce que chaque écran lit et écrit dans TF Buddy

Tout passe par l'API de TF Buddy, jamais par la base. Les routes viennent du panel TF Buddy (dépôt ThaiZu/tfb-panel :
`repositories/TransactionRepository.php`, `repositories/Sale/SalesCorrectionRepository.php`,
`repositories/Sale/SalesAnomalyRepository.php`).

| Écran | Lectures | Écritures |
|---|---|---|
| Tickets | `GET /shops/{s}/transactions?date=`, `GET /transactions/{id}?include=products`, `GET /transactions/{id}/receipt` (PDF) ; les clients : `/shops/{s}/clients` | `PATCH /transactions/{id}` : `id_client` (rattacher), `will_be_invoiced` (facture requise), `remark` |
| Corriger | `GET /transactions/{id}/correction-state` (ce qui reste à rendre, ligne par ligne ; facturé, différé, déjà tout rendu) | `POST /transactions/{id}/corrections` : `reason`, `id_refund_payment_type` (1 espèces, 2 carte, 15 webshop), `disposition` (WASTE, CUSTOMER_KEEPS_PRODUCT, RETURN_TO_STOCK), `items` (ligne, quantité), `idempotency_key` |
| Corrections | `GET /shops/{s}/sales-corrections` (filtres : dates, statut SETTLED / CANCELLED, ticket, personne, remboursement), `GET /sales-corrections/{id}`, `…/document` (PDF) | `POST /sales-corrections/{id}/cancel` (`reason`) |
| Contrôle | `GET /panel/sales-anomalies` (filtres : dates, statut, ressemblance, paiement différent, personne, sévérité), `…/{id}`, `…/report.pdf` | `POST /panel/sales-anomalies/detect` (dates, fenêtre en minutes), `PATCH /panel/sales-anomalies/{id}/status` (NEW, REVIEWED, FALSE_POSITIVE, CONFIRMED, IGNORED) |

**Les comptes.** Le compte consultant du cockpit lit déjà la liste des tickets d'un jour et leurs lignes (Temps morts et le
chiffre de l'assistant de la semaine les lisent déjà). Les corrections et les routes `/panel/…` du Contrôle sont celles que le panel
appelle avec le compte du magasin : comme pour Achats, les écritures se feront avec le compte TF Buddy du magasin
connecté au dashboard (son employé signe la correction), et le code se fera sur le banc (TF Buddy simulé).

## À trancher

1. **Rattacher un client et « facture requise »** : dans Caisse › Tickets, comme TF Buddy (Factures › À facturer, le
   module 3, reprend ensuite les tickets à facturer) ? Ou seulement dans Factures ?
2. **Corriger un ticket depuis le dashboard** : le remboursement (espèces, carte, webshop) et l'annulation d'une
   correction, avec un motif obligatoire, au dashboard ? Ou seulement la liste, la correction restant à la caisse ?
3. **Le Contrôle, par défaut** : ouvrir sur « À vérifier », ou sur « Paiement différent » (les mêmes produits payés
   autrement, le cas le plus parlant) pour ne pas noyer le magasin sous les sandwichs de midi ?
4. **L'analyse** : TF Buddy la lance à la demande (« Analyser », une période, une fenêtre de 3 minutes). La garder à la
   main, ou la lancer à chaque ouverture de Contrôle sur les jours pas encore analysés ?
5. **Le rail** : compter les paires à vérifier en bordeaux sur Caisse ?
6. **Au téléphone** : Caisse reste au bureau (rien au téléphone) ?

## Tranché (03/12/2026)

« ok fait tout » : les six propositions sont retenues.

1. **Rattacher un client et « facture requise »** se font dans Caisse › Tickets, comme dans TF Buddy. Factures (module 3)
   reprendra les tickets à facturer.
2. **Corriger un ticket et annuler une correction** se font au dashboard, avec un motif obligatoire. Le ticket ne change
   pas : la correction s'ajoute, avec son numéro et son PDF. Un ticket facturé, à facturer ou en paiement différé ne se
   corrige pas ici (une note de crédit, dans Factures).
3. **Le Contrôle s'ouvre sur « Paiement différent »** : les mêmes produits payés autrement.
4. **L'analyse se lance à la main** (« Analyser », une période de 31 jours au plus, une fenêtre de 1 à 15 minutes).
5. **Le rail compte en bordeaux** les paires à vérifier (celles des 30 derniers jours), avec le compte du magasin
   connecté.
6. **Caisse n'est pas au téléphone** : sur un téléphone, `?vue=caisse` ouvre la journée.

## Le code (03/12/2026)

- **Serveur** : `panel/src/caisse.php` (routes `/dashboard/caisse/*`, relayées par `shared/public/api/index.php`). Tout
  est lu et écrit dans TF Buddy, avec le compte du magasin d'abord ; rien n'est gardé au cockpit. Les lectures :
  `GET /dashboard/caisse/{tickets, ticket, a-corriger, clients, corrections, correction, controle, compte}` et
  `GET …/document` (le reçu ou la facture, la correction, le rapport du Contrôle : le PDF de TF Buddy, tel quel). Les
  écritures : `POST /dashboard/caisse/{rattacher, facture, remarque, corriger, annuler, analyser, statut}`. Chaque
  écriture exige le compte du magasin (son employé signe la correction) ; sans lui, elle n'est pas envoyée et l'écran dit
  de le connecter. Le serveur vérifie que le ticket ou la correction est bien du magasin (sinon 404), que le client
  rattaché est un de ses clients, et relit ce qui reste à rendre avant d'envoyer une correction (quantités entières, pas
  plus que le reste, les unités payées d'abord, une clé d'idempotence par correction). Le Contrôle et les routes
  `/panel/…` ne répondent qu'au compte du magasin.
- **Écran** : `panel/public/dashboard/caisse.js` et `caisse.css` (`window.DashCaisse`), monté par `dashboard.js` pour
  l'entrée Caisse de Les chiffres (`?vue=caisse`, onglet `&ca=tickets|corrections|controle`). Pas de badge : la couleur
  du texte dit l'état (vert : réglée, vérifiée ; ocre : à vérifier, différé ; bordeaux : payé autrement, à traiter ;
  bleu : corrigé).
- **Pas encore codé** : les filtres du Contrôle par personne et par sévérité.
- **Banc** : `panel/docs/maquettes/clients-panel/banc/caisse_sim.php` (TF Buddy simulé : les vrais tickets de
  `tickets-gosselies.json`, décalés pour finir aujourd'hui ; le paiement, la caisse, la personne, les clients, les
  corrections et le statut des paires sont fictifs ; les écritures sont notées dans `banc-caisse-ecrit.json` du dossier
  temporaire ; `GET /banc/caisse-raz` remet à zéro).
- **Captures** : `capturer-code.cjs` → `code-1-tickets.png` … `code-10-apres-analyser.png` (le vrai dashboard, Caisse
  branchée sur le banc avec le compte du magasin, le reste lu en production, en lecture seule) : les tickets du jour, un
  ticket ouvert, rattaché à une entreprise avec « facture requise », une correction et son enregistrement, les
  corrections du mois, le Contrôle sur « Paiement différent », une paire comparée, puis Analyser et le rail à 7.
- **Tests** : `php panel/bin/tests_caisse.php`.
- **La facture elle-même** : module 3, Factures (`../factures/`), codé le 03/12/2026.
