# 16 · Concurrence › Prix comparés : un écart invraisemblable

**Décision de Sam.** `| 16 | 5 | A5, écart invraisemblable des Prix comparés | oui : au-delà de ±50 %, « unité à vérifier », et deux moyennes |`

**Aujourd'hui** (`avant.png`). Le tiroir « Les concurrents du magasin », onglet « Prix comparés », montre ce que TF Buddy
calcule, tel quel : `ep_concurrents_prix` (`panel/src/concurrents_tfb.php`) recopie `gap_vs_min_percent` de chaque produit
et `avg_gap_percent` ; `rendPrix` (`panel/public/dashboard/concurrents.js`) écrit l'écart (en bordeaux au-dessus de
+10 %, `ecartCl`) et la moyenne dans la ligne du haut (« · en moyenne + 83,8 % face au moins cher »). Un relevé pris dans
une autre unité (le pain au kilo : 3,10 € face à 32,00 €, −90,3 % ; la tarte entière face à la part : +480,0 %) y pèse
comme un autre.

**Proposé** (`apres.png`, les mêmes six relevés fictifs).

- Règle : un écart `|gap_vs_min_percent| > 50` est « à vérifier ». Sa cellule passe en gris (plus de bordeaux) et dit, sous
  le pourcentage, **« unité à vérifier »** (un texte, pas de badge). À 50 % juste ou en dessous : rien ne change.
- La moyenne quitte la ligne du haut. Sous le tableau, une phrase, les deux moyennes côte à côte :
  **« En moyenne face au moins cher : + 83,8 % selon TF Buddy · + 9,9 % sans les 3 écarts à vérifier. »**
  (un seul : « sans l'écart à vérifier » ; aucun écart à vérifier : « En moyenne face au moins cher : + X %. », une seule
  moyenne ; tous à vérifier : la seconde vaut « — »).
- La seconde moyenne se calcule comme la première : la moyenne des écarts des produits, sans ceux à vérifier
  (ici (21,7 + 4,0 + 4,0) / 3 = 9,9 ; celle de TF Buddy, sur les six : 83,8).
- La légende gagne six mots : « … en bordeaux, plus de 10 % au-dessus ; en gris, plus de 50 % d'écart. »
- Le détail d'un produit ouvert (une ligne par concurrent, `gap_percent`) suit la même règle : gris, sans texte de plus.

**À coder.**

- `panel/src/concurrents_tfb.php`, `ep_concurrents_prix` : une constante (`CNQ_ECART_DOUTEUX = 50`), `aVerifier` sur
  chaque produit, et dans `kpi` : `aVerifier` (leur nombre) et `ecartMoyenSur` (la moyenne des `ecartPct` des autres,
  1 décimale, `null` s'il n'en reste aucun). Le calcul reste au serveur, l'écran n'invente pas de chiffre.
- `panel/public/dashboard/concurrents.js` : `ecartCl` (gris au-delà du seuil), `rendPrix` (la cellule, la ligne du haut
  sans moyenne, la phrase des deux moyennes, la légende) ; `concurrents.css` : la valeur de la phrase à l'encre (`--ink`),
  le reste en gris (`.cnq-mu`). Les cinq remplacements sont écrits dans `capturer.cjs` (`proposer`).
- TF Buddy : rien de nouveau. Deux lectures, déjà faites : `GET /shops/{s}/benchmarks/analysis/my-products` et
  `…/my-products/competitors` (`tfaLire` : le compte du magasin d'abord, sinon ceux du cockpit). Aucune écriture, rien
  n'est gardé au cockpit.

**Tests.** `panel/bin/tests_concurrents.php`, « La comparaison des prix » : un produit à +480 % et un à −90,3 % →
`aVerifier` vrai, `kpi.aVerifier` 2, `kpi.ecartMoyenSur` = la moyenne des autres ; un écart à 50,0 % juste n'est pas à
vérifier ; tous à vérifier → `ecartMoyenSur` nul ; aucun → les deux moyennes égales, une seule dite. Au banc
(`concurrents_sim.php` a déjà le pain gris à 32,00 €) : la phrase et le gris, par Playwright.

**Incertain.**

- **Le sens de l'écart de TF Buddy n'est pas vérifié.** L'écran et le banc supposent : écart = (mon prix − le moins cher)
  / le moins cher, positif = je suis plus cher. Le panel TF Buddy dit l'inverse (`/home/user/TFB-Panel`,
  `lang/page/fr/benchmark.json` : « L'écart est calculé comme (concurrent - mon prix). Une valeur négative signifie que
  vous êtes plus cher. » ; `my_products.twig` : « Top overpriced : most negative gap_vs_min_percent »). Si l'API suit le
  panel, la colonne Écart, le bordeaux et les filtres « Plus cher / Moins cher » sont à l'envers en ligne, et le seuil de
  ±50 % ne prend pas les mêmes lignes (1,45 € face à 0,79 € : +83,5 % dans un sens, −45,5 % dans l'autre). Une lecture
  réelle de `GET /shops/3/benchmarks/analysis/my-products` tranche (le signe, et le diviseur) : à faire par la session
  principale, avant de coder.
- ±50 % prend aussi un vrai écart : le « Pain au chocolat » du banc (1,45 € face à 0,79 € en promo au supermarché,
  +83,5 %) est dit « unité à vérifier » alors que l'unité est la bonne. Le seuil est celui que Sam a donné ; le texte
  pourrait être « à vérifier » tout court si cela gêne.
- La moyenne de TF Buddy est-elle bien la moyenne simple des écarts des produits ? C'est ce que fait le banc ; le rapport
  d'audit le suppose (« ≈ +28 % sans le pain gris, +4,6 % avec »). La lecture réelle le dira aussi.
- Les images : la « Tarte au riz » à +480 % n'est pas au banc ; `capturer.cjs` l'ajoute à la réponse de
  `/dashboard/concurrents/prix` et recalcule la moyenne de TF Buddy. L'après est le vrai écran avec `concurrents.js`
  servi modifié par le script ; le dépôt n'est pas touché.
