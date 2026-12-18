# La carte du post : changer les textes, placer le texte, photo ou animation

18/12/2026. Sam, devant Marketing › Créer un post › Trooper (« Ses propositions », l'accroche « Vandaag in de etalage »
surlignée) : « je dois pouvoir 1. changer les textes 2. avoir des templates de positionnement de texte 3. à ce niveau
décider si le post est une photo ou une animation (templates d'animation) ». Maquette validée, puis codée le même jour
(voir « Le code » en fin de fichier).

## Avant (`avant-1-cartes.png`, `avant-2-carte.png`)

L'écran en ligne. Le visuel prend les textes de Trooper tels quels : l'accroche, le titre (ici le nom du webshop,
« Kerststronk Chocolade - 4/6 personen », sur deux lignes), le bandeau et le pied ne se changent pas ; seule
« La phrase » de la mise en page « La sélection » s'écrit. Le texte est toujours en haut. Le post est toujours une image.

## Après (`planche.png`)

1. **Les textes du visuel** (`apres-1-textes.png`) : sous le fond, quatre champs pré-remplis par Trooper — Accroche,
   Titre, Bandeau, Pied — dans la langue de la Page regardée (NL pour Halle ; FR / NL pour passer de l'une à l'autre).
   Chaque changement redessine le visuel. Ici le titre raccourci à « Kerststronk chocolade » tient sur une ligne ;
   la photo ne bouge pas pour autant (la place d'un titre sur deux lignes reste réservée).
2. **Le texte** : En haut / À gauche / En bas (`apres-1`, `apres-2-gauche.png`, `apres-3-bas.png`). La photo garde
   toujours sa taille ; « À gauche » la laisse aussi à sa place.
3. **Le post : Photo | Animation**, au-dessus de la mise en page. En Animation, quatre modèles
   (`apres-4-animation.png`, et la carte qui les fait tourner : `apres-5-animations.mp4`) :
   - **Le texte entre** (`img/anim-entree.mp4`, 6 s) : l'accroche puis le titre montent, le prix arrive, puis le bandeau ;
   - **Zoom sur le produit** (`img/anim-zoom.mp4`, 7 s) : la photo recule lentement, les textes apparaissent ;
   - **Le prix apparaît** (`img/anim-prix.mp4`, 6 s) : tout est là, le prix arrive puis bat deux fois ;
   - **Les produits défilent** (`img/anim-defile.mp4`, 8 s) : avec « Plusieurs d'une catégorie », les produits passent
     l'un après l'autre à la même place (grisé avec « Un produit »).
   La vidéo garde le format du post (4:5, 1080 × 1350, H.264, moins de 4 Mbit/s) et part sur la Page en vidéo.
4. **Les deux éditeurs** : la carte est aussi celle du magasin ; les mêmes réglages y viennent. Au magasin, un texte
   changé fait passer le post « À valider », comme la phrase aujourd'hui.

**Écart avec ce qui était proposé** : « au milieu, sur la photo » a été essayé (`banc/rendre.php`, premières versions) :
sur une photo détourée, le titre cache le gâteau, et posé sur le plateau il ne se distingue plus de « En bas ». Il est
remplacé par « À gauche ».

## Comment c'est fait

- `capturer.cjs avant | apres | film` : l'écran en ligne servi en local (base `marketing_test`, API Social réelle derrière
  le banc `../trooper-siege-tous-magasins/banc/router.php`, Troop simulé, sur :8090 ; API du Marketing sur :8000 avec
  `MAR_DEV_AUTH=1` ; `npx vite --port 5173`). L'après pose les réglages dans la vraie carte (mêmes classes `.tsg__*`).
- `banc/rendre.php` : les visuels (`img/texte-*.jpg|svg`, `img/defile-haut.svg`), dessinés avec les briques du vrai
  moteur (`visuel_affiche.php` : `socVaTitre`, `socVaPastille`, `socVaBandeau`, `socVaPied`, fonds, logo), sur trois
  vraies bûches du webshop (photos détourées de `../editeur-unique/banc`), chaque élément dans son groupe `<g id>`.
- `rendre-animations.cjs` : ces SVG animés par CSS dans Chromium, image par image (30 i/s), puis ffmpeg ; les polices de
  la marque sont celles de `api/social/public/fonts`.
- `banc/planche.py` : la planche.

## Le code (18/12/2026, « Coder la maquette »)

- Carte : `src/views/social/CarteSiege.tsx` (siège et magasin), `trooper-siege.css` ; types `src/lib/social/api-trooper-siege.ts`.
- Moteur : `api/social/src/visuel_affiche.php` (places du texte, groupes `va-*`, textes changés), `anime.php` (CSS des
  quatre modèles, vidéo, cron), `assistant.php` (`sfCmNormaliser`), `assistantsiege.php`, `assistantmagasin.php`,
  `agentboutique.php`, `franchise.php` (`post.anime`), `publish.php` (`/videos`).
- Régie : `signage/server/story-render.js` (`startSvgRender`), `server/api.js` (`/rendus-svg`, interne).

Écarts avec la maquette : les textes se changent **par magasin** (le FR | NL disparaît : la ligne des magasins change
la langue) ; la place du texte vaut pour La vitrine ; Instagram garde la photo.
