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
