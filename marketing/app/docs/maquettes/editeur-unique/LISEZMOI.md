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

## Code (17/12/2026, Sam : « Coder la maquette »)

- **Serveur** (`api/social/src/assistantsiege.php`) : chaque post du siège passe par le moteur du dashboard du magasin
  (`sfAbPrete`, `sfCmNormaliser`, `sfAbVisuel`) — mise en page, fond, prix, promotions et menus de TF Buddy lus chez
  chaque magasin, phrase du réseau traduite par son identifiant (une phrase adaptée demande sa version néerlandaise pour
  une Page flamande). `POST /siege/assistant/apercu {proposition, magasins, voir}` ne dessine que le magasin regardé et
  rend le texte de chaque Page ; `GET /siege/assistant/produits?magasins=` : le catalogue commun aux magasins choisis.
  `POST /siege/assistant/posts` crée un post par magasin par `sfPostCreer(…, via: 'siege')` (origine `siege`, auteur
  « Siège (Trooper) · magasin », ni quota ni délai, statut Programmé ; un magasin qui ne peut pas est dit dans `refus`).
  Le studio (commit 6d8d5fe7) est retiré.
- **Écran** : `src/views/social/CarteSiege.tsx` (la carte du dashboard : schémas des mises en page d'`IPV_SCHEMAS`,
  fonds, « Prix », « Promo ▾ », « La phrase », « Les produits » Un produit / Plusieurs d'une catégorie), monté par
  `TrooperSiege.tsx` ; chaque réglage redessine le post (la dernière réponse seule compte), l'heure non. Styles :
  `trooper-siege.css` (`.tsg__*`, ceux du dashboard : liseré bordeaux pour le choix, ni badge ni ombre).
- **Recette** : `php api/social/bin/tests.php` (1192 ok) — aperçu par magasin, options, produits, phrase NL, posts par
  magasin, Instagram, sans doublon.
- **Captures** (`code-*.png`, banc `../trooper-siege-tous-magasins/banc/router.php`, Troop simulé, base `_test`) :
  `node capturer-code.cjs`. `code-1-cartes` : les trois propositions ; `code-2-carte` : une carte ; `code-4-plusieurs` :
  « Plusieurs d'une catégorie » ; `code-5-selection` : la sélection, Halle en néerlandais ; `code-6-corbais` : le même
  post à Corbais, en français et à son prix. Le banc n'a ni promotion ni menu de TF Buddy pour ses produits : « Sans
  promo » y reste éteint (pas de `code-3-promo`).
