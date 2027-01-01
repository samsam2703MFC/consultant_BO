# Le film de la médiathèque, repris dans le Social

Maquette du 01/01/2027. Sam, en deux demandes :

> « en sorte de récupérer des morceaux de film dans la médiathèque et des illustrations dynamiques dans la
> médiathèque, pouvoir générer via la médiathèque des posts. »

> « que je puis générer dans le social des posts et des animations et des mini-films en fonction des films de la
> médiathèque. »

C'est le **lot 3** de la spec `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md`, §9.
**Rien n'est codé.** Les écrans de la régie (le tiroir Mini-films, « Créer un mini-film ») sont déjà dessinés et
validés dans `signage/docs/maquettes/films-au-trait/` : ils ne sont pas redessinés ici.

## Les images

| # | Image | Ce que c'est |
|---|---|---|
| 1 | `1-mediatheque-avant.png` | La médiathèque du Marketing telle qu'elle est aujourd'hui. |
| 2 | `2-fiche-video-avant.png` | La fiche d'une vidéo aujourd'hui : « Format : taille inconnue ». |
| 3 | `3-mediatheque-apres.png` | L'après : le filtre du mouvement, la durée sur le badge, l'étiquette sur la tuile. |
| 4 | `4-mediatheque-apres-annote.png` | La même, numérotée, avec sa légende. |
| 5 | `5-fiche-video-apres.png` | La fiche déroulée sur « En faire… ». |
| 6 | `6-carte-post-avant.png` | Créer un post › Trooper, la carte telle qu'elle est aujourd'hui. |
| 7 | `7-carte-post-apres.png` | L'après : « Film » à côté de Photo et Animation, le film, l'instant, le décor. |
| 8 | `8-carte-post-apres-annote.png` | La même, numérotée, avec sa légende. |
| 9 | `9-ce-que-ca-donne.png` | Le post que donnerait un instant de film en fond. **Montage de la maquette**, pas un rendu du moteur. |
| 10 | `10-du-film-au-post.png` | Le film, l'instant choisi, le post : la bande de lecture. |
| 11 | `11-monter-mini-film.png` | « Monter un mini-film » : deux à quatre morceaux, leur fiche, le dépôt. |

## Ce qui est vrai, et ce qui est posé par-dessus

**Vrai, et fabriqué pour cette maquette :**

- Les quatre **illustrations animées** ont été rendues par la régie elle-même, par sa vraie route interne
  `POST /api/v1/films-trait` (le moteur du lot 1, livré le 01/01/2027) : Cerise au crayon (`#8D1D2C`, trace),
  Tarte qui tremble (`#C97B4A`, bouillon), Pomme au crayon (`#2E6E4E`, trace), Biscuits qui tremblent
  (`#6E4A2B`, bouillon). Chacune a son MP4 1080 × 1920, sa version légère 720 × 1280 et son poster.
  **Zéro crédit, zéro euro** : c'est le dessin au trait de la marque, pas de l'IA.
- Le **morceau** « Lunch au bureau » a été coupé pour de vrai, à ffmpeg (`-ss 4 -t 3`), dans la vidéo de campagne
  `commercial/public/commercial/meta/lunch-au-bureau-fr-4x5.mp4` du dépôt.
- Les **douze médias** de la médiathèque ont été déposés par la vraie route
  `POST /api/v1/marketing/media-assets` (+ `PUT …/{id}/thumbnail`) dans une base `marketing_test`, et ce sont
  tous des fichiers du dépôt : aucune donnée inventée, aucun jeu de démonstration
  (`marketing/app/CLAUDE.md`, « Pas de données inventées »).
- Les **instants** de la bande de l'image 10 et de « L'instant » de la carte du post sont de vraies images
  tirées du MP4 de la cerise.
- Les **cartes de post** des images 6 à 8 sont les vraies cartes de l'écran, servies par la vraie API Social
  (banc `docs/maquettes/trooper-siege-tous-magasins/banc/router.php`, Troop simulé), avec leurs vrais visuels
  rendus par le moteur du Social.

**Posé par-dessus, dans le DOM, avec les classes et les styles de l'écran :** tout ce qui porte un liseré vert.
Ce sont des éléments clonés des vrais (`.seg`, `.tagrow`, `.tsg__seg`, `.tsg__puces`, `.media__actions`…), pour
que la maquette montre exactement ce que le CSS de l'écran en fera. Aucun fichier du module n'a été modifié.

**Montage, et dit comme tel :** l'image 9. Elle compose un instant du film (fond, fondu à 40 % sur le crème),
le dessin au trait du produit recoloré en rubis, le logo officiel et les textes dans les polices de la marque
(GC Vank, Gotham). Le moteur de visuels du Social **n'accepte pas encore** une image de film en fond : c'est
précisément ce que §9.5 liste comme manquant. Le visuel des cartes 6 à 8 reste donc celui d'aujourd'hui.

## Zéro mini-film dans la bibliothèque aujourd'hui

Le filtre de l'image 3 dit « Mini-films · 0 », et c'est la vérité : un mini-film est un décor généré
(§9.1), et le compte Higgsfield a **0,08 crédit** au 01/01/2027, sans clé durable dans `erp_cles`. Rien ne peut
être généré. C'est la démonstration de ce que §9.1 affirme : **la bibliothèque se remplit dès aujourd'hui sans
Higgsfield**, avec les illustrations animées (la régie les dessine) et les morceaux (ffmpeg les coupe). Le lot 4
— le décor IA — reste en attente d'une clé et de crédits.

## Les règles qui tiennent la maquette

- **Le produit n'est jamais dans le film.** Le film est un décor ; le produit, le trait, le logo et les textes
  se posent par-dessus. Un film qui montre un produit, un texte ou un logo (une story finie, une vidéo de
  campagne) ne porte pas d'étiquette de mouvement et ne sert pas de fond : c'est pour ça que les films finis de
  la médiathèque n'en ont aucune sur l'image 3.
- **Rien ne part sans le clic.** La médiathèque ne publie pas. Monter un mini-film le dépose dans la
  médiathèque, c'est tout. Un post part par le calendrier, avec sa validation.
- **Instagram garde la photo.** Un post animé part en vidéo sur la Page Facebook ; Instagram reçoit la photo,
  comme aujourd'hui pour les animations.
- **Pas de noir.** Les couleurs sont celles du design system ; la pastille de noir que l'écran propose pour le
  fond d'un post n'est pas offerte pour un film.

## Refaire les images

Il faut trois services, dans cet ordre :

```bash
# 1. L'API du Marketing (base de test, identité de développement)
cd marketing/app
MAR_DEV_AUTH=1 MAR_DEV_USER_ID=1 MAR_DEV_ROLE=BRAND_ADMIN MAR_DB_NAME=marketing_test MAR_DB_USER=root \
  MAR_DB_SOCKET=/run/mysqld/mysqld.sock php -S 127.0.0.1:8000 -t api/public

# 2. La régie (elle rend les illustrations animées)
cd signage && PORT=8080 node server/index.js

# 3. Le banc de l'API Social (Troop simulé)
cd marketing/app/api/social
COCKPIT_DB_NAME=marketing_test COCKPIT_DB_USER=root COCKPIT_DB_HOST=localhost \
  COCKPIT_DB_SOCKET=/run/mysqld/mysqld.sock SOCIAL_SANS_CONNEXION=1 \
  php -S 127.0.0.1:8090 -t public ../../docs/maquettes/trooper-siege-tous-magasins/banc/router.php

# 4. Le front
cd marketing/app && npx vite --port 5173 --host 127.0.0.1
```

Puis, dans ce dossier :

```bash
node capturer-mediatheque.cjs   # images 1, 2, 3, 5
node capturer-carte-post.cjs    # images 6, 7
node capturer-mini-film.cjs     # image 11
python3 -I panneau.py           # images 9, 10
python3 -I annoter.py           # images 4, 8
```

`capturer-mediatheque.cjs` sert les `uploads/` depuis le disque (`page.route`) : `php -S` sert `api/public`, qui
ne les contient pas. Rien n'est ajouté au dépôt pour autant, pas même un lien symbolique.
`panneau.py` écrit ses images intermédiaires dans `/tmp/illus` (à créer).

## La suite

La maquette attend la validation de Sam. Le code ne commence qu'après — sa règle
(spec §8, point 4 : « Les maquettes avant / après de chaque écran touché, avant tout code »).
