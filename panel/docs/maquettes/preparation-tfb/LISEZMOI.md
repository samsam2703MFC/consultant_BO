# Commandes : Préparation et Nouvelle commande, module 6 du transfert de TF Buddy

**Statut : codé** (03/12/2026, « fais tout » : les réponses recommandées, sans attente ; pas de maquette à part, les
captures du code en tiennent lieu).

Le plan validé le 03/12/2026 (`../rail-transfert-tfb/LISEZMOI.md`) donne à Commandes une troisième vue,
**Préparation**, et un bouton **Nouvelle commande**. Le module 6 y reprend deux écrans du panel TF Buddy (dépôt
ThaiZu/tfb-panel) : le hub de préparation (`/client-orders`, `PreparationController`) et l'éditeur de commande
(`OrderController`).

| Vue | Repris de TF Buddy | Ce qu'on y fait |
|---|---|---|
| **Préparation** | Commandes clients › Préparation | les commandes du jour (magasin et webshop) : le résumé (à préparer, prêtes, remises, pas retirées, paiements en attente), les filtres À préparer · Prêtes · Remises · Toutes et Magasin · Webshop, la recherche ; l'état qui avance (Commencer, Prête) ou recule d'un pas ; le détail d'une commande (lignes, options, contact, livraison, paiement) ; pour une commande du magasin nouvelle ou en production : Modifier, Changer de client, Bon de commande, Supprimer ; à droite, ce qu'il faut produire et les tournées du jour avec leurs fiches ; l'heure limite des commandes du lendemain ; la fiche de production et les fiches de préparation en PDF |
| **Nouvelle commande** (et Modifier) | Commandes clients › Nouvelle commande | le client cherché parmi ceux du magasin (particuliers et entreprises, le téléphone masqué), le retrait (date, heure), le commentaire, le bon de commande ; les produits en vente le jour du retrait, le prix changé ligne par ligne ; le total |

Écrans sobres : pas de badge, la couleur du texte dit l'état (bleu : en production ; vert : prête ; gris : remise ;
bordeaux : pas retirée, une heure de retrait passée ; ocre : paiement en ligne en attente).

## Tranché (03/12/2026, « fais tout »)

1. **Préparation est une vue de Commandes** (Liste · Tournées · Préparation), au jour de la barre ; « Nouvelle commande »
   est un bouton de la barre de Commandes (et de la Préparation). Pas d'entrée de rail à part.
2. **L'état avance ou recule d'un pas** (nouvelle → en production → prête ; prête → en production ; en production →
   nouvelle), avec l'état lu : si quelqu'un l'a changé entre-temps, TF Buddy refuse (409) et l'écran relit.
3. **Une commande du magasin, nouvelle ou en production, se change** : Modifier, Changer de client, Bon de commande,
   Supprimer ; elle est relue avant (une commande du webshop, ou déjà prête, est refusée). Payée : ses lignes ne
   changent plus (la date et le commentaire, oui) et elle ne se supprime pas (la caisse).
4. **Une nouvelle ligne vient du catalogue de TF Buddy** au jour du retrait (nom, TVA, prix, portion) ; seul le prix se
   change, ligne par ligne. Le retrait est à venir ; le client est un client du magasin.
5. **Les fiches sont composées** au gabarit des documents (`doc_magasin.php`, version A) : la fiche de production du
   jour, la fiche de préparation d'une commande, les fiches de toutes celles à préparer (une par page, une case par
   ligne) ; la fiche d'une tournée et la liste d'un bureau sont les PDF de TF Buddy.
6. **L'heure limite se change** avec la version lue (409 : relire).
7. **Le rail garde son nombre** (les commandes à préparer aujourd'hui) ; **rien au téléphone** (Commandes y garde Liste
   et Tournées).

## Ce que chaque écran lit et écrit dans TF Buddy

Tout passe par l'API de TF Buddy, jamais par la base. Le compte TF Buddy du magasin est exigé pour toute écriture.

| Écran | Lectures | Écritures |
|---|---|---|
| Préparation | `GET /panel/shops/{s}/franchise/dashboard?date=` ; avant un changement `GET …/franchise/orders/{id}` et `GET /client-orders/{id}?include=products` ; PDF `GET …/franchise/routes/{r}/production-sheet.pdf`, `…/routes/{r}/offices/{o}/sites/{s}/production-list.pdf` | `POST …/franchise/orders/{id}/preparation-status` `{expected_status, target_status}` ; `PATCH /client-orders/{id}` (`id_client`, `po_hash`, ou `pick_up_datetime`, `comment`, `products`) ; `DELETE /client-orders/{id}` ; `POST …/franchise/preparation-settings` `{cutoff_time, timezone, version}` |
| Nouvelle commande | `GET /shops/{s}/clients?type=b2c|b2b`, `GET /shops/{s}/products/available?include=portions&date=` | `POST /client-orders` `{id_shop, id_accepting_employee, id_client, pick_up_datetime, comment, po_hash, products[]}` |

## Le code (03/12/2026)

- **Serveur** : `panel/src/preparation_tfb.php` (routes `/dashboard/preparation/*`, relayées par
  `shared/public/api/index.php`). Lectures : `GET /dashboard/preparation/{jour, clients, produits, commande}` et
  `GET …/document?type=production|fiche|fiches|tournee|bureau`. Écritures :
  `POST /dashboard/preparation/{statut, creer, modifier, client, bon, supprimer, reglages}`.
- **Écran** : `panel/public/dashboard/preparation.js` et `preparation.css` (`window.DashPrepa`, mise en page `.cai-*` de
  la Caisse), monté par `commandes.js` dans sa vue `preparation`.
- **Banc** : `panel/docs/maquettes/clients-panel/banc/preparation_sim.php` (douze commandes FICTIVES par jour, les noms
  des produits du réseau ; les conflits d'état et de version, la commande payée, le webshop ; les écritures sont notées
  dans `banc-preparation-ecrit.json` du dossier temporaire ; `GET /banc/preparation-raz` remet à zéro).
- **Captures** : `capturer-code.cjs` → `code-1-preparation.png` … `code-12-heure-enregistree.png` (le vrai dashboard, la
  vue Préparation branchée sur le banc avec le compte du magasin, le reste lu en production, en lecture seule ; la liste
  des commandes du magasin n'est pas lue) : la préparation du jour, toutes les commandes, le détail, une commande
  commencée, changer de client, supprimer (la question, puis fait), une nouvelle commande saisie puis créée, une
  commande modifiée, l'heure limite ; `doc-fiche-de-production.png` et `doc-fiche-de-preparation.png`, la première page
  des deux documents composés.
- **Tests** : `php panel/bin/tests_preparation.php`.
