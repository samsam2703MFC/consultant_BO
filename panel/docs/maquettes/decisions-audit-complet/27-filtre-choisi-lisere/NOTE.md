# 27 · Design system › le filtre choisi en liseré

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
