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

## Recettes complètes des préparations livrées toutes faites (10/12/2026, version 2026-12-10b)

Demande de Sam : une préparation livrée toute faite (« poche », boulettes…) ne reste pas un simple intitulé, sa recette
complète suit entre parenthèses. Sources : l'ERP de la cuisine centrale SLFood (copie de test, `/production`, fiches
« Kalkulacja » : boulette 100 g, purée, sauce tomate maison, choux farcis, lasagne jambon-bolognaise, cannelloni
ricotta-épinards, vol-au-vent ; Sam a confirmé le 10/12 que la purée, la poche vol-au-vent et la boulette 90 g viennent
de la centrale) et les sous-recettes TF Buddy (sauce chili, sauce taleggio, sauce salsiccia, pesto de basilic maison,
riz pour poke bowl).

Restent des intitulés, faute de recette connue : les sauces du fournisseur Berdiff (arrabbiata, cacahuète, tikka), la
sauce curry, la sauce liégeoise, la béchamel, la sauce aux champignons maison, la marinade des hauts de cuisses, le
pesto, le houmous, les falafels, le thon mayonnaise, le poulet effiloché et le poulet mariné. Le Cannelloni poulet &
estragon n'est pas changé : sa recette dans l'ERP n'a pas d'estragon, mais du brocoli et des pistaches.

Envoi : `plan` = `fiches-plats` puis `fiches-salades`, `remplacer` = `REMPLACER` (les textes sont déjà remplis).

Le 16/12/2026 (plan 2026-12-16), Sam : « ça doit être une description commerciale du produit » (pas de mot technique comme
« améliorant »). Les textes du webshop sont devenus deux phrases commerciales, sans liste d'ingrédients ; la liste tirée des
recettes reste dans le plan (`ingredients_fr`, `ingredients_nl`), elle n'est pas envoyée. Envoi avec `remplacer` = `REMPLACER`.
Le même jour : plus de « cuit », « fini » ni « réchauffé » en boutique dans les textes (Sam, « éviter les cuit en boutique et fini en boutique »).
Toujours le 16/12/2026 : pas de texte pompeux, une description simple et gourmande sans exagérer (Sam).
