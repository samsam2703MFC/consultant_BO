# Livret sur mon imprimante · un catalogue de 14 pages

16/12/2026. Sam, sur le livret A4 de « Fêtes de fin d'année » (14 pages) : « cannot have white blank in the printing please
double check, was not in the prévisualisation ».

## Ce qui se passe

`marketing/app/src/catalogue/main.tsx`, `Booklet` : un livret plié se fait par 4 pages ; un nombre de pages qui n'en est
pas un multiple est « complété de pages blanches à la fin, avant la dernière ». À 14 pages : 2 pages blanches (14 et 15
du livret), dépliées à côté de la page 2 et de la page 3. Même défaut à 10 pages. L'aperçu de l'étape 5 montre les vraies
pages, sans ces blancs. Rien ne prévient à l'étape 5 (dashboard et assistant du Marketing).

## La maquette

`avant-apres.png` (de `avant-apres.html`) ; `avant-livret.png` est la capture de Sam.

| | Question | Reco |
|---|---|---|
| 1 | À 10 ou 14 pages, sur mon imprimante : A (l'étape 5 le dit, « Passer à 12 pages › », pas de téléchargement du livret) ou B (2 pages d'illustration ajoutées au livret) | A |
| 2 | La page d'impression n'imprime jamais de page blanche | oui |
| 3 | Le même message et le même geste dans l'assistant du Marketing | oui |

« Coder A avec les recos » (16/12/2026) : 1 A, 2 oui, 3 oui.

## Code

- **Dashboard, étape 5** (`panel/public/dashboard/catalogue.js`, `livretBlancs`) : « Sur mon imprimante » avec un catalogue
  A5 de 10 ou 14 pages dit en ocre « Un livret plié se fait par 4 pages : à 14 pages, 2 pages resteraient blanches. »,
  propose « Passer à 12 pages › » (le même geste que « Passer à 14 pages » : la paire choisie par l'aperçu du Marketing, ou
  la mise en page ouverte pour choisir deux pages de produits) et « Chez un imprimeur » ; « Télécharger le livret à
  imprimer » reste éteint. Un catalogue de la marque : « Chez un imprimeur » seulement.
- **Page d'impression** (`marketing/app/src/catalogue/main.tsx`, `Booklet`) : un livret dont le nombre de pages n'est pas
  un multiple de 4 n'est plus imprimé avec des pages blanches ; la page dit la même phrase à la place des feuilles.
- **L'assistant du Marketing** n'imprime pas de livret (PDF imprimeur et épreuve seulement) : rien d'autre à changer.

Captures (banc de `../catalogue-pages-libres/banc`, `node run.cjs ./s3.cjs`) : `code-1-etape5.png`,
`code-2-passer-a-12.png` (à 14 pages, #18 n'a plus de paire libre : la mise en page s'ouvre pour choisir deux pages de
produits). La page d'impression n'a pas été rendue au banc (elle lit le document par son lien) : vérifié par le typage et
la construction.
