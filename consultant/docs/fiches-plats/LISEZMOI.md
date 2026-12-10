# Fiches produits du webshop : plats préparés (10/12/2026)

Demande de Sam du 10/12/2026 : les plats préparés (catégorie « Plat Prepare - Chaud », 32 produits), avec les
ingrédients. `information_1` = français, `information_2` = néerlandais (décision du 04/12/2026, voir
`../fiches-noel/LISEZMOI.md`) : une phrase de description, puis une phrase « Ingrédients : … ». Le webshop n'affiche
pas `webshop.ingredients`, d'où les ingrédients dans le texte.

Les ingrédients sont les intitulés des composants de la recette TF Buddy du produit (`GET /recipes/{id}`, lu le
10/12/2026), sans le détail des matières et sans l'emballage. Tout est cuit ou fini en boutique.

- 16 produits envoyés (`produits`).
- 16 non envoyés (`non_envoyes`, avec la raison) : recette en désaccord avec le nom (Spaghetti Bolognaise, Cannelloni
  tomates séchées, Fusilloni al Ragu, Cime di Rappe), recette vide (Blanquette, Hachis parmentier, Gratin de pâtes au
  jambon), pas de recette (7 plats), et les deux « Plat du jour » (un prix, pas un plat).

Au 10/12/2026, aucun de ces plats n'est au webshop (`webshop_active = 0`) : les textes s'y verront à leur activation.

Envoi : Actions › « Envoi — fiches produits à TF Buddy » › Run workflow, `plan` = `fiches-plats`, `confirmer` = `essai`
puis `ECRIRE`. Tests : `php consultant/bin/tests_fiches_produits.php`.
