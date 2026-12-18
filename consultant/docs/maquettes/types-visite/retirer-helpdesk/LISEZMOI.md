# Types de visite — tout retirer, et le formulaire du helpdesk sur la page du lien (maquette du 18/12/2026)

Demandes de Sam (18/12/2026) : « je dois pouvoir tout retirer si nécessaire » (la liste « Contrôles » d'un type), et
« rajouter dans le type de visite : formulaire helpdesk ou pas (toggle) ; si oui il est visible dans le lien partagé de la
réunion ». Écran : Franchisés › Visites › Types de visite, le type ouvert. **Maquette, pas encore codée.**

- `avant-type.png` : le code actuel (copie de `../assistant/reel-type.png`, banc local).
- `apres-type.png`, `apres-vide.png` : la proposition, posée dans la vraie page (`apres.js`, banc `../../visites-visuel/banc.js`).
- `planche.png` : côte à côte. Régénérer : `node apres.js && node planche.js` (dans ce dossier).

## Aujourd'hui

- Retirer un contrôle demande d'ouvrir sa ligne, puis « Retirer du type » dans l'éditeur. Un module ne se retire pas.
- À l'enregistrement, une tâche retirée **sort de la checklist** « Visite · <type> » (`DELETE /operational-framework/checklists/{id}/tasks/{tâche}`) :
  la tâche reste dans TF Buddy, rien n'y est supprimé.
- Un type ne s'enregistre pas sans contrôle (422 « Un formulaire a au moins un contrôle »).
- La page du lien d'une visio montre toujours le formulaire du helpdesk, jusqu'à l'envoi du compte rendu.

## La proposition

1. **Un × au bout de chaque ligne** (gris, rouge au survol) : la ligne sort de la liste, sans ouvrir l'éditeur.
2. **« Retirer le module »** dans l'en-tête de chaque module, à côté de « + ici » : le module et ses lignes sortent.
3. **« Tout retirer »** dans la barre « Contrôles » : la liste se vide (`apres-vide.png`).
4. **Sous « Enregistrer le type »** : ce qui est retiré, et que rien n'est écrit avant l'enregistrement ; **« Tout remettre »**
   rend la liste enregistrée.
5. **Un type vide ne s'enregistre pas** (le bouton grisé, la règle du serveur gardée) : on reconstruit avec + Tâche,
   + Checklist TF Buddy ou + Module, ou on désactive le type. Raison : un type sans contrôle reprendrait l'ancienne checklist du
   cockpit à la visite suivante.
6. **« Formulaire du helpdesk » Oui / Non** dans les réglages du type, « sur la page du lien de la visio » ; Oui par défaut (ce qui
   se fait aujourd'hui) ; grisé quand le mode est « Sur place ». Non : la page du lien n'a plus le formulaire et son envoi est refusé
   (409) ; les sujets de la visio y restent, et la phrase « Une question de plus ? … » sort du courriel. Lu au moment où la page
   s'ouvre (un changement vaut aussi pour les visios déjà planifiées). Le même réglage à l'étape 1 de l'assistant du type.
