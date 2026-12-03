# Complétude de l'ERP : les jauges (maquette, 29/11/2026)

Demande de Sam : « faire une section spécifique avec les jauges pour cette page, la page avec les recettes et food cost et
autre si nécessaire (pour voir si tout est bien complet dans l'ERP), de type catégories, section, food cost… ; fais une
maquette en screenshot et puis on valide ». Validé le 29/11/2026 (« oui oui » : Recettes à corriger et Paramétrage produits déplacés
dans la section, les formules écartées) et codé : `consultant/src/completude_erp.php` ; « tout est api tf buddy ».

| Fichier | Ce que c'est |
|---|---|
| `ecran.png` | **l'écran livré** (site assemblé, l'API remplacée par la réponse calculée sur les mêmes données) : sans les formules (groupe « Bundle & Promotion », 25 902 €), 602 901 € de ventes, 2 jauges sur 8 au-dessus de 95 % |
| `apres.png` | une section du rail « Complétude ERP » : la page des jauges, puis les pages où l'on complète (Catégories et sections, Recettes à corriger, Paramétrage produits) ; huit jauges en trois groupes, chacune pondérée par les ventes, avec ce qui manque le plus et la page où le compléter |

**Données réelles, lues en lecture seule le 29/11/2026** : les ventes par produit des 8 dernières semaines des magasins 2,
3, 4, 5 (`/shops/{id}/statistics/sales/product-category-groups`, 628 804 € TTC), `/product-categories`, les fiches des
produits (`/shops/{id}/products/available`, 96,6 % du CA retrouvé). Couleurs : vert à 95 % et plus, or de 80 à 95 %, rouge
en dessous.

| Jauge | Mesure | Complet |
|---|---|---|
| Catégorie → section | la catégorie a une zone de production | 73,5 % |
| Produit → secteur | le produit a un `sector_id` | 53,2 % |
| Recette liée | le produit a un `id_recipe` | 93,5 % |
| Coût complet | `margin_status` COMPLETE | 69,7 % |
| Coût plausible | le coût ne dépasse pas la vente nette | 96,9 % |
| Coût sur achats réels | sans `uses_reference_prices` | 86,6 % |
| Allergènes | `allergene` ou `grouped_allergens` | 80,4 % |
| Marge attendue | `expected_margin` renseignée | 57,7 % |

## V2 (29/11/2026, validée : « push online », et codée)

Sam : « ça on retire [Coût plausible, Coût sur achats réels] et on laisse le nombre de produits reliés à une matière première
dans les recettes (comme le food cost), attention au double emploi » ; puis le choix « Matières → recettes ».

| Fichier | Ce que c'est |
|---|---|
| `v2-avant.png` | les huit jauges telles qu'elles sont en ligne |
| `v2-apres.png` | sept jauges : « Coût plausible » et « Coût sur achats réels » retirées ; « Matières reliées aux recettes » : les matières en stock employées par au moins une recette vendue, et les doublons possibles (la même matière sous deux fiches). **Chiffres d'exemple** : le stock n'est pas lisible depuis la session cloud (401) |

Pas de double emploi : la jauge reprend l'analyse de Recettes à corriger (les recettes et le stock qu'elle lit déjà, la règle
« Matière jamais en recette »), elle ne relit rien. « Coût complet » reste.

## Les marges brutes (29/11/2026, mise en ligne : la version par catégorie)

Sam : « rajouter un tableau avec les marges brutes par produits moins de 30 %, ensuite 40, 50, 60, 70 ; tu peux décimer plus
bas si besoin ; le but est d'arriver à 37 % en moyenne pondérée partout ; rajoute la pondération de volume ».

| Fichier | Ce que c'est |
|---|---|
| `marges-ecran.png` | **l'écran mis en ligne** (« push online »), capturé avec les chiffres de la maquette : la version par catégorie |
| `marges-avant.png` | la page des jauges telle qu'elle est |
| `marges-categories.png` | **la version par catégorie** (« le tableau doit me donner quelles marges pour quelles catégories et quel est le poids ») : une ligne par catégorie (les 16 qui font 88 % du CA, puis les autres), une barre = son poids dans le CA, colorée selon sa marge (trois rouges sous 60 %, gris de 60 à 70 % — l'objectif 63 % —, bleu à 70 % et plus), un trait = son poids dans le volume ; puis le poids (CA, volume), la marge pondérée (CA, volume) et ce qu'il faut gagner pour 37 % de food cost |
| `marges-apres-graphique.png` | **la version graphique** (« fais un tableau plus graphique avec des colonnes de couleurs ») : une colonne par tranche, sa hauteur = la part du CA, un trait = la part du volume (même axe : des parts du total), la couleur = la place face à l'objectif (trois rouges sous l'objectif, du plus loin au plus proche ; gris autour de 63 % ; bleu au-dessus — rouge ↔ bleu plutôt que rouge ↔ vert, lisible pour les daltoniens ; palette vérifiée avec le validateur du skill dataviz), et sous chaque tranche ce qu'il faut gagner ; le tableau reste derrière « Voir le tableau » |
| `marges-apres.png` | la première version, en tableau : sous les jauges, « Les marges brutes » : le food cost pondéré par le CA et par le volume, l'objectif (37 % de food cost, soit 63 % de marge), ce qu'il faut gagner sur le coût, chaque magasin ; le tableau par tranche de marge (négative, 0–10, 10–20, 20–30, puis par 10 jusqu'à 70 et plus), produits, CA HT, volume, marge pondérée par le CA et par le volume, à gagner pour 37 % ; une tranche s'ouvre sur ses produits |

**Données réelles** (lecture seule, 29/11/2026) : les ventes par produit des 8 dernières semaines des 4 magasins, les seuls
produits au coût complet (`margin_status` COMPLETE, coût et vente HT positifs), sans les formules : 295 produits,
415 759 € HT. À confirmer : « 37 % » lu comme le food cost visé (la cible du réseau au cockpit est 40 %, `foodCostCible`).

**Ce qui est en ligne** (choix annoncés, sans réponse contraire) : le tableau par catégorie remplace le graphique par
tranche ; les 37 % de food cost (63 % de marge) ne valent que pour cette page (`CPL_FC_CIBLE` ; la cible du réseau,
`foodCostCible` 40 %, ne change pas) ; seuls les produits au coût complet sont comptés. Serveur : `cplMarges`
(`consultant/src/completude_erp.php`, la réponse de `GET /produits/completude` porte `marges`) ; les ventes de
`cseVentes` portent leur magasin. Tout par l'API de TF Buddy, rien de relu en plus des ventes déjà lues pour les jauges.

## Le prix à monter par pièce (29/11/2026, validé et mis en ligne)

Sam : « À gagner pour 37 % : rajouter le prix à augmenter par pièce pour y arriver », puis à la validation : « yes, put on
it ; mettre le prix de vente ou le prix d'achat : prix de vente +0,38 €, ou acheter xx moins cher (calculer) ».
En ligne (`marges-prix-ecran.png`, données réelles) : deux colonnes, « Prix de vente par pièce TTC » (+0,38 €, et dessous
le prix moyen avant → après) et « ou prix d'achat par pièce HT » (−0,13 €, le coût moyen avant → après), sur les seuls
produits sous l'objectif ; au survol, combien de produits de la catégorie. Le coût à baisser par pièce = l'« à gagner » de
ces produits ÷ leurs pièces vendues.

| Fichier | Ce que c'est |
|---|---|
| `marges-prix-avant.png` | le tableau en ligne |
| `marges-prix-apres.png` | une colonne « Prix à monter par pièce TTC » : la hausse moyenne par pièce des seuls produits sous 37 % de food cost (pondérée par leurs pièces vendues), et dessous leur prix moyen avant → après ; au survol, combien de produits de la catégorie sont concernés. Le légende du poids passe sur deux lignes pour faire la place |

**Le calcul**, par produit sous 37 % : prix HT visé = coût ÷ 0,37 ; la hausse = (coût ÷ 0,37 − ventes HT) × (ventes TTC ÷ ventes HT),
divisée par les pièces vendues. Monter le prix demande plus que baisser le coût : les 38 030 € à gagner sur le coût valent
environ 109 000 € TTC de ventes en plus, car le prix monté relève aussi les 37 %. Données réelles des 8 semaines (les mêmes
que le tableau : les « à gagner » recalculés tombent juste).

## Les produits, marge technique 2,85 (29/11/2026, validé « tout HT » et mis en ligne)

Sam : « il me faut un tableau avec les produits / le prix de vente / marge technique (2,85) // ensuite le prix d'achat
théorique / le prix d'achat actuel / et la différence entre théorique et actuel ».

| Fichier | Ce que c'est |
|---|---|
| `produits-coef-avant.png` | le bas de la page en ligne (le tableau par catégorie) |
| `produits-coef-ecran.png` | **l'écran mis en ligne**, tout HT, avec les recettes à vérifier |
| `produits-coef-apres.png` | la maquette (prix TTC) : dessous, « Les produits · marge technique 2,85 » : par produit (moyenne du réseau, 8 semaines), le prix de vente TTC, la marge technique actuelle (vente TTC ÷ achat HT, rouge sous 2,50, or sous 2,85), le prix d'achat théorique HT (vente TTC ÷ 2,85), le prix d'achat actuel HT (le coût de la recette dans TF Buddy), la différence par pièce et sur 8 semaines ; les 20 plus gros écarts, puis les autres (« Voir tout »), un filtre par catégorie |

**La réponse de Sam : « tout HT »**. Le prix de vente est HT partout : la marge technique = vente HT ÷ achat HT, le prix
d'achat théorique = vente HT ÷ 2,85 (soit 35,1 % de food cost) ; la colonne « Prix de vente par pièce » du tableau par
catégorie passe aussi en HT. Les coûts au-dessus du prix de vente sortent du classement, « recettes à vérifier » (proposé,
sans réponse contraire), avec le bouton vers Recettes à corriger. En ligne (`produits-coef-ecran.png`, données réelles) :
288 produits classés, 201 achetés au-dessus du théorique, 41 447 € sur 8 semaines (plus que les 38 030 € à 37 % : 2,85 en HT
vise 35 %), 7 recettes à vérifier. Serveur : `cplProduits` (`marges` › `parProduit`).
Le champ `expected_margin` des fiches TF Buddy ne sert pas : il mêle des coefficients (2,50 : 215 fiches ; 3,00 : 88) et des
pourcentages (30, 60, 65, 67…). Des coûts plus hauts que le prix de vente (Opéra Ind. 22,64 € pour 4,50 € ; Chocolat & Caramel
Mignardise 42,45 € pour 1,50 €) sont presque sûrement des recettes fausses.

## 2,85 partout (29/11/2026, mis en ligne)

Les deux tableaux visaient deux objectifs : 37 % de food cost (soit 2,70 en HT) pour les catégories, 2,85 en HT (35,1 %) pour
les produits. Sam : « 2,85 ». Tout vise maintenant la marge technique 2,85 HT (`CPL_FC_CIBLE = 100 / CPL_COEF`) : la bande
(« Marge technique, partout 2,85 · food cost 35,1 % · marge 64,9 % »), « À gagner pour 2,85 », les couleurs (objectif 64,9 %
de marge), le prix de vente ou d'achat par pièce. `coef-285-avant.png` / `coef-285-apres.png`. Données réelles : 44 084 € à
gagner sur 8 semaines, soit les 41 447 € des produits classés + 2 637 € des 7 recettes à vérifier.
