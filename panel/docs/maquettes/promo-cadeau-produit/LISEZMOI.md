# Une promotion qui offre un autre produit (12/12/2026)

Sam, devant « Tout ce qui est lié » d'un cannelloni à Halle : « gros bug, je suis sûr qu'il y a une promotion sur les
cannellonis ». Capture : `avant-capture-sam.png`.

## Aujourd'hui

La promotion existe dans TF Buddy et le Marketing la lit (sonde du 12/12/2026, `marketing/app/api/social/bin/sonde_promos_produit.php`,
workflow `sonde-promotions-tfb.yml`) :

- n° 119 « Cannellonis & Baguette », X acheté → Y, active du 01/12/2026 au 05/12/2028, Halle seule ;
- 2 achetés parmi 2110005, 2110006, 2110004 (les trois cannellonis) = 1 Baguette Tradition 500 g (1300003) offerte.

Elle est écartée de chaque cannelloni par la règle du 11/12/2026 (`sfPromotionsDe`, `franchise.php`) : « une promotion
dont le cadeau est un autre produit ne se propose que sur lui ». L'écran reçoit « aucune ». La règle visait à ne pas
écrire « 1 offert » sur le produit acheté, comme si c'était lui le cadeau.

## Proposé (`apres.png`)

La promotion se dit aussi sur les produits qu'il faut acheter, mais toujours avec son cadeau nommé :

1. la carte du produit : « 2 cannellonis achetés = 1 Baguette Tradition offerte, jusqu'au 5 décembre 2028 » ;
2. « Tout ce qui est lié » › Promotions : son nom, ce qu'il faut acheter et le cadeau, en gris la fin, la boutique et
   « le cadeau est la Baguette Tradition » ;
3. « En posts » : le post de plus avec la promotion, et elle dans « Promo ▾ » ;
4. le post : la photo du cannelloni et celle de la baguette, **détourées** (le détourage du Marketing, `socVaDetourer` :
   plus de carré gris), la pastille « +1 stokbrood gratis » (jamais « 1 offert » seul), le bandeau « Bij 2 cannelloni ·
   tot … », le texte qui nomme le cadeau. Halle : en néerlandais ;
5. **sous chaque post avec la promotion, deux interrupteurs** (Sam, 12/12/2026 : « un choix en dessous du post, soigner
   le détourage, avec ou sans pastille en options ») : « Le cadeau en photo » et « Pastille », allumés par défaut. Sans
   pastille, le cadeau se dit sous le nom (« +1 stokbrood gratis bij 2 cannelloni ») ; il reste toujours dit quelque
   part. Les quatre rendus sont en bas de `apres.png`.

Côté baguette, rien ne change (elle garde sa promotion comme aujourd'hui).

## Ce que cela demande (au Marketing, rien au cockpit)

- `sfPromotionsDe` : garder la promotion sur un produit déclencheur quand le cadeau est un autre produit ;
- `socPromotionNorm` : un `court` / `courtNl` et un libellé du côté de l'acheteur (« +1 baguette offerte »,
  « +1 stokbrood gratis ») quand le produit n'est pas le cadeau ;
- le dessin du post : la photo du cadeau détourée à côté du produit (sans photo du cadeau, l'interrupteur n'est pas
  proposé), la pastille facultative, le cadeau sous le nom sans pastille ; deux champs de plus dans une proposition
  (`cadeau`, `pastille`), relus par le Marketing ;
- l'écran du dashboard : les deux interrupteurs sous le post (`ipv*` de `dashboard.js`), comme « Prix ».

## Décidé

- Photo du cadeau et pastille : deux options sous le post, le détourage soigné (Sam, 12/12/2026).
- La pastille : « +1 baguette offerte » / « +1 stokbrood gratis » (proposé, pas contredit).

## Code (12/12/2026, Sam : « Coder et mettre en ligne »)

- **Marketing** (`marketing/app/api/social/src/`) :
  - `franchise.php` : `sfPromotionsDe` garde la promotion sur ce qu'on achète ; `sfPromoCoteAchat` écrit son `court`
    (« +1 baguette offerte », « +1 stokbrood gratis » ; « −2 € sur … », « … à 3 € » selon le type de récompense), le
    libellé accordé au féminin et, en néerlandais, avec les noms néerlandais du catalogue ; `cadeau` : les produits, le
    nom, la phrase (« +1 baguette offerte pour 2 achetés ») et la condition. Sur le cadeau lui-même, `cadeau` est `null` :
    comme avant.
  - `catalogue.php` : le cadeau d'une promotion « X acheté → Y » garde son type de récompense, sa valeur, ses noms ;
    `socPromoNomCourt`, `socPromoFeminin` (« baguette » → offerte).
  - `assistant.php` : `sansCadeau`, `sansPastille` dans une proposition, seulement pour une promotion qui a un cadeau.
  - `visuel_affiche.php` : `socVaAvecCadeau` (le produit sur les trois quarts, le cadeau détouré en bas à droite, incliné
    de 16°) dans les dix mises en page qui ont un produit ; la pastille nomme le cadeau, la condition sous le titre ;
    sans pastille, la phrase du cadeau sous le titre (Plein cadre : dans la ligne du bas).
  - `agentboutique.php` : la photo du cadeau (médiathèque de TF Buddy, sinon webshop) ; sans photo, pas d'interrupteur
    (`photo: false`) ; la clé du post porte `|sc`, `|sp`.
- **Cockpit** : `panel/src/assistant_posts.php` laisse passer `sansCadeau`, `sansPastille` (vrais seulement) et le cadeau
  de la promotion (nom, phrase, photo) ; `dashboard.js` : `ipvCadeauRang`, la rangée « Cadeau : … · Le cadeau en photo ·
  Pastille » sous chaque post (et dans le tiroir), un clic redessine ; la carte du produit et « Tout ce qui est lié »
  disent la phrase et le cadeau.
- **Tests** : la recette du Social (`php marketing/app/api/social/bin/tests.php`, 1119 ok) et
  `php panel/bin/tests_assistant_posts.php` (99 ok).
- **Rendus du vrai dessin** : `code-rendus.jpg` — en haut, Vitrine avec cadeau et pastille, cadeau sans pastille,
  pastille sans cadeau, ni l'un ni l'autre ; en bas, Plein cadre (avec, sans pastille), L'étiquette, La promotion.
