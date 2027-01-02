# Fiches produits du webshop : quiches (10/12/2026)

Demande de Sam du 10/12/2026 : « fais pareil pour les quiches » (catégorie « Quiches », 13 produits).
`information_1` = français, `information_2` = néerlandais (décision du 04/12/2026, voir `../fiches-noel/LISEZMOI.md`) :
une phrase de description, une phrase « Ingrédients : … ».

Dans TF Buddy, la recette de chaque quiche n'est que la quiche livrée par la cuisine centrale (SLFood), que la boutique
cuit. Les ingrédients viennent donc de sa recette dans l'ERP (copie de test, fiches « Kalkulacja » des quiches de 19 cm ;
Lorraine : 26 cm, seule taille dans l'ERP), sans emballage ni eau. Le « ser favita » de l'ERP est un fromage de type
feta, écrit ainsi (pas « feta »). L'ERP met un peu d'aneth (« koper ») dans toutes les quiches.

- 10 produits envoyés (`produits`), tous au webshop.
- 3 non envoyés (`non_envoyes`, avec la raison) : Quiche saumon & épinards (la recette a du brocoli, pas d'épinards),
  Quiche au fromage fumé, tomate & basilic (pas de basilic dans la recette de l'ERP, pas de recette dans TF Buddy),
  Quiche lardons, chèvre & tomates (pas de recette dans l'ERP).

Le 10/12/2026, la quiche aux légumes 1410008 a été sautée à l'envoi : TF Buddy la nomme « Tian de Legumes » (son nom de
base). Sam a demandé de l'écrire sous ce nom (plan 2026-12-10b).

Le 11/12/2026 (plan 2026-12-11) : la Quiche saumon & épinards est écrite d'après l'ERP n° 456 (19 cm, avec épinards).
Les deux autres ont une recette créée (`../recettes-centrale/LISEZMOI.md`, ingrédients naturels) et leur texte prêt
dans `non_envoyes` : il s'écrit quand la centrale les produit.

Envoi : Actions › « Envoi — fiches produits à TF Buddy » › Run workflow, `plan` = `fiches-quiches`, `confirmer` =
`essai` puis `ECRIRE`. Tests : `php consultant/bin/tests_fiches_produits.php`.

Le 16/12/2026 (plan 2026-12-16), Sam : « ça doit être une description commerciale du produit » (pas de mot technique comme
« améliorant »). Les textes du webshop sont devenus deux phrases commerciales, sans liste d'ingrédients ; la liste tirée des
recettes reste dans le plan (`ingredients_fr`, `ingredients_nl`), elle n'est pas envoyée. Envoi avec `remplacer` = `REMPLACER`.
Le même jour : plus de « cuit », « fini » ni « réchauffé » en boutique dans les textes (Sam, « éviter les cuit en boutique et fini en boutique »).
Toujours le 16/12/2026 : pas de texte pompeux, une description simple et gourmande sans exagérer (Sam).

Depuis le 21/12/2026, les 11 quiches envoyées par ce plan ont un texte plus récent, avec « Pour 8 à 10 personnes », dans
`../fiches-portions/LISEZMOI.md`. Renvoyer ce plan avec
`REMPLACER` après `fiches-portions` remettrait l'ancien texte, sans la portion ; sans `REMPLACER`, un texte différent est sauté.
