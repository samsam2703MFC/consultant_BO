# Les posts prêts : avec ou sans prix, les promotions du réseau, et la remplaçante de L'arche (maquette, 11/12/2026)

Sam, devant une carte des posts prêts en ligne (un cougnou de Halle ; capture annotée : en jaune à droite des schémas de
« Mise en page », en magenta à droite des fonds) :

- « 1. mettre un toggle avec ou sans prix, 2. rajouter les promotions liées avec les produits ; faire une maquette
  screenshot et on décide » ;
- « retirer le template arche mais proposer quelque chose d'autre (aussi mockup et screenshots) » ;
- « va chercher les promotions via l'API TF Buddy ».

**Rien n'est codé.**

**Décision (11/12/2026)** : Sam choisit **B « L'étiquette »** à la place de L'arche. Les captures après 1 et après 4 la
montrent. Les questions 2 à 5 restent ouvertes.

## Ce que montre la maquette

| Fichier | Ce que c'est |
|---|---|
| `avant-posts-prets.png` | Aujourd'hui : cinq schémas (dont L'arche), quatre fonds ; le prix toujours sur le visuel, pas de promotion du réseau |
| `apres-1-prix-et-promotion.png` | **1 et 2.** Au bout des schémas, l'interrupteur « Prix » (l'endroit jaune) ; au bout des fonds, « Promo ▾ » (l'endroit magenta). Six posts : avec prix, sans prix, avec la promotion 2+1, sur Ruby, et « Sans promo » grisé quand le produit n'en a pas |
| `apres-2-menu-promotion.png` | **2.** Le menu ouvert : les promotions du réseau liées au produit (à lui ou à sa catégorie) et valables dans la boutique, aux quatre formes de TF Buddy ; une promotion qui commence après la période du post est grisée |
| `apres-3-a-la-place-de-l-arche.png` | **3.** Deux propositions pour remplacer L'arche, sur les quatre fonds, sans prix et avec une promotion ; L'arche dessous, pour comparer |
| `apres-4-etape-des-produits.png` | L'étape des produits : la promotion du réseau sous le prix d'un produit, la remplaçante parmi les mises en page, « Prix sur les visuels » pour tout le lot, et « un post avec la promotion du réseau » |

Le détail :

1. **Prix** (interrupteur, allumé par défaut). Éteint : ni pastille ni prix sur le visuel, ni dans le texte ; « Le prix »
   s'éteint (un prix géant sans prix n'a pas de sens). Le moteur sait déjà dessiner sans prix (`socVaDonnees` : un produit
   sans prix n'a ni pastille ni `grand`), il suffira de le lui dire. Rien du navigateur n'entre : le serveur relit le
   produit et décide.
2. **Promotion du réseau**. Les promotions de TF Buddy (bundle, « achetez X, recevez Y », prix par quantité, remise
   programmée) qui visent le produit ou sa catégorie et valent dans la boutique : la lecture existe déjà au Marketing,
   `sfOffres` (`franchise.php`), celle de « Créer un post ». Choisie, la pastille porte son libellé court (« 2+1 »,
   « −20 % »), le texte et les dates viennent du serveur, la promotion est relue à la programmation (`sfPostCreer`, `offre
   {genre: promotion, id}`). La couleur du texte dit l'état : bordeaux quand une promotion est choisie, gris sinon ; pas de badge.
3. **À la place de L'arche** :
   - **A « La carte »** : le produit sur une carte de papier posée de biais (−4°), l'accroche à la main dessous, la
     pastille du prix au coin. Le post a l'air d'une photo prise en vitrine ; il se distingue le plus des cinq autres.
   - **B « L'étiquette »** : le produit en grand, puis une étiquette de vitrine dans la couleur du bandeau, le nom à
     gauche, le prix à droite en grand, le prix barré au-dessus quand il y a une remise. Le plus lisible au téléphone.

Les visuels sont rendus par le vrai moteur du Marketing (`visuel_affiche.php`) sur les photos du webshop de Halle
(`../posts-gabarits/img/*.png`) ; A et B sont écrits dans le banc seulement (une copie du moteur, deux branches de plus) :

    php panel/docs/maquettes/posts-prix-promos/banc/rendre.php marketing/app/api/social <sortie>
    node panel/docs/maquettes/posts-prix-promos/capturer.cjs

(Les rendus de `img/rendus/` sont réduits à 432 × 540 pour la maquette.)

## Les promotions de TF Buddy : ce qui a été lu

Lu depuis cette session, en GET seulement :

- `/admin/promotions/{bundles, buy-x-get-y, quantity, scheduled-product-discount}` : **401** (il faut le compte admin) ;
- `/shops/{2..5}/scheduled-product-discounts/active` : **401** ;
- `/promo-codes` : 200, mais deux anciens codes de 2025, sans lien avec un produit ;
- `/shops/4/products/available?include=webshop` : 200, 471 produits, sans champ de promotion.

Les vraies promotions ne se lisent donc qu'avec le compte admin, celui du serveur du Marketing : c'est lui qui les lira
(`sfOffres`), comme pour « Créer un post ». **Les promotions de la maquette sont des exemples**, à la forme exacte de
`sfOffres`.

## Ce qui ne change pas

- Aucun modèle d'IA dans le dessin ; les textes viennent des modèles du réseau.
- Une promotion se crée au réseau (TF Buddy), jamais ici ; le magasin choisit parmi celles qui valent chez lui.
- Rien ne part avant « Programmer », le clic du franchisé ; quota, heures, validation du réseau inchangés.

## Les questions

1. ~~A « La carte » ou B « L'étiquette » à la place de L'arche ?~~ **B**, choisie par Sam le 11/12/2026.
2. **Prix** : allumé par défaut ? Par post seulement, ou aussi « Prix sur les visuels » pour tout le lot à l'étape des produits
   (après 4) ?
3. **Sans prix, le texte** : le texte du modèle perd sa phrase de prix (« Cougnou sucré chez L'Atelier By Halle… »).
   D'accord, ou le texte garde le prix ?
4. **Promotion sur un modèle qui a déjà sa remise** (« Promotion en % », « Offre spéciale ») : le serveur refuse aujourd'hui les
   deux ensemble. Proposition : choisir une promotion du réseau fait passer le post au modèle « Promotion du réseau » ;
   « Aucune promotion » le rend à son modèle. D'accord ?
5. **À l'étape des produits** (après 4) : la promotion du réseau dite sous le produit, et un post de plus « avec la
   promotion » pour chaque produit qui en a une ? Ou seulement le menu sur les posts ?
