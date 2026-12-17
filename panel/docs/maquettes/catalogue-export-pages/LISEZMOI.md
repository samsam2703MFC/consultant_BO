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
