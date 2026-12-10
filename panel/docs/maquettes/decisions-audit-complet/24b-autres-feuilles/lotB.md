# 24b · lot B — onze feuilles du dashboard au jeton (09/12/2026)

Sam, le 09/12/2026 : « oui fais les autres feuilles aussi ». Ce sont les feuilles du lot B de `NOTE.md` : `catalogue`,
`commandes`, `offres`, `clients`, `bundles`, `marketing`, `bon`, `qrcodes`, `boutique`, `analyse` et `rapports`. La méthode
est celle de la décision 24 :
- les a, les c et les b à ΔE ≤ 2 dont le jeton a le rôle sont codés ;
- les d restent dans les `permises` de la feuille, chacun avec sa raison ;
- un b à ΔE > 2 n'est pas codé : il va sur la planche, avec le jeton proposé.

Les onze feuilles sont marquées `faite => true` dans `panel/bin/couleurs_feuilles/<feuille>.php`. Le garde-fou
`tests_couleurs_feuilles.php` répond 64 ok, 0 KO.

## Ce qui est codé, feuille par feuille

On compte des déclarations changées. `changees()` de `capturer-lotB.cjs` donne la liste complète, ligne par ligne, dans
`comparaison-lotB.json` (`changements`). Au total : 90 déclarations codées et 5 règles mortes retirées (21 déclarations).

**`catalogue.css`, 37 déclarations**
- Les fonds verts `rgba(63,122,82,.12)` passent à `--green-soft` (×3 : `.cm-msg.ok`, `.cm-tag.ok`, `.cm-quoi .tg`).
- Les fonds bordeaux passent à `--accent-soft` (`.mep-opt.on`) et `--accent-soft-2` (`.cm-quoi .tg.nv`).
- `#F3EDE4` passe à `--chip` (×2 : `.cat-brand__visual`, `.cat-t-C .cat-pres__visual`). C'est un b à ΔE 1,3, fond d'une
  surface.
- `#7a736a` passe à `--muted` (×2) et `#B8B2A8` à `--faint` (`.il-imp i`). Le filet de `.cm-pl` passe à `--row-line`.
- `.mep-seg button.on` prend `--shadow-seg`.
- Les ombres et filets noirs ou gris `rgba(0,0,0,…)` et `rgba(34,34,34,…)` passent à l'encre `rgba(28, 26, 23, …)`, à la
  même opacité : `.cm-feuille`, `.mini i`, `.mep-tg i`, `.fb-nav`, le pli et les faces du livre. On mesure ΔE ≤ 1,9 sur leur
  fond.
- Les filets et fonds du rendu imprimé dans l'encre de la charte `rgba(36,28,26,…)` passent à l'encre `rgba(28, 26, 23, …)`,
  à la même opacité, partout où ΔE ≤ 2 sur le fond réel. Ce sont `.cat-card`, `.cat-qr`, `.cat-back__shop(B)`, `.cat-photo__none`,
  `.cat-empty`, `.cat-filler--drawing`, `.cat-pres__visual.is-none`, le filet de `.cat-foot`, `.cat-allegend__note`,
  `.cat-pd__ph`, `.fb-livre` et `.cat-offer__items`. Pour `.cat-offer__items`, à 72 % et sur le blanc de l'offre, on mesure
  ΔE 1,99.
- **Le `color-mix`** (`.cat-allegend`, l. 699) est retiré : `border-top: .3mm solid var(--i18)`. `catalogue.js` pose
  `--i18` à côté de `--i` dans le style de chaque page : c'est l'encre de la charte (`c.ink`, défaut `#241C1A`) en
  `rgba(r, g, b, 0,18 × alpha)`, par la fonction `encre18()`. `css()` ne laisse passer qu'une encre en hexadécimal (3 à
  8 chiffres, sinon le défaut) ; `encre18()` lit 3, 4, 6 et 8 chiffres. Une encre à 5 ou 7 chiffres, qui n'est pas une
  couleur, ne pose rien, et le filet disparaît, comme avec le `color-mix`.

**`offres.css`, 21 déclarations**
- L'offre choisie (`.of-t tr.on td` ×2) passe à `--accent-soft`.
- L'aperçu A4 (`.doc-a4`) passe aux jetons qui ont exactement ces valeurs : `--ink` ×2, `--accent` ×2, `--muted` ×7,
  `--line` ×7 et `--row-line`. Cet aperçu ne sert qu'à l'écran : aucun PDF ne lit la feuille.

**`commandes.css`, 8 déclarations**
- `--pco-web`, `--pco-comp` et `--pco-bur` deviennent `var(--canal-web)`, `var(--accent)` et `var(--green)`.
- Le fond de la bascule `#FFF8F1` passe à `--total-line`. C'est un b à ΔE 1,7.
- `.pco-ligne.is-vise` passe à `--accent-soft`, `.pco-fbloc.is-terminee` à `--green-soft`.
- `.pco-per button.is-on` prend `--shadow-seg`.
- Les rayures de `.pco-nr` passent de `rgba(34,34,34,.025)` à `rgba(28, 26, 23, 0.025)`.

**`bundles.css`, 6 déclarations**
- `--green-soft` ×4.
- `.bd-seg button.on` prend `--shadow-seg`.
- `.bd-btn.go:hover` passe de `#6f1622` à `--accent-hover`.

**`bon.css`, 5 déclarations.** Les replis d'une variable que `global.css` définit sont ôtés : `var(--color-surface)` ×3,
`var(--faint)` et `var(--chip)`.

**`rapports.css`, 5 déclarations**
- Les replis de `--chart-real` sont ôtés (×3).
- `.rpt-g-voile` passe à `--veil`.
- `.rpt-g-hit:hover` passe de `rgba(34,34,34,.04)` à `rgba(28, 26, 23, 0.04)`.

**`clients.css`, 4 déclarations**
- `--accent-soft` ×2.
- Le repli de `var(--paper, …)` est ôté.
- `var(--focus, #8D1D2C)` devient `var(--accent)`, car `--focus` n'existe pas : le repli était toujours servi.

**`analyse.css`, 2 déclarations :** `.an-t--g tr.moi` passe à `--accent-soft`, `.an-seg button.on` prend `--shadow-seg`.

**`marketing.css`, 1 déclaration :** `.cal-etat.on` passe à `--green-soft`. S'y ajoutent les règles retirées, voir plus bas.

**`qrcodes.css`, 1 déclaration :** le repli de `var(--table-head, …)` est ôté.

**`boutique.css` :** 0 déclaration. Sa seule couleur, `#CFC8BD`, est un d.

## Ce qui est gardé, avec sa raison (les `permises`)

- **`catalogue`**
  - `#4A6478` : « prête », bleu-gris. Sam l'a dit le 26/11/2026.
  - `#8A4B00` : le prix qui manque, brun d'alerte du rendu Marketing. Sans jeton : `--prize-ink` est à ΔE 7,1.
  - `#F2C9A0` : le repli de `--ab`, la couleur « Filets » de la charte (×5).
  - `#9A948C` : la poignée `.mep-poi`.
  - `#F0EBE4` : le filet de `.mep-tab td`. C'est presque `--chip` (ΔE 1,2), mais `--chip` est un jeton de surface et non de
    filet.
  - `rgba(24, 18, 20, 0.55)` : le voile du zoom `.cm-zoom`, plus sombre que `--veil`.
  - Les quatre b laissés pour Sam, voir plus bas.
- **`commandes`**
  - `#4A6478` (`--pco-pret`).
  - La bascule abricot du coffre : `#F2C9A0` et `#7A3E12`, sans jeton (ΔE > 10).
  - `#FBEBDB` : laissé pour Sam.
- **`clients`** : `#E6DFD3`, le fond d'un jour de week-end de la frise (`.pcl-frise i.we`). Il est à ΔE 1,8 de `--line`,
  mais `--line` est le jeton des filets, pas d'un fond. On suit le précédent de la décision 24.
- **`boutique`** : `#CFC8BD`, la piste d'un interrupteur fixé par le réseau. Sans jeton (ΔE 5,8).
- **Ombres** : on garde la forme des ombres portées (`.cm-feuille`, `.fb-nav`, `.mep-tg i`, la `drop-shadow` du livre) et on
  n'en change que la teinte, vers l'encre. Aucune n'a d'équivalent parmi `--shadow-float` et `--shadow-seg`. On ne pose aucun
  filet sous un en-tête collant : aucune de ces feuilles n'en a.

## Pour Sam : les b laissés en dur (ΔE > 2), en bas de la planche

| Où | Aujourd'hui | Proposé | ΔE 2000 | Recommandation |
|---|---|---|---|---|
| `catalogue.css:831` `.mep-vide`, le pointillé d'une page libre | `#C9C1B5` | `--faint` | 4,2 | `--faint` |
| `commandes.css:28` `.pco-bascule button:hover` | `#FBEBDB` | `--prize-soft` | 4,0 | `--prize-soft`, ou garder avec la bascule abricot |
| `catalogue.css:392` `.cat-old`, le prix barré | `rgba(36,28,26,.55)` | l'encre à 55 % | 2,5 sur blanc, 2,3 sur le fond de page | voir ci-dessous |
| `catalogue.css:394` `.cat-avail` et `:482` `.cat-foot` (texte) | `rgba(36,28,26,.72)` | l'encre à 72 % | 2,0 sur blanc, 3,3 sur le fond de page `#F6EFE5` | voir ci-dessous |
| `catalogue.css:881` `.fb-plein`, le voile du livre en plein écran | `rgba(36,28,26,.62)` | l'encre à 62 % | 2,6 | l'encre à 62 %, ou `--veil` comme `.cm-zoom` |

Pour `.cat-old`, `.cat-avail` et `.cat-foot`, ce sont des couleurs du rendu imprimé. Le mieux serait de les rendre à la
charte (l'encre `--i` de la page, comme le filet `--i18`) plutôt qu'au système. C'est à trancher avec le Marketing.

La case `.mep-vide` n'apparaît pas avec les données du banc : il faut une gamme qui laisse une page libre. Elle est donc posée
à la main dans l'étape 3, pour la capture seulement.

## Les règles mortes retirées (`marketing.css`)

Cinq règles sont retirées : `.mm-ok`, `.mm-cj.auj`, `.mm-cp.valide, .mm-cp.publie`, `.mm-c` et `.mm-c.on`.

**La preuve.** On a cherché avec `git grep` dans tout le dépôt, hors `*.sql` et hors les dossiers 24 / 24b :
- Pas un texte ne contient `mm-ok`, `mm-cj`, `mm-cp` ou `mm-c` en entier, à part `marketing.css` lui-même. La recherche porte
  sur les guillemets, les espaces et les `classList`.
- Aucune classe n'est composée par une variable : on ne trouve ni `'mm-' +`, ni `` `mm-${…}` ``, ni `"mm-" +`.

Le fichier `marketing.php` les inscrit dans `retirees`, pour qu'elles ne reviennent pas.

**Non retiré.**
- `rapports.css` `.rpt-g-moi-p` est vivant : `trace()` de `rapports.js` écrit `` class="${cls}-p" `` avec `cls = 'rpt-g-moi'`.
- Le reste de l'ancien bloc `.mm-*` de `marketing.css` (l. 5 à 150 environ) paraît mort lui aussi. Seules `mm-racine`,
  `mm-etat`, `mm-jauge`, `mm-pied`, `mm-lienb`, `mm-locales` et `mm-src` sont écrites. On ne l'a pas retiré, car ce n'était
  pas demandé : il est à prouver règle par règle.

## La preuve au banc

- **Le script** : `capturer-lotB.cjs`. Les résultats : `comparaison-lotB.json`. La planche : `planche-lotB*.png`.
- **L'avant** : `a943075e5`, servi par `git show`, contre l'arbre, pour les onze feuilles et `catalogue.js`.
- **Le site** : le site assemblé sur 127.0.0.1:8780, avec la fausse API du tournage (Magasin démo, 19/11/2026).
  - Rapports et Boutique sont servis au banc (TF Buddy simulé, magasin 3, 127.0.0.1:8770).
  - Le bon de commande utilise des produits inventés.
- **Les captures** : 1280 × 900 à l'échelle 2. Tout ce qui n'est pas 127.0.0.1 est bloqué.

**Résultats** (`comparaison-lotB.json`, 34 écrans, aucune erreur de page). 59 des 86 règles changées sont à l'écran. Parmi les 27 absentes, 5 sont les règles mortes retirées.

| Écran | Différence avant / après |
|---|---|
| Offres, Clients (liste et fiche), Promotions (les couples, l'étape 4), Mon marketing, Bon de commande, QR codes, Boutique, Analyse, Rapports (le jour, le graphique au survol) | identiques à l'octet (12 écrans) |
| Mon catalogue : départ, produits | identiques à l'octet |
| Mon catalogue : liste, mise en page, zoom, validation | 1 à 4 / 255 sur un canal (filets et ombres passés à l'encre) |
| Mon catalogue : export (le livre), plein écran | 4 et 3 / 255 au plus (l'ombre et le pli du livre ; le voile `.fb-plein`, laissé, ne change pas) |
| Pages en grand : couverture, marque, légende, dos | 1 / 255 au plus |
| Page de l'intérieur | 6 / 255 au plus (`.cat-offer__items`, les cartes, le filet du pied) |
| Commandes : jour, survol de la bascule, tournées, semaine | 7 / 255 au plus, sur la bascule seulement (`#FFF8F1` → `--total-line`, ΔE 1,7) |

**Le `color-mix` remplacé.** Le filet de la légende des allergènes (page 7, agrandi sur la planche) change de 1 / 255 au
plus, sur 447 points d'un seul rang. C'est l'arrondi entre `color-mix` et le `rgba()` calculé : le rendu est le même.

**Le rendu imprimé.** Chaque page, capturée sous `emulateMedia({ media: 'print' })`, est identique à l'octet à sa capture à
l'écran, avant comme après. Sous media print, l'écart avant / après est donc celui de l'écran : 1 / 255, et 6 / 255 sur la
page de l'intérieur. Aucune feuille du lot n'a de `@media print`. Le PDF du catalogue vient de la page d'impression du
Marketing, qui ne lit pas ces feuilles.

**La planche** : `planche-lotB-a.png` (6 141 px), `-b` (6 827 px) et `-c` (3 199 px).
1. Les écrans qui changent, en grand, avant à gauche et après à droite.
2. Les pages du catalogue en grand : avant en haut, après en bas.
3. Les écrans identiques à l'octet, en petit, coupés au haut de l'écran.
4. Quatre b codés agrandis : le fond de la bascule, le contenu d'une offre, le filet de la légende, le livre.
5. Les cinq b laissés pour Sam, chacun « aujourd'hui / proposé ». La règle proposée est ajoutée à la feuille servie, sans
   rien écrire dans le dépôt.

`PLANCHE=1` refait la planche seule, à partir des captures.

## Tests

- `tests_couleurs_feuilles.php` : 64 ok, 0 KO. `tests_couleurs_dashboard.php` : 30 ok.
- `tests_noms_globaux.php` et `test_chargement.php` passent, ainsi que tous les `panel/bin/tests_*.php` et
  `shared/bin/tests_*.php`.
- Il reste le seul KO connu de `tests_assistance.php` : « réunions : à venir et passées ».
- Aucun test n'attendait une valeur en dur de ces feuilles : aucun test n'a été modifié.

## Incertain

- **Le rendu imprimé dérive un peu de la charte.** `rgba(36,28,26,…)` est l'encre par défaut de la charte du catalogue
  (`#241C1A`). Les règles du rendu imprimé qui la portaient sont à présent à l'encre du système. L'écart mesuré est ΔE ≤ 2
  là où c'est codé, mais l'aperçu du dashboard s'écarte d'autant de la page imprimée par le Marketing, qui a ses propres
  styles. C'est le même choix que ci-dessus : système ou charte.
- **Des règles changées ne sont à aucun écran du banc** (22 règles vivantes), par exemple `.an-t--g tr.moi`, `.pcl-jours button.is-on`, `.pcl-tk`,
  `.bd-flash.ok`, `.cm-msg.ok`, `.mep-opt.on`, `.cat-photo__none` et `.cat-empty` (liste complète : `regles_touchees`,
  `elements_a_l_ecran: 0`). Pour la plupart, on écrit la même valeur sous le nom d'un jeton, et le rendu ne change pas par
  construction. Les autres passent de `rgba(36,28,26,…)` à l'encre, à ΔE ≤ 2 mesuré. Un seul b codé n'est pas vu :
  `#F3EDE4` → `--chip` (`.cat-brand__visual`, `.cat-t-C .cat-pres__visual`, ΔE 1,3). Aucune page du catalogue du banc
  n'a ces deux visuels vides.
- **`--i18` est calculé en JS, et non plus par le navigateur.** Sur la légende, on mesure 447 points d'un seul rang qui
  changent de 1 / 255 : c'est l'arrondi de `color-mix`. Une encre de charte à 5 ou 7 chiffres perd le filet, comme avant.
  Aucune encre ne s'écrit ainsi aujourd'hui.
- **`.pco-bascule` passe à `--total-line`**, un jeton nommé pour la ligne de total. Ce choix suit la valeur (ΔE 1,7) plus que
  le rôle.
