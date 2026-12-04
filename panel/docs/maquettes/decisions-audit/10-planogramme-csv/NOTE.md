**Fait le 04/12/2026 : le téléchargement direct, des deux façons** (`public/dashboard/doc.js:101` le type connu ; `doc.js:78` le filet `text/csv`).
# 10 · Le planogramme (CSV) s'ouvre dans la visionneuse (part 5, C1)

**La question.** Dans Production › Modèle de la semaine › « Liste de production… », le bouton « Planogramme (CSV) » ouvre la visionneuse des PDF. Elle reste vide. Au même moment, Chrome télécharge le fichier sous un nom tiré au sort (au banc : `3f609de2-….csv`). Faut-il le télécharger directement ?

**Le panel TF Buddy** le télécharge directement (`getRawPlanogramCSV`, puis `downloadCsv`). Son nom : `raw_planogram_{du}_to_{au}.csv`. Le dashboard le fait déjà pour le CSV des mouvements de stock (Stock › Mouvements).

**Après.**
- Le fichier arrive sous le nom que le serveur donne : `Planogramme_{du}_{au}.csv` (`dmCsvSortie`, `src/production_tfb.php:553`).
- La fenêtre « Documents du modèle » reste ouverte.
- Aucune visionneuse ne s'ouvre.

**Recommandation : le faire, des deux façons.**
1. Le type connu : `public/dashboard/doc.js:93`, la règle `/[?&]type=(mouvements|planogramme)(&|$)/`. Le fichier part sans faire clignoter la visionneuse.
2. Un filet pour tout `text/csv` : dans `charger` (`doc.js:71`), si `b.type` est un CSV, on le télécharge sous son nom (`nomDe`) et on ferme la visionneuse (`fermer()`). Un futur CSV n'ouvrira jamais un cadre vide.

**Le code.**
- `doc.js:101` : `planogramme` rejoint `mouvements` dans la règle. `doc.js:78` : dans `charger`, un CSV se télécharge sous son nom et la visionneuse se ferme. Rien ne change au serveur, ni dans `production-tfb.js`.
- En passant (`doc.js:75`, `:81`) : une visionneuse fermée pendant la lecture ne se rouvre plus à la réponse, et la réponse d'une pièce remplacée entre-temps est ignorée.
- Vérifié au banc : `capturer.cjs code` (`code.png`) reçoit `Planogramme_2026-11-27_2026-12-03.csv`, sans `#db-doc`. Une pièce hors règle qui répond `text/csv` se télécharge sous son nom, la visionneuse fermée (script de travail, hors dépôt). `node --check doc.js`.

**Incertain.** Rien d'important : le contenu est déjà identique à celui de TF Buddy (même md5, vu en ligne pendant l'audit). Au téléphone, le CSV se télécharge déjà directement.
