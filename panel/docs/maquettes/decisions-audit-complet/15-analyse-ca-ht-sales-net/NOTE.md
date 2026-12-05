# 15 · Vendre › Analyse : le CA HT de TF Buddy (`sales_net`)

**Codé le 05/12/2026 : variante B, le CA HT d'une ligne = `sales_value` ÷ (1 + la TVA du produit), jamais `sales_net`**
(`shared/src/tva_ligne.php:51` `tvaCaHtLigne`, `:31` `tvaTauxLigne` ; l'Analyse : `consultant/src/analyse_produits.php:73`
`apCondense`, `:104` `apTauxLus`, `:181` `apTranches2`, `panel/src/dashboard_analyse.php:39` `daMarge`, `:63` `daTaux`,
`panel/public/dashboard/analyse.js:202` `margeDe` ; Rapports : `panel/src/rapports_tfb.php:505` `rptCaHtLigne`, `:947`
`rptMargeDe`, `:520` `rptMatiereDe`).

**Décision de Sam du 05/12/2026 devant la planche : « 15 B ».** Pas la variante de la planche (prendre `sales_net`), après
la lecture réelle que l'« Incertain » demandait.

**La lecture réelle** (05/12/2026, Gosselies, 3 jours, 137 lignes de `statistics/sales/product-category-groups`) : 115
lignes ont `sales_net` = `sales_value` × 0,94 au lieu de ÷ 1,06. TF Buddy écrit donc aussi ce hors TVA « TTC × taux » :
trop bas de 0,36 % à 6 %, de 4,4 % à 21 %. `sales_net` n'est pas un CA HT.

**La règle codée (B).**
- CA HT d'une ligne = `sales_value` (le TTC encaissé) ÷ (1 + taux de TVA du produit). `total_cost` est déjà hors TVA : il
  ne change pas.
- Le taux, dans l'ordre : celui que le cockpit connaît pour le produit (`tax_value_percent` du catalogue du magasin :
  `adPrixCatalogue` rend `tva` à l'Analyse, `phTvaProduits` à Rapports, déjà gardé 6 h) ; à défaut celui que la ligne
  laisse lire, quand `sales_net` ÷ `sales_value` tombe sur ÷ (1 + t) ou sur × (1 − t) pour un seul des taux 6, 12, 21 %
  (au centime près plus 0,1 % du TTC) ; sinon l'estimation d'avant (l'Analyse : CA TTC × prix HT ÷ prix TTC du catalogue ;
  Rapports : `sales_net`, pour que le document s'additionne).
- Une seule fonction, pure, pour les trois endroits : `tvaCaHtLigne` (`shared/src/tva_ligne.php`).
- **L'Analyse** : `apCondense` garde à l'index 5 le taux lu sur les lignes du produit (null si elles ne disent rien ou ne
  s'accordent pas) ; une tranche gardée avant se relit une fois (`ms` passe à 2, `AP_TRANCHE_V` ; gardée telle quelle si
  TF Buddy ne répond pas) ; `/dashboard/analyse/periode` rend `tva` par produit (`daTaux` : le catalogue, sinon les
  tranches) et `margeDe` le lit ; les mois d'un produit et le PDF « Ventes par produit » passent par le même `daMarge`.
- **Rapports › Ventes et marge** (l'onglet, le PDF, le CSV composé) : `rptMargeDe` prend `rptCaHtLigne`. Le total HT n'est
  donc plus celui de l'original de TF Buddy (à 6 % : + 0,36 %) : voulu. Il n'y avait pas de garde-fou sur les totaux de
  l'original dans ce document, rien à adapter ; la note du PDF dit « CA hors TVA : le TTC encaissé ÷ (1 + la TVA du
  produit) ». « Original TF Buddy » reste servi tel quel à côté.
- **L'Efficacité, % matière** : Σ `total_cost` ÷ Σ CA HT, sur ce CA HT (`rptMatiereDe`).
- Aucune route ni table nouvelle, aucune écriture vers TF Buddy ; la même lecture qu'avant, un taux de plus dans la
  tranche déjà gardée (`apB…`).

**Tests.** `php panel/bin/tests_analyse.php` (90 ok) et `php panel/bin/tests_rapports.php` (216 ok), bloc « Décision 15,
variante B » : les deux écritures de `sales_net` aux trois taux, les lignes qui ne disent rien, le taux du catalogue
avant celui de la ligne, `apCondense` et `apTauxLus`, la relecture unique d'une tranche, `daMarge` et `daProduits`, la
route de la période (`tva` 6, 21, null), `rptMargeDe` (395,00 € là où `sales_net` donnait 388,03 €), le même CA HT qu'à
l'Analyse, le % matière (27,5 % au lieu de 27,9 %), le coût inchangé, le document qui s'additionne.

**Les images du code** (`ETAPE=code … capturer.cjs`, données fictives, rien ne sort de 127.0.0.1).
- `code-resume.png`, `code-tous.png`, `code.png` : les cadres de l'après, octobre 2026 au magasin de démo, `analyse.js`
  du dépôt. Total CA HT : 57 875,61 € = Σ TTC ÷ 1,06, à 11 € de l'« avant » (57 887 €, l'estimation par des prix HT
  arrondis au centime) et non les 57 470 € de `apres.png` (variante A, non retenue). À l'Analyse, B bouge peu un
  catalogue cohérent ; il sert là où le prix du catalogue manque ou ne suit pas le taux.
- `code-ventes-marge.png` : Rapports › Ventes et marge au banc, du 01/12 au 05/12/2026 ; le TF Buddy simulé écrit
  maintenant `sales_net` « TTC × taux » sur 26 lignes sur 34 (`rapports_sim.php`), boissons froides à 21 %. CA HT :
  6 297,60 €, là où Σ `sales_net` donnait 6 275,09 € (+ 0,36 %). Le banc n'a pas de catalogue : le taux y vient des lignes.
- `planche.png`, `avant*.png`, `apres*.png` restent celles que Sam a vues.

**Incertain, après le code.**
- Sans taux lisible (ni catalogue, ni ligne), Rapports garde `sales_net` pour la ligne : rare (le catalogue répond, ou la
  ligne dit 6, 12 ou 21 %), mais ce CA HT-là reste trop bas.
- Un taux de 0 % ne se déduit pas d'une ligne (seuls 6, 12, 21 %) ; il se lit au catalogue.
- Un produit vendu à deux taux (sur place 12 %, à emporter 6 %) : le taux du catalogue s'applique à toute la ligne ; sans
  catalogue, des lignes qui ne s'accordent pas ne donnent pas de taux.
- La page Marketing du dashboard (`panel/src/dashboard_marketing.php`, `daMarge` sans taux) et l'onglet Développement
  des Produits gardent l'estimation par le prix du catalogue : hors de la décision, à trancher.
- La première ouverture de l'Analyse après la mise en ligne relit les tranches gardées (une lecture par tranche).
- À dire à TF Buddy : `sales_net` de `product-category-groups` est « TTC × (1 − taux) ».

---

*Ce qui suit est la proposition d'avant le code (variante A, celle de la planche), gardée pour mémoire.*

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
