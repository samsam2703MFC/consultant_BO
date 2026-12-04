**Rien à coder : option B, le nombre entier est gardé, noté comme voulu** (`panel/src/preparation_tfb.php:504-510`)

# 06 · Commandes › Nouvelle commande : la quantité d'un produit à la pièce

**Question.** Un produit à la pièce doit-il accepter une quantité décimale (1,5), comme le panel ?

**Le panel TF Buddy.** `customer-order-editor.js:72` et `editor-fields.twig:24` : `min` et `step` 0,001 pour toute
quantité, sans distinguer pièce et poids. La spécification (`POST`/`PATCH /client-orders`) : `quantity` est un nombre.

**Options.** A : 3 décimales partout, comme le panel. B : un entier pour un produit à la pièce et non divisible
(`is_piece_based` sans `is_divisible`, `preparation_tfb.php:231`), 3 décimales pour le reste ; noté comme voulu.

**Recommandation : B.** Ce sont les drapeaux de TF Buddy lui-même : au magasin 3, 479 produits sur 488 sont « à la pièce,
non divisibles » ; les 4 divisibles et les 5 au poids acceptent déjà 3 décimales. A demanderait aussi de changer
l'affichage, qui arrondit une pièce : `prpQ` (`preparation_tfb.php:378-380`, et le total « Pièces » `:390-394`),
`preparation.js:107` et `:267` ; « 1,5 » s'écrirait « 2 » dans la fiche, le détail et « à produire ».

**Code.** Rien. Le refus reste au cockpit : 400 « un nombre entier de pièces », rien ne part à TF Buddy.

**Incertain.** Si un magasin vend une demi-pièce, TF Buddy devrait la marquer divisible (`is_divisible`) : c'est alors
accepté sans rien changer ici. Les images : `requete-A.png` est le corps réel du banc (quantité 2) réécrit à 1,5.
