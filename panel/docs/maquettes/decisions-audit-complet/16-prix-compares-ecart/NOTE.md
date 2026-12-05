# 16 · Concurrence › Prix comparés : un écart invraisemblable

**Codé le 05/12/2026 : l'écart recalculé au cockpit dans le bon sens, puis la décision** (Sam : « 16. ok »). Le serveur :
`CNQ_ECART_DOUTEUX`, `cnqEcart`, `cnqMoyenne` (`panel/src/concurrents_tfb.php:521`, `:528`, `:536`) ; dans
`ep_concurrents_prix` (`:540`), l'écart du produit (`:574`) et celui de chaque concurrent du détail (`:576`), `aVerifier`,
et `kpi.ecartMoyen`, `kpi.aVerifier`, `kpi.ecartMoyenSur`, `seuil` (`:591`) ; `gap_*` et `avg_gap_percent` de TF Buddy ne
sont plus lus. L'écran : `ecartCl`, `moyennes` (`panel/public/dashboard/concurrents.js:185`, `:187`), la cellule et la
légende dans `rendPrix` (`:210`, `:216`) ; `.cnq-moy .v` (`concurrents.css:51`). Le banc rend l'écart dans le sens réel de
TF Buddy (`bancCnqGap`, `panel/docs/maquettes/clients-panel/banc/concurrents_sim.php:19`) ; `GET
/banc/concurrents-raz?tarte=1` y ajoute la « Tarte au riz ». Tests : `panel/bin/tests_concurrents.php` (122 ok, « L'écart
recalculé au cockpit… », `:296`). Captures au banc, rien de réécrit (`ETAPE=code` de `capturer.cjs`) : `code.png` (le
cadrage d'`apres.png`, les mêmes chiffres : + 83,8 % · + 9,9 % sans les 3 écarts à vérifier), `code-detail.png` (la
tarte ouverte : + 480,0 % en gris face à la part, + 5,5 % face à la tarte entière).

**Le sens, lu en réel le 05/12/2026** (la session principale, les quatre magasins, 173 produits, par le cockpit en
ligne). TF Buddy rend `gap_vs_min_amount` = le moins cher − mon prix et `gap_vs_min_percent` = (le moins cher − mon
prix) ÷ mon prix : **positif = le magasin est MOINS cher**, comme le dit son panel (2,90 € face à 4,10 € : +1,20 € et
+41,4 % ; 5,10 € face à 4,99 € : −0,11 € et −2,2 %). Le détail par concurrent (`gap_amount`, `gap_percent`) suit le même
sens (les 493 lignes à prix, toutes). L'écran en ligne le lisait à l'envers : le bordeaux et les filtres « Plus cher / Moins cher »
étaient inversés. `avg_gap_percent` n'est pas la moyenne simple des écarts des produits (−10,0 rendu pour −18,1 calculé
au magasin 2) : sa formule n'est pas connue, il n'est plus lu.

**Ce qui est codé.**

- L'écart : (mon prix − le moins cher) ÷ le moins cher, 1 décimale, et en euros mon prix − le moins cher ; positif =
  plus cher. 2,90 € face à 4,10 € : −29,3 % (moins cher) ; 5,10 € face à 4,99 € : +2,2 %. Le détail : (mon prix − son
  prix) ÷ son prix. Le tri, le bordeaux (plus de 10 % au-dessus) et les filtres suivent ce chiffre.
- Sans mon prix (`missing_my_price_source`, absent ou 0 €) ou sans le moins cher (absent, **ou 0 €**) : pas d'écart,
  « — », hors des moyennes et rangé après les autres.
- « À vérifier » : l'écart arrondi, celui qu'on lit, au-delà de ±50 % (50,0 % juste : non). Gris, « unité à vérifier »
  sous le pourcentage ; au détail, gris sans texte.
- Les moyennes : celle des écarts des produits, puis la même sans ceux à vérifier. « En moyenne face au moins cher :
  + X % · + Y % sans les N écarts à vérifier. » (un seul : « sans l'écart à vérifier » ; aucun : une seule moyenne ;
  tous : « — »). Sans « selon TF Buddy ».
- La légende : « Prix calculés par TF Buddy sur les relevés… » (les prix, plus l'écart) « … ; en gris, plus de 50 %
  d'écart. »

**Sur la lecture réelle, la règle donne** (recalcul hors ligne sur les 173 produits lus) : 161 écarts, 37 à vérifier
(jusqu'à +630,8 %) ; la moyenne par magasin passe de +47,9 / +178,2 / +60,0 / +142,7 % à +9,2 / +8,0 / +9,1 / +12,0 %
sans eux. **12 produits ont un « moins cher » à 0,00 €** (magasins 2 et 3, un relevé sans prix) : ils n'ont pas d'écart.

---

*Ce qui suit est la note d'avant le code (la proposition et ses doutes) ; « selon TF Buddy » et la lecture de
`gap_vs_min_percent` n'ont plus cours.*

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

- **Tranché le 05/12/2026 (voir en tête) : l'API suit le panel, l'écran était à l'envers.** La note d'alors : le sens de
  l'écart de TF Buddy n'est pas vérifié. L'écran et le banc supposent : écart = (mon prix − le moins cher)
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
