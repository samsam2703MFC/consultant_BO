# Mon catalogue · retirer des pages, toujours par paire

Demande de Sam, 16/12/2026, sur sa capture de l'étape 3 (« la mise en page finale », 16 pages) : « je dois pouvoir
effacer des pages (toujours par paire) ». Sur la capture, il avait entouré p. 8 (Présentation Saint-Nicolas) et p. 9
(Présentation Noël & Nouvel An).

- `avant-capture.png` : la capture de Sam (avant).
- `avant-apres.html` → `avant-apres.png` (rendu à 2x) : avant / après, ce que devient une page retirée, le défaut des
  bûches, les deux questions.
- `v/` : les vignettes découpées dans la capture, pour recomposer l'après.

## Proposition

- Chaque page, sauf les quatre de la marque, a une croix (un rectangle aux coins arrondis, au survol ; au doigt,
  toujours visible). Un clic choisit la page, un second la rend.
- Sous la mise en page, une barre dit ce qui part : les pages, les produits décochés et la nouvelle taille du catalogue
  (16 → 14). « Retirer ces 2 pages » reste éteint tant que le nombre de pages choisies est impair. Le catalogue garde
  8 pages au moins.
- Ce que devient une page retirée :
  - page de produits : ses produits sont décochés ;
  - pleine page : son produit est décoché ;
  - page libre : elle part ;
  - présentation d'une gamme : question 1 ;
  - pages de la marque : jamais.

## Aussi corrigé : les bûches séparées (défaut de la livraison du 16/12/2026)

« Tous les produits de la catégorie · 1 par page » crée des pleines pages neuves sans la `gamme` de la catégorie
(`PAGE_VIDE()` dans `mepPoser` du dashboard ; `blankPage()` dans `layoutCategory` de `CatalogueWizard.tsx`). Le
Marketing les range « hors gamme », en tête : sur la capture, Bûches p. 6-7 et p. 11. Correction : une page neuve prend
la gamme des autres pages de sa catégorie. Un catalogue déjà touché est remis d'aplomb à son ouverture.

## À décider

1. **Retirer la présentation d'une gamme.**
   - A (recommandé) : seule la présentation part, et la gamme garde ses pages. Une gamme sans autre page quitte le
     catalogue. Il faut changer le Marketing, parce que `organise()` recrée toujours la présentation d'une gamme.
   - B : toute la gamme part.
2. **Où.**
   - A (recommandé) : dans le dashboard et dans l'assistant du Marketing.
   - B : dans le dashboard seulement.

## Réponse de Sam (16/12/2026)

« Coder avec les recos » : 1 A (seule la présentation part), 2 A (le dashboard et l'assistant du Marketing).

## Code

- **Marketing (API)** : le réglage `gammesSansPresentation` (liste de gammes du catalogue ; `PUT /catalogues/{id}`, rendu
  avec le catalogue, gardé à la copie d'une boutique). `organise()` et `autoBlocks()` ne recréent ni la présentation ni la
  page qui la met à gauche pour ces gammes ; une gamme sans autre page n'apparaît plus. Une gamme hors des blocs est refusée
  (422) ; la liste suit les blocs. Smoke : `api/tests/smoke.php` (l'API et les règles), en CI seulement (MySQL 8).
- **Dashboard** (`catalogue.js`, `catalogue.css`, étape « Mise en page ») : la croix sur chaque page sauf la marque, la
  barre de confirmation (éteinte tant que le compte est impair), « Retirer ces N pages » en un seul envoi (pages, produits
  décochés, `gammesSansPresentation`, le nombre de pages s'il est fixé), puis « Remettre la présentation ». Le relais
  (`panel/src/catalogues_magasin.php`) laisse passer `gammesSansPresentation`.
- **Assistant du Marketing** (`CatalogueGammes.tsx`, mise en page finale par gamme) : les mêmes gestes, les mêmes phrases.
- **Les bûches** : seul le dashboard créait des pleines pages sans gamme. `mepPoser` leur donne la gamme de leur catégorie
  et `reparerGammes` remet à sa place un catalogue déjà touché (à l'ouverture de la mise en page, gardé à « Validation »).
  Côté Marketing, `layoutCategory` ne sert qu'aux catalogues sans gammes : rien à corriger.

Captures du code (bancs locaux, données de banc, l'envoi simulé) : `code-dashboard-1-repare.png` (les bûches revenues
dans leur gamme), `code-dashboard-2-paire.png` (deux présentations choisies), `code-dashboard-3-retire.png` (14 pages,
« Remettre la présentation »), `code-dashboard-4-produits.png` (deux pages de produits : les produits décochés),
`code-marketing-1-paire.png`, `code-marketing-2-apres.png` (l'assistant, sans le rendu des pages).
