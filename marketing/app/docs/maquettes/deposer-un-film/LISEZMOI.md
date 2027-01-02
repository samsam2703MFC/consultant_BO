# Déposer un film, le morceler, le taguer, l'envoyer vers la médiathèque

Ce dossier tient **deux séries** : la maquette du 01/01/2027, faite avant d'écrire une ligne, et les captures du
02/01/2027, prises une fois l'écran livré (demande de Sam : « Fais la même chose pour le panneau Déposer un film »).
Les images livrées sont en bas, sous « Ce qui est livré ».

La maquette du 01/01/2027 répondait à la demande de Sam : « Rajoute la possibilité de uploader une vidéo, de la
morceler, la taguer et l'envoyer vers la médiathèque. » Elle a été validée, puis codée (commits `b26c2dfd`, le socle,
et `5352b2f0`, l'écran).

Les écrans « avant » sont de vraies captures de l'application (banc local, base `marketing_banc_test`). Les écrans
« après » de CETTE série sont des maquettes, faites DANS l'application réelle : la coquille de l'assistant d'import (`.imp__*`) est celle qui est en
ligne, seul son contenu est réécrit. Les images du film sont les vraies images du média n° 6 de la médiathèque
(« Lunch au bureau — campagne », 15 s), tirées par ffmpeg : rien n'est inventé.

## Avant

| Image | Ce qu'on voit |
|---|---|
| `1-avant-mediatheque.png` | La médiathèque telle quelle. On peut déjà y glisser une vidéo (MP4, MOV, WebM, 45 Mo), mais le bouton dit « Importer des photos », et une vidéo déposée y arrive seule, sans rien autour. |
| `2-avant-fiche-video.png` | La fiche d'une vidéo, avec « En faire… » (lot 3 du 01/01/2027) : **un** morceau à la fois, de la seconde x à la seconde y. Pour en tirer quatre, il faut recommencer quatre fois. |
| `3-avant-assistant-import.png` | L'assistant d'import des photos : trois étapes, « Les photos », « Les étiquettes », « L'import ». Il refuse les vidéos (`IMAGE_TYPES`). |

Et pour envoyer tout ça dans la médiathèque de TF Buddy, il n'y a **aucun bouton** : c'est le workflow GitHub
« Marketing — verser la médiathèque dans TF Buddy », ou le script `marketing/bin/verser_medias.php` avec un plan JSON
écrit à la main. Sam ne peut pas le faire lui-même.

## Après

| Image | Ce qu'on voit |
|---|---|
| `8-apres-barre-mediatheque.png` | Un bouton de plus dans la barre : **« Déposer un film »**, à côté de « Importer des photos ». |
| `4-apres-1-le-film.png` | **1 · Le film.** On glisse un fichier. L'écran dit sa taille, son format et sa durée, et dit tout de suite la règle : le film entier reste ici, ce sont ses morceaux qui partent chez TF Buddy (40 Mo par fichier chez lui). |
| `5-apres-2-les-morceaux.png` | **2 · Les morceaux.** Le film seconde par seconde, et les morceaux marqués dessus. Sous la frise, un tableau : ce qu'on voit, ici ça commence, ici ça finit, la durée. « + Un morceau de plus ». C'est **la régie** qui coupera, celle qui fait déjà les films des écrans. |
| `6-apres-3-les-etiquettes.png` | **3 · Les étiquettes.** En haut, ce qui vaut pour tout le lot (usage, mouvement, moment, saison, catégorie, boutique, étiquettes libres). En bas, chaque morceau : son nom, son produit s'il en montre un. La phrase sous chaque carte dit ce que ça entraîne : un morceau qui montre un produit sert à un post, pas de décor à un mini-film (§9.4 : « le produit n'est jamais dans le film »). |
| `7-apres-4-l-envoi.png` | **4 · L'envoi.** Les morceaux sont coupés, rangés dans la médiathèque du Marketing, puis envoyés dans celle de TF Buddy, chacun avec son résultat et son numéro. Rien n'est publié. |

## Ce que ça change vraiment

1. **Quatre verbes, un seul écran.** Aujourd'hui : déposer (médiathèque), morceler (un par un, dans la fiche),
   taguer (un par un, dans la fiche), envoyer (impossible sans développeur). Demain : les quatre à la suite.
2. **Le morcelage est un lot.** Un film donne ses quatre morceaux en une fois, avec une coupe qu'on voit sur la frise.
3. **L'envoi vers TF Buddy devient un bouton.** Il suit la voie éprouvée du 12/12/2026 (multipart par cURL, l'image de
   la vidéo en `poster`, ses dimensions, **jamais le champ `cutout`**, puis un second POST pour les étiquettes), celle
   que `marketing/bin/verser_medias.php` emploie déjà en ligne de commande.
4. **Rien ne se publie.** Ces écrans fabriquent et rangent. C'est toujours un clic dans le Social qui publie.

## Ce qu'il fallait trancher, et ce qui a été fait (tranché le 01/01, codé le 01-02/01/2027)

- **La taille.** La médiathèque accepte 45 Mo par vidéo aujourd'hui ; un film de téléphone ou d'agence en fait souvent
  bien plus. Faut-il monter cette limite ici (le fichier reste sur notre serveur), sachant que chez TF Buddy la borne
  reste 40 Mo pour ce qui part ?
- **L'envoi, tout de suite ou plus tard.** Soit le bouton envoie à TF Buddy dans la foulée (la maquette), soit il range
  ici et l'envoi suit la file habituelle. La maquette montre le premier : c'est ce que « et l'envoyer vers la
  médiathèque » demande.
- **Le son.** Les morceaux gardent-ils le son du film, ou partent-ils muets comme les films des écrans ?

Les trois réponses, telles qu'elles sont dans le code :

- **La taille** suit le serveur : `MediaStore::videoMaxBytes()` prend le plus grand des 45 Mio historiques et de ce
  que `post_max_size` accepte, moins une marge. Pour des films plus lourds on relève `post_max_size` et
  `memory_limit` et la médiathèque suit toute seule. Chez TF Buddy la borne reste 40 Mo, et ce sont les morceaux qui
  partent, jamais le film entier.
- **L'envoi part tout de suite** : le bouton coupe, range et envoie en une fois (`POST /siege/films/lots`), et
  **un refus n'arrête pas les autres** — chaque morceau rend sa ligne.
- **Le son** : une coupe garde celui du film dont elle sort (`-map 0:a?` côté régie : le « ? » laisse passer un film
  muet sans rien inventer). Seul un montage de plusieurs films reste muet.

## Refaire ces images

```
# le banc : API 8000, Vite 5173 (voir marketing/app/CLAUDE.md)
node capturer-avant.cjs      # 1, 2
node capturer-assistant.cjs  # 3
node capturer-apres.cjs      # 4 à 7
node capturer-barre.cjs      # 8
```


---

# Ce qui est livré (02/01/2027)

L'écran existe depuis les commits `b26c2dfd` et `5352b2f0`. Ces images-ci ne sont donc plus des propositions : ce
sont **des captures du vrai écran**, conduit de bout en bout — un film déposé, une frise demandée à la régie, quatre
morceaux coupés, étiquetés, rangés et envoyés. Elles documentent ce qui a changé ; elles ne décident plus rien.

| Fichier | Ce qu'il montre |
|---|---|
| `16-livre-avant-apres-annote.png` | **La planche** : l'avant et l'après côte à côte, annotés. C'est celle à regarder d'abord. |
| `9-livre-avant-barre.png` | AVANT · la barre de la médiathèque, sans « Déposer un film » |
| `10-livre-avant-assistant-photos.png` | AVANT · l'assistant d'import : trois étapes, PNG/JPEG/WebP/GIF/AVIF, pas de vidéo |
| `11-livre-apres-barre.png` | APRÈS · la même barre, avec « Déposer un film » |
| `12-livre-apres-1-le-film.png` | APRÈS · 1 · Le film, avec ce que le serveur a lu dedans (1080 × 1350, 15 s, 4,5 Mo) |
| `13-livre-apres-2-les-morceaux.png` | APRÈS · 2 · La frise seconde par seconde, rendue par la régie, et quatre morceaux |
| `14-livre-apres-3-les-etiquettes.png` | APRÈS · 3 · Les étiquettes du lot, puis celles de chaque morceau |
| `15-livre-apres-4-l-envoi.png` | APRÈS · 4 · L'envoi : une ligne par morceau, avec son numéro chez TF Buddy |

## Ce que ces captures ne montrent pas

Deux choses, et elles sont dites sur la planche :

1. **Les morceaux sont partis vers un FAUX TF Buddy** (un petit serveur du banc, qui répond ce que répond TF Buddy),
   pas vers la vraie médiathèque. On ne verse pas des essais chez TF Buddy : les numéros 4201 à 4204 sont ceux du
   faux. Le chemin, lui, est le vrai — `POST /api/v1/marketing/media-assets/{id}/tfbuddy`, `MediaTfbService::pushOne`.
2. **La liste des produits du webshop est vide sur le banc** : elle demande le compte admin TF Buddy, que le banc n'a
   pas. L'écran le dit lui-même, et c'est son vrai comportement quand le webshop n'est pas joignable ; en ligne,
   « Il montre » est la liste des produits.

## Refaire ces images

Le banc, quatre services et une base jetable :

```
# la base et l'API du module (identité de développement, compte TF Buddy du banc)
MAR_DEV_AUTH=1 MAR_DEV_USER_ID=1 MAR_DEV_ROLE=BRAND_ADMIN MAR_DB_NAME=marketing_banc_test \
  MAR_ERP_API_BASE=http://127.0.0.1:9900 MAR_ERP_API_TOKEN=… MAR_SERVICE_TOKEN=… \
  php -S 127.0.0.1:8000 -t api/public
# le « public » : les fichiers déposés ET l'API sous le même hôte, comme Apache en ligne
php -S 127.0.0.1:8002 -t public <routeur qui sert public/ puis api/public/index.php>
# l'API Social (SOCIAL_SANS_CONNEXION=1, base du banc), la régie, le faux TF Buddy
php -S 127.0.0.1:8001 -t api/social/public api/social/public/router.php
(cd signage && PORT=8080 BASE_PATH=/signage node server/index.js)
php -S 127.0.0.1:9900 <faux TF Buddy>
npm run dev                       # Vite, 5173

node capturer-livre.cjs .         # 11 à 15
node capturer-livre-avant.cjs .   # 9 et 10, depuis un worktree au commit 9da6b85c sur le port 5174
PW_DIR=… node annoter-livre.mjs   # 16
```

Trois réglages du banc, dans `mar_variable` (module `social`) : `marketing_media_api` vers l'API du module,
`marketing_service_token_file` vers le fichier du jeton de service, et `url_publique` vers le « public » du banc —
c'est lui que le module met dans les adresses des fichiers, et c'est par là que la régie va chercher le film.
`capturer-livre.cjs` relaie lui-même `/marketing/social/**` vers le port 8001 : le proxy de Vite ne connaît que
`/api` et `/erp`.
