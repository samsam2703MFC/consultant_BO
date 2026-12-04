# Reprise de l'audit D — Achats et Réclamations (04/12/2026)

Le rapport est `panel/docs/audit-reprise-2026-12-04/D-matieres-achats.md`. Ce dossier en garde les captures :
`avant-*.png` (le code d'avant), `apres-*.png` (le code repris). Toutes les captures viennent du banc, avec des données
fictives (`docs/maquettes/clients-panel/banc/`, `achats_sim.php`). On les refait avec `node capturer.cjs avant|apres`
(site assemblé sur 8341, banc sur 8342).

Tout est lu et écrit dans TF Buddy, jamais en SQL. Rien n'est gardé au cockpit.

Une écriture se fait avec le compte TF Buddy du magasin seul, et le bon : `achBonMagasin` passe avant chaque action de
`ACH_QUOI`.

Une écriture sans réponse est « incertaine » et n'est pas rejouée. L'écran dit « issue incertaine, relisez », vide le
formulaire et relit.

## Fait

| § | Ce qui change | Captures |
|---|---|---|
| 1 (E2, LISEZMOI E7) | Réclamer un produit propose les commandes LIVRÉES du magasin. « Réclamer » depuis Reçues ouvre la livraison demandée. Si elle est introuvable, c'est dit. On ne retombe plus sur la première (`\|\| L[0]` retiré). | 8 |
| 2 (E1, LISEZMOI E5) | Le port est lu dans les paliers de TF Buddy (`min_order_value`, `max_order_value`, `fee_amount`, `freight_cost`) : il est montré dans Fournisseurs et dans Nouvelle commande. | 1, 6 |
| 3 (E3, LISEZMOI E6) | L'inventaire au scanner envoie les lignes par code de `verify-codes`, et rien d'autre. Saisir et Scanner sont deux modes séparés. | 12, 12b |
| 4 | Les commandes complémentaires du fournisseur : la liste, le PDF et Archiver (la commande est relue avant). | 2 |
| 5, 6 | Le suivi d'une commande intégrée : statut, dates, motif, changements, transport, documents, CMR. | 2b |
| 7 | À la réception, le prix du colis se modifie. Le prix géré par le réseau est imposé (« prix du réseau »). | 4 |
| 8 | Après la réception, le recalcul des coûts et les produits exclus sont dits. | 5 |
| 9 (E5) | Livraison libre, ligne par ligne : matière, fournisseur, date, colis, taille, unité, prix, commentaire. | 3 |
| 10 | Nouveau fournisseur libre : recherche par n° de TVA (VIES), puis création. | 3b |
| 11 | Reçues : filtre par matière ; « N de plus » remplace la coupe à 120. | 7, 7b |
| 12 (E4) | Inventaire manuel : une matière non comptée passe à 0, comme au panel, et le résumé le dit en bordeaux. Les matières hors stock sont ajoutées. | 11, 12b |
| 13 | Modifier le dernier inventaire au scanner (PATCH, `override_inventory`). Un inventaire plus ancien est refusé (409), un manuel aussi (422). | 13 |
| 14 | Un code scanné se retire (×) avant `verify-codes`. | 12 |
| 15 | Une commande sous le minimum n'est pas passée : elle peut rester en demande d'achat (422 « Sous le minimum »). | 6 |
| 16 | Le détail d'une réclamation : clé, quantité acceptée, compensation, action, résolution, pièces jointes. Les pièces s'ouvrent par `/dashboard/achats/piece` (liste blanche, jamais l'adresse). Il y a un filtre par fournisseur. | 9 |
| 17 | La quantité réclamée est plafonnée côté serveur, dans l'unité de la ligne livrée (`id_unit`, comme tfb-panel). | 8 |
| 18 | Hors produit : 2 photos au plus, texte facultatif, livraison LIVRÉE du fournisseur choisi. Si des pièces ne sont pas passées, « Renvoyer les photos » relit la réclamation et renvoie. | 10 |
| E6 | « Archiver » et « suivi » sont proposés seulement pour une commande intégrée, et le serveur refuse les autres (422). | 2 |
| E7 | Minimum/jour : le corps porte `id_material`. | — |
| (consigne) | `ep_fournisseurs_reclamations` lit les noms des magasins par l'API (`/consultant/shops`), et plus en SQL (`rcNomsDesMagasins`). | — |

## Pas fait, et pourquoi

- **§17, les pièces PDF et DOC d'une réclamation produit.** Le formulaire du dashboard reste celui des photos (flux
  existant de `reclamations_magasin.php`). Ajouter les documents demande de changer ce flux partagé avec le téléphone.
- **Plafond quand rien n'est livré sur la ligne.** tfb-panel borne au livré. Ici, si le livré est 0, la quantité
  commandée borne, sinon la ligne ne pourrait pas être réclamée (écart voulu, à confirmer).
- **Les pastilles `rc-st` de l'historique des réclamations restent.** Le bloc de `dashboard.js` est touché au minimum.
- **`charger` de `dashboard.js` (ligne ~219) n'est pas changé.** Il lit `reclamation-refs` sans rafraîchir le cookie du
  jeton, donc des références peuvent être lues sans le compte du magasin. C'est hors du bloc confié.
- **§19 à 23 et E8 ne sont pas dans cette reprise.** E8 est côté panel TF Buddy.

## Fichiers hors du domaine

- `panel/docs/maquettes/clients-panel/banc/banc.php` (le banc commun) :
  - les pièces d'une réclamation passent par `achats_sim.php`, avec la forme réelle `inserted_id.uploaded` ;
  - les doublures `rcPhotoEnregistrer` et `rcAnnexer` sont retirées : le vrai code du cockpit tourne au banc ;
  - `PanelApi::post` est ajouté.
- `consultant/bin/tests_reclamations.php` : son double reçoit la livraison `/deliveries/33?include=products`. La
  réclamation lit maintenant la ligne livrée.
