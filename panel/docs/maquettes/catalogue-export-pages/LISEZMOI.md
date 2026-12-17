# Mon catalogue · Export PDF : toutes les pages, une par une, en PDF et en JPG

17/12/2026. Sam : « rajouter dans l'export un bouton où il exporte en PDF un fichier avec toutes les pages, une page une
(numérotées), en PDF et en JPG ».

## Aujourd'hui

Étape 5 de Mon catalogue (`panel/public/dashboard/catalogue.js`, `rendreExportCatalogue`) : « Chez un imprimeur » (PDF
imprimeur, fond perdu 3 mm, traits de coupe) ou « Sur mon imprimante » (livret A4 plié). La page d'impression du Marketing
(`marketing/app/src/catalogue/main.tsx`) sait déjà le mode `proof` (format fini, une page par feuille), sans bouton qui y mène.

## La maquette

`avant-apres.png` (de `avant-apres.html`), `avant-export.png`, `apres-export.png` (le vrai `catalogue.js` au banc
`../catalogue-pages-libres/banc`, le bloc proposé ajouté par-dessus).

Dans « Mon fichier », sous le bouton principal : « Toutes les pages, une par une » — « PDF · 16 pages » et
« Images JPG · 16 fichiers » (un ZIP).

| | Question | Reco |
|---|---|---|
| 1 | Format fini, sans fond perdu ni traits de coupe, une page par feuille | oui |
| 2 | « Numérotées » : le numéro en bas de chaque page (sauf couverture) et les fichiers page-01 … page-16, ou les fichiers seuls | les deux |
| 3 | JPG à 300 dpi (A5 : 1748 × 2480 px), un ZIP ; FR + NL : un fichier par langue | oui |
| 4 | Le même bouton dans l'assistant Imprimés du Marketing | oui |

Sam, 17/12/2026 : « Coder avec les recos ».

## Code

- **La page d'impression** (`marketing/app/src/catalogue/main.tsx`) : deux modes de plus.
  - `&mode=pages` : format fini, une page par feuille, le numéro en bas de chaque page sauf la couverture
    (`CatalogueSheet` `folio`, `.cat-folio` de `catalogue-pages.css`). La boîte d'impression s'ouvre comme pour les autres modes.
  - `&mode=jpg` : chaque page dessinée dans le navigateur (html-to-image, 300 dpi : 1746 × 2481 px en A5), puis un ZIP
    (`page-01.jpg` …) téléchargé seul ; « Télécharger le ZIP » le reprend ; une photo qui ne vient pas est comptée et dite.
  - Les photos d'une autre adresse passent par le relais du lien signé :
    `GET /api/v1/public/marketing/catalogue-prints/{token}/images?u=` (`CatalogueIntegrationController::printImage`).
    Il accepte TF Buddy et son stockage en https, ainsi que ce serveur.
- **Le dashboard** (`panel/public/dashboard/catalogue.js`, `rendrePagesUneParUne`) : dans « Mon fichier » de l'étape 5,
  « PDF · N pages » et « Images JPG · N fichiers ». Le lien est celui que le cockpit obtient déjà (`…/impression`), avec
  `&mode=pages` ou `&mode=jpg`. Pour FR et NL, il y a un fichier par langue.
- **L'assistant Imprimés du Marketing** (`CatalogueWizard.tsx`, `.wz-pages`) : le même bloc. Le lien vient de
  `POST /api/v1/marketing/catalogues/{id}/print-links` (administrateur de la marque).

## Vérifié au banc

Le banc : la vraie page construite, le vrai document de Corbais (#18, A5, 12 pages, FR) et le relais simulé, qui lit la
photo à son adresse.

- `code-1-export.png` : le bloc dans l'étape 5.
- `code-3-pdf-pages.png` : `&mode=pages`, 12 pages, folios 2 à 12.
- `code-2-jpg-12-pages.png` : les 12 JPG du ZIP.
- `code-4-avant-correctif-cache.png` : premier essai, à gauche le PDF, à droite le JPG. html-to-image garde les images
  par adresse sans la partie `?u=` : toutes les photos relayées devenaient la première. Corrigé par
  `includeQueryParams: true`.

Deux autres points corrigés au banc :

- **La lettrine** : `::first-letter` n'est pas recopié par html-to-image. Elle devient un vrai élément avant le dessin
  (`lettrines`).
- **Le nom du ZIP** : sans accents. Un nom accentué sortait « download » au banc.

Pas encore vu en ligne.
