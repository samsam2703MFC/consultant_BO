# La vérification du community manager de la marque, pour information (maquette, 17/12/2026)

**Statut : codé le 17/12/2026** (Sam : « Coder la maquette »). L'écran codé : `code/*.png`, `planche-code.png` (avant | code).

Demande de Sam : « faire le même pour l'agent community manager de marque (les mêmes adaptations) ». Ce sont les
adaptations faites le même jour à la charte de l'Assistant IA du dashboard (`panel/docs/maquettes/cm-charte-information`) :
la charte relit avec la fiche du magasin, et elle informe sans bloquer.

L'agent concerné : Trooper, « community manager de la marque » (poste MET-26). Il relit les posts de Trooper et du siège
dans l'application Marketing (`api/social/src/verifcm.php`, écrans `src/views/social/VerificationCm.tsx`).

| Planche | Écran |
|---|---|
| `avant/post.png` · `apres/post.png` | L'écran d'un post : la carte « Vérification du community manager » |
| `avant/reglages.png` · `apres/reglages.png` | Contrôle des posts › Vérification automatique |
| `avant/rapport.png` · `apres/rapport.png` | Contrôle des posts › Rapport de la semaine |
| `planche.png` | Les trois écrans, avant et après côte à côte |

## Ce qui change

1. **La fiche du magasin.** Pour chaque Page du post, l'IA reçoit le nom, l'adresse et les heures d'ouverture du
   magasin (`address`, `hours`, `hoursNl` des boutiques du module). Elle ne signale plus comme invérifiable une adresse
   ou des heures exactes (le cas de Corbais). Elle signale celles qui diffèrent de la fiche.
2. **Pour information.** Le mode « Bloquer » disparaît. Le serveur ne retient plus aucun post à la publication :
   `socVerifRetenu` est retiré de `publish.php`. Un réglage « bloquer » déjà enregistré est lu comme « conseiller ».
   La correction proposée reste, avec « Appliquer la correction », « Garder tel quel » et « Modifier moi-même ».
3. **Les mots.**
   - Le verdict est écrit en couleur, sans badge : « Un point signalé, à votre appréciation » ou « N points signalés ».
   - La colonne de droite d'un contrôle dit « signalé » au lieu de « mineure », « majeure » ou « bloquante ».
   - Les autres textes passent de « à corriger » à « signalé » : la phrase de Trooper, le rapport (tuile « Signalés »),
     son courriel et son export.

## Ce qui ne change pas

La vérification des offres à la publication (`socVerifierOffres` : un prix ou une promotion qui n'est plus exact dans
TF Buddy) n'est pas la charte. C'est un fait du catalogue, et elle continue d'arrêter la publication, comme la
vérification de TF Buddy dans l'Assistant IA.

## Banc

- Les écrans sont les vrais composants (`banc/`, servis par `npx vite` dans `marketing/app`).
- L'API est simulée par `capturer.cjs`. Le post de Corbais (Trooper) est SUPPOSÉ, car le serveur n'est pas joignable
  depuis la session.
- Commandes :
  - `node capturer.cjs avant` : l'état actuel ;
  - `node capturer.cjs apres` : la maquette, retouchée dans le navigateur ;
  - `node capturer.cjs code` : l'état rendu par le code, après le code ;
  - `node capturer.cjs planche` : la planche côte à côte.
