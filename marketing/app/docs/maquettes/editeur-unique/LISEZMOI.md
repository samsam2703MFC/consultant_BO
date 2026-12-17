# Un seul éditeur de posts, au siège et au magasin

17/12/2026. Sam, devant le visuel du siège : « le niveau visuel est 10 fois plus bas que celui du community manager du
shop », puis « les deux éditeurs doivent être identiques et doivent être développés de la même manière », « mêmes options
(avec ou sans prix), adapter le texte, templates de textes », « pour les deux, toujours proposer tous les produits ou
plusieurs produits d'une catégorie s'ils sont sélectionnés ». Ses choix : la base est **l'éditeur du magasin** ; les
produits se choisissent **dans la carte** (« Modifier »).

**Correction** : la question posée à Sam décrivait par erreur l'éditeur de l'espace franchisé du Marketing
(« Créer un post » : Produit, Heure, Photo). Le community manager du magasin dont parle Sam est celui de **l'Assistant IA
du dashboard magasin** (`panel/src/assistant_posts.php`, `/integration/franchise/apercus`, dessin de
`api/social/src/visuel_affiche.php`) : c'est lui la base de cette maquette.

## Avant

- `avant-magasin.png` : dashboard › Assistant IA › Community manager (en ligne) — mise en page, prix, fond, promotion,
  phrase du réseau (45 caractères), produits ; le dessin de Trooper en 4:5.
- `avant-siege.png` : Marketing › Créer un post (en ligne, PR #748) — un visuel simple par magasin, aucune de ces options.

## Après (`planche.png`, `maquette.html`)

1. **Une carte, la même au siège et au magasin** : le dessin du moteur du dashboard (`socVaSvg`), les dix mises en page,
   le fond, « Prix » avec ou sans, « Promo ▾ » (promotions et menus de TF Buddy), « La phrase » (phrases du réseau ou
   adaptée, 45 caractères, à la typo du titre ; le néerlandais pour une Page en néerlandais), le texte du post.
2. **Le siège n'ajoute que** la ligne des magasins (et leur langue : le magasin choisi montre son visuel, chacun le sien
   à la programmation) et les réseaux du post. Au magasin, la carte n'a pas la ligne des magasins.
3. **Les produits, dans « Modifier »** : « Un produit » (chercher dans tout le catalogue du webshop, pas seulement la
   gamme du moment) ou « Plusieurs d'une catégorie » (2 à 4, mise en page « La sélection » ; les photos gardent leur
   place, avec ou sans prix). Les mêmes dans les deux éditeurs.
4. **Ce qui part** : le visuel simple du siège ; le passage par le studio (commit 6d8d5fe7, codé le 17/12 et pas en
   ligne) est remplacé par ce moteur.

Les visuels (`img/`) sont dessinés par le **vrai moteur** sur trois vraies bûches du webshop (TF Buddy 4100007,
4100011, 6700147 ; photos R2 détourées au banc, `banc/*-detouree.png`) :

    php marketing/app/docs/maquettes/editeur-unique/banc/rendre_apres.php marketing/app/api/social marketing/app/docs/maquettes/editeur-unique/img
    node marketing/app/docs/maquettes/editeur-unique/capturer.cjs

« … les autres bûches du webshop » dans le tiroir tient la place des autres produits de la catégorie.
