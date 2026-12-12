# Le texte des posts en promotion du réseau (maquette, 11/12/2026)

Sam, après la vérification en ligne des posts prêts avec les vraies promotions de TF Buddy : « Corriger aussi le texte
des posts promo ».

La vérification (une sonde en lecture seule, le 11/12/2026, rien d'écrit ni dans la base ni dans TF Buddy) a relu les
posts prêts des quatre boutiques. Les textes « Aujourd'hui » de la maquette sont ceux qu'elle a lus, sauf le cas 3,
déduit du code (aucune promotion sans dates n'est dans une gamme en vente aujourd'hui).

| Fichier | Ce que c'est |
|---|---|
| `avant-apres.png` | Les trois cas, la carte du dashboard et le texte publié, aujourd'hui à gauche, proposé à droite |
| `maquette.html`, `capturer.cjs` | La page et sa capture (`node capturer.cjs`) |
| `img/` | Les visuels rendus en ligne par la sonde |

## Ce qui est proposé

1. **Une promotion déjà commencée** se dit « jusqu'au 31/01 », plus « du 18/10 au 31/01 » ; la mention ne répète plus
   les dates quand le texte du modèle les dit déjà (« Offre valable dans toutes les boutiques. »). Le libellé de TF Buddy
   finit par un point.
2. **Une promotion dont le cadeau est un autre produit** (#39 : 20 cougnous achetés, le sapin offert) ne se propose que
   sur le produit offert : « 1 offert » y est vrai. Sur les cougnous de Corbais reste la promotion 4+1 (#24).
3. **Une promotion sans dates dans TF Buddy** n'a plus de période inventée (la semaine qui suit le post), ni au texte ni
   au bandeau du visuel.
4. **Sur la carte du dashboard**, les lignes du texte restent des lignes (comme sur Facebook et Instagram), au lieu de se
   coller en une phrase sans ponctuation.

Ce qui ne change pas : les autres posts, le texte des modèles du réseau, et le bandeau du visuel d'une promotion déjà
commencée (il garde « du … au … », voir la question 2).

## Les questions

1. Les quatre points ci-dessus : oui ?
2. Le bandeau du visuel d'une promotion déjà commencée : le laisser « du dimanche 18 octobre au dimanche 31 janvier »,
   ou dire aussi « jusqu'au dimanche 31 janvier » comme le texte ?

Pas tranché ici, à part : à Halle, le visuel est en néerlandais et le texte du post en français.

## Validé et codé (11/12/2026)

Sam : « Oui, bandeau jusqu'au » (les quatre points, et le bandeau d'une promotion déjà commencée dit « Jusqu'au … »), puis
« Halle toujours tout en néerlandais ».

- **Le texte** (`marketing/app/api/social/src/franchise.php` : `sfPeriodeTexte`, `sfPoint`, `sfAjouterPromo`, `sfLangue` ;
  le même dans l'aperçu des posts prêts, `sfCmNormaliser` d'`assistant.php`, et dans le post créé, `sfPostCreer`) : une
  promotion du réseau déjà commencée dit « jusqu'au … » (« tot … ») ; sans dates chez TF Buddy, aucune période ; le libellé
  finit par un point ; la mention sans dates quand le texte du modèle les dit.
- **Le cadeau** (`socPromotionNorm` de `catalogue.php`, champ `cadeau` ; `sfPromotionsDe`) : une promotion dont le produit
  offert n'est pas celui qu'on achète ne se propose que sur le produit offert (les posts prêts et « Créer un post »).
- **Le bandeau** (`socVaPeriode` de `visuel_affiche.php`, avec le jour du post) : « Jusqu'au mercredi 30 décembre » une
  fois commencée ; rien sans dates.
- **Halle, en néerlandais** : une boutique dont la première langue est le néerlandais voit le texte néerlandais du modèle
  dans la carte des posts prêts, et les posts de l'Assistant IA partent en néerlandais seul (le texte français vide,
  `socMessage` ne publie que le néerlandais). La promotion a sa forme courte et son libellé en néerlandais (`courtNl`,
  `libelleNl` : « 1 gratis », « 4 + 1 gratis (Cougnou) »), sur la pastille et au texte. Les noms des produits restent ceux
  de TF Buddy (`nameNl` s'il y en a un).
- **La carte du dashboard** : `.ia-post .t` garde ses lignes (`white-space: pre-line`, `panel/public/dashboard/dashboard.css`).

`code-apres.png` (`node capturer-code.cjs`, page `code.html`) : les trois cas rendus par le vrai code (`code/rendre.php`,
textes dans `code/textes.json`). Tests : `php marketing/app/api/social/bin/tests.php` (1085 ok, deux fois de suite).

## Vérifié en ligne, puis les noms nettoyés (11 et 12/12/2026)

La sonde en lecture seule (11/12/2026, 151 GET à TF Buddy, la base dans une transaction annulée, retirée ensuite) a relu
27 posts en promotion dans les quatre boutiques : aucune anomalie. Elle a montré un nom de TF Buddy qui porte quatre
tabulations à la fin, passées dans le texte. Sam : « Nettoyer les noms ».

| | Le texte d'un post (Corbais, Cougnou 4+1) |
|---|---|
| Avant, lu en ligne | `4+1 sur Cougnou - Sucre & Canelle⇥⇥⇥⇥ chez L’Atelier By Corbais, jusqu’au 31/01 !` |
| Après | `4+1 sur Cougnou - Sucre & Canelle chez L’Atelier By Corbais, jusqu’au 31/01 !` |

`socNomTfb` (`marketing/app/api/social/src/tfb.php`) : tabulations, retours à la ligne, espaces insécables et espaces
répétés d'un nom lu dans TF Buddy deviennent un seul espace, sans espace au bord ; rien d'autre ne change. Appliqué aux
produits de la boutique (`sfCatalogueBrut`), au catalogue des écrans (`socApiCatalogue`), au catalogue du webshop et aux
produits des promotions (`catalogue.php`) ; un catalogue gardé avant le nettoyage se lit propre (`socNomsTfb`), sans
attendre ses 6 h. Rien n'est écrit dans TF Buddy : le nom y reste tel quel.

## Quarts offerts et produits exclus (12/12/2026, validé : « Corriger les deux »)

La sonde en ligne du 12/12 (après la PR 676 : noms propres, 237 posts relus, aucune anomalie de texte), puis la règle
brute de quatre promotions lue dans TF Buddy (4 GET), montrent deux règles que le module ne lit pas :

1. **Un quart offert, pas une pièce** : « 4 Quarts + 1 Gratuit » (#2, Tartes – Ø 28 cm) et « 4/4 + 1/4 Gratuit -
   Quiches » (#40) : `trigger.quantity` 1 en `PIECE_FRACTION`, `reward` 1 en `portion_scope` `ONE_QUARTER`.
   - Avant (en ligne) : pastille « 1+1 », « 1+1 op Brownies bij L’Atelier By Halle! / 1 + 1 gratis (Tartes – Ø 28 cm). »
   - Après (proposé) : pastille « 4/4 + 1/4 », « 4/4 + 1/4 offert sur Brownies… / 1 tarte entière achetée = 1 quart
     offert (Tartes – Ø 28 cm). » ; nl « 1 hele taart gekocht = 1 kwart gratis ».
2. **Un produit exclu** : « Cougnou 4+1 » (#24) exclut « Cougnou Nature - 400 g. » (`excluded_product_ids`
   6700139) ; le module la propose quand même sur lui dans les quatre boutiques.
   - Après (proposé) : plus de post « 4+1 » sur un produit exclu (ni posts prêts, ni « Créer un post »).

### Codé (12/12/2026)

- **Le quart offert** (`socPromotionNorm`, `marketing/app/api/social/src/catalogue.php`) : un cadeau `FREE` en quart
  (`ONE_QUARTER`) ou en demi sur un déclencheur entier se dit « 4/4 + 1/4 » (même produit) ou « 1/4 offert » / « 1/4
  gratis » ; le libellé : « 1 tarte entière achetée = 1 quart offert (Tartes – Ø 28 cm). », « 1 hele taart gekocht =
  1 kwart gratis (…) » ; la quiche de même. Une portion `ANY` ne change rien (« 4+1 » reste « 4+1 »).
- **Les produits exclus** : `excluded_product_ids` du déclencheur et du cadeau sont lus (`exclus`) ; un produit exclu
  n'a la promotion ni dans les posts prêts, ni dans « Créer un post » (`sfPromotionsDe`), ni dans la sélection du
  catalogue, ni chez Trooper (`socTrPromotionsBoutique`).
- Rendu par le vrai code (`code/rendre-quarts.php`, #2 sur « Frangipane & Poire », Corbais et Halle) : `code/quarts/`,
  planche `quarts-apres.jpg` — la pastille « 4/4 + 1/4 » tient dans les quatre mises en page, sans collision.
- Tests : `api/social/bin/tests.php`, 1108 ok deux fois.

### Vérifié en ligne (12/12/2026, après la PR 680)

Sonde en lecture seule (la base dans une transaction annulée, TF Buddy : 467 GET, rien d'autre), quatre boutiques :
232 posts en promotion relus, 0 anomalie. 153 posts de quarts offerts (#2 tartes, #40 quiches), tous en « 4/4 + 1/4 »
avec « 1 tarte entière achetée = 1 quart offert » / « 1 hele taart gekocht = 1 kwart gratis », et « 1 hele quiche
gekocht = 1 kwart gratis (Quiches) » ; plus aucun « 1+1 ». Produits exclus : le Cougnou Nature (#24, #39), les pains
fermier et pavé (#34), le mini tortillon (#118) n'ont la promotion dans aucune boutique. Visuels de Halle :
`quarts-en-ligne.jpg`. La sonde est retirée de la branche.
