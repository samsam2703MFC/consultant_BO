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
