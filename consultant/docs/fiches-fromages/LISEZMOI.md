# Fiches produits du webshop : fromages & raclettes (09/12/2026)

Demande de Sam du 09/12/2026 : pour les plateaux fromages et les raclettes, dire que le client a, par personne,
½ pain tradition ou ½ baguette, au choix en magasin. Produits retenus par Sam (catégorie « Fromages & Salaisons ») :
Plateau de fromage, Plateau de fromage & salaisons, Plateau apéritif, Plateau Raclette Classique et Mixte,
Raclette à la personne, Fondue à la personne.

`information_1` = français, `information_2` = néerlandais (décision du 04/12/2026, voir `../fiches-noel/LISEZMOI.md`).
Ces produits n'ont pas de recette dans TF Buddy, sauf le plateau apéritif (recette 206, dont viennent les fromages
nommés) et la raclette à la personne (recette 397, « raclette française ») : la première phrase ne dit que ce que le
nom dit.

Envoi : Actions › « Envoi — fiches produits à TF Buddy » › Run workflow, `plan` = `fiches-fromages`, `confirmer` =
`essai` puis `ECRIRE`. Tests : `php consultant/bin/tests_fiches_produits.php`.

Depuis le 21/12/2026, les trois plateaux de fromages (2200001, 2200002, 2200004) ont un texte plus récent, avec les fromages
et le grammage par personne, dans `../fiches-portions/LISEZMOI.md`. Renvoyer ce plan avec
`REMPLACER` après `fiches-portions` remettrait l'ancien texte, sans la portion ; sans `REMPLACER`, un texte différent est sauté.
