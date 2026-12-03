# Le lien de la vidéo d'explication, à côté du titre de la page

**Statut : validée et codée le 03/12/2026, variante B** (« mettre une icône avec le commentaire au survol »), **puis
en rouge, R2** (« en rouge (comme YouTube) », puis « 2 » : le bouton de lecture dans le Ruby de la marque). Les
captures `code-*.png` montrent le code ; les captures numérotées sont la maquette.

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

## Tranché le 03/12/2026

1. **B** : l'icône seule, dans le petit carré neutre du rail ; au survol (ou au clavier), « Vidéo d'explication · durée ».
2. **Toutes les pages qui ont une vidéo** (la proposition, sans objection) : la barre de titre commune et Trésorerie, qui a
   son propre titre. Sans vidéo (Livraison, Plan d'action, Bon de commande, Réclamations) : pas d'icône.
3. **Rien au téléphone**, comme le carré du rail.
4. **En rouge, R2** (même jour) : la forme du bouton de lecture de YouTube (rectangle arrondi, triangle blanc plein),
   dans le Ruby de la marque plutôt que le rouge vif de YouTube (R1). `0-rouge-avant-apres.png`, `6-*` à `8-*`,
   `capturer-rouge.js`.

## Le code

- `public/dashboard/dashboard.js` : `titreTuto(vue)` pose la place (`.db-tu-vid`, `data-vue`) à côté du titre
  (`.db-vt-l`) ; `public/dashboard/tresorerie.js` fait de même à côté de « Plan de trésorerie ».
- `public/dashboard/tutos.js` : `DashTutos.lien(vue)` rend l'icône (la vidéo de page de la vue, un mode d'emploi avant un
  module de formation) ; `remplir()` la pose dès que le registre est lu ; le clic ouvre le lecteur sur elle.
- `public/dashboard/tutos.css` : l'icône (Ruby, triangle blanc) et son texte au survol (`data-tip`), rien au téléphone (`#dash.mob`).
- Test : `php panel/bin/tests_videos.php`. Captures : `node panel/docs/maquettes/video-titre/capturer-code.js`.

| Capture du code | Ce qu'elle montre |
|---|---|
| `code-1-reseaux-survol.png` | Réseaux sociaux : l'icône, « Vidéo d'explication · 1 min » au survol |
| `code-2-semaine-survol.png` | Semaine : la même icône, la durée de sa vidéo |
| `code-3-tresorerie-survol.png` | Trésorerie : à côté de « Plan de trésorerie » |
| `code-4-tournees-sans-video.png` | Tournées : pas de vidéo, pas d'icône |
| `code-5-clic-lecteur.png` | Le clic : le lecteur ouvert sur la vidéo de la page |
| `code-6-telephone.png` | Le téléphone : rien |
