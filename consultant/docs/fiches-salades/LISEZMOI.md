# Fiches produits du webshop : salades (10/12/2026)

Demande de Sam du 10/12/2026 : « fais pareil pour les salades » que pour les plats préparés (catégories « Salades »,
« Salades féculentes » et « Salade de pâtes », 23 produits). `information_1` = français, `information_2` = néerlandais
(décision du 04/12/2026, voir `../fiches-noel/LISEZMOI.md`) : une phrase de description, puis une phrase
« Ingrédients : … ». Le webshop n'affiche pas `webshop.ingredients`, d'où les ingrédients dans le texte.

Les ingrédients sont les intitulés des composants de la recette TF Buddy du produit (`GET /recipes/{id}`, lu le
10/12/2026), sans le détail des matières, sans l'emballage ni l'eau. Tout est préparé en boutique.

- 15 produits envoyés (`produits`).
- 8 non envoyés (`non_envoyes`, avec la raison) : recette en désaccord avec le nom (Salade de pâtes Tomates &
  Mozzarella : burrata dans la recette ; Poke Saumon : une tarte à l'abricot), recette incomplète (Salades Légumes de
  Saisons, Salades d'accompagnement 4 à 6 personnes : la feuille de chêne seule), pas de recette (Salade Carpaccio,
  Salade de pêches au thon, Salade de Lentilles, Salade de Quinoa au thon rouge).

Au 10/12/2026, 12 de ces salades sont au webshop (`webshop_active = 1`).

Envoi : Actions › « Envoi — fiches produits à TF Buddy » › Run workflow, `plan` = `fiches-salades`, `confirmer` =
`essai` puis `ECRIRE`. Tests : `php consultant/bin/tests_fiches_produits.php`.
