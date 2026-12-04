# L'acheteur : le stock théorique et les livraisons à réceptionner (04/12/2026)

Sam : « la centrale d'achat dit aux franchisés, dans leur assistant, ce qu'ils ont en stock », « tu peux lui demander
s'il me reste assez de baguettes jusque jeudi », « lance-toi, commence par le stock théorique », puis « l'assistant doit
aussi rappeler la validation des commandes entrantes de matière première dans l'ERP ».

Ce qui change à l'écran, dans **Assistant › Acheteur** — et rien d'autre :

| | Avant (`avant.png`) | Après (`apres.png`) |
|---|---|---|
| Questions prêtes | pertes · marge la plus faible · que surveiller dans mes commandes | **matières qui vont manquer** · **livraisons à réceptionner** · pertes |
| À faire | ce que Troop mesure | en tête, **« Réceptionner la commande arrivée »** quand une commande fournisseur attendue aujourd'hui ou avant n'est pas réceptionnée dans TF Buddy, avec le fournisseur et son retard, et le bouton « Ouvrir les commandes » (Achats › Commandes fournisseurs) |
| Réponses | sans donnée d'achat | l'acheteur lit le stock théorique (outil `stock_theorique`) et peut renvoyer vers « Voir mon stock » ou « Ouvrir mes commandes fournisseurs » |

La ligne « à faire » de `apres.png` est un **exemple** (« Fournisseur (exemple) ») : les commandes fournisseurs de TF
Buddy ne se lisent que du serveur, pas du banc. Le reste de la capture est le vrai dashboard de Corbais, lu en GET.

Le calcul (`panel/src/stock_theorique.php`) : théorique = stock de TF Buddy − ventes depuis l'inventaire × recette −
produits jetés × recette ; reste à une date = théorique + commandes à venir − ventes prévues (la moyenne des quatre
derniers mêmes jours). Vérifié sur Corbais le 04/12/2026 : l'usage d'une semaine retombe sur celui de TF Buddy
(baguettes : 809 des deux côtés ; 207 matières sur 241 à 1 % près, les autres s'expliquent : une portion compte ici pour
sa fraction, et un second produit sur la même matière est compté).

Ce que la vérification a montré aussi : à Corbais, TF Buddy ne tient **aucun stock** pour 193 matières sur 243 (pas
comptées à l'inventaire, livraisons pas réceptionnées) — la baguette en fait partie. Pour celles-là, l'acheteur ne donne
pas de stock théorique : il dit ce que les ventes prévues demandent, et de les compter et de réceptionner leurs livraisons.

Refaire les captures : l'en-tête de `capturer.cjs`.
