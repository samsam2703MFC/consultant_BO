# Fiches produits du webshop : soupes (10/12/2026)

Demande de Sam du 10/12/2026 : « fais pareil pour les soupes » (catégorie « Soupes », 6 produits).
`information_1` = français, `information_2` = néerlandais (décision du 04/12/2026, voir `../fiches-noel/LISEZMOI.md`) :
une phrase de description, une phrase « Ingrédients : … ».

Les soupes sont livrées par la cuisine centrale (SLFood). Dans TF Buddy, la recette de chaque soupe n'est que la soupe
livrée ; les ingrédients viennent donc de sa recette dans l'ERP (copie de test, fiches « Kalkulacja »), sans emballage
ni eau. La « dynia piżmowa » de l'ERP est la courge butternut (la soupe s'appelle « Potiron & Citron » dans TF Buddy).

- 2 produits envoyés (`produits`), tous deux au webshop : Soupe Carotte & Gingembre (ERP n° 204), Soupe Potiron &
  Citron (ERP n° 207).
- 4 non envoyés (`non_envoyes`, avec la raison) :
  - Soupe Courgette : sa recette dans l'ERP (n° 210) est celle de la soupe carotte & gingembre, sans courgettes ;
  - Soupe Tomate & Boulettes : sa recette dans l'ERP (n° 350) n'a pas de boulettes ;
  - Bol de soupe et Soupe du Jour : la soupe change, pas de liste d'ingrédients fixe.

Le 11/12/2026 (plan 2026-12-11) : Soupe Courgette d'après l'ERP n° 536 (soupe courgettes de base) ; Bol de soupe et
Soupe du Jour : « selon la soupe du moment / du jour, à demander en boutique ». La Soupe Tomate & Boulettes a une
recette créée (`../recettes-centrale/LISEZMOI.md` : sans vegeta, avec les boulettes de poulet n° 498) et son texte
prêt dans `non_envoyes` : il s'écrit quand la centrale la produit.

Envoi : Actions › « Envoi — fiches produits à TF Buddy » › Run workflow, `plan` = `fiches-soupes`, `confirmer` =
`essai` puis `ECRIRE`. Tests : `php consultant/bin/tests_fiches_produits.php`.

Le 11/12/2026 (Sam) : les ingrédients du Bol de soupe sont « soupe du jour », le détail à demander en cuisine ou au
comptoir (« Een kom van de soep van de dag… in de keuken of aan de toonbank » en néerlandais). Si l'ancien texte est
déjà dans TF Buddy, l'envoi le saute : taper `REMPLACER` dans « remplacer ».

Le 16/12/2026 (plan 2026-12-16), Sam : « ça doit être une description commerciale du produit » (pas de mot technique comme
« améliorant »). Les textes du webshop sont devenus deux phrases commerciales, sans liste d'ingrédients ; la liste tirée des
recettes reste dans le plan (`ingredients_fr`, `ingredients_nl`), elle n'est pas envoyée. Envoi avec `remplacer` = `REMPLACER`.
Le même jour : plus de « cuit », « fini » ni « réchauffé » en boutique dans les textes (Sam, « éviter les cuit en boutique et fini en boutique »).
Toujours le 16/12/2026 : pas de texte pompeux, une description simple et gourmande sans exagérer (Sam).
