# 27 · Design system › le filtre choisi en liseré

**Codé le 05/12/2026 : les lots 1 et 2** (Sam : « 27 ok », variante A pour les Tâches). Le lot 3 n'est pas codé : sa
planche est dans `../27b-filtres-equivalents-lisere/`.

- **Lot 1, la règle** : `shared/public/assets/ds/global.css:286`, `formation/public/formation/ds.css:160`,
  `commercial/public/commercial/commercial.css:37` ; les deux design systems, §7.6 et la phrase du §2 qui lève la
  contradiction (`docs/DESIGN_SYSTEM.md:78-79`, `:416` ; `shared/docs/design-system/DESIGN_SYSTEM.md:78-79`, `:410`).
  Texte bordeaux sur le fond teinté : 8,2:1 sur blanc, 7,7:1 sur papier. Le nombre des filtres du Commercial
  (`.filter em`, à 70 %) tombait à 4,2:1 : `commercial.css:39` le met à 85 % quand le filtre est choisi (6,0:1).
  Aucune règle plus précise ne remet l'aplat : `.jnav .filter.ko` (Caisse) ne se pose jamais sur le jour choisi.
- **Lot 2, les Tâches** : `panel/public/dashboard/dashboard.css:2736-2743`. `.tj-f.mu` est écrit avec `.tj-f` : sans
  lui, le `.mu` de `bundles.css`, chargé après, laissait « Toutes » et « À venir » en `--muted`.
- **Tests** : `panel/bin/tests_production.php:569-588` (la règle dans les trois feuilles ; aucune feuille servie ne remet
  un filtre choisi en blanc ou en aplat) ; `panel/bin/tests_personnel.php:379-391` (les Tâches : pas de fond d'état, les
  trois points, le liseré, le markup inchangé).
- **Au banc** : `ETAPE=code node capturer.cjs`, pages servies telles quelles. `code-formations.png` égale
  `formations-apres.png` à l'octet. `code-taches.png` : la carte est décalée d'un demi-point par rapport à
  `taches-apres.png` (la base de test n'est pas celle de la planche ; l'« avant » rejoué ici bouge de même) ; rejouée sur
  ce site, la maquette de l'après égale le code à l'octet. Deux autres pages touchées : `code-commercial.png`
  (Commercial › Leads Meta) et `code-caisse.png` (Caisse du cockpit › Jour, semaine fictive et vide). Le script mesure le
  filtre choisi de chaque page : texte `rgb(141, 29, 44)`, fond `rgba(141, 29, 44, 0.05)`, bordure 1 px bordeaux, aucun
  texte blanc.
- **Non touché** : `pilotage-reseau/public/hr/ds.css:620` et `:1206` (module RH, hors périmètre) gardent l'aplat ;
  `shared/docs/design-system/INVENTAIRE.md:216` décrit encore l'ancien état (un relevé daté).

**Décision de Sam.** `| 27 | DS | le filtre choisi (`.filter.is-on`) | le liseré partout (bordure bordeaux, fond à peine
teinté), plus d'aplat ; avant / après sur une page d'abord ; les filtres des Tâches suivent |`

**Aujourd'hui** (`formations-avant.png`, `taches-avant.png`).

- Le texte se contredit. `docs/DESIGN_SYSTEM.md:77-78` (§2) dit « une sélection = liseré bordeaux sur fond teinté », mais
  `:410-413` (§7.6) dit « bordeaux plein quand actif ». La règle est dans `shared/public/assets/ds/global.css:283`, avec
  ses copies `formation/public/formation/ds.css:159`, `commercial/public/commercial/commercial.css:36` et
  `shared/docs/design-system/DESIGN_SYSTEM.md:408`.
- La page d'abord, Portail de formation › Formations (`formation.js:1016` et suivantes, le filtre « Pour le poste ») :
  « Tous » est en aplat bordeaux, comme un bouton d'action. Juste au-dessus, la phase choisie est déjà en liseré, et
  l'onglet choisi est souligné. Trois façons de dire « choisi » sur le même écran.
- Tâches › Les checklists du jour (`panel/public/dashboard/dashboard.js:7544`, `:7548` ; `dashboard.css:2733-2735`) :
  chaque filtre est un rectangle teinté de son état (rouge, or, vert). Le filtre choisi n'a qu'une bordure de sa propre
  couleur : « Pas commencées » choisi ressemble à une alerte.
- Le précédent : D3 (`panel/public/production/production.css:35`, `:43`) est déjà en liseré sur `/production`, et
  `tests_production.php:568` le garde.

**Proposé** (`formations-apres.png`, `taches-apres.png`, `planche.png`). Ce sont les pages d'aujourd'hui, modifiées dans
le navigateur par `capturer.cjs` (constante `APRES`).

- La règle, la même que D3 :
  `.filter.is-on { background: rgba(141,29,44,.05); border-color: var(--accent); color: var(--accent); }`.
  La bordure reste à 1 px, donc rien ne bouge. Le bordeaux plein reste à l'action principale.
- Les Tâches suivent. Les filtres deviennent blancs, bordés de `--line`, avec le texte en `--muted-2`. L'état passe par un
  point de 8 px (`::before` : `--stop`, `--prize`, `--green`, rien pour « Toutes » et « À venir ») ; le markup ne change
  pas. Le filtre choisi prend le liseré bordeaux.
  - **A, recommandée** (rendue) : le point de 8 px.
  - B : l'état dit par la couleur du texte, sans fond. Le choisi aurait alors un texte rouge dans une bordure bordeaux,
    deux rouges voisins. Non rendue.
- Pourquoi pas Commandes : ses filtres de canal et de mode sont un sélecteur segmenté (`.seg`, `commandes.js:255-258`,
  le choisi en blanc sur gris). Ce n'est pas un aplat, donc la décision ne le touche pas.

**À coder**, en trois lots, chacun avec ses captures. Rien côté TF Buddy : ni lecture ni écriture.

1. La page d'abord, puis tout `.filter` (une seule règle, ses copies suivent) :
   - `global.css:283`, `formation/ds.css:159`, `commercial.css:36` ;
   - les deux `DESIGN_SYSTEM.md` (§7.6 : « liseré bordeaux sur fond teinté quand actif ») ;
   - pages touchées sans changer leur code : Formation, Commercial, Caisse du cockpit.
2. Tâches : `dashboard.css:2733-2735`, la règle A.
3. Les équivalents du dashboard et du cockpit, encore en aplat :
   - `.db-ong button.on` (`dashboard.css:13`, avec le commentaire `:4176-4178` et `DESIGN_SYSTEM.md:582-583` : « un
     `.db-ong` plein reste aux filtres d'une barre ») : Primes, Temps morts, Benchmark, Moyenne / Total ;
   - `.rc-filtres button.on` (`dashboard.css:1116`, Réclamations) ;
   - `consultant/public/task/task.css` : `.tk-chip.on` `:81`, `.tl-j.on` `:453`, `.dc-dd-hr button.on` `:307`.

   Sur le plateau gris de `.db-ong`, le fond teinté est à rendre opaque (`#f9f4f4`, soit rgba .05 sur blanc). Le liseré y
   passe en `box-shadow: inset 0 0 0 1px`, car ses boutons n'ont pas de bordure.

**Tests.** Comme D3 dans `tests_production.php:568` :
- `tests_noms_globaux` ne bouge pas.
- Un test de CSS par lot : aucune règle `.is-on` ou `.on` d'un filtre avec `color:#fff`, et le fond `rgba(141,29,44,.05)`
  présent dans `global.css` et ses copies.
- Pour les Tâches : `.tj-f` sans fond teinté, plus les trois points.
- Au banc : `capturer.cjs`. Les checklists de Tâches sont fictives, servies par le script, et l'heure est fixée au
  05/12/2026 à 15 h 30.

**Incertain.**

- « Les filtres des Tâches » : je lis ceux du dashboard (`.tj-f`, nommés par `correctifs/1-la-journee.md:77-78`). Les
  filtres de l'application Tâches du cockpit (`consultant/public/task/`) sont au lot 3 ; à confirmer.
- Le `.db-ong` est aussi la barre de navigation du dashboard hors rail (`dashboard.js:9118`). Le lot 3 doit séparer la
  barre de filtres de la navigation, ou les deux passent au liseré.
- Sur Formations, le liseré du filtre et celui de la phase choisie se ressemblent. C'est voulu par le §2, mais la phase
  n'a pas de contrepartie dans le texte (c'est une carte).
- Les étiquettes d'état des lignes de Tâches (`.tj-st`, `dashboard.css:2748-2749`, « pas commencée » en rectangle teinté)
  ne sont pas des filtres : hors décision.
- Le catalogue de Formations vient du dépôt (aucune personne) ; les tâches et les prénoms de Tâches sont fictifs.
