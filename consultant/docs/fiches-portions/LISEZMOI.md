# Fiches produits du webshop : plateaux fromages, tartes et quiches — portions (21/12/2026)

Demande de Sam du 21/12/2026 : « dans la description des plateaux fromages mettre une description des types de
fromages et du grammage par personne, et le mettre pour toutes les tartes et les quiches entre 8 et 10 personnes ».
Réponses de Sam le même jour : la composition des plateaux est celle du plateau apéritif (recette TF Buddy n° 206 :
comté, gruyère, tomme de montagne, mimolette, vieux gouda, 50 g de chacun, et 4 × 25 g de salaisons italiennes par
personne) ; « 8 à 10 personnes » va sur les tartes de 28 cm, les tartes aux fruits frais et toutes les quiches.

Le plan part des textes en ligne le 21/12/2026 (lus par `/shops/{s}/products/available?include=webshop`) et n'y ajoute
que la portion ; les produits encore sans description restent dans `non_envoyes`. Les textes changent : l'envoi se fait
avec `remplacer` = `REMPLACER` (seuls les produits de ce plan sont touchés).

Envoi : Actions › « Envoi — fiches produits à TF Buddy » › Run workflow, `plan` = `fiches-portions`, `confirmer` =
`essai` puis `ECRIRE`, `remplacer` = `REMPLACER`. Tests : `php consultant/bin/tests_fiches_produits.php`.

## Avant / après (français)

| Produit | Avant | Après |
|---|---|---|
| Plateau de fromage | Plateau de fromages à partager. Avec ½ pain tradition ou ½ baguette par personne, au choix en magasin. | Plateau de fromages à partager : comté, gruyère, tomme de montagne, mimolette et vieux gouda, 250 g par personne (50 g de chacun). Avec ½ pain tradition ou ½ baguette par personne, au choix en magasin. |
| Plateau de fromage & salaisons | Plateau de fromages et de salaisons à partager. Avec ½ pain tradition ou ½ baguette par personne, au choix en magasin. | Plateau à partager : 250 g de fromages par personne (comté, gruyère, tomme de montagne, mimolette, vieux gouda) et 100 g de salaisons italiennes. Avec ½ pain tradition ou ½ baguette par personne, au choix en magasin. |
| Plateau apéritif | Plateau apéritif de fromages (comté, gruyère, tomme de montagne, mimolette, vieux gouda) et de salaisons italiennes. Avec ½ pain tradition ou ½ baguette par personne, au choix en magasin. | Plateau apéritif : 250 g de fromages par personne (comté, gruyère, tomme de montagne, mimolette, vieux gouda) et 100 g de salaisons italiennes. Avec ½ pain tradition ou ½ baguette par personne, au choix en magasin. |
| Abricot | Tarte aux abricots sur une pâte levée. Une tarte de 28 cm. | Tarte aux abricots sur une pâte levée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Abricot & Cerise | Tarte aux abricots et aux cerises sur une pâte levée. Une tarte de 28 cm. | Tarte aux abricots et aux cerises sur une pâte levée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Abricot & Rhubarbe | Tarte aux abricots et à la rhubarbe sur une pâte levée, avec des amandes. Une tarte de 28 cm. | Tarte aux abricots et à la rhubarbe sur une pâte levée, avec des amandes. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Brookie | Brookie : un brownie au chocolat noir et une pâte à cookie, avec noix de pécan et noisettes. Format de 28 cm. | Brookie : un brownie au chocolat noir et une pâte à cookie, avec noix de pécan et noisettes. Format de 28 cm, pour 8 à 10 personnes. |
| Brownies | Brownie au chocolat noir. Format de 28 cm. | Brownie au chocolat noir. Format de 28 cm, pour 8 à 10 personnes. |
| Bréslienne | Tarte flan à la brésilienne : un flan aux œufs et au lait sur une pâte sucrée, avec de la crème fraîche et des éclats de noisettes caramélisées. Une tarte de 28 cm. | Tarte flan à la brésilienne : un flan aux œufs et au lait sur une pâte sucrée, avec de la crème fraîche et des éclats de noisettes caramélisées. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Cerise | Tarte aux cerises sur une pâte levée. Une tarte de 28 cm. | Tarte aux cerises sur une pâte levée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Flan Breton | Flan breton : un flan aux œufs et au lait sur une pâte sucrée. Une tarte de 28 cm. | Flan breton : un flan aux œufs et au lait sur une pâte sucrée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Frangipane | Tarte à la frangipane, une crème d'amandes moelleuse sur une pâte sucrée. Une tarte de 28 cm. | Tarte à la frangipane, une crème d'amandes moelleuse sur une pâte sucrée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Frangipane & Abricots | Tarte à la frangipane et aux abricots, sur une pâte sucrée. Une tarte de 28 cm. | Tarte à la frangipane et aux abricots, sur une pâte sucrée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Frangipane & Poire | Tarte à la frangipane et aux poires, sur une pâte sucrée. Une tarte de 28 cm. | Tarte à la frangipane et aux poires, sur une pâte sucrée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Frangipane & Pommes | Tarte à la frangipane et aux pommes, sur une pâte sucrée. Une tarte de 28 cm. | Tarte à la frangipane et aux pommes, sur une pâte sucrée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Fromage | Tarte au fromage blanc, crémeuse, sur une pâte levée. Une tarte de 28 cm. | Tarte au fromage blanc, crémeuse, sur une pâte levée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Groseille | Tarte aux groseilles vertes, parfumée à la cannelle, sur une pâte levée. Une tarte de 28 cm. | Tarte aux groseilles vertes, parfumée à la cannelle, sur une pâte levée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Moelleux au chocolat | Moelleux au chocolat noir, en tarte. Une tarte de 28 cm. | Moelleux au chocolat noir, en tarte. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Plusieurs Fruits | Tarte aux fruits : poires, abricots et cerises, sur une pâte levée. Une tarte de 28 cm. | Tarte aux fruits : poires, abricots et cerises, sur une pâte levée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Poires & Chocolat | Tarte aux poires et au chocolat, sur une crème pâtissière et une pâte levée. Une tarte de 28 cm. | Tarte aux poires et au chocolat, sur une crème pâtissière et une pâte levée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Pommes Amandes | Tarte aux pommes et aux amandes, sur une pâte levée. Une tarte de 28 cm. | Tarte aux pommes et aux amandes, sur une pâte levée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Pommes Parisienne | Tarte parisienne aux pommes : des pommes et une crème pâtissière sous une couche moelleuse aux amandes. Une tarte de 28 cm. | Tarte parisienne aux pommes : des pommes et une crème pâtissière sous une couche moelleuse aux amandes. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Pommes Tranches | Tarte aux pommes en tranches sur une crème pâtissière. Une tarte de 28 cm. | Tarte aux pommes en tranches sur une crème pâtissière. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Rhubarbe | Tarte à la rhubarbe sur une pâte levée, avec des amandes. Une tarte de 28 cm. | Tarte à la rhubarbe sur une pâte levée, avec des amandes. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Rhubarbe & Fraises | Tarte à la rhubarbe et aux fraises sur une pâte levée. Une tarte de 28 cm. | Tarte à la rhubarbe et aux fraises sur une pâte levée. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Rhubarbe Parisienne | Tarte parisienne à la rhubarbe, sous une couche moelleuse aux amandes. Une tarte de 28 cm. | Tarte parisienne à la rhubarbe, sous une couche moelleuse aux amandes. Une tarte de 28 cm, pour 8 à 10 personnes. |
| Tarte Banane | Tarte aux bananes sur une crème pâtissière, avec de la crème fraîche. | Tarte aux bananes sur une crème pâtissière, avec de la crème fraîche. Pour 8 à 10 personnes. |
| Tarte TuttiFrutti | Tarte aux fruits frais sur une crème pâtissière : ananas, fraises, groseilles, kiwis et melon, avec de la crème fraîche. | Tarte aux fruits frais sur une crème pâtissière : ananas, fraises, groseilles, kiwis et melon, avec de la crème fraîche. Pour 8 à 10 personnes. |
| Quiche Grecque | Quiche grecque aux épinards, tomates, fromage de type feta et olives noires, parfumée à l'ail et au thym. | Quiche grecque aux épinards, tomates, fromage de type feta et olives noires, parfumée à l'ail et au thym. Pour 8 à 10 personnes. |
| Quiche Jambon & Chicons | Quiche au jambon et aux chicons, dans un appareil crémeux aux œufs. | Quiche au jambon et aux chicons, dans un appareil crémeux aux œufs. Pour 8 à 10 personnes. |
| Quiche Lorraine | Quiche lorraine au jambon, fromage et poireaux, dans un appareil crémeux aux œufs. | Quiche lorraine au jambon, fromage et poireaux, dans un appareil crémeux aux œufs. Pour 8 à 10 personnes. |
| Quiche Montagnarde | Quiche montagnarde aux pommes de terre, lard et fromage fumé, avec une note de champignons. | Quiche montagnarde aux pommes de terre, lard et fromage fumé, avec une note de champignons. Pour 8 à 10 personnes. |
| Quiche Poulet & Gorgonzola | Quiche fondante au poulet et au gorgonzola, avec épinards et brocoli. | Quiche fondante au poulet et au gorgonzola, avec épinards et brocoli. Pour 8 à 10 personnes. |
| Quiche aux champignons | Quiche aux champignons de Paris et aux oignons, dans un appareil crémeux aux œufs. | Quiche aux champignons de Paris et aux oignons, dans un appareil crémeux aux œufs. Pour 8 à 10 personnes. |
| Quiche boeufs & curry de légumes | Quiche au bœuf et aux légumes au curry (poivrons, courgettes, tomates), avec une touche fruitée de poire. | Quiche au bœuf et aux légumes au curry (poivrons, courgettes, tomates), avec une touche fruitée de poire. Pour 8 à 10 personnes. |
| Quiche feta, aubergines & citron | Quiche aux aubergines et courgettes, au fromage de type feta et au zeste de citron. | Quiche aux aubergines et courgettes, au fromage de type feta et au zeste de citron. Pour 8 à 10 personnes. |
| Quiche légumes du soleil – ⌀ 19 cm | Quiche aux légumes façon tian, avec carottes, aubergines et courgettes, de 19 cm. | Quiche aux légumes façon tian, avec carottes, aubergines et courgettes, de 19 cm. Pour 8 à 10 personnes. |
| Quiche roquette, chèvre & miel | Quiche au fromage de chèvre, à la roquette et au miel, entre sucré et salé. | Quiche au fromage de chèvre, à la roquette et au miel, entre sucré et salé. Pour 8 à 10 personnes. |
| Quiche saumon & épinards | Quiche au saumon et aux épinards, avec une pointe de brocoli et d'aneth. | Quiche au saumon et aux épinards, avec une pointe de brocoli et d'aneth. Pour 8 à 10 personnes. |

## Non envoyés (pas encore de description)

- 1150023 Bleuet
- 6700282 Flan Brésilienne
- 6700281 Flan Framboise
- 6700286 Frangipane & Cerises
- 6700246 Riz
- 6700247 Riz Croustillant
- 1121005 Tarte Banane - Fraises
- 1121001 Tarte Fraises
- 1410001 Quiche au Fromage Fumé, Tomate & Basilic
- 1410011 Quiche lardons, chèvre & tomates
