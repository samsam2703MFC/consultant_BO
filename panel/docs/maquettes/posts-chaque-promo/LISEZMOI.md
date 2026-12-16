# Une visualisation pour chaque promotion ou bundle — maquette

Sam, 12/12/2026 : « si le produit a une ou des promotions ou des bundles, propose une visualisation de chaque ».

## Aujourd'hui (le code en ligne)

Un produit coché qui a des promotions du réseau reçoit ses variations, puis **un seul** post « avec la promotion » : la
première qui vaut pendant les trois semaines des posts (`sfAbPrets`). Les autres ne se voient que dans « Promo ▾ » d'un
post, à choisir à la main. Même chose pour les menus de TF Buddy : le premier seulement.

- `avant-1-produit.png` : la bûche chocolat, « 2+1 du réseau … · et 3 autres » ; « 1 post de plus ».
- `avant-2-posts.png` : deux variations et un post « 2+1 ». Le bundle et le −15 % n'ont pas de post.

## Proposé

Un post par promotion **et** par bundle qui vaut pendant les trois semaines, chacun avec sa pastille (« 2+1 »,
« 24,00 € », « −15 % »), son texte et ses dates, au premier jour où il vaut. Une promotion qui ne commence qu'après les
trois semaines n'en a pas (comme aujourd'hui). Le compte sous l'interrupteur nomme les promotions.

- `apres-1-produit.png` : « 3 posts de plus : Bûche chocolat (2+1, Bûche + 2 cafés, −15 % le week-end) ».
- `apres-2-posts.png`, `apres-3-posts-promos.png` : deux variations, puis les trois posts « promotion ».

Rien ne change ailleurs : chaque post garde « Promo ▾ », « Retirer », le calendrier et le tiroir.

Les visuels sont ceux du vrai dessin (`banc/rendre.php`). Au banc, les dates sous le nom sont les mêmes pour les trois ;
en vrai, chaque visuel porte les dates de sa promotion.

## Ce que cela demande

- **Le Marketing** (`sfAbPrets`) : la boucle des promotions prend chacune au lieu de la première ; un fond et une mise en
  page différents pour chacune (clé distincte, `|p{id}`).
- **L'écran** (`ipvCompte`, la ligne sous l'interrupteur) : compter une promotion par post, et les nommer.

## Questions

1. **Les menus de TF Buddy** : un post par menu aussi (« le Menu Lunch » et « le Menu Petit-déjeuner » d'un sandwich) ?
   Recommandé : oui, la même règle.
2. **Un plafond par produit** : un produit qui aurait huit promotions aurait huit posts de plus. Recommandé : quatre au
   plus par produit (les plus proches d'abord) ; les autres restent dans « Promo ▾ ».

## Code (12/12/2026)

Sam : « Coder et mettre en ligne » (les deux recommandations : un post par menu aussi, quatre au plus par produit).

- **Le Marketing** (`sfAbPrets`, `marketing/app/api/social/src/agentboutique.php`) : pour chaque produit coché, chaque
  promotion qui vaut entre le premier jour ouvert et la fin du calendrier des posts (21 jours, et pas au-delà de
  l'horizon du réseau), la plus proche d'abord, au modèle des promotions ; puis chaque menu, au modèle sans promotion
  propre. `SF_AB_PROMOS_PAR_PRODUIT` = 4 en tout par produit. Chacun prend le fond et la mise en page suivants ; un post
  retiré n'est pas remplacé par le suivant et les autres gardent leur clé. Recette : deux vérifications de plus.
- **L'écran** (`ipvPostsPromo`, `ipvCompte`, `dashboard.js`) : le même compte (le calendrier pas encore lu : 21 jours),
  et les noms sous l'interrupteur — la forme courte d'une promotion, le nom d'un bundle (sa forme courte n'est qu'un prix).
- Captures `code-1-produit.png`, `code-2-posts.png`, `code-3-posts-promos.png` : `MODE=code node capturer.cjs <banc> <rendus>`.

Capturer : `php banc/rendre.php marketing/app/api/social <rendus>`, puis
`MODE=avant node capturer.cjs <banc> <rendus>` et `MODE=apres node capturer.cjs <banc> <rendus>`.
