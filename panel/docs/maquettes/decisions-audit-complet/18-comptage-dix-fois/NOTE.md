# 18 · Produits › Stock : un comptage dix fois plus grand que le stock attendu

**Codé le 05/12/2026 : tel que proposé, avec le seuil de 100 pièces sans stock attendu (jamais compté, 0 ou négatif),
validé par Sam (« 18 ok »).**
- La règle (`COMPTE_FOIS`, `COMPTE_SANS_REPERE`, `panel/public/dashboard/produits.js:309` ; `compteDit` `:311`) : plus de
  dix fois le stock lu, strictement ; sans repère, dès 100. Le nombre au format français, espaces insécables (`nfi`).
- La case de `pageStock` (`:340`) porte le libellé en ocre (`.cai-att`), sur deux lignes ; en dessous du seuil, « c’est
  le nombre compté » comme avant. La saisie (`saisieCompte` `:319`, appelée `:636`) : le libellé suit le nombre ; s'il
  change, la case se décoche et « Enregistrer » s'éteint.
- CSS : `panel/public/dashboard/produits.css:20`. Écart avec la maquette : pas de `flex-wrap: nowrap` — à 1440 px la
  ligne tient comme sur `apres.png` ; sur un écran étroit (1024 px) la saisie se replie comme avant, alors que `nowrap`
  poussait « Enregistrer » hors de l'écran (vu au banc).
- Serveur et TF Buddy : rien ne change (la même écriture, `confirme` toujours exigé ; rien de gardé).
- Tests : `php panel/bin/tests_produits.php` (183, dont 12 « 18 : … », `:525`) — `compteDit` et `saisieCompte` pris tels
  quels dans `produits.js` et joués par node (30 et 31 pour 3 ; 99 et 100 jamais compté, à 0, négatif ; 0,25 ; la case
  qui se décoche) ; le serveur refuse toujours sans `confirme`. Captures du code au banc, mêmes cadrages : `code.png`
  (en stock : 3, 99999999), `code-jamais.png` (jamais compté, 250) —
  `ETAPE=code node …/18-comptage-dix-fois/capturer.cjs` (y compris un stock attendu de 0 : « 100, pour un stock attendu
  de 0 ») ; aucune écriture.
- Reste incertain : les trois derniers points ci-dessous (une pièce entamée à 0,25 ; le serveur accepte toujours
  99 999 999 une fois la case cochée ; un stock négatif s'écrit « -2 », avec le signe de `toLocaleString`).

**Décision de Sam.** `| 18 | 5 | reste d'A3, comptage dix fois le stock attendu | oui : la case dit le nombre et l'écart |`

**Aujourd'hui** (`avant.png`). Vendre › Produits › Stock, « compter » : `pageStock` (`panel/public/dashboard/produits.js`)
ouvre le champ rempli avec le stock lu, une case « c'est le nombre compté » et « Enregistrer », éteint tant que la case
n'est pas cochée. Le libellé est le même pour 4 comme pour 99999999 (en stock : 3). Le serveur (`produits_tfb.php`, cas
`stock`) exige `confirme` et jusqu'à 8 chiffres, rien sur l'ordre de grandeur.

**Proposé** (`apres.png`, le même produit, le même nombre tapé).

- Règle : le stock attendu est celui que l'écran a lu (« En stock », `in_stock` de TF Buddy). S'il est plus grand que 0 et
  que le nombre tapé dépasse **dix fois** ce stock (strictement : 30 pour 3 ne change rien, 31 oui), le libellé de la case
  devient : **« 99 999 999, soit plus de dix fois le stock attendu (3) »**. Le nombre au format français, espaces
  insécables ; en ocre, la couleur de « à vérifier » déjà à l'écran (`.cai-att`, celle de « jamais compté ») ; sur deux
  lignes, pour que la ligne du tableau garde sa hauteur.
- En dessous de dix fois : la case d'aujourd'hui, « c'est le nombre compté ».
- Le libellé suit la saisie ; s'il change après que la case a été cochée, elle se décoche (elle confirme le nombre écrit).
- **Stock attendu à 0, négatif, ou produit jamais compté** (`apres-jamais.png`) : pas de « dix fois » possible. Règle
  proposée : la case dit le nombre **dès 100 pièces**, sans parler d'écart : « 250, pour un produit jamais compté »,
  « 250, pour un stock attendu de 0 ». En dessous de 100, la case d'aujourd'hui. À confirmer par Sam (le seuil de 100
  est un choix : il laisse passer un premier comptage ordinaire et arrête une faute de frappe).

**À coder.**

- `panel/public/dashboard/produits.js` : une fonction du libellé (`compteDit(s, val)`, deux constantes : 10 et 100, un
  format de nombre à espaces insécables : `nf` de ce fichier remet des espaces ordinaires), le gabarit de la case dans
  `pageStock`, et la saisie de `#pdt-compte` (redessiner quand le libellé change, décocher la case). Les trois
  remplacements sont écrits dans `capturer.cjs` (`proposer`).
- `panel/public/dashboard/produits.css` : `.pdt .pdt-compte .cai-case.cai-att` (l'ocre : `.cai-case` force l'encre), la
  saisie sur une ligne quand le libellé est long.
- Serveur et TF Buddy : rien ne change. L'écriture reste `POST /panel/shops/{s}/inventory/{id}` avec le compte du
  magasin (`btqBonMagasin`), `in_stock`, `expected_in_stock`, la clé d'opération ; sans réponse : « issue incertaine »,
  jamais renvoyée. La règle est une règle d'écran : rien de nouveau n'est gardé.

**Tests.** Au banc (`produits_sim.php`, stock fictif), par Playwright, ce que `capturer.cjs` vérifie déjà sur l'écran
proposé : stock 3 → 30 et 12,5 : « c'est le nombre compté » ; 31 et 30,5 : « …, soit plus de dix fois le stock attendu
(3) » ; jamais compté → 99 : libellé d'aujourd'hui, 100 : « 100, pour un produit jamais compté » ; la case cochée puis
le nombre changé : décochée, « Enregistrer » éteint ; rien ne part tant que la case n'est pas cochée.
`panel/bin/tests_produits.php` ne change pas (le serveur ne change pas).

**Incertain.**

- Le seuil sans stock attendu (100) et ses deux libellés sont une proposition, pas une décision.
- Un stock attendu entre 0 et 1 (une pièce entamée : 0,25) rend le libellé presque toujours présent (« 12, soit plus de
  dix fois le stock attendu (0,25) ») : il dit vrai, mais il ne trie plus. Je ne sais pas si le cas existe en magasin.
- Le serveur accepte toujours 99 999 999 si la case est cochée : la décision porte sur ce que dit la case, pas sur un
  refus. Un plafond côté serveur serait une autre décision.
- Les images : le stock du banc est fictif (« Bleuet » : 3 ; « Abricot & Cerise » : jamais compté) ; rien n'est
  enregistré (la case n'est pas cochée). L'après est le vrai écran avec `produits.js` servi modifié par le script ; le
  dépôt n'est pas touché.
