# Films au trait — le Marketing du siège (carte du post)

Maquettes du 01/01/2027. **Rien n'est codé** : captures de l'écran réel (Marketing › Créer un post › Trooper),
servi en local, avec le calque proposé posé dessus par le DOM. Aucun fichier de `marketing/app/` n'a été modifié.

## Comment elles sont faites

MariaDB local, base `marketing_test` migrée par `php db/migrate.php`, schéma du Social installé par `socInstall()`,
API du Marketing sur :8000 (`MAR_DEV_AUTH=1`), banc de l'API Social sur :8090
(`docs/maquettes/trooper-siege-tous-magasins/banc/router.php`), Vite sur :5173. Playwright suit le même chemin
que `docs/maquettes/carte-post-textes-animation/capturer.cjs` (Tous › 3 posts › 3 jours › Prépare mes posts),
puis **fige la page rendue en HTML statique**. L'APRÈS est cette page plus un calque qui clone les rangs réels
de la carte : le vrai CSS s'applique.

## Les images

| Fichier | Ce qu'il montre |
|---|---|
| `1-carte-post-avant.png` | La carte du post telle qu'elle est : Photo \| Animation |
| `2-carte-post-apres.png` | La même, avec Film et ses quatre réglages |
| `3-carte-post-apres-annote.png` | La même, annotée |
| `4-carte-post-avant-apres.png` | Les deux côte à côte |

## Ce qu'il faut savoir en les lisant

- **Le visuel de l'AVANT** vient du banc déjà versé au dépôt
  (`docs/maquettes/carte-post-textes-animation/img/texte-haut.jpg`) : le moteur sert ses visuels depuis R2,
  injoignable depuis une session cloud. L'image est donc réelle, simplement servie en local.
- **Dans l'APRÈS la carte parle de la galette** et non de la bûche : le seul film au trait réellement rendu est
  celui de la galette (`docs/maquettes/cm-films/galette_trait.mp4`). La carte suit le film, pour que l'écran
  reste cohérent. Les textes ont été remplacés dans le DOM de la page figée, rien d'autre.
- Le siège **commande** le film, il ne le rend pas : la régie le rend en MP4 1080 × 1350, puis il part dans la
  médiathèque de TF Buddy avec ses étiquettes. Instagram garde la photo, comme pour les animations.

Spécification : `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md`.
