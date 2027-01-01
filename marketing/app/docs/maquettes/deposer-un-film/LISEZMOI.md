# Déposer un film, le morceler, le taguer, l'envoyer vers la médiathèque

Maquette **avant / après**, faite le 01/01/2027 après la demande de Sam : « Rajoute la possibilité de uploader une
vidéo, de la morceler, la taguer et l'envoyer vers la médiathèque. » **Rien n'est codé : ces images attendent sa
validation.**

Les écrans « avant » sont de vraies captures de l'application (banc local, base `marketing_banc_test`). Les écrans
« après » sont faits DANS l'application réelle : la coquille de l'assistant d'import (`.imp__*`) est celle qui est en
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

## Ce qu'il faut trancher, et que la maquette ne décide pas

- **La taille.** La médiathèque accepte 45 Mo par vidéo aujourd'hui ; un film de téléphone ou d'agence en fait souvent
  bien plus. Faut-il monter cette limite ici (le fichier reste sur notre serveur), sachant que chez TF Buddy la borne
  reste 40 Mo pour ce qui part ?
- **L'envoi, tout de suite ou plus tard.** Soit le bouton envoie à TF Buddy dans la foulée (la maquette), soit il range
  ici et l'envoi suit la file habituelle. La maquette montre le premier : c'est ce que « et l'envoyer vers la
  médiathèque » demande.
- **Le son.** Les morceaux gardent-ils le son du film, ou partent-ils muets comme les films des écrans ?

## Refaire ces images

```
# le banc : API 8000, Vite 5173 (voir marketing/app/CLAUDE.md)
node capturer-avant.cjs      # 1, 2
node capturer-assistant.cjs  # 3
node capturer-apres.cjs      # 4 à 7
node capturer-barre.cjs      # 8
```
