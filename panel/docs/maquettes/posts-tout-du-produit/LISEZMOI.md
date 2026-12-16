# Maquette — tout ce qui est lié au produit (12/12/2026)

Sam : « il doit montrer tout ce qui est lié au produit (menu, promotion, campagne, illustration) ».

Le banc : la bûche chocolat a quatre promotions de TF Buddy (2+1, le bundle « Bûche + 2 cafés », −15 % le week-end, et −20 %
fin d'année qui commence après les trois semaines des posts), un menu, elle est dans la gamme en cours **et** dans la campagne
Saint-Nicolas, et a trois sortes d'illustrations.

- `avant-1-produit.png` : l'écran en ligne. Sous le nom, une seule ligne : « 2+1 du réseau, du 19 novembre au 1 décembre · et
  3 autres · 1 menu ». On ne voit pas les autres promotions, ni que le produit est aussi dans une campagne, ni ses images.
- `apres-1-produit.png` : sous un produit coché (ou demandé dans le chat), un bloc « Lié à « Bûche chocolat » dans TF Buddy ».
  Du texte seul, sans badge :
  - **Promotions** : chacune avec ses dates. Celle qui commence après les posts est en gris.
  - **Menus** : chacun avec son prix et ce qu'il contient.
  - **Gamme et campagnes** : chaque endroit où le produit se trouve, avec ses dates.
  - **Illustrations** : la photo du webshop (cadre bordeaux : celle des posts), les photos de la médiathèque de TF Buddy, le
    dessin du catalogue.
  - **En posts** : ce que cela donne, par exemple 2 variations, 3 posts en promotion et 1 avec le menu.

Tout est déjà lu par le Marketing (promotions, menus, sources, médiathèque, dessin), sauf l'appartenance à plusieurs sources
qu'il faut réunir. Rien n'est gardé.

## Questions

1. Un clic sur une illustration la prend-il pour les posts de ce produit ? Ou bien seulement les montrer ?
2. Une campagne du produit doit-elle avoir son post, comme une promotion ? Ou bien seulement la dire ?
3. Le bloc s'ouvre-t-il pour chaque produit coché ? Ou bien d'un clic sur le produit (« Tout ce qui est lié › »), pour que la
   liste reste courte ?

`MODE=avant|apres node panel/docs/maquettes/posts-tout-du-produit/capturer.cjs <banc> <rendus>`

## Code (12/12/2026)

Sam : « 1 oui 2 non 3 clic ». Donc un clic sur une illustration la prend pour les posts de ce produit, une campagne est
seulement dite (pas de post), et le bloc s'ouvre d'un clic sur « Tout ce qui est lié › ».

- **L'écran** (`ipvPr`, `ipvLie`, `ipvIllusChoisir` de `dashboard.js`, `.ipv-lie` de `dashboard.css`) : le lien est dans la
  carte et ne coche rien. Le bloc s'ouvre dessous (un à la fois), « Refermer ‹ » le referme. Les promotions, les menus, la
  gamme et les campagnes viennent de ce qui est déjà lu. Les illustrations sont lues au clic. Un clic en prend une (cadre
  bordeaux, « celle des posts ») : elle part avec « Créer les posts », et les posts déjà prêts ou posés de ce produit sont
  redessinés avec elle.
- **Le relais** (`src/assistant_posts.php`) : la route `GET /assistant/magasin/posts/illustrations?shop=&produit=` (seules des
  clés connues et des images https ou `data:` reviennent). Le champ `illus` d'une proposition et la table `illus` de `prets`
  portent une clé, jamais une adresse.
- **Le Marketing** (`agentboutique.php`, `mediateka.php`) : la route `GET /integration/franchise/illustrations`. Elle rend la
  photo du webshop, six images au plus de la médiathèque de TF Buddy que la boutique peut prendre, et le dessin du
  catalogue. Le choix est relu au dessin (`sfAbIllusPhoto`) : une image d'une autre boutique ou périmée n'est jamais
  dessinée, c'est alors le choix d'office.
- **Captures** : `code-1-lie.png` (le bloc ouvert, le choix d'office) et `code-2-choisie.png` (une autre illustration
  prise). Gestes : `MODE=code node panel/docs/maquettes/posts-tout-du-produit/capturer.cjs <banc> <rendus>`.
- **Pas encore vu en ligne** : les vraies images de la médiathèque de Halle.
