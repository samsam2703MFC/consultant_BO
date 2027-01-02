# Maquette — L’année, ses trimestres, ses périodes et ses gammes (02/01/2027)

Une **maquette manipulable**, pas des captures : `index.html` s’ouvre seul, sans serveur, et tout s’y glisse.
Elle prolonge `../marketing-par-le-calendrier/`, qui montrait la structure en images.

## La demande de Sam

> « je veux pouvoir avec un assistant créer une année (elles sont toutes les mêmes) — créer une année, ensuite une
> année est composée de 4 trimestres. Dans chaque trimestre je peux décider une période pour une action spéciale
> type fête des mères, puis chaque action qui a un tag dans la médiathèque, une illustration, des produits reliés,
> des promotions reliées. Ensuite tu as des gammes de produits qui commencent et finissent entre deux trimestres
> (c’est des gammes de produits) liées aux produits. Ton calendrier fait, tu peux commencer à créer pour chaque
> trimestre, période, gamme, les posts et calendrier marketing qui est alors relié aux bâches, signages, posts,
> films, illustrations — et donc rétro-calendrier pour que tout soit fait à temps. »

Puis : « fais une maquette html, avec UX drag and drop qui utilise uniquement notre design system, sur base de celui
qui est déjà en marketing. »

## La structure

```
L’ANNÉE                    un assistant la pose — elles sont toutes les mêmes
  └─ 4 TRIMESTRES          13 semaines chacun : ce sont les saisons du bingo
       ├─ PÉRIODES         une action spéciale (fête des mères, galette) avec
       │                     · un tag de la médiathèque
       │                     · une illustration (le décor)
       │                     · des produits reliés
       │                     · des promotions reliées (Happy Promotion)
       └─ GAMMES           elles ne suivent pas le trimestre : elles commencent et
                           finissent avec le produit, souvent à cheval sur deux
  ↓ de chaque période et de chaque gamme descendent
LES PIÈCES                 posts, stories, films, illustrations, bâches, écrans,
                           leaflets, newsletter, webshop, promo caisse
  ↓ et chacune a une date de « prêt le »
LE RÉTRO-PLANNING          tout se calcule à rebours du premier jour de la période
  ↓ et rien ne part sans
LA VALIDATION              MET‑22 propose, Sam valide — les posts un par un
```

## Un assistant, toujours le même chemin

Demandé le 02/01/2027 : « que ce soit comme un assistant — chaque fois le même process du début à la fin, type fil
d’Ariane, avec l’agent IA horizontal. »

Sous la barre du haut, **cinq étapes, toujours dans cet ordre**, quelle que soit la porte d’entrée :

```
① L’année      ② Le trimestre   ③ La période       ④ Les pièces    ⑤ Valider
  5 trimestres    Hiver 26‑27      Galette des rois    10 lots         10 à valider
  9 périodes                       (ou la gamme)      ↳ l’atelier
                                                        de MET‑26
```

Chaque étape dit **ce qu’elle porte**, pas seulement son nom : le trimestre ouvert, la période ouverte, le nombre de
lots, ce qui reste à valider. Les étapes franchies portent un ✓ vert, celle où l’on est est soulignée en bordeaux,
les suivantes restent pâles. On clique n’importe laquelle pour y aller.

Juste dessous, **la bande de MET‑22**, horizontale et toujours à la même place, qui annonce l’étape (« ÉTAPE 3 SUR 5
· LA PÉRIODE ») puis dit à quoi elle sert. En arrivant sur une étape il explique ; dès qu’on fait quelque chose, il
commente ce qu’on vient de faire.

Dans la barre du haut : l’étape précédente à gauche, et **« Suivant : … » en bordeaux** à droite — sauf à la
dernière, où c’est « Lancer la production ». Quatre clics mènent de la frise de l’année au lancement.

Le rail reste la navigation libre ; le fil est le chemin guidé. Les deux coexistent : on peut sauter à « Gammes de
produits » sans passer par l’année, le fil se replace tout seul.

### L’étape 4 : chaque pièce mène à l’agent qui la fait

Demandé le 02/01/2027, en annotant le rétro-planning (traits rouges sous « rendus », « prêts », « prêtes »,
« à programmer ») : « là je dois à chaque fois être redirigé vers le community manager agent IA qui crée les posts
les uns après les autres, ainsi que les posts IG, les boucles… »

Chaque ligne du rétro-planning porte donc un bouton vers **celui qui la fait** — MET‑26, la régie, l’imprimeur,
MET‑22 — et ouvre **son atelier**. On peut aussi cliquer la pièce dans les colonnes d’échéance, ou son nom dans le
tableau de l’étape 5.

L’atelier, c’est **MET‑26 qui produit une pièce après l’autre** : son portrait (le vrai, celui de
`trooper/public/trooper/metiers/`), l’étape en cours (« Post 3 sur 9 — le 24 novembre »), l’aperçu du visuel avec la
**photo du webshop**, le texte proposé, et trois boutons : **Valider**, **Refaire**, **Passer**. À droite, les neuf
pièces du lot avec leur date et leur état ; on peut revenir sur n’importe laquelle — et **tout ce qui suit repasse
à valider**, parce qu’un post qui change déplace les autres.

Les pièces d’un lot tombent **sur les jours de la période** : neuf posts pour les neuf jours de la galette, du
29 décembre au 6 janvier. Ce n’est pas un hasard si le chiffre est neuf.

Les règles de Sam sont à l’écran, pas dans un coin : ni prix, ni nom de magasin, ni promesse de stock ; le décor est
celui de la période ; la photo vient de la médiathèque et **le produit n’est jamais redessiné**. La recette le
vérifie : elle lit l’aperçu et refuse un « € » ou un nom de magasin.

#### Par où passe chaque pièce

Demandé le 02/01/2027 : « les bâches et boucles écrans doivent aussi passer par la régie signage ».

La régie (`signage/`, tables `mar_sig_`) n’est pas qu’un écran de magasin : **c’est elle qui rend un SVG en film ou
en image** — les stories en 1080 × 1920, les posts animés en 1080 × 1350, par `POST /api/v1/rendus-svg` (route
interne, elle ne répond que depuis ce serveur). La bâche et les boucles passent donc par elle, et l’atelier le
montre : une colonne « Par où ça passe » nomme chaque main et ce qu’elle fait.

| Lot | Combien | Par où ça passe |
|---|---|---|
| Bâche vitrine | 1 | MET‑26 dessine → **régie signage** rend le fichier à 150 dpi → imprimeur imprime |
| Boucles des écrans | 3 | MET‑26 fournit les visuels → **régie signage** monte et diffuse |
| Films au trait | 9 | MET‑26 dessine le SVG animé → **régie signage** rend le MP4 1080 × 1350 |
| Stories Instagram | 9 | MET‑26 compose → **régie signage** rend le film 1080 × 1920 → Social verse à TF Buddy |
| Posts Facebook | 9 | MET‑26 écrit et compose → Social verse et programme |
| Leaflet A5 | 2 (FR, NL) | MET‑26 met en page → imprimeur |
| Décor, bandeau webshop, newsletter, promo caisse | 1 | MET‑26 · MET‑22 |

#### La bâche sort en 150 dpi

Tranché par Sam le 02/01/2027 : « la bâche doit sortir en 150 dpi pour l’imprimeur ». L’atelier de la bâche porte
donc le calcul, vivant : tapez le format en cm, il donne le fichier en pixels.

**1 cm = 59 px à 150 dpi.** Une bâche de façade de 300 × 100 cm sort donc à **17 717 × 5 906 px**.

Deux conséquences que cela tire, écrites à l’écran plutôt que découvertes à l’impression :

1. **Au-delà de 16 384 px de côté, la régie ne rend pas l’image d’un seul tenant** — c’est la limite de Chromium,
   et la régie rend par Chromium (`server/story-render.js`, `playwright-core`). À 150 dpi, cela tombe à **2,77 m**.
   Une bâche plus large sort à l’échelle 1:2 en 300 dpi — même nombre de pixels, même rendu chez l’imprimeur — ou
   se coupe en lés. La maquette le dit dès que le format dépasse.
2. **La médiathèque jugeait une bâche à 50 dpi.** Sam a tranché le 02/01/2027 : « la médiathèque passe à 150 dpi
   pour les bâches ». C’est fait, dans l’application et non dans la maquette — `printSizes` de
   `marketing/app/src/views/media/MediaLibraryView.tsx` dit « Bâche (150 dpi) », et `printClass` ne tague une photo
   « Bâche » qu’à partir de **17 717 px** de long, au lieu de 5 906.

   **Ce que cela change, mesuré** : plus aucune photo d’appareil n’est bâche-compatible. Un reflex 24 Mpx
   (6 000 × 4 000) donnait « 304 × 203 cm · bâche 3 m ✓ » ; il donne maintenant « 101 × 67 cm · trop petite pour
   une bâche ». Un iPhone 48 Mpx tombe à 136 cm. Seul un fichier **rendu** à cette taille passe — c’est-à-dire
   celui de la régie. La médiathèque dit donc la vérité sur la chaîne qu’on vient de poser : une bâche se fait du
   rendu de la régie, pas d’une photo.

**Le format n’est pas unique** : une bâche se décrit par magasin, en centimètres, dans sa fiche
(`shop-supports` : `widthCm`, `heightCm`, PVC ou mesh, œillets — `api/src/Service/ShopSupportService.php`). Le champ
de l’atelier est là pour essayer un format, pas pour en fixer un.

### L’étape 5 : valider, puis lancer

C’est « MET‑22 propose, je valide » rendu littéral. Le tableau liste les pièces avec leur auteur, leur échéance et
leur état ; chacune a son « Valider », et son nom ouvre l’atelier. **Le bouton « Lancer la production » reste hors
d’atteinte tant qu’une pièce attend votre oui**, et l’agent dit combien il en reste.

« Tout valider » existe, mais **il ne passe pas par-dessus la règle** : il ne valide que les pièces d’un seul tenant
et vous dit quels lots restent — « 9 posts Facebook, 9 stories Instagram : ils se valident un par un, chez MET‑26 ».
Cliquer « Valider » sur un lot incomplet ne le valide pas non plus : il vous y emmène. Un lot n’est validé que
lorsque ses neuf pièces le sont, et rouvrir l’une d’elles le dévalide.

À droite, « Validé, mais pas encore fait » : dire oui à une proposition ne produit pas la pièce. Une bâche validée
dont l’échéance est passée reste une bâche que l’imprimeur ne rattrapera pas.

## Ce qui se glisse

| Vue | Ce qu’on prend | Où on le pose | Ce que ça fait |
|---|---|---|---|
| L’année | une **période** | un mois (l’en-tête ou une case vide) | elle change de mois, et de trimestre s’il le faut ; l’agent dit ce que ça coûte |
| L’année | une **gamme** | un mois | elle se décale ; l’agent dit si elle est à cheval sur deux trimestres |
| Le trimestre | une **promotion**, un **tag** | la zone d’une période | il s’y relie ; l’agent rappelle la règle (la promotion n’est jamais recopiée) |
| La période **ou la gamme** | un **produit** du webshop | la grille des produits | il s’y relie avec les bornes de ce qui le porte, que l’on change ensuite ligne par ligne |
| La période **ou la gamme** | **toute une catégorie** | la grille des produits | elle s’y relie ; la promotion portera sur `category_ids` et suivra les produits qui y entrent |
| La période | un **produit d’une gamme en cours** | la grille des produits | l’action le met en avant ; il reste dans sa gamme, avec ses dates et sa promotion |
| Le rétro-planning | une **pièce** | une échéance (J − 15 … jour J) | son délai change ; l’agent alerte si l’imprimeur ne suivra pas |

Un dépôt qui chevauche n’efface jamais ce qui était là : la ligne se dédouble. Cliquer sur un trimestre l’ouvre,
cliquer sur une période ouvre son rétro-planning. Le bouton « Créer une année » ouvre l’assistant (cinq étapes,
une question à la fois). Au pointeur, donc à la souris comme au doigt.

Le **« + »** posé sur « Périodes » et sur « Gammes de produits » en crée une.

Pour une **période** : un nom, **deux dates** (du … au …) et une **illustration**. Sous les dates, la saison, les
semaines et la durée se calculent en direct — « Été 27 · S3 → S4 · 14 jours » — à partir des bornes réelles des
quatre saisons du bingo ; des dates à l’envers le disent tout de suite. L’illustration se choisit ou **se dépose**
sur l’aperçu, et se recadre en **4:3** (le visuel d’un post) ou **1:1** (la vignette, l’écran carré) ; la vignette
suit la période sur sa carte, dans le trimestre. Le tag de la médiathèque se tire du nom : `Fête des pères` donne
`fete-des-peres`. Les produits et les promotions se relient après, en glissant.

Pour une **gamme** : un nom, un premier et un dernier mois — le mois suffit, une gamme n’a pas de jour d’ouverture.

C’est ce que Sam a demandé les 02/01/2027, avec trois autres corrections : la ligne « Toujours là » est retirée,
« Créer l’année » ne se répète plus dans la barre du haut (il reste dans le rail et dans la fiche de droite), et
cliquer un trimestre de la frise l’ouvre — cela ne marchait que sur les cases que l’on peut glisser.

## Les produits : un seul écran pour une période comme pour une gamme

Demandé le 02/01/2027 : « dans la période spécifique je dois pouvoir ajouter les produits (catégorie produit) avec
date range from to, directement on montre la photo qu’on a sur le webshop ; si on a une promotion reliée, si pas
un + avec la possibilité de créer une promotion (vérifier l’API manager promotion TF Buddy). »

Puis, le 02/01/2027 : « **les gammes aussi doivent porter des produits**. » C’est le même écran pour les deux — une
gamme n’est pas une action, mais elle porte des produits exactement comme une période.

Une période s’ouvre depuis la frise ou depuis la carte du trimestre ; une gamme depuis sa case sur la frise, depuis
le tableau du trimestre ou depuis le rail. Chaque produit y est **une ligne** : sa photo du webshop, sa catégorie,
son prix TVAC, **ses propres dates**, et soit sa promotion, soit un « + Créer une promotion ». À droite, les
catégories ; dedans, les produits, que l’on glisse. On peut aussi glisser **toute une catégorie** — « catégorie
produit » se lit des deux façons, et TF Buddy accepte les deux (`product_ids` et `category_ids`).

Pourquoi des dates par produit : la galette court du 29 décembre au 6 janvier, mais une pâtisserie de Saint‑Valentin
ne sort que sur les cinq derniers jours de sa période. Dans une gamme, même chose : les cougnous s’arrêtent le
26 décembre quand la gamme des fêtes tient jusqu’au 31. Une seule plage pour tout ne suffit pas.

### Mettre en avant un produit déjà sur la carte

Demandé le 02/01/2027 : « rajouter les produits de gamme standard mis en avant pour cette action ou période. »

Une période n’a pas à relier un produit que la gamme tient déjà. À droite, **« Déjà sur la carte — les gammes en
cours »** liste les produits des gammes dont les dates croisent la période ; un bouton « En avant » (ou un glisser)
les met en vitrine de l’action. Ils apparaissent alors dans la grille, sur fond crème, avec leur origine :
« Déjà sur la carte par Gamme des fêtes · du 22 nov. au 26 déc. ».

**Mettre en avant, ce n’est pas relier.** Le produit reste dans sa gamme : ses dates ne se modifient pas depuis la
période (un bouton ouvre la gamme), et sa promotion est celle de la gamme, marquée comme telle. Le compteur les
sépare : « Produits reliés » d’un côté, « Mis en avant, déjà sur la carte » de l’autre.

Un produit n’est **jamais les deux à la fois** : un produit déjà relié ne se propose plus à la mise en avant, et
glisser depuis le catalogue un produit déjà mis en avant est refusé avec la raison — sinon la même chose existerait
deux fois, avec deux jeux de dates.

**Ce qui distingue les deux écrans** : une période affiche ses pièces, son tag et le bouton du rétro‑planning ; une
gamme affiche ses mois et les trimestres qu’elle traverse, et dit qu’elle n’a ni tag ni illustration — ce n’est pas
une action, c’est ce qui est sur la carte. Une gamme n’ayant pas de jour d’ouverture, ses bornes par défaut sont le
premier et le dernier jour de ses mois. Si une ligne sort de ces bornes — après un déplacement de la gamme, surtout —
l’écran le dit et **ne recale rien dans le dos**.

### Ce qui a été vérifié chez TF Buddy (02/01/2027)

| Vérifié | Comment | Résultat |
|---|---|---|
| Les photos | `GET /api/v1/shops/2/products/available?include=webshop` | 200 · 501 produits, 259 au webshop, **196 avec une photo** (`webshop_image.url`, bucket R2 public) |
| Les catégories | `GET /api/v1/product-categories` | 200 · **82 catégories** (`id`, `name`, `is_active`…) |
| Les magasins | `GET /api/v1/shops` | 200 · **4** : Berdiff s.a. (2), Max & Sandra De Cnop (3), Neutralles SRL (4), Antalramo s.r.l. (5) |
| Les promotions | `GET /api/v1/admin/promotions/{buy-x-get-y, bundles, quantity, scheduled-product-discount}` et `/admin/voucher-campaigns` | **401** depuis ici — les routes `/admin/*` veulent le compte admin, depuis le serveur du cockpit |

Donc : **les douze produits de la maquette sont réels**, lus ce jour-là, avec leur vraie photo (recadrée en carré
de 168 px et mise en `data:` pour que la page tienne seule). Le chiffre de droite dans le panneau des catégories est
celui de TF Buddy, celui de gauche ce que la maquette embarque.

### La création d’une promotion

La modale propose les **cinq sortes** et n’affiche, pour chacune, **que les champs que TF Buddy documente vraiment** :

| Sorte | Route | Dates ? | D’où viennent les champs |
|---|---|---|---|
| X achetés = Y | `/admin/promotions/buy-x-get-y` | oui | **prouvé** : `consultant/bin/creer_promotion.php` en crée en production (`trigger` / `reward`, `selection_strategy`, `shop_scope_type`…) |
| Remise programmée | `/admin/promotions/scheduled-product-discount` | oui | sonde du panel (`promos_doc.php`) |
| Bundle | `/admin/promotions/bundles` | **non** — jour de semaine et heures | sonde du panel |
| Remise quantité | `/admin/promotions/quantity` | **aucune** | sonde du panel |
| Campagne de bons | `/admin/voucher-campaigns` | oui | sonde du panel |

La modale **montre le corps JSON qui partirait**, construit à partir du formulaire. Là où la valeur exacte n’est pas
connue (le `promotion_type` des quatre autres sortes), elle écrit `<à confirmer>` plutôt que d’inventer. Et elle
rappelle ce que fait déjà le cockpit : chercher une promotion du même nom, ne rien écrire si elle est identique, ne
la réécrire qu’avec `--remplacer`, ne rien faire du tout s’il y en a deux.

**Ce que TF Buddy n’a pas** : aucun champ ne relie une promotion à une opération marketing. Le lien période ↔
promotion vit donc dans une table `mar_`, d’un seul côté.

## Le design system, et rien d’autre

Jetons repris tels quels de `docs/DESIGN_SYSTEM.md` ; le rail suit `marketing/app/src/styles/rail.css` (246 px,
le 700 réservé à l’entrée active) ; cartes, tableaux et boutons suivent `global.css`. Aucune pilule (coins de 4 à
8 px), aucune bande de couleur sur un bord, aucune ombre sauf `--shadow-float` pour l’objet en cours de
déplacement — le seul élément qui flotte. Le portrait est celui de MET‑22, copié de
`trooper/public/trooper/metiers/` : seuls les douze agents Troop connus peuvent apparaître.

**Une réserve** : Gotham est servi par le serveur (`/fonts/Gotham_*.otf`) et ne peut pas l’être par une page
publiée ailleurs. La maquette la déclare quand même en premier, puis `system-ui` : sur le serveur elle sera juste.

## Ce qui est vrai, ce qui est posé

**Lu dans le dépôt** — les quatre saisons de treize semaines et leurs dates (`shared/src/data/fidelite_bingo.json`),
les treize semaines de l’hiver avec leur produit et leur jour de fête, les règles du bingo (une case par semaine dès
10 €, un bon toutes les trois cases, le super bon à 13/13 — « valeurs de départ, à valider » dit le fichier), les
cinq sortes de Happy Promotion et leurs contraintes (`marketing/src/promos_doc.php`, sonde du 23/10/2026), le corps
d’une promotion « X achetés = Y » (`consultant/bin/creer_promotion.php`), les formats des surfaces.

**Lu chez TF Buddy le 02/01/2027** — les douze produits et leurs photos, les 82 catégories et leurs effectifs, les
quatre magasins et leurs identifiants (tableau plus haut).

**Posé pour la maquette** — les neuf périodes de 2027 et leurs dates, les cinq gammes, les compteurs de pièces et de
médias, les délais du rétro-planning, les promotions d’exemple (leur nom, leurs quantités), et **les textes que
MET‑26 propose dans son atelier** : ils montrent la forme et les règles, ils n’ont été ni écrits ni relus pour être
publiés. Aucun chiffre n’a été lu en caisse. Les délais d’imprimeur
surtout sont à confirmer : ils décident de tout le reste.

## Tranché par Sam

- Le **trimestre** est le chef d’orchestre ; il est relié au bingo (04/01/2027).
- L’écran se tient **comme un assistant** : cinq étapes, toujours les mêmes, en fil d’Ariane horizontal, avec MET‑22
  dans la même bande à chaque étape (02/01/2027).
- **Chaque pièce mène à l’agent qui la fait** : MET‑26 produit les posts, les stories, les films et les boucles
  l’un après l’autre, et chacun se valide à part (02/01/2027).
- **Les bâches et les boucles d’écran passent par la régie signage** (02/01/2027).
- **La bâche sort en 150 dpi** pour l’imprimeur (02/01/2027).
- **MET‑22 propose, Sam valide.** MET‑26, le community manager, rédige et dessine.
- Les **bâches** font partie des surfaces ; le **calendrier éditorial** disparaît, absorbé par « Réseaux sociaux ».
- **Happy Promotion** est le module promotions de TF Buddy : on relie, on ne ressaisit pas.
- Dans une période : les **produits par catégorie**, avec leur propre plage de dates, la **photo du webshop**, et la
  promotion reliée ou un « + » pour la créer (02/01/2027).
- **Les gammes portent des produits elles aussi** (02/01/2027) — même écran, mêmes dates par produit, mêmes promotions.
- Une période **met en avant** les produits de gamme standard qui tournent pendant elle, au lieu de les relier une
  seconde fois (02/01/2027).

## Ce qui reste à décider

1. **Les délais du rétro-planning.** Quinze jours pour une bâche, dix pour un leaflet : à confirmer avec l’imprimeur.
2. **Une gamme peut-elle porter ses propres pièces ?** Elle porte des produits et des promotions depuis le
   02/01/2027, mais pas encore de bâche ni de boucle d’écran ; une gamme « Terrasse » en mériterait sans doute.
3. **Le franchisé.** Il voit l’année en lecture et reçoit les pièces de ses magasins. Peut-il demander une période
   locale ?
4. **Jusqu’où l’agent programme seul.** La maquette s’arrête à « il produit, vous validez ». Les surfaces sans
   risque (écrans, bandeau webshop) pourraient partir sans vous.
5. **Reprise de l’existant.** 2027 se remonte-t-elle des campagnes déjà saisies, ou chaque trimestre part-il à blanc ?
6. **Les 63 produits du webshop sans photo.** Un produit relié sans photo affiche « pas de photo au webshop » : qui
   la dépose, et où — la médiathèque de TF Buddy, ou la fiche produit ?
7. **Les quatre sortes de promotion jamais créées d’ici.** Seule « X achetés = Y » est prouvée. Avant de s’appuyer
   sur un bundle ou une remise quantité, il faut en créer une sur un seul magasin et regarder ce que TF Buddy rend.
8. **Une gamme devrait-elle avoir ses propres dates**, au jour près, plutôt que des mois ? Elle porte maintenant des
   produits, et leurs bornes par défaut sont déduites de ses mois — ce qui marche, mais une gamme qui ouvrirait le
   15 d’un mois ne se dit pas aujourd’hui.

## Refaire les captures

```bash
node essai.cjs   # 87 vérifications  : le fil d’Ariane, les dépôts, le formulaire, la période,
                 #  la gamme, la mise en avant, la promotion,
                 #  l’atelier de MET‑26, la régie, la validation, puis les captures
```

La recette ouvre la page dans un vrai navigateur, fait chaque geste au pointeur et vérifie qu’il agit — un geste
qui ne ferait rien se voit là, pas à l’écran. Elle sort en code 1 si une vérification rate.

Les PNG du dossier (`1-annee.png`, `2-trimestre.png`, `3-retro.png`, `4-assistant.png`) sont des états **après**
manipulation — c’est voulu : ils montrent que les dépôts agissent.
