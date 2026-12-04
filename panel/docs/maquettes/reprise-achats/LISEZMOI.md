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
  commandée borne, sinon la ligne ne pourrait pas être réclamée (écart voulu, confirmé le 04/12/2026 : `../trois-decisions/`).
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

## Lot 4 — le confort (04/12/2026)

Captures `lot4-avant-*.png` et `lot4-apres-*.png`, au banc (données fictives) : `capturer-lot4.cjs avant|apres`, ports
8541 (site) et 8542 (banc). Tests : `php panel/bin/tests_achats.php` (152), `php panel/bin/tests_barre.php` (57).
Les pastilles `rc-st` et le cookie de `charger`, laissés plus haut, sont faits ici.

### Fait

- **§24, Matières** (`1`, `1b`) : le filtre de source (Centrale, Libre) dans la barre, à côté du fournisseur ; le n° de
  la matière avec le SKU sous son nom, cherché aussi ; ses allergènes en gris dessous (`allergens` de `/shops/{s}/materials`).
- **§25, Tarifs** (`2`) : le prix à l'unité sous le prix de l'emballage, la TVA sous l'emballage.
- **§19, le changement de prix** (`2b`, `2c`) : « Ouvrir Matières » d'une notification « nouveaux prix » mène à Tarifs, au
  fournisseur du lot, avec en tête le changement : produit, matière, emballage, ancien et nouveau prix HT, variation (hausse
  en bordeaux, baisse en vert), dès le ; « J'ai pris connaissance » (confirmé, `POST /price-change-batches/{b}/read`, au nom
  de l'employé du jeton), puis « Pris connaissance le … ». Le lot n'est lu que s'il est annoncé par une notification du
  magasin (à lire ou lue) : la lecture de TF Buddy est publique et verrouille un lot ouvert ; puis son `shop_id` est contrôlé.
- **§20, les contacts** (`3`, `3b`, `3c`) : « gérer les contacts » (ou « + ajouter un contact ») dans Fournisseurs ouvre
  la liste : ajouter, modifier, retirer ; nom, téléphone et e-mail demandés (comme TF Buddy), la langue (fr, nl, en, pl), une
  note. TF Buddy ne contrôle ni le magasin ni le fournisseur d'un contact (`material-supplier-contacts/{id}`) : il est relu
  avant toute écriture, et `id`, `id_shop`, `id_supplier` ne partent jamais.
- **§30** (`4b`) : la fenêtre d'envoi par e-mail montre le téléphone du contact et « + ajouter un contact » (elle y revient,
  le nouveau contact choisi) au lieu de renvoyer au panel TF Buddy ; `MANUAL_DELIVERY_UNIT_NOT_SUPPORTED` est dit en
  français ; la livraison libre enregistrée dit ses lignes et ses fournisseurs.
- **§22, §28, Nouvelle commande** (`5`) : 1 à 90 jours, 50 à 300 % des ventes (par pas de 5) ; un fournisseur au stock
  limité (`supplier_stock_mode` LIMITED) : « N colis disponibles » en gris, le stepper et la proposition s'y arrêtent, le
  serveur refuse au-delà ; un produit qu'il ne propose plus (`supplier_product_active` faux) : dit en ocre, pas bloqué
  (comme le panel).
- **§29, l'inventaire saisi** (`6`, `6b`) : chercher une matière dans toutes les catégories (sa catégorie dessous) ;
  « + 1 colis de … » ajoute la taille du colis de la matière (`/materials/pack-options`) au compté.
- **Réclamations** (`7`) : les états de l'historique en couleur du texte, sans pastille (`.rc-st`) ; `charger` de
  `dashboard.js` rafraîchit le cookie du jeton (`DashTfb.entetes`) avant de lire `reclamation-refs`.

### Pas fait, et pourquoi

- **§21, la demande d'achat sur tous les fournisseurs** : un écran de plus, doublon de Nouvelle commande, qui garde déjà
  une demande d'achat par fournisseur.
- **§23, changer le prix d'un emballage** : `PATCH /material-packagings/{p}/price` n'est pas dans l'API de TF Buddy
  (seule une vue du panel l'appelle).
- **§25, la vue de tous les fournisseurs et le graphique** : le tableau « évolution » le dit déjà ; un graphique n'y
  ajouterait rien.
- **§26, la proforma** : le panel définit l'appel mais ne montre jamais le bouton, et l'adresse de TF Buddy expire en une
  minute (bogue connu).
- **§27, la commande éclatée** : ce serait un badge ; la colonne Livraison et « En route » disent déjà l'état.
- **§28, une date libre** : le panel aussi se limite aux jours de livraison du fournisseur. Les quantités à 0 :
  « + ajouter une matière » les montre déjà.
- **§29, le PDF automatique de l'inventaire** : Historique le donne.
- **§30, l'aperçu des palettes** : un écran de plus pour rien au quotidien.
- **E8** : des défauts du panel TF Buddy (route de l'historique des demandes, jeton de connexion, assignPack) ; le
  dashboard n'a pas d'équivalent.
- **Les pièces PDF et DOC d'une réclamation produit**, **le plafond de quantité d'une réclamation** : écartés (flux photo
  partagé avec le téléphone ; question posée à Sam).

### Fichiers hors du domaine

- `panel/src/barre_tfb.php` : une notification de changement de prix porte le n° du lot (`aller.lot`) ; test dans
  `panel/bin/tests_barre.php`.
- `panel/public/dashboard/dashboard.css` : `.rc-st` en couleur du texte seule.
- `panel/docs/maquettes/clients-panel/banc/achats_sim.php` : allergènes, contacts gardés (et un leurre d'un autre
  magasin), lots 12 et 13 (leurre), `/materials/pack-options`, stock limité et produit inactif chez SLFood.
