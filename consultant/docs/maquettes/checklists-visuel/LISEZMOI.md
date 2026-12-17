# Types de visite — le visuel de l'ajout des checklists et des tâches (maquette du 17/12/2026, à valider)

Demande de Sam (17/12/2026) : « au niveau de l'addition des checklists et tâches, j'aimerais retravailler le visuel ».
Écrans : Franchisés › Visites › Types de visite (le type ouvert) et l'assistant du type, étape 3 « Les contrôles ». Rien n'est codé.

- `avant-checklist.png`, `avant-assistant-3.png` : le code actuel, capturé par `../types-visite/assistant/reel.js` (banc local).
- `apres-type.png`, `apres-assistant-3.png` : la proposition, posée dans la vraie page (`apres.js`, banc `../visites-visuel/banc.js`).
- `planche.png` : les quatre côte à côte.

## Ce qui gêne aujourd'hui

1. L'ajout est tout en bas, sous 23 contrôles : il faut descendre pour ajouter, et ce qui est ajouté se perd dans la liste.
2. Le panneau d'une checklist : cases bleues du navigateur, un menu « module » par ligne (tronqué), colonnes serrées qui passent à la ligne.
3. Les colonnes répètent la même valeur sur chaque ligne (« visite seulement », « OK / écart / N/A », « ×1 ») ; l'assistant
   ajoute « Vient de » sur chaque ligne.
4. Les choix (mode, annoncée, rapport, « Une tâche / Une checklist ») sont des aplats verts, pas le sélecteur du design system.
5. « + Module » est en bas, à côté de « Enregistrer ».

## La proposition

1. **Une barre au-dessus des contrôles** : « Contrôles 24 · 6 modules », puis **+ Tâche**, **+ Checklist TF Buddy**, **+ Module**.
   L'ajout s'ouvre juste en dessous, au-dessus de la liste.
2. **Ajouter une checklist** : la recherche, la checklist choisie, ses tâches avec des cases du design system (bordeaux), **un seul
   choix de module** pour toute la checklist (« Période de Fêtes · nouveau module » par défaut), puis « Ajouter 3 tâches ».
3. **La liste** : Contrôle, Photo, Réponse, Score. La valeur habituelle en gris (« OK / écart / N/A », « ×1 », « — » pour pas de
   photo), l'exception en noir (« nombre · °C · 0 à 4 », « obligatoire »). « aussi au magasin » passe sous le nom, seulement quand
   c'est le cas. La poignée ⋮⋮ reste pour glisser.
4. **Les modules** : chaque en-tête se replie d'un clic (›), et « + ici » ajoute une tâche directement dans ce module.
5. **L'assistant, étape 3** : la même liste et la même barre ; la source est écrite une fois, dans l'en-tête du module
   (« d'Hygiène et qualité », « de la checklist 1.2.03 · nouveau module ») ; une ligne décochée passe en gris.
6. Les choix du type (mode, annoncée, rapport) prennent le sélecteur segmenté du design system (§7.6).
7. Rien ne change dans ce qui est écrit dans TF Buddy, ni dans les routes : un changement d'écran (`suivi-tpl.js`,
   `suivi-assistant-tpl.js`, leurs `-vals`, `app.css`).

Régénérer : `node apres.js && node planche.js` (dans ce dossier).
