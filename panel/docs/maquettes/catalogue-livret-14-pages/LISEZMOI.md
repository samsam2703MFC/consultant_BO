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
