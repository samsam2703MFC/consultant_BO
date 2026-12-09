# Invendus et poubelle : un coût de recette plus haut que le prix de vente (09/12/2026)

Sam, le 09/12/2026, devant la fenêtre « Invendus et poubelle » du mois de Corbais (coût de production 39 652 €, dont
35 349 € pour 23 boulettes sauce tomate) : « les poubelles sont calculées sur le coût et pas la valeur de vente ».

**Statut : maquette à valider. Rien n'est codé.**

## Ce qui se passe
- Le dashboard compte bien la poubelle au **coût de production** (`invCoutNet`, `consultant/src/invendus.php`), et c'est
  ce coût qui se retranche du résultat (`invCoutsMagasins` → `shared/src/resultat.php`). La valeur de vente n'est
  qu'une colonne d'information.
- Le coût vient de TF Buddy (`/shops/{s}/products/waste` : `recipe_waste_gross`, sinon le coût de recette du produit ×
  pièces). Pour les **Boulettes sauce tomate & purée** (produit 2110002, recette n° 162), TF Buddy donne 1 536,93 € la
  pièce, dans les quatre magasins (`/shops/{s}/recipes/162/cost`, lu le 09/12/2026) :
  - « Sauce tomate maison » (matière 268) est comptée **à la pièce** (la poche), et la recette en met **200** : 200
    poches par assiette au lieu de 200 g ;
  - « boulette 90g » (matière 687) est en grammes, et la recette en met **2** : 2 g au lieu de 2 boulettes.
  La recette sœur (n° 161, sauce liégeoise) coûte 3,55 € : ses boulettes sont à la pièce, sa sauce au gramme.
- Le dashboard reprend ce coût tel quel. Novembre à Corbais : 39 652 € retranchés du résultat, dont 36 123 € pour quatre
  recettes qui coûtent plus que leur prix de vente (boulettes sauce tomate, petit épeautre à la grecque, Ebly à la
  niçoise, soupe potiron & citron). À Corbais, 24 produits du catalogue sont dans ce cas (`products/available` :
  `recipe_cost_net` > `portion_price_net`).

## Proposé
1. **Corriger la recette n° 162 dans TF Buddy** (la cause) : la sauce en grammes, les boulettes à la pièce. Il manque
   le poids d'une poche de sauce tomate.
2. **Un garde-fou au dashboard** (`invBilan`) : une pièce jetée dont le coût dépasse le prix de vente hors TVA a un
   coût « à vérifier » — la règle de Complétude ERP (« un coût au-dessus du prix de vente : recette à vérifier »).
   Ce coût n'est pas retranché du résultat, et c'est dit : les lignes en tête de la fenêtre, « à vérifier » en bordeaux
   (pas de badge), ce que TF Buddy donne par pièce face au prix de vente, une phrase avec le montant écarté. La carte
   du Mois, la ligne du P&L et la page Invendus du cockpit suivent le même calcul.

## Captures
`avant.png` (le vrai code, les chiffres de Corbais de novembre lus dans TF Buddy le 09/12/2026 ; les lignes visibles
sur la capture de Sam sont à ses chiffres), `apres.png` (la même fenêtre, modifiée dans le DOM par `capturer.cjs`),
`planche.png`. La page derrière la fenêtre est celle de la fausse API des vidéos (données fictives).

## À décider
- Le garde-fou : ne pas compter (proposé), ou plafonner le coût au prix de vente ?
- La soupe potiron & citron (5,23 € la pièce pour 5,17 € de vente hors TVA) tombe sous la règle : la garder ainsi, ou
  ne retenir que les écarts nets (coût au-delà de deux fois le prix de vente) ?
