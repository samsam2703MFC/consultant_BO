# Fiches produits du webshop : sandwiches (10/12/2026)

Demande de Sam du 10/12/2026 : « fais pareil pour les sandwiches (en prenant base sur les recettes) ». Catégories
« Sandwiches garnis », « Wrapps » et « Plateau Sandwich » (44 produits). `information_1` = français, `information_2` =
néerlandais (décision du 04/12/2026, voir `../fiches-noel/LISEZMOI.md`) : une phrase de description, une phrase
« Ingrédients : … ».

Les ingrédients viennent de la recette TF Buddy de chaque produit (`/shops/2/recipes/{id}/cost`, sous-recettes
comprises), sans emballage ni eau. Les préparations y sont suivies de leur recette complète entre parenthèses :
mayonnaise maison, salades de poulet au curry et de thon maison, américain préparé, tartare à l'italienne, pesto de
basilic maison (sous-recettes TF Buddy), et les pains de la cuisine centrale SLFood, d'après l'ERP (copie de test,
fiches « Kalkulacja ») : baguette tradition 500 g (n° 5), sandwich 35 g (n° 223), sandwich 70 g (n° 13). Les produits
achetés tout faits sans recette connue (houmous, thon mayonnaise, Philadelphia, mayonnaise, pesto, guacamole, chutney
de mangue, falafels, tortillas) restent des intitulés.

- 25 produits envoyés (`produits`), tous au webshop.
- 19 non envoyés (`non_envoyes`, avec la raison) : 3 boîtes lunch (emballages), recettes incomplètes (la baguette
  ou le pain seul : Poulet Pané, Jambon aux herbes-burrata, Mortadella, Poulet guacamole, Tartare de Saumon, Sandwich
  garni individuel ; Salade Individuelle ; Mini-Wrapp vide), recette fausse (Figues & Fromage Frais : 1 g de pâtes),
  nom et recette en désaccord (SuperClub « jambon de pays » avec du jambon cuit ; Plateau Mini Poké fait de wraps),
  pas de recette (Betterave feta noix, Falafell, Vitello tonato), et la matière « Papryka » à identifier (Salade de
  Viande Maison, Poulet Piquant).

Envoi : Actions › « Envoi — fiches produits à TF Buddy » › Run workflow, `plan` = `fiches-sandwiches`, `confirmer` =
`essai` puis `ECRIRE`. Tests : `php consultant/bin/tests_fiches_produits.php`.

Le 16/12/2026 (plan 2026-12-16), Sam : « ça doit être une description commerciale du produit » (pas de mot technique comme
« améliorant »). Les textes du webshop sont devenus deux phrases commerciales, sans liste d'ingrédients ; la liste tirée des
recettes reste dans le plan (`ingredients_fr`, `ingredients_nl`), elle n'est pas envoyée. Envoi avec `remplacer` = `REMPLACER`.
Le même jour : plus de « cuit », « fini » ni « réchauffé » en boutique dans les textes (Sam, « éviter les cuit en boutique et fini en boutique »).
Toujours le 16/12/2026 : pas de texte pompeux, une description simple et gourmande sans exagérer (Sam).
