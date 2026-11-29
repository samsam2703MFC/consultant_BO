# Audit du dashboard, lot 2 : la note du jour et le plan d'action (29/11/2026)

Deux fonctions que le nettoyage du lot 2 (code mort de `dashboard.js`, `panel/docs/audit-dashboard-2026-11-29.md` §2) a
trouvées débranchées. Les deux maquettes ont été validées le 29/11/2026.

| Planche | Avant | Après (validé) |
|---|---|---|
| `planche-note-du-jour.png` | La note du jour n'était plus affichée nulle part depuis la fin de l'ancienne vue Jour du bureau (10/10/2026) ; le téléphone la lisait sans la montrer | Sous « La journée » de l'Opérationnel, au bureau : une ligne repliée, puis la carte d'avant (le champ signé, la semaine, la même semaine N-1). Le téléphone ne la lit plus |
| `planche-plan-action.png` | La notification d'une action du consultant (`…/dashboard/?vue=actions`, `consultant/src/visites.php:1430`) ouvrait l'Opérationnel | L'adresse est acceptée (bureau et téléphone) ; « Plan d'action » dans le rail, La journée, après Tâches (et dans la rangée d'onglets sans rail) |

Captures du vrai dashboard sur la fausse API des vidéos (`panel/tools/videos/`, données fictives) : `note-*.png`,
`actions-*.png`. La fausse API sert maintenant la note du jour (`mocks/10_ops.js`) et le plan d'action
(`mocks/30_visites.js`).

Vérification : les 35 pages (24 au bureau, 11 au téléphone) comparées au pixel près avant et après. Seuls changent
l'Opérationnel (la ligne de la note, 61 px) et l'entrée du rail.
