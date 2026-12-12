# Posts : un produit demandé sans photo — maquette (12/12/2026)

Sam : « si le produit demandé n'a pas de photo (médiathèque ou webshop), seulement le dire dans le chat ».

Aujourd'hui (en ligne depuis le 12/12/2026, `posts-autres-produits`) : le produit nommé dans le chat est coché comme les
autres, et son post part avec un grand vide au milieu (le moteur du Marketing, `sfAbVisuel` → `socVaPost`, dessine sans
photo quand ni la Médiathèque de TF Buddy, ni le webshop, ni le catalogue n'en ont). À Halle, 278 des 473 produits lus
le 12/12/2026 n'ont pas de photo au webshop (`webshop_image` vide) : le cas est fréquent.

| Écran | Capture |
|---|---|
| Avant 1 : « le croissant et le damier » → les deux cochés à droite | `avant-1-chat.png` |
| Avant 2 : le post du damier, un vide au milieu (rendu réel : `img/damier-vitrine-creme.jpg`, `banc/rendre.php`) | `avant-2-post-sans-photo.png` |
| Après : l'agent le dit dans le fil, une phrase ; le damier n'est pas coché, pas de post pour lui ; le croissant suit son cours | `apres-chat.png` |

La phrase : « Je n'ai pas de photo de « Damier - 100 g. », ni dans la médiathèque ni sur le webshop : pas de post pour
lui. Ajoutez une photo dans la médiathèque de TF Buddy, puis redemandez-le-moi. » Rien d'autre : ni bouton, ni bloc à
droite. Si aucun produit demandé n'a de photo, seule la phrase.

    node panel/docs/maquettes/posts-sans-photo/capturer.cjs <banc>

(le banc : voir `../posts-autres-produits/capturer-code.cjs`)

## Ce que cela demande

- **Le Marketing** : dire, pour les produits trouvés dans le chat (huit noms au plus), s'ils ont une photo — la
  Médiathèque de TF Buddy (`socMtkListe`, par son API), puis la photo du webshop, puis l'illustration du catalogue : la
  même règle que le dessin (`sfAbVisuel`). Une lecture de plus, seulement pour ces quelques produits.
- **Le relais** (`agpComprendre`, `amProduitsDemandes`) : un produit trouvé sans photo passe dans `sansPhoto`, pas dans
  les produits cochés.
- **L'écran** (`iaProduitsFil`) : la phrase ; rien à droite.

## Questions

1. **La liste « Un autre produit » et le brief** : un produit sans photo y est aujourd'hui cochable (et son post a le
   vide). Le laisser ainsi (seul le chat change), ou l'y montrer en gris « pas de photo », pas cochable ?
2. **L'illustration du catalogue** (le dessin du produit, déjà sans fond, quand le catalogue en a un) compte-t-elle comme
   une photo ? Recommandé : oui (le post est alors dessiné normalement).

## Réponses de Sam

1. « Aussi liste et brief » : en gris « pas de photo », pas cochable.
2. L'illustration du catalogue compte (recommandation, pas d'objection).

## Code (12/12/2026, Sam : « code le sans photo et mets en ligne »)

- **Ce qui est « sans photo »** : ni photo du webshop, ni illustration du produit au catalogue, ni image dans la
  Médiathèque de TF Buddy (celle du magasin ou du réseau, en cours de validité, au cadrage « plein »). La bulle
  décorative (`img/illus/decorative/bubble.png`), que le catalogue donne à un produit qu'il ne sait pas dessiner, ne
  compte pas comme une illustration. À Halle, le 12/12/2026 : 248 produits au webshop, 41 sans photo du webshop mais
  avec leur dessin (des posts, comme avant), 17 avec la bulle seule (Croûtes, Granola, Financier, les Tartissières…) :
  la médiathèque n'est lue que pour ces derniers.
- **Le Marketing** (`marketing/app/api/social/src/agentboutique.php`, `sfAbSansPhoto`) : `…/produits` marque
  `sansPhoto: true` ; la réponse de la médiathèque est gardée par magasin (`tfb_cache_mtkphoto_{shop}`) : une photo
  trouvée 6 h, une absence 5 min (une photo ajoutée compte vite) ; 40 lectures au plus par appel ; une médiathèque muette
  ne retire rien. `…/prets` écarte un produit sans photo (et d'un post « La gamme ») ; s'il ne reste rien : 422 « Aucun
  de ces produits n'a de photo… ». Le brief (`sfCmBrief`) refuse un produit sans photo nommé (422) et « Choisissez pour
  moi » les laisse de côté. `socMtkLue` (`mediateka.php`) dit `null` quand TF Buddy ne répond pas.
- **Le relais** (`panel/src/assistant_posts.php`) : `agpProduits` passe `sansPhoto` ; `agpComprendre` met un nom dont
  tous les produits sont sans photo au statut `sansPhoto` (pas « introuvable »), et retire les produits sans photo des
  trouvés ou des choix en les nommant (`sansPhoto` du terme).
- **L'écran** (`dashboard.js`) : le fil dit « Je n'ai pas de photo de « X », ni dans la médiathèque ni sur le webshop :
  pas de post pour lui. Ajoutez une photo dans la médiathèque de TF Buddy, puis redemandez-le-moi. » (« pour eux » s'ils
  sont plusieurs), sans bouton, rien à droite ; la liste et le brief le montrent en gris « pas de photo », case et
  bouton éteints ; « Toute la catégorie » et « Choisissez pour moi » ne comptent que les produits avec photo ; une
  catégorie du brief dit « N avec photo », et sans aucune, elle est éteinte.
- **Gestes au banc** : `node panel/docs/maquettes/posts-sans-photo/capturer-code.cjs <banc>`, captures `code-1-liste`,
  `code-2-chat`, `code-3-brief`. Tests : `php panel/bin/tests_assistant_posts.php`, la recette du Social
  (`marketing/app/api/social/bin/tests.php`, la médiathèque).

## Correctif du 12/12/2026 : les promotions et les menus des produits du webshop

Sam, devant « Cannelloni - ricotta & épinards » demandé dans le chat : « pas été récupérer tous les bundles ou promotions
liés au produit ». La liste ne les donnait qu'aux produits de la gamme et des campagnes ; ceux du webshop n'en avaient pas
avant « Créer les posts ». Le Marketing les donne maintenant à tous (`sfAbProduits`, `sfAbMenusWebshop`), et le banc le
vérifie (le croissant du webshop, son bundle et son menu, `code-2-chat`).
