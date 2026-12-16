# Mon catalogue · les pages libres, « Passer à 14 pages » et le vrai résultat du retrait

16/12/2026. Sam : « j'avais déjà enregistré en 14 pages après suppression mais il a pas enregistré », puis « Maquette avec
la reco ». Le catalogue : « Fêtes de fin d'année » d'Atelier by Berlo - Corbais (catalogue 18).

## Ce qui s'est passé (relu en ligne, transaction annulée, rien d'enregistré)

Sonde `marketing/app/api/bin/sonde-retrait-pages.php --id=18` (`.github/workflows/sonde-retrait-pages.yml`, run 49914064194) :

- Le catalogue a 16 pages, **calculées** (pas fixées). Pages 11 et 14 libres : la 11 met la présentation d'Épiphanie à
  gauche (page paire), la 14 complète le nombre pair.
- **« Passer à 14 pages »** (Validation) envoie `{ pageCount: 14 }`. Le Marketing ignore un nombre de pages envoyé quand il
  est calculé (`CatalogueService::update`, `if ($auto) $pageCount = $pageCountBefore;`) : 16 → 16, sans erreur, sans message.
- Retirer la présentation d'Épiphanie et la page libre 11 : 16 → 14, Épiphanie garde sa page (relu).
- La barre du retrait annonce toujours « N → N − 2 » ; le Marketing recompose les pages libres (Halle, relu plus tôt :
  deux pages de part et d'autre d'une présentation, 14 → 14 et 2 pages libres de plus, une présentation laissée seule).

## La maquette

`avant-apres.png` (de `avant-apres.html`) ; `avant-validation.png` est la capture de Sam.

1. **Validation** : un seul point « 2 pages libres : 11 et 14 », qui dit pourquoi ; « Passer à 14 pages › » ouvre la mise
   en page avec la paire qui y mène déjà choisie (ici la page libre 11 et la présentation d'Épiphanie). Pas de paire
   possible : pas de bouton.
2. **La barre du retrait** dit le résultat calculé par le Marketing (un aperçu, rien d'enregistré) : le vrai nombre de
   pages, les pages libres qui restent ou s'ajoutent, et la gamme qui perd sa présentation. Si le catalogue ne raccourcit
   pas, elle le dit et propose « Retirer quand même ».
3. **Une gamme sans page perd sa présentation** (elle passe dans `gammesSansPresentation`).

Le cas 2 « après » (p. 3 et p. 13 : 16 → 12, 1 page libre en p. 10) est calculé selon la règle de rangement, pas relu en
ligne : l'aperçu du serveur le dira.

## À décider

| | Question | Reco |
|---|---|---|
| 1 | « Passer à 14 pages » ouvre la mise en page avec la paire qui y mène | oui |
| 2 | Une gamme sans page perd sa présentation | oui |
| 3 | Le même geste (aperçu, phrases) dans l'assistant du Marketing | oui |

« Coder avec les recos » (16/12/2026) : 1 oui, 2 oui, 3 oui.

## Code

- **Marketing (API v1.35)** : l'aperçu sans enregistrer, `POST /api/v1/marketing/catalogues/{id}/previews` (module) et
  `POST /api/v1/integration/marketing/shops/{shopId}/catalogues/{id}/previews` (boutique) : le même corps que le `PUT`,
  les mêmes contrôles (422, 404), la réponse est le catalogue tel qu'il serait (`CatalogueService::update(…, preview:
  true)` s'arrête avant l'écriture). La Validation de la boutique réunit les pages libres en un point `pages-libres`
  (`CatalogueShopService::pagesLibres` : « 2 pages libres : 11 et 14 », la raison de chacune) ; plus de « Page N sans
  produit » pour elles.
- **Dashboard** (`panel/public/dashboard/catalogue.js`, relais `POST /dashboard/catalogues/{id}/apercu`, pas une écriture
  pour `cmEcrit`) :
  - « Passer à 14 pages › » d'un catalogue au nombre calculé (`chercherPaire`) essaie au Marketing, sans rien enregistrer,
    les paires de pages libres et de présentations (dix au plus) et ouvre la mise en page avec la première qui raccourcit
    le catalogue ; sans paire, il le dit. Le « 14 » de « Nombre de pages » fait de même.
  - La barre du retrait (`mepBarreRetrait`) dit le résultat de l'aperçu : « passe de 16 à 14 pages », ou « reste à 16
    pages : 2 pages libres s'ajoutent… » et « Retirer quand même » ; les pages libres qui restent.
  - Une gamme dont toutes les pages partent perd sa présentation (`retraitPlan`, « Épiphanie n'a plus de page : sa
    présentation part aussi ») ; « Remettre la présentation » n'est plus proposé à une gamme sans page.
  - Après le retrait, la mise en page finale reste ouverte.
- **Assistant du Marketing** (`CatalogueGammes.tsx`, `FinalView`) : le même aperçu (`api.previewCatalogue`), les mêmes
  phrases, la même gamme vidée. Il n'a pas de « Passer à N pages » (un nombre calculé n'y a pas de choix).

Captures (banc : la mise en page de #18 et ses catégories, des produits de banc ; l'aperçu et l'enregistrement servis
par le vrai `CatalogueService::organise`, rien ne part) : `code-1-validation.png`, `code-2-passer-a-14.png` (la paire
p. 11 + présentation d'Épiphanie choisie, 16 → 14), `code-3-retirer-quand-meme.png` (p. 11 et 14 : reste à 16),
`code-4-gamme-videe.png` (p. 3 et 13 : 16 → 12), `code-5-apres.png` (12 pages, la mise en page finale) ;
`code-marketing-1..3-*.png`, l'assistant du Marketing sur les mêmes pages, mêmes résultats. Banc : `node banc/run.cjs
banc/s1.cjs` puis `banc/s2.cjs` (`DSF=2` pour les captures).

Pas encore vu en ligne : l'aperçu du vrai Marketing sur #18.
