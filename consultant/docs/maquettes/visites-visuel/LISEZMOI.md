# Franchisés › Visites — le visuel de la gestion des visites (maquette du 17/12/2026, à valider)

Demande de Sam (17/12/2026) : « améliorer le visuel de la gestion des visites » dans le cockpit, Franchisés › Visites.
Rien n'est codé : capture de l'état actuel, maquette, puis validation.

- `avant.png` : l'écran tel qu'il s'ouvre aujourd'hui (code réel du dépôt, API simulée).
- `apres-a-traiter.png`, `apres-creer.png` : la proposition, posée dans la vraie page (rail, polices, couleurs gardés).
- `planche.png` : les trois côte à côte.

## Ce qui gêne aujourd'hui

1. Une seule barre mêle trois sortes d'onglets : les visites qui attendent (une par onglet, sur deux lignes, plus une liste
   « + 1 autre »), « Créer une visite », et les vues (Points décidés, Non signées, Types de visite, Contrôles).
2. L'écran s'ouvre sur « Créer une visite », pas sur ce qui attend le bureau.
3. Les états sont écrits dans des pastilles (« étape 1 / 6 », « rapport à adapter », « avant jeu 17/12 16:00 »).

## La proposition

1. **Une barre, une ligne** : un sélecteur segmenté (À traiter · Points décidés · Non signées · Types de visite · Contrôles),
   puis à droite « relu à », Relire et le bouton **+ Créer une visite**.
2. **« À traiter » s'ouvre d'abord** : un tableau des visites qui attendent, groupées par étape (rapports à adapter, dossiers
   à préparer, sur la tablette), la plus pressée en haut ; Magasin (point du feu), Visite, Où elle en est, Échéance,
   Consultant, et l'action (« Adapter le rapport › », « Finir le dossier › », « Ouvrir › »). Seule la couleur du texte dit
   l'urgence (rouge : délai court, en retard, pas faite ; vert : en visite).
3. Une ligne ouverte prend un onglet dans le sélecteur, à côté de « À traiter », fermé par ×.
4. « Créer une visite » ne change pas (étapes, magasins, fiche) ; seule la barre au-dessus change.
5. Même données, mêmes routes (`GET /suivi/tableau`) : un changement d'écran seulement (`suivi-vals.js`, `suivi-tpl.js`, `app.css`).

Régénérer : `node avant.js && node apres.js && node planche.js` (dans ce dossier ; php et Playwright requis).
