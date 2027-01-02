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
```

## Ce qui se glisse

| Vue | Ce qu’on prend | Où on le pose | Ce que ça fait |
|---|---|---|---|
| L’année | une **période** | un mois (l’en-tête ou une case vide) | elle change de mois, et de trimestre s’il le faut ; l’agent dit ce que ça coûte |
| L’année | une **gamme** | un mois | elle se décale ; l’agent dit si elle est à cheval sur deux trimestres |
| Le trimestre | un **produit**, une **promotion**, un **tag** | la zone d’une période | il s’y relie ; l’agent rappelle la règle (photo de la médiathèque, promotion jamais recopiée) |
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
cinq sortes de Happy Promotion et leurs contraintes (`marketing/src/promos_doc.php`, sonde du 23/10/2026), les
quatre magasins, les formats des surfaces.

**Posé pour la maquette** — les neuf périodes de 2027 et leurs dates, les cinq gammes, tous les compteurs (pièces,
médias, produits), les délais du rétro-planning. Aucun chiffre n’a été lu en caisse. Les délais d’imprimeur
surtout sont à confirmer : ils décident de tout le reste.

## Tranché par Sam

- Le **trimestre** est le chef d’orchestre ; il est relié au bingo (04/01/2027).
- **MET‑22 propose, Sam valide.** MET‑26, le community manager, rédige et dessine.
- Les **bâches** font partie des surfaces ; le **calendrier éditorial** disparaît, absorbé par « Réseaux sociaux ».
- **Happy Promotion** est le module promotions de TF Buddy : on relie, on ne ressaisit pas.

## Ce qui reste à décider

1. **Les délais du rétro-planning.** Quinze jours pour une bâche, dix pour un leaflet : à confirmer avec l’imprimeur.
2. **Une gamme peut-elle porter ses propres pièces ?** Ici elle n’a que des produits ; une gamme pourrait mériter
   son lot (une bâche « Terrasse », une boucle d’écran) indépendamment des périodes.
3. **Le franchisé.** Il voit l’année en lecture et reçoit les pièces de ses magasins. Peut-il demander une période
   locale ?
4. **Jusqu’où l’agent programme seul.** La maquette s’arrête à « il produit, vous validez ». Les surfaces sans
   risque (écrans, bandeau webshop) pourraient partir sans vous.
5. **Reprise de l’existant.** 2027 se remonte-t-elle des campagnes déjà saisies, ou chaque trimestre part-il à blanc ?

## Refaire les captures

```bash
node essai.cjs   # 18 vérifications : les dépôts, le formulaire, l’assistant, puis les captures
```

La recette ouvre la page dans un vrai navigateur, fait chaque geste au pointeur et vérifie qu’il agit — un geste
qui ne ferait rien se voit là, pas à l’écran. Elle sort en code 1 si une vérification rate.

Les PNG du dossier (`1-annee.png`, `2-trimestre.png`, `3-retro.png`, `4-assistant.png`) sont des états **après**
manipulation — c’est voulu : ils montrent que les dépôts agissent.
