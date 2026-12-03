# Le lien de la vidéo d'explication, à côté du titre de la page

**Statut : maquette, en attente de validation (03/12/2026).**

Le 03/12/2026, sur une capture de Réseaux sociaux où il a posé un carré jaune juste après le titre, Sam a demandé :
« à côté de la marque jaune, mettre le lien de la vidéo directe d'explication ».

Lecture retenue : la barre de titre commune du dashboard (le magasin en kicker, le titre de la page) porte, juste après
le titre, un lien vers la vidéo d'explication de cette page (le registre `public/dashboard/videos/videos.json`, la vidéo
de niveau page dont `vues` contient la page ouverte). Un clic ouvre le lecteur des vidéos directement sur elle, et elle
démarre (`DashTutos.ouvrir(id)`, le même lecteur que le carré du rail). Une page sans vidéo n'a pas de lien.

| Capture | Ce qu'elle montre |
|---|---|
| `0-avant-apres.png` | Le haut de la page, l'un sous l'autre : aujourd'hui, A, B |
| `1-avant-reseaux.png` | Réseaux sociaux aujourd'hui : le titre seul |
| `2-apres-a-reseaux.png` | A (proposée) : « Vidéo d'explication · 1 min », en toutes lettres, Ruby, l'icône de la vidéo |
| `3-apres-b-reseaux.png` | B : l'icône seule dans un petit carré neutre (celui du rail), le texte au survol |
| `4-apres-a-semaine.png` | A sur une autre page (Semaine) : le même lien, la durée de sa vidéo |
| `5-apres-clic-lecteur.png` | Après le clic : le lecteur ouvert sur la vidéo de Réseaux sociaux |

Captures : le vrai dashboard avec la fausse API des vidéos (`panel/tools/videos/`, Magasin démo, données fictives).
L'espace boutique du Marketing n'est pas dans ce dépôt : son cadre reste vide ici. Le lien est posé dans la page pour
la capture. `node panel/docs/maquettes/video-titre/capturer.js`, le site assemblé servi sur 127.0.0.1:8099.

## À trancher

1. **A ou B ?** A est proposée : on voit tout de suite qu'il y a une vidéo et combien de temps elle dure.
2. **Toutes les pages qui ont une vidéo, ou Réseaux sociaux seulement ?** Proposé : toutes les pages qui ont la barre de
   titre commune et une vidéo. Trésorerie et Plan d'action ont leur propre titre ; seule Trésorerie a une vidéo.
   Proposé : le même lien à côté de son titre.
3. Au téléphone : rien, comme le carré du rail (décision du 23/11/2026).
