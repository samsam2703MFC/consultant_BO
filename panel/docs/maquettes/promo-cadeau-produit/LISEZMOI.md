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
4. le post : la photo du cannelloni, la baguette en petit dans un rond, la pastille « +1 stokbrood gratis » (jamais
   « 1 offert » seul), le bandeau « Bij 2 cannelloni · tot … », le texte qui nomme le cadeau. Halle : en néerlandais.

Côté baguette, rien ne change (elle garde sa promotion comme aujourd'hui).

## Ce que cela demande (au Marketing, rien au cockpit)

- `sfPromotionsDe` : garder la promotion sur un produit déclencheur quand le cadeau est un autre produit ;
- `socPromotionNorm` : un `court` / `courtNl` et un libellé du côté de l'acheteur (« +1 baguette offerte »,
  « +1 stokbrood gratis ») quand le produit n'est pas le cadeau ;
- le dessin du post : la photo du cadeau en petit (si elle existe ; sinon la pastille seule).

## Questions

1. La pastille du produit acheté : « +1 baguette offerte » (proposé) ou « 2 achetés = 1 baguette » ?
2. La photo du cadeau en petit sur le post : oui, ou la pastille seule ?
