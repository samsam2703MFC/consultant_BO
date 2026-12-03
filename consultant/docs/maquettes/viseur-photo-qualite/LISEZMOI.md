# Viseur des photos de contrôle qualité : toujours de face, toujours sous le même angle

Sam, 03/12/2026 : « dans le système de prise de photo pour les contrôles qualité, si la checklist est de contrôle qualité,
dans quelle mesure je peux mettre un blueprint ou viseur sur l'écran (produit droit, pas de prise vue en angle…) », puis
« trouver un moyen que la photo se fasse toujours de face dans le même angle », et « visible directement à l'écran avec un
voyant rouge ou vert, avec des signalétiques pour guider ». Maquettes validées le même jour ; la v1 est livrée (plus bas).

| Écran | Fichier |
|---|---|
| Aujourd'hui (capture réelle de l'app Cuisine) | `avant-camera.jpg` |
| 1 · Loin du modèle : voyant rouge, cadre rouge, flèche, consignes | `a-loin.jpg` |
| 2 · Presque : calque du modèle, redresser de 4° | `b-presque.jpg` |
| 3 · Aligné : tout passe au vert, la photo part seule | `c-aligne.jpg` |
| 4 · Produit à plat (2.2.02, 3.2.01) : cercle et bulle de niveau | `d-plat.jpg` |
| 5 · Juste après la photo : floue ou sombre, reprise immédiate | `e-refus.jpg` |
| Réglage au siège : viseur, angle du modèle, tolérance, photo modèle | `f-reglages.jpg` |
| Planche | `planche.jpg` |

Photos réelles de Gosselies (`../controles-qualite/photos/`, 24/09/2026). La vue « aligné » est la même photo redressée
par une transformation de perspective (`preparer_images.py`) : c'est aussi ce que donnerait le redressement automatique.

## Aujourd'hui

`TFB-Kitchen/src/app/Views/checklist/index.twig` (bloc `#modalCameraWrap`) : la caméra s'ouvre déjà dans la page
(`getUserMedia`), mais l'aperçu est coupé à 220 px (`max-height:220px; object-fit:cover`) : on ne voit pas ce qu'on
photographie. Aucune résolution n'est demandée : la plupart des tablettes rendent alors du 640 × 480. Caméra refusée, la
page passe à l'appareil photo de la tablette (`<input capture>`) : pas de viseur possible dans ce cas. L'autocontrôle
qualité du cockpit (`consultant/public/autocontrole/tablette.js`) ne prend ses photos que par l'appareil natif : il
faudrait le passer à `getUserMedia` pour y mettre le viseur.

## Ce qui est possible

| # | Quoi | Comment | Fiabilité | Effort |
|---|---|---|---|---|
| 1 | Viseur plein écran, aperçu non coupé, photo en 1920 px | `getUserMedia` + résolution demandée | sûr | petit |
| 2 | Voyant rouge / vert, cadre cible, niveau | capteurs de la tablette (`deviceorientation`) | ± 1 à 2° | petit |
| 3 | **Angle du modèle mémorisé** | l'inclinaison de la tablette est gardée quand on prend le modèle ; vert seulement à ± 3° de cet angle | sûr pour la hauteur de visée et le « droit » | petit |
| 4 | Calque du modèle (transparence) | la photo modèle en transparence sur l'image en direct | c'est la personne qui cale | petit |
| 5 | **Cadre rouge « où est le comptoir maintenant » + flèches automatiques** (décalez-vous, reculez, redressez) | image en direct comparée au modèle (OpenCV.js dans la tablette : points remarquables, homographie) | bon sur ce qui ne bouge pas (bords du comptoir, vitre, étiquettes), même quand les produits changent ; à essayer sur les tablettes des magasins | gros |
| 6 | Photo automatique après 1 s de vert | | sûr une fois 2 à 5 en place | petit |
| 7 | Contrôle juste après : floue, trop sombre, reflet | analyse de l'image dans la tablette, hors ligne | sûr | petit |
| 8 | Redressement automatique : une photo un peu de travers est remise exactement dans le cadre du modèle avant l'envoi | l'homographie du point 5 | petits écarts seulement | moyen |

Ce que les capteurs ne mesurent pas : où l'on se tient (gauche / droite) ni la distance (la boussole n'est pas fiable en
magasin). C'est le rôle du 4 (l'œil) ou du 5 (l'analyse d'image). « Produit droit » au sens du produit lui-même (un gâteau
penché, une étiquette tournée) ne se juge pas en direct à l'écran. Un contrôle après coup le peut : le consultant, ou l'IA
déjà utilisée par le contrôle des tâches (trop lente pour tourner en direct à l'écran). L'aide physique la moins chère
reste un repère au sol (où se tenir) devant chaque comptoir : le viseur vérifie, le repère facilite.

Proposition : **v1** = 1, 2, 3, 4, 6, 7 (le voyant marche par l'angle et le calque) ; **v2** = 5 et 8 (flèches
automatiques et redressement), après un essai sur une tablette de magasin.

## Ce qui manque (API TF Buddy)

- Quelles checklists : par leur code (`shared/src/checklists_codes.php`) : 1.1.02 et 1.3.02 (comptoirs), 2.2.02
  (pâtisserie), 3.2.01 (plats traiteur), sur les tâches `requires_photo`.
- La photo modèle : une tâche TF Buddy a déjà `reference_image` (lue par `GET /tasks`, écrite par `PATCH /tasks/{id}` en
  `data_url`). Trois manques :
  1. la lecture de la checklist que fait l'app Cuisine (`/consultant/shops/{s}/checklists/{c}/progress`) ne l'envoie pas ;
  2. elle appartient à la tâche, donc elle est la même pour tous les magasins, alors que chaque magasin a ses propres
     comptoirs : le modèle d'un comptoir doit être **par magasin** ;
  3. rien ne garde le type de viseur, l'angle du modèle ni la tolérance. Et `PATCH /tasks/{id}` remet à zéro les champs
     omis (`product_id`, `requires_photo`, `priority`) : il faut renvoyer la tâche entière.
- Côté résultat, `mark-as-done` prend la photo et une note : rien pour l'angle au moment de la prise, le score
  d'alignement ou « hors conditions », que le contrôle des tâches devrait pouvoir voir.
- Non vérifié d'ici : `GET /tasks` rend 401 depuis la session cloud.

## Tranché (03/12/2026)

1. Rouge = bloquant ? **Non** (Sam : « ok non bloquant »). Le déclencheur reste utilisable et la photo arrive marquée
   « hors conditions » dans la note de la tâche.
2. Photo automatique quand tout est vert : **oui**.
3. Qui prend le modèle : pas encore répondu. En v1, toute personne au poste sur la tablette (le modèle garde qui l'a pris).

## v1 livrée (03/12/2026) : app Cuisine, dépôt TFB-Kitchen

Sam : « un générateur de modèle de blueprint à base de la photo, je mettrai les lignes et frontières avec l'éditeur ».
Captures réelles (la vraie vue checklist, caméra simulée par les photos de Gosselies, capteurs simulés) : `v1/`.

| Écran | Fichier |
|---|---|
| Hors angle : voyant et bord rouges, niveau penché, jauge de visée, « Visez plus haut · 9° » | `v1/1-rouge.jpg` |
| Aligné : tout vert, l'anneau du déclencheur se remplit, la photo part seule | `v1/2-vert.jpg` |
| Prendre le modèle | `v1/3-modele-prise.jpg` |
| Générateur : les lignes droites proposées (pointillés bleus), « Garder les 8 lignes » | `v1/4-generateur.jpg` |
| Vue Plan : les contours de la photo, blanc sur bleu | `v1/5-vue-plan.jpg` |
| Éditeur : lignes, zone, poignées | `v1/6-editeur.jpg` |
| Produit à plat (2.2.02) : la bulle | `v1/7-plat.jpg` |
| Juste après la photo : floue → Reprendre / Garder quand même | `v1/8-refus.jpg` |
| Tablette en paysage | `v1/9-paysage.jpg` |
| Planche | `v1/planche.jpg` |

Ce qui est fait : 1, 2, 3, 4, 6, 7 de la proposition ci-dessus, plus le générateur et l'éditeur du plan (lignes et
zones tracées sur la photo modèle, dessinées ensuite sur l'image en direct). Le 5 et le 8 (flèches automatiques par
analyse d'image, redressement) restent pour une v2.

Où sont les données : le modèle (photo, angle de la tablette, plan) arrive par la lecture que l'app Cuisine fait déjà de
la checklist (`GET /consultant/shops/{s}/checklists/{c}/progress`, un objet `photo_guide` sur chaque tâche à photo) et
s'enregistre par `POST /shops/{s}/tasks/{t}/photo-guide`, **par magasin**. TF Buddy ne sert encore ni l'un ni l'autre :
en attendant, chaque tablette garde ses modèles pour elle. Contrat complet : `TFB-Kitchen/docs/photo-viseur.md`.

Régénérer les captures : `php bin/photo-viseur-test.php` dans TFB-Kitchen (avec `CHECKLIST_FIXTURE_DIR=…`), puis
`python3 v1/preparer_cameras.py <dossier>` et `KITCHEN=… FIX=… CAM=<dossier> node v1/capturer.cjs`.

## Régénérer

Depuis la racine du dépôt : `python3 consultant/docs/maquettes/viseur-photo-qualite/preparer_images.py`, puis
`node consultant/docs/maquettes/viseur-photo-qualite/generer.js` (polices lues dans `KITCHEN=` chemin du dépôt TFB-Kitchen).
La capture « avant » : `avant/` (la vraie vue checklist rendue par le contrôleur de l'app Cuisine, caméra simulée par une
vraie photo de comptoir).
