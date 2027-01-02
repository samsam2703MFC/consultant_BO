# La génération du décor — avant / après (régie, signage)

Maquettes du 02/01/2027, demande de Sam : « Fais les maquettes avant/après du panneau de génération ».

Contrairement aux maquettes de `films-au-trait/`, **tout ce qui est montré ici est codé** : le lot 4 est livré
(commit `6b50650f`). Ce ne sont donc pas des propositions mais des captures de l'écran réel, avant et après, pour
montrer ce qui a changé dans « Créer un mini-film ».

## Ce qui change

| | Avant (01/01) | Après (02/01) |
|---|---|---|
| Le solde relevé | **interdit** : « pas assez : la génération est fermée » | **prévient** : « Higgsfield peut refuser » |
| Ce qui ouvre la génération | rien — le bouton ne partait jamais | la clé sur le serveur (`SIG_HIGGSFIELD_KEY`) |
| Le décor | n'existait pas | un bloc « Le décor » : il se regarde avant d'être posé |
| Le bouton, une fois prêt | — | « Poser le décor dans le film », qui le range aussi dans la médiathèque |
| Un refus de Higgsfield | — | répété tel quel, à la place du décor, et le bouton repart |

Ce qui ne change pas, et c'est voulu : le motif, le fond, la durée, les étiquettes, et surtout **la consigne**, qui
reste écrite par la régie et close par « Aucun objet, aucune personne, aucun texte, aucun logo. » Elle est en plus
**réécrite côté serveur** avant l'envoi (`minifilmDemande`), pour que cette clause tienne même si le navigateur l'a
perdue.

## Les images

| Fichier | Ce qu'il montre |
|---|---|
| `1-avant-generation-fermee.png` | L'avant : le bouton gris, « pas assez : la génération est fermée » |
| `2-apres-sans-cle.png` | L'après sans clé sur le serveur : fermé aussi, mais l'écran dit **laquelle** manque |
| `3-apres-en-cours.png` | « Le décor se fait… une à deux minutes » |
| `4-apres-pret.png` | Le décor rendu, encadré et borné en hauteur, et « Poser le décor dans le film » |
| `5-apres-refus-higgsfield.png` | Le refus de Higgsfield (crédits), dit une fois, à la place du décor |
| `6-avant-apres-annote.png` | L'avant et l'après côte à côte, annotés |

## Comment elles sont faites

Trois régies en local, sur trois ports et trois bases SQLite jetables :

```
# l'AVANT : le dépôt au commit d'avant le lot 4
git worktree add --detach /tmp/avant 5352b2f0
cd /tmp/avant/signage && ln -s <depot>/signage/node_modules node_modules
PORT=8081 BASE_PATH=/signage SIG_DEMO=1 SIG_DB=/tmp/avant.db node server/index.js

# l'APRÈS sans clé
PORT=8082 BASE_PATH=/signage SIG_DEMO=1 SIG_DB=/tmp/sanscle.db node server/index.js

# l'APRÈS avec clé, contre le faux Higgsfield du banc d'essai
PORT=8080 BASE_PATH=/signage SIG_DEMO=1 SIG_DB=/tmp/apres.db \
  SIG_HIGGSFIELD_KEY='essai-id:essai-secret' SIG_HIGGSFIELD_BASE='http://127.0.0.1:9800' node server/index.js

node capturer-panneau.mjs 8081 1-avant-generation-fermee.png ferme
node capturer-panneau.mjs 8082 2-apres-sans-cle.png          ferme
node capturer-panneau.mjs 8080 3-apres-en-cours.png          encours
node capturer-panneau.mjs 8080 4-apres-pret.png              pret
node annoter.mjs
```

Le refus (`5-…`) se prend en pointant le réglage `minifilm_endpoint` sur un chemin que le faux serveur refuse par un
403 — c'est exactement ce que répond Higgsfield quand les crédits manquent.

`capturer-panneau.mjs` ouvre le panneau **par sa vraie porte** (`filmEditorCard`, tiroir ouvert sur l'onglet
Mini-films) : la base de démonstration n'a pas de magasin, donc l'assistant de campagne ne passe pas son étape
« Où » et le panneau n'est pas atteignable par des clics. Le composant, le CSS et les réponses de l'API sont
ceux du dépôt ; rien n'est redessiné. `annoter.mjs` ne fait que poser les pastilles et la légende À CÔTÉ des
captures, jamais par-dessus le texte qu'elles désignent.

Les deux scripts prennent Playwright du conteneur (`PW_DIR` pour un autre) et écrivent dans leur propre dossier
(`SORTIE` pour un autre).

## Ce qu'elles ne montrent pas

Le décor de `4-apres-pret.png` sort du **faux** Higgsfield du banc d'essai — un aplat abricot, pas une vraie volute
de vapeur : le compte est au plan gratuit avec 0,08 crédit, et l'hôte `api.higgsfield.ai` n'est de toute façon pas
joignable depuis une session cloud. Ce que ces captures prouvent, c'est l'écran et le chemin complet ; la beauté du
décor, elle, se verra le jour où la vraie clé sera posée sur le serveur.
