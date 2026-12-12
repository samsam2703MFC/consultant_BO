# Maquettes — Manuel opératoire dans le CRM (4 nov. 2026)

Demande du client : « rajouter dans le CRM le module Manuel opératoire qui reprend les SOP
opérationnelles, intégré dans le rail (Manuel opératoire) avec édition ; l'output sera sur une
application tablette ; renvoyer du manuel opératoire vers les formations et le guide de
formation » — trois maquettes, puis « combine les 3, édition dans le CRM, code-le ».

- `maquette-A.png` — Classeur : sommaire à gauche, la procédure à droite (CRM et tablette).
- `maquette-B.png` — Pas à pas : étapes en cartes (CRM), une étape par écran (tablette).
- `maquette-C.png` — Ma journée : matrice procédure × poste (CRM), la journée du poste (tablette).

Retenu : les trois ensemble — l'éditeur de A avec les étapes en cartes de B et la vue « par poste
et moment » de C dans le CRM ; sur la tablette, « Ma journée » (C) à l'arrivée, le classeur (A)
et le pas à pas (B). Voir CLAUDE.md, « Manuel opératoire ».

Régénérer : `python3 generer.py` (pages dans `a/`, non versionné), puis
`node captures.js` (Playwright ; `DSF=2` pour une capture en double définition).
