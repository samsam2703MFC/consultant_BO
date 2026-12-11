# Les posts prêts : avec ou sans prix, les promotions du réseau, et la remplaçante de L'arche (maquette, 11/12/2026)

Sam, devant une carte des posts prêts en ligne (un cougnou de Halle ; capture annotée : en jaune à droite des schémas de
« Mise en page », en magenta à droite des fonds) :

- « 1. mettre un toggle avec ou sans prix, 2. rajouter les promotions liées avec les produits ; faire une maquette
  screenshot et on décide » ;
- « retirer le template arche mais proposer quelque chose d'autre (aussi mockup et screenshots) » ;
- « va chercher les promotions via l'API TF Buddy ».

**Codé le 11/12/2026** (Sam : « Coder avec tes choix ») : voir « Code », en bas.

**Décision (11/12/2026)** : Sam choisit **B « L'étiquette »** à la place de L'arche. Les captures après 1 et après 4 la
montrent. Puis « Coder avec tes choix » : les questions 2 à 5 sont tranchées comme proposé (« Les questions »).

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
   (après 4) ? — **Allumé ; par post et pour le lot.**
3. **Sans prix, le texte** : le texte du modèle perd sa phrase de prix (« Cougnou sucré chez L'Atelier By Halle… »).
   D'accord, ou le texte garde le prix ? — **Il la perd.**
4. **Promotion sur un modèle qui a déjà sa remise** (« Promotion en % », « Offre spéciale ») : le serveur refuse aujourd'hui les
   deux ensemble. Proposition : choisir une promotion du réseau fait passer le post au modèle « Promotion du réseau » ;
   « Aucune promotion » le rend à son modèle. D'accord ? — **Oui** (le modèle « Offre spéciale », `fp-offre`).
5. **À l'étape des produits** (après 4) : la promotion du réseau dite sous le produit, et un post de plus « avec la
   promotion » pour chaque produit qui en a une ? Ou seulement le menu sur les posts ? — **Les deux** (le post de plus
   derrière un interrupteur, allumé par défaut).

## Code (11/12/2026, Sam : « Coder avec tes choix »)

- **Le Marketing** (`marketing/app/api/social/`) :
  - `visuel_affiche.php` : L'étiquette remplace L'arche dans `SOC_VA_MISES` (« arche » se lit `etiquette`) ; la
    promotion d'un post dans `socVaDonnees` (la pastille dit sa forme courte, le bandeau ses dates).
  - `franchise.php` : `sfPromotionsDe` (les promotions d'un produit ou de sa catégorie, valables dans la boutique, lues par
    `sfOffres` aussi) ; `sfSansPrix` (le texte sans sa phrase de prix) ; `sfPostCreer` prend `sansPrix`.
  - `assistant.php` (`sfCmNormaliser`) : `sansPrix` et la promotion relue (`_api`), finie ou pas commencée au jour du
    post : une erreur ; son libellé et sa mention au texte.
  - `agentboutique.php` : `sfAbPromos` (sans doublon ni promotion muette), `sfAbModelePromo`, `sfAbRelire` (le numéro
    seul vient de l'appelant) ; `…/produits` rend les `promotions` de chaque produit, `…/prets` prend `sansPrix` et `promos`
    (un post de plus par produit qui en a une, au fond et à la mise qui suivent ceux de ses variations, clé `…|p{id}`,
    `jourApercu`), `…/posts` pose l'offre de la promotion.
- **Le relais** (`panel/src/assistant_posts.php`) : `sansPrix` et `promotion` (un entier) dans `AGP_CHAMPS`, `agpPromo`
  (liste blanche : ni mention ni magasins), `promotionsLues`, `jourApercu`.
- **L'écran** (`panel/public/dashboard/dashboard.js`, bloc `IPV` ; `.pp-*` de `dashboard.css`) : l'interrupteur « Prix »
  au bout des mises en page (éteint pour un modèle au prix ; « Le prix » s'éteint quand rien ne s'écrit en grand) ;
  « Promo ▾ » au bout des fonds, son menu (« Aucune promotion » d'abord, une promotion hors du jour du post éteinte ;
  clavier, Échap, clic à côté) ; « Sans promo » éteint sans promotion ; la ligne « Promotion du réseau » du post ; à
  l'étape des produits, la promotion sous le prix, « Prix sur les visuels » et « Un post avec la promotion du réseau » ;
  dans le tiroir, le menu « Promotion du réseau ». L'exemple de L'étiquette : `img/posts-mises/etiquette.jpg`.

Gestes au banc (les routes jouées à la forme du relais et du Marketing, rien ne part ; les promotions 901 et 903 sont
écrites pour le banc) :

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
    php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
    php panel/docs/maquettes/posts-prix-promos/banc/rendre_code.php marketing/app/api/social <rendus>
    node panel/docs/maquettes/posts-prix-promos/capturer-code.cjs <banc> <rendus>

| Capture | Ce qu'elle montre |
|---|---|
| `code-1-etape-des-produits.png` | La promotion du réseau sous la bûche, L'étiquette parmi les mises en page, le compte « 6 posts, 1 post « La gamme » et 1 post en promotion » |
| `code-2-mises-et-interrupteurs.png` | « Prix sur les visuels » et « Un post avec la promotion du réseau » |
| `code-3-posts-prets.png` | Le post en promotion (« 2+1 ▾ » en bordeaux, sa ligne), « Promo ▾ » sur les autres, l'interrupteur « Prix » |
| `code-4-sans-prix-etiquette.png` | Un post sans prix, en Étiquette ; « Le prix » éteint sur lui |
| `code-5-menu-promotion.png` | Le menu « Promo ▾ » ouvert |
| `code-6-tiroir-promotion.png` | Le tiroir du post en promotion, posé au 24 novembre ; la promotion qui commence après est éteinte |
| `code-7-programmes.png` | Les deux posts programmés |

Trouvé au banc et corrigé : le post en promotion prenait le fond et la mise de la deuxième variation ; choisir la même
promotion sur celle-ci retombait sur lui (« déjà prêt »). Il prend maintenant ceux qui suivent les variations (recette).

Tests : `php panel/bin/tests_assistant_posts.php` (59 ok), la recette du Social (1062 ok, deux fois).
Pas encore vu en ligne : les vraies promotions de TF Buddy dans les posts prêts.
