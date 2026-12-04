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

**Plan de code.**
- Les deux lignes ci-dessus, dans `doc.js` seulement.
- Rien ne change au serveur, ni dans `production-tfb.js`.
- Test : `node --check panel/public/dashboard/doc.js`. Au banc, `capturer.cjs` vérifie que le téléchargement s'appelle `Planogramme_….csv` et que `#db-doc` est absent.

**Incertain.** Rien d'important : le contenu est déjà identique à celui de TF Buddy (même md5, vu en ligne pendant l'audit). Au téléphone, le CSV se télécharge déjà directement.
