# Produits : module 4 du transfert de TF Buddy

**Statut : codé** (03/12/2026, « fais tout » : les réponses recommandées, sans attente ; pas de maquette à part, les
captures du code en tiennent lieu).

Le plan validé le 03/12/2026 (`../rail-transfert-tfb/LISEZMOI.md`) donne à la page **Vendre › Produits** les écrans du
menu Produits du panel TF Buddy (dépôt ThaiZu/tfb-panel). L'onglet **Développement** reste la page du dashboard ; cinq
onglets la rejoignent :

| Onglet | Repris de TF Buddy | Ce qu'on y fait |
|---|---|---|
| **Tarifs** | Produits › Prix (`price/manage`) | chaque produit en vente, par catégorie : le prix TTC (un clic le change, produit ou portion), le maximum du réseau, le coût (élément par élément dans une fenêtre), le coefficient face à celui de la catégorie, le prix conseillé, la marge, l'état en caisse ; filtres Sans prix, Sous le coefficient, Marge négative, Coût à compléter, Pas en caisse ; la liste des prix en PDF (FR, NL, EN) |
| **En caisse** | Produits › Diagnostic de vente | ce que la caisse peut vendre aujourd'hui ; pour les autres, ce qui manque (pas de prix, pas de période en cours, plus de stock, stock jamais compté…) ; le détail : chaque contrôle, oui ou non, et qui le règle (le magasin ou le réseau) ; « Changer le prix », « Compter le stock » |
| **Périodes** | Produits › Périodes de disponibilité | les gammes du réseau : toute l'année, chaque année du … au …, ou une fois ; celles en cours ; combien de produits du magasin chacune ouvre ; leur PDF |
| **Stock** | Produits › Stock | le stock des produits finis (en stock, réservé, disponible, premier comptage) ; « compter » : le nombre compté, confirmé ; les Mouvements d'une période (entrées, sorties, type) et leur export CSV |
| **Pertes** | Preuves › Pertes | ce qui a été jeté (ce mois, le mois dernier, 7 jours ou deux dates) : le résumé (ventes perdues HT, part du chiffre d'affaires, coût des recettes, raison la plus fréquente), par catégorie puis par produit (jetés, vendus, jetés / vendus, raison) ; les deux PDF de TF Buddy |

Écrans sobres : pas de badge, la couleur du texte dit l'état (vert : au-dessus du coefficient, vendable ; ocre : à
70 % au moins, coût à compléter ; bordeaux : sous le coefficient, sans prix, pas en caisse, marge négative).

## Tranché (03/12/2026, « fais tout »)

1. **Le prix se change au dashboard**, produit par produit et portion par portion. Un prix au-dessus du maximum du
   réseau est refusé, le maximum dit (le panel le ramenait au maximum sans le dire). Une promotion en cours bloque le
   changement : TF Buddy le refuse, l'écran le dit et relit.
2. **En caisse, Périodes et Pertes se lisent seulement** : TF Buddy ne donne pas au magasin d'interrupteur de vente (la
   vente s'ouvre magasin par magasin au réseau), les périodes se règlent au réseau, une perte se déclare à la
   production ou à la caisse.
3. **Le stock se compte au dashboard** : le nombre compté, pas un ajout, avec la case « c'est le nombre compté » ;
   seulement pour un produit à la pièce. L'écran envoie ce qu'il a lu (stock, premier comptage, dernier mouvement) et
   une clé unique : si une vente ou une production a fait bouger le stock entre-temps, TF Buddy refuse et la liste se relit.
4. **Pas de nombre au rail.**
5. **Rien au téléphone** : sur un téléphone, Produits reste la page Développement.

## Ce que chaque écran lit et écrit dans TF Buddy

Tout passe par l'API de TF Buddy, jamais par la base. Les routes viennent du panel (`controllers/Product/
PriceController.php`, `SaleDiagnosticController.php`, `AvailabilityPeriodController.php`, `StockController.php`,
`Evidence/WasteController.php`), confirmées par `test.tfbuddy.com/docs/openapi.json` et lues en production le 03/12/2026.

| Écran | Lectures | Écritures |
|---|---|---|
| Tarifs | `GET /shops/{s}/products/available?include=availability_periods,portions,economics&date=`, `GET /product-categories/used`, `GET /shops/{s}/products/{id}/cost-breakdown` ; PDF `GET /shops/{s}/products/price-list/document` | `PATCH /shops/{s}/products/{id}/price` `{id_product, portion_price}` ; `PATCH /shops/{s}/product-portions/{id}/price` `{price}` |
| En caisse | `GET /shops/{s}/products/sale-diagnostics`, `GET /shops/{s}/products/{id}/sale-diagnostics` | — |
| Périodes | `GET /product-availability-periods` ; PDF par période | — |
| Stock | `GET /panel/shops/{s}/inventory`, `GET /panel/shops/{s}/inventory/movements` (et son export CSV) | `POST /panel/shops/{s}/inventory/{id}` `{in_stock, expected_in_stock, expected_initialized_at, expected_movement_id, idempotency_key}` |
| Pertes | `GET /shops/{s}/products/waste?date_from=&date_to=` ; PDF `waste-evidence/general|full/pdf` | — |

En caisse et Stock ne répondent qu'au compte TF Buddy du magasin ; toute écriture l'exige (TF Buddy l'inscrit au nom de
la personne connectée).

**Sécurité, signalé à Sam le 03/12/2026** : la réponse de `GET /shops/{s}/products/waste` contient la fiche complète du
magasin, avec le mot de passe de sa boîte mail et ses coordonnées bancaires, en clair. Le cockpit ne garde que les
chiffres des pertes (`pdtPertes`) : la fiche ne sort jamais du serveur (test dans `tests_produits.php`). À corriger chez
TF Buddy.

## Ce que les données réelles du magasin 3 montrent (03/12/2026)

11 produits en vente sans prix (les bouteilles 50 cl à 0,00 €) ; le Spaghetti Bolognaise à 12,90 € pour un maximum du
réseau à 9,90 € ; deux soupes à marge négative ; la période « Avril-Septembre » de la Glace va du 01/04 au 31/03, soit
toute l'année.

## Le code (03/12/2026)

- **Serveur** : `panel/src/produits_tfb.php` (routes `/dashboard/produits/*`, relayées par `shared/public/api/index.php`).
  Lectures : `GET /dashboard/produits/{tarifs, cout, caisse, caisse-detail, periodes, stock, mouvements, pertes}` et
  `GET …/document` (`type=tarifs|periode|pertes|pertes-detail|mouvements` : le PDF, ou le CSV, de TF Buddy, tel quel).
  Écritures : `POST /dashboard/produits/{prix, portion, stock}`. Le serveur relit avant d'écrire : le produit en vente
  dans le magasin, son maximum, la portion de ce produit, le produit dans le stock et à la pièce.
- **Écran** : `panel/public/dashboard/produits.js` et `produits.css` (`window.DashProduits`, mise en page `.cai-*` de la
  Caisse), monté par `dashboard.js` (`?vue=produits&pr=tarifs|caisse|periodes|stock|pertes` ; sans `pr`, Développement).
- **Banc** : `panel/docs/maquettes/clients-panel/banc/produits_sim.php` et `produits-gosselies.json` (les 45 produits,
  15 périodes et les pertes de novembre du magasin 3, sans aucun secret ; le stock et les mouvements sont fictifs ; le
  Club refuse un prix pour cause de promotion ; le comptage vérifie ce que l'écran a lu ; les écritures sont notées dans
  `banc-produits-ecrit.json` du dossier temporaire ; `GET /banc/produits-raz` remet à zéro).
- **Captures** : `capturer-code.cjs` → `code-1-tarifs.png` … `code-16-developpement.png` (le vrai dashboard, Produits
  branchés sur le banc avec le compte du magasin, Développement lu en production, en lecture seule) : les tarifs, un prix
  saisi puis changé, un prix au-dessus du maximum refusé, le coût du croissant, les produits sous le coefficient, En
  caisse et le détail d'un produit, les périodes en cours et toutes, le stock, un comptage et son résultat, les
  mouvements, les pertes de novembre, Développement sous la même rangée d'onglets.
- **Tests** : `php panel/bin/tests_produits.php`.
