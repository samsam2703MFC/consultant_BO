# Audit du dashboard, lot 3 : le personnel et la marge des heures (29/11/2026)

Maquettes avant / après validées le 29/11/2026 (`panel/docs/audit-dashboard-2026-11-29.md`, §1.3 et §4).

| Planche | Avant | Après (validé) |
|---|---|---|
| `planche-personnel.png` | Le personnel en % du CA : trois règles de couleur (Mon équipe 17 / 20 / 22 ; le résultat et « À corriger » 17 / × 1,3 ; le téléphone 17 / + 5) et six noms | La règle de Mon équipe partout (`persNiveau`, `dashboard.js` ; `personnelNiveau`, `shared/src/cibles_reseau.php`), ses paliers envoyés avec les seuils du Résultat (`seuils.personnel`) ; le nom « Personnel » ; les en-têtes d'Année en français |
| `planche-marge-apres-personnel.png` | « Marge nette » voulait dire, dans les heures, ventes − matière − rémunération, et ailleurs le résultat net | « Marge nette » = le résultat net ; dans les heures, « marge après personnel » (marge brute − personnel) |

Le calcul ne change pas : Mon équipe compte toujours la part du salaire garanti payée par le magasin (règle du 27/11/2026).
« À corriger » et le téléphone n'ont pas de noir : au-dessus du palier noir, ils restent rouges.

Au passage, sans effet à l'écran : `jourPieces` ne construit plus que le P&L court et les ventes par catégorie (les cinq
autres cartes servaient l'ancienne vue Jour du bureau) ; `tuileTend`, `j7Texte`, `planningSecteurs` et deux gestionnaires
sans bouton sont retirés.

Vérification : les 35 pages comparées au pixel près avant et après ; seules changent celles des libellés et des couleurs
(Opérationnel, Semaine, Mois, Année, Jour et Semaine au téléphone).

À reprendre côté Formation : les articles `art-dash-ops`, `art-dash-semaine` et `art-dash-mois`
(`formation/data/formation/dashboard-onglets/`) citent encore « Main-d'œuvre » et « Marge nette des heures ».
