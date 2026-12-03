# L'assistant de la semaine : le chiffre N-1 et la fourchette de budget (maquette, 29/11/2026)

Demande de Sam : « reprendre n-1 + le coefficient de développement (rajouter les grosses commandes de l'année passée s'il
y en a eu, pour info) », « garder la semaine précédente », « le but étant vraiment d'avoir un CA et donc d'avoir une
fourchette de budget disponible (par semaine) et par jour ». Conception : `docs/superpowers/specs/2026-11-29-assistant-chiffre-n1-design.md`.

| Fichier | Ce que c'est |
|---|---|
| `avant.png` | l'étape 1 telle qu'elle est : les vignettes des jours, leurs % sur le budget du mois |
| `apres.png` | **la variante A, choisie** : un tableau sans badge (heures prévues, budget, CA N-1 +6 %, commandes N-1), la colonne Semaine, le pied « CA de la semaine · budget » |
| `v4-badges-ecartee.png` | la version à pastilles, écartée (« éviter les badges, c'est surchargé ») |
| `ecran.png` | **l'écran livré**, étape 1 (même fausse API) : il reprend `apres.png` |
| `ecran-etape3.png` | l'écran livré, étape « Le chiffre » : le CA N-1 +6 %, une proposition qui coupe dans un temps mort habituel |
| `variante-b-barres-ecartee.png` | la variante B, des barres et la fourchette en zone verte, écartée (la zone est trop fine pour se lire) |

**Comment elles sont faites.** Le vrai dashboard, site assemblé servi en local, avec la fausse API des vidéos
(`panel/tools/videos/mock.js`, `mocks/20_equipe.js` : « Magasin démo », prénoms inventés), l'assistant ouvert sur la semaine
du 30 novembre ; la maquette posée par-dessus. Le N-1, le coefficient (+6 %) et les commandes sont **inventés** pour la
maquette.
