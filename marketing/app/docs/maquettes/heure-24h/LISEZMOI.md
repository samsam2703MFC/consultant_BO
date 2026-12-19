# L'heure en 24 h

18/12/2026. Sam : « mettre le date picker en format 24:00 ».

Le champ d'heure natif du navigateur (`<input type="time">`) suit la langue du système : sur un poste réglé en anglais,
il affiche « 11:00 AM », et l'écran coupe « AM » (`avant.png`). `src/components/Heure24.tsx` le remplace par une liste
« HH:MM » qui s'affiche partout pareil (`apres.png`, même navigateur réglé en anglais).

- La liste avance par quart d'heure, dans les bornes du champ : de 06:00 à 22:00 pour les cartes de Trooper, ou les
  heures permises au magasin. « Planifier » (PostView) avance par 5 minutes.
- Une heure déjà enregistrée hors de ce pas reste dans la liste.
- La valeur reste « HH:MM », comme celle du champ natif.
- Les écrans changés : les cartes de Trooper (siège et magasin), Publier, l'édition d'un post de Trooper, Planifier, la
  plage d'une publicité, le repost, la passe de vérification, les heures permises d'un franchisé. Dans le panneau du
  community manager, « Autre date » a maintenant un champ de date et cette liste d'heures (avant : `datetime-local`).

`node capturer.cjs avant | apres`, sur le banc de `../posts-en-lignes-fr-nl/capturer.cjs`.
