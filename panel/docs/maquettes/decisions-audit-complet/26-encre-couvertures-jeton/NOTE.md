# 26 · L'encre crème des couvertures (#F5EFE4) : un jeton

**Codé le 05/12/2026 : le jeton `--color-creme`** (`shared/public/assets/ds/global.css:105`), porté aux 7 endroits
(`panel/public/dashboard/seformer.js:41`, `:46`, `:51` ; `panel/public/dashboard/formation.js:89`, `:90`, `:91`, `:94`) et
inscrit au §3 de `docs/DESIGN_SYSTEM.md:157`. Tests : `panel/bin/tests_videos.php:146-154` ;
`formation/bin/tests_manuels_magasin.php:144-154` lit maintenant la valeur d'un jeton dans `global.css` avant de comparer
les couleurs du dashboard à celles du catalogue (il n'acceptait que de l'hexadécimal). Au banc :
`ETAPE=code node capturer.cjs` prend `code-seformer.png` et `code-couvertures.png` sur le code servi tel quel ; les deux
égalent `seformer-avant.png` et `couvertures-avant.png` à l'octet. Le portail Formation garde son code en dur.

**Décision de Sam.** `| 26 | 9 | D10, encre crème des couvertures | oui : un jeton |`

**Aujourd'hui** (`avant.png`, relevé par `capturer.cjs` dans le dépôt, `releve.json`). `#F5EFE4` n'a pas de jeton dans
`shared/public/assets/ds/global.css`. Dans le dashboard il est écrit **7 fois, dans 2 scripts**, et dans aucune feuille
CSS :

| Fichier | Ligne | Rôle |
|---|---|---|
| `panel/public/dashboard/seformer.js` (`COLS`) | 41, 46, 51 | `en` : le texte sur Manuel opératoire, SOP, Checklists |
| `panel/public/dashboard/formation.js` (`MANUELS`) | 89, 90, 91 | `encre` : le texte des couvertures Manuel opératoire, Standards, Checklists |
| `panel/public/dashboard/formation.js` (`MANUELS`) | 94 | `couleur` : le **fond** de la couverture Fiches techniques |

Ailleurs dans le dépôt, 29 fois, hors de portée d'un jeton du dashboard : `catalogue.js:2206` (une comparaison de valeur,
pas un style) ; `formation/src/formation_recherche.php` (3, les couleurs des catalogues rendues par le serveur) ; le
portail Formation (12 : `portail.js`, `catalogue/catalogue.js`, `catalogue/catalogue.css`, sur sa propre feuille
`ds.css`) ; Trooper (10, des SVG et leurs tests) ; les maquettes des vidéos (3).

**Proposé** (`apres.png`). Un jeton dans `global.css`, à côté de `--color-popup` :

```css
--color-creme: #F5EFE4;   /* Crème — les couvertures : le texte sur couleur, le fond clair */
```

et `'var(--color-creme)'` aux 7 endroits. **Le nom** : `--color-creme` plutôt que `--catalogue-encre`. Son voisin
`--color-popup` (la couleur des couvertures Checklists) porte le nom de la couleur, pas son usage ; le design system
l'appelle « Crème » ; et à la ligne 94 ce crème est un fond, pas une encre.

**Le rendu ne change pas.** Les deux pages qui l'emploient, prises avec le code d'aujourd'hui puis avec le jeton servi à
la page (Playwright réécrit `global.css`, `seformer.js`, `formation.js`) : Manuels à feuilleter, 0 point différent sur
1 483 560 ; l'accueil de Se former, 0 sur 1 357 200. Les fichiers PNG sont identiques à l'octet. Le script vérifie aussi
que les styles de l'après portent bien `var(--color-creme)` (6 et 4 éléments) et que les couleurs calculées sont les mêmes.

**À coder.**
- `shared/public/assets/ds/global.css` : la ligne du jeton, après `--color-popup`.
- `panel/public/dashboard/seformer.js:41, 46, 51` et son commentaire `:34` (« n'en a pas ») ;
  `panel/public/dashboard/formation.js:89, 90, 91, 94`.
- `docs/DESIGN_SYSTEM.md` : le jeton dans la table des jetons (§3).
- Aucune route, aucune donnée, rien à TF Buddy.

**Tests.**
- Plus aucun `#F5EFE4` dans `seformer.js` ni `formation.js` (hors commentaire) ; `--color-creme` présent dans
  `global.css` : une ligne dans `panel/bin/tests_videos.php:142`, à côté de celles de D9 et D10.
- `node capturer.cjs` sur l'arbre modifié : les captures « avant » doivent égaler celles de ce dossier, à l'octet.

**Incertain.**
- Le nom : si Sam préfère `--catalogue-encre`, il faut un second jeton pour le fond de la ligne 94, ou y laisser le code.
- Le portail Formation garde 12 fois le code en dur : sa feuille `ds.css` est une copie à part, sans `--color-popup` non
  plus. « Partout » demanderait le même jeton dans `ds.css` ; ce n'est pas le dashboard, à décider à part.
- Les étiquettes « Dans … » de Se former reçoivent leurs couleurs du serveur (`FR_CATALOGUES`, en hexadécimal) : elles
  restent des données, non touchées.
- Hors décision : `formation.js` (`MANUELS`) écrit aussi en dur les autres couleurs des couvertures (`#8D1D2C`,
  `#222222`, `#78554B`, `#F2C9A0`, `#EAE4DC`), que D10 a mises au jeton dans `seformer.js` seulement. C'est le lot de
  la décision 24.
