# 15 · Vendre › Analyse : le CA HT de TF Buddy (`sales_net`)

**Décision de Sam.** `| 15 | 5 | A1, le CA HT de TF Buddy (`sales_net`) dans l'Analyse | oui |`

**Aujourd'hui** (`avant.png`). L'Analyse estime le CA HT de chaque produit par le prix du catalogue : CA TTC × prix HT ÷
prix TTC (`daMarge`, `panel/src/dashboard_analyse.php:35`, et sa copie à l'écran `margeDe`,
`panel/public/dashboard/analyse.js:200`, appelée `:228`). La marge réalisée, le food cost et « connue sur N % du CA » en
sortent. Pourtant `GET /shops/{s}/statistics/sales/product-category-groups`, déjà lu pour chaque tranche, rend le CA HT
de chaque ligne (`sales_net`) ; `apCondense` (`consultant/src/analyse_produits.php:64`) ne le garde pas. À l'audit, un
jour réel : 12 361,99 € estimés contre 12 331,87 € de `sales_net` (0,24 %). Rapports › Ventes et marge, lui, prend déjà
`sales_net` (`rptMargeDe`, `panel/src/rapports_tfb.php:907`) : les deux pages ne disent pas le même CA HT.

**Proposé** (`apres.png`, octobre 2026, magasin de démo fictif). Aucun mot ne change ; les chiffres suivent :
- le CA HT d'un produit est la somme des `sales_net` de ses lignes sur la période ; l'estimation seulement si une
  tranche n'en a pas (une tranche gardée avant, une réponse sans le champ) ;
- le coût matière ne change pas (pièces × coût de la recette) ; la marge = CA HT − coût ; le food cost = coût ÷ CA HT ;
- ici 9 produits sur 37 ont une remise fictive : le CA HT passe de 57 887 € à 57 470 € (−0,7 %), la marge de 37,2 k€ à
  36,8 k€ (64,8 % → 64,5 % du CA HT), le food cost de 35,2 % à 35,5 %. `sales_net` est net des remises : un produit
  remisé perd de la marge, ce que l'estimation cachait.
- La règle « portion » (prix moyen encaissé à plus de 15 % du prix de la pièce : CA HT × taux de la recette) reste, sur
  ce CA HT.

**À coder.**
- `consultant/src/analyse_produits.php` : `apCondense` (`:64`) garde l'index 5, Σ `sales_net` du produit (null si une
  ligne ne l'a pas) ; `apTranches2` (`:145`) : avec `$avecStatut`, une tranche gardée sans cet index se relit une fois
  (`ms` passe à 2, comme la relecture de la part 5, B1), gardée telle quelle si TF Buddy ne répond pas.
- `panel/src/dashboard_analyse.php` : `ep_dashboard_analyse_periode` (`:137`) rend `caHtTfb` par produit (la somme de
  l'index 5 sur les tranches, null si une tranche vendue ne l'a pas) ; `daMarge` (`:35`) prend un `?float $caHtTfb`
  facultatif, qui remplace l'estimation ; `ep_dashboard_analyse_mois` (`:355`, la colonne CA HT des mois d'un produit)
  et `daProduits` (`:451`, le PDF « Ventes par produit ») le lui passent.
- `panel/public/dashboard/analyse.js` : `margeDe(q, ca, ttc, ht, cout, caHtTfb)` et son appel (`:228`) ; les deux
  remplacements sont écrits dans `capturer.cjs` (`proposer`).
- TF Buddy : la même lecture qu'aujourd'hui (`product-category-groups`, une par tranche, compte du cockpit), un champ de
  plus gardé dans la tranche déjà gardée (`apB…`). Aucune écriture.

**Tests.** `panel/bin/tests_analyse.php` : `daMarge` avec `caHtTfb` (pièces et portion, coût manquant ou incomplet :
pas de marge, le CA HT reste celui de TF Buddy) ; `apCondense` avec et sans `sales_net` ; `daProduits` (les totaux
s'additionnent) ; une tranche gardée sans l'index 5 se relit une fois. À l'écran : `capturer.cjs`.

**Incertain.**
- **La TVA de `sales_net`.** TF Buddy écrit la TVA « TTC × taux » (part 3, B2 ; « À dire à TF Buddy ») : si `sales_net`
  = TTC − TTC × taux, il est trop bas de 0,36 % à 6 % et de 4,4 % à 21 % (les boissons). L'écart de l'audit (−0,24 %) ne
  tranche pas entre remise et TVA. À vérifier sur une ligne réelle sans remise : `sales_net` = `sales_value` ÷ 1,06 ou
  × 0,94 ? Dans le second cas, corriger comme `phPartTfb`, ou attendre TF Buddy.
- Ailleurs, le CA HT reste estimé : la page Marketing du dashboard (`panel/src/dashboard_marketing.php:166`, `daMarge`
  sans le champ) et l'onglet Développement des Produits (`ep_analyse_developpement_magasin`,
  `consultant/src/analyse_produits.php:526`). La décision ne vise que l'Analyse ; les y passer est un `caHtTfb` de plus
  chacun. À trancher.
- La première ouverture après le déploiement relit les tranches gardées (une lecture par tranche, comme à la part 5, B1).
- Les images : le banc ne sert pas l'Analyse ; le vrai dashboard est ouvert sur le site assemblé devant l'API fictive des
  vidéos. `caHtTfb` y est ajouté par `capturer.cjs` (l'estimation moins une remise fictive) ; l'après sert `analyse.js`
  modifié à la page. Le dépôt n'est pas touché.
