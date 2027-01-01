# Les films au trait du Community manager — démonstration (01/01/2027)

Demande de Sam du 01/01/2027 : verser dans l'agent Community manager (MET-26) les nouveautés des films
« illustrations animées comme dans Red Bull », intégrer Higgsfield dans la régie (Marketing en magasin), et en faire une
bibliothèque de mini-films dans la médiathèque de TF Buddy.

**Conception : `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md`. Rien n'est codé.**

## Ce qu'il y a ici

| Fichier | Ce que c'est |
|---|---|
| `galette_trait.mp4` | le film, 1080 × 1920, 8 s, 240 images |
| `galette_trait_leger.mp4` | sa version légère pour Facebook : 720 × 1280, H.264 **Main 3.1**, piste AAC — celle qui passe chez Sam (règle du 28/12/2026) |
| `planche.png` | cinq images du film, de gauche à droite |
| `film.html` | la scène : la **grammaire du film au trait**, rejouable à l'instant t (`window.seek(t)`) |
| `rendre.cjs` | le rendu image par image — la méthode de la régie (`signage/server/story-render.js`) |
| `preparer.sh` | les médias : illustrations et polices du design system, et Playwrite NZ (npm) |

## Ce qui est vrai, ce qui est un exemple

**Vrai**
- **Tout vient du design system** : la couronne (`illus/seasonal/epiphany-galette-des-rois.png`), la galette
  (`demo-tart.png`), le logo officiel, les polices GC Vank, Gotham et Playwrite NZ, la palette crème `#F5EFE4`,
  Ruby `#8D1D2C`, abricot `#F2C9A0`. **Aucun noir**, nulle part.
- **Aucune IA n'a servi** : pas un appel à Higgsfield. Le film au trait ne dépend pas de lui — c'est voulu, et c'est ce
  que cette démonstration prouve.
- **Les règles tenues** : étiquette en rectangle aux coins arrondis (jamais une pastille) ; ni prix ni nom de magasin ;
  un seul produit ; logo officiel jamais déformé ; tout entre 250 px et 1620 px, les bandes qu'une story masque.
- **La méthode de rendu** est celle de la régie : un Chromium sans écran rejoue la scène à chaque instant, ffmpeg en
  fait le MP4. La même scène donne toujours le même film.

**Exemple**
- le sujet (la galette des rois) et ses textes ;
- **la galette est l'illustration au trait du design system**, pas la vraie photo : l'hôte des photos du webshop
  (`…r2.dev`) est refusé depuis une session cloud. En production, la vraie photo détourée de TF Buddy se pose à cette
  place — c'est la règle de Sam du 27/12/2026.

## La grammaire (ce qu'il faut verser dans l'agent et dans la régie)

Six gestes, tous rejouables à l'instant t. Le code de chacun est en tête de `film.html`.

| Geste | Ce qu'il fait |
|---|---|
| `tracer` | le trait apparaît comme sous un crayon (un dégradé à biseau balaye le masque) |
| `bouillon` | la main qui tremble : le trait saute entre trois dessins, 10 fois par seconde |
| `ecrire` | le manuscrit s'écrit de gauche à droite |
| `entrer` | un texte monte en fondu |
| `respirer` | l'échelle oscille de ±1 %, rien n'est figé |
| `poser` | un calque se range d'une position à l'autre |

L'illustration est un **masque** : le PNG porte le trait, la couleur vient du fond. Toute illustration du design system
se recolore donc dans la palette sans être redessinée.

## Refaire le film

```bash
bash preparer.sh
python3 -m http.server 8899 &
NODE_PATH=/opt/node-tools/node_modules node rendre.cjs film.html 1080 1920 galette_trait.mp4 "f1.png:1.2,f5.png:7.6"
```

La version légère : la commande est en pied de `preparer.sh`.
